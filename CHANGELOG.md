# Journal des versions — MyIASocial

## 2.15.4 — 22 décembre 2026

- TikTok, règles de partage de contenu : aperçu du média et du texte tels qu’ils partiront ; « Contenu de marque » désactivé quand « Moi uniquement » est choisi (et « Moi uniquement » désactivé pour un contenu de marque), avec la raison au survol ; bouton de publication désactivé tant que le contenu commercial n’est pas précisé (« Votre marque » ou « Contenu de marque ») ; mention de consentement (Confirmation d’utilisation de la musique, Politique relative au contenu de marque) répétée juste au-dessus du bouton.
- TikTok : l’état de la publication est suivi en tâche de fond jusqu’à la fin du traitement (lien vers la vidéo ou le profil ajouté, ou échec indiqué avec la raison) ; « TikTok traite la publication… » s’affiche dans la liste. Après « Publier maintenant », le message rappelle que TikTok peut mettre quelques minutes.

## 2.15.3 — 21 décembre 2026

- Correction : en choisissant un article, une page ou un produit dans « Créer une publication », son image n’était plus reprise automatiquement (depuis 2.14.1).

## 2.15.2 — 21 décembre 2026

- Correction : Cloudflare Workers AI refusait la demande d’image (« Additional properties ’/seed’ not allowed ») ; elle n’envoie plus que la description et le nombre d’étapes.

## 2.15.1 — 21 décembre 2026

- Images par l’IA : quand plusieurs IA ont été essayées sans succès, le message donne la raison de chacune (Cloudflare en premier), au lieu de la seule première erreur.
- Une IA d’images sans crédit ou sans facturation (OpenAI « no credits », Gemini gratuit…) passe en dernier pendant 12 heures : les images suivantes sont créées tout de suite par une autre (Cloudflare gratuit, par exemple).

## 2.15.0 — 21 décembre 2026

- Images par l’IA gratuites : nouveau fournisseur Cloudflare Workers AI (FLUX.1 schnell). Un compte Cloudflare gratuit, sans carte bancaire, donne environ une centaine d’images par jour : identifiant du compte et jeton d’API à coller dans Réglages → IA → Images par l’IA (pas à pas indiqué). L’image, carrée, est recadrée au format choisi.
- Les fournisseurs payants (Google Gemini, OpenAI, OpenRouter) restent proposés, de meilleure qualité. En mode automatique, si Gemini refuse faute de facturation, l’image est créée avec Cloudflare et Gemini passe en dernier pendant 12 heures.
- Une image d’un autre fournisseur qui n’aurait pas les proportions demandées est elle aussi recadrée au centre.

## 2.14.2 — 21 décembre 2026

- Correction : une erreur d’IA (image ou texte, par exemple « Google Gemini : facturation à activer ») n’est plus présentée comme un refus d’image par un réseau social ; le message de l’IA s’affiche tel quel.

## 2.14.1 — 21 décembre 2026

- Créer une publication : la page, l’article ou le produit choisi reste marqué dans la liste (« ✓ choisi »).
- Nouvelle case « Créer aussi l’image avec l’IA » (à côté de « Rédiger avec l’IA ») : l’image est créée juste après les textes, d’après la description préparée par l’IA ; vous la voyez et pouvez la refaire avant d’ajouter à la file. La case est mémorisée.
- « Ajouter à la file » sans image alors qu’un réseau l’exige (Instagram, Pinterest…) : un message l’explique et ouvre le panneau de création d’image, au lieu d’enregistrer une publication qui échouerait.

## 2.14.0 — 21 décembre 2026

