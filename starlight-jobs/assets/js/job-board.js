(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var catSelect = document.getElementById('jb-filter-cat');
		var tagSelect = document.getElementById('jb-filter-tag');
		var searchInput = document.getElementById('jb-filter-search');

		function applyFilters() {
			var catVal = catSelect ? catSelect.value : 'all';
			var tagVal = tagSelect ? tagSelect.value : 'all';
			var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
			var sections = document.querySelectorAll('.jb-category-section');

			sections.forEach(function (sec) {
				var secCat = sec.getAttribute('data-jb-category');
				var catMatch = (catVal === 'all' || secCat === catVal);
				var visibleCards = 0;

				sec.querySelectorAll('.jb-card').forEach(function (card) {
					var tags = (card.getAttribute('data-jb-tags') || '').split(',');
					var tagMatch = (tagVal === 'all' || tags.indexOf(tagVal) !== -1);
					var textMatch = (!query || card.textContent.toLowerCase().indexOf(query) !== -1);
					var show = catMatch && tagMatch && textMatch;
					card.style.display = show ? '' : 'none';
					if (show) {
						visibleCards++;
					}
				});

				sec.style.display = visibleCards > 0 ? '' : 'none';
			});
		}

		if (catSelect) {
			catSelect.addEventListener('change', applyFilters);
		}
		if (tagSelect) {
			tagSelect.addEventListener('change', applyFilters);
		}
		if (searchInput) {
			searchInput.addEventListener('input', applyFilters);
		}

		// Light / Dark Mode toggle.
		document.querySelectorAll('.jb-theme-toggle').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var wrapper = btn.closest('.jb-wrapper');
				if (!wrapper) {
					return;
				}
				var isDark = wrapper.classList.contains('jb-mode-dark') ||
					(wrapper.classList.contains('jb-mode-auto') && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);

				wrapper.classList.remove('jb-mode-light', 'jb-mode-dark', 'jb-mode-auto');
				if (isDark) {
					wrapper.classList.add('jb-mode-light');
					btn.textContent = '🌙 Dark';
				} else {
					wrapper.classList.add('jb-mode-dark');
					btn.textContent = '☀️ Light';
				}
			});
		});

		// Modal & Inline form controls.
		var modal = document.getElementById('jb-submit-modal');
		var modalOriginWrapper = modal ? modal.closest('.jb-wrapper') : null;
		if (modal && document.body && modal.parentNode !== document.body) {
			if (modalOriginWrapper) {
				['jb-mode-light', 'jb-mode-dark', 'jb-mode-auto', 'jb-animated'].forEach(function (cls) {
					if (modalOriginWrapper.classList.contains(cls)) {
						modal.classList.add(cls);
					}
				});
			}
			document.body.appendChild(modal);
		}

		// Sync modal theme class when Light/Dark toggle is clicked.
		document.querySelectorAll('.jb-theme-toggle').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var wrapper = btn.closest('.jb-wrapper');
				if (modal && wrapper) {
					modal.classList.remove('jb-mode-light', 'jb-mode-dark', 'jb-mode-auto');
					if (wrapper.classList.contains('jb-mode-dark')) {
						modal.classList.add('jb-mode-dark');
					} else {
						modal.classList.add('jb-mode-light');
					}
				}
			});
		});

		// Show/hide "Add New Category" input when "+ Add New Category..." is selected.
		document.querySelectorAll('.jb-cat-select').forEach(function (sel) {
			sel.addEventListener('change', function () {
				var newInput = sel.parentNode ? sel.parentNode.querySelector('.jb-new-cat-input') : null;
				if (!newInput) {
					return;
				}
				if (sel.value === '__new__') {
					newInput.style.display = 'block';
					newInput.required = true;
					newInput.focus();
				} else {
					newInput.style.display = 'none';
					newInput.required = false;
					newInput.value = '';
				}
			});
		});

		var openBtns = document.querySelectorAll('.jb-open-modal-btn');
		var closeBtns = document.querySelectorAll('.jb-modal-close, .jb-modal-backdrop');
		var forms = document.querySelectorAll('.jb-public-submit-form');

		function openModal() {
			if (modal) {
				modal.hidden = false;
			}
		}

		function closeModal() {
			if (modal) {
				modal.hidden = true;
			}
		}

		openBtns.forEach(function (btn) {
			btn.addEventListener('click', openModal);
		});

		closeBtns.forEach(function (btn) {
			btn.addEventListener('click', closeModal);
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && modal && !modal.hidden) {
				closeModal();
			}
		});

		if (forms.length && typeof jbFrontend !== 'undefined') {
			forms.forEach(function (form) {
				var presetSelect = form.querySelector('.jb-deadline-preset');
				var dateInput = form.querySelector('.jb-deadline-date');
				if (presetSelect && dateInput) {
					presetSelect.addEventListener('change', function () {
						if (presetSelect.value === 'custom') {
							dateInput.style.display = 'block';
						} else {
							dateInput.style.display = 'none';
							dateInput.value = '';
						}
					});
				}
				form.addEventListener('submit', function (e) {
					e.preventDefault();
					var submitBtn = form.querySelector('.jb-pub-submit-btn');
					var feedback = form.querySelector('.jb-modal-feedback');

					if (submitBtn) {
						submitBtn.disabled = true;
					}
					if (feedback) {
						feedback.hidden = true;
						feedback.className = 'jb-modal-feedback';
					}

					var data = new FormData(form);
					data.append('action', 'jb_submit_job');
					data.append('nonce', jbFrontend.nonce);

					fetch(jbFrontend.ajaxUrl, {
						method: 'POST',
						body: data
					})
						.then(function (res) {
							return res.json();
						})
						.then(function (json) {
							if (feedback) {
								feedback.hidden = false;
								feedback.textContent = (json.data && json.data.message) ? json.data.message : 'Done.';
								feedback.classList.add(json.success ? 'jb-success' : 'jb-error');
							}
							if (json.success) {
								form.reset();
							}
						})
						.catch(function () {
							if (feedback) {
								feedback.hidden = false;
								feedback.textContent = 'Network error. Please try again.';
								feedback.classList.add('jb-error');
							}
						})
						.finally(function () {
							if (submitBtn) {
								submitBtn.disabled = false;
							}
						});
				});
			});
		}
	});
})();
