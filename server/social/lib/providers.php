<?php
/**
 * MyIASocial — connexion OAuth de chaque réseau côté relais.
 *
 * Chaque réseau fournit :
 *  - authorize( $app, $redirect, $state, $challenge ) : adresse d'autorisation ;
 *  - exchange( $app, $code, $redirect, $verifier )    : jetons de l'utilisateur ;
 *  - accounts( $app, $tokens )                          : comptes publiables, au format du plugin
 *    (kind, name, remote_id, avatar, followers, tokens, data) ;
 *  - refresh( $app, $refresh_token )                    : nouveaux jetons (facultatif).
 */

defined( 'MYIAS_RELAY' ) || exit;

final class Providers {

	const GRAPH   = 'https://graph.facebook.com/v21.0/';
	const LI_VER  = '202611'; // version d'API LinkedIn (AAAAMM), retirée ~1 an après sa sortie ; surcharge : 'version' dans la config linkedin
	const GOOGLE  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const GTOKEN  = 'https://oauth2.googleapis.com/token';

	/** Réseaux pris en charge par le relais. */
	public static function ids() {
		return array( 'facebook', 'instagram', 'threads', 'linkedin', 'google', 'youtube', 'pinterest', 'x', 'tiktok', 'analytics' );
	}

	/** Le réseau utilise PKCE (code_verifier). */
	public static function pkce( $network ) {
		return 'x' === $network;
	}

	public static function can_refresh( $network ) {
		return in_array( $network, array( 'threads', 'linkedin', 'google', 'youtube', 'pinterest', 'x', 'tiktok', 'analytics' ), true );
	}

	/* ================================================================ Autorisation */

