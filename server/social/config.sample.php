<?php
/**
 * MyIASocial — configuration du relais de connexion des réseaux sociaux.
 *
 * Copiez ce fichier en « config.php » sur le serveur (licences.mam-com.com) et
 * renseignez vos identifiants d'applications. Ne commitez JAMAIS config.php :
 * il contient des secrets (il est déjà exclu par le .gitignore du dépôt).
 *
 * Chaque réseau laissé sans identifiant est simplement indisponible : le
 * plugin affiche alors « Connexion indisponible pour le moment ».
 */
return array(

	// Adresse publique du relais, sans barre finale. Les adresses de retour
	// déclarées chez chaque réseau sont : {base_url}/callback/{reseau}
	// (ex. https://licences.mam-com.com/social/callback/facebook).
	'base_url'   => 'https://licences.mam-com.com/social',

	// Dossier de travail (codes temporaires, sites enregistrés, limites).
	// De préférence HORS de la racine web. Il doit être inscriptible par PHP.
	'data_dir'   => __DIR__ . '/data',

	// Clé de chiffrement des jetons stockés le temps de l'échange (10 min max).
	// 64 caractères hexadécimaux : php -r "echo bin2hex(random_bytes(32));"
	'store_key'  => '',

	// Connexions par adresse IP et par heure (protection contre les abus).
	'rate_limit' => 30,

	// Taille maximale d'un média servi au réseau TikTok (octets).
	'media_max'  => 300 * 1024 * 1024,

	// Applications des réseaux ---------------------------------------------

	// developers.facebook.com : une application « Entreprise » sert Facebook
	// et Instagram (Facebook Login for Business).
	// config_id : identifiant de la configuration créée dans
	// Facebook Login for Business > Configurations (laisser vide pour « scope »).
	'facebook'   => array( 'client_id' => '', 'client_secret' => '', 'config_id' => '' ),
	'instagram'  => array( 'client_id' => '', 'client_secret' => '', 'config_id' => '' ), // même application que Facebook
	'threads'    => array( 'client_id' => '', 'client_secret' => '' ), // cas d'usage « Threads API » de l'application Meta

	// linkedin.com/developers : produits « Share on LinkedIn » + « Sign In with
	// LinkedIn using OpenID Connect » (profil personnel). Laisser 'pages' à false :
	// la « Community Management API » (pages entreprise) doit être SEULE sur son
	// application LinkedIn et passe une vérification ; elle ne peut pas être ajoutée ici.
	// 'version' (facultatif, AAAAMM) : version d'API LinkedIn si celle du relais est retirée.
	'linkedin'   => array( 'client_id' => '', 'client_secret' => '', 'pages' => false ),

	// console.cloud.google.com : un client OAuth « Application Web » sert
	// Google Business Profile (API à demander) et YouTube Data API v3.
	'google'     => array( 'client_id' => '', 'client_secret' => '' ),
	'youtube'    => array( 'client_id' => '', 'client_secret' => '' ),
	// Google Analytics 4 + Search Console (lecture seule). Vide : reprend le client « google »
	// et son adresse de retour /callback/google. API à activer : Google Analytics Data API,
	// Google Analytics Admin API, Google Search Console API.
	'analytics'  => array( 'client_id' => '', 'client_secret' => '' ),

	'pinterest'  => array( 'client_id' => '', 'client_secret' => '' ),       // developers.pinterest.com
	'x'          => array( 'client_id' => '', 'client_secret' => '' ),       // developer.x.com (OAuth 2.0, client confidentiel)
	'tiktok'     => array( 'client_id' => '', 'client_secret' => '' ),       // developers.tiktok.com (client_key / client_secret)

	// Diagnostic des identifiants Google (/social/diag). Laisser à false en temps normal.
	'diag'       => false,

	// Tests uniquement : réécrit les adresses des réseaux vers un faux serveur.
	// Laisser vide en production.
	'rewrite'    => array(),
);
