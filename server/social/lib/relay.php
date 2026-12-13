<?php
/**
 * MyIASocial — outils du relais : stockage temporaire, chiffrement, HTTP, réponses.
 */

defined( 'MYIAS_RELAY' ) || exit;

final class Relay {

	/** @var array */
	public static $cfg = array();

	public static function cfg( $key, $default = null ) {
		return array_key_exists( $key, self::$cfg ) ? self::$cfg[ $key ] : $default;
	}

	/* ------------------------------------------------------------ Réponses */

	public static function json( array $data, $code = 200 ) {
		http_response_code( $code );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		echo json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	public static function fail( $message, $code = 400 ) {
		self::json( array( 'ok' => false, 'message' => $message ), $code );
	}

	/** Page d'erreur lisible pour l'utilisateur (connexion dans le navigateur). */
	public static function page( $title, $message, $code = 400 ) {
		http_response_code( $code );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		$e = function ( $s ) {
			return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
		};
		echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e( $title ) . '</title>'
			. '<style>body{font:16px/1.5 system-ui,sans-serif;background:#f5f3ff;color:#1e1b4b;display:grid;place-items:center;min-height:100vh;margin:0}main{background:#fff;padding:32px 36px;border-radius:14px;max-width:520px;box-shadow:0 8px 30px rgba(76,29,149,.12)}h1{font-size:20px;margin:0 0 8px;color:#6d28d9}</style>'
			. '</head><body><main><h1>' . $e( $title ) . '</h1><p>' . $e( $message ) . '</p><p><a href="javascript:history.back()">Retour</a></p></main></body></html>';
		exit;
	}

	public static function redirect( $url ) {
		header( 'Cache-Control: no-store' );
		header( 'Location: ' . $url, true, 302 );
		exit;
	}

	public static function add_query( $url, array $args ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/* ------------------------------------------------------------ Stockage */

	private static function path( $bucket, $key ) {
		$dir = rtrim( (string) self::cfg( 'data_dir' ), '/\\' ) . '/' . $bucket;
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0700, true ); // phpcs:ignore
		}
		return $dir . '/' . hash( 'sha256', $key ) . '.json';
	}

	public static function put( $bucket, $key, array $value, $ttl = 600 ) {
		$value['_exp'] = $ttl ? time() + $ttl : 0;
		$data          = self::encrypt( json_encode( $value ) );
		return false !== file_put_contents( self::path( $bucket, $key ), $data, LOCK_EX );
	}

	public static function get( $bucket, $key ) {
		$f = self::path( $bucket, $key );
		if ( ! is_file( $f ) ) {
			return null;
		}
		$v = json_decode( (string) self::decrypt( (string) file_get_contents( $f ) ), true );
		if ( ! is_array( $v ) || ( $v['_exp'] && $v['_exp'] < time() ) ) {
			@unlink( $f ); // phpcs:ignore
			return null;
		}
		unset( $v['_exp'] );
		return $v;
	}

	/** Lecture unique : la valeur est effacée aussitôt lue. */
	public static function take( $bucket, $key ) {
		$v = self::get( $bucket, $key );
		@unlink( self::path( $bucket, $key ) ); // phpcs:ignore
		return $v;
	}

	/** Nettoyage occasionnel des fichiers expirés. */
	public static function gc() {
		if ( mt_rand( 1, 50 ) !== 1 ) {
			return;
		}
		foreach ( array( 'pending', 'codes', 'rate' ) as $b ) {
			foreach ( (array) glob( rtrim( (string) self::cfg( 'data_dir' ), '/\\' ) . '/' . $b . '/*.json' ) as $f ) {
				if ( filemtime( $f ) < time() - 7200 ) {
					@unlink( $f ); // phpcs:ignore
				}
			}
		}
	}

