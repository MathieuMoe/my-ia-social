<?php
/**
 * Administration de MyIASocial : menu latéral, tableau de bord et toutes les pages.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Admin {

	/** Pages : slug => array(titre, icône dashicons, groupe, aide). */
	public static function pages() {
		return apply_filters( 'myias_pages', array(
			'dashboard'   => array( 'Tableau de bord', 'dashicons-dashboard', 'Pilotage', 'Vos résultats, la publication express et les prochaines étapes.' ),
			'advisor'     => array( 'Conseiller IA', 'dashicons-lightbulb', 'Pilotage', 'Le bilan de vos réseaux et un plan d’actions concret pour gagner en visibilité et en ventes.' ),
			'studio'      => array( 'Créer une publication', 'dashicons-edit-large', 'Créer', 'L’IA rédige à partir de vos articles, pages et produits, adaptée à chaque réseau.' ),
			'calendar'    => array( 'Calendrier', 'dashicons-calendar-alt', 'Créer', 'Toutes vos publications et les temps forts commerciaux ; glissez une publication pour la déplacer.' ),
			'posts'       => array( 'Publications', 'dashicons-list-view', 'Créer', 'Brouillons, programmées, publiées et échecs, avec leurs résultats.' ),
			'campaigns'   => array( 'Campagnes', 'dashicons-flag', 'Créer', 'Regroupez des publications autour d’un objectif et mesurez leur rentabilité.' ),
			'stats'       => array( 'Statistiques', 'dashicons-chart-area', 'Analyser', 'Audience, engagement, clics vers le site, abonnés et meilleurs horaires.' ),
			'performance' => array( 'Performance et ROI', 'dashicons-chart-line', 'Analyser', 'Ce que rapporte chaque action : clics, ventes, coût et retour sur investissement.' ),
			'links'       => array( 'Liens suivis', 'dashicons-admin-links', 'Analyser', 'Liens courts du site qui comptent les clics et rattachent les ventes à leur source.' ),
			'networks'    => array( 'Réseaux', 'dashicons-share', 'Configurer', 'Connectez vos comptes en un clic.' ),
			'brand'       => array( 'Marque et ton', 'dashicons-megaphone', 'Configurer', 'Ce que l’IA doit savoir de votre entreprise pour écrire comme vous.' ),
			'settings'    => array( 'Intelligence artificielle', 'dashicons-admin-generic', 'Configurer', 'Les IA qui rédigent et conseillent : une seule, ou plusieurs qui prennent le relais.' ),
			'publishing'  => array( 'Publication et suivi', 'dashicons-clock', 'Configurer', 'Brouillons automatiques, créneaux de publication, suivi des clics et des ventes, rapport de la semaine.' ),
			'license'     => array( 'Licence', 'dashicons-awards', 'Configurer', 'Formule Pro et mises à jour.' ),
		) );
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		// Après le contrôle d'accès de WordPress, avant le dessin du menu.
		add_action( 'admin_head', array( __CLASS__, 'hide_tabs_from_menu' ), 1 );
		add_filter( 'submenu_file', function ( $file ) {
			$root = isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'myiasocial' ) ? self::hub_of( self::current() ) : null; // phpcs:ignore WordPress.Security.NonceVerification
			return $root ? self::slug( $root ) : $file;
		} );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_myias_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_myias_campaign', array( __CLASS__, 'save_campaign' ) );
		add_action( 'admin_post_myias_license', array( __CLASS__, 'save_license' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MYIAS_FILE ), function ( $l ) {
			array_unshift( $l, '<a href="' . esc_url( self::url( 'dashboard' ) ) . '">Ouvrir</a>' );
			return $l;
		} );
	}

	public static function slug( $page ) {
		return 'dashboard' === $page ? 'myiasocial' : 'myiasocial-' . $page;
	}

	public static function url( $page = 'dashboard', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::slug( $page ) ), $args ), admin_url( 'admin.php' ) );
	}

	/** Pages réservées aux administrateurs. */
	public static function admin_only() {
		return (array) apply_filters( 'myias_admin_pages', array( 'networks', 'settings', 'publishing', 'license', 'brand', 'agency', 'aiaccess' ) );
	}

	/** Sous-onglets de « Réglages » (une seule entrée dans le menu) : slug => libellé court. */
	const HUB = array(
		'settings'   => 'Intelligence artificielle',
		'brand'      => 'Marque et ton',
		'publishing' => 'Publication et suivi',
		'lang'       => 'Langues',
		'shop'       => 'Boutique',
		'agency'     => 'Agence et rapports',
		'aiaccess'   => 'Claude et ChatGPT',
	);

	/**
	 * Entrées du menu qui regroupent plusieurs pages en onglets.
	 * page racine => array( libellé, icône, description, onglets slug => libellé ). La racine est le premier onglet.
	 */
	public static function hubs() {
		return array(
			'settings' => array( 'Réglages', 'dashicons-admin-generic', 'Tout le paramétrage de MyIASocial, rangé par thème.', self::HUB ),
			'posts'    => array( 'Publications', 'dashicons-list-view', 'Toutes vos publications : liste, calendrier, contrôles avant envoi et validations du client.', array( 'posts' => 'Liste', 'calendar' => 'Calendrier', 'guard' => 'Garde-fou', 'review' => 'Validation client' ) ),
			'trends'   => array( 'Idées et campagnes', 'dashicons-lightbulb', 'Trouvez quoi publier et organisez vos temps forts.', array( 'trends' => 'Tendances et idées', 'campaigns' => 'Campagnes' ) ),
			'stats'    => array( 'Résultats', 'dashicons-chart-area', 'Ce que vos réseaux vous apportent : audience, clics, ventes, rentabilité, valeur des clients et place dans les réponses des IA.', array( 'stats' => 'Statistiques', 'performance' => 'Performance et ROI', 'value' => 'Valeur client', 'analytics' => 'Site et Google', 'geo' => 'Visibilité IA' ) ),
			'links'    => array( 'Liens et publicité', 'dashicons-admin-links', 'Les liens qui comptent clics et ventes, et les publications qui méritent un coup de pouce payant.', array( 'links' => 'Liens suivis', 'boost' => 'Publicité' ) ),
		);
	}

	/** Entrée de menu (racine) qui contient la page, ou null. */
	public static function hub_of( $page ) {
		foreach ( self::hubs() as $root => $h ) {
			if ( isset( $h[3][ $page ] ) ) {
				return $root;
			}
		}
		return null;
	}

	public static function in_hub( $page ) {
		return 'settings' === self::hub_of( $page );
	}

	/** Onglets réellement présents d'un regroupement. */
	public static function hub_tabs( $root = 'settings' ) {
		$h = self::hubs();
		return isset( $h[ $root ] ) ? array_intersect_key( $h[ $root ][3], self::pages() ) : array();
	}

	/** Résumé en tête de Résultats : les 30 derniers jours. */
	private static function results_status() {
		$t = MYIAS_Metrics::summary( 30 )['totals'];
		$o = '<div class="myias-hub-status"><span class="myias-hub-period">30 derniers jours</span>';
		foreach ( array( array( number_format_i18n( $t['audience'] ), 'personnes touchées' ), array( number_format_i18n( $t['all_clicks'] ), 'clics vers le site' ), array( number_format_i18n( $t['all_orders'] ), 'ventes' ), array( self::money( $t['all_revenue'] ), 'de chiffre d’affaires' ) ) as $i ) {
			$o .= '<a class="is-ok" href="' . esc_url( self::url( 'performance' ) ) . '"><b>' . esc_html( $i[0] ) . '</b> ' . esc_html( $i[1] ) . '</a>';
		}
		return $o . '</div>';
	}

	/** Résumé en tête de Publications : à relire, programmées, échecs, bloquées. */
	private static function posts_status() {
		$c     = MYIAS_Posts::counts();
		$block = class_exists( 'MYIAS_Guard' ) ? MYIAS_Guard::blocked_count() : 0;
		$items = array(
			array( 'is-todo', $c['draft'], 'brouillon' . ( $c['draft'] > 1 ? 's' : '' ) . ' à relire', self::url( 'posts', array( 'status' => 'draft' ) ) ),
			array( 'is-ok', $c['scheduled'], 'programmée' . ( $c['scheduled'] > 1 ? 's' : '' ), self::url( 'calendar' ) ),
			array( 'is-bad', $c['failed'], 'en échec', self::url( 'posts', array( 'status' => 'failed' ) ) ),
			array( 'is-bad', $block, 'bloquée' . ( $block > 1 ? 's' : '' ) . ' par le garde-fou', self::url( 'guard' ) ),
		);
		$o = '<div class="myias-hub-status">';
		foreach ( $items as $i ) {
			if ( $i[1] || 'is-ok' === $i[0] ) {
				$o .= '<a class="' . esc_attr( $i[0] ) . '" href="' . esc_url( $i[3] ) . '"><span>' . (int) $i[1] . '</span>' . esc_html( $i[2] ) . '</a>';
			}
		}
		return $o . '</div>';
	}

	/** État de la configuration, en haut de Réglages. */
	private static function hub_status() {
		$ai    = MYIAS_AI::chain( true );
		$info  = $ai ? MYIAS_AI::info( $ai[0] ) : null;
		$acc   = MYIAS_Accounts::count();
		$brand = '' !== trim( (string) MYIAS_Settings::get( 'brand_about', '' ) );
		$items = array(
			array( (bool) $ai, $ai ? 'IA : ' . ( $info ? $info['label'] : $ai[0] ) . ( count( $ai ) > 1 && 'single' !== MYIAS_Settings::get( 'ai_mode', 'chain' ) ? ' + ' . ( count( $ai ) - 1 ) . ' en relais' : '' ) : 'IA à connecter', self::url( 'settings' ) ),
			array( $acc > 0, $acc ? $acc . ' compte' . ( $acc > 1 ? 's' : '' ) . ' connecté' . ( $acc > 1 ? 's' : '' ) : 'Aucun réseau connecté', self::url( 'networks' ) ),
			array( $brand, $brand ? 'Marque décrite' : 'Marque à décrire', self::url( 'brand' ) ),
			array( MYIAS_Plan::pro(), MYIAS_Plan::pro() ? 'Formule Pro' : 'Formule gratuite', self::url( 'license' ) ),
		);
		$o = '<div class="myias-hub-status">';
		foreach ( $items as $i ) {
			$o .= '<a class="' . ( $i[0] ? 'is-ok' : 'is-todo' ) . '" href="' . esc_url( $i[2] ) . '"><span>' . ( $i[0] ? '✓' : '!' ) . '</span>' . esc_html( $i[1] ) . '</a>';
		}
		return $o . '</div>';
	}

	private static function hub_nav( $page ) {
		$root = self::hub_of( $page );
		$o    = '<nav class="myias-hub-tabs" aria-label="' . esc_attr( self::hubs()[ $root ][0] ) . '">';
		foreach ( self::hub_tabs( $root ) as $slug => $label ) {
			$label .= in_array( $slug, array( 'review', 'campaigns', 'value', 'boost' ), true ) && ! MYIAS_Plan::pro() ? ' ★' : '';
			$o .= '<a class="' . ( $slug === $page ? 'is-on' : '' ) . '" href="' . esc_url( self::url( $slug ) ) . '"' . ( $slug === $page ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		return $o . '</nav>';
	}

	/** Le menu WordPress affiche les icônes-images à 60 % d’opacité : le logo garde ses vraies couleurs. */
	public static function menu_icon_css() {
		wp_add_inline_style( 'admin-menu', '#adminmenu .wp-menu-image img[src*="/assets/menu-icon.svg"]{opacity:1}' );
	}

	/** Icône du menu d’administration : le logo MyIASocial. */
	public static function menu_icon() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_icon_css' ) );
		return plugins_url( 'assets/menu-icon.svg', MYIAS_FILE );
	}

	public static function menu() {
		$cap = apply_filters( 'myias_capability', 'edit_others_posts' );
		add_menu_page( 'MyIASocial', 'MyIASocial', $cap, 'myiasocial', array( __CLASS__, 'render' ), self::menu_icon(), 26 );
		foreach ( self::pages() as $slug => $p ) {
			$need = in_array( $slug, self::admin_only(), true ) ? 'manage_options' : $cap;
			$hubs  = self::hubs();
			$label = isset( $hubs[ $slug ] ) ? $hubs[ $slug ][0] : $p[0];
			add_submenu_page( 'myiasocial', $label . ' — MyIASocial', $label, $need, self::slug( $slug ), array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Les onglets d'un regroupement restent enregistrés (WordPress en a besoin pour autoriser l'accès à la page),
	 * mais sont retirés de l'affichage du menu juste avant qu'il soit dessiné.
	 */
	public static function hide_tabs_from_menu() {
		global $submenu;
		if ( empty( $submenu['myiasocial'] ) || ! is_array( $submenu['myiasocial'] ) ) {
			return;
		}
		$hide = array();
		foreach ( self::hubs() as $root => $h ) {
			foreach ( array_keys( $h[3] ) as $slug ) {
				if ( $slug !== $root ) {
					$hide[] = self::slug( $slug );
				}
			}
		}
		foreach ( $submenu['myiasocial'] as $i => $item ) {
			if ( isset( $item[2] ) && in_array( $item[2], $hide, true ) ) {
				unset( $submenu['myiasocial'][ $i ] );
			}
		}
	}

	public static function current() {
		$p = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'myiasocial' === $p ) {
			return 'dashboard';
		}
		$p = str_replace( 'myiasocial-', '', $p );
		return isset( self::pages()[ $p ] ) ? $p : 'dashboard';
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'myiasocial' ) ) {
			return;
		}
		wp_enqueue_style( 'myias-admin', MYIAS_URL . 'assets/admin.css', array(), MYIAS_VERSION );
		if ( in_array( self::current(), array( 'studio', 'dashboard', 'calendar' ), true ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'myias-admin', MYIAS_URL . 'assets/admin.js', array(), MYIAS_VERSION, true );
		$accounts = array();
		foreach ( MYIAS_Accounts::all() as $a ) {
			$n          = MYIAS_Networks::get( $a['network'] );
			$accounts[] = array( 'id' => (int) $a['id'], 'network' => $a['network'], 'name' => $a['name'], 'status' => $a['status'], 'avatar' => $a['avatar'] );
		}
		$nets = array();
		foreach ( MYIAS_Networks::all() as $id => $n ) {
			$nets[ $id ] = array( 'label' => $n->label, 'color' => $n->color, 'limit' => $n->limit, 'needs' => $n->needs, 'links' => $n->clickable_links );
		}
		wp_localize_script(
			'myias-admin',
			'MYIAS',
			array(
				'rest'     => esc_url_raw( rest_url( MYIAS_REST::NS ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'page'     => self::current(),
				'accounts' => $accounts,
				'networks' => $nets,
				'pro'      => MYIAS_Plan::pro(),
				'aiLeft'   => MYIAS_Plan::pro() ? -1 : MYIAS_Plan::ai_left(),
				'urls'     => array( 'studio' => self::url( 'studio' ), 'calendar' => self::url( 'calendar' ), 'posts' => self::url( 'posts' ), 'networks' => self::url( 'networks' ), 'brand' => self::url( 'brand' ) ),
				'today'    => wp_date( 'Y-m-d' ),
				'now'      => wp_date( 'Y-m-d\TH:i' ),
				'weekStart'=> (int) get_option( 'start_of_week', 1 ),
				'months'   => array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' ),
				'days'     => array( 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.' ),
				'seo'      => MYIAS_SEO::js(),
				'img'      => MYIAS_Imagegen::client_config(),
			)
		);
	}

	/* ------------------------------------------------------------------ Cadre commun */

	public static function render() {
		$page = self::current();
		$p    = self::pages()[ $page ];
		echo '<div class="wrap myias-wrap"><h1 class="screen-reader-text">' . esc_html( $p[0] ) . '</h1><div class="myias-app">';
		self::side( $page );
		$root = self::hub_of( $page );
		$h    = $root ? self::hubs()[ $root ] : null;
		echo '<main class="myias-main"><header class="myias-head"><div><h2><span class="dashicons ' . esc_attr( $h ? $h[1] : $p[1] ) . '"></span> ' . esc_html( $h ? $h[0] : $p[0] ) . '</h2><p>' . esc_html( $h ? $h[2] : $p[3] ) . '</p></div>' . self::head_actions( $page ) . '</header>';
		if ( $h ) {
			$status = array( 'settings' => 'hub_status', 'posts' => 'posts_status', 'stats' => 'results_status' );
			echo ( isset( $status[ $root ] ) ? call_user_func( array( __CLASS__, $status[ $root ] ) ) : '' ) . self::hub_nav( $page ) . '<p class="myias-hub-help">' . esc_html( $p[3] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( isset( $_GET['myias_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="myias-notice">' . esc_html( sanitize_text_field( wp_unslash( $_GET['myias_msg'] ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! MYIAS_AI::chain( true ) && ! in_array( $page, array( 'settings', 'license', 'networks', 'start' ), true ) ) {
			echo '<div class="myias-notice is-warn">Aucune IA connectée : ajoutez une clé gratuite (Google Gemini ou Groq) dans <a href="' . esc_url( self::url( 'settings' ) ) . '#ai">Réglages → IA</a> pour que MyIASocial rédige et conseille.</div>';
		}
		do_action( 'myias_notices', $page );
		if ( has_action( 'myias_page_' . $page ) ) {
			do_action( 'myias_page_' . $page );
		} else {
			call_user_func( array( __CLASS__, 'page_' . $page ) );
		}
		echo '</main></div></div>';
	}

	private static function head_actions( $page ) {
		if ( in_array( $page, array( 'dashboard', 'calendar', 'posts', 'campaigns', 'trends', 'guard', 'review' ), true ) ) {
			return '<a class="button button-primary myias-cta" href="' . esc_url( self::url( 'studio' ) ) . '"><span class="dashicons dashicons-plus-alt2"></span> Nouvelle publication</a>';
		}
		return '';
	}

	private static function side( $current ) {
		$groups = array();
		$hubs   = self::hubs();
		foreach ( self::pages() as $slug => $p ) {
			$root = self::hub_of( $slug );
			if ( ( in_array( $slug, self::admin_only(), true ) && ! current_user_can( 'manage_options' ) ) || ( $root && $root !== $slug ) ) {
				continue;
			}
			if ( isset( $hubs[ $slug ] ) ) {
				$p[0] = $hubs[ $slug ][0];
				$p[1] = $hubs[ $slug ][1];
			}
			$groups[ $p[2] ][ $slug ] = $p;
		}
		// Créer : l'action principale d'abord, puis les publications, puis les idées.
		if ( isset( $groups['Créer'] ) ) {
			$rank = array_flip( array( 'studio', 'posts', 'trends' ) );
			uksort( $groups['Créer'], function ( $a, $b ) use ( $rank ) {
				return ( $rank[ $a ] ?? 9 ) <=> ( $rank[ $b ] ?? 9 );
			} );
		}
		$counts = MYIAS_Posts::counts();
		$badges = array( 'posts' => $counts['failed'] ? '<em class="is-bad">' . (int) $counts['failed'] . '</em>' : ( $counts['draft'] ? '<em>' . (int) $counts['draft'] . '</em>' : '' ), 'advisor' => MYIAS_Plan::pro() ? '' : '<em class="is-pro">Pro</em>', 'campaigns' => MYIAS_Plan::pro() ? '' : '<em class="is-pro">Pro</em>' );
		echo '<aside class="myias-side"><div class="myias-brand"><img class="myias-logo-img" src="' . esc_url( MYIAS_URL . 'assets/logo.svg' ) . '" width="38" height="38" alt=""><div><b>MyIASocial</b><small>v' . esc_html( MYIAS_VERSION ) . ' · ' . ( MYIAS_Plan::pro() ? 'Pro' : 'Gratuit' ) . '</small></div></div>';
		$ai  = MYIAS_AI::chain( true );
		$acc = MYIAS_Accounts::count();
		echo '<div class="myias-pills"><span class="myias-pill ' . ( $ai ? 'is-ok' : 'is-bad' ) . '">' . ( $ai ? 'IA connectée' : 'IA à connecter' ) . '</span><span class="myias-pill ' . ( $acc ? 'is-ok' : 'is-warn' ) . '">' . (int) $acc . ' compte' . ( $acc > 1 ? 's' : '' ) . '</span>' . ( $counts['scheduled'] ? '<span class="myias-pill is-muted">' . (int) $counts['scheduled'] . ' programmée' . ( $counts['scheduled'] > 1 ? 's' : '' ) . '</span>' : '' ) . '</div><nav class="myias-nav">';
		foreach ( $groups as $g => $items ) {
			echo '<div class="myias-nav-group">' . esc_html( $g ) . '</div>';
			foreach ( $items as $slug => $p ) {
				echo '<a class="myias-nav-item' . ( $slug === $current || $slug === self::hub_of( $current ) ? ' is-on' : '' ) . '" href="' . esc_url( self::url( $slug ) ) . '"><span class="dashicons ' . esc_attr( $p[1] ) . '"></span><span>' . esc_html( $p[0] ) . '</span>' . ( $badges[ $slug ] ?? '' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</nav></aside>';
	}

	/* ------------------------------------------------------------------ Petits composants */

	public static function money( $v ) {
		$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '€';
		return number_format_i18n( (float) $v, $v >= 100 ? 0 : 2 ) . ' ' . $sym;
	}

	private static function delta( $now, $before ) {
		if ( $before <= 0 ) {
			return $now > 0 ? '<span class="myias-up">nouveau</span>' : '';
		}
		$d = round( 100 * ( $now - $before ) / $before );
		return '<span class="' . ( $d >= 0 ? 'myias-up' : 'myias-down' ) . '">' . ( $d >= 0 ? '▲ ' : '▼ ' ) . abs( $d ) . ' %</span>';
	}

	private static function kpi( $label, $value, $delta = '', $hint = '' ) {
		return '<div class="myias-kpi"><span>' . esc_html( $label ) . '</span><b>' . esc_html( $value ) . '</b>' . $delta . ( $hint ? '<small>' . esc_html( $hint ) . '</small>' : '' ) . '</div>';
	}

	/** Graphique en barres (SVG) : clics par jour et chiffre d'affaires en courbe. */
	private static function chart( array $daily ) {
		$w     = 720;
		$h     = 190;
		$n     = count( $daily );
		$maxc  = max( 1, max( wp_list_pluck( $daily, 'clicks' ) ) );
		$maxr  = max( 1, max( wp_list_pluck( $daily, 'revenue' ) ) );
		$bw    = $w / max( 1, $n );
		$bars  = '';
		$pts   = array();
		$i     = 0;
		$label = '';
		foreach ( $daily as $day => $v ) {
			$bh    = round( ( $h - 30 ) * $v['clicks'] / $maxc );
			$x     = $i * $bw;
			$bars .= '<rect x="' . round( $x + 2, 1 ) . '" y="' . ( $h - 20 - $bh ) . '" width="' . round( max( 2, $bw - 4 ), 1 ) . '" height="' . $bh . '" rx="3" class="myias-bar"><title>' . esc_html( wp_date( 'j M', strtotime( $day ) ) . ' : ' . $v['clicks'] . ' clics, ' . self::money( $v['revenue'] ) . ( $v['posts'] ? ', ' . $v['posts'] . ' publication(s)' : '' ) ) . '</title></rect>';
			if ( $v['posts'] ) {
				$bars .= '<circle cx="' . round( $x + $bw / 2, 1 ) . '" cy="' . ( $h - 12 ) . '" r="3" class="myias-dot"/>';
			}
			$pts[] = round( $x + $bw / 2, 1 ) . ',' . round( $h - 20 - ( $h - 30 ) * $v['revenue'] / $maxr, 1 );
			if ( 0 === $i % max( 1, (int) ceil( $n / 6 ) ) ) {
				$label .= '<text x="' . round( $x + 2, 1 ) . '" y="' . ( $h - 1 ) . '" class="myias-axis">' . esc_html( wp_date( 'j M', strtotime( $day ) ) ) . '</text>';
			}
			$i++;
		}
		$line = array_sum( wp_list_pluck( $daily, 'revenue' ) ) > 0 ? '<polyline points="' . implode( ' ', $pts ) . '" class="myias-line"/>' : '';
		return '<div class="myias-chart"><svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="Clics et ventes par jour">' . $bars . $line . $label . '</svg><div class="myias-legend"><span class="l-bar"></span> clics vers le site <span class="l-line"></span> chiffre d’affaires <span class="l-dot"></span> jour de publication</div></div>';
	}

	private static function card_open( $title, $extra = '', $id = '' ) {
		return '<section class="myias-card"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><div class="myias-card-head"><h3>' . esc_html( $title ) . '</h3>' . $extra . '</div>';
	}

	private static function nets_select( $name, $value = '', $all = 'Tous les réseaux' ) {
		$o = '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( MYIAS_Networks::all() as $id => $n ) {
			$o .= '<option value="' . esc_attr( $id ) . '"' . selected( $value, $id, false ) . '>' . esc_html( $n->label ) . '</option>';
		}
		return $o . '</select>';
	}

	/* ------------------------------------------------------------------ Tableau de bord */

	private static function page_dashboard() {
		$s   = MYIAS_Metrics::summary( 30 );
		$p   = MYIAS_Metrics::summary( 30, 30 );
		$t   = $s['totals'];
		$pt  = $p['totals'];
		$acc = MYIAS_Accounts::all();

		// Mise en route.
		$steps = array(
			array( (bool) MYIAS_AI::chain( true ), 'Connecter une IA (gratuite)', self::url( 'settings' ) . '#ai' ),
			array( (bool) $acc, 'Connecter vos réseaux', self::url( 'networks' ) ),
			array( '' !== (string) MYIAS_Settings::get( 'brand_about', '' ), 'Décrire votre marque (ou laisser l’IA le faire)', self::url( 'brand' ) ),
			array( array_sum( MYIAS_Posts::counts() ) > 0, 'Créer une première publication', self::url( 'studio' ) ),
			array( (bool) get_option( 'myias_advice' ), 'Demander un plan d’actions au conseiller IA', self::url( 'advisor' ) ),
		);
		$done = count( array_filter( wp_list_pluck( $steps, 0 ) ) );
		if ( $done < count( $steps ) ) {
			echo self::card_open( 'Mise en route', '<span class="myias-muted">' . (int) $done . ' / ' . count( $steps ) . '</span>' ) . '<div class="myias-progress"><span style="width:' . (int) round( 100 * $done / count( $steps ) ) . '%"></span></div><ol class="myias-steps">'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $steps as $st ) {
				echo '<li class="' . ( $st[0] ? 'is-done' : '' ) . '"><a href="' . esc_url( $st[2] ) . '">' . esc_html( $st[1] ) . '</a></li>';
			}
			echo '</ol><p><a class="button button-primary" href="' . esc_url( self::url( 'start' ) ) . '">Ouvrir l’assistant de démarrage</a></p></section>';
		}

		echo '<div class="myias-kpis">';
		echo self::kpi( 'Publications', number_format_i18n( $t['posts'] ), self::delta( $t['posts'], $pt['posts'] ), '30 jours' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::kpi( 'Audience touchée', number_format_i18n( $t['audience'] ), self::delta( $t['audience'], $pt['audience'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::kpi( 'Engagement', number_format_i18n( $t['engagement'] ), self::delta( $t['engagement'], $pt['engagement'] ), null !== $t['eng_rate'] ? 'taux ' . $t['eng_rate'] . ' %' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::kpi( 'Clics vers le site', number_format_i18n( $t['all_clicks'] ), self::delta( $t['all_clicks'], $pt['all_clicks'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::kpi( function_exists( 'WC' ) ? 'Ventes attribuées' : 'Contacts obtenus', function_exists( 'WC' ) ? self::money( $t['all_revenue'] ) : number_format_i18n( $t['all_leads'] ), function_exists( 'WC' ) ? self::delta( $t['all_revenue'], $pt['all_revenue'] ) : self::delta( $t['all_leads'], $pt['all_leads'] ), function_exists( 'WC' ) ? $t['all_orders'] . ' commande(s)' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::kpi( 'Retour sur investissement', null === $t['roi'] ? '—' : $t['roi'] . ' %', '', 'coût : ' . self::money( $t['cost'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';

		echo '<div class="myias-grid2">';
		// Publication express.
		echo self::card_open( 'Publier en 30 secondes', '<span class="myias-muted">texte, image, réseaux : c’est parti</span>', 'quick' );
		if ( ! $acc ) {
			echo '<p>Connectez d’abord un réseau.</p><a class="button button-primary" href="' . esc_url( self::url( 'networks' ) ) . '">Connecter mes réseaux</a>';
		} else {
			echo '<div id="myias-quick" class="myias-quick"><textarea rows="4" placeholder="Quoi de neuf ? Écrivez quelques mots (ex. « nouvel arrivage de vins de Bordeaux ») puis laissez l’IA rédiger, ou écrivez votre texte."></textarea>';
			echo '<div class="myias-quick-row"><button type="button" class="button myias-quick-ai">✨ Rédiger avec l’IA</button><button type="button" class="button myias-quick-img">🖼️ Image</button><input type="url" class="myias-quick-link" placeholder="Lien (facultatif)"></div>';
			echo '<div class="myias-quick-media"></div><div class="myias-accounts"></div>';
			echo '<div class="myias-quick-row"><select class="myias-quick-when"><option value="queue">Au meilleur moment (file)</option><option value="now">Maintenant</option><option value="draft">Brouillon</option></select><button type="button" class="button button-primary myias-quick-go">Publier</button><span class="myias-quick-msg"></span></div></div>';
		}
		echo '</section>';

		// Conseiller.
		echo self::card_open( 'Conseiller IA', '<a href="' . esc_url( self::url( 'advisor' ) ) . '">Tout voir</a>' );
		if ( ! MYIAS_Plan::can( 'advisor' ) ) {
			echo '<p>Bilan de vos réseaux, comparaison avec la période précédente et plan d’actions concret (promotions, temps forts, contenus qui vendent), mesuré ensuite.</p>' . MYIAS_Plan::lock( 'Conseiller IA' ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			$adv = MYIAS_Advisor::last();
			if ( empty( $adv['diagnosis'] ) ) {
				echo '<p>Aucun bilan pour l’instant.</p><a class="button button-primary" href="' . esc_url( self::url( 'advisor' ) ) . '">Obtenir mon plan d’actions</a>';
			} else {
				echo '<p class="myias-diag">' . esc_html( wp_trim_words( $adv['diagnosis'], 50 ) ) . '</p><ol class="myias-mini-actions">';
				foreach ( MYIAS_Advisor::list( 'proposed', 3 ) as $a ) {
					echo '<li><b>' . esc_html( $a['title'] ) . '</b> <small class="myias-tag is-' . esc_attr( $a['impact'] ) . '">impact ' . esc_html( $a['impact'] ) . '</small></li>';
				}
				echo '</ol>';
			}
		}
		echo '</section></div>';

		echo self::card_open( 'Clics vers le site et ventes (30 jours)', '<a href="' . esc_url( self::url( 'stats' ) ) . '">Statistiques</a>' ) . self::chart( $s['daily'] ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput

		echo '<div class="myias-grid2">';
		echo self::card_open( 'À venir', '<a href="' . esc_url( self::url( 'calendar' ) ) . '">Calendrier</a>' );
		$next = MYIAS_Posts::query( array( 'status' => 'scheduled', 'from' => MYIAS_DB::now(), 'limit' => 6, 'order' => 'asc' ) );
		if ( ! $next ) {
			echo '<p class="myias-muted">Rien de programmé.</p>';
		}
		echo '<ul class="myias-list">';
		foreach ( $next as $x ) {
			echo '<li>' . MYIAS_Networks::badge( $x['network'] ) . ' <time>' . esc_html( MYIAS_Posts::utc_to_local( $x['scheduled_at'], 'D j M H:i' ) ) . '</time> ' . esc_html( wp_trim_words( $x['content'], 12 ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
		$ev = MYIAS_Advisor::events( 30 );
		if ( $ev ) {
			echo '<h4>Temps forts commerciaux</h4><ul class="myias-events">';
			foreach ( $ev as $e ) {
				echo '<li><time>' . esc_html( wp_date( 'D j M', strtotime( $e['date'] ) ) ) . '</time> ' . esc_html( $e['label'] ) . ' <a href="' . esc_url( self::url( 'studio', array( 'idea' => rawurlencode( 'Publication pour : ' . $e['label'] ) ) ) ) . '">préparer</a></li>';
			}
			echo '</ul>';
		}
		echo '</section>';

		echo self::card_open( 'Meilleures publications', '<a href="' . esc_url( self::url( 'performance' ) ) . '">Performance</a>' );
		if ( ! $s['top'] ) {
			echo '<p class="myias-muted">Les scores apparaissent 24 h après publication.</p>';
		}
		echo '<ul class="myias-list">';
		foreach ( $s['top'] as $x ) {
			echo '<li>' . MYIAS_Networks::badge( $x['post']['network'] ) . ' <span class="myias-score">' . (int) $x['post']['score'] . '</span> ' . esc_html( wp_trim_words( $x['post']['content'], 12 ) ) . ' <small>' . (int) $x['kpi']['clicks'] . ' clics' . ( $x['kpi']['orders'] ? ', ' . (int) $x['kpi']['orders'] . ' vente(s)' : '' ) . '</small></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></section></div>';
	}

	/* ------------------------------------------------------------------ Conseiller IA */

	private static function page_advisor() {
		if ( ! MYIAS_Plan::can( 'advisor' ) ) {
			echo self::card_open( 'Votre directeur marketing IA' ) . '<p>Le conseiller lit vos résultats (réseaux, clics, ventes WooCommerce, produits qui marchent), le calendrier commercial et votre site. Il vous dit ce qui fonctionne, ce qui ne fonctionne pas, et propose 5 à 7 actions concrètes classées par rentabilité : publication prête à l’emploi, promotion, concours, nouveau réseau, meilleurs horaires… Chaque action lancée est ensuite mesurée (clics, contacts et ventes avant / après).</p>' . MYIAS_Plan::lock( 'Conseiller IA' ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$adv = MYIAS_Advisor::last();
		echo '<section class="myias-card myias-advisor-run"><div class="myias-row"><input type="text" id="myias-focus" placeholder="Une priorité ? (ex. « vendre plus de coffrets cadeaux avant Noël », « attirer des clients locaux »)"><button type="button" class="button button-primary" id="myias-advise"><span class="dashicons dashicons-lightbulb"></span> ' . ( $adv ? 'Nouveau bilan' : 'Obtenir mon bilan et mon plan' ) . '</button></div>' . ( $adv ? '<small class="myias-muted">Dernier bilan : ' . esc_html( wp_date( 'j F Y à H:i', (int) $adv['at'] ) ) . ' (renouvelé chaque semaine)</small>' : '' ) . '<div class="myias-run-msg"></div></section>';
		if ( $adv ) {
			echo '<div class="myias-grid2">' . self::card_open( 'Bilan' ) . '<p class="myias-diag">' . esc_html( $adv['diagnosis'] ) . '</p>' . ( $adv['forecast'] ? '<p><b>Si le plan est suivi :</b> ' . esc_html( $adv['forecast'] ) . '</p>' : '' ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo self::card_open( 'Points forts et points faibles' ) . '<ul class="myias-pros">';
			foreach ( $adv['strengths'] as $x ) {
				echo '<li>' . esc_html( $x ) . '</li>';
			}
			echo '</ul><ul class="myias-cons">';
			foreach ( $adv['weaknesses'] as $x ) {
				echo '<li>' . esc_html( $x ) . '</li>';
			}
			echo '</ul></section></div>';
		}
		$acts = MYIAS_Advisor::list( 'proposed', 10 );
		if ( $acts ) {
			echo '<h3 class="myias-h3">Plan d’actions</h3><div class="myias-actions">';
			foreach ( $acts as $i => $a ) {
				$d = $a['detail'];
				echo '<article class="myias-action" data-id="' . (int) $a['id'] . '"><header><span class="myias-rank">' . ( $i + 1 ) . '</span><h4>' . esc_html( $a['title'] ) . '</h4>' . ( $a['network'] ? MYIAS_Networks::badge( $a['network'] ) : '' ) . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<p class="myias-tags"><span class="myias-tag is-' . esc_attr( $a['impact'] ) . '">impact ' . esc_html( $a['impact'] ) . '</span><span class="myias-tag">effort ' . esc_html( $a['effort'] ) . '</span>' . ( ! empty( $d['when'] ) ? '<span class="myias-tag">' . esc_html( wp_date( 'j F', strtotime( $d['when'] ) ) ) . '</span>' : '' ) . '</p>';
				echo '<p><b>Pourquoi :</b> ' . esc_html( (string) ( $d['why'] ?? '' ) ) . '</p><p><b>Comment :</b> ' . nl2br( esc_html( (string) ( $d['how'] ?? '' ) ) ) . '</p>';
				if ( ! empty( $d['post'] ) ) {
					echo '<blockquote>' . nl2br( esc_html( $d['post'] ) ) . '</blockquote>';
				}
				echo '<footer><button type="button" class="button button-primary" data-do="draft">Préparer la publication</button> <button type="button" class="button" data-do="start">C’est fait / je m’en occupe</button> <button type="button" class="button-link" data-do="dismiss">Écarter</button></footer></article>';
			}
			echo '</div>';
		}
		$done = MYIAS_Advisor::list( 'done', 20 );
		if ( $done ) {
			echo self::card_open( 'Actions menées et effet mesuré', '<span class="myias-muted">14 jours après comparés aux 14 jours avant</span>' ) . '<table class="widefat striped myias-table"><thead><tr><th>Action</th><th>Lancée le</th><th>Effet</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $done as $a ) {
				echo '<tr><td>' . esc_html( $a['title'] ) . '</td><td>' . esc_html( MYIAS_Posts::utc_to_local( $a['done_at'], 'j M Y' ) ) . '</td><td>' . esc_html( ! empty( $a['result']['summary'] ) ? $a['result']['summary'] . ( empty( $a['result']['final'] ) ? ' (en cours)' : '' ) : 'mesure en cours' ) . '</td></tr>';
			}
			echo '</tbody></table></section>';
		}
	}

	/* ------------------------------------------------------------------ Studio */

	private static function page_studio() {
		$goal  = isset( $_GET['goal'] ) ? sanitize_key( wp_unslash( $_GET['goal'] ) ) : 'engagement'; // phpcs:ignore WordPress.Security.NonceVerification
		$idea  = isset( $_GET['idea'] ) ? sanitize_textarea_field( rawurldecode( wp_unslash( $_GET['idea'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$src   = isset( $_GET['source'] ) ? (int) $_GET['source'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$camp  = isset( $_GET['campaign'] ) ? (int) $_GET['campaign'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$net   = isset( $_GET['net'] ) ? sanitize_key( wp_unslash( $_GET['net'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$edit  = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$srcp  = $src ? get_post( $src ) : null;
		$camps = self::campaigns();
		if ( ! MYIAS_Accounts::count() ) {
			echo '<div class="myias-notice is-warn">Aucun réseau connecté : vous pouvez préparer des brouillons, mais pour publier <a href="' . esc_url( self::url( 'networks' ) ) . '">connectez vos réseaux</a>.</div>';
		}
		$edit_data = $edit ? MYIAS_Posts::get( $edit ) : null;
		echo '<div id="myias-studio" class="myias-studio" data-campaign="' . (int) $camp . '" data-net="' . esc_attr( $net ) . '" data-edit="' . esc_attr( $edit_data ? wp_json_encode( MYIAS_REST::card( $edit_data ) + array( 'account' => (int) $edit_data['account_id'], 'media' => $edit_data['media'] ) ) : '' ) . '">';
		// Colonne de gauche : brief.
		echo '<section class="myias-card myias-brief"><h3>1. Le sujet</h3><div class="myias-seg" role="tablist">';
		foreach ( array( 'idea' => 'Idée libre', 'post' => 'Article', 'page' => 'Page', 'product' => 'Produit', 'url' => 'Adresse web' ) as $k => $l ) {
			if ( 'product' === $k && ! post_type_exists( 'product' ) ) {
				continue;
			}
			$on = ( $srcp && $srcp->post_type === $k ) || ( ! $srcp && 'idea' === $k );
			echo '<button type="button" data-src="' . esc_attr( $k ) . '"' . ( $on ? ' class="is-on"' : '' ) . '>' . esc_html( $l ) . '</button>';
		}
		echo '</div><div class="myias-src myias-src-idea"><textarea rows="4" id="myias-idea" placeholder="De quoi voulez-vous parler ? (nouveauté, conseil, coulisses, offre, événement…)">' . esc_textarea( $idea ) . '</textarea></div>';
		echo '<div class="myias-src myias-src-pick" hidden><input type="search" id="myias-search" placeholder="Rechercher…"><div id="myias-results" class="myias-results"></div></div>';
		echo '<div class="myias-src myias-src-url" hidden><input type="url" id="myias-url" placeholder="https://…"></div>';
		echo '<div id="myias-picked" class="myias-picked" data-id="' . (int) $src . '" data-type="' . esc_attr( $srcp ? $srcp->post_type : '' ) . '">' . ( $srcp ? '<b>' . esc_html( get_the_title( $srcp ) ) . '</b>' : '' ) . '</div>';
		echo '<h3>2. L’objectif</h3><div class="myias-chips" id="myias-goal">';
		foreach ( MYIAS_Studio::GOALS as $k => $l ) {
			echo '<label><input type="radio" name="goal" value="' . esc_attr( $k ) . '"' . checked( $goal, $k, false ) . '><span>' . esc_html( $l ) . '</span></label>';
		}
		echo '</div><div class="myias-row2"><label>Ton<select id="myias-tone"><option value="">Celui de la marque</option>';
		foreach ( MYIAS_Studio::TONES as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select></label><label>Consignes<input type="text" id="myias-extra" placeholder="ex. mentionner la livraison offerte"></label></div>';
		echo '<h3>3. Les comptes</h3><div class="myias-accounts" id="myias-accounts"></div>';
		if ( MYIAS_Imagegen::ready() ) {
			echo '<label class="myias-check myias-img-auto"><input type="checkbox" id="myias-img-auto" checked><span>Créer aussi l’image avec l’IA <small>(d’après le texte rédigé ; vous la verrez et pourrez la refaire avant d’ajouter à la file)</small></span></label>';
		}
		echo '<button type="button" class="button button-primary button-hero myias-gen" id="myias-gen">✨ Rédiger avec l’IA</button> <button type="button" class="button button-hero" id="myias-manual">Écrire moi-même</button>';
		echo '<p class="myias-muted myias-ai-left"></p><div class="myias-gen-msg"></div>';
		echo '<details class="myias-ideas"><summary>Pas d’idée ? 10 idées de publications pour les semaines à venir</summary><button type="button" class="button" id="myias-ideas">Proposer des idées</button><div id="myias-ideas-list">' . self::ideas_html() . '</div></details>';
		echo '</section>';

		// Colonne de droite : variantes.
		echo '<section class="myias-card myias-compose"><h3>4. Les publications</h3><p class="myias-angle"></p><div id="myias-variants" class="myias-variants"><p class="myias-empty">Les textes adaptés à chaque réseau apparaîtront ici. Vous pourrez tout modifier.</p></div>';
		echo '<div class="myias-common"><div class="myias-media-bar"><button type="button" class="button" id="myias-media"><span class="dashicons dashicons-format-image"></span> Images</button><button type="button" class="button" id="myias-video"><span class="dashicons dashicons-video-alt3"></span> Vidéo</button><button type="button" class="button myias-img-open" id="myias-img-open"><span class="dashicons dashicons-art"></span> Créer l’image avec l’IA</button><div id="myias-media-list" class="myias-media-list"></div></div>';
		echo self::image_panel(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="myias-alt-wrap" hidden>Texte alternatif de l’image <small>(décrit l’image aux personnes malvoyantes et aide la recherche Instagram, Pinterest, LinkedIn…)</small><input type="text" id="myias-alt" maxlength="250" placeholder="ex. Bouteille de rhum arrangé ananas-vanille sur une table en bois"></label>';
		echo '<label class="myias-check myias-aimedia"><input type="checkbox" id="myias-aimedia"><span>Image ou vidéo générée ou retouchée par l’IA <small>(elle sera signalée au public, comme l’exige le règlement européen sur l’IA)</small></span></label>';
		echo '<label>Lien vers le site <small>(transformé en lien suivi : clics et ventes comptés)</small><input type="url" id="myias-link" placeholder="https://"></label>';
		echo '<div class="myias-row2"><label>Quand<select id="myias-when"><option value="queue">Au meilleur moment (file)</option><option value="now">Tout de suite</option><option value="date">À une date…</option><option value="draft">Brouillon</option></select></label><label class="myias-date-wrap" hidden>Date et heure<input type="datetime-local" id="myias-date"></label></div>';
		echo '<details class="myias-more"><summary>Campagne, coût et recyclage</summary><div class="myias-row2"><label>Campagne<select id="myias-campaign"><option value="0">—</option>';
		foreach ( $camps as $c ) {
			echo '<option value="' . (int) $c['id'] . '"' . selected( $camp, (int) $c['id'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
		}
		echo '</select></label><label>Temps passé (minutes)<input type="number" id="myias-cost" min="0" value="10"></label><label>Budget publicitaire<input type="number" id="myias-ad" min="0" step="0.01" value="0"></label></div><label class="myias-check"><input type="checkbox" id="myias-recycle" checked> Contenu intemporel : republier plus tard s’il a bien marché' . ( MYIAS_Plan::can( 'recycle' ) ? '' : ' (Pro)' ) . '</label></details>';
		echo '<p class="myias-tt-consent-bar" hidden></p><div class="myias-save-bar"><button type="button" class="button button-primary button-hero" id="myias-save">Programmer</button><span class="myias-save-msg"></span></div></div></section></div>';
	}

	/** Panneau « Créer l'image avec l'IA » de l'écran Créer (rempli par admin.js). */
	private static function image_panel() {
		$c = MYIAS_Imagegen::client_config();
		$o = '<div class="myias-imgai" id="myias-imgai" hidden><div class="myias-imgai-h"><b>✨ Image créée par l’IA</b><span class="myias-muted myias-imgai-who"></span><button type="button" class="myias-imgai-x" aria-label="Fermer">×</button></div>';
		if ( ! $c['ready'] ) {
			return $o . '<p>Pour créer des images, reliez un compte Cloudflare gratuit (environ une centaine d’images par jour) ou ajoutez une clé Google Gemini, OpenAI ou OpenRouter dans <a href="' . esc_url( $c['settings'] ) . '">Réglages → IA (Images par l’IA)</a>.</p></div>';
		}
		$o .= '<label>Ce que montre l’image <small>(décrivez le sujet, le décor, l’ambiance ; l’IA peut vous le proposer d’après la publication)</small><textarea id="myias-img-prompt" rows="3" placeholder="ex. Une bouteille de rhum arrangé ananas-vanille sur une table en bois, plage des Caraïbes floue au fond, lumière de fin de journée"></textarea></label>';
		$o .= '<p class="myias-imgai-tools"><button type="button" class="button button-small" id="myias-img-suggest">Proposer une description d’après la publication</button></p>';
		$o .= '<div class="myias-row2"><label>Format<select id="myias-img-format">';
		foreach ( $c['formats'] as $k => $l ) {
			$o .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		$o .= '</select></label><label>Style<select id="myias-img-style">';
		foreach ( $c['styles'] as $k => $l ) {
			$o .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		$o .= '</select></label></div>';
		$o .= '<label class="myias-check"><input type="checkbox" id="myias-img-notext" checked><span>Sans texte dans l’image <small>(recommandé : les réseaux pénalisent les images chargées de texte, et l’IA écrit souvent mal)</small></span></label>';
		if ( $c['ref'] ) {
			$o .= '<label class="myias-check myias-img-refwrap" hidden><input type="checkbox" id="myias-img-ref"><span>Partir de la première image choisie <small>(mise en scène d’un produit : l’IA garde le produit et crée le décor)</small></span></label>';
		}
		$o .= '<p><button type="button" class="button button-primary" id="myias-img-go">Créer l’image</button> <span class="myias-muted myias-img-left"></span></p><div class="myias-img-msg"></div><div class="myias-img-result" hidden></div>';
		return $o . '<p class="myias-muted myias-small">L’image est rangée dans la médiathèque et marquée « générée par l’IA » : la publication sera signalée au public, comme l’exige le règlement européen sur l’IA. Évitez de représenter des personnes réelles ou des marques.</p></div>';
	}

	public static function ideas_html() {
		$saved = get_option( 'myias_ideas', array() );
		if ( empty( $saved['ideas'] ) ) {
			return '';
		}
		$o = '<ul class="myias-idea-list">';
		foreach ( $saved['ideas'] as $i ) {
			$o .= '<li><b>' . esc_html( (string) ( $i['title'] ?? '' ) ) . '</b> <small>' . esc_html( trim( ( $i['format'] ?? '' ) . ' · ' . ( ! empty( $i['when'] ) ? wp_date( 'j M', strtotime( $i['when'] ) ) : '' ), ' ·' ) ) . '</small><br><span>' . esc_html( (string) ( $i['why'] ?? '' ) ) . '</span> <a href="#" class="myias-use-idea" data-idea="' . esc_attr( (string) ( $i['title'] ?? '' ) ) . '" data-goal="' . esc_attr( (string) ( $i['goal'] ?? '' ) ) . '" data-source="' . (int) ( $i['source_id'] ?? 0 ) . '">Utiliser</a></li>';
		}
		return $o . '</ul>';
	}

	/* ------------------------------------------------------------------ Calendrier */

	private static function page_calendar() {
		echo '<div id="myias-cal" class="myias-cal"><div class="myias-cal-bar"><button type="button" class="button" data-nav="-1">‹</button><h3 class="myias-cal-title"></h3><button type="button" class="button" data-nav="1">›</button><button type="button" class="button" data-nav="0">Aujourd’hui</button><span class="myias-cal-filter">' . self::nets_select( 'net' ) . '</span></div><div class="myias-cal-grid"></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div id="myias-panel" class="myias-panel" hidden><div class="myias-panel-in"><button type="button" class="myias-panel-x" aria-label="Fermer">×</button><div class="myias-panel-body"></div></div></div>';
	}

	/* ------------------------------------------------------------------ Publications */

	private static function page_posts() {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$net    = isset( $_GET['net'] ) ? sanitize_key( wp_unslash( $_GET['net'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$paged  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
		$counts = MYIAS_Posts::counts();
		echo '<div class="myias-tabs">';
		echo '<a href="' . esc_url( self::url( 'posts' ) ) . '" class="' . ( '' === $status ? 'is-on' : '' ) . '">Toutes <em>' . (int) array_sum( $counts ) . '</em></a>';
		foreach ( array( 'scheduled', 'draft', 'published', 'failed' ) as $st ) {
			echo '<a href="' . esc_url( self::url( 'posts', array( 'status' => $st ) ) ) . '" class="' . ( $st === $status ? 'is-on' : '' ) . ( 'failed' === $st && $counts[ $st ] ? ' is-bad' : '' ) . '">' . esc_html( MYIAS_Posts::status_label( $st ) ) . ' <em>' . (int) $counts[ $st ] . '</em></a>';
		}
		echo '<form method="get" class="myias-inline"><input type="hidden" name="page" value="myiasocial-posts"><input type="hidden" name="status" value="' . esc_attr( $status ) . '">' . self::nets_select( 'net', $net ) . '<button class="button">Filtrer</button></form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$rows = MYIAS_Posts::query( array( 'status' => $status ? array( $status ) : array(), 'network' => $net, 'limit' => 30, 'offset' => ( $paged - 1 ) * 30 ) );
		if ( ! $rows ) {
			echo '<div class="myias-card"><p class="myias-muted">Aucune publication.</p><a class="button button-primary" href="' . esc_url( self::url( 'studio' ) ) . '">Créer une publication</a></div>';
			return;
		}
		echo '<table class="widefat myias-table myias-posts"><thead><tr><th></th><th>Publication</th><th>Date</th><th>Statut</th><th>Audience</th><th>Engag.</th><th>Clics</th><th>Ventes</th><th>Score</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $p ) {
			$k    = MYIAS_Metrics::post_kpis( $p );
			$when = $p['published_at'] ? $p['published_at'] : $p['scheduled_at'];
			$img  = '';
			if ( ! empty( $p['media']['images'][0] ) ) {
				$im  = $p['media']['images'][0];
				$img = '<img src="' . esc_url( is_numeric( $im ) ? (string) wp_get_attachment_image_url( (int) $im, 'thumbnail' ) : $im ) . '" alt="">';
			}
			echo '<tr data-id="' . (int) $p['id'] . '"><td>' . MYIAS_Networks::badge( $p['network'], 26 ) . '</td><td class="myias-post-cell">' . $img . '<div>' . esc_html( wp_trim_words( $p['content'], 22 ) ) . ( $p['error'] ? '<br><small class="myias-err">' . esc_html( $p['error'] ) . '</small>' : '' ) . '</div></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td>' . esc_html( $when ? MYIAS_Posts::utc_to_local( $when, 'j M H:i' ) : '—' ) . '</td><td><span class="myias-st is-' . esc_attr( $p['status'] ) . '">' . esc_html( MYIAS_Posts::status_label( $p['status'] ) ) . '</span>' . ( 'published' === $p['status'] && 0 === strpos( (string) $p['remote_id'], 'publish:' ) ? '<br><small class="myias-muted">TikTok traite la publication…</small>' : '' ) . '</td>';
			echo '<td>' . esc_html( $k['audience'] ? number_format_i18n( $k['audience'] ) : '—' ) . '</td><td>' . esc_html( $k['engagement'] ? number_format_i18n( $k['engagement'] ) : '—' ) . '</td><td>' . esc_html( number_format_i18n( $k['clicks'] ) ) . '</td><td>' . esc_html( $k['orders'] ? $k['orders'] . ' · ' . self::money( $k['revenue'] ) : ( $k['leads'] ? $k['leads'] . ' contact(s)' : '—' ) ) . '</td><td>' . ( $p['score'] >= 0 ? '<span class="myias-score">' . (int) $p['score'] . '</span>' : '—' ) . '</td>';
			echo '<td class="myias-row-actions">';
			if ( $p['remote_url'] ) {
				echo '<a href="' . esc_url( $p['remote_url'] ) . '" target="_blank" rel="noopener">Voir</a> ';
			}
			if ( ! in_array( $p['status'], array( 'published', 'publishing' ), true ) ) {
				echo '<a href="' . esc_url( self::url( 'studio', array( 'edit' => $p['id'] ) ) ) . '">Modifier</a> <a href="#" data-act="publish">Publier</a> ';
			}
			echo '<a href="#" data-act="duplicate">Dupliquer</a> <a href="#" data-act="delete" class="myias-del">Supprimer</a></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="myias-pager">' . ( $paged > 1 ? '<a class="button" href="' . esc_url( self::url( 'posts', array( 'status' => $status, 'net' => $net, 'paged' => $paged - 1 ) ) ) . '">‹ Précédentes</a> ' : '' ) . ( count( $rows ) === 30 ? '<a class="button" href="' . esc_url( self::url( 'posts', array( 'status' => $status, 'net' => $net, 'paged' => $paged + 1 ) ) ) . '">Suivantes ›</a>' : '' ) . '</p>';
	}

	/* ------------------------------------------------------------------ Campagnes */

	public static function campaigns() {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT * FROM ' . MYIAS_DB::t( 'campaigns' ) . ' ORDER BY id DESC LIMIT 100', ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	private static function page_campaigns() {
		if ( ! MYIAS_Plan::can( 'campaigns' ) ) {
			echo self::card_open( 'Campagnes' ) . '<p>Regroupez vos publications autour d’un objectif (lancement, soldes, événement), avec dates et budget : MyIASocial calcule le coût, les clics, les ventes et le retour sur investissement de chaque campagne.</p>' . MYIAS_Plan::lock( 'Campagnes' ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		echo self::card_open( 'Nouvelle campagne' ) . '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="myias-form-grid">';
		wp_nonce_field( 'myias_campaign' );
		echo '<input type="hidden" name="action" value="myias_campaign"><label>Nom<input type="text" name="name" required placeholder="ex. Coffrets de Noël"></label><label>Objectif<select name="goal">';
		foreach ( MYIAS_Studio::GOALS as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select></label><label>Début<input type="date" name="starts_on" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label><label>Fin<input type="date" name="ends_on"></label><label>Budget (publicité, cadeaux…)<input type="number" step="0.01" min="0" name="budget" value="0"></label><label class="is-wide">Notes<input type="text" name="notes"></label><p><button class="button button-primary">Créer la campagne</button></p></form></section>';
		$camps = self::campaigns();
		if ( ! $camps ) {
			return;
		}
		echo '<table class="widefat myias-table"><thead><tr><th>Campagne</th><th>Objectif</th><th>Dates</th><th>Publications</th><th>Clics</th><th>Ventes</th><th>CA</th><th>Coût</th><th>ROI</th><th></th></tr></thead><tbody>';
		foreach ( $camps as $c ) {
			$posts = MYIAS_Posts::query( array( 'campaign_id' => $c['id'], 'limit' => 1000 ) );
			$clk   = 0;
			$ord   = 0;
			$rev   = 0;
			$cost  = (float) $c['budget'];
			foreach ( $posts as $p ) {
				$k     = MYIAS_Metrics::post_kpis( $p );
				$clk  += $k['clicks'];
				$ord  += $k['orders'];
				$rev  += $k['revenue'];
				$cost += $k['cost'];
			}
			global $wpdb;
			$extra = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, COALESCE(SUM(amount),0) s FROM " . MYIAS_DB::t( 'conversions' ) . " WHERE campaign_id = %d AND post_id = 0 AND kind = 'order'", $c['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$ord  += (int) $extra['n'];
			$rev  += (float) $extra['s'];
			$roi   = $cost > 0 ? round( 100 * ( $rev - $cost ) / $cost ) . ' %' : '—';
			echo '<tr><td><b>' . esc_html( $c['name'] ) . '</b>' . ( $c['notes'] ? '<br><small>' . esc_html( wp_trim_words( $c['notes'], 14 ) ) . '</small>' : '' ) . '</td><td>' . esc_html( MYIAS_Studio::GOALS[ $c['goal'] ] ?? $c['goal'] ) . '</td><td>' . esc_html( ( $c['starts_on'] ? wp_date( 'j M', strtotime( $c['starts_on'] ) ) : '' ) . ( $c['ends_on'] ? ' → ' . wp_date( 'j M', strtotime( $c['ends_on'] ) ) : '' ) ) . '</td><td>' . count( $posts ) . '</td><td>' . (int) $clk . '</td><td>' . (int) $ord . '</td><td>' . esc_html( self::money( $rev ) ) . '</td><td>' . esc_html( self::money( $cost ) ) . '</td><td><b>' . esc_html( $roi ) . '</b></td><td><a href="' . esc_url( self::url( 'studio', array( 'campaign' => $c['id'], 'goal' => $c['goal'] ) ) ) . '">+ publication</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function save_campaign() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_campaign' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( $name ) {
			MYIAS_DB::insert(
				'campaigns',
				array(
					'name'       => mb_substr( $name, 0, 190 ),
					'goal'       => isset( $_POST['goal'] ) ? sanitize_key( wp_unslash( $_POST['goal'] ) ) : 'visibility',
					'starts_on'  => ! empty( $_POST['starts_on'] ) ? sanitize_text_field( wp_unslash( $_POST['starts_on'] ) ) : null,
					'ends_on'    => ! empty( $_POST['ends_on'] ) ? sanitize_text_field( wp_unslash( $_POST['ends_on'] ) ) : null,
					'budget'     => isset( $_POST['budget'] ) ? (float) $_POST['budget'] : 0,
					'notes'      => isset( $_POST['notes'] ) ? sanitize_text_field( wp_unslash( $_POST['notes'] ) ) : '',
					'status'     => 'active',
					'created_at' => MYIAS_DB::now(),
				)
			);
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( 'Campagne créée.' ), self::url( 'campaigns' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ Statistiques */

	private static function period() {
		$d = isset( $_GET['days'] ) ? (int) $_GET['days'] : 30; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $d, array( 7, 30, 90, 365 ), true ) ? $d : 30;
	}

	private static function period_bar( $page ) {
		$d = self::period();
		$o = '<div class="myias-tabs">';
		foreach ( array( 7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 365 => '12 mois' ) as $k => $l ) {
			$o .= '<a class="' . ( $k === $d ? 'is-on' : '' ) . '" href="' . esc_url( self::url( $page, array( 'days' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		if ( 'stats' === $page ) {
			$o .= '<button type="button" class="button myias-sync" ' . ( MYIAS_Plan::can( 'metrics' ) ? '' : 'disabled title="Pro"' ) . '>Relever les statistiques maintenant</button>';
		}
		return $o . '</div>';
	}

	private static function page_stats() {
		$days = self::period();
		$s    = MYIAS_Metrics::summary( $days );
		$p    = MYIAS_Metrics::summary( $days, $days );
		$t    = $s['totals'];
		echo self::period_bar( 'stats' ); // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! MYIAS_Plan::can( 'metrics' ) ) {
			echo '<div class="myias-notice">Formule gratuite : clics, ventes et contacts sont mesurés sur votre site. Les statistiques des réseaux (audience, réactions, abonnés) sont relevées avec <a href="' . esc_url( self::url( 'license' ) ) . '">MyIASocial Pro</a>.</div>';
		}
		echo '<div class="myias-kpis">' . self::kpi( 'Publications', number_format_i18n( $t['posts'] ), self::delta( $t['posts'], $p['totals']['posts'] ) ) . self::kpi( 'Audience', number_format_i18n( $t['audience'] ), self::delta( $t['audience'], $p['totals']['audience'] ) ) . self::kpi( 'Engagement', number_format_i18n( $t['engagement'] ), self::delta( $t['engagement'], $p['totals']['engagement'] ), null !== $t['eng_rate'] ? 'taux ' . $t['eng_rate'] . ' %' : '' ) . self::kpi( 'Clics', number_format_i18n( $t['all_clicks'] ), self::delta( $t['all_clicks'], $p['totals']['all_clicks'] ) ) . self::kpi( 'Commandes', number_format_i18n( $t['all_orders'] ), self::delta( $t['all_orders'], $p['totals']['all_orders'] ), self::money( $t['all_revenue'] ) ) . self::kpi( 'Contacts', number_format_i18n( $t['all_leads'] ), self::delta( $t['all_leads'], $p['totals']['all_leads'] ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::card_open( 'Évolution' ) . self::chart( $s['daily'] ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::card_open( 'Par réseau' ) . '<table class="widefat myias-table"><thead><tr><th>Réseau</th><th>Publications</th><th>Audience</th><th>Engagement</th><th>Taux</th><th>Clics</th><th>Ventes</th><th>CA</th><th>ROI</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $s['networks'] ) {
			echo '<tr><td colspan="9" class="myias-muted">Pas encore de publication sur la période.</td></tr>';
		}
		foreach ( $s['networks'] as $id => $n ) {
			$net = MYIAS_Networks::get( $id );
			echo '<tr><td>' . MYIAS_Networks::badge( $id ) . ' ' . esc_html( $net ? $net->label : $id ) . '</td><td>' . (int) $n['posts'] . '</td><td>' . esc_html( number_format_i18n( $n['audience'] ) ) . '</td><td>' . esc_html( number_format_i18n( $n['engagement'] ) ) . '</td><td>' . esc_html( null === $n['eng_rate'] ? '—' : $n['eng_rate'] . ' %' ) . '</td><td>' . (int) $n['clicks'] . '</td><td>' . (int) $n['orders'] . '</td><td>' . esc_html( self::money( $n['revenue'] ) ) . '</td><td>' . esc_html( null === $n['roi'] ? '—' : $n['roi'] . ' %' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table></section>';
		echo '<div class="myias-grid2">' . self::card_open( 'Abonnés' ) . '<ul class="myias-list">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( MYIAS_Metrics::audience_growth( $days ) as $g ) {
			echo '<li>' . MYIAS_Networks::badge( $g['account']['network'] ) . ' ' . esc_html( $g['account']['name'] ) . ' <b>' . esc_html( $g['now'] >= 0 ? number_format_i18n( $g['now'] ) : 'n.c.' ) . '</b> ' . ( null !== $g['delta'] ? '<span class="' . ( $g['delta'] >= 0 ? 'myias-up' : 'myias-down' ) . '">' . esc_html( sprintf( '%+d', $g['delta'] ) ) . '</span>' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></section>' . self::card_open( 'Meilleurs moments pour publier' ) . self::heatmap() . '</section></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="myias-grid2">' . self::card_open( 'Top publications' ) . self::post_list( $s['top'] ) . '</section>' . self::card_open( 'À améliorer' ) . self::post_list( $s['flop'] ) . '</section></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function post_list( array $items ) {
		if ( ! $items ) {
			return '<p class="myias-muted">Les scores apparaissent 24 h après publication.</p>';
		}
		$o = '<ul class="myias-list">';
		foreach ( $items as $x ) {
			$o .= '<li>' . MYIAS_Networks::badge( $x['post']['network'] ) . ' <span class="myias-score">' . (int) $x['post']['score'] . '</span> ' . esc_html( wp_trim_words( $x['post']['content'], 14 ) ) . ' <small>' . esc_html( number_format_i18n( $x['kpi']['engagement'] ) . ' réactions · ' . $x['kpi']['clicks'] . ' clics' ) . '</small>' . ( $x['post']['remote_url'] ? ' <a href="' . esc_url( $x['post']['remote_url'] ) . '" target="_blank" rel="noopener">voir</a>' : '' ) . '</li>';
		}
		return $o . '</ul>';
	}

	/** Carte jours × heures des publications (score moyen). */
	private static function heatmap() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT published_at, score FROM " . MYIAS_DB::t( 'posts' ) . " WHERE status = 'published' AND score >= 0 AND published_at > %s", gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( count( (array) $rows ) < 5 ) {
			return '<p class="myias-muted">Après une quinzaine de publications, MyIASocial repère vos meilleurs jours et heures et s’en sert pour la file d’attente. En attendant, les horaires conseillés de chaque réseau sont utilisés.</p>';
		}
		$cells = array();
		foreach ( $rows as $r ) {
			$d                                 = new DateTime( $r['published_at'], new DateTimeZone( 'UTC' ) );
			$d->setTimezone( wp_timezone() );
			$cells[ (int) $d->format( 'N' ) ][ (int) floor( (int) $d->format( 'G' ) / 3 ) ][] = (int) $r['score'];
		}
		$days = array( 1 => 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim' );
		$o    = '<table class="myias-heat"><thead><tr><th></th>';
		for ( $b = 2; $b < 8; $b++ ) {
			$o .= '<th>' . ( $b * 3 ) . 'h</th>';
		}
		$o .= '</tr></thead><tbody>';
		foreach ( $days as $dn => $dl ) {
			$o .= '<tr><th>' . $dl . '</th>';
			for ( $b = 2; $b < 8; $b++ ) {
				$v  = isset( $cells[ $dn ][ $b ] ) ? array_sum( $cells[ $dn ][ $b ] ) / count( $cells[ $dn ][ $b ] ) : null;
				$o .= '<td' . ( null === $v ? '' : ' style="background:rgba(124,58,237,' . round( 0.12 + 0.88 * $v / 100, 2 ) . ')" title="score moyen ' . round( $v ) . ' (' . count( $cells[ $dn ][ $b ] ) . ')"' ) . '>' . ( null === $v ? '' : round( $v ) ) . '</td>';
			}
			$o .= '</tr>';
		}
		return $o . '</tbody></table>';
	}

	/* ------------------------------------------------------------------ Performance et ROI */

	private static function page_performance() {
		$days = self::period();
		echo self::period_bar( 'performance' ); // phpcs:ignore WordPress.Security.EscapeOutput
		$s = MYIAS_Metrics::summary( $days );
		$t = $s['totals'];
		echo '<div class="myias-kpis">' . self::kpi( 'Temps et budget investis', self::money( $t['cost'] ), '', 'taux horaire ' . self::money( MYIAS_Settings::get( 'hourly_rate', 35 ) ) . ' (réglages)' ) . self::kpi( 'Chiffre d’affaires attribué', self::money( $t['all_revenue'] ), '', $t['all_orders'] . ' commande(s)' ) . self::kpi( 'Coût par clic', $t['all_clicks'] ? self::money( $t['cost'] / $t['all_clicks'] ) : '—' ) . self::kpi( 'Coût par vente', $t['all_orders'] ? self::money( $t['cost'] / $t['all_orders'] ) : '—' ) . self::kpi( 'Retour sur investissement', null === $t['roi'] ? '—' : $t['roi'] . ' %', '', 'CA − coût, divisé par le coût' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="myias-notice">Comment c’est calculé : chaque lien publié passe par un lien court du site qui compte les clics ; les commandes WooCommerce et les formulaires envoyés dans les ' . (int) MYIAS_Settings::get( 'attribution_days', 30 ) . ' jours suivants sont rattachés à la publication. Le coût = temps passé × taux horaire + budget publicitaire. Le score (0-100) compare chaque publication à celles du même réseau : 40 % engagement, 30 % clics, 30 % ventes et contacts.</div>';
		$posts = MYIAS_Posts::query( array( 'status' => 'published', 'from' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), 'limit' => 200 ) );
		echo self::card_open( 'Rentabilité par publication' ) . '<table class="widefat myias-table"><thead><tr><th></th><th>Publication</th><th>Date</th><th>Clics</th><th>Taux de clic</th><th>Ventes</th><th>CA</th><th>Coût</th><th>ROI</th><th>Score</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $posts ) {
			echo '<tr><td colspan="10" class="myias-muted">Pas encore de publication sur la période.</td></tr>';
		}
		usort( $posts, function ( $a, $b ) {
			return (int) $b['score'] - (int) $a['score'];
		} );
		foreach ( $posts as $p ) {
			$k = MYIAS_Metrics::post_kpis( $p );
			echo '<tr><td>' . MYIAS_Networks::badge( $p['network'] ) . '</td><td>' . esc_html( wp_trim_words( $p['content'], 16 ) ) . '</td><td>' . esc_html( MYIAS_Posts::utc_to_local( $p['published_at'], 'j M' ) ) . '</td><td>' . (int) $k['clicks'] . '</td><td>' . esc_html( null === $k['ctr'] ? '—' : $k['ctr'] . ' %' ) . '</td><td>' . (int) $k['orders'] . ( $k['leads'] ? ' + ' . (int) $k['leads'] . ' contact(s)' : '' ) . '</td><td>' . esc_html( self::money( $k['revenue'] ) ) . '</td><td>' . esc_html( self::money( $k['cost'] ) ) . '</td><td><b>' . esc_html( null === $k['roi'] ? '—' : $k['roi'] . ' %' ) . '</b></td><td>' . ( $p['score'] >= 0 ? '<span class="myias-score">' . (int) $p['score'] . '</span>' : '—' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table></section>';
		$done = MYIAS_Advisor::list( 'done', 20 );
		if ( $done ) {
			echo self::card_open( 'Actions du conseiller : effet mesuré' ) . '<ul class="myias-list">'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $done as $a ) {
				echo '<li><b>' . esc_html( $a['title'] ) . '</b> — ' . esc_html( ! empty( $a['result']['summary'] ) ? $a['result']['summary'] : 'mesure en cours' ) . '</li>';
			}
			echo '</ul></section>';
		}
	}

	/* ------------------------------------------------------------------ Liens suivis */

	private static function page_links() {
		echo self::card_open( 'Créer un lien suivi', '<span class="myias-muted">pour une bio Instagram, un QR code, une newsletter, une publicité…</span>' ) . '<div class="myias-row" id="myias-newlink"><input type="url" placeholder="Adresse de destination (https://…)" class="l-url"><input type="text" placeholder="Nom (ex. bio Instagram)" class="l-label">' . self::nets_select( 'l-net', '', 'Réseau…' ) . '<button type="button" class="button button-primary">Créer</button></div><p class="myias-newlink-out"></p></section>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$links = MYIAS_Links::list_links( 200 );
		echo '<table class="widefat myias-table"><thead><tr><th>Lien court</th><th>Destination</th><th>Source</th><th>Clics</th><th>Commandes</th><th>CA</th><th>Contacts</th><th>Créé</th></tr></thead><tbody>';
		if ( ! $links ) {
			echo '<tr><td colspan="8" class="myias-muted">Les liens des publications apparaîtront ici dès la première publication avec un lien.</td></tr>';
		}
		foreach ( $links as $l ) {
			$short = MYIAS_Links::short_url( $l['code'] );
			echo '<tr><td><code class="myias-copy" title="Copier">' . esc_html( $short ) . '</code></td><td class="myias-url">' . esc_html( $l['url'] ) . '</td><td>' . ( $l['network'] ? MYIAS_Networks::badge( $l['network'] ) . ' ' : '' ) . esc_html( $l['label'] ? $l['label'] : ( $l['post_id'] ? 'publication #' . $l['post_id'] : '' ) ) . '</td><td><b>' . (int) $l['clicks'] . '</b></td><td>' . (int) $l['orders'] . '</td><td>' . esc_html( self::money( $l['revenue'] ) ) . '</td><td>' . (int) $l['leads'] . '</td><td>' . esc_html( MYIAS_Posts::utc_to_local( $l['created_at'], 'j M Y' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
	}

	/* ------------------------------------------------------------------ Réseaux */

	private static function network_help( $id ) {
		$h = array(
			'facebook'  => 'Une page Facebook dont vous êtes administrateur.',
			'instagram' => 'Compte professionnel ou créateur relié à une page Facebook (Instagram → Paramètres → Type de compte).',
			'threads'   => 'Votre profil Threads.',
			'linkedin'  => 'Votre profil et les pages entreprise que vous administrez.',
			'google'    => 'Votre fiche d’établissement Google (Business Profile).',
			'pinterest' => 'Compte professionnel recommandé ; chaque tableau devient un compte où publier.',
			'x'         => 'Votre compte X.',
			'tiktok'    => 'Compte TikTok ; publication de photos (carrousel) et de vidéos.',
			'youtube'   => 'Votre chaîne : publication de vidéos et statistiques.',
		);
		return $h[ $id ] ?? '';
	}

	private static function page_networks() {
		$accounts = MYIAS_Accounts::all();
		$by       = array();
		foreach ( $accounts as $a ) {
			$by[ $a['network'] ][] = $a;
		}
		if ( ! MYIAS_Plan::pro() ) {
			echo '<div class="myias-notice">Formule gratuite : ' . (int) count( $accounts ) . ' / ' . (int) MYIAS_Plan::FREE_ACCOUNTS . ' comptes connectés. <a href="' . esc_url( self::url( 'license' ) ) . '">Pro</a> : comptes illimités.</div>';
		}
		// Le service de connexion en un clic répond-il ? Sinon, pas de bouton qui mène à une page d'erreur.
		$st = MYIAS_Relay::status( isset( $_GET['myias_recheck'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $st['ok'] ) {
			echo '<div class="myias-notice is-warn"><b>Connexion en un clic indisponible pour le moment.</b> Le service de connexion (' . esc_html( wp_parse_url( MYIAS_Relay::server(), PHP_URL_HOST ) ) . ') ne répond pas (' . esc_html( $st['error'] ) . '). Bluesky, Mastodon, Telegram et Discord se connectent quand même, directement ci-dessous. <a href="' . esc_url( self::url( 'networks', array( 'myias_recheck' => 1 ) ) ) . '">Vérifier à nouveau</a></div>';
		}
		echo '<div class="myias-nets">';
		foreach ( MYIAS_Networks::all() as $id => $n ) {
			echo '<section class="myias-net" style="--net:' . esc_attr( $n->color ) . '"><header>' . MYIAS_Networks::badge( $id, 34 ) . '<div><h3>' . esc_html( $n->label ) . '</h3><small>' . esc_html( 'relay' === $n->connect ? 'Connexion sécurisée en un clic' : 'Connexion par identifiants (sans application à faire valider)' ) . '</small></div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( $by[ $id ] ?? array() as $a ) {
				echo '<div class="myias-acc" data-id="' . (int) $a['id'] . '">' . ( $a['avatar'] ? '<img src="' . esc_url( $a['avatar'] ) . '" alt="">' : '<span class="myias-acc-av">' . esc_html( mb_substr( $a['name'], 0, 1 ) ) . '</span>' ) . '<div><b>' . esc_html( $a['name'] ) . '</b><small>' . esc_html( ( $a['followers'] >= 0 ? number_format_i18n( $a['followers'] ) . ' abonnés · ' : '' ) . ( 'ok' === $a['status'] ? 'connecté' : 'à reconnecter' ) ) . '</small></div><button type="button" class="button-link myias-disconnect">Déconnecter</button></div>';
			}
			if ( 'relay' === $n->connect ) {
				$avail = $st['ok'] && ! empty( $st['networks'][ $id ] );
				echo '<p class="myias-muted">' . esc_html( self::network_help( $id ) ) . '</p>' . ( $avail ? '<a class="button button-primary" href="' . esc_url( MYIAS_Relay::connect_url( $id ) ) . '">' . ( empty( $by[ $id ] ) ? 'Connecter' : 'Ajouter / reconnecter' ) . '</a>' : '<button type="button" class="button" disabled>' . ( $st['ok'] ? 'Bientôt disponible' : 'Indisponible pour le moment' ) . '</button>' );
			} else {
				echo '<details' . ( empty( $by[ $id ] ) ? '' : '' ) . '><summary class="button">' . ( empty( $by[ $id ] ) ? 'Connecter' : 'Ajouter un compte' ) . '</summary><form class="myias-connect" data-network="' . esc_attr( $id ) . '">';
				foreach ( $n->fields() as $k => $f ) {
					echo '<label>' . esc_html( $f['label'] ) . '<input name="' . esc_attr( $k ) . '" type="' . ( ! empty( $f['secret'] ) ? 'password' : 'text' ) . '" placeholder="' . esc_attr( $f['placeholder'] ) . '" autocomplete="off"></label>' . ( $f['help'] ? '<small>' . esc_html( $f['help'] ) . '</small>' : '' );
				}
				echo '<button class="button button-primary">Vérifier et connecter</button><span class="myias-connect-msg"></span></form></details>';
			}
			echo '</section>';
		}
		echo '</div><p class="myias-muted">Les connexions « en un clic » passent par le service sécurisé de MAM-COM (licences.mam-com.com), qui fait valider une fois pour toutes les applications auprès de Meta, LinkedIn, Google, Pinterest, X et TikTok. Vos jetons d’accès sont ensuite enregistrés chiffrés sur votre site uniquement.</p>';
	}

	/* ------------------------------------------------------------------ Marque */

	private static function page_brand() {
		$s = MYIAS_Settings::all() + MYIAS_Settings::defaults();
		echo '<section class="myias-card"><div class="myias-row"><p>L’IA peut remplir ce profil en lisant votre site ; vous le corrigez ensuite.</p><button type="button" class="button" id="myias-analyze"><span class="dashicons dashicons-superhero-alt"></span> Remplir avec l’IA d’après mon site</button><span class="myias-analyze-msg"></span></div><div id="myias-net-reco"></div></section>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="myias-card myias-form" id="myias-brand-form">';
		wp_nonce_field( 'myias_save' );
		echo '<input type="hidden" name="action" value="myias_save"><input type="hidden" name="section" value="brand">';
		$f = array(
			'brand_name'     => array( 'Nom de la marque', 'text', get_bloginfo( 'name' ) ),
			'brand_sector'   => array( 'Secteur d’activité', 'text', 'ex. caviste en ligne, restaurant, agence immobilière…' ),
			'brand_about'    => array( 'Présentation (ce que vous faites, ce qui vous distingue)', 'textarea', '' ),
			'brand_audience' => array( 'Clientèle visée', 'textarea', 'ex. amateurs de vin 35-65 ans, professionnels de la restauration…' ),
			'brand_hashtags' => array( 'Vos mots-clés (#) habituels', 'text', '#vin #bordeaux' ),
			'brand_cta'      => array( 'Appel à l’action préféré', 'text', 'ex. Découvrez la sélection sur notre site' ),
			'brand_avoid'    => array( 'À éviter', 'text', 'ex. tutoiement, superlatifs, sujets politiques' ),
			'seo_keywords'   => array( 'Mots-clés de recherche (SEO social) — ce que vos clients tapent pour vous trouver, séparés par des virgules', 'textarea', 'ex. vin bio bordeaux, cadeau vin, caviste en ligne, idée apéro' ),
		);
		foreach ( $f as $k => $x ) {
			echo '<label>' . esc_html( $x[0] ) . ( 'textarea' === $x[1] ? '<textarea name="' . esc_attr( $k ) . '" rows="3" placeholder="' . esc_attr( $x[2] ) . '">' . esc_textarea( (string) $s[ $k ] ) . '</textarea>' : '<input type="text" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $s[ $k ] ) . '" placeholder="' . esc_attr( $x[2] ) . '">' ) . '</label>';
		}
		echo '<div class="myias-row2"><label>Ton<select name="brand_tone">';
		foreach ( MYIAS_Studio::TONES as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['brand_tone'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label><label>Émojis<select name="brand_emojis">';
		foreach ( array( 'aucun' => 'Aucun', 'peu' => 'Quelques-uns', 'beaucoup' => 'Volontiers' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['brand_emojis'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label><label>Langue des publications<input type="text" name="brand_language" value="' . esc_attr( (string) $s['brand_language'] ) . '" placeholder="' . esc_attr( MYIAS_Studio::language() ) . '"></label></div>';
		echo '<p class="myias-seo-kw"><button type="button" class="button" id="myias-seo-suggest"><span class="dashicons dashicons-search"></span> Proposer des mots-clés de recherche avec l’IA</button> <span class="myias-muted myias-seo-kw-msg"></span></p>';
		echo '<p><button class="button button-primary">Enregistrer</button></p></form>';
	}

	/* ------------------------------------------------------------------ Réglages */

	private static function page_publishing() {
		self::page_settings( 'pub' );
	}

	/** Réglages : $part « ai » (Intelligence artificielle) ou « pub » (Publication et suivi). */
	private static function page_settings( $part = 'ai' ) {
		$s = MYIAS_Settings::all() + MYIAS_Settings::defaults();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="myias-form">';
		wp_nonce_field( 'myias_save' );
		echo '<input type="hidden" name="action" value="myias_save"><input type="hidden" name="section" value="settings"><input type="hidden" name="part" value="' . esc_attr( 'pub' === $part ? 'pub' : 'ai' ) . '">';
		if ( 'pub' !== $part ) {

		// IA : une seule IA, ou plusieurs dans l'ordre (relais automatique en cas de quota ou de panne).
		$chain = array_values( (array) $s['provider_chain'] );
		$mode  = 'single' === $s['ai_mode'] ? 'single' : 'chain';
		$all   = MYIAS_AI::providers();
		$ids   = array_merge( array_values( array_intersect( $chain, array_keys( $all ) ) ), array_values( array_diff( array_keys( $all ), $chain ) ) );
		echo '<section class="myias-card" id="ai"><h3>Intelligence artificielle</h3>';
		MYIAS_Keyring::render();
		echo '<div class="myias-ai-mode"><label class="myias-choice' . ( 'chain' === $mode ? ' is-on' : '' ) . '"><input type="radio" name="ai_mode" value="chain"' . checked( $mode, 'chain', false ) . '><b>Plusieurs IA, dans l’ordre</b><small>Si la première atteint son quota ou ne répond pas, la suivante prend le relais. Recommandé avec les offres gratuites.</small></label><label class="myias-choice' . ( 'single' === $mode ? ' is-on' : '' ) . '"><input type="radio" name="ai_mode" value="single"' . checked( $mode, 'single', false ) . '><b>Une seule IA</b><small>Toujours la même : réponses plus régulières, mais rien ne prend le relais en cas de quota atteint.</small></label></div>';
		echo '<p class="myias-muted myias-ai-help">' . ( 'single' === $mode ? 'Choisissez l’IA à utiliser.' : 'Cochez les IA à utiliser et rangez-les avec les flèches : la première est utilisée en priorité.' ) . ' Google Gemini et Groq ont une offre gratuite suffisante pour commencer.</p><ol class="myias-ai-list" data-mode="' . esc_attr( $mode ) . '">';
		foreach ( $ids as $id ) {
			$pr  = $all[ $id ];
			$pos = array_search( $id, $chain, true );
			$on  = false !== $pos && ( 'chain' === $mode || 0 === $pos );
			$key = MYIAS_AI::key( $id );
			$cool = MYIAS_AI::cooling( $id );
			$state = MYIAS_AI::ready( $id ) ? ( $cool ? '<span class="myias-tag is-moyen">en pause (quota) jusqu’à ' . esc_html( wp_date( 'H:i', (int) $cool ) ) . '</span>' : '<span class="myias-tag is-fort">prête</span>' ) : '<span class="myias-tag">clé à saisir</span>';
			echo '<li class="myias-ai' . ( $on ? ' is-on' : '' ) . '" data-id="' . esc_attr( $id ) . '"><div class="myias-ai-head"><span class="myias-ai-rank"></span><label class="myias-check"><input type="checkbox" class="myias-ai-use" name="ai_use[]" value="' . esc_attr( $id ) . '"' . checked( $on, true, false ) . '> <b>' . esc_html( $pr['label'] ) . '</b>' . ( ! empty( $pr['free'] ) ? ' <span class="myias-tag is-fort">gratuit</span>' : '' ) . '</label> ' . $state . '<span class="myias-ai-move"><button type="button" class="button-link" data-move="-1" aria-label="Monter">▲</button><button type="button" class="button-link" data-move="1" aria-label="Descendre">▼</button></span><input type="hidden" class="myias-ai-order" name="ai_order[' . esc_attr( $id ) . ']" value="' . esc_attr( false === $pos ? '99' : (string) ( $pos + 1 ) ) . '"></div><div class="myias-ai-body">'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( ! in_array( $pr['type'], array( 'wpai', 'mamcom' ), true ) ) {
				if ( 'custom' === $id ) {
					echo '<input type="url" name="custom_base" value="' . esc_attr( (string) $s['custom_base'] ) . '" placeholder="https://mon-serveur/v1">';
				}
				echo '<input type="password" name="' . esc_attr( $id ) . '_key" value="" placeholder="' . esc_attr( $key ? 'Clé enregistrée ••••' . substr( $key, -4 ) : 'Clé d’API' ) . '" autocomplete="off">';
				echo '<input type="text" name="' . esc_attr( $id ) . '_model" value="' . esc_attr( (string) MYIAS_Settings::get( $id . '_model', '' ) ) . '" placeholder="' . esc_attr( $pr['model'] ) . '" list="myias-models-' . esc_attr( $id ) . '"><datalist id="myias-models-' . esc_attr( $id ) . '">';
				foreach ( (array) $pr['models'] as $m ) {
					echo '<option value="' . esc_attr( $m ) . '">';
				}
				echo '</datalist>' . ( $pr['key_url'] ? '<a href="' . esc_url( $pr['key_url'] ) . '" target="_blank" rel="noopener">obtenir une clé</a>' : '' );
			}
			echo '<small>' . esc_html( $pr['note'] ) . '</small></div></li>';
		}
		echo '</ol><script>(function(){var l=document.querySelector(".myias-ai-list");if(!l){return;}var help=document.querySelector(".myias-ai-help");function mode(){var c=document.querySelector("input[name=ai_mode]:checked");return c?c.value:"chain";}function sync(){var m=mode(),n=0;l.dataset.mode=m;[].forEach.call(document.querySelectorAll(".myias-choice"),function(x){x.classList.toggle("is-on",x.querySelector("input").checked);});[].forEach.call(l.children,function(li,i){var cb=li.querySelector(".myias-ai-use");li.classList.toggle("is-on",cb.checked);li.querySelector(".myias-ai-order").value=i+1;li.querySelector(".myias-ai-rank").textContent=cb.checked&&m==="chain"?(++n):"";});if(help){help.firstChild.nodeValue=m==="single"?"Choisissez l’IA à utiliser. Google Gemini et Groq ont une offre gratuite suffisante pour commencer.":"Cochez les IA à utiliser et rangez-les avec les flèches : la première est utilisée en priorité. Google Gemini et Groq ont une offre gratuite suffisante pour commencer.";}}l.addEventListener("click",function(e){var b=e.target.closest("[data-move]");if(!b){return;}var li=b.closest("li"),d=+b.dataset.move;if(d<0&&li.previousElementSibling){l.insertBefore(li,li.previousElementSibling);}else if(d>0&&li.nextElementSibling){l.insertBefore(li.nextElementSibling,li);}sync();});l.addEventListener("change",function(e){if(e.target.classList.contains("myias-ai-use")&&e.target.checked&&mode()==="single"){[].forEach.call(l.querySelectorAll(".myias-ai-use"),function(x){if(x!==e.target){x.checked=false;}});l.insertBefore(e.target.closest("li"),l.firstChild);}sync();});[].forEach.call(document.querySelectorAll("input[name=ai_mode]"),function(r){r.addEventListener("change",function(){if(mode()==="single"){var on=l.querySelectorAll(".myias-ai-use:checked");for(var i=1;i<on.length;i++){on[i].checked=false;}}sync();});});sync();})();</script></section>';

		MYIAS_Imagegen::settings_card();
		}
		if ( 'pub' === $part ) {
		// Automatisations.
		echo '<section class="myias-card" id="auto"><h3>Automatisations' . ( MYIAS_Plan::can( 'auto' ) ? '' : ' <span class="myias-tag">Pro</span>' ) . '</h3>';
		echo '<label class="myias-check"><input type="checkbox" name="auto_draft_post" value="1"' . checked( $s['auto_draft_post'], 1, false ) . '> Nouvel article publié : l’IA prépare les publications pour les réseaux</label>';
		if ( post_type_exists( 'product' ) ) {
			echo '<label class="myias-check"><input type="checkbox" name="auto_draft_product" value="1"' . checked( $s['auto_draft_product'], 1, false ) . '> Nouveau produit publié : l’IA prépare les publications</label>';
		}
		echo '<label class="myias-check"><input type="checkbox" name="auto_publish" value="1"' . checked( $s['auto_publish'], 1, false ) . '> Les mettre directement dans la file (sinon : brouillons à valider)</label>';
		echo '<p>Comptes concernés :</p><div class="myias-acc-checks">';
		foreach ( MYIAS_Accounts::all() as $a ) {
			echo '<label class="myias-check"><input type="checkbox" name="auto_networks[]" value="' . (int) $a['id'] . '"' . checked( in_array( (int) $a['id'], array_map( 'intval', (array) $s['auto_networks'] ), true ), true, false ) . '> ' . MYIAS_Networks::badge( $a['network'] ) . ' ' . esc_html( $a['name'] ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div><small class="myias-muted">Aucun coché = tous les comptes.</small>';
		echo '<label class="myias-check"><input type="checkbox" name="recycle" value="1"' . checked( $s['recycle'], 1, false ) . '> Recycler les meilleures publications intemporelles (score ≥ 60) après <input type="number" name="recycle_days" min="14" value="' . (int) $s['recycle_days'] . '" class="small-text"> jours</label></section>';

		// Créneaux.
		echo '<section class="myias-card" id="slots"><h3>Créneaux de la file d’attente</h3><p class="myias-muted">« Au meilleur moment » place chaque publication sur le prochain créneau libre du réseau. Sans réglage, MyIASocial utilise vos meilleurs horaires constatés (après une quinzaine de publications), sinon ceux conseillés pour chaque réseau. Format : <code>lun 12, mer 18, sam 10</code>.</p>';
		$days = array( 1 => 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim' );
		$used = array_unique( array_merge( wp_list_pluck( MYIAS_Accounts::all(), 'network' ), array_keys( (array) $s['slots'] ) ) );
		if ( ! $used ) {
			echo '<p class="myias-muted">Connectez un réseau pour régler ses créneaux.</p>';
		}
		foreach ( $used as $id ) {
			$n = MYIAS_Networks::get( $id );
			if ( ! $n ) {
				continue;
			}
			$cur = array();
			foreach ( ! empty( $s['slots'][ $id ] ) ? $s['slots'][ $id ] : array() as $sl ) {
				$cur[] = $days[ (int) $sl[0] ] . ' ' . (int) $sl[1];
			}
			$def = array();
			foreach ( MYIAS_Posts::slots( $id ) as $sl ) {
				$def[] = $days[ (int) $sl[0] ] . ' ' . (int) $sl[1];
			}
			echo '<label class="myias-slot">' . MYIAS_Networks::badge( $id ) . ' ' . esc_html( $n->label ) . '<input type="text" name="slots[' . esc_attr( $id ) . ']" value="' . esc_attr( implode( ', ', $cur ) ) . '" placeholder="' . esc_attr( implode( ', ', $def ) ) . '"></label>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</section>';

		// Suivi et ventes.
		echo '<section class="myias-card" id="tracking"><h3>Suivi des clics et des ventes</h3>';
		echo '<label class="myias-check"><input type="checkbox" name="track_links" value="1"' . checked( $s['track_links'], 1, false ) . '> Remplacer les liens publiés par des liens suivis du site (recommandé)</label>';
		echo '<div class="myias-row2"><label>Adresse des liens courts<input type="text" name="link_base" value="' . esc_attr( (string) $s['link_base'] ) . '"><small>' . esc_html( home_url( '/' . MYIAS_Links::base() . '/abc123' ) ) . '</small></label><label>Durée d’attribution (jours)<input type="number" name="attribution_days" min="1" max="90" value="' . (int) $s['attribution_days'] . '"></label><label>Votre taux horaire (calcul du coût)<input type="number" name="hourly_rate" min="0" step="0.5" value="' . esc_attr( (string) $s['hourly_rate'] ) . '"></label></div>';
		$yp = (string) ( $s['youtube_privacy'] ?? 'public' );
		echo '<div class="myias-row2"><label>Visibilité des vidéos YouTube<select name="youtube_privacy">';
		foreach ( array( 'public' => 'Publique', 'unlisted' => 'Non répertoriée (visible avec le lien)', 'private' => 'Privée (vous seul)' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $yp, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label></div>';
		echo '<small class="myias-muted">Aucune adresse IP n’est stockée ; le cookie de suivi est propre à votre site (mentionnez-le dans votre politique de confidentialité). Commandes WooCommerce et formulaires (Contact Form 7, WPForms, Gravity Forms, Elementor, Fluent Forms) sont détectés automatiquement.</small></section>';

		// Rapports.
		echo '<section class="myias-card" id="report"><h3>Rapport' . ( MYIAS_Plan::can( 'report' ) ? '' : ' <span class="myias-tag">Pro</span>' ) . '</h3><label class="myias-check"><input type="checkbox" name="report_weekly" value="1"' . checked( $s['report_weekly'], 1, false ) . '> Rapport et plan d’actions chaque semaine par e-mail</label><label>Adresse<input type="email" name="report_email" value="' . esc_attr( (string) $s['report_email'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"></label>' . ( MYIAS_Plan::can( 'report' ) ? '<button type="button" class="button" id="myias-test-report">Envoyer le rapport maintenant</button>' : '' ) . '</section>';
		}
		echo '<p class="myias-save-sticky"><button class="button button-primary button-hero">Enregistrer</button></p></form>';
	}

	/** Enregistrement des réglages et du profil de marque. */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_save' );
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$v       = array();
		if ( 'brand' === $section ) {
			foreach ( array( 'brand_name', 'brand_sector', 'brand_hashtags', 'brand_cta', 'brand_avoid', 'brand_language', 'brand_tone', 'brand_emojis' ) as $k ) {
				$v[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
			}
			foreach ( array( 'brand_about', 'brand_audience', 'seo_keywords' ) as $k ) {
				$v[ $k ] = isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : '';
			}
			MYIAS_Settings::update( $v );
			wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( 'Profil de marque enregistré.' ), self::url( 'brand' ) ) );
			exit;
		}
		$part = isset( $_POST['part'] ) && 'pub' === $_POST['part'] ? 'pub' : 'ai';
		if ( 'ai' === $part ) {
		// IA : ordre des fournisseurs cochés.
		$use   = isset( $_POST['ai_use'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['ai_use'] ) ) : array();
		$order = isset( $_POST['ai_order'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ai_order'] ) ) : array();
		usort( $use, function ( $a, $b ) use ( $order ) {
			return ( $order[ $a ] ?? 99 ) - ( $order[ $b ] ?? 99 );
		} );
		$v['provider_chain'] = array_values( array_intersect( $use, array_keys( MYIAS_AI::providers() ) ) );
		$v['ai_mode']        = isset( $_POST['ai_mode'] ) && 'single' === $_POST['ai_mode'] ? 'single' : 'chain';
		if ( 'single' === $v['ai_mode'] ) {
			$v['provider_chain'] = array_slice( $v['provider_chain'], 0, 1 );
		}
		foreach ( array_keys( MYIAS_AI::providers() ) as $id ) {
			$key = isset( $_POST[ $id . '_key' ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $id . '_key' ] ) ) ) : '';
			if ( '' !== $key ) {
				$v[ $id . '_key' ] = $key;
			}
			if ( isset( $_POST[ $id . '_model' ] ) ) {
				$v[ $id . '_model' ] = sanitize_text_field( wp_unslash( $_POST[ $id . '_model' ] ) );
			}
		}
		$v['custom_base'] = isset( $_POST['custom_base'] ) ? esc_url_raw( wp_unslash( $_POST['custom_base'] ) ) : '';
		$v               = array_merge( $v, MYIAS_Imagegen::settings_values( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification -- vérifié plus haut (check_admin_referer).
		MYIAS_Settings::update( $v );
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( 'Réglages de l’IA enregistrés.' ), self::url( 'settings' ) ) );
		exit;
		}
		foreach ( array( 'auto_draft_post', 'auto_draft_product', 'auto_publish', 'recycle', 'track_links', 'report_weekly' ) as $k ) {
			$v[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
		}
		$v['auto_networks']    = isset( $_POST['auto_networks'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['auto_networks'] ) ) : array();
		$v['recycle_days']     = isset( $_POST['recycle_days'] ) ? max( 14, (int) $_POST['recycle_days'] ) : 60;
		$v['link_base']        = isset( $_POST['link_base'] ) ? sanitize_title( wp_unslash( $_POST['link_base'] ) ) : 'go';
		$v['attribution_days'] = isset( $_POST['attribution_days'] ) ? min( 90, max( 1, (int) $_POST['attribution_days'] ) ) : 30;
		$v['hourly_rate']      = isset( $_POST['hourly_rate'] ) ? max( 0, (float) $_POST['hourly_rate'] ) : 35;
		$v['report_email']     = isset( $_POST['report_email'] ) ? sanitize_email( wp_unslash( $_POST['report_email'] ) ) : '';
		$v['youtube_privacy']  = isset( $_POST['youtube_privacy'] ) && in_array( $_POST['youtube_privacy'], array( 'public', 'unlisted', 'private' ), true ) ? sanitize_key( wp_unslash( $_POST['youtube_privacy'] ) ) : 'public';
		// Créneaux : « lun 12, mer 18 ».
		$map   = array( 'lun' => 1, 'mar' => 2, 'mer' => 3, 'jeu' => 4, 'ven' => 5, 'sam' => 6, 'dim' => 7 );
		$slots = array();
		foreach ( isset( $_POST['slots'] ) ? (array) wp_unslash( $_POST['slots'] ) : array() as $net => $txt ) {
			$net = sanitize_key( $net );
			foreach ( preg_split( '/[,;]+/', strtolower( remove_accents( sanitize_text_field( $txt ) ) ) ) as $part ) {
				if ( preg_match( '/(lun|mar|mer|jeu|ven|sam|dim)\w*\s*(\d{1,2})/', $part, $m ) && (int) $m[2] < 24 ) {
					$slots[ $net ][] = array( $map[ $m[1] ], (int) $m[2] );
				}
			}
		}
		$v['slots'] = $slots;
		MYIAS_Settings::update( $v );
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( 'Réglages de publication enregistrés.' ), self::url( 'publishing' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ Licence */

	private static function page_license() {
		$s = MYIAS_License::state();
		echo '<section class="myias-card"><h3>Formule ' . esc_html( MYIAS_Plan::pro() ? 'Pro' : 'gratuite' ) . '</h3>';
		echo '<table class="myias-compare"><thead><tr><th></th><th>Gratuit</th><th>Pro</th></tr></thead><tbody>';
		$rows = array(
			array( 'Comptes connectés', MYIAS_Plan::FREE_ACCOUNTS, 'illimités' ),
			array( 'Rédaction IA depuis le site', MYIAS_Plan::FREE_AI_MONTH . ' / mois', 'illimitée' ),
			array( 'Calendrier, file d’attente, publication express', '✓', '✓' ),
			array( 'Liens suivis, clics, ventes et contacts attribués', '✓', '✓' ),
			array( 'Statistiques des réseaux (audience, réactions, abonnés)', '—', '✓' ),
			array( 'Conseiller IA et plan d’actions mesuré', '—', '✓' ),
			array( 'Campagnes et ROI', '—', '✓' ),
			array( 'Brouillons automatiques, recyclage, rapport hebdomadaire', '—', '✓' ),
			array( 'Validation par le client, rapport PDF mensuel, liens par collaborateur', '—', '✓' ),
			array( 'Pilotage depuis Claude et ChatGPT', '—', '✓' ),
			array( 'Garde-fou avant publication (prix, stock, liens, loi Évin)', '✓', '✓' ),
			array( 'Relecture par l’IA, agents programmés, messagerie, catalogue boutique, valeur client', '—', '✓' ),
			array( 'Boost conseillé, ambassadeurs, espace client, langues', '—', '✓' ),
			array( 'Tendances Google et temps forts', '✓', '✓' ),
		);
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( (string) $r[1] ) . '</td><td><b>' . esc_html( (string) $r[2] ) . '</b></td></tr>';
		}
		echo '</tbody></table></section>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="myias-card">';
		wp_nonce_field( 'myias_license' );
		echo '<input type="hidden" name="action" value="myias_license"><h3>Clé de licence</h3>';
		if ( MYIAS_License::key() ) {
			echo '<p>Clé : <code>' . esc_html( MYIAS_License::masked() ) . '</code> — ' . ( MYIAS_License::is_valid() ? '<b class="myias-up">valide</b>' : '<b class="myias-down">' . esc_html( (string) ( $s['message'] ?? 'non valide' ) ) . '</b>' ) . ( ! empty( $s['expires_at'] ) ? ' · jusqu’au ' . esc_html( wp_date( 'j F Y', strtotime( $s['expires_at'] ) ) ) : '' ) . '</p><button class="button" name="do" value="check">Vérifier</button> <button class="button" name="do" value="deactivate">Libérer la licence de ce site</button>';
		} else {
			echo '<p><input type="text" name="key" class="regular-text" placeholder="MYIA-XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off"> <button class="button button-primary" name="do" value="activate">Activer</button></p><p class="myias-muted">Pas encore de licence ? <a href="https://mam-com.com" target="_blank" rel="noopener">mam-com.com</a></p>';
		}
		$d = MYIAS_Updater::diag();
		echo '<p class="myias-muted">Mises à jour : ' . esc_html( ! empty( $d['version'] ) ? 'dernière version ' . $d['version'] : ( ! empty( $d['error'] ) ? $d['error'] : 'pas encore vérifié' ) ) . '</p></form>';
	}

	public static function save_license() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_license' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = '';
		if ( 'activate' === $do ) {
			$r   = MYIAS_License::activate( isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '' );
			$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Licence activée : bienvenue dans MyIASocial Pro !';
		} elseif ( 'deactivate' === $do ) {
			MYIAS_License::deactivate();
			$msg = 'Licence libérée.';
		} else {
			MYIAS_License::check();
			$msg = MYIAS_License::is_valid() ? 'Licence valide.' : 'Licence non valide.';
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), self::url( 'license' ) ) );
		exit;
	}
}
