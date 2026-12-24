//== SELECT2 INITIALIZATION ===================================================
$(document).ready(function () {
	$(document).on('select2:open', () => {
		setTimeout(() => {
			let input = document.querySelector('.select2-container--open .select2-search__field');
			if (input) input.focus();
		}, 0);
	});
});

$(document).ready(function () {
	$('.select2').select2({
		theme: 'bootstrap-5',
		templateResult: function (data) {
			if (!data.id) return data.text;

			const $result = $('<span>').text(data.text);

			const customClass = $(data.element).attr('class');
			if (customClass) {
				$result.addClass(customClass);
			}

			return $result;
		},
		templateSelection: function (data) {
			if (!data.id) return data.text;

			const $selection = $('<span>').text(data.text);

			const customClass = $(data.element).attr('class');
			if (customClass) {
				$selection.addClass(customClass);
			}

			return $selection;
		}
	});
});

//== TOOLTIP INITIALIZATION ===================================================
$(function () {
	$('[data-bs-toggle="tooltip"]').tooltip();
});

//== REQUIRED FIELD INDICATOR =================================================

// Add asterisk to labels of required fields
$(document).ready(function () {
	$('input[required], select[required], textarea[required]').each(function () {
		var $input = $(this);
		var id = $input.attr('id');
		if (id) {
			var $label = $('label[for="' + id + '"]');
			if ($label.length && $label.text().indexOf('*') === -1) {
				$label.text($label.text() + ' *');
			}
		}
	});
});

// == COLOR PICKER =============================================================
$(document).ready(function () {
	$('.color-input').each(function () {
		var $input = $(this);
		var $wrapper = $('<span class="color-wrapper"></span>');
		$input.wrap($wrapper);

		var $preview = $('<span class="color-preview"></span>');
		$input.before($preview);

		var $picker = $('<input type="color">');
		$input.before($picker);

		function updatePreview() {
			var val = $input.val();
			if (val && /^#[0-9A-Fa-f]{6}$/.test(val)) {
				$preview.css('background-color', val);
				$preview.css('background-image', 'none');
				$picker.val(val);
			} else {
				$preview.css('background-color', 'transparent');
				$preview.css('background-image', 'repeating-linear-gradient(45deg, #ccc, #ccc 5px, #fff 5px, #fff 10px)');
				$picker.val('#000000');
			}
		}

		$preview.on('click', function () {
			$picker[0].click();
		});

		$picker.on('input', function () {
			$input.val(this.value);
			$preview.css('background-color', this.value);
			$preview.css('background-image', 'none');
		});

		$input.on('input', updatePreview);
		updatePreview();
	});
});

//== FONT SELECT PREVIEW ======================================================
$(document).ready(function () {
	// Font select preview
	$('.font-select').each(function () {
		var $select = $(this);
		var currentValue = $select.val() || 'Roboto';

		// Create preview element with longer text and accented characters
		var $preview = $('<span class="font-preview ms-2" style="font-size: 14px; vertical-align: middle;">Bonjour été français</span>');
		$preview.css('font-family', "'" + currentValue + "', sans-serif");

		$select.after($preview);

		$select.on('change', function () {
			var font = $(this).val();
			$preview.css('font-family', "'" + font + "', sans-serif");
		});
	});
});

//== EASYMDE MARKDOWN EDITOR ===================================================
$(document).ready(function () {
	$('.easymde-textarea').each(function (index) {
		if ($(this).closest('.modal, .note-widget-edit').length) return;
		var height = this.dataset.markdownHeight;
		new EasyMDE({
			element: this,
			spellChecker: false,
			status: false,
			minHeight: height ? height + 'px' : undefined,
			autosave: { enabled: false, uniqueId: 'mdEditor_' + index, delay: 1000 },
		});
	});
});

