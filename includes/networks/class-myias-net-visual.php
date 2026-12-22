<?php
/**
 * Réseaux visuels et courts : Pinterest, X (Twitter), TikTok.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Net_Pinterest extends MYIAS_Network {

	public $id       = 'pinterest';
	public $label    = 'Pinterest';
	public $color    = '#e60023';
	public $limit    = 500;
	public $needs    = 'image';
	public $hashtags = 0;
	public $best     = array( array( 6, 20 ), array( 7, 21 ), array( 5, 15 ) );
	public $style    = 'Titre de 100 caractères au plus en première ligne (mots-clés recherchés), puis description de 500 caractères au plus, utile et inspirante, sans mots-clés (#). Le lien de l’épingle mène au site.';
	public $measures = array( 'impressions', 'saves', 'clicks' );

	public function publish( array $account, array $post ) {
		if ( empty( $post['images'] ) ) {
			return new WP_Error( 'myias_media', 'Pinterest : une image est obligatoire.' );
		}
		$lines = preg_split( '/\R/', trim( (string) $post['text'] ), 2 );
		$title = $post['title'] ? $post['title'] : $lines[0];
		$body  = array(
			'board_id'     => $account['remote_id'],
			'title'        => mb_substr( $title, 0, 100 ),
			'description'  => $this->fit( isset( $lines[1] ) ? trim( $lines[1] ) : $lines[0] ),
			'media_source' => array( 'source_type' => 'image_url', 'url' => $this->media_url( $post['images'][0] ) ),
		);
		if ( $post['link'] ) {
			$body['link'] = $post['link'];
		}
		if ( ! empty( $post['alt'] ) ) {
			$body['alt_text'] = mb_substr( (string) $post['alt'], 0, 500 );
		}
		$r = $this->http( 'POST', 'https://api.pinterest.com/v5/pins', $body, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$id = (string) $r['json']['id'];
		return array( 'remote_id' => $id, 'url' => 'https://www.pinterest.com/pin/' . $id . '/' );
	}

	public function metrics( array $account, $remote_id ) {
		$q = 'start_date=' . gmdate( 'Y-m-d', time() - 89 * DAY_IN_SECONDS ) . '&end_date=' . gmdate( 'Y-m-d' ) . '&metric_types=IMPRESSION,SAVE,PIN_CLICK,OUTBOUND_CLICK';
		$r = $this->http( 'GET', 'https://api.pinterest.com/v5/pins/' . rawurlencode( $remote_id ) . '/analytics?' . $q, null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$t = $r['json']['all']['lifetime_metrics'] ?? ( $r['json']['all']['summary_metrics'] ?? array() );
		return array(
			'impressions' => (int) ( $t['IMPRESSION'] ?? 0 ),
			'saves'       => (int) ( $t['SAVE'] ?? 0 ),
			'clicks'      => (int) ( $t['OUTBOUND_CLICK'] ?? 0 ) + (int) ( $t['PIN_CLICK'] ?? 0 ),
		);
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', 'https://api.pinterest.com/v5/user_account', null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) || ! isset( $r['json']['follower_count'] ) ? -1 : (int) $r['json']['follower_count'];
	}
}

class MYIAS_Net_X extends MYIAS_Network {

	public $id       = 'x';
	public $label    = 'X (Twitter)';
	public $color    = '#0f1419';
	public $limit    = 280;
	public $hashtags = 2;
	public $best     = array( array( 2, 9 ), array( 3, 12 ), array( 4, 17 ) );
	public $style    = '280 caractères au plus lien compris (un lien compte pour 23 caractères), phrase percutante, 1 ou 2 mots-clés.';
	public $measures = array( 'impressions', 'likes', 'comments', 'shares', 'saves' );

	public function fit( $text ) {
		// Un lien compte pour 23 caractères sur X.
		$len = mb_strlen( preg_replace( '#https?://\S+#', str_repeat( 'x', 23 ), (string) $text ) );
		if ( $len <= $this->limit ) {
			return trim( (string) $text );
		}
		return parent::fit( $text );
	}

	public function publish( array $account, array $post ) {
		$auth = array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] );
		$body = array( 'text' => $this->fit( $this->text_with_link( $post ) ) );
		if ( ! empty( $post['images'] ) ) {
			$ids = array();
			foreach ( array_slice( $post['images'], 0, 4 ) as $img ) {
				$f = $this->media_file( $img );
				if ( is_wp_error( $f ) ) {
					return $f;
				}
				$u = $this->multipart( 'https://api.x.com/2/media/upload', array( 'media_category' => 'tweet_image', 'media_type' => $f['type'] ), array( 'media' => $f ), $auth );
				if ( is_wp_error( $u ) ) {
					return $u;
				}
				$ids[] = (string) ( $u['json']['data']['id'] ?? ( $u['json']['media_id_string'] ?? '' ) );
			}
			$body['media'] = array( 'media_ids' => array_values( array_filter( $ids ) ) );
		}
		$r = $this->http( 'POST', 'https://api.x.com/2/tweets', $body, $auth );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$id = (string) $r['json']['data']['id'];
		return array( 'remote_id' => $id, 'url' => 'https://x.com/i/web/status/' . $id );
	}

	public function metrics( array $account, $remote_id ) {
		$r = $this->http( 'GET', 'https://api.x.com/2/tweets/' . rawurlencode( $remote_id ) . '?tweet.fields=public_metrics', null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$m = $r['json']['data']['public_metrics'] ?? array();
		return array(
			'impressions' => (int) ( $m['impression_count'] ?? 0 ),
			'likes'       => (int) ( $m['like_count'] ?? 0 ),
			'comments'    => (int) ( $m['reply_count'] ?? 0 ),
			'shares'      => (int) ( $m['retweet_count'] ?? 0 ) + (int) ( $m['quote_count'] ?? 0 ),
			'saves'       => (int) ( $m['bookmark_count'] ?? 0 ),
		);
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', 'https://api.x.com/2/users/me?user.fields=public_metrics', null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) || ! isset( $r['json']['data']['public_metrics']['followers_count'] ) ? -1 : (int) $r['json']['data']['public_metrics']['followers_count'];
	}
}

class MYIAS_Net_Tiktok extends MYIAS_Network {

	public $id       = 'tiktok';
	public $label    = 'TikTok';
	public $color    = '#010101';
	public $limit    = 2200;
	public $needs    = 'image';
	public $hashtags = 4;
	public $best     = array( array( 2, 19 ), array( 4, 20 ), array( 5, 17 ) );
	public $style    = 'Accroche immédiate, ton spontané et authentique, texte court, 3 à 5 mots-clés tendance. Les liens ne sont pas cliquables.';
	public $measures = array( 'views', 'likes', 'comments', 'shares' );
	public $clickable_links = false;

	/** Libellés des niveaux de confidentialité TikTok. */
	const PRIVACY = array(
		'PUBLIC_TO_EVERYONE'    => 'Tout le monde',
		'MUTUAL_FOLLOW_FRIENDS' => 'Amis (abonnés mutuels)',
		'FOLLOWER_OF_CREATOR'   => 'Abonnés',
		'SELF_ONLY'             => 'Moi uniquement (privé)',
	);

	/**
	 * Informations du créateur, à demander avant chaque publication (règles TikTok) :
	 * pseudo, niveaux de confidentialité permis, interactions désactivées, durée maximale.
	 */
	public function creator_info( array $account ) {
		// Corps vide : TikTok attend un objet JSON « {} » (un tableau vide « [] » est refusé).
		$r = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/creator_info/query/', '{}', array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'], 'Content-Type' => 'application/json; charset=UTF-8' ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$d = (array) ( $r['json']['data'] ?? array() );
		$e = (string) ( $r['json']['error']['code'] ?? 'ok' );
		if ( 'ok' !== $e ) {
			return new WP_Error( 'spam_risk_too_many_posts' === $e || 'reached_active_user_cap' === $e ? 'myias_media' : 'myias_api', 'TikTok : ' . ( 'spam_risk_too_many_posts' === $e ? 'limite de publications du jour atteinte pour ce compte, réessayez plus tard.' : (string) ( $r['json']['error']['message'] ?? $e ) ) );
		}
		$opts = array_values( array_intersect( (array) ( $d['privacy_level_options'] ?? array() ), array_keys( self::PRIVACY ) ) );
		return array(
			'nickname' => (string) ( $d['creator_nickname'] ?? '' ),
			'username' => (string) ( $d['creator_username'] ?? '' ),
			'avatar'   => esc_url_raw( (string) ( $d['creator_avatar_url'] ?? '' ) ),
			'privacy'  => array_map(
				function ( $k ) {
					return array( 'value' => $k, 'label' => self::PRIVACY[ $k ] );
				},
				$opts
			),
			'comment'  => empty( $d['comment_disabled'] ),
			'duet'     => empty( $d['duet_disabled'] ),
			'stitch'   => empty( $d['stitch_disabled'] ),
			'max_sec'  => (int) ( $d['max_video_post_duration_sec'] ?? 0 ),
		);
	}

	/** Options choisies par l'utilisateur dans le panneau TikTok, vérifiées avant l'envoi. */
	public static function clean_options( $o ) {
		$o = is_array( $o ) ? $o : array();
		$p = strtoupper( sanitize_key( (string) ( $o['privacy'] ?? '' ) ) );
		return array(
			'mode'      => 'draft' === ( $o['mode'] ?? '' ) ? 'draft' : 'direct',
			'privacy'   => isset( self::PRIVACY[ $p ] ) ? $p : '',
			'comment'   => ! empty( $o['comment'] ),
			'duet'      => ! empty( $o['duet'] ),
			'stitch'    => ! empty( $o['stitch'] ),
			'own_brand' => ! empty( $o['own_brand'] ),
			'branded'   => ! empty( $o['branded'] ),
		);
	}

	public function publish( array $account, array $post ) {
		$auth = array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] );
		$o    = self::clean_options( $post['tiktok'] ?? array() );
		if ( 'draft' === $o['mode'] ) {
			return $this->send_draft( $account, $post );
		}
		// TikTok exige un choix explicite de l'utilisateur : aucune valeur par défaut.
		if ( ! $o['privacy'] ) {
			return new WP_Error( 'myias_media', 'TikTok : choisissez qui peut voir la publication (panneau TikTok du Studio).' );
		}
		if ( $o['branded'] && 'SELF_ONLY' === $o['privacy'] ) {
			return new WP_Error( 'myias_media', 'TikTok : un contenu de marque ne peut pas être privé.' );
		}
		$ci = $this->creator_info( $account );
		if ( is_wp_error( $ci ) ) {
			return $ci;
		}
		if ( ! in_array( $o['privacy'], wp_list_pluck( $ci['privacy'], 'value' ), true ) ) {
			return new WP_Error( 'myias_media', 'TikTok : ce niveau de confidentialité n’est pas permis pour ce compte (application en test : « Moi uniquement » seulement).' );
		}
		$info = array(
			'title'                => mb_substr( (string) ( $post['title'] ? $post['title'] : wp_strip_all_tags( $post['text'] ) ), 0, 90 ),
			'description'          => $this->fit( (string) $post['text'] ),
			'privacy_level'        => $o['privacy'],
			'disable_comment'      => ! ( $o['comment'] && $ci['comment'] ),
			'auto_add_music'       => true,
			'brand_content_toggle' => $o['branded'],
			'brand_organic_toggle' => $o['own_brand'],
			'is_aigc'              => ! empty( $post['ai_media'] ),
		);
		if ( ! empty( $post['video'] ) ) {
			if ( $ci['max_sec'] && is_numeric( $post['video'] ) ) {
				$meta = wp_get_attachment_metadata( (int) $post['video'] );
				if ( ! empty( $meta['length'] ) && (int) $meta['length'] > $ci['max_sec'] ) {
					return new WP_Error( 'myias_media', sprintf( 'TikTok : vidéo trop longue pour ce compte (%d s au plus).', $ci['max_sec'] ) );
				}
			}
			$f = $this->media_file( $post['video'] );
			if ( is_wp_error( $f ) ) {
				return $f;
			}
			$size = strlen( $f['data'] );
			unset( $info['description'], $info['auto_add_music'] );
			$info['title']          = $this->fit( (string) $post['text'] );
			$info['disable_duet']   = ! ( $o['duet'] && $ci['duet'] );
			$info['disable_stitch'] = ! ( $o['stitch'] && $ci['stitch'] );
			// Envoi par morceaux de 10 Mo (TikTok : 5 à 64 Mo par morceau, le dernier peut être plus grand).
			$chunk = $size <= 64 * MB_IN_BYTES ? $size : 10 * MB_IN_BYTES;
			$count = max( 1, (int) floor( $size / $chunk ) );
			$r     = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/video/init/', array( 'post_info' => $info, 'source_info' => array( 'source' => 'FILE_UPLOAD', 'video_size' => $size, 'chunk_size' => $chunk, 'total_chunk_count' => $count ) ), $auth );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			for ( $i = 0; $i < $count; $i++ ) {
				$start = $i * $chunk;
				$end   = $i === $count - 1 ? $size - 1 : $start + $chunk - 1;
				$put   = $this->http( 'PUT', $r['json']['data']['upload_url'], substr( $f['data'], $start, $end - $start + 1 ), array( 'Content-Type' => $f['type'], 'Content-Range' => 'bytes ' . $start . '-' . $end . '/' . $size ), 600 );
				if ( is_wp_error( $put ) ) {
					return $put;
				}
			}
		} else {
			if ( empty( $post['images'] ) ) {
				return new WP_Error( 'myias_media', 'TikTok : une image ou une vidéo est obligatoire.' );
			}
			// TikTok va chercher les images sur un domaine vérifié : le relais mam-com.com les lui présente.
			$urls = array_map( array( 'MYIAS_Relay', 'media_proxy' ), array_map( array( $this, 'media_url' ), array_slice( $post['images'], 0, 35 ) ) );
			$r    = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/content/init/', array( 'post_info' => $info, 'source_info' => array( 'source' => 'PULL_FROM_URL', 'photo_images' => $urls, 'photo_cover_index' => 0 ), 'post_mode' => 'DIRECT_POST', 'media_type' => 'PHOTO' ), $auth );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		$pid = (string) ( $r['json']['data']['publish_id'] ?? '' );
		// Le numéro définitif de la publication arrive après traitement : on suit son état ici,
		// puis toutes les minutes en tâche de fond (myias_tiktok_status) tant que TikTok traite.
		for ( $i = 0; $i < 8 && $pid; $i++ ) {
			sleep( 3 );
			$st = $this->status( $account, $pid );
			if ( is_wp_error( $st ) ) {
				break;
			}
			if ( 'failed' === $st['state'] ) {
				return new WP_Error( 'myias_api', $st['message'] );
			}
			if ( 'done' === $st['state'] ) {
				return array( 'remote_id' => $st['remote_id'], 'url' => $st['url'] );
			}
		}
		return array( 'remote_id' => 'publish:' . $pid, 'url' => '' );
	}

	/**
	 * Envoi dans les brouillons TikTok du créateur (portée video.upload) : TikTok lui envoie une
	 * notification, il choisit musique, confidentialité et options dans l'application puis publie.
	 */
	private function send_draft( array $account, array $post ) {
		$auth = array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] );
		if ( ! empty( $post['video'] ) ) {
			$f = $this->media_file( $post['video'] );
			if ( is_wp_error( $f ) ) {
				return $f;
			}
			$size  = strlen( $f['data'] );
			$chunk = $size <= 64 * MB_IN_BYTES ? $size : 10 * MB_IN_BYTES;
			$count = max( 1, (int) floor( $size / $chunk ) );
			$r     = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/inbox/video/init/', array( 'source_info' => array( 'source' => 'FILE_UPLOAD', 'video_size' => $size, 'chunk_size' => $chunk, 'total_chunk_count' => $count ) ), $auth );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			for ( $i = 0; $i < $count; $i++ ) {
				$start = $i * $chunk;
				$end   = $i === $count - 1 ? $size - 1 : $start + $chunk - 1;
				$put   = $this->http( 'PUT', $r['json']['data']['upload_url'], substr( $f['data'], $start, $end - $start + 1 ), array( 'Content-Type' => $f['type'], 'Content-Range' => 'bytes ' . $start . '-' . $end . '/' . $size ), 600 );
				if ( is_wp_error( $put ) ) {
					return $put;
				}
			}
		} else {
			if ( empty( $post['images'] ) ) {
				return new WP_Error( 'myias_media', 'TikTok : une image ou une vidéo est obligatoire.' );
			}
			$urls = array_map( array( 'MYIAS_Relay', 'media_proxy' ), array_map( array( $this, 'media_url' ), array_slice( $post['images'], 0, 35 ) ) );
			$info = array(
				'title'       => mb_substr( (string) ( $post['title'] ? $post['title'] : wp_strip_all_tags( $post['text'] ) ), 0, 90 ),
				'description' => $this->fit( (string) $post['text'] ),
			);
			$r    = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/content/init/', array( 'post_info' => $info, 'source_info' => array( 'source' => 'PULL_FROM_URL', 'photo_images' => $urls, 'photo_cover_index' => 0 ), 'post_mode' => 'MEDIA_UPLOAD', 'media_type' => 'PHOTO' ), $auth );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		$pid = (string) ( $r['json']['data']['publish_id'] ?? '' );
		for ( $i = 0; $i < 5 && $pid; $i++ ) {
			sleep( 3 );
			$s = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/status/fetch/', array( 'publish_id' => $pid ), $auth );
			if ( is_wp_error( $s ) ) {
				break;
			}
			$st = (string) ( $s['json']['data']['status'] ?? '' );
			if ( 'FAILED' === $st ) {
				return new WP_Error( 'myias_api', 'TikTok : ' . (string) ( $s['json']['data']['fail_reason'] ?? 'envoi refusé' ) );
			}
			if ( 'SEND_TO_USER_INBOX' === $st ) {
				break;
			}
		}
		return array( 'remote_id' => 'draft:' . $pid, 'url' => '' );
	}

	/**
	 * État d'une publication envoyée (règles TikTok : l'utilisateur doit pouvoir suivre son état).
	 * Renvoie state = done (remote_id, url), failed (message) ou wait.
	 */
	public function status( array $account, $pid ) {
		$s = $this->http( 'POST', 'https://open.tiktokapis.com/v2/post/publish/status/fetch/', array( 'publish_id' => (string) $pid ), array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$d  = (array) ( $s['json']['data'] ?? array() );
		$st = (string) ( $d['status'] ?? '' );
		if ( 'FAILED' === $st ) {
			return array( 'state' => 'failed', 'message' => 'TikTok : ' . (string) ( $d['fail_reason'] ?? 'publication refusée' ) );
		}
		if ( 'PUBLISH_COMPLETE' === $st ) {
			$user = rawurlencode( (string) ( $account['data']['username'] ?? '' ) );
			$ids  = (array) ( $d['publicaly_available_post_id'] ?? array() );
			if ( $ids ) {
				return array( 'state' => 'done', 'remote_id' => (string) $ids[0], 'url' => 'https://www.tiktok.com/@' . $user . '/video/' . $ids[0] );
			}
			// Publication privée (« Moi uniquement ») : TikTok ne donne pas de numéro public.
			return array( 'state' => 'done', 'remote_id' => 'private:' . $pid, 'url' => $user ? 'https://www.tiktok.com/@' . $user : '' );
		}
		return array( 'state' => 'wait' );
	}

	/** Après l'envoi : suivi de l'état en tâche de fond si TikTok n'avait pas fini de traiter. */
	public static function on_published( $id, $r ) {
		if ( 0 === strpos( (string) ( $r['remote_id'] ?? '' ), 'publish:' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'myias_tiktok_status', array( (int) $id, 1 ) );
		}
	}

	/** Relève l'état d'une publication TikTok en cours de traitement (12 essais, de 1 à 10 min d'écart). */
	public static function check_status( $id, $try = 1 ) {
		$p = MYIAS_Posts::get( (int) $id );
		if ( ! $p || 'tiktok' !== $p['network'] || 0 !== strpos( (string) $p['remote_id'], 'publish:' ) ) {
			return;
		}
		$net = MYIAS_Networks::get( 'tiktok' );
		$acc = MYIAS_Accounts::ready( $p['account_id'] );
		if ( ! $net || is_wp_error( $acc ) ) {
			return;
		}
		$st = $net->status( $acc, substr( (string) $p['remote_id'], 8 ) );
		if ( ! is_wp_error( $st ) && 'done' === $st['state'] ) {
			MYIAS_DB::update( 'posts', array( 'remote_id' => $st['remote_id'], 'remote_url' => esc_url_raw( $st['url'] ), 'error' => '', 'updated_at' => MYIAS_DB::now() ), (int) $id );
			return;
		}
		if ( ! is_wp_error( $st ) && 'failed' === $st['state'] ) {
			MYIAS_DB::update( 'posts', array( 'status' => 'failed', 'error' => mb_substr( $st['message'], 0, 1000 ), 'updated_at' => MYIAS_DB::now() ), (int) $id );
			return;
		}
		$try = (int) $try;
		if ( $try < 12 ) {
			wp_schedule_single_event( time() + min( 10, $try ) * MINUTE_IN_SECONDS, 'myias_tiktok_status', array( (int) $id, $try + 1 ) );
		}
	}

	public function metrics( array $account, $remote_id ) {
		if ( 0 === strpos( (string) $remote_id, 'publish:' ) || 0 === strpos( (string) $remote_id, 'draft:' ) || 0 === strpos( (string) $remote_id, 'private:' ) ) {
			return array();
		}
		$r = $this->http( 'POST', 'https://open.tiktokapis.com/v2/video/query/?fields=id,view_count,like_count,comment_count,share_count', array( 'filters' => array( 'video_ids' => array( (string) $remote_id ) ) ), array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$v = $r['json']['data']['videos'][0] ?? array();
		return array( 'views' => (int) ( $v['view_count'] ?? 0 ), 'likes' => (int) ( $v['like_count'] ?? 0 ), 'comments' => (int) ( $v['comment_count'] ?? 0 ), 'shares' => (int) ( $v['share_count'] ?? 0 ) );
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', 'https://open.tiktokapis.com/v2/user/info/?fields=follower_count', null, array( 'Authorization' => 'Bearer ' . $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) || ! isset( $r['json']['data']['user']['follower_count'] ) ? -1 : (int) $r['json']['data']['user']['follower_count'];
	}
}

add_action( 'myias_published', array( 'MYIAS_Net_Tiktok', 'on_published' ), 10, 2 );
add_action( 'myias_tiktok_status', array( 'MYIAS_Net_Tiktok', 'check_status' ), 10, 2 );
