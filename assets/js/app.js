/**
 * Shared BookSwap Client Script
 *
 * Provides CSRF-protected Fetch API requests, safe DOM alerts (textContent),
 * loading spinner state, automatic .needs-check form validation, and
 * delegated [data-delete-book] deletion handling.
 */
'use strict';

// (1) Read CSRF token and optional BASE_URL from header meta tags
const CSRF = (document.querySelector('meta[name="csrf"]') || {}).content || '';
const BASE_URL = ((document.querySelector('meta[name="base-url"]') || {}).content || '').replace(/\/+$/, '');

function buildUrl(path) {
    const raw = String(path || '');
    if (/^https?:\/\//i.test(raw)) {
        return raw;
    }
    const clean = raw.replace(/^\/+/, '');
    return BASE_URL ? `${BASE_URL}/${clean}` : `/${clean}`;
}

// (2) Fetch JSON wrapper with automatic X-CSRF-Token header and friendly errors
async function api(url, { method = 'GET', data = null } = {}) {
    const upperMethod = String(method || 'GET').toUpperCase();
    const headers = {
        'Accept': 'application/json',
        'X-CSRF-Token': CSRF,
    };

    const options = {
        method: upperMethod,
        headers: headers,
    };

    if (data !== null && data !== undefined && upperMethod !== 'GET') {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(data);
    }

    try {
        const response = await fetch(buildUrl(url), options);
        const parsed = await response.json();
        if (parsed && typeof parsed.ok === 'undefined' && !response.ok) {
            parsed.ok = false;
        }
        return parsed;
    } catch (err) {
        return {
            ok: false,
            message: 'Something went wrong, try again.',
        };
    }
}

// (3) Reusable non-blocking Toast/Snackbar + #alerts banner (textContent only)
function showToast(message, type = 'info') {
    const container = document.getElementById('toast-container');
    if (!container) {
        return;
    }

    const safeType = ['success', 'danger', 'warning', 'info'].includes(type) ? type : 'info';
    const toastEl = document.createElement('div');
    toastEl.className = `toast align-items-center text-bg-${safeType} border-0`;
    toastEl.setAttribute('role', 'status');
    toastEl.setAttribute('aria-live', 'polite');
    toastEl.setAttribute('aria-atomic', 'true');

    const row = document.createElement('div');
    row.className = 'd-flex';

    const body = document.createElement('div');
    body.className = 'toast-body';
    body.textContent = String(message || 'Something went wrong, try again.');

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn-close btn-close-white me-2 m-auto';
    closeBtn.setAttribute('data-bs-dismiss', 'toast');
    closeBtn.setAttribute('aria-label', 'Close');

    row.appendChild(body);
    row.appendChild(closeBtn);
    toastEl.appendChild(row);
    container.appendChild(toastEl);

    if (window.bootstrap && window.bootstrap.Toast) {
        const instance = window.bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3500 });
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
        instance.show();
    } else {
        setTimeout(() => toastEl.remove(), 3500);
    }
}

function showAlert(message, type = 'info') {
    showToast(message, type);
    const container = document.getElementById('alerts');
    if (!container) {
        return;
    }

    const safeType = ['success', 'danger', 'warning', 'info'].includes(type) ? type : 'danger';
    const box = document.createElement('div');
    box.className = `alert alert-${safeType} alert-dismissible fade show`;
    box.setAttribute('role', 'alert');

    const msgSpan = document.createElement('span');
    msgSpan.textContent = String(message || 'Something went wrong, try again.');

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn-close';
    closeBtn.setAttribute('data-bs-dismiss', 'alert');
    closeBtn.setAttribute('aria-label', 'Close');

    box.appendChild(msgSpan);
    box.appendChild(closeBtn);
    container.replaceChildren(box);
}

// (4) Toggle a loading spinner + "Working..." label on a button without innerHTML
const savedButtonNodes = new WeakMap();

