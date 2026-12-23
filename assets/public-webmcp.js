// https://developer.chrome.com/docs/modern-web-guidance/guides/webmcp/agentic-javascript-tools
(() => {
    'use strict';
    if (!window.isSecureContext || window.top !== window || !document.modelContext?.registerTool) return;

    // Only these GET operations may cross the browser boundary. Never follow URLs from tool input.
    const published = {
        published_site_identity: '/api/v1/public/site',
        search_clinic_knowledge: '/api/v1/public/search',
        search_articles: '/api/v1/public/articles/search',
        published_programmes: '/api/v1/public/programmes',
        published_programme_detail: '/api/v1/public/programmes/{slug}',
        published_programme_form: '/api/v1/public/programmes/{slug}/form',
        published_practitioners: '/api/v1/public/practitioners',
        published_consultation_fees: '/api/v1/public/consultation-fees',
    };
    const object = value => value !== null && typeof value === 'object' && !Array.isArray(value);

    async function read(path, signal) {
        const timeout = AbortSignal.timeout(7000);
        const response = await fetch(new URL(path, location.origin), {
            method: 'GET', mode: 'same-origin', credentials: 'omit', redirect: 'error',
            cache: 'no-store', referrerPolicy: 'no-referrer', headers: {Accept: 'application/json'},
            signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
        });
        if (!response.ok || response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() !== 'application/json') {
            throw new Error('Published information is unavailable. Try again or visit the service page.');
        }
        return response.json();
    }

    async function register(paths, name, path) {
        const operation = paths?.[path]?.get;
        const tool = operation?.['x-webmcp'];
        if (operation?.operationId !== name || tool?.name !== name || typeof tool.description !== 'string') return;
        const {description, inputSchema, outputSchema} = tool;
        const needsSlug = path.includes('{slug}');
        const search = name === 'search_clinic_knowledge' || name === 'search_articles';
        const fieldCount = needsSlug || search ? 1 : 0;
        if (inputSchema?.type !== 'object' || inputSchema.additionalProperties !== false ||
            !object(inputSchema.properties) || !Array.isArray(inputSchema.required) ||
            Object.keys(inputSchema.properties).length !== fieldCount || inputSchema.required.length !== fieldCount ||
            (search && (inputSchema.required[0] !== 'query' || inputSchema.properties.query?.type !== 'string')) ||
            (needsSlug && (inputSchema.required[0] !== 'slug' || inputSchema.properties.slug?.type !== 'string')) ||
            outputSchema?.type !== 'object' || !object(outputSchema.properties) || !Array.isArray(outputSchema.required) ||
            outputSchema.additionalProperties !== false) return;

        await document.modelContext.registerTool({
            name, description, inputSchema, outputSchema,
            async execute(input = {}, {signal} = {}) {
                if (!object(input) || Object.keys(input).length !== fieldCount ||
                    (search && (!Object.hasOwn(input, 'query') || typeof input.query !== 'string' ||
                        !input.query.trim() || [...input.query].length > 500)) ||
                    (needsSlug && (!Object.hasOwn(input, 'slug') || typeof input.slug !== 'string' ||
                        input.slug.length > 120 || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(input.slug)))) {
                    throw new Error('Invalid public lookup parameters.');
                }
                const target = search ? path + '?query=' + encodeURIComponent(input.query)
                    : needsSlug ? path.replace('{slug}', input.slug) : path;
                const result = await read(target, signal);
                // The native registry validates the complete schema. Fail closed on an unexpected envelope.
                if (!object(result) || !outputSchema.required.every(key => Object.hasOwn(result, key)) ||
                    Object.keys(result).some(key => !Object.hasOwn(outputSchema.properties, key))) {
                    throw new Error('Published information could not be verified.');
                }
                return result;
            },
            annotations: {readOnlyHint: true},
        });
    }

    const ready = read('/openapi.json')
        .then(contract => Promise.allSettled(Object.entries(published).map(([name, path]) => register(contract.paths, name, path))))
        .catch(() => {}); // Browser enhancement only. Published pages and their links stay usable.
    document.modelContext.waitForToolsUntil?.(ready);
})();
