<?php
/**
 * Transparence IA (règlement européen sur l'IA, article 50, applicable depuis le 2 août 2026).
 *
 * - Mention « contenu créé avec l'aide de l'IA » sur les publications écrites par l'IA et publiées sans relecture
 *   humaine (ou sur toutes, au choix), et toujours pour une image ou une vidéo générée ou retouchée par l'IA.
 * - Étiquette native quand le réseau la propose (TikTok « contenu généré par l'IA », YouTube « contenu synthétique »).
 * - Réponses automatiques : la personne est informée qu'un assistant IA lui répond.
 * - Registre exportable : quelle publication, quelle part d'IA, relue par qui et quand, mention appliquée ou non.
 *
 * MyIASocial aide à respecter ces règles ; il ne remplace pas un avis juridique.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_AIAct {

	const LABEL       = '✨ Contenu créé avec l’aide de l’IA';
	const REPLY_LABEL = '— Réponse automatique (assistant IA)';

	public static function init() {
		add_filter( 'myias_publish_payload', array( __CLASS__, 'payload' ), 20, 2 );
		add_action( 'myias_guard_after', array( __CLASS__, 'section' ) );
		add_action( 'admin_post_myias_aiact', array( __CLASS__, 'post' ) );
	}

	public static function opt( $k ) {
		$d = array( 'aiact_mode' => 'review', 'aiact_label' => self::LABEL, 'aiact_reply' => 1, 'aiact_reply_label' => self::REPLY_LABEL );
		return MYIAS_Settings::get( $k, $d[ $k ] ?? '' );
	}

	/* ------------------------------------------------------------------ Relecture humaine */

	/** Enregistre qu'une personne a relu (créé, modifié, validé) la publication. $who : id utilisateur ou « client : Nom ». */
	public static function reviewed( $post_id, $who = null ) {
		$p = MYIAS_Posts::get( (int) $post_id );
		if ( ! $p ) {
			return;
		}
		$who = null === $who ? get_current_user_id() : $who;
		if ( ! $who ) {
			return;
		}
		$m           = (array) $p['media'];
		$m['review'] = array( 'by' => is_numeric( $who ) ? (int) $who : mb_substr( (string) $who, 0, 120 ), 'at' => MYIAS_DB::now() );
		MYIAS_DB::update( 'posts', array( 'media' => wp_json_encode( $m ) ), $p['id'] );
	}

	public static function is_reviewed( array $p ) {
		return ! empty( $p['media']['review']['by'] );
	}

	/** Faut-il la mention pour cette publication ? */
	public static function needs_label( array $p ) {
		$mode = self::opt( 'aiact_mode' );
		if ( 'off' === $mode ) {
			return false;
		}
		if ( ! empty( $p['media']['ai_media'] ) ) {
			return true; // Image ou vidéo générée par l'IA : toujours signalée (hypertrucage, article 50 § 4).
		}
		if ( empty( $p['ai'] ) ) {
			return false;
		}
		return 'always' === $mode || ! self::is_reviewed( $p );
	}

	public static function has_label( $text ) {
		$l = trim( (string) self::opt( 'aiact_label' ) );
		return ( $l && false !== mb_stripos( (string) $text, $l ) ) || preg_match( '/(créé|rédigé|généré)e?s? (avec l.aide de |par )l.IA|#?contenuIA|AI[- ]generated/iu', (string) $text );
	}

	/** Ajoute la mention en fin de texte en gardant la place nécessaire dans la limite du réseau. */
	public static function add_label( $text, $limit = 0 ) {
		$l    = trim( (string) self::opt( 'aiact_label' ) );
		$l    = $l ? $l : self::LABEL;
		$text = rtrim( (string) $text );
		if ( $limit && mb_strlen( $text ) + mb_strlen( $l ) + 2 > $limit ) {
			$text = rtrim( mb_substr( $text, 0, max( 0, $limit - mb_strlen( $l ) - 3 ) ) ) . '…';
		}
		return $text . "\n\n" . $l;
	}

	public static function reply_label( $text, $limit = 0 ) {
		if ( 'off' === self::opt( 'aiact_mode' ) || ! self::opt( 'aiact_reply' ) ) {
			return $text;
		}
		$l = trim( (string) self::opt( 'aiact_reply_label' ) );
		$l = $l ? $l : self::REPLY_LABEL;
		if ( false !== mb_strpos( (string) $text, $l ) ) {
			return $text;
		}
		$text = rtrim( (string) $text );
		if ( $limit && mb_strlen( $text ) + mb_strlen( $l ) + 1 > $limit ) {
			$text = rtrim( mb_substr( $text, 0, max( 0, $limit - mb_strlen( $l ) - 2 ) ) ) . '…';
		}
		return $text . ' ' . $l;
	}

	/** Juste avant l'envoi : mention et étiquette native, puis trace dans le registre. */
	public static function payload( array $payload, array $p ) {
		$need = self::needs_label( $p );
		$net  = MYIAS_Networks::get( $p['network'] );
		if ( ! empty( $p['media']['ai_media'] ) ) {
			$payload['ai_media'] = true;
		}
		$added = false;
		if ( $need && ! self::has_label( $payload['text'] ) ) {
			$payload['text'] = self::add_label( $payload['text'], $net && $net->limit ? $net->limit : 0 );
			$added           = true;
		}
		$m          = (array) $p['media'];
		$m['aiact'] = array( 'label' => $need, 'added' => $added, 'native' => ! empty( $payload['ai_media'] ) && in_array( $p['network'], array( 'tiktok', 'youtube' ), true ), 'at' => MYIAS_DB::now() );
		MYIAS_DB::update( 'posts', array( 'media' => wp_json_encode( $m ) ), $p['id'] );
		return $payload;
	}

	/* ------------------------------------------------------------------ Registre */

	/** Publications qui ont fait appel à l'IA (texte ou média), les plus récentes d'abord. */
	public static function registry( $limit = 200 ) {
		$out = array();
		foreach ( MYIAS_Posts::query( array( 'status' => array( 'published', 'scheduled', 'failed' ), 'limit' => 500 ) ) as $p ) {
			if ( empty( $p['ai'] ) && empty( $p['media']['ai_media'] ) ) {
				continue;
			}
			$rv    = (array) ( $p['media']['review'] ?? array() );
			$who   = '';
			if ( ! empty( $rv['by'] ) ) {
				$u   = is_numeric( $rv['by'] ) ? get_userdata( (int) $rv['by'] ) : null;
				$who = $u ? $u->display_name : (string) $rv['by'];
			}
			$a     = (array) ( $p['media']['aiact'] ?? array() );
			$out[] = array(
				'id'       => (int) $p['id'],
				'date'     => (string) ( $p['published_at'] ? $p['published_at'] : $p['scheduled_at'] ),
				'status'   => $p['status'],
				'network'  => $p['network'],
				'text'     => wp_trim_words( wp_strip_all_tags( (string) $p['content'] ), 14 ),
				'ai_text'  => ! empty( $p['ai'] ),
				'ai_media' => ! empty( $p['media']['ai_media'] ),
				'reviewer' => $who,
				'reviewed' => (string) ( $rv['at'] ?? '' ),
				'label'    => $a ? ( ! empty( $a['label'] ) ? ( ! empty( $a['native'] ) ? 'mention + étiquette du réseau' : 'mention' ) : 'non requise' ) : ( 'scheduled' === $p['status'] ? ( self::needs_label( $p ) ? 'sera ajoutée' : 'non requise' ) : '—' ),
				'url'      => (string) $p['remote_url'],
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	public static function post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_aiact' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'csv' === $do ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="registre-ia-' . gmdate( 'Y-m-d' ) . '.csv"' );
			$f = fopen( 'php://output', 'w' );
			fwrite( $f, "\xEF\xBB\xBF" );
			fputcsv( $f, array( 'Publication', 'Date (UTC)', 'Statut', 'Réseau', 'Texte', 'Texte écrit par l’IA', 'Image/vidéo IA', 'Relu par', 'Relu le (UTC)', 'Mention', 'Adresse' ), ';' );
			foreach ( self::registry( 5000 ) as $r ) {
				fputcsv( $f, array( $r['id'], $r['date'], $r['status'], $r['network'], $r['text'], $r['ai_text'] ? 'oui' : 'non', $r['ai_media'] ? 'oui' : 'non', $r['reviewer'] ? $r['reviewer'] : 'aucune relecture', $r['reviewed'], $r['label'], $r['url'] ), ';' );
			}
			fclose( $f );
			exit;
		}
		$mode = isset( $_POST['aiact_mode'] ) ? sanitize_key( wp_unslash( $_POST['aiact_mode'] ) ) : 'review';
		MYIAS_Settings::update(
			array(
				'aiact_mode'        => in_array( $mode, array( 'review', 'always', 'off' ), true ) ? $mode : 'review',
				'aiact_label'       => isset( $_POST['aiact_label'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['aiact_label'] ) ), 0, 80 ) : self::LABEL,
				'aiact_reply'       => empty( $_POST['aiact_reply'] ) ? 0 : 1,
				'aiact_reply_label' => isset( $_POST['aiact_reply_label'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['aiact_reply_label'] ) ), 0, 80 ) : self::REPLY_LABEL,
			)
		);
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( 'Réglages de transparence IA enregistrés.' ), MYIAS_Admin::url( 'guard' ) . '#aiact' ) );
		exit;
	}

	/** Section « Transparence IA » de la page Garde-fou. */
	public static function section() {
		$reg  = self::registry( 15 );
		$mode = self::opt( 'aiact_mode' );
		$f    = function ( $do, $inner, $class = 'myias-inline' ) {
			return '<form method="post" class="' . $class . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_aiact', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_aiact"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $inner . '</form>';
		};
		echo '<section class="myias-card" id="aiact"><h3>Transparence IA <small class="myias-muted">— règlement européen sur l’IA (article 50), en vigueur depuis le 2 août 2026</small></h3>';
		echo '<p class="myias-muted">Les textes écrits par l’IA et publiés sans relecture humaine, les images et vidéos générées par l’IA, et les réponses automatiques doivent être signalés au public. MyIASocial ajoute la mention, coche l’étiquette « contenu IA » de TikTok et YouTube, et garde la trace de chaque relecture.</p>';
		if ( $reg ) {
			echo '<table class="widefat striped myias-aiact-reg"><thead><tr><th>Publication</th><th>Part d’IA</th><th>Relue par</th><th>Mention</th></tr></thead><tbody>';
			foreach ( $reg as $r ) {
				echo '<tr><td>' . MYIAS_Networks::badge( $r['network'] ) . ' ' . esc_html( $r['text'] ) . ' <small class="myias-muted">' . esc_html( $r['date'] ? MYIAS_Posts::utc_to_local( $r['date'], 'j M H:i' ) : '' ) . '</small></td><td>' . esc_html( implode( ' + ', array_filter( array( $r['ai_text'] ? 'texte' : '', $r['ai_media'] ? 'image/vidéo' : '' ) ) ) ) . '</td><td>' . ( $r['reviewer'] ? esc_html( $r['reviewer'] ) : '<span class="myias-tag is-moyen">aucune relecture</span>' ) . '</td><td>' . esc_html( $r['label'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="myias-empty">Aucune publication rédigée avec l’IA pour l’instant.</p>';
		}
		echo '<p>' . $f( 'csv', '<button class="button">Télécharger le registre complet (CSV)</button>' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$r = function ( $val, $label ) use ( $mode ) {
			return '<label class="myias-check"><input type="radio" name="aiact_mode" value="' . $val . '"' . checked( $mode, $val, false ) . '><span>' . $label . '</span></label>';
		};
		$inner = '<fieldset class="myias-levels"><legend>Mention sur les publications</legend>'
			. $r( 'review', '<b>Seulement sans relecture humaine</b> (recommandé) — textes de l’IA publiés automatiquement (partage automatique, agents, recyclage) ; une publication relue dans le Studio ou validée par votre client n’en a pas besoin' )
			. $r( 'always', '<b>Sur toutes les publications rédigées avec l’IA</b>, même relues' )
			. $r( 'off', 'Ne rien ajouter <small class="myias-muted">(vous gérez vous-même la transparence)</small>' )
			. '</fieldset><p class="myias-muted">Les images et vidéos marquées « générées par l’IA » dans le Studio sont toujours signalées.</p>'
			. '<label class="myias-block">Texte de la mention<input type="text" name="aiact_label" class="regular-text" maxlength="80" value="' . esc_attr( self::opt( 'aiact_label' ) ) . '"></label>'
			. '<label class="myias-check"><input type="checkbox" name="aiact_reply" value="1"' . checked( (int) self::opt( 'aiact_reply' ), 1, false ) . '><span>Signaler les réponses automatiques aux commentaires</span></label>'
			. '<label class="myias-block">Texte ajouté aux réponses automatiques<input type="text" name="aiact_reply_label" class="regular-text" maxlength="80" value="' . esc_attr( self::opt( 'aiact_reply_label' ) ) . '"></label>'
			. '<p><button class="button button-primary">Enregistrer</button></p><p class="myias-muted">MyIASocial vous aide à respecter ces règles mais ne remplace pas un avis juridique.</p>';
		echo $f( 'settings', $inner, 'myias-form' ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
