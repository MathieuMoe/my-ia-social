<?php
/**
 * Tables de MyIASocial et accès aux données.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_DB {

	const VERSION = '1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'myias_' . $name;
	}

	public static function maybe_install() {
		if ( get_option( 'myias_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$sql = array(
			'CREATE TABLE ' . self::t( 'posts' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				group_key varchar(32) NOT NULL DEFAULT '',
				campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
				account_id bigint(20) unsigned NOT NULL DEFAULT 0,
				network varchar(32) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'draft',
				content longtext NULL,
				media longtext NULL,
				link text NULL,
				link_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source_type varchar(20) NOT NULL DEFAULT '',
				source_id bigint(20) unsigned NOT NULL DEFAULT 0,
				goal varchar(20) NOT NULL DEFAULT '',
				scheduled_at datetime NULL,
				published_at datetime NULL,
				remote_id varchar(191) NOT NULL DEFAULT '',
				remote_url text NULL,
				error text NULL,
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				metrics longtext NULL,
				score smallint(5) NOT NULL DEFAULT -1,
				cost_minutes smallint(5) unsigned NOT NULL DEFAULT 0,
				ad_spend decimal(10,2) NOT NULL DEFAULT 0,
				recycle tinyint(1) NOT NULL DEFAULT 0,
				ai tinyint(1) NOT NULL DEFAULT 0,
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status_time (status, scheduled_at),
				KEY network (network),
				KEY campaign (campaign_id),
				KEY grp (group_key)
			) $c;",
			'CREATE TABLE ' . self::t( 'accounts' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				network varchar(32) NOT NULL DEFAULT '',
				kind varchar(20) NOT NULL DEFAULT '',
				name varchar(191) NOT NULL DEFAULT '',
				remote_id varchar(191) NOT NULL DEFAULT '',
				avatar text NULL,
				tokens longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'ok',
				followers int(11) NOT NULL DEFAULT -1,
				data longtext NULL,
				expires_at datetime NULL,
				connected_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY network (network)
			) $c;",
			'CREATE TABLE ' . self::t( 'links' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				code varchar(16) NOT NULL DEFAULT '',
				url text NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				network varchar(32) NOT NULL DEFAULT '',
				campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
				label varchar(191) NOT NULL DEFAULT '',
				clicks int(11) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code)
			) $c;",
			'CREATE TABLE ' . self::t( 'clicks' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				link_id bigint(20) unsigned NOT NULL DEFAULT 0,
				at datetime NOT NULL,
				referrer varchar(191) NOT NULL DEFAULT '',
				visitor varchar(40) NOT NULL DEFAULT '',
				device varchar(10) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY link_at (link_id, at)
			) $c;",
			'CREATE TABLE ' . self::t( 'conversions' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(20) NOT NULL DEFAULT 'order',
				ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
				amount decimal(12,2) NOT NULL DEFAULT 0,
				currency varchar(8) NOT NULL DEFAULT '',
				link_id bigint(20) unsigned NOT NULL DEFAULT 0,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				network varchar(32) NOT NULL DEFAULT '',
				campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source varchar(64) NOT NULL DEFAULT '',
				at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY kind_ref (kind, ref_id),
				KEY at (at)
			) $c;",
			'CREATE TABLE ' . self::t( 'metrics' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				account_id bigint(20) unsigned NOT NULL DEFAULT 0,
				day date NOT NULL,
				impressions int(11) NOT NULL DEFAULT 0,
				reach int(11) NOT NULL DEFAULT 0,
				likes int(11) NOT NULL DEFAULT 0,
				comments int(11) NOT NULL DEFAULT 0,
				shares int(11) NOT NULL DEFAULT 0,
				saves int(11) NOT NULL DEFAULT 0,
				clicks int(11) NOT NULL DEFAULT 0,
				views int(11) NOT NULL DEFAULT 0,
				followers int(11) NOT NULL DEFAULT -1,
				PRIMARY KEY  (id),
				UNIQUE KEY one_day (post_id, account_id, day)
			) $c;",
			'CREATE TABLE ' . self::t( 'campaigns' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL DEFAULT '',
				goal varchar(20) NOT NULL DEFAULT 'visibility',
				starts_on date NULL,
				ends_on date NULL,
				budget decimal(10,2) NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'active',
				notes text NULL,
				action_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) $c;",
			'CREATE TABLE ' . self::t( 'actions' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				title varchar(191) NOT NULL DEFAULT '',
				detail longtext NULL,
				kind varchar(30) NOT NULL DEFAULT '',
				network varchar(32) NOT NULL DEFAULT '',
				impact varchar(10) NOT NULL DEFAULT '',
				effort varchar(10) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'proposed',
				baseline longtext NULL,
				result longtext NULL,
				created_at datetime NOT NULL,
				done_at datetime NULL,
				PRIMARY KEY  (id),
				KEY status (status)
			) $c;",
		);
		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
		update_option( 'myias_db_version', self::VERSION, false );
	}

	public static function uninstall() {
		global $wpdb;
		foreach ( array( 'posts', 'accounts', 'links', 'clicks', 'conversions', 'metrics', 'campaigns', 'actions', 'reviews', 'messages' ) as $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::t( $t ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		delete_option( 'myias_db_version' );
	}

	/* ------------------------------------------------------------------ Petits utilitaires */

	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function insert( $table, array $row ) {
		global $wpdb;
		$wpdb->insert( self::t( $table ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	public static function update( $table, array $row, $id ) {
		global $wpdb;
		return false !== $wpdb->update( self::t( $table ), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function delete( $table, $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::t( $table ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function row( $table, $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( $table ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}
}