//== NOTE WIDGET EDIT ==========================================================
$(document).ready(function () {
	$(document).on('click', '.note-edit-btn', function () {
		var pageWidgetId = $(this).data('page-widget-id');
		var modal = new bootstrap.Modal(document.getElementById('noteModal-' + pageWidgetId));
		modal.show();
	});

	$(document).on('shown.bs.modal', '.modal[id^="noteModal-"]', function () {
		var $modal = $(this);
		var $textarea = $modal.find('.easymde-textarea');
		var $loading = $modal.find('.note-mde-loading');
		if (!$textarea.data('mde')) {
			var mde = new EasyMDE({
				element: $textarea[0],
				spellChecker: false,
				status: false,
				autosave: { enabled: false, uniqueId: 'note_' + $textarea.attr('id'), delay: 1000 },
			});
			$textarea.data('mde', mde);
			$loading.addClass('d-none');
			$textarea.removeClass('d-none');
		}
	});

	$(document).on('click', '.note-save-btn', function () {
		var $btn = $(this);
		var pageWidgetId = $btn.data('page-widget-id');
		var saveUrl = $btn.data('save-url');
		var $modal = $('#noteModal-' + pageWidgetId);
		var $textarea = $modal.find('.easymde-textarea');
		var mde = $textarea.data('mde');
		var content = mde ? mde.value() : $textarea.val();

		$.ajax({
			url: saveUrl,
			type: 'POST',
			contentType: 'application/json',
			data: JSON.stringify({ content: content }),
			success: function (response) {
				if (response.success) {
					var modalInstance = bootstrap.Modal.getInstance($modal[0]);
					modalInstance.hide();

					$.get(window.location.href, function (html) {
						var $page = $(html);
						var $newWidget = $page.find('[data-id="' + pageWidgetId + '"]');
						if ($newWidget.length) {
							$('[data-id="' + pageWidgetId + '"]').replaceWith($newWidget);
						}
					});
				}
			}
		});
	});
});

//== CAROUSEL WIDGET ===========================================================
$(document).ready(function () {
	// After upload modal closes, auto-save new images as slides then reload
	$(document).on('hidden.bs.modal', '.modal[id^="mymodalupload-pagewidgetfile-"]', function () {
		var $modal = $(this);
		var domain = $modal.data('domain');
		var id = $modal.data('id');
		var $widget = $('#carousel-widget-' + id);
		if (!$widget.length) return;

		var saveUrl = $widget.data('save-url');
		var listFilesUrl = $widget.data('list-files-url');
		var listId = $widget.data('slides-list-id');

		$.get(listFilesUrl, function (html) {
			var $html = $(html);
			var files = [];
			$html.find('a[href*="download"]').each(function () {
				var href = $(this).attr('href');
				var match = href.match(/path=([^&]+)/);
				if (match) files.push(decodeURIComponent(match[1]));
			});
			if (files.length === 0) return;

			var existingImages = [];
			$('#' + listId + ' .carousel-slide-card').each(function () {
				var imgSrc = $(this).find('img').attr('src');
				var pathMatch = imgSrc.match(/path=([^&]+)/);
				if (pathMatch) existingImages.push(decodeURIComponent(pathMatch[1]));
			});

			var slides = getCarouselSlides(listId);
			files.forEach(function (file) {
				if (existingImages.indexOf(file) === -1) {
					slides.push({ image: file, title: '', description: '', link: '', linkTarget: '_blank' });
				}
			});

			saveCarouselSlides(saveUrl, slides);
		});
	});

	// Delete slide from edit modal
	$(document).on('click', '.carousel-slide-delete', function () {
		var $card = $(this).closest('.carousel-slide-card');
		var listId = $card.closest('[id^="carousel-slides-list-"]').attr('id');
		var noSlidesId = listId.replace('carousel-slides-list-', 'carousel-no-slides-');
		$card.fadeOut(200, function () {
			$(this).remove();
			var hasSlides = $('#' + listId + ' .carousel-slide-card').length > 0;
			$('#' + noSlidesId).toggle(!hasSlides);
		});
	});

	// Save slides from edit modal
	$(document).on('click', '.carousel-save-btn', function () {
		var $btn = $(this);
		var saveUrl = $btn.data('save-url');
		var listId = $btn.data('slides-list-id');
		var modalId = $btn.data('modal-id');

		var slides = getCarouselSlides(listId);
		$.ajax({
			url: saveUrl,
			type: 'POST',
			contentType: 'application/json',
			data: JSON.stringify({ slides: slides }),
			success: function (response) {
				if (response.success) {
					$('#' + modalId).modal('hide');
					location.reload();
				}
			},
			error: function () {
				alert('Erreur lors de la sauvegarde');
			}
		});
	});

	function getCarouselSlides(listId) {
		var slides = [];
		$('#' + listId + ' .carousel-slide-card').each(function () {
			var $card = $(this);
			var imgSrc = $card.find('img').attr('src');
			var pathMatch = imgSrc.match(/path=([^&]+)/);
			if (pathMatch) {
				slides.push({
					image: decodeURIComponent(pathMatch[1]),
					title: $card.find('.slide-title').val() || '',
					description: $card.find('.slide-description').val() || '',
					link: $card.find('.slide-link').val() || '',
					linkTarget: $card.find('.slide-link-target').is(':checked') ? '_blank' : '_self'
				});
			}
		});
		return slides;
	}

	function saveCarouselSlides(url, slides) {
		$.ajax({
			url: url,
			type: 'POST',
			contentType: 'application/json',
			data: JSON.stringify({ slides: slides }),
			success: function (response) {
				if (response.success) {
					location.reload();
				}
			}
		});
	}

	window.getCarouselSlides = getCarouselSlides;
	window.saveCarouselSlides = saveCarouselSlides;
});

