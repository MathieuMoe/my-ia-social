<?php
/**
 * Liens suivis et attribution des ventes.
 *
 * Chaque lien publié passe par une adresse courte du site (/go/CODE) : le clic est compté (sans cookie tiers,
 * adresse IP jamais stockée), puis le visiteur est redirigé avec les paramètres UTM. Un cookie propre au site
 * garde la source pendant la durée d'attribution : une commande WooCommerce ou un formulaire envoyé ensuite
 * est rattaché à la publication, au réseau et à la campagne.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Links {

	const COOKIE = 'myias_src';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', function ( $v ) {
			$v[] = 'myias_go';
			return $v;
		} );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'remember_utm' ), 2 );
		// Ventes WooCommerce.
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'order_cancelled' ) );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'order_cancelled' ) );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'order_cancelled' ) );
		// Prises de contact (formulaires).
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'lead' ) );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'lead' ) );
		add_action( 'gform_after_submission', array( __CLASS__, 'lead' ) );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'lead' ) );
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'lead' ) );
		add_action( 'myias_conversion', array( __CLASS__, 'custom' ), 10, 2 );
	}

	public static function base() {
		$b = sanitize_title( (string) MYIAS_Settings::get( 'link_base', 'go' ) );
		return $b ? $b : 'go';
	}

	public static function rewrite() {
		add_rewrite_rule( '^' . self::base() . '/([A-Za-z0-9]{4,16})/?$', 'index.php?myias_go=$matches[1]', 'top' );
	}

	public static function short_url( $code ) {
		return get_option( 'permalink_structure' ) ? home_url( '/' . self::base() . '/' . $code ) : add_query_arg( 'myias_go', $code, home_url( '/' ) );
	}

	/** Crée un lien suivi. */
	public static function make( $url, $post_id = 0, $network = '', $campaign_id = 0, $label = '' ) {
		$url = esc_url_raw( $url );
		if ( ! $url ) {
			return null;
		}
		for ( $i = 0; $i < 5; $i++ ) {
			$code = strtolower( wp_generate_password( 6, false, false ) );
			if ( ! MYIAS_DB::insert( 'links', array( 'code' => $code, 'url' => $url, 'post_id' => (int) $post_id, 'network' => $network, 'campaign_id' => (int) $campaign_id, 'label' => mb_substr( $label, 0, 190 ), 'created_at' => MYIAS_DB::now() ) ) ) {
				continue;
			}
			global $wpdb;
			return array( 'id' => (int) $wpdb->insert_id, 'code' => $code, 'url' => self::short_url( $code ) );
		}
		return null;
	}

	public static function by_code( $code ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MYIAS_DB::t( 'links' ) . ' WHERE code = %s', $code ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/** Robots et aperçus de liens : comptés à part. */
	private static function is_bot() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		return '' === $ua || (bool) preg_match( '/bot|crawl|spider|preview|facebookexternalhit|slurp|embed|whatsapp|telegram|discord|skype|linkedin|pinterest|tiktok|bsky|mastodon|curl|wget|python|headless/', $ua );
	}

	/** Visiteur anonyme : empreinte du jour, sans adresse IP stockée. */
	private static function visitor() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return substr( hash( 'sha256', gmdate( 'Y-m-d' ) . $ip . $ua . wp_salt( 'nonce' ) ), 0, 32 );
	}

	public static function redirect() {
		$code = get_query_var( 'myias_go' );
		if ( ! $code && isset( $_GET['myias_go'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$code = sanitize_text_field( wp_unslash( $_GET['myias_go'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! $code ) {
			return;
		}
		$l = self::by_code( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
		if ( ! $l ) {
			wp_safe_redirect( home_url( '/' ), 302 );
			exit;
		}
		if ( ! self::is_bot() ) {
			global $wpdb;
			$visitor = self::visitor();
			$t       = MYIAS_DB::t( 'clicks' );
			$dup     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE link_id = %d AND visitor = %s AND at > %s", $l['id'], $visitor, gmdate( 'Y-m-d H:i:s', time() - 1800 ) ) ); // phpcs:ignore WordPress.DB
			if ( ! $dup ) {
				$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST ) : '';
				$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
				MYIAS_DB::insert( 'clicks', array( 'link_id' => (int) $l['id'], 'at' => MYIAS_DB::now(), 'referrer' => mb_substr( $ref, 0, 190 ), 'visitor' => $visitor, 'device' => wp_is_mobile() ? 'mobile' : ( preg_match( '/tablet|ipad/i', $ua ) ? 'tablet' : 'desktop' ) ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . MYIAS_DB::t( 'links' ) . ' SET clicks = clicks + 1 WHERE id = %d', $l['id'] ) ); // phpcs:ignore WordPress.DB
			}
			self::set_source( array( 'l' => (int) $l['id'], 'p' => (int) $l['post_id'], 'n' => (string) $l['network'], 'c' => (int) $l['campaign_id'], 't' => time() ) );
		}
		$target = (string) $l['url'];
		// Paramètres UTM : seulement vers ce site, sans écraser ceux déjà présents.
		if ( wp_parse_url( $target, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) && false === strpos( $target, 'utm_source=' ) ) {
			$target = add_query_arg(
				array(
					'utm_source'   => rawurlencode( $l['network'] ? $l['network'] : 'social' ),
					'utm_medium'   => 'social',
					'utm_campaign' => rawurlencode( self::campaign_slug( (int) $l['campaign_id'] ) ),
					'utm_content'  => (int) $l['post_id'],
				),
				$target
			);
		}
		nocache_headers();
		wp_redirect( $target, 302, 'MyIASocial' ); // phpcs:ignore WordPress.Security.SafeRedirect -- lien créé par l'administrateur.
		exit;
	}

	private static function campaign_slug( $id ) {
		if ( $id ) {
			$c = MYIAS_DB::row( 'campaigns', $id );
			if ( $c ) {
				return sanitize_title( $c['name'] );
			}
		}
		return 'myiasocial';
	}

	private static function set_source( array $src ) {
		if ( headers_sent() ) {
			return;
		}
		$days = max( 1, (int) MYIAS_Settings::get( 'attribution_days', 30 ) );
		setcookie( self::COOKIE, base64_encode( wp_json_encode( $src ) ) . '.' . substr( hash_hmac( 'sha256', wp_json_encode( $src ), wp_salt( 'auth' ) ), 0, 16 ), time() + $days * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$_COOKIE[ self::COOKIE ] = base64_encode( wp_json_encode( $src ) ) . '.' . substr( hash_hmac( 'sha256', wp_json_encode( $src ), wp_salt( 'auth' ) ), 0, 16 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/** Visite arrivée par un lien UTM d'un réseau sans passer par /go/ (lien partagé à la main). */
	public static function remember_utm() {
		if ( empty( $_GET['utm_source'] ) || ! empty( $_COOKIE[ self::COOKIE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$s   = strtolower( sanitize_key( wp_unslash( $_GET['utm_source'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$map = array( 'fb' => 'facebook', 'ig' => 'instagram', 'twitter' => 'x', 'lnkd' => 'linkedin', 'gbp' => 'google', 'yt' => 'youtube' );
		$s   = isset( $map[ $s ] ) ? $map[ $s ] : $s;
		if ( MYIAS_Networks::get( $s ) ) {
			$src = array( 'l' => 0, 'p' => isset( $_GET['utm_content'] ) ? (int) $_GET['utm_content'] : 0, 'n' => $s, 'c' => 0, 't' => time() ); // phpcs:ignore WordPress.Security.NonceVerification
			// Visite venue de la boutique du réseau (flux catalogue).
			if ( isset( $_GET['utm_medium'] ) && 'catalogue' === $_GET['utm_medium'] ) { // phpcs:ignore WordPress.Security.NonceVerification
				$src['s'] = 1;
			}
			self::set_source( $src );
		}
	}

	/** Source mémorisée (cookie signé et encore valable), ou null. */
	public static function source() {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( ! $raw || false === strpos( $raw, '.' ) ) {
			return null;
		}
		list( $b64, $sig ) = explode( '.', $raw, 2 );
		$json              = (string) base64_decode( $b64 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! hash_equals( substr( hash_hmac( 'sha256', $json, wp_salt( 'auth' ) ), 0, 16 ), $sig ) ) {
			return null;
		}
		$src = json_decode( $json, true );
		if ( ! is_array( $src ) || (int) $src['t'] < time() - max( 1, (int) MYIAS_Settings::get( 'attribution_days', 30 ) ) * DAY_IN_SECONDS ) {
			return null;
		}
		return $src;
	}

	private static function record( $kind, $ref, $amount = 0, $currency = '', $source = '' ) {
		$src = self::source();
		if ( ! $src ) {
			return;
		}
		global $wpdb;
		$t = MYIAS_DB::t( 'conversions' );
		if ( $ref && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE kind = %s AND ref_id = %d", $kind, $ref ) ) ) { // phpcs:ignore WordPress.DB
			return;
		}
		MYIAS_DB::insert(
			'conversions',
			array(
				'kind'        => $kind,
				'ref_id'      => (int) $ref,
				'amount'      => (float) $amount,
				'currency'    => $currency,
				'link_id'     => (int) $src['l'],
				'post_id'     => (int) $src['p'],
				'network'     => (string) $src['n'],
				'campaign_id' => (int) $src['c'],
				'source'      => empty( $src['s'] ) ? $source : 'catalogue',
				'at'          => MYIAS_DB::now(),
			)
		);
	}

	/** Commande WooCommerce. */
	public static function order( $order ) {
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order );
		}
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_total' ) ) {
			return;
		}
		self::record( 'order', $order->get_id(), (float) $order->get_total() - (float) $order->get_total_tax() - (float) $order->get_shipping_total(), $order->get_currency(), 'woocommerce' );
	}

	public static function order_cancelled( $order_id ) {
		global $wpdb;
		$wpdb->delete( MYIAS_DB::t( 'conversions' ), array( 'kind' => 'order', 'ref_id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Formulaire envoyé (Contact Form 7, WPForms, Gravity Forms, Elementor, Fluent Forms). */
	public static function lead() {
		self::record( 'lead', 0, 0, '', current_filter() );
	}

	/** Conversion personnalisée : do_action( 'myias_conversion', 'inscription', 0 ). */
	public static function custom( $kind = 'goal', $amount = 0 ) {
		self::record( sanitize_key( $kind ), 0, (float) $amount, function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '', 'custom' );
	}

	/** Liens avec leurs clics (page Liens suivis). */
	public static function list_links( $limit = 100 ) {
		global $wpdb;
		$l = MYIAS_DB::t( 'links' );
		$c = MYIAS_DB::t( 'conversions' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.*, (SELECT COUNT(*) FROM $c WHERE link_id = l.id AND kind = 'order') orders, (SELECT COALESCE(SUM(amount),0) FROM $c WHERE link_id = l.id AND kind = 'order') revenue, (SELECT COUNT(*) FROM $c WHERE link_id = l.id AND kind <> 'order') leads FROM $l l ORDER BY l.id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}
}
