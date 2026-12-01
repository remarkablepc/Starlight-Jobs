<?php
/**
 * Front-End Shortcode [job_board], Category/Tag Filtering, and Pop-Up Submission Modal.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JB_Frontend {

	/**
	 * Track whether the shared modal has been output on this page.
	 *
	 * @var bool
	 */
	private static $modal_rendered = false;

	/**
	 * Register shortcodes, assets, and AJAX submission handlers.
	 */
	public static function init() {
		add_shortcode( 'job_board', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'job_board_submit', array( __CLASS__, 'render_submit_shortcode' ) );
		add_shortcode( 'starlight_jobs', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'starlight_jobs_submit', array( __CLASS__, 'render_submit_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_ajax_jb_submit_job', array( __CLASS__, 'ajax_submit_job' ) );
		add_action( 'wp_ajax_nopriv_jb_submit_job', array( __CLASS__, 'ajax_submit_job' ) );
	}

	/**
	 * Enqueue front-end styles, inline CSS templater variables, and JS.
	 *
	 * @param array $settings Plugin settings.
	 */
	private static function enqueue_frontend_assets( $settings ) {
		if ( ! wp_style_is( 'jb-frontend', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'jb-frontend' );
		wp_add_inline_style( 'jb-frontend', self::build_inline_css( $settings ) );
		wp_enqueue_script( 'jb-frontend' );
		wp_localize_script(
			'jb-frontend',
			'jbFrontend',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'jb_public_submit' ),
			)
		);
	}

	/**
	 * Register front-end CSS/JS.
	 */
	public static function register_assets() {
		wp_register_style( 'jb-frontend', JB_PLUGIN_URL . 'assets/css/job-board.css', array(), JB_VERSION );
		wp_register_script( 'jb-frontend', JB_PLUGIN_URL . 'assets/js/job-board.js', array(), JB_VERSION, true );
	}

	/**
	 * Render [job_board] shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		$settings = JB_Settings::get_all();
		$atts     = shortcode_atts(
			array(
				'title'        => $settings['board_title'],
				'category'     => '',
				'tag'          => '',
				'featured'     => '',
				'starred'      => '',
				'theme'        => $settings['color_mode'],
				'show_filters' => 'true',
				'show_submit'  => ! empty( $settings['allow_public_submissions'] ) ? 'true' : 'false',
			),
			$atts,
			'job_board'
		);

		self::enqueue_frontend_assets( $settings );

		$query_args = array(
			'post_type'      => JB_Post_Type::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$tax_query = array();
		if ( ! empty( $atts['category'] ) ) {
			$tax_query[] = array(
				'taxonomy' => JB_Post_Type::TAX_CAT,
				'field'    => 'slug',
				'terms'    => array_map( 'trim', explode( ',', $atts['category'] ) ),
			);
		}
		if ( ! empty( $atts['tag'] ) ) {
			$tax_query[] = array(
				'taxonomy' => JB_Post_Type::TAX_TAG,
				'field'    => 'slug',
				'terms'    => array_map( 'trim', explode( ',', $atts['tag'] ) ),
			);
		}
		if ( ! empty( $tax_query ) ) {
			$query_args['tax_query'] = $tax_query;
		}

		$featured_flag = strtolower( trim( (string) ( '' !== $atts['featured'] ? $atts['featured'] : $atts['starred'] ) ) );
		if ( in_array( $featured_flag, array( '1', 'true', 'yes', 'only' ), true ) ) {
			$query_args['meta_query'] = array(
				array(
					'key'   => '_jb_is_featured',
					'value' => '1',
				),
			);
		}

		$posts           = get_posts( $query_args );
		$filled_behavior = $settings['filled_behavior'];
		$grouped         = array();
		$all_cats        = array();
		$all_tags        = array();
		$total_visible   = 0;

		foreach ( $posts as $post ) {
			$is_filled   = ( '1' === get_post_meta( $post->ID, '_jb_is_filled', true ) );
			$is_featured = ( '1' === get_post_meta( $post->ID, '_jb_is_featured', true ) );
			if ( $is_filled && 'hide_immediately' === $filled_behavior ) {
				continue;
			}
			$total_visible++;

			$cats = wp_get_post_terms( $post->ID, JB_Post_Type::TAX_CAT );
			$tags = wp_get_post_terms( $post->ID, JB_Post_Type::TAX_TAG );

			if ( is_wp_error( $cats ) || empty( $cats ) ) {
				$cat_name = __( 'General Openings', 'starlight-jobs' );
				$cat_slug = 'general';
			} else {
				$cat_name = $cats[0]->name;
				$cat_slug = $cats[0]->slug;
				foreach ( $cats as $c ) {
					$all_cats[ $c->slug ] = $c->name;
				}
			}

			$tag_slugs = array();
			if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
				foreach ( $tags as $t ) {
					$all_tags[ $t->slug ] = $t->name;
					$tag_slugs[]          = $t->slug;
				}
			}

			if ( ! isset( $grouped[ $cat_slug ] ) ) {
				$grouped[ $cat_slug ] = array(
					'name'  => $cat_name,
					'posts' => array(),
				);
			}

			$grouped[ $cat_slug ]['posts'][] = array(
				'post'        => $post,
				'is_filled'   => $is_filled,
				'is_featured' => $is_featured,
				'tags'        => is_wp_error( $tags ) ? array() : $tags,
				'tag_slugs'   => $tag_slugs,
			);
		}

		foreach ( $grouped as &$grp ) {
			usort(
				$grp['posts'],
				function ( $a, $b ) {
					return (int) $b['is_featured'] <=> (int) $a['is_featured'];
				}
			);
		}
		unset( $grp );

		$show_filters = ( 'true' === strtolower( (string) $atts['show_filters'] ) );
		$show_submit  = ( 'true' === strtolower( (string) $atts['show_submit'] ) );

		$preset_class = 'jb-preset-' . sanitize_html_class( $settings['style_preset'] );
		$mode         = in_array( $atts['theme'], array( 'light', 'dark', 'auto' ), true ) ? $atts['theme'] : 'light';
		$mode_class   = 'jb-mode-' . sanitize_html_class( $mode );
		$anim_class   = ! empty( $settings['enable_animations'] ) ? 'jb-animated' : '';
		$show_toggle  = ! empty( $settings['show_theme_toggle'] );
		$search_min   = isset( $settings['search_min_jobs'] ) ? (int) $settings['search_min_jobs'] : 20;
		$show_search  = ( $search_min > 0 && $total_visible >= $search_min );

		ob_start();
		?>
		<div class="jb-wrapper <?php echo esc_attr( trim( $preset_class . ' ' . $mode_class . ' ' . $anim_class ) ); ?>" data-jb-mode="<?php echo esc_attr( $mode ); ?>">
			<div class="jb-header">
				<div class="jb-header-text">
					<?php if ( ! empty( $atts['title'] ) ) : ?>
						<h2 class="jb-board-title"><?php echo esc_html( $atts['title'] ); ?></h2>
					<?php endif; ?>
					<?php if ( ! empty( $settings['board_subtitle'] ) ) : ?>
						<p class="jb-board-subtitle"><?php echo esc_html( $settings['board_subtitle'] ); ?></p>
					<?php endif; ?>
				</div>
				<div class="jb-header-actions">
					<?php if ( $show_toggle ) : ?>
						<button type="button" class="jb-btn jb-btn-secondary jb-theme-toggle" aria-label="<?php esc_attr_e( 'Toggle Light/Dark Mode', 'starlight-jobs' ); ?>">
							<?php echo ( 'dark' === $mode ) ? esc_html__( '☀️ Light', 'starlight-jobs' ) : esc_html__( '🌙 Dark', 'starlight-jobs' ); ?>
						</button>
					<?php endif; ?>
					<?php if ( $show_submit ) : ?>
						<button type="button" class="jb-btn jb-btn-primary jb-open-modal-btn">
							<?php esc_html_e( '+ Add a Job to the Board', 'starlight-jobs' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $show_filters && ( $show_search || ! empty( $all_cats ) || ! empty( $all_tags ) ) ) : ?>
				<div class="jb-filters">
					<?php if ( $show_search ) : ?>
						<div class="jb-filter-group jb-filter-search-group">
							<label for="jb-filter-search"><?php esc_html_e( 'Search:', 'starlight-jobs' ); ?></label>
							<input type="search" id="jb-filter-search" class="jb-filter-search" placeholder="<?php esc_attr_e( 'Search organization, role, location...', 'starlight-jobs' ); ?>" />
						</div>
					<?php endif; ?>
					<?php if ( ! empty( $all_cats ) ) : ?>
						<div class="jb-filter-group">
							<label for="jb-filter-cat"><?php esc_html_e( 'Category:', 'starlight-jobs' ); ?></label>
							<select id="jb-filter-cat" class="jb-filter-select">
								<option value="all"><?php esc_html_e( 'All Categories', 'starlight-jobs' ); ?></option>
								<?php foreach ( $all_cats as $slug => $name ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $all_tags ) ) : ?>
						<div class="jb-filter-group">
							<label for="jb-filter-tag"><?php esc_html_e( 'Tag:', 'starlight-jobs' ); ?></label>
							<select id="jb-filter-tag" class="jb-filter-select">
								<option value="all"><?php esc_html_e( 'All Tags', 'starlight-jobs' ); ?></option>
								<?php foreach ( $all_tags as $slug => $name ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( empty( $grouped ) ) : ?>
				<p class="jb-empty"><?php esc_html_e( 'There are currently no open positions listed.', 'starlight-jobs' ); ?></p>
			<?php else : ?>
				<?php foreach ( $grouped as $cat_slug => $group ) : ?>
					<section class="jb-category-section" data-jb-category="<?php echo esc_attr( $cat_slug ); ?>">
						<h2 class="jb-category-heading"><?php echo esc_html( $group['name'] ); ?></h2>
						<div class="jb-cards">
							<?php foreach ( $group['posts'] as $item ) : ?>
								<?php
								$p              = $item['post'];
								$is_filled      = $item['is_filled'];
								$is_featured    = ! empty( $item['is_featured'] );
								$posted_raw     = get_post_meta( $p->ID, '_jb_posted_date', true );
								if ( '' === $posted_raw ) {
									$posted_raw = get_the_date( 'Y-m-d', $p );
								}
								$org_name       = get_post_meta( $p->ID, '_jb_org_name', true );
								$location       = get_post_meta( $p->ID, '_jb_location', true );
								$contact_email  = get_post_meta( $p->ID, '_jb_contact_email', true );
								$contact_phone  = get_post_meta( $p->ID, '_jb_contact_phone', true );
								$apply_url      = get_post_meta( $p->ID, '_jb_apply_url', true );
								$deadline       = get_post_meta( $p->ID, '_jb_deadline', true );
								$attachment_id  = (int) get_post_meta( $p->ID, '_jb_attachment_id', true );
								$attachment_url = get_post_meta( $p->ID, '_jb_attachment_url', true );
								if ( $attachment_id && ! $attachment_url ) {
									$attachment_url = wp_get_attachment_url( $attachment_id );
								}
								?>
								<article class="jb-card <?php echo $is_filled ? 'jb-card-filled ' : ''; ?><?php echo $is_featured ? 'jb-card-featured' : ''; ?>" data-jb-tags="<?php echo esc_attr( implode( ',', $item['tag_slugs'] ) ); ?>">
									<div class="jb-card-header">
										<div class="jb-card-header-main">
											<?php if ( $org_name ) : ?>
												<h3 class="jb-org-name"><?php echo esc_html( $org_name ); ?></h3>
											<?php endif; ?>
											<div class="jb-position-row">
												<span class="jb-position-title"><?php echo esc_html( get_the_title( $p ) ); ?></span>
												<?php if ( $location ) : ?>
													<span class="jb-location">• <?php echo esc_html( $location ); ?></span>
												<?php endif; ?>
											</div>
										</div>
										<div class="jb-card-badges">
											<?php if ( $is_featured ) : ?>
												<span class="jb-badge jb-badge-featured">&#9733; <?php esc_html_e( 'Featured', 'starlight-jobs' ); ?></span>
											<?php endif; ?>
											<?php if ( $is_filled ) : ?>
												<span class="jb-badge jb-badge-filled"><?php esc_html_e( 'Position Filled', 'starlight-jobs' ); ?></span>
											<?php endif; ?>
											<?php foreach ( $item['tags'] as $t ) : ?>
												<span class="jb-badge jb-badge-tag"><?php echo esc_html( $t->name ); ?></span>
											<?php endforeach; ?>
										</div>
									</div>

									<div class="jb-card-body">
										<?php echo wp_kses_post( wpautop( $p->post_content ) ); ?>
									</div>

									<div class="jb-card-footer">
										<div class="jb-actions">
											<?php if ( ! $is_filled ) : ?>
												<?php if ( is_email( $contact_email ) ) : ?>
													<a class="jb-action-btn" href="mailto:<?php echo esc_attr( $contact_email ); ?>"><?php esc_html_e( 'Apply via Email', 'starlight-jobs' ); ?></a>
												<?php endif; ?>
												<?php if ( $contact_phone ) : ?>
													<a class="jb-action-btn jb-action-secondary" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $contact_phone ) ); ?>"><?php echo esc_html( $contact_phone ); ?></a>
												<?php endif; ?>
												<?php if ( $apply_url ) : ?>
													<a class="jb-action-btn jb-action-secondary" href="<?php echo esc_url( $apply_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'More Info', 'starlight-jobs' ); ?></a>
												<?php endif; ?>
												<?php if ( $attachment_url ) : ?>
													<a class="jb-action-btn jb-action-secondary" href="<?php echo esc_url( $attachment_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Download Details', 'starlight-jobs' ); ?></a>
												<?php endif; ?>
											<?php endif; ?>
										</div>
										<div class="jb-card-footer-meta">
											<?php if ( $deadline ) : ?>
												<span class="jb-deadline"><?php echo esc_html( sprintf( __( 'Deadline: %s', 'starlight-jobs' ), date_i18n( get_option( 'date_format' ), strtotime( $deadline ) ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( ! empty( $settings['show_posted_date'] ) && $posted_raw ) : ?>
												<span class="jb-posted-date"><?php echo esc_html( sprintf( __( 'Posted %s', 'starlight-jobs' ), date_i18n( get_option( 'date_format' ), strtotime( $posted_raw ) ) ) ); ?></span>
											<?php endif; ?>
										</div>
									</div>
								</article>
							<?php endforeach; ?>
						</div>
					</section>
				<?php endforeach; ?>
			<?php endif; ?>

			<?php if ( $show_submit && ! self::$modal_rendered ) : ?>
				<?php self::render_modal_form( $settings ); ?>
			<?php endif; ?>
			<?php
			if ( ! empty( $settings['enable_jsonld'] ) && ! empty( $jobs ) ) {
				$schema_graph = array();
				foreach ( $jobs as $jpost ) {
					if ( '1' === get_post_meta( $jpost->ID, '_jb_is_filled', true ) ) {
						continue;
					}
					$org_n   = (string) get_post_meta( $jpost->ID, '_jb_org_name', true );
					$loc_n   = (string) get_post_meta( $jpost->ID, '_jb_location', true );
					$dl_n    = (string) get_post_meta( $jpost->ID, '_jb_deadline', true );
					$p_date  = (string) ( get_post_meta( $jpost->ID, '_jb_posted_date', true ) ?: get_the_date( 'Y-m-d', $jpost->ID ) );
					$desc_ld = trim( wp_strip_all_tags( $jpost->post_content ) );
					$item_ld = array(
						'@context'           => 'https://schema.org/',
						'@type'              => 'JobPosting',
						'title'              => get_the_title( $jpost ),
						'description'        => '' !== $desc_ld ? $desc_ld : get_the_title( $jpost ),
						'datePosted'         => $p_date,
						'hiringOrganization' => array(
							'@type' => 'Organization',
							'name'  => $org_n ?: get_bloginfo( 'name' ),
						),
					);
					if ( '' !== $dl_n ) {
						$item_ld['validThrough'] = $dl_n;
					}
					if ( '' !== $loc_n ) {
						$item_ld['jobLocation'] = array(
							'@type'   => 'Place',
							'address' => array(
								'@type'           => 'PostalAddress',
								'addressLocality' => $loc_n,
							),
						);
					}
					$schema_graph[] = $item_ld;
				}
				if ( ! empty( $schema_graph ) ) {
					echo '<script type="application/ld+json">' . wp_json_encode( $schema_graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
				}
			}
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render standalone [job_board_submit] shortcode (modal button or inline form).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_submit_shortcode( $atts ) {
		$settings = JB_Settings::get_all();
		$atts     = shortcode_atts(
			array(
				'mode'  => 'modal',
				'label' => __( '+ Add a Job to the Board', 'starlight-jobs' ),
				'title' => __( 'Add a Job to the Board', 'starlight-jobs' ),
			),
			$atts,
			'job_board_submit'
		);

		self::enqueue_frontend_assets( $settings );
		$mode = ( 'inline' === strtolower( (string) $atts['mode'] ) ) ? 'inline' : 'modal';

		ob_start();
		if ( 'inline' === $mode ) :
			?>
			<div class="jb-wrapper jb-inline-submit-wrapper">
				<div class="jb-card jb-inline-submit-card">
					<?php if ( ! empty( $atts['title'] ) ) : ?>
						<h3 class="jb-org-name" style="margin-bottom: 10px;"><?php echo esc_html( $atts['title'] ); ?></h3>
					<?php endif; ?>
					<form class="jb-public-submit-form" enctype="multipart/form-data">
						<?php self::render_form_fields( $settings, 'jb_inl_' ); ?>
						<div class="jb-inline-footer">
							<button type="submit" class="jb-btn jb-btn-primary jb-pub-submit-btn"><?php esc_html_e( 'Submit for Review', 'starlight-jobs' ); ?></button>
						</div>
					</form>
				</div>
			</div>
			<?php
		else :
			?>
			<div class="jb-wrapper jb-submit-btn-wrapper">
				<button type="button" class="jb-btn jb-btn-primary jb-open-modal-btn"><?php echo esc_html( $atts['label'] ); ?></button>
				<?php
				if ( ! self::$modal_rendered ) {
					self::render_modal_form( $settings );
				}
				?>
			</div>
			<?php
		endif;

		return ob_get_clean();
	}

	/**
	 * Build inline CSS from Appearance & CSS Templater settings.
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	private static function build_inline_css( $settings ) {
		$accent  = ! empty( $settings['accent_color'] ) ? $settings['accent_color'] : '#2563eb';
		$card_bg = ! empty( $settings['card_bg_color'] ) ? $settings['card_bg_color'] : '#ffffff';
		$text    = ! empty( $settings['card_text_color'] ) ? $settings['card_text_color'] : '#1e293b';
		$radius  = isset( $settings['card_radius'] ) ? absint( $settings['card_radius'] ) : 8;
		$gap     = isset( $settings['card_gap'] ) ? absint( $settings['card_gap'] ) : 18;

		$css = sprintf(
			".jb-wrapper { --jb-accent: %s; --jb-card-bg: %s; --jb-text: %s; --jb-radius: %dpx; --jb-gap: %dpx; }\n",
			esc_attr( $accent ),
			esc_attr( $card_bg ),
			esc_attr( $text ),
			$radius,
			$gap
		);

		if ( ! empty( $settings['heading_color'] ) ) {
			$h = esc_attr( $settings['heading_color'] );
			$css .= ".jb-wrapper .jb-board-title, .jb-wrapper .jb-board-subtitle, .jb-wrapper .jb-category-heading { color: {$h}; }\n";
		}

		if ( ! empty( $settings['custom_css'] ) ) {
			$css .= wp_strip_all_tags( $settings['custom_css'] ) . "\n";
		}

		return $css;
	}

	/**
	 * Render pop-up modal submission form.
	 *
	 * @param array $settings Plugin settings.
	 */
	private static function render_modal_form( $settings ) {
		self::$modal_rendered = true;
		?>
		<div id="jb-submit-modal" class="jb-modal" role="dialog" aria-modal="true" aria-labelledby="jb-modal-title" hidden>
			<div class="jb-modal-backdrop"></div>
			<div class="jb-modal-dialog">
				<div class="jb-modal-header">
					<h3 id="jb-modal-title"><?php esc_html_e( 'Add a Job to the Board', 'starlight-jobs' ); ?></h3>
					<button type="button" class="jb-modal-close" aria-label="<?php esc_attr_e( 'Close', 'starlight-jobs' ); ?>">&times;</button>
				</div>
				<form class="jb-public-submit-form" enctype="multipart/form-data">
					<div class="jb-modal-body">
						<?php self::render_form_fields( $settings, 'jb_pub_' ); ?>
					</div>
					<div class="jb-modal-footer">
						<button type="button" class="jb-btn jb-btn-secondary jb-modal-close"><?php esc_html_e( 'Cancel', 'starlight-jobs' ); ?></button>
						<button type="submit" class="jb-btn jb-btn-primary jb-pub-submit-btn"><?php esc_html_e( 'Submit for Review', 'starlight-jobs' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render shared submission form fields for modal and inline forms.
	 *
	 * @param array  $settings Plugin settings.
	 * @param string $prefix   Input ID prefix.
	 */
	private static function render_form_fields( $settings, $prefix = 'jb_pub_' ) {
		$categories = get_terms(
			array(
				'taxonomy'   => JB_Post_Type::TAX_CAT,
				'hide_empty' => false,
			)
		);
		$tags       = get_terms(
			array(
				'taxonomy'   => JB_Post_Type::TAX_TAG,
				'hide_empty' => false,
			)
		);
		$list_id    = $prefix . 'tag_suggestions';
		?>
		<p class="jb-modal-note"><?php esc_html_e( 'Submissions are reviewed by an administrator before appearing on the board.', 'starlight-jobs' ); ?></p>

		<div class="jb-form-grid">
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'org' ); ?>"><?php echo esc_html( $settings['org_label'] ); ?> *</label>
				<input type="text" id="<?php echo esc_attr( $prefix . 'org' ); ?>" name="org_name" required />
			</div>
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'title' ); ?>"><?php esc_html_e( 'Position Title', 'starlight-jobs' ); ?> *</label>
				<input type="text" id="<?php echo esc_attr( $prefix . 'title' ); ?>" name="position_title" required />
			</div>
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'cat' ); ?>"><?php esc_html_e( 'Category', 'starlight-jobs' ); ?></label>
				<select id="<?php echo esc_attr( $prefix . 'cat' ); ?>" name="category_id" class="jb-cat-select">
					<option value="0"><?php esc_html_e( '— Select Category —', 'starlight-jobs' ); ?></option>
					<?php if ( ! is_wp_error( $categories ) ) : ?>
						<?php foreach ( $categories as $cat ) : ?>
							<option value="<?php echo esc_attr( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
					<option value="__new__"><?php esc_html_e( '+ Add New Category...', 'starlight-jobs' ); ?></option>
				</select>
				<input type="text" name="new_category" class="jb-new-cat-input" placeholder="<?php esc_attr_e( 'Enter new category name...', 'starlight-jobs' ); ?>" style="display:none;margin-top:8px;" />
			</div>
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'tags' ); ?>"><?php esc_html_e( 'Tags (e.g., Full-Time, Part-Time)', 'starlight-jobs' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $prefix . 'tags' ); ?>" name="tags" placeholder="<?php esc_attr_e( 'Comma-separated tags', 'starlight-jobs' ); ?>" list="<?php echo esc_attr( $list_id ); ?>" />
				<?php if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) : ?>
					<datalist id="<?php echo esc_attr( $list_id ); ?>">
						<?php foreach ( $tags as $t ) : ?>
							<option value="<?php echo esc_attr( $t->name ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
				<?php endif; ?>
			</div>
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'loc' ); ?>"><?php esc_html_e( 'Location (City, State)', 'starlight-jobs' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $prefix . 'loc' ); ?>" name="location" />
			</div>
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'email' ); ?>"><?php esc_html_e( 'Contact / Apply Email', 'starlight-jobs' ); ?> *</label>
				<input type="email" id="<?php echo esc_attr( $prefix . 'email' ); ?>" name="contact_email" required />
			</div>
			<div class="jb-field">
				<label for="<?php echo esc_attr( $prefix . 'phone' ); ?>"><?php esc_html_e( 'Contact Phone', 'starlight-jobs' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $prefix . 'phone' ); ?>" name="contact_phone" />
			</div>
			<div class="jb-field">
				<?php
				$max_days  = (int) JB_Settings::get( 'auto_archive_days' );
				$today_ymd = current_time( 'Y-m-d' );
				$max_ymd   = ( $max_days > 0 ) ? gmdate( 'Y-m-d', current_time( 'timestamp' ) + ( $max_days * DAY_IN_SECONDS ) ) : '';
				?>
				<label for="<?php echo esc_attr( $prefix . 'deadline_preset' ); ?>"><?php esc_html_e( 'Keep Job Active / Deadline', 'starlight-jobs' ); ?></label>
				<select id="<?php echo esc_attr( $prefix . 'deadline_preset' ); ?>" name="deadline_preset" class="jb-deadline-preset">
					<option value="default">
						<?php
						if ( 180 === $max_days ) {
							esc_html_e( '6 months (Default)', 'starlight-jobs' );
						} elseif ( $max_days > 0 ) {
							/* translators: %d: number of days */
							echo esc_html( sprintf( __( '%d days (Default)', 'starlight-jobs' ), $max_days ) );
						} else {
							esc_html_e( 'No automatic expiry (Default)', 'starlight-jobs' );
						}
						?>
					</option>
					<option value="30"><?php esc_html_e( '30 days', 'starlight-jobs' ); ?></option>
					<option value="60"><?php esc_html_e( '60 days', 'starlight-jobs' ); ?></option>
					<option value="90"><?php esc_html_e( '90 days', 'starlight-jobs' ); ?></option>
					<option value="custom"><?php esc_html_e( 'Specific Date…', 'starlight-jobs' ); ?></option>
				</select>
				<input type="date" id="<?php echo esc_attr( $prefix . 'deadline' ); ?>" name="deadline" class="jb-deadline-date" min="<?php echo esc_attr( $today_ymd ); ?>"<?php echo $max_ymd ? ' max="' . esc_attr( $max_ymd ) . '"' : ''; ?> style="display:none;margin-top:8px;" />
			</div>
		</div>

		<div class="jb-field">
			<label for="<?php echo esc_attr( $prefix . 'url' ); ?>"><?php esc_html_e( 'More Info / External Link', 'starlight-jobs' ); ?></label>
			<input type="url" id="<?php echo esc_attr( $prefix . 'url' ); ?>" name="apply_url" placeholder="https://..." />
		</div>

		<div class="jb-field">
			<label for="<?php echo esc_attr( $prefix . 'desc' ); ?>"><?php esc_html_e( 'Job Description', 'starlight-jobs' ); ?> *</label>
			<textarea id="<?php echo esc_attr( $prefix . 'desc' ); ?>" name="description" rows="5" required></textarea>
		</div>

		<div class="jb-field">
			<label for="<?php echo esc_attr( $prefix . 'file' ); ?>"><?php esc_html_e( 'Attach Job Description (PDF / DOCX, optional)', 'starlight-jobs' ); ?></label>
			<input type="file" id="<?php echo esc_attr( $prefix . 'file' ); ?>" name="attachment_file" accept=".pdf,.doc,.docx" />
		</div>

		<!-- Honeypot anti-spam -->
		<div style="position:absolute;left:-9999px;" aria-hidden="true">
			<input type="text" name="jb_website_hp" tabindex="-1" autocomplete="off" />
		</div>

		<div class="jb-modal-feedback" hidden></div>
		<?php
	}

	/**
	 * AJAX handler for public job submission modal.
	 */
	public static function ajax_submit_job() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'jb_public_submit' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh and try again.', 'starlight-jobs' ) ), 403 );
		}

		// Honeypot check.
		if ( ! empty( $_POST['jb_website_hp'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Submission rejected.', 'starlight-jobs' ) ), 400 );
		}

		$org_name       = isset( $_POST['org_name'] ) ? sanitize_text_field( wp_unslash( $_POST['org_name'] ) ) : '';
		$position_title = isset( $_POST['position_title'] ) ? sanitize_text_field( wp_unslash( $_POST['position_title'] ) ) : '';
		$contact_email  = isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( $_POST['contact_email'] ) ) : '';
		$description    = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';

		if ( empty( $org_name ) || empty( $position_title ) || ! is_email( $contact_email ) || empty( $description ) ) {
			wp_send_json_error( array( 'message' => __( 'Please fill in all required fields with a valid email.', 'starlight-jobs' ) ), 400 );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => JB_Post_Type::POST_TYPE,
				'post_title'   => $position_title,
				'post_content' => $description,
				'post_status'  => 'pending',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not save listing. Please try again.', 'starlight-jobs' ) ), 500 );
		}

		update_post_meta( $post_id, '_jb_org_name', $org_name );
		update_post_meta( $post_id, '_jb_location', isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '' );
		update_post_meta( $post_id, '_jb_contact_email', $contact_email );
		update_post_meta( $post_id, '_jb_contact_phone', isset( $_POST['contact_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['contact_phone'] ) ) : '' );
		update_post_meta( $post_id, '_jb_apply_url', isset( $_POST['apply_url'] ) ? esc_url_raw( wp_unslash( $_POST['apply_url'] ) ) : '' );
		$preset   = isset( $_POST['deadline_preset'] ) ? sanitize_key( wp_unslash( $_POST['deadline_preset'] ) ) : 'default';
		$deadline = isset( $_POST['deadline'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline'] ) ) : '';
		$max_days = (int) JB_Settings::get( 'auto_archive_days' );
		$now_ts   = current_time( 'timestamp' );

		if ( in_array( $preset, array( '30', '60', '90' ), true ) ) {
			$days     = (int) $preset;
			$deadline = gmdate( 'Y-m-d', $now_ts + ( $days * DAY_IN_SECONDS ) );
		} elseif ( 'default' === $preset ) {
			$deadline = '';
		}

		if ( '' !== $deadline && $max_days > 0 ) {
			$max_ymd = gmdate( 'Y-m-d', $now_ts + ( $max_days * DAY_IN_SECONDS ) );
			if ( $deadline > $max_ymd ) {
				$deadline = $max_ymd;
			}
		}

		update_post_meta( $post_id, '_jb_deadline', $deadline );
		update_post_meta( $post_id, '_jb_posted_date', current_time( 'Y-m-d' ) );
		update_post_meta( $post_id, '_jb_is_filled', '0' );

		$cat_id  = ( isset( $_POST['category_id'] ) && '__new__' !== $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$new_cat = isset( $_POST['new_category'] ) ? sanitize_text_field( wp_unslash( $_POST['new_category'] ) ) : '';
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

		if ( ! empty( $_POST['tags'] ) ) {
			$raw_tags = sanitize_text_field( wp_unslash( $_POST['tags'] ) );
			$tag_list = array_filter( array_map( 'trim', explode( ',', $raw_tags ) ) );
			if ( ! empty( $tag_list ) ) {
				wp_set_object_terms( $post_id, $tag_list, JB_Post_Type::TAX_TAG );
			}
		}

		if ( ! empty( $_FILES['attachment_file']['name'] ) ) {
			$allowed_ext = array( 'pdf', 'doc', 'docx' );
			$ext         = strtolower( pathinfo( sanitize_file_name( $_FILES['attachment_file']['name'] ), PATHINFO_EXTENSION ) );
			if ( in_array( $ext, $allowed_ext, true ) && (int) $_FILES['attachment_file']['size'] <= 5 * 1024 * 1024 ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$att_id = media_handle_upload( 'attachment_file', $post_id );
				if ( ! is_wp_error( $att_id ) ) {
					update_post_meta( $post_id, '_jb_attachment_id', $att_id );
					update_post_meta( $post_id, '_jb_attachment_url', wp_get_attachment_url( $att_id ) );
				}
			}
		}

		// Notify Job Board email, falling back to WordPress admin email.
		$admin_email = JB_Settings::get( 'notify_admin_email' );
		if ( ! is_email( $admin_email ) ) {
			$admin_email = get_option( 'admin_email' );
		}
		if ( is_email( $admin_email ) ) {
			$subject = sprintf( '[%s] New Job Submission: %s - %s', JB_Settings::get( 'board_title' ), $org_name, $position_title );
			$body    = sprintf(
				"A new job listing has been submitted and is pending review:\n\nOrganization: %s\nPosition: %s\nContact Email: %s\n\nReview & Publish:\n%s",
				$org_name,
				$position_title,
				$contact_email,
				admin_url( 'post.php?post=' . $post_id . '&action=edit' )
			);
			$headers  = array( 'Content-Type: text/plain; charset=UTF-8' );
			$from_hdr = JB_Settings::get_from_header();
			if ( '' !== $from_hdr ) {
				$headers[] = $from_hdr;
			}
			if ( is_email( $contact_email ) ) {
				$headers[] = 'Reply-To: ' . $contact_email;
			}
			wp_mail( $admin_email, $subject, $body, $headers );
		}

		wp_send_json_success( array( 'message' => __( 'Thank you! Your job listing has been submitted for review.', 'starlight-jobs' ) ) );
	}
}
