// SPDX-License-Identifier: GPL-3.0-or-later
import {record} from './trial.js?v=0.8.0';
import {LIMIT, merge, formatSize, typeLabel, verify, downloadBatch} from './drive.js?v=0.9.0';

import {checkFile, checkBatch} from './limits.js?v=0.8.0';

const root = document.getElementById('selection');
const text = JSON.parse(root.dataset.text);
const locale = document.documentElement.lang;
const files = new Map();
const browse = document.getElementById('browse');
const clear = document.getElementById('clear');
const recheck = document.getElementById('verify');
const feedback = document.getElementById('feedback');
const table = document.getElementById('files');
const body = table.querySelector('tbody');
const summary = document.getElementById('summary');
const folder = document.getElementById('folder');
const policy = document.getElementById('duplicates');
const start = document.getElementById('import');
const stop = document.getElementById('stop');
const report = document.getElementById('report');
const progress = document.getElementById('progress');
const results = document.getElementById('results');
const openFolder = document.getElementById('open-folder');
const gedUrl = openFolder?.href;
const request = root.dataset.request;
const rules = request ? JSON.parse(root.dataset.rules) : null;
const direct = rules?.directPicker === true;
const directProgress = document.getElementById('direct-progress');
const indicator = directProgress?.querySelector('[role="status"]');
const deliver = document.getElementById('deliver');
const review = document.getElementById('review');
const sizeText = value => formatSize(value, locale, text.Units.split(';'));
let port;
let stopping = false;
let busy = false;
let csrf = root.dataset.csrf;
let dialog;
class Notice extends Error {}

function message(value = '', error = false) {
    feedback.textContent = value;
    feedback.classList.toggle('error', error);
}

// Group identical failures so a support request needs only a code, never a document name.
function diagnostics() {
    const panel = document.getElementById('diagnostics');
    const groups = new Map();
    for (const item of files.values()) {
        if (!item.diagnostic || item.status === 'Waiting') continue;
        const key = item.diagnostic;
        if (!groups.has(key)) groups.set(key, new Set());
        const hints = groups.get(key);
        hints.add(text[item.status + 'Help'] || text.AccessHint);
        if (item.pickerFailed) hints.add(text.PickerGrantFailed);
    }
    panel.replaceChildren();
    panel.hidden = !groups.size;
    for (const [code, hints] of groups) {
        const block = document.createElement('div');
        const label = document.createElement('strong');
        label.textContent = code;
        block.append(label);
        for (const hint of hints) {
            const detail = document.createElement('p');
            detail.textContent = hint;
            block.append(detail);
        }
        panel.append(block);
    }
}

function controls() {
    browse.disabled = busy || (!!request && !port);
    for (const button of body.querySelectorAll('button')) button.disabled = busy;
    if (start) {
        const ready = [...files.values()].filter(item => item.status === 'CheckedFile').length;
        folder.disabled = policy.disabled = busy;
        start.disabled = busy || !folder.value || !ready;
        start.textContent = text.ImportStart + (ready ? ' (' + ready + ')' : '');
    }
    if (deliver) {
        const batch = [...files.values()];
        const problem = batch.some(f => f.status !== 'CheckedFile') ? 'ApiRejected' : checkBatch(batch, rules);
        const info = problem ? text[problem] : sizeText(batch.reduce((n,f) => n + Number(f.size), 0));
        review.textContent = busy || !batch.length ? '' : info;
        review.classList.toggle('error', !!problem);
        deliver.disabled = busy || !port || !!problem;
        deliver.textContent = text.ApiSend + (!problem ? ' (' + batch.length + ')' : '');
    }
    clear.disabled = recheck.disabled = busy || !files.size;
    browse.querySelector('span').textContent = files.size ? text.AddFiles : text.Browse;
    root.setAttribute('aria-busy', String(busy));
    if (!busy) diagnostics();
}

function counters() {
    document.getElementById('count').textContent = files.size;
    const readable = [...files.values()].filter(item => item.status === 'CheckedFile').length;
    summary.textContent = text.Readable + ' · ' + readable + ' / ' + files.size;
    summary.hidden = table.hidden = files.size === 0;
    document.getElementById('empty').hidden = files.size !== 0;
}

