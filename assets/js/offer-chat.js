/**
 * Offer Negotiation Chat Script (assets/js/offer-chat.js)
 *
 * Opens #offerChatOffcanvas, loads messages via Fetch, renders bubbles safely
 * using createElement + textContent (never innerHTML), polls every 5s only
 * while open, and submits messages via Enter (Shift+Enter for newline).
 */
(function () {
    'use strict';

    const offcanvasEl = document.getElementById('offerChatOffcanvas');
    const titleEl = document.getElementById('offerChatTitle');
    const subtitleEl = document.getElementById('offerChatSubtitle');
    const messagesEl = document.getElementById('offerChatMessages');
    const errorEl = document.getElementById('offerChatError');
    const readOnlyEl = document.getElementById('offerChatReadOnly');
    const formEl = document.getElementById('offerChatForm');
    const inputEl = document.getElementById('offerChatInput');
    const sendBtn = document.getElementById('offerChatSendBtn');

    if (!offcanvasEl || !messagesEl || !formEl || !inputEl) {
        return;
    }

    let activeOfferId = 0;
    let lastMessageId = 0;
    let pollTimer = null;
    let isFetching = false;

    function timeAgo(sqlDate) {
        const parsed = Date.parse(String(sqlDate || '').replace(' ', 'T'));
        if (!Number.isFinite(parsed)) {
            return '';
        }
        const diffSec = Math.max(0, Math.floor((Date.now() - parsed) / 1000));
        if (diffSec < 60) return 'just now';
        const mins = Math.floor(diffSec / 60);
        if (mins < 60) return mins + 'm ago';
        const hrs = Math.floor(mins / 60);
        if (hrs < 24) return hrs + 'h ago';
        const days = Math.floor(hrs / 24);
        return days + 'd ago';
    }

    function appendBubble(msg) {
        const row = document.createElement('div');
        row.className = 'd-flex flex-column mb-2 ' + (msg.mine ? 'align-items-end' : 'align-items-start');
        row.setAttribute('data-msg-id', String(msg.id));

        const bubble = document.createElement('div');
        bubble.className = 'px-3 py-2 rounded-3 small ' + (msg.mine ? 'bg-primary text-white' : 'bg-light border text-dark');
        bubble.style.maxWidth = '85%';
        bubble.style.whiteSpace = 'pre-wrap';
        bubble.style.wordBreak = 'break-word';
        bubble.textContent = String(msg.body || '');

        const meta = document.createElement('div');
        meta.className = 'text-muted mt-1';
        meta.style.fontSize = '0.75rem';
        const who = msg.mine ? 'You' : String(msg.sender_name || 'User');
        const ago = timeAgo(msg.created_at);
        meta.textContent = ago ? (who + ' • ' + ago) : who;

        row.appendChild(bubble);
        row.appendChild(meta);
        messagesEl.appendChild(row);
    }

    function showEmptyState() {
        const empty = document.createElement('div');
        empty.id = 'offerChatEmpty';
        empty.className = 'text-center text-muted small py-4';
        empty.textContent = 'No messages yet. Start the negotiation below.';
        messagesEl.replaceChildren(empty);
    }

    function setReadOnlyState(isReadOnly) {
        if (readOnlyEl) {
            readOnlyEl.classList.toggle('d-none', !isReadOnly);
        }
        inputEl.disabled = isReadOnly;
        if (sendBtn) {
            sendBtn.disabled = isReadOnly;
        }
    }

    async function loadMessages(isInitial) {
        if (activeOfferId <= 0 || isFetching) {
            return;
        }
        isFetching = true;

        const url = 'api/offer-messages.php?offer_id=' + encodeURIComponent(String(activeOfferId))
            + '&after_id=' + encodeURIComponent(String(lastMessageId));

        const result = await api(url, { method: 'GET' });
        isFetching = false;

        if (!result || !result.ok) {
            if (errorEl) {
                errorEl.textContent = 'Could not load messages, try again.';
                errorEl.classList.remove('d-none');
            }
            return;
        }

        if (errorEl) {
            errorEl.classList.add('d-none');
        }

        setReadOnlyState(Boolean(result.read_only));

        const items = Array.isArray(result.messages) ? result.messages : [];
        if (isInitial && items.length === 0 && lastMessageId === 0) {
            showEmptyState();
            return;
        }

        if (items.length > 0) {
            const emptyEl = document.getElementById('offerChatEmpty');
            if (emptyEl) {
                emptyEl.remove();
            }
            items.forEach(function (msg) {
                if (!messagesEl.querySelector('[data-msg-id="' + Number(msg.id) + '"]')) {
                    appendBubble(msg);
                }
                if (Number(msg.id) > lastMessageId) {
                    lastMessageId = Number(msg.id);
                }
            });
            messagesEl.scrollTop = messagesEl.scrollHeight;
        }
    }

    function stopPolling() {
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    offcanvasEl.addEventListener('hidden.bs.offcanvas', function () {
        stopPolling();
        activeOfferId = 0;
        lastMessageId = 0;
    });

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-offer-chat]');
        if (!trigger) {
            return;
        }

        const offerId = Number(trigger.getAttribute('data-offer-chat') || '0');
        if (offerId <= 0) {
            return;
        }

        stopPolling();
        activeOfferId = offerId;
        lastMessageId = 0;
        messagesEl.replaceChildren();
        if (errorEl) {
            errorEl.classList.add('d-none');
        }
        setReadOnlyState(false);

        if (titleEl) {
            titleEl.textContent = trigger.getAttribute('data-offer-title') || 'Offer Messages';
        }
        if (subtitleEl) {
            const other = trigger.getAttribute('data-offer-with') || '';
            subtitleEl.textContent = other ? ('Chat with ' + other) : '';
        }

        if (window.bootstrap && window.bootstrap.Offcanvas) {
            window.bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl).show();
        }

        loadMessages(true);
        pollTimer = setInterval(function () {
            loadMessages(false);
        }, 5000);
    });

    inputEl.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            formEl.requestSubmit();
        }
    });

    formEl.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (activeOfferId <= 0) {
            return;
        }

        const text = inputEl.value.trim();
        if (text === '') {
            inputEl.focus();
            return;
        }

        setLoading(sendBtn, true);
        if (errorEl) {
            errorEl.classList.add('d-none');
        }

        const result = await api('api/offer-messages.php', {
            method: 'POST',
            data: {
                offer_id: activeOfferId,
                body: text.slice(0, 500),
            },
        });

        setLoading(sendBtn, false);

        if (result && result.ok && result.message) {
            const emptyEl = document.getElementById('offerChatEmpty');
            if (emptyEl) {
                emptyEl.remove();
            }
            const msg = result.message;
            if (!messagesEl.querySelector('[data-msg-id="' + Number(msg.id) + '"]')) {
                appendBubble(msg);
            }
            if (Number(msg.id) > lastMessageId) {
                lastMessageId = Number(msg.id);
            }
            inputEl.value = '';
            messagesEl.scrollTop = messagesEl.scrollHeight;
            inputEl.focus();
        } else if (errorEl) {
            errorEl.textContent = (result && result.message) || 'Could not send message, try again.';
            errorEl.classList.remove('d-none');
        }
    });
})();
