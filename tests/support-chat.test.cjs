const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');
const { webcrypto } = require('node:crypto');

const conversationScript = fs.readFileSync(require.resolve('../assets/agent-conversation.js'), 'utf8');
const script = fs.readFileSync(require.resolve('../assets/support-chat.js'), 'utf8');

function element(tag) {
    return {
        tag, dataset: {}, children: [], events: {},
        addEventListener(type, listener) { this.events[type] = listener; },
        append(...children) { this.children.push(...children); },
        get childElementCount() { return this.children.length; },
        setAttribute(key, value) { this[key] = value; },
        replaceChildren(...children) { this.children = children; },
        focus() { this.focused = true; },
        getBoundingClientRect() { return { top: 0 }; },
        set innerHTML(value) { assert.fail('Unexpected HTML assignment: ' + value); },
    };
}

function boot({ storage = new Map(), fetch, hasTurns = false } = {}) {
    const launcher = element('button'), panel = element('section'), log = element('div');
    const clear = element('button'), close = element('button'), form = element('form'), starter = element('button');
    const message = element('textarea');
    const send = element('button'), summary = element('summary'), prompts = element('details');
    send.textContent = 'Send';
    summary.textContent = 'Quick questions';
    prompts.querySelector = () => summary;
    form.querySelector = () => send;
    message.value = '';
    panel.dataset.hasTurns = hasTurns ? '1' : '0';
    panel.dataset.conversation = '1'.repeat(32);
    panel.hidden = true;
    log.firstElementChild = element('p');
    panel.dataset.supportKey = 'support-test';
    panel.querySelector = () => close;
    starter.dataset.supportPrompt = 'Where is the clinic?';
    form.elements = { message, _csrf: { value: 'fixture-token' } };
    form.contains = node => node === message || node === starter;
    form.querySelectorAll = selector => selector === '[data-support-prompt]' ? [starter] : [message, starter];
    form.reset = () => { message.value = ''; };
    let submissions = 0;
    form.requestSubmit = () => { submissions++; };
    const document = {
        querySelector: () => launcher,
        getElementById: id => ({ 'support-panel': panel, 'support-form': form, 'support-log': log, 'support-clear': clear, 'support-prompts': prompts })[id],
        createElement: element,
    };
    class FormData extends Map {
        constructor() { super([['message', message.value]]); }
    }
    vm.runInNewContext(conversationScript + '\n' + script, {
        document, FormData, URLSearchParams, AbortController, TextEncoder, setTimeout, clearTimeout, fetch,
        window: { AgentRequestStatus: { start: () => ({ finish() {} }) } },
        sessionStorage: {
            getItem: key => storage.get(key) ?? null,
            setItem: (key, value) => storage.set(key, value),
            removeItem: key => storage.delete(key),
        },
        crypto: webcrypto,
    });
    return {
        message, log, starter, storage, panel, launcher, send, summary, clear,
        open: async () => { launcher.events.click(); await new Promise(resolve => setImmediate(resolve)); },
        submissions: () => submissions,
        submit: value => form.events.submit({ preventDefault() {}, submitter: { value } }),
    };
}

function response(reply, actions = []) {
    return { ok: true, headers: { get: () => null }, json: async () => ({ response_mode:'model_direct', reply, actions }) };
}

test('a starter leaves the typed draft and submission count unchanged', () => {
    const chat = boot();
    chat.message.value = 'Keep my draft';
    chat.starter.events.click();
    assert.equal(chat.message.value, 'Keep my draft');
    assert.equal(chat.submissions(), 0);
    assert.equal(chat.message.focused, true);
    assert.match(chat.summary.textContent, /draft/);
    chat.message.events.input();
    assert.equal(chat.summary.textContent, 'Quick questions');
});

test('live and restored reply markup remains text and only allowed links render', async () => {
    const reply = '<em>Clinic hours</em>';
    const chat = boot({ fetch: async () => response(reply, [
        { type: 'navigate', path: '/contact', label: 'Contact' },
        { type: 'navigate', path: '//example.invalid', label: 'External' },
    ]) });
    chat.message.value = 'Clinic hours?';
    await chat.submit();
    assert.doesNotMatch(JSON.stringify([...chat.storage]), /Clinic hours/);
    const restored = boot({ hasTurns: true, fetch: async (url, { body }) => {
        assert.equal(url, '/support/ask');
        assert.equal(body.get('conversation_action'), 'history');
        assert.equal(body.get('_csrf'), 'fixture-token');
        return { ok: true, json: async () => ({
            conversation: '1'.repeat(32), turns: [{ question: 'Clinic hours?', response: {
                response_mode:'model_direct', reply, actions: [
                    { type: 'navigate', path: '/contact', label: 'Contact' },
                    { type: 'navigate', path: '//example.invalid', label: 'External' }
                ]
            } }]
        }) };
    }});
    await restored.open();
    for (const current of [chat, restored]) {
        const turn = current.log.children[0];
        assert.equal(turn.children[1].children[1], ' ' + reply);
        assert.deepEqual(turn.children[1].children.map(node => node.tag).filter(Boolean), ['strong']);
        assert.deepEqual(turn.children[2].children.map(node => node.href), ['/contact']);
    }
});

