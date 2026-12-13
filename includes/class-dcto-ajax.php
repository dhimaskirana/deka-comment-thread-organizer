<?php

/**
 * AJAX Request Handlers with WordPress Security Hardening & Strict Typing.
 *
 * @package DekaCommentThreadOrganizer
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

final class DCTO_Ajax {

	public const NONCE_ACTION = 'dcto_organizer_nonce';

	public function __construct(
		private DCTO_Renderer $renderer
	) {
	}

	public function register_hooks(): void {
		add_action('wp_ajax_dcto_search_posts', [$this, 'handle_search_posts']);
		add_action('wp_ajax_dcto_get_comments', [$this, 'handle_get_comments']);
		add_action('wp_ajax_dcto_reparent_comment', [$this, 'handle_reparent_comment']);
		add_action('wp_ajax_dcto_delete_comment', [$this, 'handle_delete_comment']);
	}

	private function verify_request_security(): void {
		$request_method = isset($_SERVER['REQUEST_METHOD'])
			? strtoupper(sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD'])))
			: '';

		if ('POST' !== $request_method) {
			wp_send_json_error(__('Invalid request method.', 'deka-comment-thread-organizer'), 405);
		}

		check_ajax_referer(self::NONCE_ACTION, 'nonce');

		if (! current_user_can('moderate_comments')) {
			wp_send_json_error(__('Unauthorized access.', 'deka-comment-thread-organizer'), 403);
		}
	}

	private function get_post_int(string $key): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in verify_request_security().
		return isset($_POST[$key]) ? absint(wp_unslash((string) $_POST[$key])) : 0;
	}

	private function validate_comment_ownership_and_cap(int $comment_id, int $post_id): WP_Comment {
		$comment = get_comment($comment_id);
		if (! $comment instanceof WP_Comment) {
			wp_send_json_error(__('Comment not found.', 'deka-comment-thread-organizer'), 404);
		}

		if ((int) $comment->comment_post_ID !== $post_id) {
			wp_send_json_error(__('Comment does not belong to the selected post.', 'deka-comment-thread-organizer'), 400);
		}

		if (! current_user_can('edit_comment', $comment_id)) {
			wp_send_json_error(__('You do not have permission to modify this comment.', 'deka-comment-thread-organizer'), 403);
		}

		return $comment;
	}

	/**
	 * AJAX endpoint for Select2 post search.
	 */
	public function handle_search_posts(): void {
		$this->verify_request_security();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in verify_request_security().
		$search = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
		$page   = max(1, $this->get_post_int('page'));
		$limit  = 20;

		/** @var array<string, string> $post_types */
		$post_types = get_post_types(['public' => true], 'names');
		unset($post_types['attachment']);

		$query = new WP_Query(
			[
				'post_type'              => array_values($post_types),
				'post_status'            => ['publish', 'draft', 'private', 'pending'],
				's'                      => $search,
				'posts_per_page'         => $limit,
				'paged'                  => $page,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		$results = [];
		foreach ($query->posts as $post_item) {
			if (! $post_item instanceof WP_Post) {
				continue;
			}
			$title_text = '' !== $post_item->post_title ? $post_item->post_title : __('(No Title)', 'deka-comment-thread-organizer');
			$results[]  = [
				'id'   => $post_item->ID,
				'text' => sprintf(
					'[%s] %s (ID: %d — %d comments)',
					strtoupper($post_item->post_type),
					$title_text,
					$post_item->ID,
					(int) $post_item->comment_count
				),
			];
		}

		wp_send_json_success(
			[
				'results'    => $results,
				'pagination' => [
					'more' => $page < (int) $query->max_num_pages,
				],
			]
		);
	}

	public function handle_get_comments(): void {
		$this->verify_request_security();

		$post_id = $this->get_post_int('post_id');
		if ($post_id <= 0 || ! get_post($post_id) instanceof WP_Post) {
			wp_send_json_error(__('Invalid post ID.', 'deka-comment-thread-organizer'), 400);
		}

		/** @var list<WP_Comment> $comments */
		$comments = get_comments(
			[
				'post_id' => $post_id,
				'status'  => 'all',
				'orderby' => 'comment_date',
				'order'   => 'ASC',
			]
		);

		if ([] === $comments) {
			wp_send_json_success(
				[
					'tree_html'        => '',
					'sidebar_html'     => '',
					'total_count'      => 0,
					'orphan_count'     => 0,
					'standalone_count' => 0,
				]
			);
		}

		/** @var array<int, true> $all_ids */
		$all_ids = [];

		/** @var array<int, list<WP_Comment>> $children_by_parent */
		$children_by_parent = [];

		/** @var list<WP_Comment> $orphaned_comments */
		$orphaned_comments = [];

		/** @var list<WP_Comment> $standalone_parents */
		$standalone_parents = [];

		foreach ($comments as $comment) {
			$all_ids[(int) $comment->comment_ID] = true;
		}

		foreach ($comments as $comment) {
			$parent_id = (int) $comment->comment_parent;
			if ($parent_id > 0 && ! isset($all_ids[$parent_id])) {
				$orphaned_comments[] = $comment;
				// Place orphaned comment at root (0) of the main tree so its own child replies remain visible.
				$children_by_parent[0][] = $comment;
			} else {
				$children_by_parent[$parent_id][] = $comment;
			}
		}

		foreach ($children_by_parent[0] ?? [] as $top_comment) {
			$cid       = (int) $top_comment->comment_ID;
			$parent_id = (int) $top_comment->comment_parent;
			if (0 === $parent_id && empty($children_by_parent[$cid])) {
				$standalone_parents[] = $top_comment;
			}
		}

		$tree_html    = $this->renderer->render_comment_tree($children_by_parent, $all_ids);
		$sidebar_html = $this->renderer->render_sidebar_items($orphaned_comments, $standalone_parents);

		wp_send_json_success(
			[
				'tree_html'        => $tree_html,
				'sidebar_html'     => $sidebar_html,
				'total_count'      => count($comments),
				'orphan_count'     => count($orphaned_comments),
				'standalone_count' => count($standalone_parents),
			]
		);
	}

	public function handle_reparent_comment(): void {
		$this->verify_request_security();

		$comment_id    = $this->get_post_int('comment_id');
		$post_id       = $this->get_post_int('post_id');
		$new_parent_id = $this->get_post_int('new_parent_id');

		if ($comment_id <= 0 || $post_id <= 0) {
			wp_send_json_error(__('Invalid ID provided.', 'deka-comment-thread-organizer'), 400);
		}

		$this->validate_comment_ownership_and_cap($comment_id, $post_id);

		if ($comment_id === $new_parent_id) {
			wp_send_json_error(__('A comment cannot be its own parent.', 'deka-comment-thread-organizer'), 400);
		}

		if ($new_parent_id > 0) {
			$parent_comment = get_comment($new_parent_id);
			if (! $parent_comment instanceof WP_Comment || (int) $parent_comment->comment_post_ID !== $post_id) {
				wp_send_json_error(__('Target parent comment does not belong to this post.', 'deka-comment-thread-organizer'), 400);
			}

			if ($this->is_descendant_in_memory($comment_id, $new_parent_id, $post_id)) {
				wp_send_json_error(__('Cannot nest a parent comment inside its own child reply.', 'deka-comment-thread-organizer'), 400);
			}
		}

		$updated = wp_update_comment(
			[
				'comment_ID'     => $comment_id,
				'comment_parent' => $new_parent_id,
			],
			true
		);

		if (is_wp_error($updated)) {
			wp_send_json_error($updated->get_error_message(), 500);
		}

		wp_send_json_success();
	}

	public function handle_delete_comment(): void {
		$this->verify_request_security();

		$comment_id = $this->get_post_int('comment_id');
		$post_id    = $this->get_post_int('post_id');

		if ($comment_id <= 0 || $post_id <= 0) {
			wp_send_json_error(__('Invalid ID provided.', 'deka-comment-thread-organizer'), 400);
		}

		$this->validate_comment_ownership_and_cap($comment_id, $post_id);

		if (! wp_delete_comment($comment_id, true)) {
			wp_send_json_error(__('Failed to delete comment.', 'deka-comment-thread-organizer'), 500);
		}

		wp_update_comment_count($post_id);

		wp_send_json_success();
	}

	/**
	 * Check cycle in memory using WordPress core ID=>parent query instead of direct $wpdb or recursive queries.
	 */
	private function is_descendant_in_memory(int $source_id, int $target_parent_id, int $post_id): bool {
		/** @var array<int|string, int|string> $parent_map */
		$parent_map = get_comments(
			[
				'post_id' => $post_id,
				'status'  => 'all',
				'fields'  => 'id=>parent',
			]
		);

		if (! is_array($parent_map) || [] === $parent_map) {
			return false;
		}

		$cursor  = $target_parent_id;
		$visited = [];

		while ($cursor > 0 && ! isset($visited[$cursor])) {
			if ($cursor === $source_id) {
				return true;
			}
			$visited[$cursor] = true;
			$cursor           = isset($parent_map[$cursor]) ? (int) $parent_map[$cursor] : 0;
		}

		return false;
	}
}