- Images par l’IA : dans « Créer une publication », bouton « Créer l’image avec l’IA ». L’IA propose la description du visuel d’après la publication (l’assistant de rédaction la prépare aussi), vous choisissez le format (carré, portrait, Pinterest, story, paysage — choisi d’après les réseaux cochés) et le style (photo, mise en scène produit, illustration, graphique, 3D, aquarelle). Avec Google Gemini ou OpenRouter, l’IA peut partir de la photo d’un produit et créer le décor autour.
- Fournisseurs : Google Gemini (Nano Banana), OpenAI (GPT Image) ou OpenRouter, avec la clé déjà enregistrée ; carte « Images par l’IA » dans Réglages → IA (fournisseur, modèle ; un modèle retiré est remplacé automatiquement par le suivant).
- L’image est rangée dans la médiathèque (JPEG), marquée « générée par l’IA » : la publication est signalée au public automatiquement (règlement européen sur l’IA).
- Formule gratuite : 10 images par l’IA par mois ; Pro : illimité. Les images sont facturées par le fournisseur, avec votre clé.

## 2.13.2 — 21 décembre 2026

- Nouveau logo : il reprend le cadre arc-en-ciel de MAM-COM, avec son propre dessin et ses couleurs ; il s’affiche dans le menu d’administration et en tête de l’extension.

## 2.13.1 — 21 décembre 2026

- Connexion Google : les messages d’aide ne parlent plus d’une application « en cours de validation » — Google a validé MyIASocial pour YouTube et Google Analytics.

## 2.13.0 — 19 décembre 2026

- Visibilité IA (Pro) : les questions où aucune IA ne cite votre marque au dernier test partent dans la Vue d’ensemble MAM-COM, avec les noms recommandés à votre place ; My IAssistant propose d’en faire une page.
- Les sujets pour lesquels Copilot et Bing citent déjà le site deviennent des missions : « Préparer une publication » ou « Suivre cette question dans les IA » (test hebdomadaire).
- Cœur commun MAM-COM 1.4.1 : visibilité dans les IA (Google, Bing, assistants) partagée entre les extensions.

## 2.12.1 — 17 décembre 2026

- MAM-COM IA passe par https://licences.mam-com.com/v1 (au lieu de myia.mam-com.com).

## 2.12.0 — 17 décembre 2026

- Nouvelle IA « MAM-COM IA (incluse) » : fonctionne sans aucune clé à créer (licence active, ou jeton gratuit du site obtenu automatiquement), via myia.mam-com.com qui relaie vers plusieurs IA et passe à la suivante en cas de quota ou de panne. Ajoutée une fois à l’ordre des IA : en premier si aucune autre IA n’a de clé, sinon en dernier recours. Les messages ne sont pas conservés par MAM-COM.

## 2.11.1 — 17 décembre 2026

- Erreurs d'IA mieux reconnues : « plus de crédit » (OpenAI) et « API non activée » (Mistral) mettent l'IA en pause 1 h avec un message clair ; une clé invalide est signalée comme telle ; une surcharge passagère (Z.ai gratuit) n'est plus prise pour un quota. Z.ai répond sans phase de réflexion, donc plus vite.

## 2.11.0 — 17 décembre 2026

- Nouvelle IA gratuite Z.ai (GLM-4.7-Flash, sans carte bancaire) ; OpenRouter utilise par défaut ses modèles gratuits (openrouter/free : DeepSeek, Qwen, GLM, Kimi…) ; Mistral n'est plus présenté comme gratuit (son API demande « API Pay-as-you-go »).

## 2.10.0 — 17 décembre 2026

- **Cœur commun 1.3.0** (corrections du dossier via My IA Doctor, voir My IAssistant 1.36.0).
- **`MYIAS_Brain`** : correction `review` (`auto_publish` à 0, annulable).

## 2.9.0 — 17 décembre 2026

- **Cœur commun 1.2.0** (dossier de conformité, voir My IAssistant 1.35.0).
- **`MYIAS_Brain::compliance()`** : relecture humaine (`auto_publish` et brouillons automatiques ; publications `ai = 1` publiées en 90 jours), garde-fou des allégations environnementales (MyIAEcolo) ; `MYIAS_Brain::licence()`.

