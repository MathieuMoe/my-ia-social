<?php
/**
 * Images créées par l'IA pour les publications (« Créer une publication » et assistant de rédaction).
 *
 * Fournisseurs : Google Gemini (images « Nano Banana »), OpenAI (GPT Image) et OpenRouter, avec la clé déjà
 * enregistrée dans Réglages → IA ; Cloudflare Workers AI (FLUX.1 schnell) pour des images gratuites (compte
 * Cloudflare gratuit, environ une centaine d'images par jour). L'image est rangée dans la médiathèque, marquée « générée par l'IA »
 * (la publication est alors signalée comme le demande le règlement européen sur l'IA).
 * Gemini et OpenRouter peuvent partir d'une image existante (mise en scène d'un produit).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Imagegen {

	/** Images par mois avec la formule gratuite (Pro : illimité). Les images sont payées au fournisseur avec votre clé. */
	const FREE_MONTH = 10;

	/** Formats proposés : libellé, rapport (Gemini, OpenRouter), taille OpenAI. */
	const FORMATS = array(
		'1:1'  => array( 'Carré (1:1)', '1:1', '1024x1024' ),
		'4:5'  => array( 'Portrait (4:5) — Instagram, Facebook', '4:5', '1024x1536' ),
		'2:3'  => array( 'Portrait long (2:3) — Pinterest', '2:3', '1024x1536' ),
		'9:16' => array( 'Vertical (9:16) — Story, Reel, TikTok', '9:16', '1024x1536' ),
		'16:9' => array( 'Paysage (16:9) — LinkedIn, X, YouTube', '16:9', '1536x1024' ),
	);

	/** Styles proposés : libellé, consigne pour l'IA (en anglais : les modèles d'images la suivent mieux). */
	const STYLES = array(
		'photo'        => array( 'Photo réaliste', 'Photorealistic, natural light, shot on a professional camera, shallow depth of field.' ),
		'product'      => array( 'Mise en scène produit', 'Professional product photography, appealing lifestyle setting, soft studio light, the product is the hero of the image.' ),
		'illustration' => array( 'Illustration', 'Modern editorial illustration, clean shapes, harmonious colors.' ),
		'flat'         => array( 'Graphique minimaliste', 'Minimalist flat design, bold simple shapes, plenty of negative space.' ),
		'3d'           => array( 'Rendu 3D', 'Soft 3D render, smooth materials, gentle lighting.' ),
		'watercolor'   => array( 'Aquarelle', 'Delicate watercolor painting on textured paper.' ),
	);

	/** Fournisseurs : libellé, IA de Réglages → IA dont la clé est utilisée, modèles (le premier par défaut, les suivants en secours). */
	public static function providers() {
		return array(
			'gemini'     => array(
				'label'  => 'Google Gemini (Nano Banana)',
				'key'    => 'gemini',
				'models' => array( 'gemini-2.5-flash-image', 'gemini-3.1-flash-image', 'gemini-3-pro-image-preview' ),
				'ref'    => true,
				'note'   => 'Les images Gemini demandent un compte Google AI Studio avec facturation activée (l’offre gratuite ne crée pas d’images) : quelques centimes par image.',
			),
			'openai'     => array(
				'label'  => 'OpenAI (GPT Image)',
				'key'    => 'openai',
				'models' => array( 'gpt-image-2', 'gpt-image-1.5', 'gpt-image-1-mini' ),
				'ref'    => false,
				'note'   => 'Payant à l’image, selon la taille et la qualité (compte OpenAI avec crédit).',
			),
			'openrouter' => array(
				'label'  => 'OpenRouter (modèles d’images)',
				'key'    => 'openrouter',
				'models' => array( 'google/gemini-2.5-flash-image', 'google/gemini-3.1-flash-image-preview' ),
				'ref'    => true,
				'note'   => 'Payant à l’image selon le modèle choisi (crédit OpenRouter).',
			),
			'cloudflare' => array(
				'label'  => 'Cloudflare Workers AI (gratuit)',
				'key'    => 'cloudflare',
				'models' => array( '@cf/black-forest-labs/flux-1-schnell' ),
				'ref'    => false,
				'free'   => true,
				'note'   => 'Gratuit avec un compte Cloudflare (sans carte bancaire) : environ une centaine d’images par jour (FLUX.1 schnell). Image carrée, recadrée au format choisi ; qualité correcte, moins fidèle que Gemini ou OpenAI.',
			),
		);
	}

	public static function init() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'media_field' ), 10, 2 );
	}

	/** Médiathèque : mention « Image générée par l'IA » sur la fiche de l'image. */
	public static function media_field( $fields, $post ) {
		$m = get_post_meta( $post->ID, '_myias_ai_image', true );
		if ( $m ) {
			$fields['myias_ai'] = array(
				'label' => 'MyIASocial',
				'input' => 'html',
				'html'  => '<span>Image générée par l’IA (' . esc_html( (string) $m ) . ')</span>',
			);
		}
		return $fields;
	}

	/* ------------------------------------------------------------------ État */

	/** Fournisseurs utilisables (clé enregistrée), dans l'ordre choisi. */
	public static function available() {
		$out    = array();
		$choice = (string) MYIAS_Settings::get( 'img_provider', 'auto' );
		$all    = self::providers();
		$order  = 'auto' === $choice || ! isset( $all[ $choice ] ) ? array_keys( $all ) : array_merge( array( $choice ), array_diff( array_keys( $all ), array( $choice ) ) );
		foreach ( $order as $id ) {
			if ( self::configured( $id ) ) {
				$out[] = $id;
			}
		}
		// Fournisseur sans crédit ou sans facturation (refus constaté) : passé en dernier pendant 12 h,
		// pour ne pas attendre son refus à chaque image.
		if ( 'auto' === $choice && count( $out ) > 1 ) {
			$late = array();
			foreach ( $out as $id ) {
				if ( get_transient( 'myias_img_nobilling_' . $id ) ) {
					$late[] = $id;
				}
			}
			$out = array_merge( array_values( array_diff( $out, $late ) ), $late );
		}
		if ( 'auto' !== $choice && isset( $all[ $choice ] ) ) {
			// Un fournisseur choisi explicitement : lui seul (pas de dépense surprise chez un autre).
			$out = in_array( $choice, $out, true ) ? array( $choice ) : array();
		}
		return $out;
	}

	/** Clé (et, pour Cloudflare, identifiant du compte) enregistrée. */
	public static function configured( $id ) {
		$all = self::providers();
		if ( ! isset( $all[ $id ] ) || '' === trim( (string) MYIAS_AI::key( $all[ $id ]['key'] ) ) ) {
			return false;
		}
		return 'cloudflare' !== $id || '' !== self::cf_account();
	}

	private static function cf_account() {
		return preg_replace( '/[^a-f0-9]/i', '', (string) MYIAS_Settings::get( 'cloudflare_account', '' ) );
	}

	public static function ready() {
		return (bool) self::available();
	}

	public static function used() {
		$u = get_option( 'myias_img_usage', array() );
		return is_array( $u ) && isset( $u['m'] ) && gmdate( 'Y-m' ) === $u['m'] ? (int) $u['n'] : 0;
	}

	public static function left() {
		return MYIAS_Plan::pro() ? PHP_INT_MAX : max( 0, self::FREE_MONTH - self::used() );
	}

	private static function count_one() {
		update_option( 'myias_img_usage', array( 'm' => gmdate( 'Y-m' ), 'n' => self::used() + 1 ), false );
	}

	/** Pour l'écran « Créer » (admin.js). */
	public static function client_config() {
		$p   = self::providers();
		$av  = self::available();
		$out = array(
			'ready'    => (bool) $av,
			'provider' => $av ? $p[ $av[0] ]['label'] : '',
			'ref'      => $av ? (bool) $p[ $av[0] ]['ref'] : false,
			'left'     => MYIAS_Plan::pro() ? -1 : self::left(),
			'formats'  => array(),
			'styles'   => array(),
			'settings' => MYIAS_Admin::url( 'settings' ) . '#images',
		);
		foreach ( self::FORMATS as $k => $f ) {
			$out['formats'][ $k ] = $f[0];
		}
		foreach ( self::STYLES as $k => $s ) {
			$out['styles'][ $k ] = $s[0];
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Description de l'image */

	/** Consigne complète envoyée au modèle d'images. */
	public static function build_prompt( $prompt, $style, $notext, $has_ref ) {
		$brand = array_filter( array(
			(string) MYIAS_Settings::get( 'brand_name', '' ),
			(string) MYIAS_Settings::get( 'brand_sector', '' ),
		) );
		$p = trim( wp_strip_all_tags( (string) $prompt ) );
		$s = isset( self::STYLES[ $style ] ) ? self::STYLES[ $style ][1] : '';
		$out = ( $has_ref ? 'Use the provided image as the reference: keep the product exactly as it is (shape, colors, label) and create a new scene around it. ' : '' )
			. 'Create an image for a social media post' . ( $brand ? ' of ' . implode( ', ', $brand ) : '' ) . '. Subject: ' . $p . ' ' . $s;
		if ( $notext ) {
			$out .= ' No text, no letters, no words, no logo, no watermark in the image.';
		}
		return trim( preg_replace( '/\s+/', ' ', $out ) );
	}

	/**
	 * Description de visuel rédigée par l'IA de texte d'après la publication (bouton « Proposer une description »).
	 *
	 * @return string|WP_Error
	 */
	public static function suggest_prompt( $text, $tip = '' ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( '' === $text && '' === trim( (string) $tip ) ) {
			return new WP_Error( 'myias', 'Écrivez d’abord la publication (ou faites-la rédiger par l’IA).' );
		}
		$j = MYIAS_Studio::ask_json(
			'Tu es directeur artistique pour les réseaux sociaux. ' . MYIAS_Studio::brand()
			. 'Décris en français, en 2 ou 3 phrases concrètes, l’image idéale pour accompagner la publication : sujet, décor, cadrage, lumière, couleurs, ambiance. '
			. 'Une image qui arrête le défilement, crédible et fidèle à la marque. Pas de texte dans l’image, pas de logo. Format : {"prompt":"…"}',
			'Publication : ' . mb_substr( $text, 0, 1500 ) . ( $tip ? "\nConseil de visuel déjà donné : " . wp_strip_all_tags( (string) $tip ) : '' ),
			false
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$p = trim( (string) ( $j['prompt'] ?? '' ) );
		return '' === $p ? new WP_Error( 'myias', 'L’IA n’a pas proposé de description : réessayez.' ) : $p;
	}

	/* ------------------------------------------------------------------ Création */

	/**
	 * Crée l'image et la range dans la médiathèque.
	 *
	 * @param array $a prompt, format, style, notext (bool), ref (id d'une image de la médiathèque), alt
	 * @return array|WP_Error array(id, url, thumb, provider, model, left)
	 */
	public static function create( array $a ) {
		$prompt = trim( wp_strip_all_tags( (string) ( $a['prompt'] ?? '' ) ) );
		if ( mb_strlen( $prompt ) < 5 ) {
			return new WP_Error( 'myias', 'Décrivez l’image souhaitée en quelques mots.' );
		}
		$av = self::available();
		if ( ! $av ) {
			return new WP_Error( 'myias_ai', 'Aucune IA ne peut créer d’images : dans Réglages → IA, rubrique « Images par l’IA », reliez un compte Cloudflare gratuit (environ une centaine d’images par jour) ou ajoutez une clé Google Gemini, OpenAI ou OpenRouter.' );
		}
		if ( self::left() <= 0 ) {
			return new WP_Error( 'myias_limit', sprintf( 'Les %d images par l’IA du mois sont utilisées avec la formule gratuite. MyIASocial Pro les rend illimitées.', self::FREE_MONTH ) );
		}
		$format = isset( self::FORMATS[ $a['format'] ?? '' ] ) ? (string) $a['format'] : '1:1';
		$style  = isset( self::STYLES[ $a['style'] ?? '' ] ) ? (string) $a['style'] : 'photo';
		$notext = ! isset( $a['notext'] ) || ! empty( $a['notext'] );
		$ref    = self::reference( (int) ( $a['ref'] ?? 0 ) );
		$all    = self::providers();
		$errors = array();
		foreach ( $av as $pid ) {
			$use_ref = $ref && $all[ $pid ]['ref'] ? $ref : null;
			$full    = self::build_prompt( $prompt, $style, $notext, (bool) $use_ref );
			foreach ( self::models( $pid ) as $model ) {
				$r = self::call( $pid, $model, $full, $format, $use_ref );
				if ( ! is_wp_error( $r ) ) {
					$id = self::save( $r['data'], $r['mime'], $prompt, (string) ( $a['alt'] ?? '' ), $all[ $pid ]['label'] . ' · ' . $model, $format );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					self::count_one();
					$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );
					return array(
						'id'       => $id,
						'url'      => (string) wp_get_attachment_url( $id ),
						'thumb'    => $thumb ? $thumb : (string) wp_get_attachment_url( $id ),
						'provider' => $all[ $pid ]['label'],
						'model'    => $model,
						'used_ref' => (bool) $use_ref,
						'left'     => MYIAS_Plan::pro() ? -1 : self::left(),
					);
				}
				// Offre gratuite de Gemini : aucune image (quota « limit: 0 ») → message clair.
				if ( 'gemini' === $pid && preg_match( '/limit:\s*0\b|free.?tier/i', $r->get_error_message() ) ) {
					$r = new WP_Error( 'myias_plan', 'Google Gemini : la création d’images demande un compte Google AI Studio avec facturation activée (l’offre gratuite ne crée pas d’images, quelques centimes par image ensuite). Activez la facturation sur aistudio.google.com, ou reliez Cloudflare Workers AI (gratuit) dans Réglages → IA → Images par l’IA.' );
				}
				// Plus de crédit ou facturation absente : ce fournisseur passe en dernier pendant 12 h.
				if ( 'myias_plan' === $r->get_error_code() ) {
					set_transient( 'myias_img_nobilling_' . $pid, 1, 12 * HOUR_IN_SECONDS );
				}
				$errors[ $pid ] = $r;
				// Modèle retiré ou inconnu : on essaie le suivant ; autre erreur : fournisseur suivant.
				if ( 'myias_model' !== $r->get_error_code() ) {
					break;
				}
			}
		}
		if ( ! $errors ) {
			return new WP_Error( 'myias', 'L’image n’a pas pu être créée.' );
		}
		if ( 1 === count( $errors ) ) {
			return reset( $errors );
		}
		// Plusieurs IA essayées : la raison de chacune (la gratuite d'abord, c'est souvent celle qu'on veut faire marcher).
		uksort( $errors, function ( $a, $b ) {
			return ( 'cloudflare' === $b ) - ( 'cloudflare' === $a );
		} );
		$parts = array();
		foreach ( $errors as $e ) {
			$parts[] = $e->get_error_message();
		}
		return new WP_Error( reset( $errors )->get_error_code(), 'Aucune IA n’a pu créer l’image. ' . implode( ' — ', $parts ) );
	}

	/** Modèle choisi dans les réglages, puis les modèles de secours. */
	public static function models( $pid ) {
		$all  = self::providers();
		$list = $all[ $pid ]['models'];
		$own  = preg_replace( '/[^a-zA-Z0-9\.\-_\/:]/', '', (string) MYIAS_Settings::get( 'img_model_' . $pid, '' ) );
		if ( '' !== $own ) {
			$list = array_merge( array( $own ), array_diff( $list, array( $own ) ) );
		}
		return array_values( array_unique( $list ) );
	}

	/** Image de départ (JPEG redimensionné, en base64) ou null. */
	private static function reference( $id ) {
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$file = get_attached_file( $id );
		if ( ! $file || ! file_exists( $file ) ) {
			return null;
		}
		$ed = wp_get_image_editor( $file );
		if ( ! is_wp_error( $ed ) ) {
			$ed->resize( 1024, 1024, false );
			$ed->set_quality( 85 );
			$s = $ed->save( trailingslashit( get_temp_dir() ) . 'myias-ref-' . wp_generate_password( 10, false, false ) . '.jpg', 'image/jpeg' );
			if ( ! is_wp_error( $s ) && ! empty( $s['path'] ) && file_exists( $s['path'] ) ) {
				$data = (string) file_get_contents( $s['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				wp_delete_file( $s['path'] );
				return array( 'mime' => 'image/jpeg', 'data' => base64_encode( $data ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			}
		}
		$mime = (string) get_post_mime_type( $id );
		if ( filesize( $file ) > 4 * MB_IN_BYTES || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return null;
		}
		return array( 'mime' => $mime, 'data' => base64_encode( (string) file_get_contents( $file ) ) ); // phpcs:ignore
	}

	/**
	 * Appel au fournisseur.
	 *
	 * @return array|WP_Error array(data => octets, mime)
	 */
	private static function call( $pid, $model, $prompt, $format, $ref ) {
		$f   = self::FORMATS[ $format ];
		$key = trim( (string) MYIAS_AI::key( self::providers()[ $pid ]['key'] ) );
		if ( 'gemini' === $pid ) {
			$parts = array( array( 'text' => $prompt ) );
			if ( $ref ) {
				$parts[] = array( 'inline_data' => array( 'mime_type' => $ref['mime'], 'data' => $ref['data'] ) );
			}
			$res = wp_remote_post(
				'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent',
				array(
					'timeout' => 90,
					'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => $key ),
					'body'    => wp_json_encode( array(
						'contents'         => array( array( 'role' => 'user', 'parts' => $parts ) ),
						'generationConfig' => array(
							'responseModalities' => array( 'IMAGE' ),
							'imageConfig'        => array( 'aspectRatio' => $f[1] ),
						),
					) ),
				)
			);
			$json = self::decode( $res, 'Gemini' );
			if ( is_wp_error( $json ) ) {
				return $json;
			}
			foreach ( (array) ( $json['candidates'][0]['content']['parts'] ?? array() ) as $p ) {
				$d = $p['inlineData'] ?? ( $p['inline_data'] ?? null );
				if ( ! empty( $d['data'] ) ) {
					return array( 'data' => base64_decode( $d['data'] ), 'mime' => (string) ( $d['mimeType'] ?? ( $d['mime_type'] ?? 'image/png' ) ) ); // phpcs:ignore
				}
			}
			$why = (string) ( $json['candidates'][0]['finishReason'] ?? ( $json['promptFeedback']['blockReason'] ?? '' ) );
			return new WP_Error( 'myias_blocked', 'Gemini n’a pas créé d’image' . ( $why ? ' (' . $why . ')' : '' ) . ' : reformulez la description (personnes réelles, marques et contenus sensibles sont refusés).' );
		}
		if ( 'openai' === $pid ) {
			$res  = wp_remote_post(
				'https://api.openai.com/v1/images/generations',
				array(
					'timeout' => 120,
					'headers' => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key ),
					'body'    => wp_json_encode( array( 'model' => $model, 'prompt' => $prompt, 'size' => $f[2], 'n' => 1, 'quality' => 'medium' ) ),
				)
			);
			$json = self::decode( $res, 'OpenAI' );
			if ( is_wp_error( $json ) ) {
				return $json;
			}
			if ( ! empty( $json['data'][0]['b64_json'] ) ) {
				return array( 'data' => base64_decode( $json['data'][0]['b64_json'] ), 'mime' => 'image/png' ); // phpcs:ignore
			}
			if ( ! empty( $json['data'][0]['url'] ) ) {
				$img = wp_remote_get( esc_url_raw( $json['data'][0]['url'] ), array( 'timeout' => 60 ) );
				if ( ! is_wp_error( $img ) && 200 === wp_remote_retrieve_response_code( $img ) ) {
					return array( 'data' => wp_remote_retrieve_body( $img ), 'mime' => (string) wp_remote_retrieve_header( $img, 'content-type' ) );
				}
			}
			return new WP_Error( 'myias_api', 'OpenAI n’a pas renvoyé d’image.' );
		}
		if ( 'cloudflare' === $pid ) {
			$res  = wp_remote_post(
				'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode( self::cf_account() ) . '/ai/run/' . str_replace( array( '%2F', '%40' ), array( '/', '@' ), rawurlencode( $model ) ),
				array(
					'timeout' => 90,
					'headers' => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key ),
					'body'    => wp_json_encode( array( 'prompt' => mb_substr( $prompt, 0, 2000 ), 'steps' => 6 ) ), // Seuls « prompt » et « steps » sont acceptés par Cloudflare.
				)
			);
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'myias_api', 'Cloudflare : ' . $res->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$json = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( $code < 400 && ! empty( $json['result']['image'] ) ) {
				return array( 'data' => base64_decode( $json['result']['image'] ), 'mime' => 'image/jpeg' ); // phpcs:ignore
			}
			$err = (string) ( $json['errors'][0]['message'] ?? ( $json['error'] ?? '' ) );
			if ( preg_match( '/neuron|daily|free allocation|limit/i', $err ) || 429 === $code ) {
				return new WP_Error( 'myias_quota', 'Cloudflare : le quota gratuit du jour est atteint (il repart à 1 h du matin, heure de Paris). ' . $err );
			}
			if ( in_array( $code, array( 401, 403 ), true ) || preg_match( '/auth|token|permission/i', $err ) ) {
				return new WP_Error( 'myias_auth', 'Cloudflare : jeton refusé. Créez un jeton « Workers AI » (Cloudflare → Workers AI → Utiliser l’API REST) et vérifiez l’identifiant du compte. ' . $err );
			}
			return new WP_Error( 404 === $code ? 'myias_model' : 'myias_api', 'Cloudflare : ' . ( $err ? $err : 'erreur HTTP ' . $code ) );
		}
		// OpenRouter : complétion de discussion avec sortie image.
		$content = $ref ? array(
			array( 'type' => 'text', 'text' => $prompt ),
			array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:' . $ref['mime'] . ';base64,' . $ref['data'] ) ),
		) : $prompt;
		$res  = wp_remote_post(
			'https://openrouter.ai/api/v1/chat/completions',
			array(
				'timeout' => 120,
				'headers' => array( 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key, 'HTTP-Referer' => home_url( '/' ), 'X-Title' => 'MyIASocial' ),
				'body'    => wp_json_encode( array(
					'model'        => $model,
					'messages'     => array( array( 'role' => 'user', 'content' => $content ) ),
					'modalities'   => array( 'image', 'text' ),
					'image_config' => array( 'aspect_ratio' => $f[1] ),
				) ),
			)
		);
		$json = self::decode( $res, 'OpenRouter' );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$url = (string) ( $json['choices'][0]['message']['images'][0]['image_url']['url'] ?? '' );
		if ( preg_match( '#^data:(image/[a-z]+);base64,(.+)$#s', $url, $m ) ) {
			return array( 'data' => base64_decode( $m[2] ), 'mime' => $m[1] ); // phpcs:ignore
		}
		return new WP_Error( 'myias_model', 'OpenRouter : ce modèle n’a pas renvoyé d’image (choisissez un modèle d’images).' );
	}

	/** Réponse JSON, ou erreur classée comme pour les textes (clé, crédit, quota, modèle). */
	private static function decode( $res, $label ) {
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'myias_api', $label . ' : ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 || ! is_array( $json ) ) {
			return MYIAS_AI::http_error( $label, $code, is_array( $json ) ? $json : array() );
		}
		return $json;
	}

	/**
	 * Range l'image dans la médiathèque (JPEG si possible, plus léger pour les réseaux).
	 *
	 * @return int|WP_Error
	 */
	private static function save( $bytes, $mime, $prompt, $alt, $origin, $format = '1:1' ) {
		if ( strlen( (string) $bytes ) < 100 ) {
			return new WP_Error( 'myias', 'L’image reçue est vide.' );
		}
		$ext  = 'image/jpeg' === $mime ? 'jpg' : ( 'image/webp' === $mime ? 'webp' : 'png' );
		$name = 'ia-' . sanitize_title( wp_trim_words( $prompt, 6, '' ) ) . '-' . gmdate( 'Ymd-His' ) . '.' . $ext;
		$up   = wp_upload_bits( $name, null, $bytes );
		if ( ! empty( $up['error'] ) ) {
			return new WP_Error( 'myias', 'Enregistrement de l’image impossible : ' . $up['error'] );
		}
		$file = $up['file'];
		// PNG → JPEG (les réseaux recompressent de toute façon ; fichier 5 à 10 fois plus léger).
		if ( 'png' === $ext ) {
			$ed = wp_get_image_editor( $file );
			if ( ! is_wp_error( $ed ) ) {
				$ed->set_quality( 90 );
				$jpg = preg_replace( '/\.png$/', '.jpg', $file );
				$s   = $ed->save( $jpg, 'image/jpeg' );
				if ( ! is_wp_error( $s ) && ! empty( $s['path'] ) ) {
					wp_delete_file( $file );
					$file = $s['path'];
					$mime = 'image/jpeg';
				}
			}
		}
		self::crop_to( $file, $format );
		$title = 'Image IA — ' . wp_trim_words( $prompt, 10, '…' );
		$id    = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => $title,
				'post_content'   => '',
				'post_excerpt'   => 'Image générée par l’IA (' . $origin . ').',
				'post_status'    => 'inherit',
			),
			$file
		);
		if ( is_wp_error( $id ) || ! $id ) {
			wp_delete_file( $file );
			return new WP_Error( 'myias', 'Enregistrement de l’image dans la médiathèque impossible.' );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( '' !== trim( $alt ) ? $alt : wp_trim_words( $prompt, 20, '' ) ) );
		update_post_meta( $id, '_myias_ai_image', sanitize_text_field( $origin ) );
		update_post_meta( $id, '_myias_ai_prompt', sanitize_textarea_field( $prompt ) );
		return (int) $id;
	}

	/** Recadre au centre si l'image reçue n'a pas les proportions demandées (modèles qui ne font que du carré). */
	private static function crop_to( $file, $format ) {
		if ( ! preg_match( '/^(\d+):(\d+)$/', (string) $format, $m ) ) {
			return;
		}
		$ed = wp_get_image_editor( $file );
		if ( is_wp_error( $ed ) ) {
			return;
		}
		$s = $ed->get_size();
		if ( empty( $s['width'] ) || empty( $s['height'] ) ) {
			return;
		}
		$want = (int) $m[1] / (int) $m[2];
		$have = $s['width'] / $s['height'];
		if ( abs( $have - $want ) / $want < 0.04 ) {
			return;
		}
		if ( $have > $want ) {
			$w = (int) round( $s['height'] * $want );
			$h = (int) $s['height'];
		} else {
			$w = (int) $s['width'];
			$h = (int) round( $s['width'] / $want );
		}
		$ed->crop( (int) floor( ( $s['width'] - $w ) / 2 ), (int) floor( ( $s['height'] - $h ) / 2 ), $w, $h );
		$ed->set_quality( 90 );
		$ed->save( $file );
	}

	/** Une des images est-elle générée par l'IA ? (signalement automatique de la publication). */
	public static function any_ai( array $images ) {
		foreach ( $images as $img ) {
			if ( is_numeric( $img ) && get_post_meta( (int) $img, '_myias_ai_image', true ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ Réglages */

	/** Carte « Images par l'IA » de Réglages → IA (dans le formulaire des réglages). */
	public static function settings_card() {
		$choice = (string) MYIAS_Settings::get( 'img_provider', 'auto' );
		$av     = self::available();
		$all    = self::providers();
		echo '<section class="myias-card" id="images"><h3>Images par l’IA</h3>';
		echo '<p class="myias-muted">Dans « Créer une publication », l’IA peut créer l’image de la publication (ou mettre en scène la photo d’un produit). Gratuit avec un compte Cloudflare (ci-dessous) ; ou payant, de meilleure qualité, avec la clé déjà saisie ci-dessus pour Google Gemini, OpenAI ou OpenRouter. '
			. ( MYIAS_Plan::pro() ? 'Formule Pro : images illimitées.' : sprintf( 'Formule gratuite : %d images par mois (%d utilisées ce mois-ci) ; illimité avec Pro.', self::FREE_MONTH, self::used() ) ) . '</p>';
		echo '<p>' . ( $av ? '<b class="myias-up">Prêt</b> : ' . esc_html( $all[ $av[0] ]['label'] ) . ( count( $av ) > 1 ? ' (puis ' . esc_html( implode( ', ', array_map( function ( $id ) use ( $all ) { return $all[ $id ]['label']; }, array_slice( $av, 1 ) ) ) ) . ' en secours)' : '' ) : '<b class="myias-down">Aucune IA d’images</b> : reliez un compte Cloudflare gratuit ci-dessous, ou ajoutez une clé Google Gemini, OpenAI ou OpenRouter.' ) . '</p>';
		$cfk = (string) MYIAS_AI::key( 'cloudflare' );
		echo '<div class="myias-img-free"><b>Images gratuites : Cloudflare Workers AI</b><p class="myias-muted">Un compte Cloudflare gratuit (sans carte bancaire) donne environ une centaine d’images par jour. 1. Créez un compte sur <a href="https://dash.cloudflare.com/sign-up" target="_blank" rel="noopener">dash.cloudflare.com</a>. 2. Menu « AI » → « Workers AI » → « Utiliser l’API REST » : copiez l’identifiant du compte et créez un jeton d’API Workers AI. 3. Collez-les ici et enregistrez.</p>'
			. '<div class="myias-row2"><label>Identifiant du compte Cloudflare<input type="text" name="cloudflare_account" value="' . esc_attr( self::cf_account() ) . '" placeholder="32 caractères (lettres a-f et chiffres)" autocomplete="off" spellcheck="false"></label>'
			. '<label>Jeton d’API Workers AI<input type="password" name="cloudflare_key" value="" placeholder="' . esc_attr( $cfk ? 'Jeton enregistré ••••' . substr( $cfk, -4 ) : 'Jeton d’API' ) . '" autocomplete="off"></label></div>'
			. ( $cfk ? '<label class="myias-check"><input type="checkbox" name="cloudflare_forget" value="1"><span>Retirer le jeton Cloudflare</span></label>' : '' ) . '</div>';
		echo '<label>IA utilisée pour les images<select name="img_provider"><option value="auto"' . selected( $choice, 'auto', false ) . '>Automatique (la première dont la clé est enregistrée, les autres en secours)</option>';
		foreach ( $all as $id => $p ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $choice, $id, false ) . '>' . esc_html( $p['label'] ) . ' uniquement</option>';
		}
		echo '</select></label><div class="myias-img-models">';
		foreach ( $all as $id => $p ) {
			$has = self::configured( $id );
			echo '<label>' . esc_html( $p['label'] ) . ' — modèle <small>' . ( $has ? ( 'cloudflare' === $id ? 'compte relié' : 'clé enregistrée' ) : ( 'cloudflare' === $id ? 'à relier ci-dessus' : 'pas de clé' ) ) . '</small><input type="text" name="img_model_' . esc_attr( $id ) . '" value="' . esc_attr( (string) MYIAS_Settings::get( 'img_model_' . $id, '' ) ) . '" placeholder="' . esc_attr( $p['models'][0] ) . '" list="myias-img-models-' . esc_attr( $id ) . '"><datalist id="myias-img-models-' . esc_attr( $id ) . '">';
			foreach ( $p['models'] as $m ) {
				echo '<option value="' . esc_attr( $m ) . '">';
			}
			echo '</datalist><small class="myias-muted">' . esc_html( $p['note'] ) . '</small></label>';
		}
		echo '</div>';
		echo '<p class="myias-muted">Laissez le modèle vide pour celui par défaut ; s’il est retiré par le fournisseur, le suivant de la liste prend le relais. Les images créées sont rangées dans la médiathèque et marquées « générées par l’IA » : la publication est signalée au public, comme l’exige le règlement européen sur l’IA.</p></section>';
	}

	/** Valeurs envoyées par la carte des réglages. */
	public static function settings_values( array $post ) {
		$v      = array();
		$choice = isset( $post['img_provider'] ) ? sanitize_key( wp_unslash( $post['img_provider'] ) ) : 'auto';
		$v['img_provider'] = 'auto' === $choice || isset( self::providers()[ $choice ] ) ? $choice : 'auto';
		if ( isset( $post['cloudflare_account'] ) ) {
			$v['cloudflare_account'] = preg_replace( '/[^a-f0-9]/i', '', sanitize_text_field( wp_unslash( $post['cloudflare_account'] ) ) );
		}
		$cf = isset( $post['cloudflare_key'] ) ? trim( sanitize_text_field( wp_unslash( $post['cloudflare_key'] ) ) ) : '';
		if ( '' !== $cf ) {
			$v['cloudflare_key'] = $cf;
		} elseif ( ! empty( $post['cloudflare_forget'] ) ) {
			$v['cloudflare_key'] = '';
		}
		foreach ( array_keys( self::providers() ) as $id ) {
			if ( isset( $post[ 'img_model_' . $id ] ) ) {
				$v[ 'img_model_' . $id ] = preg_replace( '/[^a-zA-Z0-9\.\-_\/:]/', '', sanitize_text_field( wp_unslash( $post[ 'img_model_' . $id ] ) ) );
			}
		}
		return $v;
	}
}