//== ICON ENTITY PICKER ========================================================
$(document).ready(function () {
	// Initialize icon entity pickers
	$('.icon-entity-wrapper').each(function () {
		var $wrapper = $(this);
		var inputId = $wrapper.data('input-id');
		var $input = $('#' + inputId);
		var $preview = $wrapper.find('.icon-entity-preview');
		var $name = $wrapper.find('.icon-entity-name');
		var $clearBtn = $wrapper.find('.icon-entity-clear');

		// Update preview from current value
		function updatePreview() {
			var iconId = $input.val();
			if (iconId) {
				var $item = $('#iconGrid .icon-picker-item[data-id="' + iconId + '"]');
				if ($item.length) {
					var route = $item.data('route');
					var tags = $item.data('tags');
					$preview.attr('src', route).show();
					$name.text(tags || route).removeClass('text-muted');
					$clearBtn.show();
					return;
				}
			}
			$preview.hide().attr('src', '');
			$name.text('Aucune icône sélectionnée').addClass('text-muted');
			$clearBtn.hide();
		}

		updatePreview();

		// Clear button
		$clearBtn.on('click', function () {
			$input.val('').trigger('change');
			updatePreview();
		});

		// Listen for changes
		$input.on('change', updatePreview);
	});

	// Icon picker modal - icon click
	$(document).on('click', '.icon-picker-item', function () {
		var $item = $(this);
		var iconId = $item.data('id');
		var route = $item.data('route');
		var tags = $item.data('tags');

		// Find the active input (the one that opened the modal)
		var $activeWrapper = $('.icon-entity-wrapper').filter(function () {
			return $(this).find('.icon-entity-btn').is(':visible');
		});
		if (!$activeWrapper.length) {
			// Fallback: use the first wrapper
			$activeWrapper = $('.icon-entity-wrapper').first();
		}

		var inputId = $activeWrapper.data('input-id');
		var $input = $('#' + inputId);
		var $preview = $activeWrapper.find('.icon-entity-preview');
		var $name = $activeWrapper.find('.icon-entity-name');
		var $clearBtn = $activeWrapper.find('.icon-entity-clear');

		$input.val(iconId).trigger('change');
		$preview.attr('src', route).show();
		$name.text(tags || route).removeClass('text-muted');
		$clearBtn.show();

		// Close modal
		var modal = bootstrap.Modal.getInstance(document.getElementById('iconPickerModal'));
		if (modal) modal.hide();
	});

	// Icon search filter
	$('#iconSearchInput').on('input', function () {
		var search = $(this).val().toLowerCase();
		$('#iconGrid .icon-picker-item').each(function () {
			var $item = $(this);
			var tags = ($item.data('tags') || '').toString().toLowerCase();
			var route = ($item.data('route') || '').toString().toLowerCase();
			if (!search || tags.indexOf(search) !== -1 || route.indexOf(search) !== -1) {
				$item.show();
			} else {
				$item.hide();
			}
		});
	});

	// Clear search when modal closes
	$('#iconPickerModal').on('hidden.bs.modal', function () {
		$('#iconSearchInput').val('');
		$('#iconGrid .icon-picker-item').show();
	});
});