function setLoading(button, on) {
    if (!button) {
        return;
    }

    if (on) {
        if (!savedButtonNodes.has(button)) {
            savedButtonNodes.set(button, Array.from(button.childNodes).map((n) => n.cloneNode(true)));
        }
        button.disabled = true;

        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm me-1';
        spinner.setAttribute('role', 'status');
        spinner.setAttribute('aria-hidden', 'true');

        const label = document.createTextNode('Working...');
        button.replaceChildren(spinner, label);
        return;
    }

    button.disabled = false;
    const original = savedButtonNodes.get(button);
    if (original) {
        button.replaceChildren(...original);
        savedButtonNodes.delete(button);
    }
}

// (5) Automatic client-side validation for every form.needs-check
(function initNeedsCheckForms() {
    function getFieldLabel(field) {
        if (field.id) {
            const lbl = document.querySelector(`label[for="${CSS.escape(field.id)}"]`);
            if (lbl) {
                const clone = lbl.cloneNode(true);
                clone.querySelectorAll('span, small').forEach((el) => el.remove());
                const text = clone.textContent.replace(/[*:\s]+$/g, '').trim();
                if (text) {
                    return text;
                }
            }
        }
        return field.name ? field.name.replace(/[_-]+/g, ' ') : 'This field';
    }

    function getFeedbackEl(field) {
        const wrapper = field.parentElement;
        return wrapper ? wrapper.querySelector('.invalid-feedback') : null;
    }

    function validateField(field) {
        if (field.disabled || ['hidden', 'submit', 'button', 'reset'].includes(field.type)) {
            return true;
        }

        const label = getFieldLabel(field);
        const value = field.value;
        const trimmed = value.trim();
        let errorMsg = '';

        // Required check
        if (field.hasAttribute('required')) {
            if (field.type === 'checkbox' || field.type === 'radio') {
                if (!field.checked) {
                    errorMsg = `${label} is required.`;
                }
            } else if (field.type === 'file') {
                if (!field.files || field.files.length === 0) {
                    errorMsg = `${label} can't be empty.`;
                }
            } else if (trimmed === '') {
                errorMsg = `${label} can't be empty.`;
            }
        }

        // Email format check
        if (!errorMsg && field.type === 'email' && trimmed !== '') {
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                errorMsg = 'Please enter a valid email address.';
            }
        }

        // Minimum length check
        if (!errorMsg && field.hasAttribute('minlength') && value !== '') {
            const min = Number(field.getAttribute('minlength'));
            if (Number.isFinite(min) && value.length < min) {
                errorMsg = `${label} must be at least ${min} characters.`;
            }
        }

        // Password / field match check via data-match
        if (!errorMsg && field.hasAttribute('data-match')) {
            const selector = (field.getAttribute('data-match') || '').trim();
            if (selector !== '') {
                const target = document.querySelector(selector.startsWith('#') ? selector : `#${selector}`);
                if (target && value !== target.value) {
                    errorMsg = 'Passwords do not match.';
                }
            }
        }

        // File type & max size check via data-max-mb
        if (!errorMsg && field.type === 'file' && field.files && field.files.length > 0) {
            const file = field.files[0];
            const acceptAttr = field.getAttribute('accept') || 'image/jpeg,image/png,image/webp';
            const allowedTypes = acceptAttr.split(',').map((t) => t.trim()).filter(Boolean);

            if (allowedTypes.length > 0 && !allowedTypes.includes(file.type)) {
                errorMsg = `${label} must be a JPG, PNG, or WebP image.`;
            } else {
                const maxMb = Number(field.getAttribute('data-max-mb') || '2');
                if (Number.isFinite(maxMb) && file.size > maxMb * 1024 * 1024) {
                    errorMsg = `${label} must be ${maxMb} MB or smaller.`;
                }
            }
        }

        // Optional numeric / price check (must be > 0, at most 2 decimals, max 9999999.99 if filled)
        if (!errorMsg && (field.type === 'number' || field.name === 'price')) {
            if (field.validity && field.validity.badInput) {
                errorMsg = 'Price must be greater than 0';
            } else if (trimmed !== '') {
                const numericVal = Number(trimmed);
                if (!/^-?(?:\d+(?:\.\d+)?|\.\d+)$/.test(trimmed) || !Number.isFinite(numericVal) || numericVal <= 0) {
                    errorMsg = 'Price must be greater than 0';
                } else if (/\.(\d+)$/.test(trimmed) && trimmed.split('.')[1].length > 2) {
                    errorMsg = 'Price can have at most 2 decimal places.';
                } else if (numericVal > 9999999.99) {
                    errorMsg = 'Price cannot exceed 9999999.99.';
                }
            }
        }

        const feedback = getFeedbackEl(field);
        if (feedback) {
            feedback.textContent = errorMsg;
        }
        field.classList.toggle('is-invalid', errorMsg !== '');

        return errorMsg === '';
    }

    document.addEventListener('DOMContentLoaded', () => {
        const forms = document.querySelectorAll('form.needs-check');
        forms.forEach((form) => {
            const fields = Array.from(form.querySelectorAll('input, select, textarea'));

            fields.forEach((field) => {
                field.addEventListener('blur', () => {
                    validateField(field);
                });

                if (field.tagName === 'SELECT' || field.type === 'file') {
                    field.addEventListener('change', () => {
                        validateField(field);
                    });
                }

                if (field.type === 'number') {
                    field.addEventListener('input', () => {
                        if (field.classList.contains('is-invalid')) {
                            validateField(field);
                        }
                    });
                }

                // Re-validate dependent data-match fields when the source password changes
                if (field.id) {
                    field.addEventListener('input', () => {
                        const dependents = form.querySelectorAll(`[data-match="#${CSS.escape(field.id)}"], [data-match="${CSS.escape(field.id)}"]`);
                        dependents.forEach((dep) => {
                            if (dep.value !== '' || dep.classList.contains('is-invalid')) {
                                validateField(dep);
                            }
                        });
                    });
                }
            });

            form.addEventListener('submit', (event) => {
                let firstBad = null;
                fields.forEach((field) => {
                    const valid = validateField(field);
                    if (!valid && firstBad === null) {
                        firstBad = field;
                    }
                });

                if (firstBad !== null) {
                    event.preventDefault();
                    event.stopPropagation();
                    firstBad.focus();
                    return;
                }

                const submitBtn = event.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitBtn && submitBtn.tagName === 'BUTTON') {
                    // Defer disabling until after browser builds the POST body (keeps button name/value)
                    setTimeout(() => setLoading(submitBtn, true), 0);
                }
            });
        });
    });
})();

