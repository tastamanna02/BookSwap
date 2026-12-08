/**
 * Book Detail Swap Proposal Script (assets/js/book.js)
 *
 * Submits #swap-form via Fetch POST to api/swap.php with { action: 'request',
 * requested_book_id, offered_book_id }, shows a loading button, displays the
 * response alert, and redirects to swaps.php after ~1 second on success.
 */
(function () {
    'use strict';

    // Thumbnail gallery switcher on book.php (no page reload)
    const mainCover = document.getElementById('book-main-cover');
    const thumbStrip = document.getElementById('book-thumb-strip');
    if (mainCover && thumbStrip) {
        thumbStrip.addEventListener('click', function (event) {
            const btn = event.target.closest('.js-book-thumb');
            if (!btn) {
                return;
            }
            const nextSrc = btn.getAttribute('data-full-src') || '';
            if (nextSrc !== '') {
                mainCover.src = nextSrc;
                thumbStrip.querySelectorAll('.js-book-thumb').forEach(function (other) {
                    const isActive = (other === btn);
                    other.classList.toggle('border-2', isActive);
                    other.classList.toggle('border-primary', isActive);
                    other.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                });
            }
        });
    }

    // Cover image lightbox modal on book.php
    const zoomBtn = document.getElementById('book-cover-zoom-btn');
    const coverModalEl = document.getElementById('bookCoverModal');
    const lightboxImg = document.getElementById('book-lightbox-img');
    if (zoomBtn && mainCover && coverModalEl && lightboxImg) {
        zoomBtn.addEventListener('click', function () {
            lightboxImg.src = mainCover.src;
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(coverModalEl).show();
            }
        });
    }

    const swapForm = document.getElementById('swap-form');
    if (!swapForm) {
        return;
    }

    const offeredSelect = document.getElementById('offered_book_id');
    const submitBtn = swapForm.querySelector('button[type="submit"]');
    const alertBox = document.getElementById('swap-form-alert');

    swapForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        BookSwap.hideAlert(alertBox);

        const requestedBookId = Number(swapForm.getAttribute('data-book-id') || '0');
        const offeredBookId = Number(offeredSelect ? offeredSelect.value : '0');

        if (offeredBookId <= 0) {
            BookSwap.showAlert(alertBox, 'Please choose one of your available books to offer.', 'warning');
            if (offeredSelect) offeredSelect.focus();
            return;
        }

        setLoading(submitBtn, true);

        const result = await api('api/swap.php', {
            method: 'POST',
            data: {
                action: 'request',
                requested_book_id: requestedBookId,
                offered_book_id: offeredBookId,
            },
        });

        if (result && result.ok) {
            const msg = result.message || 'Swap request sent!';
            showAlert(msg, 'success');
            BookSwap.showAlert(alertBox, msg, 'success');
            setTimeout(function () {
                window.location.href = buildUrl('swaps.php');
            }, 1000);
        } else {
            setLoading(submitBtn, false);
            const errMsg = (result && result.message) || 'Something went wrong, try again.';
            showAlert(errMsg, 'danger');
            BookSwap.showAlert(alertBox, errMsg, 'danger');
        }
    });
})();
