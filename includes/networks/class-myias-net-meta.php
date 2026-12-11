<?php
/**
 * Réseaux du groupe Meta : Facebook (pages), Instagram (comptes professionnels), Threads.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Net_Facebook extends MYIAS_Network {

	const GRAPH = 'https://graph.facebook.com/v21.0/';

	public $id       = 'facebook';
	public $label    = 'Facebook';
	public $color    = '#1877f2';
	public $limit    = 5000;
	public $hashtags = 2;
	public $best     = array( array( 2, 13 ), array( 3, 19 ), array( 5, 12 ) );
	public $style    = 'Texte convivial de 1 à 4 paragraphes courts, question ou appel à l’action à la fin, 1 ou 2 mots-clés au plus.';
	public $measures = array( 'impressions', 'reach', 'likes', 'comments', 'shares', 'clicks' );

	public function publish( array $account, array $post ) {
		$t    = $account['tokens'];
		$page = $account['remote_id'];
		if ( ! empty( $post['images'] ) ) {
			$photos = array();
			foreach ( array_slice( $post['images'], 0, 10 ) as $img ) {
				$r = $this->http( 'POST', self::GRAPH . rawurlencode( $page ) . '/photos', array( 'url' => $this->media_url( $img ), 'published' => count( $post['images'] ) > 1 ? false : true, 'caption' => $this->text_with_link( $post ), 'access_token' => $t['access_token'] ) );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				if ( 1 === count( $post['images'] ) ) {
					$id = isset( $r['json']['post_id'] ) ? $r['json']['post_id'] : $r['json']['id'];
					return array( 'remote_id' => $id, 'url' => 'https://www.facebook.com/' . $id );
				}
				$photos[] = array( 'media_fbid' => $r['json']['id'] );
			}
			$body = array( 'message' => $this->text_with_link( $post ), 'attached_media' => $photos, 'access_token' => $t['access_token'] );
		} else {
			$body = array( 'message' => (string) $post['text'], 'access_token' => $t['access_token'] );
			if ( $post['link'] ) {
				$body['link'] = $post['link'];
			}
		}
		$r = $this->http( 'POST', self::GRAPH . rawurlencode( $page ) . '/feed', $body );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'remote_id' => $r['json']['id'], 'url' => 'https://www.facebook.com/' . $r['json']['id'] );
	}

	public function metrics( array $account, $remote_id ) {
		$tok = $account['tokens']['access_token'];
		$r   = $this->http( 'GET', self::GRAPH . rawurlencode( $remote_id ) . '?fields=shares,reactions.summary(total_count).limit(0),comments.summary(total_count).limit(0)&access_token=' . rawurlencode( $tok ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j   = $r['json'];
		$out = array(
			'likes'    => isset( $j['reactions']['summary']['total_count'] ) ? (int) $j['reactions']['summary']['total_count'] : 0,
			'comments' => isset( $j['comments']['summary']['total_count'] ) ? (int) $j['comments']['summary']['total_count'] : 0,
			'shares'   => isset( $j['shares']['count'] ) ? (int) $j['shares']['count'] : 0,
		);
		$i = $this->http( 'GET', self::GRAPH . rawurlencode( $remote_id ) . '/insights?metric=post_impressions,post_impressions_unique,post_clicks&access_token=' . rawurlencode( $tok ) );
		if ( ! is_wp_error( $i ) && ! empty( $i['json']['data'] ) ) {
			$map = array( 'post_impressions' => 'impressions', 'post_impressions_unique' => 'reach', 'post_clicks' => 'clicks' );
			foreach ( $i['json']['data'] as $m ) {
				if ( isset( $map[ $m['name'] ], $m['values'][0]['value'] ) ) {
					$out[ $map[ $m['name'] ] ] = (int) $m['values'][0]['value'];
				}
			}
		}
		return $out;
	}

	/** Erreur d'autorisation : on explique quoi faire. */
	public static function perm( $r ) {
		if ( is_wp_error( $r ) && preg_match( '/permission|\(#10\)|\(#200\)|\(#3\)/i', $r->get_error_message() ) ) {
			return new WP_Error( 'myias_perm', $r->get_error_message() . ' — Reconnectez le compte dans Réseaux pour accorder l’accès aux commentaires.' );
		}
		return $r;
	}

	public function inbox( array $account, array $posts ) {
		$tok = $account['tokens']['access_token'];
		$out = array();
		foreach ( $posts as $p ) {
			$r = $this->http( 'GET', self::GRAPH . rawurlencode( $p['remote_id'] ) . '/comments?fields=id,message,from{id,name},created_time&filter=stream&order=reverse_chronological&limit=50&access_token=' . rawurlencode( $tok ) );
			if ( is_wp_error( $r ) ) {
				return self::perm( $r );
			}
			foreach ( (array) ( $r['json']['data'] ?? array() ) as $c ) {
				if ( empty( $c['id'] ) || ( isset( $c['from']['id'] ) && (string) $c['from']['id'] === (string) $account['remote_id'] ) ) {
					continue;
				}
				$out[] = array( 'remote_id' => (string) $c['id'], 'parent' => (string) $p['remote_id'], 'post_id' => (int) $p['id'], 'kind' => 'comment', 'author' => (string) ( $c['from']['name'] ?? '' ), 'author_id' => (string) ( $c['from']['id'] ?? '' ), 'text' => (string) ( $c['message'] ?? '' ), 'at' => gmdate( 'Y-m-d H:i:s', strtotime( (string) ( $c['created_time'] ?? 'now' ) ) ), 'data' => array() );
			}
		}
		return $out;
	}

	public function reply( array $account, array $msg, $text ) {
		$r = $this->http( 'POST', self::GRAPH . rawurlencode( $msg['remote_id'] ) . '/comments', array( 'message' => $text, 'access_token' => $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) ? self::perm( $r ) : true;
	}

	/** Réponse privée à un commentaire (Messenger) : une fois par commentaire, dans les 7 jours. */
	public function private_reply( array $account, array $msg, $text ) {
		return self::send_private( $this, $account, $msg, $text );
	}

	public static function send_private( MYIAS_Network $net, array $account, array $msg, $text ) {
		$r = $net->http( 'POST', self::GRAPH . 'me/messages', array( 'recipient' => array( 'comment_id' => (string) $msg['remote_id'] ), 'message' => array( 'text' => mb_substr( (string) $text, 0, 1000 ) ), 'access_token' => $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) && preg_match( '/#10\b|#200\b|#230\b|permission|messaging/i', $r->get_error_message() ) ) {
			return new WP_Error( 'myias_perm', $r->get_error_message() . ' — Reconnectez le compte dans Réseaux pour autoriser l’envoi de messages privés.' );
		}
		return is_wp_error( $r ) ? $r : true;
	}

	public function hide( array $account, array $msg ) {
		$r = $this->http( 'POST', self::GRAPH . rawurlencode( $msg['remote_id'] ), array( 'is_hidden' => true, 'access_token' => $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) ? self::perm( $r ) : true;
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', self::GRAPH . rawurlencode( $account['remote_id'] ) . '?fields=followers_count,fan_count&access_token=' . rawurlencode( $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return -1;
		}
		return isset( $r['json']['followers_count'] ) ? (int) $r['json']['followers_count'] : ( isset( $r['json']['fan_count'] ) ? (int) $r['json']['fan_count'] : -1 );
	}
}

