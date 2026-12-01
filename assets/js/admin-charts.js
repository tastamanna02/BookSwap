/**
 * Admin Dashboard Charts (assets/js/admin-charts.js)
 *
 * Fetches api/admin-stats.php, toggles loading spinners, and renders the
 * 8-week completed swaps/offers line chart and books-per-category bar chart
 * using Chart.js.
 */
(function () {
    'use strict';

    const weeklyCanvas = document.getElementById('weeklyChart');
    const categoryCanvas = document.getElementById('categoryChart');
    if (!weeklyCanvas || !categoryCanvas) {
        return;
    }

    const weeklySpinner = document.getElementById('weekly-chart-spinner');
    const catSpinner = document.getElementById('cat-chart-spinner');
    const weeklyErr = document.getElementById('weekly-chart-error');
    const catErr = document.getElementById('cat-chart-error');

    function hideSpinners() {
        if (weeklySpinner) weeklySpinner.classList.add('d-none');
        if (catSpinner) catSpinner.classList.add('d-none');
    }

    function showChartError(msg) {
        [weeklyErr, catErr].forEach(function (el) {
            if (!el) return;
            el.textContent = msg;
            el.classList.remove('d-none');
        });
    }

    document.addEventListener('DOMContentLoaded', async function () {
        const result = await api('api/admin-stats.php', { method: 'GET' });
        hideSpinners();

        if (!result || !result.ok || !window.Chart) {
            showChartError((result && result.message) || 'Could not load analytics charts.');
            return;
        }

        const weekly = result.weekly || {};
        new window.Chart(weeklyCanvas, {
            type: 'line',
            data: {
                labels: Array.isArray(weekly.labels) ? weekly.labels : [],
                datasets: [
                    {
                        label: 'Completed Swaps',
                        data: Array.isArray(weekly.swaps) ? weekly.swaps : [],
                        borderColor: '#0d6efd',
                        backgroundColor: 'rgba(13, 110, 253, 0.15)',
                        tension: 0.25,
                    },
                    {
                        label: 'Completed Offers',
                        data: Array.isArray(weekly.offers) ? weekly.offers : [],
                        borderColor: '#198754',
                        backgroundColor: 'rgba(25, 135, 84, 0.15)',
                        tension: 0.25,
                    },
                ],
            },
            options: {
                responsive: true,
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                },
            },
        });

        const cats = result.categories || {};
        new window.Chart(categoryCanvas, {
            type: 'bar',
            data: {
                labels: Array.isArray(cats.labels) ? cats.labels : [],
                datasets: [
                    {
                        label: 'Books',
                        data: Array.isArray(cats.counts) ? cats.counts : [],
                        backgroundColor: 'rgba(13, 110, 253, 0.65)',
                        borderColor: '#0d6efd',
                        borderWidth: 1,
                    },
                ],
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                },
            },
        });
    });
})();
