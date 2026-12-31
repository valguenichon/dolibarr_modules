// SPDX-License-Identifier: GPL-3.0-or-later
import {checkBatch} from './limits.js?v=0.8.0';

// Runs on the consumer page. Only the dedicated picker contacts Google.
function openPicker(button) {
    const id = button.dataset.ddcV1;
    const url = new URL(button.dataset.ddcPage, location.href);
    const rules = JSON.parse(button.dataset.ddcPolicy);
    if (url.origin !== location.origin) return;
    if (button.disabled || !button.dispatchEvent(new CustomEvent('dolidriveconnect:open', {
        cancelable:true, detail:{version:1, directPicker:rules.directPicker === true}
    }))) return;
    url.searchParams.set('ddc_request', id);
    const dialog = document.createElement('dialog');
    const frame = document.createElement('iframe');
    const close = document.createElement('button');
    dialog.setAttribute('aria-label', button.textContent);
    if (rules.directPicker) {
        // Keep native modality, Escape and focus handling without a second panel.
        Object.assign(dialog.style, {position:'fixed', inset:'0', margin:'0', padding:'0', border:'0',
            width:'100%', height:'100%', maxWidth:'none', maxHeight:'none', borderRadius:'0',
            overflow:'hidden', background:'transparent', boxShadow:'none', outline:'none'});
    } else {
        Object.assign(dialog.style, {padding:'0', border:'0', borderRadius:'12px', width:'min(1180px,96vw)',
            height:'92vh', maxWidth:'96vw', maxHeight:'96vh', background:'#f4f7fb', overflow:'hidden',
            boxShadow:'0 8px 55px #142c4d55'});
        close.type = 'button';
        close.textContent = button.dataset.ddcClose + ' ×';
        Object.assign(close.style, {height:'42px', padding:'0 15px', color:'#145d9d', fontWeight:'600',
            cursor:'pointer', border:'none', background:'white', width:'100%', textAlign:'right'});
        dialog.append(close);
    }
    frame.title = button.textContent;
    frame.referrerPolicy = 'no-referrer';
    Object.assign(frame.style, {width:'100%', height:rules.directPicker ? '100%' : 'calc(100% - 42px)',
        border:'none', display:'block', background:'transparent', maxWidth:'none', maxHeight:'none'});
    const token = button.form?.querySelector('input[type="hidden"][name="token"]');
    const meta = document.querySelector('meta[name="anti-csrf-newtoken"]');
    const received = new Map();
    let expected;
    let done = false;
    let port;
    const timeout = setTimeout(() => finish('error'), 20000);
    function finish(status, files = [], reason = button.dataset.ddcError) {
        if (done) return;
        done = true;
        received.clear();
        clearTimeout(timeout);
        window.removeEventListener('message', ready);
        window.removeEventListener('pagehide', leave);
        port?.close();
        dialog.remove();
        button.disabled = false;
        button.focus({preventScroll:true});
        button.dispatchEvent(new CustomEvent('dolidriveconnect:result', {
            detail: {version:1, status, files, error:status === 'error' ? reason : ''}
        }));
    }
    const leave = () => finish('cancel');
    function ready(event) {
        if (event.origin !== location.origin || event.source !== frame.contentWindow ||
            event.data?.kind !== 'ddc:ready:1' || event.data.id !== id || port) return;
        clearTimeout(timeout);
        const channel = new MessageChannel();
        port = channel.port1;
        port.onmessageerror = () => finish('error');
        port.onmessage = ({data}) => {
            if (done) return;
            if (data?.kind === 'ddc:file:1') {
                const {index, total, file} = data;
                if (!rules.progressive || !Number.isInteger(total) || total < 1 || total > rules.maxFiles ||
                    (expected !== undefined && total !== expected) || !Number.isInteger(index) ||
                    index < 0 || index >= total || received.has(index) || !(file instanceof File) ||
                    checkBatch([...received.values(), file], rules)) return finish('error');
                expected = total;
                received.set(index, file);
                button.dispatchEvent(new CustomEvent('dolidriveconnect:file', {
                    detail:{version:1, file, index, total}
                }));
                return;
            }
            // Keep the host form usable on instances with per-request CSRF rotation.
            // This internal control message never enters the public result.
            if (data?.kind === 'ddc:csrf:1' && typeof data.csrf === 'string') {
                if (token) token.value = data.csrf;
                if (meta) meta.content = data.csrf;
                return;
            }
            if (rules.directPicker && data?.status === 'error' && typeof data.reason === 'string')
                return finish('error', [], data.reason);
            if (data?.status === 'cancel') return finish('cancel');
            if (rules.progressive) {
                if (data?.status !== 'ok' || !expected || data.total !== expected ||
                    received.size !== expected) return finish('error');
                const ordered = Array.from({length:expected}, (_, i) => received.get(i));
                if (checkBatch(ordered, rules)) return finish('error');
                return finish('ok', ordered);
            }
            if (data?.status !== 'ok' || !Array.isArray(data.files) ||
                !data.files.every(f => f instanceof File) || checkBatch(data.files, rules)) return finish('error');
            finish('ok', data.files);
        };
        frame.contentWindow.postMessage({kind:'ddc:connect:1', id}, location.origin, [channel.port2]);
    }
    button.disabled = true;
    window.addEventListener('message', ready);
    window.addEventListener('pagehide', leave);
    close.onclick = leave;
    dialog.oncancel = leave;
    frame.onerror = () => finish('error');
    frame.onload = () => {
        try {
            if (!frame.contentDocument?.querySelector('#selection[data-request="' + id + '"]')) finish('error');
        } catch { finish('error'); }
    };
    frame.src = url.href;
    dialog.append(frame);
    document.body.append(dialog);
    try { dialog.showModal(); } catch { finish('error'); }
}

for (const button of document.querySelectorAll('button[data-ddc-v1]')) {
    if (!window.HTMLDialogElement || !window.MessageChannel) {
        button.hidden = true;
        continue;
    }
    button.addEventListener('click', () => openPicker(button));
    button.disabled = false;
}
