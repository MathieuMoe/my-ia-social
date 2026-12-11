<?php
/**
 * Messagerie (Pro) : commentaires et mentions reçus sur Facebook, Instagram, Bluesky et Mastodon, au même endroit.
 * L'IA trie (question, compliment, réclamation, spam) et propose une réponse fondée uniquement sur vos réponses
 * validées et la fiche du produit. Réponse automatique et masquage du spam : seulement si vous les activez.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Inbox {

	const DB       = '1';
	const NETWORKS = array( 'facebook', 'instagram', 'bluesky', 'mastodon' );
	const CATS     = array( 'question' => 'Question', 'compliment' => 'Compliment', 'complaint' => 'Réclamation', 'spam' => 'Spam', 'other' => 'Autre' );

	public static function init() {
		if ( get_option( 'myias_inbox_db' ) !== self::DB ) {
			self::install();
		}
		add_action( 'myias_hourly', array( __CLASS__, 'cron' ) );
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_inbox', array( __CLASS__, 'page' ) );
		add_action( 'admin_post_myias_inbox', array( __CLASS__, 'post' ) );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . MYIAS_DB::t( 'messages' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				account_id bigint(20) unsigned NOT NULL DEFAULT 0,
				network varchar(32) NOT NULL DEFAULT '',
				remote_id varchar(191) NOT NULL DEFAULT '',
				parent varchar(191) NOT NULL DEFAULT '',
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(20) NOT NULL DEFAULT 'comment',
				author varchar(191) NOT NULL DEFAULT '',
				author_id varchar(191) NOT NULL DEFAULT '',
				text text NULL,
				data text NULL,
				at datetime NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'new',
				category varchar(20) NOT NULL DEFAULT '',
				known tinyint(1) NOT NULL DEFAULT 0,
				urgent tinyint(1) NOT NULL DEFAULT 0,
				suggestion text NULL,
				reply text NULL,
				replied_at datetime NULL,
				replied_by bigint(20) unsigned NOT NULL DEFAULT 0,
				alerted tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY net_remote (network, remote_id),
				KEY status_at (status, at)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'myias_inbox_db', self::DB, false );
	}

	public static function count_new() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . MYIAS_DB::t( 'messages' ) . " WHERE status = 'new' AND category <> 'spam'" ); // phpcs:ignore WordPress.DB
	}

	public static function pages( array $p ) {
		$n   = MYIAS_Plan::can( 'inbox' ) ? self::count_new() : 0;
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'dashboard' === $k ) {
				$out['inbox'] = array( 'Messages' . ( $n ? ' (' . $n . ')' : '' ), 'dashicons-format-chat', 'Pilotage', 'Commentaires et mentions de vos réseaux au même endroit, triés par l’IA, avec une réponse proposée.' );
			}
		}
		return $out;
	}

	public static function opt( $k ) {
		$d = array( 'inbox_faq' => '', 'inbox_auto_reply' => 0, 'inbox_auto_hide' => 0, 'inbox_alert' => 1, 'inbox_contact' => '' );
		return MYIAS_Settings::get( $k, $d[ $k ] ?? '' );
	}

	public static function get( $id ) {
		$m = MYIAS_DB::row( 'messages', (int) $id );
		if ( $m ) {
			$m['data'] = json_decode( (string) $m['data'], true ) ?: array();
		}
		return $m;
	}

	/* ------------------------------------------------------------------ Relevé */

	public static function cron() {
		if ( ! MYIAS_Plan::can( 'inbox' ) ) {
			return;
		}
		self::fetch();
		self::process();
		global $wpdb;
		// Six mois de conservation.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . MYIAS_DB::t( 'messages' ) . ' WHERE at < %s', gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Relève les messages de tous les comptes compatibles. @return int nouveaux messages */
	public static function fetch( array $only = array() ) {
		global $wpdb;
		$t    = MYIAS_DB::t( 'messages' );
		$errs = array();
		$new  = 0;
		foreach ( MYIAS_Accounts::all() as $a ) {
			if ( ! in_array( $a['network'], self::NETWORKS, true ) || 'ok' !== $a['status'] || ( $only && ! in_array( $a['network'], $only, true ) ) ) {
				continue;
			}
			$net = MYIAS_Networks::get( $a['network'] );
			$acc = MYIAS_Accounts::ready( $a['id'] );
			if ( ! $net || is_wp_error( $acc ) ) {
				continue;
			}
			$posts = array();
			foreach ( MYIAS_Posts::query( array( 'status' => array( 'published' ), 'from' => gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ), 'limit' => 100 ) ) as $p ) {
				if ( (int) $p['account_id'] === (int) $a['id'] && '' !== (string) $p['remote_id'] && count( $posts ) < 25 ) {
					$posts[] = array( 'id' => (int) $p['id'], 'remote_id' => (string) $p['remote_id'] );
				}
			}
			try {
				$list = $net->inbox( $acc, $posts );
			} catch ( \Throwable $e ) {
				$list = new WP_Error( 'myias', $e->getMessage() );
			}
			if ( is_wp_error( $list ) ) {
				$errs[ $a['id'] ] = $list->get_error_message();
				continue;
			}
			foreach ( $list as $m ) {
				if ( empty( $m['remote_id'] ) || '' === trim( (string) $m['text'] ) || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE network = %s AND remote_id = %s", $a['network'], $m['remote_id'] ) ) ) { // phpcs:ignore WordPress.DB
					continue;
				}
				MYIAS_DB::insert(
					'messages',
					array(
						'account_id' => (int) $a['id'],
						'network'    => $a['network'],
						'remote_id'  => mb_substr( (string) $m['remote_id'], 0, 191 ),
						'parent'     => mb_substr( (string) $m['parent'], 0, 191 ),
						'post_id'    => (int) $m['post_id'],
						'kind'       => 'mention' === $m['kind'] ? 'mention' : 'comment',
						'author'     => mb_substr( sanitize_text_field( (string) $m['author'] ), 0, 191 ),
						'author_id'  => mb_substr( (string) $m['author_id'], 0, 191 ),
						'text'       => mb_substr( sanitize_textarea_field( (string) $m['text'] ), 0, 5000 ),
						'data'       => wp_json_encode( (array) $m['data'] ),
						'at'         => (string) $m['at'],
						'status'     => 'new',
						'created_at' => MYIAS_DB::now(),
					)
				);
				$new++;
				// Un client signale une panne du site : My IA Doctor (s'il est là) enquête.
				if ( class_exists( 'MYIA_Doctor_Link' ) && method_exists( 'MYIA_Doctor_Link', 'is_issue' ) && MYIA_Doctor_Link::is_issue( (string) $m['text'] ) ) {
					$lp = $m['post_id'] ? MYIAS_Posts::get( (int) $m['post_id'] ) : null;
					MYIAS_Trends::report( $lp && $lp['link'] ? $lp['link'] : home_url( '/' ), 'un client signale un problème en commentaire sur ' . $a['network'] . ' : « ' . mb_substr( (string) $m['text'], 0, 300 ) . ' »' );
				}
			}
		}
		update_option( 'myias_inbox_err', $only ? array_diff_key( (array) get_option( 'myias_inbox_err', array() ), array_flip( array_column( array_filter( MYIAS_Accounts::all(), function ( $a ) use ( $only ) {
			return in_array( $a['network'], $only, true );
		} ), 'id' ) ) ) + $errs : $errs, false );
		if ( ! $only ) {
			update_option( 'myias_inbox_fetched', time(), false );
		}
		return $new;
	}

	/** Tri, réponses proposées, alertes et automatismes choisis. */
	public static function process() {
		global $wpdb;
		$t   = MYIAS_DB::t( 'messages' );
		$ids = (array) $wpdb->get_col( "SELECT id FROM $t WHERE status = 'new' AND category = '' ORDER BY at ASC LIMIT 15" ); // phpcs:ignore WordPress.DB
		if ( MYIAS_AI::chain( true ) ) {
			foreach ( $ids as $id ) {
				self::classify( (int) $id );
			}
		}
		// Alertes : réclamation ou message urgent.
		if ( self::opt( 'inbox_alert' ) ) {
			$hot = (array) $wpdb->get_results( "SELECT id FROM $t WHERE status = 'new' AND alerted = 0 AND (category = 'complaint' OR urgent = 1) LIMIT 20", ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( $hot ) {
				$body = '';
				foreach ( $hot as $r ) {
					$m     = self::get( $r['id'] );
					$n     = MYIAS_Networks::get( $m['network'] );
					$body .= ( $n ? $n->label : $m['network'] ) . ' — ' . $m['author'] . " :\n« " . wp_trim_words( $m['text'], 40 ) . " »\n\n";
					MYIAS_DB::update( 'messages', array( 'alerted' => 1 ), $m['id'] );
				}
				$to = MYIAS_Settings::get( 'report_email', '' );
				wp_mail( $to ? $to : get_option( 'admin_email' ), '[MyIASocial] ' . count( $hot ) . ' message(s) à traiter vite', $body . MYIAS_Admin::url( 'inbox' ) );
			}
		}
		// Spam masqué (Facebook, Instagram).
		if ( self::opt( 'inbox_auto_hide' ) ) {
			foreach ( (array) $wpdb->get_col( "SELECT id FROM $t WHERE status = 'new' AND category = 'spam' AND network IN ('facebook','instagram') LIMIT 20" ) as $id ) { // phpcs:ignore WordPress.DB
				self::hide( (int) $id, 0 );
			}
		}
		// Réponse automatique : seulement les questions dont la réponse figure dans vos réponses validées, après 10 minutes.
		if ( self::opt( 'inbox_auto_reply' ) ) {
			$today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE replied_by = 0 AND status = 'answered' AND replied_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
			$rows  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE status = 'new' AND category = 'question' AND known = 1 AND urgent = 0 AND suggestion <> '' AND created_at < %s LIMIT 10", gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $id ) {
				if ( $today++ >= 30 ) {
					break;
				}
				$m = self::get( $id );
				self::send( (int) $id, (string) $m['suggestion'], 0 );
			}
		}
	}

	/** Contexte de la boutique pour répondre (produit de la publication). */
	private static function context( array $m ) {
		$o = '';
		$p = $m['post_id'] ? MYIAS_Posts::get( (int) $m['post_id'] ) : null;
		if ( $p ) {
			$o   .= 'Publication commentée : ' . wp_trim_words( $p['content'], 60 ) . "\n";
			$prod = MYIAS_Guard::product( $p );
			if ( $prod ) {
				$o .= 'Produit : ' . $prod->get_name() . ' — prix ' . wp_strip_all_tags( html_entity_decode( wc_price( wc_get_price_to_display( $prod ) ) ) ) . ' — ' . ( $prod->is_in_stock() ? 'en stock' : 'en rupture de stock' ) . ' — ' . get_permalink( $prod->get_id() ) . "\n";
			} elseif ( $p['link'] ) {
				$o .= 'Lien de la publication : ' . $p['link'] . "\n";
			}
		}
		return $o;
	}

	/** Tri et réponse proposée par l'IA. */
	public static function classify( $id ) {
		$m = self::get( $id );
		if ( ! $m ) {
			return new WP_Error( 'myias', 'Message introuvable.' );
		}
		$faq     = trim( (string) self::opt( 'inbox_faq' ) );
		$contact = (string) self::opt( 'inbox_contact' );
		$contact = $contact ? $contact : home_url( '/' );
		$net     = MYIAS_Networks::get( $m['network'] );
		$j       = MYIAS_Studio::ask_json(
			'Tu gères les commentaires publics des réseaux sociaux de cette entreprise. ' . MYIAS_Studio::brand()
			. "Réponses validées par l’entreprise (seule source autorisée pour les informations pratiques) :\n" . ( $faq ? $faq : '(aucune)' ) . "\n"
			. 'Règles : réponds uniquement avec les réponses validées et les données du produit ; si l’information manque, remercie et invite à écrire en message privé ou via ' . $contact . ' (known = false) ; '
			. 'ne demande ni ne donne jamais de données personnelles ni d’information sur une commande en public ; aucune promesse ni geste commercial ; 1 à 3 phrases, dans la langue du message, au ton de la marque ; '
			. 'pas de réponse aux spams. urgent = true pour un problème de sécurité, de santé, une menace, ou un client très mécontent. '
			. ( $net && $net->limit ? 'Longueur maximale : ' . min( 1000, $net->limit - 40 ) . ' caractères. ' : '' )
			. 'Format : {"category":"question|compliment|complaint|spam|other","known":true|false,"urgent":true|false,"reply":"…"}',
			self::context( $m ) . "\nMessage de " . $m['author'] . " :\n" . $m['text'],
			false
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$cat   = isset( self::CATS[ $j['category'] ?? '' ] ) ? $j['category'] : 'other';
		$reply = 'spam' === $cat || ! is_string( $j['reply'] ?? null ) ? '' : mb_substr( sanitize_textarea_field( $j['reply'] ), 0, 1000 );
		MYIAS_DB::update( 'messages', array( 'category' => $cat, 'known' => ! empty( $j['known'] ) && $faq ? 1 : 0, 'urgent' => empty( $j['urgent'] ) ? 0 : 1, 'suggestion' => $reply ), $id );
		return true;
	}

	/* ------------------------------------------------------------------ Actions */

	/**
	 * Envoie une réponse publique. $user 0 = réponse automatique ; $label : mention « réponse automatique »
	 * exigée par le règlement européen sur l'IA quand l'IA répond seule (désactivable pour un texte écrit par vous).
	 */
	public static function send( $id, $text, $user, $label = true ) {
		$m    = self::get( $id );
		$text = trim( (string) $text );
		if ( ! $m || '' === $text ) {
			return new WP_Error( 'myias', 'Réponse vide.' );
		}
		if ( in_array( $m['status'], array( 'answered', 'hidden' ), true ) ) {
			return new WP_Error( 'myias', 'Ce message a déjà été traité.' );
		}
		foreach ( preg_split( '/[,\n;]+/', (string) MYIAS_Guard::opt( 'guard_words' ) ) as $w ) {
			$w = trim( $w );
			if ( '' !== $w && false !== mb_stripos( $text, $w ) ) {
				return new WP_Error( 'myias', 'Garde-fou : la réponse contient « ' . $w . ' ».' );
			}
		}
		$net = MYIAS_Networks::get( $m['network'] );
		$acc = MYIAS_Accounts::ready( $m['account_id'] );
		if ( ! $net || is_wp_error( $acc ) ) {
			return is_wp_error( $acc ) ? $acc : new WP_Error( 'myias', 'Réseau inconnu.' );
		}
		if ( ! $user && $label && class_exists( 'MYIAS_AIAct' ) ) {
			$text = MYIAS_AIAct::reply_label( $text, $net->limit );
		}
		$r = $net->reply( $acc, $m, $text );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		MYIAS_DB::update( 'messages', array( 'status' => 'answered', 'reply' => $text, 'replied_at' => MYIAS_DB::now(), 'replied_by' => (int) $user ), $id );
		return true;
	}

	public static function hide( $id, $user ) {
		$m   = self::get( $id );
		$net = $m ? MYIAS_Networks::get( $m['network'] ) : null;
		$acc = $m ? MYIAS_Accounts::ready( $m['account_id'] ) : null;
		if ( ! $net || ! $acc || is_wp_error( $acc ) ) {
			return new WP_Error( 'myias', 'Compte introuvable.' );
		}
		$r = $net->hide( $acc, $m );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		MYIAS_DB::update( 'messages', array( 'status' => 'hidden', 'replied_at' => MYIAS_DB::now(), 'replied_by' => (int) $user ), $id );
		return true;
	}

	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_inbox' );
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$args = array( 'f' => isset( $_POST['f'] ) ? sanitize_key( wp_unslash( $_POST['f'] ) ) : 'new' );
		$msg  = '';
		if ( ! MYIAS_Plan::can( 'inbox' ) ) {
			$do = '';
		}
		switch ( $do ) {
			case 'send':
				$r   = self::send( $id, isset( $_POST['reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reply'] ) ) : '', get_current_user_id() );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Réponse publiée.';
				break;
			case 'hide':
				$r   = self::hide( $id, get_current_user_id() );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Commentaire masqué.';
				break;
			case 'done':
			case 'reopen':
				MYIAS_DB::update( 'messages', array( 'status' => 'done' === $do ? 'done' : 'new' ), $id );
				$msg = 'done' === $do ? 'Message classé.' : 'Message remis à traiter.';
				break;
			case 'suggest':
				$r   = self::classify( $id );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Nouvelle réponse proposée.';
				break;
			case 'refresh':
				if ( get_transient( 'myias_inbox_busy' ) ) {
					$msg = 'Relevé déjà fait il y a moins de 2 minutes.';
					break;
				}
				set_transient( 'myias_inbox_busy', 1, 2 * MINUTE_IN_SECONDS );
				$n = self::fetch();
				self::process();
				$msg = $n ? $n . ' nouveau(x) message(s).' : 'Aucun nouveau message.';
				break;
			case 'settings':
				if ( current_user_can( 'manage_options' ) ) {
					MYIAS_Settings::update(
						array(
							'inbox_faq'        => isset( $_POST['inbox_faq'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['inbox_faq'] ) ), 0, 8000 ) : '',
							'inbox_contact'    => isset( $_POST['inbox_contact'] ) ? esc_url_raw( wp_unslash( $_POST['inbox_contact'] ) ) : '',
							'inbox_auto_reply' => empty( $_POST['inbox_auto_reply'] ) ? 0 : 1,
							'inbox_auto_hide'  => empty( $_POST['inbox_auto_hide'] ) ? 0 : 1,
							'inbox_alert'      => empty( $_POST['inbox_alert'] ) ? 0 : 1,
						)
					);
					$msg = 'Réglages enregistrés.';
				}
				break;
		}
		wp_safe_redirect( add_query_arg( array_merge( $args, array( 'myias_msg' => rawurlencode( $msg ) ) ), MYIAS_Admin::url( 'inbox' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ Interface */

	private static function form( $do, $id, $f, $inner, $class = 'myias-inline' ) {
		return '<form method="post" class="' . $class . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_inbox', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_inbox"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="f" value="' . esc_attr( $f ) . '">' . $inner . '</form>';
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'inbox' ) ) {
			echo MYIAS_Plan::lock( 'Messagerie' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		global $wpdb;
		$t     = MYIAS_DB::t( 'messages' );
		$f     = isset( $_GET['f'] ) ? sanitize_key( wp_unslash( $_GET['f'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs  = array( 'new' => 'À traiter', 'answered' => 'Répondus', 'done' => 'Classés et masqués', 'all' => 'Tous', 'dm' => 'Commentaire → message privé' );
		$f     = isset( $tabs[ $f ] ) ? $f : 'new';
		if ( 'dm' === $f ) {
			echo '<div class="myias-tabs">';
			foreach ( $tabs as $k => $l ) {
				echo '<a class="' . ( $k === $f ? 'is-on' : '' ) . '" href="' . esc_url( MYIAS_Admin::url( 'inbox', array( 'f' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
			}
			echo '</div>';
			MYIAS_Triggers::page();
			return;
		}
		$where = array( 'new' => "status = 'new'", 'answered' => "status = 'answered'", 'done' => "status IN ('done','hidden')", 'all' => '1=1' )[ $f ];
		$rows  = (array) $wpdb->get_results( "SELECT * FROM $t WHERE $where ORDER BY urgent DESC, " . ( 'new' === $f ? "category = 'spam' ASC, " : '' ) . 'at DESC LIMIT 60', ARRAY_A ); // phpcs:ignore WordPress.DB
		$compat = array_filter( MYIAS_Accounts::all(), function ( $a ) {
			return in_array( $a['network'], self::NETWORKS, true );
		} );
		$fetched = (int) get_option( 'myias_inbox_fetched', 0 );
		echo '<div class="myias-tabs">';
		foreach ( $tabs as $k => $l ) {
			echo '<a class="' . ( $k === $f ? 'is-on' : '' ) . '" href="' . esc_url( MYIAS_Admin::url( 'inbox', array( 'f' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo self::form( 'refresh', 0, $f, '<button class="button">Actualiser</button>' ) . ' <small class="myias-muted">' . ( $fetched ? 'Relevé ' . esc_html( human_time_diff( $fetched ) ) . ' plus tôt · ' : '' ) . 'automatique toutes les heures</small></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $compat ) {
			echo '<div class="myias-notice">Connectez un compte Facebook, Instagram, Bluesky ou Mastodon pour recevoir ses commentaires ici.</div>';
		}
		foreach ( (array) get_option( 'myias_inbox_err', array() ) as $aid => $e ) {
			$a = MYIAS_DB::row( 'accounts', (int) $aid );
			echo '<div class="myias-notice is-warn">' . esc_html( ( $a ? $a['name'] . ' : ' : '' ) . $e ) . '</div>';
		}
		if ( ! $rows ) {
			echo '<div class="myias-card"><p class="myias-empty">' . ( 'new' === $f ? 'Aucun message à traiter. 🎉' : 'Aucun message.' ) . '</p></div>';
		}
		foreach ( $rows as $m ) {
			$n    = MYIAS_Networks::get( $m['network'] );
			$p    = $m['post_id'] ? MYIAS_Posts::get( (int) $m['post_id'] ) : null;
			$cat  = $m['category'] ? ( self::CATS[ $m['category'] ] ?? '' ) : 'à trier';
			$tone = array( 'complaint' => ' is-bad', 'spam' => ' is-muted', 'question' => ' is-moyen', 'compliment' => ' is-fort' )[ $m['category'] ] ?? '';
			echo '<article class="myias-card myias-msg' . ( $m['urgent'] ? ' is-urgent' : '' ) . '"><header>' . MYIAS_Networks::badge( $m['network'] ) . ' <b>' . esc_html( $m['author'] ? $m['author'] : 'Anonyme' ) . '</b> <span class="myias-tag' . esc_attr( $tone ) . '">' . esc_html( $cat ) . '</span>' . ( $m['urgent'] ? ' <span class="myias-tag is-bad">urgent</span>' : '' ) . ' <small class="myias-muted">' . esc_html( MYIAS_Posts::utc_to_local( $m['at'], 'j M H:i' ) ) . ( 'mention' === $m['kind'] ? ' · mention' : '' ) . '</small></header>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<p class="myias-msg-text">' . nl2br( esc_html( $m['text'] ) ) . '</p>';
			if ( $p ) {
				echo '<p class="myias-muted myias-msg-on">Sur : ' . ( $p['remote_url'] ? '<a href="' . esc_url( $p['remote_url'] ) . '" target="_blank" rel="noopener">' : '' ) . esc_html( wp_trim_words( $p['content'], 12 ) ) . ( $p['remote_url'] ? '</a>' : '' ) . '</p>';
			}
			if ( 'answered' === $m['status'] ) {
				echo '<p class="myias-msg-reply"><b>' . ( (int) $m['replied_by'] ? 'Votre réponse' : 'Réponse automatique' ) . ' :</b> ' . esc_html( $m['reply'] ) . '</p>';
			} elseif ( 'new' === $m['status'] && 'spam' !== $m['category'] ) {
				$inner = '<textarea name="reply" rows="2" class="large-text" maxlength="' . (int) ( $n && $n->limit ? min( 1000, $n->limit ) : 1000 ) . '" placeholder="Votre réponse publique">' . esc_textarea( (string) $m['suggestion'] ) . '</textarea>' . ( $m['category'] && ! $m['known'] && 'question' === $m['category'] ? '<small class="myias-muted">Réponse non trouvée dans vos réponses validées : complétez avant d’envoyer.</small>' : '' ) . '<p><button class="button button-primary">Répondre publiquement</button></p>';
				echo self::form( 'send', $m['id'], $f, $inner, 'myias-msg-form' ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<p class="myias-actions">';
			if ( 'new' === $m['status'] ) {
				echo self::form( 'suggest', $m['id'], $f, '<button class="button-link">Proposer une autre réponse</button>' ) . ' · ' . self::form( 'done', $m['id'], $f, '<button class="button-link">Classer sans répondre</button>' ); // phpcs:ignore WordPress.Security.EscapeOutput
				if ( in_array( $m['network'], array( 'facebook', 'instagram' ), true ) ) {
					echo ' · ' . self::form( 'hide', $m['id'], $f, '<button class="button-link myias-danger">Masquer le commentaire</button>' ); // phpcs:ignore WordPress.Security.EscapeOutput
				}
			} elseif ( 'done' === $m['status'] ) {
				echo self::form( 'reopen', $m['id'], $f, '<button class="button-link">Remettre à traiter</button>' ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</p></article>';
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c = function ( $k, $l ) {
			return '<label class="myias-check"><input type="checkbox" name="' . $k . '" value="1"' . checked( (int) self::opt( $k ), 1, false ) . '> ' . $l . '</label>';
		};
		$inner = '<h3>Réglages</h3><label class="myias-block">Vos réponses validées <small class="myias-muted">(livraison, retours, horaires, paiement… : l’IA ne répond qu’avec ces informations)</small><textarea name="inbox_faq" rows="6" class="large-text" placeholder="Livraison : 48 h en France métropolitaine, offerte dès 90 €.&#10;Retours : 14 jours, formulaire sur la page Contact.">' . esc_textarea( self::opt( 'inbox_faq' ) ) . '</textarea></label>'
			. '<label class="myias-block">Page de contact <input type="url" name="inbox_contact" class="regular-text" value="' . esc_attr( self::opt( 'inbox_contact' ) ) . '" placeholder="' . esc_attr( home_url( '/contact/' ) ) . '"></label>'
			. $c( 'inbox_alert', 'M’alerter par e-mail en cas de réclamation ou de message urgent' )
			. $c( 'inbox_auto_reply', 'Répondre automatiquement aux questions dont la réponse figure dans mes réponses validées <small class="myias-muted">(après 10 minutes, 30 par jour au plus, jamais aux réclamations)</small>' )
			. $c( 'inbox_auto_hide', 'Masquer automatiquement le spam sur Facebook et Instagram' )
			. '<p><button class="button button-primary">Enregistrer</button></p><p class="myias-muted">Facebook et Instagram : pour lire et répondre aux commentaires, reconnectez vos comptes une fois (nouvelle autorisation « commentaires »). Les messages privés reçus ne sont pas encore affichés ici ; l’onglet « Commentaire → message privé » envoie des messages privés en réponse à un mot-clé.</p>';
		echo self::form( 'settings', 0, $f, $inner, 'myias-card' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