const rows = new Map();
function row(item) {
    const tr = rows.get(item.id);
    if (!tr || files.get(item.id) !== item) return;
    if (rules && item.status === 'CheckedFile') item.status = checkFile(item, rules) || 'CheckedFile';
    const name = item.name || text.FileUnknown;
    tr.cells[0].textContent = name;
    tr.cells[0].dir = 'auto';
    tr.cells[1].textContent = typeLabel(item);
    tr.cells[1].title = item.mimeType;
    tr.cells[2].textContent = formatSize(item.size, locale, text.Units.split(';'));
    const tag = tr.cells[3].firstChild;
    tag.textContent = text[item.status];
    tr.cells[3].lastChild.textContent = item.diagnostic && item.status !== 'Waiting'
        ? item.diagnostic.split(' · ')[0] : '';
    const color = {CheckedFile: 'ok', Waiting: '', Native: 'warn', Shortcut: 'warn', Blocked: 'warn'};
    tag.className = 'status ' + (color[item.status] ?? 'error');
    tr.cells[4].firstChild.setAttribute('aria-label', text.Remove + ' ' + name);
    counters();
}

function draw() {
    body.replaceChildren();
    rows.clear();
    for (const item of files.values()) {
        const tr = body.insertRow();
        rows.set(item.id, tr);
        for (let i = 0; i < 5; i++) tr.insertCell();
        tr.cells[3].append(document.createElement('span'), document.createElement('small'));
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = text.Remove;
        remove.addEventListener('click', () => {
            const next = tr.nextElementSibling || tr.previousElementSibling;
            files.delete(item.id);
            rows.delete(item.id);
            tr.remove();
            counters();
            controls();
            if (!busy) message(text.Removed);
            (next?.querySelector('button') || browse).focus();
        });
        tr.cells[4].append(remove);
        row(item);
    }
    counters();
    controls();
}

async function credentials(renew = false) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 22000);
    try {
        const response = await fetch(root.dataset.session, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
            headers: {'X-DDC-Picker': '1'},
            body: new URLSearchParams({token: csrf, renew: renew ? '1' : '0',
                ...(request ? {ddc_request:request} : {})}),
            signal: controller.signal
        });
        const data = await response.json();
        if (data.csrf) {
            csrf = data.csrf;
            syncFormToken();
        }
        if (!response.ok || !data.access || !data.appId || !data.key) {
            throw new Notice(data.error || text.SessionError);
        }
        return data;
    } catch (error) {
        if (error instanceof Notice) throw error;
        throw new Notice(text.SessionError);
    } finally {
        clearTimeout(timer);
    }
}

function loadPicker() {
    if (window.google?.picker?.PickerBuilder) return Promise.resolve();
    return new Promise((resolve, reject) => {
        const fail = () => {
            clearTimeout(timer);
            reject(new Notice(text.PickerLoad));
        };
        const timer = setTimeout(fail, 18000);
        const load = () => {
            try {
                window.gapi.load('picker', {callback: () => { clearTimeout(timer); resolve(); },
                    onerror: fail, timeout: 12000, ontimeout: fail});
            } catch { fail(); }
        };
        if (window.gapi?.load) return load();
        const script = document.createElement('script');
        script.src = 'https://apis.google.com/js/api.js';
        script.async = true;
        script.referrerPolicy = 'strict-origin';
        script.onerror = fail;
        script.onload = load;
        document.head.append(script);
    });
}

function pick(data) {
    return new Promise((resolve, reject) => {
        const api = window.google.picker;
        const view = new api.DocsView(api.ViewId.DOCS)
            .setIncludeFolders(true).setSelectFolderEnabled(false).setMode(api.DocsViewMode.LIST);
        const builder = new api.PickerBuilder()
            .setAppId(data.appId).setDeveloperKey(data.key).setOAuthToken(data.access)
            .setOrigin(window.location.origin).setLocale(locale).setTitle(direct ? rules.label : text.Browse)
            .addView(view).enableFeature(api.Feature.MULTISELECT_ENABLED).setMaxItems(direct ? rules.maxFiles : LIMIT)
            .setCallback(result => {
                if (result.action === api.Action.PICKED) resolve(result.docs || []);
                else if (result.action === api.Action.CANCEL) resolve(null);
                else if (result.action === 'error') reject(new Notice(text.PickerError));
            });
        dialog = builder.build();
        dialog.setVisible(true);
    }).finally(() => {
        dialog?.dispose();
        dialog = null;
    });
}

async function verifyBatch(pending, access, update, choose) {
    await verify(pending, access, update, choose);
    const retry = pending.filter(item => item.status === 'RefreshNeeded');
    if (retry.length) {
        const fresh = await credentials(true);
        await verify(retry, fresh.access, update);
    }
}

