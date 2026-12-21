<?php
/**
 * API interne de l'administration (myiasocial/v1).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_REST {

	const NS = 'myiasocial/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Rédacteurs (éditeurs et administrateurs) ; réglages et comptes : administrateurs. */
	public static function can_write() {
		return current_user_can( apply_filters( 'myias_capability', 'edit_others_posts' ) );
	}

	public static function can_admin() {
		return current_user_can( 'manage_options' );
	}

	public static function routes() {
		$w = array( __CLASS__, 'can_write' );
		$a = array( __CLASS__, 'can_admin' );
		$r = array(
			array( '/generate', 'POST', 'generate', $w ),
			array( '/rewrite', 'POST', 'rewrite', $w ),
			array( '/image', 'POST', 'image', $w ),
			array( '/image/prompt', 'POST', 'image_prompt', $w ),
			array( '/ideas', 'POST', 'ideas', $w ),
			array( '/search', 'GET', 'search', $w ),
			array( '/posts', 'POST', 'create', $w ),
			array( '/posts/(?P<id>\d+)', 'POST', 'update', $w ),
			array( '/posts/(?P<id>\d+)', 'DELETE', 'delete', $w ),
			array( '/posts/(?P<id>\d+)/publish', 'POST', 'publish', $w ),
			array( '/posts/(?P<id>\d+)/duplicate', 'POST', 'duplicate', $w ),
			array( '/posts/(?P<id>\d+)/move', 'POST', 'move', $w ),
			array( '/calendar', 'GET', 'calendar', $w ),
			array( '/advisor', 'POST', 'advisor', $w ),
			array( '/actions/(?P<id>\d+)/(?P<do>start|dismiss|draft)', 'POST', 'action', $w ),
			array( '/brand/analyze', 'POST', 'analyze', $a ),
			array( '/accounts', 'POST', 'connect', $a ),
			array( '/accounts/(?P<id>\d+)', 'DELETE', 'disconnect', $a ),
			array( '/links', 'POST', 'link', $w ),
			array( '/report', 'POST', 'report', $a ),
			array( '/sync', 'POST', 'sync', $w ),
			array( '/tiktok/creator', 'GET', 'tiktok_creator', $w ),
			array( '/seo/optimize', 'POST', 'seo_optimize', $w ),
			array( '/seo/keywords', 'POST', 'seo_keywords', $a ),
		);
		foreach ( $r as $x ) {
			register_rest_route( self::NS, $x[0], array( 'methods' => $x[1], 'callback' => array( __CLASS__, $x[2] ), 'permission_callback' => $x[3] ) );
		}
	}

	/** SEO social : réécriture d'une variante pour la recherche. */
	public static function seo_optimize( WP_REST_Request $q ) {
		$d = (array) $q->get_json_params();
		if ( '' === trim( (string) ( $d['text'] ?? '' ) ) ) {
			return self::out( new WP_Error( 'myias', 'Écrivez d’abord le texte.' ) );
		}
		$r = MYIAS_SEO::optimize( (string) $d['text'], sanitize_key( (string) ( $d['network'] ?? '' ) ), ! empty( $d['video'] ), ! empty( $d['images'] ) );
		return self::out( is_wp_error( $r ) ? $r : array( 'seo' => $r ) );
	}

	/** SEO social : mots-clés proposés par l'IA d'après le site. */
	public static function seo_keywords() {
		$r = MYIAS_SEO::suggest();
		return self::out( is_wp_error( $r ) ? $r : array( 'keywords' => $r ) );
	}

	/** Panneau TikTok du Studio : pseudo, confidentialités permises et interactions du compte. */
	public static function tiktok_creator( WP_REST_Request $q ) {
		$net = MYIAS_Networks::get( 'tiktok' );
		$acc = MYIAS_Accounts::ready( (int) $q['account'] );
		if ( ! $net || ! method_exists( $net, 'creator_info' ) ) {
			return self::out( new WP_Error( 'myias_network', 'TikTok indisponible.' ) );
		}
		if ( is_wp_error( $acc ) ) {
			return self::out( $acc );
		}
		if ( 'tiktok' !== $acc['network'] ) {
			return self::out( new WP_Error( 'myias_network', 'Ce compte n’est pas un compte TikTok.' ) );
		}
		$ci = $net->creator_info( $acc );
		return self::out( is_wp_error( $ci ) ? $ci : array( 'creator' => $ci ) );
	}

	private static function out( $r ) {
		if ( is_wp_error( $r ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'message' => MYIAS_Help::friendly( $r->get_error_message() ) ), 'myias_pro' === $r->get_error_code() || 'myias_limit' === $r->get_error_code() ? 402 : 400 );
		}
		return rest_ensure_response( array( 'ok' => true ) + ( is_array( $r ) ? $r : array( 'result' => $r ) ) );
	}

	public static function generate( WP_REST_Request $q ) {
		return self::out( MYIAS_Studio::generate( (array) $q->get_json_params() ) );
	}

	/** Image créée par l'IA et rangée dans la médiathèque. */
	public static function image( WP_REST_Request $q ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return self::out( new WP_Error( 'myias', 'Votre compte ne peut pas ajouter d’images à la médiathèque.' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return self::out( MYIAS_Imagegen::create( (array) $q->get_json_params() ) );
	}

	/** Description de l'image proposée par l'IA d'après la publication. */
	public static function image_prompt( WP_REST_Request $q ) {
		$d = (array) $q->get_json_params();
		$r = MYIAS_Imagegen::suggest_prompt( (string) ( $d['text'] ?? '' ), (string) ( $d['tip'] ?? '' ) );
		return self::out( is_wp_error( $r ) ? $r : array( 'prompt' => $r ) );
	}

	public static function rewrite( WP_REST_Request $q ) {
		$r = MYIAS_Studio::rewrite( (string) $q['text'], (string) $q['how'], (string) $q['network'] );
		return self::out( is_wp_error( $r ) ? $r : array( 'text' => $r ) );
	}

	public static function ideas( WP_REST_Request $q ) {
		$r = MYIAS_Studio::ideas( 10 );
		if ( ! is_wp_error( $r ) ) {
			update_option( 'myias_ideas', array( 'at' => time(), 'ideas' => $r ), false );
		}
		return self::out( is_wp_error( $r ) ? $r : array( 'ideas' => $r ) );
	}

	/** Contenus du site pour la source d'une publication. */
	public static function search( WP_REST_Request $q ) {
		$types = array( 'post', 'page' );
		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		$args = array( 'post_type' => $types, 'post_status' => 'publish', 'posts_per_page' => 20, 's' => (string) $q['q'] );
		if ( '' === (string) $q['q'] ) {
			unset( $args['s'] );
			$args['orderby'] = 'modified';
		}
		$out = array();
		foreach ( get_posts( $args ) as $p ) {
			$thumb = get_the_post_thumbnail_url( $p, 'thumbnail' );
			$out[] = array( 'id' => $p->ID, 'type' => $p->post_type, 'title' => html_entity_decode( get_the_title( $p ) ), 'thumb' => $thumb ? $thumb : '', 'image' => (int) get_post_thumbnail_id( $p ), 'link' => get_permalink( $p ), 'date' => get_the_date( 'j M Y', $p ) );
		}
		return rest_ensure_response( array( 'ok' => true, 'items' => $out ) );
	}

	public static function create( WP_REST_Request $q ) {
		$d = (array) $q->get_json_params();
		if ( empty( $d['accounts'] ) ) {
			return self::out( new WP_Error( 'myias_accounts', 'Choisissez au moins un compte.' ) );
		}
		$ids = MYIAS_Posts::create( $d );
		$err = array();
		foreach ( $ids as $id ) {
			MYIAS_AIAct::reviewed( $id ); // Écrite ou relue dans le Studio par une personne.
			$p = MYIAS_Posts::get( $id );
			// Publication immédiate qui a échoué (ou reprogrammée pour un nouvel essai).
			if ( $p && $p['error'] && in_array( $p['status'], array( 'failed', 'scheduled' ), true ) ) {
				$n     = MYIAS_Networks::get( $p['network'] );
				$err[] = ( 'scheduled' === $p['status'] ? 'nouvel essai prévu — ' : '' ) . $p['error'];
			}
		}
		return self::out( array( 'ids' => $ids, 'errors' => $err ) );
	}

	public static function update( WP_REST_Request $q ) {
		$r = MYIAS_Posts::update( (int) $q['id'], (array) $q->get_json_params() );
		if ( ! is_wp_error( $r ) ) {
			MYIAS_AIAct::reviewed( (int) $q['id'] );
		}
		return self::out( $r );
	}

	public static function delete( WP_REST_Request $q ) {
		return self::out( MYIAS_Posts::delete( (int) $q['id'] ) ? true : new WP_Error( 'myias_delete', 'Suppression impossible.' ) );
	}

	public static function publish( WP_REST_Request $q ) {
		$p = MYIAS_Posts::get( (int) $q['id'] );
		if ( $p ) {
			MYIAS_AIAct::reviewed( $p['id'] );
		}
		if ( $p && 'draft' === $p['status'] ) {
			MYIAS_DB::update( 'posts', array( 'status' => 'scheduled', 'scheduled_at' => MYIAS_DB::now() ), $p['id'] );
		}
		return self::out( MYIAS_Posts::publish( (int) $q['id'] ) );
	}

	public static function duplicate( WP_REST_Request $q ) {
		$id = MYIAS_Posts::duplicate( (int) $q['id'], 'draft' );
		return self::out( $id ? array( 'id' => $id ) : new WP_Error( 'myias_dup', 'Copie impossible.' ) );
	}

	/** Glisser-déposer dans le calendrier : même heure, autre jour. */
	public static function move( WP_REST_Request $q ) {
		$p    = MYIAS_Posts::get( (int) $q['id'] );
		$date = preg_replace( '/[^0-9-]/', '', (string) $q['date'] );
		if ( ! $p || ! $date ) {
			return self::out( new WP_Error( 'myias_move', 'Déplacement impossible.' ) );
		}
		$time = $p['scheduled_at'] ? MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'H:i' ) : '10:00';
		$when = $date . ' ' . ( $q['time'] ? preg_replace( '/[^0-9:]/', '', (string) $q['time'] ) : $time );
		if ( strtotime( $when ) < current_time( 'timestamp' ) - 60 ) { // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			return self::out( new WP_Error( 'myias_move', 'Cette date est passée.' ) );
		}
		return self::out( MYIAS_Posts::update( $p['id'], array( 'when' => $when ) ) );
	}

	/** Publications d'un mois (calendrier). */
	public static function calendar( WP_REST_Request $q ) {
		$m     = preg_match( '/^\d{4}-\d{2}$/', (string) $q['month'] ) ? (string) $q['month'] : wp_date( 'Y-m' );
		$start = MYIAS_Posts::local_to_utc( $m . '-01 00:00' );
		$end   = MYIAS_Posts::local_to_utc( gmdate( 'Y-m-d', strtotime( $m . '-01 +1 month' ) ) . ' 00:00' );
		$out   = array();
		foreach ( MYIAS_Posts::query( array( 'from' => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) - 7 * DAY_IN_SECONDS ), 'to' => gmdate( 'Y-m-d H:i:s', strtotime( $end . ' UTC' ) + 7 * DAY_IN_SECONDS ), 'limit' => 1000, 'order' => 'asc' ) ) as $p ) {
			$out[] = self::card( $p );
		}
		return rest_ensure_response( array( 'ok' => true, 'month' => $m, 'posts' => $out, 'events' => MYIAS_Advisor::events( 120 ) ) );
	}

	/** Publication pour l'interface. */
	public static function card( array $p ) {
		$when  = $p['published_at'] ? $p['published_at'] : ( $p['scheduled_at'] ? $p['scheduled_at'] : $p['created_at'] );
		$net   = MYIAS_Networks::get( $p['network'] );
		$img   = '';
		$first = $p['media']['images'][0] ?? '';
		if ( $first ) {
			$img = is_numeric( $first ) ? (string) wp_get_attachment_image_url( (int) $first, 'thumbnail' ) : (string) $first;
		}
		return array(
			'id'       => (int) $p['id'],
			'network'  => $p['network'],
			'label'    => $net ? $net->label : $p['network'],
			'color'    => $net ? $net->color : '#64748b',
			'status'   => $p['status'],
			'statusL'  => MYIAS_Posts::status_label( $p['status'] ),
			'date'     => MYIAS_Posts::utc_to_local( $when, 'Y-m-d' ),
			'time'     => MYIAS_Posts::utc_to_local( $when, 'H:i' ),
			'text'     => (string) $p['content'],
			'excerpt'  => wp_trim_words( (string) $p['content'], 14 ),
			'image'    => $img,
			'url'      => (string) $p['remote_url'],
			'error'    => (string) $p['error'],
			'score'    => (int) $p['score'],
			'link'     => (string) $p['link'],
			'group'    => (string) $p['group_key'],
			'campaign' => (int) $p['campaign_id'],
		);
	}

	public static function advisor( WP_REST_Request $q ) {
		return self::out( MYIAS_Advisor::run( (string) $q['focus'] ) );
	}

	/** Action du conseiller : lancée, écartée, ou transformée en brouillon de publication. */
	public static function action( WP_REST_Request $q ) {
		$id = (int) $q['id'];
		$a  = MYIAS_DB::row( 'actions', $id );
		if ( ! $a ) {
			return self::out( new WP_Error( 'myias_action', 'Action introuvable.' ) );
		}
		if ( 'dismiss' === $q['do'] ) {
			MYIAS_Advisor::dismiss( $id );
			return self::out( true );
		}
		MYIAS_Advisor::start( $id );
		if ( 'draft' !== $q['do'] ) {
			return self::out( true );
		}
		$d    = json_decode( (string) $a['detail'], true ) ?: array();
		$camp = MYIAS_DB::insert( 'campaigns', array( 'name' => mb_substr( $a['title'], 0, 190 ), 'goal' => sanitize_key( (string) ( $d['goal'] ?? 'engagement' ) ), 'starts_on' => wp_date( 'Y-m-d' ), 'ends_on' => wp_date( 'Y-m-d', time() + 14 * DAY_IN_SECONDS ), 'status' => 'active', 'notes' => (string) ( $d['how'] ?? '' ), 'action_id' => $id, 'created_at' => MYIAS_DB::now() ) );
		$url  = MYIAS_Admin::url( 'studio', array( 'campaign' => $camp, 'goal' => (string) ( $d['goal'] ?? '' ), 'idea' => rawurlencode( (string) ( ! empty( $d['post'] ) ? $d['post'] : $a['title'] ) ), 'source' => (int) ( $d['source_id'] ?? 0 ), 'net' => $a['network'] ) );
		return self::out( array( 'redirect' => $url, 'campaign' => $camp ) );
	}

	public static function analyze( WP_REST_Request $q ) {
		return self::out( MYIAS_Studio::analyze_site() );
	}

	/** Connexion d'un réseau par identifiants (Bluesky, Mastodon, Telegram, Discord). */
	public static function connect( WP_REST_Request $q ) {
		$n = MYIAS_Networks::get( (string) $q['network'] );
		if ( ! $n || 'fields' !== $n->connect ) {
			return self::out( new WP_Error( 'myias_network', 'Réseau inconnu.' ) );
		}
		$acc = $n->verify( (array) $q['fields'] );
		if ( is_wp_error( $acc ) ) {
			return self::out( $acc );
		}
		$id = MYIAS_Accounts::save( $n->id, $acc );
		return self::out( is_wp_error( $id ) ? $id : array( 'id' => $id, 'name' => $acc['name'] ) );
	}

	public static function disconnect( WP_REST_Request $q ) {
		return self::out( MYIAS_Accounts::remove( (int) $q['id'] ) ? true : new WP_Error( 'myias_account', 'Compte introuvable.' ) );
	}

	public static function link( WP_REST_Request $q ) {
		$l = MYIAS_Links::make( (string) $q['url'], 0, sanitize_key( (string) $q['network'] ), (int) $q['campaign'], sanitize_text_field( (string) $q['label'] ) );
		return self::out( $l ? $l : new WP_Error( 'myias_link', 'Adresse invalide.' ) );
	}

	public static function report( WP_REST_Request $q ) {
		return self::out( MYIAS_Report::send() ? array( 'message' => 'Rapport envoyé.' ) : new WP_Error( 'myias_mail', 'L’e-mail n’a pas pu partir (réglages d’envoi du site).' ) );
	}

	public static function sync( WP_REST_Request $q ) {
		if ( ! MYIAS_Plan::can( 'metrics' ) ) {
			return self::out( new WP_Error( 'myias_pro', 'Le relevé des statistiques des réseaux fait partie de MyIASocial Pro.' ) );
		}
		MYIAS_Metrics::sync();
		MYIAS_Metrics::followers();
		return self::out( true );
	}
}
