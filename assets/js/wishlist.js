/**
 * Wishlist checkout interactions using Fetch API (no alert/confirm/innerHTML).
 */
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('checkoutModal');
    const form = document.getElementById('checkout-form');
    if (!modalEl || !form || !window.bootstrap || !window.BookSwap) {
        return;
    }

    const { api, showToast, setLoading } = window.BookSwap;
    const modal = new window.bootstrap.Modal(modalEl);

    const wishlistIdInput = document.getElementById('checkout-wishlist-id');
    const titleEl = document.getElementById('checkout-book-title');
    const amountLabelEl = document.getElementById('checkout-amount-label');
    const methodSelect = document.getElementById('payment_method');
    const manualBox = document.getElementById('manual-payment-box');
    const instructionEl = document.getElementById('manual-payment-instruction');
    const refInput = document.getElementById('payment_reference');
    const refErrorEl = document.getElementById('payment-reference-error');
    const submitBtn = document.getElementById('checkout-submit-btn');

    let currentAmount = '0.00';

    function updatePaymentUI() {
        const method = methodSelect.value;
        const isManual = method === 'bkash_manual' || method === 'nagad_manual';
        manualBox.classList.toggle('d-none', !isManual);
        refInput.required = isManual;

        if (isManual) {
            const provider = method === 'bkash_manual' ? 'bKash' : 'Nagad';
            instructionEl.textContent =
                `Send \u09F3${currentAmount} via ${provider} to 01XXXXXXXXX and enter the Transaction ID below.`;
        } else {
            refInput.value = '';
            refInput.classList.remove('is-invalid');
            refErrorEl.textContent = '';
        }
    }

    document.querySelectorAll('.js-open-checkout').forEach((btn) => {
        btn.addEventListener('click', () => {
            wishlistIdInput.value = btn.dataset.wishlistId || '';
            titleEl.textContent = btn.dataset.bookTitle || '';
            currentAmount = btn.dataset.amount || '0.00';
            amountLabelEl.textContent = `\u09F3${currentAmount}`;
            methodSelect.value = 'cash_on_meetup';
            refInput.value = '';
            refInput.classList.remove('is-invalid');
            refErrorEl.textContent = '';
            updatePaymentUI();
            modal.show();
        });
    });

    methodSelect.addEventListener('change', updatePaymentUI);

    refInput.addEventListener('input', () => {
        if (refInput.value.trim().length >= 3) {
            refInput.classList.remove('is-invalid');
            refErrorEl.textContent = '';
        }
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const method = methodSelect.value;
        const refVal = refInput.value.trim();
        if (method !== 'cash_on_meetup' && refVal.length < 3) {
            refInput.classList.add('is-invalid');
            refErrorEl.textContent = 'Please enter a valid Transaction ID (at least 3 characters).';
            refInput.focus();
            return;
        }

        setLoading(submitBtn, true, 'Placing order...');
        try {
            const data = await api('api/order.php', {
                method: 'POST',
                data: {
                    action: 'create',
                    wishlist_id: Number(wishlistIdInput.value),
                    payment_method: method,
                    payment_reference: method === 'cash_on_meetup' ? null : refVal,
                },
            });

            if (!data || !data.ok) {
                throw new Error((data && (data.error || data.message)) || 'Could not place order.');
            }

            modal.hide();
            showToast(data.message || 'Order placed — coordinate the handover with the seller.', 'success');
            window.setTimeout(() => {
                window.location.reload();
            }, 900);
        } catch (err) {
            showToast(err.message || 'Could not place order.', 'danger');
        } finally {
            setLoading(submitBtn, false);
        }
    });
});
