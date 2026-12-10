<?php
/**
 * Statistiques : relevé des réseaux, synthèses, score de performance et retour sur investissement.
 *
 * Score de performance (0-100) d'une publication, comparée aux publications du même réseau (90 jours) :
 * 40 % taux d'engagement, 30 % clics vers le site, 30 % ventes et contacts obtenus.
 * Coût d'une action : temps passé × taux horaire (réglages) + budget publicitaire.
 * ROI = (chiffre d'affaires attribué − coût) ÷ coût.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Metrics {

	public static function init() {
		add_action( 'myias_hourly', array( __CLASS__, 'sync' ) );
		add_action( 'myias_daily', array( __CLASS__, 'followers' ) );
		add_action( 'myias_published', function ( $id ) {
			wp_schedule_single_event( time() + 3 * HOUR_IN_SECONDS, 'myias_sync_one', array( (int) $id ) );
		} );
		add_action( 'myias_sync_one', array( __CLASS__, 'sync_post' ) );
	}

	/** Relevé des statistiques des publications récentes (Pro). */
	public static function sync() {
		if ( ! MYIAS_Plan::can( 'metrics' ) ) {
			return;
		}
		global $wpdb;
		$t   = MYIAS_DB::t( 'posts' );
		// Publications de moins de 7 jours : relevé toutes les 6 h ; ensuite une fois par jour (45 jours au plus).
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE status = 'published' AND remote_id <> '' AND published_at > %s AND ((published_at > %s AND updated_at < %s) OR updated_at < %s) ORDER BY updated_at ASC LIMIT 25", gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - 6 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		foreach ( (array) $ids as $id ) {
			self::sync_post( (int) $id );
		}
		self::scores();
	}

	public static function sync_post( $id ) {
		$p = MYIAS_Posts::get( $id );
		if ( ! $p || 'published' !== $p['status'] || ! $p['remote_id'] ) {
			return;
		}
		$net = MYIAS_Networks::get( $p['network'] );
		$acc = MYIAS_Accounts::ready( $p['account_id'] );
		if ( ! $net || is_wp_error( $acc ) || ! $net->measures ) {
			return;
		}
		$m = $net->metrics( $acc, $p['remote_id'] );
		if ( is_wp_error( $m ) ) {
			return;
		}
		$m        = array_map( 'intval', (array) $m );
		$m['at']  = time();
		MYIAS_DB::update( 'posts', array( 'metrics' => wp_json_encode( $m ), 'updated_at' => MYIAS_DB::now() ), $id );
		global $wpdb;
		$row = array(
			'post_id'     => $id,
			'account_id'  => (int) $p['account_id'],
			'day'         => gmdate( 'Y-m-d' ),
			'impressions' => (int) ( $m['impressions'] ?? 0 ),
			'reach'       => (int) ( $m['reach'] ?? 0 ),
			'likes'       => (int) ( $m['likes'] ?? 0 ),
			'comments'    => (int) ( $m['comments'] ?? 0 ),
			'shares'      => (int) ( $m['shares'] ?? 0 ),
			'saves'       => (int) ( $m['saves'] ?? 0 ),
			'clicks'      => (int) ( $m['clicks'] ?? 0 ),
			'views'       => (int) ( $m['views'] ?? 0 ),
		);
		$t  = MYIAS_DB::t( 'metrics' );
		$ex = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE post_id = %d AND account_id = %d AND day = %s", $id, $p['account_id'], $row['day'] ) ); // phpcs:ignore WordPress.DB
		$ex ? MYIAS_DB::update( 'metrics', $row, $ex ) : MYIAS_DB::insert( 'metrics', $row );
	}

	/** Abonnés de chaque compte, une fois par jour. */
	public static function followers() {
		global $wpdb;
		foreach ( MYIAS_Accounts::all() as $a ) {
			$net = MYIAS_Networks::get( $a['network'] );
			$acc = MYIAS_Accounts::ready( $a['id'] );
			if ( ! $net || is_wp_error( $acc ) ) {
				continue;
			}
			$f = (int) $net->followers( $acc );
			if ( $f < 0 ) {
				continue;
			}
			MYIAS_DB::update( 'accounts', array( 'followers' => $f ), $a['id'] );
			$t  = MYIAS_DB::t( 'metrics' );
			$ex = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE post_id = 0 AND account_id = %d AND day = %s", $a['id'], gmdate( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB
			$ex ? MYIAS_DB::update( 'metrics', array( 'followers' => $f ), $ex ) : MYIAS_DB::insert( 'metrics', array( 'post_id' => 0, 'account_id' => (int) $a['id'], 'day' => gmdate( 'Y-m-d' ), 'followers' => $f ) );
		}
	}

	/* ------------------------------------------------------------------ Indicateurs d'une publication */

	/** Tous les indicateurs d'une publication (réseau + clics suivis + ventes). */
	public static function post_kpis( array $p, $conv = null ) {
		$m    = (array) $p['metrics'];
		$eng  = (int) ( $m['likes'] ?? 0 ) + (int) ( $m['comments'] ?? 0 ) + (int) ( $m['shares'] ?? 0 ) + (int) ( $m['saves'] ?? 0 );
		$aud  = max( (int) ( $m['reach'] ?? 0 ), (int) ( $m['impressions'] ?? 0 ), (int) ( $m['views'] ?? 0 ) );
		$conv = null === $conv ? self::conversions_of( (int) $p['id'] ) : $conv;
		$clk  = (int) self::clicks_of( $p );
		$cost = self::cost( $p );
		$rev  = (float) $conv['revenue'];
		return array(
			'audience'   => $aud,
			'engagement' => $eng,
			'eng_rate'   => $aud ? round( 100 * $eng / $aud, 2 ) : null,
			'clicks'     => $clk,
			'net_clicks' => (int) ( $m['clicks'] ?? 0 ),
			'ctr'        => $aud ? round( 100 * $clk / $aud, 2 ) : null,
			'orders'     => (int) $conv['orders'],
			'leads'      => (int) $conv['leads'],
			'revenue'    => $rev,
			'cost'       => $cost,
			'roi'        => $cost > 0 ? round( 100 * ( $rev - $cost ) / $cost ) : null,
		);
	}

	/** Clics suivis d'une publication. */
	public static function clicks_of( array $p ) {
		if ( empty( $p['link_id'] ) ) {
			return 0;
		}
		$l = MYIAS_DB::row( 'links', $p['link_id'] );
		return $l ? (int) $l['clicks'] : 0;
	}

	public static function conversions_of( $post_id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(kind = 'order') orders, SUM(kind <> 'order') leads, COALESCE(SUM(amount),0) revenue FROM " . MYIAS_DB::t( 'conversions' ) . ' WHERE post_id = %d', $post_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array( 'orders' => (int) ( $r['orders'] ?? 0 ), 'leads' => (int) ( $r['leads'] ?? 0 ), 'revenue' => (float) ( $r['revenue'] ?? 0 ) );
	}

	/** Coût d'une publication : temps × taux horaire + budget publicitaire. */
	public static function cost( array $p ) {
		return round( (int) $p['cost_minutes'] / 60 * (float) MYIAS_Settings::get( 'hourly_rate', 35 ) + (float) $p['ad_spend'], 2 );
	}

	/** Score 0-100 de toutes les publications des 90 derniers jours. */
	public static function scores() {
		$posts = MYIAS_Posts::query( array( 'status' => 'published', 'from' => gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), 'limit' => 2000 ) );
		$by    = array();
		foreach ( $posts as $p ) {
			$k                     = self::post_kpis( $p );
			$by[ $p['network'] ][] = array( 'id' => $p['id'], 'e' => (float) ( $k['eng_rate'] ?? 0 ) + ( $k['audience'] ? 0 : $k['engagement'] ), 'c' => $k['clicks'], 'v' => $k['revenue'] + 30 * $k['leads'], 'age' => time() - strtotime( $p['published_at'] . ' UTC' ) );
		}
		foreach ( $by as $rows ) {
			foreach ( array( 'e', 'c', 'v' ) as $dim ) {
				$vals = wp_list_pluck( $rows, $dim );
				sort( $vals );
				$n = count( $vals );
				foreach ( $rows as &$r ) {
					$below      = 0;
					foreach ( $vals as $v ) {
						if ( $v < $r[ $dim ] ) {
							$below++;
						}
					}
					$r[ 'p' . $dim ] = $n > 1 ? $below / ( $n - 1 ) : 0.5;
				}
				unset( $r );
			}
			foreach ( $rows as $r ) {
				// Moins de 24 h : trop tôt pour juger.
				$score = $r['age'] < DAY_IN_SECONDS ? -1 : (int) round( 100 * ( 0.4 * $r['pe'] + 0.3 * $r['pc'] + 0.3 * $r['pv'] ) );
				MYIAS_DB::update( 'posts', array( 'score' => $score ), $r['id'] );
			}
		}
	}

	/* ------------------------------------------------------------------ Synthèses */

	/**
	 * Synthèse d'une période (UTC) : par réseau et au total.
	 *
	 * @return array totals, networks, top, flop, daily
	 */
	public static function summary( $days = 30, $offset = 0 ) {
		global $wpdb;
		// Période en cours : jusqu'à maintenant (avec une marge d'une minute).
		$to    = time() - $offset * DAY_IN_SECONDS + ( $offset ? 0 : MINUTE_IN_SECONDS );
		$from  = $to - $days * DAY_IN_SECONDS;
		$f     = gmdate( 'Y-m-d H:i:s', $from );
		$tt    = gmdate( 'Y-m-d H:i:s', $to );
		$posts = MYIAS_Posts::query( array( 'status' => 'published', 'from' => $f, 'to' => $tt, 'limit' => 5000 ) );
		$tot   = array( 'posts' => 0, 'audience' => 0, 'engagement' => 0, 'clicks' => 0, 'orders' => 0, 'leads' => 0, 'revenue' => 0.0, 'cost' => 0.0 );
		$nets  = array();
		$list  = array();
		foreach ( $posts as $p ) {
			$k = self::post_kpis( $p );
			$n = $p['network'];
			if ( ! isset( $nets[ $n ] ) ) {
				$nets[ $n ] = $tot;
			}
			foreach ( array( 'audience', 'engagement', 'clicks', 'orders', 'leads', 'revenue', 'cost' ) as $key ) {
				$tot[ $key ]        += $k[ $key ];
				$nets[ $n ][ $key ] += $k[ $key ];
			}
			$tot['posts']++;
			$nets[ $n ]['posts']++;
			$list[] = array( 'post' => $p, 'kpi' => $k );
		}
		// Clics et ventes de liens sans publication (liens créés à la main).
		$c = MYIAS_DB::t( 'clicks' );
		$tot['all_clicks'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE at >= %s AND at < %s", $f, $tt ) ); // phpcs:ignore WordPress.DB
		$cv = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(kind = \'order\') orders, SUM(kind <> \'order\') leads, COALESCE(SUM(amount),0) revenue FROM ' . MYIAS_DB::t( 'conversions' ) . ' WHERE at >= %s AND at < %s', $f, $tt ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$tot['all_orders']  = (int) ( $cv['orders'] ?? 0 );
		$tot['all_leads']   = (int) ( $cv['leads'] ?? 0 );
		$tot['all_revenue'] = (float) ( $cv['revenue'] ?? 0 );
		$tot['eng_rate']    = $tot['audience'] ? round( 100 * $tot['engagement'] / $tot['audience'], 2 ) : null;
		$tot['roi']         = $tot['cost'] > 0 ? round( 100 * ( $tot['all_revenue'] - $tot['cost'] ) / $tot['cost'] ) : null;
		foreach ( $nets as &$nn ) {
			$nn['eng_rate'] = $nn['audience'] ? round( 100 * $nn['engagement'] / $nn['audience'], 2 ) : null;
			$nn['roi']      = $nn['cost'] > 0 ? round( 100 * ( $nn['revenue'] - $nn['cost'] ) / $nn['cost'] ) : null;
		}
		unset( $nn );
		usort( $list, function ( $a, $b ) {
			return (int) $b['post']['score'] - (int) $a['post']['score'];
		} );
		$scored = array_values( array_filter( $list, function ( $x ) {
			return (int) $x['post']['score'] >= 0;
		} ) );
		return array(
			'totals'   => $tot,
			'networks' => $nets,
			'top'      => array_slice( $scored, 0, 5 ),
			'flop'     => array_slice( array_reverse( $scored ), 0, 3 ),
			'daily'    => self::daily( $days, $offset ),
		);
	}

	/** Clics et ventes par jour (graphiques). */
	public static function daily( $days = 30, $offset = 0 ) {
		global $wpdb;
		$to   = time() - $offset * DAY_IN_SECONDS;
		$from = $to - $days * DAY_IN_SECONDS;
		$out  = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', $to - $i * DAY_IN_SECONDS ) ] = array( 'clicks' => 0, 'revenue' => 0.0, 'posts' => 0 );
		}
		$f    = gmdate( 'Y-m-d H:i:s', $from );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(at) d, COUNT(*) n FROM ' . MYIAS_DB::t( 'clicks' ) . ' WHERE at >= %s GROUP BY DATE(at)', $f ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['d'] ] ) ) {
				$out[ $r['d'] ]['clicks'] = (int) $r['n'];
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(at) d, COALESCE(SUM(amount),0) s FROM " . MYIAS_DB::t( 'conversions' ) . " WHERE kind = 'order' AND at >= %s GROUP BY DATE(at)", $f ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['d'] ] ) ) {
				$out[ $r['d'] ]['revenue'] = (float) $r['s'];
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(published_at) d, COUNT(*) n FROM " . MYIAS_DB::t( 'posts' ) . " WHERE status = 'published' AND published_at >= %s GROUP BY DATE(published_at)", $f ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['d'] ] ) ) {
				$out[ $r['d'] ]['posts'] = (int) $r['n'];
			}
		}
		return $out;
	}

	/** Évolution des abonnés par compte (premier et dernier relevé de la période). */
	public static function audience_growth( $days = 30 ) {
		global $wpdb;
		$t    = MYIAS_DB::t( 'metrics' );
		$from = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$out  = array();
		foreach ( MYIAS_Accounts::all() as $a ) {
			$first = $wpdb->get_var( $wpdb->prepare( "SELECT followers FROM $t WHERE post_id = 0 AND account_id = %d AND day >= %s AND followers >= 0 ORDER BY day ASC LIMIT 1", $a['id'], $from ) ); // phpcs:ignore WordPress.DB
			$out[] = array( 'account' => $a, 'now' => (int) $a['followers'], 'delta' => null !== $first && (int) $a['followers'] >= 0 ? (int) $a['followers'] - (int) $first : null );
		}
		return $out;
	}

	/**
	 * Meilleurs créneaux appris : jours et heures des publications les mieux notées du réseau.
	 * (au moins 12 publications notées ; sinon les valeurs par défaut du réseau sont utilisées)
	 */
	public static function best_slots( $network ) {
		$cache = get_transient( 'myias_slots_' . $network );
		if ( is_array( $cache ) ) {
			return $cache;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT published_at, score FROM " . MYIAS_DB::t( 'posts' ) . " WHERE network = %s AND status = 'published' AND score >= 0 AND published_at > %s", $network, gmdate( 'Y-m-d H:i:s', time() - 120 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		if ( count( (array) $rows ) >= 12 ) {
			$cells = array();
			foreach ( $rows as $r ) {
				$d                     = new DateTime( $r['published_at'], new DateTimeZone( 'UTC' ) );
				$d->setTimezone( wp_timezone() );
				$key                   = $d->format( 'N' ) . '-' . $d->format( 'G' );
				$cells[ $key ][]       = (int) $r['score'];
			}
			$avg = array();
			foreach ( $cells as $k => $s ) {
				if ( count( $s ) >= 2 ) {
					$avg[ $k ] = array_sum( $s ) / count( $s );
				}
			}
			arsort( $avg );
			foreach ( array_slice( array_keys( $avg ), 0, 4 ) as $k ) {
				list( $d, $h ) = explode( '-', $k );
				$out[]         = array( (int) $d, (int) $h );
			}
		}
		set_transient( 'myias_slots_' . $network, $out, DAY_IN_SECONDS );
		return $out;
	}

	/** Mesure avant/après d'une action du conseiller : clics et ventes 14 jours avant et après. */
	public static function window( $from_ts, $days = 14 ) {
		global $wpdb;
		$f = gmdate( 'Y-m-d H:i:s', $from_ts );
		$t = gmdate( 'Y-m-d H:i:s', $from_ts + $days * DAY_IN_SECONDS );
		$c = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . MYIAS_DB::t( 'clicks' ) . ' WHERE at >= %s AND at < %s', $f, $t ) ); // phpcs:ignore WordPress.DB
		$v = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, COALESCE(SUM(amount),0) s FROM " . MYIAS_DB::t( 'conversions' ) . " WHERE at >= %s AND at < %s", $f, $t ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$e = 0;
		foreach ( MYIAS_Posts::query( array( 'status' => 'published', 'from' => $f, 'to' => $t, 'limit' => 2000 ) ) as $p ) {
			$k  = self::post_kpis( $p, array( 'orders' => 0, 'leads' => 0, 'revenue' => 0 ) );
			$e += $k['engagement'];
		}
		return array( 'clicks' => $c, 'conversions' => (int) $v['n'], 'revenue' => (float) $v['s'], 'engagement' => $e );
	}
}
