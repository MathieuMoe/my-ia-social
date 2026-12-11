<?php
/**
 * Langues (Pro) : une langue par compte (page Facebook FR, page EN…), traduction d'une publication par l'IA vers
 * les comptes d'une autre langue, avec le lien vers la page traduite (Polylang ou WPML) quand elle existe.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Lang {

	const OPTION = 'myias_acc_lang';
	const NAMES  = array( 'fr' => 'français', 'en' => 'anglais', 'es' => 'espagnol', 'de' => 'allemand', 'it' => 'italien', 'pt' => 'portugais', 'nl' => 'néerlandais', 'ca' => 'catalan', 'pl' => 'polonais', 'ja' => 'japonais', 'zh' => 'chinois', 'ar' => 'arabe' );

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_filter( 'myias_admin_pages', function ( $p ) {
			$p[] = 'lang';
			return $p;
		} );
		add_action( 'myias_page_lang', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_myias_lang', array( __CLASS__, 'post' ) );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			if ( 'license' === $k ) {
				$out['lang'] = array( 'Langues', 'dashicons-translation', 'Configurer', 'Une langue par compte, et la traduction de vos publications vers les comptes des autres langues.' );
			}
			$out[ $k ] = $v;
		}
		return $out + array( 'lang' => array( 'Langues', 'dashicons-translation', 'Configurer', 'Langues des comptes.' ) );
	}

	public static function plugin() {
		if ( function_exists( 'pll_languages_list' ) ) {
			return 'Polylang';
		}
		return has_filter( 'wpml_active_languages' ) ? 'WPML' : '';
	}

	public static function site_default() {
		if ( function_exists( 'pll_default_language' ) && pll_default_language() ) {
			return (string) pll_default_language();
		}
		$w = apply_filters( 'wpml_default_language', null );
		return $w ? substr( (string) $w, 0, 5 ) : substr( get_locale(), 0, 2 );
	}

	/** Langues disponibles (Polylang, WPML, ou liste saisie). */
	public static function available() {
		$out = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$out = (array) pll_languages_list( array( 'fields' => 'slug' ) );
		} else {
			$w = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $w ) && $w ) {
				$out = array_keys( $w );
			} else {
				$out = array_filter( array_map( 'sanitize_key', preg_split( '/[\s,;]+/', (string) MYIAS_Settings::get( 'lang_list', '' ) ) ) );
			}
		}
		array_unshift( $out, self::site_default() );
		return array_values( array_unique( array_filter( $out ) ) );
	}

	public static function name( $code ) {
		return self::NAMES[ substr( $code, 0, 2 ) ] ?? $code;
	}

	public static function map() {
		$m = get_option( self::OPTION, array() );
		return is_array( $m ) ? $m : array();
	}

	public static function of( $account_id ) {
		$m = self::map();
		return isset( $m[ (int) $account_id ] ) ? $m[ (int) $account_id ] : self::site_default();
	}

	/** Plusieurs langues réellement utilisées par les comptes ? */
	public static function active() {
		return MYIAS_Plan::can( 'agents' ) && count( array_unique( array_map( array( __CLASS__, 'of' ), wp_list_pluck( MYIAS_Accounts::all(), 'id' ) ) ) ) > 1;
	}

	/** Comptes de la langue principale seulement. */
	public static function main_accounts( array $accounts ) {
		if ( ! self::active() ) {
			return $accounts;
		}
		$def = self::site_default();
		return array_filter( $accounts, function ( $net, $id ) use ( $def ) {
			return self::of( $id ) === $def;
		}, ARRAY_FILTER_USE_BOTH );
	}

	/** Contenu traduit (Polylang, WPML), ou 0. */
	public static function translated_id( $id, $lang ) {
		if ( ! $id ) {
			return 0;
		}
		if ( function_exists( 'pll_get_post' ) ) {
			return (int) pll_get_post( $id, $lang );
		}
		$t = apply_filters( 'wpml_object_id', $id, get_post_type( $id ), false, $lang );
		return $t && (int) $t !== (int) $id ? (int) $t : 0;
	}

	/**
	 * Traduit une publication vers les comptes du même réseau dans la langue demandée (brouillons).
	 *
	 * @return array|WP_Error ids créés
	 */
	public static function translate( $post_id, $lang ) {
		$p = MYIAS_Posts::get( $post_id );
		if ( ! $p ) {
			return new WP_Error( 'myias', 'Publication introuvable.' );
		}
		$lang = sanitize_key( $lang );
		$targets = array();
		foreach ( MYIAS_Accounts::all( $p['network'] ) as $a ) {
			if ( self::of( $a['id'] ) === $lang && (int) $a['id'] !== (int) $p['account_id'] ) {
				$targets[] = (int) $a['id'];
			}
		}
		$net = MYIAS_Networks::get( $p['network'] );
		if ( ! $targets ) {
			return new WP_Error( 'myias', sprintf( 'Aucun compte %s en %s : indiquez la langue des comptes ci-dessous.', $net ? $net->label : $p['network'], self::name( $lang ) ) );
		}
		$j = MYIAS_Studio::ask_json(
			'Tu traduis une publication de réseau social en ' . self::name( $lang ) . ', comme un rédacteur natif : naturel, même ton, mêmes émojis, mots-clés (#) adaptés à la langue. N’ajoute ni ne retire aucune information (prix, dates, promotions). '
			. ( $net && $net->limit ? 'Au plus ' . $net->limit . ' caractères. ' : '' ) . 'Format : {"text":"…","title":"…","alt":"…"}',
			"Texte :\n" . $p['content'] . "\n\nTitre : " . ( $p['media']['title'] ?? '' ) . "\nTexte alternatif de l’image : " . ( $p['media']['alt'] ?? '' )
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		if ( empty( $j['text'] ) || ! is_string( $j['text'] ) ) {
			return new WP_Error( 'myias', 'Traduction vide : réessayez.' );
		}
		$src  = self::translated_id( (int) $p['source_id'], $lang );
		$link = (string) $p['link'];
		if ( $src ) {
			$link = get_permalink( $src );
		} elseif ( $link && function_exists( 'url_to_postid' ) && ( $lid = (int) url_to_postid( $link ) ) && ( $tid = self::translated_id( $lid, $lang ) ) ) {
			$link = get_permalink( $tid );
		}
		return MYIAS_Posts::create(
			array(
				'accounts'    => $targets,
				'texts'       => array( 'all' => sanitize_textarea_field( $j['text'] ) ),
				'media'       => $p['media'],
				'title'       => is_string( $j['title'] ?? null ) ? sanitize_text_field( $j['title'] ) : '',
				'alt'         => is_string( $j['alt'] ?? null ) ? sanitize_text_field( $j['alt'] ) : '',
				'link'        => $link,
				'source_type' => (string) $p['source_type'],
				'source_id'   => $src ? $src : (int) $p['source_id'],
				'goal'        => (string) $p['goal'],
				'campaign_id' => (int) $p['campaign_id'],
				'when'        => 'draft',
				'ai'          => 1,
			)
		);
	}

	/** Après des brouillons dans la langue principale : versions pour les autres langues (si activé). */
	public static function fan_out( array $ids ) {
		if ( ! self::active() || ! MYIAS_Settings::get( 'lang_auto', 0 ) ) {
			return array();
		}
		$def = self::site_default();
		$out = array();
		foreach ( $ids as $id ) {
			foreach ( self::available() as $l ) {
				if ( $l === $def ) {
					continue;
				}
				$r = self::translate( $id, $l );
				if ( ! is_wp_error( $r ) ) {
					$out = array_merge( $out, $r );
				}
			}
		}
		return $out;
	}

	public static function post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_lang' );
		$msg = '';
		if ( ! empty( $_POST['translate'] ) ) {
			list( $id, $l ) = array_pad( explode( ':', sanitize_text_field( wp_unslash( $_POST['translate'] ) ) ), 2, '' );
			$r              = MYIAS_Plan::can( 'agents' ) ? self::translate( (int) $id, $l ) : new WP_Error( 'myias', 'MyIASocial Pro.' );
			$msg            = is_wp_error( $r ) ? $r->get_error_message() : count( $r ) . ' brouillon(s) en ' . self::name( $l ) . ' créé(s) dans Publications.';
		} else {
			$map = array();
			foreach ( isset( $_POST['acc'] ) && is_array( $_POST['acc'] ) ? wp_unslash( $_POST['acc'] ) : array() as $aid => $l ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$map[ (int) $aid ] = sanitize_key( (string) $l );
			}
			update_option( self::OPTION, $map, false );
			MYIAS_Settings::update( array( 'lang_auto' => empty( $_POST['lang_auto'] ) ? 0 : 1, 'lang_list' => isset( $_POST['lang_list'] ) ? sanitize_text_field( wp_unslash( $_POST['lang_list'] ) ) : '' ) );
			$msg = 'Langues enregistrées.';
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( 'lang' ) ) );
		exit;
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'agents' ) ) {
			echo MYIAS_Plan::lock( 'Publications multilingues' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$langs = self::available();
		$pl    = self::plugin();
		$form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_lang', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_lang">';
		echo $form . '<section class="myias-card"><h3>Langue de chaque compte</h3><p class="myias-muted">' . ( $pl ? esc_html( $pl ) . ' détecté : les liens mènent à la page traduite quand elle existe.' : 'Sans Polylang ni WPML, indiquez vos langues : les liens restent ceux de la page d’origine.' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $pl ) {
			echo '<p><label>Langues utilisées <input type="text" name="lang_list" value="' . esc_attr( MYIAS_Settings::get( 'lang_list', '' ) ) . '" placeholder="fr, en, es"></label></p>';
		}
		echo '<table class="widefat striped myias-table"><tbody>';
		foreach ( MYIAS_Accounts::all() as $a ) {
			echo '<tr><td>' . MYIAS_Networks::badge( $a['network'], 18 ) . ' ' . esc_html( $a['name'] ) . '</td><td><select name="acc[' . (int) $a['id'] . ']">'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $langs as $l ) {
				echo '<option value="' . esc_attr( $l ) . '"' . selected( self::of( $a['id'] ), $l, false ) . '>' . esc_html( ucfirst( self::name( $l ) ) ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table><label class="myias-check"><input type="checkbox" name="lang_auto" value="1"' . checked( (int) MYIAS_Settings::get( 'lang_auto', 0 ), 1, false ) . '> Les agents et les tendances préparent aussi les versions traduites (brouillons)</label><p><button class="button button-primary">Enregistrer</button></p></section></form>';
		if ( count( $langs ) < 2 ) {
			return;
		}
		$def  = self::site_default();
		$rows = MYIAS_Posts::query( array( 'status' => array( 'draft', 'scheduled' ), 'limit' => 40 ) );
		echo $form . '<section class="myias-card"><h3>Traduire une publication</h3><ul class="myias-list">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $rows as $p ) {
			if ( self::of( $p['account_id'] ) !== $def ) {
				continue;
			}
			echo '<li>' . MYIAS_Networks::badge( $p['network'] ) . ' <span>' . esc_html( wp_trim_words( $p['content'], 16 ) ) . ' <small class="myias-muted">' . esc_html( 'scheduled' === $p['status'] ? MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'j M H:i' ) : 'brouillon' ) . '</small></span> '; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $langs as $l ) {
				if ( $l !== $def ) {
					echo '<button class="button button-small" name="translate" value="' . (int) $p['id'] . ':' . esc_attr( $l ) . '">' . esc_html( strtoupper( $l ) ) . '</button> ';
				}
			}
			echo '</li>';
		}
		echo '</ul></section></form>';
	}
}
