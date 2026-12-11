<?php
/**
 * Assistant de démarrage : une seule page qui enchaîne les étapes (IA, marque, réseaux, comptes, première
 * publication), chacune avec son action directe et son état. Ouvert automatiquement après la première activation.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Wizard {

	const DONE = 'myias_wizard_done';

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_filter( 'myias_admin_pages', function ( $p ) {
			$p[] = 'start';
			return $p;
		} );
		add_action( 'myias_page_start', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_myias_wizard', array( __CLASS__, 'post' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect' ) );
	}

	public static function done() {
		return (bool) get_option( self::DONE );
	}

	public static function pages( array $p ) {
		$item = array( 'Bien démarrer', 'dashicons-welcome-learn-more', self::done() ? 'Configurer' : 'Pilotage', 'Cinq étapes pour que MyIASocial publie pour vous : IA, marque, réseaux, comptes et première publication.' );
		if ( self::done() ) {
			return $p + array( 'start' => $item );
		}
		return array( 'start' => $item ) + $p;
	}

	/** Première activation : ouverture de l'assistant (une seule fois, sans gêner une activation groupée). */
	public static function redirect() {
		if ( ! get_option( 'myias_wizard_redirect' ) || wp_doing_ajax() || ! current_user_can( 'manage_options' ) || isset( $_GET['activate-multi'] ) || is_network_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		delete_option( 'myias_wizard_redirect' );
		if ( self::done() || MYIAS_Accounts::count() ) {
			return;
		}
		wp_safe_redirect( MYIAS_Admin::url( 'start' ) );
		exit;
	}

	/* ------------------------------------------------------------------ États */

	public static function steps() {
		$acc = MYIAS_Accounts::all();
		$ok  = array_filter( $acc, function ( $a ) {
			return 'ok' === $a['status'];
		} );
		return array(
			'ai'      => array( 'Connecter une IA', (bool) MYIAS_AI::chain( true ) ),
			'brand'   => array( 'Présenter votre marque', '' !== trim( (string) MYIAS_Settings::get( 'brand_about', '' ) ) ),
			'connect' => array( 'Connecter vos réseaux', (bool) $acc ),
			'pages'   => array( 'Vérifier vos pages et comptes', $acc && count( $ok ) === count( $acc ) ),
			'first'   => array( 'Préparer votre première publication', array_sum( MYIAS_Posts::counts() ) > 0 ),
		);
	}

	/* ------------------------------------------------------------------ Actions */

	public static function post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_wizard' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = '';
		$to  = MYIAS_Admin::url( 'start' );
		if ( 'ai' === $do ) {
			$id  = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
			$key = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';
			if ( ! MYIAS_AI::info( $id ) || '' === $key ) {
				$msg = 'Choisissez une IA et collez sa clé.';
			} else {
				$chain = array_values( array_diff( (array) MYIAS_Settings::get( 'provider_chain', array() ), array( $id ) ) );
				MYIAS_Settings::update( array( $id . '_key' => $key, 'provider_chain' => array_merge( array( $id ), $chain ) ) );
				$r   = MYIAS_AI::call( $id, 'Réponds seulement : OK', array( array( 'role' => 'user', 'content' => 'Test de connexion' ) ) );
				$msg = is_wp_error( $r ) ? 'Clé enregistrée, mais l’IA ne répond pas : ' . MYIAS_Help::friendly( $r->get_error_message() ) . ' Vérifiez la clé.' : MYIAS_AI::info( $id )['label'] . ' est connectée et répond.';
			}
		} elseif ( 'brand' === $do ) {
			$j = MYIAS_Studio::analyze_site();
			if ( is_wp_error( $j ) ) {
				$msg = $j->get_error_message();
			} else {
				$v = array();
				foreach ( array( 'brand_name', 'brand_sector', 'brand_hashtags', 'brand_cta', 'brand_avoid', 'brand_tone' ) as $k ) {
					if ( ! empty( $j[ $k ] ) && is_string( $j[ $k ] ) && '' === trim( (string) MYIAS_Settings::get( $k, '' ) ) ) {
						$v[ $k ] = sanitize_text_field( $j[ $k ] );
					}
				}
				foreach ( array( 'brand_about', 'brand_audience' ) as $k ) {
					if ( ! empty( $j[ $k ] ) && is_string( $j[ $k ] ) && '' === trim( (string) MYIAS_Settings::get( $k, '' ) ) ) {
						$v[ $k ] = sanitize_textarea_field( $j[ $k ] );
					}
				}
				if ( isset( $v['brand_tone'] ) && ! isset( MYIAS_Studio::TONES[ $v['brand_tone'] ] ) ) {
					unset( $v['brand_tone'] );
				}
				MYIAS_Settings::update( $v );
				update_option( 'myias_wizard_networks', array_slice( array_values( array_filter( (array) ( $j['networks'] ?? array() ), 'is_string' ) ), 0, 5 ), false );
				$msg = $v ? 'Profil de marque rempli d’après votre site : relisez-le quand vous voulez dans Marque et ton.' : 'Votre profil de marque était déjà rempli.';
			}
		} elseif ( 'first' === $do ) {
			$src = isset( $_POST['source'] ) ? (int) $_POST['source'] : 0;
			$p   = $src ? get_post( $src ) : null;
			$sub = $p ? html_entity_decode( get_the_title( $p ) ) : ( isset( $_POST['idea'] ) ? sanitize_text_field( wp_unslash( $_POST['idea'] ) ) : '' );
			$r   = '' !== $sub ? MYIAS_Trends::prepare( $sub, 'Première publication MyIASocial : présenter ' . ( $p ? 'ce contenu du site' : 'ce sujet' ) . ' de façon engageante.' ) : new WP_Error( 'myias', 'Choisissez un contenu ou écrivez une idée.' );
			if ( is_wp_error( $r ) ) {
				$msg = MYIAS_Help::friendly( $r->get_error_message() );
			} else {
				$msg = count( (array) $r ) . ' brouillon(s) prêt(s) : relisez-les, puis publiez ou programmez.';
				$to  = MYIAS_Admin::url( 'posts', array( 'status' => 'draft' ) );
			}
		} elseif ( 'finish' === $do ) {
			update_option( self::DONE, time(), false );
			$msg = 'C’est prêt ! Vous retrouverez l’assistant dans Configurer → Bien démarrer.';
			$to  = MYIAS_Admin::url( 'dashboard' );
		} elseif ( 'reopen' === $do ) {
			delete_option( self::DONE );
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), $to ) );
		exit;
	}

	private static function form( $do, $inner, $class = 'myias-inline' ) {
		return '<form method="post" class="' . esc_attr( $class ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_wizard', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_wizard"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $inner . '</form>';
	}

	/* ------------------------------------------------------------------ Page */

	public static function page() {
		$steps = self::steps();
		$done  = count( array_filter( wp_list_pluck( $steps, 1 ) ) );
		$cur   = '';
		foreach ( $steps as $k => $s ) {
			if ( ! $s[1] ) {
				$cur = $k;
				break;
			}
		}
		echo '<section class="myias-card myias-wiz-head"><div class="myias-row"><div><h3>' . ( $cur ? 'Encore ' . (int) ( count( $steps ) - $done ) . ' étape' . ( count( $steps ) - $done > 1 ? 's' : '' ) . ' et MyIASocial publie pour vous' : 'Tout est prêt !' ) . '</h3><p class="myias-muted">Chaque étape se fait ici, en quelques clics. Vous pouvez tout modifier plus tard.</p></div>'
			. ( $cur ? '' : self::form( 'finish', '<button class="button button-primary">Terminer</button>' ) ) . '</div>'
			. '<div class="myias-progress"><span style="width:' . (int) round( 100 * $done / count( $steps ) ) . '%"></span></div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput

		$n = 0;
		foreach ( $steps as $k => $s ) {
			$n++;
			$open = $k === $cur;
			echo '<section class="myias-card myias-wiz' . ( $s[1] ? ' is-done' : '' ) . ( $open ? ' is-current' : '' ) . '"><h3><span class="myias-wiz-n">' . ( $s[1] ? '✓' : (int) $n ) . '</span> ' . esc_html( $s[0] ) . '</h3>';
			call_user_func( array( __CLASS__, 'step_' . $k ), $s[1], $open );
			echo '</section>';
		}
		if ( $cur ) {
			echo '<p class="myias-muted">' . self::form( 'finish', '<button class="button-link">Passer l’assistant</button>' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	private static function step_ai( $ok, $open ) {
		$chain = MYIAS_AI::chain( true );
		if ( $ok ) {
			echo '<p>' . esc_html( implode( ', ', array_map( function ( $id ) {
				return MYIAS_AI::info( $id )['label'];
			}, $chain ) ) ) . ' rédige et conseille pour vous. <a href="' . esc_url( MYIAS_Admin::url( 'settings' ) ) . '">Modifier</a></p>';
			return;
		}
		echo '<p>L’IA écrit vos publications, répond aux commentaires et analyse vos résultats. <b>Google Gemini</b> et <b>Groq</b> sont gratuits : créez une clé en une minute, puis collez-la ici.</p>';
		$opts = '';
		$links = '';
		foreach ( MYIAS_AI::providers() as $id => $p ) {
			if ( 'custom' === $id || 'wpai' === $p['type'] ) {
				continue;
			}
			$opts .= '<option value="' . esc_attr( $id ) . '">' . esc_html( $p['label'] . ( $p['free'] ? ' — gratuit' : ' — payant' ) ) . '</option>';
			if ( in_array( $id, array( 'gemini', 'groq' ), true ) ) {
				$links .= '<a class="button" href="' . esc_url( $p['key_url'] ) . '" target="_blank" rel="noopener">Créer une clé ' . esc_html( strtok( $p['label'], ' ' ) === 'Google' ? 'Gemini' : 'Groq' ) . ' ↗</a> ';
			}
		}
		echo '<p>' . $links . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::form( 'ai', '<div class="myias-row2"><label>IA<select name="provider">' . $opts . '</select></label><label>Clé<input type="password" name="key" autocomplete="off" placeholder="Collez la clé ici"></label></div><p><button class="button button-primary">Connecter et tester</button> <small class="myias-muted">La clé est enregistrée chiffrée sur votre site.</small></p>', 'myias-form' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function step_brand( $ok, $open ) {
		if ( $ok ) {
			echo '<p>' . esc_html( wp_trim_words( (string) MYIAS_Settings::get( 'brand_about', '' ), 30 ) ) . ' <a href="' . esc_url( MYIAS_Admin::url( 'brand' ) ) . '">Modifier</a></p>';
			return;
		}
		echo '<p>Pour écrire comme vous, l’IA doit connaître votre activité, votre clientèle et votre ton. Elle peut tout remplir en lisant votre site.</p>';
		echo '<p>' . self::form( 'brand', '<button class="button button-primary"' . ( MYIAS_AI::chain( true ) ? '' : ' disabled title="Connectez d’abord une IA"' ) . '><span class="dashicons dashicons-superhero-alt"></span> Remplir avec l’IA d’après mon site</button>' ) . ' ou <a href="' . esc_url( MYIAS_Admin::url( 'brand' ) ) . '">le remplir moi-même</a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function step_connect( $ok, $open ) {
		$st   = MYIAS_Relay::status();
		$by   = array();
		foreach ( MYIAS_Accounts::all() as $a ) {
			$by[ $a['network'] ] = ( $by[ $a['network'] ] ?? 0 ) + 1;
		}
		$reco = (array) get_option( 'myias_wizard_networks', array() );
		if ( $reco ) {
			echo '<p class="myias-muted"><b>Conseillés pour votre activité :</b> ' . esc_html( implode( ' · ', $reco ) ) . '</p>';
		}
		echo '<div class="myias-wiz-nets">';
		foreach ( MYIAS_Networks::all() as $id => $n ) {
			$has = $by[ $id ] ?? 0;
			if ( 'relay' === $n->connect ) {
				$avail = $st['ok'] && ! empty( $st['networks'][ $id ] );
				$btn   = $avail ? '<a class="button' . ( $has ? '' : ' button-primary' ) . '" href="' . esc_url( MYIAS_Relay::connect_url( $id, 'start' ) ) . '">' . ( $has ? 'Ajouter' : 'Connecter' ) . '</a>' : '<span class="myias-muted">bientôt</span>';
			} else {
				$btn = '<a class="button" href="' . esc_url( MYIAS_Admin::url( 'networks' ) ) . '">' . ( $has ? 'Ajouter' : 'Connecter' ) . '</a>';
			}
			echo '<div class="myias-wiz-net' . ( $has ? ' is-on' : '' ) . '">' . MYIAS_Networks::badge( $id, 28 ) . '<b>' . esc_html( $n->label ) . '</b>' . ( $has ? '<small>' . (int) $has . ' compte' . ( $has > 1 ? 's' : '' ) . ' ✓</small>' : '' ) . $btn . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div><p class="myias-muted">Un clic ouvre la fenêtre du réseau : connectez-vous, acceptez, et vous revenez ici. Pour Facebook et Instagram, cliquez sur « Modifier les paramètres » dans la fenêtre Facebook pour choisir les Pages et comptes Instagram à relier.</p>';
	}

	private static function step_pages( $ok, $open ) {
		$acc = MYIAS_Accounts::all();
		if ( ! $acc ) {
			echo '<p class="myias-muted">Vos pages et comptes apparaîtront ici dès qu’un réseau sera connecté.</p>';
			return;
		}
		echo '<ul class="myias-wiz-acc">';
		foreach ( $acc as $a ) {
			$bad = 'ok' !== $a['status'];
			echo '<li>' . MYIAS_Networks::badge( $a['network'], 22 ) . ' <b>' . esc_html( $a['name'] ) . '</b> ' . ( $a['followers'] >= 0 ? '<small class="myias-muted">' . esc_html( number_format_i18n( $a['followers'] ) ) . ' abonnés</small> ' : '' ) . ( $bad ? '<span class="myias-tag is-bad">à reconnecter</span> <a href="' . esc_url( MYIAS_Relay::connect_url( $a['network'], 'start' ) ) . '">Reconnecter</a>' : '<span class="myias-tag is-fort">prêt</span>' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul><p class="myias-muted">Une page manque ? Relancez la connexion du réseau et sélectionnez-la dans sa fenêtre. Un compte en trop ? <a href="' . esc_url( MYIAS_Admin::url( 'networks' ) ) . '">Déconnectez-le dans Réseaux</a>.</p>';
	}

	private static function step_first( $ok, $open ) {
		if ( $ok ) {
			$c = MYIAS_Posts::counts();
			echo '<p>' . (int) $c['draft'] . ' brouillon(s), ' . (int) $c['scheduled'] . ' programmée(s), ' . (int) ( $c['published'] ?? 0 ) . ' publiée(s). <a href="' . esc_url( MYIAS_Admin::url( 'calendar' ) ) . '">Voir le calendrier</a></p>';
			return;
		}
		$can  = MYIAS_AI::chain( true ) && MYIAS_Accounts::count();
		$opts = '';
		foreach ( get_posts( array( 'post_type' => post_type_exists( 'product' ) ? array( 'product', 'post' ) : array( 'post', 'page' ), 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 15 ) ) as $p ) {
			$opts .= '<option value="' . (int) $p->ID . '">' . esc_html( ( 'product' === $p->post_type ? 'Produit : ' : '' ) . html_entity_decode( get_the_title( $p ) ) ) . '</option>';
		}
		echo '<p>Choisissez un contenu de votre site (ou écrivez une idée) : l’IA prépare une publication pour chacun de vos réseaux, en brouillon. Vous relisez, puis vous publiez.</p>';
		echo self::form( 'first', '<div class="myias-row2"><label>Contenu du site<select name="source"><option value="0">— aucun —</option>' . $opts . '</select></label><label>…ou une idée<input type="text" name="idea" placeholder="ex. nouvel arrivage, offre de la semaine"></label></div><p><button class="button button-primary"' . ( $can ? '' : ' disabled' ) . '>✨ Préparer mes publications</button>' . ( $can ? '' : ' <small class="myias-muted">Connectez d’abord une IA et un réseau.</small>' ) . ' <a href="' . esc_url( MYIAS_Admin::url( 'studio' ) ) . '">ou ouvrir le Studio</a></p>', 'myias-form' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
