<?php
/**
 * Commentaire → message privé (Pro) : quand quelqu'un commente un mot-clé (ex. « MENU ») sous une publication
 * Facebook ou Instagram, MyIASocial lui envoie en privé un lien suivi, un code promo ou un guide.
 *
 * Règles de Meta respectées : une seule réponse privée par commentaire, dans les 7 jours qui suivent ;
 * jamais de message à quelqu'un qui n'a pas commenté. L'IA peut reconnaître l'intention quand le mot-clé
 * est mal écrit ou formulé autrement (« je veux la carte »).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Triggers {

	const DB       = '1';
	const NETWORKS = array( 'facebook', 'instagram' );
	const WINDOW   = 7 * DAY_IN_SECONDS;
	const PER_DAY  = 200;

	public static function init() {
		if ( get_option( 'myias_dm_db' ) !== self::DB ) {
			self::install();
		}
		add_action( 'myias_tick', array( __CLASS__, 'tick' ) );
		add_action( 'admin_post_myias_dm', array( __CLASS__, 'post' ) );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . MYIAS_DB::t( 'dms' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				rule varchar(32) NOT NULL DEFAULT '',
				message_id bigint(20) unsigned NOT NULL DEFAULT 0,
				network varchar(32) NOT NULL DEFAULT '',
				comment_id varchar(191) NOT NULL DEFAULT '',
				author varchar(191) NOT NULL DEFAULT '',
				author_id varchar(191) NOT NULL DEFAULT '',
				parent varchar(191) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'sent',
				code varchar(64) NOT NULL DEFAULT '',
				error text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY comment (network, comment_id),
				KEY rule_at (rule, created_at)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'myias_dm_db', self::DB, false );
	}

	/* ------------------------------------------------------------------ Règles */

	public static function rules() {
		$r = get_option( 'myias_dm_rules', array() );
		return is_array( $r ) ? $r : array();
	}

	public static function active() {
		return array_filter(
			self::rules(),
			function ( $r ) {
				return ! empty( $r['on'] );
			}
		);
	}

	/** Nettoie une règle saisie dans le formulaire. */
	public static function clean( array $r ) {
		$nets = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $r['networks'] ?? array() ) ), self::NETWORKS ) );
		$kw   = array_values( array_filter( array_map( 'trim', preg_split( '/[,;\n]+/', (string) ( $r['keywords'] ?? '' ) ) ) ) );
		return array(
			'id'       => preg_match( '/^[a-z0-9]{6,32}$/', (string) ( $r['id'] ?? '' ) ) ? $r['id'] : strtolower( wp_generate_password( 10, false ) ),
			'on'       => ! empty( $r['on'] ),
			'name'     => mb_substr( sanitize_text_field( (string) ( $r['name'] ?? '' ) ), 0, 80 ),
			'networks' => $nets ? $nets : self::NETWORKS,
			'keywords' => array_slice( array_map( function ( $k ) {
				return mb_substr( sanitize_text_field( $k ), 0, 40 );
			}, $kw ), 0, 10 ),
			'ai'       => ! empty( $r['ai'] ),
			'intent'   => mb_substr( sanitize_text_field( (string) ( $r['intent'] ?? '' ) ), 0, 200 ),
			'posts'    => array_values( array_filter( array_map( 'intval', (array) ( $r['posts'] ?? array() ) ) ) ),
			'message'  => mb_substr( sanitize_textarea_field( (string) ( $r['message'] ?? '' ) ), 0, 900 ),
			'link'     => esc_url_raw( (string) ( $r['link'] ?? '' ) ),
			'coupon'   => strtoupper( mb_substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $r['coupon'] ?? '' ) ), 0, 40 ) ),
			'unique'   => ! empty( $r['unique'] ) && class_exists( 'WC_Coupon' ),
			'public'   => mb_substr( sanitize_textarea_field( (string) ( $r['public'] ?? '' ) ), 0, 600 ),
		);
	}

	public static function save( array $rule ) {
		$rule  = self::clean( $rule );
		$rules = self::rules();
		if ( ! $rule['keywords'] && ! ( $rule['ai'] && $rule['intent'] ) ) {
			return new WP_Error( 'myias', 'Indiquez au moins un mot-clé (ou décrivez l’intention à reconnaître par l’IA).' );
		}
		if ( '' === trim( $rule['message'] ) ) {
			return new WP_Error( 'myias', 'Écrivez le message privé à envoyer.' );
		}
		if ( ! isset( $rules[ $rule['id'] ] ) && count( $rules ) >= 20 ) {
			return new WP_Error( 'myias', '20 règles au plus.' );
		}
		$rules[ $rule['id'] ] = $rule;
		update_option( 'myias_dm_rules', $rules, false );
		return $rule;
	}

	/* ------------------------------------------------------------------ Reconnaissance */

	/** Texte comparable : minuscules, sans accents ni ponctuation. */
	public static function norm( $s ) {
		$s = remove_accents( mb_strtolower( (string) $s ) );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
	}

	/** Le commentaire contient-il un des mots-clés (mot entier, accents et casse ignorés) ? */
	public static function matches( array $rule, $text ) {
		$t = ' ' . self::norm( $text ) . ' ';
		foreach ( $rule['keywords'] as $k ) {
			$k = self::norm( $k );
			if ( '' !== $k && false !== strpos( $t, ' ' . $k . ' ' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Reconnaissance par l'IA (fautes, synonymes, autre langue). Réponse prudente : « non » en cas de doute. */
	public static function ai_match( array $rule, $text ) {
		$j = MYIAS_Studio::ask_json(
			'Tu tries des commentaires publiés sous une publication. Réponds par {"match":true} seulement si la personne demande clairement à recevoir ce qui suit : '
			. ( $rule['intent'] ? $rule['intent'] : 'ce qu’annonce le mot-clé « ' . implode( ' », « ', $rule['keywords'] ) . ' »' )
			. '. Spam, ironie, plainte ou simple compliment : {"match":false}. Format : {"match":true|false}',
			mb_substr( (string) $text, 0, 500 ),
			false
		);
		return ! is_wp_error( $j ) && ! empty( $j['match'] );
	}

	/* ------------------------------------------------------------------ Envoi */

	/** Toutes les 5 minutes : relevé rapide des commentaires récents, puis envoi des messages. */
	public static function tick() {
		if ( ! MYIAS_Plan::can( 'dm' ) || ! self::active() || get_transient( 'myias_dm_busy' ) ) {
			return;
		}
		set_transient( 'myias_dm_busy', 1, 4 * MINUTE_IN_SECONDS );
		MYIAS_Inbox::fetch( self::NETWORKS );
		self::run();
		delete_transient( 'myias_dm_busy' );
	}

	/** @return int messages envoyés */
	public static function run() {
		global $wpdb;
		$rules = self::active();
		if ( ! $rules || ! MYIAS_Plan::can( 'dm' ) ) {
			return 0;
		}
		$mt   = MYIAS_DB::t( 'messages' );
		$dt   = MYIAS_DB::t( 'dms' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.* FROM $mt m LEFT JOIN $dt d ON d.network = m.network AND d.comment_id = m.remote_id WHERE d.id IS NULL AND m.kind = 'comment' AND m.network IN ('facebook','instagram') AND m.at > %s AND m.category <> 'spam' ORDER BY m.at ASC LIMIT 60", gmdate( 'Y-m-d H:i:s', time() - self::WINDOW ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$sent = 0;
		$ai   = 0;
		$day  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $dt WHERE status = 'sent' AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $m ) {
			$hit = null;
			foreach ( $rules as $r ) {
				if ( ! in_array( $m['network'], $r['networks'], true ) || ( $r['posts'] && ! in_array( (int) $m['post_id'], $r['posts'], true ) ) ) {
					continue;
				}
				if ( self::matches( $r, $m['text'] ) || ( $r['ai'] && $ai < 20 && MYIAS_AI::chain( true ) && ++$ai && self::ai_match( $r, $m['text'] ) ) ) {
					$hit = $r;
					break;
				}
			}
			if ( ! $hit ) {
				continue;
			}
			// Une seule réponse privée par personne et par publication, même si elle commente plusieurs fois.
			if ( $m['author_id'] && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $dt WHERE network = %s AND author_id = %s AND parent = %s AND status = 'sent'", $m['network'], $m['author_id'], $m['parent'] ) ) ) { // phpcs:ignore WordPress.DB
				self::log( $hit, $m, 'skipped', '', 'Déjà envoyé à cette personne pour cette publication.' );
				continue;
			}
			if ( $day >= self::PER_DAY ) {
				break;
			}
			$r = self::send( $hit, $m );
			if ( true === $r ) {
				$sent++;
				$day++;
			}
		}
		return $sent;
	}

	private static function log( array $rule, array $m, $status, $code = '', $error = '' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			MYIAS_DB::t( 'dms' ),
			array(
				'rule'       => $rule['id'],
				'message_id' => (int) $m['id'],
				'network'    => $m['network'],
				'comment_id' => mb_substr( (string) $m['remote_id'], 0, 191 ),
				'author'     => mb_substr( (string) $m['author'], 0, 191 ),
				'author_id'  => mb_substr( (string) $m['author_id'], 0, 191 ),
				'parent'     => mb_substr( (string) $m['parent'], 0, 191 ),
				'status'     => $status,
				'code'       => $code,
				'error'      => $error,
				'created_at' => MYIAS_DB::now(),
			)
		);
	}

	/** Code promo : le code fixe de la règle, ou un code unique à usage unique copié sur lui. */
	public static function coupon( array $rule ) {
		if ( ! $rule['coupon'] ) {
			return '';
		}
		if ( ! $rule['unique'] || ! class_exists( 'WC_Coupon' ) ) {
			return $rule['coupon'];
		}
		$base = new WC_Coupon( $rule['coupon'] );
		if ( ! $base->get_id() ) {
			return $rule['coupon'];
		}
		$code = $rule['coupon'] . '-' . strtoupper( wp_generate_password( 5, false ) );
		$c    = new WC_Coupon();
		$c->set_code( $code );
		$c->set_discount_type( $base->get_discount_type() );
		$c->set_amount( $base->get_amount() );
		$c->set_minimum_amount( $base->get_minimum_amount() );
		$c->set_free_shipping( $base->get_free_shipping() );
		$c->set_product_ids( $base->get_product_ids() );
		$c->set_product_categories( $base->get_product_categories() );
		$c->set_usage_limit( 1 );
		$c->set_individual_use( $base->get_individual_use() );
		$c->set_date_expires( $base->get_date_expires() ? $base->get_date_expires() : time() + 30 * DAY_IN_SECONDS );
		$c->set_description( 'Créé par MyIASocial (commentaire → message privé).' );
		$c->save();
		return $code;
	}

	/** Remplace {prenom}, {lien} et {code} dans le message. */
	public static function compose( array $rule, array $m, $code ) {
		$first = trim( preg_split( '/\s+/', ltrim( (string) $m['author'], '@' ) )[0] ?? '' );
		$link  = '';
		if ( $rule['link'] ) {
			$l    = MYIAS_Links::make( $rule['link'], (int) $m['post_id'], $m['network'], 0, 'Message privé : ' . ( $rule['name'] ? $rule['name'] : implode( ', ', $rule['keywords'] ) ) );
			$link = $l ? MYIAS_Links::short_url( $l['code'] ) : $rule['link'];
		}
		$text = strtr( $rule['message'], array( '{prenom}' => $first, '{lien}' => $link, '{code}' => $code ) );
		if ( $link && false === strpos( $rule['message'], '{lien}' ) ) {
			$text .= "\n" . $link;
		}
		if ( $code && false === strpos( $rule['message'], '{code}' ) ) {
			$text .= "\nCode : " . $code;
		}
		return trim( preg_replace( "/[ \t]+\n/", "\n", $text ) );
	}

	/** @return true|WP_Error */
	public static function send( array $rule, array $m ) {
		$net = MYIAS_Networks::get( $m['network'] );
		$acc = MYIAS_Accounts::ready( (int) $m['account_id'] );
		if ( ! $net || ! method_exists( $net, 'private_reply' ) || is_wp_error( $acc ) ) {
			$e = is_wp_error( $acc ) ? $acc : new WP_Error( 'myias', 'Réseau non pris en charge.' );
			self::log( $rule, $m, 'failed', '', $e->get_error_message() );
			return $e;
		}
		if ( strtotime( $m['at'] . ' UTC' ) < time() - self::WINDOW ) {
			self::log( $rule, $m, 'skipped', '', 'Commentaire de plus de 7 jours : Meta n’autorise plus de réponse privée.' );
			return new WP_Error( 'myias', 'Trop ancien.' );
		}
		$code = self::coupon( $rule );
		$r    = $net->private_reply( $acc, $m, self::compose( $rule, $m, $code ) );
		if ( is_wp_error( $r ) ) {
			self::log( $rule, $m, 'failed', $code, $r->get_error_message() );
			return $r;
		}
		self::log( $rule, $m, 'sent', $code );
		// Réponse publique facultative (variantes séparées par |) : montre aux autres que la demande est traitée.
		$pub = array_values( array_filter( array_map( 'trim', explode( '|', (string) $rule['public'] ) ) ) );
		if ( $pub && 'new' === $m['status'] ) {
			MYIAS_Inbox::send( (int) $m['id'], strtr( $pub[ array_rand( $pub ) ], array( '{prenom}' => trim( preg_split( '/\s+/', ltrim( (string) $m['author'], '@' ) )[0] ?? '' ) ) ), 0, false );
		}
		return true;
	}

	public static function stats() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT rule, status, COUNT(*) n FROM ' . MYIAS_DB::t( 'dms' ) . ' GROUP BY rule, status', ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
			$out[ $r['rule'] ][ $r['status'] ] = (int) $r['n'];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Interface */

	public static function post() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_dm' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$msg = '';
		$rules = self::rules();
		if ( ! MYIAS_Plan::can( 'dm' ) ) {
			$do = '';
		}
		if ( 'save' === $do ) {
			$in = isset( $_POST['rule'] ) && is_array( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$r  = self::save( (array) $in );
			$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Règle enregistrée' . ( $r['on'] ? ' et active : les commentaires sont relevés toutes les 5 minutes.' : ' (en pause).' );
		} elseif ( 'toggle' === $do && isset( $rules[ $id ] ) ) {
			$rules[ $id ]['on'] = empty( $rules[ $id ]['on'] );
			update_option( 'myias_dm_rules', $rules, false );
			$msg = $rules[ $id ]['on'] ? 'Règle activée.' : 'Règle mise en pause.';
		} elseif ( 'delete' === $do && isset( $rules[ $id ] ) ) {
			unset( $rules[ $id ] );
			update_option( 'myias_dm_rules', $rules, false );
			$msg = 'Règle supprimée (l’historique des envois est conservé).';
		}
		wp_safe_redirect( add_query_arg( array( 'f' => 'dm', 'myias_msg' => rawurlencode( $msg ) ), MYIAS_Admin::url( 'inbox' ) ) );
		exit;
	}

	private static function form( $do, $id, $inner, $class = 'myias-inline' ) {
		return '<form method="post" class="' . $class . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_dm', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_dm"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">' . $inner . '</form>';
	}

	public static function page() {
		if ( ! MYIAS_Plan::can( 'dm' ) ) {
			echo MYIAS_Plan::lock( 'Commentaire → message privé' ); // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		global $wpdb;
		$rules = self::rules();
		$st    = self::stats();
		$edit  = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$cur   = $rules[ $edit ] ?? array( 'on' => 1, 'networks' => self::NETWORKS, 'keywords' => array(), 'message' => "Bonjour {prenom} ! Comme promis, voici le lien : {lien}\nBelle journée 😊", 'public' => 'C’est envoyé en message privé, {prenom} 📩|Regardez vos messages, {prenom} 😉' );
		echo '<div class="myias-card myias-dm-intro"><p><b>Un mot-clé en commentaire, un message privé aussitôt.</b> Exemple : « Commentez <b>MENU</b> pour recevoir la carte ». MyIASocial relève les commentaires Facebook et Instagram toutes les 5 minutes et envoie votre message, avec un lien suivi ou un code promo.</p><p class="myias-muted">Règles de Meta : une réponse privée par commentaire, dans les 7 jours ; jamais de message à quelqu’un qui n’a pas commenté. Une même personne ne reçoit qu’un message par publication. ' . (int) self::PER_DAY . ' messages par jour au plus.</p></div>';
		if ( $rules ) {
			echo '<div class="myias-card"><table class="widefat striped myias-dm-rules"><thead><tr><th>Règle</th><th>Mots-clés</th><th>Réseaux</th><th>Envoyés</th><th>Échecs</th><th></th></tr></thead><tbody>';
			foreach ( $rules as $r ) {
				$s = $st[ $r['id'] ] ?? array();
				echo '<tr><td><span class="myias-tag' . ( $r['on'] ? ' is-fort' : ' is-muted' ) . '">' . ( $r['on'] ? 'active' : 'en pause' ) . '</span> <b>' . esc_html( $r['name'] ? $r['name'] : implode( ', ', $r['keywords'] ) ) . '</b>' . ( $r['ai'] ? ' <small class="myias-muted">+ IA</small>' : '' ) . '</td><td>' . esc_html( implode( ', ', $r['keywords'] ) ) . '</td><td>' . implode( ' ', array_map( array( 'MYIAS_Networks', 'badge' ), $r['networks'] ) ) . '</td><td>' . (int) ( $s['sent'] ?? 0 ) . '</td><td>' . (int) ( $s['failed'] ?? 0 ) . '</td><td class="myias-actions"><a href="' . esc_url( MYIAS_Admin::url( 'inbox', array( 'f' => 'dm', 'edit' => $r['id'] ) ) ) . '">Modifier</a> · ' . self::form( 'toggle', $r['id'], '<button class="button-link">' . ( $r['on'] ? 'Mettre en pause' : 'Activer' ) . '</button>' ) . ' · ' . self::form( 'delete', $r['id'], '<button class="button-link myias-danger">Supprimer</button>' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
		$posts = MYIAS_Posts::query( array( 'status' => array( 'published', 'scheduled' ), 'from' => gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), 'limit' => 60 ) );
		$posts = array_filter( $posts, function ( $p ) {
			return in_array( $p['network'], self::NETWORKS, true );
		} );
		$v     = function ( $k ) use ( $cur ) {
			return $cur[ $k ] ?? '';
		};
		$inner = '<h3>' . ( isset( $rules[ $edit ] ) ? 'Modifier la règle' : 'Nouvelle règle' ) . '</h3><input type="hidden" name="rule[id]" value="' . esc_attr( $v( 'id' ) ) . '">'
			. '<div class="myias-row2"><label>Nom <small class="myias-muted">(pour vous)</small><input type="text" name="rule[name]" maxlength="80" value="' . esc_attr( $v( 'name' ) ) . '" placeholder="Carte du restaurant"></label>'
			. '<label>Mots-clés <small class="myias-muted">(séparés par des virgules)</small><input type="text" name="rule[keywords]" value="' . esc_attr( implode( ', ', (array) $v( 'keywords' ) ) ) . '" placeholder="MENU, carte"></label></div>'
			. '<p class="myias-checks">Réseaux : ';
		foreach ( self::NETWORKS as $n ) {
			$inner .= '<label class="myias-check"><input type="checkbox" name="rule[networks][]" value="' . $n . '"' . checked( in_array( $n, (array) $v( 'networks' ), true ), true, false ) . '> ' . esc_html( MYIAS_Networks::get( $n ) ? MYIAS_Networks::get( $n )->label : $n ) . '</label>';
		}
		$inner .= '</p><label class="myias-check"><input type="checkbox" name="rule[ai]" value="1"' . checked( (bool) $v( 'ai' ), true, false ) . '><span>Laisser aussi l’IA reconnaître la demande (fautes, autres mots, autre langue) <small class="myias-muted">— 20 commentaires analysés au plus par relevé</small></span></label>'
			. '<label class="myias-block">Ce que la personne demande <small class="myias-muted">(pour l’IA)</small><input type="text" name="rule[intent]" class="large-text" maxlength="200" value="' . esc_attr( $v( 'intent' ) ) . '" placeholder="recevoir la carte du restaurant et les horaires"></label>'
			. '<label class="myias-block">Publications concernées<select name="rule[posts][]" multiple size="4" class="large-text"><option value="0"' . ( $v( 'posts' ) ? '' : ' selected' ) . '>Toutes les publications Facebook et Instagram</option>';
		foreach ( $posts as $p ) {
			$inner .= '<option value="' . (int) $p['id'] . '"' . ( in_array( (int) $p['id'], (array) $v( 'posts' ), true ) ? ' selected' : '' ) . '>' . esc_html( ( MYIAS_Networks::get( $p['network'] ) ? MYIAS_Networks::get( $p['network'] )->label : '' ) . ' — ' . wp_trim_words( $p['content'], 10 ) ) . '</option>';
		}
		$inner .= '</select></label>'
			. '<label class="myias-block">Message privé envoyé <small class="myias-muted">{prenom}, {lien} et {code} sont remplacés automatiquement</small><textarea name="rule[message]" rows="4" class="large-text" maxlength="900">' . esc_textarea( $v( 'message' ) ) . '</textarea></label>'
			. '<div class="myias-row2"><label>Lien à envoyer <small class="myias-muted">(transformé en lien suivi)</small><input type="url" name="rule[link]" value="' . esc_attr( $v( 'link' ) ) . '" placeholder="' . esc_attr( home_url( '/carte/' ) ) . '"></label>'
			. '<label>Code promo WooCommerce <small class="myias-muted">(facultatif)</small><input type="text" name="rule[coupon]" value="' . esc_attr( $v( 'coupon' ) ) . '" placeholder="BIENVENUE10"></label></div>'
			. ( class_exists( 'WC_Coupon' ) ? '<label class="myias-check"><input type="checkbox" name="rule[unique]" value="1"' . checked( (bool) $v( 'unique' ), true, false ) . '><span>Créer un code unique, utilisable une seule fois, pour chaque personne <small class="myias-muted">(copie des conditions du code ci-dessus, valable 30 jours si celui-ci n’a pas de date de fin)</small></span></label>' : '' )
			. '<label class="myias-block">Réponse publique sous le commentaire <small class="myias-muted">(facultatif ; plusieurs variantes séparées par | pour ne pas répéter la même phrase)</small><input type="text" name="rule[public]" class="large-text" value="' . esc_attr( $v( 'public' ) ) . '"></label>'
			. '<label class="myias-check"><input type="checkbox" name="rule[on]" value="1"' . checked( (bool) $v( 'on' ), true, false ) . '><span>Règle active</span></label>'
			. '<p><button class="button button-primary">Enregistrer la règle</button>' . ( isset( $rules[ $edit ] ) ? ' <a class="button" href="' . esc_url( MYIAS_Admin::url( 'inbox', array( 'f' => 'dm' ) ) ) . '">Annuler</a>' : '' ) . '</p>'
			. '<p class="myias-muted">À annoncer dans votre publication, par exemple : « Commentez MENU et recevez la carte en message privé ». Facebook et Instagram : reconnectez vos comptes une fois pour accorder l’envoi de messages.</p>';
		echo self::form( 'save', $edit, $inner, 'myias-card myias-form' ); // phpcs:ignore WordPress.Security.EscapeOutput
		$log = (array) $wpdb->get_results( 'SELECT * FROM ' . MYIAS_DB::t( 'dms' ) . ' ORDER BY id DESC LIMIT 30', ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( $log ) {
			echo '<div class="myias-card"><h3>Derniers envois</h3><table class="widefat striped"><thead><tr><th>Quand</th><th>Personne</th><th>Règle</th><th>Résultat</th></tr></thead><tbody>';
			foreach ( $log as $l ) {
				$r = $rules[ $l['rule'] ] ?? null;
				echo '<tr><td>' . esc_html( MYIAS_Posts::utc_to_local( $l['created_at'], 'j M H:i' ) ) . '</td><td>' . MYIAS_Networks::badge( $l['network'] ) . ' ' . esc_html( $l['author'] ) . '</td><td>' . esc_html( $r ? ( $r['name'] ? $r['name'] : implode( ', ', $r['keywords'] ) ) : '(supprimée)' ) . '</td><td>' . esc_html( array( 'sent' => 'Envoyé', 'failed' => 'Échec', 'skipped' => 'Ignoré' )[ $l['status'] ] ?? $l['status'] ) . ( $l['code'] ? ' · code ' . esc_html( $l['code'] ) : '' ) . ( $l['error'] ? ' <small class="myias-muted">' . esc_html( $l['error'] ) . '</small>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
	}
}