class MYIAS_Net_Instagram extends MYIAS_Network {

	public $id              = 'instagram';
	public $label           = 'Instagram';
	public $color           = '#e1306c';
	public $limit           = 2200;
	public $needs           = 'image';
	public $clickable_links = false;
	public $hashtags        = 8;
	public $best            = array( array( 1, 11 ), array( 3, 18 ), array( 6, 10 ) );
	public $style           = 'Accroche forte dans la première ligne, texte aéré avec émojis, appel à l’action « lien en bio », 5 à 10 mots-clés en fin de texte. Les liens ne sont pas cliquables.';
	public $measures        = array( 'reach', 'views', 'likes', 'comments', 'shares', 'saves' );

	public function publish( array $account, array $post ) {
		if ( empty( $post['images'] ) ) {
			return new WP_Error( 'myias_media', 'Instagram : une image est obligatoire.' );
		}
		$ig   = $account['remote_id'];
		$tok  = $account['tokens']['access_token'];
		$base = MYIAS_Net_Facebook::GRAPH . rawurlencode( $ig );
		$text = (string) $post['text'];
		$imgs = array_slice( $post['images'], 0, 10 );
		if ( count( $imgs ) > 1 ) {
			$children = array();
			foreach ( $imgs as $img ) {
				$r = $this->http( 'POST', $base . '/media', array( 'image_url' => $this->media_url( $img ), 'is_carousel_item' => true, 'access_token' => $tok ) + self::alt( $post ) );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$children[] = $r['json']['id'];
			}
			$r = $this->http( 'POST', $base . '/media', array( 'media_type' => 'CAROUSEL', 'children' => implode( ',', $children ), 'caption' => $text, 'access_token' => $tok ) );
		} else {
			$r = $this->http( 'POST', $base . '/media', array( 'image_url' => $this->media_url( $imgs[0] ), 'caption' => $text, 'access_token' => $tok ) + self::alt( $post ) );
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$creation = $r['json']['id'];
		// Instagram prépare l'image : quelques secondes d'attente au plus.
		for ( $i = 0; $i < 10; $i++ ) {
			$s = $this->http( 'GET', MYIAS_Net_Facebook::GRAPH . rawurlencode( $creation ) . '?fields=status_code&access_token=' . rawurlencode( $tok ) );
			if ( is_wp_error( $s ) || empty( $s['json']['status_code'] ) || 'FINISHED' === $s['json']['status_code'] ) {
				break;
			}
			if ( 'ERROR' === $s['json']['status_code'] ) {
				return new WP_Error( 'myias_media', 'Instagram a refusé l’image (format JPEG, rapport entre 4:5 et 1,91:1).' );
			}
			sleep( 2 );
		}
		$p = $this->http( 'POST', $base . '/media_publish', array( 'creation_id' => $creation, 'access_token' => $tok ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$id   = $p['json']['id'];
		$link = $this->http( 'GET', MYIAS_Net_Facebook::GRAPH . rawurlencode( $id ) . '?fields=permalink&access_token=' . rawurlencode( $tok ) );
		return array( 'remote_id' => $id, 'url' => ! is_wp_error( $link ) && ! empty( $link['json']['permalink'] ) ? $link['json']['permalink'] : '' );
	}

	public function metrics( array $account, $remote_id ) {
		$r = $this->http( 'GET', MYIAS_Net_Facebook::GRAPH . rawurlencode( $remote_id ) . '/insights?metric=reach,views,likes,comments,shares,saved&access_token=' . rawurlencode( $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = array();
		foreach ( (array) ( $r['json']['data'] ?? array() ) as $m ) {
			$k         = 'saved' === $m['name'] ? 'saves' : $m['name'];
			$out[ $k ] = isset( $m['values'][0]['value'] ) ? (int) $m['values'][0]['value'] : ( isset( $m['total_value']['value'] ) ? (int) $m['total_value']['value'] : 0 );
		}
		return $out;
	}

	public function inbox( array $account, array $posts ) {
		$tok  = $account['tokens']['access_token'];
		$self = strtolower( ltrim( (string) $account['name'], '@' ) );
		$out  = array();
		foreach ( $posts as $p ) {
			$r = $this->http( 'GET', MYIAS_Net_Facebook::GRAPH . rawurlencode( $p['remote_id'] ) . '/comments?fields=id,text,username,timestamp,from{id,username}&limit=50&access_token=' . rawurlencode( $tok ) );
			if ( is_wp_error( $r ) ) {
				return MYIAS_Net_Facebook::perm( $r );
			}
			foreach ( (array) ( $r['json']['data'] ?? array() ) as $c ) {
				$user = (string) ( $c['username'] ?? ( $c['from']['username'] ?? '' ) );
				if ( empty( $c['id'] ) || ( $user && strtolower( $user ) === $self ) ) {
					continue;
				}
				$out[] = array( 'remote_id' => (string) $c['id'], 'parent' => (string) $p['remote_id'], 'post_id' => (int) $p['id'], 'kind' => 'comment', 'author' => $user ? '@' . $user : '', 'author_id' => (string) ( $c['from']['id'] ?? '' ), 'text' => (string) ( $c['text'] ?? '' ), 'at' => gmdate( 'Y-m-d H:i:s', strtotime( (string) ( $c['timestamp'] ?? 'now' ) ) ), 'data' => array() );
			}
		}
		return $out;
	}

	public function reply( array $account, array $msg, $text ) {
		$r = $this->http( 'POST', MYIAS_Net_Facebook::GRAPH . rawurlencode( $msg['remote_id'] ) . '/replies', array( 'message' => $text, 'access_token' => $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) ? MYIAS_Net_Facebook::perm( $r ) : true;
	}

	/** Texte alternatif de l'image (accessibilité et recherche Instagram). */
	private static function alt( array $post ) {
		$a = trim( (string) ( $post['alt'] ?? '' ) );
		return '' === $a ? array() : array( 'alt_text' => mb_substr( $a, 0, 1000 ) );
	}

	/** Réponse privée à un commentaire Instagram (une fois par commentaire, dans les 7 jours). */
	public function private_reply( array $account, array $msg, $text ) {
		return MYIAS_Net_Facebook::send_private( $this, $account, $msg, $text );
	}

	public function hide( array $account, array $msg ) {
		$r = $this->http( 'POST', MYIAS_Net_Facebook::GRAPH . rawurlencode( $msg['remote_id'] ), array( 'hide' => true, 'access_token' => $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) ? MYIAS_Net_Facebook::perm( $r ) : true;
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', MYIAS_Net_Facebook::GRAPH . rawurlencode( $account['remote_id'] ) . '?fields=followers_count&access_token=' . rawurlencode( $account['tokens']['access_token'] ) );
		return is_wp_error( $r ) || ! isset( $r['json']['followers_count'] ) ? -1 : (int) $r['json']['followers_count'];
	}
}

class MYIAS_Net_Threads extends MYIAS_Network {

	const API = 'https://graph.threads.net/v1.0/';

	public $id       = 'threads';
	public $label    = 'Threads';
	public $color    = '#101010';
	public $limit    = 500;
	public $hashtags = 1;
	public $best     = array( array( 2, 9 ), array( 4, 12 ) );
	public $style    = 'Ton direct et conversationnel, une idée forte, 500 caractères au plus, un seul sujet (#) au plus.';
	public $measures = array( 'views', 'likes', 'comments', 'shares' );

	public function publish( array $account, array $post ) {
		$tok  = $account['tokens']['access_token'];
		$base = self::API . rawurlencode( $account['remote_id'] );
		$body = array( 'text' => $this->fit( $this->text_with_link( $post ) ), 'access_token' => $tok );
		if ( ! empty( $post['images'] ) ) {
			$body['media_type'] = 'IMAGE';
			$body['image_url']  = $this->media_url( $post['images'][0] );
		} else {
			$body['media_type'] = 'TEXT';
		}
		$r = $this->http( 'POST', $base . '/threads', $body );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( ! empty( $post['images'] ) ) {
			sleep( 3 ); // Threads recommande d'attendre que l'image soit traitée.
		}
		$p = $this->http( 'POST', $base . '/threads_publish', array( 'creation_id' => $r['json']['id'], 'access_token' => $tok ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$id   = $p['json']['id'];
		$link = $this->http( 'GET', self::API . rawurlencode( $id ) . '?fields=permalink&access_token=' . rawurlencode( $tok ) );
		return array( 'remote_id' => $id, 'url' => ! is_wp_error( $link ) && ! empty( $link['json']['permalink'] ) ? $link['json']['permalink'] : '' );
	}

	public function metrics( array $account, $remote_id ) {
		$r = $this->http( 'GET', self::API . rawurlencode( $remote_id ) . '/insights?metric=views,likes,replies,reposts,quotes&access_token=' . rawurlencode( $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$v = array();
		foreach ( (array) ( $r['json']['data'] ?? array() ) as $m ) {
			$v[ $m['name'] ] = isset( $m['values'][0]['value'] ) ? (int) $m['values'][0]['value'] : ( isset( $m['total_value']['value'] ) ? (int) $m['total_value']['value'] : 0 );
		}
		return array(
			'views'    => (int) ( $v['views'] ?? 0 ),
			'likes'    => (int) ( $v['likes'] ?? 0 ),
			'comments' => (int) ( $v['replies'] ?? 0 ),
			'shares'   => (int) ( $v['reposts'] ?? 0 ) + (int) ( $v['quotes'] ?? 0 ),
		);
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', self::API . rawurlencode( $account['remote_id'] ) . '/threads_insights?metric=followers_count&access_token=' . rawurlencode( $account['tokens']['access_token'] ) );
		if ( is_wp_error( $r ) || empty( $r['json']['data'][0] ) ) {
			return -1;
		}
		$m = $r['json']['data'][0];
		return isset( $m['total_value']['value'] ) ? (int) $m['total_value']['value'] : -1;
	}
}
