// SPDX-License-Identifier: GPL-3.0-or-later
// No DOM dependency for selection and metadata handling. Never follow URLs supplied by a document.
export const LIMIT = 100;
const native = 'application/vnd.google-apps.';
const validId = value => typeof value === 'string' && /^[a-zA-Z0-9_-]{1,256}$/.test(value);

export function merge(files, docs) {
    let invalid = 0, capped = false;
    for (const doc of docs) {
        if (!validId(doc?.id) || doc.mimeType === native + 'folder' || doc.type === 'folder') {
            invalid++;
            continue;
        }
        const previous = files.get(doc.id);
        if (!previous && files.size >= LIMIT) {
            capped = true;
            continue;
        }
        files.set(doc.id, {
            id: doc.id,
            pickerFailed: doc.driveSuccess === false,
            resourceKey: validId(doc.resourceKey) ? doc.resourceKey : previous?.resourceKey,
            name: typeof doc.name === 'string' ? doc.name : '',
            mimeType: typeof doc.mimeType === 'string' ? doc.mimeType : '',
            size: doc.sizeBytes ?? null,
            status: 'Waiting'
        });
    }
    return {invalid, capped};
}

export function formatSize(size, locale, units) {
    if (size === null || !/^\d+$/.test(String(size)) || !Number.isSafeInteger(Number(size))) return '—';
    let amount = Number(size), index = 0;
    while (amount >= 1024 && index < units.length - 1) {
        amount /= 1024;
        index++;
    }
    return new Intl.NumberFormat(locale, {maximumFractionDigits: 1}).format(amount) + ' ' + units[index];
}

export function typeLabel(item) {
    const known = {
        'application/pdf': 'PDF', 'text/csv': 'CSV', 'image/jpeg': 'JPEG',
        'application/vnd.google-apps.document': 'Google Docs',
        'application/vnd.google-apps.spreadsheet': 'Google Sheets',
        'application/vnd.google-apps.presentation': 'Google Slides',
        'application/vnd.google-apps.shortcut': '↗',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'XLSX',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'DOCX'
    };
    if (Object.hasOwn(known, item.mimeType)) return known[item.mimeType];
    const ext = /\.([a-zA-Z0-9]{1,8})$/.exec(item.name);
    return ext ? ext[1].toUpperCase() : item.mimeType || '—';
}

// Only allow known, non-identifying API reason codes into the UI. Never render a
// raw Google message, request, resource name, account, or error metadata.
const reasons = new Map([
    ['ACCESS_TOKEN_SCOPE_INSUFFICIENT', 'ScopeDenied'],
    ['insufficientPermissions', 'PermissionDenied'],
    ['SERVICE_DISABLED', 'ApiDisabled'],
    ['accessNotConfigured', 'ApiDisabled'],
    ['API_KEY_SERVICE_BLOCKED', 'PolicyDenied'],
    ['API_KEY_HTTP_REFERRER_BLOCKED', 'PolicyDenied'],
    ['domainPolicy', 'PolicyDenied'],
    ['teamDriveMembershipRequired', 'PermissionDenied'],
    ['insufficientFilePermissions', 'PermissionDenied'],
    ['appNotAuthorizedToFile', 'AppDenied'],
    ['notFound', 'MissingFile'],
    ['fileNotFound', 'MissingFile'],
    ['rateLimitExceeded', 'Quota'],
    ['userRateLimitExceeded', 'Quota'],
    ['dailyLimitExceeded', 'Quota'],
    ['quotaExceeded', 'Quota'],
    ['RATE_LIMIT_EXCEEDED', 'Quota'],
    ['QUOTA_EXCEEDED', 'Quota'],
    ['authError', 'RefreshNeeded'],
    ['forbidden', 'NoAccess']
]);

async function failure(response) {
    const code = response.status;
    let error;
    try {
        error = (await response.json())?.error;
    } catch { /* Keep the HTTP code even when a proxy returned HTML. */ }
    const entries = [error?.details, error?.errors].filter(Array.isArray).flat();
    const reason = entries.map(entry => entry?.reason).find(value => reasons.has(value));
    let status = code === 403 ? 'NoAccess' : 'UnavailableFile';
    if (code === 401) status = 'RefreshNeeded';
    else if (code === 404) status = 'MissingFile';
    else if (code === 429) status = 'Quota';
    else if (code === 403 && reason) status = reasons.get(reason);
    return {status, diagnostic: 'HTTP ' + code + (reason ? ' · ' + reason : '')};
}

function driveRequest(item, access) {
    const url = new URL('https://www.googleapis.com/drive/v3/files/' + item.id);
    url.searchParams.set('supportsAllDrives', 'true');
    const headers = {Authorization: 'Bearer ' + access};
    if (validId(item.resourceKey)) headers['X-Goog-Drive-Resource-Keys'] = item.id + '/' + item.resourceKey;
    return {url, headers};
}

export async function inspect(item, access, integrity = false) {
    if (!validId(item.id)) return {status: 'NoAccess'};
    const {url, headers} = driveRequest(item, access);
    url.searchParams.set('fields', 'id,name,mimeType,size,version,trashed,capabilities(canDownload)' +
        (integrity ? ',sha256Checksum' : ''));
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 12000);
    try {
        const response = await fetch(url, {
            headers, credentials: 'omit', cache: 'no-store', redirect: 'error', signal: controller.signal
        });
        if (!response.ok) return await failure(response);
        const data = await response.json();
        if (data.id !== item.id || typeof data.name !== 'string' || typeof data.mimeType !== 'string') {
            return {status: 'UnavailableFile'};
        }
        let status = 'CheckedFile';
        if (data.trashed) status = 'Trashed';
        else if (data.mimeType === native + 'shortcut') status = 'Shortcut';
        else if (data.mimeType === native + 'folder') status = 'NoAccess';
        else if (data.capabilities?.canDownload !== true) status = 'Blocked';
        else if (data.mimeType.startsWith(native)) status = 'Native';
        return {name: data.name, mimeType: data.mimeType, size: data.size ?? null, version: data.version, checksum: data.sha256Checksum, status};
    } catch {
        return {status: 'UnavailableFile'};
    } finally {
        clearTimeout(timer);
    }
}

