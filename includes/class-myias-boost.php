<?php
/**
 * Boost conseillé (Pro) : repère les publications qui marchent sans publicité, propose un budget raisonnable,
 * puis mesure l'effet de la dépense (clics et ventes après le boost, comparés à avant).
 * MyIASocial ne dépense rien lui-même : le boost se lance chez le réseau, la dépense est saisie ici.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Boost {

	const NETS = array(
		'facebook'  => 'https://adsmanager.facebook.com/',
		'instagram' => 'https://adsmanager.facebook.com/',
		'linkedin'  => 'https://www.linkedin.com/campaignmanager/',
		'tiktok'    => 'https://ads.tiktok.com/',
		'pinterest' => 'https://ads.pinterest.com/',
		'x'         => 'https://ads.x.com/',
	);

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_boost', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_myias_boost', array( __CLASS__, 'post' ) );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'value' === $k ) {
				$out['boost'] = array( 'Publicité', 'dashicons-megaphone', 'Analyser', 'Les publications qui méritent un coup de pouce payant, le budget conseillé et l’effet réel de chaque euro dépensé.' );
			}
		}
		return $out + array( 'boost' => array( 'Publicité', 'dashicons-megaphone', 'Analyser', 'Boost conseillé et effet des dépenses.' ) );
	}

	public static function boosts() {
		$b = get_option( 'myias_boosts', array() );
		return is_array( $b ) ? $b : array();
	}

	/** Moyennes d'un réseau sur 60 jours (taux de réaction et de clic). */
	private static function baseline( $network ) {
		static $cache = array();
		if ( isset( $cache[ $network ] ) ) {
			return $cache[ $network ];
		}
		$eng = 0;
		$clk = 0;
		$aud = 0;
		foreach ( MYIAS_Posts::query( array( 'status' => array( 'published' ), 'network' => $network, 'from' => gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ), 'limit' => 300 ) ) as $p ) {
			$k    = MYIAS_Metrics::post_kpis( $p );
			$eng += $k['engagement'];
			$clk += $k['clicks'];
			$aud += $k['audience'];
		}
		return $cache[ $network ] = array( 'eng' => $aud ? $eng / $aud : 0, 'ctr' => $aud ? $clk / $aud : 0 );
	}

	/**
	 * Publications à booster (14 derniers jours, sans dépense).
	 *
	 * @return array liste de array(post, kpi, score, why, budget)
	 */
	public static function candidates( $limit = 3 ) {
		$boosts = self::boosts();
		$out    = array();
		foreach ( MYIAS_Posts::query( array( 'status' => array( 'published' ), 'from' => gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ), 'limit' => 200 ) ) as $p ) {
			if ( ! isset( self::NETS[ $p['network'] ] ) || (float) $p['ad_spend'] > 0 || isset( $boosts[ $p['id'] ] ) ) {
				continue;
			}
			$k = MYIAS_Metrics::post_kpis( $p );
			if ( $k['audience'] < 30 && ! $k['revenue'] ) {
				continue;
			}
			$base = self::baseline( $p['network'] );
			$er   = $k['audience'] ? $k['engagement'] / $k['audience'] : 0;
			$ct   = $k['audience'] ? $k['clicks'] / $k['audience'] : 0;
			$re   = $base['eng'] > 0 ? $er / $base['eng'] : ( $er > 0 ? 2 : 0 );
			$rc   = $base['ctr'] > 0 ? $ct / $base['ctr'] : ( $ct > 0 ? 2 : 0 );
			$sc   = 0.55 * min( 4, $re ) + 0.45 * min( 4, $rc ) + ( $k['revenue'] > 0 ? 1 + min( 2, $k['orders'] / 3 ) : 0 );
			if ( $sc < 1.3 ) {
				continue;
			}
			$why = array();
			if ( $re >= 1.3 ) {
				$why[] = sprintf( 'réactions ×%s par rapport à vos autres publications %s', number_format_i18n( $re, 1 ), MYIAS_Networks::get( $p['network'] )->label );
			}
			if ( $rc >= 1.3 ) {
				$why[] = sprintf( 'clics ×%s', number_format_i18n( $rc, 1 ) );
			}
			if ( $k['revenue'] > 0 ) {
				$why[] = sprintf( '%d vente(s) sans publicité (%s)', $k['orders'], MYIAS_Agency::money( $k['revenue'] ) );
			}
			$out[] = array( 'post' => $p, 'kpi' => $k, 'score' => round( $sc, 2 ), 'why' => $why, 'budget' => self::budget( $k ) );
		}
		usort( $out, function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		} );
		return array_slice( $out, 0, $limit );
	}

	/** Budget conseillé : prudent, jamais plus du tiers de ce que la publication a déjà rapporté. */
	public static function budget( array $k ) {
		if ( $k['revenue'] > 0 ) {
			$total = (int) max( 20, min( 150, 5 * round( $k['revenue'] * 0.3 / 5 ) ) );
		} else {
			$total = $k['audience'] >= 1000 ? 40 : 20;
		}
		return array( 'total' => $total, 'days' => 5, 'per_day' => round( $total / 5, 2 ) );
	}

	/** Effet d'un boost : clics et ventes pendant les N jours après, comparés aux N jours avant. */
	public static function effect( array $p, $at, $days = 7 ) {
		global $wpdb;
		$c  = MYIAS_DB::t( 'clicks' );
		$cv = MYIAS_DB::t( 'conversions' );
		$w  = function ( $from, $to ) use ( $wpdb, $c, $cv, $p ) {
			$clicks = $p['link_id'] ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE link_id = %d AND at >= %s AND at < %s", $p['link_id'], $from, $to ) ) : 0; // phpcs:ignore WordPress.DB
			$conv   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, COALESCE(SUM(amount),0) a FROM $cv WHERE post_id = %d AND kind = 'order' AND at >= %s AND at < %s", $p['id'], $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB
			return array( 'clicks' => $clicks, 'orders' => (int) $conv['n'], 'revenue' => (float) $conv['a'] );
		};
		$d = $days * DAY_IN_SECONDS;
		return array( 'before' => $w( gmdate( 'Y-m-d H:i:s', $at - $d ), gmdate( 'Y-m-d H:i:s', $at ) ), 'after' => $w( gmdate( 'Y-m-d H:i:s', $at ), gmdate( 'Y-m-d H:i:s', $at + $d ) ) );
	}

	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_boost' );
		$id  = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$amt = isset( $_POST['amount'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ) : 0;
		$p   = MYIAS_Posts::get( $id );
		$msg = 'Publication introuvable.';
		if ( $p && MYIAS_Plan::can( 'roi' ) ) {
			$amt = max( 0, min( 100000, round( $amt, 2 ) ) );
			MYIAS_DB::update( 'posts', array( 'ad_spend' => $amt ), $id );
			$b = self::boosts();
			if ( $amt > 0 ) {
				$b[ $id ] = array( 'at' => isset( $b[ $id ] ) ? $b[ $id ]['at'] : time(), 'spend' => $amt );
			} else {
				unset( $b[ $id ] );
			}
			update_option( 'myias_boosts', $b, false );
			$msg = $amt > 0 ? 'Dépense enregistrée : elle compte désormais dans le retour sur investissement.' : 'Dépense retirée.';
		}
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( 'boost' ) ) );
		exit;
	}

	private static function spend_form( $id, $value, $label ) {
		return '<form method="post" class="myias-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_boost', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_boost"><input type="hidden" name="id" value="' . (int) $id . '"><input type="number" step="0.01" min="0" name="amount" class="small-text" value="' . esc_attr( $value ) . '" aria-label="Dépense en euros"> € <button class="button">' . esc_html( $label ) . '</button></form>';
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'roi' ) ) {
			echo MYIAS_Plan::lock( 'Boost conseillé' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$c = self::candidates( 5 );
		echo '<section class="myias-card"><h3>À booster maintenant</h3><p class="myias-muted">Une publication qui marche déjà sans publicité est le meilleur investissement. Lancez le boost chez le réseau, puis indiquez la dépense ici : MyIASocial mesure ce qu’elle a rapporté.</p>';
		if ( ! $c ) {
			echo '<p class="myias-empty">Aucune publication des 14 derniers jours ne se détache assez pour justifier une dépense. C’est une bonne nouvelle pour votre budget.</p>';
		}
		foreach ( $c as $x ) {
			$p = $x['post'];
			echo '<article class="myias-boost">' . MYIAS_Networks::badge( $p['network'] ) . '<div><p>' . esc_html( wp_trim_words( $p['content'], 24 ) ) . '</p><p class="myias-muted">' . esc_html( ucfirst( implode( ' · ', $x['why'] ) ) ) . '</p><p><b>Budget conseillé : ' . esc_html( $x['budget']['total'] ) . ' €</b> (' . esc_html( number_format_i18n( $x['budget']['per_day'], 2 ) ) . ' € par jour pendant ' . (int) $x['budget']['days'] . ' jours), ciblage : personnes proches de vos abonnés dans votre zone de livraison.</p><p class="myias-actions">' . ( $p['remote_url'] ? '<a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( $p['remote_url'] ) . '">Ouvrir la publication (bouton « Booster »)</a>' : '' ) . ' <a class="button" target="_blank" rel="noopener" href="' . esc_url( self::NETS[ $p['network'] ] ) . '">Gestionnaire de publicités</a> ' . self::spend_form( $p['id'], '', 'J’ai dépensé' ) . '</p></div></article>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</section>';
		$b = self::boosts();
		echo '<section class="myias-card"><h3>Effet de vos dépenses</h3>';
		if ( ! $b ) {
			echo '<p class="myias-empty">Aucune dépense enregistrée.</p></section>';
			return;
		}
		echo '<table class="widefat striped myias-table"><thead><tr><th>Publication</th><th>Dépense</th><th>Clics 7 j avant → après</th><th>Ventes après</th><th>CA après</th><th>Résultat</th><th></th></tr></thead><tbody>';
		foreach ( $b as $id => $x ) {
			$p = MYIAS_Posts::get( (int) $id );
			if ( ! $p ) {
				continue;
			}
			$e   = self::effect( $p, (int) $x['at'] );
			$net = $e['after']['revenue'] - $x['spend'];
			$wait = time() < (int) $x['at'] + 7 * DAY_IN_SECONDS;
			echo '<tr><td>' . MYIAS_Networks::badge( $p['network'], 18 ) . ' ' . esc_html( wp_trim_words( $p['content'], 10 ) ) . '<br><small class="myias-muted">depuis le ' . esc_html( wp_date( 'j F', (int) $x['at'] ) ) . '</small></td><td>' . esc_html( MYIAS_Agency::money( $x['spend'] ) ) . '</td><td>' . (int) $e['before']['clicks'] . ' → <b>' . (int) $e['after']['clicks'] . '</b></td><td>' . (int) $e['after']['orders'] . '</td><td>' . esc_html( MYIAS_Agency::money( $e['after']['revenue'] ) ) . '</td><td>' . ( $wait ? '<span class="myias-tag">en cours</span>' : '<span class="myias-tag ' . ( $net >= 0 ? 'is-fort' : 'is-bad' ) . '">' . esc_html( ( $net >= 0 ? '+' : '' ) . MYIAS_Agency::money( $net ) ) . '</span>' ) . '</td><td>' . self::spend_form( $id, $x['spend'], 'Corriger' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table><p class="myias-muted">Résultat = chiffre d’affaires des 7 jours suivant le boost, venu de cette publication, moins la dépense. Les ventes indirectes (vues sans clic) ne sont pas comptées : le résultat réel est souvent meilleur.</p></section>';
	}
}
