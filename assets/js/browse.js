/**
 * Browse, Live Search & Pagination Script (index.php)
 *
 * Fetches api/books.php on load, debounces search typing by 300ms, ignores stale
 * out-of-order responses with a request counter, renders Bootstrap cards safely
 * using createElement + textContent (never innerHTML), and builds ellipsis pagination.
 */
(function () {
    'use strict';

    const form = document.getElementById('search-form');
    const qInput = document.getElementById('q');
    const categorySelect = document.getElementById('category');
    const priceMaxInput = document.getElementById('price_max');
    const swapOnlyCheckbox = document.getElementById('swap_only');
    const sortSelect = document.getElementById('sort');
    const aiForm = document.getElementById('ai-search-form');
    const aiQueryInput = document.getElementById('ai-query');
    const aiSearchBtn = document.getElementById('ai-search-btn');
    const aiChipsEl = document.getElementById('ai-chips');
    const countEl = document.getElementById('count');
    const spinnerEl = document.getElementById('spinner');
    const gridEl = document.getElementById('grid');
    const pagerEl = document.getElementById('pager');

    if (!form || !gridEl || !pagerEl) {
        return;
    }

    const currentUserId = Number(gridEl.getAttribute('data-current-user-id') || '0');
    let currentPage = Math.max(1, Number(new URLSearchParams(window.location.search).get('page') || '1'));
    let requestCounter = 0;
    let debounceTimer = null;
    const savedBookIds = new Set();

    function createHeartIcon(filled) {
        const svgNS = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('width', '16');
        svg.setAttribute('height', '16');
        svg.setAttribute('viewBox', '0 0 16 16');
        svg.setAttribute('fill', filled ? 'currentColor' : 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.4');
        svg.setAttribute('aria-hidden', 'true');

        const path = document.createElementNS(svgNS, 'path');
        path.setAttribute(
            'd',
            'M8 14.25S1.5 9.8 1.5 5.25A3.4 3.4 0 0 1 4.9 1.85c1.3 0 2.45.72 3.1 1.8.65-1.08 1.8-1.8 3.1-1.8a3.4 3.4 0 0 1 3.4 3.4C14.5 9.8 8 14.25 8 14.25Z'
        );
        svg.appendChild(path);
        return svg;
    }

    function applySaveButtonState(btn, isSaved) {
        btn.className = 'btn btn-sm ' + (isSaved ? 'btn-danger' : 'btn-outline-danger');
        btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
        btn.setAttribute('aria-label', isSaved ? 'Remove from saved books' : 'Save book');
        btn.title = isSaved ? 'Remove from Saved Books' : 'Save to Saved Books';
        btn.replaceChildren(createHeartIcon(isSaved));
    }

    function syncSavedButtons() {
        gridEl.querySelectorAll('[data-save-book-id]').forEach(function (btn) {
            const bookId = Number(btn.getAttribute('data-save-book-id') || '0');
            applySaveButtonState(btn, savedBookIds.has(bookId));
        });
    }

    async function loadSavedBookIds() {
        if (currentUserId <= 0) {
            return;
        }
        try {
            const res = await api('api/saved.php', { method: 'GET' });
            if (res && res.ok && Array.isArray(res.book_ids)) {
                savedBookIds.clear();
                res.book_ids.forEach(function (id) {
                    const num = Number(id);
                    if (num > 0) {
                        savedBookIds.add(num);
                    }
                });
                syncSavedButtons();
            }
        } catch (err) {
            // Non-blocking: browse grid still renders normally
        }
    }

    function formatCondition(cond) {
        const labels = { new: 'Like new', good: 'Good', fair: 'Fair', worn: 'Worn' };
        return labels[cond] || (cond ? cond.charAt(0).toUpperCase() + cond.slice(1) : '');
    }

    function formatPrice(rawPrice) {
        if (rawPrice === null || rawPrice === undefined || String(rawPrice).trim() === '') {
            return null;
        }
        const num = Number(rawPrice);
        if (!Number.isFinite(num) || num <= 0) {
            return null;
        }
        const isWhole = num.toFixed(2).endsWith('.00');
        return num.toLocaleString('en-US', {
            minimumFractionDigits: isWhole ? 0 : 2,
            maximumFractionDigits: isWhole ? 0 : 2,
        });
    }

    function createPriceBlock(book) {
        const wrap = document.createElement('div');
        wrap.className = 'd-flex flex-wrap align-items-center gap-2 mb-2';

        const formattedPrice = formatPrice(book.price);
        if (formattedPrice !== null) {
            const amountEl = document.createElement('span');
            amountEl.className = 'fw-bold text-primary';
            amountEl.textContent = 'Tk ' + formattedPrice;
            wrap.appendChild(amountEl);

            const isBargaining = book.price_type === 'bargaining';
            const typeBadge = document.createElement('span');
            typeBadge.className = isBargaining ? 'badge bg-warning text-dark' : 'badge bg-success';
            typeBadge.textContent = isBargaining ? 'Negotiable' : 'Buy now';
            wrap.appendChild(typeBadge);
        } else {
            const swapBadge = document.createElement('span');
            swapBadge.className = 'badge bg-secondary';
            swapBadge.textContent = 'Swap only';
            wrap.appendChild(swapBadge);
        }

        return wrap;
    }

    function createCard(book) {
        const col = document.createElement('div');
        col.className = 'col-sm-6 col-lg-4 col-xl-3';

        const card = document.createElement('div');
        card.className = 'card h-100 shadow-sm book-card';

        // Cover image (lazy-loaded) or placeholder
        const coverBox = document.createElement('div');
        coverBox.className = 'book-cover-box';
        if (book.image) {
            const img = document.createElement('img');
            img.className = 'book-cover-img';
            img.loading = 'lazy';
            img.src = buildUrl('uploads/' + encodeURIComponent(book.image));
            img.alt = String(book.title || 'Book cover');
            coverBox.appendChild(img);
        } else {
            const placeholder = document.createElement('div');
            placeholder.className = 'book-cover-placeholder';
            placeholder.textContent = String(book.title || '');
            coverBox.appendChild(placeholder);
        }
        card.appendChild(coverBox);

        const body = document.createElement('div');
        body.className = 'card-body d-flex flex-column';

        // Badges: category + condition (+ optional Your Listing)
        const badges = document.createElement('div');
        badges.className = 'd-flex flex-wrap gap-1 mb-2';

        const catBadge = document.createElement('span');
        catBadge.className = 'badge bg-light text-dark border';
        catBadge.textContent = String(book.category_name || 'Uncategorized');
        badges.appendChild(catBadge);

        const condBadge = document.createElement('span');
        condBadge.className = 'badge bg-info text-dark';
        condBadge.textContent = formatCondition(book.book_condition);
        badges.appendChild(condBadge);

        if (currentUserId > 0 && Number(book.owner_id) === currentUserId) {
            const ownBadge = document.createElement('span');
            ownBadge.className = 'badge bg-secondary';
            ownBadge.textContent = 'Your Listing';
            badges.appendChild(ownBadge);
        }
        body.appendChild(badges);

        const titleEl = document.createElement('h3');
        titleEl.className = 'h6 card-title mb-1';
        titleEl.textContent = String(book.title || '');
        body.appendChild(titleEl);

        const authorEl = document.createElement('p');
        authorEl.className = 'text-muted small mb-2';
        authorEl.textContent = 'by ' + String(book.author || '');
        body.appendChild(authorEl);

        body.appendChild(createPriceBlock(book));

        const ownerEl = document.createElement('p');
        ownerEl.className = 'small text-secondary mb-3 mt-auto d-flex flex-wrap align-items-center gap-1';

        const ownerText = document.createElement('span');
        ownerText.textContent = 'Listed by ' + String(book.owner_name || '');
        ownerEl.appendChild(ownerText);

        const ratingCount = Number(book.owner_rating_count || 0);
        const ratingAvg = (book.owner_rating_avg !== null && book.owner_rating_avg !== undefined)
            ? Number(book.owner_rating_avg)
            : null;

        if (ratingCount > 0 && ratingAvg !== null && Number.isFinite(ratingAvg)) {
            const starBadge = document.createElement('span');
            starBadge.className = 'ms-1 text-warning-emphasis fw-semibold';
            starBadge.textContent = '\u2605 ' + ratingAvg.toFixed(1);
            ownerEl.appendChild(starBadge);

            const countSpan = document.createElement('span');
            countSpan.className = 'text-muted';
            countSpan.textContent = '(' + ratingCount + ')';
            ownerEl.appendChild(countSpan);
        } else {
            const noRevSpan = document.createElement('span');
            noRevSpan.className = 'ms-1 text-muted';
            noRevSpan.textContent = 'No reviews yet';
            ownerEl.appendChild(noRevSpan);
        }

        body.appendChild(ownerEl);

        const actions = document.createElement('div');
        actions.className = 'd-flex gap-2 align-items-center';

        const link = document.createElement('a');
        link.className = 'btn btn-outline-primary btn-sm flex-grow-1';
        link.href = buildUrl('book.php?id=' + Number(book.id));
        link.textContent = 'View Details';
        actions.appendChild(link);

        if (currentUserId > 0) {
            const bookId = Number(book.id);
            const saveBtn = document.createElement('button');
            saveBtn.type = 'button';
            saveBtn.setAttribute('data-save-book-id', String(bookId));
            applySaveButtonState(saveBtn, savedBookIds.has(bookId));
            actions.appendChild(saveBtn);
        }

        body.appendChild(actions);

        card.appendChild(body);
        col.appendChild(card);
        return col;
    }

    function renderGrid(items) {
        gridEl.replaceChildren();

        if (!items || items.length === 0) {
            const col = document.createElement('div');
            col.className = 'col-12';
            const box = document.createElement('div');
            box.className = 'card border-0 shadow-sm p-5 text-center text-muted';

            const iconWrap = document.createElement('div');
            iconWrap.className = 'mb-2 text-primary';
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('width', '36');
            svg.setAttribute('height', '36');
            svg.setAttribute('viewBox', '0 0 16 16');
            svg.setAttribute('fill', 'currentColor');
            svg.setAttribute('aria-hidden', 'true');
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M1 2.828c.885-.37 2.154-.769 3.388-.893 1.33-.134 2.458.063 3.112.752v9.746c-.935-.53-2.12-.603-3.213-.493-1.18.12-2.37.461-3.287.811V2.828zm7.5-.141c.654-.689 1.782-.886 3.112-.752 1.234.124 2.503.523 3.388.893v9.923c-.918-.35-2.107-.692-3.287-.81-1.094-.111-2.278-.039-3.213.492V2.687z');
            svg.appendChild(path);
            iconWrap.appendChild(svg);
            box.appendChild(iconWrap);

            const msg = document.createElement('p');
            msg.className = 'mb-2 fw-semibold text-dark';
            msg.textContent = 'No books match your search';
            box.appendChild(msg);

            const sub = document.createElement('p');
            sub.className = 'small mb-3';
            sub.textContent = 'Try adjusting your keywords, price limit, or category.';
            box.appendChild(sub);

            const clearBtnWrap = document.createElement('div');
            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'btn btn-outline-primary btn-sm';
            clearBtn.textContent = 'Clear filters';
            clearBtn.addEventListener('click', function () {
                if (qInput) qInput.value = '';
                if (categorySelect) categorySelect.value = '0';
                if (priceMaxInput) priceMaxInput.value = '';
                if (swapOnlyCheckbox) swapOnlyCheckbox.checked = false;
                if (sortSelect) sortSelect.value = 'newest';
                if (aiQueryInput) aiQueryInput.value = '';
                syncPriceMaxDisabled();
                clearAiChips();
                loadBooks(1, false);
            });
            clearBtnWrap.appendChild(clearBtn);
            box.appendChild(clearBtnWrap);

            col.appendChild(box);
            gridEl.appendChild(col);
            return;
        }

        items.forEach(function (book) {
            gridEl.appendChild(createCard(book));
        });
    }

    function buildPageNumbers(page, pages) {
        const set = new Set([1, pages]);
        for (let i = page - 1; i <= page + 1; i++) {
            if (i >= 1 && i <= pages) {
                set.add(i);
            }
        }
        return Array.from(set).sort(function (a, b) { return a - b; });
    }

    function makePagerItem(label, disabled, active, onClick) {
        const li = document.createElement('li');
        li.className = 'page-item';
        if (disabled) li.classList.add('disabled');
        if (active) {
            li.classList.add('active');
            li.setAttribute('aria-current', 'page');
        }

        if (disabled || active) {
            const span = document.createElement('span');
            span.className = 'page-link';
            span.textContent = label;
            li.appendChild(span);
        } else {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'page-link';
            btn.textContent = label;
            btn.addEventListener('click', onClick);
            li.appendChild(btn);
        }

        return li;
    }

    function renderPager(page, pages, total) {
        pagerEl.replaceChildren();
        if (total === 0) {
            return;
        }

        // Prev button
        pagerEl.appendChild(makePagerItem('Prev', page <= 1, false, function () {
            loadBooks(page - 1, true);
        }));

        // Numbered pages with ellipsis gaps
        const nums = buildPageNumbers(page, pages);
        let prevNum = null;
        nums.forEach(function (num) {
            if (prevNum !== null && num - prevNum > 1) {
                pagerEl.appendChild(makePagerItem('...', true, false, null));
            }
            pagerEl.appendChild(makePagerItem(String(num), false, num === page, function () {
                loadBooks(num, true);
            }));
            prevNum = num;
        });

        // Next button
        pagerEl.appendChild(makePagerItem('Next', page >= pages, false, function () {
            loadBooks(page + 1, true);
        }));
    }

    async function loadBooks(page, scrollToTop) {
        currentPage = Math.max(1, Number(page || 1));
        const myRequestId = ++requestCounter;

        if (spinnerEl) {
            spinnerEl.classList.remove('d-none');
        }
        if (gridEl) {
            gridEl.setAttribute('aria-busy', 'true');
        }
        if (countEl) {
            countEl.textContent = 'Loading books...';
        }
        renderSkeleton(4);

        const params = new URLSearchParams();
        const qVal = qInput ? qInput.value.trim() : '';
        const catVal = categorySelect ? Number(categorySelect.value || '0') : 0;
        const priceMaxVal = priceMaxInput ? priceMaxInput.value.trim() : '';
        const isSwapOnly = Boolean(swapOnlyCheckbox && swapOnlyCheckbox.checked);
        const sortVal = sortSelect ? sortSelect.value : 'newest';

        if (qVal !== '') params.set('q', qVal);
        if (catVal > 0) params.set('category_id', String(catVal));
        if (isSwapOnly) {
            params.set('swap_only', '1');
        } else if (priceMaxVal !== '') {
            params.set('price_max', priceMaxVal);
        }
        if (sortVal) {
            params.set('sort', sortVal);
        }
        params.set('page', String(currentPage));

        const result = await api('api/books.php?' + params.toString());

        // Ignore stale responses if a newer request was already fired
        if (myRequestId !== requestCounter) {
            return;
        }

        if (spinnerEl) {
            spinnerEl.classList.add('d-none');
        }
        if (gridEl) {
            gridEl.setAttribute('aria-busy', 'false');
        }

        if (!result || !result.ok) {
            if (countEl) {
                countEl.textContent = 'Could not load books.';
            }
            showAlert((result && result.message) || 'Something went wrong, try again.', 'danger');
            return;
        }

        const items = Array.isArray(result.items) ? result.items : [];
        const total = Number(result.total || 0);
        const activePage = Number(result.page || 1);
        const pages = Number(result.pages || 1);

        currentPage = activePage;

        if (countEl) {
            countEl.textContent = total === 1 ? '1 book found' : total + ' books found';
        }

        renderGrid(items);
        renderPager(activePage, pages, total);

        if (scrollToTop) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function renderSkeleton(count) {
        gridEl.replaceChildren();
        const total = Math.max(1, Number(count || 4));
        for (let i = 0; i < total; i++) {
            const col = document.createElement('div');
            col.className = 'col-sm-6 col-lg-4 col-xl-3';

            const card = document.createElement('div');
            card.className = 'card h-100 shadow-sm book-card placeholder-glow';
            card.setAttribute('aria-hidden', 'true');

            const cover = document.createElement('div');
            cover.className = 'book-cover-box placeholder w-100';
            card.appendChild(cover);

            const body = document.createElement('div');
            body.className = 'card-body d-flex flex-column gap-2';

            const line1 = document.createElement('span');
            line1.className = 'placeholder col-7 rounded';
            const line2 = document.createElement('span');
            line2.className = 'placeholder col-5 rounded';
            const line3 = document.createElement('span');
            line3.className = 'placeholder col-4 rounded';
            const btnLine = document.createElement('span');
            btnLine.className = 'placeholder col-12 rounded py-3 mt-auto';

            body.appendChild(line1);
            body.appendChild(line2);
            body.appendChild(line3);
            body.appendChild(btnLine);
            card.appendChild(body);
            col.appendChild(card);
            gridEl.appendChild(col);
        }
    }

    function clearAiChips() {
        if (!aiChipsEl) {
            return;
        }
        aiChipsEl.replaceChildren();
        aiChipsEl.classList.add('d-none');
    }

    function renderAiChips(filters) {
        if (!aiChipsEl || !filters) {
            return;
        }
        const chips = [];
        if (filters.q) {
            chips.push(String(filters.q));
        }
        if (filters.category_name) {
            chips.push(String(filters.category_name));
        }
        if (filters.swap_only) {
            chips.push('Swap only');
        } else if (filters.price_max !== null && typeof filters.price_max !== 'undefined') {
            const formatted = formatPrice(filters.price_max);
            chips.push('Max Tk ' + (formatted !== null ? formatted : String(filters.price_max)));
        }

        aiChipsEl.replaceChildren();
        if (chips.length === 0) {
            aiChipsEl.classList.add('d-none');
            return;
        }

        const label = document.createElement('span');
        label.className = 'small text-muted align-self-center';
        label.textContent = 'AI filters:';
        aiChipsEl.appendChild(label);

        chips.forEach(function (text) {
            const badge = document.createElement('span');
            badge.className = 'badge rounded-pill text-bg-light border';
            badge.textContent = text;
            aiChipsEl.appendChild(badge);
        });

        aiChipsEl.classList.remove('d-none');
    }

    function syncFormFromAiFilters(filters) {
        if (!filters) {
            return;
        }
        if (qInput) {
            qInput.value = filters.q ? String(filters.q) : '';
        }
        if (categorySelect) {
            categorySelect.value = filters.category_id ? String(filters.category_id) : '0';
        }
        if (swapOnlyCheckbox) {
            swapOnlyCheckbox.checked = Boolean(filters.swap_only);
        }
        if (priceMaxInput) {
            priceMaxInput.value = (!filters.swap_only && filters.price_max !== null && typeof filters.price_max !== 'undefined')
                ? String(filters.price_max)
                : '';
        }
        syncPriceMaxDisabled();
    }

    async function runAiSearch() {
        if (!aiQueryInput) {
            return;
        }
        const query = aiQueryInput.value.trim().slice(0, 200);
        if (query === '') {
            aiQueryInput.focus();
            return;
        }

        const myRequestId = ++requestCounter;
        if (typeof setLoading === 'function' && aiSearchBtn) {
            setLoading(aiSearchBtn, true);
        }
        if (spinnerEl) {
            spinnerEl.classList.remove('d-none');
        }
        if (gridEl) {
            gridEl.setAttribute('aria-busy', 'true');
        }
        if (countEl) {
            countEl.textContent = 'Searching with AI...';
        }
        renderSkeleton(4);

        const result = await api('api/ai-search.php', {
            method: 'POST',
            data: { query: query },
        });

        if (typeof setLoading === 'function' && aiSearchBtn) {
            setLoading(aiSearchBtn, false);
        }

        if (myRequestId !== requestCounter) {
            return;
        }

        if (spinnerEl) {
            spinnerEl.classList.add('d-none');
        }
        if (gridEl) {
            gridEl.setAttribute('aria-busy', 'false');
        }

        if (result && result.ok) {
            const filters = result.filters || {};
            syncFormFromAiFilters(filters);
            renderAiChips(filters);

            const items = Array.isArray(result.items) ? result.items : [];
            const total = Number(result.total || 0);
            const activePage = Number(result.page || 1);
            const pages = Number(result.pages || 1);
            currentPage = activePage;

            if (countEl) {
                countEl.textContent = total === 1 ? '1 book found' : total + ' books found';
            }

            renderGrid(items);
            renderPager(activePage, pages, total);
            return;
        }

        // Fallback to standard keyword search using the typed text
        clearAiChips();
        if (qInput) {
            qInput.value = query.slice(0, 100);
        }
        if (categorySelect) {
            categorySelect.value = '0';
        }
        if (swapOnlyCheckbox) {
            swapOnlyCheckbox.checked = false;
        }
        if (priceMaxInput) {
            priceMaxInput.value = '';
        }
        syncPriceMaxDisabled();

        if (result && result.message) {
            showAlert(result.message, 'warning');
        }
        await loadBooks(1, false);
    }

    function syncPriceMaxDisabled() {
        if (priceMaxInput && swapOnlyCheckbox) {
            priceMaxInput.disabled = swapOnlyCheckbox.checked;
        }
    }

    function scheduleDebouncedFilter() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            loadBooks(1, false);
        }, 300);
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        loadBooks(1, false);
    });

    if (qInput) {
        qInput.addEventListener('input', scheduleDebouncedFilter);
    }

    if (priceMaxInput) {
        priceMaxInput.addEventListener('input', scheduleDebouncedFilter);
        priceMaxInput.addEventListener('change', scheduleDebouncedFilter);
    }

    if (categorySelect) {
        categorySelect.addEventListener('change', function () {
            clearTimeout(debounceTimer);
            loadBooks(1, false);
        });
    }

    if (swapOnlyCheckbox) {
        swapOnlyCheckbox.addEventListener('change', function () {
            syncPriceMaxDisabled();
            clearTimeout(debounceTimer);
            loadBooks(1, false);
        });
    }

    if (sortSelect) {
        sortSelect.addEventListener('change', function () {
            clearTimeout(debounceTimer);
            loadBooks(1, false);
        });
    }

    if (aiForm) {
        aiForm.addEventListener('submit', function (event) {
            event.preventDefault();
            clearTimeout(debounceTimer);
            runAiSearch();
        });
    }

    gridEl.addEventListener('click', async function (event) {
        const saveBtn = event.target.closest('[data-save-book-id]');
        if (!saveBtn || saveBtn.disabled) {
            return;
        }

        const bookId = Number(saveBtn.getAttribute('data-save-book-id') || '0');
        if (bookId <= 0) {
            return;
        }

        saveBtn.disabled = true;
        try {
            const result = await api('api/saved.php', {
                method: 'POST',
                data: { book_id: bookId },
            });
            if (result && result.ok) {
                const isSaved = Boolean(result.saved);
                if (isSaved) {
                    savedBookIds.add(bookId);
                } else {
                    savedBookIds.delete(bookId);
                }
                applySaveButtonState(saveBtn, isSaved);
                if (typeof showToast === 'function' && result.message) {
                    showToast(result.message, 'success');
                }
            }
        } catch (err) {
            if (typeof showToast === 'function') {
                showToast((err && err.message) || 'Could not update saved books.', 'danger');
            }
        } finally {
            saveBtn.disabled = false;
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        syncPriceMaxDisabled();
        loadSavedBookIds();
        loadBooks(currentPage, false);
    });
})();
