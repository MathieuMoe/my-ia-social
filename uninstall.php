<?php
/**
 * Désinstallation : réglages, comptes, publications et statistiques sont supprimés.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
foreach ( array( 'posts', 'accounts', 'links', 'clicks', 'conversions', 'metrics', 'campaigns', 'actions' ) as $myias_t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'myias_' . $myias_t ); // phpcs:ignore WordPress.DB
}
foreach ( array( 'myias_settings', 'myias_license', 'myias_db_version', 'myias_advice', 'myias_ai_usage', 'myias_rewrite', 'myias_update_diag', 'myias_ideas' ) as $myias_o ) {
	delete_option( $myias_o );
}
delete_site_transient( 'myias_update_info' );