// Limit simultaneous requests. Only retry newly shared files once to allow for grant propagation.
export async function verify(items, access, update, retry = false) {
    const queue = [...items];
    async function worker() {
        while (queue.length) {
            const item = queue.shift();
            let result = await inspect(item, access);
            if (retry && ['MissingFile', 'AppDenied'].includes(result.status)) {
                await new Promise(resolve => setTimeout(resolve, 1500));
                result = await inspect(item, access);
            }
            delete item.diagnostic;
            Object.assign(item, result);
            update(item);
        }
    }
    await Promise.all(Array.from({length: Math.min(4, queue.length)}, worker));
}

// Only called in consumer mode after explicit confirmation. No file URLs from Picker.
export async function downloadFile(item, access, maxBytes) {
    const size = Number(item.size);
    if (!validId(item.id) || !item.version || !Number.isSafeInteger(size) || size <= 0 ||
        size > maxBytes || item.status !== 'CheckedFile') throw new Error('ApiRejected');
    const current = await inspect(item, access, true);
    if (current.status !== 'CheckedFile') throw new Error(current.status);
    if (current.version !== item.version || current.name !== item.name ||
        current.mimeType !== item.mimeType || Number(current.size) !== size) throw new Error('SourceChanged');
    const {url, headers} = driveRequest(item, access);
    url.searchParams.set('alt', 'media');
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 60000);
    try {
        const response = await fetch(url, {
            headers, credentials:'omit', cache:'no-store', redirect:'error', signal:controller.signal
        });
        if (!response.ok) throw new Error((await failure(response)).status);
        if (response.status !== 200 || !response.body) throw new Error('TransferFailed');
        const reader = response.body.getReader();
        const bytes = new Uint8Array(size);
        let offset = 0;
        for (;;) {
            const {done, value} = await reader.read();
            if (done) break;
            if (value.length > size - offset) throw new Error('SourceChanged');
            bytes.set(value, offset);
            offset += value.length;
        }
        if (offset !== size) throw new Error('TransferFailed');
        if (current.checksum) {
            const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', bytes));
            const hex = Array.from(digest, b => b.toString(16).padStart(2, '0')).join('');
            if (hex !== current.checksum.toLowerCase()) throw new Error('SourceChanged');
        } else {
            const after = await inspect(item, access);
            if (after.status !== 'CheckedFile' || after.version !== current.version) throw new Error('SourceChanged');
        }
        // Reject obvious mismatches. Consumers still need server-side validation.
        const ext = item.name.split('.').pop().toLowerCase();
        const starts = (...signature) => signature.every((b, i) => bytes[i] === b);
        const matches = {
            pdf: () => starts(37,80,68,70,45),
            png: () => starts(137,80,78,71,13,10,26,10),
            jpg: () => starts(255,216,255),
            gif: () => starts(71,73,70,56),
            tif: () => starts(73,73,42,0) || starts(77,77,0,42),
            webp: () => starts(82,73,70,70) && String.fromCharCode(...bytes.slice(8,12)) === 'WEBP',
            zip: () => starts(80,75,3,4),
            ole: () => starts(208,207,17,224,161,177,26,225),
            text: () => !bytes.includes(0)
        };
        const alias = {jpeg:'jpg', tiff:'tif', docx:'zip', xlsx:'zip', pptx:'zip', odt:'zip', ods:'zip',
            odp:'zip', doc:'ole', xls:'ole', ppt:'ole', csv:'text', tsv:'text', txt:'text'};
        if (!matches[alias[ext] || ext]?.()) throw new Error('Mismatch');
        return new File([bytes], item.name, {type:item.mimeType});
    } finally {
        clearTimeout(timer);
        controller.abort();
    }
}

// Consumer transfers only. Preserve Picker order and wait for active workers to
// settle on failure so a retry cannot overlap the previous batch.
export async function downloadBatch(batch, credentials, maxBytes, progress, failed, onVerified) {
    const output = new Array(batch.length);
    let next = 0, completed = 0, failure;
    let session = await credentials();
    let refresh;
    progress(0);
    async function worker() {
        while (!failure && next < batch.length) {
            const index = next++;
            const item = batch[index];
            try {
                const token = session.access;
                try {
                    output[index] = await downloadFile(item, token, maxBytes);
                } catch (error) {
                    if (failure) return;
                    if (error.message !== 'RefreshNeeded') throw error;
                    // In-flight requests can report the same expired token at different times.
                    refresh ??= credentials(true);
                    session = await refresh;
                    if (failure) return;
                    output[index] = await downloadFile(item, session.access, maxBytes);
                }
                if (!failure) {
                    onVerified?.(output[index], index);
                    progress(++completed);
                }
            } catch (error) {
                failure ??= {item, error};
            }
        }
    }
    await Promise.all(Array.from({length:Math.min(3, batch.length)}, worker));
    if (failure) {
        failed?.(failure.item);
        throw failure.error;
    }
    return output;
}
