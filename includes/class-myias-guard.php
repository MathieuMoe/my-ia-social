<?php
/**
 * Garde-fou : chaque publication est vérifiée avant de partir (prix et stock réels, promotion encore valable,
 * page liée publiée, longueur, mots interdits, loi Évin, mentions de partenariat…).
 * Un problème « bloquant » arrête la publication (statut « Échec », alerte par e-mail) ; un « avertissement » est signalé.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Guard {

	/** Mention sanitaire obligatoire (loi Évin). */
	const EVIN = 'L’abus d’alcool est dangereux pour la santé, à consommer avec modération.';

	const ALCOHOL = '/\b(vins?|vignobles?|viticult\w*|domaine viticole|ch[aâ]teau|bi[eè]res?|brasserie|whisk(?:e)?y|champagnes?|spiritueux|rhums?|cognac|armagnac|alcools?|liqueurs?|cidres?|ap[ée]ritifs?|cavistes?|caves? [àa] vins?|gin|vodka|cr[ée]mants?|mousseux|ros[ée]s?|bordeaux|bourgogne)\b/iu';

	public static function init() {
		add_filter( 'myias_pre_publish', array( __CLASS__, 'pre_publish' ), 10, 2 );
		add_filter( 'myias_publish_payload', array( __CLASS__, 'payload' ), 5, 2 );
		add_filter( 'myias_pages', array( __CLASS__, 'pages' ) );
		add_action( 'myias_page_guard', array( __CLASS__, 'page' ) );
		add_action( 'myias_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_myias_guard', array( __CLASS__, 'save' ) );
	}

	public static function opt( $k ) {
		$d = array( 'guard_mode' => 'block', 'guard_price' => 1, 'guard_stock' => 1, 'guard_alcohol' => 'auto', 'guard_evin_auto' => 1, 'guard_words' => '' );
		return MYIAS_Settings::get( $k, $d[ $k ] ?? '' );
	}

	public static function pages( array $p ) {
		$out = array();
		foreach ( $p as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'calendar' === $k ) {
				$out['guard'] = array( 'Garde-fou', 'dashicons-shield', 'Créer', 'Chaque publication est vérifiée avant de partir : prix et stock réels, promotions, liens, règles de votre secteur.' );
			}
		}
		if ( ! isset( $out['guard'] ) ) {
			$out['guard'] = array( 'Garde-fou', 'dashicons-shield', 'Créer', 'Chaque publication est vérifiée avant de partir.' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Vérification */

	/** Prix cités dans un texte : liste de array(valeur, contexte avant). */
	public static function prices( $text ) {
		$out = array();
		$re  = '/(?<![\d.,])(\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+|\d{1,6})(?:[.,](\d{1,2}))?\s?(?:€|eur\b|euros?\b)(\d{2}(?!\d))?|€\s?(\d{1,6})(?:[.,](\d{1,2}))?/iu';
		if ( preg_match_all( $re, (string) $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $x ) {
				if ( isset( $x[4] ) && '' !== $x[4][0] ) {
					$v = (float) ( $x[4][0] . '.' . ( isset( $x[5] ) && '' !== $x[5][0] ? $x[5][0] : '0' ) );
				} else {
					$int   = preg_replace( '/\D/u', '', $x[1][0] );
					$cents = isset( $x[2] ) && '' !== $x[2][0] ? $x[2][0] : ( isset( $x[3] ) && '' !== $x[3][0] ? $x[3][0] : '0' );
					$v     = (float) ( $int . '.' . str_pad( $cents, 2, '0' ) );
				}
				$before = mb_strtolower( substr( (string) $text, max( 0, $x[0][1] - 40 ), min( 40, $x[0][1] ) ) );
				$out[]  = array( $v, $before );
			}
		}
		return $out;
	}

	/** Produit concerné : source de la publication, ou page produit liée. */
	public static function product( array $p ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$id = 'product' === ( $p['source_type'] ?? '' ) ? (int) $p['source_id'] : 0;
		if ( ! $id && ! empty( $p['link'] ) && function_exists( 'url_to_postid' ) ) {
			$id = (int) url_to_postid( $p['link'] );
			$id = $id && 'product' === get_post_type( $id ) ? $id : 0;
		}
		$prod = $id ? wc_get_product( $id ) : null;
		return $prod ? $prod : null;
	}

	/** Prix affichés possibles du produit (normal, promotion, déclinaisons, économie). */
	public static function product_prices( $prod ) {
		$all  = $prod->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', array_slice( (array) $prod->get_children(), 0, 100 ) ) ) : array( $prod );
		$vals = array();
		foreach ( $all as $x ) {
			$reg  = '' === (string) $x->get_regular_price() ? null : (float) wc_get_price_to_display( $x, array( 'price' => (float) $x->get_regular_price() ) );
			$sale = '' === (string) $x->get_sale_price() ? null : (float) wc_get_price_to_display( $x, array( 'price' => (float) $x->get_sale_price() ) );
			$cur  = '' === (string) $x->get_price() ? null : (float) wc_get_price_to_display( $x, array( 'price' => (float) $x->get_price() ) );
			foreach ( array( $reg, $sale, $cur ) as $v ) {
				if ( null !== $v ) {
					$vals[] = round( $v, 2 );
				}
			}
			if ( null !== $reg && null !== $sale ) {
				$vals[] = round( $reg - $sale, 2 );
			}
		}
		return array_values( array_unique( $vals ) );
	}

	/** Le contexte (secteur, produit) relève-t-il de l'alcool ? */
	public static function alcohol( array $p, $prod = null ) {
		$mode = self::opt( 'guard_alcohol' );
		if ( 'on' === $mode || 'off' === $mode ) {
			return 'on' === $mode;
		}
		$site = MYIAS_Settings::get( 'brand_sector', '' ) . ' ' . MYIAS_Settings::get( 'brand_about', '' );
		if ( preg_match( '/\b(vins?|vignobles?|viticult\w*|bi[eè]res?|brasserie|spiritueux|champagnes?|whisk(?:e)?y|alcools?|cavistes?|distiller\w*|cidrerie)\b/iu', $site ) ) {
			return true;
		}
		if ( $prod ) {
			$cats = wp_get_post_terms( $prod->get_parent_id() ? $prod->get_parent_id() : $prod->get_id(), 'product_cat', array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $cats ) && preg_match( self::ALCOHOL, implode( ' ', (array) $cats ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function has_evin( $text ) {
		return (bool) preg_match( '/abus d.alcool est dangereux pour la sant/iu', (string) $text );
	}

	/** Texte publié (mention sanitaire ajoutée si besoin). */
	public static function final_text( array $p, $alcohol ) {
		$t = (string) $p['content'];
		if ( $alcohol && self::opt( 'guard_evin_auto' ) && ! self::has_evin( $t ) ) {
			$t = rtrim( $t ) . "\n\n" . self::EVIN;
		}
		return $t;
	}

	/**
	 * Problèmes d'une publication.
	 *
	 * @param array  $p    publication (MYIAS_Posts::get) ; scheduled_at optionnel
	 * @param bool   $deep vérifie aussi les liens par le réseau (plus lent)
	 * @return array liste de array(level: block|warn, msg)
	 */
	public static function check( array $p, $deep = false ) {
		$out  = array();
		$add  = function ( $level, $msg ) use ( &$out ) {
			$out[] = array( 'level' => $level, 'msg' => $msg );
		};
		$net  = MYIAS_Networks::get( (string) $p['network'] );
		$prod = self::product( $p );
		$alc  = self::alcohol( $p, $prod );
		$text = self::final_text( $p, $alc );
		$low  = mb_strtolower( $text );
		$when = ! empty( $p['scheduled_at'] ) ? strtotime( $p['scheduled_at'] . ' UTC' ) : time();
		$imgs = (array) ( $p['media']['images'] ?? array() );

		// Forme.
		if ( '' === trim( (string) $p['content'] ) ) {
			$add( 'block', 'Texte vide.' );
		}
		if ( $net && $net->limit && mb_strlen( $text ) > $net->limit ) {
			$add( 'block', sprintf( 'Texte trop long pour %s : %d caractères sur %d%s.', $net->label, mb_strlen( $text ), $net->limit, $text !== $p['content'] ? ' (mention sanitaire comprise)' : '' ) );
		}
		if ( $net && 'image' === $net->needs && ! $imgs && empty( $p['media']['video'] ) && ! ( $p['source_id'] && get_post_thumbnail_id( (int) $p['source_id'] ) ) ) {
			$add( 'block', $net->label . ' exige une image ou une vidéo.' );
		}
		if ( preg_match( '/\[(?:[A-ZÀ-Ü][A-ZÀ-Ü _]{2,}|à compléter|nom|prix|lien|date)\]|\bXXX+\b|lorem ipsum|\{\{|\{[a-z_]+\}/iu', (string) $p['content'] ) ) {
			$add( 'block', 'Le texte contient un passage à compléter ([…], XXX, {…}).' );
		}
		foreach ( preg_split( '/[,\n;]+/', (string) self::opt( 'guard_words' ) ) as $w ) {
			$w = trim( $w );
			if ( '' !== $w && preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( mb_strtolower( $w ), '/' ) . '(?![\p{L}\p{N}])/u', $low ) ) {
				$add( 'block', 'Mot ou expression interdite : « ' . $w . ' ».' );
			}
		}

		// Page liée.
		if ( ! empty( $p['link'] ) && function_exists( 'url_to_postid' ) ) {
			$lid = (int) url_to_postid( $p['link'] );
			if ( $lid && 'publish' !== get_post_status( $lid ) ) {
				$add( 'block', 'La page liée n’est pas publiée (' . get_post_status( $lid ) . ').' );
			}
			if ( $deep ) {
				$h = self::link_health( $p['link'] );
				if ( 0 === $h['code'] || $h['code'] >= 400 ) {
					$why = $h['code'] ? 'erreur ' . $h['code'] : 'aucune réponse';
					$add( 'block', 'Le lien ne fonctionne pas (' . $why . ').' . ( MYIAS_Trends::report( $p['link'], 'la page liée à une publication programmée ne répond pas (' . $why . ').' ) ? ' My IA Doctor a été prévenu.' : '' ) );
				} elseif ( $h['time'] > 4 ) {
					$add( 'warn', sprintf( 'La page liée est lente (%s s) : des visiteurs risquent de partir.', number_format_i18n( $h['time'], 1 ) ) . ( MYIAS_Trends::report( $p['link'], sprintf( 'la page liée à une publication programmée met %s s à répondre.', number_format_i18n( $h['time'], 1 ) ) ) ? ' My IA Doctor a été prévenu.' : '' ) );
				}
			}
		}

		// Produit : stock, prix, promotion.
		if ( $prod ) {
			if ( 'publish' !== get_post_status( $prod->get_parent_id() ? $prod->get_parent_id() : $prod->get_id() ) ) {
				$add( 'block', 'Le produit « ' . $prod->get_name() . ' » n’est pas en ligne.' );
			} elseif ( self::opt( 'guard_stock' ) && ! $prod->is_in_stock() ) {
				$add( 'block', 'Le produit « ' . $prod->get_name() . ' » est en rupture de stock.' );
			} elseif ( method_exists( $prod, 'is_on_backorder' ) && $prod->is_on_backorder() ) {
				$add( 'warn', 'Le produit est en réapprovisionnement : précisez le délai.' );
			}
			if ( self::opt( 'guard_price' ) ) {
				$ok = self::product_prices( $prod );
				foreach ( self::prices( $text ) as $x ) {
					if ( preg_match( '/(d[èe]s|livraison|frais de port|port offert|minimum|commande de|achats? de|cartes? cadeaux?|panier)\s*\S*\s*$/u', $x[1] ) ) {
						continue; // Seuil de livraison, carte cadeau… : pas un prix du produit.
					}
					$hit = false;
					foreach ( $ok as $v ) {
						$hit = $hit || abs( $v - $x[0] ) < 0.015;
					}
					if ( ! $hit && $ok ) {
						$add( 'block', sprintf( 'Prix cité %s : ne correspond pas au prix actuel du produit (%s).', self::money( $x[0] ), implode( ' ou ', array_map( array( __CLASS__, 'money' ), array_slice( $ok, 0, 3 ) ) ) ) );
					}
				}
				$promo = preg_match( '/\b(promo\w*|soldes?|r[ée]duction|remise|prix barr[ée]|offre sp[ée]ciale|vente flash|black friday)\b|-\s?\d{1,2}\s?%/iu', $text );
				$sale  = $prod->is_on_sale();
				$to    = $sale && method_exists( $prod, 'get_date_on_sale_to' ) ? $prod->get_date_on_sale_to() : null;
				if ( $to && $to->getTimestamp() < $when ) {
					$add( 'block', 'La promotion se termine le ' . wp_date( 'j F à H:i', $to->getTimestamp() ) . ', avant la date de publication.' );
				} elseif ( $promo && ! $sale ) {
					$add( 'warn', 'Le texte parle de promotion, mais le produit n’est pas en promotion.' );
				}
				if ( $sale && preg_match_all( '/-\s?(\d{1,2})\s?%|(\d{1,2})\s?%\s+de\s+(?:r[ée]duction|remise)/iu', $text, $mm, PREG_SET_ORDER ) ) {
					$reg = (float) $prod->get_regular_price();
					$now = (float) $prod->get_price();
					$real = $reg > 0 ? round( 100 * ( $reg - $now ) / $reg ) : 0;
					foreach ( $mm as $x ) {
						$said = (int) ( '' !== $x[1] ? $x[1] : $x[2] );
						if ( $real && abs( $said - $real ) > 1 && ! $prod->is_type( 'variable' ) ) {
							$add( 'block', sprintf( 'Réduction annoncée -%d %% : la réduction réelle est de -%d %%.', $said, $real ) );
						}
					}
				}
			}
		} elseif ( self::opt( 'guard_price' ) && self::prices( $text ) && empty( $p['link'] ) ) {
			$add( 'warn', 'Un prix est cité sans produit lié : vérifiez-le.' );
		}

		// Loi Évin.
		if ( $alc ) {
			if ( ! self::has_evin( $text ) ) {
				$add( 'block', 'Alcool : la mention « ' . self::EVIN . ' » est obligatoire (loi Évin).' );
			}
			$bad = array(
				'/\b(sport\w*|performances?|record|[ée]nergi\w*|muscl\w*)\b/iu'                         => 'sport ou performance',
				'/\b(conduire|conduite|volant|voiture|route)\b/iu'                                        => 'conduite',
				'/\b(f[êe]tards?|ivres?|ivresse|cuite|soir[ée]e arros[ée]e|sans mod[ée]ration|à volont[ée]|open bar)\b/iu' => 'excès',
				'/\b(s[ée]duction|s[ée]duire|sexy|succ[èe]s (?:social|professionnel)|r[ée]ussite)\b/iu'  => 'séduction ou réussite',
				'/\b(rafra[îi]chissant|d[ée]salt[ée]rant|anti-?stress|d[ée]tente garantie)\b/iu'          => 'effet sur le corps ou le moral',
				'/\b(jeunes?|[ée]tudiants?|ados?|adolescents?)\b/iu'                                      => 'jeunesse',
			);
			foreach ( $bad as $re => $what ) {
				if ( preg_match( $re, $text, $m ) ) {
					$add( 'warn', 'Loi Évin : évitez d’associer l’alcool à « ' . $what . ' » (mot « ' . $m[0] . ' »). Restez sur l’origine, le terroir, la dégustation, les récompenses.' );
				}
			}
			if ( in_array( $p['network'], array( 'tiktok' ), true ) ) {
				$add( 'warn', 'TikTok s’adresse à un public jeune : publicité pour l’alcool déconseillée (et limitée par la plateforme).' );
			}
		}

		// Partenariat (loi « influenceurs »), allégations, lisibilité.
		if ( preg_match( '/\b(partenariat|sponsoris\w*|offert par|en collaboration avec|code promo)\b/iu', $text ) && preg_match( '/@\w+/u', $text ) && ! preg_match( '/(publicit[ée]|collaboration commerciale|#pub\b|#ad\b|#sponsoris\w*|#partenariat)/iu', mb_substr( $text, 0, 400 ) ) ) {
			$add( 'warn', 'Partenariat : indiquez clairement « Publicité » ou « Collaboration commerciale » dès le début du texte.' );
		}
		if ( preg_match( '/\b(gu[ée]rit|soigne|miracle|garanti[es]* (?:à )?100|100\s?% (?:naturel|efficace)|le moins cher|meilleur prix|sans aucun risque|n°\s?1|num[ée]ro 1)\b/iu', $text, $m ) ) {
			$add( 'warn', 'Allégation à pouvoir prouver : « ' . $m[0] . ' ».' );
		}
		if ( $net && ! $net->clickable_links && preg_match( '#https?://#', (string) $p['content'] ) ) {
			$add( 'warn', $net->label . ' : les liens ne sont pas cliquables, renvoyez plutôt vers le lien en bio.' );
		}
		if ( $net && $net->hashtags && preg_match_all( '/(?<=^|\s)#[\p{L}\p{N}_]+/u', $text ) > max( 4, 2 * $net->hashtags ) ) {
			$add( 'warn', 'Beaucoup de mots-clés (#) pour ' . $net->label . '.' );
		}
		$letters = preg_replace( '/[^\p{L}]/u', '', $text );
		if ( mb_strlen( $letters ) > 40 && mb_strlen( preg_replace( '/[^\p{Lu}]/u', '', $letters ) ) > 0.4 * mb_strlen( $letters ) ) {
			$add( 'warn', 'Beaucoup de MAJUSCULES : le texte peut paraître agressif ou être pris pour du spam.' );
		}
		if ( $imgs && '' === trim( (string) ( $p['media']['alt'] ?? '' ) ) && in_array( $p['network'], array( 'facebook', 'instagram', 'linkedin', 'x', 'bluesky', 'mastodon', 'pinterest' ), true ) ) {
			$add( 'warn', 'Image sans description (texte alternatif) : moins accessible.' );
		}
		return apply_filters( 'myias_guard_issues', $out, $p );
	}

	public static function blocking( array $issues ) {
		return array_values( array_filter( $issues, function ( $i ) {
			return 'block' === $i['level'];
		} ) );
	}

	private static function money( $v ) {
		return number_format( (float) $v, 2, ',', ' ' ) . ' €';
	}

	/** Code HTTP d'un lien et temps de réponse en secondes (mis en cache 6 h). */
	public static function link_health( $url ) {
		$k = 'myias_lnk2_' . md5( $url );
		$c = get_transient( $k );
		if ( is_array( $c ) ) {
			return $c;
		}
		$t = microtime( true );
		$r = wp_safe_remote_get( $url, array( 'timeout' => 15, 'redirection' => 5, 'limit_response_size' => 65536 ) );
		$h = array( 'code' => is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ), 'time' => round( microtime( true ) - $t, 2 ) );
		set_transient( $k, $h, 6 * HOUR_IN_SECONDS );
		return $h;
	}

	public static function link_status( $url ) {
		return self::link_health( $url )['code'];
	}

	/* ------------------------------------------------------------------ Branchements */

	public static function pre_publish( $stop, array $p ) {
		if ( is_wp_error( $stop ) || 'off' === self::opt( 'guard_mode' ) ) {
			return $stop;
		}
		$issues = self::check( $p );
		$block  = self::blocking( $issues );
		if ( ! $block ) {
			return $stop;
		}
		if ( 'warn' === self::opt( 'guard_mode' ) ) {
			self::mail_warn( $p, $block );
			return $stop;
		}
		return new WP_Error( 'myias_guard', 'Garde-fou : ' . implode( ' ', wp_list_pluck( $block, 'msg' ) ) );
	}

	/** Mention sanitaire ajoutée au texte envoyé. */
	public static function payload( array $payload, array $p ) {
		if ( 'off' !== self::opt( 'guard_mode' ) && self::opt( 'guard_evin_auto' ) && ! self::has_evin( $payload['text'] ) && self::alcohol( $p, self::product( $p ) ) ) {
			$payload['text'] = rtrim( (string) $payload['text'] ) . "\n\n" . self::EVIN;
		}
		return $payload;
	}

	private static function mail_warn( array $p, array $issues ) {
		$to = MYIAS_Settings::get( 'report_email', '' );
		wp_mail( $to ? $to : get_option( 'admin_email' ), '[MyIASocial] Publication partie malgré le garde-fou', wp_trim_words( $p['content'], 30 ) . "\n\n- " . implode( "\n- ", wp_list_pluck( $issues, 'msg' ) ) . "\n\n" . MYIAS_Admin::url( 'guard' ) );
	}

	/** Relecture par l'IA (Pro) : faits, ton, orthographe, risques. */
	public static function ai_review( array $p ) {
		if ( ! MYIAS_Plan::can( 'guard_ai' ) ) {
			return new WP_Error( 'myias_pro', 'La relecture par l’IA fait partie de MyIASocial Pro.' );
		}
		$prod  = self::product( $p );
		$facts = '';
		if ( $p['source_id'] || $prod ) {
			$src   = MYIAS_Studio::source( $prod ? 'product' : (string) $p['source_type'], $prod ? ( $prod->get_parent_id() ? $prod->get_parent_id() : $prod->get_id() ) : (int) $p['source_id'] );
			$facts = is_wp_error( $src ) ? '' : 'Données exactes du site : ' . $src['title'] . "\n" . $src['facts'] . "\n" . mb_substr( $src['text'], 0, 1500 );
		}
		$net = MYIAS_Networks::get( $p['network'] );
		$j   = MYIAS_Studio::ask_json(
			'Tu relis une publication avant sa mise en ligne, comme un responsable de communication prudent, en France. ' . MYIAS_Studio::brand()
			. 'Signale seulement de vrais problèmes : affirmation absente des données du site ou fausse, promesse risquée, ton contraire à la marque, faute d’orthographe ou de grammaire, risque juridique (publicité, concours, santé, alcool), formulation maladroite. '
			. 'Format : {"ok":true|false,"issues":[{"level":"block|warn","msg":"problème précis et comment le corriger"}],"fixed":"texte corrigé, ou vide si rien à changer"}',
			'Réseau : ' . ( $net ? $net->label : $p['network'] ) . "\n" . $facts . "\n\nPublication :\n" . $p['content']
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['issues'] ?? array() ) as $i ) {
			if ( is_array( $i ) && ! empty( $i['msg'] ) && is_string( $i['msg'] ) ) {
				$out[] = array( 'level' => 'block' === ( $i['level'] ?? '' ) ? 'block' : 'warn', 'msg' => 'IA : ' . sanitize_text_field( $i['msg'] ) );
			}
		}
		return array( 'issues' => $out, 'fixed' => is_string( $j['fixed'] ?? null ) ? sanitize_textarea_field( $j['fixed'] ) : '' );
	}

	/* ------------------------------------------------------------------ Interface */

	/** Publications à venir et leurs problèmes. */
	public static function upcoming( $days = 30 ) {
		$out = array();
		foreach ( MYIAS_Posts::query( array( 'status' => array( 'scheduled' ), 'to' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ), 'order' => 'asc', 'limit' => 200 ) ) as $p ) {
			$out[] = array( 'post' => $p, 'issues' => self::check( $p ) );
		}
		return $out;
	}

	/** Publications programmées cette semaine que le garde-fou bloquera (mis en cache 10 min). */
	public static function blocked_count() {
		if ( 'off' === self::opt( 'guard_mode' ) ) {
			return 0;
		}
		$n = get_transient( 'myias_guard_n' );
		if ( false === $n ) {
			$n = 0;
			foreach ( self::upcoming( 7 ) as $x ) {
				$n += self::blocking( $x['issues'] ) ? 1 : 0;
			}
			set_transient( 'myias_guard_n', $n, 10 * MINUTE_IN_SECONDS );
		}
		return (int) $n;
	}

	public static function notice( $page ) {
		if ( 'dashboard' !== $page || 'off' === self::opt( 'guard_mode' ) ) {
			return;
		}
		$n = self::blocked_count();
		if ( $n ) {
			echo '<div class="myias-notice is-warn">Garde-fou : ' . (int) $n . ' publication' . ( $n > 1 ? 's programmées seront bloquées' : ' programmée sera bloquée' ) . ' cette semaine. <a href="' . esc_url( MYIAS_Admin::url( 'guard' ) ) . '">Voir et corriger</a></div>';
		}
	}

	public static function save() {
		if ( ! MYIAS_REST::can_write() ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'myias_guard' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = '';
		if ( 'settings' === $do ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Accès refusé.' );
			}
			$mode = isset( $_POST['guard_mode'] ) ? sanitize_key( wp_unslash( $_POST['guard_mode'] ) ) : 'block';
			$alc  = isset( $_POST['guard_alcohol'] ) ? sanitize_key( wp_unslash( $_POST['guard_alcohol'] ) ) : 'auto';
			MYIAS_Settings::update(
				array(
					'guard_mode'      => in_array( $mode, array( 'block', 'warn', 'off' ), true ) ? $mode : 'block',
					'guard_alcohol'   => in_array( $alc, array( 'auto', 'on', 'off' ), true ) ? $alc : 'auto',
					'guard_price'     => empty( $_POST['guard_price'] ) ? 0 : 1,
					'guard_stock'     => empty( $_POST['guard_stock'] ) ? 0 : 1,
					'guard_evin_auto' => empty( $_POST['guard_evin_auto'] ) ? 0 : 1,
					'guard_words'     => isset( $_POST['guard_words'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['guard_words'] ) ), 0, 2000 ) : '',
				)
			);
			$msg = 'Réglages du garde-fou enregistrés.';
		} elseif ( 'review' === $do ) {
			$p = MYIAS_Posts::get( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 );
			if ( $p ) {
				$r = self::ai_review( $p );
				if ( is_wp_error( $r ) ) {
					$msg = $r->get_error_message();
				} else {
					set_transient( 'myias_review_' . get_current_user_id(), array( 'id' => (int) $p['id'] ) + $r, 600 );
					$msg = $r['issues'] ? count( $r['issues'] ) . ' remarque(s) de l’IA.' : 'L’IA n’a rien trouvé à redire.';
				}
			}
		} elseif ( 'apply' === $do ) {
			$k = 'myias_review_' . get_current_user_id();
			$r = get_transient( $k );
			$p = is_array( $r ) ? MYIAS_Posts::get( (int) $r['id'] ) : null;
			if ( $p && $r['fixed'] ) {
				$u   = MYIAS_Posts::update( $p['id'], array( 'content' => $r['fixed'] ) );
				$msg = is_wp_error( $u ) ? $u->get_error_message() : 'Texte corrigé enregistré.';
				delete_transient( $k );
			}
		} elseif ( 'draft' === $do ) {
			$u   = MYIAS_Posts::update( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0, array( 'when' => 'draft' ) );
			$msg = is_wp_error( $u ) ? $u->get_error_message() : 'Publication remise en brouillon.';
		}
		delete_transient( 'myias_guard_n' );
		wp_safe_redirect( add_query_arg( 'myias_msg', rawurlencode( $msg ), MYIAS_Admin::url( 'guard' ) ) );
		exit;
	}

	private static function form( $do, $extra = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="myias-inline">' . wp_nonce_field( 'myias_guard', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_guard"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $extra;
	}

	public static function page() {
		$mode = self::opt( 'guard_mode' );
		$list = self::upcoming( 30 );
		$rev  = get_transient( 'myias_review_' . get_current_user_id() );
		$nb   = 0;
		foreach ( $list as $x ) {
			$nb += self::blocking( $x['issues'] ) ? 1 : 0;
		}
		echo '<div class="myias-kpis"><div class="myias-kpi"><small>Programmées (30 jours)</small><b>' . count( $list ) . '</b></div><div class="myias-kpi"><small>Bloquées</small><b class="' . ( $nb ? 'is-bad' : '' ) . '">' . (int) $nb . '</b></div><div class="myias-kpi"><small>Mode</small><b>' . esc_html( array( 'block' => 'Bloque', 'warn' => 'Avertit', 'off' => 'Désactivé' )[ $mode ] ?? $mode ) . '</b></div></div>';
		echo '<section class="myias-card"><h3>Publications à venir</h3>';
		if ( ! $list ) {
			echo '<p class="myias-empty">Aucune publication programmée dans les 30 jours.</p>';
		}
		echo '<ul class="myias-list myias-guard">';
		foreach ( $list as $x ) {
			$p = $x['post'];
			$b = self::blocking( $x['issues'] );
			echo '<li class="' . ( $b ? 'is-bad' : ( $x['issues'] ? 'is-warn' : 'is-ok' ) ) . '">' . MYIAS_Networks::badge( $p['network'] ) . '<div><b>' . esc_html( MYIAS_Posts::utc_to_local( $p['scheduled_at'], 'D j M H:i' ) ) . '</b> · ' . esc_html( wp_trim_words( $p['content'], 18 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $x['issues'] ) {
				echo '<ul class="myias-issues">';
				foreach ( $x['issues'] as $i ) {
					echo '<li class="is-' . esc_attr( $i['level'] ) . '">' . ( 'block' === $i['level'] ? '⛔ ' : '⚠️ ' ) . esc_html( $i['msg'] ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo ' <span class="myias-tag is-fort">OK</span>';
			}
			if ( is_array( $rev ) && (int) $rev['id'] === (int) $p['id'] ) {
				echo '<div class="myias-ai-review"><b>Relecture IA</b>' . ( $rev['issues'] ? '<ul class="myias-issues">' . implode( '', array_map( function ( $i ) {
					return '<li class="is-' . esc_attr( $i['level'] ) . '">' . esc_html( $i['msg'] ) . '</li>';
				}, $rev['issues'] ) ) . '</ul>' : ' : rien à signaler.' ) . ( $rev['fixed'] && $rev['fixed'] !== $p['content'] ? '<p class="myias-fixed">' . nl2br( esc_html( $rev['fixed'] ) ) . '</p>' . self::form( 'apply' ) . '<button class="button button-primary">Utiliser ce texte</button></form>' : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<p class="myias-actions"><a class="button" href="' . esc_url( MYIAS_Admin::url( 'studio', array( 'edit' => (int) $p['id'] ) ) ) . '">Modifier</a> ';
			echo self::form( 'review', '<input type="hidden" name="id" value="' . (int) $p['id'] . '">' ) . '<button class="button"' . ( MYIAS_Plan::can( 'guard_ai' ) ? '' : ' disabled title="Pro"' ) . '>Relire avec l’IA</button></form> '; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $b ) {
				echo self::form( 'draft', '<input type="hidden" name="id" value="' . (int) $p['id'] . '">' ) . '<button class="button-link">Remettre en brouillon</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</p></div></li>';
		}
		echo '</ul></section>';
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$r = function ( $name, $val, $label, $cur ) {
			return '<label class="myias-check"><input type="radio" name="' . $name . '" value="' . $val . '"' . checked( $cur, $val, false ) . '> ' . esc_html( $label ) . '</label>';
		};
		$c = function ( $name, $label ) {
			return '<label class="myias-check"><input type="checkbox" name="' . $name . '" value="1"' . checked( (int) self::opt( $name ), 1, false ) . '> ' . esc_html( $label ) . '</label>';
		};
		echo '<form method="post" class="myias-card" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'myias_guard', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="myias_guard"><input type="hidden" name="do" value="settings"><h3>Réglages</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<fieldset class="myias-levels"><legend>En cas de problème bloquant</legend>' . $r( 'guard_mode', 'block', 'Bloquer la publication et me prévenir (recommandé)', $mode ) . $r( 'guard_mode', 'warn', 'Publier quand même et me prévenir', $mode ) . $r( 'guard_mode', 'off', 'Désactiver le garde-fou', $mode ) . '</fieldset>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo $c( 'guard_price', 'Vérifier les prix, promotions et réductions annoncés (WooCommerce)' ) . $c( 'guard_stock', 'Bloquer un produit en rupture de stock' ); // phpcs:ignore WordPress.Security.EscapeOutput
		$alc = self::opt( 'guard_alcohol' );
		echo '<fieldset class="myias-levels"><legend>Alcool (loi Évin)</legend>' . $r( 'guard_alcohol', 'auto', 'Détecter d’après le secteur et les catégories de produits', $alc ) . $r( 'guard_alcohol', 'on', 'Toujours appliquer', $alc ) . $r( 'guard_alcohol', 'off', 'Ne pas appliquer', $alc ) . '</fieldset>' . $c( 'guard_evin_auto', 'Ajouter automatiquement la mention « L’abus d’alcool est dangereux pour la santé… »' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="myias-block">Mots et expressions interdits <small class="myias-muted">(un par ligne ou séparés par des virgules)</small><textarea name="guard_words" rows="3" class="large-text">' . esc_textarea( self::opt( 'guard_words' ) ) . '</textarea></label><p><button class="button button-primary">Enregistrer</button></p></form>';
		do_action( 'myias_guard_after' );
	}
}
