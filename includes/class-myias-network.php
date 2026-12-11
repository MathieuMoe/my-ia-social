<?php
/**
 * Réseaux sociaux : registre et classe de base des connecteurs.
 *
 * Chaque connecteur sait publier un message, lire ses statistiques et le nombre d'abonnés du compte.
 * Connexion : « relay » = bouton Connecter (OAuth via mam-com.com), « fields » = identifiants saisis
 * (Bluesky, Mastodon, Telegram, Discord : aucune application à faire valider).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class MYIAS_Network {

	/** Identifiant technique (facebook, instagram…). */
	public $id = '';
	/** Nom affiché. */
	public $label = '';
	/** Couleur de la marque, pour l'interface. */
	public $color = '#64748b';
	/** Longueur maximale du texte (caractères). */
	public $limit = 2000;
	/** Le réseau exige-t-il une image (image) ou une vidéo (video) ? */
	public $needs = '';
	/** Les liens du texte sont-ils cliquables ? (Instagram : non → « lien en bio »). */
	public $clickable_links = true;
	/** Nombre de mots-clés (#) conseillé. */
	public $hashtags = 3;
	/** relay | fields */
	public $connect = 'relay';
	/** Meilleurs moments de publication par défaut (jours 1-7, heures locales). */
	public $best = array( array( 2, 12 ), array( 4, 18 ) );
	/** Conseils de ton pour l'IA. */
	public $style = '';
	/** Ce que le réseau mesure. */
	public $measures = array( 'likes', 'comments', 'shares' );

	/** Champs à saisir (connexion « fields »). */
	public function fields() {
		return array();
	}

	/**
	 * Vérifie des identifiants saisis et renvoie le compte à enregistrer.
	 *
	 * @return array|WP_Error array(kind, name, remote_id, avatar, tokens, followers)
	 */
	public function verify( array $input ) {
		return new WP_Error( 'myias_connect', 'Ce réseau se connecte avec le bouton « Connecter ».' );
	}

	/**
	 * Publie un message.
	 *
	 * @param array $account compte (avec tokens déchiffrés)
	 * @param array $post    array(text, link, images (chemins ou URL), video (chemin), title)
	 * @return array|WP_Error array(remote_id, url)
	 */
	abstract public function publish( array $account, array $post );

	/**
	 * Statistiques d'un message publié.
	 *
	 * @return array|WP_Error clés : impressions, reach, likes, comments, shares, saves, clicks, views
	 */
	public function metrics( array $account, $remote_id ) {
		return array();
	}

	/**
	 * Commentaires et mentions reçus (messagerie).
	 *
	 * @param array $posts publications récentes de ce compte (remote_id, id)
	 * @return array|WP_Error liste de array(remote_id, parent, post_id, kind, author, author_id, text, at, data)
	 */
	public function inbox( array $account, array $posts ) {
		return new WP_Error( 'myias_inbox', $this->label . ' : messagerie non prise en charge.' );
	}

	/** Répond à un message reçu. @return true|WP_Error */
	public function reply( array $account, array $msg, $text ) {
		return new WP_Error( 'myias_inbox', $this->label . ' : réponse non prise en charge.' );
	}

	/** Masque un commentaire (Facebook, Instagram). @return true|WP_Error */
	public function hide( array $account, array $msg ) {
		return new WP_Error( 'myias_inbox', $this->label . ' : impossible de masquer un commentaire.' );
	}

	/** Nombre d'abonnés du compte (-1 si inconnu). */
	public function followers( array $account ) {
		return -1;
	}

	/* ------------------------------------------------------------------ HTTP */

	/** Adresse d'API (modifiable pour les tests : filtre myias_api_url). */
	protected function url( $url ) {
		return apply_filters( 'myias_api_url', $url, $this->id );
	}

	/**
	 * Appel HTTP JSON.
	 *
	 * @return array|WP_Error array(code, json, headers, body)
	 */
	protected function http( $method, $url, $body = null, array $headers = array(), $timeout = 30 ) {
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => $headers + array( 'Accept' => 'application/json', 'User-Agent' => 'MyIASocial/' . MYIAS_VERSION . '; ' . home_url() ),
		);
		if ( null !== $body ) {
			if ( is_array( $body ) && ( ! isset( $headers['Content-Type'] ) || false !== strpos( $headers['Content-Type'], 'json' ) ) ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body']                    = wp_json_encode( $body );
			} else {
				$args['body'] = $body;
			}
		}
		$res = wp_remote_request( $this->url( $url ), $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'myias_network', $this->label . ' injoignable : ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$json = json_decode( $raw, true );
		$out  = array( 'code' => $code, 'json' => is_array( $json ) ? $json : array(), 'headers' => wp_remote_retrieve_headers( $res ), 'body' => $raw );
		if ( $code >= 400 ) {
			return new WP_Error( $code === 401 || $code === 403 ? 'myias_auth' : 'myias_api', $this->label . ' : ' . $this->api_message( $out ), $out );
		}
		return $out;
	}

	/** Message d'erreur lisible d'une réponse d'API. */
	protected function api_message( array $r ) {
		$j = $r['json'];
		foreach ( array( array( 'error', 'message' ), array( 'error_description' ), array( 'message' ), array( 'detail' ), array( 'error', 'error_user_msg' ), array( 'description' ), array( 'title' ), array( 'error' ) ) as $path ) {
			$v = $j;
			foreach ( $path as $p ) {
				$v = is_array( $v ) && isset( $v[ $p ] ) ? $v[ $p ] : null;
			}
			if ( is_string( $v ) && '' !== $v ) {
				return $v;
			}
		}
		return 'erreur HTTP ' . $r['code'];
	}

	/** Envoi multipart (téléversement d'image). */
	protected function multipart( $url, array $fields, array $files, array $headers = array() ) {
		$boundary = 'myias' . wp_generate_password( 16, false );
		$body     = '';
		foreach ( $fields as $k => $v ) {
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
		}
		foreach ( $files as $k => $f ) {
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$k\"; filename=\"" . basename( $f['name'] ) . "\"\r\nContent-Type: " . $f['type'] . "\r\n\r\n" . $f['data'] . "\r\n";
		}
		$body .= "--$boundary--\r\n";
		return $this->http( 'POST', $url, $body, $headers + array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ), 120 );
	}

	/**
	 * Contenu d'une image : depuis la médiathèque (chemin local) ou une adresse.
	 *
	 * @return array|WP_Error array(name, type, data, url)
	 */
	protected function media_file( $src ) {
		$path = '';
		$url  = '';
		if ( is_numeric( $src ) ) {
			$path = (string) get_attached_file( (int) $src );
			$url  = (string) wp_get_attachment_url( (int) $src );
		} elseif ( is_string( $src ) && 0 === strpos( $src, '/' ) && is_file( $src ) ) {
			$path = $src;
		} else {
			$url = (string) $src;
		}
		if ( $path && is_readable( $path ) ) {
			$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$type = wp_check_filetype( $path );
			return array( 'name' => basename( $path ), 'type' => $type['type'] ? $type['type'] : 'application/octet-stream', 'data' => $data, 'url' => $url, 'path' => $path );
		}
		if ( $url ) {
			$r = wp_remote_get( $url, array( 'timeout' => 60 ) );
			if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
				return new WP_Error( 'myias_media', 'Image introuvable : ' . $url );
			}
			$type = (string) wp_remote_retrieve_header( $r, 'content-type' );
			return array( 'name' => basename( wp_parse_url( $url, PHP_URL_PATH ) ), 'type' => $type ? $type : 'image/jpeg', 'data' => wp_remote_retrieve_body( $r ), 'url' => $url, 'path' => '' );
		}
		return new WP_Error( 'myias_media', 'Image introuvable.' );
	}

	/** Adresse publique d'une image (pour les réseaux qui vont la chercher eux-mêmes). */
	protected function media_url( $src ) {
		if ( is_numeric( $src ) ) {
			return (string) wp_get_attachment_url( (int) $src );
		}
		return (string) $src;
	}

	/** Texte coupé à la limite du réseau, sans couper un mot. */
	public function fit( $text ) {
		$text = trim( (string) $text );
		if ( mb_strlen( $text ) <= $this->limit ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $this->limit - 1 );
		$sp  = mb_strrpos( $cut, ' ' );
		return rtrim( $sp > $this->limit * 0.7 ? mb_substr( $cut, 0, $sp ) : $cut ) . '…';
	}

	/** Texte + lien (si les liens sont cliquables et que le lien n'est pas déjà dans le texte). */
	protected function text_with_link( array $post ) {
		$text = (string) $post['text'];
		$link = (string) $post['link'];
		if ( $link && $this->clickable_links && false === strpos( $text, $link ) ) {
			$text = rtrim( $text ) . "\n\n" . $link;
		}
		return $text;
	}
}

