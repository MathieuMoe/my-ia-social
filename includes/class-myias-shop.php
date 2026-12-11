<?php
/**
 * Boutique (Pro) :
 * - flux catalogue WooCommerce pour les boutiques Facebook et Instagram (Meta), Google Merchant Center et Pinterest ;
 * - valeur client par réseau : ce que rapportent, sur 12 mois, les clients arrivés par chaque réseau.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Shop {

	const FEEDS = array(
		'meta'      => array( 'Facebook et Instagram (Meta)', 'facebook', 'Commerce Manager → Catalogue → Sources de données → Ajouter des articles → Flux de données → Flux programmé : collez l’adresse, fréquence « tous les jours ».' ),
		'google'    => array( 'Google Merchant Center', 'google', 'Merchant Center → Produits → Sources de produits → Ajouter une source → Fichier à une adresse : collez l’adresse, récupération quotidienne.' ),
		'pinterest' => array( 'Pinterest', 'pinterest', 'Pinterest Business → Catalogues → Créer un catalogue → Source de données : collez l’adresse.' ),
	);

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_filter( 'myias_admin_pages', function ( $p ) {
			$p[] = 'shop';
			return $p;
		} );
		add_action( 'myias_page_shop', array( __CLASS__, 'page_shop' ) );
		add_action( 'myias_page_value', array( __CLASS__, 'page_value' ) );
		add_action( 'admin_post_myias_shop', array( __CLASS__, 'post' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_action( 'myias_daily', function () {
			delete_transient( 'myias_value' );
		} );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			if ( 'license' === $k ) {
				$out['shop'] = array( 'Catalogue boutique', 'dashicons-cart', 'Configurer', 'Vos produits WooCommerce dans les boutiques Facebook, Instagram, Google et Pinterest, toujours à jour.' );
			}
			$out[ $k ] = $v;
			if ( 'roi' === $k || ( 'links' === $k && ! isset( $out['value'] ) ) ) {
				$out['value'] = array( 'Valeur client', 'dashicons-groups', 'Analyser', 'Ce que rapporte un client selon le réseau qui l’a amené, sur toute la durée.' );
			}
		}
		return $out + array( 'value' => array( 'Valeur client', 'dashicons-groups', 'Analyser', 'Ce que rapporte un client selon le réseau qui l’a amené.' ) );
	}

	public static function opt( $k ) {
		$d = array( 'shop_feed' => 0, 'shop_feed_token' => '', 'shop_skip_oos' => 0, 'shop_skip_cats' => array(), 'shop_brand' => '', 'shop_gcat' => '' );
		return MYIAS_Settings::get( $k, $d[ $k ] ?? '' );
	}

	public static function token() {
		$t = (string) self::opt( 'shop_feed_token' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $t ) ) {
			$t = bin2hex( random_bytes( 16 ) );
			MYIAS_Settings::update( array( 'shop_feed_token' => $t ) );
		}
		return $t;
	}

	public static function feed_url( $for ) {
		return add_query_arg( array( 'myias_feed' => self::token(), 'for' => $for ), home_url( '/' ) );
	}

	/* ------------------------------------------------------------------ Flux */

	public static function serve() {
		if ( ! isset( $_GET['myias_feed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$tok = sanitize_text_field( wp_unslash( $_GET['myias_feed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$for = isset( $_GET['for'] ) ? sanitize_key( wp_unslash( $_GET['for'] ) ) : 'google'; // phpcs:ignore WordPress.Security.NonceVerification
		$ok  = self::opt( 'shop_feed' ) && MYIAS_Plan::can( 'shop' ) && function_exists( 'wc_get_products' ) && isset( self::FEEDS[ $for ] ) && preg_match( '/^[a-f0-9]{32}$/', (string) self::opt( 'shop_feed_token' ) ) && hash_equals( (string) self::opt( 'shop_feed_token' ), $tok );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! $ok ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Flux indisponible.';
			exit;
		}
		$reads         = get_option( 'myias_feed_reads', array() );
		$reads         = is_array( $reads ) ? $reads : array();
		$reads[ $for ] = array( 'at' => time(), 'ua' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 80 ) : '' );
		update_option( 'myias_feed_reads', $reads, false );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		nocache_headers();
		header( 'Content-Type: application/xml; charset=utf-8' );
		$n = 0;
		echo self::xml( $for, function ( $chunk ) {
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput
		}, $n ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	private static function x( $s ) {
		return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/** Prix TTC au format « 12.50 EUR ». */
	private static function price( $prod, $v ) {
		return number_format( (float) wc_get_price_including_tax( $prod, array( 'price' => (float) $v ) ), 2, '.', '' ) . ' ' . get_woocommerce_currency();
	}

	/**
	 * Écrit le flux par morceaux ($out) ; retourne le pied, compte les produits dans $n.
	 */
	public static function xml( $for, callable $out, &$n ) {
		$out( '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel><title>' . self::x( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</title><link>' . self::x( home_url( '/' ) ) . '</link><description>' . self::x( 'Catalogue ' . self::FEEDS[ $for ][0] . ' — MyIASocial' ) . '</description>' . "\n" );
		$skip = array_map( 'intval', (array) self::opt( 'shop_skip_cats' ) );
		for ( $page = 1; $page <= 50; $page++ ) {
			$batch = wc_get_products( array( 'status' => 'publish', 'limit' => 100, 'page' => $page, 'orderby' => 'ID', 'order' => 'ASC' ) );
			if ( ! $batch ) {
				break;
			}
			foreach ( $batch as $p ) {
				if ( 'hidden' === $p->get_catalog_visibility() || '' !== (string) get_post_field( 'post_password', $p->get_id() ) || array_intersect( $skip, (array) $p->get_category_ids() ) ) {
					continue;
				}
				$items = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', array_slice( (array) $p->get_children(), 0, 100 ) ) ) : array( $p );
				foreach ( $items as $v ) {
					$row = self::item( $for, $v, $p );
					if ( $row ) {
						$out( $row );
						$n++;
					}
				}
			}
			if ( count( $batch ) < 100 ) {
				break;
			}
		}
		return '</channel></rss>';
	}

	private static function item( $for, $v, $parent ) {
		if ( ! $v->is_purchasable() && ! $v->is_type( 'external' ) ) {
			return '';
		}
		$stock = $v->is_in_stock();
		if ( ! $stock && self::opt( 'shop_skip_oos' ) ) {
			return '';
		}
		$img = (int) $v->get_image_id();
		$img = $img ? $img : (int) $parent->get_image_id();
		$url = $img ? wp_get_attachment_image_url( $img, 'full' ) : '';
		if ( ! $url || '' === (string) $v->get_regular_price() ) {
			return ''; // Image et prix obligatoires.
		}
		$var  = $v->get_id() !== $parent->get_id();
		$name = $parent->get_name();
		if ( $var ) {
			$attrs = array_filter( array_map( 'strval', (array) $v->get_attributes() ) );
			$name .= $attrs ? ' — ' . implode( ', ', array_map( function ( $a ) {
				return ucfirst( str_replace( '-', ' ', $a ) );
			}, $attrs ) ) : '';
		}
		$desc = wp_strip_all_tags( strip_shortcodes( $parent->get_short_description() ? $parent->get_short_description() : $parent->get_description() ) );
		$desc = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $desc ? $desc : $name, ENT_QUOTES, 'UTF-8' ) ) );
		$src  = self::FEEDS[ $for ][1];
		$link = add_query_arg( array( 'utm_source' => $src, 'utm_medium' => 'catalogue', 'utm_campaign' => 'catalogue' ), $v->get_permalink() );
		$av   = $stock ? ( $v->is_on_backorder() ? 'backorder' : 'in_stock' ) : 'out_of_stock';
		if ( 'meta' === $for ) {
			$av = array( 'in_stock' => 'in stock', 'out_of_stock' => 'out of stock', 'backorder' => 'available for order' )[ $av ];
		}
		$g = array(
			'id'           => $v->get_sku() ? $v->get_sku() : (string) $v->get_id(),
			'title'        => mb_substr( $name, 0, 150 ),
			'description'  => mb_substr( $desc, 0, 4900 ),
			'link'         => $link,
			'image_link'   => $url,
			'availability' => $av,
			'price'        => self::price( $v, $v->get_regular_price() ),
			'condition'    => 'new',
		);
		if ( $v->is_on_sale() && '' !== (string) $v->get_sale_price() ) {
			$g['sale_price'] = self::price( $v, $v->get_sale_price() );
			$from            = $v->get_date_on_sale_from();
			$to              = $v->get_date_on_sale_to();
			if ( $from && $to ) {
				$g['sale_price_effective_date'] = $from->date( 'c' ) . '/' . $to->date( 'c' );
			}
		}
		$brand = '';
		foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$b = wp_get_post_terms( $parent->get_id(), $tax, array( 'fields' => 'names' ) );
				if ( ! is_wp_error( $b ) && $b ) {
					$brand = $b[0];
					break;
				}
			}
		}
		$brand      = $brand ? $brand : ( $parent->get_attribute( 'pa_marque' ) ? $parent->get_attribute( 'pa_marque' ) : $parent->get_attribute( 'pa_brand' ) );
		$brand      = $brand ? $brand : ( self::opt( 'shop_brand' ) ? self::opt( 'shop_brand' ) : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$g['brand'] = mb_substr( (string) $brand, 0, 70 );
		$gtin       = method_exists( $v, 'get_global_unique_id' ) ? (string) $v->get_global_unique_id() : '';
		foreach ( array( '_gtin', '_ean', '_wpm_gtin_code', 'hwp_product_gtin' ) as $meta ) {
			$gtin = $gtin ? $gtin : (string) get_post_meta( $v->get_id(), $meta, true );
		}
		if ( preg_match( '/^\d{8,14}$/', $gtin ) ) {
			$g['gtin'] = $gtin;
		} elseif ( $v->get_sku() ) {
			$g['mpn'] = $v->get_sku();
		} else {
			$g['identifier_exists'] = 'no';
		}
		$gallery = array_slice( array_filter( array_map( function ( $i ) {
			return wp_get_attachment_image_url( (int) $i, 'full' );
		}, (array) $parent->get_gallery_image_ids() ) ), 0, 10 );
		$cats = wp_get_post_terms( $parent->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		if ( ! is_wp_error( $cats ) && $cats ) {
			$g['product_type'] = mb_substr( implode( ' > ', array_slice( $cats, 0, 3 ) ), 0, 750 );
		}
		if ( self::opt( 'shop_gcat' ) ) {
			$g['google_product_category'] = self::opt( 'shop_gcat' );
		}
		if ( $var ) {
			$g['item_group_id'] = $parent->get_sku() ? $parent->get_sku() : (string) $parent->get_id();
		}
		if ( $v->get_weight() && in_array( $for, array( 'google', 'meta' ), true ) ) {
			$g['shipping_weight'] = $v->get_weight() . ' ' . get_option( 'woocommerce_weight_unit', 'kg' );
		}
		$o = '<item>';
		foreach ( $g as $k => $val ) {
			$o .= '<g:' . $k . '>' . self::x( $val ) . '</g:' . $k . '>';
		}
		foreach ( $gallery as $u ) {
			$o .= '<g:additional_image_link>' . self::x( $u ) . '</g:additional_image_link>';
		}
		return $o . "</item>\n";
	}

	/* ------------------------------------------------------------------ Valeur client */

	/**
	 * Clients arrivés par chaque réseau (premier achat attribué), et ce qu'ils ont acheté depuis.
	 *
	 * @return array network => array(customers, orders, revenue, repeat, per_customer)
	 */
	public static function value( $fresh = false ) {
		$c = $fresh ? false : get_transient( 'myias_value' );
		if ( is_array( $c ) ) {
			return $c;
		}
		global $wpdb;
		$out = array( 'rows' => array(), 'total' => array( 'customers' => 0, 'orders' => 0, 'revenue' => 0.0, 'repeat' => 0 ), 'at' => time() );
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $out;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS );
		$conv  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ref_id, network, source, at FROM ' . MYIAS_DB::t( 'conversions' ) . " WHERE kind = 'order' AND at >= %s ORDER BY at ASC LIMIT 5000", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$seen  = array();
		foreach ( $conv as $r ) {
			$o = wc_get_order( (int) $r['ref_id'] );
			if ( ! $o ) {
				continue;
			}
			$mail = strtolower( (string) $o->get_billing_email() );
			$key  = $mail ? $mail : ( $o->get_customer_id() ? 'c' . $o->get_customer_id() : '' );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$net          = (string) $r['network'] . ( 'catalogue' === $r['source'] ? ':catalogue' : '' );
			$seen[ $key ] = array( 'net' => $net, 'at' => strtotime( $r['at'] . ' UTC' ), 'mail' => $mail, 'cid' => (int) $o->get_customer_id() );
			if ( count( $seen ) >= 1500 ) {
				break;
			}
		}
		foreach ( $seen as $s ) {
			$q = array( 'status' => array( 'wc-completed', 'wc-processing' ), 'limit' => 200, 'date_created' => '>=' . ( $s['at'] - DAY_IN_SECONDS ) );
			$q = $s['mail'] ? $q + array( 'billing_email' => $s['mail'] ) : $q + array( 'customer_id' => $s['cid'] );
			$orders = wc_get_orders( $q );
			$rev    = 0.0;
			foreach ( $orders as $o ) {
				$rev += (float) $o->get_total() - (float) $o->get_total_tax() - (float) $o->get_shipping_total() - (float) $o->get_total_refunded();
			}
			$n = count( $orders );
			if ( ! $n ) {
				continue;
			}
			if ( ! isset( $out['rows'][ $s['net'] ] ) ) {
				$out['rows'][ $s['net'] ] = array( 'customers' => 0, 'orders' => 0, 'revenue' => 0.0, 'repeat' => 0 );
			}
			foreach ( array( &$out['rows'][ $s['net'] ], &$out['total'] ) as &$x ) {
				$x['customers']++;
				$x['orders']  += $n;
				$x['revenue'] += $rev;
				$x['repeat']  += $n > 1 ? 1 : 0;
			}
			unset( $x );
		}
		uasort( $out['rows'], function ( $a, $b ) {
			return $b['revenue'] <=> $a['revenue'];
		} );
		set_transient( 'myias_value', $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	public static function net_label( $key ) {
		list( $id, $cat ) = array_pad( explode( ':', $key ), 2, '' );
		$n                = MYIAS_Networks::get( $id );
		return ( $n ? $n->label : ( $id ? ucfirst( $id ) : 'Autre' ) ) . ( $cat ? ' (boutique)' : '' );
	}

	private static function money( $v ) {
		$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '€';
		return number_format_i18n( (float) $v, 2 ) . ' ' . $sym;
	}

	/* ------------------------------------------------------------------ Interface */

	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_shop' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'value' === $do ) {
			delete_transient( 'myias_value' );
			wp_safe_redirect( MYIAS_Admin::url( 'value' ) );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		if ( 'token' === $do ) {
			MYIAS_Settings::update( array( 'shop_feed_token' => '' ) );
			self::token();
			$msg = 'Nouvelles adresses créées : remplacez-les chez Meta, Google et Pinterest (les anciennes ne marchent plus).';
		} else {
			MYIAS_Settings::update(
				array(
					'shop_feed'      => empty( $_POST['shop_feed'] ) ? 0 : 1,
					'shop_skip_oos'  => empty( $_POST['shop_skip_oos'] ) ? 0 : 1,
					'shop_skip_cats' => isset( $_POST['shop_skip_cats'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['shop_skip_cats'] ) ) : array(),
					'shop_brand'     => isset( $_POST['shop_brand'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['shop_brand'] ) ), 0, 70 ) : '',
					'shop_gcat'      => isset( $_POST['shop_gcat'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['shop_gcat'] ) ), 0, 200 ) : '',
				)
			);
			$msg = 'Catalogue enregistré.';
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( 'shop' ) ) );
		exit;
	}

	private static function form( $do, $class = 'myias-card' ) {
		return '<form method="post" class="' . esc_attr( $class ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_shop', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_shop"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	}

	public static function page_shop() {
		if ( ! MYIAS_Plan::can( 'shop' ) ) {
			echo MYIAS_Plan::lock( 'Catalogue boutique' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		if ( ! function_exists( 'wc_get_products' ) ) {
			echo '<div class="myias-card"><p>Le catalogue a besoin de WooCommerce.</p></div>';
			return;
		}
		$on    = (int) self::opt( 'shop_feed' );
		$reads = (array) get_option( 'myias_feed_reads', array() );
		if ( MYIAS_Guard::alcohol( array( 'network' => '', 'source_type' => '', 'source_id' => 0 ) ) ) {
			echo '<div class="myias-notice is-warn">Alcool : Meta n’autorise pas la vente d’alcool dans les boutiques Facebook et Instagram (le catalogue peut servir aux publicités, selon les règles du pays). Google Shopping l’accepte en France avec des restrictions.</div>';
		}
		echo self::form( 'settings' ) . '<h3>Flux catalogue</h3><p class="myias-muted">Une adresse par plateforme, relue chaque jour par elle : prix, promotions, stock et images restent à jour sans rien faire. Les ventes venues de ces boutiques sont comptées dans vos statistiques (« boutique »).</p><label class="myias-check"><input type="checkbox" name="shop_feed" value="1"' . checked( $on, 1, false ) . '> Activer les flux</label>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $on ) {
			echo '<table class="widefat striped myias-table"><tbody>';
			foreach ( self::FEEDS as $k => $f ) {
				$r = $reads[ $k ] ?? null;
				echo '<tr><td><b>' . esc_html( $f[0] ) . '</b><br><small class="myias-muted">' . esc_html( $f[2] ) . '</small></td><td><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( self::feed_url( $k ) ) . '"><small class="myias-muted">' . ( $r ? 'Lu le ' . esc_html( wp_date( 'j F à H:i', (int) $r['at'] ) ) : 'Jamais lu pour l’instant' ) . '</small></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<label class="myias-check"><input type="checkbox" name="shop_skip_oos" value="1"' . checked( (int) self::opt( 'shop_skip_oos' ), 1, false ) . '> Retirer les produits en rupture (sinon : affichés « en rupture »)</label>';
		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$skip = array_map( 'intval', (array) self::opt( 'shop_skip_cats' ) );
			echo '<details class="myias-more"><summary>Catégories exclues (' . count( $skip ) . ')</summary>';
			foreach ( $cats as $c ) {
				echo '<label class="myias-check"><input type="checkbox" name="shop_skip_cats[]" value="' . (int) $c->term_id . '"' . ( in_array( (int) $c->term_id, $skip, true ) ? ' checked' : '' ) . '> ' . esc_html( $c->name ) . '</label>';
			}
			echo '</details>';
		}
		echo '<div class="myias-row2"><label>Marque par défaut<input type="text" name="shop_brand" maxlength="70" value="' . esc_attr( self::opt( 'shop_brand' ) ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"></label><label>Catégorie Google <small class="myias-muted">(facultatif, ex. 499676 pour le vin)</small><input type="text" name="shop_gcat" value="' . esc_attr( self::opt( 'shop_gcat' ) ) . '"></label></div><p><button class="button button-primary">Enregistrer</button></p></form>';
		if ( $on ) {
			echo self::form( 'token', 'myias-inline' ) . '<button class="button-link">Changer les adresses secrètes</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public static function page_value() {
		if ( ! MYIAS_Plan::can( 'shop' ) ) {
			echo MYIAS_Plan::lock( 'Valeur client' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		if ( ! function_exists( 'wc_get_orders' ) ) {
			echo '<div class="myias-card"><p>La valeur client a besoin de WooCommerce.</p></div>';
			return;
		}
		$v = self::value();
		$t = $v['total'];
		echo '<div class="myias-kpis"><div class="myias-kpi"><small>Clients venus des réseaux (12 mois)</small><b>' . (int) $t['customers'] . '</b></div><div class="myias-kpi"><small>Leurs commandes</small><b>' . (int) $t['orders'] . '</b></div><div class="myias-kpi"><small>Chiffre d’affaires total</small><b>' . esc_html( self::money( $t['revenue'] ) ) . '</b></div><div class="myias-kpi"><small>Valeur moyenne d’un client</small><b>' . esc_html( self::money( $t['customers'] ? $t['revenue'] / $t['customers'] : 0 ) ) . '</b></div></div>';
		echo '<section class="myias-card"><h3>Par réseau</h3>';
		if ( ! $v['rows'] ) {
			echo '<p class="myias-empty">Pas encore de vente attribuée à un réseau. Les ventes arrivent par les liens suivis et les flux catalogue.</p></section>';
			return;
		}
		$best = null;
		echo '<table class="widefat striped myias-table"><thead><tr><th>Réseau</th><th>Nouveaux clients</th><th>Commandes</th><th>Chiffre d’affaires</th><th>Valeur par client</th><th>Clients revenus</th></tr></thead><tbody>';
		foreach ( $v['rows'] as $k => $r ) {
			$per = $r['customers'] ? $r['revenue'] / $r['customers'] : 0;
			if ( $r['customers'] >= 3 && ( ! $best || $per > $best[1] ) ) {
				$best = array( $k, $per, $r );
			}
			echo '<tr><td>' . MYIAS_Networks::badge( strtok( $k, ':' ), 18 ) . ' ' . esc_html( self::net_label( $k ) ) . '</td><td>' . (int) $r['customers'] . '</td><td>' . (int) $r['orders'] . ' <small class="myias-muted">(' . esc_html( number_format_i18n( $r['orders'] / max( 1, $r['customers'] ), 1 ) ) . ' / client)</small></td><td>' . esc_html( self::money( $r['revenue'] ) ) . '</td><td><b>' . esc_html( self::money( $per ) ) . '</b></td><td>' . (int) round( 100 * $r['repeat'] / max( 1, $r['customers'] ) ) . ' %</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
		if ( $best ) {
			echo '<p class="myias-insight">Un client venu de <b>' . esc_html( self::net_label( $best[0] ) ) . '</b> rapporte en moyenne <b>' . esc_html( self::money( $best[1] ) ) . '</b>, ' . (int) round( 100 * $best[2]['repeat'] / max( 1, $best[2]['customers'] ) ) . ' % reviennent acheter.</p>';
		}
		echo '<p class="myias-muted">Méthode : le premier achat attribué à un réseau (lien suivi ou boutique du réseau) désigne le réseau d’origine du client ; on additionne ensuite toutes ses commandes payées (hors taxes, livraison et remboursements) depuis cet achat, sur 12 mois. Calcul du ' . esc_html( wp_date( 'j F H:i', (int) $v['at'] ) ) . '.</p>' . self::form( 'value', 'myias-inline' ) . '<button class="button">Recalculer</button></form></section>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
