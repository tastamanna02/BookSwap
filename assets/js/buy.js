/**
 * Book Detail Buy / Offer Script (assets/js/buy.js)
 *
 * Submits #buy-form via Fetch POST to api/offer.php with { action: 'create',
 * book_id, amount, message }, validates bargaining amounts client-side,
 * shows loading spinner + Bootstrap alert, and redirects to offers.php.
 */
(function () {
    'use strict';

    const buyForm = document.getElementById('buy-form');
    if (!buyForm) {
        return;
    }

    const amountInput = document.getElementById('offer-amount');
    const messageInput = document.getElementById('offer-message');
    const countEl = document.getElementById('offer-message-count');
    const submitBtn = document.getElementById('buy-submit-btn');
    const alertBox = document.getElementById('buy-form-alert');
    const toggleOfferBtn = document.getElementById('toggle-offer-btn');
    const bargainPanel = document.getElementById('bargain-offer-panel');

    if (toggleOfferBtn && bargainPanel) {
        toggleOfferBtn.addEventListener('click', function () {
            bargainPanel.classList.remove('d-none');
            toggleOfferBtn.classList.add('d-none');
            if (amountInput) {
                amountInput.focus();
            }
        });
    }

    if (messageInput && countEl) {
        const updateCounter = function () {
            countEl.textContent = messageInput.value.length + ' / 500';
        };
        updateCounter();
        messageInput.addEventListener('input', updateCounter);
    }

    buyForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        BookSwap.hideAlert(alertBox);

        const bookId = Number(buyForm.getAttribute('data-book-id') || '0');
        const priceType = buyForm.getAttribute('data-price-type') || 'fixed';
        const askingPrice = Number(buyForm.getAttribute('data-asking-price') || '0');
        const askingLabel = buyForm.getAttribute('data-asking-label') || String(askingPrice);

        let amountToSend = askingPrice;
        let messageToSend = '';

        if (priceType === 'bargaining') {
            const rawVal = amountInput ? amountInput.value.trim() : '';
            const numVal = Number(rawVal);

            if (
                rawVal === ''
                || (amountInput && amountInput.validity && amountInput.validity.badInput)
                || !/^\d+(?:\.\d{1,2})?$/.test(rawVal)
                || !Number.isFinite(numVal)
                || numVal < 1
                || numVal > askingPrice
            ) {
                BookSwap.showAlert(alertBox, 'Offer must be between 1 and ' + askingLabel, 'warning');
                if (amountInput) {
                    amountInput.focus();
                }
                return;
            }

            amountToSend = rawVal;
            messageToSend = messageInput ? messageInput.value.trim().slice(0, 500) : '';
        }

        setLoading(submitBtn, true);

        const result = await api('api/offer.php', {
            method: 'POST',
            data: {
                action: 'create',
                book_id: bookId,
                amount: amountToSend,
                message: messageToSend,
            },
        });

        if (result && result.ok) {
            const msg = result.message || 'Offer sent!';
            showAlert(msg, 'success');
            BookSwap.showAlert(alertBox, msg, 'success');
            setTimeout(function () {
                window.location.href = buildUrl('offers.php');
            }, 1000);
        } else {
            setLoading(submitBtn, false);
            const errMsg = (result && result.message) || 'Something went wrong, try again.';
            showAlert(errMsg, 'danger');
            BookSwap.showAlert(alertBox, errMsg, 'danger');
        }
    });
})();
