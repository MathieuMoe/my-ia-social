<?php
/**
 * Clés d'IA partagées entre les extensions MAM-COM installées sur le même site
 * (MyIAssistant, MyIADoctor, MyIASocial, MyIAEcolo).
 *
 * Protocole commun (identique dans chaque extension, seul le préfixe change) :
 * - filtre  « mamcom_ai_keyring »     : chaque extension ajoute ses clés (déchiffrées en mémoire, jamais affichées) ;
 * - action  « mamcom_ai_keyring_set » : ( extension cible, fournisseur, données ) — l'extension cible enregistre la clé
 *   avec son propre chiffrement.
 * Identifiants de fournisseurs communs : gemini, groq, zai, anthropic, openai, mistral, openrouter, custom.
 * Rien n'est copié sans un clic d'un administrateur ; les clés restent masquées (4 derniers caractères).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Keyring {

	const SLUG  = 'myiasocial';
	const LABEL = 'MyIASocial';

	public static function init() {
		add_filter( 'mamcom_ai_keyring', array( __CLASS__, 'expose' ) );
		add_action( 'mamcom_ai_keyring_set', array( __CLASS__, 'receive' ), 10, 3 );
		add_action( 'wp_ajax_mamcom_keyring_' . self::SLUG, array( __CLASS__, 'ajax' ) );
	}

	/* --- Adaptateur propre à l'extension --------------------------------- */

	private static function provider_ids() {
		return array_keys( (array) MYIAS_AI::providers() );
	}

	private static function get_key( $id ) {
		return trim( (string) MYIAS_AI::key( $id ) );
	}

	private static function get_setting( $k ) {
		return (string) MYIAS_Settings::get( $k, '' );
	}

	private static function save( array $values ) {
		MYIAS_Settings::update( $values );
	}

	/** Ajoute le fournisseur à la liste des IA utilisées s'il n'y figure pas. */
	private static function add_to_chain( $id ) {
		$c = (array) MYIAS_Settings::get( 'provider_chain', array() );
		if ( ! $c ) {
			$c = array_values( array_unique( array_filter( array( (string) MYIAS_Settings::get( 'provider', 'gemini' ), (string) MYIAS_Settings::get( 'provider_fallback', '' ) ) ) ) );
		}
		if ( ! in_array( $id, $c, true ) ) {
			$c[] = $id;
			MYIAS_Settings::update( array( 'provider_chain' => array_values( $c ) ) );
		}
	}

	/* --- Logique commune -------------------------------------------------- */

	public static function own() {
		$out = array();
		foreach ( self::provider_ids() as $id ) {
			$key  = self::get_key( $id );
			$base = 'custom' === $id ? self::get_setting( 'custom_base' ) : '';
			if ( '' === $key && '' === $base ) {
				continue;
			}
			$out[ $id ] = array(
				'key'   => $key,
				'base'  => $base,
				'model' => 'custom' === $id ? self::get_setting( 'custom_model' ) : '',
			);
		}
		return $out;
	}

	public static function expose( $all ) {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return $all;
		}
		$all = is_array( $all ) ? $all : array();
		$all[ self::SLUG ] = array( 'label' => self::LABEL, 'ids' => self::provider_ids(), 'keys' => self::own() );
		return $all;
	}

	public static function others() {
		$all = apply_filters( 'mamcom_ai_keyring', array() );
		$all = is_array( $all ) ? $all : array();
		unset( $all[ self::SLUG ] );
		ksort( $all );
		return $all;
	}

	public static function receive( $target, $id, $data ) {
		if ( self::SLUG !== $target || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::store( (string) $id, (array) $data );
	}

	private static function store( $id, array $d ) {
		if ( ! in_array( $id, self::provider_ids(), true ) ) {
			return false;
		}
		$v = array();
		if ( isset( $d['key'] ) && '' !== (string) $d['key'] ) {
			$v[ $id . '_key' ] = sanitize_text_field( (string) $d['key'] );
		}
		if ( 'custom' === $id ) {
			if ( ! empty( $d['base'] ) ) {
				$v['custom_base'] = esc_url_raw( (string) $d['base'] );
			}
			if ( ! empty( $d['model'] ) && '' === self::get_setting( 'custom_model' ) ) {
				$v['custom_model'] = sanitize_text_field( (string) $d['model'] );
			}
		}
		if ( ! $v ) {
			return false;
		}
		self::save( $v );
		self::add_to_chain( $id );
		return true;
	}

	/** Valeur qui identifie une clé (l'adresse pour « custom » sans clé). */
	private static function ident( $d ) {
		$d = (array) $d;
		return '' !== (string) ( $d['key'] ?? '' ) ? (string) $d['key'] : 'base:' . (string) ( $d['base'] ?? '' );
	}

	public static function mask( $k ) {
		$k = (string) $k;
		return '' === $k ? '' : ( strlen( $k ) > 10 ? '•••• ' . substr( $k, -4 ) : '••••' );
	}

	/** Importe (depuis les autres extensions) ou copie (vers elles). Renvoie un message. */
	public static function run( $op ) {
		$others = self::others();
		$own    = self::own();
		$done   = array();
		if ( 0 === strpos( $op, 'import' ) ) {
			$replace = 'import_all' === $op;
			foreach ( $others as $slug => $o ) {
				foreach ( (array) $o['keys'] as $id => $d ) {
					if ( isset( $done[ $id ] ) || ! in_array( $id, self::provider_ids(), true ) ) {
						continue;
					}
					$here = isset( $own[ $id ] ) ? self::ident( $own[ $id ] ) : '';
					if ( ( '' === $here || ( $replace && $here !== self::ident( $d ) ) ) && self::store( $id, $d ) ) {
						$done[ $id ] = $o['label'];
					}
				}
			}
			if ( ! $done ) {
				return 'Rien à importer : ' . self::LABEL . ' a déjà ces clés.';
			}
			$l = array();
			foreach ( $done as $id => $from ) {
				$l[] = $id . ' (depuis ' . $from . ')';
			}
			return 'Clés importées dans ' . self::LABEL . ' : ' . implode( ', ', $l ) . '.';
		}
		$replace = 'push_all' === $op;
		foreach ( $others as $slug => $o ) {
			foreach ( $own as $id => $d ) {
				if ( ! in_array( $id, (array) $o['ids'], true ) ) {
					continue;
				}
				$there = isset( $o['keys'][ $id ] ) ? self::ident( $o['keys'][ $id ] ) : '';
				if ( '' === $there || ( $replace && $there !== self::ident( $d ) ) ) {
					do_action( 'mamcom_ai_keyring_set', $slug, $id, $d );
					$done[ $o['label'] ][] = $id;
				}
			}
		}
		if ( ! $done ) {
			return 'Rien à copier : les autres extensions ont déjà ces clés.';
		}
		$l = array();
		foreach ( $done as $label => $ids ) {
			$l[] = $label . ' (' . implode( ', ', $ids ) . ')';
		}
		return 'Clés copiées vers : ' . implode( ' ; ', $l ) . '.';
	}

	public static function ajax() {
		check_ajax_referer( 'mamcom_keyring_' . self::SLUG, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Accès refusé.' ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore
		if ( ! in_array( $op, array( 'import_missing', 'import_all', 'push_missing', 'push_all' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Opération inconnue.' ) );
		}
		$msg = self::run( $op );
		wp_send_json_success( array( 'message' => $msg, 'reload' => 0 !== strpos( $msg, 'Rien' ) ) );
	}

	/** Encadré à afficher dans la section IA des réglages (fonctionne aussi à l'intérieur d'un formulaire). */
	public static function render() {
		$others = self::others();
		if ( ! $others ) {
			return;
		}
		$own = self::own();
		$ids = self::provider_ids();
		$any = false;
		foreach ( $others as $o ) {
			if ( array_intersect( array_keys( (array) $o['keys'] ), $ids ) ) {
				$any = true;
			}
		}
		$names = array( 'gemini' => 'Google Gemini', 'groq' => 'Groq', 'zai' => 'Z.ai (GLM)', 'anthropic' => 'Claude (Anthropic)', 'openai' => 'ChatGPT (OpenAI)', 'mistral' => 'Mistral AI', 'openrouter' => 'OpenRouter', 'custom' => 'Autre (compatible OpenAI)' );
		$u     = 'mamkr-' . self::SLUG;
		echo '<div class="mamcom-keyring" id="' . esc_attr( $u ) . '" style="border:1px solid #c7d2fe;background:#eef2ff;border-radius:12px;padding:12px 16px;margin:12px 0">';
		echo '<strong>🔑 Clés partagées avec vos extensions MAM-COM</strong>';
		echo '<p style="margin:6px 0 8px;color:#475569">Installées sur ce site : ' . esc_html( implode( ', ', wp_list_pluck( $others, 'label' ) ) ) . '. Une clé saisie une fois peut servir à toutes : copiez-la ici ou envoyez la vôtre aux autres. Les clés restent chiffrées dans chaque extension et ne sont jamais affichées en entier.</p>';
		echo '<table class="widefat striped" style="max-width:860px"><thead><tr><th>IA</th><th>' . esc_html( self::LABEL ) . ' (ici)</th>';
		foreach ( $others as $o ) {
			echo '<th>' . esc_html( $o['label'] ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$shown = 0;
		foreach ( $ids as $id ) {
			$cells = '';
			$has   = isset( $own[ $id ] );
			$rowany = $has;
			foreach ( $others as $o ) {
				if ( ! in_array( $id, (array) $o['ids'], true ) ) {
					$cells .= '<td style="color:#94a3b8">—</td>';
					continue;
				}
				if ( isset( $o['keys'][ $id ] ) ) {
					$rowany = true;
					$same   = $has && self::ident( $own[ $id ] ) === self::ident( $o['keys'][ $id ] );
					$cells .= '<td>' . esc_html( 'custom' === $id && '' === (string) $o['keys'][ $id ]['key'] ? 'adresse enregistrée' : self::mask( $o['keys'][ $id ]['key'] ) ) . ( $has ? ( $same ? ' <span style="color:#16a34a">✓ identique</span>' : ' <span style="color:#d97706">différente</span>' ) : '' ) . '</td>';
				} else {
					$cells .= '<td style="color:#94a3b8">absente</td>';
				}
			}
			if ( ! $rowany ) {
				continue;
			}
			++$shown;
			echo '<tr><td>' . esc_html( isset( $names[ $id ] ) ? $names[ $id ] : $id ) . '</td><td>' . ( $has ? esc_html( 'custom' === $id && '' === (string) $own[ $id ]['key'] ? 'adresse enregistrée' : self::mask( $own[ $id ]['key'] ) ) : '<span style="color:#94a3b8">absente</span>' ) . '</td>' . $cells . '</tr>'; // phpcs:ignore
		}
		if ( ! $shown ) {
			echo '<tr><td colspan="' . ( 2 + count( $others ) ) . '">Aucune clé enregistrée pour le moment.</td></tr>';
		}
		echo '</tbody></table><p style="margin:10px 0 0;display:flex;gap:6px;flex-wrap:wrap;align-items:center">';
		if ( $any ) {
			echo '<button type="button" class="button button-primary" data-mamkr="import_missing">Importer les clés manquantes</button>';
			echo '<button type="button" class="button" data-mamkr="import_all" data-confirm="Remplacer les clés de ' . esc_attr( self::LABEL ) . ' par celles des autres extensions quand elles diffèrent ?">Tout importer (remplace)</button>';
		}
		if ( $own ) {
			echo '<button type="button" class="button" data-mamkr="push_missing">Copier mes clés vers les autres</button>';
			echo '<button type="button" class="button" data-mamkr="push_all" data-confirm="Remplacer les clés des autres extensions par celles de ' . esc_attr( self::LABEL ) . ' quand elles diffèrent ?">Copier et remplacer</button>';
		}
		echo '<span class="mamkr-msg" style="font-weight:600"></span></p></div>';
		?>
		<script>
		( function () {
			var box = document.getElementById( <?php echo wp_json_encode( $u ); ?> );
			if ( ! box ) { return; }
			box.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '[data-mamkr]' );
				if ( ! b ) { return; }
				e.preventDefault();
				if ( b.getAttribute( 'data-confirm' ) && ! window.confirm( b.getAttribute( 'data-confirm' ) ) ) { return; }
				var m = box.querySelector( '.mamkr-msg' );
				var f = new FormData();
				f.append( 'action', <?php echo wp_json_encode( 'mamcom_keyring_' . self::SLUG ); ?> );
				f.append( 'nonce', <?php echo wp_json_encode( wp_create_nonce( 'mamcom_keyring_' . self::SLUG ) ); ?> );
				f.append( 'op', b.getAttribute( 'data-mamkr' ) );
				b.disabled = true;
				m.textContent = '…';
				fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: f } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( j ) {
						m.textContent = ( j && j.data && j.data.message ) || 'Erreur inattendue.';
						if ( j && j.success && j.data.reload ) { window.setTimeout( function () { window.location.reload(); }, 1400 ); }
					} )
					.catch( function () { m.textContent = 'Erreur réseau.'; } )
					.then( function () { b.disabled = false; } );
			} );
		} )();
		</script>
		<?php
	}
}
