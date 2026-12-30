// SPDX-License-Identifier: GPL-3.0-or-later
import {record} from './trial.js?v=0.8.0';
import {checkBatch} from './limits.js?v=0.8.0';
import {formatSize} from './drive.js?v=0.8.0';

const list = document.getElementById('results');
const input = document.getElementById('local-input');
const reset = document.getElementById('clear');
const feedback = document.getElementById('feedback');
const button = document.querySelector('[data-ddc-v1]');
const rules = {accept:['pdf', 'jpg', 'jpeg', 'png'], maxFiles:3, maxFileBytes:10485760, maxTotalBytes:20971520};

function message(value, error = false) {
    feedback.textContent = value;
    feedback.classList.toggle('error', error);
}

function count() {
    document.getElementById('count').textContent = list.childElementCount;
    document.getElementById('demo-empty').hidden = !!list.childElementCount;
    reset.disabled = !list.childElementCount;
}

function receive(files, source) {
    if (checkBatch(files, rules)) return message(feedback.dataset.error, true);
    for (const file of files) {
        const li = document.createElement('li');
        const name = document.createElement('span');
        name.dir = 'auto';
        name.textContent = file.name;
        const info = document.createElement('span');
        info.className = 'status ok';
        info.textContent = [source, file.type, formatSize(file.size, document.documentElement.lang,
            list.dataset.units.split(';'))].filter(Boolean).join(' · ');
        li.append(name, info);
        list.append(li);
    }
    message(feedback.dataset.success);
    count();
    return true;
}

button?.addEventListener('dolidriveconnect:result', async ({detail}) => {
    const ok = detail.status === 'ok' && receive(detail.files, 'Google Drive');
    if (ok) message(feedback.dataset.success);
    else if (detail.status === 'cancel') message(feedback.dataset.cancel);
    else message(detail.error || feedback.dataset.error, true);
    const token = document.querySelector('meta[name="anti-csrf-newtoken"]');
    if (token && detail.status !== 'cancel') token.content = await record('demo', ok, token.content);
});
document.getElementById('local').addEventListener('click', () => input.click());
input.addEventListener('change', () => {
    if (input.files.length) receive([...input.files], list.dataset.local);
    input.value = '';
});
function clear() {
    list.replaceChildren();
    input.value = '';
    message('');
    count();
}
reset.addEventListener('click', clear);
window.addEventListener('pagehide', clear);
