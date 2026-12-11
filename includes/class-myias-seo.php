<?php
/**
 * SEO social : être trouvé dans la recherche des réseaux (TikTok, Instagram, YouTube, Pinterest…) et dans Google.
 *
 * - Mots-clés de la marque (saisis, ou proposés par l'IA d'après le site et les produits).
 * - Note de « trouvabilité » par réseau dans le Studio (calculée dans le navigateur, sans IA).
 * - « Optimiser pour la recherche » : l'IA réécrit le texte avec les mots que les gens tapent, propose le texte
 *   alternatif de l'image et, pour une vidéo, les mots à dire et à afficher dans les premières secondes.
 * - Texte alternatif envoyé aux réseaux qui l'acceptent (repris de la médiathèque s'il n'est pas saisi).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_SEO {

	/** Réseaux où la recherche compte le plus, et où placer les mots-clés. */
	const SEARCH = array(
		'tiktok'    => 'TikTok lit le texte, les mots affichés à l’écran et ce qui est dit : placez le mot-clé principal au début et dites-le dans les 3 premières secondes.',
		'instagram' => 'Instagram cherche dans la légende, le texte alternatif et le nom du lieu : mot-clé dans la première ligne, 3 à 5 # précis plutôt que 30.',
		'youtube'   => 'YouTube : mot-clé au début du titre et dans les 2 premières lignes de la description.',
		'pinterest' => 'Pinterest est un moteur de recherche : titre descriptif, mots-clés naturels dans la description, texte alternatif.',
		'facebook'  => 'Facebook : phrase claire avec le nom du produit, de la ville ou du service.',
		'linkedin'  => 'LinkedIn : expressions du métier dans les premières lignes, 3 # au plus.',
		'threads'   => 'Threads : un sujet (#) précis et les mots que votre clientèle utilise.',
		'bluesky'   => 'Bluesky : mots-clés en clair, texte alternatif sur chaque image.',
		'mastodon'  => 'Mastodon : la recherche porte sur les # : 2 ou 3 # précis, texte alternatif sur chaque image.',
		'x'         => 'X : mot-clé dans la première phrase, 1 ou 2 # au plus.',
	);

	public static function init() {
		add_filter( 'myias_publish_payload', array( __CLASS__, 'payload' ), 4, 2 );
	}

	/** Mots-clés de la marque : saisis (séparés par des virgules ou des retours à la ligne), sinon les # habituels. */
	public static function keywords() {
		$raw  = (string) MYIAS_Settings::get( 'seo_keywords', '' );
		$list = '' !== trim( $raw ) ? preg_split( '/[,;\n]+/', $raw ) : preg_split( '/[\s,;]+/', str_replace( '#', ' ', (string) MYIAS_Settings::get( 'brand_hashtags', '' ) ) );
		$out  = array();
		foreach ( $list as $k ) {
			$k = trim( sanitize_text_field( $k ) );
			if ( '' !== $k && mb_strlen( $k ) <= 60 ) {
				$out[ mb_strtolower( $k ) ] = $k;
			}
		}
		return array_values( array_slice( $out, 0, 30 ) );
	}

	/** Propositions de l'IA d'après le profil de marque, les catégories de produits et le contenu du site. */
	public static function suggest() {
		$facts = '';
		if ( function_exists( 'get_terms' ) && taxonomy_exists( 'product_cat' ) ) {
			$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 15, 'orderby' => 'count', 'order' => 'DESC', 'fields' => 'names' ) );
			$facts .= is_array( $cats ) && $cats ? 'Catégories de produits : ' . implode( ', ', $cats ) . "\n" : '';
		}
		$titles = array();
		foreach ( get_posts( array( 'post_type' => array( 'page', 'post', 'product' ), 'post_status' => 'publish', 'posts_per_page' => 25, 'orderby' => 'comment_count', 'order' => 'DESC' ) ) as $p ) {
			$titles[] = get_the_title( $p );
		}
		$facts .= $titles ? 'Pages et produits du site : ' . implode( ' · ', $titles ) . "\n" : '';
		$vq = MYIAS_Trends::visitor_questions( 60, 10 );
		$facts .= $vq ? 'Questions fréquentes des visiteurs : ' . implode( ' · ', wp_list_pluck( $vq, 'q' ) ) . "\n" : '';
		if ( class_exists( 'MYIAS_Analytics' ) && ( $sq = MYIAS_Analytics::search_terms( 30 ) ) ) {
			$facts .= 'Vraies recherches Google qui mènent au site (Search Console, à privilégier) : ' . implode( ' · ', $sq ) . "\n";
		}
		$j = MYIAS_Studio::ask_json(
			'Tu es expert en SEO social (recherche TikTok, Instagram, YouTube, Pinterest, Google). ' . MYIAS_Studio::brand()
			. 'Propose 15 mots-clés et expressions courtes que la clientèle tape vraiment dans la barre de recherche pour trouver cette entreprise ou ses produits : produits, besoins, lieu (ville, région), occasions. '
			. 'Pas de # ; des expressions de 1 à 4 mots, dans la langue des publications, des plus recherchées aux plus précises. Format : {"keywords":["…"]}',
			$facts ? $facts : 'Site : ' . home_url( '/' )
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		return array_values( array_filter( array_map( function ( $k ) {
			return mb_substr( trim( sanitize_text_field( (string) $k ), " #\t" ), 0, 60 );
		}, (array) ( $j['keywords'] ?? array() ) ) ) );
	}

	/** Réécriture pour la recherche. */
	public static function optimize( $text, $network, $video = false, $images = false ) {
		$net = MYIAS_Networks::get( $network );
		$kw  = self::keywords();
		$j   = MYIAS_Studio::ask_json(
			'Tu optimises une publication pour la recherche interne des réseaux sociaux et pour Google, sans la rendre artificielle. ' . MYIAS_Studio::brand()
			. 'Réseau : ' . ( $net ? $net->label : $network ) . '. ' . ( self::SEARCH[ $network ] ?? '' ) . ' '
			. 'Mots-clés de la marque (choisis 1 principal et 1 ou 2 secondaires, ceux qui collent au sujet) : ' . ( $kw ? implode( ', ', $kw ) : '(aucun : déduis-les du texte)' ) . '. '
			. 'Règles : garde le sens, le ton, les émojis et l’appel à l’action ; mot-clé principal dans la première phrase, formulé naturellement ; pas de bourrage ; '
			. ( $net && $net->hashtags ? $net->hashtags . ' # au plus, précis (pas de #love #instagood) ; ' : 'pas de # ; ' )
			. ( $net && $net->limit ? 'longueur maximale ' . (int) $net->limit . ' caractères ; ' : '' )
			. 'alt = description factuelle de l’image en 1 phrase de 125 caractères au plus, avec le mot-clé principal si c’est naturel (vide s’il n’y a pas d’image) ; '
			. 'spoken = pour une vidéo, la phrase à dire dans les 3 premières secondes ; onscreen = le texte court à afficher à l’écran (vides sans vidéo). '
			. 'Format : {"text":"…","keywords":["mots-clés utilisés"],"alt":"…","spoken":"…","onscreen":"…","tip":"un conseil précis pour ce réseau"}',
			'Image jointe : ' . ( $images ? 'oui' : 'non' ) . ' · Vidéo jointe : ' . ( $video ? 'oui' : 'non' ) . "\n\nTexte :\n" . (string) $text
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$t = trim( (string) ( $j['text'] ?? '' ) );
		if ( '' === $t ) {
			return new WP_Error( 'myias_ai', 'L’IA n’a pas proposé de texte.' );
		}
		return array(
			'text'     => $net && $net->limit ? mb_substr( $t, 0, $net->limit ) : $t,
			'keywords' => array_slice( array_map( 'sanitize_text_field', (array) ( $j['keywords'] ?? array() ) ), 0, 5 ),
			'alt'      => $images ? mb_substr( sanitize_text_field( (string) ( $j['alt'] ?? '' ) ), 0, 250 ) : '',
			'spoken'   => $video ? mb_substr( sanitize_text_field( (string) ( $j['spoken'] ?? '' ) ), 0, 200 ) : '',
			'onscreen' => $video ? mb_substr( sanitize_text_field( (string) ( $j['onscreen'] ?? '' ) ), 0, 80 ) : '',
			'tip'      => mb_substr( sanitize_text_field( (string) ( $j['tip'] ?? '' ) ), 0, 300 ),
		);
	}

	/** Texte alternatif : celui du Studio, sinon celui de la médiathèque, sinon le titre de l'image. */
	public static function payload( array $payload, array $p ) {
		if ( '' === trim( (string) $payload['alt'] ) && ! empty( $payload['images'] ) && is_numeric( $payload['images'][0] ) ) {
			$id  = (int) $payload['images'][0];
			$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			if ( '' === $alt ) {
				$title = trim( (string) get_the_title( $id ) );
				// Un nom de fichier (« IMG_2041 ») n'aide personne.
				$alt = preg_match( '/^(img|dsc|image|photo|screenshot|capture)?[\s_-]*\d+$/i', $title ) ? '' : $title;
			}
			$payload['alt'] = mb_substr( $alt, 0, 500 );
		}
		return $payload;
	}

	/** Données pour la note du Studio. */
	public static function js() {
		$nets = array();
		foreach ( MYIAS_Networks::all() as $id => $n ) {
			$nets[ $id ] = array( 'tags' => (int) $n->hashtags, 'tip' => self::SEARCH[ $id ] ?? '', 'alt' => in_array( $id, array( 'instagram', 'pinterest', 'bluesky', 'mastodon', 'linkedin' ), true ) );
		}
		return array( 'keywords' => self::keywords(), 'nets' => $nets );
	}
}
