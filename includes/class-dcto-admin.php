<?php

/**
 * Admin Menu, Assets, and View Renderer.
 *
 * @package DekaCommentThreadOrganizer
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

final class DCTO_Admin {

	public const PAGE_SLUG = 'deka-comment-thread-organizer';

	public function register_hooks(): void {
		add_action('admin_menu', [$this, 'register_admin_page']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
	}

	public function register_admin_page(): void {
		add_comments_page(
			__('Deka Comment Thread Organizer', 'deka-comment-thread-organizer'),
			__('Comment Organizer', 'deka-comment-thread-organizer'),
			'moderate_comments',
			self::PAGE_SLUG,
			[$this, 'render_admin_page']
		);
	}

	public function enqueue_assets(string $hook): void {
		if ('comments_page_' . self::PAGE_SLUG !== $hook) {
			return;
		}

		if (! current_user_can('moderate_comments')) {
			return;
		}

		wp_enqueue_style('dashicons');
		wp_enqueue_style('dcto-select2-css', DCTO_PLUGIN_URL . 'assets/css/select2.min.css', [], '4.2.0');
		wp_enqueue_script('dcto-select2-js', DCTO_PLUGIN_URL . 'assets/js/select2.min.js', ['jquery'], '4.2.0', true);
		wp_enqueue_style('dcto-admin-css', DCTO_PLUGIN_URL . 'assets/css/admin.css', ['dcto-select2-css'], DCTO_VERSION);
		wp_enqueue_script('dcto-admin-js', DCTO_PLUGIN_URL . 'assets/js/admin.js', ['jquery', 'dcto-select2-js'], DCTO_VERSION, true);

		wp_localize_script(
			'dcto-admin-js',
			'dctoData',
			[
				'ajaxUrl' => esc_url_raw(admin_url('admin-ajax.php')),
				'nonce'   => wp_create_nonce(DCTO_Ajax::NONCE_ACTION),
				'i18n'    => [
					'searchPlaceholder'  => __('-- Search or Select a Post --', 'deka-comment-thread-organizer'),
					'selectPostPrompt'   => __('Select a post above to load and organize its comments.', 'deka-comment-thread-organizer'),
					'selectSidebarEmpty' => __('Select a post to inspect orphaned or standalone comments.', 'deka-comment-thread-organizer'),
					'loadingComments'    => __('Loading comments...', 'deka-comment-thread-organizer'),
					'scanningComments'   => __('Scanning comments...', 'deka-comment-thread-organizer'),
					'noCommentsFound'    => __('No comments found on this post.', 'deka-comment-thread-organizer'),
					'noSidebarItems'     => __('No orphaned or standalone top-level comments on this post.', 'deka-comment-thread-organizer'),
					'loadError'          => __('Error loading comments.', 'deka-comment-thread-organizer'),
					'noFilterMatch'      => __('No comments match this filter.', 'deka-comment-thread-organizer'),
					'singleTotal'        => __('total comment', 'deka-comment-thread-organizer'),
					'pluralTotal'        => __('total comments', 'deka-comment-thread-organizer'),
					'selfNestError'      => __('A comment cannot be nested inside itself.', 'deka-comment-thread-organizer'),
					'descendantError'    => __('Cannot nest a parent comment inside its own child reply.', 'deka-comment-thread-organizer'),
					/* translators: 1: Child comment ID, 2: Parent comment ID. */
					'nestedSuccess'      => __('Comment #%1$d nested under Comment #%2$d!', 'deka-comment-thread-organizer'),
					/* translators: %d: Comment ID. */
					'promotedSuccess'    => __('Comment #%d promoted to top level!', 'deka-comment-thread-organizer'),
					'reparentFailed'     => __('Failed to update comment hierarchy.', 'deka-comment-thread-organizer'),
					/* translators: %d: Comment ID. */
					'confirmDelete'      => __('Are you sure you want to permanently delete Comment #%d? This cannot be undone.', 'deka-comment-thread-organizer'),
					/* translators: %d: Comment ID. */
					'deletedSuccess'     => __('Comment #%d deleted permanently.', 'deka-comment-thread-organizer'),
					'deleteFailed'       => __('Failed to delete comment.', 'deka-comment-thread-organizer'),
					/* translators: %d: Parent comment ID. */
					'replyToLabel'       => __('Reply to #%d', 'deka-comment-thread-organizer'),
					/* translators: %d: Nesting depth level number. */
					'levelLabel'         => __('Level %d', 'deka-comment-thread-organizer'),
					'dropCardHint'       => __('↳ Drop to nest as child reply', 'deka-comment-thread-organizer'),
					'standaloneLabel'    => __('Top-Level (No Replies)', 'deka-comment-thread-organizer'),
					'deleteBtnLabel'     => __('Delete', 'deka-comment-thread-organizer'),
				],
			]
		);
	}

	/**
	 * Fetch initial 20 recent posts so the dropdown is immediately useful without loading all posts.
	 *
	 * @return list<WP_Post>
	 */
	private function get_initial_posts(): array {
		/** @var array<string, string> $post_types */
		$post_types = get_post_types(['public' => true], 'names');
		unset($post_types['attachment']);

		/** @var list<WP_Post> $posts */
		$posts = get_posts(
			[
				'post_type'              => array_values($post_types),
				'posts_per_page'         => 20,
				'post_status'            => ['publish', 'draft', 'private', 'pending'],
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		return $posts;
	}

	public function render_admin_page(): void {
		if (! current_user_can('moderate_comments')) {
			wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'deka-comment-thread-organizer'));
		}

		$initial_posts = $this->get_initial_posts();
?>
		<div class="wrap">
			<h1><?php esc_html_e('Deka Comment Thread Organizer', 'deka-comment-thread-organizer'); ?></h1>
			<p class="dcto-header-desc">
				<?php
				echo wp_kses(
					__('Drag any comment card from the <strong>left tree</strong> or <strong>right sidebar</strong> onto another card to nest it as a reply, or drop onto empty canvas space to make it top-level.', 'deka-comment-thread-organizer'),
					['strong' => []]
				);
				?>
			</p>

			<div id="dcto-notice" role="status" aria-live="polite"></div>

			<!-- Unified Control Bar -->
			<div class="dcto-top-bar">
				<div class="dcto-select-wrap">
					<label for="dcto-post-select"><?php esc_html_e('Target Post:', 'deka-comment-thread-organizer'); ?></label>
					<div class="dcto-select-box">
						<select id="dcto-post-select" style="width: 100%;">
							<option value=""><?php esc_html_e('-- Search or Select a Post --', 'deka-comment-thread-organizer'); ?></option>
							<?php foreach ($initial_posts as $post_item) : ?>
								<option value="<?php echo esc_attr((string) $post_item->ID); ?>">
									<?php
									$title_text = '' !== $post_item->post_title ? $post_item->post_title : __('(No Title)', 'deka-comment-thread-organizer');
									echo esc_html(
										sprintf(
											'[%s] %s (ID: %d — %d comments)',
											strtoupper($post_item->post_type),
											$title_text,
											$post_item->ID,
											(int) $post_item->comment_count
										)
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="dcto-toolbar-actions">
					<span id="dcto-total-count" class="dcto-count-pill">
						<?php esc_html_e('0 total comments', 'deka-comment-thread-organizer'); ?>
					</span>
					<button type="button" id="dcto-expand-all" class="button" style="display:none;">
						<span class="dashicons dashicons-arrow-down-alt2"></span>
						<?php esc_html_e('Expand All', 'deka-comment-thread-organizer'); ?>
					</button>
					<button type="button" id="dcto-collapse-all" class="button" style="display:none;">
						<span class="dashicons dashicons-arrow-up-alt2"></span>
						<?php esc_html_e('Collapse All', 'deka-comment-thread-organizer'); ?>
					</button>
				</div>
			</div>

			<!-- Split Workspace: Main Comment Tree (Left) + Sticky Triage Sidebar (Right) -->
			<div class="dcto-workspace">
				<!-- Left Section: Main Comment Hierarchy -->
				<div class="dcto-main-panel">
					<div class="dcto-panel-header">
						<h2><?php esc_html_e('Comment Hierarchy Tree', 'deka-comment-thread-organizer'); ?></h2>
						<span class="dcto-sub-hint">
							<?php esc_html_e('Drop onto a card to nest as reply, or drop on empty canvas space to promote to top-level', 'deka-comment-thread-organizer'); ?>
						</span>
					</div>
					<div
						id="dcto-comment-list"
						class="dcto-comment-list dcto-root-dropzone"
						data-post-id=""
						data-root-drop-hint="<?php esc_attr_e('↳ Release here to promote as Top-Level Comment', 'deka-comment-thread-organizer'); ?>"
					>
						<div class="dcto-empty-msg">
							<?php esc_html_e('Select a post above to load and organize its comments.', 'deka-comment-thread-organizer'); ?>
						</div>
					</div>
				</div>

				<!-- Right Section: Orphaned Replies & Standalone Top-Level Comments -->
				<div class="dcto-sidebar-panel">
					<div class="dcto-panel-header">
						<h2>
							<?php esc_html_e('Needs Mapping / Review', 'deka-comment-thread-organizer'); ?>
							<span id="dcto-sidebar-badge" class="dcto-sidebar-badge">0</span>
						</h2>
						<span class="dcto-sub-hint">
							<?php esc_html_e('Broken parent replies & childless top-level comments ready to assign', 'deka-comment-thread-organizer'); ?>
						</span>
					</div>

					<!-- Filter Tabs inside Right Sidebar -->
					<div class="dcto-filter-tabs">
						<button type="button" class="dcto-tab-btn active" data-filter="all">
							<?php esc_html_e('All', 'deka-comment-thread-organizer'); ?> (<span id="dcto-count-all">0</span>)
						</button>
						<button type="button" class="dcto-tab-btn" data-filter="orphan">
							<?php esc_html_e('Missing Parent', 'deka-comment-thread-organizer'); ?> (<span id="dcto-count-orphan">0</span>)
						</button>
						<button type="button" class="dcto-tab-btn" data-filter="standalone">
							<?php esc_html_e('No Children', 'deka-comment-thread-organizer'); ?> (<span id="dcto-count-standalone">0</span>)
						</button>
					</div>

					<div id="dcto-sidebar-list" class="dcto-sidebar-list">
						<div class="dcto-empty-msg">
							<?php esc_html_e('Select a post to inspect orphaned or standalone comments.', 'deka-comment-thread-organizer'); ?>
						</div>
					</div>
				</div>
			</div>
		</div>
<?php
	}
}