	public static function authorize( $network, array $app, $redirect, $state, $challenge = '' ) {
		$q = function ( $base, array $args ) {
			return $base . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		};
		switch ( $network ) {
			case 'facebook':
			case 'instagram':
				$scopes = array( 'pages_show_list', 'pages_read_engagement', 'business_management' );
				$scopes = 'facebook' === $network
					? array_merge( $scopes, array( 'pages_manage_posts', 'read_insights', 'pages_read_user_content', 'pages_manage_engagement', 'pages_messaging' ) )
					: array_merge( $scopes, array( 'instagram_basic', 'instagram_content_publish', 'instagram_manage_insights', 'instagram_manage_comments', 'instagram_manage_messages' ) );
				$args = array( 'client_id' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'response_type' => 'code' );
				// Facebook Login for Business : une « configuration » (config_id)
				// remplace la liste des autorisations ; sinon, scope classique.
				if ( ! empty( $app['config_id'] ) ) {
					$args['config_id']                     = $app['config_id'];
					$args['override_default_response_type'] = 'true';
				} else {
					$args['scope'] = implode( ',', $scopes );
				}
				return $q( 'https://www.facebook.com/v21.0/dialog/oauth', $args );
			case 'threads':
				return $q( 'https://threads.net/oauth/authorize', array( 'client_id' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'response_type' => 'code', 'scope' => 'threads_basic,threads_content_publish,threads_manage_insights' ) );
			case 'linkedin':
				$scopes = array( 'openid', 'profile', 'w_member_social' );
				if ( ! empty( $app['pages'] ) ) {
					$scopes = array_merge( $scopes, array( 'r_organization_social', 'w_organization_social', 'rw_organization_admin' ) );
				}
				return $q( 'https://www.linkedin.com/oauth/v2/authorization', array( 'response_type' => 'code', 'client_id' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'scope' => implode( ' ', $scopes ) ) );
			case 'google':
			case 'youtube':
			case 'analytics':
				$scopes = array(
					'google'    => 'https://www.googleapis.com/auth/business.manage',
					'youtube'   => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly',
					// Lecture seule : statistiques Google Analytics 4 et Search Console.
					'analytics' => 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly',
				);
				$scope  = $scopes[ $network ];
				return $q( self::GOOGLE, array( 'client_id' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'response_type' => 'code', 'scope' => $scope, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true' ) );
			case 'pinterest':
				return $q( 'https://www.pinterest.com/oauth/', array( 'client_id' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'response_type' => 'code', 'scope' => 'boards:read,pins:read,pins:write,user_accounts:read' ) );
			case 'x':
				return $q( 'https://x.com/i/oauth2/authorize', array( 'response_type' => 'code', 'client_id' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'scope' => 'tweet.read tweet.write users.read media.write offline.access', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256' ) );
			case 'tiktok':
				return $q( 'https://www.tiktok.com/v2/auth/authorize/', array( 'client_key' => $app['client_id'], 'redirect_uri' => $redirect, 'state' => $state, 'response_type' => 'code', 'scope' => 'user.info.basic,user.info.profile,user.info.stats,video.list,video.publish,video.upload' ) );
		}
		throw new RuntimeException( 'Réseau non pris en charge.' );
	}

	/* ================================================================ Échange du code */

	public static function exchange( $network, array $app, $code, $redirect, $verifier = '' ) {
		switch ( $network ) {
			case 'facebook':
			case 'instagram':
				$t = Relay::api( 'GET', self::GRAPH . 'oauth/access_token?' . http_build_query( array( 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'], 'redirect_uri' => $redirect, 'code' => $code ) ) );
				// Jeton longue durée : les jetons de page qui en découlent n'expirent pas.
				$l = Relay::api( 'GET', self::GRAPH . 'oauth/access_token?' . http_build_query( array( 'grant_type' => 'fb_exchange_token', 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'], 'fb_exchange_token' => $t['access_token'] ) ) );
				return array( 'access_token' => $l['access_token'] );
			case 'threads':
				$t = Relay::api( 'POST', 'https://graph.threads.net/oauth/access_token', array( 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'], 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect, 'code' => $code ) );
				$l = Relay::api( 'GET', 'https://graph.threads.net/access_token?' . http_build_query( array( 'grant_type' => 'th_exchange_token', 'client_secret' => $app['client_secret'], 'access_token' => $t['access_token'] ) ) );
				return self::norm( array( 'access_token' => $l['access_token'], 'refresh_token' => $l['access_token'], 'expires_in' => $l['expires_in'] ?? 5184000 ) );
			case 'linkedin':
				return self::norm( Relay::api( 'POST', 'https://www.linkedin.com/oauth/v2/accessToken', array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'] ) ) );
			case 'google':
			case 'youtube':
			case 'analytics':
				return self::norm( Relay::api( 'POST', self::GTOKEN, array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'] ) ) );
			case 'pinterest':
				return self::norm( Relay::api( 'POST', 'https://api.pinterest.com/v5/oauth/token', array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect ), array( Relay::basic( $app['client_id'], $app['client_secret'] ) ) ) );
			case 'x':
				return self::norm( Relay::api( 'POST', 'https://api.x.com/2/oauth2/token', array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'code_verifier' => $verifier, 'client_id' => $app['client_id'] ), array( Relay::basic( $app['client_id'], $app['client_secret'] ) ) ) );
			case 'tiktok':
				$t = Relay::api( 'POST', 'https://open.tiktokapis.com/v2/oauth/token/', array( 'client_key' => $app['client_id'], 'client_secret' => $app['client_secret'], 'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirect ) );
				if ( empty( $t['access_token'] ) ) {
					throw new RuntimeException( 'TikTok : ' . ( $t['error_description'] ?? 'autorisation refusée' ) );
				}
				return self::norm( $t ) + array( 'open_id' => (string) ( $t['open_id'] ?? '' ) );
		}
		throw new RuntimeException( 'Réseau non pris en charge.' );
	}

	/** Jetons au format du plugin : access_token, refresh_token, expires_at. */
	private static function norm( array $t ) {
		if ( empty( $t['access_token'] ) ) {
			throw new RuntimeException( 'Aucun jeton reçu du réseau.' );
		}
		$out = array( 'access_token' => (string) $t['access_token'] );
		if ( ! empty( $t['refresh_token'] ) ) {
			$out['refresh_token'] = (string) $t['refresh_token'];
		}
		if ( ! empty( $t['expires_in'] ) ) {
			$out['expires_at'] = time() + (int) $t['expires_in'];
		}
		return $out;
	}

	/* ================================================================ Comptes publiables */

	public static function accounts( $network, array $app, array $tok ) {
		$at   = $tok['access_token'];
		$bear = array( 'Authorization: Bearer ' . $at );
		$out  = array();
		switch ( $network ) {
			case 'facebook':
			case 'instagram':
				$url = self::GRAPH . 'me/accounts?' . http_build_query( array( 'limit' => 100, 'fields' => 'id,name,access_token,fan_count,followers_count,picture{url},instagram_business_account{id,username,name,profile_picture_url,followers_count}', 'access_token' => $at ) );
				$r   = Relay::api( 'GET', $url );
				foreach ( (array) ( $r['data'] ?? array() ) as $p ) {
					if ( 'facebook' === $network ) {
						$out[] = array( 'kind' => 'page', 'name' => (string) $p['name'], 'remote_id' => (string) $p['id'], 'avatar' => (string) ( $p['picture']['data']['url'] ?? '' ), 'followers' => (int) ( $p['followers_count'] ?? ( $p['fan_count'] ?? -1 ) ), 'tokens' => array( 'access_token' => (string) $p['access_token'] ), 'data' => array() );
					} elseif ( ! empty( $p['instagram_business_account']['id'] ) ) {
						$ig    = $p['instagram_business_account'];
						$out[] = array( 'kind' => 'business', 'name' => '@' . ( $ig['username'] ?? $p['name'] ), 'remote_id' => (string) $ig['id'], 'avatar' => (string) ( $ig['profile_picture_url'] ?? '' ), 'followers' => (int) ( $ig['followers_count'] ?? -1 ), 'tokens' => array( 'access_token' => (string) $p['access_token'] ), 'data' => array( 'page_id' => (string) $p['id'], 'username' => (string) ( $ig['username'] ?? '' ) ) );
					}
				}
				return $out;
			case 'threads':
				$me = Relay::api( 'GET', 'https://graph.threads.net/v1.0/me?' . http_build_query( array( 'fields' => 'id,username,threads_profile_picture_url', 'access_token' => $at ) ) );
				return array( array( 'kind' => 'profile', 'name' => '@' . ( $me['username'] ?? '' ), 'remote_id' => (string) $me['id'], 'avatar' => (string) ( $me['threads_profile_picture_url'] ?? '' ), 'followers' => -1, 'tokens' => $tok, 'data' => array( 'username' => (string) ( $me['username'] ?? '' ) ) ) );
			case 'linkedin':
				$me    = Relay::api( 'GET', 'https://api.linkedin.com/v2/userinfo', null, $bear );
				$out[] = array( 'kind' => 'person', 'name' => (string) ( $me['name'] ?? 'LinkedIn' ), 'remote_id' => (string) $me['sub'], 'avatar' => (string) ( $me['picture'] ?? '' ), 'followers' => -1, 'tokens' => $tok, 'data' => array() );
				if ( ! empty( $app['pages'] ) ) {
					$h = array_merge( $bear, array( 'LinkedIn-Version: ' . ( preg_match( '/^\d{6}$/', (string) ( $app['version'] ?? '' ) ) ? $app['version'] : self::LI_VER ), 'X-Restli-Protocol-Version: 2.0.0' ) );
					$r = Relay::http( 'GET', 'https://api.linkedin.com/rest/organizationAcls?q=roleAssignee&role=ADMINISTRATOR&state=APPROVED', null, $h );
					foreach ( (array) ( $r['json']['elements'] ?? array() ) as $e ) {
						$id = (string) preg_replace( '/^urn:li:organization:/', '', (string) ( $e['organization'] ?? '' ) );
						if ( '' === $id ) {
							continue;
						}
						$o     = Relay::http( 'GET', 'https://api.linkedin.com/rest/organizations/' . rawurlencode( $id ), null, $h );
						$out[] = array( 'kind' => 'org', 'name' => (string) ( $o['json']['localizedName'] ?? ( 'Page ' . $id ) ), 'remote_id' => $id, 'avatar' => '', 'followers' => -1, 'tokens' => $tok, 'data' => array() );
					}
				}
				return $out;
			case 'google':
				$acc = Relay::api( 'GET', 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts', null, $bear );
				foreach ( (array) ( $acc['accounts'] ?? array() ) as $a ) {
					$next = '';
					do {
						$l = Relay::api( 'GET', 'https://mybusinessbusinessinformation.googleapis.com/v1/' . $a['name'] . '/locations?' . http_build_query( array( 'readMask' => 'name,title,storefrontAddress', 'pageSize' => 100, 'pageToken' => $next ) ), null, $bear );
						foreach ( (array) ( $l['locations'] ?? array() ) as $loc ) {
							$city  = (string) ( $loc['storefrontAddress']['locality'] ?? '' );
							$out[] = array( 'kind' => 'location', 'name' => (string) ( $loc['title'] ?? 'Établissement' ) . ( $city ? ' — ' . $city : '' ), 'remote_id' => $a['name'] . '/' . $loc['name'], 'avatar' => '', 'followers' => -1, 'tokens' => $tok, 'data' => array() );
						}
						$next = (string) ( $l['nextPageToken'] ?? '' );
					} while ( $next && count( $out ) < 500 );
				}
				return $out;
			case 'analytics':
				// Propriétés GA4 et sites Search Console accessibles ; une API non activée ne bloque pas l'autre.
				$props = array();
				$sites = array();
				$errs  = array();
				$next  = '';
				do {
					$r = Relay::http( 'GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?' . http_build_query( array( 'pageSize' => 200, 'pageToken' => $next ) ), null, $bear );
					if ( 200 !== $r['code'] ) {
						$errs[] = 'Analytics : ' . Relay::api_error( $r );
						break;
					}
					foreach ( (array) ( $r['json']['accountSummaries'] ?? array() ) as $a ) {
						foreach ( (array) ( $a['propertySummaries'] ?? array() ) as $pr ) {
							$props[] = array( 'id' => (string) $pr['property'], 'name' => (string) ( $pr['displayName'] ?? $pr['property'] ), 'account' => (string) ( $a['displayName'] ?? '' ) );
						}
					}
					$next = (string) ( $r['json']['nextPageToken'] ?? '' );
				} while ( $next && count( $props ) < 500 );
				$r = Relay::http( 'GET', 'https://www.googleapis.com/webmasters/v3/sites', null, $bear );
				if ( 200 === $r['code'] ) {
					foreach ( (array) ( $r['json']['siteEntry'] ?? array() ) as $e ) {
						if ( 'siteUnverifiedUser' !== ( $e['permissionLevel'] ?? '' ) ) {
							$sites[] = array( 'url' => (string) $e['siteUrl'], 'level' => (string) ( $e['permissionLevel'] ?? '' ) );
						}
					}
				} else {
					$errs[] = 'Search Console : ' . Relay::api_error( $r );
				}
				if ( ! $props && ! $sites ) {
					throw new RuntimeException( $errs ? implode( ' · ', $errs ) : 'Aucune propriété Google Analytics 4 ni aucun site Search Console sur ce compte Google.' );
				}
				return array( array( 'kind' => 'analytics', 'name' => 'Google Analytics et Search Console', 'remote_id' => 'google-data', 'avatar' => '', 'followers' => -1, 'tokens' => $tok, 'data' => array( 'properties' => $props, 'sites' => $sites, 'errors' => $errs ) ) );
			case 'youtube':
				$h = Relay::http( 'GET', 'https://www.googleapis.com/youtube/v3/channels?part=snippet,statistics&mine=true', null, $bear );
				$why = (string) ( $h['json']['error']['errors'][0]['reason'] ?? '' );
				if ( 'youtubeSignupRequired' === $why || ( 401 === $h['code'] && 'Unauthorized' === ( $h['json']['error']['message'] ?? '' ) ) ) {
					throw new RuntimeException( 'Ce compte Google (ou ce compte de marque) n’a pas de chaîne YouTube. Créez la chaîne sur youtube.com avec ce compte, ou choisissez le compte qui possède votre chaîne, puis reconnectez-vous.' );
				}
				if ( $h['code'] < 200 || $h['code'] >= 300 || ! is_array( $h['json'] ) ) {
					throw new RuntimeException( Relay::api_error( $h ) );
				}
				$r = $h['json'];
				foreach ( (array) ( $r['items'] ?? array() ) as $c ) {
					$out[] = array( 'kind' => 'channel', 'name' => (string) ( $c['snippet']['title'] ?? 'YouTube' ), 'remote_id' => (string) $c['id'], 'avatar' => (string) ( $c['snippet']['thumbnails']['default']['url'] ?? '' ), 'followers' => (int) ( $c['statistics']['subscriberCount'] ?? -1 ), 'tokens' => $tok, 'data' => array() );
				}
				return $out;
			case 'pinterest':
				$me   = Relay::api( 'GET', 'https://api.pinterest.com/v5/user_account', null, $bear );
				$user = (string) ( $me['username'] ?? 'Pinterest' );
				$b    = Relay::api( 'GET', 'https://api.pinterest.com/v5/boards?page_size=100', null, $bear );
				foreach ( (array) ( $b['items'] ?? array() ) as $board ) {
					$out[] = array( 'kind' => 'board', 'name' => $user . ' / ' . $board['name'], 'remote_id' => (string) $board['id'], 'avatar' => (string) ( $me['profile_image'] ?? '' ), 'followers' => (int) ( $me['follower_count'] ?? -1 ), 'tokens' => $tok, 'data' => array( 'username' => $user ) );
				}
				if ( ! $out ) {
					throw new RuntimeException( 'Pinterest : créez d’abord un tableau sur votre compte, puis reconnectez-vous.' );
				}
				return $out;
			case 'x':
				$me = Relay::api( 'GET', 'https://api.x.com/2/users/me?user.fields=profile_image_url,public_metrics', null, $bear );
				$u  = (array) ( $me['data'] ?? array() );
				return array( array( 'kind' => 'profile', 'name' => '@' . ( $u['username'] ?? '' ), 'remote_id' => (string) ( $u['id'] ?? '' ), 'avatar' => (string) ( $u['profile_image_url'] ?? '' ), 'followers' => (int) ( $u['public_metrics']['followers_count'] ?? -1 ), 'tokens' => $tok, 'data' => array( 'username' => (string) ( $u['username'] ?? '' ) ) ) );
			case 'tiktok':
				$r = Relay::api( 'GET', 'https://open.tiktokapis.com/v2/user/info/?fields=open_id,display_name,avatar_url,username,follower_count', null, $bear );
				$u = (array) ( $r['data']['user'] ?? array() );
				unset( $tok['open_id'] );
				return array( array( 'kind' => 'profile', 'name' => '@' . ( $u['username'] ?? ( $u['display_name'] ?? 'tiktok' ) ), 'remote_id' => (string) ( $u['open_id'] ?? '' ), 'avatar' => (string) ( $u['avatar_url'] ?? '' ), 'followers' => (int) ( $u['follower_count'] ?? -1 ), 'tokens' => $tok, 'data' => array( 'username' => (string) ( $u['username'] ?? '' ) ) ) );
		}
		throw new RuntimeException( 'Réseau non pris en charge.' );
	}

	/* ================================================================ Rafraîchissement */

	public static function refresh( $network, array $app, $rt ) {
		switch ( $network ) {
			case 'threads':
				$l = Relay::api( 'GET', 'https://graph.threads.net/refresh_access_token?' . http_build_query( array( 'grant_type' => 'th_refresh_token', 'access_token' => $rt ) ) );
				return self::norm( array( 'access_token' => $l['access_token'], 'refresh_token' => $l['access_token'], 'expires_in' => $l['expires_in'] ?? 5184000 ) );
			case 'linkedin':
				return self::norm( Relay::api( 'POST', 'https://www.linkedin.com/oauth/v2/accessToken', array( 'grant_type' => 'refresh_token', 'refresh_token' => $rt, 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'] ) ) );
			case 'google':
			case 'youtube':
			case 'analytics':
				// Google ne renvoie pas de nouveau refresh_token : on garde l'actuel (fusion côté plugin).
				return self::norm( Relay::api( 'POST', self::GTOKEN, array( 'grant_type' => 'refresh_token', 'refresh_token' => $rt, 'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'] ) ) );
			case 'pinterest':
				return self::norm( Relay::api( 'POST', 'https://api.pinterest.com/v5/oauth/token', array( 'grant_type' => 'refresh_token', 'refresh_token' => $rt ), array( Relay::basic( $app['client_id'], $app['client_secret'] ) ) ) );
			case 'x':
				return self::norm( Relay::api( 'POST', 'https://api.x.com/2/oauth2/token', array( 'grant_type' => 'refresh_token', 'refresh_token' => $rt, 'client_id' => $app['client_id'] ), array( Relay::basic( $app['client_id'], $app['client_secret'] ) ) ) );
			case 'tiktok':
				return self::norm( Relay::api( 'POST', 'https://open.tiktokapis.com/v2/oauth/token/', array( 'client_key' => $app['client_id'], 'client_secret' => $app['client_secret'], 'grant_type' => 'refresh_token', 'refresh_token' => $rt ) ) );
		}
		throw new RuntimeException( 'Ce réseau ne se rafraîchit pas : reconnectez le compte.' );
	}
}
