<?php
/**
 * Intelligence commune MAM-COM : visibilité dans les IA (cœur 1.4.1).
 *
 * Réunit, page par page :
 * - Google : impressions et clics dans les AI Overviews et AI Mode (export du rapport
 *   « IA générative » de Search Console : fichier .zip, .csv ou .xlsx) ;
 * - Bing : citations dans Copilot et les résumés IA de Bing (export du rapport
 *   « AI Performance » de Bing Webmaster Tools : .csv ou .xlsx), avec les requêtes d'ancrage ;
 * - les visites et ventes venues des assistants IA (ChatGPT, Gemini, Perplexity…) mesurées
 *   par les extensions (clé de fournisseur « ai_pages »).
 *
 * Tout reste sur le site. Rien n'est envoyé à MAM-COM.
 *
 * Clé de fournisseur facultative :
 *   'ai_pages' => function ( $days ) { return array( '/chemin/' => array( 'visits' => 3, 'orders' => 1, 'revenue' => 49.9 ) ); }
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MAMCOM_Visibility {

	const OPT = 'mamcom_visibility';

	public static function boot() {
		add_action( 'admin_post_mamcom_visibility_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_mamcom_visibility_clear', array( __CLASS__, 'handle_clear' ) );
		add_filter( 'mamcom_brain_providers', array( __CLASS__, 'provider' ), 99 );
	}

	public static function data() {
		$d = get_option( self::OPT, array() );
		return ( is_array( $d ) ? $d : array() ) + array( 'google' => array(), 'bing' => array() );
	}

	/** Chemin d'une adresse du site (« /boutique/produit/ »), ou '' si l'adresse est d'un autre site. */
	public static function path( $url ) {
		$url  = trim( (string) $url );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( $host && preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $own ) ) {
			return '';
		}
		$p = (string) wp_parse_url( $url, PHP_URL_PATH );
		$p = '' === $p ? '/' : $p;
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return $p ? $p : $home;
	}

	/* ------------------------------------------------------------------ */
	/* Lecture des fichiers exportés                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Tableaux contenus dans un fichier : .csv, .xlsx (première feuille) ou .zip (tous les .csv).
	 *
	 * @return array liste de [ nom, lignes[][] ]
	 */
	public static function tables( $path, $name ) {
		$ext = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
		if ( 'csv' === $ext || 'txt' === $ext ) {
			return array( array( $name, self::csv( (string) file_get_contents( $path ) ) ) ); // phpcs:ignore
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array();
		}
		$z = new ZipArchive();
		if ( true !== $z->open( $path ) ) {
			return array();
		}
		$out = array();
		if ( 'xlsx' === $ext ) {
			$rows = self::xlsx( $z );
			if ( $rows ) {
				$out[] = array( $name, $rows );
			}
		} else {
			for ( $i = 0; $i < $z->numFiles && $i < 30; $i++ ) {
				$n = (string) $z->getNameIndex( $i );
				if ( preg_match( '/\.csv$/i', $n ) ) {
					$out[] = array( basename( $n ), self::csv( (string) $z->getFromIndex( $i ) ) );
				}
			}
		}
		$z->close();
		return $out;
	}

	/** CSV (séparateur virgule, point-virgule ou tabulation ; BOM et UTF-16 tolérés). */
	public static function csv( $raw ) {
		if ( "\xFF\xFE" === substr( $raw, 0, 2 ) || "\xFE\xFF" === substr( $raw, 0, 2 ) ) {
			$raw = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $raw, 'UTF-8', 'UTF-16' ) : $raw;
		}
		$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $raw );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$head  = isset( $lines[0] ) ? $lines[0] : '';
		$sep   = ',';
		foreach ( array( "\t", ';' ) as $s ) {
			if ( substr_count( $head, $s ) > substr_count( $head, $sep ) ) {
				$sep = $s;
			}
		}
		$rows = array();
		foreach ( $lines as $l ) {
			if ( '' === trim( $l ) ) {
				continue;
			}
			$rows[] = str_getcsv( $l, $sep, '"', '\\' );
			if ( count( $rows ) > 20000 ) {
				break;
			}
		}
		return $rows;
	}

	/** Première feuille d'un fichier Excel .xlsx (texte et nombres). */
	private static function xlsx( ZipArchive $z ) {
		$shared = array();
		$ss     = $z->getFromName( 'xl/sharedStrings.xml' );
		if ( $ss && preg_match_all( '#<si>(.*?)</si>#s', $ss, $m ) ) {
			foreach ( $m[1] as $si ) {
				preg_match_all( '#<t[^>]*>(.*?)</t>#s', $si, $t );
				$shared[] = html_entity_decode( implode( '', $t[1] ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
			}
		}
		$sheet = $z->getFromName( 'xl/worksheets/sheet1.xml' );
		if ( ! $sheet ) {
			return array();
		}
		$rows = array();
		preg_match_all( '#<row[^>]*>(.*?)</row>#s', $sheet, $rm );
		foreach ( $rm[1] as $r ) {
			$row = array();
			preg_match_all( '#<c r="([A-Z]+)\d+"([^>]*?)(?:/>|>(.*?)</c>)#s', $r, $cm, PREG_SET_ORDER );
			foreach ( $cm as $c ) {
				$col = 0;
				foreach ( str_split( $c[1] ) as $ch ) {
					$col = $col * 26 + ( ord( $ch ) - 64 );
				}
				$v = '';
				if ( isset( $c[3] ) && preg_match( '#<v>(.*?)</v>#s', $c[3], $vm ) ) {
					$v = false !== strpos( $c[2], 't="s"' ) ? ( isset( $shared[ (int) $vm[1] ] ) ? $shared[ (int) $vm[1] ] : '' ) : html_entity_decode( $vm[1], ENT_QUOTES | ENT_XML1, 'UTF-8' );
				} elseif ( isset( $c[3] ) && preg_match( '#<t[^>]*>(.*?)</t>#s', $c[3], $vm ) ) {
					$v = html_entity_decode( $vm[1], ENT_QUOTES | ENT_XML1, 'UTF-8' );
				}
				$row[ $col - 1 ] = $v;
			}
			if ( $row ) {
				$max  = max( array_keys( $row ) );
				$rows[] = array_replace( array_fill( 0, $max + 1, '' ), $row );
			}
		}
		return $rows;
	}

	private static function num( $v ) {
		$v = trim( str_replace( array( "\xC2\xA0", ' ', '%' ), '', (string) $v ) );
		if ( preg_match( '/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v ) ) {
			$v = str_replace( array( '.', ',' ), array( '', '.' ), $v );
		} elseif ( preg_match( '/^\d+,\d+$/', $v ) ) {
			$v = str_replace( ',', '.', $v );
		} else {
			$v = str_replace( ',', '', $v );
		}
		return is_numeric( $v ) ? (float) $v : 0.0;
	}

	private static function date( $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $v, $m ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})#', $v, $m ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[1] > 12 ? $m[2] : $m[2], $m[1] > 12 ? $m[1] : $m[1] ); // jj/mm/aaaa
		}
		if ( is_numeric( $v ) && $v > 40000 && $v < 60000 ) {
			return gmdate( 'Y-m-d', (int) ( ( $v - 25569 ) * 86400 ) ); // Date Excel.
		}
		return '';
	}

	/**
	 * Reconnaît le contenu d'un tableau exporté.
	 *
	 * @return array { kind: pages|dates|queries|'', rows: [ [ key, a, b ] ] }
	 */
	public static function classify( array $rows ) {
		if ( count( $rows ) < 2 ) {
			return array( 'kind' => '', 'rows' => array() );
		}
		$h   = array_map( function ( $x ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $x ), 'UTF-8' ) : strtolower( trim( (string) $x ) );
		}, $rows[0] );
		$col = array( 'url' => -1, 'date' => -1, 'query' => -1, 'clicks' => -1, 'imp' => -1, 'cit' => -1 );
		foreach ( $h as $i => $x ) {
			if ( -1 === $col['clicks'] && preg_match( '/click|clic/u', $x ) ) {
				$col['clicks'] = $i;
			} elseif ( -1 === $col['imp'] && preg_match( '/impression/u', $x ) ) {
				$col['imp'] = $i;
			} elseif ( -1 === $col['cit'] && preg_match( '/citation|cited|cité/u', $x ) && ! preg_match( '/share|part|pages/u', $x ) ) {
				$col['cit'] = $i;
			} elseif ( -1 === $col['date'] && preg_match( '/^(date|jour|day)/u', $x ) ) {
				$col['date'] = $i;
			} elseif ( -1 === $col['query'] && preg_match( '/quer|requ|grounding|ancrage|consulta/u', $x ) ) {
				$col['query'] = $i;
			} elseif ( -1 === $col['url'] && preg_match( '/url|page/u', $x ) ) {
				$col['url'] = $i;
			}
		}
		// Colonne d'adresses reconnue au contenu si l'en-tête est inhabituel.
		if ( -1 === $col['url'] ) {
			foreach ( $rows[1] as $i => $v ) {
				if ( preg_match( '#^https?://#', (string) $v ) ) {
					$col['url'] = $i;
					break;
				}
			}
		}
		$kind = '';
		$key  = -1;
		if ( $col['url'] >= 0 ) {
			$kind = 'pages';
			$key  = $col['url'];
		} elseif ( $col['date'] >= 0 ) {
			$kind = 'dates';
			$key  = $col['date'];
		} elseif ( $col['query'] >= 0 ) {
			$kind = 'queries';
			$key  = $col['query'];
		}
		if ( '' === $kind || ( $col['imp'] < 0 && $col['cit'] < 0 ) ) {
			return array( 'kind' => '', 'rows' => array() );
		}
		$out = array();
		foreach ( array_slice( $rows, 1 ) as $r ) {
			$k = isset( $r[ $key ] ) ? trim( (string) $r[ $key ] ) : '';
			if ( '' === $k ) {
				continue;
			}
			$out[] = array(
				'key'    => $k,
				'clicks' => $col['clicks'] >= 0 && isset( $r[ $col['clicks'] ] ) ? self::num( $r[ $col['clicks'] ] ) : 0,
				'imp'    => $col['imp'] >= 0 && isset( $r[ $col['imp'] ] ) ? self::num( $r[ $col['imp'] ] ) : 0,
				'cit'    => $col['cit'] >= 0 && isset( $r[ $col['cit'] ] ) ? self::num( $r[ $col['cit'] ] ) : 0,
			);
		}
		return array( 'kind' => $kind, 'rows' => $out, 'citations' => $col['cit'] >= 0 );
	}

	/**
	 * Importe les tableaux d'un envoi pour une source (google|bing).
	 *
	 * @return array { ok, message }
	 */
	public static function import( $source, array $tables ) {
		$source = 'bing' === $source ? 'bing' : 'google';
		$d      = self::data();
		$prev   = isset( $d[ $source ]['pages'] ) ? $d[ $source ]['pages'] : array();
		$new    = array( 'imported' => time(), 'pages' => array(), 'daily' => array(), 'queries' => array(), 'prev_pages' => $prev, 'prev_imported' => isset( $d[ $source ]['imported'] ) ? $d[ $source ]['imported'] : 0 );
		$seen   = array();
		foreach ( $tables as $t ) {
			$c = self::classify( $t[1] );
			if ( ! $c['kind'] ) {
				continue;
			}
			$seen[] = $c['kind'];
			foreach ( $c['rows'] as $r ) {
				if ( 'pages' === $c['kind'] ) {
					$p = self::path( $r['key'] );
					if ( '' === $p ) {
						continue;
					}
					$cur = isset( $new['pages'][ $p ] ) ? $new['pages'][ $p ] : array( 'imp' => 0, 'clicks' => 0, 'cit' => 0 );
					foreach ( array( 'imp', 'clicks', 'cit' ) as $m ) {
						$cur[ $m ] += $r[ $m ];
					}
					$new['pages'][ $p ] = $cur;
				} elseif ( 'dates' === $c['kind'] ) {
					$day = self::date( $r['key'] );
					if ( $day ) {
						$new['daily'][ $day ] = array( 'imp' => $r['imp'], 'clicks' => $r['clicks'], 'cit' => $r['cit'] );
					}
				} else {
					$new['queries'][ mb_substr( $r['key'], 0, 160 ) ] = array( 'imp' => $r['imp'], 'clicks' => $r['clicks'], 'cit' => $r['cit'] );
				}
			}
		}
		if ( ! $seen ) {
			return array( 'ok' => false, 'message' => 'Fichier non reconnu : exportez le rapport « IA générative » de Search Console (bouton Exporter → CSV) ou le rapport « AI Performance » de Bing Webmaster Tools (onglet Pages ou Requêtes).' );
		}
		$score = function ( $x ) {
			return $x['cit'] + $x['imp'];
		};
		uasort( $new['pages'], function ( $a, $b ) use ( $score ) {
			return $score( $b ) <=> $score( $a );
		} );
		uasort( $new['queries'], function ( $a, $b ) use ( $score ) {
			return $score( $b ) <=> $score( $a );
		} );
		ksort( $new['daily'] );
		$new['pages']   = array_slice( $new['pages'], 0, 500, true );
		$new['queries'] = array_slice( $new['queries'], 0, 300, true );
		$new['daily']   = array_slice( $new['daily'], -400, null, true );
		// Un nouvel envoi qui n'a que des requêtes ou que des dates garde les pages déjà importées.
		if ( ! $new['pages'] && $prev ) {
			$new['pages']      = $prev;
			$new['prev_pages'] = isset( $d[ $source ]['prev_pages'] ) ? $d[ $source ]['prev_pages'] : array();
		}
		foreach ( array( 'queries', 'daily' ) as $k ) {
			if ( ! $new[ $k ] && ! empty( $d[ $source ][ $k ] ) ) {
				$new[ $k ] = $d[ $source ][ $k ];
			}
		}
		$d[ $source ] = $new;
		update_option( self::OPT, $d, false );
		$label = 'bing' === $source ? 'Bing' : 'Google';
		return array( 'ok' => true, 'message' => sprintf( '%s : %d page(s), %d requête(s), %d jour(s) importés.', $label, count( $new['pages'] ), count( $new['queries'] ), count( $new['daily'] ) ) );
	}

	/**
	 * Données envoyées par une extension (ex. My IA Doctor relié à Search Console) au lieu d'un fichier.
	 * $pages : url => array( clics, affichages ) ; $daily : Y-m-d => array( clics, affichages ) ;
	 * $prev_pages : même forme, période précédente (pour repérer les pages qui ne sont plus citées).
	 */
	public static function feed( $source, array $pages, array $daily, $prev_pages = null, $via = 'api' ) {
		$tp = array( array( 'Page', 'Clics', 'Impressions' ) );
		foreach ( $pages as $u => $v ) {
			$tp[] = array( (string) $u, (int) $v[0], (int) $v[1] );
		}
		$td = array( array( 'Date', 'Clics', 'Impressions' ) );
		foreach ( $daily as $day => $v ) {
			$td[] = array( (string) $day, (int) $v[0], (int) $v[1] );
		}
		$tables = array();
		if ( count( $tp ) > 1 ) {
			$tables[] = array( 'pages', $tp );
		}
		if ( count( $td ) > 1 ) {
			$tables[] = array( 'dates', $td );
		}
		if ( ! $tables ) {
			return array( 'ok' => false, 'message' => 'Aucune donnée IA pour cette période.' );
		}
		$r = self::import( $source, $tables );
		if ( empty( $r['ok'] ) ) {
			return $r;
		}
		$d   = self::data();
		$src = 'bing' === $source ? 'bing' : 'google';
		$d[ $src ]['via'] = sanitize_key( $via );
		if ( null !== $prev_pages ) {
			$prev = array();
			foreach ( (array) $prev_pages as $u => $v ) {
				$pp = self::path( $u );
				if ( '' !== $pp ) {
					$prev[ $pp ] = array( 'imp' => (int) $v[1], 'clicks' => (int) $v[0], 'cit' => 0 );
				}
			}
			$d[ $src ]['prev_pages'] = $prev;
		}
		update_option( self::OPT, $d, false );
		return $r;
	}

	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mamcom_visibility' ) ) {
			wp_die( 'Accès refusé.' );
		}
		$back   = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : admin_url();
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'google';
		$tables = array();
		$files  = isset( $_FILES['files'] ) ? $_FILES['files'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $files['tmp_name'] ) ) {
			foreach ( (array) $files['tmp_name'] as $i => $tmp ) {
				$name = isset( $files['name'][ $i ] ) ? sanitize_file_name( $files['name'][ $i ] ) : '';
				if ( ! $tmp || ! is_uploaded_file( $tmp ) || ! preg_match( '/\.(csv|txt|zip|xlsx)$/i', $name ) || filesize( $tmp ) > 20 * MB_IN_BYTES ) {
					continue;
				}
				$tables = array_merge( $tables, self::tables( $tmp, $name ) );
			}
		}
		$r = $tables ? self::import( $source, $tables ) : array( 'ok' => false, 'message' => 'Aucun fichier lisible (formats acceptés : .zip, .csv, .xlsx, 20 Mo au plus).' );
		set_transient( 'mamcom_brain_notice_' . get_current_user_id(), $r + array( 'link' => '' ), 60 );
		wp_safe_redirect( $back . '#mb-visibility' );
		exit;
	}

	public static function handle_clear() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mamcom_visibility' ) ) {
			wp_die( 'Accès refusé.' );
		}
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$d      = self::data();
		if ( isset( $d[ $source ] ) ) {
			$d[ $source ] = array();
			update_option( self::OPT, $d, false );
		}
		wp_safe_redirect( ( isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : admin_url() ) . '#mb-visibility' );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Analyse                                                             */
	/* ------------------------------------------------------------------ */

	/** Visites et ventes venues des assistants IA, par page (somme des extensions qui les mesurent). */
	public static function assistant_pages( $days = 30 ) {
		$out = array();
		foreach ( MAMCOM_Brain::providers() as $p ) {
			if ( empty( $p['ai_pages'] ) || ! is_callable( $p['ai_pages'] ) ) {
				continue;
			}
			try {
				$rows = (array) call_user_func( $p['ai_pages'], $days );
			} catch ( \Throwable $e ) {
				continue;
			}
			foreach ( $rows as $path => $r ) {
				$path = self::path( $path );
				if ( '' === $path ) {
					continue;
				}
				$cur = isset( $out[ $path ] ) ? $out[ $path ] : array( 'visits' => 0, 'orders' => 0, 'revenue' => 0.0 );
				$cur['visits']  += (int) ( $r['visits'] ?? 0 );
				$cur['orders']  += (int) ( $r['orders'] ?? 0 );
				$cur['revenue'] += (float) ( $r['revenue'] ?? 0 );
				$out[ $path ] = $cur;
			}
		}
		return $out;
	}

	/** Tableau par page : Google (impressions, clics), Bing (citations), assistants (visites, ventes). */
	public static function pages( $days = 30 ) {
		$d   = self::data();
		$as  = self::assistant_pages( $days );
		$out = array();
		foreach ( array( 'google', 'bing' ) as $src ) {
			foreach ( (array) ( $d[ $src ]['pages'] ?? array() ) as $p => $m ) {
				$out[ $p ] = ( $out[ $p ] ?? array() ) + array( 'g_imp' => 0, 'g_clicks' => 0, 'b_cit' => 0 );
				if ( 'google' === $src ) {
					$out[ $p ]['g_imp']    = (float) $m['imp'];
					$out[ $p ]['g_clicks'] = (float) $m['clicks'];
				} else {
					$out[ $p ]['b_cit'] = (float) ( $m['cit'] ? $m['cit'] : $m['imp'] );
				}
			}
		}
		foreach ( $as as $p => $m ) {
			$out[ $p ] = ( $out[ $p ] ?? array( 'g_imp' => 0, 'g_clicks' => 0, 'b_cit' => 0 ) );
		}
		foreach ( $out as $p => &$r ) {
			$r += array( 'g_imp' => 0, 'g_clicks' => 0, 'b_cit' => 0 );
			$a  = $as[ $p ] ?? array( 'visits' => 0, 'orders' => 0, 'revenue' => 0.0 );
			$r += array( 'a_visits' => $a['visits'], 'a_orders' => $a['orders'], 'a_revenue' => $a['revenue'] );
			$r['seen']   = $r['g_imp'] + $r['b_cit'];
			$r['visits'] = $r['g_clicks'] + $r['a_visits'];
		}
		unset( $r );
		uasort( $out, function ( $a, $b ) {
			return array( $b['a_revenue'], $b['seen'], $b['visits'] ) <=> array( $a['a_revenue'], $a['seen'], $a['visits'] );
		} );
		return $out;
	}

	/** Pages qui n'apparaissent plus (citées au précédent import, plus du tout maintenant). */
	public static function lost() {
		$d   = self::data();
		$out = array();
		foreach ( array( 'google', 'bing' ) as $src ) {
			$prev = (array) ( $d[ $src ]['prev_pages'] ?? array() );
			$now  = (array) ( $d[ $src ]['pages'] ?? array() );
			if ( ! $prev || ! $now ) {
				continue;
			}
			foreach ( $prev as $p => $m ) {
				$was = (float) $m['imp'] + (float) $m['cit'];
				if ( $was >= 5 && ! isset( $now[ $p ] ) ) {
					$out[ $p ] = array( 'source' => $src, 'was' => $was );
				}
			}
		}
		return $out;
	}

	/** Totaux par source, pour les chiffres de la Vue d'ensemble. */
	public static function totals( $days = 30 ) {
		$d   = self::data();
		$out = array();
		foreach ( array( 'google', 'bing' ) as $src ) {
			$daily = (array) ( $d[ $src ]['daily'] ?? array() );
			$pages = (array) ( $d[ $src ]['pages'] ?? array() );
			if ( ! $daily && ! $pages ) {
				continue;
			}
			$sum = array( 'imp' => 0, 'clicks' => 0, 'cit' => 0, 'prev' => null );
			if ( $daily ) {
				$last = max( array_keys( $daily ) );
				$from = gmdate( 'Y-m-d', strtotime( $last ) - ( $days - 1 ) * DAY_IN_SECONDS );
				$pfrom = gmdate( 'Y-m-d', strtotime( $from ) - $days * DAY_IN_SECONDS );
				$prev = array( 'imp' => 0, 'cit' => 0 );
				$has_prev = false;
				foreach ( $daily as $day => $m ) {
					if ( $day >= $from ) {
						$sum['imp']    += $m['imp'];
						$sum['clicks'] += $m['clicks'];
						$sum['cit']    += $m['cit'];
					} elseif ( $day >= $pfrom ) {
						$prev['imp'] += $m['imp'];
						$prev['cit'] += $m['cit'];
						$has_prev     = true;
					}
				}
				$sum['prev']  = $has_prev ? ( 'bing' === $src ? $prev['cit'] + $prev['imp'] : $prev['imp'] ) : null;
				$sum['until'] = $last;
			} else {
				foreach ( $pages as $m ) {
					$sum['imp']    += $m['imp'];
					$sum['clicks'] += $m['clicks'];
					$sum['cit']    += $m['cit'];
				}
			}
			$sum['imported'] = (int) ( $d[ $src ]['imported'] ?? 0 );
			$out[ $src ]     = $sum;
		}
		return $out;
	}

	/** Le cœur se déclare lui-même comme fournisseur : chiffres et signaux de visibilité. */
	public static function provider( $p ) {
		$p['mamcom-visibility'] = array(
			'label'    => 'Visibilité IA',
			'url'      => '',
			'internal' => true,
			'kpis'    => function ( $days ) {
				$out = array();
				foreach ( self::totals( $days ) as $src => $t ) {
					if ( 'google' === $src ) {
						$out[] = array( 'key' => 'ai_google_imp', 'label' => 'Affichages dans les réponses IA de Google', 'value' => (int) $t['imp'], 'prev' => $t['prev'] );
						if ( $t['clicks'] ) {
							$out[] = array( 'key' => 'ai_google_clicks', 'label' => 'Clics depuis les réponses IA de Google', 'value' => (int) $t['clicks'] );
						}
					} else {
						$out[] = array( 'key' => 'ai_bing_cit', 'label' => 'Citations par Copilot et Bing', 'value' => (int) ( $t['cit'] ? $t['cit'] : $t['imp'] ), 'prev' => $t['prev'] );
					}
				}
				return $out;
			},
			'signals' => function ( $days ) {
				$out = array();
				foreach ( self::lost() as $path => $l ) {
					$auto  = ! empty( self::data()[ $l['source'] ]['via'] );
					$out[] = array( 'kind' => 'ai_lost', 'title' => 'Plus citée par ' . ( 'bing' === $l['source'] ? 'Copilot et Bing' : 'les IA de Google' ) . ' : ' . $path, 'detail' => 'Elle apparaissait ' . (int) $l['was'] . ' fois ' . ( $auto ? 'sur les 28 jours précédents' : 'au précédent import' ) . '. Page cassée, redirigée, modifiée ou bloquée aux robots ?', 'count' => 1, 'link' => home_url( $path ), 'data' => array( 'path' => $path, 'source' => $l['source'] ) );
				}
				$n = 0;
				foreach ( self::pages( $days ) as $path => $r ) {
					if ( $r['seen'] >= 50 && $r['visits'] < max( 1, $r['seen'] / 200 ) && $n < 5 ) {
						++$n;
						$out[] = array( 'kind' => 'ai_seen_no_click', 'title' => 'Vue ' . (int) $r['seen'] . ' fois dans les réponses IA, presque jamais visitée : ' . $path, 'detail' => 'La réponse de l’IA suffit au visiteur. Donnez une raison de cliquer : prix, stock, comparatif, outil, avis, photos.', 'count' => (int) $r['seen'], 'link' => home_url( $path ), 'data' => array( 'path' => $path ) );
					}
				}
				$acc = self::access();
				if ( $acc ) {
					$out[] = array( 'kind' => 'ai_unreadable', 'title' => 'Des IA ne peuvent pas lire le site', 'detail' => implode( ' ', wp_list_pluck( $acc, 'text' ) ), 'count' => count( $acc ), 'link' => home_url( '/robots.txt' ), 'data' => array( 'problems' => wp_list_pluck( $acc, 'id' ), 'bots' => array_values( array_filter( wp_list_pluck( $acc, 'bot' ) ) ) ) );
				}
				$d = self::data();
				$q = 0;
				foreach ( (array) ( $d['bing']['queries'] ?? array() ) as $query => $m ) {
					if ( $q >= 5 ) {
						break;
					}
					++$q;
					$out[] = array( 'kind' => 'ai_query', 'title' => 'Les IA vous citent pour « ' . $query . ' »', 'detail' => 'Requête d’ancrage relevée par Bing (' . (int) ( $m['cit'] ? $m['cit'] : $m['imp'] ) . ' citations). Un contenu plus complet sur ce sujet renforce la place du site.', 'count' => (int) ( $m['cit'] ? $m['cit'] : $m['imp'] ), 'data' => array( 'query' => $query ) );
				}
				return $out;
			},
		);
		return $p;
	}

	/** Robots qui lisent le site pour répondre (bloquer l'un d'eux retire le site de ses réponses). */
	const READERS = array(
		'Googlebot'        => 'Google (AI Overviews, AI Mode)',
		'Bingbot'          => 'Bing et Copilot',
		'OAI-SearchBot'    => 'ChatGPT',
		'PerplexityBot'    => 'Perplexity',
		'Claude-SearchBot' => 'Claude',
	);

	/**
	 * Le site est-il fermé aux robots qui alimentent les réponses des IA ? (gardé 12 h)
	 * @return array liste de { id, text, bot? } ; vide si tout va bien ou si la vérification est impossible.
	 */
	public static function access() {
		$c = get_transient( 'mamcom_ai_access' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$out = array();
		if ( ! get_option( 'blog_public' ) ) {
			$out[] = array( 'id' => 'private', 'text' => 'WordPress demande à tous les robots de ne pas indexer le site (Réglages → Lecture).' );
		} else {
			$r = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 6, 'redirection' => 2, 'sslverify' => false ) );
			if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
				$groups = self::robots_groups( (string) wp_remote_retrieve_body( $r ) );
				foreach ( self::READERS as $bot => $label ) {
					if ( self::robots_blocks( $groups, $bot ) ) {
						$out[] = array( 'id' => 'robots', 'bot' => $bot, 'text' => 'robots.txt interdit le site à ' . $bot . ' (' . $label . ').' );
					}
				}
			}
		}
		set_transient( 'mamcom_ai_access', $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/** Groupes d'un robots.txt : [ { ua[], allow[], disallow[] } ]. */
	public static function robots_groups( $txt ) {
		$groups = array();
		$cur    = null;
		$last   = '';
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $txt ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^([a-z-]+)\s*:\s*(.*)$/i', $line, $m ) ) {
				continue;
			}
			$k = strtolower( $m[1] );
			$v = trim( $m[2] );
			if ( 'user-agent' === $k ) {
				if ( 'user-agent' !== $last || null === $cur ) {
					$groups[] = array( 'ua' => array(), 'allow' => array(), 'disallow' => array() );
					$cur      = count( $groups ) - 1;
				}
				$groups[ $cur ]['ua'][] = strtolower( $v );
			} elseif ( null !== $cur && ( 'allow' === $k || 'disallow' === $k ) ) {
				$groups[ $cur ][ $k ][] = $v;
			}
			$last = $k;
		}
		return $groups;
	}

	/** Ce robot est-il interdit sur tout le site ? (le groupe à son nom l'emporte sur « * »). */
	public static function robots_blocks( array $groups, $bot ) {
		$bot   = strtolower( $bot );
		$match = null;
		$star  = null;
		foreach ( $groups as $g ) {
			if ( in_array( $bot, $g['ua'], true ) ) {
				$match = $g;
			} elseif ( in_array( '*', $g['ua'], true ) ) {
				$star = $g;
			}
		}
		$g = $match ? $match : $star;
		return $g && in_array( '/', $g['disallow'], true ) && ! in_array( '/', $g['allow'], true );
	}

	/* ------------------------------------------------------------------ */
	/* Écran                                                               */
	/* ------------------------------------------------------------------ */

	public static function card( $back ) {
		$d     = self::data();
		$pages = self::pages( 30 );
		$tot   = self::totals( 30 );
		echo '<div class="mb-card" id="mb-visibility"><h3>Visibilité dans les IA</h3>';
		echo '<p class="mb-muted" style="margin-top:0">Où les IA vous citent, et ce que ça rapporte : Google (AI Overviews, AI Mode), Bing (Copilot) et les visites envoyées par ChatGPT, Gemini, Perplexity… Les données restent sur votre site.</p>';
		if ( $tot ) {
			$bits = array();
			foreach ( $tot as $src => $t ) {
				$bits[] = ( 'google' === $src ? 'Google' : 'Bing' ) . ( ! empty( $d[ $src ]['via'] ) ? ' mis à jour automatiquement le ' : ' importé le ' ) . wp_date( 'j M', $t['imported'] ) . ( ! empty( $t['until'] ) ? ' (données jusqu’au ' . mysql2date( 'j M', $t['until'] ) . ')' : '' );
			}
			echo '<p class="mb-muted">' . esc_html( implode( ' · ', $bits ) ) . ' — totaux dans « Les chiffres de vos outils ».</p>';
		}
		if ( $pages ) {
			echo '<table class="widefat striped" style="margin:10px 0"><thead><tr><th>Page</th><th title="AI Overviews et AI Mode">Google IA<br><small>affichages · clics</small></th><th>Bing / Copilot<br><small>citations</small></th><th>Assistants IA<br><small>visites · ventes</small></th></tr></thead><tbody>';
			foreach ( array_slice( $pages, 0, 15, true ) as $p => $r ) {
				echo '<tr><td><a href="' . esc_url( home_url( $p ) ) . '" target="_blank" rel="noopener">' . esc_html( mb_strimwidth( $p, 0, 60, '…' ) ) . '</a></td>';
				echo '<td>' . ( $r['g_imp'] ? esc_html( number_format_i18n( $r['g_imp'] ) . ' · ' . number_format_i18n( $r['g_clicks'] ) ) : '—' ) . '</td>';
				echo '<td>' . ( $r['b_cit'] ? esc_html( number_format_i18n( $r['b_cit'] ) ) : '—' ) . '</td>';
				echo '<td>' . ( $r['a_visits'] || $r['a_orders'] ? esc_html( number_format_i18n( $r['a_visits'] ) . ' · ' . ( $r['a_orders'] ? $r['a_orders'] . ' (' . MAMCOM_Brain_UI::money( $r['a_revenue'] ) . ')' : '0' ) ) : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( count( $pages ) > 15 ) {
				echo '<p class="mb-muted">' . (int) ( count( $pages ) - 15 ) . ' autre(s) page(s).</p>';
			}
		} else {
			echo '<p>Pour voir où les IA vous citent, importez les rapports gratuits de Google et Bing (2 minutes, à refaire une fois par mois) :</p><ol style="margin-left:18px">';
			echo '<li><b>Google</b> : Search Console → Performances → <i>IA générative</i> → Exporter → <i>Télécharger au format CSV</i> (fichier .zip, à envoyer tel quel). Avec My IA Doctor Pro relié à Search Console, c’est automatique.</li>';
			echo '<li><b>Bing</b> : Bing Webmaster Tools → <i>AI Performance</i> → onglet Pages (et Requêtes) → Exporter (.csv ou .xlsx).</li></ol>';
		}
		if ( current_user_can( 'manage_options' ) ) {
			foreach ( array( 'google' => 'Importer l’export Google (Search Console)', 'bing' => 'Importer l’export Bing (AI Performance)' ) as $src => $label ) {
				if ( ! empty( $d[ $src ]['via'] ) && $d[ $src ]['imported'] > time() - 3 * DAY_IN_SECONDS ) {
					echo '<p class="mb-acts" style="margin:6px 0"><b>Google</b> : relié à Search Console, mis à jour chaque jour (dernière mise à jour le ' . esc_html( wp_date( 'j M Y', (int) $d[ $src ]['imported'] ) ) . '). Rien à importer.</p>';
					continue;
				}
				echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mb-acts" style="margin:6px 0">';
				wp_nonce_field( 'mamcom_visibility' );
				echo '<input type="hidden" name="action" value="mamcom_visibility_import"><input type="hidden" name="source" value="' . esc_attr( $src ) . '"><input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
				echo '<label><b>' . esc_html( $label ) . '</b> <input type="file" name="files[]" multiple accept=".zip,.csv,.xlsx,.txt" required></label> <button type="submit" class="button">Importer</button>';
				if ( ! empty( $d[ $src ]['imported'] ) ) {
					echo ' <small class="mb-muted">dernier import : ' . esc_html( wp_date( 'j M Y', (int) $d[ $src ]['imported'] ) ) . '</small>';
				}
				echo '</form>';
			}
		}
		echo '<p class="mb-muted" style="font-size:12px">Les réponses IA de Google arrivent sans indiquer leur origine : leurs clics sont comptés par Search Console, pas par vos assistants. Une citation n’est pas une visite.</p>';
		echo '</div>';
	}
}
