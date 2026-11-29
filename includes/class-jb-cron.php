<?php
/**
 * Daily Maintenance Cron: Auto-Archive (6 months / deadline / filled grace) & Expiry Reminder Emails.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JB_Cron {

	const HOOK = 'jb_daily_maintenance_cron';

	/**
	 * Register cron hook.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_daily_maintenance' ) );
	}

	/**
	 * Schedule daily event on activation.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Unschedule on deactivation.
	 */
	public static function unschedule() {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * Execute daily checks:
	 * 1) Archive filled listings after 14-day grace period (if grace_14 enabled).
	 * 2) Send one-time expiry reminder email before auto-archive (if enabled & not filled).
	 * 3) Auto-archive listings past configured age (default 180 days) or past deadline.
	 */
	public static function run_daily_maintenance() {
		$settings = JB_Settings::get_all();
		$now      = current_time( 'timestamp' );

		$listings = get_posts(
			array(
				'post_type'      => JB_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		if ( empty( $listings ) ) {
			return;
		}

		$archive_days        = (int) $settings['auto_archive_days'];
		$respect_deadline    = ! empty( $settings['respect_deadline_archive'] );
		$filled_behavior     = $settings['filled_behavior'];
		$enable_expiry_email = ! empty( $settings['enable_expiry_email'] );
		$days_before         = max( 1, (int) $settings['expiry_email_days_before'] );

		foreach ( $listings as $post_id ) {
			$is_filled = ( '1' === get_post_meta( $post_id, '_jb_is_filled', true ) );
			$filled_at = (int) get_post_meta( $post_id, '_jb_filled_at', true );

			// 1. Grace period archive for filled jobs.
			if ( $is_filled && 'grace_14' === $filled_behavior && $filled_at > 0 ) {
				if ( ( $now - $filled_at ) >= ( 14 * DAY_IN_SECONDS ) ) {
					self::archive_listing( $post_id );
					continue;
				}
			}

			$post_ts     = (int) get_post_time( 'U', true, $post_id );
			$archive_ts  = ( $archive_days > 0 ) ? ( $post_ts + ( $archive_days * DAY_IN_SECONDS ) ) : 0;
			$deadline    = get_post_meta( $post_id, '_jb_deadline', true );
			$deadline_ts = $deadline ? strtotime( $deadline . ' 23:59:59' ) : 0;

			// Determine effective archive timestamp.
			$effective_archive_ts = $archive_ts;
			if ( $respect_deadline && $deadline_ts > 0 ) {
				if ( 0 === $effective_archive_ts || $deadline_ts < $effective_archive_ts ) {
					$effective_archive_ts = $deadline_ts;
				}
			}

			// 2. Archive if past effective archive timestamp.
			if ( $effective_archive_ts > 0 && $now >= $effective_archive_ts ) {
				self::archive_listing( $post_id );
				continue;
			}

			// 3. Send one-time expiry reminder email if enabled, not filled, and within window.
			if ( $enable_expiry_email && ! $is_filled && $effective_archive_ts > 0 ) {
				$already_notified = ( '1' === get_post_meta( $post_id, '_jb_expiry_notified', true ) );
				if ( ! $already_notified ) {
					$notify_window_start = $effective_archive_ts - ( $days_before * DAY_IN_SECONDS );
					if ( $now >= $notify_window_start ) {
						self::send_expiry_reminder( $post_id, $effective_archive_ts, $settings );
					}
				}
			}
		}
	}

	/**
	 * Move listing to Archived status.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function archive_listing( $post_id ) {
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => JB_Post_Type::STATUS_ARCHIVED,
			)
		);
	}

	/**
	 * Send one-time expiry reminder email to the listing contact.
	 *
	 * @param int   $post_id              Post ID.
	 * @param int   $effective_archive_ts Archive timestamp.
	 * @param array $settings             Plugin settings.
	 */
	private static function send_expiry_reminder( $post_id, $effective_archive_ts, $settings ) {
		$contact_email = get_post_meta( $post_id, '_jb_contact_email', true );
		if ( ! is_email( $contact_email ) ) {
			return;
		}

		$org_name = get_post_meta( $post_id, '_jb_org_name', true );
		$position = get_the_title( $post_id );
		$repl     = array(
			'{organization}' => $org_name ? $org_name : __( 'your organization', 'starlight-jobs' ),
			'{position}'     => $position,
			'{board_title}'  => $settings['board_title'],
			'{archive_date}' => date_i18n( get_option( 'date_format' ), $effective_archive_ts ),
			'{admin_email}'  => is_email( $settings['notify_admin_email'] ) ? $settings['notify_admin_email'] : get_option( 'admin_email' ),
		);

		$subject = strtr( $settings['expiry_email_subject'], $repl );
		$body    = strtr( $settings['expiry_email_body'], $repl );

		$headers  = array( 'Content-Type: text/plain; charset=UTF-8' );
		$from_hdr = JB_Settings::get_from_header();
		if ( '' !== $from_hdr ) {
			$headers[] = $from_hdr;
		}
		$sent = wp_mail( $contact_email, $subject, $body, $headers );
		if ( $sent ) {
			update_post_meta( $post_id, '_jb_expiry_notified', '1' );
		}
	}
}
