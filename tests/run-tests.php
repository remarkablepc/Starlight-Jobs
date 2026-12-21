<?php
/**
 * Automated CLI unit tests for Starlight Jobs.
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../starlight-jobs/job-board.php';

$passed = 0;
$failed = 0;

function jb_assert( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "[FAIL] {$label}\n" );
	}
}

// 1. Shortcode registration (primary + legacy aliases).
JB_Frontend::init();
jb_assert( isset( $GLOBALS['jb_test_shortcodes']['starlight_jobs'] ), 'Registers [starlight_jobs]' );
jb_assert( isset( $GLOBALS['jb_test_shortcodes']['starlight_jobs_submit'] ), 'Registers [starlight_jobs_submit]' );
jb_assert( isset( $GLOBALS['jb_test_shortcodes']['job_board'] ), 'Registers [job_board] alias' );
jb_assert( isset( $GLOBALS['jb_test_shortcodes']['job_board_submit'] ), 'Registers [job_board_submit] alias' );

// 2. Settings defaults.
$defaults = JB_Settings::get_defaults();
jb_assert( is_array( $defaults ) && array_key_exists( 'enable_jsonld', $defaults ), 'Settings defaults include enable_jsonld' );

// 3. Importer email text parsing (email, phone, PDF attachment, apply URL, deadline).
$sample = "Youth Pastor\nApply at https://example.org/apply or download https://example.org/packet.pdf\n"
	. "Contact office@example.org or (555) 123-4567.\nResumes due: December 15, 2026";
$parsed = JB_Importer::parse_email_text( $sample );
jb_assert( 'office@example.org' === ( $parsed['contact_email'] ?? '' ), 'Importer extracts contact email' );
jb_assert( '(555) 123-4567' === ( $parsed['contact_phone'] ?? '' ), 'Importer extracts phone number' );
jb_assert( 'https://example.org/packet.pdf' === ( $parsed['attachment_url'] ?? '' ), 'Importer extracts PDF attachment URL' );
jb_assert( 'https://example.org/apply' === ( $parsed['apply_url'] ?? '' ), 'Importer extracts apply URL' );
jb_assert( '2026-12-15' === ( $parsed['deadline'] ?? '' ), 'Importer extracts deadline date' );

// 4. CSV & JSON structured importers.
$csv      = "Title,Organization,Location,Email,Deadline\nWorship Leader,Grace Church,Atlanta GA,jobs@example.org,2026-12-31\n";
$csv_rows = JB_Importer::parse_csv_rows( $csv );
jb_assert( 1 === count( $csv_rows ) && 'Worship Leader' === $csv_rows[0]['position_title'] && 'Grace Church' === $csv_rows[0]['org_name'], 'CSV parser normalizes rows' );

$json      = json_encode( array( 'jobs' => array( array( 'title' => 'Office Admin', 'company' => 'Hope Chapel', 'tags' => array( 'part-time', 'admin' ) ) ) ) );
$json_rows = JB_Importer::parse_json_rows( $json );
jb_assert( 1 === count( $json_rows ) && 'Office Admin' === $json_rows[0]['position_title'] && 'part-time, admin' === $json_rows[0]['tags'], 'JSON parser normalizes rows' );

// 5. Managed host & From Email header checks.
jb_assert( is_bool( JB_Settings::is_managed_host() ), 'Managed host check returns boolean' );
jb_assert( '' === JB_Settings::get_from_header(), 'Blank From Email defers to WordPress / SMTP plugin default' );
jb_assert( false !== strpos( JB_Settings::get_from_header( 'office@example.org' ), '<office@example.org>' ), 'Explicit From Email override builds From header' );

// 6. GitHub updater, standardized plugin row meta (Sponsor, Donate, conditional Check for updates), and Settings action link.
set_site_transient(
	JB_Updater::TRANSIENT_KEY,
	array(
		'tag_name'     => 'v9.9.9',
		'version'      => '9.9.9',
		'name'         => 'v9.9.9',
		'body'         => 'Test release notes',
		'download_url' => 'https://github.com/remarkablepc/Starlight-Jobs/releases/download/v9.9.9/starlight-jobs.zip',
		'published_at' => '2026-11-28',
		'html_url'     => 'https://github.com/remarkablepc/Starlight-Jobs/releases/tag/v9.9.9',
	)
);
$updater = JB_Updater::instance();
$avail   = $updater->is_update_available();
jb_assert( is_array( $avail ) && '9.9.9' === $avail['version'], 'JB_Updater detects newer GitHub release' );
$tr = $updater->filter_update_plugins( new stdClass() );
jb_assert( isset( $tr->response[ plugin_basename( JB_PLUGIN_FILE ) ] ), 'JB_Updater injects update transient response' );
$api = $updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'starlight-jobs' ) );
jb_assert( is_object( $api ) && 'Starlight Jobs' === $api->name && '9.9.9' === $api->version, 'JB_Updater serves plugins_api details' );
$row_meta = jb_add_plugin_row_meta( array(), plugin_basename( JB_PLUGIN_FILE ) );
$joined   = implode( ' ', $row_meta );
jb_assert( false !== strpos( $joined, 'Sponsor on GitHub' ) && false !== strpos( $joined, 'utm_source=starlight-jobs' ), 'Row meta includes Sponsor on GitHub link' );
jb_assert( false !== strpos( $joined, 'Donate via PayPal / Venmo' ), 'Row meta includes PayPal/Venmo donate link' );
jb_assert( false === strpos( $joined, 'v9.9.9 Available' ) && false === strpos( $joined, 'View Notes' ), 'Row meta omits redundant inline update pill' );
jb_assert( false === strpos( $joined, 'Check for updates' ), 'Row meta hides Check for updates when an update is available' );
set_site_transient( JB_Updater::TRANSIENT_KEY, 'no_update' );
$row_meta_current = jb_add_plugin_row_meta( array(), plugin_basename( JB_PLUGIN_FILE ) );
$joined_current   = implode( ' ', $row_meta_current );
jb_assert( false !== strpos( $joined_current, 'Check for updates' ), 'Row meta shows Check for updates when up to date' );
$action_links = jb_add_plugin_action_links( array( '<a href="#">Deactivate</a>' ) );
jb_assert( false !== strpos( $action_links[0] ?? '', 'page=jb-settings' ) && false !== strpos( $action_links[0] ?? '', 'Settings' ), 'Action links prepend Settings link' );
delete_site_transient( JB_Updater::TRANSIENT_KEY );

if ( $failed > 0 ) {
	fwrite( STDERR, "Tests failed: {$failed} failed, {$passed} passed.\n" );
	exit( 1 );
}

echo "[PASS] Starlight Jobs unit tests passed ({$passed} assertions)\n";
exit( 0 );
