<?php

/**
 * HTML Markup Generator for Comment Trees and Sidebar Cards.
 *
 * @package DekaCommentThreadOrganizer
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

final class DCTO_Renderer {

	/**
	 * Map raw comment_approved property to status slug without extra DB/cache calls.
	 */
	private function resolve_comment_status(WP_Comment $comment): string {
		return match ((string) $comment->comment_approved) {
			'1'     => 'approved',
			'0'     => 'hold',
			'spam'  => 'spam',
			'trash' => 'trash',
			default => 'unknown',
		};
	}

	/**
	 * Build 1–2 letter uppercase initials from author name.
	 */
	private function get_author_initials(string $author): string {
		$clean = trim($author);
		if ('' === $clean) {
			return '?';
		}

		$parts = preg_split('/\s+/', $clean) ?: [$clean];
		if (count($parts) >= 2) {
			$first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1) : substr($parts[0], 0, 1);
			$last  = function_exists('mb_substr') ? mb_substr($parts[count($parts) - 1], 0, 1) : substr($parts[count($parts) - 1], 0, 1);
			return strtoupper($first . $last);
		}

		return strtoupper(function_exists('mb_substr') ? mb_substr($clean, 0, 2) : substr($clean, 0, 2));
	}

	/**
	 * Recursively render nested comment hierarchy list.
	 *
	 * @param array<int, list<WP_Comment>> $children_by_parent Map of parent_id => WP_Comment[].
	 * @param array<int, true>             $all_ids            Lookup table of valid comment IDs in this post.
	 */
	public function render_comment_tree(
		array $children_by_parent,
		array $all_ids = [],
		int $parent_id = 0,
		int $depth = 0
	): string {
		if (empty($children_by_parent[$parent_id])) {
			return '';
		}

		$ul_class = match ($depth) {
			0       => 'dcto-tree-ul',
			default => 'dcto-children-ul',
		};

		$html      = '<ul class="' . esc_attr($ul_class) . '">';
		$drop_hint = __('↳ Drop to nest as child reply', 'deka-comment-thread-organizer');

		foreach ($children_by_parent[$parent_id] as $comment) {
			$cid          = (int) $comment->comment_ID;
			$parent_int   = (int) $comment->comment_parent;
			$has_children = ! empty($children_by_parent[$cid]);
			$status_str   = $this->resolve_comment_status($comment);
			$is_orphan    = $parent_int > 0 && ! isset($all_ids[$parent_int]);
			$initials     = $this->get_author_initials($comment->comment_author);

			$toggle_btn = $has_children
				? sprintf(
					'<button type="button" class="dcto-toggle-btn" title="%s">&minus;</button>',
					esc_attr__('Toggle replies', 'deka-comment-thread-organizer')
				)
				: '';

			if ($depth > 0) {
				/* translators: %d: Nesting depth level number. */
				$level_text  = sprintf(__('Level %d', 'deka-comment-thread-organizer'), $depth + 1);
				$depth_badge = sprintf('<span class="dcto-depth-badge">%s</span>', esc_html($level_text));
			} else {
				$depth_badge = '';
			}

			if ($is_orphan) {
				/* translators: %d: Missing parent comment ID. */
				$missing_text = sprintf(__('Missing Parent #%d', 'deka-comment-thread-organizer'), $parent_int);
				$reply_label  = sprintf(
					'<span class="dcto-reply-info"> <span class="dcto-orphan-tag">%s</span></span>',
					esc_html($missing_text)
				);
			} elseif ($parent_int > 0) {
				/* translators: %d: Parent comment ID. */
				$reply_text  = sprintf(__('Reply to #%d', 'deka-comment-thread-organizer'), $parent_int);
				$reply_label = sprintf('<span class="dcto-reply-info"> &rarr; %s</span>', esc_html($reply_text));
			} else {
				$reply_label = '<span class="dcto-reply-info"></span>';
			}

			$card_extra_class = $is_orphan ? ' type-orphan' : '';

			$html .= sprintf(
				'<li class="dcto-tree-node" data-comment-id="%1$d" data-parent-id="%2$d">
					<div class="dcto-comment-card%13$s" draggable="true">
						<div class="dcto-drag-grip" aria-hidden="true">&#8942;&#8942;</div>
						<div class="dcto-card-main" data-drop-hint="%15$s">
							<div class="dcto-comment-meta">
								<div class="dcto-meta-left">
									%3$s
									<span class="dcto-id-badge">#%4$d</span>
									<span class="dcto-author-avatar" aria-hidden="true">%14$s</span>
									<span class="dcto-author-name">%5$s</span>
									<span class="dcto-comment-date">&bull; %6$s</span>
									%7$s
									%8$s
								</div>
								<span class="dcto-comment-status status-%9$s">%10$s</span>
							</div>
							<div class="dcto-comment-body">%11$s</div>
						</div>
					</div>',
				$cid,
				$parent_int,
				$toggle_btn,
				$cid,
				esc_html($comment->comment_author),
				esc_html((string) mysql2date('M j, Y H:i', $comment->comment_date)),
				$reply_label,
				$depth_badge,
				esc_attr($status_str),
				esc_html($status_str),
				esc_html(wp_trim_words(wp_strip_all_tags($comment->comment_content), 35)),
				'',
				esc_attr($card_extra_class),
				esc_html($initials),
				esc_attr($drop_hint)
			);

			$html .= $this->render_comment_tree($children_by_parent, $all_ids, $cid, $depth + 1);
			$html .= '</li>';
		}

		$html .= '</ul>';

		return $html;
	}

	/**
	 * Render sidebar cards for orphaned replies and standalone top-level comments.
	 *
	 * @param list<WP_Comment> $orphaned_comments  Comments whose parent no longer exists.
	 * @param list<WP_Comment> $standalone_parents Top-level comments with zero replies.
	 */
	public function render_sidebar_items(array $orphaned_comments, array $standalone_parents): string {
		$html = '';

		foreach ($orphaned_comments as $orphan) {
			$cid            = (int) $orphan->comment_ID;
			$missing_parent = (int) $orphan->comment_parent;
			$status_str     = $this->resolve_comment_status($orphan);
			$initials       = $this->get_author_initials($orphan->comment_author);
			/* translators: %d: Missing parent comment ID. */
			$missing_label  = sprintf(__('Missing Parent #%d', 'deka-comment-thread-organizer'), $missing_parent);

			$html .= sprintf(
				'<div class="dcto-comment-card dcto-sidebar-card type-orphan" data-comment-id="%1$d" data-parent-id="%13$d" data-item-type="orphan" draggable="true">
					<div class="dcto-drag-grip" aria-hidden="true">&#8942;&#8942;</div>
					<div class="dcto-card-main">
						<div class="dcto-comment-meta">
							<div class="dcto-meta-left">
								<span class="dcto-id-badge">#%2$d</span>
								<span class="dcto-author-avatar" aria-hidden="true">%14$s</span>
								<span class="dcto-author-name">%3$s</span>
								<span class="dcto-orphan-tag">%4$s</span>
							</div>
							<span class="dcto-comment-status status-%5$s">%6$s</span>
						</div>
						<div class="dcto-comment-meta" style="margin-top:-2px;">
							<span class="dcto-comment-date">%7$s</span>
						</div>
						<div class="dcto-comment-body">%8$s</div>
						<div class="dcto-card-actions">
							<button type="button" class="button button-small dcto-promote-orphan-btn" title="%9$s">
								<span class="dashicons dashicons-arrow-up-alt"></span> %10$s
							</button>
							<button type="button" class="button button-small dcto-btn-danger dcto-delete-comment-btn" title="%11$s">
								<span class="dashicons dashicons-trash"></span> %12$s
							</button>
						</div>
					</div>
				</div>',
				$cid,
				$cid,
				esc_html($orphan->comment_author),
				esc_html($missing_label),
				esc_attr($status_str),
				esc_html($status_str),
				esc_html((string) mysql2date('M j, Y H:i', $orphan->comment_date)),
				esc_html(wp_trim_words(wp_strip_all_tags($orphan->comment_content), 28)),
				esc_attr__('Set comment_parent to 0', 'deka-comment-thread-organizer'),
				esc_html__('Make Top-Level', 'deka-comment-thread-organizer'),
				esc_attr__('Delete comment permanently', 'deka-comment-thread-organizer'),
				esc_html__('Delete', 'deka-comment-thread-organizer'),
				$missing_parent,
				esc_html($initials)
			);
		}

		foreach ($standalone_parents as $standalone) {
			$cid        = (int) $standalone->comment_ID;
			$status_str = $this->resolve_comment_status($standalone);
			$initials   = $this->get_author_initials($standalone->comment_author);

			$html .= sprintf(
				'<div class="dcto-comment-card dcto-sidebar-card type-standalone" data-comment-id="%1$d" data-parent-id="0" data-item-type="standalone" draggable="true">
					<div class="dcto-drag-grip" aria-hidden="true">&#8942;&#8942;</div>
					<div class="dcto-card-main">
						<div class="dcto-comment-meta">
							<div class="dcto-meta-left">
								<span class="dcto-id-badge">#%2$d</span>
								<span class="dcto-author-avatar" aria-hidden="true">%11$s</span>
								<span class="dcto-author-name">%3$s</span>
								<span class="dcto-standalone-tag">%4$s</span>
							</div>
							<span class="dcto-comment-status status-%5$s">%6$s</span>
						</div>
						<div class="dcto-comment-meta" style="margin-top:-2px;">
							<span class="dcto-comment-date">%7$s</span>
						</div>
						<div class="dcto-comment-body">%8$s</div>
						<div class="dcto-card-actions">
							<button type="button" class="button button-small dcto-btn-danger dcto-delete-comment-btn" title="%9$s">
								<span class="dashicons dashicons-trash"></span> %10$s
							</button>
						</div>
					</div>
				</div>',
				$cid,
				$cid,
				esc_html($standalone->comment_author),
				esc_html__('Top-Level (No Replies)', 'deka-comment-thread-organizer'),
				esc_attr($status_str),
				esc_html($status_str),
				esc_html((string) mysql2date('M j, Y H:i', $standalone->comment_date)),
				esc_html(wp_trim_words(wp_strip_all_tags($standalone->comment_content), 28)),
				esc_attr__('Delete comment permanently', 'deka-comment-thread-organizer'),
				esc_html__('Delete', 'deka-comment-thread-organizer'),
				esc_html($initials)
			);
		}

		return $html;
	}
}