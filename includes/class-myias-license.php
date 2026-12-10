<?php
/**
 * Licence : activation sur le serveur de licences et vérification quotidienne.
 * Une licence valide et activée sur ce site donne accès aux mises à jour automatiques.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_License {

	const PRODUCT = 'myiasocial';
	const STATE   = 'myias_license';
	const SERVER  = 'https://licences.mam-com.com';

	public static function init() {
		add_action( 'myias_license_check', array( __CLASS__, 'check' ) );
		if ( ! wp_next_scheduled( 'myias_license_check' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'myias_license_check' );
		}
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function server() {
		$s = defined( 'MYIAS_LICENSE_SERVER' ) && MYIAS_LICENSE_SERVER ? MYIAS_LICENSE_SERVER : self::SERVER;
		return untrailingslashit( esc_url_raw( $s ) );
	}

	public static function key() {
		return strtoupper( trim( (string) MYIAS_Settings::secret( 'license_key' ) ) );
	}

	/** Clé masquée pour l'affichage : MYIA-XXXXX-•••••-•••••-KTEDD. */
	public static function masked() {
		$k = self::key();
		$p = explode( '-', $k );
		if ( count( $p ) < 4 ) {
			return $k ? substr( $k, 0, 4 ) . '••••' : '';
		}
		$last = count( $p ) - 1;
		foreach ( $p as $i => $part ) {
			if ( $i > 1 && $i < $last ) {
				$p[ $i ] = str_repeat( '•', strlen( $part ) );
			}
		}
		return implode( '-', $p );
	}

	/**
	 * Formule débloquée par la licence, d'après le texte « plan » du serveur :
	 * premium, business (ou agence), sinon pro. « free » sans licence valide.
	 */
	public static function tier_of( $plan ) {
		$p = strtolower( remove_accents( (string) $plan ) );
		if ( false !== strpos( $p, 'premium' ) ) {
			return 'premium';
		}
		if ( false !== strpos( $p, 'business' ) || false !== strpos( $p, 'agence' ) ) {
			return 'business';
		}
		return 'pro';
	}

	/** Nom affiché de la formule. $from_state : d'après l'état enregistré (juste après une activation). */
	public static function tier_label( $from_state = false ) {
		$t = defined( 'MYIAS_TIER' ) ? MYIAS_TIER : 'free';
		if ( $from_state ) {
			$s = self::state();
			$t = self::is_valid() ? self::tier_of( isset( $s['plan'] ) ? $s['plan'] : '' ) : 'free';
		}
		$l = array( 'free' => 'Gratuite', 'pro' => 'Pro', 'business' => 'Business', 'premium' => 'Premium' );
		return isset( $l[ $t ] ) ? $l[ $t ] : 'Pro';
	}

	public static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function is_valid() {
		$s = self::state();
		return self::key() && ! empty( $s['valid'] );
	}

	private static function payload( $key ) {
		return array(
			'key'      => $key,
			'site_url' => home_url( '/' ),
			'product'  => self::PRODUCT,
			'version'  => MYIAS_VERSION,
			'wp'       => get_bloginfo( 'version' ),
			'php'      => PHP_VERSION,
		);
	}

	/** Appel au serveur : tableau JSON décodé ou WP_Error. */
	/** Dernière erreur de communication (diagnostic des mises à jour). */
	public static $last_error = '';

	private static function request( $endpoint, array $body, $method = 'POST' ) {
		self::$last_error = '';
		$url  = self::server() . '/api/' . $endpoint;
		$args = array(
			'timeout' => 15,
			'headers' => array( 'Accept' => 'application/json', 'User-Agent' => 'myiasocial/' . MYIAS_VERSION . '; ' . home_url() ),
		);
		if ( 'GET' === $method ) {
			$res = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $body ), $url ), $args );
		} else {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
			$res                             = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $res ) ) {
			self::$last_error = 'Serveur de licences injoignable : ' . $res->get_error_message();
			return new WP_Error( 'myias_license_network', self::$last_error );
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) ) {
			self::$last_error = 'Réponse inattendue du serveur de licences (HTTP ' . (int) wp_remote_retrieve_response_code( $res ) . ') : le serveur n’est peut-être pas encore installé.';
			return new WP_Error( 'myias_license_http', self::$last_error );
		}
		return $json;
	}

	private static function save_state( array $licence, $error = '' ) {
		$keep  = array( 'status', 'valid', 'message', 'plan', 'customer', 'expires_at', 'max_sites', 'sites_used', 'site_active' );
		$state = array_intersect_key( $licence, array_flip( $keep ) );
		$state['checked'] = time();
		$state['error']   = $error;
		update_option( self::STATE, $state, false );
		return $state;
	}

	/** Mise à jour disponible renvoyée par le serveur → format du gestionnaire de mises à jour. */
	public static function normalize_update( $u ) {
		if ( ! is_array( $u ) || empty( $u['version'] ) ) {
			return array();
		}
		return array(
			'version'      => (string) $u['version'],
			'package'      => isset( $u['package'] ) ? esc_url_raw( (string) $u['package'] ) : '',
			'url'          => isset( $u['homepage'] ) ? (string) $u['homepage'] : '',
			'notes'        => isset( $u['changelog'] ) ? (string) $u['changelog'] : '',
			'date'         => isset( $u['date'] ) ? (string) $u['date'] : '',
			'requires'     => isset( $u['requires_wp'] ) ? (string) $u['requires_wp'] : '',
			'tested'       => isset( $u['tested'] ) ? (string) $u['tested'] : '',
			'requires_php' => isset( $u['requires_php'] ) ? (string) $u['requires_php'] : '',
		);
	}

	/** Active la clé sur ce site. Retourne true ou WP_Error. */
	public static function activate( $key ) {
		$key = strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $key ) );
		if ( strlen( $key ) < 10 ) {
			return new WP_Error( 'myias_license_empty', 'Collez votre clé de licence.' );
		}
		$r = self::request( 'activate', self::payload( $key ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( empty( $r['ok'] ) ) {
			return new WP_Error( 'myias_license_refused', isset( $r['message'] ) ? (string) $r['message'] : 'Activation refusée.' );
		}
		MYIAS_Settings::update( array( 'license_key' => $key ) );
		self::save_state( (array) $r['licence'] );
		set_site_transient( MYIAS_Updater::CACHE, self::normalize_update( isset( $r['update'] ) ? $r['update'] : null ), 6 * HOUR_IN_SECONDS );
		delete_site_transient( 'update_plugins' );
		return true;
	}

	/** Libère la licence pour l'utiliser sur un autre site. */
	public static function deactivate() {
		$key = self::key();
		if ( $key ) {
			self::request( 'deactivate', self::payload( $key ) );
		}
		MYIAS_Settings::update( array( 'license_key' => '' ) );
		delete_option( self::STATE );
		delete_site_transient( MYIAS_Updater::CACHE );
		delete_site_transient( 'update_plugins' );
		return true;
	}

	/**
	 * Vérifie la licence et récupère la dernière version.
	 * Retourne les infos de mise à jour (tableau, éventuellement vide) ou null si le serveur est injoignable.
	 */
	public static function check() {
		$key = self::key();
		if ( ! $key ) {
			$r = self::request( 'info', array( 'product' => self::PRODUCT ), 'GET' );
			return is_wp_error( $r ) || empty( $r['ok'] ) ? null : self::normalize_update( isset( $r['update'] ) ? $r['update'] : null );
		}
		$r = self::request( 'check', self::payload( $key ) );
		if ( is_wp_error( $r ) ) {
			// Serveur injoignable : on garde le dernier état connu.
			$s          = self::state();
			$s['error'] = $r->get_error_message();
			update_option( self::STATE, $s, false );
			return null;
		}
		if ( empty( $r['ok'] ) ) {
			self::save_state( array( 'status' => isset( $r['error'] ) ? $r['error'] : 'invalid', 'valid' => false, 'message' => isset( $r['message'] ) ? $r['message'] : '' ) );
			return array();
		}
		self::save_state( (array) $r['licence'] );
		return self::normalize_update( isset( $r['update'] ) ? $r['update'] : null );
	}

	/** Rappel discret sur la page Extensions et dans le plugin quand aucune licence n'est active. */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || self::is_valid() || 'github' === MYIAS_Updater::source() ) {
			return;
		}
		// Formule gratuite sans clé : pas de rappel insistant (l'onglet Licence et la carte « Formule Pro » suffisent).
		if ( ! self::key() ) {
			return;
		}
		// Pas pendant la mise en route : la priorité est de connecter l'IA.
		if ( ( isset( $_GET['page'] ) && 'myia-setup' === $_GET['page'] ) || ! MYIAS_AI::chain( true ) ) { // phpcs:ignore
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'plugins' !== $screen->id && false === strpos( (string) $screen->id, 'myiasocial' ) ) ) {
			return;
		}
		if ( isset( $_GET['page'] ) && 'myiasocial-license' === $_GET['page'] ) { // phpcs:ignore
			return;
		}
		$s   = self::state();
		$msg = self::key() && ! empty( $s['message'] ) ? $s['message'] : 'Activez votre licence pour recevoir les mises à jour et les nouveautés.';
		echo '<div class="notice notice-warning"><p><strong>MyIASocial :</strong> ' . esc_html( $msg ) . ' <a href="' . esc_url( MYIAS_Admin::url( 'license' ) ) . '">Gérer la licence</a></p></div>';
	}
}
