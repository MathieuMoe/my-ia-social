<?php
/**
 * Intelligence commune MAM-COM (version 1.0.0).
 *
 * Les extensions MAM-COM restent séparées ; ce cœur les fait travailler ensemble :
 * - chaque extension déclare ce qu'elle sait (chiffres, signaux, faits) et ce qu'elle sait faire (actions),
 *   par le filtre « mamcom_brain_providers » ;
 * - le cœur croise tout : un signal vu par une extension devient une action proposée par une autre
 *   (ex. une demande de clients dans le chat → une publication préparée sur les réseaux) ;
 * - les faits de l'entreprise déclarés par plusieurs extensions sont comparés (contradictions signalées) ;
 * - l'écran « Vue d'ensemble » est le même dans chaque extension.
 *
 * Rien ne part ni ne change sans un clic d'un administrateur. Aucune donnée ne quitte le site.
 *
 * Déclaration d'une extension (exemple) :
 *   add_filter( 'mamcom_brain_providers', function ( $p ) {
 *       $p['myiasocial'] = array(
 *           'label'   => 'MyIASocial',
 *           'url'     => admin_url( 'admin.php?page=myiasocial' ),
 *           'kpis'    => function ( $days ) { return array( array( 'key' => 'clicks', 'label' => 'Clics', 'value' => 12 ) ); },
 *           'signals' => function ( $days ) { return array( array( 'kind' => 'demand', 'title' => '…', 'count' => 3 ) ); },
 *           'facts'   => function () { return array( array( 'key' => 'phone', 'label' => 'Téléphone', 'value' => '…' ) ); },
 *           'actions' => array( 'social_draft' => array( 'label' => 'Préparer une publication', 'kinds' => array( 'demand' ), 'run' => function ( $signal ) { return array( 'ok' => true, 'message' => '…', 'link' => '…' ); } ) ),
 *       );
 *       return $p;
 *   } );
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MAMCOM_Brain {

	const STATE = 'mamcom_brain_state';

	/** @var string version du cœur chargé */
	public static $version = '';

	/** @var array|null fournisseurs (cache de la requête) */
	private static $providers = null;

	/** Types de signaux communs : libellé, poids dans le classement, icône. */
	public static function kinds() {
		return array(
			'demand'           => array( 'Demande sans offre', 3, '🛒' ),
			'objection'        => array( 'Frein à l’achat', 3, '🚧' ),
			'question'         => array( 'Question sans réponse', 2, '❓' ),
			'comment_question' => array( 'Question posée en commentaire', 2, '💬' ),
			'product_hot'      => array( 'Produit qui attire', 2, '🔥' ),
			'product_push'     => array( 'Produit à pousser', 2, '📦' ),
			'content_win'      => array( 'Publication qui marche', 1, '📈' ),
			'incident'         => array( 'Problème sur le site', 4, '🩺' ),
			'seo_gap'          => array( 'Recherche sans page', 2, '🔎' ),
			'eco_heavy'        => array( 'Page lourde', 1, '🌱' ),
		);
	}

	/** Extensions MAM-COM : ce qu'elles apportent (pour signaler celles qui manquent). */
	public static function catalog() {
		return array(
			'my-iassistant' => array(
				'label' => 'My IAssistant',
				'pitch' => 'l’assistant de vente IA du site : il répond aux visiteurs, vend, et repère ce qu’ils demandent sans le trouver.',
				'url'   => 'https://mam-com.com/my-iassistant/',
				'kinds' => array( 'comment_question' ),
			),
			'myiasocial'    => array(
				'label' => 'MyIASocial',
				'pitch' => 'les réseaux sociaux pilotés par l’IA : chaque demande ou produit qui attire devient une publication prête, avec les ventes mesurées.',
				'url'   => 'https://mam-com.com/myiasocial/',
				'kinds' => array( 'demand', 'objection', 'question', 'product_hot', 'product_push' ),
			),
			'my-ia-doctor'  => array(
				'label' => 'My IA Doctor',
				'pitch' => 'l’IA qui surveille et répare le site : pannes, sécurité, référencement, ventes protégées.',
				'url'   => 'https://mam-com.com/my-ia-doctor/',
				'kinds' => array(),
			),
			'myiaecolo'     => array(
				'label' => 'MyIAEcolo',
				'pitch' => 'l’empreinte carbone du site mesurée, allégée et prouvée, sans écoblanchiment.',
				'url'   => 'https://mam-com.com/myiaecolo/',
				'kinds' => array(),
			),
		);
	}

	public static function boot( $version ) {
		self::$version = (string) $version;
		add_action( 'admin_post_mamcom_brain_run', array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_mamcom_brain_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		do_action( 'mamcom_brain_loaded', self::$version );
	}

	/* ------------------------------------------------------------------ */
	/* Collecte                                                            */
	/* ------------------------------------------------------------------ */

	/** Extensions déclarées (slug => définition normalisée). */
	public static function providers() {
		if ( null !== self::$providers ) {
			return self::$providers;
		}
		$out = array();
		foreach ( (array) apply_filters( 'mamcom_brain_providers', array() ) as $slug => $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$slug         = sanitize_key( $slug );
			$out[ $slug ] = array(
				'slug'    => $slug,
				'label'   => isset( $p['label'] ) ? (string) $p['label'] : $slug,
				'url'     => isset( $p['url'] ) ? (string) $p['url'] : '',
				'pro'     => ! empty( $p['pro'] ),
				'kpis'    => isset( $p['kpis'] ) && is_callable( $p['kpis'] ) ? $p['kpis'] : null,
				'signals' => isset( $p['signals'] ) && is_callable( $p['signals'] ) ? $p['signals'] : null,
				'facts'   => isset( $p['facts'] ) && is_callable( $p['facts'] ) ? $p['facts'] : null,
				'actions' => isset( $p['actions'] ) && is_array( $p['actions'] ) ? $p['actions'] : array(),
			);
		}
		return self::$providers = $out;
	}

	/** Appel protégé d'une fonction d'extension : une erreur dans une extension n'empêche pas les autres. */
	private static function call( $cb, array $args, $default ) {
		try {
			$r = call_user_func_array( $cb, $args );
			return null === $r ? $default : $r;
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'MAM-COM Brain : ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
			return $default;
		}
	}

	/** Chiffres de chaque extension sur la période (et la précédente si fournie). */
	public static function kpis( $days = 30 ) {
		$out = array();
		foreach ( self::providers() as $slug => $p ) {
			if ( ! $p['kpis'] ) {
				continue;
			}
			foreach ( (array) self::call( $p['kpis'], array( (int) $days ), array() ) as $k ) {
				if ( ! is_array( $k ) || ! isset( $k['label'], $k['value'] ) ) {
					continue;
				}
				$out[] = array(
					'source' => $slug,
					'key'    => isset( $k['key'] ) ? sanitize_key( $k['key'] ) : sanitize_key( $k['label'] ),
					'label'  => (string) $k['label'],
					'value'  => $k['value'],
					'prev'   => isset( $k['prev'] ) ? $k['prev'] : null,
					'unit'   => isset( $k['unit'] ) ? (string) $k['unit'] : '',
					'money'  => ! empty( $k['money'] ),
					'link'   => isset( $k['link'] ) ? (string) $k['link'] : '',
					// Commandes concernées (identifiant => montant) : une vente vue par deux outils ne compte qu'une fois.
					'orders' => isset( $k['orders'] ) && is_array( $k['orders'] ) ? $k['orders'] : null,
					'porders' => isset( $k['prev_orders'] ) && is_array( $k['prev_orders'] ) ? $k['prev_orders'] : null,
				);
			}
		}
		return $out;
	}

	/**
	 * Ventes attribuées à l'ensemble des outils : les commandes déclarées par plusieurs extensions
	 * ne comptent qu'une fois (montant le plus élevé retenu) ; les montants sans détail s'ajoutent.
	 */
	public static function revenue( array $kpis ) {
		$n   = 0;
		$out = array( 'now' => 0.0, 'prev' => 0.0, 'orders' => 0, 'shared' => 0 );
		foreach ( array( 'now' => 'orders', 'prev' => 'porders' ) as $period => $field ) {
			$seen  = array();
			$count = array();
			foreach ( $kpis as $k ) {
				if ( ! $k['money'] ) {
					continue;
				}
				if ( 'now' === $period ) {
					++$n;
				}
				if ( is_array( $k[ $field ] ) ) {
					foreach ( $k[ $field ] as $id => $amount ) {
						$seen[ $id ]  = max( isset( $seen[ $id ] ) ? $seen[ $id ] : 0, (float) $amount );
						$count[ $id ] = ( isset( $count[ $id ] ) ? $count[ $id ] : 0 ) + 1;
					}
				} else {
					$out[ $period ] += (float) ( 'now' === $period ? $k['value'] : $k['prev'] );
				}
			}
			$out[ $period ] += array_sum( $seen );
			if ( 'now' === $period ) {
				$out['orders'] = count( $seen );
				$out['shared'] = count( array_filter( $count, function ( $c ) {
					return $c > 1;
				} ) );
			}
		}
		$out['sources'] = $n;
		return $n ? $out : null;
	}

	/** Signaux de toutes les extensions, chacun avec un identifiant stable. */
	public static function signals( $days = 30 ) {
		$kinds = self::kinds();
		$out   = array();
		foreach ( self::providers() as $slug => $p ) {
			if ( ! $p['signals'] ) {
				continue;
			}
			foreach ( (array) self::call( $p['signals'], array( (int) $days ), array() ) as $s ) {
				if ( ! is_array( $s ) || empty( $s['kind'] ) || ! isset( $s['title'] ) || '' === trim( (string) $s['title'] ) ) {
					continue;
				}
				$kind  = sanitize_key( $s['kind'] );
				$count = max( 1, (int) ( isset( $s['count'] ) ? $s['count'] : 1 ) );
				$key   = isset( $s['key'] ) ? (string) $s['key'] : mb_strtolower( trim( (string) $s['title'] ), 'UTF-8' );
				$id    = substr( md5( $slug . '|' . $kind . '|' . $key ), 0, 12 );
				$out[ $id ] = array(
					'id'     => $id,
					'source' => $slug,
					'kind'   => $kind,
					'title'  => wp_strip_all_tags( (string) $s['title'] ),
					'detail' => isset( $s['detail'] ) ? wp_strip_all_tags( (string) $s['detail'] ) : '',
					'count'  => $count,
					'value'  => isset( $s['value'] ) ? (float) $s['value'] : 0.0,
					'link'   => isset( $s['link'] ) ? (string) $s['link'] : '',
					'data'   => isset( $s['data'] ) && is_array( $s['data'] ) ? $s['data'] : array(),
					'weight' => isset( $kinds[ $kind ] ) ? (int) $kinds[ $kind ][1] : 1,
				);
			}
		}
		return $out;
	}

	/** Faits de l'entreprise déclarés par les extensions, regroupés ; ceux qui ne concordent pas sont signalés. */
	public static function facts() {
		$by = array();
		foreach ( self::providers() as $slug => $p ) {
			if ( ! $p['facts'] ) {
				continue;
			}
			foreach ( (array) self::call( $p['facts'], array(), array() ) as $f ) {
				if ( ! is_array( $f ) || empty( $f['key'] ) || ! isset( $f['value'] ) || '' === trim( (string) $f['value'] ) ) {
					continue;
				}
				$k = sanitize_key( $f['key'] );
				if ( ! isset( $by[ $k ] ) ) {
					$by[ $k ] = array( 'key' => $k, 'label' => isset( $f['label'] ) ? (string) $f['label'] : $k, 'values' => array() );
				}
				$by[ $k ]['values'][] = array( 'source' => $slug, 'value' => trim( (string) $f['value'] ), 'where' => isset( $f['where'] ) ? (string) $f['where'] : '', 'link' => isset( $f['link'] ) ? (string) $f['link'] : '' );
			}
		}
		foreach ( $by as $k => $f ) {
			$norm = array();
			foreach ( $f['values'] as $v ) {
				$norm[ self::norm( $k, $v['value'] ) ] = true;
			}
			$by[ $k ]['conflict'] = count( $norm ) > 1;
		}
		return $by;
	}

	/** Forme comparable d'une valeur (téléphone : chiffres ; montant : nombre ; texte : minuscules sans ponctuation). */
	public static function norm( $key, $value ) {
		$v = mb_strtolower( remove_accents( (string) $value ), 'UTF-8' );
		if ( false !== strpos( $key, 'phone' ) ) {
			$d = preg_replace( '/\D/', '', $v );
			return preg_replace( '/^(00)?33/', '0', $d );
		}
		if ( preg_match( '/(amount|price|threshold|seuil|days|jours)/', $key ) && preg_match( '/-?\d+(?:[.,]\d+)?/', $v, $m ) ) {
			return (string) (float) str_replace( ',', '.', $m[0] );
		}
		return trim( preg_replace( '/[^a-z0-9@.]+/', ' ', $v ) );
	}

	/* ------------------------------------------------------------------ */
	/* Missions : un signal d'une extension → une action d'une autre        */
	/* ------------------------------------------------------------------ */

	public static function state() {
		$s = get_option( self::STATE, array() );
		$s = is_array( $s ) ? $s : array();
		return $s + array( 'dismissed' => array(), 'done' => array() );
	}

	private static function save_state( array $s ) {
		// Garde la mémoire raisonnable : 300 éléments masqués, 100 actions faites.
		$s['dismissed'] = array_slice( (array) $s['dismissed'], -300, null, true );
		$s['done']      = array_slice( (array) $s['done'], -100, null, true );
		update_option( self::STATE, $s, false );
	}

	/**
	 * Missions à proposer, des plus utiles aux moins utiles.
	 * Chaque mission : le signal, les actions des autres extensions qui savent le traiter,
	 * ou, si aucune n'est installée, l'extension MAM-COM qui le ferait.
	 */
	public static function missions( $days = 30, $limit = 12 ) {
		$st        = self::state();
		$providers = self::providers();
		$catalog   = self::catalog();
		$out       = array();
		$suggest   = array();
		foreach ( self::signals( $days ) as $id => $s ) {
			if ( isset( $st['dismissed'][ $id ] ) || isset( $st['done'][ $id ] ) ) {
				continue;
			}
			$acts = array();
			foreach ( $providers as $slug => $p ) {
				if ( $slug === $s['source'] ) {
					continue; // chaque extension traite déjà ses propres signaux dans ses écrans
				}
				foreach ( $p['actions'] as $aid => $a ) {
					if ( is_array( $a ) && ! empty( $a['run'] ) && is_callable( $a['run'] ) && in_array( $s['kind'], (array) ( isset( $a['kinds'] ) ? $a['kinds'] : array() ), true ) ) {
						$acts[] = array( 'id' => $slug . ':' . sanitize_key( $aid ), 'label' => (string) $a['label'], 'by' => $p['label'], 'desc' => isset( $a['desc'] ) ? (string) $a['desc'] : '' );
					}
				}
			}
			if ( ! $acts ) {
				foreach ( $catalog as $cslug => $c ) {
					if ( ! isset( $providers[ $cslug ] ) && in_array( $s['kind'], $c['kinds'], true ) ) {
						$suggest[ $cslug ][] = $s;
					}
				}
				continue;
			}
			$s['actions'] = $acts;
			$s['score']   = $s['weight'] * ( 1 + log( 1 + $s['count'] ) ) + ( $s['value'] > 0 ? log( 1 + $s['value'] ) : 0 );
			$out[]        = $s;
		}
		usort( $out, function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		} );
		return array( 'missions' => array_slice( $out, 0, $limit ), 'suggest' => $suggest );
	}

	/** Exécute l'action choisie sur un signal. @return array ok, message, link */
	public static function run( $signal_id, $action_id ) {
		$signals = self::signals( 60 );
		if ( ! isset( $signals[ $signal_id ] ) ) {
			return array( 'ok' => false, 'message' => 'Ce point n’est plus d’actualité.' );
		}
		list( $slug, $aid ) = array_pad( explode( ':', (string) $action_id, 2 ), 2, '' );
		$p = self::providers();
		if ( ! isset( $p[ $slug ]['actions'][ $aid ]['run'] ) || ! is_callable( $p[ $slug ]['actions'][ $aid ]['run'] ) ) {
			return array( 'ok' => false, 'message' => 'Action indisponible : l’extension concernée est-elle active ?' );
		}
		$s = $signals[ $signal_id ];
		$r = self::call( $p[ $slug ]['actions'][ $aid ]['run'], array( $s ), array( 'ok' => false, 'message' => 'L’action a échoué.' ) );
		if ( is_wp_error( $r ) ) {
			$r = array( 'ok' => false, 'message' => $r->get_error_message() );
		}
		$r = is_array( $r ) ? $r + array( 'ok' => false, 'message' => '', 'link' => '' ) : array( 'ok' => (bool) $r, 'message' => '', 'link' => '' );
		if ( $r['ok'] ) {
			$st                          = self::state();
			$st['done'][ $signal_id ]    = array( 't' => time(), 'title' => $s['title'], 'kind' => $s['kind'], 'from' => $s['source'], 'by' => $slug, 'action' => $p[ $slug ]['actions'][ $aid ]['label'], 'link' => (string) $r['link'], 'count' => $s['count'] );
			self::save_state( $st );
			do_action( 'mamcom_brain_done', $s, $slug, $aid, $r );
		}
		return $r;
	}

	public static function dismiss( $signal_id ) {
		$st                                       = self::state();
		$st['dismissed'][ sanitize_key( $signal_id ) ] = time();
		self::save_state( $st );
	}

	/* ------------------------------------------------------------------ */
	/* Formulaires                                                         */
	/* ------------------------------------------------------------------ */

	private static function back() {
		$to = isset( $_POST['back'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ) ), admin_url() ) : admin_url(); // phpcs:ignore WordPress.Security.NonceVerification
		return $to;
	}

	public static function handle_run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'mamcom_brain' );
		$sid = isset( $_POST['signal'] ) ? sanitize_key( wp_unslash( $_POST['signal'] ) ) : '';
		$aid = isset( $_POST['act'] ) ? sanitize_text_field( wp_unslash( $_POST['act'] ) ) : '';
		$r   = self::run( $sid, $aid );
		set_transient( 'mamcom_brain_notice_' . get_current_user_id(), $r, 120 );
		wp_safe_redirect( self::back() );
		exit;
	}

	public static function handle_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'mamcom_brain' );
		self::dismiss( isset( $_POST['signal'] ) ? sanitize_key( wp_unslash( $_POST['signal'] ) ) : '' );
		wp_safe_redirect( self::back() );
		exit;
	}
}

