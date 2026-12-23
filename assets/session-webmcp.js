// https://developer.chrome.com/docs/modern-web-guidance/guides/webmcp/agentic-javascript-tools
(() => {
    'use strict';
    const context = document.modelContext;
    if (!window.isSecureContext || window.top !== window || !context?.registerTool) return;
    const owner = location.pathname === '/admin/agent';
    if (!owner && location.pathname !== '/support') return;
    const csrf = document.querySelector(owner ? '#agent-form [name="_csrf"]' : '#support-form [name="_csrf"]')?.value;
    if (!csrf) return;

    async function request(method, payload = {}, signal) {
        const timeout = AbortSignal.timeout(8000);
        const response = await fetch(owner ? '/admin/agent/ask' : '/support/ask', {
            method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error',
            cache: 'no-store', referrerPolicy: 'no-referrer', headers: {Accept: 'application/json'},
            body: new URLSearchParams({_csrf: csrf, intent: 'webmcp', method, ...payload}),
            signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
        });
        if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/json')) {
            throw new Error('Tool unavailable. Refresh the page to check access.');
        }
        return response.json();
    }

    const ready = request('tools/list').then(({tools}) => Promise.allSettled(tools.map(async tool => {
        const {name, description, inputSchema, outputSchema} = tool;
        if (inputSchema?.additionalProperties !== false || outputSchema?.additionalProperties !== false) return;
        await context.registerTool({
            name, description, inputSchema, outputSchema, annotations: {readOnlyHint: true},
            async execute(input = {}, {signal} = {}) {
                const {result} = await request('tools/call', {name, arguments: JSON.stringify(input)}, signal);
                if (!result || !outputSchema.required.every(key => Object.hasOwn(result,key)) ||
                    Object.keys(result).some(key => !Object.hasOwn(outputSchema.properties,key))) {
                    throw new Error('Tool output could not be verified.');
                }
                return result;
            },
        });
    }))).catch(() => {});
    context.waitForToolsUntil?.(ready);
})();
