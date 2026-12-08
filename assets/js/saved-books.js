/**
 * Saved Books Page Script (assets/js/saved-books.js)
 *
 * Removes a saved book card via POST api/saved.php without reloading the page.
 */
(function () {
    'use strict';

    const gridEl = document.getElementById('saved-grid');
    const emptyEl = document.getElementById('saved-empty-state');
    const countBadge = document.getElementById('saved-count-badge');

    if (!gridEl) {
        return;
    }

    gridEl.addEventListener('click', async function (event) {
        const btn = event.target.closest('[data-unsave-book-id]');
        if (!btn || btn.disabled) {
            return;
        }

        const bookId = Number(btn.getAttribute('data-unsave-book-id') || '0');
        if (bookId <= 0) {
            return;
        }

        btn.disabled = true;
        try {
            const result = await api('api/saved.php', {
                method: 'POST',
                data: { book_id: bookId },
            });
            if (result && result.ok && result.saved === false) {
                const card = gridEl.querySelector('[data-saved-card="' + bookId + '"]');
                if (card) {
                    card.remove();
                }
                const remaining = gridEl.querySelectorAll('[data-saved-card]').length;
                if (countBadge) {
                    countBadge.textContent = String(remaining);
                }
                if (remaining === 0) {
                    gridEl.classList.add('d-none');
                    if (emptyEl) {
                        emptyEl.classList.remove('d-none');
                    }
                }
                if (typeof showToast === 'function' && result.message) {
                    showToast(result.message, 'success');
                }
            }
        } catch (err) {
            btn.disabled = false;
            if (typeof showToast === 'function') {
                showToast((err && err.message) || 'Could not update saved books.', 'danger');
            }
        }
    });
})();
