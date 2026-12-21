<?php
/**
 * Studio IA : rédaction des publications à partir du site (articles, pages, produits WooCommerce),
 * adaptées à chaque réseau, réécriture rapide, idées de publications et profil de marque.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Studio {

	const GOALS = array(
		'visibility' => 'Visibilité (faire connaître)',
		'engagement' => 'Engagement (réactions, partages)',
		'traffic'    => 'Visites sur le site',
		'sales'      => 'Ventes',
		'leads'      => 'Prises de contact / devis',
		'community'  => 'Fidéliser la communauté',
	);

	const TONES = array( 'chaleureux' => 'Chaleureux', 'professionnel' => 'Professionnel', 'expert' => 'Expert et pédagogue', 'enthousiaste' => 'Enthousiaste', 'humoristique' => 'Avec humour', 'premium' => 'Haut de gamme', 'direct' => 'Direct et concis' );

	/**
	 * Appel à l'IA qui doit répondre en JSON.
	 *
	 * @return array|WP_Error
	 */
	public static function ask_json( $system, $user, $count = true ) {
		if ( ! MYIAS_AI::chain( true ) ) {
			return new WP_Error( 'myias_ai', 'Aucune IA connectée : ajoutez une clé (Google Gemini et Groq sont gratuits) dans Réglages → IA.' );
		}
		if ( $count && MYIAS_Plan::ai_left() <= 0 ) {
			return new WP_Error( 'myias_limit', sprintf( 'Les %d générations d’IA gratuites du mois sont utilisées. MyIASocial Pro les rend illimitées.', MYIAS_Plan::FREE_AI_MONTH ) );
		}
		MYIAS_AI::$max_tokens_override = 6000;
		$r                             = MYIAS_AI::chat( $system . "\n\nRéponds UNIQUEMENT avec un objet JSON valide, sans texte autour ni bloc de code.", array( array( 'role' => 'user', 'content' => $user ) ) );
		MYIAS_AI::$max_tokens_override = 0;
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( $count ) {
			MYIAS_Plan::ai_count();
		}
		$j = self::parse_json( (string) $r['text'] );
		return null === $j ? new WP_Error( 'myias_ai', 'La réponse de l’IA n’a pas pu être lue : réessayez.' ) : $j;
	}

	/** JSON dans une réponse (avec ou sans bloc de code). */
	public static function parse_json( $text ) {
		$text = trim( $text );
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/', '', $text );
		$j    = json_decode( $text, true );
		if ( is_array( $j ) ) {
			return $j;
		}
		$a = strpos( $text, '{' );
		$b = strrpos( $text, '}' );
		if ( false !== $a && false !== $b && $b > $a ) {
			$j = json_decode( substr( $text, $a, $b - $a + 1 ), true );
		}
		return is_array( $j ) ? $j : null;
	}

	/** Profil de la marque, pour l'IA. */
	public static function brand() {
		$s = MYIAS_Settings::all() + MYIAS_Settings::defaults();
		$o = 'Marque : ' . ( $s['brand_name'] ? $s['brand_name'] : get_bloginfo( 'name' ) ) . ' (' . home_url() . ")\n";
		if ( $s['brand_sector'] ) {
			$o .= 'Secteur : ' . $s['brand_sector'] . "\n";
		}
		$o .= 'Présentation : ' . ( $s['brand_about'] ? $s['brand_about'] : get_bloginfo( 'description' ) ) . "\n";
		if ( $s['brand_audience'] ) {
			$o .= 'Clientèle visée : ' . $s['brand_audience'] . "\n";
		}
		$o .= 'Ton : ' . ( self::TONES[ $s['brand_tone'] ] ?? $s['brand_tone'] ) . ' ; émojis : ' . $s['brand_emojis'] . "\n";
		if ( $s['brand_hashtags'] ) {
			$o .= 'Mots-clés (#) de la marque à réutiliser : ' . $s['brand_hashtags'] . "\n";
		}
		if ( $s['brand_cta'] ) {
			$o .= 'Appel à l’action préféré : ' . $s['brand_cta'] . "\n";
		}
		if ( $s['brand_avoid'] ) {
			$o .= 'À éviter absolument : ' . $s['brand_avoid'] . "\n";
		}
		return $o;
	}

	public static function language() {
		$l = (string) MYIAS_Settings::get( 'brand_language', '' );
		if ( $l ) {
			return $l;
		}
		$map = array( 'fr' => 'français', 'en' => 'anglais', 'es' => 'espagnol', 'de' => 'allemand', 'it' => 'italien', 'pt' => 'portugais', 'nl' => 'néerlandais' );
		$c   = substr( get_locale(), 0, 2 );
		return isset( $map[ $c ] ) ? $map[ $c ] : 'la langue du site';
	}

	/** Contenu source : article, page ou produit. */
	public static function source( $type, $id, $url = '' ) {
		if ( 'url' === $type && $url ) {
			$r = wp_remote_get( $url, array( 'timeout' => 15 ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$html = (string) wp_remote_retrieve_body( $r );
			preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m );
			$text = wp_strip_all_tags( preg_replace( '#<(script|style|nav|footer|header)[^>]*>.*?</\1>#is', ' ', $html ) );
			return array( 'title' => isset( $m[1] ) ? html_entity_decode( trim( $m[1] ) ) : $url, 'text' => mb_substr( preg_replace( '/\s+/', ' ', $text ), 0, 4000 ), 'link' => $url, 'image' => 0, 'facts' => '' );
		}
		$post = $id ? get_post( (int) $id ) : null;
		if ( ! $post ) {
			return array( 'title' => '', 'text' => '', 'link' => '', 'image' => 0, 'facts' => '' );
		}
		$text  = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$facts = '';
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( $post->ID );
			if ( $p ) {
				$facts .= 'Prix : ' . wp_strip_all_tags( wc_price( $p->get_price() ) );
				if ( $p->is_on_sale() && $p->get_regular_price() ) {
					$facts .= ' (au lieu de ' . wp_strip_all_tags( wc_price( $p->get_regular_price() ) ) . ', promotion' . ( $p->get_date_on_sale_to() ? ' jusqu’au ' . $p->get_date_on_sale_to()->date_i18n( 'j F' ) : '' ) . ')';
				}
				$facts .= "\nStock : " . ( $p->is_in_stock() ? 'disponible' : 'épuisé' );
				$cats   = wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) );
				if ( $cats && ! is_wp_error( $cats ) ) {
					$facts .= "\nCatégories : " . implode( ', ', $cats );
				}
				if ( $p->get_short_description() ) {
					$text = wp_strip_all_tags( $p->get_short_description() ) . "\n" . $text;
				}
				if ( $p->get_review_count() ) {
					$facts .= "\nAvis clients : " . $p->get_average_rating() . '/5 (' . $p->get_review_count() . ' avis)';
				}
			}
		} elseif ( $post->post_excerpt ) {
			$text = $post->post_excerpt . "\n" . $text;
		}
		return array( 'title' => get_the_title( $post ), 'text' => mb_substr( preg_replace( '/\s+/', ' ', $text ), 0, 4000 ), 'link' => get_permalink( $post ), 'image' => (int) get_post_thumbnail_id( $post ), 'facts' => $facts );
	}

	/**
	 * Publications adaptées à chaque réseau.
	 *
	 * @param array $a source_type (post|page|product|url|idea), source_id, url, idea, networks[], goal, tone, extra, variants (1-3)
	 * @return array|WP_Error array(variants => network => array(text, title, alt, first_comment, hashtags), angle, image_tip, source)
	 */
	public static function generate( array $a ) {
		$nets = array();
		foreach ( (array) ( $a['networks'] ?? array() ) as $id ) {
			$n = MYIAS_Networks::get( $id );
			if ( $n ) {
				$nets[ $id ] = $n;
			}
		}
		if ( ! $nets ) {
			return new WP_Error( 'myias_networks', 'Choisissez au moins un réseau.' );
		}
		$type = (string) ( $a['source_type'] ?? 'idea' );
		$src  = self::source( $type, (int) ( $a['source_id'] ?? 0 ), (string) ( $a['url'] ?? '' ) );
		if ( is_wp_error( $src ) ) {
			return $src;
		}
		$goal  = (string) ( $a['goal'] ?? 'engagement' );
		$rules = '';
		foreach ( $nets as $id => $n ) {
			$rules .= '- ' . $id . ' (' . $n->label . ') : ' . $n->limit . ' caractères au plus ; ' . $n->style . ( $n->clickable_links ? '' : ' Lien non cliquable : renvoyer vers « le lien en bio ».' ) . ( $n->hashtags ? ' ' . $n->hashtags . ' mots-clés (#) environ.' : ' Pas de mots-clés (#).' ) . "\n";
		}
		$system = 'Tu es le responsable de la communication sur les réseaux sociaux de cette entreprise, expert en marketing digital et en ventes. '
			. "Tu écris des publications qui donnent envie, naturelles et humaines, jamais génériques ni « IA ». Rédige en " . self::language() . ".\n"
			. self::brand()
			. "Règles par réseau :\n" . $rules
			. "Règles générales : une accroche forte au début ; un seul message clair ; des faits exacts tirés du contenu fourni (n'invente ni prix, ni promotion, ni chiffre, ni témoignage) ; "
			. "pas d'adresse de lien dans le texte (le lien suivi est ajouté automatiquement), sauf indication contraire ; appel à l'action adapté à l'objectif.\n"
			. 'Format : {"angle":"angle choisi en une phrase","image_tip":"conseil de visuel","image_prompt":"description précise de l’image idéale à créer par une IA : sujet, décor, cadrage, lumière, couleurs, ambiance ; sans texte ni logo dans l’image","variants":{"<réseau>":{"text":"…","title":"titre court (Pinterest, YouTube, LinkedIn article)","alt":"texte alternatif de l’image","first_comment":"premier commentaire facultatif","hashtags":["#…"]}}}';
		$user   = 'Objectif : ' . ( self::GOALS[ $goal ] ?? $goal ) . "\n";
		if ( ! empty( $a['tone'] ) ) {
			$user .= 'Ton pour cette publication : ' . ( self::TONES[ $a['tone'] ] ?? $a['tone'] ) . "\n";
		}
		if ( 'idea' === $type || ! $src['title'] ) {
			$user .= 'Sujet : ' . wp_strip_all_tags( (string) ( $a['idea'] ?? '' ) ) . "\n";
		} else {
			$user .= ( 'product' === $type ? 'Produit' : 'Contenu' ) . ' : ' . $src['title'] . "\n" . ( $src['facts'] ? $src['facts'] . "\n" : '' ) . 'Texte : ' . $src['text'] . "\n";
		}
		if ( ! empty( $a['extra'] ) ) {
			$user .= 'Consignes supplémentaires : ' . wp_strip_all_tags( (string) $a['extra'] ) . "\n";
		}
		$events = MYIAS_Advisor::events( 21 );
		if ( $events ) {
			$user .= 'Temps forts à venir (à utiliser seulement si c’est pertinent) : ' . implode( ' ; ', wp_list_pluck( $events, 'label' ) ) . "\n";
		}
		$user .= 'Réseaux à rédiger : ' . implode( ', ', array_keys( $nets ) ) . '.';
		$j     = self::ask_json( $system, $user );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array( 'variants' => array(), 'angle' => (string) ( $j['angle'] ?? '' ), 'image_tip' => (string) ( $j['image_tip'] ?? '' ), 'image_prompt' => (string) ( $j['image_prompt'] ?? '' ), 'source' => $src );
		foreach ( $nets as $id => $n ) {
			$v = isset( $j['variants'][ $id ] ) && is_array( $j['variants'][ $id ] ) ? $j['variants'][ $id ] : array();
			if ( empty( $v['text'] ) ) {
				continue;
			}
			$text = trim( (string) $v['text'] );
			$tags = array_filter( array_map( 'trim', (array) ( $v['hashtags'] ?? array() ) ) );
			// Mots-clés ajoutés à la fin s'ils ne sont pas déjà dans le texte.
			$missing = array();
			foreach ( $tags as $tg ) {
				$tg = '#' . ltrim( preg_replace( '/\s+/', '', $tg ), '#' );
				if ( false === mb_stripos( $text, $tg ) ) {
					$missing[] = $tg;
				}
			}
			if ( $missing && $n->hashtags ) {
				$text .= "\n\n" . implode( ' ', array_slice( $missing, 0, $n->hashtags ) );
			}
			$out['variants'][ $id ] = array(
				'text'          => $n->fit( $text ),
				'title'         => mb_substr( (string) ( $v['title'] ?? '' ), 0, 100 ),
				'alt'           => (string) ( $v['alt'] ?? '' ),
				'first_comment' => (string) ( $v['first_comment'] ?? '' ),
			);
		}
		if ( ! $out['variants'] ) {
			return new WP_Error( 'myias_ai', 'L’IA n’a rien proposé : réessayez ou précisez le sujet.' );
		}
		return $out;
	}

	/** Réécriture rapide d'un texte. */
	public static function rewrite( $text, $how, $network = '' ) {
		$hows = array(
			'shorter' => 'Raccourcis nettement ce texte en gardant l’essentiel.',
			'longer'  => 'Développe ce texte avec plus de détails concrets et d’arguments (sans inventer de faits).',
			'sales'   => 'Rends ce texte plus vendeur : bénéfice client, urgence légère, appel à l’action clair.',
			'fun'     => 'Rends ce texte plus léger et amusant, sans perdre le message.',
			'pro'     => 'Rends ce texte plus professionnel et crédible.',
			'emojis'  => 'Ajoute quelques émojis pertinents, sans en abuser.',
			'hook'    => 'Réécris uniquement la première phrase pour une accroche bien plus forte ; garde le reste.',
			'hashtag' => 'Propose de meilleurs mots-clés (#) pertinents et recherchés ; garde le texte.',
			'en'      => 'Traduis en anglais.',
			'es'      => 'Traduis en espagnol.',
			'fix'     => 'Corrige l’orthographe et la grammaire, sans rien changer d’autre.',
		);
		$n      = MYIAS_Networks::get( $network );
		$system = 'Tu es rédacteur pour les réseaux sociaux. ' . self::brand() . ( $n ? 'Réseau : ' . $n->label . ' (' . $n->limit . ' caractères au plus). ' . $n->style : '' ) . "\n" . 'Format : {"text":"…"}';
		$j      = self::ask_json( $system, ( $hows[ $how ] ?? wp_strip_all_tags( (string) $how ) ) . "\n\nTexte :\n" . $text );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$t = trim( (string) ( $j['text'] ?? '' ) );
		return $t ? ( $n ? $n->fit( $t ) : $t ) : new WP_Error( 'myias_ai', 'Réponse vide.' );
	}

	/** Idées de publications pour les semaines à venir (contenu du site + temps forts). */
	public static function ideas( $count = 10 ) {
		$items = array();
		foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'numberposts' => 15, 'post_status' => 'publish' ) ) as $p ) {
			$items[] = 'Article/page #' . $p->ID . ' : ' . get_the_title( $p );
		}
		if ( function_exists( 'wc_get_products' ) ) {
			foreach ( wc_get_products( array( 'limit' => 20, 'status' => 'publish', 'orderby' => 'popularity' ) ) as $pr ) {
				$items[] = 'Produit #' . $pr->get_id() . ' : ' . $pr->get_name() . ' (' . wp_strip_all_tags( wc_price( $pr->get_price() ) ) . ( $pr->is_on_sale() ? ', en promotion' : '' ) . ')';
			}
		}
		$events = MYIAS_Advisor::events( 60 );
		$system = 'Tu es stratège en communication et en marketing sur les réseaux sociaux. ' . self::brand() . 'Rédige en ' . self::language() . ".\n"
			. 'Format : {"ideas":[{"title":"idée courte","why":"pourquoi c’est pertinent maintenant","format":"photo|carrousel|vidéo courte|texte|story|sondage","networks":["facebook","instagram"],"goal":"visibility|engagement|traffic|sales|leads|community","source_id":0,"when":"AAAA-MM-JJ"}]}';
		$user   = 'Propose ' . (int) $count . " idées de publications variées (coulisses, conseils, produits, preuves sociales, questions à la communauté, temps forts) pour les 4 prochaines semaines, en commençant aujourd'hui (" . wp_date( 'Y-m-d' ) . ").\n"
			. "Contenus du site :\n" . implode( "\n", $items ) . "\n"
			. ( $events ? "Temps forts :\n" . implode( "\n", array_map( function ( $e ) {
				return $e['date'] . ' : ' . $e['label'];
			}, $events ) ) . "\n" : '' )
			. 'Réseaux connectés : ' . implode( ', ', array_unique( wp_list_pluck( MYIAS_Accounts::all(), 'network' ) ) ) . '. source_id = numéro du contenu du site utilisé (0 sinon).';
		$j = self::ask_json( $system, $user );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		return array_values( array_filter( (array) ( $j['ideas'] ?? array() ), 'is_array' ) );
	}

	/** Profil de marque proposé d'après le site (accueil, pages, produits). */
	public static function analyze_site() {
		$home  = self::source( 'url', 0, home_url( '/' ) );
		$pages = array();
		foreach ( get_posts( array( 'post_type' => array( 'page', 'post', 'product' ), 'numberposts' => 12, 'post_status' => 'publish' ) ) as $p ) {
			$pages[] = get_the_title( $p ) . ' : ' . wp_trim_words( wp_strip_all_tags( $p->post_content ), 40 );
		}
		$system = 'Tu es consultant en stratégie de marque. Rédige en ' . self::language() . '. Format : {"brand_name":"","brand_sector":"","brand_about":"présentation en 3 phrases","brand_audience":"clientèle visée","brand_tone":"chaleureux|professionnel|expert|enthousiaste|humoristique|premium|direct","brand_hashtags":"#… #…","brand_cta":"appel à l’action","brand_avoid":"ce qu’il vaut mieux éviter","networks":["réseaux les plus adaptés à ce secteur, par ordre de priorité, avec la raison en quelques mots"]}';
		$user   = 'Site : ' . home_url() . "\nTitre : " . get_bloginfo( 'name' ) . ' — ' . get_bloginfo( 'description' ) . "\nAccueil : " . ( is_wp_error( $home ) ? '' : mb_substr( $home['text'], 0, 2500 ) ) . "\nPages :\n" . implode( "\n", $pages );
		return self::ask_json( $system, $user );
	}
}