//== WIDGET SELECT GRID ========================================================
$(document).ready(function () {
	$(document).on('click', '.widget-select-card', function () {
		var $card = $(this);
		var value = $card.data('value');
		var $grid = $card.closest('#widget-select-grid');
		var $input = $grid.prev('input[type="hidden"]');

		$grid.find('.widget-select-card').removeClass('selected');
		$card.addClass('selected');
		$input.val(value);
	});
});
//== BUREAU WIDGET =============================================================
$(document).ready(function () {
	// Category filter - single select
	$(document).on('click', '.category-filter', function (e) {
		e.preventDefault();
		var $btn = $(this);
		var $nav = $btn.closest('.itemlink-category-nav');
		var catId = $btn.data('cat');

		$nav.find('.category-filter, .category-all').removeClass('active');
		$btn.addClass('active');

		var $widget = $nav.parent();
		$widget.find('.itemlink-category-section').each(function () {
			var $section = $(this);
			if ($section.data('cat-section') == catId) {
				$section.css('display', '');
			} else {
				$section.css('display', 'none');
			}
		});
	});

	// "Toutes" button
	$(document).on('click', '.category-all', function (e) {
		e.preventDefault();
		var $btn = $(this);
		var $nav = $btn.closest('.itemlink-category-nav');

		$nav.find('.category-filter, .category-all').removeClass('active');
		$btn.addClass('active');

		var $widget = $nav.parent();
		$widget.find('.itemlink-category-section').css('display', '');
		$widget.find('.itemlink-category-title').css('display', '');
	});

	// Search filter
	$(document).on('input', '.bureau-search', function () {
		var search = $(this).val().toLowerCase().trim();
		var $widget = $(this).parent();
		var $sections = $widget.find('.itemlink-category-section');

		if (search) {
			$sections.find('.itemlink-category-title').css('display', 'none');
		} else {
			$sections.find('.itemlink-category-title').css('display', '');
		}

		$sections.find('.itemlink-item').each(function () {
			var $item = $(this);
			var title = ($item.data('title') || '').toString();
			if (!search || title.indexOf(search) !== -1) {
				$item.css('display', '');
			} else {
				$item.css('display', 'none');
			}
		});
	});

	// Size toggle
	var sizeLabels = {
		'small': 'fa-th',
		'medium': 'fa-th-large',
		'large': 'fa-th-large',
		'list': 'fa-list',
		'compact': 'fa-bars'
	};
	var sizeOrder = ['small', 'medium', 'large', 'list'];

	$('.bureau-size-toggle').each(function () {
		var $btn = $(this);
		var bureauId = $btn.data('bureau-id');
		var saved = localStorage.getItem('bureau-size-' + bureauId);
		if (saved && sizeLabels[saved]) {
			applySize($btn, saved);
		}
	});

	$(document).on('click', '.bureau-size-toggle', function (e) {
		e.preventDefault();
		var $btn = $(this);
		var modesAttr = $btn.data('modes');
		var modes = modesAttr ? modesAttr.toString().split(',') : sizeOrder;
		var current = $btn.data('current');
		var currentIdx = modes.indexOf(current);
		var nextIdx = (currentIdx + 1) % modes.length;
		var next = modes[nextIdx];

		applySize($btn, next);

		var bureauId = $btn.data('bureau-id');
		localStorage.setItem('bureau-size-' + bureauId, next);
	});

	function applySize($btn, size) {
		var $widget = $btn.closest('.page-widget-body');

		$btn.data('current', size);
		var icon = sizeLabels[size];
		$btn.html('<i class="fas ' + icon + '"></i>');

		$widget.find('.itemlink-items').each(function () {
			var $grid = $(this);
			$grid.removeClass('itemlink-small itemlink-medium itemlink-large itemlink-list itemlink-compact');
			$grid.addClass('itemlink-' + size);
		});
		$widget.find('.bureau-widget').toggleClass('bureau-widget-compact', size === 'compact');
	}

	// Favorite toggle - simple page reload
	$(document).on('click', '.itemlink-fav-btn', function (e) {
		e.preventDefault();
		e.stopPropagation();
		var $btn = $(this);
		var itemId = $btn.data('item-id');

		$.ajax({
			url: '/user/widget/bureau/favorite/' + itemId,
			type: 'POST',
			contentType: 'application/json',
			data: JSON.stringify({}),
			success: function () {
				location.reload();
			}
		});
	});
});