## 2.8.0 — 17 décembre 2026

- **Cœur commun 1.1.0** (`includes/mamcom-brain/`) : chiffres où une baisse est un progrès, adresse `overview`, bilan unique du lundi (`mamcom_brain_weekly`).
- **`MYIAS_Brain`** : l’action `draft` accepte les signaux `eco_win` (MyIAEcolo) ; sujet construit à partir de la phrase vérifiée, objectif `visibility`, vocabulaire interdit rappelé à l’IA. Le filtre `myias_pre_publish` reçoit le garde-fou de MyIAEcolo quand il est installé.

## 2.7.0 — 16 décembre 2026

- **Intelligence commune MAM-COM** (`includes/mamcom-brain/`, cœur 1.0.0 partagé par toutes les extensions MAM-COM ; la version la plus récente installée est chargée une seule fois). Chaque extension se déclare par le filtre `mamcom_brain_providers` (chiffres, signaux, faits, actions). Page `ensemble` (« Vue d’ensemble », groupe Pilotage).
- **`MYIAS_Brain`** : chiffres (publications, clics vers le site, ventes venues des réseaux avec la liste des commandes `wc:{id}` pour le dédoublonnage) ; signaux `comment_question` (questions en commentaire classées `question`, `known = 0`, non traitées ; Pro, messagerie) ; action `draft` « Préparer une publication » pour les signaux `demand`, `objection`, `question`, `product_push`, `product_hot` d’une autre extension : `MYIAS_Studio::generate()` (source `idea`, sujet construit selon le signal, objectif `sales` ou `engagement`) puis `MYIAS_Posts::create()` en brouillon sur tous les comptes connectés.

## 2.6.1 — 13 décembre 2026

- **TikTok** : `creator_info/query` envoyait un corps `[]` (tableau JSON vide), refusé par TikTok (« The request parameter type is incorrect ») ; le corps est maintenant `{}` avec `Content-Type: application/json; charset=UTF-8`.

## 2.6.0 — 13 décembre 2026

- **TikTok — envoi en brouillon** (portée `video.upload`) : panneau TikTok du Studio avec le choix « Publier directement » / « Envoyer dans mes brouillons TikTok » (option `tiktok.mode` = `direct` | `draft`, valeur par défaut `direct`). En brouillon : vidéo par `POST /v2/post/publish/inbox/video/init/` (FILE_UPLOAD par morceaux), photos par `content/init` avec `post_mode` = `MEDIA_UPLOAD` ; ni confidentialité, ni interactions, ni divulgation commerciale demandées (le créateur les règle dans l’application) ; statut `SEND_TO_USER_INBOX` attendu, identifiant `draft:{publish_id}` (pas de statistiques). La publication directe garde toutes les règles TikTok (choix explicite de la confidentialité, interactions, contenu commercial, consentement).

## 2.5.0 — 13 décembre 2026

- **LinkedIn — version d’API** : `MYIAS_Net_Linkedin::VERSION` passe de 202411 (retirée par LinkedIn le 17 novembre 2025) à 202611 ; `MYIAS_Net_Linkedin::version()` et filtre `myias_linkedin_version` pour changer de version sans mise à jour.
- **LinkedIn — profil personnel** : si `/rest/posts` (ou `/rest/images`) répond 403 pour un compte `person`, nouvel essai par l’API « Share on LinkedIn » (`/v2/assets?action=registerUpload` puis `/v2/ugcPosts`, texte brut, image ou lien), permise avec la seule portée `w_member_social`. Les pages entreprise restent sur l’API Posts.
- **Relais 1.3.0** : `Providers::LI_VER` = 202611, surchargeable par `'version'` dans la config `linkedin` ; `config.sample.php` et README : `'pages'` à laisser à `false` (la Community Management API doit être seule sur son application LinkedIn).

