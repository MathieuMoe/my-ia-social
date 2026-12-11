<?php
/**
 * Désinstallation : réglages, comptes, publications et statistiques sont supprimés.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
foreach ( array( 'posts', 'accounts', 'links', 'clicks', 'conversions', 'metrics', 'campaigns', 'actions', 'reviews', 'messages', 'dms', 'geo' ) as $myias_t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'myias_' . $myias_t ); // phpcs:ignore WordPress.DB
}
foreach ( array( 'myias_settings', 'myias_license', 'myias_db_version', 'myias_advice', 'myias_ai_usage', 'myias_rewrite', 'myias_update_diag', 'myias_ideas', 'myias_agency_db', 'myias_team', 'myias_team_last', 'myias_mcp', 'myias_report_sent', 'myias_agents', 'myias_agent_log', 'myias_inbox_db', 'myias_inbox_err', 'myias_inbox_fetched', 'myias_feed_reads', 'myias_boosts', 'myias_acc_lang', 'myias_team_invite', 'myias_team_notified', 'myias_portal', 'myias_dm_db', 'myias_dm_rules', 'myias_geo_db', 'myias_geo_advice', 'myias_geo_errors', 'myias_ga', 'myias_ga_data', 'myias_ga_advice', 'myias_wizard_done', 'myias_wizard_redirect', 'myias_wizard_networks' ) as $myias_o ) {
	delete_option( $myias_o );
}
delete_site_transient( 'myias_update_info' );
