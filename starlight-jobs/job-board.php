<?php
/**
 * Plugin Name:       Starlight Jobs
 * Plugin URI:        https://github.com/remarkablepc/Starlight-Jobs
 * Description:       Lightweight, zero-bloat WordPress job board (Star for featured/pinned jobs + Light for fast performance) with categories, tags, email-to-job importer, auto-archive + purge, posted date tracking, and a front-end submission modal.
 * Version:           1.1.11
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            RemarkablePC
 * Author URI:        https://remarkablepc.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.0.html
 * Text Domain:       starlight-jobs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JB_VERSION', '1.1.11' );
define( 'JB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'JB_PLUGIN_FILE', __FILE__ );

require_once JB_PLUGIN_DIR . 'includes/class-jb-settings.php';
require_once JB_PLUGIN_DIR . 'includes/class-jb-post-type.php';
require_once JB_PLUGIN_DIR . 'includes/class-jb-cron.php';
require_once JB_PLUGIN_DIR . 'includes/class-jb-importer.php';
require_once JB_PLUGIN_DIR . 'includes/class-jb-frontend.php';
require_once JB_PLUGIN_DIR . 'includes/class-jb-updater.php';

/**
 * Initialize plugin modules.
 */
function jb_init_plugin() {
	JB_Settings::init();
	JB_Post_Type::init();
	JB_Cron::init();
	JB_Importer::init();
	JB_Frontend::init();
	JB_Updater::instance();
}
add_action( 'plugins_loaded', 'jb_init_plugin' );

/**
 * Plugin activation hook: seed defaults, register CPT/taxonomies, flush rewrites, and schedule cron.
 */
function jb_activate_plugin() {
	JB_Settings::ensure_defaults();
	JB_Post_Type::register_post_type();
	JB_Post_Type::register_taxonomies();
	JB_Post_Type::register_post_status();
	flush_rewrite_rules();
	JB_Cron::schedule();
}
register_activation_hook( __FILE__, 'jb_activate_plugin' );

/**
 * Plugin deactivation hook: clear scheduled cron and flush rewrites.
 */
function jb_deactivate_plugin() {
	JB_Cron::unschedule();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'jb_deactivate_plugin' );

/**
 * Add inline update status, Sponsor, and Donate links to the Plugins list row meta.
 *
 * @param string[] $links Existing plugin row meta links.
 * @param string   $file  Plugin file relative to the plugins directory.
 * @return string[]
 */
function jb_add_plugin_row_meta( $links, $file ) {
	$links    = is_array( $links ) ? $links : (array) $links;
	$basename = plugin_basename( JB_PLUGIN_FILE );
	if ( $basename === $file ) {
		if ( class_exists( 'JB_Updater' ) ) {
			$update = JB_Updater::instance()->is_update_available();
			if ( $update && is_array( $update ) && ! empty( $update['version'] ) ) {
				$details_url = add_query_arg(
					array(
						'tab'       => 'plugin-information',
						'plugin'    => 'starlight-jobs',
						'TB_iframe' => 'true',
						'width'     => '600',
						'height'    => '500',
					),
					self_admin_url( 'plugin-install.php' )
				);

				$update_url = wp_nonce_url(
					self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $basename ) ),
					'upgrade-plugin_' . $basename
				);

				$update_html = '<span style="display:inline-flex;align-items:center;gap:4px;background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:4px;font-weight:600;font-size:12px;border:1px solid #bae6fd;">' .
					'<span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;line-height:14px;"></span> ' .
					sprintf( esc_html__( 'v%s Available', 'starlight-jobs' ), esc_html( $update['version'] ) ) .
					'</span> ' .
					'<a href="' . esc_url( $details_url ) . '" class="thickbox open-plugin-details-modal" aria-label="' . esc_attr__( 'View release notes', 'starlight-jobs' ) . '" style="font-weight:600;color:#0284c7;">' . esc_html__( 'View Notes', 'starlight-jobs' ) . '</a> | ' .
					'<a href="' . esc_url( $update_url ) . '" class="update-link" aria-label="' . esc_attr__( 'Update Starlight Jobs now', 'starlight-jobs' ) . '" style="font-weight:700;color:#059669;">' . esc_html__( 'Update Now', 'starlight-jobs' ) . '</a>';

				array_unshift( $links, $update_html );
			}
		}

		$sponsor_link = '<a href="' . esc_url( 'https://github.com/sponsors/remarkablepc?utm_source=starlight-jobs&utm_medium=plugin-row-meta&utm_campaign=sponsor' ) . '" target="_blank" rel="noopener noreferrer" style="color: #ea4aaa; font-weight: 600;"><span class="dashicons dashicons-heart" style="font-size: 14px; width: 14px; height: 14px; vertical-align: -2px; margin-right: 2px;"></span>' . esc_html__( 'Sponsor on GitHub', 'starlight-jobs' ) . '</a>';
		$paypal_link  = '<a href="' . esc_url( 'https://www.paypal.com/ncp/payment/EKH76RTYHH24S?utm_source=starlight-jobs&utm_medium=plugin-row-meta&utm_campaign=donate' ) . '" target="_blank" rel="noopener noreferrer" style="color: #0070ba; font-weight: 600;"><span class="dashicons dashicons-money-alt" style="font-size: 14px; width: 14px; height: 14px; vertical-align: -2px; margin-right: 2px;"></span>' . esc_html__( 'Donate via PayPal / Venmo', 'starlight-jobs' ) . '</a>';

		$links[] = $sponsor_link;
		$links[] = $paypal_link;
		if ( class_exists( 'JB_Updater' ) ) {
			$links[] = '<a href="' . esc_url( JB_Updater::instance()->get_check_url() ) . '">' . esc_html__( 'Check for updates', 'starlight-jobs' ) . '</a>';
		}
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'jb_add_plugin_row_meta', 10, 2 );

/**
 * Add a Settings quick-action link on the Plugins list screen.
 *
 * @param string[] $links Existing plugin action links.
 * @return string[]
 */
function jb_add_plugin_action_links( $links ) {
	$links         = is_array( $links ) ? $links : (array) $links;
	$settings_link = '<a href="' . esc_url( admin_url( 'edit.php?post_type=jb_listing&page=jb-settings' ) ) . '">' . esc_html__( 'Settings', 'starlight-jobs' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( JB_PLUGIN_FILE ), 'jb_add_plugin_action_links' );
