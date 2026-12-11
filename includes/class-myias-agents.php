<?php
/**
 * Agents programmés (Pro) : ils travaillent seuls à heure fixe, préparent des brouillons et envoient un compte rendu.
 * Ils ne publient jamais : chaque publication reste à valider.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Agents {

	const OPTION = 'myias_agents';
	const LOG    = 'myias_agent_log';

	public static function init() {
		add_action( 'myias_hourly', array( __CLASS__, 'due' ) );
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_agents', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_myias_agents', array( __CLASS__, 'save' ) );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'advisor' === $k ) {
				$out['agents'] = array( 'Agents', 'dashicons-superhero', 'Pilotage', 'Des assistants qui travaillent seuls à heure fixe : bilan, idées, stock, contrôle. Ils préparent, vous décidez.' );
			}
		}
		return $out + array( 'agents' => array( 'Agents', 'dashicons-superhero', 'Pilotage', 'Des assistants qui travaillent seuls à heure fixe.' ) );
	}

	/** Les agents disponibles. */
	public static function defs() {
		return array(
			'weekly' => array( 'Bilan du lundi', 'dashicons-chart-line', 'Résultats de la semaine comparés à la précédente, meilleure publication, semaine à venir et 3 actions prioritaires.', 1, 8, false ),
			'ideas'  => array( 'Veille et idées', 'dashicons-lightbulb', 'Tendances Google du moment, temps forts à venir et contenus jamais partagés : choisit 3 sujets utiles et prépare les brouillons.', 4, 9, true ),
			'stock'  => array( 'Stock', 'dashicons-products', 'Remet en brouillon les publications de produits en rupture, signale leur retour en stock et prépare la mise en avant des produits en surstock.', 0, 7, true ),
			'check'  => array( 'Contrôle de la veille', 'dashicons-shield', 'Vérifie les publications des 36 prochaines heures (liens, prix, stock), les échecs et les comptes à reconnecter. Ne vous écrit qu’en cas de problème.', 0, 18, false ),
		);
	}

	public static function config( $id = null ) {
		$c   = get_option( self::OPTION, array() );
		$c   = is_array( $c ) ? $c : array();
		$out = array();
		foreach ( self::defs() as $k => $d ) {
			$out[ $k ] = ( isset( $c[ $k ] ) && is_array( $c[ $k ] ) ? $c[ $k ] : array() ) + array( 'on' => 0, 'day' => $d[3], 'hour' => $d[4], 'mail' => 1, 'accounts' => array() );
		}
		return null === $id ? $out : ( $out[ $id ] ?? null );
	}

	public static function log() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}

	/** Toutes les heures : lance les agents dont c'est l'heure. */
	public static function due() {
		if ( ! MYIAS_Plan::can( 'agents' ) ) {
			return;
		}
		$h    = (int) wp_date( 'G' );
		$dow  = (int) wp_date( 'N' );
		$last = array();
		foreach ( self::log() as $l ) {
			$last[ $l['agent'] ] = max( $last[ $l['agent'] ] ?? 0, (int) $l['at'] );
		}
		foreach ( self::config() as $id => $c ) {
			if ( $c['on'] && (int) $c['hour'] === $h && ( ! $c['day'] || (int) $c['day'] === $dow ) && ( $last[ $id ] ?? 0 ) < time() - 20 * HOUR_IN_SECONDS ) {
				self::run( $id );
			}
		}
	}

	/**
	 * Lance un agent.
	 *
	 * @return array|WP_Error array(summary, drafts, problems)
	 */
	public static function run( $id, $manual = false ) {
		$defs = self::defs();
		if ( ! isset( $defs[ $id ] ) ) {
			return new WP_Error( 'myias', 'Agent inconnu.' );
		}
		if ( ! MYIAS_Plan::can( 'agents' ) ) {
			return new WP_Error( 'myias_pro', 'Les agents font partie de MyIASocial Pro.' );
		}
		$lock = 'myias_agent_lock_' . $id;
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'myias', 'Cet agent est déjà au travail.' );
		}
		set_transient( $lock, 1, 15 * MINUTE_IN_SECONDS );
		try {
			$r = call_user_func( array( __CLASS__, 'run_' . $id ), self::config( $id ) );
		} catch ( \Throwable $e ) {
			$r = new WP_Error( 'myias', 'Erreur interne : ' . $e->getMessage() );
		}
		delete_transient( $lock );
		$ok  = ! is_wp_error( $r );
		$r   = $ok ? $r + array( 'drafts' => array(), 'problems' => 0 ) : array( 'summary' => $r->get_error_message(), 'drafts' => array(), 'problems' => 1, 'error' => $r );
		$log = self::log();
		array_unshift( $log, array( 'agent' => $id, 'at' => time(), 'ok' => $ok, 'manual' => (bool) $manual, 'summary' => mb_substr( $r['summary'], 0, 4000 ), 'drafts' => array_map( 'intval', $r['drafts'] ) ) );
		update_option( self::LOG, array_slice( $log, 0, 40 ), false );
		$c = self::config( $id );
		if ( $c['mail'] && ( 'check' !== $id || $r['problems'] ) && ! $manual ) {
			$to = MYIAS_Settings::get( 'report_email', '' );
			wp_mail( $to ? $to : get_option( 'admin_email' ), '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Agent « ' . $defs[ $id ][0] . ' »', $r['summary'] . ( $r['drafts'] ? "\n\n" . count( $r['drafts'] ) . " brouillon(s) à relire :\n" . MYIAS_Admin::url( 'posts', array( 'status' => 'draft' ) ) : '' ) . "\n\n— MyIASocial\n" . MYIAS_Admin::url( 'agents' ) );
		}
		return isset( $r['error'] ) ? $r['error'] : $r;
	}

	/** Comptes visés par un agent (tous si aucun choisi). */
	private static function accounts( array $c ) {
		$all  = wp_list_pluck( MYIAS_Accounts::all(), 'network', 'id' );
		$want = array_intersect_key( $all, array_flip( array_map( 'intval', (array) $c['accounts'] ) ) );
		return $want ? $want : $all;
	}

	/** Brouillons à partir d'une rédaction du Studio. */
	public static function drafts( array $gen, array $accounts, array $data ) {
		// Comptes d'une autre langue : versions traduites ensuite (si activé).
		$accounts = MYIAS_Lang::main_accounts( $accounts );
		$texts    = array();
		foreach ( $gen['variants'] as $net => $v ) {
			$texts[ $net ] = $v['text'];
		}
		$ids = array_keys( array_filter( $accounts, function ( $n ) use ( $texts ) {
			return isset( $texts[ $n ] );
		} ) );
		if ( ! $ids ) {
			return array();
		}
		$src   = $gen['source'] ?? array();
		$first = reset( $gen['variants'] );
		$ids   = MYIAS_Posts::create(
			$data + array(
				'accounts' => $ids,
				'texts'    => $texts,
				'media'    => array( 'images' => ! empty( $src['image'] ) ? array( (int) $src['image'] ) : array() ),
				'link'     => (string) ( $src['link'] ?? '' ),
				'title'    => (string) ( $first['title'] ?? ( $src['title'] ?? '' ) ),
				'alt'      => (string) ( $first['alt'] ?? '' ),
				'when'     => 'draft',
				'ai'       => 1,
			)
		);
		return array_merge( $ids, MYIAS_Lang::fan_out( $ids ) );
	}

	/* ------------------------------------------------------------------ Bilan du lundi */

	public static function run_weekly( array $c ) {
		$s   = MYIAS_Metrics::summary( 7 );
		$b   = MYIAS_Metrics::summary( 7, 7 )['totals'];
		$t   = $s['totals'];
		$pct = function ( $a, $z ) {
			return $z > 0 ? sprintf( ' (%+d %%)', round( 100 * ( $a - $z ) / $z ) ) : '';
		};
		$lines   = array( 'Semaine du ' . wp_date( 'j F', time() - 7 * DAY_IN_SECONDS ) . ' au ' . wp_date( 'j F' ) . ' :' );
		$lines[] = '- ' . $t['posts'] . ' publications, audience ' . number_format_i18n( $t['audience'] ) . $pct( $t['audience'], $b['audience'] ) . ', réactions ' . number_format_i18n( $t['engagement'] ) . $pct( $t['engagement'], $b['engagement'] );
		$lines[] = '- ' . $t['all_clicks'] . ' clics vers le site' . $pct( $t['all_clicks'], $b['all_clicks'] ) . ', ' . $t['all_orders'] . ' ventes, ' . number_format_i18n( $t['all_revenue'], 2 ) . ' € de chiffre d’affaires' . $pct( $t['all_revenue'], $b['all_revenue'] );
		if ( $s['top'] ) {
			$n       = MYIAS_Networks::get( $s['top'][0]['post']['network'] );
			$lines[] = '- Meilleure publication (' . ( $n ? $n->label : '' ) . ') : « ' . wp_trim_words( $s['top'][0]['post']['content'], 14 ) . ' »';
		}
		$next  = MYIAS_Posts::query( array( 'status' => array( 'scheduled' ), 'to' => gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS ), 'limit' => 200 ) );
		$days  = array_unique( array_map( function ( $p ) {
			return MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'Y-m-d' );
		}, $next ) );
		$block = 0;
		foreach ( $next as $p ) {
			$block += MYIAS_Guard::blocking( MYIAS_Guard::check( $p ) ) ? 1 : 0;
		}
		$lines[] = 'Semaine à venir : ' . count( $next ) . ' publications programmées sur ' . count( $days ) . ' jour(s) sur 7' . ( $block ? ', dont ' . $block . ' bloquée(s) par le garde-fou' : '' ) . '.';
		$boost = MYIAS_Plan::can( 'roi' ) ? MYIAS_Boost::candidates( 1 ) : array();
		if ( $boost ) {
			$lines[] = 'Boost conseillé (' . $boost[0]['budget']['total'] . ' € sur 5 jours) : « ' . wp_trim_words( $boost[0]['post']['content'], 12 ) . ' » — ' . implode( ', ', $boost[0]['why'] ) . '.';
		}
		if ( class_exists( 'MYIAS_Inbox' ) && ( $n = MYIAS_Inbox::count_new() ) ) {
			$lines[] = $n . ' message(s) en attente de réponse.';
		}
		$text = implode( "\n", $lines );
		$ga   = class_exists( 'MYIAS_Analytics' ) ? MYIAS_Analytics::brief() : '';
		if ( MYIAS_AI::chain( true ) ) {
			$ev = wp_list_pluck( MYIAS_Advisor::events( 14 ), 'label' );
			$j  = MYIAS_Studio::ask_json( 'Tu es le responsable des réseaux sociaux de cette entreprise. ' . MYIAS_Studio::brand() . 'À partir du bilan, écris une analyse franche et courte, puis les 3 actions les plus utiles cette semaine, concrètes et réalisables. Format : {"analyse":"3 phrases au plus","actions":["…","…","…"]}', $text . ( $ev ? "\nTemps forts à venir : " . implode( ' ; ', $ev ) : '' ) . ( $ga ? "\nDonnées Google du mois :\n" . $ga : '' ), false );
			if ( ! is_wp_error( $j ) && ! empty( $j['analyse'] ) && is_string( $j['analyse'] ) ) {
				$text .= "\n\nAnalyse : " . sanitize_text_field( $j['analyse'] );
				foreach ( array_slice( array_filter( (array) ( $j['actions'] ?? array() ), 'is_string' ), 0, 3 ) as $i => $a ) {
					$text .= "\n" . ( $i + 1 ) . '. ' . sanitize_text_field( $a );
				}
			}
		}
		return array( 'summary' => $text );
	}

	/* ------------------------------------------------------------------ Veille et idées */

	/** Tendances Google du jour (pays de la marque), mises en cache 3 h. */
	public static function trends() {
		$geo = strtoupper( (string) MYIAS_Settings::get( 'brand_country', 'FR' ) );
		$geo = preg_match( '/^[A-Z]{2}$/', $geo ) ? $geo : 'FR';
		$k   = 'myias_trends_' . $geo;
		$c   = get_transient( $k );
		if ( is_array( $c ) ) {
			return $c;
		}
		$out = array();
		$r   = wp_safe_remote_get( 'https://trends.google.com/trending/rss?geo=' . $geo, array( 'timeout' => 15 ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) && preg_match_all( '#<item>.*?<title>(.*?)</title>(?:.*?<ht:approx_traffic>(.*?)</ht:approx_traffic>)?#s', (string) wp_remote_retrieve_body( $r ), $m, PREG_SET_ORDER ) ) {
			foreach ( array_slice( $m, 0, 25 ) as $x ) {
				$out[] = trim( html_entity_decode( wp_strip_all_tags( $x[1] ), ENT_QUOTES ) ) . ( ! empty( $x[2] ) ? ' (' . trim( $x[2] ) . ' recherches)' : '' );
			}
		}
		set_transient( $k, $out, 3 * HOUR_IN_SECONDS );
		return $out;
	}

	/** Contenus récents jamais partagés. */
	public static function unshared( $limit = 15 ) {
		global $wpdb;
		$types = post_type_exists( 'product' ) ? array( 'product', 'post' ) : array( 'post' );
		$done  = array_map( 'intval', (array) $wpdb->get_col( 'SELECT DISTINCT source_id FROM ' . MYIAS_DB::t( 'posts' ) . ' WHERE source_id > 0' ) ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 60, 'orderby' => 'date', 'order' => 'DESC', 'date_query' => array( array( 'after' => '120 days ago' ) ) ) ) as $p ) {
			if ( ! in_array( (int) $p->ID, $done, true ) ) {
				$out[] = array( 'id' => (int) $p->ID, 'type' => $p->post_type, 'title' => html_entity_decode( get_the_title( $p ) ) );
			}
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	public static function run_ideas( array $c ) {
		if ( ! MYIAS_AI::chain( true ) ) {
			return new WP_Error( 'myias_ai', 'Aucune IA connectée (Réglages → IA).' );
		}
		$acc = self::accounts( $c );
		if ( ! $acc ) {
			return new WP_Error( 'myias', 'Aucun compte connecté.' );
		}
		$trends = self::trends();
		$events = MYIAS_Advisor::events( 30 );
		$items  = self::unshared();
		$asked  = MYIAS_Trends::visitor_questions( 14, 10 );
		$user   = 'Tendances de recherche Google aujourd’hui : ' . ( $trends ? implode( ' ; ', $trends ) : 'indisponibles' ) . "\n"
			. 'Temps forts des 30 prochains jours : ' . ( $events ? implode( ' ; ', array_map( function ( $e ) {
				return $e['label'] . ' (' . $e['date'] . ')';
			}, $events ) ) : 'aucun' ) . "\n"
			. "Contenus du site jamais partagés :\n" . ( $items ? implode( "\n", array_map( function ( $i ) {
				return '- ' . $i['type'] . ' #' . $i['id'] . ' : ' . $i['title'];
			}, $items ) ) : 'aucun' )
			. ( $asked ? "\nQuestions posées par les visiteurs du site cette quinzaine (réponses utiles à publier) :\n" . implode( "\n", array_map( function ( $q ) {
				return '- ' . $q['q'] . ' (' . $q['n'] . ' fois)';
			}, $asked ) ) : '' )
			. ( class_exists( 'MYIAS_Analytics' ) && ( $sq = MYIAS_Analytics::search_terms( 15 ) ) ? "\nCe que les gens tapent sur Google pour trouver le site : " . implode( ' ; ', $sq ) : '' );
		$j      = MYIAS_Studio::ask_json(
			'Tu es le responsable des réseaux sociaux de cette entreprise. ' . MYIAS_Studio::brand()
			. 'Choisis au plus 3 sujets de publication vraiment utiles pour cette marque cette semaine. N’utilise une tendance que si le lien avec la marque est évident et de bon goût (jamais un drame, un fait divers, la politique ou un décès). Préfère un contenu du site quand il colle à un temps fort. '
			. 'Format : {"ideas":[{"type":"product|post|idea","id":0,"subject":"sujet précis","why":"pourquoi maintenant, en une phrase","goal":"sales|traffic|engagement|visibility"}]}',
			$user,
			false
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$known  = wp_list_pluck( $items, 'type', 'id' );
		$drafts = array();
		$lines  = array();
		foreach ( array_slice( (array) ( $j['ideas'] ?? array() ), 0, 3 ) as $i ) {
			if ( ! is_array( $i ) || empty( $i['subject'] ) || ! is_string( $i['subject'] ) ) {
				continue;
			}
			$id   = (int) ( $i['id'] ?? 0 );
			$type = isset( $known[ $id ] ) ? $known[ $id ] : 'idea';
			$goal = isset( MYIAS_Studio::GOALS[ $i['goal'] ?? '' ] ) ? $i['goal'] : 'engagement';
			$why  = is_string( $i['why'] ?? null ) ? sanitize_text_field( $i['why'] ) : '';
			$gen  = MYIAS_Studio::generate( array( 'source_type' => $type, 'source_id' => 'idea' === $type ? 0 : $id, 'idea' => sanitize_text_field( $i['subject'] ), 'networks' => array_values( array_unique( $acc ) ), 'goal' => $goal, 'extra' => $why ) );
			if ( is_wp_error( $gen ) ) {
				$lines[] = '- ' . sanitize_text_field( $i['subject'] ) . ' : ' . $gen->get_error_message();
				continue;
			}
			$new     = self::drafts( $gen, $acc, array( 'source_type' => 'idea' === $type ? '' : $type, 'source_id' => 'idea' === $type ? 0 : $id, 'goal' => $goal ) );
			$drafts  = array_merge( $drafts, $new );
			$lines[] = '- ' . sanitize_text_field( $i['subject'] ) . ( $why ? ' — ' . $why : '' ) . ' (' . count( $new ) . ' brouillon(s))';
		}
		return array( 'summary' => $lines ? "Idées de la semaine :\n" . implode( "\n", $lines ) : 'Rien de pertinent cette semaine.', 'drafts' => $drafts );
	}

	/* ------------------------------------------------------------------ Stock */

	public static function run_stock( array $c ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return new WP_Error( 'myias', 'WooCommerce n’est pas actif.' );
		}
		global $wpdb;
		$lines = array();
		$tag   = 'Agent Stock : produit en rupture, remis en brouillon.';
		// 1. Publications programmées d'un produit en rupture.
		foreach ( MYIAS_Posts::query( array( 'status' => array( 'scheduled' ), 'to' => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ), 'limit' => 300 ) ) as $p ) {
			$prod = MYIAS_Guard::product( $p );
			if ( $prod && ! $prod->is_in_stock() ) {
				MYIAS_Posts::update( $p['id'], array( 'when' => 'draft' ) );
				MYIAS_DB::update( 'posts', array( 'error' => $tag ), $p['id'] );
				$lines[] = '- En rupture : « ' . $prod->get_name() . ' » — publication du ' . MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'j F H:i' ) . ' remise en brouillon.';
			}
		}
		// 2. Retour en stock.
		$back = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . MYIAS_DB::t( 'posts' ) . " WHERE status = 'draft' AND error = %s", $tag ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $back as $r ) {
			$p    = MYIAS_Posts::get( (int) $r['id'] );
			$prod = $p ? MYIAS_Guard::product( $p ) : null;
			if ( $prod && $prod->is_in_stock() ) {
				MYIAS_DB::update( 'posts', array( 'error' => '' ), $p['id'] );
				$lines[] = '- De nouveau en stock : « ' . $prod->get_name() . ' » — le brouillon est prêt à reprogrammer.';
			}
		}
		// 3. Surstock : produits à mettre en avant.
		$min   = max( 1, (int) MYIAS_Settings::get( 'agent_stock_min', 20 ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$recent = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source_id FROM ' . MYIAS_DB::t( 'posts' ) . ' WHERE source_id > 0 AND created_at > %s', $since ) ) ); // phpcs:ignore WordPress.DB
		$cand  = array();
		foreach ( wc_get_products( array( 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 300 ) ) as $prod ) {
			$q = $prod->managing_stock() ? (int) $prod->get_stock_quantity() : 0;
			if ( $q >= $min && ! in_array( (int) $prod->get_id(), $recent, true ) && 'hidden' !== $prod->get_catalog_visibility() ) {
				$cand[ $prod->get_id() ] = $q;
			}
		}
		arsort( $cand );
		$drafts = array();
		$acc    = self::accounts( $c );
		if ( $cand && $acc && MYIAS_AI::chain( true ) ) {
			foreach ( array_slice( array_keys( $cand ), 0, 2 ) as $pid ) {
				$gen = MYIAS_Studio::generate( array( 'source_type' => 'product', 'source_id' => $pid, 'networks' => array_values( array_unique( $acc ) ), 'goal' => 'sales', 'extra' => 'Produit bien en stock à mettre en avant. N’invente aucune promotion.' ) );
				if ( ! is_wp_error( $gen ) ) {
					$new     = self::drafts( $gen, $acc, array( 'source_type' => 'product', 'source_id' => $pid, 'goal' => 'sales' ) );
					$drafts  = array_merge( $drafts, $new );
					$lines[] = '- À mettre en avant : « ' . get_the_title( $pid ) . ' » (' . $cand[ $pid ] . ' en stock, pas partagé depuis 30 jours) — ' . count( $new ) . ' brouillon(s).';
				}
			}
		} elseif ( $cand ) {
			$lines[] = '- Produits bien en stock jamais mis en avant récemment : ' . implode( ', ', array_map( 'get_the_title', array_slice( array_keys( $cand ), 0, 5 ) ) ) . '.';
		}
		return array( 'summary' => $lines ? "Stock :\n" . implode( "\n", $lines ) : 'Stock : rien à signaler.', 'drafts' => $drafts );
	}

	/* ------------------------------------------------------------------ Contrôle de la veille */

	public static function run_check( array $c ) {
		$lines = array();
		foreach ( MYIAS_Posts::query( array( 'status' => array( 'scheduled' ), 'to' => gmdate( 'Y-m-d H:i:s', time() + 36 * HOUR_IN_SECONDS ), 'order' => 'asc', 'limit' => 100 ) ) as $p ) {
			$b = MYIAS_Guard::blocking( MYIAS_Guard::check( $p, true ) );
			if ( $b ) {
				$n       = MYIAS_Networks::get( $p['network'] );
				$lines[] = '- ' . MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'D j H:i' ) . ' ' . ( $n ? $n->label : '' ) . ' : ' . implode( ' ', wp_list_pluck( $b, 'msg' ) );
			}
		}
		$failed = MYIAS_Posts::query( array( 'status' => array( 'failed' ), 'from' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), 'limit' => 50 ) );
		if ( $failed ) {
			$lines[] = '- ' . count( $failed ) . ' publication(s) en échec depuis hier.';
		}
		foreach ( MYIAS_Accounts::all() as $a ) {
			if ( 'ok' !== $a['status'] ) {
				$lines[] = '- Compte à reconnecter : ' . $a['name'] . ' (' . $a['network'] . ').';
			}
		}
		return array( 'summary' => $lines ? "À corriger :\n" . implode( "\n", $lines ) : 'Tout est prêt pour demain.', 'problems' => count( $lines ) );
	}

	/* ------------------------------------------------------------------ Interface */

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_agents' );
		$back = MYIAS_Admin::url( 'agents' );
		if ( ! empty( $_POST['run'] ) ) {
			$id  = sanitize_key( wp_unslash( $_POST['run'] ) );
			$r   = self::run( $id, true );
			$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Agent terminé : voir le journal.';
		} else {
			$in  = isset( $_POST['ag'] ) && is_array( $_POST['ag'] ) ? wp_unslash( $_POST['ag'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$c   = array();
			foreach ( self::defs() as $id => $d ) {
				$x        = isset( $in[ $id ] ) && is_array( $in[ $id ] ) ? $in[ $id ] : array();
				$c[ $id ] = array(
					'on'       => empty( $x['on'] ) ? 0 : 1,
					'day'      => max( 0, min( 7, (int) ( $x['day'] ?? $d[3] ) ) ),
					'hour'     => max( 0, min( 23, (int) ( $x['hour'] ?? $d[4] ) ) ),
					'mail'     => empty( $x['mail'] ) ? 0 : 1,
					'accounts' => array_map( 'intval', (array) ( $x['accounts'] ?? array() ) ),
				);
			}
			update_option( self::OPTION, $c, false );
			MYIAS_Settings::update( array( 'agent_stock_min' => max( 1, (int) ( $_POST['agent_stock_min'] ?? 20 ) ) ) );
			$msg = 'Agents enregistrés.';
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), $back ) );
		exit;
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'agents' ) ) {
			echo MYIAS_Plan::lock( 'Agents programmés' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$admin = current_user_can( 'manage_options' );
		$cfg   = self::config();
		$days  = array( 0 => 'Chaque jour', 1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche' );
		$accs  = MYIAS_Accounts::all();
		echo '<p class="myias-muted">Les agents ne publient jamais : ils préparent des brouillons et vous écrivent un compte rendu. Ils tournent avec les tâches planifiées de WordPress (une visite du site par heure suffit).</p>';
		if ( $admin ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_agents', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_agents">'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div class="myias-grid2">';
		foreach ( self::defs() as $id => $d ) {
			$c = $cfg[ $id ];
			$n = 'ag[' . $id . ']';
			echo '<section class="myias-card myias-agent' . ( $c['on'] ? ' is-on' : '' ) . '"><h3><span class="dashicons ' . esc_attr( $d[1] ) . '"></span> ' . esc_html( $d[0] ) . '</h3><p class="myias-muted">' . esc_html( $d[2] ) . '</p>';
			if ( $admin ) {
				echo '<label class="myias-check"><input type="checkbox" name="' . esc_attr( $n ) . '[on]" value="1"' . checked( $c['on'], 1, false ) . '> Activé</label><p><select name="' . esc_attr( $n ) . '[day]">';
				foreach ( $days as $k => $l ) {
					echo '<option value="' . (int) $k . '"' . selected( (int) $c['day'], $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select> à <select name="' . esc_attr( $n ) . '[hour]">';
				for ( $h = 0; $h < 24; $h++ ) {
					echo '<option value="' . (int) $h . '"' . selected( (int) $c['hour'], $h, false ) . '>' . (int) $h . ' h</option>';
				}
				echo '</select></p><label class="myias-check"><input type="checkbox" name="' . esc_attr( $n ) . '[mail]" value="1"' . checked( $c['mail'], 1, false ) . '> Compte rendu par e-mail</label>';
				if ( $d[5] && $accs ) {
					echo '<details class="myias-more"><summary>Comptes visés (' . ( $c['accounts'] ? count( $c['accounts'] ) : 'tous' ) . ')</summary>';
					foreach ( $accs as $a ) {
						echo '<label class="myias-check"><input type="checkbox" name="' . esc_attr( $n ) . '[accounts][]" value="' . (int) $a['id'] . '"' . ( in_array( (int) $a['id'], $c['accounts'], true ) ? ' checked' : '' ) . '> ' . MYIAS_Networks::badge( $a['network'], 18 ) . ' ' . esc_html( $a['name'] ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
					echo '</details>';
				}
				if ( 'stock' === $id ) {
					echo '<p><label>Surstock à partir de <input type="number" min="1" name="agent_stock_min" value="' . (int) MYIAS_Settings::get( 'agent_stock_min', 20 ) . '" class="small-text"> unités</label></p>';
				}
				echo '<p><button class="button" name="run" value="' . esc_attr( $id ) . '">Lancer maintenant</button></p>';
			}
			echo '</section>';
		}
		echo '</div>';
		if ( $admin ) {
			echo '<p><button class="button button-primary">Enregistrer</button></p></form>';
		}
		$defs = self::defs();
		echo '<section class="myias-card"><h3>Journal</h3>';
		$log = self::log();
		if ( ! $log ) {
			echo '<p class="myias-empty">Aucun passage pour l’instant.</p>';
		}
		foreach ( array_slice( $log, 0, 15 ) as $l ) {
			echo '<details class="myias-log' . ( $l['ok'] ? '' : ' is-bad' ) . '"><summary><b>' . esc_html( $defs[ $l['agent'] ][0] ?? $l['agent'] ) . '</b> · ' . esc_html( wp_date( 'j F H:i', (int) $l['at'] ) ) . ( $l['manual'] ? ' · manuel' : '' ) . ( $l['drafts'] ? ' · <a href="' . esc_url( MYIAS_Admin::url( 'posts', array( 'status' => 'draft' ) ) ) . '">' . count( $l['drafts'] ) . ' brouillon(s)</a>' : '' ) . '</summary><pre>' . esc_html( $l['summary'] ) . '</pre></details>';
		}
		echo '</section>';
	}
}
