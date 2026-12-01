jQuery(function ($) {
	'use strict';

	// Media uploader for Job Attachment in Meta Box.
	$('.jb-upload-file-btn').on('click', function (e) {
		e.preventDefault();
		var frame = wp.media({
			title: 'Select Job Description File',
			button: { text: 'Use this file' },
			multiple: false
		});
		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			$('#jb_attachment_id').val(attachment.id);
			$('#jb_attachment_url').val(attachment.url);
		});
		frame.open();
	});

	$('.jb-clear-file-btn').on('click', function (e) {
		e.preventDefault();
		$('#jb_attachment_id').val('');
		$('#jb_attachment_url').val('');
	});

	// One-click Position Filled toggle in WP Admin list table.
	$(document).on('click', '.jb-toggle-filled-btn', function () {
		var $btn = $(this);
		$btn.prop('disabled', true);

		$.post(ajaxurl, {
			action: 'jb_toggle_filled',
			post_id: $btn.data('post-id'),
			nonce: $btn.data('nonce')
		})
			.done(function (res) {
				if (res && res.success) {
					if (res.data.filled) {
						$btn.addClass('button-primary').text('✓ Filled');
					} else {
						$btn.removeClass('button-primary').text('Mark Filled');
					}
				}
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	// One-click Star / Featured toggle in WP Admin list table.
	$(document).on('click', '.jb-toggle-featured-btn', function () {
		var $btn = $(this);
		$btn.prop('disabled', true);

		$.post(ajaxurl, {
			action: 'jb_toggle_featured',
			post_id: $btn.data('post-id'),
			nonce: $btn.data('nonce')
		})
			.done(function (res) {
				if (res && res.success) {
					if (res.data.featured) {
						$btn.css('color', '#f59e0b').html('&#9733;').attr('title', 'Unstar Featured Job');
					} else {
						$btn.css('color', '#cbd5e1').html('&#9734;').attr('title', 'Star / Pin Job');
					}
				}
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	// One-click Status Pill cycle (Open -> Filled -> Pending -> Open).
	$(document).on('click', '.jb-status-pill', function () {
		var $btn = $(this);
		var curState = $btn.attr('data-state') || 'open';
		$btn.prop('disabled', true);

		$.post(ajaxurl, {
			action: 'jb_cycle_status',
			post_id: $btn.data('post-id'),
			nonce: $btn.data('nonce'),
			state: curState
		})
			.done(function (res) {
				if (res && res.success && res.data && res.data.state) {
					var st = res.data.state;
					var styles = {
						open:    { text: 'Open',    bg: '#dcfce7', fg: '#166534', bd: '#86efac' },
						filled:  { text: 'Filled',  bg: '#e2e8f0', fg: '#334155', bd: '#cbd5e1' },
						pending: { text: 'Pending', bg: '#fef3c7', fg: '#92400e', bd: '#fcd34d' }
					};
					var cfg = styles[st] || styles.open;
					$btn.attr('data-state', st).text(cfg.text).css({
						background: cfg.bg,
						color: cfg.fg,
						borderColor: cfg.bd
					});
				}
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	// One-click Quick Status Action (Approve / Archive / Restore).
	$(document).on('click', '.jb-quick-status-btn', function () {
		var $btn = $(this);
		var target = $btn.data('target');
		var $row = $btn.closest('tr');
		$btn.prop('disabled', true);

		$.post(ajaxurl, {
			action: 'jb_set_status',
			post_id: $btn.data('post-id'),
			nonce: $btn.data('nonce'),
			target: target
		})
			.done(function (res) {
				if (res && res.success) {
					$row.fadeOut(220, function () {
						$(this).remove();
					});
				}
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	// Right-Side Slide-Out Drawer + Category/Tag Pill Chips + Title ✎ trigger.
	var qeCats = [];
	var qeTags = [];

	function setDrawerStar(isFeatured) {
		var $star = $('#jb-qe-star-btn');
		$star.attr('data-featured', isFeatured ? '1' : '0')
			.css('color', isFeatured ? '#f59e0b' : '#cbd5e1')
			.html(isFeatured ? '&#9733;' : '&#9734;');
	}

	function setDrawerState(state) {
		var st = state || 'open';
		$('#jb-qe-state').val(st);
		var styles = {
			open:     { bg: '#dcfce7', fg: '#166534', bd: '#22c55e' },
			filled:   { bg: '#e2e8f0', fg: '#334155', bd: '#64748b' },
			pending:  { bg: '#fef3c7', fg: '#92400e', bd: '#f59e0b' },
			archived: { bg: '#f1f5f9', fg: '#64748b', bd: '#94a3b8' }
		};
		$('.jb-qe-state-btn').each(function () {
			var $b = $(this);
			var active = ($b.attr('data-state') === st);
			var cfg = styles[st] || styles.open;
			if (active) {
				$b.css({ background: cfg.bg, color: cfg.fg, borderColor: cfg.bd, fontWeight: '700' });
			} else {
				$b.css({ background: '#fff', color: '#475569', borderColor: '#cbd5e1', fontWeight: '400' });
			}
		});
	}

	function renderPills(kind) {
		var list = (kind === 'cat') ? qeCats : qeTags;
		var $box = (kind === 'cat') ? $('#jb-qe-cat-pills') : $('#jb-qe-tag-pills');
		$box.empty();
		list.forEach(function (val, idx) {
			var $chip = $('<span style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;background:#e0f2fe;color:#0369a1;font-size:12px;font-weight:600;"></span>');
			$chip.append($('<span></span>').text(val));
			var $rm = $('<button type="button" style="background:none;border:none;cursor:pointer;color:#0369a1;font-weight:700;padding:0;line-height:1;">&times;</button>');
			$rm.on('click', function () {
				list.splice(idx, 1);
				renderPills(kind);
			});
			$chip.append($rm);
			$box.append($chip);
		});
	}

	function addPill(kind, raw) {
		var list = (kind === 'cat') ? qeCats : qeTags;
		String(raw || '').split(',').forEach(function (part) {
			var val = $.trim(part);
			if (val && list.indexOf(val) === -1) {
				list.push(val);
			}
		});
		renderPills(kind);
	}

	function openDrawerFromRow($row, focusTarget) {
		var $pill = $row.find('.jb-status-pill');
		var job = $pill.data('job') || {};
		$('#jb-qe-heading').text('Edit Job Listing');
		$('#jb-qe-id').val(job.id || '');
		$('#jb-qe-nonce').val($pill.attr('data-qe-nonce') || '');
		$('#jb-qe-title').val(job.title || '');
		$('#jb-qe-org').val(job.org_name || '');
		$('#jb-qe-loc').val(job.location || '');
		$('#jb-qe-email').val(job.email || '');
		$('#jb-qe-phone').val(job.phone || '');
		$('#jb-qe-url').val(job.apply_url || '');
		$('#jb-qe-posted').val(job.posted_date || '');
		$('#jb-qe-deadline').val(job.deadline || '');
		setDrawerState(job.state || 'open');
		$('#jb-qe-desc').val(job.description || '');
		setDrawerStar(job.featured === '1');
		qeCats = Array.isArray(job.categories) ? job.categories.slice() : [];
		qeTags = Array.isArray(job.tags) ? job.tags.slice() : [];
		renderPills('cat');
		renderPills('tag');
		$('#jb-qe-cat-input, #jb-qe-tag-input').val('');

		$('#jb-qe-backdrop').fadeIn(150);
		$('#jb-quick-edit-drawer').attr('aria-hidden', 'false').css('transform', 'translateX(0)');
		if (focusTarget === 'cat') {
			setTimeout(function () { $('#jb-qe-cat-input').focus(); }, 220);
		} else if (focusTarget === 'tag') {
			setTimeout(function () { $('#jb-qe-tag-input').focus(); }, 220);
		}
	}

	function closeDrawer() {
		$('#jb-quick-edit-drawer').attr('aria-hidden', 'true').css('transform', 'translateX(100%)');
		$('#jb-qe-backdrop').fadeOut(150);
	}

	function openNewJobDrawer() {
		var $drawer = $('#jb-quick-edit-drawer');
		$('#jb-qe-heading').text('Add New Job Listing');
		$('#jb-qe-id').val('0');
		$('#jb-qe-nonce').val($drawer.attr('data-new-nonce') || '');
		$('#jb-qe-title, #jb-qe-org, #jb-qe-loc, #jb-qe-email, #jb-qe-phone, #jb-qe-url, #jb-qe-deadline, #jb-qe-desc').val('');
		$('#jb-qe-posted').val($drawer.attr('data-today') || '');
		setDrawerState('open');
		setDrawerStar(false);
		qeCats = [];
		qeTags = [];
		renderPills('cat');
		renderPills('tag');
		$('#jb-qe-cat-input, #jb-qe-tag-input').val('');
		$('#jb-qe-backdrop').fadeIn(150);
		$drawer.attr('aria-hidden', 'false').css('transform', 'translateX(0)');
		setTimeout(function () { $('#jb-qe-title').focus(); }, 220);
	}

	if ($('#jb-quick-edit-drawer').length) {
		$(document).on('click', '.wrap .page-title-action, #menu-posts-jb_listing a[href*="post-new.php"]', function (e) {
			if (e.ctrlKey || e.metaKey || e.shiftKey) {
				return;
			}
			e.preventDefault();
			openNewJobDrawer();
		});

		var urlParams = new URLSearchParams(window.location.search);
		if (urlParams.get('jb_new') === '1') {
			openNewJobDrawer();
		} else if (urlParams.get('jb_edit')) {
			var editId = urlParams.get('jb_edit');
			var $targetBtn = $('.jb-status-pill[data-post-id="' + editId + '"]');
			if ($targetBtn.length) {
				openDrawerFromRow($targetBtn.closest('tr'));
			}
		}

		$('#jb-qe-copy-blurb').on('click', function () {
			var $btn = $(this);
			var title = $.trim($('#jb-qe-title').val());
			var org = $.trim($('#jb-qe-org').val());
			var loc = $.trim($('#jb-qe-loc').val());
			var url = $.trim($('#jb-qe-url').val());
			var email = $.trim($('#jb-qe-email').val());
			var line = title + (org ? ' — ' + org : '') + (loc ? ' (' + loc + ')' : '');
			if (url) { line += '\nApply: ' + url; }
			else if (email) { line += '\nContact: ' + email; }
			var doneCopy = function () {
				$btn.text('Copied!');
				setTimeout(function () { $btn.text('Copy Blurb'); }, 1500);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(line).then(doneCopy);
			} else {
				var ta = document.createElement('textarea');
				ta.value = line;
				ta.style.position = 'fixed';
				ta.style.opacity = '0';
				document.body.appendChild(ta);
				ta.select();
				try { document.execCommand('copy'); doneCopy(); } catch (err) {}
				document.body.removeChild(ta);
			}
		});
	}

	// Add subtle ✎ pencil beside each Job Title and wire Title + ✎ click.
	if ($('#jb-quick-edit-drawer').length) {
		$('table.wp-list-table tbody tr').each(function () {
			var $tr = $(this);
			if (!$tr.find('.jb-status-pill').length) {
				return;
			}
			var $titleLink = $tr.find('td.column-title .row-title');
			if ($titleLink.length && !$tr.find('.jb-title-pencil').length) {
				$titleLink.after(' <button type="button" class="button-link jb-title-pencil" title="Quick Edit" style="text-decoration:none;font-size:14px;vertical-align:middle;">&#9998;</button>');
			}
		});
	}

	$(document).on('click', '.jb-title-pencil, .jb-row-edit-link, table.wp-list-table td.column-title .row-title', function (e) {
		if (e.ctrlKey || e.metaKey || e.shiftKey) {
			return;
		}
		var $tr = $(this).closest('tr');
		if ($tr.find('.jb-status-pill').length) {
			e.preventDefault();
			openDrawerFromRow($tr);
		}
	});

	$(document).on('click', '.jb-tax-cat-pill, .jb-tax-tag-pill', function (e) {
		var $tr = $(this).closest('tr');
		if ($tr.find('.jb-status-pill').length) {
			e.preventDefault();
			var target = $(this).hasClass('jb-tax-cat-pill') ? 'cat' : 'tag';
			openDrawerFromRow($tr, target);
		}
	});

	$('#jb-qe-star-btn').on('click', function () {
		var cur = $(this).attr('data-featured') === '1';
		setDrawerStar(!cur);
	});

	$(document).on('click', '.jb-qe-state-btn', function () {
		setDrawerState($(this).attr('data-state') || 'open');
	});

	$('#jb-qe-cat-input, #jb-qe-tag-input').on('keydown', function (e) {
		if (e.key === 'Enter' || e.key === ',') {
			e.preventDefault();
			var kind = (this.id === 'jb-qe-cat-input') ? 'cat' : 'tag';
			addPill(kind, $(this).val());
			$(this).val('');
		}
	});

	$(document).on('click', '.jb-pill-add-btn', function () {
		var kind = $(this).attr('data-target');
		var $inp = (kind === 'cat') ? $('#jb-qe-cat-input') : $('#jb-qe-tag-input');
		addPill(kind, $inp.val());
		$inp.val('').focus();
	});

	$('#jb-qe-cancel, #jb-qe-close-x, #jb-qe-backdrop').on('click', closeDrawer);

	$('#jb-qe-save').on('click', function () {
		if ($('#jb-qe-cat-input').val()) {
			addPill('cat', $('#jb-qe-cat-input').val());
			$('#jb-qe-cat-input').val('');
		}
		if ($('#jb-qe-tag-input').val()) {
			addPill('tag', $('#jb-qe-tag-input').val());
			$('#jb-qe-tag-input').val('');
		}
		var $saveBtn = $(this).prop('disabled', true).text('Saving…');
		$.post(ajaxurl, {
			action: 'jb_quick_save',
			post_id: $('#jb-qe-id').val(),
			nonce: $('#jb-qe-nonce').val(),
			title: $('#jb-qe-title').val(),
			org_name: $('#jb-qe-org').val(),
			location: $('#jb-qe-loc').val(),
			email: $('#jb-qe-email').val(),
			phone: $('#jb-qe-phone').val(),
			apply_url: $('#jb-qe-url').val(),
			posted_date: $('#jb-qe-posted').val(),
			deadline: $('#jb-qe-deadline').val(),
			state: $('#jb-qe-state').val(),
			featured: $('#jb-qe-star-btn').attr('data-featured') === '1' ? '1' : '0',
			categories: JSON.stringify(qeCats),
			tags: JSON.stringify(qeTags),
			description: $('#jb-qe-desc').val()
		})
			.done(function (res) {
				if (res && res.success) {
					window.location.reload();
				} else {
					$saveBtn.prop('disabled', false).text('Save Changes');
				}
			})
			.fail(function () {
				$saveBtn.prop('disabled', false).text('Save Changes');
			});
	});
});