## 2.4.0 — 13 décembre 2026

- **Clés d’IA partagées** (`MYIAS_Keyring`) : protocole commun aux extensions MAM-COM — filtre `mamcom_ai_keyring` (chaque extension expose ses clés déchiffrées en mémoire, administrateurs seulement) et action `mamcom_ai_keyring_set` (l’extension cible enregistre avec son propre chiffrement et ajoute le fournisseur à sa liste d’IA). Encadré dans la section IA : tableau masqué (4 derniers caractères, identique / différente / absente), importer les manquantes, tout importer, copier vers les autres, copier et remplacer (requête AJAX `mamcom_keyring_{slug}`, nonce, `manage_options`). Identifiants communs : gemini, groq, anthropic, openai, mistral, openrouter, custom (adresse et modèle copiés pour custom).

## 2.3.0 — 11 décembre 2026

- **YouTube** : réglage `youtube_privacy` (public, unlisted, private ; défaut public), utilisé par `MYIAS_Net_YouTube::privacy()` à l’envoi.
- **Messages clairs** : `MYIAS_Help::friendly( $msg, $network, 'connect' )` au retour de connexion ; un 401 / `invalid_client` / `unauthorized_client` y est présenté comme un refus de l’application (configuration du relais), plus comme une connexion expirée.
- **Relais 1.2.0** : `Relay::api_error()` ajoute le code d’erreur OAuth (`HTTP 401 invalid_client`) ; le retour de connexion préfixe l’étape en échec (`[échange du jeton]` ou `[lecture des comptes]`) ; route `/diag` désactivée sauf `'diag' => true` dans `config.php`.
- **Relais 1.2.1** : un compte Google ou un compte de marque sans chaîne YouTube (`youtubeSignupRequired`, 401 « Unauthorized ») reçoit un message clair au lieu d’une erreur 401.

## 2.2.0 — 11 décembre 2026

- **Assistant de démarrage** (`class-myias-wizard.php`, page `start`) : étapes IA (clé enregistrée chiffrée et testée par un appel), marque (`analyze_site`, champs vides seulement, réseaux conseillés gardés dans `myias_wizard_networks`), réseaux (`MYIAS_Relay::connect_url( $network, 'start' )` : retour dans l’assistant), comptes (état, reconnexion), première publication (`MYIAS_Trends::prepare` → brouillons). Ouverture automatique une fois après activation (`myias_wizard_redirect`), sauf activation groupée ou comptes déjà connectés ; « Terminer » (`myias_wizard_done`) le range dans Configurer. Lien depuis la carte « Mise en route » du tableau de bord.
- **Messages clairs** (`class-myias-help.php`) : `MYIAS_Help::friendly()` traduit les erreurs (validation Meta/Google en attente, autorisation manquante, annulation, blocage Google, jeton expiré, limites, comptes introuvables, TikTok non audité, crédits X, API Google non activée, média refusé, réseau injoignable) et garde le détail. Appliqué au retour de connexion du relais, aux échecs de publication et aux réponses d’erreur de l’API REST.

## 2.1.0 — 11 décembre 2026

- **Google Analytics 4 et Search Console** (Pro, `class-myias-analytics.php`) : réseau de relais `analytics` (portées `analytics.readonly` et `webmasters.readonly`, même client OAuth et même adresse de retour `/callback/google` que Google) ; propriétés GA4 (Admin API `accountSummaries`) et sites Search Console listés à la connexion, propriété et site du domaine choisis d’office ; jetons chiffrés (`myias_ga`), rafraîchis par le relais.
- Données gardées dans `myias_ga_data`, actualisées chaque jour : GA4 `runReport` (totaux 30 j et 30 j précédents, canaux, sources sociales, publications via `sessionManualAdContent` = `utm_content`, pages d’arrivée ; `keyEvents` ou `conversions`), Search Console `searchAnalytics/query` (totaux, requêtes, pages, occasions en position 4 à 20, questions).
- IA : `MYIAS_Analytics::brief()` ajouté au résumé du conseiller (filtre `myias_digest`), au bilan du lundi, aux campagnes, aux idées, au SEO social (`search_terms`) et à la Visibilité IA (`search_questions`) ; analyse croisée dédiée (`myias_ga_advice`).
- Correctif : le SEO social lit les questions des visiteurs de My IAssistant par la même fonction que Tendances.
- Relais 1.1.0.

