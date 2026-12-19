<?php
/**
 * MyIASocial dans l'intelligence commune MAM-COM (includes/mamcom-brain/).
 *
 * Ce que MyIASocial apporte aux autres extensions :
 * - chiffres : clics vers le site, ventes venues des réseaux (commandes, pour éviter les doublons), publications ;
 * - signaux : questions posées en commentaire sur les réseaux (Pro, messagerie) ;
 * Ce qu'il sait faire pour les autres : préparer une publication (brouillon, jamais publiée sans vous)
 * à partir d'une demande de clients, d'un frein à l'achat ou d'une question repérée par une autre extension.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Brain {

	const SLUG = 'myiasocial';

	public static function init() {
		add_filter( 'mamcom_brain_providers', array( __CLASS__, 'provide' ) );
		add_filter( 'myias_pages', array( __CLASS__, 'page_def' ) );
		add_action( 'myias_page_ensemble', array( __CLASS__, 'page' ) );
	}

	public static function available() {
		return class_exists( 'MAMCOM_Brain_UI' );
	}

	/** Page « Vue d'ensemble » dans le menu, juste après le Conseiller IA. */
	public static function page_def( $pages ) {
		if ( ! self::available() ) {
			return $pages;
		}
		$out = array();
		foreach ( $pages as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'advisor' === $k ) {
				$out['ensemble'] = array( 'Vue d’ensemble', 'dashicons-share-alt', 'Pilotage', 'Ce que vos outils MAM-COM voient, mis en commun : l’un repère, l’autre agit. Rien ne part sans votre clic (30 derniers jours).' );
			}
		}
		if ( ! isset( $out['ensemble'] ) ) {
			$out['ensemble'] = array( 'Vue d’ensemble', 'dashicons-share-alt', 'Pilotage', 'Ce que vos outils MAM-COM voient, mis en commun : l’un repère, l’autre agit. Rien ne part sans votre clic (30 derniers jours).' );
		}
		return $out;
	}

	public static function page() {
		MAMCOM_Brain_UI::render( self::SLUG, MYIAS_Admin::url( 'ensemble' ), array( 'heading' => false ) );
	}

	public static function provide( $p ) {
		$p[ self::SLUG ] = array(
			'label'   => 'MyIASocial',
			'url'     => MYIAS_Admin::url( 'dashboard' ),
			'overview' => MYIAS_Admin::url( 'ensemble' ),
			'pro'     => MYIAS_Plan::pro(),
			'version'    => MYIAS_VERSION,
			'compliance' => array( __CLASS__, 'compliance' ),
			'licence'    => array( __CLASS__, 'licence' ),
			'fixes'      => array(
				'review' => array(
					'label' => 'Les publications créées automatiquement restent en brouillon jusqu’à votre relecture',
					'run'   => function () {
						$prev = (int) MYIAS_Settings::get( 'auto_publish', 0 );
						MYIAS_Settings::update( array( 'auto_publish' => 0 ) );
						return array( 'ok' => true, 'message' => 'Les publications créées automatiquement restent désormais en brouillon jusqu’à votre validation.', 'data' => array( 'auto_publish' => $prev ) );
					},
					'undo'  => function ( $data ) {
						MYIAS_Settings::update( array( 'auto_publish' => (int) ( $data['auto_publish'] ?? 0 ) ) );
						return array( 'ok' => true, 'message' => 'Réglage de publication automatique rétabli.' );
					},
				),
			),
			'kpis'    => array( __CLASS__, 'kpis' ),
			'signals' => array( __CLASS__, 'signals' ),
			'actions' => array(
				'draft' => array(
					'label' => 'Préparer une publication',
					'kinds' => array( 'demand', 'objection', 'question', 'product_push', 'product_hot', 'eco_win', 'ai_query' ),
					'desc'  => 'L’IA de MyIASocial rédige une publication par réseau connecté, enregistrée en brouillon : vous la relisez et la programmez.',
					'run'   => array( __CLASS__, 'draft' ),
				),
				'geo_track' => array(
					'label' => 'Suivre cette question dans les IA',
					'kinds' => array( 'ai_query' ),
					'desc'  => 'MyIASocial pose cette question chaque semaine à ChatGPT, Gemini ou Claude et vous dit si votre marque est citée, à quel rang, et qui l’est à votre place.',
					'run'   => array( __CLASS__, 'geo_track' ),
				),
			),
		);
		return $p;
	}

	public static function licence() {
		if ( ! class_exists( 'MYIAS_License' ) || ! MYIAS_License::is_valid() ) {
			return null;
		}
		return array( 'key' => MYIAS_License::key(), 'product' => MYIAS_License::PRODUCT, 'server' => MYIAS_License::server() );
	}

	/** Vérifications pour le dossier de conformité MAM-COM. */
	public static function compliance( $fresh = false ) {
		global $wpdb;
		$auto  = (bool) MYIAS_Settings::get( 'auto_publish', 0 ) && ( MYIAS_Settings::get( 'auto_draft_post', 1 ) || MYIAS_Settings::get( 'auto_draft_product', 1 ) );
		$ai    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . MYIAS_DB::t( 'posts' ) . " WHERE ai = 1 AND status = 'published' AND created_at >= %s", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$out   = array();
		$out[] = array(
			'area'     => 'ai_act',
			'id'       => 'review',
			'label'    => 'Publications rédigées avec l’IA relues par une personne',
			'status'   => $auto ? 'warn' : 'ok',
			'evidence' => $ai . ' publication(s) rédigée(s) avec l’IA en 90 jours. ' . ( $auto ? 'Les publications créées automatiquement pour les nouveaux articles et produits partent dans la file sans relecture.' : 'Les publications préparées par l’IA restent en brouillon jusqu’à validation par une personne.' ),
			'fix'      => $auto ? 'Dans Publication et suivi, décochez « Les mettre directement dans la file » : une relecture humaine sous votre responsabilité éditoriale vous sort des cas où l’AI Act exige de signaler un texte généré par IA.' : '',
			'link'     => MYIAS_Admin::url( 'publishing' ),
		);
		$guard = class_exists( 'MYIAE_Claims' );
		$out[] = array(
			'area'     => 'green',
			'id'       => 'guard',
			'label'    => 'Allégations environnementales contrôlées avant publication sur les réseaux',
			'status'   => $guard ? 'ok' : 'warn',
			'evidence' => $guard ? 'MyIAEcolo arrête toute publication qui contient une allégation interdite (« neutre en carbone », « 100 % vert »…).' : 'Aucun contrôle automatique des allégations environnementales dans les publications.',
			'fix'      => $guard ? '' : 'Relisez chaque publication qui parle d’environnement, ou installez MyIAEcolo qui bloque les allégations interdites avant l’envoi.',
			'link'     => $guard ? '' : 'https://mam-com.com/myiaecolo/',
		);
		return $out;
	}

	/** Ventes venues des réseaux sur la période : commande => montant. */
	private static function orders( $days, $offset = 0 ) {
		global $wpdb;
		$to   = time() - $offset * DAY_IN_SECONDS + ( $offset ? 0 : MINUTE_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ref_id, MAX(amount) amount FROM ' . MYIAS_DB::t( 'conversions' ) . " WHERE kind = 'order' AND at >= %s AND at < %s GROUP BY ref_id", gmdate( 'Y-m-d H:i:s', $to - $days * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $to ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ 'wc:' . (int) $r['ref_id'] ] = (float) $r['amount'];
		}
		return $out;
	}

	public static function kpis( $days ) {
		$now  = MYIAS_Metrics::summary( $days );
		$prev = MYIAS_Metrics::summary( $days, $days );
		$t    = $now['totals'];
		$p    = $prev['totals'];
		$out  = array(
			array( 'key' => 'posts', 'label' => 'Publications sur les réseaux', 'value' => (int) $t['posts'], 'prev' => (int) $p['posts'], 'link' => MYIAS_Admin::url( 'posts' ) ),
			array( 'key' => 'clicks', 'label' => 'Clics des réseaux vers le site', 'value' => (int) $t['all_clicks'], 'prev' => (int) $p['all_clicks'], 'link' => MYIAS_Admin::url( 'links' ) ),
		);
		if ( function_exists( 'WC' ) || $t['all_orders'] || $p['all_orders'] ) {
			$out[] = array( 'key' => 'sales', 'label' => 'Ventes venues des réseaux', 'value' => (float) $t['all_revenue'], 'prev' => (float) $p['all_revenue'], 'money' => true, 'orders' => self::orders( $days ), 'prev_orders' => self::orders( $days, $days ), 'link' => MYIAS_Admin::url( 'performance' ) );
		}
		return $out;
	}

	/** Questions posées en commentaire sur les réseaux, encore sans réponse (messagerie, Pro). */
	public static function signals( $days ) {
		global $wpdb;
		$geo = self::geo_absent();
		if ( ! MYIAS_Plan::can( 'inbox' ) || ! class_exists( 'MYIAS_Inbox' ) ) {
			return $geo;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, network, author, text FROM ' . MYIAS_DB::t( 'messages' ) . " WHERE category = 'question' AND known = 0 AND status = 'new' AND at >= %s ORDER BY at DESC LIMIT 30", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$txt = trim( wp_strip_all_tags( (string) $r['text'] ) );
			if ( mb_strlen( $txt ) < 8 ) {
				continue;
			}
			$net   = MYIAS_Networks::get( $r['network'] );
			$out[] = array(
				'kind'   => 'comment_question',
				'key'    => 'msg|' . (int) $r['id'],
				'title'  => '« ' . mb_strimwidth( $txt, 0, 140, '…' ) . ' »',
				'detail' => 'Question en commentaire sur ' . ( $net ? $net->label : $r['network'] ) . ', que l’IA ne sait pas encore répondre',
				'count'  => 1,
				'link'   => MYIAS_Admin::url( 'inbox' ),
				'data'   => array( 'text' => $txt, 'network' => $r['network'] ),
			);
		}
		return array_merge( $out, $geo );
	}

	/** Questions où, au dernier test (moins de 15 jours), aucune IA ne cite la marque : à transmettre aux autres outils. */
	public static function geo_absent() {
		if ( ! class_exists( 'MYIAS_GEO' ) || ! MYIAS_Plan::can( 'geo' ) ) {
			return array();
		}
		$rows = MYIAS_GEO::rows();
		if ( ! $rows || strtotime( (string) ( $rows[0]['created_at'] ?? '' ) . ' UTC' ) < time() - 15 * DAY_IN_SECONDS ) {
			return array();
		}
		$q = array();
		foreach ( $rows as $r ) {
			$k = (string) $r['question'];
			if ( ! isset( $q[ $k ] ) ) {
				$q[ $k ] = array( 'cited' => 0, 'engines' => 0, 'rivals' => array() );
			}
			++$q[ $k ]['engines'];
			$q[ $k ]['cited'] += (int) $r['mentioned'];
			$q[ $k ]['rivals'] = array_merge( $q[ $k ]['rivals'], (array) $r['competitors'], (array) $r['others'] );
		}
		$out = array();
		foreach ( $q as $question => $x ) {
			if ( $x['cited'] || count( $out ) >= 3 ) {
				continue;
			}
			$riv   = array_slice( array_values( array_unique( array_filter( array_map( 'trim', $x['rivals'] ) ) ) ), 0, 5 );
			$out[] = array(
				'kind'   => 'ai_absent',
				'key'    => 'geo|' . md5( $question ),
				'title'  => 'Les IA ne vous citent pas pour « ' . mb_strimwidth( $question, 0, 120, '…' ) . ' »',
				'detail' => 'Testé auprès de ' . (int) $x['engines'] . ' IA' . ( $riv ? ' ; recommandés à votre place : ' . implode( ', ', $riv ) : '' ) . '. Une page claire qui répond à cette question est la première chose que les IA vont chercher.',
				'count'  => (int) $x['engines'],
				'link'   => MYIAS_Admin::url( 'geo' ),
				'data'   => array( 'query' => $question, 'rivals' => $riv ),
			);
		}
		return $out;
	}

	/** Ajoute une question citée par Bing/Copilot au test hebdomadaire de Visibilité IA. */
	public static function geo_track( array $s ) {
		if ( ! class_exists( 'MYIAS_GEO' ) || ! MYIAS_Plan::can( 'geo' ) ) {
			return array( 'ok' => false, 'message' => 'Le suivi de la visibilité dans les IA fait partie de MyIASocial Pro.', 'link' => MYIAS_Admin::url( 'geo' ) );
		}
		$q    = trim( sanitize_text_field( (string) ( $s['data']['query'] ?? '' ) ) );
		$have = MYIAS_GEO::questions();
		if ( '' === $q ) {
			return array( 'ok' => false, 'message' => 'Question vide.' );
		}
		foreach ( $have as $h ) {
			if ( mb_strtolower( $h ) === mb_strtolower( $q ) ) {
				return array( 'ok' => true, 'message' => 'Cette question est déjà suivie chaque semaine.', 'link' => MYIAS_Admin::url( 'geo' ) );
			}
		}
		if ( count( $have ) >= MYIAS_GEO::QUESTIONS ) {
			return array( 'ok' => false, 'message' => 'Déjà ' . MYIAS_GEO::QUESTIONS . ' questions suivies : retirez-en une dans Visibilité IA pour ajouter « ' . $q . ' ».', 'link' => MYIAS_Admin::url( 'geo' ) );
		}
		$have[] = mb_substr( $q, 0, 200 );
		MYIAS_Settings::update( array( 'geo_questions' => implode( "\n", $have ) ) );
		return array( 'ok' => true, 'message' => '« ' . $q . ' » sera posée chaque semaine à vos IA : vous verrez si votre marque est citée et qui l’est à votre place.', 'link' => MYIAS_Admin::url( 'geo' ) );
	}

	/** Sujet de la publication selon le signal reçu d'une autre extension. */
	private static function idea( array $s ) {
		$d    = $s['data'];
		$text = isset( $d['text'] ) ? (string) $d['text'] : $s['title'];
		switch ( $s['kind'] ) {
			case 'demand':
				return 'Plusieurs clients nous ont demandé « ' . $text . ' » (' . (int) $s['count'] . ' demandes). Écrire une publication qui répond à cette attente avec ce que nous proposons réellement : si nous l’avons ou une alternative proche, la mettre en avant ; sinon, inviter à nous écrire pour être prévenu. Ne rien promettre qui ne figure pas dans les informations de la marque.';
			case 'objection':
				return 'Nos clients hésitent à cause de : ' . $text . ( ! empty( $d['examples'] ) ? ' (ils disent par exemple « ' . implode( ' », « ', array_slice( (array) $d['examples'], 0, 2 ) ) . ' »)' : '' ) . '. Écrire une publication rassurante et concrète qui lève ce frein, uniquement avec des faits vrais de la marque.' . ( ! empty( $d['advice'] ) ? ' Piste : ' . $d['advice'] : '' );
			case 'question':
				return 'Question fréquente de nos clients : « ' . $text . ' ». Écrire une publication utile qui y répond, uniquement avec des faits vrais de la marque ; s’il manque une information, inviter à nous contacter.';
			case 'eco_win':
				return 'Résultat mesuré à partager : « ' . $text . ' »' . ( ! empty( $d['source'] ) ? ' (' . $d['source'] . ')' : '' ) . '. Écrire une publication sobre qui présente ce chiffre tel quel, avec sa méthode et sa date, et ce que nous avons fait pour y arriver. Interdit : « vert », « écologique », « neutre en carbone », « zéro émission », « respectueux de la planète » ou toute promesse générale ; ne pas arrondir ni extrapoler le chiffre.';
			case 'ai_query':
				$q = isset( $d['query'] ) ? (string) $d['query'] : $text;
				return 'Les assistants IA (Copilot, Bing) citent déjà notre site quand on leur demande « ' . $q . ' ». Écrire une publication utile et précise sur ce sujet, qui renvoie vers notre page : chiffres exacts, conseils concrets, uniquement des faits vrais de la marque. Pas de superlatifs invérifiables.';
			default:
				return $text;
		}
	}

	/** Brouillon de publication pour chaque réseau connecté. */
	public static function draft( array $s ) {
		if ( ! MYIAS_Accounts::count() ) {
			return array( 'ok' => false, 'message' => 'Connectez d’abord un réseau dans MyIASocial (Réseaux).', 'link' => MYIAS_Admin::url( 'networks' ) );
		}
		if ( ! MYIAS_AI::chain( true ) ) {
			return array( 'ok' => false, 'message' => 'Ajoutez d’abord une clé d’IA dans MyIASocial (Intelligence artificielle).', 'link' => MYIAS_Admin::url( 'settings' ) );
		}
		$accounts = array_map( 'intval', wp_list_pluck( MYIAS_Accounts::all(), 'id' ) );
		$nets     = array();
		foreach ( $accounts as $a ) {
			$row = MYIAS_DB::row( 'accounts', $a );
			if ( $row ) {
				$nets[] = $row['network'];
			}
		}
		$goal = 'objection' === $s['kind'] || 'demand' === $s['kind'] ? 'sales' : ( 'eco_win' === $s['kind'] ? 'visibility' : 'engagement' );
		$gen  = MYIAS_Studio::generate( array( 'source_type' => 'idea', 'idea' => self::idea( $s ), 'networks' => array_values( array_unique( $nets ) ), 'goal' => $goal ) );
		if ( is_wp_error( $gen ) ) {
			return array( 'ok' => false, 'message' => 'Rédaction impossible : ' . $gen->get_error_message() );
		}
		$texts = array();
		foreach ( (array) $gen['variants'] as $net => $v ) {
			if ( ! empty( $v['text'] ) ) {
				$texts[ $net ] = $v['text'];
			}
		}
		if ( ! $texts ) {
			return array( 'ok' => false, 'message' => 'L’IA n’a rien proposé : réessayez.' );
		}
		$ids = MYIAS_Posts::create(
			array(
				'accounts'    => $accounts,
				'texts'       => $texts,
				'link'        => home_url( '/' ),
				'title'       => mb_strimwidth( $s['title'], 0, 120, '…' ),
				'source_type' => 'idea',
				'goal'        => $goal,
				'when'        => 'draft',
				'ai'          => 1,
			)
		);
		if ( is_wp_error( $ids ) ) {
			return array( 'ok' => false, 'message' => $ids->get_error_message() );
		}
		$n = is_array( $ids ) ? count( $ids ) : 1;
		return array( 'ok' => true, 'message' => $n . ' brouillon' . ( $n > 1 ? 's' : '' ) . ' de publication préparé' . ( $n > 1 ? 's' : '' ) . ' dans MyIASocial : relisez-' . ( $n > 1 ? 'les' : 'le' ) . ' et programmez-' . ( $n > 1 ? 'les' : 'le' ) . '.', 'link' => MYIAS_Admin::url( 'posts', array( 'status' => 'draft' ) ) );
	}
}
