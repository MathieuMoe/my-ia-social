<?php
/**
 * Fournisseurs d'IA : Gemini, Claude (Anthropic), ChatGPT (OpenAI), Groq, Z.ai (GLM), Mistral, OpenRouter
 * et toute API compatible OpenAI (Ollama, LM Studio…). Avec IA de secours automatique.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_AI {

	/**
	 * Registre des fournisseurs.
	 * type : gemini | anthropic | openai (API « chat/completions »).
	 */
	public static function providers() {
		$list = array(
			// @direct-start
			'mamcom'     => array(
				'label' => 'MAM-COM IA (incluse)', 'type' => 'mamcom', 'free' => true, 'base' => self::mamcom_base(),
				'model' => 'auto', 'models' => array( 'auto' ),
				'key_url' => '', 'note' => 'Incluse avec l’extension : aucune clé à créer. Quelques dizaines de demandes par jour sans licence, bien davantage avec une licence. Les messages ne sont pas conservés par MAM-COM.',
			),
			// @direct-end
			'gemini'     => array(
				'label' => 'Google Gemini', 'type' => 'gemini', 'free' => true,
				'model' => 'gemini-3.5-flash-lite', 'models' => array( 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-2.5-flash', 'gemini-flash-latest' ),
				'key_url' => 'https://aistudio.google.com/apikey', 'note' => 'Offre gratuite avec quota quotidien.',
			),
			'groq'       => array(
				'label' => 'Groq (GPT-OSS, Qwen)', 'type' => 'openai', 'free' => true, 'base' => 'https://api.groq.com/openai/v1',
				'model' => 'openai/gpt-oss-120b', 'models' => array( 'openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'qwen/qwen3.8-27b' ),
				'key_url' => 'https://console.groq.com/keys', 'note' => 'Offre gratuite limitée en nombre de requêtes, très rapide. Idéal aussi en secours. (Groq a retiré Llama 3 en août 2026.)',
			),
			'zai'        => array(
				'label' => 'Z.ai (GLM)', 'type' => 'openai', 'free' => true, 'base' => 'https://api.z.ai/api/paas/v4',
				'model' => 'glm-4.7-flash', 'models' => array( 'glm-4.7-flash', 'glm-4.5-flash' ),
				'key_url' => 'https://z.ai/manage-apikey/apikey-list', 'note' => 'IA chinoise (Zhipu). Modèles « Flash » gratuits sans carte bancaire, environ 1 requête par seconde. Très bon en relais.',
			),
			'anthropic'  => array(
				'label' => 'Claude (Anthropic)', 'type' => 'anthropic', 'free' => false,
				'model' => 'claude-haiku-5-5', 'models' => array( 'claude-haiku-5-5', 'claude-sonnet-5-5' ),
				'key_url' => 'https://console.anthropic.com/settings/keys', 'note' => 'Payant à l’usage. Haiku = rapide et économique, Sonnet = plus fin.',
			),
			'openai'     => array(
				'label' => 'ChatGPT (OpenAI)', 'type' => 'openai', 'free' => false, 'base' => 'https://api.openai.com/v1',
				'model' => 'gpt-4.1-mini', 'models' => array( 'gpt-4.1-mini', 'gpt-4.1-nano', 'gpt-4o-mini' ),
				'key_url' => 'https://platform.openai.com/api-keys', 'note' => 'Payant à l’usage. Les « mini » et « nano » sont les plus économiques.',
			),
			'mistral'    => array(
				'label' => 'Mistral AI', 'type' => 'openai', 'free' => false, 'base' => 'https://api.mistral.ai/v1',
				'model' => 'mistral-small-latest', 'models' => array( 'mistral-small-latest', 'mistral-large-latest' ),
				'key_url' => 'https://console.mistral.ai/api-keys', 'note' => 'IA française. Son API est payante à l’usage : activer « API Pay-as-you-go » sur admin.mistral.ai (avec un plafond de dépense).',
			),
			'openrouter' => array(
				'label' => 'OpenRouter (des centaines de modèles)', 'type' => 'openai', 'free' => true, 'base' => 'https://openrouter.ai/api/v1',
				'model' => 'openrouter/free', 'models' => array( 'openrouter/free', 'openrouter/auto' ),
				'key_url' => 'https://openrouter.ai/keys', 'note' => 'Gratuit par défaut (openrouter/free : DeepSeek, Qwen, GLM, Kimi… en version gratuite), 50 requêtes par jour sans carte. « openrouter/auto » choisit un modèle payant.',
			),
			'custom'     => array(
				'label' => 'Autre (compatible OpenAI)', 'type' => 'openai', 'free' => true, 'base' => '',
				'model' => '', 'models' => array(),
				'key_url' => '', 'note' => 'Ollama, LM Studio, un serveur Llama hébergé… Indiquez l’adresse de l’API.',
			),
		);
		// WordPress 7.0+ : client d'IA intégré. Le fournisseur et sa clé se règlent dans Réglages → Connecteurs.
		if ( self::wp_ai_available() ) {
			$list = array(
				'wordpress' => array(
					'label' => 'IA de WordPress (Réglages → Connecteurs)', 'type' => 'wpai', 'free' => true,
					'model' => '', 'models' => array(),
					'key_url' => '', 'note' => 'Utilise le fournisseur d’IA configuré dans WordPress (client d’IA de WordPress 7.0). Aucune clé à saisir ici.',
				),
			) + $list;
		}
		return $list;
	}

	/** Le client d'IA de WordPress (7.0+) est-il présent ? */
	public static function wp_ai_available() {
		return function_exists( 'wp_ai_client_prompt' );
	}

	/** Le client d'IA de WordPress a-t-il un fournisseur capable de générer du texte ? (sans appel réseau) */
	private static function wp_ai_ready() {
		if ( ! self::wp_ai_available() ) {
			return false;
		}
		try {
			$b = wp_ai_client_prompt( 'test' );
			return is_object( $b ) && method_exists( $b, 'is_supported_for_text_generation' ) && $b->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** Réponse par le client d'IA de WordPress. */
	private static function wpai( $id, $system, array $messages ) {
		$conv = '';
		$last = array_pop( $messages );
		foreach ( $messages as $m ) {
			$conv .= ( 'assistant' === $m['role'] ? 'Assistant : ' : 'Visiteur : ' ) . $m['content'] . "\n\n";
		}
		$prompt = ( '' !== $conv ? "Conversation précédente :\n" . $conv . "Nouveau message du visiteur :\n" : '' ) . ( $last ? (string) $last['content'] : '' );
		try {
			$text = wp_ai_client_prompt( $prompt )
				->using_system_instruction( $system )
				->using_temperature( (float) MYIAS_Settings::get( 'temperature', 0.4 ) )
				->using_max_tokens( self::max_tokens() )
				->generate_text();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'myias_api', 'IA de WordPress : ' . $e->getMessage() );
		}
		if ( is_wp_error( $text ) ) {
			return new WP_Error( 'myias_api', 'IA de WordPress : ' . $text->get_error_message() );
		}
		return array( 'text' => trim( (string) $text ), 'blocked' => false, 'finish' => '' );
	}

	public static function info( $id ) {
		$p = self::providers();
		return isset( $p[ $id ] ) ? $p[ $id ] : null;
	}

	// @direct-start
	/** Adresse de MAM-COM IA (modifiable par le filtre mamcom_ai_base, ex. pour un serveur de test). */
	public static function mamcom_base() {
		return rtrim( (string) apply_filters( 'mamcom_ai_base', 'https://licences.mam-com.com/v1' ), '/' );
	}

	/** Clé pour MAM-COM IA : la licence si elle est active, sinon le jeton gratuit du site (commun aux extensions MAM-COM). */
	public static function mamcom_key() {
		if ( class_exists( 'MYIAS_License' ) && MYIAS_License::is_valid() && MYIAS_License::key() ) {
			return (string) MYIAS_License::key();
		}
		return (string) get_option( 'mamcom_ai_token', '' );
	}

	/** Inscription gratuite du site auprès de MAM-COM IA (une fois ; jeton partagé par toutes les extensions MAM-COM). */
	public static function mamcom_register() {
		if ( get_transient( 'mamcom_ai_reg_wait' ) ) {
			return '';
		}
		$res = wp_remote_post( self::mamcom_base() . '/register', array(
			'timeout' => 15,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'site_url' => home_url( '/' ), 'product' => 'myiasocial', 'version' => defined( 'MYIAS_VERSION' ) ? MYIAS_VERSION : '' ) ),
		) );
		$j = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $j['token'] ) || 0 !== strpos( (string) $j['token'], 'mf_' ) ) {
			set_transient( 'mamcom_ai_reg_wait', 1, 5 * MINUTE_IN_SECONDS );
			return '';
		}
		update_option( 'mamcom_ai_token', (string) $j['token'], false );
		return (string) $j['token'];
	}
	// @direct-end

	public static function key( $id ) {
		if ( 'mamcom' === $id ) { // @direct-line
			return self::mamcom_key(); // @direct-line
		} // @direct-line
		$const = 'MYIAS_' . strtoupper( $id ) . '_KEY';
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		return MYIAS_Settings::secret( $id . '_key' );
	}

	/** Modèle de remplacement utilisé pendant une nouvelle tentative. */
	private static $model_override = array();

	/** Modèles retirés par les fournisseurs → remplaçants. */
	public static function retired() {
		return array(
			'llama-3.3-70b-versatile' => 'openai/gpt-oss-120b',
			'llama-3.1-8b-instant'    => 'openai/gpt-oss-20b',
			'llama3-70b-8192'         => 'openai/gpt-oss-120b',
			'llama3-8b-8192'          => 'openai/gpt-oss-20b',
		);
	}

	public static function model( $id ) {
		if ( isset( self::$model_override[ $id ] ) ) {
			return self::$model_override[ $id ];
		}
		$m = trim( (string) MYIAS_Settings::get( $id . '_model', '' ) );
		$r = self::retired();
		if ( isset( $r[ $m ] ) ) {
			$m = $r[ $m ];
		}
		if ( '' === $m ) {
			$info = self::info( $id );
			$m    = $info ? $info['model'] : '';
		}
		return $m;
	}

	public static function base( $id ) {
		if ( 'custom' === $id ) {
			return rtrim( (string) MYIAS_Settings::get( 'custom_base', '' ), '/' );
		}
		$info = self::info( $id );
		return $info && ! empty( $info['base'] ) ? $info['base'] : '';
	}

	/** Le fournisseur est-il utilisable (clé ou adresse renseignée) ? */
	public static function ready( $id ) {
		$info = self::info( $id );
		if ( ! $info ) {
			return false;
		}
		if ( 'custom' === $id ) {
			return (bool) self::base( 'custom' );
		}
		if ( 'mamcom' === $id ) { // @direct-line
			return true; // @direct-line
		} // @direct-line
		if ( 'wpai' === $info['type'] ) {
			return self::wp_ai_ready();
		}
		return (bool) self::key( $id );
	}

	/**
	 * Le fournisseur est-il activé par l'administrateur (dans la liste « IA utilisées ») ET prêt ?
	 * Seuls ces fournisseurs reçoivent des données (chat, dictée vocale, lecture des PDF).
	 */
	public static function enabled( $id ) {
		return in_array( $id, self::chain( true ), true );
	}

	/**
	 * Appel principal, avec bascule sur l'IA de secours en cas de quota ou d'erreur.
	 *
	 * @return array|WP_Error array('text','blocked','finish','provider')
	 */
	/** Longueur maximale des réponses ; relevée ponctuellement pour les générations de configuration. */
	public static $max_tokens_override = 0;

	public static function max_tokens() {
		return self::$max_tokens_override ? (int) self::$max_tokens_override : (int) MYIAS_Settings::get( 'max_tokens', 2048 );
	}

	/**
	 * Ordre d'utilisation des IA.
	 * Mode « single » : uniquement la première. Mode « chain » : chacune à son tour si la précédente
	 * échoue (quota gratuit épuisé, surcharge, panne).
	 */
	public static function chain( $only_ready = false ) {
		$all   = array_keys( self::providers() );
		$chain = array_values( array_intersect( (array) MYIAS_Settings::get( 'provider_chain', array() ), $all ) );
		if ( ! $chain ) {
			// Réglages antérieurs : principale + secours.
			$chain = array_values( array_unique( array_filter( array( (string) MYIAS_Settings::get( 'provider', 'gemini' ), (string) MYIAS_Settings::get( 'provider_fallback', '' ) ) ) ) );
		}
		// @direct-start
		// MAM-COM IA ajoutée une fois : en dernier recours si une autre IA a une clé, sinon en premier.
		if ( ! get_option( 'myias_mamcom_added' ) && isset( $all ) && in_array( 'mamcom', $all, true ) ) {
			update_option( 'myias_mamcom_added', 1, false );
			if ( ! in_array( 'mamcom', $chain, true ) ) {
				$others = array_filter( $chain, array( __CLASS__, 'ready' ) );
				$chain  = $others ? array_merge( $chain, array( 'mamcom' ) ) : array_merge( array( 'mamcom' ), $chain );
				MYIAS_Settings::update( array( 'provider_chain' => $chain ) );
			}
		}
		// @direct-end
		if ( 'single' === MYIAS_Settings::get( 'ai_mode', 'chain' ) ) {
			$chain = array_slice( $chain, 0, 1 );
		}
		if ( $only_ready ) {
			$chain = array_values( array_filter( $chain, array( __CLASS__, 'ready' ) ) );
		}
		return $chain;
	}

	public static function chat( $system, array $messages ) {
		$messages = self::normalize( $messages );
		$chain    = self::chain();
		if ( ! $chain ) {
			$chain = array( (string) MYIAS_Settings::get( 'provider', 'gemini' ) );
		}
		// Les IA en pause (quota atteint) passent en dernier, dans l'ordre de leur reprise.
		$live = array();
		$wait = array();
		foreach ( $chain as $rank => $id ) {
			if ( $rank && ! self::ready( $id ) ) {
				continue;
			}
			if ( self::cooling( $id ) ) {
				$wait[ $id ] = self::cooling( $id );
			} else {
				$live[] = $id;
			}
		}
		asort( $wait );
		$order = array_merge( $live, array_keys( $wait ) );
		$res   = null;
		$first = null;
		$n     = count( $order );
		foreach ( $order as $k => $id ) {
			// Une IA en pause n'est réessayée que si plus aucune autre ne peut répondre.
			if ( isset( $wait[ $id ] ) && $k < $n - 1 ) {
				continue;
			}
			$res = self::call( $id, $system, $messages );
			if ( ! is_wp_error( $res ) ) {
				$rank = array_search( $id, $chain, true );
				if ( $rank ) {
					$res['fallback'] = true;
					$res['rank']     = $rank + 1;
				}
				return $res;
			}
			$first = $first ? $first : $res;
		}
		// Toutes ont échoué : on renvoie l'erreur de la première (la plus parlante).
		return $first ? $first : $res;
	}

	/* ------------------------------------------------------------------ */
	/* IA mises en pause (quota atteint, clé refusée, surcharge)            */
	/* ------------------------------------------------------------------ */

	private static function cool_all() {
		$c = get_transient( 'myias_ai_cooldown' );
		return is_array( $c ) ? $c : array();
	}

	/** Timestamp de fin de pause, ou 0. */
	public static function cooling( $id ) {
		$c = self::cool_all();
		return isset( $c[ $id ]['until'] ) && $c[ $id ]['until'] > time() ? (int) $c[ $id ]['until'] : 0;
	}

	/** [ until, why ] ou null. */
	public static function cooldown( $id ) {
		$c = self::cool_all();
		return isset( $c[ $id ]['until'] ) && $c[ $id ]['until'] > time() ? $c[ $id ] : null;
	}

	private static function cool( $id, $seconds, $why ) {
		$c = array_filter( self::cool_all(), function ( $x ) {
			return ( $x['until'] ?? 0 ) > time();
		} );
		$c[ $id ] = array( 'until' => time() + max( 30, min( 2 * DAY_IN_SECONDS, (int) $seconds ) ), 'why' => $why );
		set_transient( 'myias_ai_cooldown', $c, 2 * DAY_IN_SECONDS );
	}

	private static function uncool( $id ) {
		$c = self::cool_all();
		if ( isset( $c[ $id ] ) ) {
			unset( $c[ $id ] );
			set_transient( 'myias_ai_cooldown', $c, 2 * DAY_IN_SECONDS );
		}
	}

	/**
	 * Délai annoncé par le fournisseur, en secondes (0 si aucun).
	 * Gemini : details[].retryDelay « 36662s » ou « Please retry in 10h11m2s » ; OpenAI/Groq : « try again in 7m12s ».
	 */
	public static function retry_delay( $msg, $json = null ) {
		if ( is_array( $json ) && ! empty( $json['error']['details'] ) && is_array( $json['error']['details'] ) ) {
			foreach ( $json['error']['details'] as $d ) {
				if ( ! empty( $d['retryDelay'] ) && preg_match( '/^([\d.]+)s$/', (string) $d['retryDelay'], $m ) ) {
					return (int) ceil( (float) $m[1] );
				}
			}
		}
		if ( preg_match( '/(?:retry|try again) in\s+(?:(\d+)h)?\s*(?:(\d+)m(?!s))?\s*(?:([\d.]+)s)?/i', (string) $msg, $m ) && ( ! empty( $m[1] ) || ! empty( $m[2] ) || ! empty( $m[3] ) ) ) {
			return (int) ( (int) ( $m[1] ?? 0 ) * 3600 + (int) ( $m[2] ?? 0 ) * 60 + ceil( (float) ( $m[3] ?? 0 ) ) );
		}
		return 0;
	}

	public static function call( $id, $system, array $messages ) {
		$info = self::info( $id );
		if ( ! $info ) {
			return new WP_Error( 'myias_provider', 'Fournisseur inconnu.' );
		}
		if ( ! self::ready( $id ) ) {
			return new WP_Error( 'myias_no_key', $info['label'] . ' : clé ou adresse manquante.' );
		}
		$r = self::dispatch( $info['type'], $id, $system, $messages );

		// Modèle surchargé, quota du modèle atteint ou modèle retiré : on essaie les autres modèles du même fournisseur.
		if ( is_wp_error( $r ) && in_array( $r->get_error_code(), array( 'myias_busy', 'myias_model', 'myias_quota' ), true ) && ! empty( $info['models'] ) ) {
			$tried = array( self::model( $id ) );
			foreach ( $info['models'] as $alt ) {
				if ( in_array( $alt, $tried, true ) || count( $tried ) >= 3 ) {
					continue;
				}
				$tried[]                       = $alt;
				self::$model_override[ $id ] = $alt;
				$r2                            = self::dispatch( $info['type'], $id, $system, $messages );
				unset( self::$model_override[ $id ] );
				if ( ! is_wp_error( $r2 ) ) {
					$r2['model'] = $alt;
					$r           = $r2;
					break;
				}
			}
		}
		if ( ! is_wp_error( $r ) ) {
			$r['provider'] = $id;
			if ( empty( $r['model'] ) ) {
				$r['model'] = self::model( $id );
			}
			self::uncool( $id );
		} else {
			$code = $r->get_error_code();
			$data = (array) $r->get_error_data();
			if ( 'myias_quota' === $code ) {
				// Quota épuisé sur tous les modèles essayés : pause jusqu'à la reprise annoncée.
				$daily = (bool) preg_match( '/per ?day|daily|PerDay/i', $r->get_error_message() );
				self::cool( $id, ! empty( $data['retry'] ) ? (int) $data['retry'] : ( $daily ? HOUR_IN_SECONDS : 60 ), 'quota' );
			} elseif ( 'myias_auth' === $code ) {
				self::cool( $id, 10 * MINUTE_IN_SECONDS, 'auth' );
			} elseif ( 'myias_plan' === $code ) {
				self::cool( $id, HOUR_IN_SECONDS, 'plan' );
			} elseif ( 'myias_busy' === $code ) {
				self::cool( $id, 2 * MINUTE_IN_SECONDS, 'busy' );
			}
		}
		return $r;
	}

	private static function dispatch( $type, $id, $system, array $messages ) {
		switch ( $type ) {
			case 'anthropic':
				return self::anthropic( $id, $system, $messages );
			case 'gemini':
				return self::gemini( $id, $system, $messages );
			case 'wpai':
				return self::wpai( $id, $system, $messages );
			default:
				return self::openai( $id, $system, $messages );
		}
	}

	/** Commence par un message utilisateur et fusionne les messages consécutifs du même rôle. */
	private static function normalize( array $messages ) {
		$out = array();
		foreach ( $messages as $m ) {
			if ( ! $out && 'assistant' === $m['role'] ) {
				continue;
			}
			$n = count( $out );
			if ( $n && $out[ $n - 1 ]['role'] === $m['role'] ) {
				$out[ $n - 1 ]['content'] .= "\n\n" . $m['content'];
			} else {
				$out[] = array( 'role' => $m['role'], 'content' => (string) $m['content'] );
			}
		}
		return $out;
	}

	private static function http_error( $label, $code, $json ) {
		$msg = '';
		if ( isset( $json['error']['message'] ) ) {
			$msg = $json['error']['message'];
		} elseif ( isset( $json['error'] ) && is_string( $json['error'] ) ) {
			$msg = $json['error'];
		} elseif ( isset( $json['message'] ) ) {
			$msg = $json['message'];
		}
		$text = $label . ' : ' . ( $msg ? $msg : 'erreur HTTP ' . $code );
		// Plus de crédit ou API non activée sur le compte (OpenAI sans crédit, Mistral sans « Pay-as-you-go »…).
		if ( 402 === (int) $code || preg_match( '/no credits|insufficient.?(quota|balance|credit)|credit balance is too low|billing|subscription|payment required|no active plan/i', $msg ) ) {
			return new WP_Error( 'myias_plan', $text );
		}
		if ( in_array( (int) $code, array( 401, 403 ), true ) || preg_match( '/invalid.{0,10}(api.?key|x-api-key)|api key not valid|unauthorized|permission denied/i', $msg ) ) {
			return new WP_Error( 'myias_auth', $text );
		}
		// Surcharge passagère, même renvoyée en 429 (ex. offre gratuite de Z.ai très demandée).
		if ( in_array( (int) $code, array( 500, 502, 503, 504, 529 ), true ) || preg_match( '/overloaded|high demand|unavailable|try again later/i', $msg ) ) {
			return new WP_Error( 'myias_busy', $text );
		}
		if ( 429 === (int) $code || preg_match( '/quota|rate.?limit|resource.?exhausted/i', $msg ) ) {
			return new WP_Error( 'myias_quota', $text, array( 'retry' => self::retry_delay( $msg, $json ) ) );
		}
		if ( 404 === (int) $code || preg_match( '/does not exist|not found|decommissioned|no longer supported|deprecated/i', $msg ) ) {
			return new WP_Error( 'myias_model', $text );
		}
		return new WP_Error( 'myias_api', $text );
	}

	private static function gemini( $id, $system, array $messages ) {
		$model    = preg_replace( '/[^a-zA-Z0-9\.\-_]/', '', self::model( $id ) );
		$contents = array();
		foreach ( $messages as $m ) {
			$contents[] = array(
				'role'  => 'assistant' === $m['role'] ? 'model' : 'user',
				'parts' => array( array( 'text' => (string) $m['content'] ) ),
			);
		}
		$res = wp_remote_post(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent',
			array(
				'timeout' => 25,
				'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => self::key( $id ) ),
				'body'    => wp_json_encode( array(
					'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
					'contents'          => $contents,
					'generationConfig'  => array(
						'temperature'     => (float) MYIAS_Settings::get( 'temperature', 0.5 ),
						'maxOutputTokens' => self::max_tokens(),
					),
				) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			return self::http_error( 'Gemini', $code, $json );
		}
		if ( ! empty( $json['promptFeedback']['blockReason'] ) ) {
			return array( 'text' => '', 'blocked' => true, 'finish' => $json['promptFeedback']['blockReason'] );
		}
		$cand   = isset( $json['candidates'][0] ) ? $json['candidates'][0] : array();
		$finish = isset( $cand['finishReason'] ) ? $cand['finishReason'] : '';
		$text   = '';
		foreach ( (array) ( $cand['content']['parts'] ?? array() ) as $p ) {
			if ( isset( $p['text'] ) && empty( $p['thought'] ) ) {
				$text .= $p['text'];
			}
		}
		return array( 'text' => trim( $text ), 'blocked' => in_array( $finish, array( 'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII' ), true ), 'finish' => $finish );
	}

	private static function anthropic( $id, $system, array $messages ) {
		$msgs = array();
		foreach ( $messages as $m ) {
			$msgs[] = array( 'role' => 'assistant' === $m['role'] ? 'assistant' : 'user', 'content' => (string) $m['content'] );
		}
		$res = wp_remote_post( 'https://api.anthropic.com/v1/messages', array(
			'timeout' => 25,
			'headers' => array(
				'Content-Type'      => 'application/json',
				'x-api-key'         => self::key( $id ),
				'anthropic-version' => '2023-06-01',
			),
			'body'    => wp_json_encode( array(
				'model'       => self::model( $id ),
				'max_tokens'  => self::max_tokens(),
				'temperature' => (float) MYIAS_Settings::get( 'temperature', 0.5 ),
				'system'      => $system,
				'messages'    => $msgs,
			) ),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			return self::http_error( 'Claude', $code, $json );
		}
		$text = '';
		foreach ( (array) ( $json['content'] ?? array() ) as $b ) {
			if ( isset( $b['type'] ) && 'text' === $b['type'] ) {
				$text .= $b['text'];
			}
		}
		$finish = isset( $json['stop_reason'] ) ? $json['stop_reason'] : '';
		return array( 'text' => trim( $text ), 'blocked' => 'refusal' === $finish, 'finish' => $finish );
	}

	private static function openai( $id, $system, array $messages ) {
		$base = self::base( $id );
		$msgs = array( array( 'role' => 'system', 'content' => $system ) );
		foreach ( $messages as $m ) {
			$msgs[] = array( 'role' => 'assistant' === $m['role'] ? 'assistant' : 'user', 'content' => (string) $m['content'] );
		}
		if ( 'mamcom' === $id && '' === self::key( 'mamcom' ) ) { // @direct-line
			self::mamcom_register(); // @direct-line
		} // @direct-line
		$headers = array( 'Content-Type' => 'application/json' );
		if ( 'mamcom' === $id ) { // @direct-line
			$headers['X-MAMCOM-Site'] = home_url( '/' ); // @direct-line
		} // @direct-line
		if ( self::key( $id ) ) {
			$headers['Authorization'] = 'Bearer ' . self::key( $id );
		}
		if ( 'openrouter' === $id ) {
			$headers['HTTP-Referer'] = home_url( '/' );
			$headers['X-Title']      = get_bloginfo( 'name' );
		}
		$body = array(
			'model'    => self::model( $id ),
			'messages' => $msgs,
		);
		// Les modèles OpenAI récents utilisent max_completion_tokens ; les autres API, max_tokens.
		if ( 'openai' === $id ) {
			$body['max_completion_tokens'] = self::max_tokens();
		} else {
			$body['max_tokens']  = self::max_tokens();
			$body['temperature'] = (float) MYIAS_Settings::get( 'temperature', 0.5 );
		}
		if ( 'zai' === $id ) {
			$body['thinking'] = array( 'type' => 'disabled' );
		}
		$res = wp_remote_post( $base . '/chat/completions', array(
			'timeout' => 30,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code  = wp_remote_retrieve_response_code( $res );
		$json  = json_decode( wp_remote_retrieve_body( $res ), true );
		$label = self::info( $id )['label'];
		// @direct-start
		static $mamcom_retry = false;
		if ( 401 === (int) $code && 'mamcom' === $id && ! $mamcom_retry && 0 === strpos( self::key( 'mamcom' ), 'mf_' ) ) {
			// Jeton gratuit refusé (site réinscrit ailleurs, serveur réinitialisé…) : nouveau jeton, nouvel essai.
			$mamcom_retry = true;
			delete_option( 'mamcom_ai_token' );
			delete_transient( 'mamcom_ai_reg_wait' );
			$again        = self::openai( $id, $system, $messages );
			$mamcom_retry = false;
			return $again;
		}
		// @direct-end
		if ( $code >= 400 ) {
			return self::http_error( $label, $code, $json );
		}
		$text   = isset( $json['choices'][0]['message']['content'] ) ? (string) $json['choices'][0]['message']['content'] : '';
		$finish = isset( $json['choices'][0]['finish_reason'] ) ? $json['choices'][0]['finish_reason'] : '';
		$text   = preg_replace( '#<think>.*?</think>#s', '', $text );
		return array( 'text' => trim( $text ), 'blocked' => 'content_filter' === $finish, 'finish' => $finish );
	}

	/** Liste des modèles disponibles pour la clé (bouton « Tester » de l'admin). */
	public static function list_models( $id ) {
		$info = self::info( $id );
		if ( ! $info || ! self::ready( $id ) ) {
			return new WP_Error( 'myias_no_key', 'Clé ou adresse manquante.' );
		}
		if ( 'wpai' === $info['type'] ) {
			return array( 'Fournisseur choisi dans Réglages → Connecteurs' );
		}
		if ( 'gemini' === $info['type'] ) {
			$res = wp_remote_get( 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=200', array(
				'timeout' => 20, 'headers' => array( 'x-goog-api-key' => self::key( $id ) ),
			) );
		} elseif ( 'anthropic' === $info['type'] ) {
			$res = wp_remote_get( 'https://api.anthropic.com/v1/models?limit=100', array(
				'timeout' => 20, 'headers' => array( 'x-api-key' => self::key( $id ), 'anthropic-version' => '2023-06-01' ),
			) );
		} else {
			$h = self::key( $id ) ? array( 'Authorization' => 'Bearer ' . self::key( $id ) ) : array();
			$res = wp_remote_get( self::base( $id ) . '/models', array( 'timeout' => 20, 'headers' => $h ) );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			return self::http_error( $info['label'], $code, $json );
		}
		$out = array();
		if ( 'gemini' === $info['type'] ) {
			foreach ( (array) ( $json['models'] ?? array() ) as $m ) {
				if ( in_array( 'generateContent', (array) ( $m['supportedGenerationMethods'] ?? array() ), true ) ) {
					$out[] = str_replace( 'models/', '', $m['name'] );
				}
			}
		} else {
			foreach ( (array) ( $json['data'] ?? array() ) as $m ) {
				if ( ! empty( $m['id'] ) ) {
					$out[] = $m['id'];
				}
			}
		}
		sort( $out );
		return $out;
	}

	/** Ancien nom conservé pour compatibilité. */
	public static function gemini_models() {
		return self::list_models( 'gemini' );
	}
}