async function transmit(batch, progress, failed) {
    if (batch.some(item => item.status !== 'CheckedFile')) throw new Error('ApiRejected');
    const problem = checkBatch(batch, rules);
    if (problem) throw new Error(problem);
    // The full metadata batch has passed policy checks. Only send verified bytes.
    const onVerified = rules.progressive ? (file, index) => {
        if (checkFile(file, rules)) throw new Error('ApiRejected');
        port.postMessage({kind:'ddc:file:1', file, index, total:batch.length});
    } : undefined;
    const output = await downloadBatch(batch, credentials, rules.maxFileBytes, progress, failed, onVerified);
    if (checkBatch(output, rules)) throw new Error('ApiRejected');
    // The recipient already holds every File when the ordered channel delivers this marker.
    port.postMessage(rules.progressive ? {status:'ok', total:output.length} : {status:'ok', files:output});
    port.close();
}

// Only a session-bound request and the parent's authenticated channel can start this path.
async function directSelection() {
    try {
        await loadPicker();
        const data = await credentials();
        directProgress.hidden = true;
        const docs = await pick(data);
        if (docs === null) {
            port.postMessage({status:'cancel'});
            return;
        }
        if (!Array.isArray(docs) || !docs.length || docs.length > rules.maxFiles) throw new Error('ApiCount');
        const batchMap = new Map();
        const result = merge(batchMap, docs);
        const batch = [...batchMap.values()];
        if (result.invalid || result.capped || batch.length !== docs.length || batch.some(f => f.pickerFailed))
            throw new Error('ApiRejected');
        indicator.textContent = text.Verifying;
        directProgress.hidden = false;
        await verifyBatch(batch, data.access, () => {}, true);
        await transmit(batch, index => {
            indicator.textContent = text.Sending + ' ' + index + ' / ' + batch.length;
        });
    } catch (error) {
        // Only fixed translations may leave this frame, never raw Drive diagnostics.
        const safe = ['ApiCount','ApiType','ApiTotal','TooLarge','Mismatch','SourceChanged','ApiRejected','BadName','EmptySource'];
        const reason = safe.includes(error?.message) ? text[error.message] : text.ApiFailure;
        port.postMessage({status:'error', reason});
    } finally {
        port.close();
    }
}

async function run(choose) {
    if (busy || (request && !port)) return;
    busy = true;
    document.getElementById('diagnostics').hidden = true;
    controls();
    message(choose ? text.Loading : text.Verifying);
    try {
        if (choose) await loadPicker();
        const data = await credentials();
        let warning = '';
        if (choose) {
            message(text.Opening);
            const docs = await pick(data);
            if (!docs?.length) return message(text.Cancelled);
            const result = merge(files, docs);
            if (result.capped) warning = text.Limited;
            else if (result.invalid) warning = text.InvalidSelection;
        } else {
            for (const item of files.values()) item.status = 'Waiting';
        }
        draw();
        message(text.Verifying);
        const pending = [...files.values()].filter(item => item.status === 'Waiting');
        await verifyBatch(pending, data.access, row, choose);
        if (pending.length) csrf = await record('picker', pending.some(item => item.status === 'CheckedFile'), csrf);
        message(warning, Boolean(warning));
    } catch (error) {
        csrf = await record('picker', false, csrf);
        message(error instanceof Notice ? error.message : text.PickerError, true);
    } finally {
        busy = false;
        controls();
        browse.focus({preventScroll: true});
    }
}

async function send(item) {
    const response = await fetch(root.dataset.import, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: {'X-DDC-Picker': '1'},
        body: new URLSearchParams({
            token: csrf, folder: folder.value, duplicates: policy.value,
            fileid: item.id, resourcekey: item.resourceKey || '', version: item.version || ''
        }),
        signal: AbortSignal.timeout?.(90000)
    });
    const data = await response.json();
    if (!data.csrf || !['saved', 'skipped', 'failed'].includes(data.status)) throw new Error();
    csrf = data.csrf;
    return data;
}

