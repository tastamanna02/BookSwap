/**
 * Offers Page Script (assets/js/offers.js)
 *
 * Persists selected nav-pill tab in URL hash, displays post-reload alerts,
 * opens Bootstrap confirm/counter modals for [data-offer][data-do] actions,
 * calls api/offer.php via Fetch, and handles [data-copy-text] clipboard copy.
 */
(function () {
    'use strict';

    const FLASH_KEY = 'bookswap_offer_flash';

    function activateTabFromHash() {
        const rawHash = (window.location.hash || '').replace(/^#/, '');
        if (!rawHash) {
            return;
        }
        const tabBtn = document.querySelector('#offers-tabs [data-tab-hash="' + CSS.escape(rawHash) + '"]');
        if (tabBtn && window.bootstrap && window.bootstrap.Tab) {
            window.bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const pendingMsg = window.sessionStorage.getItem(FLASH_KEY);
        if (pendingMsg) {
            window.sessionStorage.removeItem(FLASH_KEY);
            showAlert(pendingMsg, 'success');
        }

        activateTabFromHash();

        document.querySelectorAll('#offers-tabs [data-tab-hash]').forEach(function (tabEl) {
            tabEl.addEventListener('shown.bs.tab', function () {
                const hash = tabEl.getAttribute('data-tab-hash');
                if (hash) {
                    window.history.replaceState(null, '', '#' + hash);
                }
            });
        });
    });

    const confirmModalEl = document.getElementById('confirmOfferModal');
    const confirmBodyEl = document.getElementById('confirmOfferModalBody');
    const confirmSubmitBtn = document.getElementById('confirmOfferSubmitBtn');

    const counterModalEl = document.getElementById('counterOfferModal');
    const counterForm = document.getElementById('counterOfferForm');
    const counterInput = document.getElementById('counterAmountInput');
    const counterHelp = document.getElementById('counterAmountHelp');
    const counterAlert = document.getElementById('counterOfferAlert');
    const counterSubmitBtn = document.getElementById('counterOfferSubmitBtn');

    let pendingAction = null;
    let counterState = null;

    async function submitOfferAction(payload, triggerBtn, modalInstance) {
        setLoading(triggerBtn, true);

        const result = await api('api/offer.php', {
            method: 'POST',
            data: payload,
        });

        if (result && result.ok) {
            if (modalInstance) {
                modalInstance.hide();
            }
            window.sessionStorage.setItem(FLASH_KEY, result.message || 'Offer updated.');
            window.location.reload();
        } else {
            setLoading(triggerBtn, false);
            const errMsg = (result && result.message) || 'Something went wrong, try again.';
            if (payload.action === 'counter' && counterAlert) {
                BookSwap.showAlert(counterAlert, errMsg, 'danger');
            } else {
                if (modalInstance) {
                    modalInstance.hide();
                }
                showAlert(errMsg, 'danger');
            }
        }
    }

    if (confirmSubmitBtn && confirmModalEl) {
        confirmSubmitBtn.addEventListener('click', function () {
            if (!pendingAction) {
                return;
            }
            const modal = window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(confirmModalEl) : null;
            submitOfferAction(pendingAction, confirmSubmitBtn, modal);
        });
    }

    if (counterForm && counterModalEl) {
        counterForm.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!counterState) {
                return;
            }

            BookSwap.hideAlert(counterAlert);
            const raw = counterInput ? counterInput.value.trim() : '';
            const val = Number(raw);

            if (
                raw === ''
                || (counterInput && counterInput.validity && counterInput.validity.badInput)
                || !/^\d+(?:\.\d{1,2})?$/.test(raw)
                || !Number.isFinite(val)
                || val < counterState.min
                || val > counterState.max
            ) {
                BookSwap.showAlert(
                    counterAlert,
                    'Counter offer must be between Tk ' + counterState.minLabel + ' and Tk ' + counterState.maxLabel + '.',
                    'warning'
                );
                if (counterInput) {
                    counterInput.focus();
                }
                return;
            }

            const modal = window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(counterModalEl) : null;
            submitOfferAction(
                { offer_id: counterState.offerId, action: 'counter', amount: raw },
                counterSubmitBtn,
                modal
            );
        });
    }

    document.addEventListener('click', function (event) {
        const btn = event.target.closest('[data-offer][data-do]');
        if (!btn) {
            return;
        }

        const offerId = Number(btn.getAttribute('data-offer') || '0');
        const action = btn.getAttribute('data-do') || '';
        if (offerId <= 0 || !action) {
            return;
        }

        if (action === 'counter' && counterModalEl && counterInput) {
            const minVal = Number(btn.getAttribute('data-min') || '1');
            const maxVal = Number(btn.getAttribute('data-max') || '1');
            const minLabel = btn.getAttribute('data-min-label') || String(minVal);
            const maxLabel = btn.getAttribute('data-max-label') || String(maxVal);

            counterState = { offerId: offerId, min: minVal, max: maxVal, minLabel: minLabel, maxLabel: maxLabel };
            BookSwap.hideAlert(counterAlert);
            counterInput.min = String(minVal);
            counterInput.max = String(maxVal);
            counterInput.value = '';
            if (counterHelp) {
                counterHelp.textContent = 'Enter an amount between Tk ' + minLabel + ' and Tk ' + maxLabel + '.';
            }

            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(counterModalEl).show();
            }
            return;
        }

        const ask = btn.getAttribute('data-ask') || 'Proceed with this action?';
        if (confirmModalEl && confirmBodyEl && window.bootstrap && window.bootstrap.Modal) {
            pendingAction = { offer_id: offerId, action: action };
            confirmBodyEl.textContent = ask;
            window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
        } else {
            submitOfferAction({ offer_id: offerId, action: action }, btn, null);
        }
    });

    document.addEventListener('click', async function (event) {
        const copyBtn = event.target.closest('[data-copy-text]');
        if (!copyBtn) {
            return;
        }

        const text = copyBtn.getAttribute('data-copy-text') || '';
        if (!text) {
            return;
        }

        const resetLabel = copyBtn.getAttribute('data-default-label') || copyBtn.textContent.trim() || 'Copy';
        copyBtn.setAttribute('data-default-label', resetLabel);

        let copied = false;
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            try {
                await navigator.clipboard.writeText(text);
                copied = true;
            } catch (err) {
                copied = false;
            }
        }

        if (!copied) {
            const temp = document.createElement('textarea');
            temp.value = text;
            temp.setAttribute('readonly', '');
            temp.style.position = 'fixed';
            temp.style.opacity = '0';
            document.body.appendChild(temp);
            temp.select();
            try {
                copied = document.execCommand('copy');
            } catch (err) {
                copied = false;
            }
            document.body.removeChild(temp);
        }

        if (copied) {
            copyBtn.textContent = 'Copied!';
            setTimeout(function () {
                copyBtn.textContent = resetLabel;
            }, 1500);
        } else {
            showAlert('Could not copy contact details automatically.', 'warning');
        }
    });
})();
