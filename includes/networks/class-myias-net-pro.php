<?php
/**
 * Réseaux professionnels et locaux : LinkedIn, Google Business Profile (fiche Google), YouTube.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Net_Linkedin extends MYIAS_Network {

	const API     = 'https://api.linkedin.com/rest/';
	const V2      = 'https://api.linkedin.com/v2/';
	/** Version d'API datée (AAAAMM) : chaque version est retirée par LinkedIn environ un an après sa sortie. */
	const VERSION = '202611';

	/** Version envoyée dans l'en-tête LinkedIn-Version (filtre « myias_linkedin_version » pour la changer sans mise à jour). */
	public static function version() {
		$v = (string) apply_filters( 'myias_linkedin_version', self::VERSION );
		return preg_match( '/^\d{6}$/', $v ) ? $v : self::VERSION;
	}

	public $id       = 'linkedin';
	public $label    = 'LinkedIn';
	public $color    = '#0a66c2';
	public $limit    = 3000;
	public $hashtags = 3;
	public $best     = array( array( 2, 8 ), array( 3, 12 ), array( 4, 9 ) );
	public $style    = 'Ton professionnel et humain, accroche sur 2 lignes, retour d’expérience ou chiffre concret, paragraphes courts, 3 mots-clés au plus, question finale pour susciter des commentaires.';
	public $measures = array( 'impressions', 'likes', 'comments', 'shares', 'clicks' );

	private function headers( array $account ) {
		return array(
			'Authorization'             => 'Bearer ' . $account['tokens']['access_token'],
			'LinkedIn-Version'          => self::version(),
			'X-Restli-Protocol-Version' => '2.0.0',
		);
	}

	private function author( array $account ) {
		return 'org' === $account['kind'] ? 'urn:li:organization:' . $account['remote_id'] : 'urn:li:person:' . $account['remote_id'];
	}

	/** Téléverse une image et renvoie son URN. */
	private function upload_image( array $account, $src ) {
		$f = $this->media_file( $src );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$r = $this->http( 'POST', self::API . 'images?action=initializeUpload', array( 'initializeUploadRequest' => array( 'owner' => $this->author( $account ) ) ), $this->headers( $account ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$v   = $r['json']['value'];
		$put = $this->http( 'PUT', $v['uploadUrl'], $f['data'], array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'], 'Content-Type' => 'application/octet-stream' ), 120 );
		return is_wp_error( $put ) ? $put : $v['image'];
	}

	public function publish( array $account, array $post ) {
		$r = $this->publish_rest( $account, $post );
		// Profil personnel : sans la Community Management API, LinkedIn peut refuser /rest/posts (403)
		// alors que l'API « Share on LinkedIn » (/v2/ugcPosts) est permise avec w_member_social.
		if ( is_wp_error( $r ) && 'org' !== $account['kind'] && 403 === (int) ( $r->get_error_data()['code'] ?? 0 ) ) {
			$alt = $this->publish_ugc( $account, $post );
			return is_wp_error( $alt ) ? $r : $alt;
		}
		return $r;
	}

	/** Publication via l'API « Share on LinkedIn » (/v2/ugcPosts), pour un profil personnel. */
	private function publish_ugc( array $account, array $post ) {
		$text  = (string) $post['text'];
		$share = array( 'shareCommentary' => array( 'text' => $text ), 'shareMediaCategory' => 'NONE' );
		if ( ! empty( $post['images'] ) ) {
			$f = $this->media_file( $post['images'][0] );
			if ( is_wp_error( $f ) ) {
				return $f;
			}
			$h   = array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'], 'X-Restli-Protocol-Version' => '2.0.0' );
			$reg = $this->http(
				'POST',
				self::V2 . 'assets?action=registerUpload',
				array(
					'registerUploadRequest' => array(
						'recipes'              => array( 'urn:li:digitalmediaRecipe:feedshare-image' ),
						'owner'                => $this->author( $account ),
						'serviceRelationships' => array( array( 'relationshipType' => 'OWNER', 'identifier' => 'urn:li:userGeneratedContent' ) ),
					),
				),
				$h
			);
			if ( is_wp_error( $reg ) ) {
				return $reg;
			}
			$v   = $reg['json']['value'] ?? array();
			$url = (string) ( $v['uploadMechanism']['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest']['uploadUrl'] ?? '' );
			if ( '' === $url || empty( $v['asset'] ) ) {
				return new WP_Error( 'myias_api', $this->label . ' : téléversement de l’image refusé.' );
			}
			$put = $this->http( 'PUT', $url, $f['data'], array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'], 'Content-Type' => 'application/octet-stream' ), 120 );
			if ( is_wp_error( $put ) ) {
				return $put;
			}
			if ( $post['link'] && false === strpos( $text, $post['link'] ) ) {
				$share['shareCommentary']['text'] = $text . "\n\n" . $post['link'];
			}
			$share['shareMediaCategory'] = 'IMAGE';
			$share['media']              = array( array( 'status' => 'READY', 'media' => (string) $v['asset'], 'description' => array( 'text' => (string) ( $post['alt'] ?? '' ) ) ) );
		} elseif ( $post['link'] ) {
			$share['shareMediaCategory'] = 'ARTICLE';
			$share['media']              = array( array( 'status' => 'READY', 'originalUrl' => (string) $post['link'], 'title' => array( 'text' => $post['title'] ? (string) $post['title'] : (string) wp_parse_url( $post['link'], PHP_URL_HOST ) ) ) );
		}
		$body = array(
			'author'          => $this->author( $account ),
			'lifecycleState'  => 'PUBLISHED',
			'specificContent' => array( 'com.linkedin.ugc.ShareContent' => $share ),
			'visibility'      => array( 'com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC' ),
		);
		$r = $this->http( 'POST', self::V2 . 'ugcPosts', $body, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'], 'X-Restli-Protocol-Version' => '2.0.0' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$h  = $r['headers'];
		$id = isset( $h['x-restli-id'] ) ? (string) $h['x-restli-id'] : (string) ( $r['json']['id'] ?? '' );
		return array( 'remote_id' => $id, 'url' => $id ? 'https://www.linkedin.com/feed/update/' . $id . '/' : '' );
	}

	/** Publication via l'API Posts (/rest/posts). */
	private function publish_rest( array $account, array $post ) {
		$body = array(
			'author'                    => $this->author( $account ),
			'commentary'                => $this->escape( (string) $post['text'] ),
			'visibility'                => 'PUBLIC',
			'distribution'              => array( 'feedDistribution' => 'MAIN_FEED', 'targetEntities' => array(), 'thirdPartyDistributionChannels' => array() ),
			'lifecycleState'            => 'PUBLISHED',
			'isReshareDisabledByAuthor' => false,
		);
		if ( ! empty( $post['images'] ) ) {
			$urn = $this->upload_image( $account, $post['images'][0] );
			if ( is_wp_error( $urn ) ) {
				return $urn;
			}
			$body['content'] = array( 'media' => array( 'id' => $urn, 'altText' => (string) ( $post['alt'] ?? '' ) ) );
			if ( $post['link'] && false === strpos( $body['commentary'], $post['link'] ) ) {
				$body['commentary'] .= "\n\n" . $post['link'];
			}
		} elseif ( $post['link'] ) {
			$body['content'] = array( 'article' => array( 'source' => $post['link'], 'title' => $post['title'] ? $post['title'] : wp_parse_url( $post['link'], PHP_URL_HOST ) ) );
		}
		$r = $this->http( 'POST', self::API . 'posts', $body, $this->headers( $account ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$h  = $r['headers'];
		$id = isset( $h['x-restli-id'] ) ? (string) $h['x-restli-id'] : ( isset( $h['x-linkedin-id'] ) ? (string) $h['x-linkedin-id'] : '' );
		return array( 'remote_id' => $id, 'url' => $id ? 'https://www.linkedin.com/feed/update/' . $id . '/' : '' );
	}

	/** LinkedIn « little text » : certains caractères doivent être échappés. */
	private function escape( $text ) {
		return preg_replace( '/([\\\\|{}@\[\]()<>#*_~])/', '\\\\$1', $text );
	}

	public function metrics( array $account, $remote_id ) {
		$r = $this->http( 'GET', self::API . 'socialActions/' . rawurlencode( $remote_id ), null, $this->headers( $account ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j   = $r['json'];
		$out = array(
			'likes'    => (int) ( $j['likesSummary']['totalLikes'] ?? 0 ),
			'comments' => (int) ( $j['commentsSummary']['aggregatedTotalComments'] ?? ( $j['commentsSummary']['totalFirstLevelComments'] ?? 0 ) ),
		);
		if ( 'org' === $account['kind'] ) {
			$q = 'organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity=' . rawurlencode( $this->author( $account ) ) . '&' . ( false !== strpos( $remote_id, 'ugcPost' ) ? 'ugcPosts' : 'shares' ) . '=List(' . rawurlencode( $remote_id ) . ')';
			$s = $this->http( 'GET', self::API . $q, null, $this->headers( $account ) );
			if ( ! is_wp_error( $s ) && ! empty( $s['json']['elements'][0]['totalShareStatistics'] ) ) {
				$t                  = $s['json']['elements'][0]['totalShareStatistics'];
				$out['impressions'] = (int) ( $t['impressionCount'] ?? 0 );
				$out['clicks']      = (int) ( $t['clickCount'] ?? 0 );
				$out['shares']      = (int) ( $t['shareCount'] ?? 0 );
			}
		}
		return $out;
	}

	public function followers( array $account ) {
		if ( 'org' !== $account['kind'] ) {
			return -1;
		}
		$r = $this->http( 'GET', self::API . 'networkSizes/' . rawurlencode( $this->author( $account ) ) . '?edgeType=COMPANY_FOLLOWED_BY_MEMBER', null, $this->headers( $account ) );
		return is_wp_error( $r ) || ! isset( $r['json']['firstDegreeSize'] ) ? -1 : (int) $r['json']['firstDegreeSize'];
	}
}

class MYIAS_Net_Google extends MYIAS_Network {

	public $id       = 'google';
	public $label    = 'Fiche Google (Business Profile)';
	public $color    = '#34a853';
	public $limit    = 1500;
	public $hashtags = 0;
	public $best     = array( array( 1, 9 ), array( 4, 9 ) );
	public $style    = 'Actualité locale claire et utile (nouveauté, offre, événement), sans mots-clés (#), ni numéro de téléphone dans le texte ; un bouton « En savoir plus » renvoie vers le site.';
	public $measures = array( 'clicks' );

	public function publish( array $account, array $post ) {
		// remote_id : accounts/{a}/locations/{l}
		$body = array(
			'languageCode' => substr( get_locale(), 0, 2 ),
			'summary'      => $this->fit( preg_replace( '/#\w+/u', '', (string) $post['text'] ) ),
			'topicType'    => 'STANDARD',
		);
		if ( $post['link'] ) {
			$body['callToAction'] = array( 'actionType' => ! empty( $post['shop'] ) ? 'SHOP' : 'LEARN_MORE', 'url' => $post['link'] );
		}
		if ( ! empty( $post['images'] ) ) {
			$body['media'] = array( array( 'mediaFormat' => 'PHOTO', 'sourceUrl' => $this->media_url( $post['images'][0] ) ) );
		}
		$r = $this->http( 'POST', 'https://mybusiness.googleapis.com/v4/' . $account['remote_id'] . '/localPosts', $body, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'remote_id' => (string) ( $r['json']['name'] ?? '' ), 'url' => (string) ( $r['json']['searchUrl'] ?? '' ) );
	}
}

class MYIAS_Net_Youtube extends MYIAS_Network {

	public $id       = 'youtube';
	public $label    = 'YouTube';
	public $color    = '#ff0000';
	public $limit    = 5000;
	public $needs    = 'video';
	public $hashtags = 3;
	public $best     = array( array( 5, 15 ), array( 6, 10 ) );
	public $style    = 'Titre de 60 caractères au plus en première ligne, puis description avec mots-clés naturels, lien vers le site au début, 3 mots-clés (#) à la fin.';
	public $measures = array( 'views', 'likes', 'comments' );

	/** Visibilité de la vidéo : réglage « Publication et suivi » (public, non répertoriée ou privée). */
	public static function privacy( array $post = array() ) {
		$p = (string) ( $post['youtube_privacy'] ?? MYIAS_Settings::get( 'youtube_privacy', 'public' ) );
		return in_array( $p, array( 'public', 'unlisted', 'private' ), true ) ? $p : 'public';
	}

	public function publish( array $account, array $post ) {
		if ( empty( $post['video'] ) ) {
			return new WP_Error( 'myias_media', 'YouTube : une vidéo est obligatoire (ajoutez-la depuis la médiathèque).' );
		}
		$f = $this->media_file( $post['video'] );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$lines = preg_split( '/\R/', trim( (string) $post['text'] ), 2 );
		$title = $post['title'] ? $post['title'] : $lines[0];
		$desc  = $this->text_with_link( array( 'text' => isset( $lines[1] ) ? $lines[1] : $lines[0], 'link' => $post['link'] ) );
		$auth  = array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] );
		$init  = $this->http(
			'POST',
			'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status',
			array(
				'snippet' => array( 'title' => mb_substr( $title, 0, 100 ), 'description' => $desc, 'categoryId' => '22' ),
				'status'  => array( 'privacyStatus' => self::privacy( $post ), 'selfDeclaredMadeForKids' => false, 'containsSyntheticMedia' => ! empty( $post['ai_media'] ) ),
			),
			$auth + array( 'X-Upload-Content-Type' => $f['type'], 'X-Upload-Content-Length' => (string) strlen( $f['data'] ) )
		);
		if ( is_wp_error( $init ) ) {
			return $init;
		}
		$loc = (string) ( $init['headers']['location'] ?? '' );
		if ( ! $loc ) {
			return new WP_Error( 'myias_api', 'YouTube : téléversement refusé.' );
		}
		$up = $this->http( 'PUT', $loc, $f['data'], $auth + array( 'Content-Type' => $f['type'] ), 600 );
		if ( is_wp_error( $up ) ) {
			return $up;
		}
		$id = (string) ( $up['json']['id'] ?? '' );
		return array( 'remote_id' => $id, 'url' => $id ? 'https://www.youtube.com/watch?v=' . $id : '' );
	}

	public function metrics( array $account, $remote_id ) {
		$r = $this->http( 'GET', 'https://www.googleapis.com/youtube/v3/videos?part=statistics&id=' . rawurlencode( $remote_id ), null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$s = $r['json']['items'][0]['statistics'] ?? array();
		return array( 'views' => (int) ( $s['viewCount'] ?? 0 ), 'likes' => (int) ( $s['likeCount'] ?? 0 ), 'comments' => (int) ( $s['commentCount'] ?? 0 ) );
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', 'https://www.googleapis.com/youtube/v3/channels?part=statistics&id=' . rawurlencode( $account['remote_id'] ), null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) || ! isset( $r['json']['items'][0]['statistics']['subscriberCount'] ) ? -1 : (int) $r['json']['items'][0]['statistics']['subscriberCount'];
	}
}
