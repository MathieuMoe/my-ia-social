# Journal des versions — MyIASocial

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
