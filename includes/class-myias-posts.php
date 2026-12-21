<?php
/**
 * Publications : création, programmation, file d'attente par créneaux, publication et recyclage.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Plan {

	const FREE_ACCOUNTS = 3;
	const FREE_AI_MONTH = 40;

	public static function pro() {
		return defined( 'MYIAS_PRO' ) && MYIAS_PRO;
	}

	/** Fonctions réservées à Pro. */
	public static function can( $feature ) {
		if ( self::pro() ) {
			return true;
		}
		return ! in_array( $feature, array( 'advisor', 'metrics', 'revenue', 'roi', 'recycle', 'auto', 'report', 'campaigns', 'agents', 'inbox', 'shop', 'guard_ai', 'dm', 'geo', 'analytics' ), true );
	}

	public static function can_add_account() {
		return self::pro() || MYIAS_Accounts::count() < self::FREE_ACCOUNTS;
	}

	/** Générations d'IA utilisées ce mois-ci. */
	public static function ai_used() {
		$u = get_option( 'myias_ai_usage', array() );
		return is_array( $u ) && isset( $u['m'] ) && gmdate( 'Y-m' ) === $u['m'] ? (int) $u['n'] : 0;
	}

	public static function ai_left() {
		return self::pro() ? PHP_INT_MAX : max( 0, self::FREE_AI_MONTH - self::ai_used() );
	}

	public static function ai_count() {
		update_option( 'myias_ai_usage', array( 'm' => gmdate( 'Y-m' ), 'n' => self::ai_used() + 1 ), false );
	}

	/** Encart « Fonction Pro ». */
	public static function lock( $what ) {
		return '<div class="myias-lock"><span class="myias-lock-ico">★</span><div><b>' . esc_html( $what ) . ' — MyIASocial Pro</b><p>Activez une licence Pro pour débloquer cette fonction, le nombre illimité de comptes et de générations d’IA.</p><a class="button button-primary" href="' . esc_url( MYIAS_Admin::url( 'license' ) ) . '">Activer Pro</a></div></div>';
	}
}

class MYIAS_Posts {