// (5b) Enable or disable Price type radios based on whether Price has input
(function initBookPriceForm() {
    document.addEventListener('DOMContentLoaded', () => {
        const priceInput = document.getElementById('price');
        const typeRadios = document.querySelectorAll('input[name="price_type"]');
        if (!priceInput || typeRadios.length === 0 || priceInput.hasAttribute('data-locked')) {
            return;
        }

        function syncPriceTypeState() {
            const hasPrice = priceInput.value.trim() !== '' || Boolean(priceInput.validity && priceInput.validity.badInput);
            typeRadios.forEach((radio) => {
                radio.disabled = !hasPrice;
            });

            if (!hasPrice) {
                const fixedRadio = document.getElementById('price_type_fixed');
                if (fixedRadio) {
                    fixedRadio.checked = true;
                }
            }
        }

        syncPriceTypeState();
        priceInput.addEventListener('input', syncPriceTypeState);
        priceInput.addEventListener('change', syncPriceTypeState);
    });
})();

// (5c) AI listing suggestion button on book-form.php
(function initAiListingSuggest() {
    document.addEventListener('DOMContentLoaded', () => {
        const aiBtn = document.getElementById('ai-suggest-btn');
        const titleInput = document.getElementById('title');
        const authorInput = document.getElementById('author');
        const conditionSelect = document.getElementById('book_condition');
        const categorySelect = document.getElementById('category_id');
        const descInput = document.getElementById('description');
        const aiNote = document.getElementById('ai-suggest-note');

        if (!aiBtn || !titleInput || !authorInput || !descInput) {
            return;
        }

        let isRequesting = false;

        function syncAiButtonState() {
            if (isRequesting) {
                return;
            }
            const hasTitle = titleInput.value.trim() !== '';
            const hasAuthor = authorInput.value.trim() !== '';
            aiBtn.disabled = !(hasTitle && hasAuthor);
        }

        function setAiNote(message, isError = false) {
            if (!aiNote) {
                return;
            }
            if (!message) {
                aiNote.textContent = '';
                aiNote.classList.add('d-none');
                return;
            }
            aiNote.textContent = message;
            aiNote.className = isError ? 'form-text text-danger' : 'form-text text-muted';
        }

        syncAiButtonState();
        titleInput.addEventListener('input', syncAiButtonState);
        titleInput.addEventListener('change', syncAiButtonState);
        authorInput.addEventListener('input', syncAiButtonState);
        authorInput.addEventListener('change', syncAiButtonState);

        aiBtn.addEventListener('click', async () => {
            const title = titleInput.value.trim();
            const author = authorInput.value.trim();
            if (title === '' || author === '' || isRequesting) {
                return;
            }

            isRequesting = true;
            setAiNote('');
            setLoading(aiBtn, true);

            const result = await api('api/ai-listing.php', {
                method: 'POST',
                data: {
                    title: title,
                    author: author,
                    condition: conditionSelect ? conditionSelect.value : 'good',
                },
            });

            isRequesting = false;
            setLoading(aiBtn, false);
            syncAiButtonState();

            if (result && result.ok) {
                if (typeof result.description === 'string' && result.description !== '') {
                    descInput.value = result.description;
                    descInput.classList.remove('is-invalid');
                }
                if (categorySelect && result.category_id !== null && typeof result.category_id !== 'undefined') {
                    const targetVal = String(result.category_id);
                    const hasOption = Array.from(categorySelect.options).some((opt) => opt.value === targetVal);
                    if (hasOption) {
                        categorySelect.value = targetVal;
                        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }
                setAiNote('AI-generated, please check');
            } else {
                const errMsg = (result && result.message && result.message.includes('limit'))
                    ? result.message
                    : 'AI is unavailable, please fill it in manually.';
                setAiNote(errMsg, true);
                showAlert(errMsg, 'danger');
            }
        });
    });
})();

// (6) Delegated click handler for [data-delete-book] buttons
document.addEventListener('click', async (event) => {
    const btn = event.target.closest('[data-delete-book]');
    if (!btn) {
        return;
    }

    const bookId = Number(btn.getAttribute('data-delete-book') || '0');
    if (bookId <= 0) {
        return;
    }

    if (!window.confirm('Are you sure you want to delete this book?')) {
        return;
    }

    setLoading(btn, true);

    const result = await api('api/book_delete.php', {
        method: 'POST',
        data: { id: bookId },
    });

    if (result && result.ok) {
        const rowId = (btn.getAttribute('data-row') || '').replace(/^#/, '');
        if (rowId !== '') {
            const rowEl = document.getElementById(rowId);
            if (rowEl) {
                rowEl.remove();
            }
        }

        const myBooksContainer = document.getElementById('my-books-container');
        const myBooksTbody = document.getElementById('my-books-tbody');
        if (myBooksContainer && myBooksTbody && myBooksTbody.querySelectorAll('tr').length === 0) {
            const emptyBox = BookSwap.createEl('div', 'card border-0 shadow-sm p-5 text-center text-muted');
            emptyBox.appendChild(BookSwap.createEl('h2', 'h5 text-dark mb-2', 'No books listed yet'));
            emptyBox.appendChild(BookSwap.createEl('p', 'mb-3', 'Share a textbook or novel you have finished so other students can propose a swap.'));
            const btnWrap = document.createElement('div');
            const addBtn = BookSwap.createEl('a', 'btn btn-primary btn-sm', 'Add Your First Book');
            addBtn.href = buildUrl('book-form.php');
            btnWrap.appendChild(addBtn);
            emptyBox.appendChild(btnWrap);
            myBooksContainer.replaceChildren(emptyBox);
        }

        // Show an empty-state row in the Admin recent books table if all rows were removed.
        const adminRecentTbody = document.getElementById('admin-recent-tbody');
        if (adminRecentTbody && adminRecentTbody.querySelectorAll('tr').length === 0) {
            const emptyRow = document.createElement('tr');
            emptyRow.id = 'admin-recent-empty';
            const emptyCell = BookSwap.createEl('td', 'text-center text-muted py-3', 'No books listed yet.');
            emptyCell.colSpan = 6;
            emptyRow.appendChild(emptyCell);
            adminRecentTbody.appendChild(emptyRow);
        }

        showAlert(result.message || 'Book deleted successfully.', 'success');
    } else {
        setLoading(btn, false);
        showAlert((result && result.message) || 'Something went wrong, try again.', 'danger');
    }
});

// Compatibility helpers used by page-specific scripts (book.js, browse.js, swaps.js)
window.BookSwap = {
    apiUrl: buildUrl,
    showToast: showToast,
    fetchJson: function (path, options) {
        const opts = options || {};
        return api(path, {
            method: opts.method || 'GET',
            data: typeof opts.body !== 'undefined' ? opts.body : null,
        });
    },
    createEl: function (tag, className, text) {
        const el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        if (typeof text !== 'undefined' && text !== null) {
            el.textContent = String(text);
        }
        return el;
    },
    showAlert: function (target, message, type) {
        if (target === 'alerts') {
            showAlert(message, type);
            return;
        }
        const el = typeof target === 'string' ? document.getElementById(target) : target;
        if (!el) {
            return;
        }
        const safeType = ['success', 'danger', 'warning', 'info'].includes(type) ? type : 'danger';
        el.className = `alert alert-${safeType}`;
        el.replaceChildren(document.createTextNode(String(message || 'Something went wrong, try again.')));
        el.classList.remove('d-none');
    },
    hideAlert: function (target) {
        const el = typeof target === 'string' ? document.getElementById(target) : target;
        if (!el) {
            return;
        }
        el.replaceChildren();
        if (el.id !== 'alerts') {
            el.classList.add('d-none');
        }
    },
    statusBadgeClass: function (status) {
        switch (status) {
            case 'available':
            case 'completed':
                return 'bg-success';
            case 'accepted':
                return 'bg-primary';
            case 'pending':
            case 'reserved':
                return 'bg-warning text-dark';
            case 'declined':
                return 'bg-danger';
            default:
                return 'bg-secondary';
        }
    },

    /**
     * Render a standardized empty-state card (icon + heading + text + CTA) safely without innerHTML.
     */
    renderEmptyState: function (container, opts) {
        if (!container) {
            return;
        }
        const cfg = opts || {};
        const card = document.createElement('div');
        card.className = 'card border-0 shadow-sm p-5 text-center';

        const iconWrap = document.createElement('div');
        iconWrap.className = 'empty-state-icon mx-auto mb-3';
        const svgNS = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('width', '28');
        svg.setAttribute('height', '28');
        svg.setAttribute('viewBox', '0 0 16 16');
        svg.setAttribute('fill', 'currentColor');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(svgNS, 'path');
        path.setAttribute(
            'd',
            cfg.iconPath || 'M1 2.828c.885-.37 2.154-.769 3.388-.893 1.33-.134 2.458.063 3.112.752v9.746c-.935-.53-2.12-.603-3.213-.493-1.18.12-2.37.461-3.287.811V2.828zm7.5-.141c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492V2.687z'
        );
        svg.appendChild(path);
        iconWrap.appendChild(svg);
        card.appendChild(iconWrap);

        const heading = document.createElement('h2');
        heading.className = 'h5 fw-bold mb-2';
        heading.textContent = String(cfg.title || 'Nothing here yet');
        card.appendChild(heading);

        if (cfg.message) {
            const p = document.createElement('p');
            p.className = 'text-muted mb-3';
            p.textContent = String(cfg.message);
            card.appendChild(p);
        }

        if (cfg.ctaText) {
            const ctaWrap = document.createElement('div');
            if (typeof cfg.onCtaClick === 'function') {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-primary';
                btn.textContent = String(cfg.ctaText);
                btn.addEventListener('click', cfg.onCtaClick);
                ctaWrap.appendChild(btn);
            } else if (cfg.ctaHref) {
                const a = document.createElement('a');
                a.className = 'btn btn-primary';
                a.href = String(cfg.ctaHref);
                a.textContent = String(cfg.ctaText);
                ctaWrap.appendChild(a);
            }
            card.appendChild(ctaWrap);
        }

        container.replaceChildren(card);
    },
};

// (7) Light/dark theme toggle respecting prefers-color-scheme
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('theme-toggle');
    if (!toggleBtn) {
        return;
    }

    function currentTheme() {
        const explicit = document.documentElement.getAttribute('data-bs-theme');
        if (explicit === 'dark' || explicit === 'light') {
            return explicit;
        }
        return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    }

    function syncLabel() {
        toggleBtn.textContent = currentTheme() === 'dark' ? 'Light' : 'Dark';
    }

    syncLabel();
        toggleBtn.addEventListener('click', () => {
        const next = currentTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', next);
        try {
            window.localStorage.setItem('bookswap_theme', next);
        } catch (e) {}
        syncLabel();
    });
});

