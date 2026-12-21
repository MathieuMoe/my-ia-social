<?php
/**
 * Chargement de MyIASocial.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'settings', 'ai', 'db', 'network', 'accounts', 'posts', 'links', 'metrics', 'studio', 'imagegen', 'advisor', 'license', 'updater', 'rest', 'admin', 'pdf', 'mcp', 'agency', 'guard', 'agents', 'inbox', 'shop', 'boost', 'trends', 'lang', 'suggest', 'triggers', 'aiact', 'seo', 'geo', 'analytics', 'help', 'wizard', 'keyring', 'brain' ) as $myias_f ) {
	require_once MYIAS_DIR . 'includes/class-myias-' . $myias_f . '.php';
}
require_once MYIAS_DIR . 'includes/mamcom-brain/loader.php';
foreach ( glob( MYIAS_DIR . 'includes/networks/class-myias-net-*.php' ) as $myias_f ) {
	require_once $myias_f;
}
unset( $myias_f );

register_activation_hook( MYIAS_FILE, 'myias_activate' );
register_deactivation_hook( MYIAS_FILE, 'myias_deactivate' );

function myias_activate() {
	MYIAS_DB::install();
	MYIAS_Links::rewrite();
	flush_rewrite_rules();
	myias_schedule();
	MYIAS_Settings::site_secret();
	if ( ! get_option( 'myias_wizard_done' ) ) {
		update_option( 'myias_wizard_redirect', 1, false );
	}
}

function myias_deactivate() {
	foreach ( array( 'myias_tick', 'myias_hourly', 'myias_daily', 'myias_weekly', 'myias_license_check' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	flush_rewrite_rules();
}

/** Tâches planifiées : publication (5 min), statistiques (1 h), synthèses (jour), conseiller et rapport (semaine). */
function myias_schedule() {
	$plan = array( 'myias_tick' => 'myias_5min', 'myias_hourly' => 'hourly', 'myias_daily' => 'daily', 'myias_weekly' => 'weekly' );
	foreach ( $plan as $hook => $every ) {
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + 60, $every, $hook );
		}
	}
}

add_action( 'plugins_loaded', function () {
	MYIAS_DB::maybe_install();
	MYIAS_Posts::init();
	MYIAS_Imagegen::init();
	MYIAS_Links::init();
	MYIAS_Metrics::init();
	MYIAS_Advisor::init();
	MYIAS_Relay::init();
	MYIAS_License::init();
	MYIAS_Updater::init();
	MYIAS_REST::init();
	MYIAS_MCP::init();
	MYIAS_Agency::init();
	if ( is_admin() ) {
		MYIAS_Keyring::init();
	}
	MYIAS_Guard::init();
	MYIAS_Agents::init();
	MYIAS_Inbox::init();
	MYIAS_Shop::init();
	MYIAS_Boost::init();
	MYIAS_Trends::init();
	MYIAS_Lang::init();
	MYIAS_Suggest::init();
	MYIAS_Triggers::init();
	MYIAS_AIAct::init();
	MYIAS_SEO::init();
	MYIAS_GEO::init();
	MYIAS_Analytics::init();
	MYIAS_Wizard::init();
	MYIAS_Brain::init();
	if ( is_admin() ) {
		MYIAS_Admin::init();
	}
} );

add_action( 'init', function () {
	myias_schedule();
	// Nouvelle adresse des liens courts : règles de réécriture à rafraîchir une fois.
	if ( get_option( 'myias_rewrite' ) !== MYIAS_Links::base() . MYIAS_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'myias_rewrite', MYIAS_Links::base() . MYIAS_VERSION, false );
	}
}, 20 );
