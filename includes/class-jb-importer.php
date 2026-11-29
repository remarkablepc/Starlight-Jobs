<?php
/**
 * Admin "Import from Text" Tool with Smart Extraction, Auto/Batch Splitter & Preview/Confirm Workflow.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JB_Importer {

	/**
	 * Register admin menu.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_submenu' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
	}

	/**
	 * Add Import from Text submenu under Job Board.
	 */
	public static function add_submenu() {
		add_submenu_page(
			'edit.php?post_type=' . JB_Post_Type::POST_TYPE,
			__( 'Import from Text', 'starlight-jobs' ),
			__( 'Import from Text', 'starlight-jobs' ),
			'edit_posts',
			'jb-import-text',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Render importer page (Step 1: Paste, Step 2: Preview & Confirm, Step 3: Created).
	 */
	public static function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$parsed       = null;
		$parsed_batch = null;
		$created_ids  = array();
		$error        = '';

		// Step 2 -> Step 3: Save confirmed single listing.
		if ( isset( $_POST['jb_import_confirm'] ) && check_admin_referer( 'jb_import_confirm_action', 'jb_import_confirm_nonce' ) ) {
			$result = self::create_listing_from_array( $_POST, true );
			if ( is_wp_error( $result ) ) {
				$error = $result->get_error_message();
			} else {
				$created_ids[] = $result;
			}
		} elseif ( isset( $_POST['jb_import_batch_confirm'] ) && check_admin_referer( 'jb_import_batch_action', 'jb_import_batch_nonce' ) ) {
			// Step 2 -> Step 3: Save confirmed batch listings.
			$jobs = isset( $_POST['jobs'] ) && is_array( $_POST['jobs'] ) ? wp_unslash( $_POST['jobs'] ) : array();
			foreach ( $jobs as $job_data ) {
				if ( empty( $job_data['include'] ) ) {
					continue;
				}
				$result = self::create_listing_from_array( $job_data, false );
				if ( ! is_wp_error( $result ) ) {
					$created_ids[] = $result;
				}
			}
			if ( empty( $created_ids ) ) {
				$error = __( 'No valid job listings were selected or created.', 'starlight-jobs' );
			}
		} elseif ( isset( $_POST['jb_import_file'] ) && check_admin_referer( 'jb_import_file_action', 'jb_import_file_nonce' ) ) {
			if ( empty( $_FILES['jb_data_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['jb_data_file']['tmp_name'] ) ) {
				$error = __( 'Please choose a CSV or JSON file to upload.', 'starlight-jobs' );
			} else {
				$fname = isset( $_FILES['jb_data_file']['name'] ) ? strtolower( (string) $_FILES['jb_data_file']['name'] ) : '';
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$raw_file = (string) file_get_contents( $_FILES['jb_data_file']['tmp_name'] );
				if ( '.json' === substr( $fname, -5 ) || 0 === strpos( ltrim( $raw_file ), '[' ) || 0 === strpos( ltrim( $raw_file ), '{' ) ) {
					$parsed_batch = self::parse_json_rows( $raw_file );
				} else {
					$parsed_batch = self::parse_csv_rows( $raw_file );
				}
				if ( empty( $parsed_batch ) ) {
					$parsed_batch = null;
					$error        = __( 'No valid job rows were found in the uploaded file.', 'starlight-jobs' );
				}
			}
		} elseif ( isset( $_POST['jb_import_parse'] ) && check_admin_referer( 'jb_import_parse_action', 'jb_import_parse_nonce' ) ) {
			// Step 1 -> Step 2: Parse pasted text (single or multi-job).
			$raw_text = isset( $_POST['jb_raw_email'] ) ? wp_unslash( $_POST['jb_raw_email'] ) : '';
			$split    = ! empty( $_POST['jb_split_multiple'] );

			if ( $split ) {
				$parsed_batch = self::parse_batch_text( $raw_text );
				if ( empty( $parsed_batch ) ) {
					$parsed_batch = null;
					$error        = __( 'No job segments were found.', 'starlight-jobs' );
				}
			} else {
				$parsed = self::parse_email_text( $raw_text );
			}
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Job Listings from Text', 'starlight-jobs' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Paste raw text, emails, or existing job board content below. The parser strips formatting, extracts organization, role, location, email, phone, deadline, and links (including hyperlinks), and lets you review before publishing.', 'starlight-jobs' ); ?>
			</p>

			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! empty( $created_ids ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of created listings */
								_n( '%d job listing created!', '%d job listings created!', count( $created_ids ), 'starlight-jobs' ),
								count( $created_ids )
							)
						);
						?>
						<?php foreach ( $created_ids as $idx => $cid ) : ?>
							<?php echo $idx > 0 ? ' | ' : ' — '; ?>
							<a href="<?php echo esc_url( get_edit_post_link( $cid ) ); ?>"><?php echo esc_html( get_the_title( $cid ) ); ?></a>
						<?php endforeach; ?>
						| <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . JB_Post_Type::POST_TYPE ) ); ?>"><?php esc_html_e( 'View All Listings', 'starlight-jobs' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( is_array( $parsed_batch ) ) : ?>
				<?php self::render_batch_confirm_form( $parsed_batch ); ?>
			<?php elseif ( is_array( $parsed ) ) : ?>
				<?php self::render_confirm_form( $parsed ); ?>
			<?php else : ?>
				<form method="post" id="jb-import-text-form">
					<?php wp_nonce_field( 'jb_import_parse_action', 'jb_import_parse_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="jb_rich_paste"><?php esc_html_e( 'Paste Text or Rich Content', 'starlight-jobs' ); ?></label></th>
							<td>
								<div id="jb_rich_paste" contenteditable="true" style="min-height:240px;max-height:520px;overflow-y:auto;padding:12px;border:1px solid #8c8f94;border-radius:4px;background:#fff;color:#1d2327;font-size:14px;line-height:1.5;" data-placeholder="<?php esc_attr_e( 'Paste directly from Gmail, Word, or your website here — hyperlinks will be preserved...', 'starlight-jobs' ); ?>"></div>
								<textarea id="jb_raw_email" name="jb_raw_email" style="display:none;"></textarea>
								<p class="description"><?php esc_html_e( 'Rich-paste box: preserves clickable hyperlinks (<a href>) from Gmail, Word, and web pages. For multiple jobs, separate with --- or let the auto-splitter detect listings.', 'starlight-jobs' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Multiple Jobs', 'starlight-jobs' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="jb_split_multiple" value="1" checked />
									<?php esc_html_e( 'Split multiple jobs (uses --- separators if present, or auto-detects separate listings & category headings)', 'starlight-jobs' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Parse & Preview', 'starlight-jobs' ), 'primary', 'jb_import_parse' ); ?>
				</form>
				<script>
				(function(){
					var box = document.getElementById('jb_rich_paste');
					var hidden = document.getElementById('jb_raw_email');
					var form = document.getElementById('jb-import-text-form');
					if (box && hidden && form) {
						form.addEventListener('submit', function(e){
							var html = box.innerHTML.trim();
							if (!box.textContent.trim()) {
								e.preventDefault();
								box.focus();
								return;
							}
							hidden.value = html;
						});
					}
				})();
				</script>

				<hr style="margin:24px 0;" />
				<h2><?php esc_html_e( 'Or Upload a CSV / JSON File', 'starlight-jobs' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Upload a .csv or .json export (columns/keys like title, organization, location, email, phone, apply_url, attachment_url, deadline, category, tags, description).', 'starlight-jobs' ); ?></p>
				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( 'jb_import_file_action', 'jb_import_file_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="jb_data_file"><?php esc_html_e( 'CSV / JSON File', 'starlight-jobs' ); ?></label></th>
							<td><input type="file" id="jb_data_file" name="jb_data_file" accept=".csv,.json,text/csv,application/json" required /></td>
						</tr>
					</table>
					<?php submit_button( __( 'Upload & Preview', 'starlight-jobs' ), 'secondary', 'jb_import_file' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render editable preview/confirm form for a single job.
	 *
	 * @param array $parsed Parsed fields.
	 */
	private static function render_confirm_form( $parsed ) {
		$org_label  = JB_Settings::get( 'org_label' );
		$categories = get_terms(
			array(
				'taxonomy'   => JB_Post_Type::TAX_CAT,
				'hide_empty' => false,
			)
		);
		?>
		<h2><?php esc_html_e( 'Review Extracted Details', 'starlight-jobs' ); ?></h2>
		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'jb_import_confirm_action', 'jb_import_confirm_nonce' ); ?>
			<table class="form-table">
				<tr>
					<th><label for="jb_imp_org"><?php echo esc_html( $org_label ); ?> *</label></th>
					<td><input type="text" id="jb_imp_org" name="org_name" value="<?php echo esc_attr( $parsed['org_name'] ); ?>" class="regular-text" required /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_title"><?php esc_html_e( 'Position Title', 'starlight-jobs' ); ?> *</label></th>
					<td><input type="text" id="jb_imp_title" name="position_title" value="<?php echo esc_attr( $parsed['position_title'] ); ?>" class="regular-text" required /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_cat"><?php esc_html_e( 'Category', 'starlight-jobs' ); ?></label></th>
					<td>
						<?php if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) : ?>
							<select id="jb_imp_cat" name="category_id">
								<option value="0"><?php esc_html_e( '— Select Category —', 'starlight-jobs' ); ?></option>
								<?php foreach ( $categories as $cat ) : ?>
									<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php selected( (int) $parsed['category_id'], (int) $cat->term_id ); ?>>
										<?php echo esc_html( $cat->name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						<?php endif; ?>
						<input type="text" name="new_category" value="<?php echo esc_attr( $parsed['suggested_category'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Or create new category...', 'starlight-jobs' ); ?>" />
					</td>
				</tr>
				<tr>
					<th><label for="jb_imp_tags"><?php esc_html_e( 'Tags (comma-separated)', 'starlight-jobs' ); ?></label></th>
					<td><input type="text" id="jb_imp_tags" name="tags" value="<?php echo esc_attr( implode( ', ', $parsed['tags'] ) ); ?>" class="regular-text" placeholder="e.g., Full-Time, Interim" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_loc"><?php esc_html_e( 'Location', 'starlight-jobs' ); ?></label></th>
					<td><input type="text" id="jb_imp_loc" name="location" value="<?php echo esc_attr( $parsed['location'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_email"><?php esc_html_e( 'Contact Email', 'starlight-jobs' ); ?></label></th>
					<td><input type="email" id="jb_imp_email" name="contact_email" value="<?php echo esc_attr( $parsed['contact_email'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_phone"><?php esc_html_e( 'Contact Phone', 'starlight-jobs' ); ?></label></th>
					<td><input type="text" id="jb_imp_phone" name="contact_phone" value="<?php echo esc_attr( $parsed['contact_phone'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_url"><?php esc_html_e( 'More Info / Apply URL', 'starlight-jobs' ); ?></label></th>
					<td><input type="url" id="jb_imp_url" name="apply_url" value="<?php echo esc_attr( $parsed['apply_url'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_att_url"><?php esc_html_e( 'Download / PDF URL', 'starlight-jobs' ); ?></label></th>
					<td><input type="url" id="jb_imp_att_url" name="attachment_url" value="<?php echo esc_attr( $parsed['attachment_url'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_deadline"><?php esc_html_e( 'Application Deadline', 'starlight-jobs' ); ?></label></th>
					<td><input type="date" id="jb_imp_deadline" name="deadline" value="<?php echo esc_attr( $parsed['deadline'] ); ?>" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_desc"><?php esc_html_e( 'Cleaned Description', 'starlight-jobs' ); ?></label></th>
					<td><textarea id="jb_imp_desc" name="description" rows="8" class="large-text"><?php echo esc_textarea( $parsed['description'] ); ?></textarea></td>
				</tr>
				<tr>
					<th><label for="jb_imp_file"><?php esc_html_e( 'Upload Job File (PDF / DOCX)', 'starlight-jobs' ); ?></label></th>
					<td><input type="file" id="jb_imp_file" name="attachment_file" accept=".pdf,.doc,.docx" /></td>
				</tr>
				<tr>
					<th><label for="jb_imp_status"><?php esc_html_e( 'Save As', 'starlight-jobs' ); ?></label></th>
					<td>
						<select id="jb_imp_status" name="post_status">
							<option value="publish"><?php esc_html_e( 'Published (Live on Board)', 'starlight-jobs' ); ?></option>
							<option value="draft"><?php esc_html_e( 'Draft', 'starlight-jobs' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Create Job Listing', 'starlight-jobs' ), 'primary', 'jb_import_confirm' ); ?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . JB_Post_Type::POST_TYPE . '&page=jb-import-text' ) ); ?>" class="button">
				<?php esc_html_e( 'Start Over', 'starlight-jobs' ); ?>
			</a>
		</form>
		<?php
	}

	/**
	 * Render editable preview/confirm form for multiple jobs.
	 *
	 * @param array $parsed_batch Array of parsed job arrays.
	 */
	private static function render_batch_confirm_form( $parsed_batch ) {
		$org_label  = JB_Settings::get( 'org_label' );
		$categories = get_terms(
			array(
				'taxonomy'   => JB_Post_Type::TAX_CAT,
				'hide_empty' => false,
			)
		);
		?>
		<h2>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of detected job segments */
					__( 'Review %d Extracted Job Listings', 'starlight-jobs' ),
					count( $parsed_batch )
				)
			);
			?>
		</h2>
		<form method="post">
			<?php wp_nonce_field( 'jb_import_batch_action', 'jb_import_batch_nonce' ); ?>
			<?php foreach ( $parsed_batch as $i => $item ) : ?>
				<div class="postbox" style="padding: 14px 18px; margin-bottom: 18px;">
					<h3 style="margin-top: 0;">
						<label>
							<input type="checkbox" name="jobs[<?php echo absint( $i ); ?>][include]" value="1" checked />
							<?php echo esc_html( sprintf( __( 'Job #%d', 'starlight-jobs' ), $i + 1 ) ); ?>
						</label>
					</h3>
					<table class="form-table">
						<tr>
							<th><?php echo esc_html( $org_label ); ?> *</th>
							<td><input type="text" name="jobs[<?php echo absint( $i ); ?>][org_name]" value="<?php echo esc_attr( $item['org_name'] ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Position Title', 'starlight-jobs' ); ?> *</th>
							<td><input type="text" name="jobs[<?php echo absint( $i ); ?>][position_title]" value="<?php echo esc_attr( $item['position_title'] ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Category', 'starlight-jobs' ); ?></th>
							<td>
								<?php if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) : ?>
									<select name="jobs[<?php echo absint( $i ); ?>][category_id]">
										<option value="0"><?php esc_html_e( '— Select Category —', 'starlight-jobs' ); ?></option>
										<?php foreach ( $categories as $cat ) : ?>
											<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php selected( (int) $item['category_id'], (int) $cat->term_id ); ?>>
												<?php echo esc_html( $cat->name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								<?php endif; ?>
								<input type="text" name="jobs[<?php echo absint( $i ); ?>][new_category]" value="<?php echo esc_attr( $item['suggested_category'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Or create new category...', 'starlight-jobs' ); ?>" />
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Tags', 'starlight-jobs' ); ?></th>
							<td><input type="text" name="jobs[<?php echo absint( $i ); ?>][tags]" value="<?php echo esc_attr( implode( ', ', $item['tags'] ) ); ?>" class="regular-text" /></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Location / Email / Phone / Deadline', 'starlight-jobs' ); ?></th>
							<td>
								<input type="text" name="jobs[<?php echo absint( $i ); ?>][location]" value="<?php echo esc_attr( $item['location'] ); ?>" placeholder="Location" />
								<input type="email" name="jobs[<?php echo absint( $i ); ?>][contact_email]" value="<?php echo esc_attr( $item['contact_email'] ); ?>" placeholder="Email" />
								<input type="text" name="jobs[<?php echo absint( $i ); ?>][contact_phone]" value="<?php echo esc_attr( $item['contact_phone'] ); ?>" placeholder="Phone" />
								<input type="date" name="jobs[<?php echo absint( $i ); ?>][deadline]" value="<?php echo esc_attr( $item['deadline'] ); ?>" />
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'More Info URL', 'starlight-jobs' ); ?></th>
							<td><input type="url" name="jobs[<?php echo absint( $i ); ?>][apply_url]" value="<?php echo esc_attr( $item['apply_url'] ); ?>" class="large-text" /></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Download / PDF URL', 'starlight-jobs' ); ?></th>
							<td><input type="url" name="jobs[<?php echo absint( $i ); ?>][attachment_url]" value="<?php echo esc_attr( $item['attachment_url'] ); ?>" class="large-text" /></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Cleaned Description', 'starlight-jobs' ); ?></th>
							<td><textarea name="jobs[<?php echo absint( $i ); ?>][description]" rows="5" class="large-text"><?php echo esc_textarea( $item['description'] ); ?></textarea></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Save As', 'starlight-jobs' ); ?></th>
							<td>
								<select name="jobs[<?php echo absint( $i ); ?>][post_status]">
									<option value="publish"><?php esc_html_e( 'Published (Live on Board)', 'starlight-jobs' ); ?></option>
									<option value="draft"><?php esc_html_e( 'Draft', 'starlight-jobs' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
				</div>
			<?php endforeach; ?>
			<?php submit_button( __( 'Create Selected Job Listings', 'starlight-jobs' ), 'primary', 'jb_import_batch_confirm' ); ?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . JB_Post_Type::POST_TYPE . '&page=jb-import-text' ) ); ?>" class="button">
				<?php esc_html_e( 'Start Over', 'starlight-jobs' ); ?>
			</a>
		</form>
		<?php
	}

	/**
	 * Split pasted text into multiple job segments (explicit --- or auto-detected).
	 *
	 * @param string $raw Raw pasted text.
	 * @return array
	 */
	public static function parse_batch_text( $raw ) {
		$normalized = preg_replace( '#<(?:br\s*/?|/?(?:p|div|li|h[1-6]|tr))(?:\s[^>]*)?>#i', "\n", $raw );
		$normalized = preg_replace( "/\r\n|\r/", "\n", $normalized );

		// 1. Explicit --- separator takes priority.
		if ( preg_match( '/^\s*---+\s*$/m', $normalized ) ) {
			$segments = preg_split( '/^\s*---+\s*$/m', $normalized );
			$results  = array();
			foreach ( $segments as $seg ) {
				if ( '' !== trim( wp_strip_all_tags( $seg ) ) ) {
					$results[] = self::parse_email_text( $seg );
				}
			}
			return $results;
		}

		// 2. Auto-detect category headings, blank-line gaps (2+ blank lines), and new job starts.
		$lines         = explode( "\n", $normalized );
		$blocks        = array();
		$current_block = array();
		$active_cat    = '';
		$blank_streak  = 0;

		foreach ( $lines as $line ) {
			$plain = trim( str_replace( "\xC2\xA0", ' ', html_entity_decode( wp_strip_all_tags( $line ), ENT_QUOTES, 'UTF-8' ) ) );

			if ( '' === $plain ) {
				$blank_streak++;
				if ( $blank_streak >= 2 && ! empty( $current_block ) ) {
					$blocks[]      = array(
						'cat'  => $active_cat,
						'text' => implode( "\n", $current_block ),
					);
					$current_block = array();
				}
				continue;
			}

			$blank_streak = 0;

			// Detect standalone category heading lines (short, no period, matches known category keywords).
			if ( strlen( $plain ) <= 55 && false === strpos( $plain, '.' ) && ! preg_match( '/\bis\s+(?:seeking|looking|in\s+need)/i', $plain ) && self::is_category_heading_line( $plain ) ) {
				if ( ! empty( $current_block ) ) {
					$blocks[]      = array(
						'cat'  => $active_cat,
						'text' => implode( "\n", $current_block ),
					);
					$current_block = array();
				}
				$active_cat = $plain;
				continue;
			}

			// Detect start of a new job line if current_block already has content.
			if ( ! empty( $current_block ) && self::looks_like_new_job_start( $plain ) ) {
				$blocks[]      = array(
					'cat'  => $active_cat,
					'text' => implode( "\n", $current_block ),
				);
				$current_block = array( $line );
				continue;
			}

			$current_block[] = $line;
		}

		if ( ! empty( $current_block ) ) {
			$blocks[] = array(
				'cat'  => $active_cat,
				'text' => implode( "\n", $current_block ),
			);
		}

		$results = array();
		foreach ( $blocks as $blk ) {
			if ( '' !== trim( wp_strip_all_tags( $blk['text'] ) ) ) {
				$results[] = self::parse_email_text( $blk['text'], $blk['cat'] );
			}
		}
		return $results;
	}

	/**
	 * Check if a short line is a standalone category heading.
	 *
	 * @param string $line Plain line.
	 * @return bool
	 */
	private static function is_category_heading_line( $line ) {
		if ( preg_match( '/^(?:Pastoral|Music\s+and\s+Worship|Secretary\s+and\s+Admin|Children\s+and\s+Family|Youth|Student|Worship|Administration)/i', $line ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Check if a line starts a new job listing.
	 *
	 * @param string $line Plain line.
	 * @return bool
	 */
	private static function looks_like_new_job_start( $line ) {
		if ( '' === $line ) {
			return false;
		}
		if ( preg_match( '/^[A-Z][A-Za-z0-9&\'\.\s\(\)\-]+?\s+(?:located\s+in\s+[^,]+,\s*[A-Za-z]+\s+)?(?:is\s+(?:currently\s+|prayerfully\s+)?(?:seeking|looking\s+for|in\s+need\s+of))/i', $line ) ) {
			return true;
		}
		if ( preg_match( '/^[A-Z][A-Za-z0-9&\'\.\s\(\)]{3,65}\s+-\s+[A-Z]/', $line ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Parse raw text into structured job fields.
	 *
	 * @param string $raw          Raw pasted text or HTML.
	 * @param string $category_hint Optional category heading carried from batch context.
	 * @return array
	 */
	public static function parse_email_text( $raw, $category_hint = '' ) {
		$extracted_urls = array();

		// 1. Capture HTML <a href="..."> links BEFORE stripping tags.
		if ( preg_match_all( '/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $raw, $html_links ) ) {
			foreach ( $html_links[1] as $href ) {
				$extracted_urls[] = $href;
			}
		}

		// 2. Capture Markdown [label](url) links and replace with label in description.
		$text_for_clean = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)]+)\)/',
			function ( $m ) use ( &$extracted_urls ) {
				$extracted_urls[] = trim( $m[2] );
				return $m[1];
			},
			$raw
		);

		$clean = wp_strip_all_tags( $text_for_clean );
		$clean = html_entity_decode( $clean, ENT_QUOTES, 'UTF-8' );
		$clean = preg_replace( "/\r\n|\r/", "\n", $clean );
		$clean = preg_replace( "/[ \t]+/", ' ', $clean );
		$clean = preg_replace( "/\n{3,}/", "\n\n", trim( $clean ) );

		// 3. Also capture any bare URLs in plain text.
		if ( preg_match_all( '#https?://[^\s<>"\'\)]+#i', $clean, $bare_urls ) ) {
			foreach ( $bare_urls[0] as $u ) {
				$extracted_urls[] = rtrim( $u, '.,;:' );
			}
		}

		$result = array(
			'org_name'           => '',
			'position_title'     => '',
			'category_id'        => 0,
			'suggested_category' => '',
			'tags'               => array(),
			'location'           => '',
			'contact_email'      => '',
			'contact_phone'      => '',
			'apply_url'          => '',
			'attachment_url'     => '',
			'deadline'           => '',
			'description'        => $clean,
		);

		// Classify extracted URLs into attachment_url (.pdf/.doc/.docx) vs apply_url.
		foreach ( $extracted_urls as $u ) {
			if ( 0 === stripos( $u, 'mailto:' ) ) {
				$maybe_email = sanitize_email( substr( $u, 7 ) );
				if ( is_email( $maybe_email ) && '' === $result['contact_email'] ) {
					$result['contact_email'] = $maybe_email;
				}
				continue;
			}
			$clean_u = esc_url_raw( $u );
			if ( ! $clean_u ) {
				continue;
			}
			if ( preg_match( '/\.(pdf|docx?)(\?.*)?$/i', $clean_u ) ) {
				if ( '' === $result['attachment_url'] ) {
					$result['attachment_url'] = $clean_u;
				}
			} elseif ( '' === $result['apply_url'] ) {
				$result['apply_url'] = $clean_u;
			}
		}

		// Email from plain text.
		if ( '' === $result['contact_email'] && preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $clean, $m ) ) {
			$result['contact_email'] = sanitize_email( $m[0] );
		}

		// Phone from plain text.
		if ( preg_match( '/(?:\+?1[-.\s]?)?\(?\d{3}\)?[-.\s]\d{3}[-.\s]\d{4}/', $clean, $m ) ) {
			$result['contact_phone'] = trim( $m[0] );
		}

		// Deadline / due date (handles "by ...", "resumes due: ...", "closing date ...", "until ...", "no later than ...", etc.).
		$date_pattern = '(?:[A-Za-z]{3,9}\.?\s+\d{1,2}(?:st|nd|rd|th)?,?\s+\d{4}|\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{4}-\d{2}-\d{2})';
		if ( preg_match( '/(?:resumes\s+due|closing\s+date|closes\s+(?:on)?|applications?\s+due|due\s+(?:date|by)?|deadline|no\s+later\s+than|on\s+or\s+before|prior\s+to|accepted\s+(?:until|through)|open\s+until|until|through|by)[:\s]+(' . $date_pattern . ')/i', $clean, $m ) ) {
			$clean_date = preg_replace( '/(\d)(?:st|nd|rd|th)\b/i', '$1', str_replace( '.', '', $m[1] ) );
			$ts         = strtotime( $clean_date );
			if ( $ts ) {
				$result['deadline'] = date( 'Y-m-d', $ts );
			}
		}

		// Location ("located in City, State" or "(City, ST)").
		if ( preg_match( '/(?:located\s+in|\bin)\s+([A-Z][a-zA-Z\s]+,\s*(?:[A-Z]{2}|Tennessee|Georgia|Alabama|North Carolina|Virginia|Kentucky|Texas|Florida))\b/', $clean, $m ) ) {
			$result['location'] = trim( $m[1] );
		} elseif ( preg_match( '/\(([A-Z][a-zA-Z\s]+,\s*[A-Z]{2})\)/', $clean, $m ) ) {
			$result['location'] = trim( $m[1] );
		}

		// Organization & Position extraction.
		// Pattern A: "Org Name (Location) - Position Title - ..."
		if ( preg_match( '/^([A-Z][^\-\n]{2,70}?)\s+-\s+([^\-\n]{3,70}?)(?:\s+-\s+|\n|$)/m', $clean, $m ) ) {
			$org_raw                  = trim( $m[1] );
			$result['org_name']       = trim( preg_replace( '/\([A-Z][a-zA-Z\s]+,\s*[A-Z]{2}\)/', '', $org_raw ) );
			$result['position_title'] = trim( $m[2], " \t\n\r\0\x0B\"'." );
		} elseif ( preg_match( '/^([A-Z][A-Za-z0-9&\'\.\s\(\)\-]+?)(?:\s+located\s+in\s+[A-Za-z\s]+,\s*[A-Za-z]+)?\s+is\s+(?:currently\s+|prayerfully\s+)?(?:seeking|looking\s+for|in\s+need\s+of)\s+(?:resumes\s+(?:from\s+qualified\s+candidates\s+)?for\s+(?:our\s+next\s+)?|(?:a|an)\s+)?([^\.\n]{3,75})/im', $clean, $m ) ) {
			// Pattern B: "Org Name [located in ...] is [currently|prayerfully] seeking/looking for/in need of [a|an|resumes for] Role"
			$result['org_name'] = trim( $m[1] );
			$role               = trim( $m[2] );
			// Trim trailing clauses like "to serve as we look..." or "to lead and oversee..."
			$role                     = preg_replace( '/\s+(?:to\s+(?:serve|lead|preach|oversee)|who\s+is|for\s+our).*$/i', '', $role );
			$result['position_title'] = ucwords( trim( $role, " \t\n\r\0\x0B\"'." ) );
		}

		// Suggest Tags.
		$tag_keywords = array(
			'Full-Time'     => '/full[\s\-]?time/i',
			'Part-Time'     => '/part[\s\-]?time/i',
			'Interim'       => '/\binterim\b/i',
			'Bi-Vocational' => '/bi[\s\-]?vocational/i',
		);
		foreach ( $tag_keywords as $tag_label => $pattern ) {
			if ( preg_match( $pattern, $clean ) ) {
				$result['tags'][] = $tag_label;
			}
		}

		// Suggest Category (prefer explicit category_hint if provided).
		$existing_cats = get_terms(
			array(
				'taxonomy'   => JB_Post_Type::TAX_CAT,
				'hide_empty' => false,
			)
		);

		if ( '' !== $category_hint ) {
			$matched_id = self::find_term_id_by_name( $existing_cats, $category_hint );
			if ( $matched_id ) {
				$result['category_id'] = $matched_id;
			} else {
				$result['suggested_category'] = $category_hint;
			}
		} else {
			$cat_map = array(
				'Pastoral / Pastor Interim'    => '/\b(pastor|interim pastor|senior pastor|preach)\b/i',
				'Music and Worship'            => '/\b(music|worship|choir|media)\b/i',
				'Secretary and Administration' => '/\b(secretary|admin|administrative|office|financial)\b/i',
				'Children and Family Ministry' => '/\b(children|kids|youth|student|family)\b/i',
			);
			foreach ( $cat_map as $cat_name => $pattern ) {
				if ( preg_match( $pattern, $clean ) ) {
					$matched_id = self::find_term_id_by_name( $existing_cats, $cat_name );
					if ( $matched_id ) {
						$result['category_id'] = $matched_id;
					} else {
						$result['suggested_category'] = $cat_name;
					}
					break;
				}
			}
		}

		return $result;
	}

	/**
	 * Find existing category term ID by case-insensitive name.
	 *
	 * @param array|WP_Error $terms Terms list.
	 * @param string         $name  Target name.
	 * @return int
	 */
	private static function find_term_id_by_name( $terms, $name ) {
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return 0;
		}
		foreach ( $terms as $term ) {
			if ( 0 === strcasecmp( $term->name, $name ) ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

	/**
	 * Create job listing from a data array.
	 *
	 * @param array $data       Submitted fields.
	 * @param bool  $allow_file Whether to process $_FILES['attachment_file'].
	 * @return int|WP_Error
	 */
	private static function create_listing_from_array( $data, $allow_file = false ) {
		$org_name       = isset( $data['org_name'] ) ? sanitize_text_field( wp_unslash( $data['org_name'] ) ) : '';
		$position_title = isset( $data['position_title'] ) ? sanitize_text_field( wp_unslash( $data['position_title'] ) ) : '';
		$description    = isset( $data['description'] ) ? wp_kses_post( wp_unslash( $data['description'] ) ) : '';
		$status         = ( isset( $data['post_status'] ) && in_array( $data['post_status'], array( 'draft', 'pending' ), true ) ) ? $data['post_status'] : 'publish';

		if ( empty( $org_name ) || empty( $position_title ) ) {
			return new WP_Error( 'jb_missing', __( 'Organization and Position Title are required.', 'starlight-jobs' ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => JB_Post_Type::POST_TYPE,
				'post_title'   => $position_title,
				'post_content' => $description,
				'post_status'  => $status,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, '_jb_org_name', $org_name );
		update_post_meta( $post_id, '_jb_location', isset( $data['location'] ) ? sanitize_text_field( wp_unslash( $data['location'] ) ) : '' );
		update_post_meta( $post_id, '_jb_contact_email', isset( $data['contact_email'] ) ? sanitize_email( wp_unslash( $data['contact_email'] ) ) : '' );
		update_post_meta( $post_id, '_jb_contact_phone', isset( $data['contact_phone'] ) ? sanitize_text_field( wp_unslash( $data['contact_phone'] ) ) : '' );
		update_post_meta( $post_id, '_jb_apply_url', isset( $data['apply_url'] ) ? esc_url_raw( wp_unslash( $data['apply_url'] ) ) : '' );
		update_post_meta( $post_id, '_jb_attachment_url', isset( $data['attachment_url'] ) ? esc_url_raw( wp_unslash( $data['attachment_url'] ) ) : '' );
		update_post_meta( $post_id, '_jb_deadline', isset( $data['deadline'] ) ? sanitize_text_field( wp_unslash( $data['deadline'] ) ) : '' );
		$posted_date = ! empty( $data['posted_date'] ) ? sanitize_text_field( wp_unslash( $data['posted_date'] ) ) : gmdate( 'Y-m-d' );
		update_post_meta( $post_id, '_jb_posted_date', $posted_date );
		update_post_meta( $post_id, '_jb_is_filled', '0' );

		$cat_id  = isset( $data['category_id'] ) ? absint( $data['category_id'] ) : 0;
		$new_cat = isset( $data['new_category'] ) ? sanitize_text_field( wp_unslash( $data['new_category'] ) ) : '';
		if ( '' !== $new_cat ) {
			$term = wp_insert_term( $new_cat, JB_Post_Type::TAX_CAT );
			if ( ! is_wp_error( $term ) ) {
				$cat_id = (int) $term['term_id'];
			} elseif ( isset( $term->error_data['term_exists'] ) ) {
				$cat_id = (int) $term->error_data['term_exists'];
			}
		}
		if ( $cat_id > 0 ) {
			wp_set_object_terms( $post_id, array( $cat_id ), JB_Post_Type::TAX_CAT );
		}

		if ( ! empty( $data['tags'] ) ) {
			$raw_tags = sanitize_text_field( wp_unslash( $data['tags'] ) );
			$tag_list = array_filter( array_map( 'trim', explode( ',', $raw_tags ) ) );
			if ( ! empty( $tag_list ) ) {
				wp_set_object_terms( $post_id, $tag_list, JB_Post_Type::TAX_TAG );
			}
		}

		if ( $allow_file && ! empty( $_FILES['attachment_file']['name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$att_id = media_handle_upload( 'attachment_file', $post_id );
			if ( ! is_wp_error( $att_id ) ) {
				update_post_meta( $post_id, '_jb_attachment_id', $att_id );
				update_post_meta( $post_id, '_jb_attachment_url', wp_get_attachment_url( $att_id ) );
			}
		}

		return $post_id;
	}

	/**
	 * Parse a CSV string into normalized batch rows for preview/import.
	 *
	 * @param string $raw CSV content.
	 * @return array<int, array<string, string>>
	 */
	public static function parse_csv_rows( $raw ) {
		$raw = ltrim( (string) $raw, "\xEF\xBB\xBF" );
		$fp  = fopen( 'php://temp', 'r+' );
		if ( ! $fp ) {
			return array();
		}
		fwrite( $fp, $raw );
		rewind( $fp );

		$headers = fgetcsv( $fp );
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			fclose( $fp );
			return array();
		}
		$headers = array_map(
			static function ( $h ) {
				return strtolower( trim( preg_replace( '/[^a-z0-9_]+/i', '_', (string) $h ), '_' ) );
			},
			$headers
		);

		$rows = array();
		while ( false !== ( $cols = fgetcsv( $fp ) ) ) {
			if ( 1 === count( $cols ) && '' === trim( (string) $cols[0] ) ) {
				continue;
			}
			$assoc = array();
			foreach ( $headers as $idx => $key ) {
				if ( '' !== $key ) {
					$assoc[ $key ] = isset( $cols[ $idx ] ) ? trim( (string) $cols[ $idx ] ) : '';
				}
			}
			$norm = self::normalize_structured_row( $assoc );
			if ( '' !== $norm['position_title'] || '' !== $norm['org_name'] ) {
				$rows[] = $norm;
			}
		}
		fclose( $fp );
		return $rows;
	}

	/**
	 * Parse a JSON string (array of objects or { "jobs": [...] }) into normalized batch rows.
	 *
	 * @param string $raw JSON content.
	 * @return array<int, array<string, string>>
	 */
	public static function parse_json_rows( $raw ) {
		$decoded = json_decode( ltrim( (string) $raw, "\xEF\xBB\xBF" ), true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$list = isset( $decoded['jobs'] ) && is_array( $decoded['jobs'] ) ? $decoded['jobs'] : $decoded;
		$rows = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$assoc = array();
			foreach ( $item as $k => $v ) {
				$key           = strtolower( trim( preg_replace( '/[^a-z0-9_]+/i', '_', (string) $k ), '_' ) );
				$assoc[ $key ] = is_array( $v ) ? implode( ', ', array_map( 'strval', $v ) ) : trim( (string) $v );
			}
			$norm = self::normalize_structured_row( $assoc );
			if ( '' !== $norm['position_title'] || '' !== $norm['org_name'] ) {
				$rows[] = $norm;
			}
		}
		return $rows;
	}

	/**
	 * Normalize flexible CSV/JSON keys into the batch preview structure.
	 *
	 * @param array<string, string> $row Associative row.
	 * @return array<string, string>
	 */
	private static function normalize_structured_row( $row ) {
		$pick = static function ( $keys ) use ( $row ) {
			foreach ( $keys as $k ) {
				if ( isset( $row[ $k ] ) && '' !== trim( $row[ $k ] ) ) {
					return trim( $row[ $k ] );
				}
			}
			return '';
		};
		$dl_raw = $pick( array( 'deadline', 'closing_date', 'valid_through', 'due_date' ) );
		$dl_iso = '';
		if ( '' !== $dl_raw ) {
			$ts     = strtotime( $dl_raw );
			$dl_iso = $ts ? gmdate( 'Y-m-d', $ts ) : $dl_raw;
		}
		return array(
			'org_name'       => $pick( array( 'org_name', 'organization', 'org', 'company', 'church' ) ),
			'position_title' => $pick( array( 'position_title', 'title', 'position', 'role', 'job_title' ) ),
			'location'       => $pick( array( 'location', 'city', 'address' ) ),
			'contact_email'  => $pick( array( 'contact_email', 'email' ) ),
			'contact_phone'  => $pick( array( 'contact_phone', 'phone', 'telephone' ) ),
			'apply_url'      => $pick( array( 'apply_url', 'url', 'link', 'website' ) ),
			'attachment_url' => $pick( array( 'attachment_url', 'attachment', 'pdf_url', 'pdf' ) ),
			'deadline'       => $dl_iso,
			'category_hint'  => $pick( array( 'category_hint', 'category', 'cat' ) ),
			'tags'           => $pick( array( 'tags', 'tag' ) ),
			'description'    => $pick( array( 'description', 'details', 'body', 'content' ) ),
		);
	}

	/**
	 * Register REST route for Email-to-Job webhook intake.
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'starlight-jobs/v1',
			'/email-intake',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_email_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle incoming email webhook POST (JSON or form fields).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_email_webhook( $request ) {
		$token = (string) ( $request->get_param( 'token' ) ?: $request->get_header( 'x-starlight-token' ) );
		$saved = JB_Settings::get_email_intake_token();
		if ( '' === $token || ! hash_equals( $saved, $token ) ) {
			return new WP_Error( 'jb_forbidden', __( 'Invalid intake token.', 'starlight-jobs' ), array( 'status' => 403 ) );
		}

		$json = $request->get_json_params();
		$raw  = is_array( $json ) && ! empty( $json ) ? $json : $request->get_body_params();
		$data = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $k => $v ) {
				$data[ strtolower( str_replace( '-', '_', (string) $k ) ) ] = $v;
			}
		}
		$from = '';
		if ( isset( $data['fromfull']['Email'] ) ) {
			$from = (string) $data['fromfull']['Email'];
		} else {
			$from = (string) ( $data['from'] ?? $data['sender'] ?? '' );
		}
		$subj = (string) ( $data['subject'] ?? '' );
		$body = (string) ( $data['html'] ?? $data['htmlbody'] ?? $data['body_html'] ?? $data['body'] ?? $data['text'] ?? $data['textbody'] ?? $data['body_plain'] ?? $data['stripped_text'] ?? '' );

		$res = self::ingest_raw_email( $subj, $body, $from );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response(
			array(
				'created' => $res,
				'count'   => count( $res ),
			)
		);
	}

	/**
	 * Check whether an incoming sender matches the Allowed Senders setting.
	 *
	 * @param string $from        Sender email/header.
	 * @param string $allowed_raw Comma-separated allowed rules.
	 * @return bool
	 */
	public static function is_sender_allowed( $from, $allowed_raw ) {
		$allowed_raw = trim( (string) $allowed_raw );
		if ( '' === $allowed_raw ) {
			return true;
		}
		if ( preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string) $from, $m ) ) {
			$addr = strtolower( $m[0] );
		} else {
			$addr = strtolower( trim( (string) $from ) );
		}
		if ( '' === $addr ) {
			return false;
		}
		foreach ( explode( ',', $allowed_raw ) as $rule ) {
			$rule = strtolower( trim( $rule ) );
			if ( '' === $rule ) {
				continue;
			}
			if ( 0 === strpos( $rule, '*@' ) ) {
				$dom = substr( $rule, 1 ); // includes @
				if ( strlen( $addr ) > strlen( $dom ) && substr( $addr, -strlen( $dom ) ) === $dom ) {
					return true;
				}
			} elseif ( $addr === $rule ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse an incoming email and save Pending job listing(s).
	 *
	 * @param string $subject Email subject.
	 * @param string $body    Email body (plain or HTML).
	 * @param string $from    Sender address.
	 * @return array<int, int>|WP_Error
	 */
	public static function ingest_raw_email( $subject, $body, $from = '' ) {
		if ( empty( JB_Settings::get( 'email_intake_enabled' ) ) ) {
			return new WP_Error( 'jb_intake_disabled', __( 'Email Intake is disabled.', 'starlight-jobs' ), array( 'status' => 403 ) );
		}
		if ( ! self::is_sender_allowed( $from, (string) JB_Settings::get( 'email_intake_allowed_senders' ) ) ) {
			return new WP_Error( 'jb_sender_denied', __( 'Sender is not on the Allowed Senders list.', 'starlight-jobs' ), array( 'status' => 403 ) );
		}

		$clean_subj = trim( (string) preg_replace( '/^(?:\s*(?:re|fwd|fw)\s*:\s*)+/i', '', (string) $subject ) );
		$batch      = self::parse_batch_text( $body );
		if ( count( $batch ) <= 1 ) {
			$single = ! empty( $batch ) ? $batch[0] : self::parse_email_text( $body );
			if ( '' !== $clean_subj ) {
				if ( '' === trim( (string) $single['position_title'] ) ) {
					$single['position_title'] = $clean_subj;
				} elseif ( '' === trim( (string) $single['org_name'] ) && 0 !== strcasecmp( $single['position_title'], $clean_subj ) ) {
					$from_subj = self::parse_email_text( $clean_subj . "\n" . $body );
					if ( '' !== trim( (string) $from_subj['org_name'] ) && '' !== trim( (string) $from_subj['position_title'] ) ) {
						$single = $from_subj;
					}
				}
			}
			$batch = array( $single );
		}

		$fallback_org = trim( (string) JB_Settings::get( 'board_title' ) );
		if ( '' === $fallback_org && function_exists( 'get_bloginfo' ) ) {
			$fallback_org = (string) get_bloginfo( 'name' );
		}
		if ( '' === $fallback_org ) {
			$fallback_org = __( 'Job Board', 'starlight-jobs' );
		}

		$created = array();
		foreach ( $batch as $item ) {
			if ( '' === trim( (string) ( $item['position_title'] ?? '' ) ) && '' !== $clean_subj ) {
				$item['position_title'] = $clean_subj;
			}
			if ( '' === trim( (string) ( $item['position_title'] ?? '' ) ) ) {
				continue;
			}
			if ( '' === trim( (string) ( $item['org_name'] ?? '' ) ) ) {
				$item['org_name'] = $fallback_org;
			}
			$item['post_status'] = 'pending';
			$pid                 = self::create_listing_from_array( $item, false );
			if ( ! is_wp_error( $pid ) ) {
				$created[] = (int) $pid;
			}
		}

		return $created;
	}
}
