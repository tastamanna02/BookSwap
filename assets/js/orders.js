/**
 * Seller pending orders actions (Fetch POST, no alert/confirm/innerHTML).
 */
document.addEventListener('DOMContentLoaded', () => {
    if (!window.BookSwap) {
        return;
    }

    const { api, showToast, setLoading } = window.BookSwap;

    document.querySelectorAll('.js-complete-order').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const orderId = Number(btn.dataset.orderId);
            if (!orderId) {
                return;
            }

            setLoading(btn, true, 'Completing...');
            try {
                const data = await api('api/order.php', {
                    method: 'POST',
                    data: {
                        action: 'complete',
                        order_id: orderId,
                    },
                });
                if (!data || !data.ok) {
                    throw new Error((data && (data.error || data.message)) || 'Could not complete order.');
                }
                showToast(data.message || 'Order marked as completed.', 'success');
                window.setTimeout(() => {
                    window.location.reload();
                }, 900);
            } catch (err) {
                showToast(err.message || 'Could not complete order.', 'danger');
                setLoading(btn, false);
            }
        });
    });
});
