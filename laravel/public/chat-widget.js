function mountChat(widget) {
    const find = name => widget.querySelector(`[data-chat-${name}]`);
    const panel = find('panel');
    const toggle = find('toggle');
    const close = find('close');
    const authenticated = widget.dataset.chatAuthenticated === 'true';
    const staff = widget.dataset.chatStaff === 'true';
    const admin = widget.dataset.chatAdmin === 'true';
    const base = widget.dataset.chatBase;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const timeFormat = new Intl.DateTimeFormat('fr-FR', {day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit'});
    const actions = {
        mute: 'Mettre en sourdine pendant 1 heure',
        unmute: 'Lever la sourdine',
        ban: 'Bannir du tchat',
        unban: 'Lever le bannissement du tchat',
        suspend: 'Suspendre le compte sur le site',
        unsuspend: 'Réactiver le compte sur le site',
    };
    const blockMessages = {
        quota: 'Tu as utilisé ton message sans abonnement.',
        muted: 'L’envoi de messages est temporairement suspendu.',
        banned: 'Ton accès au tchat est suspendu.',
        suspended: 'Ton compte est suspendu.',
        not_started: 'Tu pourras répondre ici dès qu’un administrateur t’aura envoyé un message privé.',
    };

    const inbox = find('conversations');
    const threads = find('threads');
    const moreThreads = find('more-threads');
    const membersLink = find('members-link');
    const history = find('history');
    const log = find('log');
    const moreMessages = find('more-messages');
    const composer = find('composer');
    const input = find('input');
    const send = find('send');
    const back = find('back');
    const moderate = find('moderate');
    const menu = find('menu');
    const menuActions = find('menu-actions');
    const channels = widget.querySelectorAll('[data-chat-channel]');

    let channel = 'support';
    const targets = {support: staff ? null : 'member', direct: admin ? null : 'member'};
    let target = targets[channel];
    let focusComposer = false;
    let externalTrigger = null;
    let directOpened = false;
    let directCheckPending = false;
    let directCheckedAt = 0;
    let conversation = null;
    let unreadable = false;
    let messages = new Map();
    let inboxPages = new Map();
    let inboxDeletionCount = null;
    let threadById = new Map();
    const drafts = new Map();
    let olderLoaded = false;
    let deletionCount = null;
    let hasMoreMessages = false;
    let nextPage = null;
    let messageKey = '';
    let threadKey = '';
    let moderatorTarget = null;
    let moderatorTrigger = null;
    let notice = '';
    let authExpired = false;
    const sending = new Set();
    let syncing = false;
    let syncAgain = false;
    let revision = 0;
    let muteTimer = null;

    let source = null;
    let relayConnected = false;
    let relayPending = false;
    let relayVersion = 0;
    let relayTimer = null;
    let pollTimer = null;

    const active = () => !panel.hidden && !document.hidden;
    const showsInbox = () => channel === 'direct' ? admin : staff;
    const serviceBase = (selectedChannel = channel) => selectedChannel === 'direct' ? `${base}/prive` : base;
    const inboxUrl = (selectedChannel = channel) => `${serviceBase(selectedChannel)}/conversations`;
    const urlForTarget = (selected = target, selectedChannel = channel) => selected === 'member'
        ? `${serviceBase(selectedChannel)}/messages`
        : selected === null ? inboxUrl(selectedChannel) : `${inboxUrl(selectedChannel)}/${encodeURIComponent(selected)}/messages`;
    const draftKey = (selected = target, selectedChannel = channel) => `${selectedChannel}:${selected}`;
    const allowedActions = item => channel === 'support' && Array.isArray(item?.allowed_actions)
        ? item.allowed_actions.filter(action => Object.hasOwn(actions, action))
        : [];

    function create(tag, className, content) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (content) element.textContent = content;
        return element;
    }

    async function request(url, method = 'GET', body) {
        const headers = {Accept: 'application/json'};
        const options = {method, headers, credentials: 'same-origin', cache: 'no-store'};
        if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrf;
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
        const response = await fetch(url, options);
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const message = response.status === 429
                ? 'Trop de tentatives. Réessaie dans un instant.'
                : response.status < 500 && typeof data.message === 'string' ? data.message : 'Le tchat est momentanément indisponible.';
            throw Object.assign(new Error(message), {status: response.status, data});
        }
        return data;
    }

    function displayDate(value) {
        const date = new Date(value);
        return value && Number.isFinite(date.getTime()) ? timeFormat.format(date) : '';
    }

    function renderStatus() {
        const message = notice || blockMessages[conversation?.send_block] || '';
        const output = find('notice');
        if (output.textContent !== message) output.textContent = message;
        find('feedback').hidden = !message;
        find('reconnect').hidden = !authExpired;
        find('prices').hidden = channel !== 'support' || staff || conversation?.send_block !== 'quota';
    }

    function renderView() {
        const openThread = target !== null;
        const hasInbox = showsInbox();
        const hasNotStarted = !hasInbox && conversation?.send_block === 'not_started';
        inbox.hidden = !hasInbox || openThread || unreadable;
        history.hidden = !openThread || unreadable;
        composer.hidden = !openThread || unreadable || hasNotStarted;
        back.hidden = !hasInbox || !openThread || authExpired;
        moderate.hidden = !hasInbox || !openThread || unreadable || !allowedActions(conversation).length;
        const subtitle = hasInbox && openThread && conversation?.name
            ? conversation.name + (channel === 'support' && conversation.plan === 'plus' ? ' · Suivi complet' : '')
            : channel === 'direct'
                ? (hasInbox ? 'Conversations privées' : 'Avec les administrateurs')
                : (hasInbox ? 'Conversations d’assistance' : 'Avec l’équipe MayttSup');
        find('subtitle').textContent = subtitle;
        const focusedInput = document.activeElement === input;
        input.disabled = !conversation?.can_send || authExpired || unreadable;
        if (focusedInput && input.disabled && !panel.hidden) close.focus({preventScroll: true});
        send.disabled = input.disabled || sending.has(draftKey()) || !input.value.trim();
        renderStatus();
    }

    function markDirectOpened(data) {
        if (admin || directOpened || !data.conversation?.direct_open) return;
        directOpened = true;
        find('direct-indicator').hidden = false;
    }

    async function checkDirectPresence(maxAge = 45000) {
        if (admin || !active() || channel !== 'support' || authExpired || directOpened || directCheckPending
            || Date.now() - directCheckedAt < maxAge) return;
        directCheckPending = true;
        directCheckedAt = Date.now();
        try {
            const data = await request(`${urlForTarget('member', 'direct')}?before=1`);
            if (!authExpired) markDirectOpened(data);
        } catch {
            // The active conversation handles connection and sign-in errors.
        } finally {
            directCheckPending = false;
        }
    }

    function scheduleMuteEnd() {
        clearTimeout(muteTimer);
        const remaining = Date.parse(conversation?.send_block_until || conversation?.muted_until) - Date.now();
        if (conversation?.send_block === 'muted' && remaining > 0 && active()) {
            muteTimer = setTimeout(refresh, remaining + 500);
        }
    }

    function renderMessages(scrollToNewest = false) {
        const ordered = [...messages.values()].sort((first, second) => Number(first.id) - Number(second.id));
        const key = ordered.map(message => `${message.id}:${message.can_delete ? 1 : 0}`).join(',');
        find('thread-empty').hidden = !!ordered.length || !conversation || unreadable || conversation.send_block === 'not_started';
        moreMessages.hidden = !hasMoreMessages || unreadable;
        if (key === messageKey) return;
        messageKey = key;
        const nearBottom = history.scrollHeight - history.scrollTop - history.clientHeight < 64;
        const previousTop = history.scrollTop;
        const focusedMessage = document.activeElement?.dataset.chatDeleteMessage;
        const fragment = document.createDocumentFragment();
        let nextFocus = null;
        for (const item of ordered) {
            const message = create('article', item.mine ? 'chat-message chat-message--mine' : 'chat-message');
            message.dataset.chatMessageId = String(item.id);
            if (showsInbox() && !item.from_staff) message.dataset.chatMemberMessage = '';
            const meta = create('p', 'chat-message-meta');
            const staffName = channel === 'direct' ? 'Administration MayttSup' : 'Équipe MayttSup';
            if (!item.mine) {
                const sender = item.from_staff ? staffName : conversation?.name || 'Membre';
                meta.append(create('strong', '', sender));
            }
            const date = displayDate(item.created_at);
            if (date) {
                const time = create('time', '', date);
                time.dateTime = item.created_at;
                time.className = 'chat-message-time';
                message.append(meta, create('p', 'chat-message-body', item.body), time);
            } else {
                message.append(meta, create('p', 'chat-message-body', item.body));
            }
            if (admin && item.mine && item.can_delete && showsInbox()) {
                const button = create('button', 'chat-message-delete', 'Supprimer');
                button.type = 'button';
                button.dataset.chatDeleteMessage = String(item.id);
                button.setAttribute('aria-label', 'Supprimer');
                message.append(button);
                if (focusedMessage === button.dataset.chatDeleteMessage) nextFocus = button;
            }
            fragment.append(message);
        }
        log.replaceChildren(fragment);
        history.scrollTop = scrollToNewest || nearBottom ? history.scrollHeight : previousTop;
        if (focusedMessage) (nextFocus || (input.disabled ? close : input)).focus({preventScroll: true});
    }

    function acceptThread(data, older = false) {
        const counter = Number.isInteger(data.deletion_count) ? data.deletion_count : deletionCount;
        const deletionsChanged = deletionCount !== null && counter !== deletionCount;
        if (older && deletionsChanged) {
            refresh();
            return false;
        }
        deletionCount = counter;
        if (deletionsChanged) olderLoaded = false;
        const firstMessages = !messages.size;
        conversation = data.conversation || null;
        unreadable = !showsInbox() && !!conversation?.banned;
        if (unreadable || (!olderLoaded && !older)) messages = new Map();
        if (!unreadable) {
            for (const message of data.messages || []) messages.set(String(message.id), message);
        }
        if (older || !olderLoaded) hasMoreMessages = !!data.has_more;
        olderLoaded ||= older;
        if (channel === 'direct') markDirectOpened(data);
        renderView();
        renderMessages(firstMessages);
        scheduleMuteEnd();
        if (focusComposer) {
            focusComposer = false;
            if (!input.disabled && !composer.hidden) input.focus({preventScroll: true});
        }
        return true;
    }

    function renderThreads() {
        const items = [...threadById.values()];
        const key = JSON.stringify(items);
        const isEmpty = !items.length && !unreadable && !notice;
        find('inbox-empty').hidden = !isEmpty;
        if (membersLink) membersLink.hidden = channel !== 'direct' || !isEmpty;
        moreThreads.hidden = nextPage === null || unreadable;
        if (threadKey === key) return;
        threadKey = key;
        const focus = document.activeElement;
        const scroll = inbox.scrollTop;
        const fragment = document.createDocumentFragment();
        let nextFocus = null;

        for (const item of items) {
            const id = String(item.id);
            const row = create('li', 'chat-thread');
            row.dataset.chatThread = id;
            const open = create('button', 'chat-thread-open');
            open.type = 'button';
            open.dataset.chatOpenThread = id;
            const name = create('span', 'chat-thread-name');
            name.append(create('strong', '', item.name));
            if (channel === 'support' && item.plan === 'plus') name.append(create('span', 'chat-thread-badge', 'Suivi complet'));
            const restriction = item.suspended ? 'Compte suspendu' : item.banned ? 'Tchat banni' : item.muted_until ? 'Sourdine' : '';
            if (restriction) name.append(create('span', 'chat-thread-badge chat-thread-badge--restricted', restriction));
            const preview = typeof item.last_message === 'string' ? item.last_message : item.last_message?.body;
            open.append(name, create('span', 'chat-thread-preview', preview || 'Aucun message'));
            row.append(open);
            if (focus?.dataset.chatOpenThread === id) nextFocus = open;
            if (allowedActions(item).length) {
                const options = create('button', 'chat-icon-button', '•••');
                options.type = 'button';
                options.dataset.chatOptions = id;
                options.setAttribute('aria-label', `Actions pour ${item.name}`);
                options.setAttribute('aria-controls', 'chat-moderation');
                options.setAttribute('aria-expanded', 'false');
                row.append(options);
                if (focus?.dataset.chatOptions === id) nextFocus = options;
            }
            fragment.append(row);
        }
        threads.replaceChildren(fragment);
        inbox.scrollTop = scroll;
        nextFocus?.focus({preventScroll: true});
    }

    function acceptInbox(data, page = 1) {
        const counter = Number.isInteger(data.deletion_count) ? data.deletion_count : inboxDeletionCount;
        if (inboxDeletionCount !== null && counter !== inboxDeletionCount) {
            if (page > 1) {
                refresh();
                return;
            }
            inboxPages.clear();
        }
        inboxDeletionCount = counter;
        inboxPages.set(page, data.conversations || []);
        if (page >= Math.max(...inboxPages.keys())) nextPage = data.next_page ?? null;
        threadById = new Map();
        for (const [, items] of [...inboxPages].sort(([first], [second]) => first - second)) {
            for (const item of items) {
                if (!threadById.has(String(item.id))) threadById.set(String(item.id), item);
            }
        }
        unreadable = false;
        renderView();
        renderThreads();
    }

    function clearPrivateHistory() {
        unreadable = true;
        conversation = null;
        messages.clear();
        hasMoreMessages = false;
        inboxPages.clear();
        inboxDeletionCount = null;
        threadById.clear();
        nextPage = null;
        drafts.clear();
        input.value = '';
        renderMessages();
        renderThreads();
    }

    function showFailure(error) {
        authExpired = error.status === 401 || error.status === 419;
        if (authExpired) {
            stopRelay();
            clearPrivateHistory();
            find('direct-indicator').hidden = true;
            notice = 'Ta session a expiré.';
        } else if (error.data?.conversation) {
            conversation = error.data.conversation;
            if (!showsInbox() && conversation.banned) {
                unreadable = true;
                messages.clear();
                hasMoreMessages = false;
                renderMessages();
            }
            notice = error.message;
            scheduleMuteEnd();
        } else {
            if (error.status === 403 && showsInbox()) clearPrivateHistory();
            notice = error.status ? error.message : 'Impossible de joindre le tchat pour le moment.';
        }
        renderView();
    }

    async function refresh() {
        if (!active() || authExpired) return;
        if (syncing) {
            syncAgain = true;
            return;
        }
        const current = revision;
        const selected = target;
        syncing = true;
        try {
            const query = selected === null && inboxDeletionCount !== null ? '?with_deletions=1' : '';
            const data = await request(urlForTarget(selected) + query);
            if (current !== revision || panel.hidden) return;
            notice = '';
            if (selected === null) acceptInbox(data);
            else acceptThread(data);
        } catch (error) {
            if (current === revision && !panel.hidden) showFailure(error);
        } finally {
            syncing = false;
            if (syncAgain) {
                syncAgain = false;
                refresh();
            }
        }
    }

    function selectThread(id, focus = true, compose = false) {
        closeMenu(false);
        clearTimeout(muteTimer);
        revision++;
        target = targets[channel] = id;
        focusComposer = compose;
        conversation = target === null ? null : threadById.get(target) || null;
        messages = new Map();
        log.replaceChildren();
        messageKey = '';
        olderLoaded = false;
        deletionCount = null;
        hasMoreMessages = false;
        unreadable = false;
        notice = 'Chargement…';
        moreMessages.hidden = true;
        find('thread-empty').hidden = true;
        input.value = drafts.get(draftKey()) || '';
        renderView();
        if (target === null) renderThreads();
        if (focus) (target === null ? close : back).focus({preventScroll: true});
        refresh();
    }

    function switchChannel(selected, id = targets[selected], compose = false) {
        if (channel === selected && target === id && !compose) return;
        if (channel !== selected) {
            closeMenu(false);
            stopRelay();
            channel = selected;
            inboxPages = new Map();
            inboxDeletionCount = null;
            threadById = new Map();
            nextPage = null;
            threadKey = '';
            threads.replaceChildren();
            for (const button of channels) button.setAttribute('aria-pressed', String(button.dataset.chatChannel === channel));
        }
        selectThread(id, false, compose);
        connectRelay();
        checkDirectPresence(0);
    }

    async function pageThreads() {
        const page = nextPage;
        const current = revision;
        if (page === null) return;
        moreThreads.disabled = true;
        try {
            const data = await request(`${inboxUrl()}?page=${encodeURIComponent(page)}&with_deletions=1`);
            if (current === revision && !panel.hidden) acceptInbox(data, page);
        } catch (error) {
            if (current === revision && !panel.hidden) showFailure(error);
        } finally {
            moreThreads.disabled = false;
        }
    }

    async function pageMessages() {
        const before = [...messages.values()].reduce((minimum, message) => Math.min(minimum, Number(message.id)), Infinity);
        if (!Number.isFinite(before)) return;
        const current = revision;
        const height = history.scrollHeight;
        const scroll = history.scrollTop;
        moreMessages.disabled = true;
        try {
            const data = await request(`${urlForTarget()}?before=${encodeURIComponent(before)}`);
            if (current !== revision || panel.hidden) return;
            if (acceptThread(data, true)) history.scrollTop = scroll + history.scrollHeight - height;
        } catch (error) {
            if (current === revision && !panel.hidden) showFailure(error);
        } finally {
            moreMessages.disabled = false;
        }
    }

    async function sendMessage(event) {
        event.preventDefault();
        const body = input.value.trim();
        const selected = target;
        const selectedChannel = channel;
        const key = draftKey(selected, selectedChannel);
        if (!body || sending.has(key) || !conversation?.can_send) return;
        sending.add(key);
        renderView();
        try {
            const data = await request(urlForTarget(selected, selectedChannel), 'POST', {body});
            if (drafts.get(key)?.trim() === body) drafts.delete(key);
            if (key !== draftKey() || panel.hidden) return;
            revision++;
            notice = '';
            conversation = data.conversation;
            if (input.value.trim() === body) input.value = '';
            if (data.message) messages.set(String(data.message.id), data.message);
            renderMessages(true);
            scheduleMuteEnd();
            refresh();
        } catch (error) {
            if (selectedChannel === channel && !panel.hidden) showFailure(error);
        } finally {
            sending.delete(key);
            renderView();
        }
    }

    async function deleteMessage(button) {
        const id = button.dataset.chatDeleteMessage;
        const member = button.dataset.chatDeleteMember || target;
        const item = messages.get(id) || threadById.get(String(member))?.last_message;
        if (!admin || !showsInbox() || member === null || !item?.mine || !item.can_delete) return;
        if (!window.confirm('Supprimer définitivement ce message ?')) return;
        const selectedChannel = channel;
        button.disabled = true;
        try {
            await request(`${urlForTarget(member)}/${encodeURIComponent(id)}`, 'DELETE');
            if (selectedChannel !== channel || panel.hidden) return;
            revision++;
            messages.delete(id);
            if (target === String(member)) {
                notice = 'Message supprimé.';
                renderMessages();
                renderView();
            }
            refresh();
        } catch (error) {
            if (selectedChannel === channel && !panel.hidden) showFailure(error);
        } finally {
            button.disabled = false;
        }
    }

    function closeMenu(restoreFocus) {
        if (!menu || menu.hidden) return;
        menu.hidden = true;
        moderatorTrigger?.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            const replacement = moderatorTrigger?.isConnected ? moderatorTrigger : [...threads.querySelectorAll('[data-chat-options]')]
                .find(item => item.dataset.chatOptions === moderatorTarget);
            (replacement || close).focus({preventScroll: true});
        }
        moderatorTrigger = null;
        moderatorTarget = null;
    }

    function openMenu(item, trigger, point, messageContext = null) {
        const allowed = allowedActions(item);
        if (!allowed.length || !trigger) return;
        closeMenu(false);
        moderatorTarget = String(item.id);
        moderatorTrigger = trigger;
        menuActions.replaceChildren(...allowed.map(action => {
            const button = create('button', '', actions[action]);
            button.type = 'button';
            button.dataset.chatAction = action;
            return button;
        }));
        const ownMessage = admin && showsInbox()
            ? messageContext
                ? (messageContext.mine && messageContext.can_delete ? messageContext : null)
                : [...messages.values()].reverse().find(message => message.mine && message.can_delete)
                    || (item?.last_message?.mine && item.last_message.can_delete ? item.last_message : null)
            : null;
        if (ownMessage) {
            const remove = create('button', '', 'Supprimer');
            remove.type = 'button';
            remove.dataset.chatDeleteMessage = String(ownMessage.id);
            remove.dataset.chatDeleteMember = String(item.id);
            menuActions.append(remove);
        }
        trigger.setAttribute('aria-expanded', 'true');
        menu.hidden = false;
        const container = panel.getBoundingClientRect();
        const button = trigger.getBoundingClientRect();
        const left = point ? point.clientX - container.left : button.right - container.left - menu.offsetWidth;
        const top = point ? point.clientY - container.top : button.bottom - container.top + 2;
        menu.style.left = `${Math.max(7, Math.min(left, panel.clientWidth - menu.offsetWidth - 7))}px`;
        menu.style.top = `${Math.max(7, Math.min(top, panel.clientHeight - menu.offsetHeight - 7))}px`;
        menuActions.firstElementChild.focus({preventScroll: true});
    }

    async function moderateThread(action) {
        const id = moderatorTarget;
        const item = target === id ? conversation : threadById.get(id);
        if (!allowedActions(item).includes(action)) return;
        const key = draftKey();
        menuActions.querySelectorAll('button').forEach(button => { button.disabled = true; });
        try {
            const result = await request(`${base}/conversations/${encodeURIComponent(id)}/moderation/${action}`, 'POST');
            if (key !== draftKey() || panel.hidden) return;
            closeMenu(true);
            revision++;
            if (target === id && result.conversation) conversation = result.conversation;
            notice = 'Modération mise à jour.';
            renderView();
            refresh();
        } catch (error) {
            if (key !== draftKey() || panel.hidden) return;
            closeMenu(true);
            showFailure(error);
        }
    }

    function stopRelay() {
        relayVersion++;
        relayPending = false;
        relayConnected = false;
        clearTimeout(relayTimer);
        relayTimer = null;
        source?.close();
        source = null;
    }

    function reconnectRelay(delay) {
        stopRelay();
        if (!active() || authExpired) return;
        relayTimer = setTimeout(() => {
            relayTimer = null;
            connectRelay();
        }, delay);
    }

    async function connectRelay() {
        if (!window.EventSource || !active() || authExpired || source || relayPending || relayTimer !== null) return;
        const version = relayVersion;
        relayPending = true;
        try {
            const result = await request(`${base}/relais${channel === 'direct' ? '?direct=1' : ''}`);
            if (version !== relayVersion || !active()) return;
            if (!result.url) {
                reconnectRelay(30000);
                return;
            }
            const url = new URL(result.url, location.href);
            if (url.protocol !== 'https:' && !(url.protocol === 'http:' && url.origin === location.origin)) return;
            const current = new EventSource(url);
            source = current;
            current.addEventListener('open', () => {
                if (current !== source) return;
                relayConnected = true;
                refresh();
            });
            current.addEventListener('update', () => {
                if (current !== source) return;
                refresh();
                checkDirectPresence(12000);
            });
            current.addEventListener('error', () => {
                if (current === source) reconnectRelay(12000);
            });
            relayTimer = setTimeout(() => reconnectRelay(50), 100000);
        } catch (error) {
            if (version !== relayVersion) return;
            if (error.status === 401 || error.status === 419) showFailure(error);
            else reconnectRelay(20000);
        } finally {
            if (version === relayVersion) relayPending = false;
        }
    }

    function beginSync() {
        refresh();
        connectRelay();
        checkDirectPresence();
        clearInterval(pollTimer);
        pollTimer = setInterval(() => {
            if (active() && !relayConnected) refresh();
            checkDirectPresence();
        }, 7000);
    }

    function closeChat() {
        panel.hidden = true;
        revision++;
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Ouvrir le tchat MayttSup');
        closeMenu(false);
        clearInterval(pollTimer);
        clearTimeout(muteTimer);
        stopRelay();
        const sourceButton = externalTrigger?.isConnected ? externalTrigger : toggle;
        externalTrigger = null;
        sourceButton.focus({preventScroll: true});
    }

    function openChat() {
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', 'Fermer le tchat MayttSup');
        close.focus({preventScroll: true});
        if (authenticated) {
            if (!conversation && !threadById.size) notice = 'Chargement…';
            input.value = drafts.get(draftKey()) || '';
            if (authExpired) notice = 'Ta session a expiré.';
            renderView();
            beginSync();
        }
    }

    toggle.addEventListener('click', () => {
        if (panel.hidden) openChat();
        else closeChat();
    });
    close.addEventListener('click', closeChat);
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || panel.hidden || (document.activeElement !== document.body && !widget.contains(document.activeElement))) return;
        event.stopPropagation();
        if (menu && !menu.hidden) closeMenu(true);
        else closeChat();
    });
    if (!authenticated) return;

    for (const button of channels) {
        button.addEventListener('click', () => switchChannel(button.dataset.chatChannel));
    }
    composer.addEventListener('submit', sendMessage);
    input.addEventListener('input', () => {
        drafts.set(draftKey(), input.value);
        renderView();
    });
    input.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing || event.ctrlKey || event.altKey || event.metaKey) return;
        event.preventDefault();
        if (!send.disabled) composer.requestSubmit();
    });
    moreMessages.addEventListener('click', pageMessages);
    moreThreads.addEventListener('click', pageThreads);
    log.addEventListener('click', event => {
        const button = event.target.closest('[data-chat-delete-message]');
        if (button) deleteMessage(button);
    });
    back.addEventListener('click', () => selectThread(null));
    moderate.addEventListener('click', () => openMenu(conversation, moderate));
    threads.addEventListener('click', event => {
        const open = event.target.closest('[data-chat-open-thread]');
        const options = event.target.closest('[data-chat-options]');
        if (open) selectThread(open.dataset.chatOpenThread);
        if (options) openMenu(threadById.get(options.dataset.chatOptions), options);
    });
    panel.addEventListener('contextmenu', event => {
        if (!staff || channel !== 'support') return;
        const row = event.target.closest('[data-chat-thread]');
        const messageElement = event.target.closest('[data-chat-message-id]');
        const item = row ? threadById.get(row.dataset.chatThread) : event.target.closest('.chat-header, [data-chat-member-message]') ? conversation : null;
        if (!allowedActions(item).length) return;
        event.preventDefault();
        openMenu(item, row ? row.querySelector('[data-chat-options]') : moderate, event,
            messageElement ? messages.get(messageElement.dataset.chatMessageId) : null);
    });
    menuActions.addEventListener('click', event => {
        const remove = event.target.closest('[data-chat-delete-message]');
        if (remove) {
            deleteMessage(remove);
            return;
        }
        const action = event.target.closest('[data-chat-action]')?.dataset.chatAction;
        if (action) moderateThread(action);
    });
    document.addEventListener('click', event => {
        const openDirect = admin && event.target.closest('[data-chat-open-direct]');
        if (openDirect) {
            externalTrigger = openDirect;
            switchChannel('direct', openDirect.dataset.chatOpenDirect, true);
            if (panel.hidden) openChat();
            else close.focus({preventScroll: true});
        }
        if (!menu.hidden && !menu.contains(event.target) && !moderatorTrigger?.contains(event.target)) closeMenu(false);
    });
    document.addEventListener('visibilitychange', () => {
        if (active()) beginSync();
        else {
            clearInterval(pollTimer);
            clearTimeout(muteTimer);
            stopRelay();
        }
    });
}

const chatWidget = document.querySelector('[data-chat-widget]');
if (chatWidget) mountChat(chatWidget);
