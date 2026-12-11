<?php
/**
 * Tendances : tendances Google du jour, temps forts, questions des visiteurs (My IAssistant) et sujets que le site
 * ne couvre pas encore → une publication préparée en un clic, avec le produit du catalogue qui s'y prête.
 * Lien avec My IA Doctor : une page liée en panne ou lente lui est signalée (action myia_visitor_issue).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Trends {

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_trends', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_myias_trends', array( __CLASS__, 'post' ) );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'studio' === $k ) {
				$out['trends'] = array( 'Tendances', 'dashicons-chart-area', 'Créer', 'Ce que les gens cherchent aujourd’hui, ce que vos visiteurs demandent, et les temps forts : une publication prête en un clic.' );
			}
		}
		return $out + array( 'trends' => array( 'Tendances', 'dashicons-chart-area', 'Créer', 'Tendances et idées.' ) );
	}

	/* ------------------------------------------------------------------ My IAssistant */

	public static function assistant() {
		return class_exists( 'MYIA_Stats' ) && method_exists( 'MYIA_Stats', 'top_questions' );
	}

	/** Questions les plus posées par les visiteurs à My IAssistant. */
	public static function visitor_questions( $days = 14, $limit = 12 ) {
		if ( ! self::assistant() ) {
			return array();
		}
		try {
			$rows = (array) MYIA_Stats::top_questions( $days, $limit );
		} catch ( \Throwable $e ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $r ) {
			if ( ! empty( $r['q'] ) ) {
				$out[] = array( 'q' => mb_substr( sanitize_text_field( (string) $r['q'] ), 0, 200 ), 'n' => (int) ( $r['n'] ?? 1 ), 'unknown' => (int) ( $r['unknown'] ?? 0 ) );
			}
		}
		return $out;
	}

	/** Sujets demandés qu'aucune page ne couvre (My IAssistant). */
	public static function gaps() {
		$g = apply_filters( 'myia_content_gaps', array() );
		return array_values( array_filter( (array) $g, function ( $t ) {
			return is_array( $t ) && ! empty( $t['title'] );
		} ) );
	}

	/* ------------------------------------------------------------------ My IA Doctor */

	public static function doctor() {
		return (bool) has_action( 'myia_visitor_issue' );
	}

	/** Signale à My IA Doctor une page du site en panne ou lente (une fois par jour et par page). */
	public static function report( $url, $why ) {
		if ( ! self::doctor() || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return false;
		}
		$k = 'myias_doc_' . md5( $url . '|' . mb_substr( $why, 0, 25 ) );
		if ( get_transient( $k ) ) {
			return false;
		}
		set_transient( $k, 1, DAY_IN_SECONDS );
		do_action( 'myia_visitor_issue', array( 'message' => 'MyIASocial : ' . $why, 'url' => esc_url_raw( $url ), 'js' => array(), 'lang' => 'fr', 'ua' => 'MyIASocial/' . MYIAS_VERSION, 'via' => 'MyIASocial' ) );
		return true;
	}

	/* ------------------------------------------------------------------ Préparation */

	/** Brouillons pour un sujet : l'IA choisit le produit ou l'article du site qui s'y prête le mieux. */
	public static function prepare( $subject, $why = '' ) {
		$subject = mb_substr( sanitize_text_field( $subject ), 0, 200 );
		if ( '' === $subject ) {
			return new WP_Error( 'myias', 'Sujet vide.' );
		}
		$acc = wp_list_pluck( MYIAS_Accounts::all(), 'network', 'id' );
		if ( ! $acc ) {
			return new WP_Error( 'myias', 'Aucun compte connecté.' );
		}
		$cat = array();
		foreach ( get_posts( array( 'post_type' => post_type_exists( 'product' ) ? array( 'product', 'post' ) : array( 'post' ), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 60, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			$cat[ (int) $p->ID ] = $p->post_type . ' #' . $p->ID . ' : ' . html_entity_decode( get_the_title( $p ) );
		}
		$pick = 0;
		if ( $cat ) {
			$j = MYIAS_Studio::ask_json( 'Tu choisis, parmi les contenus du site, celui qui se prête le mieux à une publication sur ce sujet, seulement si le lien est naturel. ' . MYIAS_Studio::brand() . 'Format : {"id":0}', 'Sujet : ' . $subject . ( $why ? ' (' . $why . ')' : '' ) . "\nContenus :\n" . implode( "\n", $cat ) );
			if ( is_wp_error( $j ) ) {
				return $j;
			}
			$pick = isset( $cat[ (int) ( $j['id'] ?? 0 ) ] ) ? (int) $j['id'] : 0;
		}
		$type = $pick ? get_post_type( $pick ) : 'idea';
		$gen  = MYIAS_Studio::generate( array( 'source_type' => $type, 'source_id' => $pick, 'idea' => $subject, 'networks' => array_values( array_unique( $acc ) ), 'goal' => 'product' === $type ? 'sales' : 'engagement', 'extra' => 'Sujet du moment : ' . $subject . ( $why ? ' — ' . $why : '' ) . '. Fais le lien avec naturel.' ) );
		if ( is_wp_error( $gen ) ) {
			return $gen;
		}
		return MYIAS_Agents::drafts( $gen, $acc, array( 'source_type' => $pick ? $type : '', 'source_id' => $pick, 'goal' => 'product' === $type ? 'sales' : 'engagement' ) );
	}

	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_trends' );
		$r   = self::prepare( isset( $_POST['subject'] ) ? wp_unslash( $_POST['subject'] ) : '', isset( $_POST['why'] ) ? sanitize_text_field( wp_unslash( $_POST['why'] ) ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$msg = is_wp_error( $r ) ? $r->get_error_message() : ( $r ? count( $r ) . ' brouillon(s) prêt(s) dans Publications.' : 'Aucun brouillon créé.' );
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( is_wp_error( $r ) || ! $r ? 'trends' : 'posts', is_wp_error( $r ) || ! $r ? array() : array( 'status' => 'draft' ) ) ) );
		exit;
	}

	private static function button( $subject, $why = '' ) {
		return '<form method="post" class="myias-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_trends', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_trends"><input type="hidden" name="subject" value="' . esc_attr( $subject ) . '"><input type="hidden" name="why" value="' . esc_attr( $why ) . '"><button class="button button-small">Préparer une publication</button></form>';
	}

	public static function page() {
		$ai = MYIAS_AI::chain( true );
		echo '<div class="myias-grid2">';
		echo '<section class="myias-card"><h3>Ce que demandent vos visiteurs</h3>';
		if ( ! self::assistant() ) {
			echo '<p class="myias-muted">Avec <b>My IAssistant</b> installé sur ce site, les questions posées par vos visiteurs à l’assistant apparaissent ici : chacune est une idée de publication qui répond à un vrai besoin.</p>';
		} else {
			$q = self::visitor_questions();
			if ( ! $q ) {
				echo '<p class="myias-empty">Pas encore de questions ces 14 derniers jours.</p>';
			}
			echo '<ul class="myias-list myias-rows">';
			foreach ( $q as $x ) {
				echo '<li><span>' . esc_html( $x['q'] ) . ' <small class="myias-muted">' . (int) $x['n'] . ' fois' . ( $x['unknown'] ? ', ' . (int) $x['unknown'] . ' sans réponse' : '' ) . '</small></span>' . ( $ai ? self::button( 'Répondre à la question des clients : ' . $x['q'], 'question posée ' . $x['n'] . ' fois sur le site' ) : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul>';
			$g = self::gaps();
			if ( $g ) {
				echo '<h4>Sujets demandés sans page sur le site</h4><ul class="myias-list myias-rows">';
				foreach ( array_slice( $g, 0, 6 ) as $t ) {
					echo '<li><span>' . esc_html( $t['title'] ) . ' <small class="myias-muted">' . (int) ( $t['n'] ?? 0 ) . ' demandes</small></span>' . ( $ai ? self::button( $t['title'], 'sujet souvent demandé par les visiteurs' ) : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</ul>';
			}
		}
		echo '</section>';
		echo '<section class="myias-card"><h3>Tendances Google du jour</h3><p class="myias-muted">Recherches en forte hausse aujourd’hui. N’en profitez que si le lien avec votre activité est évident et de bon goût.</p><ul class="myias-list myias-rows">';
		$tr = MYIAS_Agents::trends();
		if ( ! $tr ) {
			echo '<li class="myias-empty">Tendances indisponibles pour le moment.</li>';
		}
		foreach ( array_slice( $tr, 0, 15 ) as $t ) {
			echo '<li><span>' . esc_html( $t ) . '</span>' . ( $ai ? self::button( preg_replace( '/\s*\(.*\)$/', '', $t ), 'tendance Google du jour' ) : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></section></div>';
		echo '<section class="myias-card"><h3>Temps forts à venir</h3><ul class="myias-list myias-rows">';
		foreach ( MYIAS_Advisor::events( 60 ) as $e ) {
			echo '<li><span><b>' . esc_html( wp_date( 'j F', strtotime( $e['date'] . ' 12:00 UTC' ) ) ) . '</b> · ' . esc_html( $e['label'] ) . '</span>' . ( $ai ? self::button( $e['label'], 'le ' . wp_date( 'j F', strtotime( $e['date'] . ' 12:00 UTC' ) ) ) : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></section>';
		if ( ! $ai ) {
			echo '<div class="myias-notice is-warn">Connectez une IA (Réglages → IA) pour préparer les publications en un clic.</div>';
		}
	}
}