## 2.0.0 — 11 décembre 2026

- **Visibilité IA** (Pro, `class-myias-geo.php`) : réglages `geo_questions` (8 au plus), `geo_competitors`, `geo_aliases` ; questions proposées par l’IA (mots-clés SEO et questions des visiteurs de My IAssistant) ; mesure hebdomadaire (`myias_weekly`) ou à la demande : chaque question posée à 3 IA prêtes au plus (une par fournisseur) sans mention de la marque, réponse analysée (citée, rang, ton, concurrents, autres recommandés), la recherche du nom dans le texte primant sur l’analyse ; table `myias_geo` (200 jours) ; conseils `post` / `faq` / `page` avec « Préparer la publication » (Tendances) ; onglet Résultats → Visibilité IA.

## 1.9.0 — 11 décembre 2026

- **Commentaire → message privé** (Pro, `class-myias-triggers.php`) : règles par mot-clé (mot entier, accents et casse ignorés) et reconnaissance par l’IA (20 commentaires par relevé au plus), réseaux et publications ciblés, message avec `{prenom}`, `{lien}` (lien suivi) et `{code}` (code WooCommerce fixe ou unique copié sur un modèle, usage unique, 30 jours), réponse publique facultative à variantes. Envoi par `POST me/messages` (`recipient.comment_id`) ; 7 jours, une fois par commentaire, une fois par personne et par publication, 200 par jour. Relevé Facebook/Instagram toutes les 5 minutes quand une règle est active. Table `myias_dms`, onglet dans Messages. Relais : `pages_messaging` et `instagram_manage_messages`.
- **Transparence IA** (`class-myias-aiact.php`) : relecture humaine enregistrée (Studio, modification, publication manuelle, validation client) ; mention ajoutée avant l’envoi selon le mode (sans relecture / toujours / jamais), en gardant la place dans la limite du réseau ; `is_aigc` (TikTok) et `containsSyntheticMedia` (YouTube) pour les médias IA ; mention sur les réponses automatiques de la messagerie ; registre et export CSV dans Garde-fou.
- **SEO social** (`class-myias-seo.php`) : réglage `seo_keywords`, routes `POST /seo/optimize` et `POST /seo/keywords`, note « Recherche » calculée dans le Studio, texte alternatif repris de la médiathèque et envoyé à Instagram (`alt_text`).

## 1.8.0 — 11 décembre 2026

- **TikTok — panneau de publication conforme** (Studio) : compte utilisé (pseudo, avatar), choix obligatoire de la confidentialité parmi celles permises par TikTok (aucune valeur par défaut), cases Commentaires / Duo / Stitch (grisées si désactivées dans le compte ; Duo et Stitch seulement pour les vidéos), « Divulguer un contenu commercial » avec « Votre marque » / « Contenu de marque » (libellés « Contenu promotionnel » / « Partenariat rémunéré », privé interdit pour le contenu de marque), mention d’accord (musique, contenu de marque), avertissement de durée maximale.
- **TikTok — publication** : `creator_info` interrogé avant chaque envoi (niveaux permis, interactions, durée maximale, limite quotidienne) ; options enregistrées avec la publication (`media.tiktok`) ; envoi des vidéos de plus de 64 Mo par morceaux de 10 Mo ; nouvelle route REST `GET /tiktok/creator`.
- **Relais** : autorisation `video.list` demandée à TikTok (statistiques des vidéos) ; pages `privacy.html` et `terms.html`.
- **Correctif** : le garde-fou exigeait une image même quand une vidéo était jointe (TikTok).