async function transfer() {
    if (busy || start.disabled) return;
    busy = true;
    stopping = false;
    message();
    controls();
    const batch = [...files.values()];
    const counts = {saved: 0, skipped: 0, failed: 0};
    const totals = document.getElementById('totals');
    const update = () => {
        const parts = [[counts.saved, text.FileSaved], [counts.skipped, text.Skipped], [counts.failed, text.FileFailed]];
        const labels = parts.map(([count, word]) => count + ' ' + word.toLowerCase() +
            (locale === 'fr' && count > 1 ? 's' : ''));
        totals.textContent = [progress.value + ' / ' + batch.length, ...labels].join(' · ');
    };
    document.getElementById('destination').textContent = folder.selectedOptions[0].textContent;
    openFolder.href = gedUrl + folder.value.split('-')[0];
    openFolder.hidden = true;
    stop.hidden = stop.disabled = false;
    report.hidden = false;
    results.replaceChildren();
    progress.max = batch.length;
    progress.value = 0;
    update();
    const labels = batch.map(item => {
        const li = document.createElement('li');
        const name = document.createElement('span');
        name.dir = 'auto';
        name.textContent = item.name || text.FileUnknown;
        const label = document.createElement('span');
        label.className = 'status';
        label.textContent = text.Queued;
        li.append(name, label);
        results.append(li);
        return label;
    });
    report.scrollIntoView({block:'start'});
    try {
        for (const [index, item] of batch.entries()) {
            const label = labels[index];
            if (stopping || item.status !== 'CheckedFile') {
                label.textContent = stopping ? text.NotSent : text.Skipped + ' · ' + text[item.status];
                label.className = 'status warn';
                counts.skipped++;
            } else {
                label.textContent = text.Sending;
                try {
                    const data = await send(item);
                    counts[data.status]++;
                    if (data.status === 'saved') {
                        label.textContent = text.FileSaved + (data.name === item.name ? '' : ' · ' + data.name);
                        label.className = 'status ok';
                        files.delete(item.id);
                    } else if (data.status === 'skipped') {
                        label.textContent = text.Skipped + ' · ' + text[data.reason];
                        label.className = 'status warn';
                    } else {
                        label.textContent = data.error;
                        label.className = 'status error';
                    }
                } catch {
                    // A lost response can mean a committed write. Never replay it automatically.
                    counts.failed++;
                    label.textContent = text.UnknownResult;
                    label.className = 'status error';
                    stopping = true;
                }
            }
            progress.value = index + 1;
            update();
        }
    } finally {
        totals.textContent = (stopping ? text.ImportStopped : text.ImportDone) + ' · ' + totals.textContent;
        stop.hidden = true;
        openFolder.hidden = false;
        busy = false;
        draw();
        report.scrollIntoView({block:'nearest'});
    }
}

// A Dolibarr installation may rotate its form token on every request.
function syncFormToken() {
    if (port && root.dataset.rolling === '1') port.postMessage({kind:'ddc:csrf:1', csrf});
}

async function sendToForm() {
    if (busy || !port || deliver.disabled) return;
    const batch = [...files.values()];
    if (checkBatch(batch, rules) || batch.some(item => item.status !== 'CheckedFile')) return;
    busy = true;
    controls();
    message();
    let current;
    try {
        await transmit(batch, index => {
            review.textContent = text.Sending + ' ' + index + ' / ' + batch.length;
        }, item => { current = item; });
    } catch (error) {
        busy = false;
        if (rules.progressive) {
            // A retry must get a fresh channel, even in review mode.
            port.postMessage({status:'error'});
            port.close();
            return;
        }
        if (current) {
            current.status = Object.hasOwn(text, error.message) ? error.message : 'TransferFailed';
            row(current);
        }
        controls();
        message(error instanceof Notice ? error.message : text.ApiFailure, true);
        feedback.scrollIntoView({block:'nearest'});
    }
}

if (request) {
    document.getElementById('restrictions').textContent = [
        rules.accept.join(', ').toUpperCase(),
        rules.maxFiles + ' × ' + sizeText(rules.maxFileBytes),
        'Total ≤ ' + sizeText(rules.maxTotalBytes)
    ].join(' · ');
    if (!direct) deliver.addEventListener('click', sendToForm);
    function connect(event) {
        if (event.origin !== location.origin || event.source !== parent || parent === window || port ||
            event.data?.kind !== 'ddc:connect:1' || event.data.id !== request || !event.ports[0]) return;
        window.removeEventListener('message', connect);
        port = event.ports[0];
        syncFormToken();
        if (direct) {
            const cancel = document.getElementById('direct-cancel');
            cancel.disabled = false;
            cancel.onclick = () => {
                cancel.disabled = true;
                port.postMessage({status:'cancel'});
                port.close();
            };
            void directSelection();
        } else controls();
    }
    window.addEventListener('message', connect);
    if (parent !== window) parent.postMessage({kind:'ddc:ready:1', id:request}, location.origin);
    else message(text.ApiFailure, true);
}

folder?.addEventListener('change', controls);
start?.addEventListener('click', transfer);
stop?.addEventListener('click', () => {
    stopping = true;
    stop.disabled = true;
    document.getElementById('totals').textContent = text.StopAfter;
});
browse.addEventListener('click', () => run(true));
recheck.addEventListener('click', () => run(false));
clear.addEventListener('click', () => {
    files.clear();
    draw();
    message(text.ClearedList);
    browse.focus();
});
window.addEventListener('pagehide', () => {
    stopping = true;
    if (report) report.hidden = true;
    results?.replaceChildren();
    port?.close();
    dialog?.dispose();
    dialog = null;
    files.clear();
    draw();
});
window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });
draw();
