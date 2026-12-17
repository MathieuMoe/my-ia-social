<?php
/**
 * Plugin Name:       MyIASocial
 * Plugin URI:        https://mam-com.com
 * Description:       Communication et marketing sur les réseaux sociaux avec l'IA, reliés à votre site : rédaction depuis vos articles et produits, calendrier et programmation, statistiques, clics et ventes attribués à chaque publication, calcul du retour sur investissement et conseiller IA commercial. Facebook, Instagram, Threads, LinkedIn, fiche Google, Pinterest, X, TikTok, YouTube, Bluesky, Mastodon, Telegram, Discord. Gratuit ; une clé de licence débloque la formule Pro.
 * Version:           2.12.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Mathieu Moe
 * Author URI:        https://mam-com.com
 * Text Domain:       myiasocial
 * License:           GPL-2.0-or-later
 * Update URI:        https://licences.mam-com.com/myiasocial
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'MYIAS_FILE' ) ) {
	return;
}

define( 'MYIAS_VERSION', '2.12.1' );
define( 'MYIAS_FILE', __FILE__ );
define( 'MYIAS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MYIAS_URL', plugin_dir_url( __FILE__ ) );
define( 'MYIAS_OPTION', 'myias_settings' );

/*
 * Formules : gratuite sans licence ; Pro avec une clé de licence valide sur ce site
 * (vérifiée chaque jour auprès de licences.mam-com.com).
 */
$myias_set   = get_option( MYIAS_OPTION, array() );
$myias_state = get_option( 'myias_license', array() );
$myias_pro   = is_array( $myias_set ) && ! empty( $myias_set['license_key'] ) && is_array( $myias_state ) && ! empty( $myias_state['valid'] );
define( 'MYIAS_PRO', (bool) apply_filters( 'myias_pro', $myias_pro ) );
define( 'MYIAS_TIER', MYIAS_PRO ? 'pro' : 'free' );
unset( $myias_set, $myias_state, $myias_pro );

require_once MYIAS_DIR . 'includes/main.php';
