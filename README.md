# MyIASocial

Extension WordPress de communication et de marketing sur les réseaux sociaux, avec l’IA, reliée au site : rédaction depuis les articles et produits, calendrier et programmation, statistiques, clics et ventes attribués à chaque publication, coût et retour sur investissement, conseiller IA commercial.

Gratuite sans clé ; une clé de licence (licences.mam-com.com) débloque la formule Pro. Éditeur : Mathieu Moe / MAM-COM — https://mam-com.com

## Contenu du dépôt

| Dossier | Rôle |
|---|---|
| `myiasocial.php`, `includes/`, `assets/` | L’extension. |
| `includes/networks/` | Un fichier par famille de réseaux (Meta, LinkedIn/Google/YouTube, Pinterest/X/TikTok, réseaux ouverts). |
| `server/social/` | Relais OAuth à installer sur licences.mam-com.com — voir [server/social/README.md](server/social/README.md). Jamais livré dans l’extension. |
| `tools/build.py` | Construit `dist/myiasocial-X.Y.Z.zip`, `dist/myiasocial.zip` et `dist/myiasocial-relay-X.Y.Z.zip`. |
| `docs/` | Documentation et workflow de publication. |

## Architecture

- **Publications** (`wp_myias_posts`) : une ligne par compte, regroupées par `group_key`. Le cron `myias_tick` (5 min) publie ce qui est dû, avec nouvelles tentatives (10 min puis 1 h) et alerte e-mail.
- **Comptes** (`wp_myias_accounts`) : jetons chiffrés AES-256-GCM avec une clé propre au site. Rafraîchissement via le relais 10 minutes avant expiration.
- **Liens suivis** (`/go/CODE`) : clic compté (empreinte anonyme), cookie signé `myias_src`, UTM ajoutés ; commandes WooCommerce et formulaires rattachés à la publication d’origine. Conversion personnalisée : `do_action( 'myias_conversion', 'lead', 0 )`.
- **Mesures** (`wp_myias_metrics`) : synchronisation horaire des statistiques des réseaux (Pro), score 0-100 par percentiles (engagement 40 %, clics 30 %, valeur 30 %).
- **Conseiller** (`wp_myias_actions`) : synthèse des 30 derniers jours + temps forts commerciaux → plan d’actions JSON ; effet mesuré 14 jours après le lancement.
- **API REST** : espace `myiasocial/v1` (réservé aux administrateurs).

## Filtres et constantes

- `MYIAS_RELAY_SERVER` : autre adresse de relais (tests).
- `myias_api_url` : réécrit les adresses des API des réseaux (tests).
- `myias_pro` : force la formule (tests).

## Publier une version

1. Mettre la même version dans l’en-tête et `MYIAS_VERSION` de `myiasocial.php`, `Stable tag` et une section `= X.Y.Z =` dans `readme.txt`, et `CHANGELOG.md`.
2. `python tools/build.py` (contrôle des versions et des secrets).
3. `git tag vX.Y.Z` puis `git push origin vX.Y.Z` : le workflow crée la release GitHub et envoie le paquet au serveur de licences (secret `LICENCE_RELEASE_SECRET`, variable `LICENCE_SERVER`).