// (8) Navbar notifications bell polling every 15s (never uses innerHTML)
document.addEventListener('DOMContentLoaded', () => {
    const navWrap = document.getElementById('nav-notifications');
    const badgeEl = document.getElementById('nav-notifications-badge');
    const listEl = document.getElementById('notifications-list');
    const markAllBtn = document.getElementById('notifications-mark-all');
    if (!navWrap || !badgeEl || !listEl) {
        return;
    }

    function updateBadge(unreadCount) {
        const count = Math.max(0, Number(unreadCount) || 0);
        badgeEl.textContent = String(count);
        badgeEl.classList.toggle('d-none', count === 0);
    }

    function renderNotifications(items) {
        listEl.replaceChildren();
        if (!Array.isArray(items) || items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'px-3 py-3 text-muted small text-center';
            empty.textContent = 'No notifications yet.';
            listEl.appendChild(empty);
            return;
        }

        items.forEach((item) => {
            const linkHref = item.link ? buildUrl(String(item.link)) : '#';
            const row = document.createElement('a');
            row.href = linkHref;
            row.className = 'list-group-item list-group-item-action py-2 px-3 small'
                + (item.is_read ? '' : ' fw-semibold bg-light');
            row.setAttribute('data-notif-id', String(item.id));

            const msgEl = document.createElement('div');
            msgEl.textContent = String(item.message || '');
            row.appendChild(msgEl);

            const timeEl = document.createElement('div');
            timeEl.className = 'text-muted mt-1';
            timeEl.style.fontSize = '0.72rem';
            timeEl.textContent = String(item.created_at || '');
            row.appendChild(timeEl);

            row.addEventListener('click', async (event) => {
                const notifId = Number(item.id || 0);
                if (notifId > 0 && !item.is_read) {
                    event.preventDefault();
                    try {
                        await api('api/notifications.php', {
                            method: 'POST',
                            data: { id: notifId },
                        });
                    } catch (e) {}
                    if (linkHref !== '#') {
                        window.location.href = linkHref;
                    }
                }
            });

            listEl.appendChild(row);
        });
    }

    async function loadNotifications() {
        try {
            const res = await api('api/notifications.php', { method: 'GET' });
            if (res && res.ok) {
                updateBadge(res.unread_count);
                renderNotifications(res.notifications || []);
            }
        } catch (err) {
            // Silent on background poll errors
        }
    }

    if (markAllBtn) {
        markAllBtn.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();
            try {
                const res = await api('api/notifications.php', {
                    method: 'POST',
                    data: {},
                });
                if (res && res.ok) {
                    updateBadge(0);
                    loadNotifications();
                }
            } catch (err) {}
        });
    }

    loadNotifications();
    window.setInterval(loadNotifications, 15000);
});