/**
 * Registre des réseaux.
 */
class MYIAS_Networks {

	private static $list = null;

	/** @return MYIAS_Network[] */
	public static function all() {
		if ( null === self::$list ) {
			self::$list = array();
			foreach ( array( 'Facebook', 'Instagram', 'Threads', 'Linkedin', 'Google', 'Pinterest', 'X', 'Tiktok', 'Youtube', 'Bluesky', 'Mastodon', 'Telegram', 'Discord' ) as $c ) {
				$class = 'MYIAS_Net_' . $c;
				if ( class_exists( $class ) ) {
					$n                      = new $class();
					self::$list[ $n->id ] = $n;
				}
			}
			self::$list = apply_filters( 'myias_networks', self::$list );
		}
		return self::$list;
	}

	/** @return MYIAS_Network|null */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Pastille ronde avec l'initiale du réseau. */
	public static function badge( $id, $size = 22 ) {
		$n = self::get( $id );
		if ( ! $n ) {
			return '';
		}
		$letters = array( 'facebook' => 'f', 'instagram' => 'IG', 'threads' => '@', 'linkedin' => 'in', 'google' => 'G', 'pinterest' => 'P', 'x' => 'X', 'tiktok' => '♪', 'youtube' => '▶', 'bluesky' => '🦋', 'mastodon' => 'M', 'telegram' => '✈', 'discord' => 'D' );
		$l       = isset( $letters[ $id ] ) ? $letters[ $id ] : strtoupper( substr( $id, 0, 1 ) );
		return '<span class="myias-badge" style="background:' . esc_attr( $n->color ) . ';width:' . (int) $size . 'px;height:' . (int) $size . 'px;font-size:' . max( 9, (int) ( $size * 0.45 ) ) . 'px" title="' . esc_attr( $n->label ) . '">' . esc_html( $l ) . '</span>';
	}
}