test('an uncertain ticket retries with the same identifier after reload', async () => {
    const ids = [];
    const question = 'Synthetic ticket';
    const first = boot({ fetch: async (_url, options) => {
        ids.push(options.body.get('request_id'));
        throw Error('response lost');
    } });
    first.message.value = question;
    await first.submit('ticket');
    assert.equal(first.message.value, question);
    assert.doesNotMatch(JSON.stringify([...first.storage]), /Synthetic ticket/);

    const second = boot({ storage: first.storage, fetch: async (_url, options) => {
        ids.push(options.body.get('request_id'));
        return { ...response('Received'), json: async () => ({
            response_mode: 'application_action', reply: 'Received', ticket_id: 'a'.repeat(32)
        }) };
    } });
    second.message.value = question;
    await second.submit('ticket');
    assert.match(ids[0], /^[a-f0-9]{32}$/);
    assert.equal(ids[1], ids[0]);
    assert.equal(second.storage.has('support-test:pending-ticket'), false);
});

test('Control and Command send a question once, plain Enter and composing text stay in the draft', async () => {
    const chat = boot();
    await chat.open();
    const key = flags => chat.panel.events.keydown({ target: chat.message, key: 'Enter', preventDefault() {}, ...flags });
    key({});
    key({ ctrlKey: true, isComposing: true });
    key({ metaKey: true, repeat: true });
    assert.equal(chat.submissions(), 0);
    key({ ctrlKey: true });
    key({ metaKey: true });
    assert.equal(chat.submissions(), 2);
    key({ key: 'Escape' });
    assert.equal(chat.panel.hidden, true);
    assert.equal(chat.launcher.focused, true);
});

test('an apparent success without a ticket receipt keeps the draft and the same retry identifier', async () => {
    const ids = [];
    const chat = boot({fetch: async (_url, options) => {
        ids.push(options.body.get('request_id'));
        return response('Unconfirmed success');
    }});
    chat.message.value = 'Fixture request';
    await chat.submit('ticket');
    assert.equal(chat.message.value, 'Fixture request');
    assert.ok(chat.storage.has('support-test:pending-ticket'));
    assert.doesNotMatch(JSON.stringify(chat.log.children), /Unconfirmed success/);
    await chat.submit('ticket');
    assert.equal(ids[0], ids[1]);
    assert.equal(chat.log.children.length, 1);
    assert.equal(chat.log['aria-busy'], 'false');
});

test('retrieved text survives without a renderer, source paths are unique and storage status stays separate', async () => {
    for (const status of ['saved', 'unavailable']) {
        const chat = boot({fetch: async () => ({...response(''), json: async () => ({
            reply: 'Retrieved answer', response_mode: 'model_with_retrieval',
            sources: ['/blog/guide', '/blog/guide', '//outside.invalid'], archive_status: status,
        })})});
        chat.panel.dataset.blog = '1';
        chat.message.value = 'Fixture lookup';
        await chat.submit();
        const rows = chat.log.children[0].children;
        assert.match(JSON.stringify(rows), /Retrieved answer/);
        assert.deepEqual(rows.find(row => row.className === 'support-actions').children.map(link => link.href), ['/blog/guide']);
        const receipt = rows.find(row => row.className === 'support-archive-receipt');
        assert.equal(receipt.dataset.saved, String(status === 'saved'));
    }
});

test('scripted history alone restores the empty support chat', async () => {
    const chat = boot({hasTurns:true, fetch:async () => ({ok:true, json:async () => ({
        conversation:'1'.repeat(32),
        turns:[{question:'Old question', response:{response_mode:'verified_form', reply:'Legacy canned answer'}}],
    })})});
    await chat.open();
    assert.equal(chat.clear.hidden, true);
    assert.equal(chat.log.children.length, 0);
});

