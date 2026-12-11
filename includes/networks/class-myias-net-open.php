<?php
/**
 * Réseaux ouverts, connectés sans validation d'application : Bluesky, Mastodon, Telegram, Discord.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Net_Bluesky extends MYIAS_Network {

	public $id       = 'bluesky';
	public $label    = 'Bluesky';
	public $color    = '#0085ff';
	public $limit    = 300;
	public $hashtags = 2;
	public $connect  = 'fields';
	public $best     = array( array( 2, 10 ), array( 4, 15 ) );
	public $style    = '300 caractères au plus, ton naturel et direct, 1 ou 2 mots-clés.';
	public $measures = array( 'likes', 'comments', 'shares' );

	public function fields() {
		return array(
			'handle'   => array( 'label' => 'Identifiant', 'placeholder' => 'monentreprise.bsky.social', 'help' => '' ),
			'password' => array( 'label' => 'Mot de passe d’application', 'placeholder' => 'xxxx-xxxx-xxxx-xxxx', 'secret' => true, 'help' => 'Bluesky → Paramètres → Confidentialité et sécurité → Mots de passe d’application. Jamais votre mot de passe principal.' ),
		);
	}

	private function pds( array $t ) {
		return rtrim( ! empty( $t['pds'] ) ? $t['pds'] : 'https://bsky.social', '/' );
	}

	private function session( array $t ) {
		$r = $this->http( 'POST', $this->pds( $t ) . '/xrpc/com.atproto.server.createSession', array( 'identifier' => $t['handle'], 'password' => $t['password'] ) );
		return is_wp_error( $r ) ? $r : $r['json'];
	}

	public function verify( array $input ) {
		$t = array( 'handle' => ltrim( trim( (string) ( $input['handle'] ?? '' ) ), '@' ), 'password' => trim( (string) ( $input['password'] ?? '' ) ) );
		if ( ! $t['handle'] || ! $t['password'] ) {
			return new WP_Error( 'myias_connect', 'Identifiant et mot de passe d’application obligatoires.' );
		}
		$s = $this->session( $t );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$t['did'] = $s['did'];
		$p        = $this->http( 'GET', 'https://public.api.bsky.app/xrpc/app.bsky.actor.getProfile?actor=' . rawurlencode( $s['did'] ) );
		$prof     = is_wp_error( $p ) ? array() : $p['json'];
		return array( 'kind' => 'profile', 'name' => '@' . $s['handle'], 'remote_id' => $s['did'], 'avatar' => (string) ( $prof['avatar'] ?? '' ), 'tokens' => $t, 'followers' => (int) ( $prof['followersCount'] ?? -1 ) );
	}

	/** Liens et mots-clés cliquables : positions en octets (UTF-8). */
	private function facets( $text ) {
		$facets = array();
		if ( preg_match_all( '#https?://[^\s]+#u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $hit ) {
				$url      = rtrim( $hit[0], '.,;:!?)' );
				$facets[] = array( 'index' => array( 'byteStart' => $hit[1], 'byteEnd' => $hit[1] + strlen( $url ) ), 'features' => array( array( '$type' => 'app.bsky.richtext.facet#link', 'uri' => $url ) ) );
			}
		}
		if ( preg_match_all( '/(?<=^|\s)#([\p{L}\p{N}_]+)/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $i => $hit ) {
				$facets[] = array( 'index' => array( 'byteStart' => $hit[1], 'byteEnd' => $hit[1] + strlen( $hit[0] ) ), 'features' => array( array( '$type' => 'app.bsky.richtext.facet#tag', 'tag' => $m[1][ $i ][0] ) ) );
			}
		}
		return $facets;
	}

	public function publish( array $account, array $post ) {
		$t = $account['tokens'];
		$s = $this->session( $t );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$auth   = array( 'Authorization' => 'Bearer ' . $s['accessJwt'] );
		$text   = $this->fit( $this->text_with_link( $post ) );
		$record = array( '$type' => 'app.bsky.feed.post', 'text' => $text, 'createdAt' => gmdate( 'Y-m-d\TH:i:s.000\Z' ), 'langs' => array( substr( get_locale(), 0, 2 ) ) );
		$facets = $this->facets( $text );
		if ( $facets ) {
			$record['facets'] = $facets;
		}
		if ( ! empty( $post['images'] ) ) {
			$images = array();
			foreach ( array_slice( $post['images'], 0, 4 ) as $img ) {
				$f = $this->media_file( $img );
				if ( is_wp_error( $f ) ) {
					return $f;
				}
				$b = $this->http( 'POST', $this->pds( $t ) . '/xrpc/com.atproto.repo.uploadBlob', $f['data'], $auth + array( 'Content-Type' => $f['type'] ), 120 );
				if ( is_wp_error( $b ) ) {
					return $b;
				}
				$images[] = array( 'alt' => (string) ( $post['alt'] ?? '' ), 'image' => $b['json']['blob'] );
			}
			$record['embed'] = array( '$type' => 'app.bsky.embed.images', 'images' => $images );
		} elseif ( $post['link'] ) {
			$record['embed'] = array( '$type' => 'app.bsky.embed.external', 'external' => array( 'uri' => $post['link'], 'title' => (string) ( $post['title'] ? $post['title'] : wp_parse_url( $post['link'], PHP_URL_HOST ) ), 'description' => '' ) );
		}
		$r = $this->http( 'POST', $this->pds( $t ) . '/xrpc/com.atproto.repo.createRecord', array( 'repo' => $s['did'], 'collection' => 'app.bsky.feed.post', 'record' => $record ), $auth );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$uri  = (string) $r['json']['uri'];
		$rkey = substr( $uri, strrpos( $uri, '/' ) + 1 );
		return array( 'remote_id' => $uri, 'url' => 'https://bsky.app/profile/' . $s['handle'] . '/post/' . $rkey );
	}

	public function metrics( array $account, $remote_id ) {
		$r = $this->http( 'GET', 'https://public.api.bsky.app/xrpc/app.bsky.feed.getPosts?uris=' . rawurlencode( $remote_id ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$p = $r['json']['posts'][0] ?? array();
		return array( 'likes' => (int) ( $p['likeCount'] ?? 0 ), 'comments' => (int) ( $p['replyCount'] ?? 0 ), 'shares' => (int) ( $p['repostCount'] ?? 0 ) + (int) ( $p['quoteCount'] ?? 0 ) );
	}

	public function inbox( array $account, array $posts ) {
		$t = $account['tokens'];
		$s = $this->session( $t );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$r = $this->http( 'GET', $this->pds( $t ) . '/xrpc/app.bsky.notification.listNotifications?limit=50', null, array( 'Authorization' => 'Bearer ' . $s['accessJwt'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$ours = array();
		foreach ( $posts as $p ) {
			$ours[ $p['remote_id'] ] = (int) $p['id'];
		}
		$out = array();
		foreach ( (array) ( $r['json']['notifications'] ?? array() ) as $n ) {
			if ( ! in_array( $n['reason'] ?? '', array( 'reply', 'mention', 'quote' ), true ) || empty( $n['uri'] ) || empty( $n['record']['text'] ) ) {
				continue;
			}
			$rep   = (array) ( $n['record']['reply'] ?? array() );
			$root  = isset( $rep['root']['uri'] ) ? $rep['root'] : array( 'uri' => $n['uri'], 'cid' => (string) ( $n['cid'] ?? '' ) );
			$out[] = array(
				'remote_id' => (string) $n['uri'],
				'parent'    => (string) ( $rep['parent']['uri'] ?? '' ),
				'post_id'   => $ours[ $root['uri'] ] ?? 0,
				'kind'      => 'reply' === $n['reason'] ? 'comment' : 'mention',
				'author'    => (string) ( ! empty( $n['author']['displayName'] ) ? $n['author']['displayName'] : '@' . ( $n['author']['handle'] ?? '' ) ),
				'author_id' => (string) ( $n['author']['did'] ?? '' ),
				'text'      => (string) $n['record']['text'],
				'at'        => gmdate( 'Y-m-d H:i:s', strtotime( (string) ( $n['indexedAt'] ?? 'now' ) ) ),
				'data'      => array( 'cid' => (string) ( $n['cid'] ?? '' ), 'root' => $root ),
			);
		}
		return $out;
	}

	public function reply( array $account, array $msg, $text ) {
		$t = $account['tokens'];
		$s = $this->session( $t );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$text   = $this->fit( $text );
		$record = array(
			'$type'     => 'app.bsky.feed.post',
			'text'      => $text,
			'createdAt' => gmdate( 'Y-m-d\TH:i:s.000\Z' ),
			'reply'     => array( 'root' => $msg['data']['root'] ?? array( 'uri' => $msg['remote_id'], 'cid' => $msg['data']['cid'] ?? '' ), 'parent' => array( 'uri' => $msg['remote_id'], 'cid' => $msg['data']['cid'] ?? '' ) ),
		);
		$facets = $this->facets( $text );
		if ( $facets ) {
			$record['facets'] = $facets;
		}
		$r = $this->http( 'POST', $this->pds( $t ) . '/xrpc/com.atproto.repo.createRecord', array( 'repo' => $s['did'], 'collection' => 'app.bsky.feed.post', 'record' => $record ), array( 'Authorization' => 'Bearer ' . $s['accessJwt'] ) );
		return is_wp_error( $r ) ? $r : true;
	}

	public function followers( array $account ) {
		$r = $this->http( 'GET', 'https://public.api.bsky.app/xrpc/app.bsky.actor.getProfile?actor=' . rawurlencode( $account['remote_id'] ) );
		return is_wp_error( $r ) || ! isset( $r['json']['followersCount'] ) ? -1 : (int) $r['json']['followersCount'];
	}
}

class MYIAS_Net_Mastodon extends MYIAS_Network {

	public $id       = 'mastodon';
	public $label    = 'Mastodon';
	public $color    = '#6364ff';
	public $limit    = 500;
	public $hashtags = 3;
	public $connect  = 'fields';
	public $best     = array( array( 2, 11 ), array( 4, 16 ) );
	public $style    = '500 caractères au plus, ton communautaire et sincère, 2 ou 3 mots-clés en CamelCase pour l’accessibilité.';
	public $measures = array( 'likes', 'comments', 'shares' );

	public function fields() {
		return array(
			'instance' => array( 'label' => 'Adresse du serveur', 'placeholder' => 'https://mastodon.social', 'help' => '' ),
			'token'    => array( 'label' => 'Jeton d’accès', 'placeholder' => '', 'secret' => true, 'help' => 'Mastodon → Préférences → Développement → Nouvelle application (droits read et write) → jeton d’accès.' ),
		);
	}

	private function base( array $t ) {
		$i = trim( (string) $t['instance'] );
		if ( ! preg_match( '#^https?://#', $i ) ) {
			$i = 'https://' . $i;
		}
		return rtrim( $i, '/' );
	}

	public function verify( array $input ) {
		$t = array( 'instance' => (string) ( $input['instance'] ?? '' ), 'token' => trim( (string) ( $input['token'] ?? '' ) ) );
		if ( ! $t['instance'] || ! $t['token'] ) {
			return new WP_Error( 'myias_connect', 'Adresse du serveur et jeton obligatoires.' );
		}
		$t['instance'] = $this->base( $t );
		$r             = $this->http( 'GET', $t['instance'] . '/api/v1/accounts/verify_credentials', null, array( 'Authorization' => 'Bearer ' . $t['token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = $r['json'];
		return array( 'kind' => 'profile', 'name' => '@' . $j['acct'] . '@' . wp_parse_url( $t['instance'], PHP_URL_HOST ), 'remote_id' => (string) $j['id'], 'avatar' => (string) ( $j['avatar'] ?? '' ), 'tokens' => $t, 'followers' => (int) ( $j['followers_count'] ?? -1 ) );
	}

	public function publish( array $account, array $post ) {
		$t    = $account['tokens'];
		$auth = array( 'Authorization' => 'Bearer ' . $t['token'] );
		$ids  = array();
		foreach ( array_slice( (array) ( $post['images'] ?? array() ), 0, 4 ) as $img ) {
			$f = $this->media_file( $img );
			if ( is_wp_error( $f ) ) {
				return $f;
			}
			$u = $this->multipart( $this->base( $t ) . '/api/v2/media', array( 'description' => (string) ( $post['alt'] ?? '' ) ), array( 'file' => $f ), $auth );
			if ( is_wp_error( $u ) ) {
				return $u;
			}
			$ids[] = (string) $u['json']['id'];
		}
		$body = array( 'status' => $this->fit( $this->text_with_link( $post ) ), 'visibility' => 'public' );
		if ( $ids ) {
			$body['media_ids'] = $ids;
		}
		$r = $this->http( 'POST', $this->base( $t ) . '/api/v1/statuses', $body, $auth + array( 'Idempotency-Key' => md5( wp_json_encode( $body ) . $account['id'] ) ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'remote_id' => (string) $r['json']['id'], 'url' => (string) ( $r['json']['url'] ?? '' ) );
	}

	public function metrics( array $account, $remote_id ) {
		$t = $account['tokens'];
		$r = $this->http( 'GET', $this->base( $t ) . '/api/v1/statuses/' . rawurlencode( $remote_id ), null, array( 'Authorization' => 'Bearer ' . $t['token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = $r['json'];
		return array( 'likes' => (int) ( $j['favourites_count'] ?? 0 ), 'comments' => (int) ( $j['replies_count'] ?? 0 ), 'shares' => (int) ( $j['reblogs_count'] ?? 0 ) );
	}

	public function inbox( array $account, array $posts ) {
		$t = $account['tokens'];
		$r = $this->http( 'GET', $this->base( $t ) . '/api/v1/notifications?types[]=mention&limit=40', null, array( 'Authorization' => 'Bearer ' . $t['token'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$ours = array();
		foreach ( $posts as $p ) {
			$ours[ $p['remote_id'] ] = (int) $p['id'];
		}
		$out = array();
		foreach ( (array) $r['json'] as $n ) {
			$st = (array) ( $n['status'] ?? array() );
			if ( empty( $st['id'] ) ) {
				continue;
			}
			$text  = trim( preg_replace( '/^(@\S+\s+)+/u', '', html_entity_decode( wp_strip_all_tags( str_replace( array( '<br>', '<br />', '</p>' ), "\n", (string) ( $st['content'] ?? '' ) ) ), ENT_QUOTES ) ) );
			$irt   = (string) ( $st['in_reply_to_id'] ?? '' );
			$out[] = array(
				'remote_id' => (string) $st['id'],
				'parent'    => $irt,
				'post_id'   => $ours[ $irt ] ?? 0,
				'kind'      => isset( $ours[ $irt ] ) ? 'comment' : 'mention',
				'author'    => (string) ( ! empty( $st['account']['display_name'] ) ? $st['account']['display_name'] : '@' . ( $st['account']['acct'] ?? '' ) ),
				'author_id' => (string) ( $st['account']['id'] ?? '' ),
				'text'      => $text,
				'at'        => gmdate( 'Y-m-d H:i:s', strtotime( (string) ( $st['created_at'] ?? 'now' ) ) ),
				'data'      => array( 'acct' => (string) ( $st['account']['acct'] ?? '' ), 'visibility' => (string) ( $st['visibility'] ?? 'public' ) ),
			);
		}
		return $out;
	}

	public function reply( array $account, array $msg, $text ) {
		$t    = $account['tokens'];
		$acct = (string) ( $msg['data']['acct'] ?? '' );
		$vis  = in_array( $msg['data']['visibility'] ?? '', array( 'public', 'unlisted', 'private', 'direct' ), true ) ? $msg['data']['visibility'] : 'public';
		$r    = $this->http( 'POST', $this->base( $t ) . '/api/v1/statuses', array( 'status' => $this->fit( ( $acct ? '@' . $acct . ' ' : '' ) . $text ), 'in_reply_to_id' => $msg['remote_id'], 'visibility' => $vis ), array( 'Authorization' => 'Bearer ' . $t['token'] ) );
		return is_wp_error( $r ) ? $r : true;
	}

	public function followers( array $account ) {
		$t = $account['tokens'];
		$r = $this->http( 'GET', $this->base( $t ) . '/api/v1/accounts/verify_credentials', null, array( 'Authorization' => 'Bearer ' . $t['token'] ) );
		return is_wp_error( $r ) ? -1 : (int) ( $r['json']['followers_count'] ?? -1 );
	}
}

class MYIAS_Net_Telegram extends MYIAS_Network {

	public $id       = 'telegram';
	public $label    = 'Telegram';
	public $color    = '#229ed9';
	public $limit    = 1024;
	public $hashtags = 2;
	public $connect  = 'fields';
	public $best     = array( array( 2, 9 ), array( 4, 18 ) );
	public $style    = 'Message d’information clair pour les abonnés d’une chaîne, 1024 caractères au plus avec image, lien en fin de message.';
	public $measures = array();

	public function fields() {
		return array(
			'bot'  => array( 'label' => 'Jeton du robot', 'placeholder' => '123456:ABC…', 'secret' => true, 'help' => 'Créez un robot avec @BotFather, puis ajoutez-le comme administrateur de votre chaîne.' ),
			'chat' => array( 'label' => 'Chaîne ou groupe', 'placeholder' => '@machaine', 'help' => '' ),
		);
	}

	private function api( array $t, $method ) {
		return 'https://api.telegram.org/bot' . $t['bot'] . '/' . $method;
	}

	public function verify( array $input ) {
		$t = array( 'bot' => trim( (string) ( $input['bot'] ?? '' ) ), 'chat' => trim( (string) ( $input['chat'] ?? '' ) ) );
		if ( ! $t['bot'] || ! $t['chat'] ) {
			return new WP_Error( 'myias_connect', 'Jeton du robot et chaîne obligatoires.' );
		}
		$r = $this->http( 'POST', $this->api( $t, 'getChat' ), array( 'chat_id' => $t['chat'] ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$c = $r['json']['result'];
		$n = $this->http( 'POST', $this->api( $t, 'getChatMemberCount' ), array( 'chat_id' => $t['chat'] ) );
		return array( 'kind' => 'channel', 'name' => (string) ( $c['title'] ?? $t['chat'] ), 'remote_id' => (string) $c['id'], 'avatar' => '', 'tokens' => $t, 'followers' => is_wp_error( $n ) ? -1 : (int) $n['json']['result'] );
	}

	public function publish( array $account, array $post ) {
		$t    = $account['tokens'];
		$text = $this->text_with_link( $post );
		if ( ! empty( $post['images'] ) ) {
			$r = $this->http( 'POST', $this->api( $t, 'sendPhoto' ), array( 'chat_id' => $t['chat'], 'photo' => $this->media_url( $post['images'][0] ), 'caption' => $this->fit( $text ) ) );
		} else {
			$r = $this->http( 'POST', $this->api( $t, 'sendMessage' ), array( 'chat_id' => $t['chat'], 'text' => mb_substr( $text, 0, 4096 ) ) );
		}
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$id   = (string) $r['json']['result']['message_id'];
		$chat = ltrim( (string) $t['chat'], '@' );
		return array( 'remote_id' => $id, 'url' => ! is_numeric( $chat ) ? 'https://t.me/' . $chat . '/' . $id : '' );
	}

	public function followers( array $account ) {
		$r = $this->http( 'POST', $this->api( $account['tokens'], 'getChatMemberCount' ), array( 'chat_id' => $account['tokens']['chat'] ) );
		return is_wp_error( $r ) ? -1 : (int) $r['json']['result'];
	}
}

class MYIAS_Net_Discord extends MYIAS_Network {

	public $id       = 'discord';
	public $label    = 'Discord';
	public $color    = '#5865f2';
	public $limit    = 2000;
	public $hashtags = 0;
	public $connect  = 'fields';
	public $best     = array( array( 3, 18 ), array( 5, 19 ) );
	public $style    = 'Annonce pour une communauté, ton complice, mise en forme Markdown légère, pas de mots-clés (#).';
	public $measures = array();

	public function fields() {
		return array(
			'webhook' => array( 'label' => 'Adresse du webhook', 'placeholder' => 'https://discord.com/api/webhooks/…', 'secret' => true, 'help' => 'Salon Discord → Modifier le salon → Intégrations → Webhooks → Nouveau webhook → Copier l’URL.' ),
		);
	}

	public function verify( array $input ) {
		$url = trim( (string) ( $input['webhook'] ?? '' ) );
		if ( ! preg_match( '#^https://(?:ptb\.|canary\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+$#', $url ) ) {
			return new WP_Error( 'myias_connect', 'Adresse de webhook Discord invalide.' );
		}
		$r = $this->http( 'GET', $url );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'kind' => 'channel', 'name' => (string) ( $r['json']['name'] ?? 'Discord' ), 'remote_id' => (string) ( $r['json']['channel_id'] ?? '' ), 'avatar' => '', 'tokens' => array( 'webhook' => $url ), 'followers' => -1 );
	}

	public function publish( array $account, array $post ) {
		$body = array( 'content' => $this->fit( $this->text_with_link( $post ) ) );
		if ( ! empty( $post['images'] ) ) {
			$body['embeds'] = array( array( 'image' => array( 'url' => $this->media_url( $post['images'][0] ) ) ) + ( $post['link'] ? array( 'url' => $post['link'], 'title' => (string) ( $post['title'] ? $post['title'] : $post['link'] ) ) : array() ) );
		}
		$r = $this->http( 'POST', $account['tokens']['webhook'] . '?wait=true', $body );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = $r['json'];
		return array( 'remote_id' => (string) ( $j['id'] ?? '' ), 'url' => ! empty( $j['guild_id'] ) ? 'https://discord.com/channels/' . $j['guild_id'] . '/' . $j['channel_id'] . '/' . $j['id'] : '' );
	}
}
