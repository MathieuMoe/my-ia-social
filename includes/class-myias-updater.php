<?php
/**
 * Mises à jour automatiques affichées dans Extensions, comme pour un plugin officiel.
 *
 * Deux sources :
 * - « licence » (par défaut) : le serveur de licences fournit la dernière version ; le téléchargement
 *   n'est autorisé que si la licence est valide et activée sur ce site ;
 * - « github » (mode développeur) : releases d'un dépôt GitHub, si un dépôt est renseigné dans Outils
 *   et qu'aucune clé de licence n'est enregistrée.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Updater {

	const CACHE = 'myias_update_info';
	const SLUG  = 'myiasocial';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'http_request_args', array( __CLASS__, 'auth' ), 10, 2 );
		add_action( 'in_plugin_update_message-' . plugin_basename( MYIAS_FILE ), array( __CLASS__, 'update_message' ), 10, 2 );
		add_action( 'upgrader_process_complete', function ( $upgrader = null, $extra = array() ) {
			delete_site_transient( self::CACHE );
			// Après la mise à jour de MyIASocial, WordPress télécharge aussi les traductions en attente
			// des autres extensions (ex. Elementor Pro, Divi). Si l'une d'elles est refusée (« Unauthorized »,
			// licence expirée), l'échec s'affiche sous MyIASocial alors que sa mise à jour a réussi.
			// Ces traductions seront installées plus tard par WordPress, sans erreur sous notre extension.
			$file    = plugin_basename( MYIAS_FILE );
			$plugins = array();
			if ( is_array( $extra ) && isset( $extra['type'] ) && 'plugin' === $extra['type'] ) {
				$plugins = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			}
			if ( in_array( $file, $plugins, true ) ) {
				remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );
			}
		}, 10, 2 );
		// Sans clic : dès qu'un administrateur ouvre Extensions, Mises à jour ou le Tableau de bord,
		// la dernière version est vérifiée (Extensions et Mises à jour : à chaque ouverture, au plus une fois par minute) et annoncée tout de suite.
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 4 );
		foreach ( array( 'load-plugins.php', 'load-update-core.php', 'load-index.php' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'auto_refresh' ) );
		}
	}

	public static function source() {
		if ( MYIAS_License::key() ) {
			return 'licence';
		}
		return self::repo() ? 'github' : 'licence';
	}

	public static function repo() {
		$r = trim( (string) MYIAS_Settings::get( 'update_repo', '' ) );
		return preg_match( '#^[\w.-]+/[\w.-]+$#', $r ) ? $r : '';
	}

	private static function token() {
		if ( defined( 'MYIAS_GITHUB_TOKEN' ) && MYIAS_GITHUB_TOKEN ) {
			return MYIAS_GITHUB_TOKEN;
		}
		return MYIAS_Settings::secret( 'update_token' );
	}

	/** Dernière version : array(version, package, url, notes, date…) ou null. */
	public static function latest( $force = false ) {
		$cached = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached ? $cached : null;
		}
		$source = self::source();
		$error  = '';
		if ( 'github' === $source ) {
			$info  = self::github();
			$error = self::$gh_error;
		} else {
			$info  = MYIAS_License::check();
			$error = MYIAS_License::$last_error;
			// Serveur de licences indisponible et dépôt GitHub renseigné : on se rabat sur GitHub.
			if ( ! $info && self::repo() ) {
				$gh = self::github();
				if ( $gh ) {
					$info   = $gh;
					$source = 'github';
					$error  = '';
				}
			}
		}
		update_option( 'myias_update_diag', array(
			'time'    => time(),
			'source'  => $source,
			'version' => $info && ! empty( $info['version'] ) ? $info['version'] : '',
			'package' => $info && ! empty( $info['package'] ),
			'error'   => $info ? '' : ( $error ? $error : ( 'github' === $source ? 'Aucune release trouvée sur GitHub.' : 'Aucune version publiée sur le serveur de licences.' ) ),
		), false );
		if ( null === $info ) {
			// Source injoignable : nouvel essai dans une heure.
			set_site_transient( self::CACHE, array(), HOUR_IN_SECONDS );
			return null;
		}
		set_site_transient( self::CACHE, $info, HOUR_IN_SECONDS );
		return $info ? $info : null;
	}

	/**
	 * Téléchargement de la mise à jour : si le lien est refusé (lien expiré, ancien lien en cache,
	 * source de secours invalide), on redemande un lien neuf au serveur et on réessaie, sans erreur pour l'utilisateur.
	 */
	public static function pre_download( $reply, $package, $upgrader, $hook_extra = array() ) {
		if ( false !== $reply || empty( $hook_extra['plugin'] ) || plugin_basename( MYIAS_FILE ) !== $hook_extra['plugin'] ) {
			return $reply;
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = $package ? download_url( $package, 300 ) : new WP_Error( 'myias_no_package', '' );
		if ( ! is_wp_error( $file ) ) {
			return $file;
		}
		$first = $file;
		// Lien neuf : d'abord le serveur de licences, puis GitHub si un dépôt est configuré.
		delete_site_transient( self::CACHE );
		$info = self::latest( true );
		if ( $info && ! empty( $info['package'] ) && $info['package'] !== $package ) {
			$file = download_url( $info['package'], 300 );
			if ( ! is_wp_error( $file ) ) {
				return $file;
			}
		}
		$msg = $first->get_error_message();
		if ( '' === $msg || false !== stripos( $msg, 'unauthorized' ) || false !== stripos( $msg, 'forbidden' ) ) {
			$msg = 'téléchargement refusé. Vérifiez que la licence est active dans MyIASocial → Réglages → Licence, puis réessayez.';
		}
		return new WP_Error( 'myias_download', 'MyIASocial : ' . $msg );
	}

	/** Vérification légère à l'ouverture des pages d'administration (au plus toutes les 10 minutes). */
	public static function auto_refresh() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		// Extensions et Mises à jour : vérification à chaque ouverture (au plus une fois par minute),
		// pour qu'une version publiée apparaisse tout de suite. Tableau de bord : toutes les 10 minutes.
		$screen = current_filter();
		$delay  = ( 'load-index.php' === $screen ) ? 10 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS;
		$d      = self::diag();
		self::refresh( empty( $d['time'] ) || (int) $d['time'] < time() - $delay );
	}

	/**
	 * Met à jour la seule entrée de MyIASocial dans la liste des mises à jour de WordPress,
	 * sans relancer la vérification de toutes les extensions.
	 */
	public static function refresh( $force = false ) {
		$info = self::latest( $force );
		$t    = get_site_transient( 'update_plugins' );
		if ( ! is_object( $t ) ) {
			$t = new stdClass();
		}
		$file = plugin_basename( MYIAS_FILE );
		if ( ! isset( $t->response ) || ! is_array( $t->response ) ) {
			$t->response = array();
		}
		if ( ! isset( $t->no_update ) || ! is_array( $t->no_update ) ) {
			$t->no_update = array();
		}
		$item = (object) array(
			'id'          => self::SLUG,
			'slug'        => self::SLUG,
			'plugin'      => $file,
			'new_version' => $info && ! empty( $info['version'] ) ? $info['version'] : MYIAS_VERSION,
			'package'     => $info ? (string) ( $info['package'] ?? '' ) : '',
			'url'         => $info ? (string) ( $info['url'] ?? '' ) : '',
			'tested'      => $info ? (string) ( $info['tested'] ?? '' ) : '',
			'requires'    => $info ? (string) ( $info['requires'] ?? '' ) : '',
			'requires_php' => $info ? (string) ( $info['requires_php'] ?? '' ) : '',
		);
		if ( $info && ! empty( $info['version'] ) && version_compare( $info['version'], MYIAS_VERSION, '>' ) ) {
			$t->response[ $file ] = $item;
			unset( $t->no_update[ $file ] );
		} else {
			unset( $t->response[ $file ] );
			$t->no_update[ $file ] = $item; // Permet aussi le lien « Activer les mises à jour auto ».
		}
		set_site_transient( 'update_plugins', $t );
	}

	/** Diagnostic de la dernière recherche de mise à jour. */
	public static function diag() {
		$d = get_option( 'myias_update_diag', array() );
		return is_array( $d ) ? $d : array();
	}

	private static $gh_error = '';

	private static function github() {
		$headers = array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'myiasocial' );
		if ( self::token() ) {
			$headers['Authorization'] = 'Bearer ' . self::token();
		}
		self::$gh_error = '';
		$res     = wp_remote_get( 'https://api.github.com/repos/' . self::repo() . '/releases/latest', array( 'timeout' => 15, 'headers' => $headers ) );
		if ( is_wp_error( $res ) ) {
			self::$gh_error = 'GitHub injoignable : ' . $res->get_error_message();
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			self::$gh_error = 404 === $code ? 'GitHub : dépôt ou release introuvable (dépôt privé sans jeton d’accès valide, ou aucune release publiée).' : ( 401 === $code ? 'GitHub : jeton d’accès refusé (expiré ou révoqué).' : 'GitHub : erreur HTTP ' . $code . '.' );
			return null;
		}
		$j   = json_decode( wp_remote_retrieve_body( $res ), true );
		$pkg = '';
		foreach ( (array) ( $j['assets'] ?? array() ) as $a ) {
			if ( isset( $a['name'] ) && preg_match( '/\.zip$/i', $a['name'] ) ) {
				// Avec un jeton (dépôt privé), on passe par l'API ; sinon le lien public.
				$pkg = self::token() ? $a['url'] : $a['browser_download_url'];
				break;
			}
		}
		return array(
			'version' => ltrim( (string) ( $j['tag_name'] ?? '' ), 'vV' ),
			'package' => $pkg,
			'url'     => (string) ( $j['html_url'] ?? '' ),
			'notes'   => (string) ( $j['body'] ?? '' ),
			'date'    => (string) ( $j['published_at'] ?? '' ),
		);
	}

	public static function check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		$info = self::latest();
		$file = plugin_basename( MYIAS_FILE );
		if ( $info && ! empty( $info['version'] ) && version_compare( $info['version'], MYIAS_VERSION, '>' ) ) {
			// Sans licence valide, la mise à jour est annoncée mais le téléchargement reste indisponible.
			$transient->response[ $file ] = (object) array(
				'id'           => self::SLUG,
				'slug'         => self::SLUG,
				'plugin'       => $file,
				'new_version'  => $info['version'],
				'package'      => (string) $info['package'],
				'url'          => (string) $info['url'],
				'tested'       => (string) ( $info['tested'] ?? '' ),
				'requires'     => (string) ( $info['requires'] ?? '' ),
				'requires_php' => (string) ( $info['requires_php'] ?? '' ),
			);
		} elseif ( isset( $transient->response[ $file ] ) ) {
			unset( $transient->response[ $file ] );
		}
		return $transient;
	}

	public static function update_message( $plugin_data, $response ) {
		if ( empty( $response->package ) ) {
			echo ' <strong>' . esc_html( 'Activez votre licence MyIASocial pour installer cette mise à jour :' ) . '</strong> <a href="' . esc_url( MYIAS_Admin::url( 'license' ) ) . '">' . esc_html( 'Gérer la licence' ) . '</a>';
		}
	}

	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$info = self::latest();
		if ( ! $info ) {
			return $res;
		}
		$notes = (string) $info['notes'];
		return (object) array(
			'name'          => 'MyIASocial',
			'slug'          => self::SLUG,
			'version'       => $info['version'],
			'author'        => 'Mathieu Moe',
			'homepage'      => $info['url'],
			'last_updated'  => $info['date'],
			'requires'      => (string) ( $info['requires'] ?? '' ),
			'tested'        => (string) ( $info['tested'] ?? '' ),
			'requires_php'  => (string) ( $info['requires_php'] ?? '' ),
			'download_link' => $info['package'],
			'sections'      => array( 'changelog' => $notes ? wpautop( esc_html( $notes ) ) : 'Correctifs et améliorations.' ),
		);
	}

	/** Jeton GitHub pour les dépôts privés (mode développeur uniquement). */
	public static function auth( $args, $url ) {
		if ( ! self::repo() ) {
			return $args;
		}
		$token = self::token();
		if ( $token && false !== strpos( $url, 'api.github.com/repos/' . self::repo() ) ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
			if ( false !== strpos( $url, '/releases/assets/' ) ) {
				$args['headers']['Accept'] = 'application/octet-stream';
			}
		}
		return $args;
	}
}
