<?php
/**
 * Conseiller IA commercial : il lit les résultats (réseaux, clics, ventes, produits), le calendrier
 * commercial et le site, puis propose un diagnostic et des actions concrètes, prêtes à lancer.
 * Chaque action lancée est mesurée : clics, contacts et ventes des 14 jours suivants comparés aux 14 précédents.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Advisor {

	public static function init() {
		add_action( 'myias_daily', array( __CLASS__, 'measure' ) );
		add_action( 'myias_weekly', array( __CLASS__, 'weekly' ) );
	}

	/* ------------------------------------------------------------------ Calendrier commercial */

	/** Dimanche de Pâques (algorithme de Meeus). */
	private static function easter( $y ) {
		$a = $y % 19;
		$b = intdiv( $y, 100 );
		$c = $y % 100;
		$d = intdiv( $b, 4 );
		$e = $b % 4;
		$f = intdiv( $b + 8, 25 );
		$g = intdiv( $b - $f + 1, 3 );
		$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
		$i = intdiv( $c, 4 );
		$k = $c % 4;
		$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
		$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
		$month = intdiv( $h + $l - 7 * $m + 114, 31 );
		$day   = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;
		return sprintf( '%04d-%02d-%02d', $y, $month, $day );
	}

	/** n-ième jour de la semaine d'un mois (n = -1 : le dernier). $dow : 1 lundi … 7 dimanche. */
	private static function nth( $y, $m, $dow, $n ) {
		if ( $n > 0 ) {
			$d = new DateTime( sprintf( '%04d-%02d-01', $y, $m ) );
			while ( (int) $d->format( 'N' ) !== $dow ) {
				$d->modify( '+1 day' );
			}
			$d->modify( '+' . ( $n - 1 ) . ' week' );
		} else {
			$d = new DateTime( sprintf( '%04d-%02d-01', $y, $m ) );
			$d->modify( 'last day of this month' );
			while ( (int) $d->format( 'N' ) !== $dow ) {
				$d->modify( '-1 day' );
			}
		}
		return $d->format( 'Y-m-d' );
	}

	/**
	 * Temps forts commerciaux des prochains jours (France par défaut ; filtre myias_events).
	 *
	 * @return array array(date, label, kind)
	 */
	public static function events( $days = 45 ) {
		$out  = array();
		$from = wp_date( 'Y-m-d' );
		$to   = wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS );
		$y0   = (int) wp_date( 'Y' );
		foreach ( array( $y0, $y0 + 1 ) as $y ) {
			$easter = self::easter( $y );
			$fdm    = self::nth( $y, 5, 7, -1 );
			// Fête des mères : décalée d'une semaine si elle tombe le jour de la Pentecôte.
			if ( gmdate( 'Y-m-d', strtotime( $easter . ' +49 days' ) ) === $fdm ) {
				$fdm = gmdate( 'Y-m-d', strtotime( $fdm . ' +7 days' ) );
			}
			$bf  = gmdate( 'Y-m-d', strtotime( self::nth( $y, 11, 4, 4 ) . ' +1 day' ) );
			$all = array(
				array( "$y-01-01", 'Nouvel an : bonnes résolutions et vœux', 'saison' ),
				array( "$y-01-06", 'Épiphanie (galette des rois)', 'fete' ),
				array( self::nth( $y, 1, 3, 2 ), 'Début des soldes d’hiver', 'soldes' ),
				array( "$y-02-14", 'Saint-Valentin', 'fete' ),
				array( "$y-03-08", 'Journée internationale des droits des femmes', 'journee' ),
				array( "$y-03-20", 'Printemps', 'saison' ),
				array( $easter, 'Pâques', 'fete' ),
				array( "$y-05-01", 'Fête du travail', 'fete' ),
				array( $fdm, 'Fête des mères', 'fete' ),
				array( self::nth( $y, 6, 7, 3 ), 'Fête des pères', 'fete' ),
				array( "$y-06-21", 'Fête de la musique et début de l’été', 'saison' ),
				array( self::nth( $y, 6, 3, -1 ), 'Début des soldes d’été', 'soldes' ),
				array( "$y-07-14", 'Fête nationale (14 juillet)', 'fete' ),
				array( "$y-08-25", 'Préparation de la rentrée', 'saison' ),
				array( "$y-09-01", 'Rentrée', 'saison' ),
				array( "$y-10-31", 'Halloween', 'fete' ),
				array( $bf, 'Black Friday', 'promo' ),
				array( gmdate( 'Y-m-d', strtotime( $bf . ' +3 days' ) ), 'Cyber Monday', 'promo' ),
				array( "$y-12-01", 'Début des achats de Noël', 'saison' ),
				array( "$y-12-25", 'Noël', 'fete' ),
				array( "$y-12-31", 'Réveillon du Nouvel an', 'fete' ),
			);
			foreach ( $all as $e ) {
				if ( $e[0] >= $from && $e[0] <= $to ) {
					$out[] = array( 'date' => $e[0], 'label' => $e[1], 'kind' => $e[2] );
				}
			}
		}
		$out = apply_filters( 'myias_events', $out, $days );
		usort( $out, function ( $a, $b ) {
			return strcmp( $a['date'], $b['date'] );
		} );
		return $out;
	}

	/* ------------------------------------------------------------------ Analyse */

	/** Données résumées pour l'IA (aucune donnée personnelle de client). */
	public static function digest() {
		$now  = MYIAS_Metrics::summary( 30 );
		$prev = MYIAS_Metrics::summary( 30, 30 );
		$t    = $now['totals'];
		$p    = $prev['totals'];
		$o    = '30 derniers jours (période précédente entre parenthèses) : ' . $t['posts'] . ' publications (' . $p['posts'] . '), audience ' . $t['audience'] . ' (' . $p['audience'] . '), engagement ' . $t['engagement'] . ' (' . $p['engagement'] . '), taux ' . ( null === $t['eng_rate'] ? 'n.c.' : $t['eng_rate'] . ' %' )
			. ', clics vers le site ' . $t['all_clicks'] . ' (' . $p['all_clicks'] . '), ventes ' . $t['all_orders'] . ' pour ' . round( $t['all_revenue'] ) . ' (' . $p['all_orders'] . ' pour ' . round( $p['all_revenue'] ) . '), contacts ' . $t['all_leads'] . ' (' . $p['all_leads'] . '), coût estimé ' . round( $t['cost'] ) . ".\n";
		$o .= "Par réseau :\n";
		foreach ( $now['networks'] as $id => $n ) {
			$o .= '- ' . $id . ' : ' . $n['posts'] . ' publications, audience ' . $n['audience'] . ', engagement ' . $n['engagement'] . ', clics ' . $n['clicks'] . ', ventes ' . $n['orders'] . ' (' . round( $n['revenue'] ) . ')' . ( null !== $n['roi'] ? ', ROI ' . $n['roi'] . ' %' : '' ) . "\n";
		}
		$o .= "Meilleures publications :\n";
		foreach ( $now['top'] as $x ) {
			$o .= '- [' . $x['post']['network'] . ', score ' . $x['post']['score'] . ', ' . MYIAS_Posts::utc_to_local( $x['post']['published_at'], 'l H\h' ) . '] ' . wp_trim_words( $x['post']['content'], 25 ) . ' → clics ' . $x['kpi']['clicks'] . ', ventes ' . $x['kpi']['orders'] . "\n";
		}
		$o .= "Moins bonnes :\n";
		foreach ( $now['flop'] as $x ) {
			$o .= '- [' . $x['post']['network'] . ', score ' . $x['post']['score'] . '] ' . wp_trim_words( $x['post']['content'], 20 ) . "\n";
		}
		$o .= "Abonnés :\n";
		foreach ( MYIAS_Metrics::audience_growth( 30 ) as $g ) {
			$o .= '- ' . $g['account']['network'] . ' « ' . $g['account']['name'] . ' » : ' . ( $g['now'] >= 0 ? $g['now'] : 'n.c.' ) . ( null !== $g['delta'] ? ' (' . sprintf( '%+d', $g['delta'] ) . ' en 30 j)' : '' ) . "\n";
		}
		$counts = MYIAS_Posts::counts();
		$o     .= 'Publications programmées : ' . $counts['scheduled'] . ', brouillons : ' . $counts['draft'] . ', échecs : ' . $counts['failed'] . ".\n";
		if ( function_exists( 'wc_get_products' ) ) {
			$o .= "Boutique WooCommerce — meilleures ventes :\n";
			foreach ( wc_get_products( array( 'limit' => 8, 'status' => 'publish', 'orderby' => 'popularity' ) ) as $pr ) {
				$o .= '- #' . $pr->get_id() . ' ' . $pr->get_name() . ' (' . wp_strip_all_tags( wc_price( $pr->get_price() ) ) . ', ' . (int) $pr->get_total_sales() . ' ventes' . ( $pr->is_on_sale() ? ', en promotion' : '' ) . ( $pr->is_in_stock() ? '' : ', épuisé' ) . ")\n";
			}
			$o .= "Nouveautés :\n";
			foreach ( wc_get_products( array( 'limit' => 5, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC' ) ) as $pr ) {
				$o .= '- #' . $pr->get_id() . ' ' . $pr->get_name() . "\n";
			}
		}
		$o .= "Derniers contenus du site :\n";
		foreach ( get_posts( array( 'numberposts' => 6, 'post_status' => 'publish' ) ) as $po ) {
			$o .= '- #' . $po->ID . ' ' . get_the_title( $po ) . ' (' . get_the_date( 'Y-m-d', $po ) . ")\n";
		}
		$o .= 'Réseaux connectés : ' . implode( ', ', array_unique( wp_list_pluck( MYIAS_Accounts::all(), 'network' ) ) ) . ".\n";
		$o .= 'Réseaux disponibles mais non connectés : ' . implode( ', ', array_diff( array_keys( MYIAS_Networks::all() ), wp_list_pluck( MYIAS_Accounts::all(), 'network' ) ) ) . ".\n";
		$done = self::list( 'done', 5 );
		if ( $done ) {
			$o .= "Actions déjà menées et leur effet :\n";
			foreach ( $done as $a ) {
				$o .= '- ' . $a['title'] . ( ! empty( $a['result']['summary'] ) ? ' → ' . $a['result']['summary'] : ' (mesure en cours)' ) . "\n";
			}
		}
		return (string) apply_filters( 'myias_digest', $o );
	}

	/**
	 * Diagnostic et plan d'actions par l'IA.
	 *
	 * @return array|WP_Error array(diagnosis, strengths[], weaknesses[], actions[] (enregistrées), forecast)
	 */
	public static function run( $focus = '' ) {
		if ( ! MYIAS_Plan::can( 'advisor' ) ) {
			return new WP_Error( 'myias_pro', 'Le conseiller IA fait partie de MyIASocial Pro.' );
		}
		$events = self::events( 45 );
		$system = 'Tu es un directeur marketing expérimenté, spécialiste des réseaux sociaux et du commerce. Tu conseilles une petite entreprise de façon concrète, chiffrée et honnête : '
			. 'pas de généralités, chaque recommandation s’appuie sur ses données, son secteur et le calendrier. Si les données sont trop maigres, dis-le et propose de quoi les obtenir. '
			. 'Rédige en ' . MYIAS_Studio::language() . ".\n" . MYIAS_Studio::brand()
			. 'Format : {"diagnosis":"bilan en 4 à 6 phrases","strengths":["…"],"weaknesses":["…"],"forecast":"ce que l’on peut raisonnablement attendre si le plan est suivi","actions":[{"title":"action courte à l’infinitif","why":"raison appuyée sur les données","how":"étapes concrètes","kind":"publication|campagne|promotion|concours|partenariat|reseau|contenu|horaires|publicite|site","network":"réseau principal ou vide","impact":"fort|moyen|faible","effort":"faible|moyen|fort","when":"AAAA-MM-JJ","source_id":0,"goal":"visibility|engagement|traffic|sales|leads|community","post":"texte de publication prêt à l’emploi si utile"}]}'
			. "\nDonne 5 à 7 actions, de la plus rentable à la moins rentable. Au moins une action sur un temps fort à venir s’il y en a, une sur les produits ou contenus qui marchent, une pour corriger un point faible.";
		$user = self::digest() . ( $events ? "Temps forts à venir :\n" . implode( "\n", array_map( function ( $e ) {
			return $e['date'] . ' : ' . $e['label'];
		}, $events ) ) . "\n" : '' ) . 'Aujourd’hui : ' . wp_date( 'Y-m-d (l)' ) . '.' . ( $focus ? "\nQuestion ou priorité du commerçant : " . wp_strip_all_tags( $focus ) : '' );
		$j = MYIAS_Studio::ask_json( $system, $user, false );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		global $wpdb;
		// Les anciennes propositions non retenues sont remplacées.
		$wpdb->query( "DELETE FROM " . MYIAS_DB::t( 'actions' ) . " WHERE status = 'proposed'" ); // phpcs:ignore WordPress.DB
		$ids = array();
		foreach ( array_slice( (array) ( $j['actions'] ?? array() ), 0, 8 ) as $a ) {
			if ( ! is_array( $a ) || empty( $a['title'] ) ) {
				continue;
			}
			$ids[] = MYIAS_DB::insert(
				'actions',
				array(
					'title'      => mb_substr( wp_strip_all_tags( (string) $a['title'] ), 0, 190 ),
					'detail'     => wp_json_encode( array_intersect_key( $a, array_flip( array( 'why', 'how', 'when', 'source_id', 'goal', 'post' ) ) ) ),
					'kind'       => sanitize_key( (string) ( $a['kind'] ?? '' ) ),
					'network'    => sanitize_key( (string) ( $a['network'] ?? '' ) ),
					'impact'     => sanitize_key( (string) ( $a['impact'] ?? '' ) ),
					'effort'     => sanitize_key( (string) ( $a['effort'] ?? '' ) ),
					'status'     => 'proposed',
					'created_at' => MYIAS_DB::now(),
				)
			);
		}
		$report = array(
			'at'         => time(),
			'diagnosis'  => (string) ( $j['diagnosis'] ?? '' ),
			'strengths'  => array_values( array_filter( (array) ( $j['strengths'] ?? array() ), 'is_string' ) ),
			'weaknesses' => array_values( array_filter( (array) ( $j['weaknesses'] ?? array() ), 'is_string' ) ),
			'forecast'   => (string) ( $j['forecast'] ?? '' ),
		);
		update_option( 'myias_advice', $report, false );
		return $report + array( 'actions' => $ids );
	}

	public static function last() {
		$r = get_option( 'myias_advice', array() );
		return is_array( $r ) ? $r : array();
	}

	public static function list( $status = 'proposed', $limit = 20 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . MYIAS_DB::t( 'actions' ) . ' WHERE status = %s ORDER BY ' . ( 'proposed' === $status ? 'id ASC' : 'done_at DESC' ) . ' LIMIT %d', $status, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$rows = (array) $rows;
		foreach ( $rows as &$r ) {
			$r['detail'] = json_decode( (string) $r['detail'], true ) ?: array();
			$r['result'] = json_decode( (string) $r['result'], true ) ?: array();
		}
		unset( $r );
		return (array) $rows;
	}

	/** Action lancée : on photographie la situation des 14 derniers jours pour mesurer l'effet ensuite. */
	public static function start( $id ) {
		MYIAS_DB::update( 'actions', array( 'status' => 'done', 'done_at' => MYIAS_DB::now(), 'baseline' => wp_json_encode( MYIAS_Metrics::window( time() - 14 * DAY_IN_SECONDS ) ) ), $id );
	}

	public static function dismiss( $id ) {
		MYIAS_DB::update( 'actions', array( 'status' => 'dismissed' ), $id );
	}

	/** Chaque jour : résultat des actions lancées il y a 14 jours ou plus. */
	public static function measure() {
		foreach ( self::list( 'done', 50 ) as $a ) {
			if ( ! empty( $a['result']['final'] ) || ! $a['done_at'] ) {
				continue;
			}
			$start = strtotime( $a['done_at'] . ' UTC' );
			$after = MYIAS_Metrics::window( $start, 14 );
			$base  = json_decode( (string) MYIAS_DB::row( 'actions', $a['id'] )['baseline'], true ) ?: array();
			$res   = array( 'after' => $after, 'final' => time() - $start >= 14 * DAY_IN_SECONDS );
			$parts = array();
			foreach ( array( 'clicks' => 'clics', 'conversions' => 'conversions', 'revenue' => 'CA', 'engagement' => 'engagement' ) as $k => $l ) {
				$b = (float) ( $base[ $k ] ?? 0 );
				$v = (float) $after[ $k ];
				if ( $b > 0 ) {
					$parts[] = $l . ' ' . sprintf( '%+d', round( 100 * ( $v - $b ) / $b ) ) . ' %';
				} elseif ( $v > 0 ) {
					$parts[] = $l . ' : ' . round( $v ) . ' (aucun avant)';
				}
			}
			$res['summary'] = $parts ? implode( ', ', $parts ) : 'pas d’effet mesurable pour l’instant';
			MYIAS_DB::update( 'actions', array( 'result' => wp_json_encode( $res ) ), $a['id'] );
		}
	}

	/** Chaque semaine : nouveau plan (Pro) et rapport par e-mail. */
	public static function weekly() {
		if ( ! MYIAS_Plan::can( 'report' ) ) {
			return;
		}
		if ( MYIAS_AI::chain( true ) ) {
			self::run();
		}
		if ( MYIAS_Settings::get( 'report_weekly', 1 ) ) {
			MYIAS_Report::send();
		}
	}
}

class MYIAS_Report {

	/** Rapport de la semaine par e-mail (HTML simple). */
	public static function send( $to = '' ) {
		$to = $to ? $to : ( MYIAS_Settings::get( 'report_email', '' ) ? MYIAS_Settings::get( 'report_email', '' ) : get_option( 'admin_email' ) );
		$s  = MYIAS_Metrics::summary( 7 );
		$p  = MYIAS_Metrics::summary( 7, 7 );
		$t  = $s['totals'];
		$pt = $p['totals'];
		$cur = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '€';
		$row = function ( $label, $now, $before, $suffix = '' ) {
			$d = $before > 0 ? sprintf( '%+d %%', round( 100 * ( $now - $before ) / $before ) ) : '';
			return '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee">' . esc_html( $label ) . '</td><td style="padding:6px 10px;border-bottom:1px solid #eee;font-weight:bold">' . esc_html( number_format_i18n( $now ) . $suffix ) . '</td><td style="padding:6px 10px;border-bottom:1px solid #eee;color:' . ( $now >= $before ? '#15803d' : '#b91c1c' ) . '">' . esc_html( $d ) . '</td></tr>';
		};
		$h  = '<div style="font-family:Arial,sans-serif;max-width:620px;margin:auto;color:#1f2937"><h2 style="color:#7c3aed">MyIASocial — votre semaine sur les réseaux</h2><p>' . esc_html( get_bloginfo( 'name' ) ) . ', du ' . esc_html( wp_date( 'j F', time() - 7 * DAY_IN_SECONDS ) ) . ' au ' . esc_html( wp_date( 'j F Y' ) ) . '.</p>';
		$h .= '<table style="border-collapse:collapse;width:100%">' . $row( 'Publications', $t['posts'], $pt['posts'] ) . $row( 'Audience touchée', $t['audience'], $pt['audience'] ) . $row( 'Réactions (engagement)', $t['engagement'], $pt['engagement'] ) . $row( 'Clics vers le site', $t['all_clicks'], $pt['all_clicks'] ) . $row( 'Ventes', $t['all_orders'], $pt['all_orders'] ) . $row( 'Chiffre d’affaires', round( $t['all_revenue'] ), round( $pt['all_revenue'] ), ' ' . $cur ) . $row( 'Contacts', $t['all_leads'], $pt['all_leads'] ) . '</table>';
		if ( $s['top'] ) {
			$h .= '<h3>Meilleure publication</h3><p style="background:#f5f3ff;padding:10px;border-radius:8px">' . esc_html( wp_trim_words( $s['top'][0]['post']['content'], 40 ) ) . '<br><small>' . esc_html( MYIAS_Networks::get( $s['top'][0]['post']['network'] ) ? MYIAS_Networks::get( $s['top'][0]['post']['network'] )->label : '' ) . ' · score ' . (int) $s['top'][0]['post']['score'] . '/100</small></p>';
		}
		$adv = MYIAS_Advisor::last();
		if ( ! empty( $adv['diagnosis'] ) ) {
			$h .= '<h3>L’avis du conseiller IA</h3><p>' . esc_html( $adv['diagnosis'] ) . '</p>';
			$acts = MYIAS_Advisor::list( 'proposed', 3 );
			if ( $acts ) {
				$h .= '<ol>';
				foreach ( $acts as $a ) {
					$h .= '<li><b>' . esc_html( $a['title'] ) . '</b> — ' . esc_html( (string) ( $a['detail']['why'] ?? '' ) ) . '</li>';
				}
				$h .= '</ol>';
			}
		}
		$ev = MYIAS_Advisor::events( 21 );
		if ( $ev ) {
			$h .= '<h3>Temps forts à préparer</h3><ul>';
			foreach ( $ev as $e ) {
				$h .= '<li>' . esc_html( wp_date( 'l j F', strtotime( $e['date'] ) ) . ' : ' . $e['label'] ) . '</li>';
			}
			$h .= '</ul>';
		}
		$h .= '<p><a href="' . esc_url( MYIAS_Admin::url( 'dashboard' ) ) . '" style="background:#7c3aed;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none">Ouvrir MyIASocial</a></p></div>';
		return wp_mail( $to, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Votre semaine sur les réseaux sociaux', $h, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
