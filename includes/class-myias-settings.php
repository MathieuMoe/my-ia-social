<?php
/**
 * Réglages de MyIASocial : une option unique, secrets chiffrés (clés d'IA, licence, jetons des réseaux).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Settings {

	/** Réglages par défaut. */
	public static function defaults() {
		return array(
			// IA.
			'provider_chain'   => array( 'gemini' ),
			'ai_mode'          => 'chain',
			'temperature'      => 0.7,
			'max_tokens'       => 4096,
			'custom_base'      => '',
			'img_provider'     => 'auto',
			// Marque et ton.
			'brand_name'       => '',
			'brand_about'      => '',
			'brand_audience'   => '',
			'brand_tone'       => 'chaleureux',
			'brand_emojis'     => 'peu',
			'brand_hashtags'   => '',
			'brand_avoid'      => '',
			'brand_cta'        => '',
			'seo_keywords'     => '',
			'geo_questions'    => '',
			'geo_competitors'  => '',
			'geo_aliases'      => '',
			'brand_language'   => '',
			'brand_country'    => 'FR',
			'brand_sector'     => '',
			// Automatisations.
			'auto_draft_post'    => 1,
			'auto_draft_product' => 1,
			'auto_publish'       => 0,
			'auto_networks'      => array(),
			'recycle'            => 0,
			'recycle_days'       => 60,
			'track_links'        => 1,
			'link_base'          => 'go',
			'attribution_days'   => 30,
			'hourly_rate'        => 35,
			'youtube_privacy'    => 'public',
			'report_email'       => '',
			'report_weekly'      => 1,
			'slots'              => array(),
			'timezone_note'      => '',
		);
	}

	/** Réglages contenant un secret (chiffré en base). */
	public static function is_secret( $key ) {
		return in_array( $key, array( 'license_key', 'site_secret' ), true ) || '_key' === substr( $key, -4 ) || 0 === strpos( $key, 'tok_' );
	}

	public static function all() {
		$v = get_option( MYIAS_OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		$d = self::defaults();
		if ( array_key_exists( $key, $d ) ) {
			return $d[ $key ];
		}
		return $default;
	}

	/** Valeur d'un secret, déchiffrée. */
	public static function secret( $key ) {
		$v = (string) self::get( $key, '' );
		return '' === $v ? '' : self::decrypt( $v );
	}

	/** Met à jour plusieurs réglages ; les secrets sont chiffrés. */
	public static function update( array $values ) {
		$all = self::all();
		foreach ( $values as $k => $v ) {
			if ( self::is_secret( $k ) && is_string( $v ) ) {
				$v = '' === $v ? '' : self::encrypt( $v );
			}
			$all[ $k ] = $v;
		}
		update_option( MYIAS_OPTION, $all, false );
	}

	/** Secret propre à ce site (identifie le site auprès du relais mam-com.com). */
	public static function site_secret() {
		$s = self::secret( 'site_secret' );
		if ( '' === $s ) {
			$s = wp_generate_password( 48, false, false );
			self::update( array( 'site_secret' => $s ) );
		}
		return $s;
	}

	private static function crypt_key() {
		$salt = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' ) . 'myiasocial';
		return hash( 'sha256', $salt, true );
	}

	public static function encrypt( $plain ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'b64:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$c   = openssl_encrypt( $plain, 'aes-256-gcm', self::crypt_key(), OPENSSL_RAW_DATA, $iv, $tag );
		return 'v1:' . base64_encode( $iv . $tag . $c ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			return (string) base64_decode( substr( $stored, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		}
		if ( 0 !== strpos( $stored, 'v1:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return $stored;
		}
		$raw = base64_decode( substr( $stored, 3 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( strlen( $raw ) < 29 ) {
			return '';
		}
		$p = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::crypt_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $p ? '' : $p;
	}

	/** Chiffre un tableau (jetons d'un compte réseau). */
	public static function seal( array $data ) {
		return self::encrypt( wp_json_encode( $data ) );
	}

	public static function unseal( $stored ) {
		$d = json_decode( self::decrypt( (string) $stored ), true );
		return is_array( $d ) ? $d : array();
	}
}
