// SPDX-License-Identifier: GPL-3.0-or-later
// JSON.parse alone silently accepts duplicate keys. Check each object's keys first.
function uniqueKeys(source) {
    const stack = [];
    for (const match of source.matchAll(/"(?:[^"\\]|\\.)*"\s*:?|[{}]/g)) {
        const part = match[0];
        if (part === '{') stack.push(new Set());
        else if (part === '}') stack.pop();
        else if (part.endsWith(':')) {
            const name = JSON.parse(part.slice(0, -1));
            const keys = stack.at(-1);
            if (keys.has(name)) throw Error('invalid');
            keys.add(name);
        }
    }
}

export function parseClient(source, expected) {
    let value;
    try {
        value = JSON.parse(source);
        uniqueKeys(source);
    } catch { throw Error('invalid'); }
    if (value?.installed && !value.web) throw Error('desktop');
    const web = value?.web;
    if (!web || Object.keys(value).length !== 1 || typeof web !== 'object' ||
        ['private_key','private_key_id','type','installed','web','client_email'].some(name => Object.hasOwn(web, name)) ||
        typeof web.client_id !== 'string' || web.client_id.length > 255 ||
        !/^[0-9]+-[a-zA-Z0-9_-]+\.apps\.googleusercontent\.com$/.test(web.client_id)) throw Error('invalid');
    if (typeof web.client_secret !== 'string' || !/^[a-zA-Z0-9_-]{12,256}$/.test(web.client_secret)) throw Error('secret');
    if ('project_id' in web && (typeof web.project_id !== 'string' ||
        !/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/.test(web.project_id))) throw Error('invalid');
    if (web.project_id && expected.project && web.project_id !== expected.project) throw Error('mismatch');
    function address(field, url) {
        if (!Object.hasOwn(web, field)) return '';
        const entries = web[field];
        if (!Array.isArray(entries) || entries.some(v => typeof v !== 'string')) throw Error('invalid');
        if (!entries.includes(url)) throw Error('wrong');
        return url;
    }
    return {ddc_client:web.client_id, ddc_secret:web.client_secret, project_id:web.project_id || '',
        origin:address('javascript_origins', expected.origin), redirect:address('redirect_uris', expected.redirect)};
}

export async function readClient(file, expected) {
    if (!file || file.size > 65536) throw Error('size');
    return parseClient(await file.text(), expected);
}