	const STATUSES = array( 'draft', 'scheduled', 'publishing', 'published', 'failed', 'cancelled' );

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'myias_tick', array( __CLASS__, 'tick' ) );
		add_action( 'myias_daily', array( __CLASS__, 'recycle' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 20, 3 );
		add_action( 'myias_auto_draft', array( __CLASS__, 'auto_draft' ), 10, 1 );
	}

	public static function schedules( $s ) {
		$s['myias_5min'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'MyIASocial : toutes les 5 minutes' );
		return $s;
	}

	/** Statuts affichés. */
	public static function status_label( $s ) {
		$l = array( 'draft' => 'Brouillon', 'scheduled' => 'Programmé', 'publishing' => 'En cours', 'published' => 'Publié', 'failed' => 'Échec', 'cancelled' => 'Annulé' );
		return isset( $l[ $s ] ) ? $l[ $s ] : $s;
	}

	/* ------------------------------------------------------------------ Lecture */

	public static function get( $id ) {
		$r = MYIAS_DB::row( 'posts', $id );
		return $r ? self::hydrate( $r ) : null;
	}

	private static function hydrate( array $r ) {
		$r['media']   = json_decode( (string) $r['media'], true ) ?: array();
		$r['metrics'] = json_decode( (string) $r['metrics'], true ) ?: array();
		return $r;
	}

	/**
	 * Liste filtrée.
	 *
	 * @param array $f status, network, campaign_id, from, to (UTC), search, limit, offset, order
	 */
	public static function query( array $f = array() ) {
		global $wpdb;
		$t     = MYIAS_DB::t( 'posts' );
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['status'] ) ) {
			$st      = (array) $f['status'];
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ')';
			$args    = array_merge( $args, $st );
		}
		if ( ! empty( $f['network'] ) ) {
			$where[] = 'network = %s';
			$args[]  = $f['network'];
		}
		if ( ! empty( $f['campaign_id'] ) ) {
			$where[] = 'campaign_id = %d';
			$args[]  = (int) $f['campaign_id'];
		}
		if ( ! empty( $f['group_key'] ) ) {
			$where[] = 'group_key = %s';
			$args[]  = $f['group_key'];
		}
		if ( ! empty( $f['from'] ) ) {
			$where[] = 'COALESCE(published_at, scheduled_at, created_at) >= %s';
			$args[]  = $f['from'];
		}
		if ( ! empty( $f['to'] ) ) {
			$where[] = 'COALESCE(published_at, scheduled_at, created_at) < %s';
			$args[]  = $f['to'];
		}
		if ( ! empty( $f['search'] ) ) {
			$where[] = 'content LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $f['search'] ) . '%';
		}
		$order = ! empty( $f['order'] ) && 'asc' === $f['order'] ? 'ASC' : 'DESC';
		$sql   = "SELECT * FROM $t WHERE " . implode( ' AND ', $where ) . " ORDER BY COALESCE(published_at, scheduled_at, created_at) $order, id $order LIMIT %d OFFSET %d";
		$args[] = isset( $f['limit'] ) ? (int) $f['limit'] : 50;
		$args[] = isset( $f['offset'] ) ? (int) $f['offset'] : 0;
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	public static function counts() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT status, COUNT(*) n FROM ' . MYIAS_DB::t( 'posts' ) . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $rows as $r ) {
			$out[ $r['status'] ] = (int) $r['n'];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Écriture */

	/**
	 * Crée une publication par compte choisi (même groupe).
	 *
	 * @param array $data accounts (ids), texts (network => texte, ou 'all'), media, link, title, alt, when (now|queue|draft|datetime locale),
	 *                    source_type, source_id, goal, campaign_id, cost_minutes, ad_spend, recycle, ai
	 * @return array ids créés
	 */
	public static function create( array $data ) {
		$group = wp_generate_password( 12, false );
		$ids   = array();
		$texts = (array) ( $data['texts'] ?? array() );
		$when  = (string) ( $data['when'] ?? 'draft' );
		$n     = 0;
		foreach ( array_map( 'intval', (array) ( $data['accounts'] ?? array() ) ) as $acc_id ) {
			$acc = MYIAS_DB::row( 'accounts', $acc_id );
			if ( ! $acc ) {
				continue;
			}
			$net  = $acc['network'];
			$text = isset( $texts[ $net ] ) ? $texts[ $net ] : ( isset( $texts['all'] ) ? $texts['all'] : '' );
			$row  = array(
				'group_key'    => $group,
				'campaign_id'  => (int) ( $data['campaign_id'] ?? 0 ),
				'account_id'   => $acc_id,
				'network'      => $net,
				'status'       => 'draft',
				'content'      => (string) $text,
				'media'        => wp_json_encode( self::clean_media( (array) ( $data['media'] ?? array() ) ) + array( 'title' => (string) ( $data['title'] ?? '' ), 'alt' => (string) ( $data['alt'] ?? '' ) ) ),
				'link'         => esc_url_raw( (string) ( $data['link'] ?? '' ) ),
				'source_type'  => sanitize_key( (string) ( $data['source_type'] ?? '' ) ),
				'source_id'    => (int) ( $data['source_id'] ?? 0 ),
				'goal'         => sanitize_key( (string) ( $data['goal'] ?? '' ) ),
				'cost_minutes' => (int) ( $data['cost_minutes'] ?? 0 ),
				'ad_spend'     => (float) ( $data['ad_spend'] ?? 0 ),
				'recycle'      => empty( $data['recycle'] ) ? 0 : 1,
				'ai'           => empty( $data['ai'] ) ? 0 : 1,
				'created_by'   => get_current_user_id(),
				'created_at'   => MYIAS_DB::now(),
				'updated_at'   => MYIAS_DB::now(),
			);
			if ( 'now' === $when ) {
				$row['status']       = 'scheduled';
				$row['scheduled_at'] = MYIAS_DB::now();
			} elseif ( 'queue' === $when ) {
				$row['status']       = 'scheduled';
				$row['scheduled_at'] = self::next_slot( $net );
			} elseif ( 'draft' !== $when ) {
				$utc = self::local_to_utc( $when );
				if ( $utc ) {
					$row['status']       = 'scheduled';
					$row['scheduled_at'] = $utc;
				}
			}
			// Coût de création réparti entre les réseaux du groupe.
			if ( $n > 0 ) {
				$row['cost_minutes'] = 0;
				$row['ad_spend']     = 0;
			}
			$n++;
			$ids[] = MYIAS_DB::insert( 'posts', $row );
		}
		if ( 'now' === $when && $ids ) {
			foreach ( $ids as $id ) {
				self::publish( $id );
			}
		}
		return $ids;
	}

	/** Médias : ids de la médiathèque ou adresses https. */
	private static function clean_media( array $m ) {
		$out = array( 'images' => array(), 'video' => '' );
		foreach ( (array) ( $m['images'] ?? array() ) as $img ) {
			if ( is_numeric( $img ) && (int) $img > 0 ) {
				$out['images'][] = (int) $img;
			} elseif ( is_string( $img ) && preg_match( '#^https?://#', $img ) ) {
				$out['images'][] = esc_url_raw( $img );
			}
		}
		$out['images'] = array_values( array_unique( $out['images'] ) );
		if ( ! empty( $m['video'] ) ) {
			$out['video'] = is_numeric( $m['video'] ) ? (int) $m['video'] : esc_url_raw( (string) $m['video'] );
		}
		// Image ou vidéo générée ou retouchée par l'IA (transparence, règlement européen sur l'IA).
		if ( ! empty( $m['ai_media'] ) || MYIAS_Imagegen::any_ai( $out['images'] ) ) {
			$out['ai_media'] = true;
		}
		// Choix faits dans le panneau TikTok (confidentialité, interactions, contenu commercial).
		if ( ! empty( $m['tiktok'] ) && class_exists( 'MYIAS_Net_Tiktok' ) ) {
			$out['tiktok'] = MYIAS_Net_Tiktok::clean_options( $m['tiktok'] );
		}
		return $out;
	}

	public static function update( $id, array $data ) {
		$p = self::get( $id );
		if ( ! $p || in_array( $p['status'], array( 'published', 'publishing' ), true ) ) {
			return new WP_Error( 'myias_locked', 'Une publication déjà publiée ne peut plus être modifiée.' );
		}
		$row = array( 'updated_at' => MYIAS_DB::now() );
		if ( isset( $data['content'] ) ) {
			$row['content'] = (string) $data['content'];
		}
		if ( isset( $data['link'] ) ) {
			$row['link'] = esc_url_raw( (string) $data['link'] );
		}
		if ( isset( $data['media'] ) ) {
			$row['media'] = wp_json_encode( self::clean_media( (array) $data['media'] ) + array( 'title' => (string) ( $data['media']['title'] ?? ( $p['media']['title'] ?? '' ) ), 'alt' => (string) ( $data['media']['alt'] ?? ( $p['media']['alt'] ?? '' ) ) ) + array_intersect_key( (array) $p['media'], array( 'review' => 1, 'aiact' => 1 ) ) );
		}
		if ( isset( $data['when'] ) ) {
			$w = (string) $data['when'];
			if ( 'draft' === $w ) {
				$row['status']       = 'draft';
				$row['scheduled_at'] = null;
			} elseif ( 'queue' === $w ) {
				$row['status']       = 'scheduled';
				$row['scheduled_at'] = self::next_slot( $p['network'] );
			} elseif ( 'now' === $w ) {
				$row['status']       = 'scheduled';
				$row['scheduled_at'] = MYIAS_DB::now();
			} else {
				$utc = self::local_to_utc( $w );
				if ( ! $utc ) {
					return new WP_Error( 'myias_date', 'Date invalide.' );
				}
				$row['status']       = 'scheduled';
				$row['scheduled_at'] = $utc;
			}
			$row['attempts'] = 0;
			$row['error']    = '';
		}
		foreach ( array( 'campaign_id', 'cost_minutes' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$row[ $k ] = (int) $data[ $k ];
			}
		}
		if ( isset( $data['ad_spend'] ) ) {
			$row['ad_spend'] = (float) $data['ad_spend'];
		}
		if ( isset( $data['recycle'] ) ) {
			$row['recycle'] = $data['recycle'] ? 1 : 0;
		}
		MYIAS_DB::update( 'posts', $row, $id );
		if ( isset( $data['when'] ) && 'now' === $data['when'] ) {
			return self::publish( $id );
		}
		return true;
	}

	public static function delete( $id ) {
		$p = self::get( $id );
		if ( $p && 'publishing' === $p['status'] ) {
			return false;
		}
		return MYIAS_DB::delete( 'posts', $id );
	}

	/** Copie d'une publication (pour la reprogrammer ou la recycler). */
	public static function duplicate( $id, $when = 'draft' ) {
		$p = self::get( $id );
		if ( ! $p ) {
			return 0;
		}
		$ids = self::create(
			array(
				'accounts'     => array( $p['account_id'] ),
				'texts'        => array( $p['network'] => $p['content'] ),
				'media'        => $p['media'],
				'title'        => $p['media']['title'] ?? '',
				'alt'          => $p['media']['alt'] ?? '',
				'link'         => $p['link'],
				'source_type'  => $p['source_type'],
				'source_id'    => $p['source_id'],
				'goal'         => $p['goal'],
				'campaign_id'  => $p['campaign_id'],
				'recycle'      => $p['recycle'],
				'when'         => $when,
			)
		);
		return $ids ? $ids[0] : 0;
	}

	/* ------------------------------------------------------------------ Dates et créneaux */

	/** Date locale (Y-m-d H:i, fuseau du site) → UTC. */
	public static function local_to_utc( $local ) {
		try {
			$d = new DateTime( (string) $local, wp_timezone() );
		} catch ( Exception $e ) {
			return '';
		}
		$d->setTimezone( new DateTimeZone( 'UTC' ) );
		return $d->format( 'Y-m-d H:i:s' );
	}

	public static function utc_to_local( $utc, $format = 'Y-m-d H:i' ) {
		if ( ! $utc ) {
			return '';
		}
		// wp_date : jours et mois dans la langue du site.
		return wp_date( $format, strtotime( $utc . ' UTC' ) );
	}

	/** Créneaux d'un réseau : array of array(jour 1-7, heure). */
	public static function slots( $network ) {
		$all = (array) MYIAS_Settings::get( 'slots', array() );
		if ( ! empty( $all[ $network ] ) ) {
			return $all[ $network ];
		}
		$learned = MYIAS_Metrics::best_slots( $network );
		if ( $learned ) {
			return $learned;
		}
		$n = MYIAS_Networks::get( $network );
		return $n ? $n->best : array( array( 2, 12 ), array( 4, 18 ) );
	}

	/** Prochain créneau libre du réseau (UTC). */
	public static function next_slot( $network, $after = null ) {
		global $wpdb;
		$tz    = wp_timezone();
		$start = new DateTime( 'now', $tz );
		if ( $after ) {
			$start = new DateTime( $after, new DateTimeZone( 'UTC' ) );
			$start->setTimezone( $tz );
		}
		$start->modify( '+15 minutes' );
		$slots = self::slots( $network );
		$t     = MYIAS_DB::t( 'posts' );
		for ( $d = 0; $d < 60; $d++ ) {
			$day = clone $start;
			$day->modify( '+' . $d . ' day' );
			$dow = (int) $day->format( 'N' );
			$hours = array();
			foreach ( $slots as $s ) {
				if ( (int) $s[0] === $dow ) {
					$hours[] = (int) $s[1];
				}
			}
			sort( $hours );
			foreach ( $hours as $h ) {
				$cand = clone $day;
				$cand->setTime( $h, 0 );
				if ( $cand < $start ) {
					continue;
				}
				$utc = clone $cand;
				$utc->setTimezone( new DateTimeZone( 'UTC' ) );
				$from = $utc->format( 'Y-m-d H:i:s' );
				$to   = ( clone $utc )->modify( '+1 hour' )->format( 'Y-m-d H:i:s' );
				$busy = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE network = %s AND status IN ('scheduled','published') AND COALESCE(published_at, scheduled_at) >= %s AND COALESCE(published_at, scheduled_at) < %s", $network, $from, $to ) ); // phpcs:ignore WordPress.DB
				if ( ! $busy ) {
					return $from;
				}
			}
		}
		return gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
	}

	/* ------------------------------------------------------------------ Publication */

	/** Toutes les 5 minutes : publications arrivées à échéance. */
	public static function tick() {
		global $wpdb;
		$t = MYIAS_DB::t( 'posts' );
		// Publication restée « en cours » plus de 15 min (page fermée, délai dépassé) : nouvel essai.
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'scheduled' WHERE status = 'publishing' AND updated_at < %s", gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE status = 'scheduled' AND scheduled_at <= %s ORDER BY scheduled_at LIMIT 10", MYIAS_DB::now() ) ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $id ) {
			self::publish( (int) $id );
		}
	}

	/**
	 * Publie maintenant.
	 *
	 * @return true|WP_Error
	 */
	public static function publish( $id ) {
		global $wpdb;
		$t = MYIAS_DB::t( 'posts' );
		// Verrou : une seule publication à la fois, même si deux tâches se croisent.
		$locked = $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'publishing', updated_at = %s WHERE id = %d AND status IN ('scheduled','draft','failed')", MYIAS_DB::now(), $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $locked ) {
			return new WP_Error( 'myias_busy', 'Publication déjà en cours ou terminée.' );
		}
		$p    = self::get( $id );
		// Garde-fou et autres contrôles : une erreur arrête la publication.
		$stop = apply_filters( 'myias_pre_publish', null, $p );
		if ( is_wp_error( $stop ) ) {
			return self::fail( $p, $stop, false );
		}
		$net = MYIAS_Networks::get( $p['network'] );
		$acc = MYIAS_Accounts::ready( $p['account_id'] );
		if ( ! $net || is_wp_error( $acc ) ) {
			return self::fail( $p, is_wp_error( $acc ) ? $acc : new WP_Error( 'myias_network', 'Réseau inconnu.' ), false );
		}
		$link = (string) $p['link'];
		if ( $link && MYIAS_Settings::get( 'track_links', 1 ) && ! $p['link_id'] ) {
			$l = MYIAS_Links::make( $link, $id, $p['network'], (int) $p['campaign_id'] );
			if ( $l ) {
				$wpdb->update( $t, array( 'link_id' => $l['id'] ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
				$p['link_id'] = $l['id'];
			}
		}
		if ( $p['link_id'] ) {
			$l    = MYIAS_DB::row( 'links', $p['link_id'] );
			$link = $l ? MYIAS_Links::short_url( $l['code'] ) : $link;
		}
		$text = (string) $p['content'];
		if ( $link && $p['link'] && false !== strpos( $text, $p['link'] ) ) {
			$text = str_replace( $p['link'], $link, $text );
		}
		$payload = array(
			'text'   => $text,
			'link'   => $link,
			'images' => (array) ( $p['media']['images'] ?? array() ),
			'video'  => $p['media']['video'] ?? '',
			'title'  => (string) ( $p['media']['title'] ?? '' ),
			'alt'    => (string) ( $p['media']['alt'] ?? '' ),
			'shop'   => 'product' === $p['source_type'],
			'tiktok' => (array) ( $p['media']['tiktok'] ?? array() ),
			'ai_media' => ! empty( $p['media']['ai_media'] ),
		);
		if ( $net->needs && 'video' !== $net->needs && empty( $payload['images'] ) && $p['source_id'] ) {
			$thumb = get_post_thumbnail_id( $p['source_id'] );
			if ( $thumb ) {
				$payload['images'] = array( (int) $thumb );
			}
		}
		$payload = apply_filters( 'myias_publish_payload', $payload, $p, $acc );
		try {
			$r = $net->publish( $acc, $payload );
		} catch ( \Throwable $e ) {
			$r = new WP_Error( 'myias_api', $net->label . ' : ' . $e->getMessage() );
		}
		if ( is_wp_error( $r ) ) {
			return self::fail( $p, $r, ! in_array( $r->get_error_code(), array( 'myias_media', 'myias_auth' ), true ) );
		}
		MYIAS_DB::update(
			'posts',
			array(
				'status'       => 'published',
				'published_at' => MYIAS_DB::now(),
				'remote_id'    => (string) $r['remote_id'],
				'remote_url'   => esc_url_raw( (string) $r['url'] ),
				'error'        => '',
				'updated_at'   => MYIAS_DB::now(),
			),
			$id
		);
		do_action( 'myias_published', $id, $r );
		return true;
	}

	/** Échec : nouvel essai (10 min puis 1 h), puis statut « Échec » et alerte. */
	private static function fail( array $p, WP_Error $e, $retry ) {
		$attempts = (int) $p['attempts'] + 1;
		$row      = array( 'attempts' => $attempts, 'error' => mb_substr( MYIAS_Help::friendly( $e->get_error_message(), (string) $p['network'] ), 0, 1000 ), 'updated_at' => MYIAS_DB::now() );
		if ( $retry && $attempts < 3 ) {
			$row['status']       = 'scheduled';
			$row['scheduled_at'] = gmdate( 'Y-m-d H:i:s', time() + ( 1 === $attempts ? 10 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS ) );
		} else {
			$row['status'] = 'failed';
			if ( 'myias_auth' === $e->get_error_code() ) {
				MYIAS_Accounts::set_status( $p['account_id'], 'expired' );
			}
			self::alert( $p, $e );
		}
		MYIAS_DB::update( 'posts', $row, $p['id'] );
		return $e;
	}

	private static function alert( array $p, WP_Error $e ) {
		$to = MYIAS_Settings::get( 'report_email', '' );
		$to = $to ? $to : get_option( 'admin_email' );
		$n  = MYIAS_Networks::get( $p['network'] );
		wp_mail(
			$to,
			'[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Publication ' . ( $n ? $n->label : $p['network'] ) . ' non publiée',
			"MyIASocial n'a pas pu publier ce message :\n\n" . wp_trim_words( $p['content'], 40 ) . "\n\nRaison : " . $e->get_error_message() . "\n\nOuvrir : " . MYIAS_Admin::url( 'posts', array( 'status' => 'failed' ) )
		);
	}

	/* ------------------------------------------------------------------ Automatisations */

	/** Nouvel article ou produit publié : brouillons préparés par l'IA (en tâche de fond). */
	public static function on_publish( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || wp_is_post_revision( $post ) || ! MYIAS_Plan::can( 'auto' ) ) {
			return;
		}
		$type = $post->post_type;
		if ( ( 'post' === $type && ! MYIAS_Settings::get( 'auto_draft_post', 1 ) ) || ( 'product' === $type && ! MYIAS_Settings::get( 'auto_draft_product', 1 ) ) || ! in_array( $type, array( 'post', 'product' ), true ) ) {
			return;
		}
		if ( ! MYIAS_Accounts::count() || ! MYIAS_AI::chain( true ) ) {
			return;
		}
		wp_schedule_single_event( time() + 30, 'myias_auto_draft', array( (int) $post->ID ) );
	}

	public static function auto_draft( $post_id ) {
		$accounts = array_map( 'intval', (array) MYIAS_Settings::get( 'auto_networks', array() ) );
		if ( ! $accounts ) {
			$accounts = wp_list_pluck( MYIAS_Accounts::all(), 'id' );
		}
		$nets = array();
		foreach ( $accounts as $a ) {
			$row = MYIAS_DB::row( 'accounts', $a );
			if ( $row ) {
				$nets[] = $row['network'];
			}
		}
		$type = get_post_type( $post_id );
		$gen  = MYIAS_Studio::generate( array( 'source_type' => 'product' === $type ? 'product' : 'post', 'source_id' => $post_id, 'networks' => array_unique( $nets ), 'goal' => 'product' === $type ? 'sales' : 'traffic' ) );
		if ( is_wp_error( $gen ) ) {
			return;
		}
		$texts = array();
		foreach ( $gen['variants'] as $net => $v ) {
			$texts[ $net ] = $v['text'];
		}
		$thumb = get_post_thumbnail_id( $post_id );
		self::create(
			array(
				'accounts'    => $accounts,
				'texts'       => $texts,
				'media'       => array( 'images' => $thumb ? array( $thumb ) : array() ),
				'link'        => get_permalink( $post_id ),
				'title'       => get_the_title( $post_id ),
				'source_type' => 'product' === $type ? 'product' : 'post',
				'source_id'   => $post_id,
				'goal'        => 'product' === $type ? 'sales' : 'traffic',
				'when'        => MYIAS_Settings::get( 'auto_publish', 0 ) ? 'queue' : 'draft',
				'ai'          => 1,
				'recycle'     => 1,
			)
		);
	}

	/** Recyclage : les meilleures publications « intemporelles » reviennent dans la file. */
	public static function recycle() {
		if ( ! MYIAS_Settings::get( 'recycle', 0 ) || ! MYIAS_Plan::can( 'recycle' ) ) {
			return;
		}
		global $wpdb;
		$t    = MYIAS_DB::t( 'posts' );
		$days = max( 14, (int) MYIAS_Settings::get( 'recycle_days', 60 ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.id, p.network FROM $t p WHERE p.status = 'published' AND p.recycle = 1 AND p.score >= 60 AND p.published_at < %s AND NOT EXISTS (SELECT 1 FROM $t q WHERE q.group_key <> p.group_key AND q.network = p.network AND q.content = p.content AND COALESCE(q.published_at, q.scheduled_at, q.created_at) >= %s) ORDER BY p.score DESC LIMIT 3", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $r ) {
			self::duplicate( (int) $r['id'], 'queue' );
		}
	}
}