test('programme form sources use the verified same-site visitor handoff only', async () => {
    const path = '/campaigns/team-coaching#campaign-enquiry';
    const reply = {
        reply:'Review the form', response_mode:'model_with_retrieval',
        sources:[path,path+'?user_id=other','//outside.invalid'+path,'/campaigns/draft#other'],
    };
    const chat = boot({fetch: async () => ({...response(''), json: async () => reply})});
    chat.panel.dataset.programmes='1';
    chat.message.value='Enquiry form';
    await chat.submit();
    const restored = boot({hasTurns:true,fetch:async () => ({ok:true,json:async () => ({
        conversation:'1'.repeat(32),turns:[
            {question:'Enquiry form',response:{...reply,response_mode:'verified_form',reply:'Legacy canned answer'}},
            {question:'Enquiry form',response:{...reply,answer_model:'gemma-4-31b-it'}}
        ],
    })})});
    restored.panel.dataset.programmes='1';
    await restored.open();
    assert.doesNotMatch(JSON.stringify(restored.log.children),/Legacy canned answer/);
    assert.match(JSON.stringify(restored.log.children),/Answered by gemma-4-31b-it/);
    for (const current of [chat,restored]) {
        const rows=current.log.children[0].children;
        assert.equal(rows[1].children[0].textContent,'Support AI:');
        const links=rows.find(row=>row.className==='support-actions').children;
        assert.deepEqual(links.map(link=>link.href),[path]);
        assert.equal(links[0].textContent,'Enquiry form · team coaching');
    }
});

test('disabled and absent module flags suppress optional sources without losing the answer', async () => {
    for (const flag of [undefined, '0']) {
        const chat = boot({fetch: async () => ({...response(''), json: async () => ({
            reply: 'Published response', response_mode: 'model_with_retrieval',
            sources: ['/blog/guide', '/campaigns/sample', '/campaigns/sample#campaign-enquiry', '/contact'],
        })})});
        if (flag !== undefined) Object.assign(chat.panel.dataset, {blog:flag, programmes:flag});
        chat.message.value = 'Fixture lookup';
        await chat.submit();
        const rows = chat.log.children[0].children;
        assert.match(JSON.stringify(rows), /Published response/);
        assert.deepEqual(rows.find(row => row.className === 'support-actions').children.map(link => link.href), ['/contact']);
    }
});

test('provider failure offers one same-turn retry and accepts an alternative untouched suggestion', async () => {
    const ids = [];
    const chat = boot({fetch: async (_url, {body}) => {
        ids.push(body.get('turn_id'));
        return ids.length < 3 ? {...response(''), ok: false, status: 503,
            json: async () => ({response_mode: 'unavailable', error: 'Please retry.'})} : response('Verified reply');
    }});
    chat.starter.events.click();
    await chat.submit();
    assert.equal(chat.send.textContent, 'Retry');
    chat.starter.dataset.supportPrompt = 'How do I contact you?';
    chat.starter.events.click();
    assert.equal(chat.message.value, 'How do I contact you?');
    await chat.submit();
    assert.notEqual(ids[0], ids[1]);
    await chat.submit();
    assert.equal(ids[1], ids[2]);
    assert.equal(chat.log.children.length, 2);
    assert.equal(chat.send.textContent, 'Send');
});

test('unavailable never becomes an AI answer and an edited quick question is a protected draft', async () => {
    const chat = boot({fetch: async () => ({...response(''), json: async () => ({
        response_mode: 'unavailable', reply: 'Unverified response',
    })})});
    chat.starter.events.click();
    await chat.submit();
    assert.doesNotMatch(JSON.stringify(chat.log.children), /Unverified response/);
    chat.message.value = 'Typed replacement';
    chat.message.events.input();
    assert.equal(chat.send.textContent, 'Send');
    chat.starter.events.click();
    assert.equal(chat.message.value, 'Typed replacement');
    assert.equal(chat.submissions(), 1);
});


test('only a verified model response can appear as a new Support AI message', async () => {
    for (const mode of [undefined,'application_action','verified_form','fallback','unavailable']) {
        const chat = boot({fetch: async () => ({...response(''),json: async () => ({
            response_mode: mode,reply:'Unexpected response',
        })})});
        chat.message.value='Question';
        await chat.submit();
        const turn = chat.log.children[0];
        assert.equal(turn.children[1].role,'alert');
        assert.doesNotMatch(JSON.stringify(turn),/Support AI|Unexpected response/);
        assert.equal(chat.send.textContent,'Retry');
    }
});

test('ticket data is literal, separate from model prose and absent after restoring history', async () => {
    const reply = {response_mode:'model_direct',reply:'See the account panel.',memory:'none',
        tickets:[{id:'a'.repeat(32),status:'answered',reply:'<script>never()</script>'}]};
    const chat = boot({fetch: async () => ({...response(''),json:async () => reply})});
    chat.message.value='My tickets';
    await chat.submit();
    const turn=chat.log.children[0];
    const tickets=turn.children.find(node=>node.className==='support-ticket-results');
    assert.equal(tickets.children[1].children[2].textContent,reply.tickets[0].reply);
    assert.doesNotMatch(JSON.stringify(turn.children[1]),/never/);
    assert.doesNotMatch(JSON.stringify([...chat.storage]),/never/);
    const restored=boot({hasTurns:true,fetch:async()=>({ok:true,json:async()=>({
        conversation:'1'.repeat(32),turns:[{question:'My tickets',response:reply}],
    })})});
    await restored.open();
    assert.doesNotMatch(JSON.stringify(restored.log.children),/never|support-ticket-results/);
});
