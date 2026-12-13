# Relais de connexion MyIASocial (licences.mam-com.com/social)

Le relais permet à chaque site WordPress de connecter Facebook, Instagram, Threads, LinkedIn, Google Business Profile, YouTube, Pinterest, X et TikTok **sans créer sa propre application** : il détient les identifiants des applications MAM-COM, fait l’échange OAuth puis remet les jetons au site.

Il ne conserve **aucun jeton** : ceux-ci restent chiffrés 10 minutes au plus dans `data/codes`, puis sont effacés dès que le site les a récupérés. Le site les garde ensuite chiffrés chez lui.

## Installation sur le serveur de licences

1. Construire le paquet : `python tools/build.py` → `dist/myiasocial-relay-X.Y.Z.zip`.
2. Décompresser le dossier `social/` dans la racine web du serveur de licences, pour obtenir `https://licences.mam-com.com/social/`.
3. Copier `config.sample.php` en `config.php` **sur le serveur uniquement**, puis le remplir :
   - `store_key` : `php -r "echo bin2hex(random_bytes(32));"`
   - `data_dir` : de préférence un dossier hors de la racine web, inscriptible par PHP (sinon `data/`, protégé par son `.htaccess`).
   - les `client_id` / `client_secret` de chaque réseau (voir plus bas).
4. Vérifier : `https://licences.mam-com.com/social/status` répond `{"ok":true,…}` avec la liste des réseaux disponibles.

Prérequis : PHP 7.4 ou plus avec curl et openssl, Apache avec mod_rewrite (le `.htaccess` fourni envoie tout vers `index.php` et bloque `config.php`, `lib/` et `data/`).

Si le serveur de licences a son propre routeur (front controller), il suffit d’y faire suivre les adresses `/social/*` vers `social/index.php` : celui-ci lit lui-même le chemin à partir de `base_url`.

## Adresses de retour à déclarer chez chaque réseau

`https://licences.mam-com.com/social/callback/{réseau}` :

| Réseau | Console | Adresse de retour | Autorisations demandées |
|---|---|---|---|
| Facebook | developers.facebook.com (application « Entreprise », Facebook Login for Business) | …/callback/facebook | pages_show_list, pages_read_engagement, pages_manage_posts, read_insights, business_management |
| Instagram | même application Meta | …/callback/instagram | instagram_basic, instagram_content_publish, instagram_manage_insights + pages_show_list, pages_read_engagement, business_management |
| Threads | cas d’usage « Threads API » | …/callback/threads | threads_basic, threads_content_publish, threads_manage_insights |
| LinkedIn | linkedin.com/developers (application rattachée à une page entreprise, vérifiée par son admin ; produits « Share on LinkedIn » + « Sign In with LinkedIn using OpenID Connect ») | …/callback/linkedin | openid, profile, w_member_social (profil personnel). Pages entreprise : la Community Management API doit être seule sur une application dédiée et vérifiée par LinkedIn — laisser `'pages' => false` |
| Google Business Profile | console.cloud.google.com (client OAuth « Web ») | …/callback/google | business.manage (accès à l’API à demander à Google) |
| YouTube | même projet Google | …/callback/youtube | youtube.upload, youtube.readonly |
| Pinterest | developers.pinterest.com | …/callback/pinterest | boards:read, pins:read, pins:write, user_accounts:read |
| X | developer.x.com (OAuth 2.0, client confidentiel, PKCE) | …/callback/x | tweet.read, tweet.write, users.read, media.write, offline.access |
| TikTok | developers.tiktok.com | …/callback/tiktok | user.info.basic, user.info.profile, user.info.stats, video.publish, video.upload ; déclarer le domaine `licences.mam-com.com` (préfixe d’URL vérifié pour PULL_FROM_URL) |

Chaque réseau exige une revue de l’application (Meta, TikTok, Google, LinkedIn pour les pages) avant de servir d’autres comptes que les vôtres. Tant qu’un réseau n’a pas d’identifiants dans `config.php`, le plugin affiche « Connexion à ce réseau indisponible pour le moment ».

## Points d’entrée

| Méthode | Adresse | Rôle |
|---|---|---|
| GET | `/connect?network&state&sid&site&return&key&v&lang` | Départ depuis le plugin : redirige vers le réseau. `return` doit être sur le même hôte que `site`. |
| GET | `/callback/{réseau}?code&state` | Retour du réseau : échange le code, liste les comptes, renvoie vers le site avec un code à usage unique. |
| POST | `/token` `{code, secret, network, site}` | Le site récupère ses comptes et jetons. Refusé si `sha256(secret)` ≠ `sid` donné au départ. |
| POST | `/refresh` `{network, refresh_token, secret, site}` | Nouveaux jetons (Threads, LinkedIn, Google, YouTube, Pinterest, X, TikTok). Réservé aux sites déjà connectés. |
| GET | `/media?u&s&sid` | Sert à TikTok une image ou vidéo du site (domaine vérifié). Signature HMAC, même hôte que le site, adresses privées refusées, taille limitée. |
| GET | `/status` | Réseaux configurés. |

## Sécurité

- `config.php` et `data/` ne doivent **jamais** être commités (exclus par le `.gitignore`).
- Le secret du site ne quitte le site que lors de l’échange `/token` ou `/refresh` (HTTPS) ; le relais n’en garde qu’une clé dérivée pour vérifier les médias.
- Limite de connexions par IP et par heure (`rate_limit`).
- Nettoyage automatique des fichiers temporaires expirés.