## 1.7.2 — 11 décembre 2026

- **Réseaux** : vérification du service de connexion en un clic (`/social/status`) avant d’afficher « Connecter » ; message clair s’il ne répond pas (au lieu de la page « Introuvable »), « Bientôt disponible » pour les réseaux sans identifiants sur le relais, lien « Vérifier à nouveau ».

## 1.7.1 — 11 décembre 2026

- **Correctif** : les onglets regroupés (Calendrier, Garde-fou, Validation client, Campagnes, Marque et ton, Langues, Boutique, Performance et ROI, Valeur client, Publicité…) affichaient « La page demandée n’existe pas ». Les pages restent désormais enregistrées auprès de WordPress et ne sont retirées que de l’affichage du menu.

## 1.7.0 — 11 décembre 2026

- **Partie « Analyser » simplifiée** : 3 entrées au lieu de 6 — Résultats, Liens et publicité, Équipe.
- **Résultats** en onglets : Statistiques, Performance et ROI, Valeur client ; en tête, les chiffres des 30 derniers jours.
- **Liens et publicité** en onglets : Liens suivis, Publicité.
- Le menu complet passe de 25 à 13 entrées.

## 1.6.0 — 11 décembre 2026

- **Partie « Créer » simplifiée** : 3 entrées au lieu de 7 — Créer une publication, Publications, Idées et campagnes.
- **Publications** en onglets : Liste, Calendrier, Garde-fou, Validation client ; en tête, brouillons à relire, programmées, échecs et publications que le garde-fou bloquera (liens directs).
- **Idées et campagnes** en onglets : Tendances et idées, Campagnes.
- Les anciennes adresses des pages restent valables.

## 1.5.0 — 11 décembre 2026

- **Configuration simplifiée** : « Configurer » ne contient plus que Réseaux, Réglages et Licence (8 onglets auparavant).
- **Réglages** en onglets : Intelligence artificielle, Marque et ton, Publication et suivi, Langues, Boutique, Agence et rapports, Claude et ChatGPT ; état de la configuration en tête (IA, comptes, marque, formule) avec lien vers ce qui manque.
- Ancien « Réglages » séparé en deux onglets (IA / Publication et suivi), chacun enregistré indépendamment ; les anciennes adresses restent valables.

## 1.4.0 — 11 décembre 2026

- **IA** : une seule IA ou plusieurs dans l’ordre (relais automatique), classement par flèches, état de chaque IA (prête, en pause pour quota, clé à saisir).
- **Liens suivis** : bouton « Proposer des liens » — l’IA choisit, parmi les pages du site, les liens utiles (bio de chaque réseau, QR code, signature e-mail, newsletter, fiche Google…), création un par un ou tous d’un coup.
- **Campagnes** (Pro) : bouton « Proposer des campagnes » — l’IA analyse le site, les produits, les temps forts et les résultats ; création de la campagne, avec les brouillons de son plan en option.

## 1.3.0 — 11 décembre 2026

- **Publicité** (Pro) : boost conseillé (publications qui marchent déjà sans publicité, budget prudent), saisie de la dépense, effet mesuré 7 jours avant / après.
- **Tendances** : tendances Google du jour, temps forts, questions des visiteurs (My IAssistant) et sujets sans page → brouillons en un clic avec le produit qui s’y prête.
- **Ambassadeurs** (Pro) : classement mensuel à points (clic 1, contact 5, vente 10), lien d’invitation avec validation, e-mail quotidien des publications à partager, désinscription.
- **Espace client** (Pro) : page privée à jour (chiffres 30 jours, publications à venir, validations, rapports PDF).
- **My IA Doctor** : page liée en panne ou lente, ou client qui signale une panne en commentaire → transmis via `myia_visitor_issue`.
- **Langues** (Pro) : langue par compte, traduction IA vers les comptes des autres langues, liens vers la page traduite (Polylang, WPML) ; versions traduites automatiques au choix.
- Claude et ChatGPT : outils `boost_advice` et `translate_post`.

