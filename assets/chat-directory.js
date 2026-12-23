// Shared, user-initiated public reads. Only the separate informational-page adapter registers WebMCP.
(() => {
    'use strict';
    const topics = new Map([
        ['programmes', ['/api/v1/public/programmes', 30, '/campaigns', 'Explore all programmes']],
        ['fees', ['/api/v1/public/consultation-fees', 20, '/contact#consultation-fees', 'Consultation details']],
        ['practitioners', ['/api/v1/public/practitioners', 40, '/#team', 'Meet the team']],
    ]);

    function text(value, limit, optional = false) {
        if (typeof value !== 'string' || [...value].length > limit || (!optional && !value.trim())) throw Error();
        return value.trim();
    }

    function element(tag, label) {
        const el = document.createElement(tag);
        if (label) el.textContent = label;
        return el;
    }

    function action(label, run) {
        const button = element('button', label);
        button.type = 'button';
        button.addEventListener('click', run);
        return button;
    }

    function link(label, href) {
        const anchor = element('a', label);
        anchor.href = href;
        anchor.target = '_blank';
        anchor.rel = 'noopener noreferrer';
        const hint = element('span',' (opens in a new tab)');
        hint.className = 'sr-only';
        anchor.append(hint);
        return anchor;
    }

    function money(currency, amount) {
        if (!Number.isSafeInteger(amount) || amount < 0 || amount > 999999999 ||
            !['INR','USD','EUR','GBP','SGD','AED','AUD','CAD'].includes(currency)) throw Error();
        const digits = amount % 100 ? 2 : 0;
        return currency + ' ' + (amount / 100).toLocaleString('en-US',{minimumFractionDigits:digits,maximumFractionDigits:digits});
    }

    function formView(result, programme) {
        const anchor = programme.path + '#campaign-enquiry';
        if (result.url !== anchor || typeof result.email_verification_required !== 'boolean' ||
            !Array.isArray(result.fields) || result.fields.length < 2 || result.fields.length > 24) throw Error();
        const content = document.createDocumentFragment();
        const standard = new Map([['name','Name'],['email','Email'],['phone','Phone'],['message','Message']]);
        const required = [], optional = [];
        let extra = 0;
        for (const field of result.fields) {
            if (typeof field.required !== 'boolean') throw Error();
            if (field.group === 'custom') {
                if (field.required) extra++;
            } else if (field.group === 'standard' && standard.has(field.key)) {
                (field.required ? required : optional).push(standard.get(field.key));
            } else throw Error();
        }
        if (!required.includes('Name') || !required.includes('Email')) throw Error();
        if (extra) required.push(extra + ' more ' + (extra === 1 ? 'question' : 'questions'));
        content.append(element('strong',programme.title));
        const amount = result.programme_fee_paise;
        if (amount !== null) {
            if (amount < 100 || amount > 99999999) throw Error();
            const price = element('span','Programme fee · ' + money('INR',amount));
            price.className = 'chat-directory__price';
            content.append(price);
        }
        const open = link('Open enquiry form',anchor);
        open.className = 'chat-directory__open';
        content.append(open,element('p','No booking or payment is made here.'),
            element('p','Required · ' + required.join(', ')));
        if (optional.length) content.append(element('p','Optional · ' + optional.join(', ')));
        if (result.email_verification_required) content.append(element('p','Verify your email on the form. Keep codes private.'));
        if (amount !== null) content.append(element('p','Signed-in customers can pay after approval and a proposed time.'));
        return content;
    }

    window.ChatDirectory = function (root, reveal) {
        const records = root.querySelector('.chat-directory__records');
        const buttons = [...root.querySelectorAll('[data-directory]')];
        const programmeAction = (button, programme) => root.hasAttribute('data-booking-open')
            ? link('Book a consultation', '/book')
            : action('Enquiry form', () => browse(button, programme, 'form'));
        let current = null;
        function reset() {
            current?.abort();
            current = null;
            records.replaceChildren();
            records.hidden = true;
            buttons.forEach(button => button.setAttribute('aria-expanded', 'false'));
        }

        function rowFor(topic, item, button) {
            const row = element('li');
            if (topic === 'programmes') {
                const path = text(item.url, 131);
                const match = /^\/campaigns\/([a-z0-9]+(?:-[a-z0-9]+)*)$/.exec(path);
                if (!match) throw Error();
                const programme = {path,slug:match[1],title:text(item.title,200)};
                row.append(link(programme.title, path));
                const duration = text(item.duration,80,true);
                if (duration) row.append(element('span',duration));
                const actions = element('div');
                actions.append(action('Details', () => browse(button, programme, 'detail')),
                    programmeAction(button, programme));
                row.append(actions);
            } else if (topic === 'fees') {
                row.append(element('strong',text(item.title,100)));
                const info = element('span',money(item.currency,item.amount_minor) + ' · ' + text(item.duration,40));
                info.className = 'chat-directory__price';
                row.append(info);
                if (item.description) row.append(element('span',text(item.description,500)));
            } else {
                row.append(element('strong',text(item.name,200)));
                const subtitle = [text(item.speciality,300,true),text(item.credentials,1000,true)].filter(Boolean).join(' · ');
                if (subtitle) row.append(element('span',subtitle));
                if (item.registration_number) row.append(element('span','Registration ' + text(item.registration_number,80)));
            }
            return row;
        }

        function programmeView(result, programme, button) {
            if (result.url !== programme.path) throw Error();
            const content = document.createDocumentFragment();
            const title = text(result.title,200);
            content.append(element('strong',title));
            const duration = text(result.duration,80,true);
            if (duration) content.append(element('span',duration));
            const summary = text(result.summary,6000,true), body = text(result.body,12000,true);
            if (summary) content.append(element('p',summary));
            content.append(programmeAction(button, {...programme,title}));
            if (body && body !== summary) content.append(element('p',body));
            content.append(link('Open programme',programme.path));
            return content;
        }

        async function browse(button, programme, view) {
            const topic = button.dataset.directory, spec = topics.get(topic);
            if (!spec || (programme && topic !== 'programmes')) return;
            reset();
            const [path, limit, destination, label] = spec;
            // Only the slug captured from a validated list row can select a nested GET.
            const url = programme ? path + '/' + programme.slug + (view === 'form' ? '/form' : '') : path;
            const request = current = new AbortController();
            const timer = setTimeout(() => request.abort(), 8000);
            const note = element('p','Loading published information…');
            note.setAttribute('role','status');
            records.append(note);
            records.hidden = false;
            button.setAttribute('aria-expanded','true');
            if (programme) note.tabIndex = -1;
            (programme ? note : button).focus({preventScroll:true});
            reveal();
            try {
                const response = await fetch(url, {
                    method:'GET', credentials:'omit', mode:'same-origin', redirect:'error', cache:'no-store',
                    referrerPolicy:'no-referrer', signal:request.signal, headers:{Accept:'application/json'},
                });
                if (!response.ok || !/^application\/json(?:;|$)/i.test(response.headers.get('Content-Type'))) throw Error();
                const result = await response.json();
                if (current !== request) return;
                if (programme) {
                    const content = view === 'form' ? formView(result,programme) : programmeView(result,programme,button);
                    note.textContent = view === 'form' ? 'Enquiry form' : 'Programme details';
                    records.append(content, action('Back to programmes', () => browse(button)));
                } else {
                    const rows = result[topic];
                    if (!Array.isArray(rows) || rows.length > limit) throw Error();
                    const list = element('ul');
                    list.append(...rows.map(item => rowFor(topic,item,button)));
                    note.textContent = !rows.length ? 'No entries are published.'
                        : topic === 'fees' ? 'Consultation fees only. An enquiry does not book a time or start a payment.'
                        : topic === 'programmes' ? 'Published programmes' : 'Published team profiles';
                    if (rows.length) records.append(list);
                    records.append(link(label,destination));
                }
            } catch {
                if (current !== request) return;
                note.textContent = 'Could not load this information. Try again or open the page below.';
                records.append(action('Try again', () => browse(button,programme,view)), link(label,destination));
            } finally {
                clearTimeout(timer);
                if (current === request && root.contains(document.activeElement)) reveal();
            }
        }

        for (const button of buttons) {
            button.addEventListener('click', () => {
                if (button.getAttribute('aria-expanded') === 'true') reset();
                else browse(button);
            });
        }
        return {reset, focus: () => buttons[0]?.focus({preventScroll:true})};
    };
})();
