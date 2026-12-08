/**
 * Swap Negotiation Chat Script (assets/js/swap-chat.js)
 *
 * Opens #swapChatOffcanvas, loads messages via Fetch, renders bubbles safely
 * using createElement + textContent (never innerHTML), polls every 5s only
 * while open, and submits messages via Enter (Shift+Enter for newline).
 */
(function () {
    'use strict';

    const offcanvasEl = document.getElementById('swapChatOffcanvas');
    const titleEl = document.getElementById('swapChatTitle');
    const subtitleEl = document.getElementById('swapChatSubtitle');
    const messagesEl = document.getElementById('swapChatMessages');
    const errorEl = document.getElementById('swapChatError');
    const formEl = document.getElementById('swapChatForm');
    const inputEl = document.getElementById('swapChatInput');
    const sendBtn = document.getElementById('swapChatSendBtn');

    if (!offcanvasEl || !messagesEl || !formEl || !inputEl) {
        return;
    }

    let activeSwapId = 0;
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
        bubble.textContent = String(msg.message || '');

        const meta = document.createElement('div');
        meta.className = 'text-muted mt-1';
        meta.style.fontSize = '0.75rem';
        const who = msg.mine ? 'You' : String(msg.sender_name || 'User');
        const ago = timeAgo(msg.created_at);
        meta.textContent = ago ? (who + ' \u2022 ' + ago) : who;

        row.appendChild(bubble);
        row.appendChild(meta);
        messagesEl.appendChild(row);
    }

    function showEmptyState() {
        const empty = document.createElement('div');
        empty.id = 'swapChatEmpty';
        empty.className = 'text-center text-muted small py-4';
        empty.textContent = 'No messages yet. Coordinate meetup or swap details below.';
        messagesEl.replaceChildren(empty);
    }

    async function loadMessages(isInitial) {
        if (activeSwapId <= 0 || isFetching) {
            return;
        }
        isFetching = true;

        const url = 'api/swap-messages.php?swap_id=' + encodeURIComponent(String(activeSwapId))
            + '&after_id=' + encodeURIComponent(String(lastMessageId));

        let result = null;
        try {
            result = await api(url, { method: 'GET' });
        } catch (err) {
            result = { ok: false, message: err && err.message ? err.message : '' };
        } finally {
            isFetching = false;
        }

        if (!result || !result.ok) {
            if (errorEl) {
                errorEl.textContent = (result && result.message) || 'Could not load messages, try again.';
                errorEl.classList.remove('d-none');
            }
            return;
        }

        if (errorEl) {
            errorEl.classList.add('d-none');
        }

        const items = Array.isArray(result.messages) ? result.messages : [];
        if (isInitial && items.length === 0 && lastMessageId === 0) {
            showEmptyState();
            return;
        }

        if (items.length > 0) {
            const emptyEl = document.getElementById('swapChatEmpty');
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
        activeSwapId = 0;
        lastMessageId = 0;
    });

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-swap-chat]');
        if (!trigger) {
            return;
        }

        const swapId = Number(trigger.getAttribute('data-swap-chat') || '0');
        if (swapId <= 0) {
            return;
        }

        stopPolling();
        activeSwapId = swapId;
        lastMessageId = 0;
        messagesEl.replaceChildren();
        if (errorEl) {
            errorEl.classList.add('d-none');
        }

        if (titleEl) {
            titleEl.textContent = trigger.getAttribute('data-swap-title') || 'Swap Messages';
        }
        if (subtitleEl) {
            const other = trigger.getAttribute('data-swap-with') || '';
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
        if (activeSwapId <= 0) {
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

        let result = null;
        try {
            result = await api('api/swap-messages.php', {
                method: 'POST',
                data: {
                    swap_id: activeSwapId,
                    message: text.slice(0, 500),
                },
            });
        } catch (err) {
            result = { ok: false, message: err && err.message ? err.message : '' };
        } finally {
            setLoading(sendBtn, false);
        }

        if (result && result.ok && result.message) {
            const emptyEl = document.getElementById('swapChatEmpty');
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
