/**
 * Maarto Admin Panel JavaScript (jQuery + Bootstrap 5)
 * Includes centralized theme switching & persistence (window.MaartoTheme).
 */
(function () {
    const themeStorageKey = 'maarto_admin_theme';
    const rootEl = document.documentElement;
    const allowedThemes = (rootEl.getAttribute('data-themes') || 'light,dark,blue,minimal')
        .split(',')
        .map((t) => t.trim())
        .filter(Boolean);

    function applyTheme(theme, persist) {
        if (!allowedThemes.includes(theme)) {
            return false;
        }
        rootEl.setAttribute('data-theme', theme);
        if (persist) {
            try {
                localStorage.setItem(themeStorageKey, theme);
            } catch (e) {
                // Storage unavailable
            }
        }
        document.dispatchEvent(new CustomEvent('maarto:theme-changed', { detail: { theme: theme } }));
        return true;
    }

    // Restore persisted preference if valid
    try {
        const savedTheme = localStorage.getItem(themeStorageKey);
        if (savedTheme && allowedThemes.includes(savedTheme)) {
            rootEl.setAttribute('data-theme', savedTheme);
        }
    } catch (e) {
        // Storage unavailable
    }

    window.MaartoTheme = {
        get: () => rootEl.getAttribute('data-theme'),
        set: (theme) => applyTheme(theme, true),
        reset: () => {
            try {
                localStorage.removeItem(themeStorageKey);
            } catch (e) {}
            applyTheme(allowedThemes[0] || 'light', false);
        },
        available: () => allowedThemes.slice(),
    };
})();

