<?php
/**
 * Connecteur IA (MCP) : piloter MyIASocial depuis Claude, ChatGPT ou un autre assistant.
 *
 * POST /wp-json/myiasocial/v1/mcp (JSON-RPC 2.0, « Streamable HTTP » sans flux).
 * Accès : jeton « Authorization: Bearer … » créé dans l'administration (seule son empreinte est gardée), ou mot de
 * passe d'application WordPress. Le jeton agit au nom de l'utilisateur qui l'a créé : s'il perd ses droits, le jeton aussi.
 * Trois niveaux : lecture, brouillons, programmation. Jamais de publication immédiate ni de suppression.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_MCP {

	const OPTION   = 'myias_mcp';
	const VERSIONS = array( '2025-06-18', '2025-03-26', '2024-11-05' );
	const LEVELS   = array( 'read' => 1, 'draft' => 2, 'schedule' => 3 );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function config() {
		$c = get_option( self::OPTION, array() );
		return ( is_array( $c ) ? $c : array() ) + array( 'on' => 0, 'hash' => '', 'user' => 0, 'level' => 'draft', 'in_url' => 0, 'used' => 0 );
	}

	public static function url() {
		return rest_url( MYIAS_REST::NS . '/mcp' );
	}

	/** Nouveau jeton (l'ancien ne marche plus) : affiché une seule fois. */
	public static function new_token() {
		$t = 'mys_' . bin2hex( random_bytes( 24 ) );
		update_option( self::OPTION, array( 'hash' => hash( 'sha256', $t ), 'user' => get_current_user_id(), 'used' => 0 ) + self::config(), false );
		return $t;
	}

	public static function routes() {
		foreach ( array( '/mcp', '/mcp/(?P<token>mys_[a-f0-9]{48})' ) as $r ) {
			register_rest_route(
				MYIAS_REST::NS,
				$r,
				array(
					array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'handle' ), 'permission_callback' => array( __CLASS__, 'allow' ) ),
					array(
						'methods'             => 'GET',
						'callback'            => function () {
							return new WP_REST_Response( null, 405 );
						},
						'permission_callback' => array( __CLASS__, 'allow' ),
					),
				)
			);
		}
	}

	public static function allow( WP_REST_Request $q ) {
		$c = self::config();
		if ( ! $c['on'] || ! MYIAS_Plan::pro() ) {
			return new WP_Error( 'myias_mcp_off', 'Connecteur désactivé.', array( 'status' => 403 ) );
		}
		$token = '';
		$auth  = (string) $q->get_header( 'authorization' );
		if ( preg_match( '/^Bearer\s+(\S+)$/i', $auth, $m ) ) {
			$token = $m[1];
		} elseif ( $c['in_url'] && ! empty( $q['token'] ) ) {
			$token = (string) $q['token'];
		}
		if ( '' !== $token ) {
			if ( ! $c['hash'] || ! hash_equals( $c['hash'], hash( 'sha256', $token ) ) ) {
				return new WP_Error( 'myias_mcp_token', 'Jeton refusé.', array( 'status' => 401 ) );
			}
			wp_set_current_user( (int) $c['user'] );
		}
		if ( ! MYIAS_REST::can_write() ) {
			return new WP_Error( 'myias_mcp_auth', 'Connexion requise.', array( 'status' => 401 ) );
		}
		// 60 demandes par minute.
		$k = 'myias_mcp_' . get_current_user_id() . '_' . (int) floor( time() / 60 );
		$n = (int) get_transient( $k );
		if ( $n >= 60 ) {
			return new WP_Error( 'myias_mcp_rate', 'Trop de demandes : réessayez dans une minute.', array( 'status' => 429 ) );
		}
		set_transient( $k, $n + 1, 120 );
		if ( $c['used'] < time() - 300 ) {
			update_option( self::OPTION, array( 'used' => time() ) + $c, false );
		}
		return true;
	}

	public static function handle( WP_REST_Request $q ) {
		$in = json_decode( (string) $q->get_body(), true );
		if ( ! is_array( $in ) || ! $in ) {
			return new WP_REST_Response( self::error( null, -32700, 'JSON invalide.' ), 400 );
		}
		$batch = isset( $in[0] );
		$out   = array();
		foreach ( array_slice( $batch ? $in : array( $in ), 0, 20 ) as $m ) {
			$r = self::message( is_array( $m ) ? $m : array() );
			if ( null !== $r ) {
				$out[] = $r;
			}
		}
		if ( ! $out ) {
			return new WP_REST_Response( null, 202 );
		}
		$res = new WP_REST_Response( $batch ? $out : $out[0], 200 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	private static function error( $id, $code, $msg ) {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => $code, 'message' => $msg ) );
	}

	public static function message( array $m ) {
		$id = isset( $m['id'] ) && is_scalar( $m['id'] ) ? $m['id'] : null;
		if ( empty( $m['method'] ) || ! is_string( $m['method'] ) ) {
			return self::error( $id, -32600, 'Demande invalide.' );
		}
		if ( ! array_key_exists( 'id', $m ) ) {
			return null; // Notification : pas de réponse.
		}
		$p = isset( $m['params'] ) && is_array( $m['params'] ) ? $m['params'] : array();
		switch ( $m['method'] ) {
			case 'initialize':
				$v   = isset( $p['protocolVersion'] ) && in_array( $p['protocolVersion'], self::VERSIONS, true ) ? $p['protocolVersion'] : self::VERSIONS[0];
				$res = array(
					'protocolVersion' => $v,
					'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
					'serverInfo'      => array( 'name' => 'MyIASocial', 'version' => MYIAS_VERSION ),
					'instructions'    => 'Réseaux sociaux du site « ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' » (' . home_url() . '). Rédige en ' . MYIAS_Studio::language() . ", sans inventer de prix, de promotion ni de chiffre.\n" . MYIAS_Studio::brand() . 'Un brouillon n’est jamais publié sans programmation. Avant de programmer, montre le texte et la date à l’utilisateur et attends son accord.',
				);
				break;
			case 'ping':
				$res = new stdClass();
				break;
			case 'tools/list':
				$res = array( 'tools' => array() );
				foreach ( self::tools() as $name => $t ) {
					$res['tools'][] = array(
						'name'        => $name,
						'description' => $t['desc'],
						'inputSchema' => array( 'type' => 'object', 'properties' => $t['props'] ? $t['props'] : new stdClass() ) + ( empty( $t['required'] ) ? array() : array( 'required' => $t['required'] ) ),
						'annotations' => array( 'readOnlyHint' => 'read' === $t['level'], 'destructiveHint' => false ),
					);
				}
				break;
			case 'tools/call':
				$tools = self::tools();
				$name  = isset( $p['name'] ) && is_string( $p['name'] ) ? $p['name'] : '';
				if ( ! isset( $tools[ $name ] ) ) {
					return self::error( $id, -32602, 'Outil inconnu ou non autorisé.' );
				}
				try {
					$r = call_user_func( array( __CLASS__, 'tool_' . $name ), isset( $p['arguments'] ) && is_array( $p['arguments'] ) ? $p['arguments'] : array() );
				} catch ( \Throwable $e ) {
					$r = new WP_Error( 'myias', 'Erreur interne.' );
				}
				$bad = is_wp_error( $r );
				$res = array( 'content' => array( array( 'type' => 'text', 'text' => $bad ? $r->get_error_message() : wp_json_encode( $r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ), 'isError' => $bad );
				break;
			default:
				return self::error( $id, -32601, 'Méthode inconnue.' );
		}
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => $res );
	}

	/** Outils permis par le niveau choisi. */
	public static function tools() {
		$s   = array( 'type' => 'string' );
		$i   = array( 'type' => 'integer' );
		$all = array(
			'list_accounts'   => array( 'level' => 'read', 'desc' => 'Comptes de réseaux sociaux connectés (id, réseau, nom, limite de caractères).', 'props' => array() ),
			'list_posts'      => array( 'level' => 'read', 'desc' => 'Publications, les plus récentes d’abord.', 'props' => array( 'status' => $s + array( 'enum' => array( 'draft', 'scheduled', 'published', 'failed' ) ), 'limit' => $i ) ),
			'get_performance' => array( 'level' => 'read', 'desc' => 'Résultats sur une période : audience, clics, ventes, coût, retour sur investissement, par réseau, et meilleures publications.', 'props' => array( 'days' => $i + array( 'description' => '1 à 365, 30 par défaut' ) ) ),
			'search_site'     => array( 'level' => 'read', 'desc' => 'Cherche un article, une page ou un produit du site à mettre en avant.', 'props' => array( 'query' => $s ), 'required' => array( 'query' ) ),
			'read_content'    => array( 'level' => 'read', 'desc' => 'Lit un article, une page ou un produit (texte, prix, stock, lien) avant de rédiger.', 'props' => array( 'id' => $i ), 'required' => array( 'id' ) ),
			'check_post'      => array( 'level' => 'read', 'desc' => 'Garde-fou : problèmes d’une publication (prix et stock réels, promotion, lien, longueur, loi Évin…). « block » empêchera la publication.', 'props' => array( 'id' => $i ), 'required' => array( 'id' ) ),
			'list_messages'   => array( 'level' => 'read', 'desc' => 'Commentaires et mentions reçus, avec catégorie et réponse proposée (lecture seule : la réponse se valide dans WordPress).', 'props' => array( 'status' => $s + array( 'enum' => array( 'new', 'answered', 'done' ) ), 'limit' => $i ) ),
			'customer_value'  => array( 'level' => 'read', 'desc' => 'Valeur des clients par réseau d’origine sur 12 mois : clients, commandes, chiffre d’affaires, valeur par client, taux de retour.', 'props' => array() ),
			'boost_advice'    => array( 'level' => 'read', 'desc' => 'Publications récentes qui méritent un boost payant, avec la raison et le budget conseillé (rien n’est dépensé).', 'props' => array() ),
			'upcoming_events' => array( 'level' => 'read', 'desc' => 'Temps forts commerciaux à venir.', 'props' => array( 'days' => $i ) ),
			'create_draft'    => array( 'level' => 'draft', 'desc' => 'Crée un brouillon par compte (rien n’est publié). texts : un texte par réseau, ex. {"facebook":"…","linkedin":"…"}. accounts : ids précis (sinon tous les comptes de ces réseaux). source_id : contenu du site, pour son image et son lien.', 'props' => array( 'texts' => array( 'type' => 'object', 'additionalProperties' => $s ), 'accounts' => array( 'type' => 'array', 'items' => $i ), 'link' => $s, 'title' => $s, 'source_id' => $i ), 'required' => array( 'texts' ) ),
			'update_draft'    => array( 'level' => 'draft', 'desc' => 'Modifie le texte d’un brouillon.', 'props' => array( 'id' => $i, 'text' => $s ), 'required' => array( 'id', 'text' ) ),
			'translate_post'  => array( 'level' => 'draft', 'desc' => 'Traduit une publication en brouillons pour les comptes du même réseau dans la langue demandée (code : en, es…), avec le lien vers la page traduite si elle existe.', 'props' => array( 'id' => $i, 'lang' => $s ), 'required' => array( 'id', 'lang' ) ),
			'schedule_post'   => array( 'level' => 'schedule', 'desc' => 'Programme un brouillon. date : « AAAA-MM-JJ HH:MM » (heure du site, au moins 10 minutes plus tard) ou « best » pour le meilleur créneau libre. Demande toujours l’accord de l’utilisateur avant.', 'props' => array( 'id' => $i, 'date' => $s ), 'required' => array( 'id', 'date' ) ),
			'unschedule_post' => array( 'level' => 'schedule', 'desc' => 'Remet une publication programmée en brouillon.', 'props' => array( 'id' => $i ), 'required' => array( 'id' ) ),
		);
		$max = self::LEVELS[ self::config()['level'] ] ?? 1;
		return array_filter( $all, function ( $t ) use ( $max ) {
			return MYIAS_MCP::LEVELS[ $t['level'] ] <= $max;
		} );
	}

	private static function post_out( array $p ) {
		return array( 'id' => (int) $p['id'], 'network' => $p['network'], 'status' => $p['status'], 'text' => (string) $p['content'], 'date' => MYIAS_Posts::utc_to_local( $p['published_at'] ? $p['published_at'] : $p['scheduled_at'] ), 'url' => (string) $p['remote_url'], 'score' => (int) $p['score'] >= 0 ? (int) $p['score'] : null, 'error' => (string) $p['error'] );
	}

	private static function tool_list_accounts( array $a ) {
		$out = array();
		foreach ( MYIAS_Accounts::all() as $x ) {
			$n     = MYIAS_Networks::get( $x['network'] );
			$out[] = array( 'id' => (int) $x['id'], 'network' => $x['network'], 'name' => $x['name'], 'status' => $x['status'], 'max_characters' => $n ? (int) $n->limit : null );
		}
		return array( 'accounts' => $out, 'level' => self::config()['level'], 'site_time' => wp_date( 'Y-m-d H:i' ) );
	}

	private static function tool_list_posts( array $a ) {
		$f = array( 'limit' => max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) ) );
		if ( isset( $a['status'] ) && in_array( $a['status'], MYIAS_Posts::STATUSES, true ) ) {
			$f['status'] = $a['status'];
		}
		return array( 'posts' => array_map( array( __CLASS__, 'post_out' ), MYIAS_Posts::query( $f ) ) );
	}

	private static function tool_get_performance( array $a ) {
		$s   = MYIAS_Metrics::summary( max( 1, min( 365, (int) ( $a['days'] ?? 30 ) ) ) );
		$top = array();
		foreach ( $s['top'] as $x ) {
			$top[] = self::post_out( $x['post'] ) + array( 'kpi' => $x['kpi'] );
		}
		return array( 'totals' => $s['totals'], 'networks' => $s['networks'], 'top' => $top );
	}

	private static function tool_search_site( array $a ) {
		$types = array( 'post', 'page' );
		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		$out = array();
		foreach ( get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 15, 's' => sanitize_text_field( (string) ( is_scalar( $a['query'] ?? '' ) ? $a['query'] : '' ) ) ) ) as $p ) {
			$out[] = array( 'id' => $p->ID, 'type' => $p->post_type, 'title' => html_entity_decode( get_the_title( $p ) ), 'link' => get_permalink( $p ) );
		}
		return array( 'items' => $out );
	}

	/** Contenu public seulement (ni brouillon, ni privé, ni protégé par mot de passe). */
	private static function public_post( $id ) {
		$p = $id ? get_post( (int) $id ) : null;
		return $p && 'publish' === $p->post_status && '' === (string) $p->post_password && in_array( $p->post_type, array( 'post', 'page', 'product' ), true ) ? $p : null;
	}

	private static function tool_read_content( array $a ) {
		$p = self::public_post( (int) ( $a['id'] ?? 0 ) );
		if ( ! $p ) {
			return new WP_Error( 'myias', 'Contenu introuvable ou non public.' );
		}
		$s = MYIAS_Studio::source( $p->post_type, $p->ID );
		return array( 'id' => $p->ID, 'title' => $s['title'], 'text' => $s['text'], 'facts' => $s['facts'], 'link' => $s['link'], 'has_image' => (bool) $s['image'] );
	}

	private static function tool_check_post( array $a ) {
		$p = MYIAS_Posts::get( (int) ( is_scalar( $a['id'] ?? null ) ? $a['id'] : 0 ) );
		return $p ? array( 'id' => (int) $p['id'], 'issues' => MYIAS_Guard::check( $p ) ) : new WP_Error( 'myias', 'Publication introuvable.' );
	}

	private static function tool_list_messages( array $a ) {
		if ( ! MYIAS_Plan::can( 'inbox' ) ) {
			return new WP_Error( 'myias', 'Messagerie : MyIASocial Pro.' );
		}
		global $wpdb;
		$st  = in_array( $a['status'] ?? '', array( 'new', 'answered', 'done' ), true ) ? $a['status'] : 'new';
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, network, author, text, at, category, suggestion, reply FROM ' . MYIAS_DB::t( 'messages' ) . ' WHERE status = %s ORDER BY at DESC LIMIT %d', $st, max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) ) ), ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB
			$out[] = $m;
		}
		return array( 'messages' => $out, 'answer_in' => MYIAS_Admin::url( 'inbox' ) );
	}

	private static function tool_customer_value( array $a ) {
		if ( ! MYIAS_Plan::can( 'shop' ) ) {
			return new WP_Error( 'myias', 'Valeur client : MyIASocial Pro.' );
		}
		$v    = MYIAS_Shop::value();
		$rows = array();
		foreach ( $v['rows'] as $k => $r ) {
			$rows[] = array( 'network' => MYIAS_Shop::net_label( $k ) ) + $r + array( 'per_customer' => $r['customers'] ? round( $r['revenue'] / $r['customers'], 2 ) : 0 );
		}
		return array( 'period' => '12 mois', 'total' => $v['total'], 'networks' => $rows );
	}

	private static function tool_boost_advice( array $a ) {
		if ( ! MYIAS_Plan::can( 'roi' ) ) {
			return new WP_Error( 'myias', 'Boost conseillé : MyIASocial Pro.' );
		}
		$out = array();
		foreach ( MYIAS_Boost::candidates( 3 ) as $x ) {
			$out[] = self::post_out( $x['post'] ) + array( 'why' => $x['why'], 'budget_eur' => $x['budget']['total'], 'days' => $x['budget']['days'] );
		}
		return array( 'candidates' => $out );
	}

	private static function tool_translate_post( array $a ) {
		if ( ! MYIAS_Plan::can( 'agents' ) ) {
			return new WP_Error( 'myias', 'Traduction : MyIASocial Pro.' );
		}
		$r = MYIAS_Lang::translate( (int) ( is_scalar( $a['id'] ?? null ) ? $a['id'] : 0 ), is_string( $a['lang'] ?? null ) ? $a['lang'] : '' );
		return is_wp_error( $r ) ? $r : array( 'created' => array_map( 'intval', $r ), 'status' => 'draft' );
	}

	private static function tool_upcoming_events( array $a ) {
		return array( 'events' => MYIAS_Advisor::events( max( 7, min( 120, (int) ( $a['days'] ?? 45 ) ) ) ) );
	}

	private static function tool_create_draft( array $a ) {
		$texts = array();
		foreach ( (array) ( $a['texts'] ?? array() ) as $net => $t ) {
			$n = MYIAS_Networks::get( (string) $net );
			if ( ! $n || ! is_string( $t ) || '' === trim( $t ) ) {
				return new WP_Error( 'myias', 'Réseau inconnu ou texte vide : ' . sanitize_key( (string) $net ) );
			}
			$t = sanitize_textarea_field( $t );
			if ( $n->limit && mb_strlen( $t ) > $n->limit ) {
				return new WP_Error( 'myias', $n->label . ' : texte trop long (' . mb_strlen( $t ) . ' / ' . $n->limit . ').' );
			}
			$texts[ $net ] = $t;
		}
		$want = array_map( 'intval', array_filter( (array) ( $a['accounts'] ?? array() ), 'is_scalar' ) );
		$ids  = array();
		foreach ( MYIAS_Accounts::all() as $x ) {
			if ( isset( $texts[ $x['network'] ] ) && ( ! $want || in_array( (int) $x['id'], $want, true ) ) ) {
				$ids[] = (int) $x['id'];
			}
		}
		if ( ! $ids ) {
			return new WP_Error( 'myias', 'Aucun compte connecté pour ces réseaux (voir list_accounts).' );
		}
		$src  = self::public_post( (int) ( $a['source_id'] ?? 0 ) );
		$img  = $src ? (int) get_post_thumbnail_id( $src ) : 0;
		$link = isset( $a['link'] ) && is_string( $a['link'] ) ? esc_url_raw( $a['link'], array( 'http', 'https' ) ) : '';
		$new  = MYIAS_Posts::create(
			array(
				'accounts'    => $ids,
				'texts'       => $texts,
				'media'       => array( 'images' => $img ? array( $img ) : array() ),
				'title'       => isset( $a['title'] ) && is_string( $a['title'] ) ? mb_substr( sanitize_text_field( $a['title'] ), 0, 100 ) : '',
				'link'        => $link ? $link : ( $src ? get_permalink( $src ) : '' ),
				'source_type' => $src ? $src->post_type : '',
				'source_id'   => $src ? $src->ID : 0,
				'when'        => 'draft',
				'ai'          => 1,
			)
		);
		$issues = array();
		foreach ( $new as $nid ) {
			$np = MYIAS_Posts::get( $nid );
			if ( $np && ( $g = MYIAS_Guard::check( $np ) ) ) {
				$issues[ $nid ] = $g;
			}
		}
		return array( 'created' => array_map( 'intval', $new ), 'status' => 'draft', 'guard' => $issues, 'review_url' => MYIAS_Admin::url( 'posts', array( 'status' => 'draft' ) ) );
	}

	/** Publication modifiable par l'assistant, ou erreur. */
	private static function editable( $id, array $status ) {
		$p = MYIAS_Posts::get( (int) $id );
		if ( ! $p || ! in_array( $p['status'], $status, true ) ) {
			return new WP_Error( 'myias', 'Publication introuvable, ou dans un état qui ne le permet pas.' );
		}
		// En attente de la validation du client : l'assistant n'y touche pas.
		if ( class_exists( 'MYIAS_Agency' ) && MYIAS_Agency::pending( (int) $id ) ) {
			return new WP_Error( 'myias', 'Cette publication attend la validation du client.' );
		}
		return $p;
	}

	private static function tool_update_draft( array $a ) {
		$p = self::editable( $a['id'] ?? 0, array( 'draft' ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$t = is_string( $a['text'] ?? null ) ? sanitize_textarea_field( $a['text'] ) : '';
		$n = MYIAS_Networks::get( $p['network'] );
		if ( '' === trim( $t ) || ( $n && $n->limit && mb_strlen( $t ) > $n->limit ) ) {
			return new WP_Error( 'myias', 'Texte vide ou trop long.' );
		}
		$r = MYIAS_Posts::update( $p['id'], array( 'content' => $t ) );
		return is_wp_error( $r ) ? $r : self::post_out( MYIAS_Posts::get( $p['id'] ) );
	}

	private static function tool_schedule_post( array $a ) {
		$p = self::editable( $a['id'] ?? 0, array( 'draft', 'scheduled' ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$d = is_string( $a['date'] ?? null ) ? trim( str_replace( 'T', ' ', $a['date'] ) ) : '';
		if ( 'best' === $d ) {
			$when = 'queue';
		} else {
			$utc = preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $d ) ? MYIAS_Posts::local_to_utc( $d ) : '';
			$ts  = $utc ? strtotime( $utc . ' UTC' ) : 0;
			if ( ! $ts || $ts < time() + 10 * MINUTE_IN_SECONDS || $ts > time() + YEAR_IN_SECONDS ) {
				return new WP_Error( 'myias', 'Date refusée : AAAA-MM-JJ HH:MM, entre 10 minutes et un an plus tard. Il est ' . wp_date( 'Y-m-d H:i' ) . ' sur le site.' );
			}
			$when = $d;
		}
		$r = MYIAS_Posts::update( $p['id'], array( 'when' => $when ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$np = MYIAS_Posts::get( $p['id'] );
		return self::post_out( $np ) + array( 'guard' => MYIAS_Guard::check( $np ) );
	}

	private static function tool_unschedule_post( array $a ) {
		$p = self::editable( $a['id'] ?? 0, array( 'scheduled' ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$r = MYIAS_Posts::update( $p['id'], array( 'when' => 'draft' ) );
		return is_wp_error( $r ) ? $r : self::post_out( MYIAS_Posts::get( $p['id'] ) );
	}
}
