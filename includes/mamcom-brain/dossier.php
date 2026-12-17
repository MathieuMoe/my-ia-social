<?php
/**
 * Dossier de conformité MAM-COM (cœur commun 1.2.0).
 *
 * Chaque extension déclare ses vérifications (clé « compliance » de mamcom_brain_providers) ; le cœur y ajoute
 * des vérifications générales du site, range le tout par texte de loi, puis fige un dossier daté :
 * - empreinte SHA-256 des données du dossier (JSON canonique téléchargeable : chacun peut la recalculer) ;
 * - sceau facultatif (licence Pro) : seule l'empreinte et un résumé chiffré sont envoyés au serveur de licences,
 *   qui les enregistre avec la date et publie une page de vérification ; aucun détail du site ne part ;
 * - page imprimable (Imprimer / Enregistrer en PDF), historique des 12 derniers dossiers.
 *
 * C'est une aide à la conformité fondée sur des contrôles automatiques : elle ne remplace ni un audit
 * manuel ni un avis juridique, et le dossier le dit.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MAMCOM_Dossier', false ) ) {

	class MAMCOM_Dossier {

		const STORE  = 'mamcom_dossiers';
		const KEEP   = 12;

		public static function boot() {
			add_action( 'admin_post_mamcom_dossier_build', array( __CLASS__, 'handle_build' ) );
			add_action( 'admin_post_mamcom_dossier_view', array( __CLASS__, 'handle_view' ) );
			add_action( 'admin_post_mamcom_dossier_json', array( __CLASS__, 'handle_json' ) );
			add_action( 'admin_post_mamcom_dossier_seal', array( __CLASS__, 'handle_seal' ) );
			add_action( 'admin_post_mamcom_dossier_fix', array( __CLASS__, 'handle_fix' ) );
		}

		/** Domaines du dossier : libellé, texte, date d'application, ce qu'il demande (en clair). */
		public static function areas() {
			return array(
				'ai_act' => array(
					'label' => 'Intelligence artificielle : transparence',
					'law'   => 'Règlement (UE) 2024/1689 sur l’intelligence artificielle (AI Act), article 50',
					'since' => '2026-08-02',
					'what'  => 'Une personne doit savoir qu’elle échange avec une IA, sauf si c’est évident. Délai supplémentaire jusqu’au 2 décembre 2026 pour certains outils déjà en service avant le 2 août 2026.',
				),
				'access' => array(
					'label' => 'Accessibilité numérique',
					'law'   => 'Directive (UE) 2019/882 (European Accessibility Act) ; en France, RGAA 4.1',
					'since' => '2025-06-28',
					'what'  => 'Les sites de vente en ligne doivent être utilisables par les personnes handicapées et informer sur leur accessibilité. Les micro-entreprises de services (moins de 10 personnes et 2 M€ de chiffre d’affaires ou de bilan) en sont exemptées.',
				),
				'green'  => array(
					'label' => 'Allégations environnementales',
					'law'   => 'Directive (UE) 2024/825 (protection des consommateurs pour la transition verte)',
					'since' => '2026-09-27',
					'what'  => 'Plus d’allégation générique (« vert », « écologique », « neutre en carbone »…) sans preuve d’une excellente performance environnementale reconnue ; un chiffre doit être précis, vérifiable et daté.',
				),
				'gdpr'   => array(
					'label' => 'Données personnelles',
					'law'   => 'Règlement (UE) 2016/679 (RGPD) et règles sur les cookies (directive 2002/58/CE)',
					'since' => '2018-05-25',
					'what'  => 'Informer clairement, ne garder que le temps nécessaire, demander le consentement avant les traceurs qui ne sont pas indispensables.',
				),
				'site'   => array(
					'label' => 'Informations obligatoires et sécurité du site',
					'law'   => 'Directive 2000/31/CE (commerce électronique) et droit national (en France, LCEN art. 6 et Code de la consommation)',
					'since' => '',
					'what'  => 'Identité de l’éditeur, conditions de vente, connexion sécurisée.',
				),
			);
		}

		public static function statuses() {
			return array(
				'ok'   => array( 'Conforme', '#047857', '✓' ),
				'warn' => array( 'À améliorer', '#b45309', '!' ),
				'fail' => array( 'Non conforme', '#b32d2e', '✕' ),
				'info' => array( 'Pour information', '#4b5563', 'i' ),
				'todo' => array( 'À vérifier à la main', '#4b5563', '?' ),
			);
		}

		/* ------------------------------------------------------------------ */
		/* Vérifications générales                                             */
		/* ------------------------------------------------------------------ */

		/** Page publiée dont l'adresse ou le titre correspond, ou null. */
		private static function find_page( $regex ) {
			$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 300, 'fields' => 'ids', 'no_found_rows' => true ) );
			foreach ( $pages as $id ) {
				$p = get_post( $id );
				if ( preg_match( $regex, $p->post_name . ' ' . remove_accents( $p->post_title ) ) ) {
					return $p;
				}
			}
			return null;
		}

		public static function core_checks() {
			$out = array();
			// RGPD : politique de confidentialité.
			$pid = (int) get_option( 'wp_page_for_privacy_policy' );
			$pub = $pid && 'publish' === get_post_status( $pid );
			$out[] = array(
				'area'     => 'gdpr',
				'id'       => 'privacy_page',
				'label'    => 'Politique de confidentialité publiée',
				'status'   => $pub ? 'ok' : 'fail',
				'evidence' => $pub ? 'Page « ' . get_the_title( $pid ) . ' » : ' . get_permalink( $pid ) : 'Aucune page de confidentialité publiée n’est déclarée dans Réglages → Confidentialité.',
				'fix'      => $pub ? '' : 'Créez ou choisissez la page dans Réglages → Confidentialité, complétez-la avec le guide proposé par WordPress (vos extensions y ajoutent leur paragraphe), puis publiez-la.',
				'link'     => admin_url( 'options-privacy.php' ),
			);
			// Site : HTTPS.
			$https = 0 === stripos( home_url(), 'https://' );
			$out[] = array(
				'area'     => 'site',
				'id'       => 'https',
				'label'    => 'Connexion sécurisée (HTTPS)',
				'status'   => $https ? 'ok' : 'fail',
				'evidence' => 'Adresse du site : ' . home_url(),
				'fix'      => $https ? '' : 'Activez le certificat SSL chez votre hébergeur, puis passez l’adresse du site en https:// dans Réglages → Général.',
				'link'     => admin_url( 'options-general.php' ),
			);
			// Site : mentions légales.
			$legal = self::find_page( '/mentions[- ]legales|legal[- ]notice|aviso[- ]legal|impressum|note[- ]legali/i' );
			$out[] = array(
				'area'     => 'site',
				'id'       => 'legal_notice',
				'label'    => 'Mentions légales (identité de l’éditeur, hébergeur)',
				'status'   => $legal ? 'ok' : 'warn',
				'evidence' => $legal ? 'Page « ' . $legal->post_title . ' » : ' . get_permalink( $legal ) : 'Aucune page publiée intitulée « Mentions légales » (ou équivalent) n’a été trouvée.',
				'fix'      => $legal ? '' : 'Publiez une page « Mentions légales » : raison sociale, adresse, numéro d’immatriculation, directeur de la publication, hébergeur, contact ; reliez-la au pied de page.',
				'link'     => admin_url( 'edit.php?post_type=page' ),
			);
			// Site : conditions de vente (boutique).
			if ( class_exists( 'WooCommerce' ) ) {
				$tid   = (int) get_option( 'woocommerce_terms_page_id' );
				$terms = $tid && 'publish' === get_post_status( $tid ) ? get_post( $tid ) : self::find_page( '/conditions[- ]generales|\bcgv\b|terms|condiciones/i' );
				$out[] = array(
					'area'     => 'site',
					'id'       => 'terms',
					'label'    => 'Conditions générales de vente',
					'status'   => $terms ? 'ok' : 'fail',
					'evidence' => $terms ? 'Page « ' . $terms->post_title . ' » : ' . get_permalink( $terms ) : 'Aucune page de conditions de vente trouvée.',
					'fix'      => $terms ? '' : 'Publiez vos conditions générales de vente (prix, livraison, droit de rétractation de 14 jours, garanties légales, médiation) et choisissez-les dans WooCommerce → Réglages → Avancé.',
					'link'     => admin_url( 'admin.php?page=wc-settings&tab=advanced' ),
				);
			}
			// Accessibilité : déclaration publiée.
			$decl  = self::find_page( '/accessibilit/i' );
			$out[] = array(
				'area'     => 'access',
				'id'       => 'statement',
				'label'    => 'Déclaration d’accessibilité publiée',
				'status'   => $decl ? 'ok' : 'warn',
				'evidence' => $decl ? 'Page « ' . $decl->post_title . ' » : ' . get_permalink( $decl ) : 'Aucune page publiée sur l’accessibilité n’a été trouvée.',
				'fix'      => $decl ? '' : 'Publiez une page qui décrit l’accessibilité du site (état de conformité, contenus non accessibles, contact, voies de recours) et reliez-la au pied de page. My IA Doctor Pro en prépare le brouillon à partir de son audit.',
				'link'     => admin_url( 'edit.php?post_type=page' ),
			);
			$out[] = array(
				'area'     => 'access',
				'id'       => 'manual',
				'label'    => 'Contrôle manuel (clavier, lecteur d’écran, contrastes, sens des contenus)',
				'status'   => 'info',
				'evidence' => 'Les contrôles automatiques couvrent environ un tiers des critères.',
				'fix'      => 'Parcourez au clavier seul l’achat complet (recherche, fiche produit, panier, paiement) et faites relire le site par une personne qui utilise un lecteur d’écran ou par un auditeur.',
				'link'     => '',
			);
			return $out;
		}

		/* ------------------------------------------------------------------ */
		/* Construction                                                        */
		/* ------------------------------------------------------------------ */

		/** Vérifications de toutes les extensions + générales, rangées et normalisées. */
		public static function checks( $fresh = false ) {
			$all = array();
			foreach ( self::core_checks() as $c ) {
				$c['by'] = 'Vérification générale';
				$all[]   = $c;
			}
			foreach ( MAMCOM_Brain::providers() as $slug => $p ) {
				if ( ! $p['compliance'] ) {
					continue;
				}
				try {
					$list = call_user_func( $p['compliance'], (bool) $fresh );
				} catch ( \Throwable $e ) {
					$list = array( array( 'area' => 'site', 'id' => 'error', 'label' => 'Vérifications de ' . $p['label'], 'status' => 'todo', 'evidence' => 'Erreur pendant la vérification : ' . $e->getMessage() ) );
				}
				foreach ( (array) $list as $c ) {
					if ( is_array( $c ) && ! empty( $c['label'] ) ) {
						$c['by'] = $p['label'];
						$c['id'] = $slug . ':' . ( isset( $c['id'] ) ? $c['id'] : md5( $c['label'] ) );
						$all[]   = $c;
					}
				}
			}
			$areas = self::areas();
			$st    = self::statuses();
			$out   = array();
			foreach ( $all as $c ) {
				$area  = isset( $areas[ $c['area'] ?? '' ] ) ? $c['area'] : 'site';
				$out[] = array(
					'area'     => $area,
					'id'       => (string) $c['id'],
					'label'    => wp_strip_all_tags( (string) $c['label'] ),
					'status'   => isset( $st[ $c['status'] ?? '' ] ) ? $c['status'] : 'todo',
					'evidence' => wp_strip_all_tags( (string) ( $c['evidence'] ?? '' ) ),
					'fix'      => wp_strip_all_tags( (string) ( $c['fix'] ?? '' ) ),
					'link'     => esc_url_raw( (string) ( $c['link'] ?? '' ) ),
					'by'       => (string) $c['by'],
				);
			}
			return $out;
		}

		/** État d'un domaine : non conforme > à améliorer > à vérifier > conforme (les informations ne comptent pas). */
		public static function area_status( array $checks ) {
			$rank = array( 'fail' => 4, 'warn' => 3, 'todo' => 2, 'ok' => 1 );
			$best = '';
			$r    = 0;
			foreach ( $checks as $c ) {
				if ( isset( $rank[ $c['status'] ] ) && $rank[ $c['status'] ] > $r ) {
					$r    = $rank[ $c['status'] ];
					$best = $c['status'];
				}
			}
			return $best ? $best : 'info';
		}

		public static function summary( array $checks ) {
			$s = array( 'ok' => 0, 'warn' => 0, 'fail' => 0, 'info' => 0, 'todo' => 0, 'areas' => array() );
			$by = array();
			foreach ( $checks as $c ) {
				++$s[ $c['status'] ];
				$by[ $c['area'] ][] = $c;
			}
			foreach ( array_keys( self::areas() ) as $a ) {
				if ( isset( $by[ $a ] ) ) {
					$s['areas'][ $a ] = self::area_status( $by[ $a ] );
				}
			}
			return $s;
		}

		/** Fige un dossier : données, empreinte, enregistrement dans l'historique. */
		public static function build( $fresh = true ) {
			$checks = self::checks( $fresh );
			$tools  = array();
			foreach ( MAMCOM_Brain::providers() as $p ) {
				$tools[] = trim( $p['label'] . ' ' . $p['version'] );
			}
			$user = wp_get_current_user();
			$data = array(
				'format'    => 'mamcom-dossier/1',
				'site'      => home_url( '/' ),
				'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'generated' => gmdate( 'c' ),
				'by'        => $user && $user->exists() ? $user->display_name : '',
				'core'      => MAMCOM_Brain::$version,
				'tools'     => $tools,
				'areas'     => self::areas(),
				'checks'    => $checks,
				'summary'   => self::summary( $checks ),
			);
			$json = self::canonical( $data );
			$doc  = array(
				'id'     => strtolower( wp_generate_password( 10, false, false ) ),
				'sha256' => hash( 'sha256', $json ),
				'json'   => $json,
				'seal'   => null,
			);
			$list = self::all();
			array_unshift( $list, $doc );
			update_option( self::STORE, array_slice( $list, 0, self::KEEP ), false );
			return $doc;
		}

		/** JSON stable (clés dans l'ordre d'écriture, sans échappement des barres ni de l'Unicode). */
		public static function canonical( array $data ) {
			return (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		public static function all() {
			$l = get_option( self::STORE, array() );
			return is_array( $l ) ? $l : array();
		}

		public static function get( $id ) {
			foreach ( self::all() as $d ) {
				if ( $d['id'] === $id ) {
					return $d;
				}
			}
			return null;
		}

		private static function save( array $doc ) {
			$list = self::all();
			foreach ( $list as $i => $d ) {
				if ( $d['id'] === $doc['id'] ) {
					$list[ $i ] = $doc;
				}
			}
			update_option( self::STORE, $list, false );
		}

		/* ------------------------------------------------------------------ */
		/* Corrections                                                         */
		/* ------------------------------------------------------------------ */

		/** Vérification en direct par son identifiant (« extension:point » ou « core:point »), ou null. */
		public static function live_check( $id ) {
			foreach ( self::checks( false ) as $c ) {
				if ( $c['id'] === $id ) {
					return $c;
				}
			}
			return null;
		}

		/** Points à corriger (non conformes d'abord). */
		public static function to_fix( array $checks ) {
			$out = array_values( array_filter( $checks, function ( $c ) {
				return 'fail' === $c['status'] || 'warn' === $c['status'];
			} ) );
			usort( $out, function ( $a, $b ) {
				return ( 'fail' === $b['status'] ) <=> ( 'fail' === $a['status'] );
			} );
			return $out;
		}

		/** Correction automatique déclarée par une extension pour ce point, ou null. */
		public static function fix_def( $check_id ) {
			$parts = explode( ':', (string) $check_id, 2 );
			if ( 2 !== count( $parts ) ) {
				return null;
			}
			$p = MAMCOM_Brain::providers()[ $parts[0] ] ?? null;
			$f = $p ? ( $p['fixes'][ $parts[1] ] ?? null ) : null;
			return is_array( $f ) && isset( $f['run'] ) && is_callable( $f['run'] ) ? $f + array( 'label' => 'Correction', 'by' => $p['label'] ) : null;
		}

		/** Liste des corrections automatiques disponibles : id du point => libellé. */
		public static function fixes_available() {
			$out = array();
			foreach ( MAMCOM_Brain::providers() as $slug => $p ) {
				foreach ( $p['fixes'] as $id => $f ) {
					if ( is_array( $f ) && isset( $f['run'] ) && is_callable( $f['run'] ) ) {
						$out[ $slug . ':' . $id ] = (string) ( $f['label'] ?? 'Correction' );
					}
				}
			}
			return $out;
		}

		/**
		 * Applique une correction déclarée (appelée par l'agent de My IA Doctor, après validation de l'utilisateur).
		 *
		 * @return array [ ok, message, data ] (data sert à annuler)
		 */
		public static function run_fix( $check_id ) {
			$f = self::fix_def( $check_id );
			if ( ! $f ) {
				return array( 'ok' => false, 'message' => 'Aucune correction automatique pour ce point : il se corrige autrement (voir « quoi faire » dans le dossier).' );
			}
			try {
				$r = call_user_func( $f['run'] );
			} catch ( \Throwable $e ) {
				return array( 'ok' => false, 'message' => 'Correction impossible : ' . $e->getMessage() );
			}
			return is_array( $r ) ? $r + array( 'ok' => false, 'message' => '', 'data' => null ) : array( 'ok' => (bool) $r, 'message' => '', 'data' => null );
		}

		public static function undo_fix( $check_id, $data ) {
			$f = self::fix_def( $check_id );
			if ( ! $f || ! isset( $f['undo'] ) || ! is_callable( $f['undo'] ) ) {
				return array( 'ok' => false, 'message' => 'Cette correction ne peut pas être annulée automatiquement.' );
			}
			try {
				$r = call_user_func( $f['undo'], $data );
			} catch ( \Throwable $e ) {
				return array( 'ok' => false, 'message' => 'Annulation impossible : ' . $e->getMessage() );
			}
			return is_array( $r ) ? $r : array( 'ok' => (bool) $r, 'message' => $r ? 'Correction annulée.' : 'Annulation impossible.' );
		}

		/** Assistant qui corrige (My IA Doctor) : [ label, callable ] ou null. */
		public static function fixer() {
			foreach ( MAMCOM_Brain::providers() as $p ) {
				if ( $p['fixer'] ) {
					return array( 'label' => $p['label'], 'run' => $p['fixer'] );
				}
			}
			return null;
		}

		public static function fix_url( $check_id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=mamcom_dossier_fix&check=' . rawurlencode( $check_id ) ), 'mamcom_dossier' );
		}

		/** « Corriger avec My IA Doctor » : un point, ou tous (check=all). */
		public static function handle_fix() {
			self::guard();
			$id     = isset( $_GET['check'] ) ? sanitize_text_field( wp_unslash( $_GET['check'] ) ) : '';
			$checks = self::to_fix( self::checks( false ) );
			if ( 'all' !== $id ) {
				$checks = array_values( array_filter( $checks, function ( $c ) use ( $id ) {
					return $c['id'] === $id;
				} ) );
			}
			if ( ! $checks ) {
				self::notice( true, 'Ce point est déjà corrigé : établissez un nouveau dossier pour le constater.' );
				wp_safe_redirect( self::back() );
				exit;
			}
			$fx = self::fixer();
			if ( ! $fx ) {
				wp_safe_redirect( $checks[0]['link'] ? $checks[0]['link'] : self::back() );
				exit;
			}
			$url = call_user_func( $fx['run'], $checks );
			wp_safe_redirect( $url ? $url : self::back() );
			exit;
		}

		/* ------------------------------------------------------------------ */
		/* Sceau                                                               */
		/* ------------------------------------------------------------------ */

		/** Première licence valide parmi les extensions installées : [ key, product, server ] ou null. */
		public static function licence() {
			foreach ( MAMCOM_Brain::providers() as $p ) {
				if ( ! $p['licence'] ) {
					continue;
				}
				try {
					$l = call_user_func( $p['licence'] );
				} catch ( \Throwable $e ) {
					$l = null;
				}
				if ( is_array( $l ) && ! empty( $l['key'] ) ) {
					return $l + array( 'product' => '', 'server' => '' );
				}
			}
			return null;
		}

		/**
		 * Envoie l'empreinte (et le résumé chiffré, sans aucun détail du site) au serveur MAM-COM.
		 *
		 * @return true|WP_Error
		 */
		public static function seal( $id ) {
			$doc = self::get( $id );
			if ( ! $doc ) {
				return new WP_Error( 'mamcom_dossier', 'Dossier introuvable.' );
			}
			if ( ! empty( $doc['seal']['id'] ) ) {
				return true;
			}
			$lic = self::licence();
			if ( ! $lic ) {
				return new WP_Error( 'mamcom_dossier', 'Le sceau demande une licence Pro active d’une extension MAM-COM.' );
			}
			if ( empty( $lic['server'] ) ) {
				return new WP_Error( 'mamcom_dossier', 'Adresse du serveur de licences inconnue.' );
			}
			$data = json_decode( $doc['json'], true );
			$r    = wp_remote_post( untrailingslashit( $lic['server'] ) . '/api/seal', array(
				'timeout' => 20,
				'body'    => array(
					'key'      => $lic['key'],
					'product'  => $lic['product'],
					'site_url' => home_url( '/' ),
					'sha256'   => $doc['sha256'],
					'summary'  => wp_json_encode( $data['summary'] ?? array() ),
				),
			) );
			if ( is_wp_error( $r ) ) {
				return new WP_Error( 'mamcom_dossier', 'Serveur MAM-COM injoignable : ' . $r->get_error_message() );
			}
			$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
			if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) || empty( $j['id'] ) ) {
				return new WP_Error( 'mamcom_dossier', ! empty( $j['message'] ) ? (string) $j['message'] : 'Le serveur MAM-COM n’a pas accepté le sceau (code ' . (int) wp_remote_retrieve_response_code( $r ) . ').' );
			}
			$doc['seal'] = array( 'id' => (string) $j['id'], 'at' => (string) $j['at'], 'url' => esc_url_raw( (string) $j['verify_url'] ), 'sig' => (string) ( $j['sig'] ?? '' ) );
			self::save( $doc );
			return true;
		}

		/* ------------------------------------------------------------------ */
		/* Écrans                                                              */
		/* ------------------------------------------------------------------ */

		private static function guard() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Accès refusé.' );
			}
			check_admin_referer( 'mamcom_dossier' );
		}

		private static function back() {
			$b = isset( $_REQUEST['back'] ) ? esc_url_raw( wp_unslash( $_REQUEST['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			return $b ? wp_validate_redirect( $b, admin_url() ) : admin_url();
		}

		private static function notice( $ok, $msg, $link = '' ) {
			set_transient( 'mamcom_brain_notice_' . get_current_user_id(), array( 'ok' => (bool) $ok, 'message' => $msg, 'link' => $link ), 120 );
		}

		public static function view_url( $id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=mamcom_dossier_view&id=' . rawurlencode( $id ) ), 'mamcom_dossier' );
		}

		public static function handle_build() {
			self::guard();
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			$doc = self::build( true );
			$msg = 'Dossier de conformité établi.';
			if ( ! empty( $_POST['seal'] ) && self::licence() ) { // phpcs:ignore WordPress.Security.NonceVerification
				$s   = self::seal( $doc['id'] );
				$msg = is_wp_error( $s ) ? 'Dossier établi, mais pas scellé : ' . $s->get_error_message() : 'Dossier établi et scellé par MAM-COM.';
			}
			self::notice( true, $msg, self::view_url( $doc['id'] ) );
			wp_safe_redirect( self::back() );
			exit;
		}

		public static function handle_seal() {
			self::guard();
			$id = isset( $_REQUEST['id'] ) ? sanitize_key( wp_unslash( $_REQUEST['id'] ) ) : '';
			$s  = self::seal( $id );
			self::notice( ! is_wp_error( $s ), is_wp_error( $s ) ? $s->get_error_message() : 'Dossier scellé par MAM-COM.', self::view_url( $id ) );
			wp_safe_redirect( self::back() );
			exit;
		}

		public static function handle_json() {
			self::guard();
			$doc = self::get( isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '' );
			if ( ! $doc ) {
				wp_die( 'Dossier introuvable.' );
			}
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="dossier-conformite-' . gmdate( 'Y-m-d', strtotime( json_decode( $doc['json'], true )['generated'] ) ) . '-' . $doc['id'] . '.json"' );
			echo $doc['json']; // phpcs:ignore WordPress.Security.EscapeOutput -- données figées dont on publie l'empreinte (octets inchangés)
			exit;
		}

		/** Dossier imprimable (page autonome). */
		public static function handle_view() {
			self::guard();
			$doc = self::get( isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '' );
			if ( ! $doc ) {
				wp_die( 'Dossier introuvable.' );
			}
			$d     = json_decode( $doc['json'], true );
			$st    = self::statuses();
			$areas = $d['areas'];
			$by    = array();
			foreach ( $d['checks'] as $c ) {
				$by[ $c['area'] ][] = $c;
			}
			$when = wp_date( 'j F Y à H:i', strtotime( $d['generated'] ) );
			$fx   = self::fixer();
			$pill = function ( $s ) use ( $st ) {
				return '<span class="pill" style="background:' . esc_attr( $st[ $s ][1] ) . '">' . esc_html( $st[ $s ][2] . ' ' . $st[ $s ][0] ) . '</span>';
			};
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			$json_url = wp_nonce_url( admin_url( 'admin-post.php?action=mamcom_dossier_json&id=' . rawurlencode( $doc['id'] ) ), 'mamcom_dossier' );
			echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( 'Dossier de conformité — ' . $d['name'] . ' — ' . wp_date( 'Y-m-d', strtotime( $d['generated'] ) ) ) . '</title><style>'
				. 'body{font:14px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1f2937;max-width:860px;margin:24px auto;padding:0 20px}h1{font-size:24px;margin:0 0 4px}h2{font-size:18px;margin:28px 0 4px;padding-top:12px;border-top:2px solid #e5e7eb;display:flex;gap:10px;align-items:center;flex-wrap:wrap}'
				. '.muted{color:#6b7280}.law{color:#4b5563;font-size:13px;margin:0 0 10px}.pill{color:#fff;border-radius:999px;padding:2px 10px;font-size:12px;font-weight:600;white-space:nowrap}'
				. 'table{width:100%;border-collapse:collapse;margin:6px 0 4px}td{border-top:1px solid #eee;padding:8px 6px;vertical-align:top}td.s{width:150px}.ev{color:#374151;font-size:13px}.fx{font-size:13px;margin-top:4px}.by{color:#9ca3af;font-size:12px}'
				. '.box{border:1px solid #e5e7eb;border-radius:10px;padding:12px 14px;margin:14px 0}.sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px;margin:14px 0}.sum>div{border:1px solid #e5e7eb;border-radius:10px;padding:10px}'
				. '.np{font-size:13px;margin-top:4px}code{font-size:12px;word-break:break-all;background:#f3f4f6;padding:2px 4px;border-radius:4px}.bar{display:flex;gap:8px;margin:0 0 16px}.bar a,.bar button{font:inherit;padding:8px 12px;border-radius:8px;border:1px solid #2563eb;background:#2563eb;color:#fff;text-decoration:none;cursor:pointer}.bar a.sec{background:#fff;color:#2563eb}'
				. '@media print{.bar,.np{display:none}body{margin:0;max-width:none}h2{break-after:avoid}tr{break-inside:avoid}a{color:inherit;text-decoration:none}}'
				. '</style></head><body>';
			echo '<div class="bar"><button onclick="window.print()">Imprimer / Enregistrer en PDF</button><a class="sec" href="' . esc_url( $json_url ) . '">Données du dossier (JSON)</a><a class="sec" href="' . esc_url( self::back() !== admin_url() ? self::back() : admin_url() ) . '">Retour</a></div>';
			echo '<h1>Dossier de conformité 2026</h1><div class="muted">' . esc_html( $d['name'] ) . ' · ' . esc_html( $d['site'] ) . '<br>Établi le ' . esc_html( $when ) . ( $d['by'] ? ' par ' . esc_html( $d['by'] ) : '' ) . ' · outils : ' . esc_html( implode( ', ', $d['tools'] ) ) . '</div>';
			echo '<div class="sum">';
			foreach ( $areas as $k => $a ) {
				if ( isset( $d['summary']['areas'][ $k ] ) ) {
					echo '<div><div style="font-weight:600;margin-bottom:6px">' . esc_html( $a['label'] ) . '</div>' . $pill( $d['summary']['areas'][ $k ] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
			}
			echo '</div><p class="muted">' . (int) $d['summary']['ok'] . ' point(s) conforme(s), ' . (int) $d['summary']['warn'] . ' à améliorer, ' . (int) $d['summary']['fail'] . ' non conforme(s), ' . (int) $d['summary']['todo'] . ' à vérifier à la main.</p>';
			foreach ( $areas as $k => $a ) {
				if ( empty( $by[ $k ] ) ) {
					continue;
				}
				echo '<h2>' . esc_html( $a['label'] ) . ' ' . $pill( $d['summary']['areas'][ $k ] ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<p class="law">' . esc_html( $a['law'] ) . ( $a['since'] ? ' · applicable depuis le ' . esc_html( wp_date( 'j F Y', strtotime( $a['since'] . ' 12:00' ) ) ) : '' ) . '<br>' . esc_html( $a['what'] ) . '</p><table>';
				foreach ( $by[ $k ] as $c ) {
					echo '<tr><td class="s">' . $pill( $c['status'] ) . '</td><td><strong>' . esc_html( $c['label'] ) . '</strong> <span class="by">· ' . esc_html( $c['by'] ) . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput
						. ( $c['evidence'] ? '<div class="ev">' . esc_html( $c['evidence'] ) . '</div>' : '' )
						. ( $c['fix'] ? '<div class="fx">➜ ' . esc_html( $c['fix'] ) . '</div>' : '' )
						. ( $fx && in_array( $c['status'], array( 'fail', 'warn' ), true ) ? '<div class="np"><a href="' . esc_url( self::fix_url( $c['id'] ) ) . '">🩺 Corriger avec ' . esc_html( $fx['label'] ) . '</a></div>' : '' ) . '</td></tr>';
				}
				echo '</table>';
			}
			echo '<div class="box"><strong>Authenticité</strong><br>Empreinte SHA-256 des données du dossier : <code>' . esc_html( $doc['sha256'] ) . '</code><br>';
			if ( ! empty( $doc['seal']['id'] ) ) {
				echo 'Scellé par MAM-COM le ' . esc_html( wp_date( 'j F Y à H:i', strtotime( $doc['seal']['at'] ) ) ) . ' (référence ' . esc_html( $doc['seal']['id'] ) . ') : vérification publique sur <a href="' . esc_url( $doc['seal']['url'] ) . '">' . esc_html( $doc['seal']['url'] ) . '</a>.';
			} else {
				echo 'Non scellé : l’empreinte permet de prouver que le dossier n’a pas été modifié, mais sa date n’est attestée par aucun tiers.';
			}
			echo '<br><span class="muted">Pour vérifier : téléchargez les données (JSON) et calculez leur empreinte SHA-256 (par exemple <code>Get-FileHash -Algorithm SHA256</code> sous Windows ou <code>sha256sum</code>) ; elle doit être identique.</span></div>';
			echo '<p class="muted" style="font-size:12px">Ce dossier rassemble des contrôles automatiques réalisés par les extensions MAM-COM à la date indiquée. Il aide à préparer et à prouver la mise en conformité mais ne constitue ni un audit complet, ni une certification, ni un avis juridique ; les points « à vérifier à la main » et l’interprétation des textes relèvent de vous et, au besoin, d’un professionnel du droit ou de l’accessibilité.</p>';
			echo '</body></html>';
			exit;
		}

		/** Carte de la Vue d'ensemble : état en direct par domaine + historique. */
		public static function card( $back ) {
			$checks = self::checks( false );
			$sum    = self::summary( $checks );
			$st     = self::statuses();
			$lic    = self::licence();
			echo '<div class="mb-card"><h3>Dossier de conformité 2026</h3><p class="mb-muted" style="margin-top:0">IA (AI Act), accessibilité (EAA), allégations environnementales (directive 2024/825), données personnelles (RGPD) : ce que vos outils vérifient, rassemblé dans un dossier daté à garder ou à montrer.</p><div class="mb-acts" style="margin:0 0 10px">';
			foreach ( self::areas() as $k => $a ) {
				if ( isset( $sum['areas'][ $k ] ) ) {
					$s = $sum['areas'][ $k ];
					echo '<span style="border:1px solid ' . esc_attr( $st[ $s ][1] ) . ';color:' . esc_attr( $st[ $s ][1] ) . ';border-radius:999px;padding:2px 10px;font-size:12px">' . esc_html( $st[ $s ][2] . ' ' . $a['label'] ) . '</span>';
				}
			}
			echo '</div>';
			$todo = self::to_fix( $checks );
			$fx   = self::fixer();
			if ( $todo ) {
				echo '<ul style="margin:0 0 10px 18px;list-style:disc">';
				foreach ( array_slice( $todo, 0, 5 ) as $c ) {
					echo '<li><strong>' . esc_html( $c['label'] ) . '</strong> — ' . esc_html( $c['fix'] ? $c['fix'] : $c['evidence'] ) . ( $fx ? ' <a href="' . esc_url( add_query_arg( 'back', rawurlencode( $back ), self::fix_url( $c['id'] ) ) ) . '">Corriger avec ' . esc_html( $fx['label'] ) . '</a>' . ( $c['link'] ? ' · <a href="' . esc_url( $c['link'] ) . '">ou à la main</a>' : '' ) : ( $c['link'] ? ' <a href="' . esc_url( $c['link'] ) . '">Corriger</a>' : '' ) ) . '</li>';
				}
				echo '</ul>';
				if ( $fx ) {
					echo '<p style="margin:0 0 10px"><a class="button" href="' . esc_url( add_query_arg( 'back', rawurlencode( $back ), self::fix_url( 'all' ) ) ) . '">🩺 Tout corriger avec ' . esc_html( $fx['label'] ) . ' (' . count( $todo ) . ' point' . ( count( $todo ) > 1 ? 's' : '' ) . ')</a> <span class="mb-muted">L’agent propose chaque correction ; rien n’est appliqué sans votre accord, tout s’annule.</span></p>';
				} else {
					echo '<p class="mb-muted" style="margin:0 0 10px">💡 <a href="https://mam-com.com/my-ia-doctor/" target="_blank" rel="noopener">My IA Doctor</a> corrige ces points avec vous : accessibilité, cookies, pages obligatoires en brouillon, allégations à reformuler, réglages de vos extensions.</p>';
				}
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mb-acts" style="margin:0">';
			wp_nonce_field( 'mamcom_dossier' );
			echo '<input type="hidden" name="action" value="mamcom_dossier_build"><input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
			echo '<button type="submit" class="button button-primary">Établir le dossier</button>';
			if ( $lic ) {
				echo '<label><input type="checkbox" name="seal" value="1" checked> Le faire sceller par MAM-COM (seule l’empreinte est envoyée)</label>';
			} else {
				echo '<span class="mb-muted">Le sceau daté par MAM-COM est réservé aux licences Pro.</span>';
			}
			echo '</form><p class="mb-muted" style="font-size:12px;margin:8px 0 0">Les analyses sont relancées au moment d’établir le dossier (une à deux minutes). Contrôles automatiques : ni audit complet, ni avis juridique.</p>';
			$list = self::all();
			if ( $list ) {
				echo '<table class="widefat striped" style="margin-top:10px"><tbody>';
				foreach ( array_slice( $list, 0, 5 ) as $doc ) {
					$d  = json_decode( $doc['json'], true );
					$sm = $d['summary'];
					echo '<tr><td>' . esc_html( wp_date( 'j M Y H:i', strtotime( $d['generated'] ) ) ) . '</td><td>' . (int) $sm['fail'] . ' non conforme(s), ' . (int) $sm['warn'] . ' à améliorer</td><td>' . ( ! empty( $doc['seal']['id'] ) ? '🔏 scellé' : '—' ) . '</td><td style="text-align:right"><a href="' . esc_url( self::view_url( $doc['id'] ) ) . '" target="_blank">Ouvrir</a>';
					if ( empty( $doc['seal']['id'] ) && $lic ) {
						echo ' · <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mamcom_dossier_seal&id=' . rawurlencode( $doc['id'] ) . '&back=' . rawurlencode( $back ) ), 'mamcom_dossier' ) ) . '">Sceller</a>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table>';
			}
			echo '</div>';
		}
	}
}