	/** Limite de requêtes par IP et par heure. */
	public static function throttle( $what ) {
		$max = (int) self::cfg( 'rate_limit', 30 );
		if ( $max <= 0 ) {
			return;
		}
		$key = $what . '|' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) . '|' . gmdate( 'YmdH' );
		$v   = self::get( 'rate', $key );
		$n   = (int) ( $v['n'] ?? 0 ) + 1;
		self::put( 'rate', $key, array( 'n' => $n ), 3700 );
		if ( $n > $max ) {
			self::page( 'Trop de tentatives', 'Trop de connexions depuis votre adresse. Réessayez dans une heure.', 429 );
		}
	}

	/* ------------------------------------------------------------ Chiffrement */

	private static function key() {
		$k = (string) self::cfg( 'store_key' );
		if ( ! preg_match( '/^[0-9a-f]{64}$/i', $k ) ) {
			self::fail( 'Relais mal configuré (store_key).', 500 );
		}
		return hex2bin( $k );
	}

	public static function encrypt( $plain ) {
		$iv  = random_bytes( 12 );
		$tag = '';
		$c   = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return base64_encode( $iv . $tag . $c );
	}

	public static function decrypt( $data ) {
		$raw = base64_decode( $data, true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$p = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $p ? '' : $p;
	}

	public static function token( $len = 32 ) {
		return rtrim( strtr( base64_encode( random_bytes( $len ) ), '+/', '-_' ), '=' );
	}

	/* ------------------------------------------------------------ HTTP sortant */

	public static function url( $url ) {
		foreach ( (array) self::cfg( 'rewrite', array() ) as $from => $to ) {
			if ( 0 === strpos( $url, $from ) ) {
				return $to . substr( $url, strlen( $from ) );
			}
		}
		return $url;
	}

	/**
	 * Requête vers l'API d'un réseau.
	 *
	 * @param string            $method GET|POST.
	 * @param string            $url    Adresse.
	 * @param array|string|null $body   Formulaire (tableau) ou JSON (chaîne).
	 * @param array             $headers En-têtes « Nom: valeur ».
	 * @return array{code:int,json:mixed,body:string}
	 */
	public static function http( $method, $url, $body = null, array $headers = array() ) {
		$ch = curl_init( self::url( $url ) );
		$h  = array_merge( array( 'Accept: application/json', 'User-Agent: MyIASocial-Relay/1.0' ), $headers );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 30,
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
			)
		);
		if ( null !== $body ) {
			if ( is_array( $body ) ) {
				$body = http_build_query( $body, '', '&' );
				$h[]  = 'Content-Type: application/x-www-form-urlencoded';
			}
			curl_setopt( $ch, CURLOPT_POSTFIELDS, $body );
		}
		curl_setopt( $ch, CURLOPT_HTTPHEADER, $h );
		$res  = curl_exec( $ch );
		$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		$err  = curl_error( $ch );
		curl_close( $ch );
		if ( false === $res ) {
			throw new RuntimeException( 'Réseau injoignable : ' . $err );
		}
		return array( 'code' => $code, 'json' => json_decode( (string) $res, true ), 'body' => (string) $res );
	}

	/** Comme http(), mais lève une erreur lisible si la réponse n'est pas un succès. */
	public static function api( $method, $url, $body = null, array $headers = array() ) {
		$r = self::http( $method, $url, $body, $headers );
		if ( $r['code'] < 200 || $r['code'] >= 300 || ! is_array( $r['json'] ) ) {
			throw new RuntimeException( self::api_error( $r ) );
		}
		return $r['json'];
	}

	public static function api_error( array $r ) {
		$j = is_array( $r['json'] ) ? $r['json'] : array();
		$m = $j['error_description'] ?? ( $j['error']['message'] ?? ( $j['message'] ?? ( $j['error']['code'] ?? ( is_string( $j['error'] ?? null ) ? $j['error'] : '' ) ) ) );
		if ( ! $m && ! empty( $j['detail'] ) ) {
			$m = $j['detail'];
		}
		$code = is_string( $j['error'] ?? null ) && $j['error'] !== $m ? ' ' . $j['error'] : '';
		return 'Réponse du réseau (HTTP ' . $r['code'] . $code . ')' . ( $m ? ' : ' . ( is_string( $m ) ? $m : json_encode( $m ) ) : '' );
	}

	public static function basic( $id, $secret ) {
		return 'Authorization: Basic ' . base64_encode( $id . ':' . $secret );
	}

	/* ------------------------------------------------------------ Sécurité */

	/** Hôte public uniquement (pas d'adresse locale ou privée) : renvoie l'IP à utiliser. */
	public static function public_ip( $host ) {
		$ips = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : (array) @gethostbynamel( $host ); // phpcs:ignore
		foreach ( $ips as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return $ip;
			}
		}
		return '';
	}

	public static function host( $url ) {
		return strtolower( (string) parse_url( (string) $url, PHP_URL_HOST ) );
	}
}
