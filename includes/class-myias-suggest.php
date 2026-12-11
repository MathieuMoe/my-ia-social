<?php
/**
 * Propositions de l'IA :
 * - liens suivis utiles d'après le site (bio de chaque réseau, QR code de la boutique, newsletter, fiche Google…) ;
 * - campagnes d'après le site, les produits, les temps forts et les résultats (Pro).
 * Rien n'est créé sans clic : l'IA propose, vous choisissez.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Suggest {

	public static function init() {
		add_action( 'myias_notices', array( __CLASS__, 'card' ) );
		add_action( 'admin_post_myias_suggest', array( __CLASS__, 'post' ) );
	}

	private static function key( $what ) {
		return 'myias_sugg_' . $what . '_' . get_current_user_id();
	}

	/* ------------------------------------------------------------------ Contexte du site */

	/** Pages et contenus importants du site : adresse → libellé. */
	public static function site_map( $limit = 60 ) {
		$out  = array( home_url( '/' ) => 'Accueil' );
		$add  = function ( $url, $label ) use ( &$out, $limit ) {
			if ( $url && count( $out ) < $limit && ! isset( $out[ $url ] ) ) {
				$out[ $url ] = $label;
			}
		};
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop' => 'Boutique', 'cart' => 'Panier', 'myaccount' => 'Mon compte' ) as $k => $l ) {
				$pid = (int) wc_get_page_id( $k );
				if ( $pid > 0 ) {
					$add( get_permalink( $pid ), $l );
				}
			}
		}
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 30, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $p ) {
			$add( get_permalink( $p ), 'Page : ' . html_entity_decode( get_the_title( $p ) ) );
		}
		if ( taxonomy_exists( 'product_cat' ) ) {
			$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 12, 'orderby' => 'count', 'order' => 'DESC' ) );
			foreach ( is_array( $cats ) ? $cats : array() as $c ) {
				$l = get_term_link( $c );
				$add( is_wp_error( $l ) ? '' : $l, 'Catégorie : ' . $c->name );
			}
		}
		if ( function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 12, 'orderby' => 'popularity' ) ) as $p ) {
				$add( get_permalink( $p->get_id() ), 'Produit : ' . $p->get_name() );
			}
		}
		foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 8 ) ) as $p ) {
			$add( get_permalink( $p ), 'Article : ' . html_entity_decode( get_the_title( $p ) ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Liens suivis */

	public static function links() {
		$map  = self::site_map();
		$have = array();
		foreach ( MYIAS_Links::list_links( 200 ) as $l ) {
			if ( ! $l['post_id'] ) {
				$have[] = '- ' . ( $l['label'] ? $l['label'] : 'sans nom' ) . ' → ' . $l['url'];
			}
		}
		$nets = array_values( array_unique( wp_list_pluck( MYIAS_Accounts::all(), 'network' ) ) );
		$j    = MYIAS_Studio::ask_json(
			'Tu es expert en marketing digital. ' . MYIAS_Studio::brand()
			. 'Propose les liens suivis vraiment utiles pour cette entreprise, hors publications (celles-ci ont déjà leur lien) : lien de la bio de chaque réseau connecté, QR code en boutique ou sur les étiquettes, signature e-mail, newsletter, fiche Google, WhatsApp, flyer, partenaire… '
			. 'Choisis uniquement des adresses de la liste fournie, la plus utile pour chaque usage. Ne propose pas un lien qui existe déjà. Au plus 8. '
			. 'Format : {"links":[{"label":"nom court (ex. Bio Instagram)","url":"adresse exacte de la liste","network":"identifiant du réseau ou vide","why":"pourquoi, en une phrase"}]}',
			'Réseaux connectés : ' . ( $nets ? implode( ', ', $nets ) : 'aucun' ) . "\nPages du site :\n" . implode( "\n", array_map( function ( $u, $l ) {
				return '- ' . $l . ' : ' . $u;
			}, array_keys( $map ), $map ) ) . "\nLiens suivis existants :\n" . ( $have ? implode( "\n", array_slice( $have, 0, 40 ) ) : 'aucun' )
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['links'] ?? array() ) as $x ) {
			$url = is_array( $x ) && is_string( $x['url'] ?? null ) ? esc_url_raw( trim( $x['url'] ) ) : '';
			if ( ! $url || ( ! isset( $map[ $url ] ) && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				continue; // Seulement des adresses du site.
			}
			$net   = is_string( $x['network'] ?? null ) && MYIAS_Networks::get( $x['network'] ) ? $x['network'] : '';
			$out[] = array( 'label' => mb_substr( sanitize_text_field( (string) ( $x['label'] ?? '' ) ), 0, 80 ), 'url' => $url, 'network' => $net, 'why' => mb_substr( sanitize_text_field( (string) ( $x['why'] ?? '' ) ), 0, 240 ) );
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Campagnes */

	public static function campaigns() {
		global $wpdb;
		$prods = array();
		if ( function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 25, 'orderby' => 'popularity' ) ) as $p ) {
				$prods[ $p->get_id() ] = $p->get_name() . ' — ' . wp_strip_all_tags( html_entity_decode( wc_price( wc_get_price_to_display( $p ) ) ) ) . ( $p->is_on_sale() ? ' (en promotion)' : '' ) . ( $p->managing_stock() && (int) $p->get_stock_quantity() >= 20 ? ' (bien en stock : ' . (int) $p->get_stock_quantity() . ')' : '' ) . ( ! $p->is_in_stock() ? ' (rupture)' : '' );
			}
		}
		$s    = MYIAS_Metrics::summary( 90 );
		$nets = array();
		foreach ( (array) $s['networks'] as $id => $n ) {
			$nets[] = $id . ' : ' . (int) ( $n['posts'] ?? 0 ) . ' publications, ' . (int) ( $n['clicks'] ?? 0 ) . ' clics, ' . (int) ( $n['orders'] ?? 0 ) . ' ventes';
		}
		$old = (array) $wpdb->get_results( 'SELECT name, goal, starts_on, ends_on FROM ' . MYIAS_DB::t( 'campaigns' ) . ' ORDER BY id DESC LIMIT 15', ARRAY_A ); // phpcs:ignore WordPress.DB
		$ev  = MYIAS_Advisor::events( 100 );
		$j   = MYIAS_Studio::ask_json(
			'Tu es directeur marketing. ' . MYIAS_Studio::brand()
			. 'Propose 3 ou 4 campagnes de réseaux sociaux réalistes pour les 3 prochains mois, qui servent les ventes et la notoriété de cette entreprise : temps forts adaptés au secteur, mise en avant de produits, lancement, fidélisation. '
			. 'Pas de doublon avec les campagnes existantes. N’invente ni promotion ni prix : une remise n’est qu’une suggestion à décider. Budget publicitaire prudent (0 si inutile). Dates au format AAAA-MM-JJ, à partir d’aujourd’hui (' . wp_date( 'Y-m-d' ) . '). '
			. 'Format : {"campaigns":[{"name":"…","goal":"visibility|engagement|traffic|sales|leads|community","starts_on":"AAAA-MM-JJ","ends_on":"AAAA-MM-JJ","budget":0,"why":"pourquoi maintenant","plan":["publication 1","publication 2","publication 3"],"products":[0]}]}',
			"Produits (id : nom — prix) :\n" . ( $prods ? implode( "\n", array_map( function ( $id, $l ) {
				return '- ' . $id . ' : ' . $l;
			}, array_keys( $prods ), $prods ) ) : 'aucun (site sans boutique)' )
			. "\nTemps forts à venir : " . implode( ' ; ', array_map( function ( $e ) {
				return $e['label'] . ' (' . $e['date'] . ')';
			}, $ev ) )
			. "\nRésultats des 90 derniers jours : " . ( $nets ? implode( ' ; ', $nets ) : 'pas encore de données' )
			. "\nCampagnes existantes : " . ( $old ? implode( ' ; ', array_map( function ( $c ) {
				return $c['name'] . ' (' . $c['starts_on'] . ' → ' . $c['ends_on'] . ')';
			}, $old ) ) : 'aucune' )
			. ( class_exists( 'MYIAS_Analytics' ) && ( $ga = MYIAS_Analytics::brief() ) ? "\nDonnées Google (à exploiter : réseaux qui amènent des acheteurs, recherches à traiter) :\n" . $ga : '' )
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$today = wp_date( 'Y-m-d' );
		$max   = wp_date( 'Y-m-d', time() + YEAR_IN_SECONDS );
		$out   = array();
		foreach ( (array) ( $j['campaigns'] ?? array() ) as $c ) {
			if ( ! is_array( $c ) || empty( $c['name'] ) || ! is_string( $c['name'] ) ) {
				continue;
			}
			$d  = function ( $v ) {
				return is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && checkdate( (int) substr( $v, 5, 2 ), (int) substr( $v, 8, 2 ), (int) substr( $v, 0, 4 ) ) ? $v : '';
			};
			$st = $d( $c['starts_on'] ?? '' );
			$en = $d( $c['ends_on'] ?? '' );
			$st = $st && $st >= $today && $st <= $max ? $st : $today;
			$en = $en && $en >= $st && $en <= $max ? $en : '';
			$out[] = array(
				'name'      => mb_substr( sanitize_text_field( $c['name'] ), 0, 120 ),
				'goal'      => isset( MYIAS_Studio::GOALS[ $c['goal'] ?? '' ] ) ? $c['goal'] : 'visibility',
				'starts_on' => $st,
				'ends_on'   => $en,
				'budget'    => max( 0, min( 10000, round( (float) ( $c['budget'] ?? 0 ), 2 ) ) ),
				'why'       => mb_substr( sanitize_text_field( (string) ( is_string( $c['why'] ?? null ) ? $c['why'] : '' ) ), 0, 300 ),
				'plan'      => array_slice( array_values( array_filter( array_map( function ( $x ) {
					return is_string( $x ) ? mb_substr( sanitize_text_field( $x ), 0, 200 ) : '';
				}, (array) ( $c['plan'] ?? array() ) ) ) ), 0, 5 ),
				'products'  => array_values( array_intersect( array_map( 'intval', array_filter( (array) ( $c['products'] ?? array() ), 'is_scalar' ) ), array_keys( $prods ) ) ),
			);
			if ( count( $out ) >= 4 ) {
				break;
			}
		}
		return $out;
	}

	/** Crée une campagne proposée ; avec $drafts, prépare aussi les publications de son plan (brouillons). */
	public static function create_campaign( array $c, $drafts = false ) {
		$id = MYIAS_DB::insert(
			'campaigns',
			array(
				'name'       => $c['name'],
				'goal'       => $c['goal'],
				'starts_on'  => $c['starts_on'] ? $c['starts_on'] : null,
				'ends_on'    => $c['ends_on'] ? $c['ends_on'] : null,
				'budget'     => (float) $c['budget'],
				'notes'      => trim( $c['why'] . ( $c['plan'] ? ' Plan : ' . implode( ' / ', $c['plan'] ) . '.' : '' ) ),
				'status'     => 'active',
				'created_at' => MYIAS_DB::now(),
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'myias', 'La campagne n’a pas pu être enregistrée.' );
		}
		$made = 0;
		if ( $drafts && $c['plan'] ) {
			$acc = wp_list_pluck( MYIAS_Accounts::all(), 'network', 'id' );
			foreach ( array_slice( $c['plan'], 0, 3 ) as $i => $idea ) {
				$pid = $c['products'][ $i ] ?? ( $c['products'][0] ?? 0 );
				$gen = MYIAS_Studio::generate( array( 'source_type' => $pid ? 'product' : 'idea', 'source_id' => $pid, 'idea' => $idea, 'networks' => array_values( array_unique( $acc ) ), 'goal' => $c['goal'], 'extra' => 'Campagne « ' . $c['name'] . ' » : ' . $idea ) );
				if ( ! is_wp_error( $gen ) ) {
					$made += count( MYIAS_Agents::drafts( $gen, $acc, array( 'source_type' => $pid ? 'product' : '', 'source_id' => $pid, 'goal' => $c['goal'], 'campaign_id' => $id ) ) );
				}
			}
		}
		return array( 'id' => $id, 'drafts' => $made );
	}

	/* ------------------------------------------------------------------ Actions et affichage */

	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_suggest' );
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$page = 0 === strpos( $do, 'camp' ) ? 'campaigns' : 'links';
		$msg  = '';
		if ( 'links' === $do || 'camps' === $do ) {
			if ( 'camps' === $do && ! MYIAS_Plan::can( 'campaigns' ) ) {
				$r = new WP_Error( 'myias', 'Les campagnes font partie de MyIASocial Pro.' );
			} else {
				$r = 'links' === $do ? self::links() : self::campaigns();
			}
			if ( is_wp_error( $r ) ) {
				$msg = $r->get_error_message();
			} else {
				set_transient( self::key( $page ), $r, DAY_IN_SECONDS );
				$msg = $r ? count( $r ) . ' proposition(s) de l’IA ci-dessous.' : 'L’IA n’a rien de plus à proposer pour le moment.';
			}
		} elseif ( 'link_make' === $do || 'link_all' === $do ) {
			$list = get_transient( self::key( 'links' ) );
			$list = is_array( $list ) ? $list : array();
			$pick = 'link_all' === $do ? array_keys( $list ) : array( isset( $_POST['i'] ) ? (int) $_POST['i'] : -1 );
			$n    = 0;
			foreach ( $pick as $i ) {
				if ( isset( $list[ $i ] ) && empty( $list[ $i ]['done'] ) ) {
					$l = MYIAS_Links::make( $list[ $i ]['url'], 0, $list[ $i ]['network'], 0, $list[ $i ]['label'] );
					if ( $l ) {
						$list[ $i ]['done'] = $l['url'];
						$n++;
					}
				}
			}
			set_transient( self::key( 'links' ), $list, DAY_IN_SECONDS );
			$msg = $n ? $n . ' lien(s) suivi(s) créé(s).' : 'Rien à créer.';
		} elseif ( 'camp_make' === $do ) {
			$list = get_transient( self::key( 'campaigns' ) );
			$i    = isset( $_POST['i'] ) ? (int) $_POST['i'] : -1;
			if ( is_array( $list ) && isset( $list[ $i ] ) && empty( $list[ $i ]['done'] ) && MYIAS_Plan::can( 'campaigns' ) ) {
				$r = self::create_campaign( $list[ $i ], ! empty( $_POST['drafts'] ) );
				if ( is_wp_error( $r ) ) {
					$msg = $r->get_error_message();
				} else {
					$list[ $i ]['done'] = $r['id'];
					set_transient( self::key( 'campaigns' ), $list, DAY_IN_SECONDS );
					$msg = 'Campagne « ' . $list[ $i ]['name'] . ' » créée' . ( $r['drafts'] ? ', avec ' . $r['drafts'] . ' brouillon(s) à relire dans Publications' : '' ) . '.';
				}
			}
		} elseif ( 'clear' === $do ) {
			$page = isset( $_POST['p'] ) && 'campaigns' === $_POST['p'] ? 'campaigns' : 'links';
			delete_transient( self::key( $page ) );
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( $page ) ) );
		exit;
	}

	private static function form( $do, $inner, $extra = '' ) {
		return '<form method="post" class="myias-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_suggest', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_suggest"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $extra . $inner . '</form>';
	}

	/** Encart en haut des pages Liens suivis et Campagnes. */
	public static function card( $page ) {
		if ( ! in_array( $page, array( 'links', 'campaigns' ), true ) || ( 'campaigns' === $page && ! MYIAS_Plan::can( 'campaigns' ) ) ) {
			return;
		}
		$ai   = MYIAS_AI::chain( true );
		$list = get_transient( self::key( $page ) );
		$camp = 'campaigns' === $page;
		echo '<section class="myias-card myias-suggest"><div class="myias-card-head"><h3><span class="dashicons dashicons-superhero-alt"></span> ' . ( $camp ? 'Campagnes proposées par l’IA' : 'Liens suivis proposés par l’IA' ) . '</h3>' . ( $ai ? self::form( $camp ? 'camps' : 'links', '<button class="button button-primary">' . ( is_array( $list ) ? 'Nouvelles propositions' : ( $camp ? 'Proposer des campagnes' : 'Proposer des liens' ) ) . '</button>' ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $ai ) {
			echo '<p class="myias-muted">Connectez une IA (Réglages → IA) pour recevoir des propositions.</p></section>';
			return;
		}
		if ( ! is_array( $list ) ) {
			echo '<p class="myias-muted">' . ( $camp ? 'L’IA analyse votre site, vos produits, les temps forts à venir et vos résultats, puis propose des campagnes avec dates, budget prudent et idées de publications.' : 'L’IA lit votre site et propose les liens suivis utiles : bio de chaque réseau, QR code, signature e-mail, newsletter, fiche Google… pour savoir d’où viennent vos visiteurs et vos ventes.' ) . '</p></section>';
			return;
		}
		if ( ! $list ) {
			echo '<p class="myias-empty">Rien de plus à proposer pour le moment.</p></section>';
			return;
		}
		echo '<ul class="myias-list myias-rows">';
		foreach ( $list as $i => $x ) {
			$idx = '<input type="hidden" name="i" value="' . (int) $i . '">';
			if ( $camp ) {
				echo '<li><div><b>' . esc_html( $x['name'] ) . '</b> <span class="myias-tag">' . esc_html( MYIAS_Studio::GOALS[ $x['goal'] ] ?? $x['goal'] ) . '</span><br><small class="myias-muted">' . esc_html( wp_date( 'j M', strtotime( $x['starts_on'] . ' 12:00' ) ) . ( $x['ends_on'] ? ' → ' . wp_date( 'j M Y', strtotime( $x['ends_on'] . ' 12:00' ) ) : '' ) . ' · budget ' . ( $x['budget'] > 0 ? MYIAS_Agency::money( $x['budget'] ) : 'aucun' ) ) . '</small><p>' . esc_html( $x['why'] ) . '</p>' . ( $x['plan'] ? '<ol class="myias-plan"><li>' . implode( '</li><li>', array_map( 'esc_html', $x['plan'] ) ) . '</li></ol>' : '' ) . '</div><div class="myias-actions">'; // phpcs:ignore WordPress.Security.EscapeOutput
				if ( ! empty( $x['done'] ) ) {
					echo '<span class="myias-tag is-fort">créée</span>';
				} else {
					echo self::form( 'camp_make', '<button class="button button-primary">Créer la campagne</button>', $idx ) . ( $x['plan'] && MYIAS_Accounts::count() ? self::form( 'camp_make', '<button class="button">Créer + préparer les publications</button>', $idx . '<input type="hidden" name="drafts" value="1">' ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</div></li>';
			} else {
				echo '<li><div>' . ( $x['network'] ? MYIAS_Networks::badge( $x['network'], 18 ) . ' ' : '' ) . '<b>' . esc_html( $x['label'] ) . '</b> → <span class="myias-url">' . esc_html( $x['url'] ) . '</span><br><small class="myias-muted">' . esc_html( $x['why'] ) . '</small>' . ( ! empty( $x['done'] ) ? '<br><code class="myias-copy" title="Copier">' . esc_html( $x['done'] ) . '</code>' : '' ) . '</div>' . ( empty( $x['done'] ) ? self::form( 'link_make', '<button class="button">Créer</button>', $idx ) : '<span class="myias-tag is-fort">créé</span>' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</ul><p class="myias-actions">' . ( $camp ? '' : self::form( 'link_all', '<button class="button button-primary">Créer tous les liens proposés</button>' ) . ' ' ) . self::form( 'clear', '<button class="button-link">Effacer les propositions</button>', '<input type="hidden" name="p" value="' . esc_attr( $page ) . '">' ) . '</p></section>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
