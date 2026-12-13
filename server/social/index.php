<?php
/**
 * MyIASocial — relais de connexion des réseaux sociaux (licences.mam-com.com/social).
 *
 * Le relais détient les identifiants des applications (Meta, LinkedIn, Google…)
 * pour que chaque site WordPress puisse se connecter sans créer sa propre
 * application. Il ne conserve AUCUN jeton : ceux-ci transitent chiffrés
 * 10 minutes au plus, puis sont remis au site qui les garde chiffrés chez lui.
 *
 * Points d'entrée :
 *   GET  /connect?network&state&sid&site&return&key&v&lang  → redirection vers le réseau
 *   GET  /callback/{reseau}?code&state                       → retour du réseau, renvoi vers le site
 *   POST /token    {code, secret, network, site}             → comptes et jetons (une seule fois)
 *   POST /refresh  {network, refresh_token, secret, site}    → nouveaux jetons
 *   GET  /media?u&s&sid                                      → image/vidéo du site servie à TikTok
 *   GET  /status                                             → réseaux disponibles
 */

define( 'MYIAS_RELAY', '1.3.0' );

require __DIR__ . '/lib/relay.php';
require __DIR__ . '/lib/providers.php';

$cfg_file = __DIR__ . '/config.php';
if ( ! is_file( $cfg_file ) ) {
	Relay::$cfg = array( 'store_key' => '' );
	Relay::fail( 'Relais non configuré (config.php manquant).', 503 );
}
Relay::$cfg = (array) require $cfg_file;
Relay::gc();