//== VAULT ====================================================================
$(document).ready(function () {
	function vaultFetchPassword($btn) {
		return fetch($btn.data('reveal-url'), {
			method: 'POST',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			credentials: 'same-origin'
		}).then(function (response) {
			if (!response.ok) {
				return Promise.reject(response);
			}
			return response.json();
		});
	}

	function vaultRowSpan($btn) {
		return $btn.closest('.vault-entry-row').find('.vault-password');
	}

	$(document).on('click', '.vault-reveal-btn', function () {
		var $btn = $(this);
		var $span = vaultRowSpan($btn);
		if (!$span.length) return;

		if ($span.attr('data-hidden') === '0') {
			$span.text('••••••').attr('data-hidden', '1');
			$btn.find('i').removeClass('fa-eye-slash').addClass('fa-eye');
			return;
		}

		vaultFetchPassword($btn).then(function (json) {
			$span.text(json.password || '—').attr('data-hidden', '0');
			$btn.find('i').removeClass('fa-eye').addClass('fa-eye-slash');
		}).catch(function () {});
	});

	function vaultCopyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}

		var textarea = document.createElement('textarea');
		textarea.value = text;
		textarea.setAttribute('readonly', '');
		textarea.style.position = 'fixed';
		textarea.style.top = '-1000px';
		textarea.style.left = '-1000px';
		document.body.appendChild(textarea);
		textarea.focus();
		textarea.select();
		textarea.setSelectionRange(0, text.length);
		var ok = false;
		try {
			ok = document.execCommand('copy');
		} catch (e) {
			ok = false;
		}
		document.body.removeChild(textarea);

		return ok ? Promise.resolve() : Promise.reject();
	}

	$(document).on('click', '.vault-copy-login-btn', function () {
		var $btn = $(this);
		var login = $btn.attr('data-login');
		if (!login) return;

		vaultCopyText(login).then(function () {
			var $icon = $btn.find('i');
			$icon.removeClass('fa-copy').addClass('fa-check');
			setTimeout(function () {
				$icon.removeClass('fa-check').addClass('fa-copy');
			}, 1500);
		}).catch(function () {});
	});

	$(document).on('click', '.vault-copy-btn', function () {
		var $btn = $(this);
		var $span = vaultRowSpan($btn);
		if (!$span.length) return;

		vaultFetchPassword($btn).then(function (json) {
			var password = json.password || '';
			if (!password) {
				return;
			}
			vaultCopyText(password).then(function () {
				var $icon = $btn.find('i');
				$icon.removeClass('fa-copy').addClass('fa-check');
				setTimeout(function () {
					$icon.removeClass('fa-check').addClass('fa-copy');
				}, 1500);
			}).catch(function () {
				$span.text(password).attr('data-hidden', '0');
			});
		}).catch(function () {});
	});
});


//== TACHE WIDGET =============================================================
$(document).ready(function () {
	function tacheShowDone(pwId) {
		var stored = localStorage.getItem('tache-show-done-' + pwId);
		return stored === '1';
	}

	function applyTacheShowDone($btn, show) {
		var pwId = $btn.attr('data-page-widget-id');
		var $card = $btn.closest('.page-widget-card');
		if (!$card.length) {
			$card = $btn.closest('[data-id]');
		}
		var $cards = $card.length ? $card.find('.tache-card.tache-done') : $('.tache-card.tache-done[data-page-widget-id="' + pwId + '"]');
		$cards.toggleClass('d-none', !show);
		$btn.data('show-done', show ? '1' : '0');
		$btn.attr('title', show ? 'Masquer les tâches terminées' : 'Afficher les tâches terminées');
		$btn.find('i').removeClass('fa-eye fa-eye-slash').addClass(show ? 'fa-eye-slash' : 'fa-eye');
	}

	$('.tache-toggle-done-btn').each(function () {
		var $btn = $(this);
		var pwId = $btn.attr('data-page-widget-id');
		applyTacheShowDone($btn, tacheShowDone(pwId));
	});

	$(document).on('click', '.tache-toggle-done-btn', function () {
		var $btn = $(this);
		var pwId = $btn.attr('data-page-widget-id');
		var show = !tacheShowDone(pwId);
		localStorage.setItem('tache-show-done-' + pwId, show ? '1' : '0');
		applyTacheShowDone($btn, show);
	});
});
