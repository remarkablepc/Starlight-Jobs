<?php
/**
 * Custom Post Type, Taxonomies (Categories & Tags), Meta Boxes, and Admin Columns.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JB_Post_Type {

	const POST_TYPE = 'jb_listing';
	const TAX_CAT   = 'jb_category';
	const TAX_TAG   = 'jb_tag';
	const STATUS_ARCHIVED = 'jb_archived';

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_taxonomies' ) );
		add_action( 'init', array( __CLASS__, 'register_post_status' ) );

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );

		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'render_admin_column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_pending_badge' ), 99 );
		add_action( 'admin_footer-edit.php', array( __CLASS__, 'render_quick_edit_modal' ) );
		add_action( 'wp_ajax_jb_toggle_filled', array( __CLASS__, 'ajax_toggle_filled' ) );
		add_action( 'wp_ajax_jb_cycle_status', array( __CLASS__, 'ajax_cycle_status' ) );
		add_action( 'wp_ajax_jb_set_status', array( __CLASS__, 'ajax_set_status' ) );
		add_action( 'wp_ajax_jb_quick_save', array( __CLASS__, 'ajax_quick_save' ) );
		add_action( 'wp_ajax_jb_toggle_featured', array( __CLASS__, 'ajax_toggle_featured' ) );
		add_filter( 'views_edit-' . self::POST_TYPE, array( __CLASS__, 'render_status_tabs' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_admin_list_query' ) );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'disable_gutenberg' ), 10, 2 );
		add_filter( 'post_date_column_time', array( __CLASS__, 'append_deadline_to_date' ), 10, 4 );
		add_filter( 'post_row_actions', array( __CLASS__, 'archived_row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . self::POST_TYPE, array( __CLASS__, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . self::POST_TYPE, array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_action_notice' ) );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'render_inline_status_toolbar' ) );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'archived_purge_button' ) );
		add_action( 'admin_post_jb_restore_job', array( __CLASS__, 'handle_restore_job' ) );
		add_action( 'admin_post_jb_purge_archives', array( __CLASS__, 'handle_purge_archives' ) );
		add_action( 'admin_footer-post.php', array( __CLASS__, 'append_archived_status_js' ) );
		add_action( 'admin_footer-post-new.php', array( __CLASS__, 'append_archived_status_js' ) );
		add_action( 'load-post-new.php', array( __CLASS__, 'redirect_post_new_to_drawer' ) );
		add_action( 'load-post.php', array( __CLASS__, 'redirect_post_edit_to_drawer' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'display_post_states' ), 10, 2 );
	}

	/**
	 * Register Job Listing CPT.
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Starlight Jobs', 'starlight-jobs' ),
			'singular_name'      => __( 'Job Listing', 'starlight-jobs' ),
			'menu_name'          => __( 'Starlight Jobs', 'starlight-jobs' ),
			'add_new'            => __( 'Add New Job', 'starlight-jobs' ),
			'add_new_item'       => __( 'Add New Job Listing', 'starlight-jobs' ),
			'edit_item'          => __( 'Edit Job Listing', 'starlight-jobs' ),
			'new_item'           => __( 'New Job Listing', 'starlight-jobs' ),
			'view_item'          => __( 'View Job Listing', 'starlight-jobs' ),
			'search_items'       => __( 'Search Job Listings', 'starlight-jobs' ),
			'not_found'          => __( 'No job listings found.', 'starlight-jobs' ),
			'not_found_in_trash' => __( 'No job listings found in Trash.', 'starlight-jobs' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'has_archive'         => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'menu_icon'           => 'dashicons-star-filled',
				'supports'            => array( 'title', 'editor' ),
				'rewrite'             => false,
			)
		);
	}

	/**
	 * Register Job Categories & Tags taxonomies.
	 */
	public static function register_taxonomies() {
		register_taxonomy(
			self::TAX_CAT,
			self::POST_TYPE,
			array(
				'hierarchical'      => true,
				'labels'            => array(
					'name'          => __( 'Job Categories', 'starlight-jobs' ),
					'singular_name' => __( 'Job Category', 'starlight-jobs' ),
					'menu_name'     => __( 'Categories', 'starlight-jobs' ),
				),
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'job-category' ),
			)
		);

		register_taxonomy(
			self::TAX_TAG,
			self::POST_TYPE,
			array(
				'hierarchical'      => false,
				'labels'            => array(
					'name'          => __( 'Job Tags', 'starlight-jobs' ),
					'singular_name' => __( 'Job Tag', 'starlight-jobs' ),
					'menu_name'     => __( 'Tags', 'starlight-jobs' ),
				),
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'job-tag' ),
			)
		);
	}

	/**
	 * Register custom Archived post status.
	 */
	public static function register_post_status() {
		register_post_status(
			self::STATUS_ARCHIVED,
			array(
				'label'                     => _x( 'Archived', 'post status', 'starlight-jobs' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => true,
				/* translators: %s: count of archived job listings */
				'label_count'               => _n_noop( 'Archived <span class="count">(%s)</span>', 'Archived <span class="count">(%s)</span>', 'job-board' ),
			)
		);
	}

	/**
	 * Show Archived / Filled badges in admin list post states.
	 *
	 * @param array   $states Post states.
	 * @param WP_Post $post   Post object.
	 * @return array
	 */
	public static function display_post_states( $states, $post ) {
		if ( self::POST_TYPE !== $post->post_type ) {
			return $states;
		}
		if ( self::STATUS_ARCHIVED === $post->post_status ) {
			$states['jb_archived'] = __( 'Archived', 'starlight-jobs' );
		}
		if ( '1' === get_post_meta( $post->ID, '_jb_is_filled', true ) ) {
			$states['jb_filled'] = __( 'Filled', 'starlight-jobs' );
		}
		return $states;
	}

	/**
	 * Add Archived status option to Classic Editor status dropdown.
	 */
	public static function append_archived_status_js() {
		global $post;
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return;
		}
		$selected = ( self::STATUS_ARCHIVED === $post->post_status ) ? ' selected="selected"' : '';
		?>
		<script>
		jQuery(function($){
			var $select = $('#post_status');
			if ($select.length && !$select.find('option[value="jb_archived"]').length) {
				$select.append('<option value="jb_archived"<?php echo $selected; ?>><?php echo esc_js( __( 'Archived', 'starlight-jobs' ) ); ?></option>');
				<?php if ( self::STATUS_ARCHIVED === $post->post_status ) : ?>
				$('#post-status-display').text('<?php echo esc_js( __( 'Archived', 'starlight-jobs' ) ); ?>');
				<?php endif; ?>
			}
		});
		</script>
		<?php
	}

	/**
	 * Add structured details meta box.
	 */
	public static function add_meta_boxes() {
		add_meta_box(
			'jb_listing_details',
			__( 'Job Listing Details', 'starlight-jobs' ),
			array( __CLASS__, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render meta box fields.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'jb_save_meta', 'jb_meta_nonce' );

		$org_label      = JB_Settings::get( 'org_label' );
		$org_name       = get_post_meta( $post->ID, '_jb_org_name', true );
		$location       = get_post_meta( $post->ID, '_jb_location', true );
		$contact_email  = get_post_meta( $post->ID, '_jb_contact_email', true );
		$contact_phone  = get_post_meta( $post->ID, '_jb_contact_phone', true );
		$apply_url      = get_post_meta( $post->ID, '_jb_apply_url', true );
		$deadline       = get_post_meta( $post->ID, '_jb_deadline', true );
		$attachment_id  = (int) get_post_meta( $post->ID, '_jb_attachment_id', true );
		$attachment_url = get_post_meta( $post->ID, '_jb_attachment_url', true );
		if ( $attachment_id && ! $attachment_url ) {
			$attachment_url = wp_get_attachment_url( $attachment_id );
		}
		$is_filled   = get_post_meta( $post->ID, '_jb_is_filled', true );
		$is_featured = get_post_meta( $post->ID, '_jb_is_featured', true );
		$posted_date = get_post_meta( $post->ID, '_jb_posted_date', true );
		if ( '' === $posted_date && $post->ID ) {
			$posted_date = get_the_date( 'Y-m-d', $post );
		}
		?>
		<table class="form-table jb-meta-table">
			<tr>
				<th><label for="jb_org_name"><?php echo esc_html( $org_label ); ?> <span class="description">(<?php esc_html_e( 'Header', 'starlight-jobs' ); ?>)</span></label></th>
				<td><input type="text" id="jb_org_name" name="jb_org_name" value="<?php echo esc_attr( $org_name ); ?>" class="regular-text" placeholder="e.g., First Baptist Church" /></td>
			</tr>
			<tr>
				<th><label for="jb_location"><?php esc_html_e( 'Location (City, State)', 'starlight-jobs' ); ?></label></th>
				<td><input type="text" id="jb_location" name="jb_location" value="<?php echo esc_attr( $location ); ?>" class="regular-text" placeholder="e.g., Cleveland, TN" /></td>
			</tr>
			<tr>
				<th><label for="jb_contact_email"><?php esc_html_e( 'Contact / Apply Email', 'starlight-jobs' ); ?></label></th>
				<td><input type="email" id="jb_contact_email" name="jb_contact_email" value="<?php echo esc_attr( $contact_email ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="jb_contact_phone"><?php esc_html_e( 'Contact Phone', 'starlight-jobs' ); ?></label></th>
				<td><input type="text" id="jb_contact_phone" name="jb_contact_phone" value="<?php echo esc_attr( $contact_phone ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="jb_apply_url"><?php esc_html_e( 'External More Info / Apply URL', 'starlight-jobs' ); ?></label></th>
				<td><input type="url" id="jb_apply_url" name="jb_apply_url" value="<?php echo esc_attr( $apply_url ); ?>" class="large-text" placeholder="https://..." /></td>
			</tr>
			<tr>
				<th><label for="jb_deadline"><?php esc_html_e( 'Application Deadline', 'starlight-jobs' ); ?></label></th>
				<td>
					<input type="date" id="jb_deadline" name="jb_deadline" value="<?php echo esc_attr( $deadline ); ?>" />
					<p class="description"><?php esc_html_e( 'Optional. If enabled in Settings, listing auto-archives after this date.', 'starlight-jobs' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="jb_attachment_url"><?php esc_html_e( 'Downloadable Job File (PDF / DOCX)', 'starlight-jobs' ); ?></label></th>
				<td>
					<input type="hidden" id="jb_attachment_id" name="jb_attachment_id" value="<?php echo esc_attr( $attachment_id ); ?>" />
					<input type="url" id="jb_attachment_url" name="jb_attachment_url" value="<?php echo esc_attr( $attachment_url ); ?>" class="regular-text" />
					<button type="button" class="button jb-upload-file-btn"><?php esc_html_e( 'Select / Upload File', 'starlight-jobs' ); ?></button>
					<button type="button" class="button jb-clear-file-btn"><?php esc_html_e( 'Clear', 'starlight-jobs' ); ?></button>
				</td>
			</tr>
			<tr>
				<th><label for="jb_posted_date"><?php esc_html_e( 'Posted Date', 'starlight-jobs' ); ?></label></th>
				<td>
					<input type="date" id="jb_posted_date" name="jb_posted_date" value="<?php echo esc_attr( $posted_date ); ?>" />
					<p class="description"><?php esc_html_e( 'Editable date for when this job was first posted or emailed. Defaults to publish date.', 'starlight-jobs' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Featured (★)', 'starlight-jobs' ); ?></th>
				<td>
					<label>
						<input type="checkbox" id="jb_is_featured" name="jb_is_featured" value="1" <?php checked( $is_featured, '1' ); ?> />
						<strong><?php esc_html_e( 'Star / Pin to top of category', 'starlight-jobs' ); ?></strong>
					</label>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Position Status', 'starlight-jobs' ); ?></th>
				<td>
					<label>
						<input type="checkbox" id="jb_is_filled" name="jb_is_filled" value="1" <?php checked( $is_filled, '1' ); ?> />
						<strong><?php esc_html_e( 'Position Filled', 'starlight-jobs' ); ?></strong>
					</label>
					<p class="description"><?php esc_html_e( 'Check this when you know the position has been filled.', 'starlight-jobs' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save meta box fields.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['jb_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jb_meta_nonce'] ) ), 'jb_save_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$posted_date = isset( $_POST['jb_posted_date'] ) ? sanitize_text_field( wp_unslash( $_POST['jb_posted_date'] ) ) : '';
		if ( '' === $posted_date ) {
			$posted_date = get_the_date( 'Y-m-d', $post_id ) ?: current_time( 'Y-m-d' );
		}

		$fields = array(
			'_jb_org_name'       => isset( $_POST['jb_org_name'] ) ? sanitize_text_field( wp_unslash( $_POST['jb_org_name'] ) ) : '',
			'_jb_location'       => isset( $_POST['jb_location'] ) ? sanitize_text_field( wp_unslash( $_POST['jb_location'] ) ) : '',
			'_jb_contact_email'  => isset( $_POST['jb_contact_email'] ) ? sanitize_email( wp_unslash( $_POST['jb_contact_email'] ) ) : '',
			'_jb_contact_phone'  => isset( $_POST['jb_contact_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['jb_contact_phone'] ) ) : '',
			'_jb_apply_url'      => isset( $_POST['jb_apply_url'] ) ? esc_url_raw( wp_unslash( $_POST['jb_apply_url'] ) ) : '',
			'_jb_deadline'       => isset( $_POST['jb_deadline'] ) ? sanitize_text_field( wp_unslash( $_POST['jb_deadline'] ) ) : '',
			'_jb_posted_date'    => $posted_date,
			'_jb_is_featured'    => ! empty( $_POST['jb_is_featured'] ) ? '1' : '0',
			'_jb_attachment_id'  => isset( $_POST['jb_attachment_id'] ) ? absint( $_POST['jb_attachment_id'] ) : 0,
			'_jb_attachment_url' => isset( $_POST['jb_attachment_url'] ) ? esc_url_raw( wp_unslash( $_POST['jb_attachment_url'] ) ) : '',
		);

		foreach ( $fields as $key => $val ) {
			update_post_meta( $post_id, $key, $val );
		}

		$was_filled = get_post_meta( $post_id, '_jb_is_filled', true );
		$is_filled  = ! empty( $_POST['jb_is_filled'] ) ? '1' : '0';
		update_post_meta( $post_id, '_jb_is_filled', $is_filled );

		if ( '1' === $is_filled && '1' !== $was_filled ) {
			update_post_meta( $post_id, '_jb_filled_at', current_time( 'timestamp' ) );
		} elseif ( '0' === $is_filled ) {
			delete_post_meta( $post_id, '_jb_filled_at' );
		}
	}

	/**
	 * Customize admin list table columns.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function admin_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'taxonomy-' . self::TAX_CAT === $key || 'taxonomy-' . self::TAX_TAG === $key ) {
				continue;
			}
			if ( 'title' === $key ) {
				$new['jb_featured'] = '&#9733;';
				$new['title']       = __( 'Job Title', 'starlight-jobs' );
				$new['jb_org']      = esc_html( JB_Settings::get( 'org_label' ) );
				$new['jb_tax']      = __( 'Categories / Tags', 'starlight-jobs' );
				continue;
			}
			if ( 'date' === $key ) {
				$new['jb_filled'] = __( 'Status', 'starlight-jobs' );
			}
			$new[ $key ] = $label;
		}
		return $new;
	}

	/**
	 * Render custom admin columns.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_admin_column( $column, $post_id ) {
		if ( 'jb_featured' === $column ) {
			$featured = ( '1' === get_post_meta( $post_id, '_jb_is_featured', true ) );
			$nonce    = wp_create_nonce( 'jb_toggle_featured_' . $post_id );
			printf(
				'<button type="button" class="jb-toggle-featured-btn" data-post-id="%d" data-nonce="%s" style="background:none;border:none;cursor:pointer;font-size:18px;line-height:1;color:%s;" title="%s">%s</button>',
				absint( $post_id ),
				esc_attr( $nonce ),
				$featured ? '#f59e0b' : '#cbd5e1',
				$featured ? esc_attr__( 'Unstar Featured Job', 'starlight-jobs' ) : esc_attr__( 'Star / Pin Job', 'starlight-jobs' ),
				$featured ? '&#9733;' : '&#9734;'
			);
		} elseif ( 'jb_org' === $column ) {
			$org = get_post_meta( $post_id, '_jb_org_name', true );
			echo $org ? '<strong>' . esc_html( $org ) . '</strong>' : '—';
		} elseif ( 'jb_tax' === $column ) {
			$cats = wp_get_post_terms( $post_id, self::TAX_CAT, array( 'fields' => 'names' ) );
			$tags = wp_get_post_terms( $post_id, self::TAX_TAG, array( 'fields' => 'names' ) );
			$cats = is_array( $cats ) ? $cats : array();
			$tags = is_array( $tags ) ? $tags : array();
			if ( empty( $cats ) && empty( $tags ) ) {
				echo '—';
			} else {
				if ( ! empty( $cats ) ) {
					echo '<div class="jb-tax-row">';
					foreach ( $cats as $c ) {
						echo '<button type="button" class="jb-tax-cat-pill">' . esc_html( $c ) . '</button>';
					}
					echo '</div>';
				}
				if ( ! empty( $tags ) ) {
					echo '<div class="jb-tax-row" style="margin-top:3px;">';
					foreach ( $tags as $t ) {
						echo '<button type="button" class="jb-tax-tag-pill">#' . esc_html( $t ) . '</button>';
					}
					echo '</div>';
				}
			}
		} elseif ( 'jb_filled' === $column ) {
			$post_obj   = get_post( $post_id );
			$is_filled  = ( '1' === get_post_meta( $post_id, '_jb_is_filled', true ) );
			$p_status   = $post_obj ? $post_obj->post_status : 'publish';
			$state      = ( self::STATUS_ARCHIVED === $p_status ) ? 'archived' : ( ( 'pending' === $p_status ) ? 'pending' : ( $is_filled ? 'filled' : 'open' ) );
			$state_lbls = array(
				'open'     => __( 'Open', 'starlight-jobs' ),
				'filled'   => __( 'Filled', 'starlight-jobs' ),
				'pending'  => __( 'Pending', 'starlight-jobs' ),
				'archived' => __( 'Archived', 'starlight-jobs' ),
			);
			$state_css = array(
				'open'     => 'background:#dcfce7;color:#166534;border-color:#86efac;',
				'filled'   => 'background:#e2e8f0;color:#334155;border-color:#cbd5e1;',
				'pending'  => 'background:#fef3c7;color:#92400e;border-color:#fcd34d;',
				'archived' => 'background:#f1f5f9;color:#64748b;border-color:#cbd5e1;',
			);
			$nonce    = wp_create_nonce( 'jb_cycle_status_' . $post_id );
			$qe_nonce = wp_create_nonce( 'jb_quick_save_' . $post_id );
			$cat_terms = wp_get_post_terms( $post_id, self::TAX_CAT, array( 'fields' => 'names' ) );
			$tag_terms = wp_get_post_terms( $post_id, self::TAX_TAG, array( 'fields' => 'names' ) );
			$qe_data   = array(
				'id'          => $post_id,
				'title'       => $post_obj ? $post_obj->post_title : '',
				'description' => $post_obj ? $post_obj->post_content : '',
				'org_name'    => (string) get_post_meta( $post_id, '_jb_org_name', true ),
				'location'    => (string) get_post_meta( $post_id, '_jb_location', true ),
				'email'       => (string) get_post_meta( $post_id, '_jb_contact_email', true ),
				'phone'       => (string) get_post_meta( $post_id, '_jb_contact_phone', true ),
				'apply_url'   => (string) get_post_meta( $post_id, '_jb_apply_url', true ),
				'posted_date' => (string) ( get_post_meta( $post_id, '_jb_posted_date', true ) ?: get_the_date( 'Y-m-d', $post_id ) ),
				'deadline'    => (string) get_post_meta( $post_id, '_jb_deadline', true ),
				'state'       => $state,
				'featured'    => ( '1' === get_post_meta( $post_id, '_jb_is_featured', true ) ) ? '1' : '0',
				'categories'  => is_array( $cat_terms ) ? array_values( $cat_terms ) : array(),
				'tags'        => is_array( $tag_terms ) ? array_values( $tag_terms ) : array(),
			);
			$set_nonce  = wp_create_nonce( 'jb_set_status_' . $post_id );
			$star_nonce = wp_create_nonce( 'jb_toggle_featured_' . $post_id );
			$is_star    = ( '1' === get_post_meta( $post_id, '_jb_is_featured', true ) ) ? '1' : '0';
			printf(
				'<button type="button" class="button button-small jb-status-pill" data-post-id="%d" data-nonce="%s" data-set-nonce="%s" data-star-nonce="%s" data-featured="%s" data-state="%s" data-qe-nonce="%s" data-job="%s" style="border-radius:999px;font-weight:600;padding:0 10px;%s" title="%s">%s <span class="jb-pill-caret">&#9662;</span></button>',
				absint( $post_id ),
				esc_attr( $nonce ),
				esc_attr( $set_nonce ),
				esc_attr( $star_nonce ),
				esc_attr( $is_star ),
				esc_attr( $state ),
				esc_attr( $qe_nonce ),
				esc_attr( wp_json_encode( $qe_data ) ),
				esc_attr( $state_css[ $state ] ),
				esc_attr__( 'Click or right-click row to change status or move', 'starlight-jobs' ),
				esc_html( $state_lbls[ $state ] )
			);
		}
	}

	/**
	 * Enqueue admin scripts on Job Board screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_admin_assets( $hook ) {
		$screen = get_current_screen();
		$is_importer = false !== strpos( (string) $hook, 'jb-import-text' );
		if ( ! $is_importer && ( ! $screen || self::POST_TYPE !== $screen->post_type ) ) {
			return;
		}
		wp_enqueue_media();
		$js_path = JB_PLUGIN_DIR . 'assets/js/job-board-admin.js';
		wp_enqueue_script(
			'jb-admin',
			JB_PLUGIN_URL . 'assets/js/job-board-admin.js',
			array( 'jquery' ),
			file_exists( $js_path ) ? filemtime( $js_path ) : JB_VERSION,
			true
		);
		wp_add_inline_style(
			'wp-admin',
			'.post-type-jb_listing .wp-list-table .column-jb_featured{width:38px;text-align:center;}'
			. '.post-type-jb_listing .wp-list-table .column-title{width:20%;}'
			. '.post-type-jb_listing .wp-list-table .column-jb_org{width:26%;}'
			. '.post-type-jb_listing .wp-list-table .column-jb_tax{width:24%;}'
			. '.post-type-jb_listing .wp-list-table .column-jb_filled{width:118px;}'
			. '.jb-pill-caret{font-size:10px;opacity:.75;margin-left:2px;}'
			. '.post-type-jb_listing .subsubsub{display:none;}'
			. '.post-type-jb_listing #posts-filter>.search-box{float:none;margin:0 0 8px;display:flex;justify-content:flex-end;gap:4px;}'
			. '.post-type-jb_listing .tablenav.top{display:flex;align-items:center;flex-wrap:wrap;gap:8px;height:auto;margin:12px 0 10px;padding:8px 10px;background:#fff;border:1px solid #dcdcde;border-radius:6px;box-shadow:0 1px 2px rgba(15,23,42,.04);}'
			. '.post-type-jb_listing .tablenav.top br.clear{display:none;}'
			. '.post-type-jb_listing .tablenav.top .alignleft.actions{float:none;display:inline-flex;align-items:center;flex-wrap:wrap;gap:6px;padding:0;margin:0;}'
			. '.post-type-jb_listing .tablenav.top select,.post-type-jb_listing .tablenav.top .button{margin:0;}'
			. '.post-type-jb_listing .tablenav.top .jb-toolbar-filters{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;}'
			. '.jb-seg-group{display:inline-flex;align-items:center;gap:2px;padding:2px;background:#f1f5f9;border:1px solid #cbd5e1;border-radius:6px;}'
			. '.jb-seg-item{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:4px;font-size:12.5px;font-weight:500;color:#475569;text-decoration:none;line-height:1.35;transition:background .15s,color .15s,box-shadow .15s;}'
			. '.jb-seg-item:hover{color:#0f172a;background:rgba(255,255,255,.7);}'
			. '.jb-seg-item.is-active{background:#fff;color:#0f172a;font-weight:600;box-shadow:0 1px 2px rgba(15,23,42,.12);}'
			. '.jb-starred-toggle{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:6px;border:1px solid #cbd5e1;background:#fff;color:#475569;text-decoration:none;font-size:12.5px;font-weight:500;line-height:1.35;transition:all .15s;}'
			. '.jb-starred-toggle:hover{border-color:#94a3b8;color:#0f172a;background:#f8fafc;}'
			. '.jb-starred-toggle.is-active{background:#fef3c7;border-color:#f59e0b;color:#92400e;font-weight:600;}'
			. '.jb-tab-count{display:inline-block;padding:0 6px;min-width:16px;text-align:center;border-radius:999px;font-size:11px;font-weight:600;line-height:17px;background:rgba(15,23,42,.07);color:#475569;}'
			. '.jb-seg-item.is-active .jb-tab-count{background:#dbeafe;color:#1d4ed8;}'
			. '.jb-tab-count.has-pending{background:#fef3c7;color:#92400e;}'
			. '.jb-seg-item.is-active .jb-tab-count.has-pending{background:#fde68a;color:#78350f;}'
			. '.post-type-jb_listing .tablenav.top .search-box{float:none;margin:0 0 0 auto;display:inline-flex;align-items:center;gap:4px;height:auto;}'
			. '.post-type-jb_listing .tablenav.top .search-box input[type="search"]{margin:0;width:185px;min-height:30px;height:30px;font-size:13px;}'
			. '.post-type-jb_listing .tablenav.top .search-box .button{margin:0;min-height:30px;height:30px;line-height:28px;padding:0 10px;}'
			. '.post-type-jb_listing .tablenav.top .tablenav-pages{float:none;margin:0 0 0 4px;display:inline-flex;align-items:center;height:auto;}'
			. '.post-type-jb_listing .tablenav.top .tablenav-pages .displaying-num{margin:0;font-size:12px;color:#64748b;}'
			. '#jb-row-context-menu{position:fixed;z-index:100100;min-width:190px;background:#fff;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 10px 25px rgba(15,23,42,.18);padding:5px 0;display:none;font-size:13px;}'
			. '.jb-ctx-item{display:flex;align-items:center;gap:8px;width:100%;background:none;border:none;padding:7px 14px;text-align:left;cursor:pointer;color:#1e293b;font-size:13px;line-height:1.3;}'
			. '.jb-ctx-item:hover{background:#f1f5f9;color:#0f172a;}'
			. '.jb-ctx-item.is-current{font-weight:700;color:#2563eb;background:#eff6ff;}'
			. '.jb-ctx-sep{height:1px;background:#e2e8f0;margin:4px 0;}'
			. '.jb-tax-cat-pill,.jb-tax-tag-pill{display:inline-block;border:none;cursor:pointer;padding:2px 8px;margin:1px 4px 1px 0;border-radius:999px;font-size:11px;font-weight:600;}'
			. '.jb-tax-cat-pill{background:#e0f2fe;color:#0369a1;}'
			. '.jb-tax-tag-pill{background:#f1f5f9;color:#475569;font-weight:500;}'
			. '.jb-date-deadline{margin-top:3px;font-size:11px;color:#64748b;}'
			. '.jb-date-deadline.is-expired{color:#b91c1c;font-weight:600;}'
		);
	}

	/**
	 * AJAX handler for one-click Filled toggle in WP Admin list table.
	 */
	public static function ajax_toggle_filled() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! $post_id || ! wp_verify_nonce( $nonce, 'jb_toggle_filled_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
		}

		$current = get_post_meta( $post_id, '_jb_is_filled', true );
		$next    = ( '1' === $current ) ? '0' : '1';
		update_post_meta( $post_id, '_jb_is_filled', $next );

		if ( '1' === $next ) {
			update_post_meta( $post_id, '_jb_filled_at', current_time( 'timestamp' ) );
		} else {
			delete_post_meta( $post_id, '_jb_filled_at' );
		}

		wp_send_json_success( array( 'filled' => ( '1' === $next ) ) );
	}

	/**
	 * AJAX handler for one-click Star/Featured toggle in WP Admin list table.
	 */
	public static function ajax_toggle_featured() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! $post_id || ! wp_verify_nonce( $nonce, 'jb_toggle_featured_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
		}

		$current = get_post_meta( $post_id, '_jb_is_featured', true );
		$next    = ( '1' === $current ) ? '0' : '1';
		update_post_meta( $post_id, '_jb_is_featured', $next );

		wp_send_json_success( array( 'featured' => ( '1' === $next ) ) );
	}

	/**
	 * Redirect direct post-new.php?post_type=jb_listing visits into the Slide-Out Drawer.
	 */
	public static function redirect_post_new_to_drawer() {
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::POST_TYPE === $pt ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&jb_new=1' ) );
			exit;
		}
	}

	/**
	 * Redirect direct post.php?post=ID&action=edit visits for jb_listing into the Slide-Out Drawer.
	 */
	public static function redirect_post_edit_to_drawer() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id && self::POST_TYPE === get_post_type( $post_id ) ) {
			$args = array(
				'post_type' => self::POST_TYPE,
				'jb_edit'   => $post_id,
			);
			$st = get_post_status( $post_id );
			if ( in_array( $st, array( 'pending', self::STATUS_ARCHIVED ), true ) ) {
				$args['post_status'] = $st;
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php' ) ) );
			exit;
		}
	}

	/**
	 * Disable Gutenberg block editor on lightweight job listings.
	 */
	public static function disable_gutenberg( $use_block_editor, $post_type ) {
		return ( self::POST_TYPE === $post_type ) ? false : $use_block_editor;
	}

	/**
	 * Append succinct Deadline under the Date column on job listings.
	 */
	public static function append_deadline_to_date( $t_time, $post, $column_name, $mode ) {
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return $t_time;
		}
		$dl = (string) get_post_meta( $post->ID, '_jb_deadline', true );
		if ( '' === $dl ) {
			return $t_time;
		}
		$expired = ( $dl < current_time( 'Y-m-d' ) );
		$cls     = $expired ? 'jb-date-deadline is-expired' : 'jb-date-deadline';
		$lbl     = $expired ? __( 'Expired:', 'starlight-jobs' ) : __( 'Deadline:', 'starlight-jobs' );
		return $t_time . '<div class="' . esc_attr( $cls ) . '">' . esc_html( $lbl . ' ' . $dl ) . '</div>';
	}

	/**
	 * Replace native Quick Edit with Slide-Out Drawer trigger and add Restore action on Archived listings.
	 */
	public static function archived_row_actions( $actions, $post ) {
		if ( self::POST_TYPE !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			$actions['edit'] = '<a href="#" class="jb-row-edit-link">' . esc_html__( 'Edit', 'starlight-jobs' ) . '</a>';
		}
		if ( self::STATUS_ARCHIVED === $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=jb_restore_job&post_id=' . $post->ID ),
				'jb_restore_job_' . $post->ID
			);
			$actions['jb_restore'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Restore to Published', 'starlight-jobs' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Render "Purge All Archives" button on the Archived listings tab.
	 */
	public static function archived_purge_button( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$status = isset( $_GET['post_status'] ) ? sanitize_key( $_GET['post_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::STATUS_ARCHIVED !== $status || ! current_user_can( 'delete_others_posts' ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=jb_purge_archives' ), 'jb_purge_archives' );
		echo '<div class="alignleft actions"><a href="' . esc_url( $url ) . '" class="button button-secondary" style="color:#b91c1c;border-color:#fca5a5;" onclick="return confirm(\'' . esc_js( __( 'Permanently delete ALL archived job listings? This cannot be undone.', 'starlight-jobs' ) ) . '\');">' . esc_html__( 'Purge All Archives', 'starlight-jobs' ) . '</a></div>';
	}

	/**
	 * Restore an archived job listing back to Published.
	 */
	public static function handle_restore_job() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( ! $post_id || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'jb_restore_job_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'starlight-jobs' ) );
		}
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&post_status=' . self::STATUS_ARCHIVED ) );
		exit;
	}

	/**
	 * Permanently purge all archived job listings.
	 */
	public static function handle_purge_archives() {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'jb_purge_archives' ) || ! current_user_can( 'delete_others_posts' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'starlight-jobs' ) );
		}
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => self::STATUS_ARCHIVED,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&post_status=' . self::STATUS_ARCHIVED ) );
		exit;
	}

	/**
	 * Append native WP pending count badge to Starlight Jobs sidebar menu.
	 */
	public static function add_pending_badge() {
		global $menu;
		if ( ! is_array( $menu ) ) {
			return;
		}
		$counts  = wp_count_posts( self::POST_TYPE );
		$pending = isset( $counts->pending ) ? (int) $counts->pending : 0;
		if ( $pending <= 0 ) {
			return;
		}
		$slug = 'edit.php?post_type=' . self::POST_TYPE;
		foreach ( $menu as $idx => $item ) {
			if ( isset( $item[2] ) && $slug === $item[2] ) {
				$menu[ $idx ][0] .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>', $pending );
				break;
			}
		}
	}

	/**
	 * AJAX: Cycle job status pill (Open -> Filled -> Pending -> Open).
	 */
	public static function ajax_cycle_status() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$cur     = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : 'open';

		if ( ! $post_id || ! wp_verify_nonce( $nonce, 'jb_cycle_status_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
		}

		$next = ( 'open' === $cur ) ? 'filled' : ( ( 'filled' === $cur ) ? 'pending' : 'open' );
		if ( 'pending' === $next ) {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'pending' ) );
			update_post_meta( $post_id, '_jb_is_filled', '0' );
			delete_post_meta( $post_id, '_jb_filled_at' );
		} elseif ( 'filled' === $next ) {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
			update_post_meta( $post_id, '_jb_is_filled', '1' );
			update_post_meta( $post_id, '_jb_filled_at', current_time( 'timestamp' ) );
		} else {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
			update_post_meta( $post_id, '_jb_is_filled', '0' );
			delete_post_meta( $post_id, '_jb_filled_at' );
		}

		wp_send_json_success( array( 'state' => $next ) );
	}

	/**
	 * AJAX: Directly set a job listing's status (open, filled, pending, archived).
	 */
	public static function ajax_set_status() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$target  = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';

		if ( ! $post_id || ! wp_verify_nonce( $nonce, 'jb_set_status_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
		}

		if ( ! in_array( $target, array( 'open', 'filled', 'pending', 'archived' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid status.', 'starlight-jobs' ) ), 400 );
		}

		$post_status = ( 'archived' === $target ) ? self::STATUS_ARCHIVED : ( ( 'pending' === $target ) ? 'pending' : 'publish' );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $post_status,
			)
		);

		if ( 'filled' === $target ) {
			update_post_meta( $post_id, '_jb_is_filled', '1' );
			update_post_meta( $post_id, '_jb_filled_at', current_time( 'timestamp' ) );
		} else {
			update_post_meta( $post_id, '_jb_is_filled', '0' );
			delete_post_meta( $post_id, '_jb_filled_at' );
		}

		wp_send_json_success( array( 'state' => $target ) );
	}

	/**
	 * Default the admin list view to Active (publish) and support Starred-Only filtering.
	 *
	 * @param WP_Query $query Current query.
	 */
	public static function filter_admin_list_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		global $pagenow;
		if ( 'edit.php' !== $pagenow || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$has_status = isset( $_GET['post_status'] ) && '' !== $_GET['post_status'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$has_search = isset( $_GET['s'] ) && '' !== $_GET['s'];

		if ( ! $has_status && ! $has_search ) {
			$query->set( 'post_status', 'publish' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['jb_starred'] ) ) {
			$meta_query   = (array) $query->get( 'meta_query' );
			$meta_query[] = array(
				'key'   => '_jb_is_featured',
				'value' => '1',
			);
			$query->set( 'meta_query', $meta_query );
		}
	}

	/**
	 * Suppress the default disconnected .subsubsub row; status views live inline in .tablenav.top.
	 *
	 * @param array $views Default WP views.
	 * @return array
	 */
	public static function render_status_tabs( $views ) {
		return array();
	}

	/**
	 * Render inline segmented status filters (Active / Pending / Archive / Starred) inside .tablenav.top.
	 *
	 * @param string $which Top or bottom tablenav.
	 */
	public static function render_inline_status_toolbar( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$counts   = wp_count_posts( self::POST_TYPE );
		$active_n = isset( $counts->publish ) ? (int) $counts->publish : 0;
		$pend_n   = isset( $counts->pending ) ? (int) $counts->pending : 0;
		$arch_n   = isset( $counts->{self::STATUS_ARCHIVED} ) ? (int) $counts->{self::STATUS_ARCHIVED} : 0;
		$trash_n  = isset( $counts->trash ) ? (int) $counts->trash : 0;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cur_status = isset( $_GET['post_status'] ) ? sanitize_key( $_GET['post_status'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_starred = ! empty( $_GET['jb_starred'] );
		$base_url   = admin_url( 'edit.php?post_type=' . self::POST_TYPE );

		$is_active_tab = ( '' === $cur_status || 'publish' === $cur_status ) && ! $is_starred;
		$is_pend_tab   = ( 'pending' === $cur_status ) && ! $is_starred;
		$is_arch_tab   = ( self::STATUS_ARCHIVED === $cur_status ) && ! $is_starred;

		$starred_url = $is_starred
			? add_query_arg( 'post_status', 'publish', $base_url )
			: add_query_arg(
				array(
					'jb_starred'  => '1',
					'post_status' => 'publish',
				),
				$base_url
			);
		?>
		<div class="alignleft actions jb-toolbar-filters">
			<div class="jb-seg-group" role="tablist" aria-label="<?php esc_attr_e( 'Job Status Filter', 'starlight-jobs' ); ?>">
				<a href="<?php echo esc_url( add_query_arg( 'post_status', 'publish', $base_url ) ); ?>" class="jb-seg-item<?php echo $is_active_tab ? ' is-active' : ''; ?>" data-jb-bucket="jb_active">
					<?php esc_html_e( 'Active', 'starlight-jobs' ); ?>
					<span class="jb-tab-count"><?php echo (int) $active_n; ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'post_status', 'pending', $base_url ) ); ?>" class="jb-seg-item<?php echo $is_pend_tab ? ' is-active' : ''; ?>" data-jb-bucket="jb_pending">
					<?php esc_html_e( 'Pending', 'starlight-jobs' ); ?>
					<span class="jb-tab-count<?php echo $pend_n > 0 ? ' has-pending' : ''; ?>"><?php echo (int) $pend_n; ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'post_status', self::STATUS_ARCHIVED, $base_url ) ); ?>" class="jb-seg-item<?php echo $is_arch_tab ? ' is-active' : ''; ?>" data-jb-bucket="jb_archive">
					<?php esc_html_e( 'Archive', 'starlight-jobs' ); ?>
					<span class="jb-tab-count"><?php echo (int) $arch_n; ?></span>
				</a>
				<?php if ( $trash_n > 0 ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'post_status', 'trash', $base_url ) ); ?>" class="jb-seg-item<?php echo ( 'trash' === $cur_status ) ? ' is-active' : ''; ?>" data-jb-bucket="trash">
						<?php esc_html_e( 'Trash', 'starlight-jobs' ); ?>
						<span class="jb-tab-count"><?php echo (int) $trash_n; ?></span>
					</a>
				<?php endif; ?>
			</div>
			<a href="<?php echo esc_url( $starred_url ); ?>" class="jb-starred-toggle<?php echo $is_starred ? ' is-active' : ''; ?>" title="<?php esc_attr_e( 'Toggle Starred / Featured jobs only', 'starlight-jobs' ); ?>">
				&#9733; <?php esc_html_e( 'Starred', 'starlight-jobs' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * AJAX: Save Quick Edit modal fields.
	 */
	public static function ajax_quick_save() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( $post_id > 0 ) {
			if ( ! wp_verify_nonce( $nonce, 'jb_quick_save_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
			}
		} else {
			if ( ! wp_verify_nonce( $nonce, 'jb_quick_save_0' ) || ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied.', 'starlight-jobs' ) ), 403 );
			}
		}

		$title       = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$description = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
		$state       = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : 'open';

		$post_status = 'publish';
		$is_filled   = '0';
		if ( 'pending' === $state ) {
			$post_status = 'pending';
		} elseif ( 'archived' === $state ) {
			$post_status = self::STATUS_ARCHIVED;
		} elseif ( 'filled' === $state ) {
			$is_filled = '1';
		}

		if ( $post_id > 0 ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_title'   => $title,
					'post_content' => $description,
					'post_status'  => $post_status,
				)
			);
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'    => self::POST_TYPE,
					'post_title'   => '' !== $title ? $title : __( 'Untitled Job', 'starlight-jobs' ),
					'post_content' => $description,
					'post_status'  => $post_status,
				)
			);
			if ( ! $post_id || is_wp_error( $post_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Could not create job listing.', 'starlight-jobs' ) ), 500 );
			}
		}

		update_post_meta( $post_id, '_jb_org_name', isset( $_POST['org_name'] ) ? sanitize_text_field( wp_unslash( $_POST['org_name'] ) ) : '' );
		update_post_meta( $post_id, '_jb_location', isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '' );
		update_post_meta( $post_id, '_jb_contact_email', isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' );
		update_post_meta( $post_id, '_jb_contact_phone', isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '' );
		update_post_meta( $post_id, '_jb_apply_url', isset( $_POST['apply_url'] ) ? esc_url_raw( wp_unslash( $_POST['apply_url'] ) ) : '' );
		$posted_date = isset( $_POST['posted_date'] ) ? sanitize_text_field( wp_unslash( $_POST['posted_date'] ) ) : '';
		if ( '' === $posted_date ) {
			$posted_date = get_the_date( 'Y-m-d', $post_id ) ?: current_time( 'Y-m-d' );
		}
		update_post_meta( $post_id, '_jb_posted_date', $posted_date );
		update_post_meta( $post_id, '_jb_deadline', isset( $_POST['deadline'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline'] ) ) : '' );
		update_post_meta( $post_id, '_jb_is_featured', ! empty( $_POST['featured'] ) ? '1' : '0' );
		update_post_meta( $post_id, '_jb_is_filled', $is_filled );

		if ( '1' === $is_filled ) {
			update_post_meta( $post_id, '_jb_filled_at', current_time( 'timestamp' ) );
		} else {
			delete_post_meta( $post_id, '_jb_filled_at' );
		}

		$raw_cats = isset( $_POST['categories'] ) ? wp_unslash( $_POST['categories'] ) : '[]';
		$cats     = json_decode( is_string( $raw_cats ) ? $raw_cats : '[]', true );
		if ( is_array( $cats ) ) {
			$cats = array_values( array_filter( array_map( 'sanitize_text_field', $cats ) ) );
			wp_set_object_terms( $post_id, $cats, self::TAX_CAT );
		}

		$raw_tags = isset( $_POST['tags'] ) ? wp_unslash( $_POST['tags'] ) : '[]';
		$tags     = json_decode( is_string( $raw_tags ) ? $raw_tags : '[]', true );
		if ( is_array( $tags ) ) {
			$tags = array_values( array_filter( array_map( 'sanitize_text_field', $tags ) ) );
			wp_set_object_terms( $post_id, $tags, self::TAX_TAG );
		}

		wp_send_json_success( array( 'saved' => true ) );
	}

	/**
	 * Register Bulk Actions for job status and featured star.
	 */
	public static function register_bulk_actions( $actions ) {
		$actions['jb_mark_open']     = __( 'Mark Open', 'starlight-jobs' );
		$actions['jb_mark_filled']   = __( 'Mark Filled', 'starlight-jobs' );
		$actions['jb_mark_pending']  = __( 'Mark Pending', 'starlight-jobs' );
		$actions['jb_mark_archived'] = __( 'Archive', 'starlight-jobs' );
		$actions['jb_feature']       = __( '★ Feature / Pin', 'starlight-jobs' );
		$actions['jb_unfeature']     = __( '☆ Unfeature', 'starlight-jobs' );
		return $actions;
	}

	/**
	 * Handle Bulk Actions for job status and featured star.
	 */
	public static function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		$valid = array( 'jb_mark_open', 'jb_mark_filled', 'jb_mark_pending', 'jb_mark_archived', 'jb_feature', 'jb_unfeature' );
		if ( ! in_array( $doaction, $valid, true ) || empty( $post_ids ) ) {
			return $redirect_to;
		}
		$count = 0;
		foreach ( $post_ids as $pid ) {
			$pid = absint( $pid );
			if ( ! $pid || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}
			if ( 'jb_mark_open' === $doaction ) {
				wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish' ) );
				update_post_meta( $pid, '_jb_is_filled', '0' );
				delete_post_meta( $pid, '_jb_filled_at' );
			} elseif ( 'jb_mark_filled' === $doaction ) {
				wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish' ) );
				update_post_meta( $pid, '_jb_is_filled', '1' );
				update_post_meta( $pid, '_jb_filled_at', current_time( 'timestamp' ) );
			} elseif ( 'jb_mark_pending' === $doaction ) {
				wp_update_post( array( 'ID' => $pid, 'post_status' => 'pending' ) );
				update_post_meta( $pid, '_jb_is_filled', '0' );
				delete_post_meta( $pid, '_jb_filled_at' );
			} elseif ( 'jb_mark_archived' === $doaction ) {
				wp_update_post( array( 'ID' => $pid, 'post_status' => self::STATUS_ARCHIVED ) );
			} elseif ( 'jb_feature' === $doaction ) {
				update_post_meta( $pid, '_jb_is_featured', '1' );
			} elseif ( 'jb_unfeature' === $doaction ) {
				update_post_meta( $pid, '_jb_is_featured', '0' );
			}
			$count++;
		}
		return add_query_arg( 'jb_bulk_updated', $count, $redirect_to );
	}

	/**
	 * Show admin notice after bulk status/feature update.
	 */
	public static function bulk_action_notice() {
		if ( ! empty( $_GET['jb_bulk_updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$n = absint( $_GET['jb_bulk_updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . sprintf(
				/* translators: %d: number of updated jobs */
				esc_html( _n( 'Updated %d job listing.', 'Updated %d job listings.', $n, 'starlight-jobs' ) ),
				$n
			) . '</p></div>';
		}
	}

	/**
	 * Render right-side Slide-Out Quick Edit Drawer on the Job Listings screen.
	 */
	public static function render_quick_edit_modal() {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$all_cats = get_terms( array( 'taxonomy' => self::TAX_CAT, 'hide_empty' => false, 'fields' => 'names' ) );
		$all_tags = get_terms( array( 'taxonomy' => self::TAX_TAG, 'hide_empty' => false, 'fields' => 'names' ) );
		?>
		<div id="jb-qe-backdrop" style="display:none;position:fixed;inset:0;z-index:100055;background:rgba(15,23,42,0.35);"></div>
		<aside id="jb-quick-edit-drawer" aria-hidden="true" data-new-nonce="<?php echo esc_attr( wp_create_nonce( 'jb_quick_save_0' ) ); ?>" data-today="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" style="position:fixed;top:32px;right:0;bottom:0;width:500px;max-width:100vw;z-index:100060;background:#fff;box-shadow:-8px 0 30px rgba(15,23,42,0.2);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .22s ease;">
			<div style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
				<div style="display:flex;align-items:center;gap:10px;">
					<button type="button" id="jb-qe-star-btn" data-featured="0" title="<?php esc_attr_e( 'Toggle Featured / Pinned', 'starlight-jobs' ); ?>" style="background:none;border:none;cursor:pointer;font-size:22px;line-height:1;padding:0;color:#cbd5e1;">&#9734;</button>
					<h2 id="jb-qe-heading" style="margin:0;font-size:16px;"><?php esc_html_e( 'Edit Job Listing', 'starlight-jobs' ); ?></h2>
				</div>
				<button type="button" id="jb-qe-close-x" class="button-link" aria-label="<?php esc_attr_e( 'Close', 'starlight-jobs' ); ?>" style="font-size:20px;text-decoration:none;color:#64748b;">&times;</button>
			</div>

			<div style="flex:1;overflow-y:auto;padding:18px 20px;">
				<input type="hidden" id="jb-qe-id" value="" />
				<input type="hidden" id="jb-qe-nonce" value="" />

				<p style="margin-top:0;"><label><strong><?php esc_html_e( 'Job Title', 'starlight-jobs' ); ?></strong><br /><input type="text" id="jb-qe-title" class="large-text" /></label></p>

				<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:10px;margin-bottom:12px;">
					<p style="margin:0;"><label><strong><?php esc_html_e( 'Organization', 'starlight-jobs' ); ?></strong><br /><input type="text" id="jb-qe-org" style="width:100%;" /></label></p>
					<p style="margin:0;"><label><strong><?php esc_html_e( 'Location', 'starlight-jobs' ); ?></strong><br /><input type="text" id="jb-qe-loc" style="width:100%;" /></label></p>
					<p style="margin:0;"><label><strong><?php esc_html_e( 'Contact Email', 'starlight-jobs' ); ?></strong><br /><input type="email" id="jb-qe-email" style="width:100%;" /></label></p>
					<p style="margin:0;"><label><strong><?php esc_html_e( 'Contact Phone', 'starlight-jobs' ); ?></strong><br /><input type="text" id="jb-qe-phone" style="width:100%;" /></label></p>
					<p style="margin:0;"><label><strong><?php esc_html_e( 'Posted Date', 'starlight-jobs' ); ?></strong><br /><input type="date" id="jb-qe-posted" style="width:100%;" /></label></p>
					<p style="margin:0;"><label><strong><?php esc_html_e( 'Deadline', 'starlight-jobs' ); ?></strong><br /><input type="date" id="jb-qe-deadline" style="width:100%;" /></label></p>
				</div>

				<div style="margin-bottom:12px;">
					<strong style="display:block;margin-bottom:6px;"><?php esc_html_e( 'Status', 'starlight-jobs' ); ?></strong>
					<input type="hidden" id="jb-qe-state" value="open" />
					<div id="jb-qe-status-group" style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;">
						<button type="button" class="button jb-qe-state-btn" data-state="open"><?php esc_html_e( 'Open', 'starlight-jobs' ); ?></button>
						<button type="button" class="button jb-qe-state-btn" data-state="filled"><?php esc_html_e( 'Filled', 'starlight-jobs' ); ?></button>
						<button type="button" class="button jb-qe-state-btn" data-state="pending"><?php esc_html_e( 'Pending', 'starlight-jobs' ); ?></button>
						<button type="button" class="button jb-qe-state-btn" data-state="archived"><?php esc_html_e( 'Archived', 'starlight-jobs' ); ?></button>
					</div>
				</div>

				<div style="margin-bottom:12px;">
					<label for="jb-qe-cat-input"><strong><?php esc_html_e( 'Categories', 'starlight-jobs' ); ?></strong></label>
					<div id="jb-qe-cat-pills" style="display:flex;flex-wrap:wrap;gap:6px;margin:6px 0;"></div>
					<div style="display:flex;gap:6px;">
						<input type="text" id="jb-qe-cat-input" list="jb-cat-datalist" placeholder="<?php esc_attr_e( 'Type or pick category + Enter…', 'starlight-jobs' ); ?>" style="flex:1;" />
						<button type="button" class="button jb-pill-add-btn" data-target="cat">+</button>
					</div>
					<datalist id="jb-cat-datalist">
						<?php if ( is_array( $all_cats ) ) : foreach ( $all_cats as $cn ) : ?>
							<option value="<?php echo esc_attr( $cn ); ?>"></option>
						<?php endforeach; endif; ?>
					</datalist>
				</div>

				<div style="margin-bottom:12px;">
					<label for="jb-qe-tag-input"><strong><?php esc_html_e( 'Tags', 'starlight-jobs' ); ?></strong></label>
					<div id="jb-qe-tag-pills" style="display:flex;flex-wrap:wrap;gap:6px;margin:6px 0;"></div>
					<div style="display:flex;gap:6px;">
						<input type="text" id="jb-qe-tag-input" list="jb-tag-datalist" placeholder="<?php esc_attr_e( 'Type or pick tag + Enter…', 'starlight-jobs' ); ?>" style="flex:1;" />
						<button type="button" class="button jb-pill-add-btn" data-target="tag">+</button>
					</div>
					<datalist id="jb-tag-datalist">
						<?php if ( is_array( $all_tags ) ) : foreach ( $all_tags as $tn ) : ?>
							<option value="<?php echo esc_attr( $tn ); ?>"></option>
						<?php endforeach; endif; ?>
					</datalist>
				</div>

				<p><label><strong><?php esc_html_e( 'Apply / More Info URL', 'starlight-jobs' ); ?></strong><br /><input type="url" id="jb-qe-url" class="large-text" /></label></p>
				<p><label><strong><?php esc_html_e( 'Description', 'starlight-jobs' ); ?></strong><br /><textarea id="jb-qe-desc" rows="6" class="large-text"></textarea></label></p>
			</div>

			<div style="display:flex;gap:8px;justify-content:flex-end;align-items:center;padding:12px 20px;border-top:1px solid #e2e8f0;background:#f8fafc;">
				<button type="button" id="jb-qe-copy-blurb" class="button" style="margin-right:auto;"><?php esc_html_e( 'Copy Blurb', 'starlight-jobs' ); ?></button>
				<button type="button" id="jb-qe-cancel" class="button"><?php esc_html_e( 'Cancel', 'starlight-jobs' ); ?></button>
				<button type="button" id="jb-qe-save" class="button button-primary"><?php esc_html_e( 'Save Changes', 'starlight-jobs' ); ?></button>
			</div>
		</aside>
		<?php
	}
}
