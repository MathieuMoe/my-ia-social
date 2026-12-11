<?php
/**
 * Agences : validation des publications par le client, rapport mensuel PDF, liens suivis par employé,
 * serveur de connexion propre, et accès de Claude / ChatGPT (voir MYIAS_MCP).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Agency {

	const DB   = '1';
	const TEAM = 'myias_team';

	public static function init() {
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		foreach ( array( 'review', 'team', 'agency', 'aiaccess' ) as $p ) {
			add_action( 'myias_page_' . $p, array( __CLASS__, 'page_' . $p ) );
		}
		add_action( 'admin_post_myias_agency', array( __CLASS__, 'post' ) );
		add_action( 'admin_post_myias_report_pdf', array( __CLASS__, 'download' ) );
		add_action( 'admin_enqueue_scripts', function () {
			if ( 'agency' === MYIAS_Admin::current() && isset( $_GET['page'] ) && 'myiasocial-agency' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
				wp_enqueue_media();
			}
		} );
		add_action( 'template_redirect', array( __CLASS__, 'front' ), 0 );
		add_action( 'myias_daily', array( __CLASS__, 'monthly' ) );
		add_action( 'myias_hourly', array( __CLASS__, 'team_notify' ) );
		if ( get_option( 'myias_agency_db' ) !== self::DB ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . MYIAS_DB::t( 'reviews' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token_hash char(64) NOT NULL DEFAULT '',
				token text NULL,
				client varchar(191) NOT NULL DEFAULT '',
				email varchar(191) NOT NULL DEFAULT '',
				message text NULL,
				items longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				decided_at datetime NULL,
				PRIMARY KEY  (id),
				KEY token_hash (token_hash),
				KEY status (status)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'myias_agency_db', self::DB, false );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			if ( 'networks' === $k ) {
				$out['team'] = array( 'Équipe', 'dashicons-groups', 'Analyser', 'Vos collaborateurs relaient les publications avec leur propre lien : voyez qui apporte des clics et des ventes.' );
			}
			if ( 'license' === $k ) {
				$out['agency']   = array( 'Rapport et agence', 'dashicons-media-document', 'Configurer', 'Rapport mensuel PDF à vos couleurs, espace client et serveur de connexion des réseaux.' );
				$out['aiaccess'] = array( 'Claude et ChatGPT', 'dashicons-rest-api', 'Configurer', 'Préparez vos publications en discutant avec votre assistant IA.' );
			}
			$out[ $k ] = $v;
			if ( 'posts' === $k ) {
				$out['review'] = array( 'Validation client', 'dashicons-yes-alt', 'Créer', 'Votre client relit et valide les publications avant leur mise en ligne, sans compte WordPress.' );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Réglages */

	public static function opt( $k ) {
		$d = array( 'agency_name' => '', 'agency_logo' => 0, 'agency_color' => '#7c3aed', 'agency_client' => '', 'agency_monthly' => 0, 'agency_email' => '', 'relay_server' => '', 'portal_on' => 0 );
		return MYIAS_Settings::get( $k, $d[ $k ] ?? '' );
	}

	public static function color() {
		$c = (string) self::opt( 'agency_color' );
		return preg_match( '/^#[0-9a-f]{6}$/i', $c ) ? $c : '#7c3aed';
	}

	public static function agency_name() {
		$n = (string) self::opt( 'agency_name' );
		return $n ? $n : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	private static function back( $page, $msg ) {
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( $page ) ) );
		exit;
	}

	private static function form( $do, $class = 'myias-card' ) {
		return '<form method="post" class="' . esc_attr( $class ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_agency', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_agency"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	}

	private static function in( $k ) {
		return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/** Tous les formulaires de ces pages. */
	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_agency' );
		$do = sanitize_key( self::in( 'do' ) );
		if ( in_array( $do, array( 'team_add', 'team_del', 'team_ok', 'team_set', 'brand', 'relay', 'mcp', 'portal' ), true ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		if ( ! MYIAS_Plan::pro() && ! in_array( $do, array( 'review_close', 'team_del' ), true ) ) {
			self::back( 'license', 'Cette fonction fait partie de MyIASocial Pro.' );
		}
		switch ( $do ) {
			case 'review_new':
				$ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
				$r   = self::review_create( $ids, self::in( 'client' ), sanitize_email( self::in( 'email' ) ), isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '', ! empty( $_POST['send'] ) );
				self::back( 'review', is_wp_error( $r ) ? $r->get_error_message() : $r );
				break;
			case 'review_close':
				MYIAS_DB::update( 'reviews', array( 'status' => 'closed' ), (int) self::in( 'id' ) );
				self::back( 'review', 'Lien désactivé. Les publications non validées restent en brouillon.' );
				break;
			case 'team_add':
				$nid = self::team_add( self::in( 'name' ), sanitize_email( self::in( 'email' ) ) );
				if ( $nid ) {
					self::welcome( self::team()[ $nid ] );
				}
				self::back( 'team', $nid ? ( self::team()[ $nid ]['email'] ? 'Collaborateur ajouté : son lien lui a été envoyé.' : 'Collaborateur ajouté : envoyez-lui son lien personnel.' ) : 'Indiquez un nom.' );
				break;
			case 'team_ok':
				$t   = self::team();
				$tid = (int) self::in( 'id' );
				if ( isset( $t[ $tid ] ) ) {
					$t[ $tid ]['pending'] = 0;
					update_option( self::TEAM, $t, false );
					self::welcome( $t[ $tid ] );
				}
				self::back( 'team', 'Inscription acceptée : son lien personnel lui a été envoyé.' );
				break;
			case 'team_set':
				MYIAS_Settings::update( array( 'team_notify' => empty( $_POST['team_notify'] ) ? 0 : 1, 'team_board' => empty( $_POST['team_board'] ) ? 0 : 1 ) );
				if ( ! empty( $_POST['newlink'] ) ) {
					delete_option( 'myias_team_invite' );
				}
				self::back( 'team', ! empty( $_POST['newlink'] ) ? 'Nouveau lien d’invitation : l’ancien ne marche plus.' : 'Réglages enregistrés.' );
				break;
			case 'portal':
				MYIAS_Settings::update( array( 'portal_on' => empty( $_POST['portal_on'] ) ? 0 : 1 ) );
				if ( ! empty( $_POST['newlink'] ) || ! preg_match( '/^[a-f0-9]{32}$/', (string) get_option( 'myias_portal', '' ) ) ) {
					update_option( 'myias_portal', bin2hex( random_bytes( 16 ) ), false );
				}
				self::back( 'agency', 'Espace client enregistré.' );
				break;
			case 'team_del':
				$t = self::team();
				unset( $t[ (int) self::in( 'id' ) ] );
				update_option( self::TEAM, $t, false );
				self::back( 'team', 'Lien personnel désactivé. Ses résultats passés restent dans Liens suivis.' );
				break;
			case 'brand':
				$color = self::in( 'agency_color' );
				MYIAS_Settings::update( array( 'agency_name' => self::in( 'agency_name' ), 'agency_client' => self::in( 'agency_client' ), 'agency_logo' => (int) self::in( 'agency_logo' ), 'agency_color' => preg_match( '/^#[0-9a-f]{6}$/i', $color ) ? $color : '#7c3aed', 'agency_monthly' => empty( $_POST['agency_monthly'] ) ? 0 : 1, 'agency_email' => sanitize_email( self::in( 'agency_email' ) ) ) );
				self::back( 'agency', 'Réglages du rapport enregistrés.' );
				break;
			case 'relay':
				self::back( 'agency', self::relay_save( isset( $_POST['relay_server'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['relay_server'] ) ) ) : '' ) );
				break;
			case 'mcp':
				$c          = MYIAS_MCP::config();
				$c['on']    = empty( $_POST['on'] ) ? 0 : 1;
				$c['in_url'] = empty( $_POST['in_url'] ) ? 0 : 1;
				$lv         = self::in( 'level' );
				$c['level'] = isset( MYIAS_MCP::LEVELS[ $lv ] ) ? $lv : 'draft';
				update_option( MYIAS_MCP::OPTION, $c, false );
				if ( ! empty( $_POST['new'] ) ) {
					// Montré une seule fois, à cet administrateur, dans les 5 minutes.
					set_transient( 'myias_mcp_show_' . get_current_user_id(), MYIAS_Settings::encrypt( MYIAS_MCP::new_token() ), 300 );
				} elseif ( ! empty( $_POST['revoke'] ) ) {
					update_option( MYIAS_MCP::OPTION, array( 'hash' => '', 'on' => 0 ) + $c, false );
				}
				self::back( 'aiaccess', 'Accès enregistré.' );
				break;
		}
		self::back( 'dashboard', 'Action inconnue.' );
	}

	/* ------------------------------------------------------------------ Validation par le client */

	private static function reviews( $limit = 30 ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . MYIAS_DB::t( 'reviews' ) . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	private static function open_reviews() {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . MYIAS_DB::t( 'reviews' ) . " WHERE status = 'pending' AND expires_at > %s", MYIAS_DB::now() ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/** La publication attend-elle la réponse d'un client ? */
	public static function pending( $post_id ) {
		foreach ( self::open_reviews() as $r ) {
			foreach ( json_decode( (string) $r['items'], true ) ?: array() as $it ) {
				if ( (int) $it['id'] === (int) $post_id && 'pending' === $it['state'] ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Empreinte de ce que le client voit : s'il change entre-temps, sa validation n'est pas prise en compte. */
	public static function fingerprint( array $p ) {
		return substr( hash( 'sha256', $p['content'] . '|' . wp_json_encode( $p['media'] ) . '|' . $p['link'] ), 0, 16 );
	}

	/** Demande de validation : les publications programmées repassent en brouillon jusqu'à l'accord du client. */
	public static function review_create( array $ids, $client, $email, $message, $send ) {
		$items = array();
		foreach ( array_slice( array_unique( $ids ), 0, 40 ) as $id ) {
			$p = MYIAS_Posts::get( $id );
			if ( ! $p || ! in_array( $p['status'], array( 'draft', 'scheduled' ), true ) || self::pending( $id ) ) {
				continue;
			}
			$when = 'scheduled' === $p['status'] ? MYIAS_Posts::utc_to_local( $p['scheduled_at'] ) : '';
			if ( $when ) {
				MYIAS_Posts::update( $id, array( 'when' => 'draft' ) );
			}
			$items[] = array( 'id' => (int) $id, 'when' => $when, 'state' => 'pending', 'comment' => '' );
		}
		if ( ! $items ) {
			return new WP_Error( 'myias', 'Choisissez au moins une publication (brouillon ou programmée) qui n’attend pas déjà une validation.' );
		}
		$token = bin2hex( random_bytes( 24 ) );
		$rid   = MYIAS_DB::insert( 'reviews', array( 'token_hash' => hash( 'sha256', $token ), 'token' => MYIAS_Settings::encrypt( $token ), 'client' => mb_substr( $client, 0, 190 ), 'email' => $email, 'message' => $message, 'items' => wp_json_encode( $items ), 'status' => 'pending', 'created_by' => get_current_user_id(), 'created_at' => MYIAS_DB::now(), 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ) );
		if ( ! $rid ) {
			// Enregistrement impossible : les dates sont remises.
			foreach ( $items as $it ) {
				if ( $it['when'] ) {
					MYIAS_Posts::update( $it['id'], array( 'when' => $it['when'] ) );
				}
			}
			return new WP_Error( 'myias', 'La demande n’a pas pu être enregistrée.' );
		}
		$msg = 'Demande de validation créée : copiez le lien ci-dessous pour votre client.';
		if ( $send && is_email( $email ) ) {
			$ok  = wp_mail( $email, '[' . self::agency_name() . '] ' . count( $items ) . ' publication(s) à valider', ( $client ? 'Bonjour ' . $client . ',' : 'Bonjour,' ) . "\n\n" . ( $message ? $message . "\n\n" : '' ) . "Relisez et validez les publications ici (aucun compte nécessaire, lien valable 30 jours) :\n" . self::review_url( $token ) . "\n\n" . self::agency_name() );
			$msg = $ok ? 'Lien de validation envoyé à ' . $email . '.' : 'Demande créée, mais l’e-mail n’est pas parti : copiez le lien ci-dessous.';
		}
		return $msg;
	}

	public static function review_url( $token ) {
		return add_query_arg( 'myias_review', $token, home_url( '/' ) );
	}

	private static function by_token( $token ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . MYIAS_DB::t( 'reviews' ) . " WHERE token_hash = %s AND status IN ('pending','done') AND expires_at > %s", hash( 'sha256', $token ), MYIAS_DB::now() ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Réponses du client.
	 *
	 * @param array $answers id => array(choice: ok|no, comment, fp)
	 * @return array messages affichés au client
	 */
	public static function review_answer( array $review, array $answers ) {
		global $wpdb;
		$lock = 'myias_review_' . (int) $review['id'];
		// Deux envois en même temps (double clic) : un seul passe.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) { // phpcs:ignore WordPress.DB
			return array( 'Réponse déjà en cours d’enregistrement.' );
		}
		$review = MYIAS_DB::row( 'reviews', $review['id'] );
		$items  = json_decode( (string) $review['items'], true ) ?: array();
		$say    = array();
		$mail   = array();
		if ( 'pending' === $review['status'] ) {
			foreach ( $items as &$it ) {
				$a = $answers[ $it['id'] ] ?? null;
				if ( 'pending' !== $it['state'] || ! is_array( $a ) || ! in_array( $a['choice'] ?? '', array( 'ok', 'no' ), true ) ) {
					continue;
				}
				$p = MYIAS_Posts::get( $it['id'] );
				if ( ! $p || 'draft' !== $p['status'] ) {
					$it['state'] = 'gone';
					continue;
				}
				$comment = mb_substr( sanitize_textarea_field( (string) ( is_string( $a['comment'] ?? null ) ? $a['comment'] : '' ) ), 0, 1000 );
				if ( 'no' === $a['choice'] ) {
					$it['state']   = 'changes';
					$it['comment'] = $comment;
				} elseif ( ! hash_equals( self::fingerprint( $p ), (string) ( is_string( $a['fp'] ?? null ) ? $a['fp'] : '' ) ) ) {
					$say[] = 'Une publication a été modifiée pendant votre lecture : relisez-la avant de la valider.';
					continue;
				} else {
					$utc  = $it['when'] ? MYIAS_Posts::local_to_utc( $it['when'] ) : '';
					$when = $utc && strtotime( $utc . ' UTC' ) > time() + 300 ? $it['when'] : 'queue';
					$r    = MYIAS_Posts::update( $it['id'], array( 'when' => $when ) );
					if ( is_wp_error( $r ) ) {
						$say[] = 'Une publication n’a pas pu être programmée.';
						continue;
					}
					MYIAS_AIAct::reviewed( $it['id'], 'client : ' . ( $review['client'] ? $review['client'] : 'validation par lien' ) );
					$it['state']   = 'ok';
					$it['comment'] = $comment;
				}
				$n      = MYIAS_Networks::get( $p['network'] );
				$mail[] = ( 'ok' === $it['state'] ? 'VALIDÉE' : 'À MODIFIER' ) . ' — ' . ( $n ? $n->label : $p['network'] ) . ' : ' . wp_trim_words( $p['content'], 14 ) . ( $comment ? "\n    « " . $comment . ' »' : '' );
			}
			unset( $it );
			$left = count( wp_list_filter( $items, array( 'state' => 'pending' ) ) );
			MYIAS_DB::update( 'reviews', array( 'items' => wp_json_encode( $items ), 'status' => $left ? 'pending' : 'done', 'decided_at' => MYIAS_DB::now() ), $review['id'] );
		}
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB
		if ( $mail ) {
			$to = MYIAS_Settings::get( 'report_email', '' );
			$u  = get_userdata( (int) $review['created_by'] );
			wp_mail( $u && $u->user_email ? $u->user_email : ( $to ? $to : get_option( 'admin_email' ) ), '[MyIASocial] Réponse de ' . ( $review['client'] ? $review['client'] : 'votre client' ), implode( "\n\n", $mail ) . "\n\n" . MYIAS_Admin::url( 'review' ) );
			array_unshift( $say, 'Merci, votre réponse est enregistrée.' );
		}
		return array_values( array_unique( $say ) );
	}

	public static function page_review() {
		if ( ! MYIAS_Plan::pro() ) {
			echo MYIAS_Plan::lock( 'Validation client' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$posts = MYIAS_Posts::query( array( 'status' => array( 'draft', 'scheduled' ), 'limit' => 60 ) );
		echo self::form( 'review_new' ) . '<h3>Nouvelle demande</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $posts ) {
			echo '<p class="myias-empty">Aucun brouillon ni publication programmée. <a href="' . esc_url( MYIAS_Admin::url( 'studio' ) ) . '">Créer une publication</a></p></form>';
		} else {
			echo '<p class="myias-muted">Les publications programmées sont mises en attente : elles partent à la date prévue seulement si le client valide (au prochain créneau libre si la date est passée).</p><ul class="myias-list myias-pick">';
			foreach ( $posts as $p ) {
				$wait = self::pending( (int) $p['id'] );
				echo '<li><label class="myias-check"><input type="checkbox" name="ids[]" value="' . (int) $p['id'] . '"' . ( $wait ? ' disabled' : '' ) . '> ' . MYIAS_Networks::badge( $p['network'] ) . ' <span>' . esc_html( wp_trim_words( $p['content'], 16 ) ) . ' <small>' . esc_html( $wait ? 'attend déjà une validation' : ( 'scheduled' === $p['status'] ? MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'j M H:i' ) : 'brouillon' ) ) . '</small></span></label></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul><div class="myias-row2"><label>Nom du client<input type="text" name="client" maxlength="100"></label><label>E-mail du client<input type="email" name="email"></label></div><label class="myias-block">Message (facultatif)<textarea name="message" rows="2" class="large-text"></textarea></label><label class="myias-check"><input type="checkbox" name="send" value="1"> Envoyer le lien par e-mail maintenant</label><p><button class="button button-primary">Créer le lien de validation</button></p></form>';
		}
		$l = array( 'pending' => 'en attente', 'ok' => 'validée', 'changes' => 'à modifier', 'gone' => 'n’est plus en brouillon' );
		foreach ( self::reviews() as $r ) {
			$items = json_decode( (string) $r['items'], true ) ?: array();
			$open  = 'pending' === $r['status'] && strtotime( $r['expires_at'] . ' UTC' ) > time();
			$state = $open ? 'en attente' : ( 'done' === $r['status'] ? 'terminée' : ( 'closed' === $r['status'] ? 'désactivée' : 'expirée' ) );
			echo '<section class="myias-card"><div class="myias-card-head"><h3>' . esc_html( $r['client'] ? $r['client'] : 'Client' ) . ' <span class="myias-tag' . ( 'done' === $r['status'] ? ' is-fort' : '' ) . '">' . esc_html( $state ) . '</span></h3><small class="myias-muted">' . esc_html( MYIAS_Posts::utc_to_local( $r['created_at'], 'j F H:i' ) ) . '</small></div>';
			if ( $open ) {
				echo '<p><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( self::review_url( MYIAS_Settings::decrypt( $r['token'] ) ) ) . '"></p>';
			}
			echo '<ul class="myias-list">';
			foreach ( $items as $it ) {
				$p = MYIAS_Posts::get( $it['id'] );
				echo '<li>' . ( $p ? MYIAS_Networks::badge( $p['network'] ) : '' ) . ' <span>' . esc_html( $p ? wp_trim_words( $p['content'], 14 ) : 'Publication supprimée' ) . ( $it['comment'] ? '<br><small>« ' . esc_html( $it['comment'] ) . ' »</small>' : '' ) . '</span> <span class="myias-tag' . ( 'ok' === $it['state'] ? ' is-fort' : ( 'changes' === $it['state'] ? ' is-moyen' : '' ) ) . '">' . esc_html( $l[ $it['state'] ] ?? '' ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul>';
			if ( $open ) {
				echo self::form( 'review_close', '' ) . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="button">Désactiver le lien</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</section>';
		}
	}

	/* ------------------------------------------------------------------ Équipe */

	public static function team() {
		$t = get_option( self::TEAM, array() );
		return is_array( $t ) ? $t : array();
	}

	public static function team_add( $name, $email = '', $pending = 0 ) {
		$name = mb_substr( trim( $name ), 0, 60 );
		if ( '' === $name ) {
			return false;
		}
		$t     = self::team();
		$id    = (int) get_option( 'myias_team_last', 0 ) + 1; // Jamais réutilisé : les anciens résultats restent distincts.
		$token = bin2hex( random_bytes( 20 ) );
		$t[ $id ] = array( 'name' => $name, 'email' => is_email( $email ) ? $email : '', 'pending' => $pending ? 1 : 0, 'notify' => 1, 'added' => time(), 'hash' => hash( 'sha256', $token ), 'token' => MYIAS_Settings::encrypt( $token ) );
		update_option( self::TEAM, $t, false );
		update_option( 'myias_team_last', $id, false );
		return $id;
	}

	/** Adresse personnelle d'un collaborateur. */
	public static function member_url( array $m ) {
		return add_query_arg( 'myias_team', MYIAS_Settings::decrypt( $m['token'] ), home_url( '/' ) );
	}

	/** Lien d'inscription à envoyer à l'équipe (chaque inscription attend votre accord). */
	public static function invite_url() {
		$t = (string) get_option( 'myias_team_invite', '' );
		if ( ! preg_match( '/^[a-f0-9]{24}$/', $t ) ) {
			$t = bin2hex( random_bytes( 12 ) );
			update_option( 'myias_team_invite', $t, false );
		}
		return add_query_arg( 'myias_join', $t, home_url( '/' ) );
	}

	public static function welcome( array $m ) {
		if ( ! empty( $m['email'] ) ) {
			wp_mail( $m['email'], '[' . self::agency_name() . '] Votre page pour partager nos publications', 'Bonjour ' . $m['name'] . ",\n\nVoici votre page personnelle : vous y trouverez nos publications à partager, avec votre lien suivi (vos clics et ventes vous sont attribués).\n" . self::member_url( $m ) . "\n\nGardez ce lien pour vous.\n\n" . self::agency_name() );
		}
	}

	public static function member( $token, $with_pending = false ) {
		$h = hash( 'sha256', $token );
		foreach ( self::team() as $id => $m ) {
			if ( hash_equals( (string) $m['hash'], $h ) ) {
				return ! empty( $m['pending'] ) && ! $with_pending ? null : array( 'id' => (int) $id ) + $m;
			}
		}
		return null;
	}

	/** Lien personnel d'un collaborateur pour une publication (créé une seule fois). */
	public static function member_link( array $m, array $p ) {
		global $wpdb;
		$t    = MYIAS_DB::t( 'links' );
		$pre  = 'Équipe #' . $m['id'] . ' · ';
		$code = $wpdb->get_var( $wpdb->prepare( "SELECT code FROM $t WHERE post_id = %d AND label LIKE %s LIMIT 1", $p['id'], $wpdb->esc_like( $pre ) . '%' ) ); // phpcs:ignore WordPress.DB
		if ( $code ) {
			return MYIAS_Links::short_url( $code );
		}
		$l = MYIAS_Links::make( $p['link'], (int) $p['id'], $p['network'], (int) $p['campaign_id'], $pre . $m['name'] );
		return $l ? $l['url'] : $p['link'];
	}

	/** Résultats d'un collaborateur (depuis une date UTC, ou depuis toujours). Points : clic 1, contact 5, vente 10. */
	public static function team_stats( $id, $since = '' ) {
		global $wpdb;
		$l = MYIAS_DB::t( 'links' );
		$c = MYIAS_DB::t( 'conversions' );
		$k = $wpdb->esc_like( 'Équipe #' . (int) $id . ' · ' ) . '%';
		if ( $since ) {
			$a = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT l.id) links, COUNT(k.id) clicks FROM $l l LEFT JOIN " . MYIAS_DB::t( 'clicks' ) . " k ON k.link_id = l.id AND k.at >= %s WHERE l.label LIKE %s", $since, $k ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$b = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(c.kind = 'order') orders, SUM(c.kind <> 'order') leads, COALESCE(SUM(c.amount),0) revenue FROM $c c INNER JOIN $l l ON l.id = c.link_id WHERE l.label LIKE %s AND c.at >= %s", $k, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB
		} else {
			$a = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) links, COALESCE(SUM(clicks),0) clicks FROM $l WHERE label LIKE %s", $k ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$b = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(c.kind = 'order') orders, SUM(c.kind <> 'order') leads, COALESCE(SUM(c.amount),0) revenue FROM $c c INNER JOIN $l l ON l.id = c.link_id WHERE l.label LIKE %s", $k ), ARRAY_A ); // phpcs:ignore WordPress.DB
		}
		$o = array( 'links' => (int) ( $a['links'] ?? 0 ), 'clicks' => (int) ( $a['clicks'] ?? 0 ), 'orders' => (int) ( $b['orders'] ?? 0 ), 'leads' => (int) ( $b['leads'] ?? 0 ), 'revenue' => (float) ( $b['revenue'] ?? 0 ) );
		return $o + array( 'points' => $o['clicks'] + 5 * $o['leads'] + 10 * $o['orders'] );
	}

	/** Classement du mois (collaborateurs actifs). */
	public static function leaderboard( $since = '' ) {
		$since = $since ? $since : MYIAS_Posts::local_to_utc( wp_date( 'Y-m' ) . '-01 00:00' );
		$rows  = array();
		foreach ( self::team() as $id => $m ) {
			if ( empty( $m['pending'] ) ) {
				$rows[ $id ] = self::team_stats( $id, $since ) + array( 'name' => $m['name'] );
			}
		}
		uasort( $rows, function ( $a, $b ) {
			return array( $b['points'], $b['revenue'] ) <=> array( $a['points'], $a['revenue'] );
		} );
		return $rows;
	}

	/** Toutes les heures : prévient les collaborateurs des nouvelles publications à partager (une fois par jour au plus). */
	public static function team_notify() {
		if ( ! MYIAS_Plan::pro() || ! MYIAS_Settings::get( 'team_notify', 1 ) || (int) wp_date( 'G' ) < 9 || (int) wp_date( 'G' ) > 18 ) {
			return;
		}
		$last = (int) get_option( 'myias_team_notified', 0 );
		if ( $last > time() - 20 * HOUR_IN_SECONDS ) {
			return;
		}
		$new = array_filter( MYIAS_Posts::query( array( 'status' => 'published', 'from' => gmdate( 'Y-m-d H:i:s', max( $last, time() - 3 * DAY_IN_SECONDS ) ), 'limit' => 30 ) ), function ( $p ) {
			return '' !== (string) $p['link'];
		} );
		if ( ! $new ) {
			return;
		}
		update_option( 'myias_team_notified', time(), false );
		$titles = array_unique( array_map( function ( $p ) {
			return '- ' . wp_trim_words( $p['content'], 14 );
		}, $new ) );
		foreach ( self::team() as $id => $m ) {
			if ( empty( $m['pending'] ) && ! empty( $m['email'] ) && ! empty( $m['notify'] ) ) {
				$url = self::member_url( $m );
				wp_mail( $m['email'], '[' . self::agency_name() . '] ' . count( $titles ) . ' nouvelle(s) publication(s) à partager', 'Bonjour ' . $m['name'] . ",\n\n" . implode( "\n", array_slice( $titles, 0, 8 ) ) . "\n\nPartagez-les en un clic avec votre lien personnel :\n" . $url . "\n\nNe plus recevoir ces e-mails : " . add_query_arg( 'stop', 1, $url ) );
			}
		}
	}

	public static function money( $v ) {
		$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '€';
		return number_format_i18n( (float) $v, 2 ) . ' ' . $sym;
	}

	public static function page_team() {
		if ( ! MYIAS_Plan::pro() ) {
			echo MYIAS_Plan::lock( 'Équipe ambassadrice' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$admin = current_user_can( 'manage_options' );
		$team  = self::team();
		$month = self::leaderboard();
		echo '<section class="myias-card"><h3>Classement du mois</h3><p class="myias-muted">Points : 1 par clic, 5 par contact, 10 par vente, grâce au lien personnel de chacun.</p>';
		if ( $month ) {
			$rank = 0;
			echo '<ol class="myias-podium">';
			foreach ( array_slice( $month, 0, 10, true ) as $r ) {
				$rank++;
				echo '<li><span class="myias-rank">' . ( $rank <= 3 ? array( 1 => '🥇', 2 => '🥈', 3 => '🥉' )[ $rank ] : (int) $rank ) . '</span><b>' . esc_html( $r['name'] ) . '</b><span>' . (int) $r['points'] . ' pts</span><small class="myias-muted">' . (int) $r['clicks'] . ' clics · ' . (int) $r['leads'] . ' contacts · ' . (int) $r['orders'] . ' ventes</small></li>';
			}
			echo '</ol>';
		} else {
			echo '<p class="myias-empty">Aucun collaborateur pour l’instant.</p>';
		}
		echo '</section>';
		if ( $team ) {
			echo '<section class="myias-card"><h3>Depuis le début</h3><table class="widefat striped myias-table"><thead><tr><th>Nom</th><th>Points</th><th>Clics</th><th>Ventes</th><th>Contacts</th><th>Chiffre d’affaires</th>' . ( $admin ? '<th>Lien personnel</th><th></th>' : '' ) . '</tr></thead><tbody>';
			foreach ( $team as $id => $m ) {
				$r = self::team_stats( $id );
				echo '<tr><td><b>' . esc_html( $m['name'] ) . '</b>' . ( ! empty( $m['email'] ) && $admin ? '<br><small class="myias-muted">' . esc_html( $m['email'] ) . ( empty( $m['notify'] ) ? ' · ne reçoit plus les e-mails' : '' ) . '</small>' : '' ) . ( ! empty( $m['pending'] ) ? ' <span class="myias-tag is-moyen">à valider</span>' : '' ) . '</td><td>' . (int) $r['points'] . '</td><td>' . (int) $r['clicks'] . '</td><td>' . (int) $r['orders'] . '</td><td>' . (int) $r['leads'] . '</td><td>' . esc_html( self::money( $r['revenue'] ) ) . '</td>';
				if ( $admin ) {
					echo '<td>' . ( empty( $m['pending'] ) ? '<input type="text" readonly class="code" onclick="this.select()" value="' . esc_attr( self::member_url( $m ) ) . '">' : self::form( 'team_ok', '' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><button class="button button-primary">Accepter</button></form>' ) . '</td><td>' . self::form( 'team_del', '' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><button class="button-link">' . ( ! empty( $m['pending'] ) ? 'Refuser' : 'Désactiver' ) . '</button></form></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</tr>';
			}
			echo '</tbody></table></section>';
		}
		if ( $admin ) {
			echo self::form( 'team_add' ) . '<h3>Ajouter un collaborateur</h3><p><input type="text" name="name" maxlength="60" placeholder="Prénom" required> <input type="email" name="email" placeholder="E-mail (facultatif)"> <button class="button button-primary">Ajouter</button></p><p class="myias-muted">Avec un e-mail, il reçoit son lien tout de suite.</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo self::form( 'team_set' ) . '<h3>Inviter toute l’équipe</h3><p class="myias-muted">Envoyez ce lien (messagerie interne, e-mail) : chacun s’inscrit, vous acceptez ici.</p><p><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( self::invite_url() ) . '"></p><label class="myias-check"><input type="checkbox" name="team_notify" value="1"' . checked( (int) MYIAS_Settings::get( 'team_notify', 1 ), 1, false ) . '> Prévenir l’équipe par e-mail des nouvelles publications à partager (une fois par jour au plus)</label><label class="myias-check"><input type="checkbox" name="team_board" value="1"' . checked( (int) MYIAS_Settings::get( 'team_board', 1 ), 1, false ) . '> Afficher le classement du mois sur leur page</label><p><button class="button button-primary">Enregistrer</button> <button class="button-link" name="newlink" value="1">Changer le lien d’invitation</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/* ------------------------------------------------------------------ Pages publiques (client, collaborateur) */

	public static function front() {
		$rev  = isset( $_GET['myias_review'] ) && is_string( $_GET['myias_review'] ) ? sanitize_text_field( wp_unslash( $_GET['myias_review'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$team = isset( $_GET['myias_team'] ) && is_string( $_GET['myias_team'] ) ? sanitize_text_field( wp_unslash( $_GET['myias_team'] ) ) : '';       // phpcs:ignore WordPress.Security.NonceVerification
		$join   = isset( $_GET['myias_join'] ) && is_string( $_GET['myias_join'] ) ? sanitize_text_field( wp_unslash( $_GET['myias_join'] ) ) : '';     // phpcs:ignore WordPress.Security.NonceVerification
		$portal = isset( $_GET['myias_portal'] ) && is_string( $_GET['myias_portal'] ) ? sanitize_text_field( wp_unslash( $_GET['myias_portal'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $rev && '' === $team && '' === $join && '' === $portal ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		if ( '' !== $rev ) {
			$r = preg_match( '/^[a-f0-9]{48}$/', $rev ) && MYIAS_Plan::pro() ? self::by_token( $rev ) : null;
			$say = array();
			if ( $r && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
				// Le jeton secret de l'adresse tient lieu d'authentification.
				$say = self::review_answer( $r, isset( $_POST['a'] ) && is_array( $_POST['a'] ) ? wp_unslash( $_POST['a'] ) : array() ); // phpcs:ignore WordPress.Security
				$r   = self::by_token( $rev );
			}
			echo self::review_html( $r, $say ); // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( '' !== $join ) {
			echo self::join_html( $join ); // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( '' !== $portal ) {
			$pdf = isset( $_GET['pdf'] ) ? sanitize_text_field( wp_unslash( $_GET['pdf'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $pdf && self::portal_ok( $portal ) && preg_match( '/^20\d{2}-(0[1-9]|1[0-2])$/', $pdf ) ) {
				$p = self::pdf( $pdf );
				header( 'Content-Type: application/pdf' );
				header( 'Content-Disposition: attachment; filename="rapport-reseaux-sociaux-' . $pdf . '.pdf"' );
				echo $p; // phpcs:ignore WordPress.Security.EscapeOutput
				exit;
			}
			echo self::portal_html( self::portal_ok( $portal ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			$m = preg_match( '/^[a-f0-9]{40}$/', $team ) && MYIAS_Plan::pro() ? self::member( $team ) : null;
			if ( $m && ! empty( $_GET['stop'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$t                       = self::team();
				$t[ $m['id'] ]['notify'] = 0;
				update_option( self::TEAM, $t, false );
				echo self::shell( 'Désinscription', '<h1>C’est noté</h1><p class="m">Vous ne recevrez plus d’e-mails. Votre page reste disponible.</p>' ); // phpcs:ignore WordPress.Security.EscapeOutput
				exit;
			}
			echo self::team_html( $m ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		exit;
	}

	private static function shell( $title, $body ) {
		$logo = (int) self::opt( 'agency_logo' );
		$img  = $logo ? wp_get_attachment_image_url( $logo, 'medium' ) : '';
		$c    = self::color();
		return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $title ) . '</title><style>*{box-sizing:border-box}body{margin:0;background:#f4f5f8;color:#1f2937;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}header{background:#fff;border-top:5px solid ' . $c . ';border-bottom:1px solid #e6e8ef;padding:16px 20px;display:flex;gap:14px;align-items:center}header img{max-height:44px;max-width:180px}main{max-width:760px;margin:0 auto;padding:22px 16px 60px}h1{font-size:23px;margin:6px 0 4px}.m{color:#5b6472}.c{background:#fff;border:1px solid #e6e8ef;border-radius:14px;padding:18px;margin:16px 0}.h{display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-weight:600}.h small{font-weight:400;color:#5b6472}.n{width:11px;height:11px;border-radius:50%}.t{white-space:pre-wrap;overflow-wrap:anywhere;margin:12px 0}.g{display:flex;gap:8px;flex-wrap:wrap}.g img{max-width:100%;max-height:260px;border-radius:10px}.o{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}.o label{border:1px solid #cfd6df;border-radius:10px;padding:9px 14px;cursor:pointer}.o label:has(:checked){border-color:' . $c . ';box-shadow:0 0 0 2px ' . $c . '33}textarea,input[type=text]{width:100%;border:1px solid #cfd6df;border-radius:10px;padding:10px;font:inherit}button,.b{background:' . $c . ';color:#fff;border:0;border-radius:10px;padding:11px 20px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none;display:inline-block}.b.s{background:#eef1f5;color:#1f2937;padding:8px 14px;font-weight:500}.k{background:#e7f7ee;color:#14532d;border-radius:10px;padding:10px 14px;margin:14px 0}.w{background:#fff4e0;color:#7a4300}a{color:inherit}</style></head><body><header>' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="">' : '' ) . '<b>' . esc_html( self::agency_name() ) . '</b></header><main>' . $body . '</main></body></html>';
	}

	private static function media_html( array $p ) {
		$o = '';
		foreach ( array_slice( (array) ( $p['media']['images'] ?? array() ), 0, 6 ) as $i ) {
			$u  = is_numeric( $i ) ? wp_get_attachment_image_url( (int) $i, 'medium_large' ) : $i;
			$o .= $u ? '<img src="' . esc_url( $u ) . '" alt="' . esc_attr( (string) ( $p['media']['alt'] ?? '' ) ) . '" loading="lazy">' : '';
		}
		if ( ! empty( $p['media']['video'] ) ) {
			$u  = is_numeric( $p['media']['video'] ) ? wp_get_attachment_url( (int) $p['media']['video'] ) : $p['media']['video'];
			$o .= $u ? '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">Voir la vidéo</a>' : '';
		}
		return $o ? '<div class="g">' . $o . '</div>' : '';
	}

	private static function head_html( array $p, $small ) {
		$n = MYIAS_Networks::get( $p['network'] );
		$a = MYIAS_DB::row( 'accounts', $p['account_id'] );
		return '<div class="h"><span class="n" style="background:' . esc_attr( $n ? $n->color : '#64748b' ) . '"></span>' . esc_html( ( $n ? $n->label : $p['network'] ) . ( $a ? ' · ' . $a['name'] : '' ) ) . '<small>' . esc_html( $small ) . '</small></div>';
	}

	public static function review_html( $r, array $say ) {
		if ( ! $r ) {
			return self::shell( 'Lien non valable', '<h1>Ce lien n’est plus valable</h1><p class="m">Il a expiré ou a été désactivé. Demandez un nouveau lien à votre interlocuteur.</p>' );
		}
		$o = '<h1>Publications à valider</h1><p class="m">' . esc_html( $r['client'] ? 'Bonjour ' . $r['client'] . '. ' : '' ) . 'Une publication validée est programmée automatiquement ; sans votre accord, rien n’est publié.</p>';
		if ( $r['message'] ) {
			$o .= '<p class="c t">' . esc_html( $r['message'] ) . '</p>';
		}
		foreach ( $say as $s ) {
			$o .= '<p class="k' . ( 0 === strpos( $s, 'Merci' ) ? '' : ' w' ) . '" role="status">' . esc_html( $s ) . '</p>';
		}
		$left = 0;
		$o   .= '<form method="post">';
		foreach ( json_decode( (string) $r['items'], true ) ?: array() as $it ) {
			$p = MYIAS_Posts::get( $it['id'] );
			if ( ! $p ) {
				continue;
			}
			$date = $it['when'] ? 'prévue le ' . MYIAS_Posts::utc_to_local( MYIAS_Posts::local_to_utc( $it['when'] ), 'j F à H:i' ) : 'au prochain créneau libre';
			$o   .= '<section class="c">' . self::head_html( $p, $date ) . '<div class="t">' . esc_html( $p['content'] ) . '</div>' . self::media_html( $p ) . ( $p['link'] ? '<p class="m">Lien : <a href="' . esc_url( $p['link'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['link'] ) . '</a></p>' : '' );
			if ( 'pending' === $it['state'] && 'pending' === $r['status'] && 'draft' === $p['status'] ) {
				$left++;
				$k  = 'a[' . (int) $it['id'] . ']';
				$o .= '<input type="hidden" name="' . $k . '[fp]" value="' . esc_attr( self::fingerprint( $p ) ) . '"><div class="o"><label><input type="radio" name="' . $k . '[choice]" value="ok"> Je valide</label><label><input type="radio" name="' . $k . '[choice]" value="no"> À modifier</label></div><input type="text" name="' . $k . '[comment]" maxlength="1000" placeholder="Votre remarque (facultatif)" aria-label="Votre remarque">';
			} else {
				$o .= '<p class="k' . ( 'ok' === $it['state'] ? '' : ' w' ) . '">' . ( 'ok' === $it['state'] ? 'Validée' : ( 'changes' === $it['state'] ? 'Modification demandée' : 'Cette publication n’attend plus de validation' ) ) . ( $it['comment'] ? ' : « ' . esc_html( $it['comment'] ) . ' »' : '' ) . '</p>';
			}
			$o .= '</section>';
		}
		return self::shell( 'Publications à valider', $o . ( $left ? '<button>Envoyer mes réponses</button>' : '' ) . '</form>' );
	}

	public static function team_html( $m ) {
		if ( ! $m ) {
			return self::shell( 'Lien non valable', '<h1>Ce lien n’est plus valable</h1>' );
		}
		$o    = '<h1>Bonjour ' . esc_html( $m['name'] ) . '</h1><p class="m">Partagez les publications de l’entreprise avec votre lien personnel : copiez le texte, puis publiez-le sur votre profil.</p>';
		$n    = 0;
		$seen = array();
		if ( MYIAS_Settings::get( 'team_board', 1 ) ) {
			$board = self::leaderboard();
			$me    = $board[ $m['id'] ] ?? array( 'points' => 0, 'clicks' => 0, 'orders' => 0 );
			$o    .= '<section class="c"><div class="h">Ce mois-ci : ' . (int) $me['points'] . ' points <small>' . (int) $me['clicks'] . ' clics · ' . (int) $me['orders'] . ' ventes</small></div><ol>';
			foreach ( array_slice( $board, 0, 5, true ) as $bid => $r ) {
				$o .= '<li' . ( $bid === $m['id'] ? ' style="font-weight:700"' : '' ) . '>' . esc_html( $r['name'] ) . ' — ' . (int) $r['points'] . ' pts</li>';
			}
			$o .= '</ol></section>';
		}
		foreach ( MYIAS_Posts::query( array( 'status' => 'published', 'from' => gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS ), 'limit' => 60 ) ) as $p ) {
			if ( ! $p['link'] || isset( $seen[ $p['group_key'] ] ) ) {
				continue;
			}
			$seen[ $p['group_key'] ] = true; // Une fois par publication, même si elle est partie sur plusieurs réseaux.
			if ( ++$n > 12 ) {
				break;
			}
			$link = self::member_link( $m, $p );
			$text = trim( str_replace( $p['link'], '', (string) $p['content'] ) ) . "\n\n" . $link;
			$u    = rawurlencode( $link );
			$o   .= '<section class="c">' . self::head_html( $p, MYIAS_Posts::utc_to_local( $p['published_at'], 'j F' ) ) . '<div class="t">' . esc_html( $text ) . '</div>' . self::media_html( $p ) . '<p class="o"><button type="button" data-t="' . esc_attr( $text ) . '">Copier le texte</button><a class="b s" target="_blank" rel="noopener" href="https://www.linkedin.com/sharing/share-offsite/?url=' . $u . '">LinkedIn</a><a class="b s" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=' . $u . '">Facebook</a><a class="b s" target="_blank" rel="noopener" href="https://wa.me/?text=' . rawurlencode( $text ) . '">WhatsApp</a></p></section>';
		}
		if ( ! $n ) {
			$o .= '<p class="c">Aucune publication avec un lien à partager ces 45 derniers jours.</p>';
		}
		return self::shell( 'À partager', $o . '<script>document.addEventListener("click",function(e){var b=e.target.closest("[data-t]");if(!b){return;}var d=function(){b.textContent="Copié ✓";};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(b.dataset.t).then(d);}else{var t=document.createElement("textarea");t.value=b.dataset.t;document.body.appendChild(t);t.select();document.execCommand("copy");t.remove();d();}});</script>' );
	}

	/** Page d'inscription d'un collaborateur (lien d'invitation). */
	public static function join_html( $token ) {
		$ok = MYIAS_Plan::pro() && preg_match( '/^[a-f0-9]{24}$/', $token ) && hash_equals( (string) get_option( 'myias_team_invite', '' ), $token );
		if ( ! $ok ) {
			return self::shell( 'Lien non valable', '<h1>Ce lien n’est plus valable</h1>' );
		}
		$done = '';
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$trap  = ! empty( $_POST['website'] ); // phpcs:ignore WordPress.Security.NonceVerification
			$wait  = count( array_filter( self::team(), function ( $m ) {
				return ! empty( $m['pending'] );
			} ) );
			if ( $trap || '' === $name || ! is_email( $email ) ) {
				$done = '<p class="k w">Indiquez votre prénom et une adresse e-mail valide.</p>';
			} elseif ( $wait >= 30 ) {
				$done = '<p class="k w">Trop d’inscriptions en attente : réessayez plus tard.</p>';
			} else {
				foreach ( self::team() as $m ) {
					if ( ! empty( $m['email'] ) && strtolower( $m['email'] ) === strtolower( $email ) ) {
						return self::shell( 'Inscription', '<h1>Déjà inscrit</h1><p class="m">Votre demande est déjà enregistrée.</p>' );
					}
				}
				self::team_add( $name, $email, 1 );
				$to = MYIAS_Settings::get( 'report_email', '' );
				wp_mail( $to ? $to : get_option( 'admin_email' ), '[MyIASocial] Nouvelle inscription à l’équipe : ' . $name, $name . ' (' . $email . ") souhaite partager vos publications.\n\nAccepter ou refuser : " . MYIAS_Admin::url( 'team' ) );
				return self::shell( 'Inscription', '<h1>Merci ' . esc_html( $name ) . '</h1><p class="m">Votre inscription est enregistrée. Vous recevrez votre lien personnel par e-mail dès qu’elle sera acceptée.</p>' );
			}
		}
		return self::shell( 'Rejoindre l’équipe', '<h1>Partagez nos publications</h1><p class="m">Inscrivez-vous pour recevoir votre page personnelle : chaque partage avec votre lien compte dans le classement de l’équipe.</p>' . $done . '<form method="post" class="c"><p><input type="text" name="name" maxlength="60" placeholder="Prénom" required aria-label="Prénom"></p><p><input type="text" name="email" placeholder="E-mail professionnel" required aria-label="E-mail"></p><p style="position:absolute;left:-9999px"><input type="text" name="website" tabindex="-1" autocomplete="off"></p><button>M’inscrire</button></form>' );
	}

	/* ------------------------------------------------------------------ Espace client */

	public static function portal_url() {
		$t = (string) get_option( 'myias_portal', '' );
		return preg_match( '/^[a-f0-9]{32}$/', $t ) ? add_query_arg( 'myias_portal', $t, home_url( '/' ) ) : '';
	}

	public static function portal_ok( $token ) {
		$t = (string) get_option( 'myias_portal', '' );
		return MYIAS_Plan::pro() && MYIAS_Settings::get( 'portal_on', 0 ) && preg_match( '/^[a-f0-9]{32}$/', $t ) && hash_equals( $t, (string) $token );
	}

	public static function portal_html( $ok ) {
		if ( ! $ok ) {
			return self::shell( 'Lien non valable', '<h1>Cet espace n’est plus accessible</h1><p class="m">Demandez un nouveau lien à votre interlocuteur.</p>' );
		}
		$client = (string) self::opt( 'agency_client' );
		$client = $client ? $client : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$s      = MYIAS_Metrics::summary( 30 );
		$b      = MYIAS_Metrics::summary( 30, 30 )['totals'];
		$t      = $s['totals'];
		$tile   = function ( $label, $now, $before, $fmt = null ) {
			$d = $before > 0 ? sprintf( '%+d %%', round( 100 * ( $now - $before ) / $before ) ) : '';
			return '<div class="c" style="margin:0"><small class="m">' . esc_html( $label ) . '</small><div style="font-size:24px;font-weight:700">' . esc_html( $fmt ? $fmt( $now ) : number_format_i18n( $now ) ) . '</div><small style="color:' . ( $now >= $before ? '#15803d' : '#b45309' ) . '">' . esc_html( $d ) . '</small></div>';
		};
		$o  = '<h1>' . esc_html( $client ) . '</h1><p class="m">Vos réseaux sociaux, mis à jour en continu · 30 derniers jours comparés aux 30 précédents.</p>';
		$o .= '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px">' . $tile( 'Publications', $t['posts'], $b['posts'] ) . $tile( 'Audience touchée', $t['audience'], $b['audience'] ) . $tile( 'Réactions', $t['engagement'], $b['engagement'] ) . $tile( 'Clics vers le site', $t['all_clicks'], $b['all_clicks'] ) . $tile( 'Ventes', $t['all_orders'], $b['all_orders'] ) . $tile( 'Chiffre d’affaires', $t['all_revenue'], $b['all_revenue'], array( __CLASS__, 'money' ) ) . '</div>';
		$open = self::open_reviews();
		if ( $open ) {
			$o .= '<h2>À valider</h2>';
			foreach ( $open as $r ) {
				$n  = count( wp_list_filter( json_decode( (string) $r['items'], true ) ?: array(), array( 'state' => 'pending' ) ) );
				$o .= '<p class="c"><a class="b" href="' . esc_url( self::review_url( MYIAS_Settings::decrypt( $r['token'] ) ) ) . '">Relire ' . (int) $n . ' publication(s)</a> <small class="m">demandé le ' . esc_html( MYIAS_Posts::utc_to_local( $r['created_at'], 'j F' ) ) . '</small></p>';
			}
		}
		$next = MYIAS_Posts::query( array( 'status' => array( 'scheduled' ), 'to' => gmdate( 'Y-m-d H:i:s', time() + 14 * DAY_IN_SECONDS ), 'order' => 'asc', 'limit' => 40 ) );
		$o   .= '<h2>Prochaines publications</h2>';
		if ( ! $next ) {
			$o .= '<p class="c m">Rien de programmé dans les 14 jours.</p>';
		}
		foreach ( $next as $p ) {
			$o .= '<section class="c">' . self::head_html( $p, MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'l j F à H:i' ) ) . '<div class="t">' . esc_html( wp_trim_words( $p['content'], 60 ) ) . '</div></section>';
		}
		if ( $s['top'] ) {
			$o .= '<h2>Ce qui a le mieux marché</h2>';
			foreach ( array_slice( $s['top'], 0, 3 ) as $x ) {
				$o .= '<section class="c">' . self::head_html( $x['post'], MYIAS_Posts::utc_to_local( $x['post']['published_at'], 'j F' ) ) . '<div class="t">' . esc_html( wp_trim_words( $x['post']['content'], 40 ) ) . '</div><small class="m">' . (int) $x['kpi']['engagement'] . ' réactions · ' . (int) $x['kpi']['clicks'] . ' clics' . ( $x['post']['remote_url'] ? ' · <a href="' . esc_url( $x['post']['remote_url'] ) . '" target="_blank" rel="noopener">voir</a>' : '' ) . '</small></section>';
			}
		}
		$o .= '<h2>Rapports mensuels</h2><p class="g">';
		for ( $i = 1; $i <= 6; $i++ ) {
			$m  = gmdate( 'Y-m', strtotime( wp_date( 'Y-m' ) . '-01 -' . $i . ' month' ) );
			$o .= '<a class="b s" href="' . esc_url( add_query_arg( 'pdf', $m, self::portal_url() ) ) . '">' . esc_html( wp_date( 'F Y', strtotime( $m . '-15 12:00 UTC' ) ) ) . '</a>';
		}
		return self::shell( 'Espace client — ' . $client, $o . '</p>' );
	}

	/* ------------------------------------------------------------------ Rapport mensuel PDF */

	/** Début et fin (UTC) d'un mois « AAAA-MM » dans le fuseau du site. */
	private static function month_bounds( $m ) {
		return array( MYIAS_Posts::local_to_utc( $m . '-01 00:00' ), MYIAS_Posts::local_to_utc( gmdate( 'Y-m-d', strtotime( $m . '-01 +1 month' ) ) . ' 00:00' ) );
	}

	public static function month_data( $m ) {
		global $wpdb;
		list( $f, $t ) = self::month_bounds( $m );
		$tot  = array( 'posts' => 0, 'audience' => 0, 'engagement' => 0, 'cost' => 0.0 );
		$nets = array();
		$list = array();
		foreach ( MYIAS_Posts::query( array( 'status' => 'published', 'from' => $f, 'to' => $t, 'limit' => 5000 ) ) as $p ) {
			$k = MYIAS_Metrics::post_kpis( $p );
			$n = $p['network'];
			if ( ! isset( $nets[ $n ] ) ) {
				$nets[ $n ] = array( 'posts' => 0, 'audience' => 0, 'engagement' => 0, 'clicks' => 0, 'orders' => 0, 'revenue' => 0.0 );
			}
			$tot['posts']++;
			$nets[ $n ]['posts']++;
			foreach ( array( 'audience', 'engagement' ) as $x ) {
				$tot[ $x ]        += $k[ $x ];
				$nets[ $n ][ $x ] += $k[ $x ];
			}
			$tot['cost'] += $k['cost'];
			$list[]       = array( 'post' => $p, 'kpi' => $k );
		}
		// Clics et ventes du mois, quelle que soit la date de la publication.
		$c  = MYIAS_DB::t( 'clicks' );
		$l  = MYIAS_DB::t( 'links' );
		$cv = MYIAS_DB::t( 'conversions' );
		$tot += array( 'clicks' => 0, 'orders' => 0, 'leads' => 0, 'revenue' => 0.0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.network, COUNT(*) n FROM $c c INNER JOIN $l l ON l.id = c.link_id WHERE c.at >= %s AND c.at < %s GROUP BY l.network", $f, $t ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
			$tot['clicks'] += (int) $r['n'];
			if ( isset( $nets[ $r['network'] ] ) ) {
				$nets[ $r['network'] ]['clicks'] = (int) $r['n'];
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT network, SUM(kind = 'order') o, SUM(kind <> 'order') d, COALESCE(SUM(amount),0) a FROM $cv WHERE at >= %s AND at < %s GROUP BY network", $f, $t ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
			$tot['orders']  += (int) $r['o'];
			$tot['leads']   += (int) $r['d'];
			$tot['revenue'] += (float) $r['a'];
			if ( isset( $nets[ $r['network'] ] ) ) {
				$nets[ $r['network'] ]['orders']  = (int) $r['o'];
				$nets[ $r['network'] ]['revenue'] = (float) $r['a'];
			}
		}
		$tot['roi'] = $tot['cost'] > 0 ? (int) round( 100 * ( $tot['revenue'] - $tot['cost'] ) / $tot['cost'] ) : null;
		uasort( $nets, function ( $a, $b ) {
			return array( $b['revenue'], $b['clicks'], $b['posts'] ) <=> array( $a['revenue'], $a['clicks'], $a['posts'] );
		} );
		usort( $list, function ( $a, $b ) {
			return array( $b['kpi']['revenue'], $b['kpi']['clicks'], $b['kpi']['engagement'] ) <=> array( $a['kpi']['revenue'], $a['kpi']['clicks'], $a['kpi']['engagement'] );
		} );
		return array( 'totals' => $tot, 'networks' => $nets, 'top' => array_slice( $list, 0, 5 ) );
	}

	/** Rapport PDF d'un mois. */
	public static function pdf( $m ) {
		$d     = self::month_data( $m );
		$b     = self::month_data( gmdate( 'Y-m', strtotime( $m . '-01 -1 month' ) ) )['totals'];
		$t     = $d['totals'];
		$color = self::color();
		$month = wp_date( 'F Y', strtotime( $m . '-15 12:00 UTC' ) );
		$num   = function ( $v ) {
			return number_format( (float) $v, 0, ',', ' ' );
		};
		$pdf = new MYIAS_PDF();
		$pdf->page();
		$pdf->rect( 0, 0, 595, 8, $color );
		$logo = (int) self::opt( 'agency_logo' );
		$size = $logo ? $pdf->load_image( get_attached_file( $logo ) ) : null;
		if ( $size ) {
			$k = min( 150 / $size[0], 46 / $size[1] );
			$pdf->image( 40, 28, $size[0] * $k, $size[1] * $k );
		} else {
			$pdf->text( 40, 56, self::agency_name(), 18, $color, true, 280 );
		}
		$client = (string) self::opt( 'agency_client' );
		$client = $client ? $client : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$pdf->text( 555, 44, 'Rapport réseaux sociaux', 14, '1f2937', true, 0, true );
		$pdf->text( 555, 62, $client . ' · ' . $month, 11, '5b6472', false, 260, true );

		// Six chiffres clés.
		$tiles = array(
			array( 'Publications', $num( $t['posts'] ), $t['posts'], $b['posts'] ),
			array( 'Audience touchée', $num( $t['audience'] ), $t['audience'], $b['audience'] ),
			array( 'Réactions', $num( $t['engagement'] ), $t['engagement'], $b['engagement'] ),
			array( 'Clics vers le site', $num( $t['clicks'] ), $t['clicks'], $b['clicks'] ),
			array( 'Ventes et contacts', $num( $t['orders'] ) . ' / ' . $num( $t['leads'] ), $t['orders'] + $t['leads'], $b['orders'] + $b['leads'] ),
			array( 'Chiffre d’affaires', self::money( $t['revenue'] ), $t['revenue'], $b['revenue'] ),
		);
		foreach ( $tiles as $i => $x ) {
			$tx = 40 + ( $i % 3 ) * 175;
			$ty = 96 + (int) floor( $i / 3 ) * 78;
			$pdf->rect( $tx, $ty, 165, 68, '#f4f5f8' );
			$pdf->rect( $tx, $ty, 4, 68, $color );
			$pdf->text( $tx + 14, $ty + 18, $x[0], 9, '5b6472' );
			$pdf->text( $tx + 14, $ty + 41, $x[1], 18, '1f2937', true, 145 );
			$e = $x[3] > 0 ? sprintf( '%+d %% par rapport au mois précédent', round( 100 * ( $x[2] - $x[3] ) / $x[3] ) ) : ( $x[2] > 0 ? 'rien le mois précédent' : '' );
			$pdf->text( $tx + 14, $ty + 58, $e, 8, $x[2] >= $x[3] ? '#15803d' : '#b45309' );
		}
		$y = 268;
		if ( null !== $t['roi'] ) {
			$pdf->rect( 40, $y - 10, 515, 34, $color );
			$pdf->text( 54, $y + 11, sprintf( 'Retour sur investissement : %+d %%', $t['roi'] ), 13, '#ffffff', true );
			$pdf->text( 541, $y + 11, 'coût estimé ' . self::money( $t['cost'] ), 9, '#ffffff', false, 0, true );
			$y += 52;
		}
		// Par réseau.
		$pdf->text( 40, $y, 'Résultats par réseau', 13, '1f2937', true );
		$y  += 20;
		$col = array( 40 => 'Réseau', 235 => 'Publications', 310 => 'Audience', 380 => 'Réactions', 435 => 'Clics', 485 => 'Ventes', 555 => 'CA' );
		foreach ( $col as $x => $l ) {
			$pdf->text( $x, $y, $l, 8.5, '5b6472', true, 0, 40 !== $x );
		}
		$pdf->rect( 40, $y + 5, 515, 0.8, '#cfd6df' );
		$y += 20;
		foreach ( $d['networks'] as $id => $r ) {
			$n = MYIAS_Networks::get( $id );
			$pdf->text( 40, $y, $n ? $n->label : $id, 10, '1f2937', true, 120 );
			foreach ( array( 235 => $num( $r['posts'] ), 310 => $num( $r['audience'] ), 380 => $num( $r['engagement'] ), 435 => $num( $r['clicks'] ), 485 => $num( $r['orders'] ), 555 => self::money( $r['revenue'] ) ) as $x => $v ) {
				$pdf->text( $x, $y, $v, 10, '1f2937', false, 0, true );
			}
			$pdf->rect( 40, $y + 6, 515, 0.4, '#eef1f5' );
			$y += 19;
		}
		if ( ! $d['networks'] ) {
			$pdf->text( 40, $y, 'Aucune publication ce mois-ci.', 10, '5b6472' );
			$y += 19;
		}
		// Meilleures publications.
		$next = function ( $need ) use ( $pdf, &$y, $color ) {
			if ( $y + $need > 785 ) {
				$pdf->page();
				$pdf->rect( 0, 0, 595, 8, $color );
				$y = 50;
			}
		};
		if ( $d['top'] ) {
			$y += 14;
			$next( 90 );
			$pdf->text( 40, $y, 'Meilleures publications', 13, '1f2937', true );
			$y += 12;
			foreach ( $d['top'] as $i => $x ) {
				$next( 54 );
				$n = MYIAS_Networks::get( $x['post']['network'] );
				$pdf->rect( 40, $y, 515, 48, '#f4f5f8' );
				$pdf->text( 52, $y + 17, ( $i + 1 ) . '. ' . ( $n ? $n->label : $x['post']['network'] ) . ' · ' . MYIAS_Posts::utc_to_local( $x['post']['published_at'], 'j F' ), 9.5, '1f2937', true );
				$pdf->text( 543, $y + 17, $num( $x['kpi']['engagement'] ) . ' réactions · ' . $num( $x['kpi']['clicks'] ) . ' clics · ' . self::money( $x['kpi']['revenue'] ), 9, '5b6472', false, 0, true );
				$pdf->para( 52, $y + 32, wp_strip_all_tags( $x['post']['content'] ), 490, 9, '374151', 2 );
				$y += 53;
			}
		}
		// Avis du conseiller (dernier mois seulement).
		$adv = MYIAS_Advisor::last();
		if ( ! empty( $adv['diagnosis'] ) && is_string( $adv['diagnosis'] ) && $m === self::last_month() ) {
			$y += 18;
			$next( 62 );
			$pdf->text( 40, $y, 'Analyse et recommandations', 13, '1f2937', true );
			$y = $pdf->para( 40, $y + 18, $adv['diagnosis'], 515, 10, '374151', 8 ) + 6;
			foreach ( MYIAS_Advisor::list( 'proposed', 3 ) as $a ) {
				$next( 34 );
				$y = $pdf->para( 40, $y, '•  ' . $a['title'], 515, 10, '1f2937', 2 ) + 2;
			}
		}
		for ( $i = 0, $c = $pdf->count(); $i < $c; $i++ ) {
			$pdf->go( $i );
			$pdf->text( 40, 822, 'Préparé par ' . self::agency_name() . ' le ' . wp_date( 'j F Y' ), 8, '9ca3af', false, 400 );
			$pdf->text( 555, 822, ( $i + 1 ) . ' / ' . $c, 8, '9ca3af', false, 0, true );
		}
		return $pdf->output();
	}

	private static function last_month() {
		return gmdate( 'Y-m', strtotime( wp_date( 'Y-m' ) . '-01 -1 month' ) );
	}

	public static function download() {
		if ( ! current_user_can( 'manage_options' ) || ! MYIAS_Plan::pro() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_report_pdf' );
		$m = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
		$m = preg_match( '/^20\d{2}-(0[1-9]|1[0-2])$/', $m ) ? $m : self::last_month();
		$p = self::pdf( $m );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="rapport-reseaux-sociaux-' . $m . '.pdf"' );
		header( 'Content-Length: ' . strlen( $p ) );
		echo $p; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/** Début de mois : envoi automatique du rapport (si activé). */
	public static function monthly() {
		if ( ! self::opt( 'agency_monthly' ) || ! MYIAS_Plan::pro() || (int) wp_date( 'j' ) > 7 ) {
			return;
		}
		$m  = self::last_month();
		$to = (string) self::opt( 'agency_email' );
		if ( ! is_email( $to ) || get_option( 'myias_report_sent' ) === $m ) {
			return;
		}
		$file = trailingslashit( get_temp_dir() ) . 'rapport-reseaux-sociaux-' . $m . '-' . wp_generate_password( 8, false ) . '.pdf';
		if ( false === file_put_contents( $file, self::pdf( $m ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return;
		}
		$ok = wp_mail( $to, '[' . self::agency_name() . '] Rapport réseaux sociaux — ' . wp_date( 'F Y', strtotime( $m . '-15 12:00 UTC' ) ), "Bonjour,\n\nVous trouverez ci-joint le rapport du mois.\n\n" . self::agency_name(), array(), array( $file ) );
		wp_delete_file( $file );
		if ( $ok ) {
			update_option( 'myias_report_sent', $m, false );
		}
	}

	/* ------------------------------------------------------------------ Serveur de connexion */

	/** Adresse du serveur de connexion propre (vide : mam-com.com). */
	public static function relay_save( $url ) {
		$url = untrailingslashit( preg_replace( '#/social/?$#', '', $url ) );
		if ( '' === $url ) {
			MYIAS_Settings::update( array( 'relay_server' => '' ) );
			return 'Connexion par mam-com.com rétablie. Reconnectez les comptes reliés par votre serveur.';
		}
		$url = esc_url_raw( $url, array( 'https' ) );
		if ( ! $url || ! wp_http_validate_url( $url ) || wp_parse_url( $url, PHP_URL_QUERY ) ) {
			return 'Adresse refusée : elle doit commencer par https:// et être accessible sur Internet.';
		}
		$r = wp_safe_remote_get( $url . '/social/status', array( 'timeout' => 15 ) );
		$j = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) || empty( $j['ok'] ) || ! isset( $j['networks'] ) || ! is_array( $j['networks'] ) ) {
			return 'Ce serveur ne répond pas comme un serveur de connexion MyIASocial : vérifiez que ' . $url . '/social/status s’ouvre. Rien n’a été changé.';
		}
		MYIAS_Settings::update( array( 'relay_server' => $url ) );
		$on = array_keys( array_filter( $j['networks'] ) );
		return 'Serveur enregistré. Réseaux prêts : ' . ( $on ? implode( ', ', array_map( 'sanitize_key', $on ) ) : 'aucun (renseignez config.php)' ) . '. Reconnectez vos comptes.';
	}

	public static function page_agency() {
		if ( ! MYIAS_Plan::pro() ) {
			echo MYIAS_Plan::lock( 'Rapport PDF et outils pour agences' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		echo '<form method="get" class="myias-card" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h3>Rapport mensuel</h3><input type="hidden" name="action" value="myias_report_pdf">' . wp_nonce_field( 'myias_report_pdf', '_wpnonce', false, false ) . '<p class="myias-muted">Chiffres clés comparés au mois précédent, résultats par réseau, meilleures publications, ventes et retour sur investissement.</p><p><select name="month">'; // phpcs:ignore WordPress.Security.EscapeOutput
		for ( $i = 1; $i <= 12; $i++ ) {
			$m = gmdate( 'Y-m', strtotime( wp_date( 'Y-m' ) . '-01 -' . $i . ' month' ) );
			echo '<option value="' . esc_attr( $m ) . '">' . esc_html( wp_date( 'F Y', strtotime( $m . '-15 12:00 UTC' ) ) ) . '</option>';
		}
		echo '<option value="' . esc_attr( wp_date( 'Y-m' ) ) . '">Mois en cours</option></select> <button class="button button-primary">Télécharger le PDF</button></p></form>';

		$logo = (int) self::opt( 'agency_logo' );
		echo self::form( 'brand' ) . '<h3>Vos couleurs</h3><p class="myias-muted">Utilisées dans le rapport, la page de validation du client et la page de vos collaborateurs.</p><div class="myias-row2"><label>Nom affiché<input type="text" name="agency_name" maxlength="80" value="' . esc_attr( self::opt( 'agency_name' ) ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"></label><label>Nom du client (rapport)<input type="text" name="agency_client" maxlength="80" value="' . esc_attr( self::opt( 'agency_client' ) ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"></label><label>Couleur<input type="color" name="agency_color" value="' . esc_attr( self::color() ) . '"></label></div><p><input type="hidden" name="agency_logo" value="' . (int) $logo . '"><span class="myias-logo-prev">' . ( $logo ? wp_get_attachment_image( $logo, 'medium' ) : '' ) . '</span> <button type="button" class="button" id="myias-logo-pick">Choisir le logo</button> <button type="button" class="button-link" id="myias-logo-del">Retirer</button></p><label class="myias-check"><input type="checkbox" name="agency_monthly" value="1"' . checked( self::opt( 'agency_monthly' ), 1, false ) . '> Envoyer le rapport automatiquement au début de chaque mois</label><label class="myias-block">à l’adresse <input type="email" name="agency_email" value="' . esc_attr( self::opt( 'agency_email' ) ) . '"></label><p><button class="button button-primary">Enregistrer</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput

		$purl = self::portal_url();
		echo self::form( 'portal' ) . '<h3>Espace client</h3><p class="myias-muted">Une page privée pour votre client, toujours à jour : chiffres des 30 derniers jours, publications à venir, validations en attente et rapports PDF. Aucun compte WordPress nécessaire.</p><label class="myias-check"><input type="checkbox" name="portal_on" value="1"' . checked( (int) self::opt( 'portal_on' ), 1, false ) . '> Activer l’espace client</label>' . ( $purl && self::opt( 'portal_on' ) ? '<p><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( $purl ) . '"></p>' : '' ) . '<p><button class="button button-primary">Enregistrer</button>' . ( $purl ? ' <button class="button-link" name="newlink" value="1">Changer l’adresse secrète</button>' : '' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$own = (string) self::opt( 'relay_server' );
		echo self::form( 'relay' ) . '<h3>Votre propre serveur de connexion <span class="myias-tag">avancé</span></h3><p class="myias-muted">Par défaut, Facebook, Instagram, LinkedIn… se connectent par mam-com.com. Une agence peut utiliser ses propres applications : installez le paquet « myiasocial-relay » sur votre hébergement, remplissez son config.php, puis indiquez son adresse. Laissez vide pour revenir à mam-com.com.</p><p><input type="url" name="relay_server" class="regular-text" placeholder="https://connexion.mon-agence.fr" value="' . esc_attr( $own ) . '"' . ( defined( 'MYIAS_RELAY_SERVER' ) && MYIAS_RELAY_SERVER ? ' disabled' : '' ) . '> <button class="button">Vérifier et enregistrer</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $own ) {
			echo '<details class="myias-more"><summary>Adresses de retour à déclarer chez chaque réseau</summary><ul class="myias-list">';
			foreach ( array( 'facebook', 'instagram', 'threads', 'linkedin', 'google', 'youtube', 'pinterest', 'x', 'tiktok' ) as $n ) {
				echo '<li>' . MYIAS_Networks::badge( $n ) . ' <code>' . esc_html( $own . '/social/callback/' . $n ) . '</code></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul></details>';
		}
		echo '</form>';
		wp_add_inline_script( 'myias-admin', '(function(){var b=document.getElementById("myias-logo-pick");if(!b||!window.wp||!wp.media){return;}var f=b.form.elements.agency_logo,p=document.querySelector(".myias-logo-prev");b.addEventListener("click",function(){var m=wp.media({title:"Logo",multiple:false,library:{type:"image"}});m.on("select",function(){var x=m.state().get("selection").first().toJSON();f.value=x.id;p.textContent="";var i=document.createElement("img");i.src=x.sizes&&x.sizes.medium?x.sizes.medium.url:x.url;p.appendChild(i);});m.open();});document.getElementById("myias-logo-del").addEventListener("click",function(){f.value=0;p.textContent="";});})();' );
	}

	/* ------------------------------------------------------------------ Claude et ChatGPT */

	public static function page_aiaccess() {
		if ( ! MYIAS_Plan::pro() ) {
			echo MYIAS_Plan::lock( 'Pilotage depuis Claude et ChatGPT' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$c   = MYIAS_MCP::config();
		$tk  = 'myias_mcp_show_' . get_current_user_id();
		$new = get_transient( $tk );
		if ( $new ) {
			delete_transient( $tk );
			$new = MYIAS_Settings::decrypt( $new );
			echo '<section class="myias-card myias-notice"><h3>Votre jeton (affiché une seule fois)</h3><p>Copiez-le maintenant et gardez-le secret : il donne accès à vos publications.</p><p><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( $new ) . '"></p>' . ( $c['in_url'] ? '<p>Adresse complète, pour un assistant qui ne demande qu’une adresse :</p><p><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( MYIAS_MCP::url() . '/' . $new ) . '"></p>' : '' ) . '<p>Claude Code :</p><p><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( 'claude mcp add --transport http myiasocial "' . MYIAS_MCP::url() . '" --header "Authorization: Bearer ' . $new . '"' ) . '"></p></section>';
		}
		echo self::form( 'mcp' ) . '<h3>Accès de l’assistant</h3><p class="myias-muted">Exemple : « Prépare une publication Facebook et Instagram sur mon nouveau produit et programme-la demain à midi. » L’assistant ne peut ni publier immédiatement, ni supprimer, ni voir vos clés.</p><label class="myias-check"><input type="checkbox" name="on" value="1"' . checked( $c['on'], 1, false ) . '> Activer l’accès</label><fieldset class="myias-levels">'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( array( 'read' => 'Lecture seule : comptes, publications, résultats', 'draft' => 'Brouillons : il prépare, vous publiez (recommandé)', 'schedule' => 'Programmation : il peut aussi programmer une publication' ) as $k => $l ) {
			echo '<label class="myias-check"><input type="radio" name="level" value="' . esc_attr( $k ) . '"' . checked( $c['level'], $k, false ) . '> ' . esc_html( $l ) . '</label>';
		}
		echo '</fieldset><label class="myias-check"><input type="checkbox" name="in_url" value="1"' . checked( $c['in_url'], 1, false ) . '> Autoriser le jeton dans l’adresse <small class="myias-muted">(seulement si votre assistant ne permet pas d’en-tête : l’adresse devient un secret et peut apparaître dans les journaux du serveur)</small></label><p>Adresse du connecteur : <code>' . esc_html( MYIAS_MCP::url() ) . '</code></p><p>Jeton : ' . ( $c['hash'] ? 'créé' . ( ( $u = get_userdata( (int) $c['user'] ) ) ? ' par ' . esc_html( $u->display_name ) : '' ) . ( $c['used'] ? ', utilisé le ' . esc_html( wp_date( 'j F à H:i', (int) $c['used'] ) ) : ', jamais utilisé' ) : 'aucun' ) . '</p><p><button class="button button-primary">Enregistrer</button> <button class="button" name="new" value="1">' . ( $c['hash'] ? 'Remplacer le jeton' : 'Créer un jeton' ) . '</button>' . ( $c['hash'] ? ' <button class="button-link" name="revoke" value="1">Supprimer l’accès</button>' : '' ) . '</p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
