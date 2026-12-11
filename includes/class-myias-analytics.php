<?php
/**
 * Google Analytics 4 et Search Console (Pro, lecture seule).
 *
 * - Analytics : ce que font les visiteurs venus des réseaux (sessions, engagement, durée, événements clés,
 *   chiffre d'affaires), comparés aux autres sources, et les publications MyIASocial qui amènent les visiteurs
 *   les plus intéressés (utm_content = identifiant de la publication).
 * - Search Console : ce que les gens tapent sur Google pour trouver le site, les recherches où il est presque
 *   en première page (occasions) et les questions posées, reprises par le SEO social et la Visibilité IA.
 *
 * Un seul compte Google, connecté par le relais (réseau « analytics ») ; jetons chiffrés dans l'option
 * myias_ga ; données rafraîchies chaque jour (myias_daily) et gardées dans myias_ga_data. Rien ne quitte le site
 * hormis les appels aux API de Google et, pour l'analyse, à l'IA choisie.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Analytics {

	const OPT  = 'myias_ga';
	const DATA = 'myias_ga_data';
	const GA   = 'https://analyticsdata.googleapis.com/v1beta/';
	const SC   = 'https://www.googleapis.com/webmasters/v3/';

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_analytics', array( __CLASS__, 'page' ) );
		add_action( 'myias_daily', array( __CLASS__, 'cron' ) );
		add_action( 'admin_post_myias_ga', array( __CLASS__, 'post' ) );
		add_filter( 'myias_digest', array( __CLASS__, 'digest' ) );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'stats' === $k ) {
				$out['analytics'] = array( 'Site et Google', 'dashicons-chart-line', 'Analyser', 'Google Analytics et Search Console : ce que font vos visiteurs venus des réseaux et ce qu’ils cherchent sur Google.' );
			}
		}
		return $out + array( 'analytics' => array( 'Site et Google', 'dashicons-chart-line', 'Analyser', 'Google Analytics et Search Console.' ) );
	}

	/* ------------------------------------------------------------------ Connexion */

	public static function conf() {
		$c = get_option( self::OPT, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function connected() {
		return ! empty( self::conf()['tokens'] );
	}

	/** Retour du relais : enregistre le compte Google et choisit la propriété et le site du domaine. */
	public static function save( array $acc ) {
		$d     = (array) ( $acc['data'] ?? array() );
		$props = array_values( array_filter( (array) ( $d['properties'] ?? array() ), 'is_array' ) );
		$sites = array_values( array_filter( (array) ( $d['sites'] ?? array() ), 'is_array' ) );
		$old   = self::conf();
		$c     = array(
			'tokens'     => MYIAS_Settings::seal( (array) ( $acc['tokens'] ?? array() ) ),
			'properties' => array_slice( $props, 0, 200 ),
			'sites'      => array_slice( $sites, 0, 200 ),
			'errors'     => array_slice( array_map( 'strval', (array) ( $d['errors'] ?? array() ) ), 0, 3 ),
			'property'   => '',
			'site'       => '',
			'at'         => time(),
		);
		$ids            = wp_list_pluck( $props, 'id' );
		$c['property']  = ! empty( $old['property'] ) && in_array( $old['property'], $ids, true ) ? $old['property'] : self::guess_property( $props );
		$c['site']      = self::guess_site( wp_list_pluck( $sites, 'url' ), $old['site'] ?? '' );
		update_option( self::OPT, $c, false );
		delete_option( self::DATA );
		self::refresh();
		return $c;
	}

	/** Propriété GA4 : la seule, ou celle dont le nom contient le domaine ou le nom du site. */
	public static function guess_property( array $props ) {
		if ( 1 === count( $props ) ) {
			return (string) $props[0]['id'];
		}
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$keys = array_filter( array( $host, preg_replace( '/\.[a-z]{2,}$/', '', $host ), MYIAS_GEO::fold( get_bloginfo( 'name' ) ) ) );
		foreach ( $props as $p ) {
			$n = MYIAS_GEO::fold( $p['name'] . ' ' . $p['account'] );
			foreach ( $keys as $k ) {
				if ( '' !== MYIAS_GEO::fold( $k ) && false !== strpos( $n, MYIAS_GEO::fold( $k ) ) ) {
					return (string) $p['id'];
				}
			}
		}
		return '';
	}

	/** Site Search Console du domaine : propriété de domaine (sc-domain:) ou préfixe d'URL. */
	public static function guess_site( array $urls, $keep = '' ) {
		if ( $keep && in_array( $keep, $urls, true ) ) {
			return $keep;
		}
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$bare = preg_replace( '/^www\./', '', $host );
		foreach ( array( 'sc-domain:' . $bare, trailingslashit( home_url( '/' ) ), 'https://' . $host . '/', 'http://' . $host . '/', 'https://www.' . $bare . '/' ) as $want ) {
			foreach ( $urls as $u ) {
				if ( strtolower( $u ) === strtolower( $want ) ) {
					return $u;
				}
			}
		}
		return 1 === count( $urls ) ? (string) $urls[0] : '';
	}

	public static function disconnect() {
		delete_option( self::OPT );
		delete_option( self::DATA );
		delete_option( 'myias_ga_advice' );
	}

	/** Jeton valable (rafraîchi par le relais si besoin). */
	public static function token() {
		$c = self::conf();
		$t = ! empty( $c['tokens'] ) ? MYIAS_Settings::unseal( $c['tokens'] ) : array();
		if ( empty( $t['access_token'] ) ) {
			return new WP_Error( 'myias_ga', 'Google Analytics n’est pas connecté.' );
		}
		if ( ! empty( $t['refresh_token'] ) && ( empty( $t['expires_at'] ) || (int) $t['expires_at'] < time() + 300 ) ) {
			$n = MYIAS_Relay::refresh( 'analytics', $t );
			if ( is_wp_error( $n ) ) {
				return new WP_Error( 'myias_ga', 'Connexion Google expirée : reconnectez Google Analytics (' . $n->get_error_message() . ').' );
			}
			$t            = array_merge( $t, $n );
			$c['tokens']  = MYIAS_Settings::seal( $t );
			update_option( self::OPT, $c, false );
		}
		return (string) $t['access_token'];
	}

	public static function api( $url, $body = null ) {
		$tok = self::token();
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$args = array( 'timeout' => 25, 'headers' => array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ) );
		$res  = null === $body ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args + array( 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$j    = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $j ) ) {
			$m = is_array( $j ) && ! empty( $j['error']['message'] ) ? (string) $j['error']['message'] : 'HTTP ' . $code;
			if ( false !== stripos( $m, 'has not been used' ) || false !== stripos( $m, 'is disabled' ) ) {
				$m = 'API non activée côté Google (' . $m . ')';
			}
			return new WP_Error( 'myias_ga', $m, array( 'status' => $code ) );
		}
		return $j;
	}

	/* ------------------------------------------------------------------ Google Analytics 4 */

	const METRICS = array( 'sessions', 'engagedSessions', 'averageSessionDuration', 'keyEvents', 'totalRevenue' );

	/** Rapport GA4 : lignes [dims…, metrics…] déjà converties. */
	public static function report( $property, array $dims, array $extra = array(), $range = 30 ) {
		$body = array_merge(
			array(
				'dateRanges' => array( array( 'startDate' => $range . 'daysAgo', 'endDate' => 'yesterday' ) ),
				'dimensions' => array_map( function ( $d ) {
					return array( 'name' => $d );
				}, $dims ),
				'metrics'    => array_map( function ( $m ) {
					return array( 'name' => $m );
				}, self::METRICS ),
				'limit'      => 25,
			),
			$extra
		);
		$j = self::api( self::GA . $property . ':runReport', $body );
		// Propriété ancienne : « conversions » au lieu de « keyEvents ».
		if ( is_wp_error( $j ) && false !== stripos( $j->get_error_message(), 'keyEvents' ) ) {
			$body['metrics'][3] = array( 'name' => 'conversions' );
			$j                  = self::api( self::GA . $property . ':runReport', $body );
		}
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['rows'] ?? array() ) as $r ) {
			$row = array();
			foreach ( (array) ( $r['dimensionValues'] ?? array() ) as $i => $v ) {
				$row[ $dims[ $i ] ?? 'range' ] = (string) ( $v['value'] ?? '' );
			}
			$m = wp_list_pluck( (array) ( $r['metricValues'] ?? array() ), 'value' );
			$s = (float) ( $m[0] ?? 0 );
			$out[] = $row + array(
				'sessions' => (int) $s,
				'engaged'  => $s > 0 ? round( 100 * (float) ( $m[1] ?? 0 ) / $s, 1 ) : 0,
				'duration' => (int) round( (float) ( $m[2] ?? 0 ) ),
				'events'   => (int) round( (float) ( $m[3] ?? 0 ) ),
				'revenue'  => round( (float) ( $m[4] ?? 0 ), 2 ),
			);
		}
		return $out;
	}

	public static function fetch_ga( $property ) {
		$social = array( 'filter' => array( 'fieldName' => 'sessionDefaultChannelGroup', 'inListFilter' => array( 'values' => array( 'Organic Social', 'Paid Social' ) ) ) );
		$now    = self::report( $property, array(), array(), 30 );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$before = self::report( $property, array(), array( 'dateRanges' => array( array( 'startDate' => '60daysAgo', 'endDate' => '31daysAgo' ) ) ) );
		$chan   = self::report( $property, array( 'sessionDefaultChannelGroup' ), array( 'limit' => 12, 'orderBys' => array( array( 'metric' => array( 'metricName' => 'sessions' ), 'desc' => true ) ) ) );
		$src    = self::report( $property, array( 'sessionSource' ), array( 'dimensionFilter' => $social, 'limit' => 12, 'orderBys' => array( array( 'metric' => array( 'metricName' => 'sessions' ), 'desc' => true ) ) ) );
		$posts  = self::report( $property, array( 'sessionManualAdContent', 'sessionSource' ), array( 'dimensionFilter' => array( 'filter' => array( 'fieldName' => 'sessionMedium', 'stringFilter' => array( 'value' => 'social' ) ) ), 'limit' => 40, 'orderBys' => array( array( 'metric' => array( 'metricName' => 'engagedSessions' ), 'desc' => true ) ) ) );
		$land   = self::report( $property, array( 'landingPage' ), array( 'dimensionFilter' => $social, 'limit' => 10, 'orderBys' => array( array( 'metric' => array( 'metricName' => 'sessions' ), 'desc' => true ) ) ) );
		$ok     = function ( $r ) {
			return is_wp_error( $r ) ? array() : $r;
		};
		$tracked = array();
		foreach ( $ok( $posts ) as $p ) {
			$id = (int) $p['sessionManualAdContent'];
			if ( $id > 0 && MYIAS_Posts::get( $id ) ) {
				$tracked[] = array( 'post_id' => $id ) + $p;
			}
		}
		return array(
			'totals'   => $now ? $now[0] : self::empty_row(),
			'before'   => ! is_wp_error( $before ) && $before ? $before[0] : null,
			'channels' => $ok( $chan ),
			'social'   => $ok( $src ),
			'posts'    => array_slice( $tracked, 0, 12 ),
			'landing'  => $ok( $land ),
		);
	}

	private static function empty_row() {
		return array( 'sessions' => 0, 'engaged' => 0, 'duration' => 0, 'events' => 0, 'revenue' => 0 );
	}

	/* ------------------------------------------------------------------ Search Console */

	public static function sc_query( $site, array $dims, $limit = 25 ) {
		$j = self::api(
			self::SC . 'sites/' . rawurlencode( $site ) . '/searchAnalytics/query',
			array( 'startDate' => gmdate( 'Y-m-d', time() - 31 * DAY_IN_SECONDS ), 'endDate' => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ), 'dimensions' => $dims, 'rowLimit' => $limit )
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['rows'] ?? array() ) as $r ) {
			$out[] = array(
				'key'         => (string) ( $r['keys'][0] ?? '' ),
				'clicks'      => (int) ( $r['clicks'] ?? 0 ),
				'impressions' => (int) ( $r['impressions'] ?? 0 ),
				'ctr'         => round( 100 * (float) ( $r['ctr'] ?? 0 ), 1 ),
				'position'    => round( (float) ( $r['position'] ?? 0 ), 1 ),
			);
		}
		return $out;
	}

	public static function is_question( $q ) {
		return (bool) preg_match( '/^(qui|que|quoi|quel|quelle|quels|quelles|comment|pourquoi|o[uù]|quand|combien|est[- ]ce|peut[- ]on|faut[- ]il|what|how|why|where|when|which|who|can|is|are|does|do|qu[eé]|c[oó]mo|d[oó]nde|cu[aá]l|cu[aá]ndo|por qu[eé]|wie|was|wo|warum|welche?)\b|\?$/iu', trim( (string) $q ) );
	}

	public static function fetch_sc( $site ) {
		$tot = self::sc_query( $site, array(), 1 );
		if ( is_wp_error( $tot ) ) {
			return $tot;
		}
		$q     = self::sc_query( $site, array( 'query' ), 250 );
		$pages = self::sc_query( $site, array( 'page' ), 15 );
		$q     = is_wp_error( $q ) ? array() : $q;
		// Occasions : déjà vues sur Google mais hors du haut de la première page.
		$chances = array_values( array_filter( $q, function ( $r ) {
			return $r['position'] > 3.5 && $r['position'] <= 20 && $r['impressions'] >= 10;
		} ) );
		usort( $chances, function ( $a, $b ) {
			return $b['impressions'] - $a['impressions'];
		} );
		$questions = array_values( array_filter( $q, function ( $r ) {
			return self::is_question( $r['key'] );
		} ) );
		return array(
			'totals'    => $tot ? $tot[0] : array( 'clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0 ),
			'queries'   => array_slice( $q, 0, 25 ),
			'pages'     => is_wp_error( $pages ) ? array() : $pages,
			'chances'   => array_slice( $chances, 0, 12 ),
			'questions' => array_slice( $questions, 0, 12 ),
		);
	}

	/* ------------------------------------------------------------------ Données gardées */

	public static function data() {
		$d = get_option( self::DATA, array() );
		return is_array( $d ) ? $d : array();
	}

	public static function cron() {
		if ( MYIAS_Plan::can( 'analytics' ) && self::connected() ) {
			self::refresh();
		}
	}

	public static function refresh() {
		$c    = self::conf();
		$d    = array( 'at' => time(), 'ga' => null, 'sc' => null, 'errors' => array() );
		$prev = self::data();
		if ( ! empty( $c['property'] ) ) {
			$g = self::fetch_ga( $c['property'] );
			if ( is_wp_error( $g ) ) {
				$d['errors']['ga'] = $g->get_error_message();
				$d['ga']           = $prev['ga'] ?? null;
			} else {
				$d['ga'] = $g;
			}
		}
		if ( ! empty( $c['site'] ) ) {
			$s = self::fetch_sc( $c['site'] );
			if ( is_wp_error( $s ) ) {
				$d['errors']['sc'] = $s->get_error_message();
				$d['sc']           = $prev['sc'] ?? null;
			} else {
				$d['sc'] = $s;
			}
		}
		update_option( self::DATA, $d, false );
		return $d;
	}

	/** Vraies recherches Google (mots-clés) pour le SEO social. */
	public static function search_terms( $n = 25 ) {
		$d = self::data();
		return array_slice( wp_list_pluck( (array) ( $d['sc']['queries'] ?? array() ), 'key' ), 0, $n );
	}

	/** Questions tapées sur Google pour la Visibilité IA. */
	public static function search_questions( $n = 10 ) {
		$d = self::data();
		return array_slice( wp_list_pluck( (array) ( $d['sc']['questions'] ?? array() ), 'key' ), 0, $n );
	}

	private static function dur( $s ) {
		$s = (int) $s;
		return $s >= 60 ? floor( $s / 60 ) . ' min ' . sprintf( '%02d', $s % 60 ) . ' s' : $s . ' s';
	}

	/** Résumé lisible par l'IA (conseiller, bilan, campagnes, idées). */
	public static function brief() {
		if ( ! MYIAS_Plan::can( 'analytics' ) ) {
			return '';
		}
		$d = self::data();
		$o = '';
		if ( ! empty( $d['ga'] ) ) {
			$t  = $d['ga']['totals'];
			$b  = $d['ga']['before'];
			$o .= 'Google Analytics, 30 derniers jours (période précédente entre parenthèses) : ' . $t['sessions'] . ' visites (' . ( $b ? $b['sessions'] : 'n.c.' ) . '), ' . $t['engaged'] . ' % de visites engagées, durée moyenne ' . self::dur( $t['duration'] ) . ', ' . $t['events'] . ' événements clés, ' . round( $t['revenue'] ) . " de chiffre d’affaires.\nSources de visites (visites · % engagées · durée · événements clés · CA) :\n";
			foreach ( array_slice( $d['ga']['channels'], 0, 8 ) as $r ) {
				$o .= '- ' . $r['sessionDefaultChannelGroup'] . ' : ' . $r['sessions'] . ' · ' . $r['engaged'] . ' % · ' . self::dur( $r['duration'] ) . ' · ' . $r['events'] . ' · ' . round( $r['revenue'] ) . "\n";
			}
			if ( $d['ga']['social'] ) {
				$o .= "Visiteurs venus des réseaux, par réseau :\n";
				foreach ( array_slice( $d['ga']['social'], 0, 8 ) as $r ) {
					$o .= '- ' . $r['sessionSource'] . ' : ' . $r['sessions'] . ' visites, ' . $r['engaged'] . ' % engagées, ' . self::dur( $r['duration'] ) . ', ' . $r['events'] . ' événements clés, CA ' . round( $r['revenue'] ) . "\n";
				}
			}
			if ( $d['ga']['posts'] ) {
				$o .= "Publications MyIASocial qui amènent les visiteurs les plus intéressés :\n";
				foreach ( array_slice( $d['ga']['posts'], 0, 6 ) as $r ) {
					$p  = MYIAS_Posts::get( $r['post_id'] );
					$o .= '- [' . $r['sessionSource'] . '] « ' . wp_trim_words( (string) ( $p['content'] ?? '' ), 14 ) . ' » : ' . $r['sessions'] . ' visites, ' . $r['engaged'] . ' % engagées, ' . self::dur( $r['duration'] ) . "\n";
				}
			}
			if ( $d['ga']['landing'] ) {
				$o .= 'Pages d’arrivée des visiteurs des réseaux : ' . implode( ' · ', array_map( function ( $r ) {
					return $r['landingPage'] . ' (' . $r['sessions'] . ', ' . $r['engaged'] . ' % engagées)';
				}, array_slice( $d['ga']['landing'], 0, 6 ) ) ) . "\n";
			}
		}
		if ( ! empty( $d['sc'] ) ) {
			$t  = $d['sc']['totals'];
			$o .= 'Google Search Console, 28 derniers jours : ' . $t['clicks'] . ' clics depuis Google pour ' . $t['impressions'] . ' affichages, position moyenne ' . $t['position'] . ".\nRecherches qui amènent le plus de visiteurs : " . implode( ' · ', array_map( function ( $r ) {
				return $r['key'] . ' (' . $r['clicks'] . ' clics, pos. ' . $r['position'] . ')';
			}, array_slice( $d['sc']['queries'], 0, 12 ) ) ) . "\n";
			if ( $d['sc']['chances'] ) {
				$o .= 'Recherches où le site est presque en tête (souvent vu, peu cliqué) : ' . implode( ' · ', array_map( function ( $r ) {
					return $r['key'] . ' (' . $r['impressions'] . ' affichages, pos. ' . $r['position'] . ')';
				}, array_slice( $d['sc']['chances'], 0, 8 ) ) ) . "\n";
			}
			if ( $d['sc']['questions'] ) {
				$o .= 'Questions tapées sur Google qui mènent au site : ' . implode( ' · ', array_slice( wp_list_pluck( $d['sc']['questions'], 'key' ), 0, 8 ) ) . "\n";
			}
		}
		return $o;
	}

	public static function digest( $o ) {
		$b = self::brief();
		return $b ? $o . $b : $o;
	}

	/** Analyse croisée réseaux × site × Google par l'IA. */
	public static function analyze() {
		$b = self::brief();
		if ( '' === $b ) {
			return new WP_Error( 'myias', 'Pas encore de données Google : connectez Analytics ou Search Console, puis actualisez.' );
		}
		$j = MYIAS_Studio::ask_json(
			'Tu es analyste marketing. ' . MYIAS_Studio::brand() . 'Croise les résultats des réseaux sociaux (MyIASocial) avec Google Analytics et Search Console : '
			. 'quels réseaux amènent des visiteurs qui restent et achètent (pas seulement des clics), quelles publications et pages d’arrivée marchent, ce que les gens cherchent sur Google et que les réseaux devraient traiter. '
			. 'Chiffres à l’appui, sans généralités ; si une donnée manque, dis-le. Rédige en ' . MYIAS_Studio::language() . '. '
			. 'Format : {"analyse":"4 phrases au plus","findings":["constat chiffré"],"actions":[{"title":"action à l’infinitif","why":"donnée qui la justifie","subject":"sujet de publication si l’action en est une, sinon vide"}]}',
			MYIAS_Advisor::digest(),
			false
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$clean = function ( $s, $n ) {
			return mb_substr( sanitize_text_field( (string) $s ), 0, $n );
		};
		$a = array(
			'at'       => time(),
			'analyse'  => $clean( $j['analyse'] ?? '', 900 ),
			'findings' => array_slice( array_map( function ( $f ) use ( $clean ) {
				return $clean( $f, 300 );
			}, array_filter( (array) ( $j['findings'] ?? array() ), 'is_string' ) ), 0, 6 ),
			'actions'  => array(),
		);
		foreach ( array_slice( (array) ( $j['actions'] ?? array() ), 0, 6 ) as $x ) {
			if ( is_array( $x ) && ! empty( $x['title'] ) ) {
				$a['actions'][] = array( 'title' => $clean( $x['title'], 200 ), 'why' => $clean( $x['why'] ?? '', 300 ), 'subject' => $clean( $x['subject'] ?? '', 200 ) );
			}
		}
		update_option( 'myias_ga_advice', $a, false );
		return $a;
	}

	/* ------------------------------------------------------------------ Interface */

	public static function post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_ga' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = '';
		if ( ! MYIAS_Plan::can( 'analytics' ) ) {
			$do = '';
		}
		if ( 'choose' === $do ) {
			$c        = self::conf();
			$p        = isset( $_POST['property'] ) ? sanitize_text_field( wp_unslash( $_POST['property'] ) ) : '';
			$s        = isset( $_POST['site'] ) ? sanitize_text_field( wp_unslash( $_POST['site'] ) ) : ''; // Vérifié contre la liste ci-dessous.
			$c['property'] = in_array( $p, wp_list_pluck( (array) ( $c['properties'] ?? array() ), 'id' ), true ) ? $p : '';
			$c['site']     = in_array( $s, wp_list_pluck( (array) ( $c['sites'] ?? array() ), 'url' ), true ) ? $s : '';
			update_option( self::OPT, $c, false );
			self::refresh();
			$msg = 'Choix enregistré, données actualisées.';
		} elseif ( 'refresh' === $do ) {
			$d   = self::refresh();
			$msg = $d['errors'] ? implode( ' · ', $d['errors'] ) : 'Données actualisées.';
		} elseif ( 'analyze' === $do ) {
			$r   = self::analyze();
			$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Analyse prête.';
		} elseif ( 'geo' === $do ) {
			$q    = isset( $_POST['q'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['q'] ) ), 0, 200 ) : '';
			$have = MYIAS_GEO::questions();
			if ( $q && count( $have ) < MYIAS_GEO::QUESTIONS && ! in_array( $q, $have, true ) ) {
				$have[] = $q;
				MYIAS_Settings::update( array( 'geo_questions' => implode( "\n", $have ) ) );
				$msg = 'Question ajoutée à la Visibilité IA.';
			} else {
				$msg = $q && in_array( $q, $have, true ) ? 'Question déjà suivie.' : 'Visibilité IA : ' . MYIAS_GEO::QUESTIONS . ' questions au plus.';
			}
		} elseif ( 'disconnect' === $do ) {
			self::disconnect();
			$msg = 'Google Analytics et Search Console déconnectés (l’accès peut aussi être retiré sur myaccount.google.com).';
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( 'analytics' ) ) );
		exit;
	}

	private static function form( $do, $inner, array $hidden = array() ) {
		$h = '';
		foreach ( $hidden as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return '<form method="post" class="myias-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_ga', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_ga"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $h . $inner . '</form>';
	}

	private static function prepare( $subject, $why ) {
		return '<form method="post" class="myias-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_trends', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_trends"><input type="hidden" name="subject" value="' . esc_attr( $subject ) . '"><input type="hidden" name="why" value="' . esc_attr( $why ) . '"><button class="button button-small">Préparer une publication</button></form>';
	}

	private static function delta( $now, $before ) {
		if ( ! $before ) {
			return '';
		}
		$d = (int) round( 100 * ( $now - $before ) / $before );
		return ' <em class="' . ( $d >= 0 ? 'is-up' : 'is-down' ) . '">' . ( $d >= 0 ? '+' : '' ) . $d . ' %</em>';
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'analytics' ) ) {
			echo MYIAS_Plan::lock( 'Google Analytics et Search Console' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$c  = self::conf();
		$st = MYIAS_Relay::status();
		if ( ! self::connected() ) {
			$avail = ! empty( $st['networks']['analytics'] );
			echo '<div class="myias-card myias-ga-intro"><h3>Connectez Google Analytics et Search Console</h3>'
				. '<p>MyIASocial voit déjà la portée de vos publications et les clics sur vos liens. Avec Google, il voit aussi <b>ce que font vos visiteurs une fois sur le site</b> (temps passé, pages vues, achats, selon le réseau et la publication qui les a amenés) et <b>ce que les gens tapent sur Google pour vous trouver</b>.</p>'
				. '<p>L’IA s’en sert pour ses conseils, le bilan de la semaine, les campagnes, les idées de publications, le SEO social et la Visibilité IA.</p>'
				. '<p class="myias-muted">Accès en lecture seule. Les données restent sur votre site ; MyIASocial ne modifie rien chez Google.</p>'
				. ( $avail ? '<p><a class="button button-primary" href="' . esc_url( MYIAS_Relay::connect_url( 'analytics' ) ) . '">Connecter mon compte Google</a></p>' : '<p class="myias-notice is-warn">Connexion à Google Analytics bientôt disponible.</p>' )
				. '</div>';
			return;
		}
		$d    = self::data();
		$prop = (array) ( $c['properties'] ?? array() );
		$site = (array) ( $c['sites'] ?? array() );
		$sel  = '<label>Propriété Google Analytics <select name="property"><option value="">— aucune —</option>';
		foreach ( $prop as $p ) {
			$sel .= '<option value="' . esc_attr( $p['id'] ) . '"' . selected( $c['property'], $p['id'], false ) . '>' . esc_html( $p['name'] . ( $p['account'] ? ' (' . $p['account'] . ')' : '' ) ) . '</option>';
		}
		$sel .= '</select></label> <label>Site Search Console <select name="site"><option value="">— aucun —</option>';
		foreach ( $site as $s ) {
			$sel .= '<option value="' . esc_attr( $s['url'] ) . '"' . selected( $c['site'], $s['url'], false ) . '>' . esc_html( str_replace( 'sc-domain:', 'Domaine ', $s['url'] ) ) . '</option>';
		}
		$sel .= '</select></label> <button class="button">Enregistrer</button>';
		echo '<div class="myias-card myias-ga-bar">' . self::form( 'choose', $sel ) . ' ' . self::form( 'refresh', '<button class="button">Actualiser</button>' ) . ' ' . self::form( 'disconnect', '<button class="button-link myias-danger">Déconnecter</button>' ) // phpcs:ignore WordPress.Security.EscapeOutput
			. ( ! empty( $d['at'] ) ? ' <small class="myias-muted">Mis à jour ' . esc_html( human_time_diff( (int) $d['at'] ) ) . '</small>' : '' ) . '</div>';
		foreach ( array_merge( (array) ( $c['errors'] ?? array() ), array_values( (array) ( $d['errors'] ?? array() ) ) ) as $e ) {
			echo '<div class="myias-notice is-warn">' . esc_html( $e ) . '</div>';
		}

		// Analyse IA.
		$adv = (array) get_option( 'myias_ga_advice', array() );
		echo '<div class="myias-card"><h3>Analyse de l’IA ' . self::form( 'analyze', '<button class="button button-primary"' . ( MYIAS_AI::chain( true ) ? '' : ' disabled' ) . '><span class="dashicons dashicons-superhero-alt"></span> ' . ( $adv ? 'Refaire l’analyse' : 'Analyser avec l’IA' ) . '</button>' ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! empty( $adv['analyse'] ) ) {
			echo '<p>' . esc_html( $adv['analyse'] ) . '</p>';
			if ( $adv['findings'] ) {
				echo '<ul class="myias-ga-list">';
				foreach ( $adv['findings'] as $f ) {
					echo '<li>' . esc_html( $f ) . '</li>';
				}
				echo '</ul>';
			}
			if ( $adv['actions'] ) {
				echo '<ol class="myias-ga-actions">';
				foreach ( $adv['actions'] as $a ) {
					echo '<li><b>' . esc_html( $a['title'] ) . '</b>' . ( $a['why'] ? ' <small class="myias-muted">— ' . esc_html( $a['why'] ) . '</small>' : '' ) . ( $a['subject'] ? ' ' . self::prepare( $a['subject'], $a['why'] ) : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</ol>';
			}
			echo '<small class="myias-muted">' . esc_html( wp_date( 'j F H:i', (int) $adv['at'] ) ) . '</small>';
		} else {
			echo '<p class="myias-muted">L’IA croise vos réseaux, votre site et Google : quels réseaux amènent des visiteurs qui achètent, quelles publications marchent, quels sujets traiter.</p>';
		}
		echo '</div>';

		// Google Analytics.
		if ( ! empty( $d['ga'] ) ) {
			$t = $d['ga']['totals'];
			$b = $d['ga']['before'];
			echo '<h2 class="myias-h2">Vos visiteurs <small class="myias-muted">Google Analytics · 30 derniers jours</small></h2><div class="myias-kpis">';
			foreach ( array( array( 'Visites', number_format_i18n( $t['sessions'] ), self::delta( $t['sessions'], $b['sessions'] ?? 0 ) ), array( 'Visites engagées', $t['engaged'] . ' %', '' ), array( 'Durée moyenne', self::dur( $t['duration'] ), '' ), array( 'Événements clés', number_format_i18n( $t['events'] ), self::delta( $t['events'], $b['events'] ?? 0 ) ), array( 'Chiffre d’affaires', MYIAS_Admin::money( $t['revenue'] ), self::delta( $t['revenue'], $b['revenue'] ?? 0 ) ) ) as $k ) {
				echo '<div class="myias-kpi"><small>' . esc_html( $k[0] ) . '</small><b>' . esc_html( $k[1] ) . '</b><span>' . wp_kses_post( $k[2] ) . '</span></div>';
			}
			echo '</div><div class="myias-grid2">';
			self::table( 'D’où viennent vos visiteurs', 'sessionDefaultChannelGroup', $d['ga']['channels'], 'Source' );
			self::table( 'Visiteurs venus des réseaux', 'sessionSource', $d['ga']['social'], 'Réseau', 'Pas encore de visites venues des réseaux.' );
			echo '</div>';
			if ( $d['ga']['posts'] ) {
				echo '<div class="myias-card"><h3>Publications qui amènent les visiteurs les plus intéressés</h3><table class="widefat striped"><thead><tr><th>Publication</th><th>Réseau</th><th>Visites</th><th>Engagées</th><th>Durée</th><th>Év. clés</th><th>CA</th></tr></thead><tbody>';
				foreach ( $d['ga']['posts'] as $r ) {
					$p = MYIAS_Posts::get( $r['post_id'] );
					echo '<tr><td>' . esc_html( wp_trim_words( (string) ( $p['content'] ?? '' ), 12 ) ) . '</td><td>' . esc_html( $r['sessionSource'] ) . '</td><td>' . (int) $r['sessions'] . '</td><td>' . esc_html( $r['engaged'] ) . ' %</td><td>' . esc_html( self::dur( $r['duration'] ) ) . '</td><td>' . (int) $r['events'] . '</td><td>' . esc_html( MYIAS_Admin::money( $r['revenue'] ) ) . '</td></tr>';
				}
				echo '</tbody></table></div>';
			}
		} elseif ( empty( $c['property'] ) && $prop ) {
			echo '<div class="myias-notice">Choisissez la propriété Google Analytics de ce site ci-dessus.</div>';
		} elseif ( ! $prop ) {
			echo '<div class="myias-notice">Aucune propriété Google Analytics 4 sur ce compte Google.</div>';
		}

		// Search Console.
		if ( ! empty( $d['sc'] ) ) {
			$t = $d['sc']['totals'];
			echo '<h2 class="myias-h2">Ce qu’on cherche sur Google <small class="myias-muted">Search Console · 28 jours</small></h2><div class="myias-kpis">';
			foreach ( array( array( 'Clics depuis Google', number_format_i18n( $t['clicks'] ) ), array( 'Affichages', number_format_i18n( $t['impressions'] ) ), array( 'Taux de clic', $t['ctr'] . ' %' ), array( 'Position moyenne', (string) $t['position'] ) ) as $k ) {
				echo '<div class="myias-kpi"><small>' . esc_html( $k[0] ) . '</small><b>' . esc_html( $k[1] ) . '</b></div>';
			}
			echo '</div><div class="myias-grid2"><section class="myias-card"><h3>Recherches qui vous amènent des visiteurs</h3>';
			if ( $d['sc']['queries'] ) {
				echo '<table class="widefat striped"><thead><tr><th>Recherche</th><th>Clics</th><th>Affichages</th><th>Position</th></tr></thead><tbody>';
				foreach ( array_slice( $d['sc']['queries'], 0, 15 ) as $r ) {
					echo '<tr><td>' . esc_html( $r['key'] ) . '</td><td>' . (int) $r['clicks'] . '</td><td>' . (int) $r['impressions'] . '</td><td>' . esc_html( $r['position'] ) . '</td></tr>';
				}
				echo '</tbody></table>';
			} else {
				echo '<p class="myias-empty">Pas encore de recherches enregistrées.</p>';
			}
			echo '</section><section class="myias-card"><h3>Occasions</h3><p class="myias-muted">Google vous montre déjà pour ces recherches, mais pas en tête : une publication et un lien vers la bonne page peuvent vous faire remonter.</p>';
			if ( $d['sc']['chances'] ) {
				echo '<ul class="myias-ga-chances">';
				foreach ( $d['sc']['chances'] as $r ) {
					echo '<li><b>' . esc_html( $r['key'] ) . '</b> <small class="myias-muted">' . (int) $r['impressions'] . ' affichages · position ' . esc_html( $r['position'] ) . '</small> ' . self::prepare( $r['key'], 'Recherche Google où le site est en position ' . $r['position'] . ' : publier sur ce sujet avec un lien vers la page qui y répond.' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</ul>';
			} else {
				echo '<p class="myias-empty">Aucune pour le moment.</p>';
			}
			if ( $d['sc']['questions'] ) {
				echo '<h4>Questions tapées sur Google</h4><ul class="myias-ga-chances">';
				$have = MYIAS_GEO::questions();
				foreach ( array_slice( $d['sc']['questions'], 0, 8 ) as $r ) {
					echo '<li>' . esc_html( $r['key'] ) . ' ' . ( in_array( $r['key'], $have, true ) ? '<span class="myias-tag is-fort">suivie</span>' : self::form( 'geo', '<button class="button button-small">Suivre dans Visibilité IA</button>', array( 'q' => $r['key'] ) ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</ul>';
			}
			echo '</section></div>';
		} elseif ( empty( $c['site'] ) && $site ) {
			echo '<div class="myias-notice">Choisissez le site Search Console ci-dessus.</div>';
		} elseif ( ! $site ) {
			echo '<div class="myias-notice">Aucun site validé dans Search Console sur ce compte Google.</div>';
		}
	}

	const CHANNELS = array( 'Organic Search' => 'Recherche Google (naturelle)', 'Paid Search' => 'Recherche payante', 'Organic Social' => 'Réseaux sociaux', 'Paid Social' => 'Réseaux sociaux (publicité)', 'Direct' => 'Accès direct', 'Referral' => 'Autres sites', 'Email' => 'E-mail', 'Organic Shopping' => 'Google Shopping', 'Paid Shopping' => 'Shopping payant', 'Organic Video' => 'Vidéo', 'Display' => 'Display', 'Affiliates' => 'Affiliation', 'Cross-network' => 'Multi-réseaux Google', 'Unassigned' => 'Non attribué' );

	private static function table( $title, $key, array $rows, $col, $empty = 'Pas encore de données.' ) {
		echo '<section class="myias-card"><h3>' . esc_html( $title ) . '</h3>';
		if ( ! $rows ) {
			echo '<p class="myias-empty">' . esc_html( $empty ) . '</p></section>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $col ) . '</th><th>Visites</th><th>Engagées</th><th>Durée</th><th>Év. clés</th><th>CA</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$name = '' !== $r[ $key ] ? $r[ $key ] : '(non défini)';
			echo '<tr><td>' . esc_html( self::CHANNELS[ $name ] ?? $name ) . '</td><td>' . (int) $r['sessions'] . '</td><td>' . esc_html( $r['engaged'] ) . ' %</td><td>' . esc_html( self::dur( $r['duration'] ) ) . '</td><td>' . (int) $r['events'] . '</td><td>' . esc_html( MYIAS_Admin::money( $r['revenue'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></section>';
	}
}
