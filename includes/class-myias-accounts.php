<?php
/**
 * Comptes connectés et relais de connexion mam-com.com.
 *
 * Le relais évite à chaque site de créer et faire valider ses propres applications Meta, LinkedIn, Google,
 * Pinterest, X et TikTok : MAM-COM les fait valider une fois, le site clique « Connecter ».
 * Protocole :
 *  1. le site ouvre SERVEUR/social/connect?network=…&state=…&sid=sha256(secret du site)&return=…&key=licence ;
 *  2. après l'autorisation, le serveur revient sur le site avec ?state=…&code=… (code à usage unique, 5 min) ;
 *  3. le site échange le code contre les comptes et jetons : POST SERVEUR/social/token {code, secret} ;
 *  4. jetons expirés : POST SERVEUR/social/refresh {network, refresh_token, secret} (le serveur garde les secrets d'application).
 * Aucun jeton ne passe dans une adresse ; ils sont chiffrés en base sur le site.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Accounts {

	/** Comptes connectés (sans jetons). */
	public static function all( $network = '' ) {
		global $wpdb;
		$t = MYIAS_DB::t( 'accounts' );
		if ( $network ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE network = %s ORDER BY name", $network ), ARRAY_A ); // phpcs:ignore WordPress.DB
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM $t ORDER BY network, name", ARRAY_A ); // phpcs:ignore WordPress.DB
		}
		$rows = (array) $rows;
		foreach ( $rows as &$r ) {
			unset( $r['tokens'] );
			$r['data'] = json_decode( (string) $r['data'], true ) ?: array();
		}
		unset( $r );
		return (array) $rows;
	}

	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . MYIAS_DB::t( 'accounts' ) ); // phpcs:ignore WordPress.DB
	}

	/** Compte complet, jetons déchiffrés. */
	public static function get( $id ) {
		$r = MYIAS_DB::row( 'accounts', $id );
		if ( ! $r ) {
			return null;
		}
		$r['tokens'] = MYIAS_Settings::unseal( $r['tokens'] );
		$r['data']   = json_decode( (string) $r['data'], true ) ?: array();
		return $r;
	}

	/** Ajoute ou met à jour un compte (même réseau + même identifiant distant). */
	public static function save( $network, array $a ) {
		global $wpdb;
		$t   = MYIAS_DB::t( 'accounts' );
		$row = array(
			'network'      => $network,
			'kind'         => (string) ( $a['kind'] ?? '' ),
			'name'         => mb_substr( (string) ( $a['name'] ?? $network ), 0, 190 ),
			'remote_id'    => (string) ( $a['remote_id'] ?? '' ),
			'avatar'       => esc_url_raw( (string) ( $a['avatar'] ?? '' ) ),
			'tokens'       => MYIAS_Settings::seal( (array) ( $a['tokens'] ?? array() ) ),
			'status'       => 'ok',
			'followers'    => isset( $a['followers'] ) ? (int) $a['followers'] : -1,
			'data'         => wp_json_encode( (array) ( $a['data'] ?? array() ) ),
			'expires_at'   => ! empty( $a['tokens']['expires_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $a['tokens']['expires_at'] ) : null,
			'connected_at' => MYIAS_DB::now(),
		);
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE network = %s AND remote_id = %s", $network, $row['remote_id'] ) ); // phpcs:ignore WordPress.DB
		if ( $id ) {
			MYIAS_DB::update( 'accounts', $row, $id );
			return $id;
		}
		if ( ! MYIAS_Plan::can_add_account() ) {
			return new WP_Error( 'myias_limit', sprintf( 'La formule gratuite permet %d comptes connectés. Passez à MyIASocial Pro pour en connecter davantage.', MYIAS_Plan::FREE_ACCOUNTS ) );
		}
		return MYIAS_DB::insert( 'accounts', $row );
	}

	public static function remove( $id ) {
		return MYIAS_DB::delete( 'accounts', $id );
	}

	public static function set_status( $id, $status ) {
		MYIAS_DB::update( 'accounts', array( 'status' => $status ), $id );
	}

	/**
	 * Compte prêt à l'emploi : jetons rafraîchis s'ils expirent dans moins de 10 minutes.
	 *
	 * @return array|WP_Error
	 */
	public static function ready( $id ) {
		$a = self::get( $id );
		if ( ! $a ) {
			return new WP_Error( 'myias_account', 'Compte introuvable (déconnecté ?).' );
		}
		$t = $a['tokens'];
		if ( ! empty( $t['refresh_token'] ) && ! empty( $t['expires_at'] ) && (int) $t['expires_at'] < time() + 600 ) {
			$new = MYIAS_Relay::refresh( $a['network'], $t );
			if ( is_wp_error( $new ) ) {
				self::set_status( $id, 'expired' );
				return new WP_Error( 'myias_auth', MYIAS_Networks::get( $a['network'] )->label . ' : la connexion a expiré, reconnectez le compte. (' . $new->get_error_message() . ')' );
			}
			$a['tokens'] = array_merge( $t, $new );
			MYIAS_DB::update( 'accounts', array( 'tokens' => MYIAS_Settings::seal( $a['tokens'] ), 'expires_at' => ! empty( $new['expires_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $new['expires_at'] ) : null, 'status' => 'ok' ), $id );
		}
		return $a;
	}
}

class MYIAS_Relay {

	const SERVER = 'https://licences.mam-com.com';

	public static function init() {
		add_action( 'admin_post_myias_relay_back', array( __CLASS__, 'back' ) );
	}

	public static function server() {
		$s = defined( 'MYIAS_RELAY_SERVER' ) && MYIAS_RELAY_SERVER ? MYIAS_RELAY_SERVER : (string) MYIAS_Settings::get( 'relay_server', '' );
		$s = $s ? $s : self::SERVER;
		return untrailingslashit( esc_url_raw( $s ) );
	}

	/**
	 * État du service de connexion : array(ok, networks: id => bool, error). Mis en cache 10 min (2 min en cas d'échec).
	 */
	public static function status( $fresh = false ) {
		$k = 'myias_relay_status';
		$c = $fresh ? false : get_transient( $k );
		if ( is_array( $c ) ) {
			return $c;
		}
		$r    = wp_remote_get( self::server() . '/social/status', array( 'timeout' => 8 ) );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		$j    = is_wp_error( $r ) ? null : json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( is_array( $j ) && ! empty( $j['ok'] ) && isset( $j['networks'] ) && is_array( $j['networks'] ) ) {
			$out = array( 'ok' => true, 'networks' => array_map( 'boolval', $j['networks'] ), 'error' => '' );
		} else {
			$out = array( 'ok' => false, 'networks' => array(), 'error' => is_wp_error( $r ) ? $r->get_error_message() : ( 404 === $code ? 'service non installé, erreur 404' : 'réponse inattendue, HTTP ' . $code ) );
		}
		set_transient( $k, $out, $out['ok'] ? 10 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** Adresse « Connecter » d'un réseau. */
	public static function connect_url( $network, $from = '' ) {
		$state = wp_generate_password( 24, false );
		set_transient( 'myias_state_' . $state, array( 'network' => $network, 'user' => get_current_user_id(), 'from' => sanitize_key( $from ) ), 20 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'network' => rawurlencode( $network ),
				'state'   => $state,
				'sid'     => hash( 'sha256', MYIAS_Settings::site_secret() ),
				'site'    => rawurlencode( home_url( '/' ) ),
				'return'  => rawurlencode( admin_url( 'admin-post.php?action=myias_relay_back' ) ),
				// La clé de licence n'est envoyée qu'à mam-com.com, jamais à un autre serveur.
				'key'     => self::SERVER === self::server() ? rawurlencode( MYIAS_License::key() ) : '',
				'v'       => MYIAS_VERSION,
				'lang'    => substr( get_user_locale(), 0, 2 ),
			),
			self::server() . '/social/connect'
		);
	}

	/** Retour du relais après l'autorisation. */
	public static function back() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';   // phpcs:ignore WordPress.Security.NonceVerification
		$err   = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$saved = $state ? get_transient( 'myias_state_' . $state ) : false;
		delete_transient( 'myias_state_' . $state );
		$back = MYIAS_Admin::url( $saved && 'analytics' === ( $saved['network'] ?? '' ) ? 'analytics' : ( $saved && 'start' === ( $saved['from'] ?? '' ) ? 'start' : 'networks' ) );
		$net  = $saved ? (string) $saved['network'] : '';
		if ( ! $saved || (int) $saved['user'] !== get_current_user_id() ) {
			wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( 'Connexion expirée : recommencez.' ), $back ) );
			exit;
		}
		if ( $err || ! $code ) {
			wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( MYIAS_Help::friendly( $err ? $err : 'Connexion annulée.', $net, 'connect' ) ), $back ) );
			exit;
		}
		$r = self::post( 'token', array( 'code' => $code, 'secret' => MYIAS_Settings::site_secret(), 'network' => $saved['network'] ) );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( MYIAS_Help::friendly( $r->get_error_message(), $net, 'connect' ) ), $back ) );
			exit;
		}
		if ( 'analytics' === $saved['network'] ) {
			$acc = (array) ( $r['accounts'][0] ?? array() );
			if ( $acc ) {
				MYIAS_Analytics::save( $acc );
			}
			wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $acc ? 'Compte Google connecté.' : 'Aucune donnée Google trouvée.' ), MYIAS_Admin::url( 'analytics' ) ) );
			exit;
		}
		$n    = 0;
		$last = '';
		foreach ( (array) ( $r['accounts'] ?? array() ) as $acc ) {
			$id = MYIAS_Accounts::save( $saved['network'], (array) $acc );
			if ( is_wp_error( $id ) ) {
				$last = $id->get_error_message();
				break;
			}
			$n++;
		}
		$msg = $n ? sprintf( '%d compte(s) %s connecté(s).', $n, MYIAS_Networks::get( $saved['network'] )->label ) : MYIAS_Help::friendly( $last ? $last : 'Aucune page ou compte professionnel trouvé.', $net, 'connect' );
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), $back ) );
		exit;
	}

	/** Nouveaux jetons à partir du jeton de rafraîchissement. */
	public static function refresh( $network, array $tokens ) {
		$r = self::post( 'refresh', array( 'network' => $network, 'refresh_token' => $tokens['refresh_token'], 'secret' => MYIAS_Settings::site_secret() ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return (array) ( $r['tokens'] ?? array() );
	}

	/** TikTok va chercher les images sur un domaine vérifié : adresse servie par le relais. */
	public static function media_proxy( $url ) {
		$secret = MYIAS_Settings::site_secret();
		// Clé connue du seul relais (transmise lors de la première connexion), jamais présente dans l'adresse.
		$key = hash_hmac( 'sha256', 'media', $secret );
		return add_query_arg( array( 'u' => rawurlencode( $url ), 's' => hash_hmac( 'sha256', $url, $key ), 'sid' => hash( 'sha256', $secret ) ), self::server() . '/social/media' );
	}

	private static function post( $endpoint, array $body ) {
		$res = wp_remote_post(
			self::server() . '/social/' . $endpoint,
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'User-Agent' => 'MyIASocial/' . MYIAS_VERSION . '; ' . home_url() ),
				'body'    => wp_json_encode( $body + array( 'site' => home_url( '/' ) ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'myias_relay', 'Relais mam-com.com injoignable : ' . $res->get_error_message() );
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $j ) || empty( $j['ok'] ) ) {
			return new WP_Error( 'myias_relay', is_array( $j ) && ! empty( $j['message'] ) ? (string) $j['message'] : 'Réponse inattendue du relais (HTTP ' . (int) wp_remote_retrieve_response_code( $res ) . ').' );
		}
		return $j;
	}
}
