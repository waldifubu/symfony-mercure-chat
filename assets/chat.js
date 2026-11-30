/**
 * Real-time part of the chat: Mercure subscription, sending and showing messages.
 * The subscriber JWT is kept in an HttpOnly cookie; this script never sees it.
 */
const root = document.querySelector('[data-chat-config]');

if (root) {
    startChat(JSON.parse(root.dataset.chatConfig));
}

function startChat(config) {
    const status = () => document.getElementById('connection-status');
    const messageList = document.getElementById('messages');
    const form = document.getElementById('message-form');
    const timeFormat = new Intl.DateTimeFormat('de-DE', {
        day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit',
    });

    let eventSource = null;
    let retryDelay = 1000;
    let retryTimer = null;
    // Highest ID up to which the history is loaded without gaps
    let syncedId = Math.max(0, ...[...(messageList?.children ?? [])].map((item) => Number(item.dataset.id)));
    let syncing = null;

    function setStatus(state, text) {
        const element = status();
        if (element) {
            element.dataset.state = state;
            element.textContent = text;
        }
    }

    /** fetch that leads to the login page when the session has expired */
    async function request(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: { Accept: 'application/json', ...options.headers },
        });

        if (response.redirected && new URL(response.url).pathname === config.loginUrl) {
            window.location.assign(config.loginUrl);
            throw new Error('Sitzung abgelaufen');
        }

        return response;
    }

    function connect() {
        eventSource?.close();
        clearTimeout(retryTimer);

        const url = new URL(config.hubUrl);
        config.topics.forEach((topic) => url.searchParams.append('match', topic));

        eventSource = new EventSource(url, { withCredentials: true });
        eventSource.onopen = () => {
            retryDelay = 1000;
            setStatus('online', 'Live verbunden');
            // Load everything that arrived during an interruption
            sync();
        };
        eventSource.onmessage = (event) => handle(JSON.parse(event.data));
        eventSource.onerror = () => {
            setStatus('offline', 'Verbindung unterbrochen …');
            // CLOSED: the browser does not retry by itself (e.g. 401 after the token expired)
            if (eventSource.readyState === EventSource.CLOSED) {
                retryTimer = setTimeout(reauthorize, retryDelay);
                retryDelay = Math.min(retryDelay * 2, 30000);
            }
        };
    }

    async function reauthorize() {
        try {
            const response = await request(config.authUrl);
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            connect();
        } catch {
            retryTimer = setTimeout(reauthorize, retryDelay);
            retryDelay = Math.min(retryDelay * 2, 30000);
        }
    }

    function handle(event) {
        switch (event.type) {
            case 'message.created':
                if (event.message.roomId === config.room?.id) {
                    appendMessage(event.message);
                }
                break;
            case 'rooms.changed':
                refresh(config.sidebarUrl, 'sidebar');
                break;
            case 'room.removed':
                if (event.roomId === config.room?.id) {
                    window.location.assign(config.indexUrl);
                } else {
                    refresh(config.sidebarUrl, 'sidebar');
                }
                break;
            case 'members.changed':
                if (event.roomId === config.room?.id && config.room.membersUrl) {
                    refresh(config.room.membersUrl, 'members');
                }
                break;
        }
    }

    /** Replaces an area with a server-rendered (escaped) HTML fragment */
    async function refresh(url, elementId) {
        const response = await request(url, { headers: { Accept: 'text/html' } });
        if (response.ok) {
            document.getElementById(elementId).innerHTML = await response.text();
            if (elementId === 'sidebar') {
                setStatus('online', 'Live verbunden');
            }
        }
    }

    function sync() {
        if (!config.room) {
            return;
        }

        syncing ??= (async () => {
            let hasMore = true;
            while (hasMore) {
                const response = await request(`${config.room.messagesUrl}?after=${syncedId}`);
                if (response.status === 404) {
                    window.location.assign(config.indexUrl);
                    return;
                }
                if (!response.ok) {
                    return;
                }

                const page = await response.json();
                page.messages.forEach(appendMessage);
                syncedId = page.messages.at(-1)?.id ?? syncedId;
                hasMore = page.hasMore;
            }
        })().finally(() => { syncing = null; });
    }

    function appendMessage(message) {
        if (messageList.querySelector(`[data-id="${message.id}"]`)) {
            return;
        }

        const atBottom = messageList.scrollHeight - messageList.scrollTop - messageList.clientHeight < 60;
        const own = message.author.id === config.userId;

        const item = document.createElement('li');
        item.className = own ? 'message own' : 'message';
        item.dataset.id = message.id;

        const meta = document.createElement('div');
        meta.className = 'meta';
        const author = document.createElement('strong');
        author.textContent = message.author.username;
        const time = document.createElement('time');
        time.dateTime = message.createdAt;
        time.textContent = timeFormat.format(new Date(message.createdAt));
        meta.append(author, ' ', time);

        // textContent: user input is never interpreted as HTML
        const text = document.createElement('p');
        text.textContent = message.content;
        item.append(meta, text);

        // Insert by ID in case messages arrive out of order
        const next = [...messageList.children].find((other) => Number(other.dataset.id) > message.id);
        messageList.insertBefore(item, next ?? null);

        if (atBottom || own) {
            messageList.scrollTop = messageList.scrollHeight;
        }
    }

    if (form) {
        const input = form.elements.content;
        const button = form.querySelector('button');
        const errorBox = document.getElementById('message-error');

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                form.requestSubmit();
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const content = input.value.trim();
            if (!content || button.disabled) {
                return;
            }

            button.disabled = true;
            errorBox.hidden = true;
            try {
                const response = await request(form.action, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': form.dataset.csrf },
                    body: JSON.stringify({ content }),
                });
                if (response.status === 429) {
                    // The text stays in the input field and can be sent again
                    const seconds = Math.max(1, Number(response.headers.get('Retry-After')) || 1);
                    throw new Error(`Zu viele Nachrichten. Bitte warte ${seconds} ${seconds === 1 ? 'Sekunde' : 'Sekunden'}.`);
                }
                if (!response.ok) {
                    const problem = await response.json().catch(() => null);
                    throw new Error(problem?.violations?.[0]?.title ?? `Senden fehlgeschlagen (HTTP ${response.status}).`);
                }

                const result = await response.json();
                input.value = '';
                appendMessage(result.message);
                if (!result.delivered) {
                    errorBox.textContent = 'Gespeichert, aber der Mercure-Hub ist nicht erreichbar.';
                    errorBox.hidden = false;
                }
            } catch (error) {
                errorBox.textContent = error.message;
                errorBox.hidden = false;
            } finally {
                button.disabled = false;
                input.focus();
            }
        });

        messageList.scrollTop = messageList.scrollHeight;
    }

    // Regular forms reload the page. Events triggered by the own action
    // (e.g. "room.removed") must not interfere with that navigation.
    document.addEventListener('submit', (event) => {
        if (event.target !== form) {
            eventSource?.close();
        }
    });

    connect();
    // Renew the cookie in time and connect with the new token
    setInterval(reauthorize, config.tokenLifetime * 0.8 * 1000);
    window.addEventListener('beforeunload', () => eventSource?.close());
}
