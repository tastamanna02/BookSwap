/**
 * Ratings & Reviews Script (assets/js/review.js)
 *
 * Handles inline [data-review-form] submissions on swaps.php / offers.php and
 * admin [data-delete-review] moderation on admin.php without innerHTML.
 */
(function () {
    'use strict';

    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('form[data-review-form]');
        if (!form) {
            return;
        }
        event.preventDefault();

        const sourceType = form.getAttribute('data-source-type') || '';
        const sourceId = Number(form.getAttribute('data-source-id') || '0');
        const ratingEl = form.querySelector('[name="rating"]');
        const commentEl = form.querySelector('[name="comment"]');
        const submitBtn = form.querySelector('button[type="submit"]');

        const rating = Number(ratingEl ? ratingEl.value : '0');
        const comment = commentEl ? commentEl.value.trim().slice(0, 300) : '';

        if (!sourceType || sourceId <= 0 || rating < 1 || rating > 5) {
            showAlert('Please select a rating between 1 and 5 stars.', 'warning');
            if (ratingEl) {
                ratingEl.focus();
            }
            return;
        }

        setLoading(submitBtn, true);

        const result = await api('api/review.php', {
            method: 'POST',
            data: {
                action: 'create',
                source_type: sourceType,
                source_id: sourceId,
                rating: rating,
                comment: comment,
            },
        });

        if (result && result.ok) {
            const doneNote = document.createElement('div');
            doneNote.className = 'small text-success fw-semibold mt-2';
            doneNote.textContent = 'You rated ' + rating + ' ' + (rating === 1 ? 'star' : 'stars');
            form.replaceWith(doneNote);
            showAlert(result.message || 'Review submitted!', 'success');
        } else {
            setLoading(submitBtn, false);
            showAlert((result && result.message) || 'Could not submit review.', 'danger');
        }
    });

    document.addEventListener('click', async function (event) {
        const btn = event.target.closest('[data-delete-review]');
        if (!btn) {
            return;
        }

        const reviewId = Number(btn.getAttribute('data-delete-review') || '0');
        if (reviewId <= 0) {
            return;
        }

        if (!window.confirm('Delete this review?')) {
            return;
        }

        setLoading(btn, true);

        const result = await api('api/review.php', {
            method: 'POST',
            data: { action: 'delete', id: reviewId },
        });

        if (result && result.ok) {
            const rowId = (btn.getAttribute('data-row') || '').replace(/^#/, '');
            if (rowId !== '') {
                const rowEl = document.getElementById(rowId);
                if (rowEl) {
                    rowEl.remove();
                }
            }
            showAlert(result.message || 'Review deleted.', 'success');
        } else {
            setLoading(btn, false);
            showAlert((result && result.message) || 'Could not delete review.', 'danger');
        }
    });
})();
