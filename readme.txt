=== MyIASocial ===
Contributors: mathieumoe
Tags: réseaux sociaux, social media, ia, marketing, planification
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.15.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Communication et marketing sur les réseaux sociaux avec l’IA, reliés à votre site : rédaction, calendrier, statistiques, ventes attribuées, retour sur investissement et conseiller commercial.

== Description ==

MyIASocial pilote votre communication sur les réseaux depuis WordPress. L’IA connaît votre site (articles, pages, produits WooCommerce, ton de votre marque) : elle rédige, planifie, mesure et vous dit quoi faire ensuite pour gagner en visibilité et en ventes.

**Publier vite**

* « Publier en 30 secondes » sur le tableau de bord : quelques mots, l’IA rédige, une image, les réseaux cochés, c’est parti.
* Création à partir d’un article, d’une page, d’un produit ou d’une adresse : un texte adapté à chaque réseau (longueur, ton, mots-clés #, lien), avec l’angle choisi et le visuel conseillé.
* Retouches en un clic : plus court, plus vendeur, accroche, émojis, traduction, correction…
* File d’attente « au meilleur moment » : créneaux réglables, puis appris à partir de vos résultats.
* Calendrier : glisser-déposer, temps forts commerciaux français (soldes, fête des mères, Black Friday, Noël…) avec un bouton « préparer ».

**Mesurer ce qui rapporte**

* Liens suivis sur votre domaine (/go/…) : clics comptés sans adresse IP enregistrée, robots exclus, paramètres UTM ajoutés.
* Ventes WooCommerce et contacts (Contact Form 7, WPForms, Gravity Forms, Elementor, Fluent Forms) attribués à la publication et au réseau d’origine.
* Coût de chaque action (temps passé × taux horaire + budget publicitaire) et retour sur investissement.
* Score de 0 à 100 de chaque publication, comparée aux autres du même réseau.
* Statistiques : audience, engagement, clics, abonnés, meilleurs horaires (carte de chaleur).

**Conseiller IA commercial**

* Bilan de la période et plan d’actions concret (pourquoi, comment), centré sur vos ventes.
* « Préparer la publication » ouvre la création déjà remplie ; l’effet de chaque action menée est mesuré 14 jours après.
* Rapport hebdomadaire par e-mail.

**Réseaux** : Facebook, Instagram, Threads, LinkedIn (profil et pages), fiche Google (Business Profile), YouTube, Pinterest, X, TikTok, Bluesky, Mastodon, Telegram, Discord.

Facebook, Instagram, Threads, LinkedIn, Google, YouTube, Pinterest, X et TikTok se connectent en un clic via le relais sécurisé de mam-com.com (aucune application à créer). Les jetons sont chiffrés et conservés sur votre site ; le relais ne garde rien. Bluesky, Mastodon, Telegram et Discord se connectent directement (mot de passe d’application, jeton ou webhook).

**Formules**

* Gratuite : 3 comptes connectés, 40 rédactions IA par mois, calendrier, file d’attente, liens suivis et clics.
* Pro (clé de licence sur https://licences.mam-com.com) : comptes et rédactions illimités, conseiller IA, statistiques des réseaux, ventes et retour sur investissement, campagnes, brouillons automatiques à la publication d’un article ou d’un produit, recyclage des meilleures publications, rapport hebdomadaire.

**IA** : Google Gemini, Groq, Z.ai (GLM) ou OpenRouter (offres gratuites possibles), Mistral, ChatGPT (OpenAI), Claude (Anthropic) ou toute API compatible OpenAI, avec modèles de secours. Les clés restent sur votre serveur, chiffrées.

== Installation ==

1. Extensions → Ajouter → Téléverser l’extension → choisir myiasocial.zip → Activer.
2. MyIASocial → Réglages : renseigner une clé d’IA (par exemple Gemini : https://aistudio.google.com/apikey).
3. MyIASocial → Marque et ton : « Analyser mon site » pour pré-remplir le profil de votre marque.
4. MyIASocial → Réseaux : connecter vos comptes.
5. Pro : MyIASocial → Licence → coller votre clé.

Les publications programmées partent grâce au cron de WordPress (toutes les 5 minutes). Sur un site peu visité, programmez un vrai cron serveur qui appelle wp-cron.php.

== Frequently Asked Questions ==

= Mes données partent-elles chez mam-com.com ? =

Non. Lors de la connexion d’un réseau, le relais échange le code d’autorisation contre des jetons et vous les remet aussitôt (ils sont effacés du relais). Vos textes, statistiques et ventes restent sur votre site ; seuls les appels à l’IA partent vers le fournisseur que vous avez choisi.

= Les clics sont-ils conformes au RGPD ? =

Les clics sont comptés avec une empreinte anonyme (aucune adresse IP enregistrée). L’attribution d’une vente utilise un cookie propre au site (30 jours par défaut, réglable).

== Services externes ==

* MAM-COM IA (licences.mam-com.com/v1), si elle est cochée dans les IA : les messages envoyés à l’IA, l’adresse du site et la clé de licence (ou un jeton propre au site). Les messages sont relayés au fournisseur d’IA de MAM-COM le temps de la réponse, sans être conservés ; seul un compteur de demandes par jour est gardé.

* Images par l'IA (si vous les utilisez) : la description de l'image (et, si vous le demandez, la photo de départ) est envoyée au fournisseur choisi avec votre clé : Google Gemini (generativelanguage.googleapis.com — conditions : https://ai.google.dev/gemini-api/terms), OpenAI (api.openai.com — https://openai.com/policies) ou OpenRouter (openrouter.ai — https://openrouter.ai/terms), ou Cloudflare Workers AI (api.cloudflare.com — https://www.cloudflare.com/terms/ ; modèle FLUX.1 schnell de Black Forest Labs). L'image renvoyée est enregistrée dans votre médiathèque.

== Changelog ==

= 2.15.4 =
* TikTok (règles de partage de contenu) : aperçu du média et du texte avant l'envoi, « Contenu de marque » désactivé quand « Moi uniquement » est choisi (et inversement) avec la raison, bouton de publication désactivé tant que le contenu commercial n'est pas précisé, mention de consentement répétée au-dessus du bouton.
* TikTok : l'état de la publication est suivi en tâche de fond jusqu'à la fin du traitement (lien ajouté, ou échec indiqué) ; « TikTok traite la publication… » dans la liste des publications.

= 2.15.3 =
* Correction : en choisissant un article, une page ou un produit dans « Créer une publication », son image n'était plus reprise automatiquement (depuis 2.14.1).

= 2.15.2 =
* Correction : Cloudflare Workers AI refusait la demande d'image (« Additional properties '/seed' not allowed ») ; elle n'envoie plus que la description et le nombre d'étapes.

= 2.15.1 =
* Images par l'IA : quand plusieurs IA ont été essayées sans succès, le message donne la raison de chacune (Cloudflare en premier), au lieu de la seule première erreur.
* Une IA d'images sans crédit ou sans facturation (OpenAI « no credits », Gemini gratuit…) passe en dernier pendant 12 heures : les images suivantes sont créées tout de suite par une autre (Cloudflare gratuit, par exemple).

= 2.15.0 =
* Images par l'IA gratuites : nouveau fournisseur Cloudflare Workers AI (FLUX.1 schnell). Un compte Cloudflare gratuit, sans carte bancaire, donne environ une centaine d'images par jour : identifiant du compte et jeton d'API à coller dans Réglages → IA → Images par l'IA (pas à pas indiqué). L'image, carrée, est recadrée au format choisi.
* Les fournisseurs payants (Google Gemini, OpenAI, OpenRouter) restent proposés, de meilleure qualité. En mode automatique, si Gemini refuse faute de facturation, l'image est créée avec Cloudflare et Gemini passe en dernier pendant 12 heures.
* Une image d'un autre fournisseur qui n'aurait pas les proportions demandées est elle aussi recadrée au centre.

= 2.14.2 =
* Correction : une erreur d'IA (image ou texte, par exemple « Google Gemini : facturation à activer ») n'est plus présentée comme un refus d'image par un réseau social ; le message de l'IA s'affiche tel quel.

= 2.14.1 =
* Créer une publication : la page, l'article ou le produit choisi reste marqué dans la liste (« ✓ choisi »).
* Nouvelle case « Créer aussi l'image avec l'IA » (à côté de « Rédiger avec l'IA ») : l'image est créée juste après les textes, d'après la description préparée par l'IA ; vous la voyez et pouvez la refaire avant d'ajouter à la file. La case est mémorisée.
* « Ajouter à la file » sans image alors qu'un réseau l'exige (Instagram, Pinterest…) : un message l'explique et ouvre le panneau de création d'image, au lieu d'enregistrer une publication qui échouerait.

= 2.14.0 =
* Images par l'IA : dans « Créer une publication », bouton « Créer l'image avec l'IA ». L'IA propose la description du visuel d'après la publication (l'assistant de rédaction la prépare aussi), vous choisissez le format (carré, portrait, Pinterest, story, paysage — choisi d'après les réseaux cochés) et le style (photo, mise en scène produit, illustration, graphique, 3D, aquarelle). Avec Google Gemini ou OpenRouter, l'IA peut partir de la photo d'un produit et créer le décor autour.
* Fournisseurs : Google Gemini (Nano Banana), OpenAI (GPT Image) ou OpenRouter, avec la clé déjà enregistrée ; réglage « Images par l'IA » dans Réglages → IA (fournisseur, modèle ; un modèle retiré est remplacé automatiquement par le suivant).
* L'image est rangée dans la médiathèque (JPEG), marquée « générée par l'IA » : la publication est signalée au public automatiquement (règlement européen sur l'IA).
* Formule gratuite : 10 images par l'IA par mois ; Pro : illimité. Les images sont facturées par le fournisseur, avec votre clé.

= 2.13.2 =
* Nouveau logo : il reprend le cadre arc-en-ciel de MAM-COM, avec son propre dessin et ses couleurs ; il s’affiche dans le menu d’administration et en tête de l’extension.

= 2.13.1 =
* Connexion Google : les messages d’aide ne parlent plus d’une application « en cours de validation » — Google a validé MyIASocial pour YouTube et Google Analytics.

= 2.13.0 =
* Visibilité IA (Pro) : les questions où aucune IA ne cite votre marque au dernier test partent dans la Vue d’ensemble MAM-COM, avec les noms recommandés à votre place ; My IAssistant propose d’en faire une page.
* Les sujets pour lesquels Copilot et Bing citent déjà le site deviennent des missions : « Préparer une publication » ou « Suivre cette question dans les IA » (test hebdomadaire).
* Cœur commun MAM-COM 1.4.1 : visibilité dans les IA (Google, Bing, assistants) partagée entre les extensions.

= 2.12.1 =
* MAM-COM IA passe par https://licences.mam-com.com/v1 (au lieu de myia.mam-com.com).

= 2.12.0 =
* Nouvelle IA « MAM-COM IA (incluse) » : fonctionne sans aucune clé à créer (licence active, ou jeton gratuit du site obtenu automatiquement), via myia.mam-com.com qui relaie vers plusieurs IA et passe à la suivante en cas de quota ou de panne. Ajoutée une fois à l’ordre des IA : en premier si aucune autre IA n’a de clé, sinon en dernier recours. Les messages ne sont pas conservés par MAM-COM.

= 2.11.1 =
* Erreurs d'IA mieux reconnues : « plus de crédit » (OpenAI) et « API non activée » (Mistral) mettent l'IA en pause 1 h avec un message clair ; une clé invalide est signalée comme telle ; une surcharge passagère (Z.ai gratuit) n'est plus prise pour un quota. Z.ai répond sans phase de réflexion, donc plus vite.

= 2.11.0 =
* Nouvelle IA gratuite Z.ai (GLM-4.7-Flash, sans carte bancaire) ; OpenRouter utilise par défaut ses modèles gratuits (openrouter/free) ; Mistral n'est plus présenté comme gratuit (son API demande « API Pay-as-you-go »).

= 2.10.0 =
* Dossier de conformité : chaque point non conforme ou à améliorer a un bouton « Corriger avec My IA Doctor » (et « Tout corriger ») qui ouvre une consultation préparée ; l’agent propose chaque correction, rien n’est appliqué sans votre accord, tout s’annule.
* Correction proposée par MyIASocial : les publications créées automatiquement restent en brouillon jusqu’à votre relecture.

= 2.9.0 =
* Dossier de conformité 2026 (Vue d’ensemble) : IA (AI Act, article 50), accessibilité (European Accessibility Act), allégations environnementales (directive 2024/825), données personnelles (RGPD) et informations obligatoires du site, vérifiés par toutes vos extensions MAM-COM et rassemblés dans un dossier daté, imprimable en PDF, avec son empreinte SHA-256 et, en formule Pro, un sceau daté par MAM-COM vérifiable en ligne. Aide à la conformité fondée sur des contrôles automatiques : ni audit complet, ni avis juridique.
* Vérifications propres à MyIASocial : relecture humaine des publications rédigées avec l’IA, contrôle des allégations environnementales avant publication.

= 2.8.0 =
* Vue d’ensemble : une baisse mesurée de l’empreinte du site par MyIAEcolo devient une publication sobre préparée en un clic, avec le chiffre vérifié tel quel. Avec MyIAEcolo installé, une publication qui contient une allégation environnementale interdite (« neutre en carbone »…) est arrêtée avant l’envoi.
* Un seul bilan par e-mail chaque lundi pour toutes vos extensions MAM-COM.

= 2.7.0 =
* Nouvelle page « Vue d’ensemble » : MyIASocial et vos autres extensions MAM-COM (My IAssistant, et bientôt My IA Doctor et MyIAEcolo) mettent leurs observations en commun. Une demande de vos visiteurs, un frein à l’achat ou une question repérés par l’assistant deviennent une publication préparée en un clic (en brouillon) ; les ventes venues des réseaux et du chat sont additionnées sans compter deux fois la même commande.

= 2.6.1 =
* TikTok : correction du panneau de publication (« The request parameter type is incorrect » à la lecture du compte).

= 2.6.0 =
* TikTok : nouveau choix « Envoyer dans mes brouillons TikTok » à côté de « Publier directement » ; le créateur reçoit une notification et termine la publication dans l’application TikTok (musique, confidentialité).

= 2.5.0 =
* LinkedIn : version d’API à jour (la version utilisée jusqu’ici a été retirée par LinkedIn) et publication sur un profil personnel par l’API « Share on LinkedIn » quand LinkedIn refuse l’API Posts.

= 2.4.0 =
* Clés d’IA partagées entre les extensions MAM-COM (MyIAssistant, MyIADoctor, MyIASocial, MyIAEcolo) installées sur le même site : dans la section IA des réglages, un encadré montre les clés de chaque extension (masquées) et permet d’importer les clés manquantes ou de copier les siennes vers les autres, en un clic. Les clés restent chiffrées par chaque extension.

= 2.3.0 =
* YouTube : choix de la visibilité des vidéos (publique, non répertoriée ou privée) dans Réglages → Publication et suivi.
* Connexion : quand un réseau refuse l’application elle-même, le message l’explique clairement au lieu d’annoncer une connexion expirée ; le relais indique à quelle étape la connexion a échoué.

= 2.2.0 =
* Nouveau : assistant « Bien démarrer ». Il s’ouvre à la première activation et enchaîne cinq étapes sur une seule page : connecter une IA gratuite (clé testée aussitôt), présenter sa marque (remplie par l’IA d’après le site, avec les réseaux conseillés), connecter ses réseaux en un clic (retour direct dans l’assistant), vérifier ses pages et comptes, et préparer sa première publication pour tous ses réseaux.
* Messages clairs : les erreurs des réseaux (application en attente de validation par Meta ou Google, autorisation manquante, connexion expirée, limite d’envois, image refusée…) sont expliquées en une phrase avec la marche à suivre ; le détail technique reste affiché pour le support.

= 2.1.0 =
* Nouveau (Pro) : Google Analytics et Search Console (Résultats → Site et Google). Un clic pour connecter son compte Google (lecture seule). Vous voyez ce que font vos visiteurs venus des réseaux (visites engagées, durée, événements clés, chiffre d’affaires, par réseau et par publication) comparés aux autres sources, ce que les gens tapent sur Google pour vous trouver, les recherches où vous êtes presque en tête (publication prête en un clic) et les questions posées.
* L’IA s’en sert partout : analyse croisée réseaux × site × Google, conseiller, bilan du lundi, campagnes, idées de publications, mots-clés du SEO social (vraies recherches Google) et questions de la Visibilité IA.

= 2.0.0 =
* Nouveau (Pro) : Visibilité IA. Quand un client demande conseil à ChatGPT, Gemini ou Claude, votre entreprise est-elle citée ? Chaque semaine, MyIASocial pose aux IA configurées les questions de vos clients (proposées par l’IA d’après votre site, vos mots-clés et les questions posées à My IAssistant), note si vous êtes cité et à quel rang, qui est recommandé à votre place, et propose les publications, FAQ et pages à ajouter. Publication préparée en un clic. Résultats dans Résultats → Visibilité IA.

= 1.9.0 =
* Nouveau (Pro) : Commentaire → message privé. Un mot-clé en commentaire sous une publication Facebook ou Instagram (ex. « MENU ») déclenche l’envoi d’un message privé avec un lien suivi et, au choix, un code promo WooCommerce (fixe ou unique à usage unique). L’IA peut aussi reconnaître la demande formulée autrement. Règles de Meta respectées : une réponse privée par commentaire, dans les 7 jours ; un seul message par personne et par publication. Relevé toutes les 5 minutes.
* Nouveau : Transparence IA (règlement européen sur l’IA, article 50). Mention « Contenu créé avec l’aide de l’IA » sur les textes de l’IA publiés sans relecture humaine (ou sur tous), toujours sur les images et vidéos générées par l’IA (étiquette native TikTok et YouTube), mention sur les réponses automatiques aux commentaires, et registre téléchargeable (qui a relu, quand, mention appliquée).
* Nouveau : SEO social. Mots-clés de recherche dans Marque et ton (proposés par l’IA d’après le site), note « Recherche » de chaque variante dans le Studio avec les points à améliorer, bouton « Optimiser pour la recherche » (texte, texte alternatif, phrase à dire et texte à l’écran pour les vidéos).
* Studio : texte alternatif de l’image (repris de la médiathèque), envoyé à Instagram, Pinterest, LinkedIn, Bluesky et Mastodon ; case « image ou vidéo générée par l’IA ».

= 1.8.0 =
* TikTok : nouveau panneau de publication dans le Studio, conforme aux règles de TikTok. Il affiche le compte TikTok utilisé et laisse choisir qui peut voir la publication (sans choix imposé), autoriser ou non les commentaires, le duo et le stitch (selon les réglages du compte), et déclarer un contenu commercial (« Votre marque » ou « Contenu de marque »), avec la mention d’accord sur la musique.
* TikTok : MyIASocial vérifie le compte juste avant chaque publication (confidentialités permises, durée maximale des vidéos, limite quotidienne) et envoie les grosses vidéos par morceaux.
* TikTok : lecture des statistiques des vidéos (autorisation video.list), après reconnexion du compte.
* Correctif : le garde-fou bloquait les publications TikTok avec une vidéo mais sans image.

= 1.7.2 =
* Réseaux : MyIASocial vérifie que le service de connexion en un clic répond avant d’afficher les boutons « Connecter ». S’il est indisponible, un message clair remplace la page « Introuvable » et les réseaux à connexion directe (Bluesky, Mastodon, Telegram, Discord) restent utilisables ; les réseaux pas encore ouverts affichent « Bientôt disponible ».

= 1.7.1 =
* Correctif : les onglets regroupés (Calendrier, Garde-fou, Validation client, Campagnes, Marque et ton, Langues, Performance et ROI…) affichaient « La page demandée n’existe pas ». Ils s’ouvrent de nouveau normalement.

= 1.7.0 =
* Partie « Analyser » simplifiée : Résultats, Liens et publicité, Équipe (6 entrées auparavant).
* Résultats regroupe en onglets Statistiques, Performance et ROI, Valeur client, avec en tête les chiffres des 30 derniers jours (personnes touchées, clics, ventes, chiffre d’affaires).
* Liens et publicité regroupe Liens suivis et Publicité.

= 1.6.0 =
* Partie « Créer » simplifiée : Créer une publication, Publications, Idées et campagnes (7 entrées auparavant).
* Publications regroupe en onglets la liste, le calendrier, le garde-fou et la validation client, avec en tête les brouillons à relire, les publications programmées, les échecs et celles que le garde-fou bloquera.
* Idées et campagnes regroupe les tendances (avec les questions des visiteurs) et les campagnes.

= 1.5.0 =
* Configuration plus simple : le menu « Configurer » ne compte plus que Réseaux, Réglages et Licence.
* Réglages regroupe, en onglets : Intelligence artificielle, Marque et ton, Publication et suivi, Langues, Boutique, Agence et rapports, Claude et ChatGPT ; l’état de la configuration (IA, comptes, marque, formule) s’affiche en haut, avec un lien vers ce qui reste à faire.
* Chaque onglet a son propre bouton Enregistrer, sans toucher aux réglages des autres onglets.

= 1.4.0 =
* IA : choisir une seule IA ou plusieurs dans l’ordre (relais automatique en cas de quota), classement par flèches, état de chaque IA (prête, en pause, clé à saisir).
* Liens suivis : l’IA propose les liens utiles d’après le site (bio de chaque réseau, QR code, signature e-mail, newsletter, fiche Google…), créés en un clic.
* Campagnes : l’IA propose des campagnes d’après le site, les produits, les temps forts et les résultats (dates, budget prudent, plan de publications), avec création des brouillons en option.

= 1.3.0 =
* Publicité : boost conseillé (publications qui marchent déjà, budget prudent), saisie de la dépense et effet mesuré sur les clics et les ventes.
* Tendances : tendances Google du jour, temps forts, questions des visiteurs (My IAssistant) et sujets sans page → publication préparée en un clic avec le bon produit.
* Ambassadeurs : classement mensuel à points, lien d’invitation avec validation, e-mail quand de nouvelles publications sont à partager.
* Espace client : page privée toujours à jour (chiffres, publications à venir, validations, rapports PDF).
* My IA Doctor : une page liée en panne ou lente, ou un client qui signale un problème en commentaire, lui est transmis.
* Langues : une langue par compte, traduction par l’IA vers les comptes des autres langues, lien vers la page traduite (Polylang, WPML).

= 1.2.0 =
* Garde-fou : chaque publication est vérifiée avant de partir (prix, promotion et stock réels WooCommerce, page liée publiée, longueur, mots interdits, loi Évin avec mention sanitaire ajoutée, partenariats, allégations) ; relecture par l’IA.
* Agents programmés : bilan du lundi, veille et idées (tendances Google), stock (ruptures, retours, surstock), contrôle de la veille. Ils préparent des brouillons, jamais de publication.
* Messagerie : commentaires et mentions Facebook, Instagram, Bluesky et Mastodon au même endroit, triés par l’IA avec une réponse fondée sur vos réponses validées ; alertes, réponse automatique et masquage du spam au choix.
* Catalogue boutique : flux WooCommerce pour Facebook et Instagram, Google Merchant Center et Pinterest ; ventes venues de ces boutiques comptées.
* Valeur client : ce que rapporte sur 12 mois un client selon le réseau qui l’a amené.

= 1.1.0 =
* Validation par le client : un lien à envoyer, sans compte WordPress ; le client valide ou demande une modification, rien n’est publié sans son accord.
* Rapport mensuel PDF à vos couleurs (logo, chiffres clés, réseaux, ventes, retour sur investissement), envoi automatique possible.
* Équipe : un lien personnel par collaborateur pour relayer les publications ; clics et ventes de chacun.
* Pilotage depuis Claude et ChatGPT (connecteur MCP) : lecture, brouillons ou programmation.
* Agences : votre propre serveur de connexion des réseaux.

= 1.0.0 =
* Première version : rédaction IA depuis le site, publication et programmation sur 13 réseaux, calendrier avec temps forts commerciaux, liens suivis, ventes et contacts attribués, coût et retour sur investissement, score des publications, statistiques, conseiller IA commercial avec mesure de l’effet des actions, campagnes, rapport hebdomadaire, formule gratuite et Pro par clé de licence.
