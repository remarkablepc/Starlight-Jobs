<?php
/**
 * Uninstall handler for Starlight Jobs.
 *
 * @package Starlight_Jobs
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'jb_settings' );
delete_site_transient( 'jb_github_latest_release' );
wp_clear_scheduled_hook( 'jb_daily_maintenance' );