$(function () {
    const $body = $('body');
    const storageKey = 'maarto_sidebar_collapsed';

    // Restore desktop sidebar state
    if (window.innerWidth >= 992 && localStorage.getItem(storageKey) === '1') {
        $body.addClass('sidebar-collapsed');
    }

    // Sidebar toggle
    $('#sidebarToggle').on('click', function () {
        if (window.innerWidth < 992) {
            $body.toggleClass('sidebar-open');
        } else {
            $body.toggleClass('sidebar-collapsed');
            localStorage.setItem(storageKey, $body.hasClass('sidebar-collapsed') ? '1' : '0');
        }
    });

    // Close mobile sidebar on backdrop click
    $('#sidebarBackdrop').on('click', function () {
        $body.removeClass('sidebar-open');
    });

    // Password visibility toggle
    $(document).on('click', '.toggle-password', function () {
        const targetSelector = $(this).data('target');
        const $input = $(targetSelector);
        const $icon = $(this).find('i');
        if ($input.attr('type') === 'password') {
            $input.attr('type', 'text');
            $icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            $input.attr('type', 'password');
            $icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    });

    // Confirmation modal handler (reusable across delete / status / destructive forms)
    $(document).on('click', '[data-confirm-action]', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const actionUrl = $btn.data('confirm-action');
        const method = ($btn.data('confirm-method') || 'DELETE').toUpperCase();
        const title = $btn.data('confirm-title') || 'Confirm Action';
        const message = $btn.data('confirm-message') || 'Are you sure you want to proceed?';
        const btnText = $btn.data('confirm-btn') || 'Confirm';
        const btnClass = $btn.data('confirm-btn-class') || 'btn-danger';

        const $modal = $('#globalConfirmModal');
        $modal.find('.modal-title').text(title);
        $modal.find('.confirm-message').text(message);
        $modal.find('#globalConfirmForm').attr('action', actionUrl);
        $modal.find('#globalConfirmMethod').val(method);
        $modal.find('#globalConfirmSubmit')
            .text(btnText)
            .removeClass('btn-danger btn-primary btn-warning btn-success')
            .addClass(btnClass);

        const modalInstance = bootstrap.Modal.getOrCreateInstance($modal[0]);
        modalInstance.show();
    });

    // Permission Matrix helpers
    $('#selectAllPermissions').on('change', function () {
        const checked = $(this).is(':checked');
        $('.permission-checkbox').prop('checked', checked);
        $('.module-select-all').prop('checked', checked);
    });

    $(document).on('change', '.module-select-all', function () {
        const module = $(this).data('module');
        const checked = $(this).is(':checked');
        $('.permission-checkbox[data-module="' + module + '"]').prop('checked', checked);
        syncSelectAllPermissions();
    });

    $(document).on('change', '.permission-checkbox', function () {
        const module = $(this).data('module');
        const totalInModule = $('.permission-checkbox[data-module="' + module + '"]').length;
        const checkedInModule = $('.permission-checkbox[data-module="' + module + '"]:checked').length;
        $('.module-select-all[data-module="' + module + '"]').prop('checked', totalInModule > 0 && totalInModule === checkedInModule);
        syncSelectAllPermissions();
    });

    function syncSelectAllPermissions() {
        const total = $('.permission-checkbox').length;
        const checked = $('.permission-checkbox:checked').length;
        if ($('#selectAllPermissions').length) {
            $('#selectAllPermissions').prop('checked', total > 0 && total === checked);
        }
        if ($('#selectedPermissionsCount').length) {
            $('#selectedPermissionsCount').text(checked + ' selected');
        }
    }

    // Initialize module toggles on page load
    $('.module-select-all').each(function () {
        const module = $(this).data('module');
        const totalInModule = $('.permission-checkbox[data-module="' + module + '"]').length;
        const checkedInModule = $('.permission-checkbox[data-module="' + module + '"]:checked').length;
        $(this).prop('checked', totalInModule > 0 && totalInModule === checkedInModule);
    });
    syncSelectAllPermissions();

    // Auto-dismiss non-error flash alerts after 5 seconds
    setTimeout(function () {
        $('.alert-auto-dismiss').each(function () {
            const alert = bootstrap.Alert.getOrCreateInstance(this);
            alert.close();
        });
    }, 5000);

    // Initialize Bootstrap tooltips
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        new bootstrap.Tooltip(el);
    });

    // Profile image preview
    $(document).on('change', '.image-preview-input', function () {
        const target = $(this).data('preview-target');
        const file = this.files && this.files[0];
        if (file && target) {
            const reader = new FileReader();
            reader.onload = function (e) {
                $(target).attr('src', e.target.result);
            };
            reader.readAsDataURL(file);
        }
    });

    // Subtle submit loading state (prevents accidental double submissions)
    $(document).on('submit', 'form', function () {
        const $form = $(this);
        if (($form.attr('method') || 'GET').toUpperCase() === 'GET') {
            return;
        }
        const $submitBtn = $form.find('button[type="submit"]:not(.no-loading)').first();
        if ($submitBtn.length && !$submitBtn.prop('disabled')) {
            $submitBtn.prop('disabled', true);
            $submitBtn.prepend('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>');
        }
    });

    // Subtle reveal animation for public sections (respects prefers-reduced-motion)
    const revealEls = document.querySelectorAll('.reveal-fade');
    if (revealEls.length) {
        if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            const obs = new IntersectionObserver((entries, observer) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12 });
            revealEls.forEach((el) => obs.observe(el));
        } else {
            revealEls.forEach((el) => el.classList.add('is-visible'));
        }
    }

    // Global Search Autocomplete (legacy navbar only — redesigned header uses maarto-header.js)
    const $searchInput = $('#globalSearchInput');
    const $searchMenu = $('#globalSearchResults');
    if ($searchInput.length && $searchMenu.length && !$searchInput.closest('[data-maarto-header]').length) {
        let searchTimer = null;
        $searchInput.on('input', function () {
            clearTimeout(searchTimer);
            const q = $(this).val().trim();
            if (q.length < 2) {
                $searchMenu.removeClass('show').empty();
                return;
            }
            const url = $searchInput.data('autocomplete-url');
            searchTimer = setTimeout(function () {
                $.getJSON(url, { q: q }).done(function (data) {
                    $searchMenu.empty();
                    const results = (data && data.results) || [];
                    if (!results.length) {
                        $searchMenu.append('<div class="dropdown-item-text small text-muted">No matching results.</div>');
                    } else {
                        results.forEach(function (item) {
                            const $link = $('<a class="dropdown-item d-flex justify-content-between align-items-center small"></a>')
                                .attr('href', item.url);
                            const $left = $('<span></span>')
                                .append($('<span class="badge badge-soft-primary me-2"></span>').text(item.type))
                                .append($('<span class="fw-medium"></span>').text(item.label));
                            $link.append($left);
                            if (item.meta) {
                                $link.append($('<span class="text-muted ms-2"></span>').text(item.meta));
                            }
                            $searchMenu.append($link);
                        });
                    }
                    $searchMenu.addClass('show');
                });
            }, 250);
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('#globalSearchInput, #globalSearchResults').length) {
                $searchMenu.removeClass('show');
            }
        });
    }
});
