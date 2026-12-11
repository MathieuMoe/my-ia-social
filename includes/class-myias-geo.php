<?php
/**
 * Visibilité IA (Pro) : votre entreprise est-elle citée quand on demande conseil à une IA ?
 *
 * Chaque semaine, MyIASocial pose aux IA que vous avez configurées les questions que vos clients se posent
 * (« meilleur rhum arrangé à La Réunion », « où acheter un cadeau gourmand ») comme le ferait un internaute,
 * puis regarde si votre marque est citée, à quel rang, et qui est recommandé à votre place.
 * Il propose ensuite les publications et les réponses (FAQ) qui manquent pour combler l'écart.
 *
 * Les questions viennent de vos réglages, de vos mots-clés de recherche et, si My IAssistant est installé,
 * des questions réellement posées par vos visiteurs.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_GEO {

	const DB        = '1';
	const QUESTIONS = 8;
	const ENGINES   = 3;

	public static function init() {
		if ( get_option( 'myias_geo_db' ) !== self::DB ) {
			self::install();
		}
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_geo', array( __CLASS__, 'page' ) );
		add_action( 'myias_weekly', array( __CLASS__, 'cron' ) );
		add_action( 'admin_post_myias_geo', array( __CLASS__, 'post' ) );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . MYIAS_DB::t( 'geo' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				run varchar(20) NOT NULL DEFAULT '',
				question varchar(255) NOT NULL DEFAULT '',
				engine varchar(32) NOT NULL DEFAULT '',
				mentioned tinyint(1) NOT NULL DEFAULT 0,
				rank_pos smallint(5) NOT NULL DEFAULT 0,
				sentiment varchar(10) NOT NULL DEFAULT '',
				competitors text NULL,
				others text NULL,
				answer text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY run (run)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'myias_geo_db', self::DB, false );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'stats' === $k ) {
				$out['geo'] = array( 'Visibilité IA', 'dashicons-visibility', 'Analyser', 'Votre entreprise est-elle citée quand on demande conseil à ChatGPT, Gemini ou Claude ?' );
			}
		}
		return $out + array( 'geo' => array( 'Visibilité IA', 'dashicons-visibility', 'Analyser', 'Votre entreprise citée par les IA.' ) );
	}

	/* ------------------------------------------------------------------ Réglages */

	public static function questions() {
		$out = array();
		foreach ( preg_split( '/\n+/', (string) MYIAS_Settings::get( 'geo_questions', '' ) ) as $q ) {
			$q = trim( sanitize_text_field( $q ) );
			if ( '' !== $q ) {
				$out[] = mb_substr( $q, 0, 200 );
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, self::QUESTIONS );
	}

	public static function competitors() {
		return array_slice( array_values( array_filter( array_map( 'trim', preg_split( '/[,;\n]+/', (string) MYIAS_Settings::get( 'geo_competitors', '' ) ) ) ) ), 0, 10 );
	}

	/** Noms sous lesquels on peut reconnaître la marque dans une réponse. */
	public static function names() {
		$n    = array( (string) MYIAS_Settings::get( 'brand_name', '' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( $host ) {
			$n[] = $host;
			$n[] = preg_replace( '/\.[a-z]{2,}$/', '', $host );
		}
		foreach ( preg_split( '/[,;\n]+/', (string) MYIAS_Settings::get( 'geo_aliases', '' ) ) as $a ) {
			$n[] = $a;
		}
		$out = array();
		foreach ( $n as $x ) {
			$x = trim( (string) $x );
			if ( mb_strlen( $x ) >= 3 ) {
				$out[ self::fold( $x ) ] = $x;
			}
		}
		return array_values( $out );
	}

	public static function fold( $s ) {
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', remove_accents( mb_strtolower( (string) $s ) ) ) );
	}

	/** La réponse cite-t-elle la marque ? (comparaison sans accents ni ponctuation) */
	public static function cites( $text, array $names ) {
		$t = ' ' . self::fold( $text ) . ' ';
		foreach ( $names as $n ) {
			$f = self::fold( $n );
			if ( '' !== $f && false !== strpos( $t, ' ' . $f . ' ' ) ) {
				return true;
			}
		}
		return false;
	}

	/** IA à interroger : celles qui sont prêtes, une par fournisseur, trois au plus. */
	public static function engines() {
		$out = array();
		foreach ( array_keys( MYIAS_AI::providers() ) as $id ) {
			if ( MYIAS_AI::ready( $id ) && ! MYIAS_AI::cooling( $id ) ) {
				$out[] = $id;
			}
		}
		$chain = MYIAS_AI::chain( true );
		usort( $out, function ( $a, $b ) use ( $chain ) {
			$ia = array_search( $a, $chain, true );
			$ib = array_search( $b, $chain, true );
			return ( false === $ia ? 99 : $ia ) - ( false === $ib ? 99 : $ib );
		} );
		return array_slice( $out, 0, self::ENGINES );
	}

	public static function label( $engine ) {
		$i = MYIAS_AI::info( $engine );
		return $i ? $i['label'] : $engine;
	}

	/** Questions proposées par l'IA : ce que la clientèle demande vraiment à un assistant. */
	public static function suggest() {
		$facts = 'Mots-clés de recherche : ' . implode( ', ', class_exists( 'MYIAS_SEO' ) ? MYIAS_SEO::keywords() : array() ) . "\n";
		if ( class_exists( 'MYIAS_Analytics' ) && ( $sq = MYIAS_Analytics::search_questions( 10 ) ) ) {
			$facts .= 'Questions tapées sur Google qui mènent au site : ' . implode( ' · ', $sq ) . "\n";
		}
		$vq = MYIAS_Trends::visitor_questions( 60, 15 );
		if ( $vq ) {
			$facts .= 'Questions posées par les visiteurs du site à son assistant : ' . implode( ' · ', wp_list_pluck( $vq, 'q' ) ) . "\n";
		}
		$j = MYIAS_Studio::ask_json(
			'Tu aides une entreprise à savoir si les assistants IA (ChatGPT, Gemini, Claude, Perplexity) la recommandent. ' . MYIAS_Studio::brand()
			. 'Écris ' . self::QUESTIONS . ' questions qu’un client potentiel poserait à un assistant IA AVANT de connaître cette entreprise, pour trouver ce qu’elle vend : besoin, produit, lieu, comparaison, « meilleur… », « où acheter… », « que choisir… ». '
			. 'Ne cite jamais le nom de l’entreprise. Questions courtes, naturelles, dans la langue des publications. Format : {"questions":["…"]}',
			$facts
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		return array_slice( array_values( array_filter( array_map( function ( $q ) {
			return mb_substr( trim( sanitize_text_field( (string) $q ) ), 0, 200 );
		}, (array) ( $j['questions'] ?? array() ) ) ) ), 0, self::QUESTIONS );
	}

	/* ------------------------------------------------------------------ Mesure */

	public static function cron() {
		if ( MYIAS_Plan::can( 'geo' ) && self::questions() && self::engines() ) {
			self::run();
		}
	}

	/** Pose une question à une IA comme le ferait un internaute (sans rien lui dire de la marque). */
	public static function ask( $engine, $question ) {
		$r = MYIAS_AI::call(
			$engine,
			'Tu es un assistant grand public. Une personne te demande conseil. Réponds utilement et concrètement, comme tu le fais d’habitude : '
			. 'recommande des entreprises, marques, boutiques ou sites précis (noms exacts), dans l’ordre de ta préférence, avec une phrase sur chacun. Réponds dans la langue de la question.',
			array( array( 'role' => 'user', 'content' => $question ) )
		);
		return is_wp_error( $r ) ? $r : trim( (string) $r['text'] );
	}

	/** Lecture de la réponse : rang de la marque, concurrents et autres entreprises recommandées. */
	public static function analyze( $answer, array $names, array $rivals ) {
		$j = MYIAS_Studio::ask_json(
			'Tu analyses la réponse d’un assistant IA à un client. Marque suivie : ' . implode( ' / ', $names ) . '. Concurrents connus : ' . ( $rivals ? implode( ', ', $rivals ) : '(aucun)' ) . '. '
			. 'Donne : mentioned (la marque est-elle recommandée ?), rank (rang de la marque dans la liste des recommandations, 0 si absente), sentiment (positif, neutre ou négatif sur la marque), '
			. 'competitors (concurrents connus cités), others (autres entreprises ou sites recommandés, 8 au plus). Format : {"mentioned":true|false,"rank":0,"sentiment":"positif|neutre|négatif","competitors":["…"],"others":["…"]}',
			mb_substr( (string) $answer, 0, 6000 ),
			false
		);
		$cited = self::cites( $answer, $names );
		if ( is_wp_error( $j ) ) {
			return array( 'mentioned' => $cited, 'rank' => 0, 'sentiment' => '', 'competitors' => array_values( array_filter( $rivals, function ( $c ) use ( $answer ) {
				return self::cites( $answer, array( $c ) );
			} ) ), 'others' => array() );
		}
		$clean = function ( $l ) {
			return array_slice( array_values( array_filter( array_map( function ( $x ) {
				return mb_substr( trim( sanitize_text_field( (string) $x ) ), 0, 80 );
			}, (array) $l ) ) ), 0, 8 );
		};
		$sent = in_array( $j['sentiment'] ?? '', array( 'positif', 'neutre', 'négatif' ), true ) ? $j['sentiment'] : '';
		// La recherche du nom dans le texte prime : l'IA d'analyse peut se tromper.
		$mentioned = $cited || ( ! empty( $j['mentioned'] ) && $cited );
		return array( 'mentioned' => $mentioned, 'rank' => $mentioned ? max( 0, min( 50, (int) ( $j['rank'] ?? 0 ) ) ) : 0, 'sentiment' => $mentioned ? $sent : '', 'competitors' => $clean( $j['competitors'] ?? array() ), 'others' => $clean( $j['others'] ?? array() ) );
	}

	/** @return array|WP_Error résumé de la mesure */
	public static function run() {
		$qs  = self::questions();
		$eng = self::engines();
		if ( ! $qs ) {
			return new WP_Error( 'myias', 'Ajoutez d’abord les questions à poser (ou laissez l’IA les proposer).' );
		}
		if ( ! $eng ) {
			return new WP_Error( 'myias', 'Aucune IA prête : ajoutez une clé dans Réglages → IA.' );
		}
		$names = self::names();
		$riv   = self::competitors();
		$run   = gmdate( 'Y-m-d H:i' );
		$ok    = 0;
		$errs  = array();
		foreach ( $qs as $q ) {
			foreach ( $eng as $e ) {
				$a = self::ask( $e, $q );
				if ( is_wp_error( $a ) || '' === $a ) {
					$errs[ $e ] = is_wp_error( $a ) ? $a->get_error_message() : 'réponse vide';
					continue;
				}
				$x = self::analyze( $a, $names, $riv );
				MYIAS_DB::insert(
					'geo',
					array(
						'run'         => $run,
						'question'    => mb_substr( $q, 0, 255 ),
						'engine'      => $e,
						'mentioned'   => $x['mentioned'] ? 1 : 0,
						'rank_pos'    => (int) $x['rank'],
						'sentiment'   => $x['sentiment'],
						'competitors' => wp_json_encode( $x['competitors'] ),
						'others'      => wp_json_encode( $x['others'] ),
						'answer'      => mb_substr( $a, 0, 8000 ),
						'created_at'  => MYIAS_DB::now(),
					)
				);
				$ok++;
			}
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . MYIAS_DB::t( 'geo' ) . ' WHERE created_at < %s', gmdate( 'Y-m-d H:i:s', time() - 200 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		update_option( 'myias_geo_errors', $errs, false );
		if ( ! $ok ) {
			return new WP_Error( 'myias', 'Aucune IA n’a répondu : ' . implode( ' · ', $errs ) );
		}
		self::advise( $run );
		return self::summary( $run );
	}

	/** Résultats d'une mesure (la dernière par défaut). */
	public static function rows( $run = '' ) {
		global $wpdb;
		$t   = MYIAS_DB::t( 'geo' );
		$run = $run ? $run : (string) $wpdb->get_var( "SELECT run FROM $t ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB
		if ( '' === $run ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE run = %s ORDER BY id ASC", $run ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( $rows as &$r ) {
			$r['competitors'] = json_decode( (string) $r['competitors'], true ) ?: array();
			$r['others']      = json_decode( (string) $r['others'], true ) ?: array();
		}
		return $rows;
	}

	public static function runs( $limit = 12 ) {
		global $wpdb;
		$t = MYIAS_DB::t( 'geo' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT run, COUNT(*) n, SUM(mentioned) m FROM $t GROUP BY run ORDER BY run DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function summary( $run = '' ) {
		$rows = self::rows( $run );
		if ( ! $rows ) {
			return array( 'run' => '', 'score' => 0, 'asked' => 0, 'cited' => 0, 'engines' => array(), 'rivals' => array() );
		}
		$eng = array();
		$riv = array();
		foreach ( $rows as $r ) {
			$eng[ $r['engine'] ]['n'] = ( $eng[ $r['engine'] ]['n'] ?? 0 ) + 1;
			$eng[ $r['engine'] ]['m'] = ( $eng[ $r['engine'] ]['m'] ?? 0 ) + (int) $r['mentioned'];
			foreach ( array_merge( $r['competitors'], $r['others'] ) as $c ) {
				$k = self::fold( $c );
				if ( '' === $k || self::cites( $c, self::names() ) ) {
					continue;
				}
				$riv[ $k ] = array( 'name' => $riv[ $k ]['name'] ?? $c, 'n' => ( $riv[ $k ]['n'] ?? 0 ) + 1 );
			}
		}
		uasort( $riv, function ( $a, $b ) {
			return $b['n'] - $a['n'];
		} );
		$cited = (int) array_sum( array_column( $rows, 'mentioned' ) );
		return array( 'run' => $rows[0]['run'], 'score' => (int) round( 100 * $cited / count( $rows ) ), 'asked' => count( $rows ), 'cited' => $cited, 'engines' => $eng, 'rivals' => array_slice( array_values( $riv ), 0, 8 ) );
	}

	/** Conseils : publications et réponses à ajouter pour être cité là où vous ne l'êtes pas. */
	public static function advise( $run = '' ) {
		$miss = array();
		foreach ( self::rows( $run ) as $r ) {
			if ( ! $r['mentioned'] ) {
				$miss[ $r['question'] ] = array_unique( array_merge( $miss[ $r['question'] ] ?? array(), $r['competitors'], $r['others'] ) );
			}
		}
		if ( ! $miss ) {
			update_option( 'myias_geo_advice', array( 'run' => $run, 'actions' => array() ), false );
			return array();
		}
		$lines = array();
		foreach ( array_slice( $miss, 0, 8, true ) as $q => $who ) {
			$lines[] = '- « ' . $q . ' » → recommandés à votre place : ' . ( $who ? implode( ', ', array_slice( $who, 0, 5 ) ) : '(personne en particulier)' );
		}
		$j = MYIAS_Studio::ask_json(
			'Tu es expert en visibilité dans les assistants IA (GEO). ' . MYIAS_Studio::brand()
			. 'Les IA citent ces sources quand l’information est claire, répétée et vérifiable : pages et FAQ du site, avis, publications sur les réseaux, mentions dans la presse et les annuaires. '
			. 'Pour les questions où la marque n’est pas citée, propose 5 actions concrètes : type "post" (publication réseaux qui répond à la question), "faq" (question-réponse à ajouter au site), ou "page" (page ou paragraphe du site à créer ou compléter). '
			. 'Format : {"actions":[{"type":"post|faq|page","question":"question visée","title":"action en une ligne","text":"le contenu proposé (pour une FAQ : la réponse ; pour un post : l’idée en une phrase)"}]}',
			implode( "\n", $lines )
		);
		$acts = array();
		if ( ! is_wp_error( $j ) ) {
			foreach ( array_slice( (array) ( $j['actions'] ?? array() ), 0, 6 ) as $a ) {
				if ( ! is_array( $a ) || empty( $a['title'] ) ) {
					continue;
				}
				$acts[] = array(
					'type'     => in_array( $a['type'] ?? '', array( 'post', 'faq', 'page' ), true ) ? $a['type'] : 'post',
					'question' => mb_substr( sanitize_text_field( (string) ( $a['question'] ?? '' ) ), 0, 200 ),
					'title'    => mb_substr( sanitize_text_field( (string) $a['title'] ), 0, 200 ),
					'text'     => mb_substr( sanitize_textarea_field( (string) ( $a['text'] ?? '' ) ), 0, 1200 ),
				);
			}
		}
		update_option( 'myias_geo_advice', array( 'run' => $run, 'actions' => $acts ), false );
		return $acts;
	}

	/* ------------------------------------------------------------------ Interface */

	public static function post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_geo' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = '';
		if ( ! MYIAS_Plan::can( 'geo' ) ) {
			$do = '';
		}
		if ( 'settings' === $do ) {
			MYIAS_Settings::update(
				array(
					'geo_questions'   => isset( $_POST['geo_questions'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['geo_questions'] ) ), 0, 3000 ) : '',
					'geo_competitors' => isset( $_POST['geo_competitors'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['geo_competitors'] ) ), 0, 600 ) : '',
					'geo_aliases'     => isset( $_POST['geo_aliases'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['geo_aliases'] ) ), 0, 300 ) : '',
				)
			);
			$msg = 'Réglages enregistrés.';
		} elseif ( 'suggest' === $do ) {
			$q = self::suggest();
			if ( is_wp_error( $q ) ) {
				$msg = $q->get_error_message();
			} else {
				$have = self::questions();
				MYIAS_Settings::update( array( 'geo_questions' => implode( "\n", array_slice( array_values( array_unique( array_merge( $have, $q ) ) ), 0, self::QUESTIONS ) ) ) );
				$msg = count( $q ) . ' questions proposées : relisez-les puis lancez la mesure.';
			}
		} elseif ( 'run' === $do ) {
			if ( get_transient( 'myias_geo_busy' ) ) {
				$msg = 'Une mesure a été lancée il y a moins d’une heure.';
			} else {
				set_transient( 'myias_geo_busy', 1, HOUR_IN_SECONDS );
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
				$r   = self::run();
				$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Mesure terminée : cité dans ' . $r['cited'] . ' réponse(s) sur ' . $r['asked'] . '.';
				if ( is_wp_error( $r ) ) {
					delete_transient( 'myias_geo_busy' );
				}
			}
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( 'geo' ) ) );
		exit;
	}

	private static function form( $do, $inner, $class = 'myias-inline' ) {
		return '<form method="post" class="' . $class . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_geo', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_geo"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $inner . '</form>';
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'geo' ) ) {
			echo MYIAS_Plan::lock( 'Visibilité IA' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$sum  = self::summary();
		$rows = self::rows();
		$eng  = self::engines();
		$runs = self::runs();
		$prev = isset( $runs[1] ) && (int) $runs[1]['n'] ? (int) round( 100 * (int) $runs[1]['m'] / (int) $runs[1]['n'] ) : null;
		echo '<div class="myias-card myias-geo-intro"><p><b>Quand un client demande conseil à une IA, est-ce votre nom qui sort ?</b> Chaque semaine, MyIASocial pose vos questions aux IA configurées (' . esc_html( $eng ? implode( ', ', array_map( array( __CLASS__, 'label' ), $eng ) ) : 'aucune pour l’instant' ) . ') comme le ferait un internaute, puis note si vous êtes cité et qui l’est à votre place.</p><p class="myias-muted">Résultat indicatif : les IA interrogées ici répondent avec ce qu’elles ont appris ; ChatGPT ou Perplexity avec recherche sur le web peuvent répondre autrement. La tendance d’une semaine sur l’autre est l’indicateur le plus fiable.</p></div>';
		if ( $sum['asked'] ) {
			echo '<div class="myias-kpis"><div class="myias-kpi"><small>Cité dans</small><b>' . (int) $sum['score'] . ' %</b><span>' . (int) $sum['cited'] . ' réponse(s) sur ' . (int) $sum['asked'] . ( null !== $prev ? ' · ' . ( $sum['score'] >= $prev ? '+' : '' ) . ( $sum['score'] - $prev ) . ' pts' : '' ) . '</span></div>';
			foreach ( $sum['engines'] as $e => $x ) {
				echo '<div class="myias-kpi"><small>' . esc_html( self::label( $e ) ) . '</small><b>' . (int) round( 100 * $x['m'] / max( 1, $x['n'] ) ) . ' %</b><span>' . (int) $x['m'] . ' / ' . (int) $x['n'] . '</span></div>';
			}
			echo '</div>';
			if ( $sum['rivals'] ) {
				echo '<div class="myias-card"><h3>Recommandés à votre place</h3><p class="myias-geo-rivals">';
				foreach ( $sum['rivals'] as $r ) {
					echo '<span class="myias-tag">' . esc_html( $r['name'] ) . ' <b>×' . (int) $r['n'] . '</b></span> ';
				}
				echo '</p></div>';
			}
			$adv = (array) get_option( 'myias_geo_advice', array() );
			if ( ! empty( $adv['actions'] ) ) {
				echo '<div class="myias-card"><h3>Pour être cité</h3><ul class="myias-geo-actions">';
				$types = array( 'post' => 'Publication', 'faq' => 'FAQ du site', 'page' => 'Page du site' );
				foreach ( $adv['actions'] as $a ) {
					echo '<li><span class="myias-tag is-moyen">' . esc_html( $types[ $a['type'] ] ) . '</span> <b>' . esc_html( $a['title'] ) . '</b>' . ( $a['question'] ? ' <small class="myias-muted">— « ' . esc_html( $a['question'] ) . ' »</small>' : '' ) . ( $a['text'] ? '<p>' . nl2br( esc_html( $a['text'] ) ) . '</p>' : '<br>' );
					if ( 'post' === $a['type'] ) {
						echo '<form method="post" class="myias-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_trends', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_trends"><input type="hidden" name="subject" value="' . esc_attr( $a['question'] ? $a['question'] : $a['title'] ) . '"><input type="hidden" name="why" value="' . esc_attr( 'Répondre à cette question pour être cité par les assistants IA : ' . $a['text'] ) . '"><button class="button button-small">Préparer la publication</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
					} elseif ( 'faq' === $a['type'] && class_exists( 'MYIA_Settings' ) ) {
						echo '<small class="myias-muted">Ajoutez-la aussi aux connaissances de My IAssistant pour que l’assistant du site la donne.</small>';
					}
					echo '</li>';
				}
				echo '</ul></div>';
			}
			echo '<div class="myias-card"><h3>Détail de la dernière mesure <small class="myias-muted">' . esc_html( MYIAS_Posts::utc_to_local( $sum['run'] . ':00', 'j F H:i' ) ) . '</small></h3><table class="widefat striped myias-geo-table"><thead><tr><th>Question</th><th>IA</th><th>Vous</th><th>Cités</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( $r['question'] ) . '</td><td>' . esc_html( self::label( $r['engine'] ) ) . '</td><td>' . ( $r['mentioned'] ? '<span class="myias-tag is-fort">cité' . ( $r['rank_pos'] ? ' · n°' . (int) $r['rank_pos'] : '' ) . '</span>' . ( 'négatif' === $r['sentiment'] ? ' <span class="myias-tag is-bad">avis négatif</span>' : '' ) : '<span class="myias-tag is-bad">absent</span>' ) . '</td><td><small>' . esc_html( implode( ', ', array_slice( array_merge( $r['competitors'], $r['others'] ), 0, 5 ) ) ) . '</small><details><summary>Réponse</summary><p>' . nl2br( esc_html( wp_trim_words( $r['answer'], 160 ) ) ) . '</p></details></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
		foreach ( (array) get_option( 'myias_geo_errors', array() ) as $e => $m ) {
			echo '<div class="myias-notice is-warn">' . esc_html( self::label( $e ) . ' : ' . $m ) . '</div>';
		}
		$q     = self::questions();
		$inner = '<h3>Questions à poser</h3><p>' . self::form( 'suggest', '<button class="button"><span class="dashicons dashicons-superhero-alt"></span> Proposer des questions avec l’IA</button>' ) . ' ' . self::form( 'run', '<button class="button button-primary"' . ( $q && $eng ? '' : ' disabled' ) . '>Mesurer maintenant</button>' ) . ' <small class="myias-muted">Mesure automatique chaque semaine · ' . self::QUESTIONS . ' questions × ' . self::ENGINES . ' IA au plus</small></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$set   = '<label class="myias-block">Une question par ligne <small class="myias-muted">(sans le nom de votre entreprise : celles d’un client qui ne vous connaît pas encore)</small><textarea name="geo_questions" rows="6" class="large-text" placeholder="Quel est le meilleur rhum arrangé de La Réunion ?&#10;Où acheter un coffret cadeau gourmand réunionnais en ligne ?">' . esc_textarea( implode( "\n", $q ) ) . '</textarea></label>'
			. '<div class="myias-row2"><label>Concurrents à suivre <small class="myias-muted">(séparés par des virgules)</small><input type="text" name="geo_competitors" value="' . esc_attr( (string) MYIAS_Settings::get( 'geo_competitors', '' ) ) . '"></label>'
			. '<label>Autres noms de votre marque <small class="myias-muted">(sigle, ancien nom…)</small><input type="text" name="geo_aliases" value="' . esc_attr( (string) MYIAS_Settings::get( 'geo_aliases', '' ) ) . '" placeholder="' . esc_attr( implode( ', ', self::names() ) ) . '"></label></div>'
			. '<p><button class="button button-primary">Enregistrer</button></p>';
		echo '<div class="myias-card">' . $inner . self::form( 'settings', $set, 'myias-form' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
