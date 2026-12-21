<?php
/**
 * Messages clairs : traduit les erreurs techniques des réseaux (Meta, Google, TikTok, X…) en une phrase qui dit
 * ce qui se passe et quoi faire. Le détail technique reste disponible à la suite, pour le support.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_Help {

	/** Nom lisible du réseau. */
	private static function label( $network ) {
		$n = $network && class_exists( 'MYIAS_Networks' ) ? MYIAS_Networks::get( $network ) : null;
		$l = array( 'analytics' => 'Google Analytics', 'google' => 'Google', 'youtube' => 'YouTube' );
		return $n ? $n->label : ( $l[ $network ] ?? ( $network ? ucfirst( $network ) : 'Le réseau' ) );
	}

	/**
	 * Explication d'une erreur, ou null si elle est déjà claire.
	 *
	 * @return array|null array( kind, text )
	 */
	public static function explain( $msg, $network = '', $context = '' ) {
		$m    = (string) $msg;
		// Erreurs des IA (texte ou images) : elles sont déjà rédigées pour vous et ne viennent pas d'un réseau social.
		if ( preg_match( '/^(Google Gemini|Gemini|OpenAI|OpenRouter|Groq|Mistral|Claude|Anthropic|Z\.ai|MAM-COM IA|Aucune IA|L’IA|Les \d+ (images|générations))\b/u', $m ) ) {
			return null;
		}
		$net  = self::label( $network );
		// Pendant une connexion, un refus de l'application elle-même (identifiants du service de connexion) n'est pas une connexion expirée.
		if ( 'connect' === $context && preg_match( '/invalid_client|unauthorized_client|HTTP 401|Unauthorized/i', $m ) ) {
			return array( 'kind' => 'relay', 'text' => $net . ' a refusé l’application MyIASocial elle-même (réglage du service de connexion). Votre compte n’est pas en cause : MAM-COM doit vérifier la configuration. Réessayez plus tard ; si vous avez choisi un compte de marque YouTube, essayez aussi avec votre compte personnel.' );
		}
		$meta = in_array( $network, array( 'facebook', 'instagram', 'threads', '' ), true );
		$goog = in_array( $network, array( 'google', 'youtube', 'analytics' ), true );
		$rules = array(
			// Application Meta en attente de validation (accès standard, application non publiée).
			array( 'review', '/app (is )?not (currently )?(active|accessible|available)|application inactive|app not set ?up|not approved|has not been approved|requires? (advanced access|app review)|advanced access|app review|is not available to this app|application does not have (the )?(capability|permission)|\(#3\) application|feature is unavailable|not authorized to (use|access) this/i', $meta ? 'Connexion ' . $net . ' en cours de validation par Meta. L’application MyIASocial attend l’accès complet de Meta : en attendant, seuls les comptes de test peuvent l’utiliser. Réessayez bientôt, ou demandez à MAM-COM de vous ajouter comme testeur.' : $net . ' n’a pas encore validé l’application MyIASocial pour cette fonction. Réessayez bientôt ; en attendant, MAM-COM peut vous ajouter comme compte de test.' ),
			// Autorisation non accordée dans la fenêtre du réseau.
			array( 'scope', '/missing (permission|scope)|permission(s)? (error|denied|not granted)|insufficient(_| )(scope|permission)|ACCESS_TOKEN_SCOPE_INSUFFICIENT|scope_not_authorized|does not have permission|n’a pas l’autorisation|\(#10\)|\(#200\)/i', 'Une autorisation manque pour ' . $net . '. Reconnectez le compte dans Réseaux et, dans la fenêtre de ' . $net . ', cochez toutes les autorisations proposées (pour Facebook : « Modifier les paramètres », puis sélectionnez vos Pages et comptes Instagram). Si le problème persiste, l’application MyIASocial attend peut-être encore la validation du réseau.' ),
			// Connexion annulée ou refusée par la personne.
			array( 'cancel', '/connexion annul|access_denied|user (denied|cancel)|cancel(l)?ed|consent_required/i', $goog ? 'Connexion Google interrompue : la fenêtre a été fermée ou les autorisations refusées. Relancez la connexion et acceptez toutes les autorisations demandées. Si Google affiche « Cette application n’a pas été validée », prévenez MAM-COM.' : 'Connexion interrompue : la fenêtre de ' . $net . ' a été fermée ou l’autorisation refusée. Relancez la connexion et acceptez les autorisations demandées.' ),
			// Connexion Google bloquée (règles de l'organisation ; application validée par Google le 19/12/2026 pour YouTube et Analytics).
			array( 'google', '/admin_policy_enforced|org_internal|unverified|app_not_verified|has not completed the google verification|disallowed_useragent/i', 'Google bloque la connexion pour ce compte, le plus souvent à cause des règles de votre organisation Google Workspace. Essayez avec un compte Google personnel, ou demandez à l’administrateur de votre organisation d’autoriser MyIASocial. Si Google parle d’une application non validée, prévenez MAM-COM.' ),
			// Jeton expiré ou révoqué.
			array( 'expired', '/#190\b|\(#190\)|expired|invalid_grant|session has been invalidated|token (has )?(expired|been revoked)|invalid (access )?token|error validating access token|unauthorized|401/i', 'La connexion à ' . $net . ' a expiré ou a été retirée (mot de passe changé, accès révoqué). Reconnectez le compte dans Réseaux : vos publications reprendront aussitôt.' ),
			// Limites de débit.
			array( 'rate', '/\(#(4|17|32|613|80001|80002)\)|rate.?limit|too many (calls|requests)|quota|429|limit reached|spam_risk_too_many/i', $net . ' limite le nombre d’envois pour le moment. MyIASocial réessaiera automatiquement ; espacez les publications si cela se répète.' ),
			// Comptes introuvables.
			array( 'nopage', '/aucune page|no pages|aucun compte instagram|aucun établissement|aucune chaîne/i', 'Aucun compte publiable trouvé sur ' . $net . '. Vérifiez que vous êtes administrateur de la Page (ou que votre compte Instagram est professionnel et relié à une Page), et que vous l’avez bien sélectionné dans la fenêtre de connexion. Si tout est correct, l’application MyIASocial attend peut-être encore la validation de Meta.' ),
			// TikTok application non auditée.
			array( 'tiktok', '/unaudited_client|can only post to private/i', 'TikTok n’a pas encore validé MyIASocial : en attendant, les vidéos ne peuvent être publiées qu’en privé (« Moi uniquement »).' ),
			// X : crédits d'API.
			array( 'xcredits', '/CreditsDepleted|client-not-enrolled|payment required|402/i', 'X refuse la publication : les crédits d’API de l’application sont épuisés. MAM-COM est prévenu ; réessayez plus tard.' ),
			// API Google non activée.
			array( 'api', '/API non activée|has not been used in project|is disabled|SERVICE_DISABLED/i', 'Le service Google nécessaire n’est pas encore activé côté MyIASocial. MAM-COM doit l’activer ; réessayez plus tard.' ),
			// Média refusé.
			array( 'media', '/(image|video|vidéo|photo|media|média).{0,60}(invalid|not supported|unsupported|too (large|small|long|short)|format|ratio|resolution|refus|failed to (download|fetch|process))|aspect ratio/i', 'Le réseau a refusé l’image ou la vidéo (format, taille ou proportions). Essayez une image JPG ou PNG plus grande, ou une vidéo MP4 verticale pour TikTok, Reels et Shorts.' ),
			// Réseau injoignable.
			array( 'network', '/cURL error|timed out|could not resolve|injoignable|connection (refused|reset)/i', $net . ' ne répond pas pour le moment. MyIASocial réessaiera automatiquement.' ),
		);
		foreach ( $rules as $r ) {
			if ( preg_match( $r[1], $m ) ) {
				return array( 'kind' => $r[0], 'text' => $r[2] );
			}
		}
		return null;
	}

	/** Message clair suivi du détail technique (pour le support). */
	public static function friendly( $msg, $network = '', $context = '' ) {
		$msg = trim( (string) $msg );
		$x   = self::explain( $msg, $network, $context );
		if ( ! $x ) {
			return $msg;
		}
		return $x['text'] . ( $msg && $msg !== $x['text'] ? ' (Détail : ' . mb_substr( $msg, 0, 240 ) . ')' : '' );
	}

	public static function kind( $msg, $network = '' ) {
		$x = self::explain( $msg, $network );
		return $x ? $x['kind'] : '';
	}
}
