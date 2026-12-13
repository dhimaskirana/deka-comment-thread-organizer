jQuery(document).ready(function ($) {
	const ajaxUrl = dctoData.ajaxUrl;
	const nonce = dctoData.nonce;
	const i18n = dctoData.i18n;

	const $notice = $('#dcto-notice');
	const $list = $('#dcto-comment-list');
	const $side = $('#dcto-sidebar-list');

	let draggedCommentId = null;
	let draggedNodeEl = null;
	let activeDropTargetId = null;
	let activeFilter = 'all';

	// Initialize Select2 with AJAX search
	$('#dcto-post-select').select2({
		width: '100%',
		placeholder: i18n.searchPlaceholder,
		allowClear: true,
		ajax: {
			url: ajaxUrl,
			type: 'POST',
			dataType: 'json',
			delay: 250,
			data: function (params) {
				return {
					action: 'dcto_search_posts',
					nonce: nonce,
					q: params.term || '',
					page: params.page || 1
				};
			},
			processResults: function (res) {
				if (res && res.success && res.data) {
					return {
						results: res.data.results || [],
						pagination: res.data.pagination || { more: false }
					};
				}
				return { results: [] };
			},
			cache: true
		}
	});

	function showNotice(message, isError = false) {
		$notice
			.text(message)
			.css('border-left-color', isError ? '#ef4444' : '#10b981')
			.stop(true, true)
			.fadeIn(180)
			.delay(3200)
			.fadeOut(250);
	}

	function resetDragState() {
		$('.dcto-tree-node, .dcto-sidebar-card').removeClass('is-dragging');
		$('.dcto-comment-card').removeClass('dcto-drop-target');
		$list.removeClass('dcto-root-dragover');
		draggedCommentId = null;
		draggedNodeEl = null;
		activeDropTargetId = null;
	}

	function applySidebarFilter() {
		const $cards = $side.find('.dcto-sidebar-card');
		if (!$cards.length) {
			return;
		}

		let visibleCount = 0;
		$cards.each(function () {
			const cardType = $(this).attr('data-item-type');
			if (activeFilter === 'all' || activeFilter === cardType) {
				$(this).css('display', 'flex');
				visibleCount++;
			} else {
				$(this).hide();
			}
		});

		$side.find('.dcto-filter-empty').remove();
		if (visibleCount === 0) {
			$('<div class="dcto-empty-msg dcto-filter-empty"></div>')
				.text(i18n.noFilterMatch)
				.appendTo($side);
		}
	}

	function updateUIState(totalCount, orphanCount, standaloneCount) {
		const totalSidebar = orphanCount + standaloneCount;
		const countLabel = totalCount === 1 ? i18n.singleTotal : i18n.pluralTotal;

		$('#dcto-total-count').text(totalCount + ' ' + countLabel);
		$('#dcto-sidebar-badge').text(totalSidebar);
		$('#dcto-count-all').text(totalSidebar);
		$('#dcto-count-orphan').text(orphanCount);
		$('#dcto-count-standalone').text(standaloneCount);

		if ($list.find('.dcto-children-ul').length > 0) {
			$('#dcto-expand-all, #dcto-collapse-all').css('display', 'inline-flex');
		} else {
			$('#dcto-expand-all, #dcto-collapse-all').hide();
		}

		applySidebarFilter();
	}

	function loadPostComments(postId) {
		$list.attr('data-post-id', postId || '');

		if (!postId) {
			$list.html($('<div class="dcto-empty-msg"></div>').text(i18n.selectPostPrompt));
			$side.html($('<div class="dcto-empty-msg"></div>').text(i18n.selectSidebarEmpty));
			updateUIState(0, 0, 0);
			return;
		}

		$list.html($('<div class="dcto-empty-msg"></div>').text(i18n.loadingComments));
		$side.html($('<div class="dcto-empty-msg"></div>').text(i18n.scanningComments));

		$.post(ajaxUrl, {
			action: 'dcto_get_comments',
			nonce: nonce,
			post_id: postId
		}, function (res) {
			if (res && res.success) {
				if (res.data.tree_html) {
					$list.html(res.data.tree_html);
				} else {
					$list.html($('<div class="dcto-empty-msg"></div>').text(i18n.noCommentsFound));
				}

				if (res.data.sidebar_html) {
					$side.html(res.data.sidebar_html);
				} else {
					$side.html($('<div class="dcto-empty-msg"></div>').text(i18n.noSidebarItems));
				}

				updateUIState(
					res.data.total_count || 0,
					res.data.orphan_count || 0,
					res.data.standalone_count || 0
				);
			} else {
				const errMsg = (res && res.data) ? res.data : i18n.loadError;
				$list.html($('<div class="dcto-empty-msg" style="color:#b91c1c;"></div>').text(errMsg));
				$side.empty();
			}
		}).fail(function () {
			$list.html($('<div class="dcto-empty-msg" style="color:#b91c1c;"></div>').text(i18n.loadError));
			$side.empty();
		});
	}

	$('#dcto-post-select').on('change', function () {
		loadPostComments($(this).val());
	});

	$('.dcto-tab-btn').on('click', function () {
		$('.dcto-tab-btn').removeClass('active');
		$(this).addClass('active');
		activeFilter = $(this).attr('data-filter');
		applySidebarFilter();
	});

	$(document).on('click', '.dcto-toggle-btn', function (e) {
		e.stopPropagation();
		const $btn = $(this);
		const $childrenUl = $btn.closest('.dcto-tree-node').children('.dcto-children-ul');
		if ($childrenUl.is(':visible')) {
			$childrenUl.slideUp(150);
			$btn.text('+');
		} else {
			$childrenUl.slideDown(150);
			$btn.text('−');
		}
	});

	$('#dcto-expand-all').on('click', function () {
		$list.find('.dcto-children-ul').slideDown(150);
		$list.find('.dcto-toggle-btn').text('−');
	});

	$('#dcto-collapse-all').on('click', function () {
		$list.find('.dcto-children-ul').slideUp(150);
		$list.find('.dcto-toggle-btn').text('+');
	});

	/**
	 * Recalculate depth badges, toggle buttons, and sidebar items directly in DOM.
	 */
	function syncTreeAndSidebarState() {
		// 1. Update toggle buttons (+/-) and depth badges across the entire tree
		$list.find('.dcto-tree-node').each(function () {
			const $node = $(this);
			const $card = $node.children('.dcto-comment-card');
			const $metaLeft = $card.find('.dcto-meta-left');
			const $childrenUl = $node.children('.dcto-children-ul');
			const hasChildren = $childrenUl.children('.dcto-tree-node').length > 0;

			if ($childrenUl.length && !hasChildren) {
				$childrenUl.remove();
			}

			const $toggleBtn = $metaLeft.children('.dcto-toggle-btn');
			if (hasChildren && !$toggleBtn.length) {
				$metaLeft.prepend('<button type="button" class="dcto-toggle-btn">&minus;</button>');
			} else if (!hasChildren && $toggleBtn.length) {
				$toggleBtn.remove();
			}

			const depth = $node.parents('.dcto-children-ul').length;
			let $depthBadge = $metaLeft.children('.dcto-depth-badge');

			if (depth > 0) {
				const levelText = (i18n.levelLabel || 'Level %d').replace('%d', depth + 1);
				if (!$depthBadge.length) {
					$depthBadge = $('<span class="dcto-depth-badge"></span>').appendTo($metaLeft);
				}
				$depthBadge.text(levelText);
			} else if ($depthBadge.length) {
				$depthBadge.remove();
			}
		});

		// 2. Sync Sidebar (remove resolved orphans & update standalone top-level list)
		$side.find('.dcto-sidebar-card').each(function () {
			const $sCard = $(this);
			const cid = $sCard.attr('data-comment-id');
			const $treeNode = $list.find(`.dcto-tree-node[data-comment-id="${cid}"]`);
			const parentId = Number($treeNode.attr('data-parent-id')) || 0;
			const hasReplies = $treeNode.children('.dcto-children-ul').children('.dcto-tree-node').length > 0;

			if ($sCard.attr('data-item-type') === 'orphan' && !$treeNode.children('.dcto-comment-card').hasClass('type-orphan')) {
				$sCard.remove();
				return;
			}

			if ($sCard.attr('data-item-type') === 'standalone' && (parentId !== 0 || hasReplies)) {
				$sCard.remove();
			}
		});

		// 3. Add any root comment that became childless (standalone) into sidebar
		$list.children('.dcto-tree-ul').children('.dcto-tree-node').each(function () {
			const $rootNode = $(this);
			const cid = $rootNode.attr('data-comment-id');
			const parentId = Number($rootNode.attr('data-parent-id')) || 0;
			const hasReplies = $rootNode.children('.dcto-children-ul').children('.dcto-tree-node').length > 0;

			if (parentId === 0 && !hasReplies && $side.find(`.dcto-sidebar-card[data-comment-id="${cid}"]`).length === 0) {
				const $origCard = $rootNode.children('.dcto-comment-card');
				const initials = $origCard.find('.dcto-author-avatar').text();
				const authorName = $origCard.find('.dcto-author-name').text();
				const dateText = $origCard.find('.dcto-comment-date').text().replace('• ', '');
				const statusEl = $origCard.find('.dcto-comment-status').prop('outerHTML');
				const bodyText = $origCard.find('.dcto-comment-body').text();

				const $newSideCard = $(`
					<div class="dcto-comment-card dcto-sidebar-card type-standalone" data-comment-id="${cid}" data-parent-id="0" data-item-type="standalone" draggable="true">
						<div class="dcto-drag-grip" aria-hidden="true">&#8942;&#8942;</div>
						<div class="dcto-card-main">
							<div class="dcto-comment-meta">
								<div class="dcto-meta-left">
									<span class="dcto-id-badge">#${cid}</span>
									<span class="dcto-author-avatar" aria-hidden="true"></span>
									<span class="dcto-author-name"></span>
									<span class="dcto-standalone-tag"></span>
								</div>
								${statusEl}
							</div>
							<div class="dcto-comment-meta" style="margin-top:-2px;">
								<span class="dcto-comment-date"></span>
							</div>
							<div class="dcto-comment-body"></div>
							<div class="dcto-card-actions">
								<button type="button" class="button button-small dcto-btn-danger dcto-delete-comment-btn">
									<span class="dashicons dashicons-trash"></span> <span class="dcto-del-txt"></span>
								</button>
							</div>
						</div>
					</div>
				`);

				$newSideCard.find('.dcto-author-avatar').text(initials);
				$newSideCard.find('.dcto-author-name').text(authorName);
				$newSideCard.find('.dcto-standalone-tag').text(i18n.standaloneLabel);
				$newSideCard.find('.dcto-comment-date').text(dateText);
				$newSideCard.find('.dcto-comment-body').text(bodyText);
				$newSideCard.find('.dcto-del-txt').text(i18n.deleteBtnLabel);

				$side.find('.dcto-empty-msg').remove();
				$side.append($newSideCard);
			}
		});

		const totalCount = $list.find('.dcto-tree-node').length;
		const orphanCount = $side.find('.dcto-sidebar-card[data-item-type="orphan"]').length;
		const standaloneCount = $side.find('.dcto-sidebar-card[data-item-type="standalone"]').length;

		if (orphanCount + standaloneCount === 0 && $side.find('.dcto-empty-msg').length === 0) {
			$side.html($('<div class="dcto-empty-msg"></div>').text(i18n.noSidebarItems));
		}

		updateUIState(totalCount, orphanCount, standaloneCount);
	}

	/**
	 * Optimistically move a tree node in the DOM and return a rollback callback.
	 */
	function moveTreeNodeOptimistic($sourceNode, targetParentNum) {
		const $origParentUl = $sourceNode.parent();
		const $origNextSib = $sourceNode.next();
		const origParentAttr = $sourceNode.attr('data-parent-id');
		const $sourceCard = $sourceNode.children('.dcto-comment-card');
		const origReplyHtml = $sourceCard.find('.dcto-reply-info').html();
		const wasOrphan = $sourceCard.hasClass('type-orphan');

		$sourceNode.attr('data-parent-id', targetParentNum);
		$sourceCard.removeClass('type-orphan');

		if (targetParentNum > 0) {
			const replyTxt = (i18n.replyToLabel || 'Reply to #%d').replace('%d', targetParentNum);
			$sourceCard.find('.dcto-reply-info').html(' &rarr; ' + $('<div>').text(replyTxt).html());

			const $targetNode = $list.find(`.dcto-tree-node[data-comment-id="${targetParentNum}"]`);
			let $targetChildrenUl = $targetNode.children('.dcto-children-ul');
			if (!$targetChildrenUl.length) {
				$targetChildrenUl = $('<ul class="dcto-children-ul"></ul>').appendTo($targetNode);
			}
			$targetChildrenUl.slideDown(120).append($sourceNode);
		} else {
			$sourceCard.find('.dcto-reply-info').empty();
			let $rootUl = $list.children('.dcto-tree-ul');
			if (!$rootUl.length) {
				$rootUl = $('<ul class="dcto-tree-ul"></ul>').appendTo($list);
			}
			$rootUl.append($sourceNode);
		}

		syncTreeAndSidebarState();

		return function rollback() {
			$sourceNode.attr('data-parent-id', origParentAttr);
			$sourceCard.find('.dcto-reply-info').html(origReplyHtml);
			if (wasOrphan) {
				$sourceCard.addClass('type-orphan');
			}

			if ($origNextSib.length) {
				$origNextSib.before($sourceNode);
			} else {
				$origParentUl.append($sourceNode);
			}
			syncTreeAndSidebarState();
		};
	}

	function executeReparent(commentId, newParentId) {
		const postId = $list.attr('data-post-id');
		if (!postId || !commentId) {
			return;
		}

		const targetParentNum = Number(newParentId) || 0;

		if (String(commentId) === String(targetParentNum)) {
			showNotice(i18n.selfNestError, true);
			return;
		}

		const $treeNode = $list.find(`.dcto-tree-node[data-comment-id="${commentId}"]`);
		if (!$treeNode.length) {
			return;
		}

		const currentParentNum = Number($treeNode.attr('data-parent-id')) || 0;
		const isOrphanCard = $treeNode.children('.dcto-comment-card').hasClass('type-orphan');

		if (!isOrphanCard && currentParentNum === targetParentNum) {
			return;
		}

		const rollbackMove = moveTreeNodeOptimistic($treeNode, targetParentNum);

		const $movedCard = $treeNode.children('.dcto-comment-card');
		$movedCard.css('background-color', '#ecfdf5');
		setTimeout(() => $movedCard.css('background-color', ''), 700);

		$.post(ajaxUrl, {
			action: 'dcto_reparent_comment',
			nonce: nonce,
			comment_id: commentId,
			post_id: postId,
			new_parent_id: targetParentNum
		}, function (res) {
			if (res && res.success) {
				const msg = targetParentNum > 0
					? i18n.nestedSuccess.replace('%1$d', commentId).replace('%2$d', targetParentNum)
					: i18n.promotedSuccess.replace('%d', commentId);
				showNotice(msg);
			} else {
				rollbackMove();
				showNotice((res && res.data) ? res.data : i18n.reparentFailed, true);
			}
		}).fail(function () {
			rollbackMove();
			showNotice(i18n.reparentFailed, true);
		});
	}

	$(document).on('click', '.dcto-promote-orphan-btn', function (e) {
		e.stopPropagation();
		const commentId = $(this).closest('.dcto-sidebar-card').attr('data-comment-id');
		executeReparent(commentId, 0);
	});

	$(document).on('click', '.dcto-delete-comment-btn', function (e) {
		e.stopPropagation();
		const commentId = $(this).closest('.dcto-sidebar-card').attr('data-comment-id');
		const postId = $list.attr('data-post-id');
		const promptTxt = i18n.confirmDelete.replace('%d', commentId);

		if (!window.confirm(promptTxt)) {
			return;
		}

		$.post(ajaxUrl, {
			action: 'dcto_delete_comment',
			nonce: nonce,
			comment_id: commentId,
			post_id: postId
		}, function (res) {
			if (res && res.success) {
				showNotice(i18n.deletedSuccess.replace('%d', commentId));
				loadPostComments(postId);
			} else {
				showNotice((res && res.data) ? res.data : i18n.deleteFailed, true);
			}
		}).fail(function () {
			showNotice(i18n.deleteFailed, true);
		});
	});

	/* ======================================================================
	   HTML5 Drag & Drop Handlers
	   ====================================================================== */

	$(document).on('dragstart', '.dcto-comment-card', function (e) {
		e.stopPropagation();
		const $card = $(this);

		activeDropTargetId = null;

		if ($card.hasClass('dcto-sidebar-card')) {
			draggedCommentId = $card.attr('data-comment-id');
			const $linkedNode = $list.find(`.dcto-tree-node[data-comment-id="${draggedCommentId}"]`);
			draggedNodeEl = $linkedNode.length ? $linkedNode[0] : null;
			$card.addClass('is-dragging');
		} else {
			const $node = $card.closest('.dcto-tree-node');
			draggedCommentId = $node.attr('data-comment-id');
			draggedNodeEl = $node[0];
			$node.addClass('is-dragging');
		}

		e.originalEvent.dataTransfer.effectAllowed = 'move';
		e.originalEvent.dataTransfer.setData('text/plain', draggedCommentId);
	});

	$(document).on('dragend', '.dcto-comment-card', function () {
		resetDragState();
	});

	$(document).on('dragover', '#dcto-comment-list .dcto-comment-card', function (e) {
		e.preventDefault();
		e.stopPropagation();

		if (!draggedCommentId) {
			return;
		}

		const targetNodeEl = $(this).closest('.dcto-tree-node')[0];
		const targetId = $(targetNodeEl).attr('data-comment-id');

		if (String(draggedCommentId) === String(targetId)) {
			activeDropTargetId = null;
			e.originalEvent.dataTransfer.dropEffect = 'none';
			return;
		}

		if (draggedNodeEl && $.contains(draggedNodeEl, targetNodeEl)) {
			activeDropTargetId = null;
			e.originalEvent.dataTransfer.dropEffect = 'none';
			return;
		}

		e.originalEvent.dataTransfer.dropEffect = 'move';
		$('.dcto-comment-card').removeClass('dcto-drop-target');
		$list.removeClass('dcto-root-dragover');
		$(this).addClass('dcto-drop-target');
		activeDropTargetId = targetId;
	});

	$(document).on('dragleave', '#dcto-comment-list .dcto-comment-card', function (e) {
		e.stopPropagation();
		if (!this.contains(e.relatedTarget)) {
			$(this).removeClass('dcto-drop-target');
			const leavingId = $(this).closest('.dcto-tree-node').attr('data-comment-id');
			if (String(activeDropTargetId) === String(leavingId)) {
				activeDropTargetId = null;
			}
		}
	});

	$(document).on('drop', '#dcto-comment-list .dcto-comment-card', function (e) {
		e.preventDefault();
		e.stopPropagation();

		const targetNodeEl = $(this).closest('.dcto-tree-node')[0];
		const newParentId = $(targetNodeEl).attr('data-comment-id');
		const sourceId = draggedCommentId;
		const sourceNodeEl = draggedNodeEl;

		resetDragState();

		if (!sourceId || !newParentId) {
			return;
		}
		if (String(sourceId) === String(newParentId)) {
			showNotice(i18n.selfNestError, true);
			return;
		}
		if (sourceNodeEl && $.contains(sourceNodeEl, targetNodeEl)) {
			showNotice(i18n.descendantError, true);
			return;
		}

		executeReparent(sourceId, newParentId);
	});

	$list.on('dragover', function (e) {
		e.preventDefault();
		if (!draggedCommentId || activeDropTargetId) {
			return;
		}

		e.originalEvent.dataTransfer.dropEffect = 'move';
		$('.dcto-comment-card').removeClass('dcto-drop-target');
		$list.addClass('dcto-root-dragover');
	});

	$list.on('dragleave', function (e) {
		if (e.target === this) {
			$list.removeClass('dcto-root-dragover');
		}
	});

	$list.on('drop', function (e) {
		e.preventDefault();

		const sourceId = draggedCommentId;
		const lockedTargetId = activeDropTargetId;
		const sourceNodeEl = draggedNodeEl;

		resetDragState();

		if (!sourceId) {
			return;
		}

		if (lockedTargetId) {
			const $targetNode = $list.find(`.dcto-tree-node[data-comment-id="${lockedTargetId}"]`);
			const targetNodeEl = $targetNode[0];

			if (String(sourceId) === String(lockedTargetId)) {
				showNotice(i18n.selfNestError, true);
				return;
			}
			if (sourceNodeEl && targetNodeEl && $.contains(sourceNodeEl, targetNodeEl)) {
				showNotice(i18n.descendantError, true);
				return;
			}

			executeReparent(sourceId, lockedTargetId);
			return;
		}

		executeReparent(sourceId, 0);
	});
});