$path  = (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
$base  = rtrim( (string) parse_url( (string) Relay::cfg( 'base_url' ), PHP_URL_PATH ), '/' );
$route = trim( 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path, '/' );
$route = preg_replace( '#^index\.php/?#', '', $route );
$verb  = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/** Application configurée pour un réseau, ou null. */
function myias_app( $network ) {
	$a = Relay::cfg( $network );
	// Google Analytics et Search Console : même client OAuth que Google, sauf réglage dédié.
	if ( 'analytics' === $network && ( ! is_array( $a ) || empty( $a['client_id'] ) ) ) {
		$a = Relay::cfg( 'google' );
	}
	return is_array( $a ) && ! empty( $a['client_id'] ) && ! empty( $a['client_secret'] ) ? $a : null;
}

/** Adresse de retour déclarée chez le réseau (Analytics réutilise celle de Google). */
function myias_callback( $network ) {
	return 'analytics' === $network ? 'google' : $network;
}

function myias_redirect_uri( $network ) {
	return rtrim( (string) Relay::cfg( 'base_url' ), '/' ) . '/callback/' . myias_callback( $network );
}

/** Corps JSON d'une requête POST du plugin. */
function myias_body() {
	$b = json_decode( (string) file_get_contents( 'php://input' ), true );
	return is_array( $b ) ? $b : array();
}

/** Contrôle du secret du site : son empreinte doit correspondre à celle déclarée. */
function myias_check_secret( $secret, $sid ) {
	return is_string( $secret ) && strlen( $secret ) >= 32 && hash_equals( (string) $sid, hash( 'sha256', $secret ) );
}

try {
	switch ( true ) {

		/* ---------------------------------------------------------------- Statut */
		case 'status' === $route || '' === $route:
			$on = array();
			foreach ( Providers::ids() as $n ) {
				$on[ $n ] = null !== myias_app( $n );
			}
			Relay::json( array( 'ok' => true, 'version' => MYIAS_RELAY, 'networks' => $on ) );
			break;

		/* ---------------------------------------------------------------- Diagnostic Google */
		// Vérifie que les identifiants Google du relais sont acceptés par Google, sans rien révéler :
		// « invalid_grant » = identifiants corrects (seul le code de test est faux), « invalid_client » = mauvais secret.
		case 'diag' === $route:
			// Désactivé sauf si config.php contient 'diag' => true (à remettre à false après usage).
			if ( true !== Relay::cfg( 'diag', false ) ) {
				Relay::fail( 'Point d’entrée inconnu.', 404 );
			}
			Relay::throttle( 'diag' );
			$out = array();
			foreach ( array( 'google', 'youtube', 'analytics' ) as $n ) {
				$app = myias_app( $n );
				if ( ! $app ) {
					$out[ $n ] = 'non configuré';
					continue;
				}
				$r         = Relay::http( 'POST', Providers::GTOKEN, array( 'grant_type' => 'authorization_code', 'code' => 'diagnostic', 'redirect_uri' => myias_redirect_uri( $n ), 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'] ) );
				$err       = is_array( $r['json'] ) ? (string) ( $r['json']['error'] ?? '' ) : '';
				$out[ $n ] = array(
					'verdict'      => 'invalid_grant' === $err ? 'identifiants acceptés par Google' : ( 'invalid_client' === $err ? 'SECRET OU ID REFUSÉ par Google' : 'réponse inattendue' ),
					'google'       => $r['code'] . ' ' . $err,
					'id_length'    => strlen( (string) $app['client_id'] ),
					'secret_length'=> strlen( (string) $app['client_secret'] ),
					'secret_end'   => substr( (string) $app['client_secret'], -4 ),
					'spaces'       => (bool) preg_match( '/\s/', $app['client_id'] . $app['client_secret'] ),
				);
			}
			Relay::json( array( 'ok' => true, 'diag' => $out, 'php' => PHP_VERSION, 'config_mtime' => gmdate( 'c', (int) filemtime( $cfg_file ) ) ) );
			break;

		/* ---------------------------------------------------------------- Départ */
		case 'connect' === $route:
			Relay::throttle( 'connect' );
			$network = (string) ( $_GET['network'] ?? '' );
			$state   = (string) ( $_GET['state'] ?? '' );
			$sid     = strtolower( (string) ( $_GET['sid'] ?? '' ) );
			$site    = (string) ( $_GET['site'] ?? '' );
			$return  = (string) ( $_GET['return'] ?? '' );
			if ( ! in_array( $network, Providers::ids(), true ) ) {
				Relay::page( 'Réseau inconnu', 'Ce réseau n’est pas pris en charge par le relais MyIASocial.' );
			}
			if ( ! preg_match( '/^[A-Za-z0-9]{8,64}$/', $state ) || ! preg_match( '/^[0-9a-f]{64}$/', $sid ) ) {
				Relay::page( 'Demande invalide', 'Paramètres de connexion incomplets. Relancez la connexion depuis votre site.' );
			}
			// Le retour doit pointer vers le site qui demande la connexion.
			$rh = Relay::host( $return );
			if ( ! $rh || $rh !== Relay::host( $site ) || ! preg_match( '#^https?://#i', $return ) ) {
				Relay::page( 'Adresse de retour refusée', 'L’adresse de retour ne correspond pas au site.' );
			}
			$app = myias_app( $network );
			if ( ! $app ) {
				Relay::redirect( Relay::add_query( $return, array( 'state' => $state, 'error' => 'Connexion à ce réseau indisponible pour le moment.' ) ) );
			}
			$nonce    = Relay::token( 24 );
			$verifier = Providers::pkce( $network ) ? Relay::token( 48 ) : '';
			Relay::put(
				'pending',
				$nonce,
				array(
					'network'  => $network,
					'state'    => $state,
					'sid'      => $sid,
					'site'     => $site,
					'return'   => $return,
					'verifier' => $verifier,
					'key'      => substr( (string) ( $_GET['key'] ?? '' ), 0, 80 ),
					'v'        => substr( (string) ( $_GET['v'] ?? '' ), 0, 20 ),
				),
				1800
			);
			$challenge = $verifier ? rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ) : '';
			Relay::redirect( Providers::authorize( $network, $app, myias_redirect_uri( $network ), $nonce, $challenge ) );
			break;

		/* ---------------------------------------------------------------- Retour du réseau */
		case (bool) preg_match( '#^callback/([a-z]+)$#', $route, $m ):
			$nonce   = (string) ( $_GET['state'] ?? '' );
			$p       = '' !== $nonce ? Relay::take( 'pending', $nonce ) : null;
			$network = $p ? (string) $p['network'] : '';
			if ( ! $p || myias_callback( $network ) !== $m[1] ) {
				Relay::page( 'Connexion expirée', 'Cette connexion a expiré ou a déjà été utilisée. Relancez-la depuis votre site.' );
			}
			$back = function ( array $args ) use ( $p ) {
				Relay::redirect( Relay::add_query( $p['return'], array( 'state' => $p['state'] ) + $args ) );
			};
			if ( ! empty( $_GET['error'] ) || empty( $_GET['code'] ) ) {
				$why = (string) ( $_GET['error_description'] ?? ( $_GET['error_reason'] ?? ( $_GET['error'] ?? '' ) ) );
				$back( array( 'error' => 'Connexion annulée' . ( $why ? ' (' . substr( $why, 0, 160 ) . ')' : '' ) . '.' ) );
			}
			$app = myias_app( $network );
			$step = 'échange du jeton';
			try {
				$tokens   = Providers::exchange( $network, $app, (string) $_GET['code'], myias_redirect_uri( $network ), (string) $p['verifier'] );
				$step     = 'lecture des comptes';
				$accounts = Providers::accounts( $network, $app, $tokens );
			} catch ( RuntimeException $e ) {
				$back( array( 'error' => mb_substr( '[' . $step . '] ' . $e->getMessage(), 0, 300 ) ) );
			}
			if ( ! $accounts ) {
				$hint = array(
					'facebook'  => 'Aucune page Facebook trouvée : vous devez être administrateur d’une page.',
					'instagram' => 'Aucun compte Instagram professionnel relié à une page Facebook n’a été trouvé.',
					'google'    => 'Aucun établissement Google trouvé sur ce compte.',
					'youtube'   => 'Aucune chaîne YouTube sur ce compte.',
					'analytics' => 'Aucune propriété Google Analytics 4 ni aucun site Search Console sur ce compte.',
				);
				$back( array( 'error' => $hint[ $network ] ?? 'Aucun compte trouvé.' ) );
			}
			$code = Relay::token( 32 );
			Relay::put( 'codes', $code, array( 'network' => $network, 'sid' => $p['sid'], 'site' => $p['site'], 'accounts' => $accounts ), 600 );
			$back( array( 'code' => $code ) );
			break;

		/* ---------------------------------------------------------------- Remise des jetons */
		case 'token' === $route && 'POST' === $verb:
			$b    = myias_body();
			$code = (string) ( $b['code'] ?? '' );
			$c    = '' !== $code ? Relay::get( 'codes', $code ) : null;
			if ( ! $c ) {
				Relay::fail( 'Code de connexion expiré ou déjà utilisé : recommencez la connexion.', 410 );
			}
			if ( ! myias_check_secret( $b['secret'] ?? '', $c['sid'] ) || ( $b['network'] ?? '' ) !== $c['network'] ) {
				Relay::fail( 'Ce code n’appartient pas à ce site.', 403 );
			}
			Relay::take( 'codes', $code );
			// Le site est désormais connu du relais (pour les médias TikTok).
			Relay::put( 'sites', $c['sid'], array( 'host' => Relay::host( $c['site'] ), 'media_key' => hash_hmac( 'sha256', 'media', (string) $b['secret'] ), 'seen' => time() ), 0 );
			Relay::json( array( 'ok' => true, 'accounts' => $c['accounts'] ) );
			break;

		/* ---------------------------------------------------------------- Rafraîchissement */
		case 'refresh' === $route && 'POST' === $verb:
			$b       = myias_body();
			$network = (string) ( $b['network'] ?? '' );
			$secret  = (string) ( $b['secret'] ?? '' );
			// Le site doit être enregistré (connexion déjà faite via le relais).
			$site = strlen( $secret ) >= 32 ? Relay::get( 'sites', hash( 'sha256', $secret ) ) : null;
			if ( ! $site ) {
				Relay::fail( 'Site inconnu du relais : reconnectez le compte.', 403 );
			}
			if ( ! Providers::can_refresh( $network ) || empty( $b['refresh_token'] ) ) {
				Relay::fail( 'Ce réseau ne se rafraîchit pas : reconnectez le compte.' );
			}
			$app = myias_app( $network );
			if ( ! $app ) {
				Relay::fail( 'Connexion à ce réseau indisponible pour le moment.', 503 );
			}
			Relay::json( array( 'ok' => true, 'tokens' => Providers::refresh( $network, $app, (string) $b['refresh_token'] ) ) );
			break;

		/* ---------------------------------------------------------------- Médias pour TikTok */
		case 'media' === $route:
			$u    = (string) ( $_GET['u'] ?? '' );
			$sid  = strtolower( (string) ( $_GET['sid'] ?? '' ) );
			$site = preg_match( '/^[0-9a-f]{64}$/', $sid ) ? Relay::get( 'sites', $sid ) : null;
			if ( ! $site || ! hash_equals( hash_hmac( 'sha256', $u, $site['media_key'] ), (string) ( $_GET['s'] ?? '' ) ) ) {
				http_response_code( 403 );
				exit;
			}
			$host = Relay::host( $u );
			$ip   = $host === $site['host'] && preg_match( '#^https?://#i', $u ) ? Relay::public_ip( $host ) : '';
			if ( ! $ip ) {
				http_response_code( 403 );
				exit;
			}
			$port = (int) ( parse_url( $u, PHP_URL_PORT ) ?: ( 0 === stripos( $u, 'https' ) ? 443 : 80 ) );
			$max  = (int) Relay::cfg( 'media_max', 300 * 1024 * 1024 );
			$sent = 0;
			$ok   = false;
			$ch   = curl_init( $u );
			curl_setopt_array(
				$ch,
				array(
					CURLOPT_RESOLVE        => array( $host . ':' . $port . ':' . $ip ),
					CURLOPT_FOLLOWLOCATION => false,
					CURLOPT_TIMEOUT        => 300,
					CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
					CURLOPT_HEADERFUNCTION => function ( $ch, $line ) use ( &$ok ) {
						if ( preg_match( '#^Content-Type:\s*((image|video)/[\w.+-]+)#i', $line, $t ) ) {
							$ok = true;
							header( 'Content-Type: ' . $t[1] );
						} elseif ( preg_match( '#^Content-Length:\s*(\d+)#i', $line, $t ) ) {
							header( 'Content-Length: ' . $t[1] );
						}
						return strlen( $line );
					},
					CURLOPT_WRITEFUNCTION  => function ( $ch, $data ) use ( &$ok, &$sent, $max ) {
						if ( ! $ok || 200 !== (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ) ) {
							return 0; // pas un média : on coupe
						}
						$sent += strlen( $data );
						if ( $sent > $max ) {
							return 0;
						}
						echo $data; // phpcs:ignore
						return strlen( $data );
					},
				)
			);
			header( 'Cache-Control: public, max-age=3600' );
			curl_exec( $ch );
			if ( ! $ok && ! headers_sent() ) {
				header_remove( 'Content-Length' );
				http_response_code( 404 );
			}
			curl_close( $ch );
			exit;

		default:
			Relay::fail( 'Point d’entrée inconnu.', 404 );
	}
} catch ( RuntimeException $e ) {
	Relay::fail( $e->getMessage(), 502 );
}
