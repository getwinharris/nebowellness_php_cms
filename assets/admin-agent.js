(function () {
    'use strict';
    const input = document.getElementById('agent-input');
    const form = document.getElementById('agent-form');
    const messages = document.getElementById('agent-messages');
    const submit = document.getElementById('agent-submit');
    const suggestions = document.getElementById('agent-suggestions');
    const suggestionGroup = document.getElementById('agent-suggestion-group');
    const composer = document.getElementById('agent-composer-wrap');
    const status = document.getElementById('agent-composer-status');
    const uploadBtn = document.getElementById('agent-upload-btn');
    const clear = document.getElementById('agent-clear');
    const welcome = document.getElementById('agent-welcome');
    const attachment = document.getElementById('agent-attach-btn');
    const palette = document.getElementById('agent-palette');
    const shell = form.closest('.agent-shell');
    // A software keyboard can resize only the visual viewport. Pin the panel
    // to its visible area without resizing the page while the user pinch-zooms.
    function sizeWorkspace() {
        const viewport = window.visualViewport;
        const root = document.documentElement;
        const useVisual = viewport && viewport.scale === 1;
        const height = useVisual ? viewport.height : window.innerHeight;
        root.style.setProperty('--chat-height', height + 'px');
        root.style.setProperty('--chat-top', (useVisual ? viewport.offsetTop : 0) + 'px');
        root.dataset.chatViewport = height < 520 ? 'compact' : 'full';
    }
    function closePalette(restoreFocus = false) {
        palette.open = false;
        if (restoreFocus) palette.querySelector('summary').focus();
    }
    palette.addEventListener('keydown', event => {
        if (event.key === 'Escape' && palette.open) {
            event.preventDefault();
            closePalette(true);
        }
    });
    document.addEventListener('pointerdown', event => {
        if (palette.open && !palette.contains(event.target)) closePalette();
    });
    document.addEventListener('focusin', event => {
        if (palette.open && !palette.contains(event.target)) closePalette();
    });
    const directory = document.getElementById('agent-directory');
    const browse = document.getElementById('agent-directory-toggle');
    const published = window.ChatDirectory?.(directory, () => { directory.scrollTop = 0; });
    function showDirectory(open, focus = false) {
        if (!published) return;
        if (open) {
            closePalette();
            closeMentions();
            directory.scrollTop = 0;
        } else published.reset();
        directory.hidden = !open;
        browse.setAttribute('aria-expanded', String(open));
        if (open) published.focus();
        else {
            if (deferredReveal && latestReply?.isConnected) revealReply(latestReply);
            deferredReveal = false;
            if (focus) browse.focus();
        }
    }
    if (published) {
        browse.hidden = false;
        browse.addEventListener('click', () => showDirectory(directory.hidden));
        document.getElementById('agent-directory-close').addEventListener('click', () => showDirectory(false,true));
        shell.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented || directory.hidden || palette.open) return;
            event.preventDefault();
            showDirectory(false,true);
        });
    }
    function showConversation(active) {
        closePalette();
        welcome.hidden = active;
        messages.hidden = !active;
        suggestionGroup.hidden = active;
    }
    const csrfToken = form.elements.namedItem('_csrf').value;

    // Owner-only aggregate reads are separate from both chat history and the public directory.
    const reports = document.getElementById('agent-reports');
    if (reports && typeof reports.showModal === 'function') {
        const open = document.getElementById('agent-report-open');
        const choices = Array.from(reports.querySelectorAll('[data-report]'));
        const refresh = reports.querySelector('[data-report-refresh]');
        const status = reports.querySelector('[role=status]');
        const metrics = reports.querySelector('dl');
        const source = reports.querySelector('a');
        const sources = {
            overview: ['/admin', 'Dashboard'],
            support: ['/admin/support-tickets', 'Support tickets'],
            therapy: ['/admin/contact-submissions', 'Contact enquiries'],
            appointments: ['/admin/appointments', 'Appointments']
        };
        const text = (value, limit) => typeof value === 'string' && value.trim() && Array.from(value).length <= limit;
        const validMetric = row => row && Object.keys(row).length === 2 && text(row.label, 60)
            && Number.isSafeInteger(row.value) && row.value >= 0;
        let active = choices[0];
        let pending;

        function reset() {
            pending?.abort();
            pending = null;
            metrics.hidden = source.hidden = true;
            metrics.replaceChildren();
            source.removeAttribute('href');
            status.textContent = '';
        }

        async function read(choice) {
            const key = choice.dataset.report;
            if (!Object.hasOwn(sources, key) || (key === 'therapy' && form.dataset.programmes !== '1')) return;
            const [path, label] = sources[key];
            reset();
            active = choice;
            choices.forEach(item => item.setAttribute('aria-pressed', String(item === active)));
            const request = pending = new AbortController();
            const timeout = setTimeout(() => request.abort(), 15000);
            status.textContent = 'Loading ' + choice.textContent + '…';
            refresh.setAttribute('aria-disabled', 'true');
            try {
                const response = await fetch(form.action, {
                    method: 'POST', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: {Accept: 'application/json'},
                    body: new URLSearchParams({_csrf: csrfToken, quick_report: key}),
                    signal: request.signal
                });
                if (response.status !== 200) throw new Error();
                const data = await response.json();
                if (pending !== request) return;
                if (!data || Object.keys(data).length !== 4 || data.report !== key || data.source !== path
                    || !text(data.scope, 160) || !Array.isArray(data.metrics) || data.metrics.length < 1
                    || data.metrics.length > 5 || !data.metrics.every(validMetric)) throw new Error();
                const cards = data.metrics.map(metric => {
                    const card = document.createElement('div');
                    const title = document.createElement('dt');
                    const count = document.createElement('dd');
                    title.textContent = metric.label;
                    count.textContent = metric.value.toLocaleString();
                    card.append(title, count);
                    return card;
                });
                metrics.replaceChildren(...cards);
                source.href = path;
                source.firstElementChild.textContent = label;
                metrics.hidden = source.hidden = false;
                status.textContent = data.scope;
            } catch {
                if (pending === request) status.textContent = 'Could not load this report. Refresh to try again.';
            } finally {
                clearTimeout(timeout);
                if (pending === request) {
                    pending = null;
                    refresh.removeAttribute('aria-disabled');
                }
            }
        }

        open.hidden = false;
        open.addEventListener('click', () => {
            reports.showModal();
            read(choices[0]);
        });
        choices.forEach(choice => choice.addEventListener('click', () => {
            if (choice !== active) read(choice);
        }));
        refresh.addEventListener('click', () => { if (!pending) read(active); });
        reports.querySelector('[data-report-close]').addEventListener('click', () => reports.close());
        reports.addEventListener('close', () => {
            if (reports.open) return;
            reset();
            // A queued close event must not steal focus from the next keyboard action.
            if (document.activeElement === document.body || reports.contains(document.activeElement)) {
                open.focus({preventScroll: true});
            }
        });
        window.addEventListener('pagehide', () => {
            reset();
            reports.close();
        });
    }

    const blogEnabled = form.dataset.blog === '1';
    const chat = new window.AgentConversation(form, form.action, csrfToken);
    composer.hidden = false;
    sizeWorkspace();
    window.addEventListener('resize', sizeWorkspace);
    window.visualViewport?.addEventListener('resize', sizeWorkspace);
    window.visualViewport?.addEventListener('scroll', sizeWorkspace);
    window.addEventListener('pageshow', sizeWorkspace);
    showConversation(false);
    clear.hidden = false;
    clear.addEventListener('click', async function () {
        if (submit.disabled) return;
        if ((input.value.trim() || messages.querySelector('.agent-draft')) &&
            !window.confirm('Discard your unsaved message or article draft and start a new chat?')) return;
        submit.disabled = true;
        clear.disabled = true;
        input.disabled = true;
        uploadBtn.disabled = true;
        if (attachment) attachment.disabled = true;
        try {
            await chat.request('clear');
        } catch {
            status.classList.remove('sr-only');
            status.textContent = 'Could not start a new chat. Reload this page to reconnect.';
            return;
        } finally {
            submit.disabled = false;
            clear.disabled = false;
            input.disabled = false;
            uploadBtn.disabled = false;
            if (attachment) attachment.disabled = false;
        }
        resultJump.hidden = true;
        latestReply = null;
        showDirectory(false);
        messages.replaceChildren();
        showConversation(false);
        input.value = '';
        delete suggestions.dataset.inserted;
        autoGrow();
        status.textContent = '';
        closeMentions();
        input.focus();
    });

    function escapeHtml(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Minimal Markdown: escape first, then re-introduce a known-safe subset, so model
    // output can never inject HTML.
    function renderMarkdown(src) {
        let t = escapeHtml(src);
        t = t.replace(/```([\s\S]*?)```/g, (_, c) => '<pre><code>' + c.trim() + '</code></pre>');
        t = t.replace(/`([^`]+)`/g, '<code>$1</code>');
        t = t.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        t = t.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
        const lines = t.split('\n');
        let out = '', list = null;
        for (const raw of lines) {
            const line = raw.trimEnd();
            const ul = line.match(/^\s*[-*]\s+(.*)$/);
            const ol = line.match(/^\s*\d+\.\s+(.*)$/);
            if (ul) { if (list !== 'ul') { if (list) out += '</' + list + '>'; out += '<ul>'; list = 'ul'; } out += '<li>' + ul[1] + '</li>'; continue; }
            if (ol) { if (list !== 'ol') { if (list) out += '</' + list + '>'; out += '<ol>'; list = 'ol'; } out += '<li>' + ol[1] + '</li>'; continue; }
            if (list) { out += '</' + list + '>'; list = null; }
            if (line.trim() === '') { out += ''; continue; }
            out += '<p>' + line + '</p>';
        }
        if (list) out += '</' + list + '>';
        return out;
    }

    const isModelReply = mode => ['model_direct', 'model_with_retrieval'].includes(mode);

    function identifyRow(row, content, who) {
        row.className = 'agent-row agent-row--' + who;
        if (who === 'user' || who === 'bot') {
            const avatar = document.createElement('div');
            avatar.className = 'agent-avatar agent-avatar--' + who;
            avatar.setAttribute('aria-hidden', 'true');
            avatar.textContent = who === 'user' ? 'You' : 'AI';
            row.prepend(avatar);
            content.className = 'agent-bubble agent-bubble--' + who;
        } else {
            content.className = 'agent-event agent-event--' + who;
            if (who === 'error') content.setAttribute('role', 'alert');
        }
    }

    function addRow(who, html, before = null) {
        const row = document.createElement('div');
        const bubble = document.createElement('div');
        bubble.innerHTML = html;
        row.appendChild(bubble);
        identifyRow(row, bubble, who);
        messages.insertBefore(row, before);
        messages.scrollTop = messages.scrollHeight;
        return bubble;
    }

    // Navigation belongs to this page. Literal record components never provide actions.
    const sourceLabels = new Map([
        ['/admin', 'Dashboard'], ['/admin/support-tickets', 'Support tickets'],
        ['/admin/contact-submissions', 'Contact enquiries'], ['/admin/therapy', 'Session requests'],
        ['/admin/consultants', 'Practitioners'], ['/#team', 'Team'],
        ['/contact', 'Contact details'], ['/contact#consultation-fees', 'Consultation fees'],
    ]);
    if (form.dataset.programmes === '1') {
        if (document.getElementById('agent-directory')?.hasAttribute('data-booking-open')) sourceLabels.set('/book', 'Book a consultation');
        sourceLabels.set('/admin/campaigns', 'Manage programmes');
        sourceLabels.set('/#programs', 'Programmes');
    }
    if (blogEnabled) sourceLabels.set('/admin/blog', 'Manage articles');

    function sourceLabel(path) {
        if (typeof path !== 'string' || path.length > 256) return '';
        if (sourceLabels.has(path)) return sourceLabels.get(path);
        const enquiry = /^\/campaigns\/([a-z0-9]+(?:-[a-z0-9]+)*)#campaign-enquiry$/.exec(path);
        if (enquiry && form.dataset.programmes === '1') return 'Enquiry form · ' + enquiry[1].replace(/-/g, ' ');
        const match = /^\/(blog|campaigns)\/([a-z0-9]+(?:-[a-z0-9]+)*)$/.exec(path);
        if (!match || form.dataset[match[1] === 'blog' ? 'blog' : 'programmes'] !== '1') return '';
        return (match[1] === 'blog' ? 'Article · ' : 'Programme · ') + match[2].replace(/-/g, ' ');
    }

    function renderAnswer(target, data, restored = false) {
        target.innerHTML = renderMarkdown(data.answer);
        if (data.answer_model) {
            const credit = document.createElement('small');
            credit.className = 'agent-trace-reference';
            credit.textContent = 'Answered by ' + data.answer_model;
            target.append(credit);
        }
        if (data.response_mode !== 'model_with_retrieval') return;
        if (!restored && data.a2ui) window.BapxA2ui?.append(target, data.a2ui);

        if (!Array.isArray(data.sources)) return;
        const links = document.createElement('div');
        links.className = 'agent-result-links';
        links.setAttribute('role', 'group');
        links.setAttribute('aria-label', 'Sources for this reply');
        for (const path of new Set(data.sources.slice(0, 12))) {
            const label = sourceLabel(path);
            if (!label) continue;
            const link = document.createElement('a');
            link.href = path;
            link.textContent = label;
            links.append(link);
        }
        if (links.childElementCount) {
            const heading = document.createElement('strong');
            heading.textContent = 'Sources';
            links.prepend(heading);
            target.append(links);
        }
    }

    // Keep long replies readable from the top without taking focus away from the composer.
    const resultJump = document.getElementById('agent-result-jump');
    let latestReply, deferredReveal = false;
    function revealReply(bubble) {
        latestReply = bubble;
        bubble.tabIndex = -1;
        resultJump.textContent = bubble.classList.contains('agent-event--error') ? 'Review request'
            : bubble.classList.contains('agent-event') ? 'View result' : 'Read latest reply';
        resultJump.hidden = false;
        // Only reposition a hidden transcript for a newly arrived answer, not a normal round trip.
        if (directory && !directory.hidden) {
            deferredReveal = true;
            return;
        }
        messages.scrollTop += bubble.parentElement.getBoundingClientRect().top - messages.getBoundingClientRect().top - 4;
    }
    resultJump.addEventListener('click', () => {
        if (!latestReply?.isConnected) return;
        showDirectory(false);
        revealReply(latestReply);
        latestReply.focus({preventScroll: true});
    });

    function appendTrace(target, traceId) {
        if (!/^[a-f0-9]{16}$/.test(traceId || '')) return;
        const reference = document.createElement('small');
        reference.textContent = 'Trace ' + traceId;
        reference.className = 'agent-trace-reference';
        target.append(reference);
    }

    function autoGrow() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 160) + 'px';
    }
    input.addEventListener('input', () => {
        delete suggestions.dataset.inserted;
        autoGrow();
    });

    function chooseTask(btn) {
        if (!btn || submit.disabled) return;
        closePalette();
        if (!input.value.trim() || input.value === suggestions.dataset.inserted) {
            status.textContent = '';
            input.value = btn.dataset.q === '/create-blog' ? '/create-blog ' : btn.dataset.q;
            suggestions.dataset.inserted = input.value;
            autoGrow();
        } else {
            status.classList.remove('sr-only');
            status.textContent = 'Clear your draft to choose another task.';
        }
        input.focus();
    }
    suggestions.addEventListener('click', event => chooseTask(event.target.closest('.agent-suggestion')));
    palette.addEventListener('click', event => {
        const shortcut = event.target.closest('[data-shortcut]');
        if (shortcut) chooseTask(Array.from(suggestions.children).find(task => task.dataset.task === shortcut.dataset.shortcut));
    });

    // ── Draft forms ────────────────────────────────────────────────────────
    // The agent hands back a filled-in form, never a saved record. It posts to the
    // same route the ordinary admin screens use, so nothing reaches the site until
    // the owner has read the draft and pressed Save.
    function buildDraftForm(draft) {
        if (!blogEnabled || draft.kind !== 'blog' || draft.action !== '/admin/blog/save') {
            return document.createTextNode('This draft is unavailable. Open the article editor to continue.');
        }
        const wrap = document.createElement('div');
        wrap.className = 'agent-draft';

        const note = document.createElement('p');
        note.className = 'agent-draft__note';
        note.textContent = draft.note || '';
        wrap.appendChild(note);

        const form = document.createElement('form');
        form.method = 'post';
        form.action = '/admin/blog/save';
        form.className = 'agent-draft__form';

        const csrf = document.createElement('input');
        csrf.type = 'hidden'; csrf.name = '_csrf';
        csrf.value = csrfToken;
        form.appendChild(csrf);
        // The model creates a new draft only. It cannot overwrite a live slug
        // or grant itself a revision token for an existing article.
        for (const [name,value] of [['revision','new'],['published','false']]) {
            const hidden=document.createElement('input');
            hidden.type='hidden'; hidden.name=name; hidden.value=value; form.appendChild(hidden);
        }

        const allowedFields = new Set(['title', 'slug', 'category', 'excerpt', 'content', 'seo_title', 'seo_description', 'og_image']);
        (draft.fields || []).forEach(function (field) {
            if (!allowedFields.delete(field.name)) return;
            const row = document.createElement('label');
            row.className = 'agent-draft__row';

            const label = document.createElement('span');
            label.className = 'agent-draft__label';
            label.textContent = field.label + (field.required ? ' *' : '');
            row.appendChild(label);

            const big = field.type === 'textarea' || field.type === 'markdown';
            const input = document.createElement(big ? 'textarea' : 'input');
            if (big) { input.rows = field.type === 'markdown' ? 12 : 3; } else { input.type = 'text'; }
            input.name = field.name;
            input.value = field.value || '';
            if (field.required) input.required = true;
            row.appendChild(input);

            if (field.hint) {
                const hint = document.createElement('span');
                hint.className = 'agent-draft__hint';
                hint.textContent = field.hint;
                row.appendChild(hint);
            }
            form.appendChild(row);
        });

        const actions = document.createElement('div');
        actions.className = 'agent-draft__actions';
        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'btn btn-primary btn-sm';
        save.textContent = 'Save hidden draft';
        actions.appendChild(save);
        form.appendChild(actions);

        wrap.appendChild(form);
        return wrap;
    }

    // ── @ attachments ──────────────────────────────────────────────────────
    const attachables = JSON.parse(document.getElementById('agent-attachables')?.textContent || '[]');
    const mentionBox = document.getElementById('agent-mentions');

    function closeMentions() {
        mentionBox.hidden = true;
        attachment?.setAttribute('aria-expanded', 'false');
    }

    function openMentions(query, picker = false) {
        const q = query.toLowerCase();
        const hits = attachables.filter(a => a.name.toLowerCase().includes(q)).slice(0, 8);
        if (!hits.length) { closeMentions(); return; }
        mentionBox.innerHTML = '';
        hits.forEach(function (hit) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'agent-mention';
            item.innerHTML = '<span class="agent-mention__name">@' + escapeHtml(hit.name) + '</span>'
                + '<span class="agent-mention__kind">' + escapeHtml(hit.kind) + '</span>';
            item.addEventListener('mousedown', event => event.preventDefault());
            item.addEventListener('click', function () {
                const end = input.selectionStart;
                const start = picker ? end : end - query.length - 1;
                const prefix = start && !/\s/.test(input.value[start - 1]) ? ' ' : '';
                delete suggestions.dataset.inserted;
                input.setRangeText(prefix + '@' + hit.name + ' ', start, picker ? input.selectionEnd : end, 'end');
                closeMentions();
                input.focus();
                autoGrow();
            });
            mentionBox.appendChild(item);
        });
        mentionBox.hidden = false;
        attachment?.setAttribute('aria-expanded', 'true');
    }
    attachment?.addEventListener('click', () => {
        closePalette();
        if (!mentionBox.hidden) {
            closeMentions();
            input.focus();
            return;
        }
        openMentions('', true);
        mentionBox.firstElementChild?.focus();
    });

    input.addEventListener('input', function () {
        const match = input.value.slice(0, input.selectionStart).match(/@([A-Za-z0-9._-]*)$/);
        if (match) { openMentions(match[1]); } else { closeMentions(); }
    });
    input.addEventListener('keydown', function (event) {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' && !mentionBox.hidden) {
            event.preventDefault();
            mentionBox.firstElementChild.focus();
        } else if (event.key === 'Escape') {
            closeMentions();
        } else if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            if (!submit.disabled) form.requestSubmit();
        }
    });
    mentionBox.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeMentions();
            input.focus();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const next = event.key === 'ArrowDown' ? event.target.nextElementSibling : event.target.previousElementSibling;
            (next || input).focus();
        }
    });
    form.addEventListener('focusout', function (event) {
        if (event.relatedTarget !== input && event.relatedTarget !== attachment && !mentionBox.contains(event.relatedTarget)) closeMentions();
    });

    // ── Upload ─────────────────────────────────────────────────────────────
    const uploadInput = document.getElementById('agent-upload-input');
    if (uploadBtn && uploadInput) {
        uploadBtn.addEventListener('click', function () {
            closePalette(true);
            if ((input.value.trim() || messages.querySelector('.agent-draft')) &&
                !window.confirm('Uploading reloads this page. Your unsaved message or article draft will be lost. Continue?')) return;
            uploadInput.click();
        });
        uploadInput.addEventListener('change', function () {
            if (uploadInput.files && uploadInput.files.length) {
                document.getElementById('agent-upload-form').submit();
            }
        });
    }

    // The owner opens trusted PHP forms. Nothing from a model reply can supply a
    // field, destination or save action, and setup text never becomes a turn.
    const setupTemplate = document.getElementById('agent-setup');
    const setupProviders = new Map(Array.from(document.querySelectorAll('template[data-setup-provider]'),
        item => [item.dataset.setupProvider, item]));
    function setupIntent(message) {
        const test = !/\b(live|production)\b/i.test(message) &&
            /\b(sandbox|test (?:mode|account|key|credentials?|environment|pair)|(?:cashfree|razorpay) test)\b/i.test(message);
        const providers = [
            [/\bcash\s*free\b/i, test ? 'cashfree-test' : 'cashfree-live'],
            [/\brazor\s*pay\b/i, test ? 'razorpay-test' : 'razorpay-live'],
            [/\bstripe\b/i, 'stripe'],
            [/\b(twilio|whatsapp|sms|otp)\b/i, 'twilio'],
            [/\b(page\s*speed|psi)\b/i, 'pagespeed'],
            [/\b(ga4|analytics|search console|google reporting|service account)\b/i, 'reports'],
            [/\b(gemini|gemma|ai|openai|anthropic|claude|llm|chatbot)\b/i, 'ai'],
            [/\b(google|oauth)\b/i, 'google'],
            [/\b(smtp|gmail|email|mail)\b/i, 'smtp'],
            [/\b(webrtc|turn server|turn credentials?)\b/i, 'turn'],
            [/\b(payment gateway|online payments?)\b/i, 'cashfree-live'],
        ];
        const provider = providers.find(([pattern]) => pattern.test(message))?.[1];
        const credentials = /\b(api[ _-]?keys?|credentials?|secret(?:s|[ _-]?keys?)?|passwords?|access tokens?|app id|private key)\b/i.test(message);
        const setup = /\b(set[ -]?up|configur(?:e|ed|ation|ing)|connect(?:ion)?|integrate|enable|install)\b/i.test(message);
        const manage = /\b(missing|add|replace|change|update|check|test)\b/i.test(message);
        const explicit = /\b(integrations?|keys?)\b/i.test(message);
        const probe = /\b(check|test)\b/i.test(message) && /\b(cash\s*free|razor\s*pay|stripe|twilio|smtp|webrtc|oauth)\b/i.test(message);
        const pasted = /\b(?:sk-(?:proj-)?|sk_(?:test|live)_|cfsk_|AIza|GOCSPX-|nebo_mcp_)[\w.-]{8,}|-----BEGIN [^-]*PRIVATE KEY-----|\b(?:secret|token|key|password)\s*[:=]\s*\S+/i.test(message);
        if (credentials || pasted || probe || (setup && provider) || ((setup || manage) && explicit) ||
            /^\/setup\b/i.test(message)) return provider || 'choose';
        return null;
    }
    function openSetup(provider) {
        showDirectory(false);
        showConversation(true);
        closeMentions();
        const existing = messages.querySelector('.agent-setup');
        if (existing) existing.closest('.agent-row').remove();
        const response = addRow('workflow', '');
        response.append(setupTemplate.content.cloneNode(true));
        const select = response.querySelector('[data-setup-select]');
        const body = response.querySelector('[data-setup-body]');
        if (select) {
            if (setupProviders.has(provider)) select.value = provider;
            else select.value = select.querySelector('[data-missing]')?.value || select.value;
            const render = () => {
                const template = setupProviders.get(select.value);
                body.replaceChildren(template.content.cloneNode(true));
            };
            select.addEventListener('change', render);
            render();
        }
        response.querySelector('[data-setup-close]').addEventListener('click', () => {
            response.parentElement.remove();
            if (latestReply === response) resultJump.hidden = true;
            if (!messages.childElementCount) showConversation(false);
            input.focus();
        });
        revealReply(response);
        (select || response).focus({preventScroll:true});
    }
    document.getElementById('agent-setup-open')?.addEventListener('click', () => openSetup('choose'));
    window.addEventListener('pagehide', () => {
        messages.querySelectorAll('.agent-setup form').forEach(element => element.reset());
    });

    async function askAgent(e, retryMessage = null, retryRow = null, id = chat.turnId()) {
        e.preventDefault();
        const msg = retryMessage ?? input.value.trim();
        if (!msg || submit.disabled) return false;
        const provider = setupIntent(msg);
        if (provider && setupTemplate) {
            input.value = '';
            delete suggestions.dataset.inserted;
            autoGrow();
            status.textContent = '';
            openSetup(provider);
            return false;
        }

        showDirectory(false);
        showConversation(true);
        if (retryMessage === null) {
            addRow('user', escapeHtml(msg).replace(/\n/g, '<br>'));
            input.value = ''; delete suggestions.dataset.inserted; autoGrow();
        }
        input.focus({ preventScroll: true });
        submit.disabled = true;
        clear.disabled = true;
        uploadBtn.disabled = true;
        closeMentions();
        resultJump.hidden = true;
        messages.setAttribute('aria-busy', 'true');
        status.classList.toggle('sr-only', typeof window.AgentRequestStatus?.start === 'function');
        status.textContent = 'Waiting for a response…';

        const thinking = addRow('pending', '', retryRow);
        if (retryRow) retryRow.remove();
        // The composer already announces status if the optional timer asset fails to load.
        const progress = typeof window.AgentRequestStatus?.start === 'function'
            ? window.AgentRequestStatus.start(thinking)
            : null;
        const response = document.createElement('div');
        thinking.appendChild(response);
        let failed = false, retry = false, mode, traceId;
        const abort = new AbortController();
        const timeout = setTimeout(() => abort.abort(), 35000);

        try {
            const body = new URLSearchParams({ message: msg, _csrf: csrfToken, conversation: chat.id, turn_id: id });
            const resp = await fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
                body: body,
                credentials: 'same-origin',
                signal: abort.signal
            });
            const data = await resp.json().catch(() => null);
            traceId = resp.headers.get('X-Agent-Trace');
            // Draft forms have no text answer. A model snapshot alone cannot establish success.
            const draft = data?.draft;
            const completeDraft = draft?.kind === 'blog' && draft.action === '/admin/blog/save' &&
                ['manual', 'generated', 'unavailable'].includes(draft.mode) && Array.isArray(draft.fields);
            const incomplete = !data || data.response_mode === 'unavailable' ||
                (draft ? !completeDraft : !isModelReply(data.response_mode) || typeof data.answer !== 'string' || !data.answer.trim());
            if (!resp.ok || data?.error || incomplete) {
                failed = true;
                retry = resp.status >= 500 || (resp.ok && incomplete && !data?.error);
                response.textContent = data?.error || (incomplete && resp.ok
                    ? 'No complete answer was available. Please try again.'
                    : 'The request failed. Please try again.');
            } else if (data.draft) {
                mode = data.draft.mode;
                response.appendChild(buildDraftForm(data.draft));
            } else {
                renderAnswer(response, data);
            }
            if (!failed && (data.archive_status || data.response_mode === 'model_with_retrieval')) {
                const info = document.createElement('small');
                info.className = 'crm-muted';
                info.textContent = [data.response_mode === 'model_with_retrieval' ? 'AI response using retrieved records' : '', data.archive_status === 'saved' ? 'Session archived' : data.archive_status === 'unavailable' ? 'Session archive unavailable' : ''].filter(Boolean).join(' · ');
                response.append(info);
            }
            const missing = data?.missing ?? data?.draft?.missing;
            if (Array.isArray(missing) && missing.length) {
                const warning = document.createElement('p');
                warning.textContent = 'Attachments not found: ' + missing.map(name => '@' + name).join(', ') + '. Type @ to see available items.';
                response.append(warning);
            }
        } catch (err) {
            failed = true;
            retry = true;
            response.textContent = abort.signal.aborted
                ? 'The request timed out. You can retry it.'
                : 'Could not reach the server. Check your connection and try again.';
        } finally {
            clearTimeout(timeout);
            identifyRow(thinking.parentElement, thinking, failed ? 'error' : mode ? 'workflow' : 'bot');
            if (progress) progress.finish(failed, mode);
        }
        // The direct route belongs to the application. Never accept a fallback link from a response.
        if (failed && form.dataset.programmes === '1' &&
            msg === suggestions.querySelector('[data-task="therapy"]')?.dataset.q) {
            const link = document.createElement('a');
            link.className = 'agent-therapy-link';
            link.href = '/admin/therapy';
            link.textContent = 'View therapy requests';
            response.append(link);
        }
        appendTrace(response, traceId);
        if (retry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-outline btn-sm agent-retry';
            button.textContent = 'Retry request';
            button.addEventListener('click', event => askAgent(event, msg, thinking.parentElement, id));
            response.append(button);
        }

        submit.disabled = false;
        clear.disabled = false;
        uploadBtn.disabled = false;
        status.textContent = failed ? 'Request failed. See the conversation for details.' : (mode === 'manual'
            ? 'Manual form ready in the conversation.'
            : mode === 'unavailable' ? 'Draft unavailable. See the conversation for details.' : 'Response ready in the conversation.');
        messages.removeAttribute('aria-busy');
        revealReply(thinking);
        return false;
    }
    form.addEventListener('submit', askAgent);
    if (chat.hasTurns) {
        submit.disabled = true;
        clear.disabled = true;
        status.textContent = 'Loading your conversation…';
        chat.request('history').then(turns => {
            for (const entry of turns) {
                if (typeof entry.response.answer !== 'string' || !entry.response.answer.trim() || !isModelReply(entry.response.response_mode)) continue;
                addRow('user', escapeHtml(entry.question).replace(/\n/g, '<br>'));
                const answer = addRow('bot', '');
                renderAnswer(answer, entry.response, true);
                appendTrace(answer, entry.trace_id);
                latestReply = answer;
            }
            showConversation(Boolean(latestReply));
            if (latestReply) revealReply(latestReply);
            status.textContent = latestReply ? 'Conversation restored. Ask again for fresh records.' : '';
        }).catch(() => {
            status.textContent = 'Could not load your conversation. Reload this page to reconnect.';
        }).finally(() => {
            submit.disabled = false;
            clear.disabled = false;
        });
    }
})();
