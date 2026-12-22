(() => {
    const launcher = document.querySelector('.support-fab');
    const panel = document.getElementById('support-panel');
    const form = document.getElementById('support-form');
    const log = document.getElementById('support-log');
    if (!launcher || !panel || !form || !log) return;

    if (!window.AgentConversation) return;
    const close = panel.querySelector('.support-panel__close');
    const message = form.elements.message;
    const controls = form.querySelectorAll('textarea, button, input[type=checkbox]');
    const viewport = window.visualViewport;
    const chat = new window.AgentConversation(panel, '/support/ask', form.elements._csrf.value);
    const clear = document.getElementById('support-clear');
    const feedback = document.getElementById('support-feedback');
    const intro = log.firstElementChild;
    const introduction = intro.textContent;
    const prompts = document.getElementById('support-prompts');
    const summary = prompts.querySelector('summary');
    const promptLabel = summary.textContent;
    const send = form.querySelector('.support-panel__compose button[type=submit]');
    const sendLabel = send.textContent;
    let suggestedDraft = null;
    const pageLauncher = document.getElementById('support-page-launch');
    let returnFocus = launcher;
    let loading = null;
    let retry = null;
    let unreadReply = null;
    const ticketKey = panel.dataset.supportKey + ':pending-ticket';
    let pendingTicket = readStorage(ticketKey);


    // A deliberate, anonymous public read. Never send a draft or add it to agent history.
    const directory = document.getElementById('support-directory');
    const records = document.getElementById('support-records');
    let currentRead = null;
    function resetDirectory(move = true) {
        if (!directory) return;
        currentRead?.abort();
        currentRead = null;
        records.replaceChildren();
        records.hidden = true;
        for (const button of directory.querySelectorAll('[data-directory]')) {
            button.setAttribute('aria-expanded', 'false');
        }
        if (move) intro.after(directory);
    }

    if (directory && records) {
        const topics = new Map([
            ['programmes', ['/api/v1/public/programmes', 30, '/campaigns', 'Explore all programmes']],
            ['fees', ['/api/v1/public/consultation-fees', 20, '/contact#consultation-fees', 'Consultation details']],
            ['practitioners', ['/api/v1/public/practitioners', 40, '/#team', 'Meet the team']],
        ]);
        function field(value, length, optional = false) {
            if (typeof value !== 'string' || value.length > length || (!optional && !value.trim())) throw Error();
            return value.trim();
        }
        function rowFor(topic, item) {
            const row = document.createElement('li');
            const heading = document.createElement(topic === 'programmes' ? 'a' : 'strong');
            const detail = document.createElement('span');
            if (topic === 'programmes') {
                const path = field(item.url, 131);
                if (!/^\/campaigns\/[a-z0-9]+(?:-[a-z0-9]+)*$/.test(path)) throw Error();
                heading.href = path;
                heading.textContent = field(item.title, 200);
                detail.textContent = field(item.duration, 80, true);
            } else if (topic === 'fees') {
                heading.textContent = field(item.title, 100);
                detail.textContent = field(item.display_price, 40).replace(/^₹/, 'INR ') + ' · ' + field(item.duration, 40);
            } else {
                heading.textContent = field(item.name, 200);
                detail.textContent = [field(item.speciality, 300, true), field(item.credentials, 1000, true)]
                    .filter(Boolean).join(' · ');
            }
            row.append(heading);
            if (detail.textContent) row.append(detail);
            return row;
        }
        async function browse(button) {
            const topic = button.dataset.directory;
            const spec = topics.get(topic);
            if (!spec) return;
            const expanded = button.getAttribute('aria-expanded') === 'true';
            resetDirectory(false);
            button.focus({preventScroll:true});
            if (expanded) return;
            const [path, limit, destination, label] = spec;
            const request = currentRead = new AbortController();
            const timer = setTimeout(() => request.abort(), 8000);
            const note = document.createElement('p');
            note.setAttribute('role', 'status');
            note.textContent = 'Loading published information…';
            const more = document.createElement('a');
            more.href = destination;
            more.textContent = label;
            records.replaceChildren(note, more);
            records.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            prompts.open = false;
            revealReply(directory);
            try {
                const response = await fetch(path, {
                    credentials: 'omit', mode: 'same-origin', referrerPolicy: 'no-referrer',
                    redirect: 'error', cache: 'no-store', signal: request.signal, headers: {Accept: 'application/json'},
                });
                if (!response.ok || !/^application\/json(?:;|$)/i.test(response.headers.get('Content-Type'))) throw Error();
                const rows = (await response.json())?.[topic];
                if (currentRead !== request) return;
                if (!Array.isArray(rows) || rows.length > limit) throw Error();
                const list = document.createElement('ul');
                list.append(...rows.map(item => rowFor(topic, item)));
                note.textContent = rows.length === 0 ? 'No entries are published.'
                    : topic === 'fees' ? 'Consultation fees only. An enquiry does not book a time or start a payment.'
                    : 'Published ' + (topic === 'programmes' ? 'programmes' : 'team profiles');
                if (rows.length) more.before(list);
            } catch {
                if (currentRead === request) {
                    note.textContent = 'Could not load this list. Try again or open the page below.';
                    const retryRead = document.createElement('button');
                    retryRead.type = 'button';
                    retryRead.textContent = 'Try again';
                    retryRead.addEventListener('click', () => {
                        button.setAttribute('aria-expanded', 'false');
                        browse(button);
                    });
                    more.before(retryRead);
                }
            } finally {
                clearTimeout(timer);
                if (currentRead === request && !panel.hidden && directory.contains(document.activeElement)) {
                    revealReply(directory);
                }
            }
        }
        for (const button of directory.querySelectorAll('[data-directory]')) {
            button.addEventListener('click', () => browse(button));
        }
        directory.hidden = false;
    }

    function readStorage(key) {
        try {
            return JSON.parse(sessionStorage.getItem(key));
        } catch {
            return null;
        }
    }

    function writeStorage(key, value) {
        try {
            if (value === null) sessionStorage.removeItem(key);
            else sessionStorage.setItem(key, JSON.stringify(value));
        } catch {
            // Storage can be disabled. The active page retains its in-memory state.
        }
    }

    async function prepareTicket(question) {
        const bytes = new TextEncoder().encode(question);
        const digest = await crypto.subtle.digest('SHA-256', bytes);
        const fingerprint = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
        if (pendingTicket?.fingerprint !== fingerprint || !/^[a-f0-9]{32}$/.test(pendingTicket.id)) {
            const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
            pendingTicket = { fingerprint, id };
            writeStorage(ticketKey, pendingTicket);
        }
        return pendingTicket.id;
    }

    // Session history may predate a module change. Use this page's flags, not the owner's menu choices.
    const supportPages = new Set([
        '/', '/#team', '/about', '/login', '/support', '/contact', '/contact#contact-form', '/contact#consultation-fees',
    ]);
    if (form.querySelector('.support-panel__handoff')) supportPages.add('/account/therapy');

    function isActionPath(path) {
        if (typeof path !== 'string' || path.length > 256) return false;
        if (supportPages.has(path)) return true;
        if (panel.dataset.programmes === '1' && (
            /^\/#programs(?:-[a-z0-9]+)*$/.test(path) ||
            /^\/campaigns(?:\/[a-z0-9]+(?:-[a-z0-9]+)*(?:#campaign-enquiry)?)?$/.test(path)
        )) return true;
        return panel.dataset.blog === '1' && /^\/blog(?:\/(?:category\/)?[a-z0-9]+(?:-[a-z0-9]+)*)?$/.test(path);
    }

    function appendMessage(turn, speaker, value) {
        const line = document.createElement('p');
        line.className = speaker === 'You' ? 'support-message support-message--customer' : 'support-message';
        if (speaker === 'Support unavailable') line.className += ' support-message--error';
        const label = document.createElement('strong');
        label.textContent = speaker + ':';
        line.append(label, ' ' + value);
        turn.append(line);
        return line;
    }

    // Only the current page configuration supplies the destination and draft.
    // A saved or newly returned action can select an approved topic, nothing else.
    const review = document.getElementById('support-whatsapp-review');
    const toggleHandoff = document.getElementById('support-whatsapp-toggle');
    const topic = document.getElementById('support-whatsapp-topic');
    const draft = document.getElementById('support-whatsapp-message');
    const openWhatsApp = document.getElementById('support-whatsapp-open');
    const handoffError = document.getElementById('support-whatsapp-error');
    const destination = review?.dataset.destination;
    const topics = new Map();
    let handoffSource = null;
    let check = null;

    function resetCheck() {
        check?.abort();
        check = null;
        openWhatsApp.disabled = false;
        openWhatsApp.textContent = 'Open WhatsApp';
        handoffError.hidden = true;
    }

    function closeReview(focus = true) {
        if (!handoffSource) return;
        resetCheck();
        review.hidden = true;
        form.hidden = false;
        handoffSource.setAttribute('aria-expanded', 'false');
        if (focus) (handoffSource.isConnected ? handoffSource : toggleHandoff).focus();
        handoffSource = null;
    }

    function reviewTopic(source, key) {
        if (!topics.has(key)) return;
        closeReview(false);
        handoffSource = source;
        source.setAttribute('aria-expanded', 'true');
        topic.value = key;
        draft.textContent = topics.get(key);
        form.hidden = true;
        review.hidden = false;
        topic.focus();
    }

    if (review && /^https:\/\/wa\.me\/[1-9]\d{7,14}$/.test(destination)) {
        for (const option of topic.options) topics.set(option.value, option.dataset.message);
        toggleHandoff.addEventListener('click', () => reviewTopic(toggleHandoff, 'general'));
        document.getElementById('support-whatsapp-cancel').addEventListener('click', () => closeReview());
        topic.addEventListener('change', () => {
            resetCheck();
            draft.textContent = topics.get(topic.value) || '';
        });
        openWhatsApp.addEventListener('click', async () => {
            const key = topic.value;
            if (check || !topics.has(key)) return;
            const active = new AbortController();
            check = active;
            const timer = setTimeout(() => active.abort(), 10000);
            handoffError.hidden = true;
            openWhatsApp.disabled = true;
            openWhatsApp.textContent = 'Checking…';
            try {
                const response = await fetch('/support/ask', {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: { Accept: 'application/json' }, signal: active.signal,
                    body: new URLSearchParams({ intent: 'handoff', topic: key, _csrf: form.elements._csrf.value }),
                });
                const result = await response.json();
                if (check !== active || topic.value !== key) return;
                const encoded = encodeURIComponent(topics.get(key)).replace(/[!'()*]/g, c => '%' + c.charCodeAt(0).toString(16).toUpperCase());
                const expected = destination + '?text=' + encoded;
                if (!response.ok || result.url !== expected) throw Error();
                const link = document.createElement('a');
                link.href = expected;
                link.rel = 'noreferrer noopener';
                link.referrerPolicy = 'no-referrer';
                link.click();
            } catch {
                if (check === active) handoffError.hidden = false;
            } finally {
                clearTimeout(timer);
                if (check === active) {
                    check = null;
                    openWhatsApp.disabled = false;
                    openWhatsApp.textContent = 'Open WhatsApp';
                }
            }
        });
    } else if (toggleHandoff) {
        toggleHandoff.remove();
    }

    function appendActions(turn, actions) {
        const links = document.createElement('div');
        links.className = 'support-actions';
        for (const action of actions) {
            if (action.type === 'whatsapp') {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-sm btn-outline support-action-btn support-whatsapp-action';
                button.dataset.topic = action.topic;
                button.textContent = 'Continue on WhatsApp';
                button.setAttribute('aria-controls', review.id);
                button.setAttribute('aria-expanded', 'false');
                button.addEventListener('click', () => reviewTopic(button, action.topic));
                links.append(button);
                continue;
            }
            const link = document.createElement('a');
            link.className = 'btn btn-sm btn-outline support-action-btn';
            link.href = action.path;
            link.textContent = action.label;
            links.append(link);
        }
        if (links.childElementCount) turn.append(links);
    }

    function replyLabel(mode) {
        if (mode === 'verified_form') return 'Verified enquiry form';
        return mode === 'application_action' ? 'Support action' : 'Support AI';
    }

    function appendSources(turn, sources) {
        const paths = Array.isArray(sources) ? [...new Set(sources.filter(isActionPath))].slice(0, 5) : [];
        appendActions(turn, paths.map(path => ({
            path, label: path.endsWith('#campaign-enquiry')
                ? 'Enquiry form · ' + path.slice('/campaigns/'.length, -'#campaign-enquiry'.length).replace(/-/g, ' ')
                : 'Source: ' + path,
        })));
    }

    function appendArchiveStatus(turn, status) {
        if (status !== 'saved' && status !== 'unavailable') return;
        const receipt = document.createElement('small');
        receipt.className = 'support-archive-receipt';
        receipt.dataset.saved = String(status === 'saved');
        receipt.textContent = status === 'saved'
            ? 'Conversation saved for follow-up.'
            : 'We could not confirm that the conversation was saved.';
        turn.append(receipt);
    }

    function fitViewport() {
        if (!viewport || panel.hidden) return;
        const inset = document.documentElement.clientHeight - viewport.height - viewport.offsetTop;
        panel.style.setProperty('--support-keyboard-inset', Math.max(0, inset) + 'px');
    }

    function revealReply(line) {
        // A hidden panel has no layout. Position a newly arrived answer on the next open.
        unreadReply = panel.hidden ? line : null;
        if (panel.hidden) return;
        log.scrollTop = log.scrollHeight;
        if (!line) return;
        const offset = line.getBoundingClientRect().top - log.getBoundingClientRect().top;
        if (offset < 0) log.scrollTop += offset - 8;
    }

    function toggle(open, source = launcher) {
        if (open) returnFocus = source;
        else closeReview(false);
        panel.hidden = !open;
        launcher.setAttribute('aria-expanded', String(open));
        pageLauncher?.setAttribute('aria-expanded', String(open));
        (open ? close : returnFocus).focus();
        if (open) {
            restore().catch(historyError);
            fitViewport();
            if (unreadReply) revealReply(unreadReply);
        }
    }

    function validActions(actions) {
        if (!Array.isArray(actions)) return [];
        return actions.filter(action =>
            (action?.type === 'navigate' && typeof action.label === 'string' && isActionPath(action.path)) ||
            (action?.type === 'whatsapp' && topics.has(action.topic))
        );
    }

    // Clear earlier browser transcripts, including those left behind by a signed-out account.
    try {
        for (let i = sessionStorage.length - 1; i >= 0; i--) {
            const key = sessionStorage.key(i);
            if (/^nebo-support-chat-(?:guest|[a-f0-9]{64})(?::turns-v2)?$/.test(key)) sessionStorage.removeItem(key);
        }
    } catch {
        // The current conversation lives in the PHP session when local storage is blocked.
    }

    async function restore() {
        if (!chat.hasTurns) return;
        if (loading) return loading;
        loading = chat.request('history').then(turns => {
            intro.textContent = introduction;
            let latestReply;
            for (const entry of turns) {
                const turn = document.createElement('div');
                turn.className = 'support-turn';
                appendMessage(turn, 'You', entry.question);
                latestReply = appendMessage(turn, replyLabel(entry.response.response_mode), entry.response.reply);
                appendActions(turn, validActions(entry.response.actions));
                if (['verified_form', 'model_with_retrieval'].includes(entry.response.response_mode)) appendSources(turn, entry.response.sources);
                appendArchiveStatus(turn, entry.response.archive_status);

                log.append(turn);
            }
            chat.hasTurns = false;
            clear.hidden = turns.length === 0;
            prompts.open = turns.length === 0;
            if (latestReply) revealReply(latestReply);
        }).finally(() => { loading = null; });
        return loading;
    }

    function historyError() {
        intro.textContent = 'Could not load your conversation. Reload this page to reconnect.';
    }

    clear.addEventListener('click', async () => {
        if (form.dataset.busy === 'true' || loading) return;
        closeReview(false);
        form.dataset.busy = 'true';
        clear.disabled = true;
        try {
            await chat.request('clear');
            intro.textContent = introduction;
            log.replaceChildren(intro);
            resetDirectory();
            clear.hidden = true;
            prompts.open = true;
            retry = null;
            unreadReply = null;
            if (form.elements.archive_session) form.elements.archive_session.checked = false;
            message.value = '';
            suggestedDraft = null;
            refreshComposer();
            message.focus();
        } catch {
            historyError();
        } finally {
            clear.disabled = false;
            form.dataset.busy = 'false';
        }
    });

    launcher.hidden = false;
    launcher.addEventListener('click', () => toggle(panel.hidden));
    if (pageLauncher) {
        pageLauncher.hidden = false;
        pageLauncher.addEventListener('click', () => toggle(panel.hidden, pageLauncher));
    }
    close.addEventListener('click', () => toggle(false));
    viewport?.addEventListener('resize', fitViewport);
    viewport?.addEventListener('scroll', fitViewport);
    panel.addEventListener('keydown', event => {
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (handoffSource) closeReview();
            else toggle(false);
        } else if (event.target === message && event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            if (!event.repeat && form.dataset.busy !== 'true') form.requestSubmit();
        }
    });
    function refreshComposer() {
        send.textContent = retry?.canRetry && retry.question === message.value.trim() ? 'Retry' : sendLabel;
        if (summary.textContent !== promptLabel) summary.textContent = promptLabel;
        if (feedback && form.dataset.busy !== 'true') feedback.textContent = '';
    }

    message.addEventListener('input', () => {
        suggestedDraft = null;
        refreshComposer();
    });
    for (const starter of form.querySelectorAll('[data-support-prompt]')) {
        starter.addEventListener('click', () => {
            // Only another untouched suggestion may replace a failed quick question.
            if (message.value.trim() && message.value !== suggestedDraft) {
                summary.textContent = 'Send or clear your draft first';
                if (feedback) feedback.textContent = summary.textContent;
                message.focus();
                return;
            }
            suggestedDraft = starter.dataset.supportPrompt;
            message.value = suggestedDraft;
            form.requestSubmit();
        });
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.dataset.busy === 'true') return;

        const data = new FormData(form);
        const question = String(data.get('message') || '').trim();
        if (!question) {
            message.value = '';
            message.focus();
            message.reportValidity();
            return;
        }
        const isTicket = event.submitter?.value === 'ticket';
        const archiveConsent = form.elements.archive_session?.checked === true;
        form.dataset.busy = 'true';
        try {
            await restore();
        } catch {
            form.dataset.busy = 'false';
            historyError();
            return;
        }
        if (form.contains(document.activeElement)) log.focus({ preventScroll: true });
        clear.disabled = true;
        for (const control of controls) control.disabled = true;
        resetDirectory();
        const sameRequest = retry?.question === question && retry.isTicket === isTicket;
        const id = sameRequest ? retry.id : chat.turnId();
        const turn = sameRequest ? retry.turn : document.createElement('div');
        turn.className = 'support-turn';
        if (sameRequest) turn.replaceChildren();
        else log.append(turn);
        appendMessage(turn, 'You', question);
        data.set('conversation', chat.id);
        data.set('turn_id', id);
        form.reset();
        refreshComposer();
        if (form.elements.archive_session) form.elements.archive_session.checked = archiveConsent;
        const progress = typeof window.AgentRequestStatus?.start === 'function'
            ? window.AgentRequestStatus.start(turn)
            : null;
        log.setAttribute('aria-busy', 'true');
        if (feedback) feedback.textContent = isTicket ? 'Sending to the team.' : 'Waiting for a response.';
        log.scrollTop = log.scrollHeight;

        const abort = new AbortController();
        const timeout = setTimeout(() => abort.abort(), 35000);
        let failed = false;
        let canRetry = !isTicket;
        let openPath = null;
        let traceId = null;
        let reply = '';
        let responseLine;
        clear.hidden = false;
        prompts.open = false;
        let actions = [];
        try {
            if (isTicket) {
                data.set('intent', 'ticket');
                data.set('request_id', await prepareTicket(question));
            }
            const response = await fetch('/support/ask', { method: 'POST', headers: { Accept: 'application/json' }, body: data, signal: abort.signal });
            traceId = response.headers.get('X-Agent-Trace');
            if (response.status >= 400 && response.status < 500 && ![408, 429].includes(response.status)) canRetry = false;
            const result = await response.json();
            failed = !response.ok || result.response_mode === 'unavailable' || !!result.error || typeof result.reply !== 'string' || !result.reply.trim();
            if (isTicket && !failed && (result.response_mode !== 'application_action' ||
                typeof result.ticket_id !== 'string' || !/^(?:[a-f0-9]{16}|[a-f0-9]{32})$/.test(result.ticket_id))) {
                throw Error('Missing ticket receipt');
            }
            actions = validActions(result.actions);
            reply = failed ? String(result.error || 'Unable to answer right now.') : result.reply;
            responseLine = appendMessage(turn, failed ? 'Support unavailable' : replyLabel(result.response_mode), reply);
            appendActions(turn, actions);
            if (!failed && result.response_mode === 'model_with_retrieval') {
                if (!window.BapxA2ui?.append(turn, result.a2ui)) {
                    const note = document.createElement('small');
                    note.className = 'support-source-note';
                    note.textContent = 'AI response using retrieved records';
                    turn.append(note);
                }
            }
            if (!failed && ['verified_form', 'model_with_retrieval'].includes(result.response_mode)) appendSources(turn, result.sources);
            if (!failed && isTicket) {
                pendingTicket = null;
                writeStorage(ticketKey, null);
            }
            appendArchiveStatus(turn, result.archive_status);
            if (!failed && result.response_mode === 'application_action' && actions.some(action => action.type === 'navigate' && action.path === result.open)) openPath = result.open;
        } catch {
            failed = true;
            const guidance = isTicket
                ? 'We could not confirm receipt. Use Send to team again with the same message to check or retry.'
                : abort.signal.aborted
                    ? 'Support took too long to respond. Please try again.'
                    : 'Unable to answer right now. Please try again.';
            reply = guidance;
            responseLine = appendMessage(turn, 'Support unavailable', reply);
        } finally {
            clearTimeout(timeout);
            if (progress) progress.finish(failed);
            if (failed && /^[a-f0-9]{16}$/.test(traceId || '')) {
                const reference = document.createElement('small');
                reference.textContent = 'Trace ' + traceId;
                turn.append(reference);
            }
            form.dataset.busy = 'false';
            clear.disabled = false;
            for (const control of controls) control.disabled = false;
            if (feedback) feedback.textContent = '';
            log.setAttribute('aria-busy', 'false');
            if (failed) {
                message.value = question;
                if (!panel.hidden && document.activeElement === log) message.focus({ preventScroll: true });
            }
            const browsing = directory && (!records.hidden || directory.contains(document.activeElement));
            if (failed && !isTicket && directory && !browsing) turn.append(directory);
            if (!failed || isTicket) suggestedDraft = null;
            retry = failed ? { question, id, isTicket, turn, canRetry } : null;
            refreshComposer();
            if (!browsing) revealReply(responseLine);
            if (openPath) location.assign(openPath);
        }
    });
})();
