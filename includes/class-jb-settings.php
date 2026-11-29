<?php
/**
 * Job Board Settings Page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JB_Settings {

	const OPTION_KEY = 'jb_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'board_title'              => 'Job Board',
			'board_subtitle'           => '',
			'org_label'                => 'Organization / Church',
			'auto_archive_days'        => 180,
			'respect_deadline_archive' => 1,
			'filled_behavior'          => 'grace_14',
			'enable_expiry_email'      => 0,
			'expiry_email_days_before' => 7,
			'expiry_email_subject'     => 'Is your {position} opening at {organization} still open?',
			'expiry_email_body'        => "Hello,\n\nYour job listing for \"{position}\" at {organization} on {board_title} is scheduled to auto-archive on {archive_date}.\n\nIf this position has been filled, please reply to {admin_email} so we can mark it as filled.\n\nIf the position is still open and you would like it reposted or extended, please reply and let us know.\n\nThank you!",
			'notify_admin_email'       => get_option( 'admin_email' ),
			'from_email'               => '',
			'allow_public_submissions' => 1,
			'show_posted_date'         => 1,
			'enable_jsonld'            => 1,
			'email_intake_enabled'         => 0,
			'email_intake_address'         => '',
			'email_intake_allowed_senders' => '',
			'email_intake_token'           => '',
			'style_preset'             => 'light_cards',
			'color_mode'               => 'light',
			'show_theme_toggle'        => 0,
			'accent_color'             => '#2563eb',
			'card_bg_color'            => '#ffffff',
			'card_text_color'          => '#1e293b',
			'heading_color'            => '',
			'card_radius'              => 8,
			'card_gap'                 => 18,
			'search_min_jobs'          => 20,
			'enable_animations'        => 1,
			'custom_css'               => '',
		);
	}

	/**
	 * Ensure default options exist on activation.
	 */
	public static function ensure_defaults() {
		$current = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION_KEY, self::get_defaults() );
		}
	}

	/**
	 * Retrieve merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Retrieve a single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::get_all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp_ajax_jb_send_test_email', array( __CLASS__, 'ajax_send_test_email' ) );
	}

	/**
	 * Build an optional From header only when an explicit From Email override is set.
	 * When blank, returns empty string so WordPress core / active SMTP plugins use their own From settings.
	 *
	 * @param string $override_email Optional unsaved email from test button.
	 * @return string
	 */
	public static function get_from_header( $override_email = '' ) {
		$from = '' !== $override_email ? $override_email : (string) self::get( 'from_email' );
		if ( ! is_email( $from ) ) {
			return '';
		}
		$name = sanitize_text_field( self::get( 'board_title' ) );
		$name = $name ? $name : 'Job Board';
		return sprintf( 'From: %s <%s>', $name, $from );
	}

	/**
	 * AJAX handler to send a test notification email.
	 */
	public static function ajax_send_test_email() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'jb_send_test_email', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
		}

		$raw_email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$to        = is_email( $raw_email ) ? $raw_email : self::get( 'notify_admin_email' );
		if ( ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}

		if ( ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid recipient email address found.', 'starlight-jobs' ) ), 400 );
		}

		$board_title = self::get( 'board_title' );
		$subject     = sprintf( '[%s] Test Notification Email', $board_title );
		$body        = sprintf(
			"This is a test notification email from your Job Board plugin (%s).\n\nIf you received this message, pending submission alerts and expiry reminders are configured properly.",
			home_url( '/' )
		);

		$mail_error = '';
		$capture_fn = function ( $wp_error ) use ( &$mail_error ) {
			if ( is_wp_error( $wp_error ) ) {
				$mail_error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $capture_fn );

		$raw_from = isset( $_POST['from_email'] ) ? sanitize_email( wp_unslash( $_POST['from_email'] ) ) : '';
		$from_hdr = self::get_from_header( $raw_from );
		$headers  = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( '' !== $from_hdr ) {
			$headers[] = $from_hdr;
		}
		$sent = wp_mail( $to, $subject, $body, $headers );
		remove_action( 'wp_mail_failed', $capture_fn );

		if ( $sent ) {
			$via = '' !== $from_hdr ? $from_hdr : __( 'using WordPress / SMTP default From address', 'starlight-jobs' );
			wp_send_json_success( array( 'message' => sprintf( __( 'Test email sent to %1$s (%2$s). Check Inbox/Spam.', 'starlight-jobs' ), $to, $via ) ) );
		} else {
			$err_msg = $mail_error
				? sprintf( __( 'wp_mail() failed: %s', 'starlight-jobs' ), $mail_error )
				: __( 'wp_mail() failed to send. Check your WordPress SMTP/mail configuration.', 'starlight-jobs' );
			wp_send_json_error( array( 'message' => $err_msg ), 500 );
		}
	}

	/**
	 * Add Settings submenu under Job Board CPT menu.
	 */
	public static function add_settings_page() {
		add_submenu_page(
			'edit.php?post_type=jb_listing',
			__( 'Starlight Jobs Settings', 'starlight-jobs' ),
			__( 'Settings', 'starlight-jobs' ),
			'manage_options',
			'jb-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register WordPress settings.
	 */
	public static function register_settings() {
		register_setting(
			'jb_settings_group',
			self::OPTION_KEY,
			array( __CLASS__, 'sanitize_settings' )
		);
	}

	/**
	 * Sanitize settings payload.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$defaults = self::get_defaults();
		$prev     = wp_parse_args( (array) get_option( self::OPTION_KEY, array() ), $defaults );
		$tab      = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		if ( 'email_intake' === $tab ) {
			$out                                 = $prev;
			$out['email_intake_enabled']         = ! empty( $input['email_intake_enabled'] ) ? 1 : 0;
			$intake_addr                         = isset( $input['email_intake_address'] ) ? sanitize_email( wp_unslash( $input['email_intake_address'] ) ) : '';
			$out['email_intake_address']         = is_email( $intake_addr ) ? $intake_addr : '';
			$out['email_intake_allowed_senders'] = isset( $input['email_intake_allowed_senders'] ) ? sanitize_textarea_field( wp_unslash( $input['email_intake_allowed_senders'] ) ) : '';
			$token                               = isset( $input['email_intake_token'] ) ? sanitize_text_field( wp_unslash( $input['email_intake_token'] ) ) : (string) ( $prev['email_intake_token'] ?? '' );
			$out['email_intake_token']           = '' !== $token ? $token : wp_generate_password( 32, false, false );
			return $out;
		}

		$out = array();

		$out['board_title']    = isset( $input['board_title'] ) ? sanitize_text_field( $input['board_title'] ) : $defaults['board_title'];
		$out['board_subtitle'] = isset( $input['board_subtitle'] ) ? sanitize_textarea_field( $input['board_subtitle'] ) : '';
		$out['org_label']      = isset( $input['org_label'] ) && '' !== trim( $input['org_label'] ) ? sanitize_text_field( $input['org_label'] ) : $defaults['org_label'];

		$allowed_archive          = array( 0, 30, 60, 90, 180, 365 );
		$archive_days             = isset( $input['auto_archive_days'] ) ? absint( $input['auto_archive_days'] ) : 180;
		$out['auto_archive_days'] = in_array( $archive_days, $allowed_archive, true ) ? $archive_days : 180;

		$out['respect_deadline_archive'] = ! empty( $input['respect_deadline_archive'] ) ? 1 : 0;

		$allowed_filled         = array( 'grace_14', 'hide_immediately', 'keep_until_archive' );
		$filled_behavior        = isset( $input['filled_behavior'] ) ? sanitize_key( $input['filled_behavior'] ) : 'grace_14';
		$out['filled_behavior'] = in_array( $filled_behavior, $allowed_filled, true ) ? $filled_behavior : 'grace_14';

		$out['enable_expiry_email']      = ! empty( $input['enable_expiry_email'] ) ? 1 : 0;
		$days_before                     = isset( $input['expiry_email_days_before'] ) ? absint( $input['expiry_email_days_before'] ) : 7;
		$out['expiry_email_days_before'] = max( 1, min( 60, $days_before ) );
		$out['expiry_email_subject']     = isset( $input['expiry_email_subject'] ) ? sanitize_text_field( $input['expiry_email_subject'] ) : $defaults['expiry_email_subject'];
		$out['expiry_email_body']        = isset( $input['expiry_email_body'] ) ? sanitize_textarea_field( $input['expiry_email_body'] ) : $defaults['expiry_email_body'];

		$admin_email               = isset( $input['notify_admin_email'] ) ? sanitize_email( $input['notify_admin_email'] ) : '';
		$out['notify_admin_email'] = is_email( $admin_email ) ? $admin_email : '';

		$from_email        = isset( $input['from_email'] ) ? sanitize_email( wp_unslash( $input['from_email'] ) ) : '';
		$out['from_email'] = is_email( $from_email ) ? $from_email : '';

		$out['allow_public_submissions'] = ! empty( $input['allow_public_submissions'] ) ? 1 : 0;
		$out['show_posted_date']         = ! empty( $input['show_posted_date'] ) ? 1 : 0;
		$out['enable_jsonld']            = ! empty( $input['enable_jsonld'] ) ? 1 : 0;

		if ( 'general' === $tab ) {
			$out['email_intake_enabled']         = ! empty( $prev['email_intake_enabled'] ) ? 1 : 0;
			$out['email_intake_address']         = (string) ( $prev['email_intake_address'] ?? '' );
			$out['email_intake_allowed_senders'] = (string) ( $prev['email_intake_allowed_senders'] ?? '' );
			$out['email_intake_token']           = (string) ( $prev['email_intake_token'] ?? '' );
		} else {
			$out['email_intake_enabled']         = ! empty( $input['email_intake_enabled'] ) ? 1 : 0;
			$intake_addr                         = isset( $input['email_intake_address'] ) ? sanitize_email( wp_unslash( $input['email_intake_address'] ) ) : '';
			$out['email_intake_address']         = is_email( $intake_addr ) ? $intake_addr : '';
			$out['email_intake_allowed_senders'] = isset( $input['email_intake_allowed_senders'] ) ? sanitize_textarea_field( wp_unslash( $input['email_intake_allowed_senders'] ) ) : '';
			$token                               = isset( $input['email_intake_token'] ) ? sanitize_text_field( wp_unslash( $input['email_intake_token'] ) ) : (string) ( $prev['email_intake_token'] ?? '' );
			$out['email_intake_token']           = '' !== $token ? $token : wp_generate_password( 32, false, false );
		}

		$allowed_presets     = array( 'light_cards', 'dark_slate', 'minimal' );
		$preset              = isset( $input['style_preset'] ) ? sanitize_key( $input['style_preset'] ) : 'light_cards';
		$out['style_preset'] = in_array( $preset, $allowed_presets, true ) ? $preset : 'light_cards';

		$allowed_modes            = array( 'light', 'dark', 'auto' );
		$mode                     = isset( $input['color_mode'] ) ? sanitize_key( $input['color_mode'] ) : 'light';
		$out['color_mode']        = in_array( $mode, $allowed_modes, true ) ? $mode : 'light';
		$out['show_theme_toggle'] = ! empty( $input['show_theme_toggle'] ) ? 1 : 0;

		$out['accent_color']    = self::sanitize_hex_or_empty( $input['accent_color'] ?? '', '#2563eb' );
		$out['card_bg_color']   = self::sanitize_hex_or_empty( $input['card_bg_color'] ?? '', '#ffffff' );
		$out['card_text_color'] = self::sanitize_hex_or_empty( $input['card_text_color'] ?? '', '#1e293b' );
		$out['heading_color']   = self::sanitize_hex_or_empty( $input['heading_color'] ?? '', '' );
		$out['card_radius']     = isset( $input['card_radius'] ) ? max( 0, min( 32, absint( $input['card_radius'] ) ) ) : 8;
		$out['card_gap']          = isset( $input['card_gap'] ) ? max( 4, min( 48, absint( $input['card_gap'] ) ) ) : 18;
		$out['search_min_jobs']   = isset( $input['search_min_jobs'] ) ? absint( $input['search_min_jobs'] ) : 20;
		$out['enable_animations'] = ! empty( $input['enable_animations'] ) ? 1 : 0;
		$out['custom_css']        = isset( $input['custom_css'] ) ? wp_strip_all_tags( $input['custom_css'] ) : '';

		return $out;
	}

	/**
	 * Detect whether WordPress is running on a managed host (or Windows) where cPanel mail piping is unavailable.
	 *
	 * @return bool
	 */
	public static function is_managed_host() {
		if ( defined( 'PHP_OS_FAMILY' ) && 'Windows' === PHP_OS_FAMILY ) {
			return true;
		}
		foreach ( array( 'WPE_APIKEY', 'KINSTA_DEV_ENV', 'IS_PRESSABLE', 'FLYWHEEL_CONFIG_DIR', 'GD_SYSTEM_PLUGIN_DIR', 'WPCOMSH_VERSION', 'PANTHEON_ENVIRONMENT' ) as $const ) {
			if ( defined( $const ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Get or generate the Email Intake secret token.
	 *
	 * @return string
	 */
	public static function get_email_intake_token() {
		$all   = self::get_all();
		$token = isset( $all['email_intake_token'] ) ? (string) $all['email_intake_token'] : '';
		if ( '' === $token ) {
			$token                     = function_exists( 'wp_generate_password' ) ? wp_generate_password( 32, false, false ) : bin2hex( random_bytes( 16 ) );
			$all['email_intake_token'] = $token;
			update_option( self::OPTION_KEY, $all );
		}
		return $token;
	}

	/**
	 * Sanitize hex color or fallback.
	 *
	 * @param string $value    Input color.
	 * @param string $fallback Fallback color.
	 * @return string
	 */
	private static function sanitize_hex_or_empty( $value, $fallback ) {
		$value = trim( (string) $value );
		if ( '' === $value && '' === $fallback ) {
			return '';
		}
		$hex = sanitize_hex_color( $value );
		return $hex ? $hex : $fallback;
	}

	/**
	 * Render Settings admin page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s          = self::get_all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = ( isset( $_GET['tab'] ) && 'email_intake' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) ? 'email_intake' : 'general';
		$base_url   = admin_url( 'edit.php?post_type=' . JB_Post_Type::POST_TYPE . '&page=jb-settings' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Starlight Jobs Settings', 'starlight-jobs' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Use shortcode [starlight_jobs] (or [job_board]) on any page. You can override the title per page with [starlight_jobs title="Custom Title"].', 'starlight-jobs' ); ?>
			</p>
			<h2 class="nav-tab-wrapper" style="margin-bottom:16px;">
				<a href="<?php echo esc_url( $base_url ); ?>" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'General & Appearance', 'starlight-jobs' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'email_intake', $base_url ) ); ?>" class="nav-tab <?php echo 'email_intake' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Email Intake', 'starlight-jobs' ); ?></a>
			</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'jb_settings_group' ); ?>
				<input type="hidden" name="jb_settings[_tab]" value="<?php echo esc_attr( $active_tab ); ?>" />
				<?php if ( 'general' === $active_tab ) : ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="jb_board_title"><?php esc_html_e( 'Board Title', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="text" id="jb_board_title" name="jb_settings[board_title]" value="<?php echo esc_attr( $s['board_title'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Displayed at the top of the [job_board] shortcode.', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_board_subtitle"><?php esc_html_e( 'Board Subtitle / Notice', 'starlight-jobs' ); ?></label></th>
						<td>
							<textarea id="jb_board_subtitle" name="jb_settings[board_subtitle]" rows="2" class="large-text"><?php echo esc_textarea( $s['board_subtitle'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Optional instructions or banner text displayed under the title.', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_org_label"><?php esc_html_e( 'Organization Field Label', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="text" id="jb_org_label" name="jb_settings[org_label]" value="<?php echo esc_attr( $s['org_label'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Label used in forms and admin (e.g., "Church / Organization", "Employer").', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_auto_archive_days"><?php esc_html_e( 'Auto-Archive Duration', 'starlight-jobs' ); ?></label></th>
						<td>
							<select id="jb_auto_archive_days" name="jb_settings[auto_archive_days]">
								<option value="30" <?php selected( (int) $s['auto_archive_days'], 30 ); ?>><?php esc_html_e( '30 Days (1 Month)', 'starlight-jobs' ); ?></option>
								<option value="60" <?php selected( (int) $s['auto_archive_days'], 60 ); ?>><?php esc_html_e( '60 Days (2 Months)', 'starlight-jobs' ); ?></option>
								<option value="90" <?php selected( (int) $s['auto_archive_days'], 90 ); ?>><?php esc_html_e( '90 Days (3 Months)', 'starlight-jobs' ); ?></option>
								<option value="180" <?php selected( (int) $s['auto_archive_days'], 180 ); ?>><?php esc_html_e( '180 Days (6 Months - Recommended)', 'starlight-jobs' ); ?></option>
								<option value="365" <?php selected( (int) $s['auto_archive_days'], 365 ); ?>><?php esc_html_e( '365 Days (1 Year)', 'starlight-jobs' ); ?></option>
								<option value="0" <?php selected( (int) $s['auto_archive_days'], 0 ); ?>><?php esc_html_e( 'Never Auto-Archive by Age', 'starlight-jobs' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Listings older than this are automatically moved to Archived status daily.', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Archive Past Deadline', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[respect_deadline_archive]" value="1" <?php checked( (int) $s['respect_deadline_archive'], 1 ); ?> />
								<?php esc_html_e( 'Also auto-archive listings once their Application Deadline date has passed.', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_filled_behavior"><?php esc_html_e( 'When Marked "Position Filled"', 'starlight-jobs' ); ?></label></th>
						<td>
							<select id="jb_filled_behavior" name="jb_settings[filled_behavior]">
								<option value="grace_14" <?php selected( $s['filled_behavior'], 'grace_14' ); ?>><?php esc_html_e( 'Show "Position Filled" badge for 14 days, then auto-archive (Recommended)', 'starlight-jobs' ); ?></option>
								<option value="hide_immediately" <?php selected( $s['filled_behavior'], 'hide_immediately' ); ?>><?php esc_html_e( 'Hide from front-end board immediately', 'starlight-jobs' ); ?></option>
								<option value="keep_until_archive" <?php selected( $s['filled_behavior'], 'keep_until_archive' ); ?>><?php esc_html_e( 'Keep visible with "Position Filled" badge until normal auto-archive', 'starlight-jobs' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Front-End Submission Modal', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[allow_public_submissions]" value="1" <?php checked( (int) $s['allow_public_submissions'], 1 ); ?> />
								<?php esc_html_e( 'Show "Submit a Job" button & pop-up modal form on the job board (submissions require admin approval).', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Display Posted Date', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[show_posted_date]" value="1" <?php checked( (int) $s['show_posted_date'], 1 ); ?> />
								<?php esc_html_e( 'Show "Posted [date]" in small print at the bottom-right of each job listing.', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Google Jobs Schema', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[enable_jsonld]" value="1" <?php checked( (int) ( $s['enable_jsonld'] ?? 1 ), 1 ); ?> />
								<?php esc_html_e( 'Output lightweight JobPosting JSON-LD structured data for open listings.', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_from_email"><?php esc_html_e( 'From Email Address (Optional Override)', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="email" id="jb_from_email" name="jb_settings[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Leave blank to use WordPress / SMTP plugin default', 'starlight-jobs' ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank to obey your WordPress / SMTP plugin settings (or default PHP mail). Only set this if you want to override the From address.', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_notify_admin_email"><?php esc_html_e( 'Job Board Notification Email', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="email" id="jb_notify_admin_email" name="jb_settings[notify_admin_email]" value="<?php echo esc_attr( $s['notify_admin_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
							<button type="button" class="button" id="jb-send-test-email-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'jb_send_test_email' ) ); ?>"><?php esc_html_e( 'Send Test Email', 'starlight-jobs' ); ?></button>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: WordPress admin email */
										__( 'Receives alerts when a new submission is pending review. Leave blank to fall back to WordPress Admin Email (%s).', 'starlight-jobs' ),
										get_option( 'admin_email' )
									)
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Expiring Job Reminder Email', 'starlight-jobs' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Optionally send a one-time automated email to the listing contact before a job auto-archives (skipped if already marked Filled).', 'starlight-jobs' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Expiry Reminder', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[enable_expiry_email]" value="1" <?php checked( (int) $s['enable_expiry_email'], 1 ); ?> />
								<?php esc_html_e( 'Send reminder email before auto-archive if not marked Position Filled', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_expiry_days"><?php esc_html_e( 'Days Before Archive', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="number" min="1" max="60" id="jb_expiry_days" name="jb_settings[expiry_email_days_before]" value="<?php echo esc_attr( $s['expiry_email_days_before'] ); ?>" class="small-text" />
							<span><?php esc_html_e( 'days before auto-archive', 'starlight-jobs' ); ?></span>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_expiry_subject"><?php esc_html_e( 'Email Subject', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="text" id="jb_expiry_subject" name="jb_settings[expiry_email_subject]" value="<?php echo esc_attr( $s['expiry_email_subject'] ); ?>" class="large-text" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_expiry_body"><?php esc_html_e( 'Email Body', 'starlight-jobs' ); ?></label></th>
						<td>
							<textarea id="jb_expiry_body" name="jb_settings[expiry_email_body]" rows="6" class="large-text"><?php echo esc_textarea( $s['expiry_email_body'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Placeholders: {organization}, {position}, {board_title}, {archive_date}, {admin_email}', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
				</table>

				<?php else : ?>
				<h2><?php esc_html_e( 'Email-to-Job Intake', 'starlight-jobs' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Send or forward job emails directly to WordPress without copy/paste. Incoming emails are parsed automatically and saved as Pending for 1-click approval.', 'starlight-jobs' ); ?></p>
				<?php
				$is_managed   = self::is_managed_host();
				$intake_token = self::get_email_intake_token();
				$pipe_path    = JB_PLUGIN_DIR . 'bin/email-intake.php';
				$pub_pos      = strpos( str_replace( '\\', '/', $pipe_path ), 'public_html/' );
				$pipe_rel     = ( false !== $pub_pos ) ? substr( str_replace( '\\', '/', $pipe_path ), $pub_pos ) : $pipe_path;
				$pipe_cmd     = 'php -q ' . $pipe_rel;
				$webhook_url  = rest_url( 'starlight-jobs/v1/email-intake' ) . '?token=' . rawurlencode( $intake_token );
				$apps_script  = "function forwardJobsToWordPress() {\n"
					. "  var threads = GmailApp.search('label:job-intake -label:job-sent');\n"
					. "  var sentLabel = GmailApp.getUserLabelByName('job-sent') || GmailApp.createLabel('job-sent');\n"
					. "  var url = '" . esc_url_raw( $webhook_url ) . "';\n"
					. "  threads.forEach(function(t) {\n"
					. "    var msg = t.getMessages().pop();\n"
					. "    UrlFetchApp.fetch(url, {\n"
					. "      method: 'post',\n"
					. "      contentType: 'application/json',\n"
					. "      payload: JSON.stringify({ from: msg.getFrom(), subject: msg.getSubject(), body: msg.getBody() || msg.getPlainBody() })\n"
					. "    });\n"
					. "    t.addLabel(sentLabel);\n"
					. "  });\n"
					. '}';
				?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Email Intake', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[email_intake_enabled]" value="1" <?php checked( ! empty( $s['email_intake_enabled'] ) ); ?> />
								<?php esc_html_e( 'Allow incoming emails to create Pending job listings', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_intake_address"><?php esc_html_e( 'Intake Email Address', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="email" id="jb_intake_address" name="jb_settings[email_intake_address]" value="<?php echo esc_attr( $s['email_intake_address'] ?? '' ); ?>" class="regular-text" placeholder="jobs@<?php echo esc_attr( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Reference address you create in your mail host (e.g. cPanel Forwarder, Google Workspace, Microsoft 365, Zoho, Purelymail, or MXroute).', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_intake_senders"><?php esc_html_e( 'Allowed Senders', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="text" id="jb_intake_senders" name="jb_settings[email_intake_allowed_senders]" value="<?php echo esc_attr( $s['email_intake_allowed_senders'] ?? '' ); ?>" class="large-text" placeholder="office@yourdomain.com, *@yourdomain.com" />
							<p class="description"><?php esc_html_e( 'Comma-separated sender emails or *@domain.com wildcards. Leave blank to accept from any sender (saved as Pending).', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'cPanel Mail Pipe', 'starlight-jobs' ); ?></th>
						<td>
							<?php if ( $is_managed ) : ?>
								<span style="display:inline-block;padding:4px 10px;border-radius:4px;background:#fef3c7;color:#92400e;font-weight:600;font-size:12px;">
									<?php esc_html_e( 'Disabled: Managed WP / non-cPanel host detected — use the Webhook URL below.', 'starlight-jobs' ); ?>
								</span>
							<?php else : ?>
								<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
									<code id="jb-pipe-cmd" style="display:inline-block;padding:6px 10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:4px;user-select:all;"><?php echo esc_html( $pipe_cmd ); ?></code>
									<button type="button" class="button button-small jb-copy-btn" data-copy-target="jb-pipe-cmd"><?php esc_html_e( 'Copy', 'starlight-jobs' ); ?></button>
								</div>
								<p class="description"><?php esc_html_e( 'In cPanel → Email → Forwarders, create your Intake Email Address and choose Advanced Options → Pipe to a Program with this command.', 'starlight-jobs' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Webhook URL (External Mail Hosts)', 'starlight-jobs' ); ?></th>
						<td>
							<input type="hidden" name="jb_settings[email_intake_token]" value="<?php echo esc_attr( $intake_token ); ?>" />
							<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
								<code id="jb-webhook-url" style="display:inline-block;padding:6px 10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:4px;word-break:break-all;user-select:all;"><?php echo esc_html( $webhook_url ); ?></code>
								<button type="button" class="button button-small jb-copy-btn" data-copy-target="jb-webhook-url"><?php esc_html_e( 'Copy', 'starlight-jobs' ); ?></button>
							</div>
							<p class="description"><?php esc_html_e( 'For Google Workspace, Microsoft 365, Zoho, Purelymail, MXroute, or managed WP hosts: POST JSON or form fields (from, subject, body/text/html) here.', 'starlight-jobs' ); ?></p>

							<details open style="margin-top:10px;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;max-width:760px;">
								<summary style="cursor:pointer;font-weight:600;color:#1e293b;"><?php esc_html_e( 'Setup Guides: Google Workspace, Microsoft 365, Zoho, Purelymail & MXroute', 'starlight-jobs' ); ?></summary>
								<div style="margin-top:10px;font-size:13px;line-height:1.55;">
									<p><strong><?php esc_html_e( '1. Google Workspace / Gmail (Free Apps Script):', 'starlight-jobs' ); ?></strong><br />
									<?php esc_html_e( 'Create a Gmail filter for your intake address that applies the label job-intake (and check "Skip the Inbox (Archive it)" so it stays out of your inbox), then paste this into script.google.com and add a 5-minute time-driven trigger:', 'starlight-jobs' ); ?></p>
									<div style="position:relative;">
										<textarea id="jb-apps-script" readonly rows="8" class="large-text code" style="font-size:11px;background:#fff;"><?php echo esc_textarea( $apps_script ); ?></textarea>
										<button type="button" class="button button-small jb-copy-btn" data-copy-target="jb-apps-script" style="margin-top:4px;"><?php esc_html_e( 'Copy Apps Script', 'starlight-jobs' ); ?></button>
									</div>
									<p style="margin-top:10px;"><strong><?php esc_html_e( '2. Microsoft 365:', 'starlight-jobs' ); ?></strong><br />
									<?php esc_html_e( 'In Power Automate, create a flow: "When a new email arrives (V3)" (filtered to your intake address) → "HTTP POST" to the Webhook URL above with JSON { "from": From, "subject": Subject, "body": Body }.', 'starlight-jobs' ); ?></p>
									<p><strong><?php esc_html_e( '3. Zoho Mail:', 'starlight-jobs' ); ?></strong><br />
									<?php esc_html_e( 'Use Zoho Flow ("Zoho Mail → Webhook POST") or forward your intake address to a Cloudflare Email Routing Worker / Postmark Inbound webhook pointing to the URL above.', 'starlight-jobs' ); ?></p>
									<p style="margin-bottom:0;"><strong><?php esc_html_e( '4. Purelymail & MXroute:', 'starlight-jobs' ); ?></strong><br />
									<?php esc_html_e( 'Because Purelymail and MXroute host email separately from WordPress, create a Forwarder / Routing Rule on your intake address (e.g. jobs@yourdomain.com) that forwards to a Cloudflare Email Worker, Postmark Inbound, or Mailgun route posting to the Webhook URL above.', 'starlight-jobs' ); ?></p>
								</div>
							</details>
							<script>
							(function(){
								document.addEventListener('click', function(e){
									var btn = e.target.closest('.jb-copy-btn');
									if (!btn) return;
									var el = document.getElementById(btn.getAttribute('data-copy-target'));
									if (!el) return;
									var txt = el.value !== undefined ? el.value : el.textContent;
									if (navigator.clipboard && navigator.clipboard.writeText) {
										navigator.clipboard.writeText(txt).then(function(){
											var old = btn.textContent; btn.textContent = 'Copied!';
											setTimeout(function(){ btn.textContent = old; }, 1400);
										});
									}
								});
							})();
							</script>
						</td>
					</tr>
				</table>

				<?php endif; ?>
				<?php if ( 'general' === $active_tab ) : ?>
				<h2><?php esc_html_e( 'Appearance & CSS Templater', 'starlight-jobs' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Customize the look of [job_board] without editing plugin files. Preset templates set sensible defaults that you can override below.', 'starlight-jobs' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="jb_color_mode"><?php esc_html_e( 'Color Mode', 'starlight-jobs' ); ?></label></th>
						<td>
							<select id="jb_color_mode" name="jb_settings[color_mode]">
								<option value="light" <?php selected( $s['color_mode'], 'light' ); ?>><?php esc_html_e( 'Light Mode', 'starlight-jobs' ); ?></option>
								<option value="dark" <?php selected( $s['color_mode'], 'dark' ); ?>><?php esc_html_e( 'Dark Mode', 'starlight-jobs' ); ?></option>
								<option value="auto" <?php selected( $s['color_mode'], 'auto' ); ?>><?php esc_html_e( 'Auto (Follow Visitor Device)', 'starlight-jobs' ); ?></option>
							</select>
							<label style="margin-left: 12px;">
								<input type="checkbox" name="jb_settings[show_theme_toggle]" value="1" <?php checked( (int) $s['show_theme_toggle'], 1 ); ?> />
								<?php esc_html_e( 'Show Light/Dark toggle button on the board', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_style_preset"><?php esc_html_e( 'Style Preset', 'starlight-jobs' ); ?></label></th>
						<td>
							<select id="jb_style_preset" name="jb_settings[style_preset]">
								<option value="light_cards" <?php selected( $s['style_preset'], 'light_cards' ); ?>><?php esc_html_e( 'Clean Light Cards (Great on dark backgrounds)', 'starlight-jobs' ); ?></option>
								<option value="dark_slate" <?php selected( $s['style_preset'], 'dark_slate' ); ?>><?php esc_html_e( 'Dark Slate Cards (Great on light backgrounds)', 'starlight-jobs' ); ?></option>
								<option value="minimal" <?php selected( $s['style_preset'], 'minimal' ); ?>><?php esc_html_e( 'Minimal / Inherit Theme', 'starlight-jobs' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_accent_color"><?php esc_html_e( 'Accent Color', 'starlight-jobs' ); ?></label></th>
						<td><input type="color" id="jb_accent_color" name="jb_settings[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_card_bg_color"><?php esc_html_e( 'Card Background Color', 'starlight-jobs' ); ?></label></th>
						<td><input type="color" id="jb_card_bg_color" name="jb_settings[card_bg_color]" value="<?php echo esc_attr( $s['card_bg_color'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_card_text_color"><?php esc_html_e( 'Card Text Color', 'starlight-jobs' ); ?></label></th>
						<td><input type="color" id="jb_card_text_color" name="jb_settings[card_text_color]" value="<?php echo esc_attr( $s['card_text_color'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_heading_color"><?php esc_html_e( 'Board & Category Heading Color', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="text" id="jb_heading_color" name="jb_settings[heading_color]" value="<?php echo esc_attr( $s['heading_color'] ); ?>" class="small-text" placeholder="#ffffff" />
							<p class="description"><?php esc_html_e( 'Optional hex color (e.g., #ffffff on dark Divi sections). Leave blank to inherit theme color.', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_card_radius"><?php esc_html_e( 'Card Border Radius (px)', 'starlight-jobs' ); ?></label></th>
						<td><input type="number" min="0" max="32" id="jb_card_radius" name="jb_settings[card_radius]" value="<?php echo esc_attr( $s['card_radius'] ); ?>" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_card_gap"><?php esc_html_e( 'Card Spacing (px)', 'starlight-jobs' ); ?></label></th>
						<td><input type="number" min="4" max="48" id="jb_card_gap" name="jb_settings[card_gap]" value="<?php echo esc_attr( $s['card_gap'] ); ?>" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_search_min_jobs"><?php esc_html_e( 'Minimum Jobs to Show Search', 'starlight-jobs' ); ?></label></th>
						<td>
							<input type="number" min="0" max="500" id="jb_search_min_jobs" name="jb_settings[search_min_jobs]" value="<?php echo esc_attr( $s['search_min_jobs'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Search bar appears automatically when active listings reach this number (default: 20). Set to 0 to disable search.', 'starlight-jobs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Subtle Animations', 'starlight-jobs' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="jb_settings[enable_animations]" value="1" <?php checked( (int) $s['enable_animations'], 1 ); ?> />
								<?php esc_html_e( 'Enable subtle fade/slide-in animations on job cards and modal (respects reduced-motion)', 'starlight-jobs' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="jb_custom_css"><?php esc_html_e( 'Custom CSS Overrides', 'starlight-jobs' ); ?></label></th>
						<td>
							<textarea id="jb_custom_css" name="jb_settings[custom_css]" rows="5" class="large-text code" placeholder=".jb-org-name { font-family: 'Montserrat', sans-serif; }"><?php echo esc_textarea( $s['custom_css'] ); ?></textarea>
						</td>
					</tr>
				</table>
				<?php endif; ?>

				<?php submit_button(); ?>
			</form>
		</div>
		<div id="jb-toast-container" aria-live="polite" style="position:fixed;bottom:24px;right:24px;z-index:100000;display:flex;flex-direction:column;gap:8px;max-width:420px;"></div>
		<script>
		jQuery(function($){
			function showToast(message, isSuccess) {
				var bg = isSuccess ? '#166534' : '#991b1b';
				var $toast = $('<div role="status" style="display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:6px;color:#fff;font-size:13px;line-height:1.4;box-shadow:0 6px 20px rgba(0,0,0,0.18);"></div>').css('background', bg);
				var $text = $('<span style="flex:1;"></span>').text(message);
				var $close = $('<button type="button" aria-label="Dismiss" style="background:none;border:0;color:#fff;cursor:pointer;font-size:16px;line-height:1;padding:0;opacity:0.85;">&times;</button>');
				$close.on('click', function(){ $toast.fadeOut(150, function(){ $(this).remove(); }); });
				$toast.append($text, $close).appendTo('#jb-toast-container');
				if (isSuccess) {
					setTimeout(function(){ $toast.fadeOut(200, function(){ $(this).remove(); }); }, 4500);
				}
			}

			$('#jb-send-test-email-btn').on('click', function(){
				var $btn = $(this);
				var originalLabel = $btn.text();
				$btn.prop('disabled', true).text('<?php echo esc_js( __( 'Sending...', 'starlight-jobs' ) ); ?>');
				$.post(ajaxurl, {
					action: 'jb_send_test_email',
					nonce: $btn.data('nonce'),
					email: $('#jb_notify_admin_email').val(),
					from_email: $('#jb_from_email').val()
				}).done(function(res){
					var msg = (res && res.data && res.data.message) ? res.data.message : 'Done.';
					showToast(msg, !!(res && res.success));
				}).fail(function(xhr){
					var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ? xhr.responseJSON.data.message : 'Failed to send.';
					showToast(msg, false);
				}).always(function(){
					$btn.prop('disabled', false).text(originalLabel);
				});
			});
		});
		</script>
		<?php
	}
}