## 1.2.0 — 11 décembre 2026

- **Garde-fou** : chaque publication est vérifiée avant de partir — prix, promotion et stock réels (WooCommerce), page liée publiée, longueur, texte à compléter, mots interdits, loi Évin (mention sanitaire ajoutée automatiquement), partenariats, allégations. Mode bloquer / avertir / désactivé. Relecture par l’IA (Pro).
- **Agents programmés** (Pro) : bilan du lundi, veille et idées (tendances Google), stock (ruptures, retours, surstock), contrôle de la veille. Brouillons uniquement.
- **Messagerie** (Pro) : commentaires et mentions Facebook, Instagram, Bluesky, Mastodon ; tri et réponse proposée par l’IA à partir des réponses validées ; alertes, réponse automatique et masquage du spam au choix.
- **Catalogue boutique** (Pro) : flux WooCommerce pour Meta, Google Merchant Center et Pinterest ; ventes « boutique » attribuées.
- **Valeur client** (Pro) : valeur sur 12 mois des clients selon leur réseau d’origine.
- Relais : nouvelles autorisations Meta pour les commentaires (`pages_read_user_content`, `pages_manage_engagement`, `instagram_manage_comments`).

## 1.1.0 — 10 décembre 2026

Outils pour agences (Pro).

- **Validation client** : lien secret (30 jours) à envoyer ; le client valide ou demande une modification, sans compte. Rien ne part sans son accord.
- **Rapport mensuel PDF** à vos couleurs, téléchargeable, envoi automatique facultatif.
- **Équipe** : page et liens personnels par collaborateur ; clics, ventes et chiffre d’affaires de chacun.
- **Claude et ChatGPT** : connecteur MCP (`/wp-json/myiasocial/v1/mcp`), trois niveaux de droits, jamais de publication immédiate ni de suppression.
- **Serveur de connexion propre** : adresse réglable ; la clé de licence n’est jamais envoyée à un autre serveur que mam-com.com.

## 1.0.0 — 10 décembre 2026

Première version.

- **Créer** : rédaction IA à partir d’un article, d’une page, d’un produit WooCommerce ou d’une adresse, une variante par réseau (longueur, ton, mots-clés #, lien suivi) ; 11 retouches en un clic ; « Publier en 30 secondes » depuis le tableau de bord ; bibliothèque de médias WordPress.
- **Programmer** : maintenant, date précise ou file « au meilleur moment » (créneaux réglables puis appris) ; calendrier glisser-déposer ; temps forts commerciaux français ; nouvelles tentatives automatiques et alerte e-mail en cas d’échec.
- **Réseaux** : Facebook, Instagram, Threads, LinkedIn (profil et pages), fiche Google, YouTube, Pinterest, X, TikTok (via le relais mam-com.com) ; Bluesky, Mastodon, Telegram, Discord (connexion directe).
- **Mesurer** : liens /go/ suivis (sans IP, robots exclus, UTM), ventes WooCommerce et formulaires attribués, coût et retour sur investissement, score 0-100, statistiques et carte des meilleurs horaires.
- **Conseiller IA** : bilan, plan d’actions, préparation de la publication en un clic, effet mesuré à 14 jours, rapport hebdomadaire.
- **Formules** : gratuite (3 comptes, 40 rédactions IA par mois) ; Pro par clé de licence (licences.mam-com.com) avec mises à jour dans Extensions.
- **Sécurité** : clés d’IA et jetons chiffrés (AES-256-GCM) ; relais sans stockage durable des jetons.
- **Relais** (`server/social/`) : module à installer sur licences.mam-com.com (voir son README).
