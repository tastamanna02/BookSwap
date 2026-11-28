/**
 * Swaps Page Script (swaps.js)
 *
 * Shows any post-reload swap status message saved in sessionStorage, and
 * handles [data-swap][data-do] action buttons via Fetch POST to api/swap.php.
 */
(function () {
    'use strict';

    const FLASH_KEY = 'bookswap_swap_flash';

    document.addEventListener('DOMContentLoaded', function () {
        const pendingMsg = window.sessionStorage.getItem(FLASH_KEY);
        if (pendingMsg) {
            window.sessionStorage.removeItem(FLASH_KEY);
            showAlert(pendingMsg, 'success');
        }
    });

    document.addEventListener('click', async function (event) {
        const btn = event.target.closest('[data-swap][data-do]');
        if (!btn) {
            return;
        }

        const swapId = Number(btn.getAttribute('data-swap') || '0');
        const action = btn.getAttribute('data-do') || '';
        if (swapId <= 0 || !action) {
            return;
        }

        const ask = btn.getAttribute('data-ask');
        if (ask && !window.confirm(ask)) {
            return;
        }

        setLoading(btn, true);

        const result = await api('api/swap.php', {
            method: 'POST',
            data: { swap_id: swapId, action: action },
        });

        if (result && result.ok) {
            window.sessionStorage.setItem(FLASH_KEY, result.message || 'Swap updated.');
            window.location.reload();
        } else {
            setLoading(btn, false);
            showAlert((result && result.message) || 'Something went wrong, try again.', 'danger');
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