/** Écran « Vue d'ensemble » (le même dans chaque extension). */
class MAMCOM_Brain_UI {

	private static function money( $v ) {
		if ( function_exists( 'wc_price' ) ) {
			return wp_strip_all_tags( wc_price( $v ) );
		}
		return number_format_i18n( (float) $v, 2 ) . ' €';
	}

	private static function trend( $now, $prev ) {
		if ( null === $prev || ! is_numeric( $prev ) || ! is_numeric( $now ) ) {
			return '';
		}
		$now  = (float) $now;
		$prev = (float) $prev;
		if ( $prev <= 0 ) {
			return $now > 0 ? '<span class="mb-up">nouveau</span>' : '';
		}
		$d = round( ( $now - $prev ) / $prev * 100 );
		if ( 0.0 === (float) $d ) {
			return '<span class="mb-flat">=</span>';
		}
		return '<span class="' . ( $d > 0 ? 'mb-up' : 'mb-down' ) . '">' . ( $d > 0 ? '+' : '' ) . (int) $d . ' %</span>';
	}

	private static function css() {
		return '<style>
.mamcom-brain{max-width:1100px;font-size:13px;color:#1f2937}
.mamcom-brain h2{font-size:20px;margin:0 0 4px}.mamcom-brain h3{font-size:15px;margin:0 0 10px}
.mamcom-brain .mb-sub{color:#6b7280;margin:0 0 16px}
.mamcom-brain .mb-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px 18px;margin:0 0 16px}
.mamcom-brain .mb-tools{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}
.mamcom-brain .mb-tool{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:999px;border:1px solid #d1d5db;background:#fff;text-decoration:none;color:#1f2937}
.mamcom-brain .mb-tool.is-on{border-color:#16a34a;background:#f0fdf4}
.mamcom-brain .mb-tool.is-off{color:#6b7280;border-style:dashed}
.mamcom-brain .mb-kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px}
.mamcom-brain .mb-kpi{border:1px solid #eef0f4;border-radius:10px;padding:10px 12px;background:#fafafb}
.mamcom-brain .mb-kpi b{display:block;font-size:20px;line-height:1.2;margin:2px 0}
.mamcom-brain .mb-kpi small{color:#6b7280}
.mamcom-brain .mb-hero{background:linear-gradient(135deg,#eef2ff,#f5f3ff);border-color:#c7d2fe}
.mamcom-brain .mb-hero b{font-size:26px}
.mamcom-brain .mb-up{color:#15803d;font-weight:600}.mamcom-brain .mb-down{color:#b91c1c;font-weight:600}.mamcom-brain .mb-flat{color:#6b7280}
.mamcom-brain .mb-mission{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-top:1px solid #f1f2f5}
.mamcom-brain .mb-mission:first-of-type{border-top:0}
.mamcom-brain .mb-ico{font-size:20px;line-height:1.2}
.mamcom-brain .mb-body{flex:1;min-width:0}
.mamcom-brain .mb-kind{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280}
.mamcom-brain .mb-title{font-weight:600;margin:2px 0}
.mamcom-brain .mb-acts{display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px;margin-top:8px}
.mamcom-brain .mb-acts form{margin:0}
.mamcom-brain .mb-acts .button-link{color:#6b7280}
.mamcom-brain .mb-note{padding:10px 12px;border-radius:8px;margin:0 0 14px}
.mamcom-brain .mb-note.ok{background:#f0fdf4;border:1px solid #bbf7d0}.mamcom-brain .mb-note.ko{background:#fef2f2;border:1px solid #fecaca}
.mamcom-brain .mb-conflict{padding:8px 0;border-top:1px solid #f1f2f5}.mamcom-brain .mb-conflict:first-of-type{border-top:0}
.mamcom-brain .mb-muted{color:#6b7280}
.mamcom-brain table.mb-done{width:100%;border-collapse:collapse}.mamcom-brain table.mb-done td{padding:6px 4px;border-top:1px solid #f1f2f5;vertical-align:top}
</style>';
	}

	/** Affiche l'écran. $back = adresse de retour (page de l'extension qui l'affiche). */
	/**
	 * @param string $host  extension qui affiche l'écran (ses chiffres viennent en premier)
	 * @param string $back  adresse de retour après une action
	 * @param array  $opts  heading => false si la page de l'extension affiche déjà le titre
	 */
	public static function render( $host, $back, array $opts = array() ) {
		$providers = MAMCOM_Brain::providers();
		$catalog   = MAMCOM_Brain::catalog();
		$kinds     = MAMCOM_Brain::kinds();
		$days      = 30;
		$kpis      = MAMCOM_Brain::kpis( $days );
		// Les chiffres de l'extension qui affiche l'écran d'abord (tri stable).
		$kpis = array_merge( array_values( array_filter( $kpis, function ( $k ) use ( $host ) {
			return $k['source'] === $host;
		} ) ), array_values( array_filter( $kpis, function ( $k ) use ( $host ) {
			return $k['source'] !== $host;
		} ) ) );
		$m         = MAMCOM_Brain::missions( $days );
		$facts     = MAMCOM_Brain::facts();
		$st        = MAMCOM_Brain::state();
		$notice    = get_transient( 'mamcom_brain_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'mamcom_brain_notice_' . get_current_user_id() );
		}

		echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="mamcom-brain">';
		if ( ! isset( $opts['heading'] ) || $opts['heading'] ) {
			echo '<h2>Vue d’ensemble</h2>';
			echo '<p class="mb-sub">Ce que vos outils MAM-COM voient, mis en commun : chacun repère, un autre agit. Rien ne part sans votre clic. 30 derniers jours.</p>';
		}
		if ( is_array( $notice ) ) {
			echo '<div class="mb-note ' . ( ! empty( $notice['ok'] ) ? 'ok' : 'ko' ) . '">' . esc_html( (string) $notice['message'] );
			if ( ! empty( $notice['link'] ) ) {
				echo ' <a href="' . esc_url( $notice['link'] ) . '">Voir</a>';
			}
			echo '</div>';
		}

		// Outils installés (et ceux qui compléteraient).
		echo '<div class="mb-tools">';
		foreach ( $catalog as $slug => $c ) {
			if ( isset( $providers[ $slug ] ) ) {
				echo '<a class="mb-tool is-on" href="' . esc_url( $providers[ $slug ]['url'] ) . '">✓ ' . esc_html( $c['label'] ) . '</a>';
			} else {
				echo '<a class="mb-tool is-off" href="' . esc_url( $c['url'] ) . '" target="_blank" rel="noopener" title="' . esc_attr( ucfirst( $c['pitch'] ) ) . '">+ ' . esc_html( $c['label'] ) . '</a>';
			}
		}
		echo '</div>';

		// Chiffres.
		$rev = MAMCOM_Brain::revenue( $kpis );
		if ( $kpis ) {
			echo '<div class="mb-card"><h3>Les chiffres de vos outils</h3><div class="mb-kpis">';
			if ( $rev && $rev['sources'] > 1 ) {
				echo '<div class="mb-kpi mb-hero"><small>Ventes attribuées à vos outils IA</small><b>' . esc_html( self::money( $rev['now'] ) ) . '</b>' . self::trend( $rev['now'], $rev['prev'] ) . ' <small>tous outils réunis' . ( $rev['shared'] ? ', ' . (int) $rev['shared'] . ' commande' . ( $rev['shared'] > 1 ? 's' : '' ) . ' aidée' . ( $rev['shared'] > 1 ? 's' : '' ) . ' par plusieurs outils comptée' . ( $rev['shared'] > 1 ? 's' : '' ) . ' une fois' : '' ) . '</small></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			foreach ( $kpis as $k ) {
				$val = $k['money'] ? self::money( $k['value'] ) : ( is_numeric( $k['value'] ) ? number_format_i18n( (float) $k['value'], floor( (float) $k['value'] ) == (float) $k['value'] ? 0 : 1 ) : (string) $k['value'] ) . ( $k['unit'] ? ' ' . $k['unit'] : '' );
				$lab = isset( $providers[ $k['source'] ] ) ? $providers[ $k['source'] ]['label'] : $k['source'];
				echo '<div class="mb-kpi"><small>' . esc_html( $k['label'] ) . '</small><b>' . ( $k['link'] ? '<a href="' . esc_url( $k['link'] ) . '" style="color:inherit;text-decoration:none">' . esc_html( $val ) . '</a>' : esc_html( $val ) ) . '</b>' . self::trend( $k['value'], $k['prev'] ) . ' <small>' . esc_html( $lab ) . '</small></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</div></div>';
		}

		// Missions.
		echo '<div class="mb-card"><h3>À faire ensemble</h3>';
		if ( ! $m['missions'] ) {
			echo '<p class="mb-muted">' . ( count( $providers ) > 1 ? 'Rien à croiser pour l’instant : vos outils signaleront ici ce que l’un repère et qu’un autre peut traiter.' : 'Avec un deuxième outil MAM-COM, ce que celui-ci repère deviendra ici une action prête (par exemple : une demande de clients → une publication sur vos réseaux).' ) . '</p>';
		}
		foreach ( $m['missions'] as $s ) {
			$k   = isset( $kinds[ $s['kind'] ] ) ? $kinds[ $s['kind'] ] : array( $s['kind'], 1, '•' );
			$src = isset( $providers[ $s['source'] ] ) ? $providers[ $s['source'] ]['label'] : $s['source'];
			echo '<div class="mb-mission"><div class="mb-ico" aria-hidden="true">' . esc_html( $k[2] ) . '</div><div class="mb-body">';
			echo '<div class="mb-kind">' . esc_html( $k[0] ) . ' · vu par ' . esc_html( $src ) . ( $s['count'] > 1 ? ' · ' . (int) $s['count'] . ' fois' : '' ) . '</div>';
			echo '<div class="mb-title">' . ( $s['link'] ? '<a href="' . esc_url( $s['link'] ) . '">' . esc_html( $s['title'] ) . '</a>' : esc_html( $s['title'] ) ) . '</div>';
			if ( $s['detail'] ) {
				echo '<div class="mb-muted">' . esc_html( $s['detail'] ) . '</div>';
			}
			echo '<div class="mb-acts">';
			foreach ( $s['actions'] as $a ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'mamcom_brain' );
				echo '<input type="hidden" name="action" value="mamcom_brain_run"><input type="hidden" name="signal" value="' . esc_attr( $s['id'] ) . '"><input type="hidden" name="act" value="' . esc_attr( $a['id'] ) . '"><input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
				echo '<button type="submit" class="button button-primary" title="' . esc_attr( $a['desc'] ) . '">' . esc_html( $a['label'] ) . ' <small style="opacity:.8">(' . esc_html( $a['by'] ) . ')</small></button></form>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mamcom_brain' );
			echo '<input type="hidden" name="action" value="mamcom_brain_dismiss"><input type="hidden" name="signal" value="' . esc_attr( $s['id'] ) . '"><input type="hidden" name="back" value="' . esc_attr( $back ) . '"><button type="submit" class="button-link">Ignorer</button></form>';
			echo '</div></div></div>';
		}
		// Outils qui manquent, au vu de ce qui reste sans action (au plus 2).
		$n = 0;
		foreach ( $m['suggest'] as $slug => $list ) {
			if ( $n++ >= 2 ) {
				break;
			}
			$c = $catalog[ $slug ];
			$n = count( $list );
			echo '<p class="mb-muted" style="margin-top:12px">💡 <a href="' . esc_url( $c['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $c['label'] ) . '</a> agirait sur ' . ( 1 === $n ? 'ce point repéré' : 'ces ' . (int) $n . ' points repérés' ) . ' (par exemple : ' . esc_html( mb_strimwidth( $list[0]['title'], 0, 80, '…' ) ) . ') — ' . esc_html( $c['pitch'] ) . '</p>';
		}
		echo '</div>';

		// Faits qui ne concordent pas.
		$conf = array_filter( $facts, function ( $f ) {
			return $f['conflict'];
		} );
		if ( $conf ) {
			echo '<div class="mb-card"><h3>À harmoniser</h3><p class="mb-muted" style="margin-top:0">Vos outils n’annoncent pas la même chose : vos clients risquent d’obtenir des réponses différentes.</p>';
			foreach ( $conf as $f ) {
				echo '<div class="mb-conflict"><b>' . esc_html( $f['label'] ) . '</b><ul style="margin:4px 0 0 18px;list-style:disc">';
				foreach ( $f['values'] as $v ) {
					$lab = isset( $providers[ $v['source'] ] ) ? $providers[ $v['source'] ]['label'] : $v['source'];
					echo '<li>' . esc_html( $v['value'] ) . ' — <span class="mb-muted">' . esc_html( $lab . ( $v['where'] ? ', ' . $v['where'] : '' ) ) . '</span>' . ( $v['link'] ? ' <a href="' . esc_url( $v['link'] ) . '">Corriger</a>' : '' ) . '</li>';
				}
				echo '</ul></div>';
			}
			echo '</div>';
		}

		// Déjà fait.
		if ( $st['done'] ) {
			echo '<div class="mb-card"><h3>Déjà fait</h3><table class="mb-done">';
			foreach ( array_slice( array_reverse( $st['done'], true ), 0, 10, true ) as $d ) {
				echo '<tr><td class="mb-muted" style="white-space:nowrap">' . esc_html( wp_date( 'j M', (int) $d['t'] ) ) . '</td><td>' . esc_html( $d['action'] ) . ' : ' . esc_html( $d['title'] ) . '</td><td>' . ( $d['link'] ? '<a href="' . esc_url( $d['link'] ) . '">Voir</a>' : '' ) . '</td></tr>';
			}
			echo '</table></div>';
		}
		echo '<p class="mb-muted" style="font-size:11px">Intelligence commune MAM-COM ' . esc_html( MAMCOM_Brain::$version ) . ' · ' . (int) count( $providers ) . ' outil' . ( count( $providers ) > 1 ? 's' : '' ) . ' relié' . ( count( $providers ) > 1 ? 's' : '' ) . '.</p>';
		echo '</div>';
	}
}
