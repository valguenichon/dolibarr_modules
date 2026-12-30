// SPDX-License-Identifier: GPL-3.0-or-later
import {readClient} from './client.js?v=0.8.0';

const form = document.getElementById('ddc-json');
if (form) {
    const input = document.getElementById('ddc-file');
    const choose = document.getElementById('ddc-choose');
    const initial = choose.textContent;
    choose.onclick = () => input.click();
    const preview = document.getElementById('ddc-preview');
    const notice = document.getElementById('ddc-error');
    const manual = form.elements.manual;
    const messages = JSON.parse(form.dataset.messages);
    let data, generation = 0;
    function clear() {
        generation++;
        data = null;
        choose.textContent = initial;
        input.value = '';
        notice.hidden = preview.hidden = true;
        preview.querySelectorAll('dd').forEach(el => {el.textContent = '';});
        manual.required = manual.checked = false;
    }
    window.addEventListener('pagehide', clear);
    document.getElementById('ddc-cancel').onclick = () => {clear(); choose.focus();};
    input.onchange = async () => {
        const file = input.files[0];
        clear();
        if (!file) return;
        choose.textContent = choose.dataset.again;
        const id = generation;
        try {
            const parsed = await readClient(file, form.dataset);
            if (id !== generation) return;
            data = parsed;
            const values = [data.project_id || messages.absent, data.ddc_client.slice(0,6) + '…apps.googleusercontent.com',
                messages.present, data.origin ? messages.match : messages.verify, data.redirect ? messages.match : messages.verify];
            preview.querySelectorAll('dd').forEach((el,i) => {el.textContent = values[i];});
            manual.required = !data.origin || !data.redirect;
            manual.parentElement.hidden = !manual.required;
            preview.hidden = false;
        } catch (error) {
            if (id !== generation) return;
            notice.textContent = messages[error.message] || messages.invalid;
            notice.hidden = false;
        }
    };
    form.addEventListener('submit', event => {if (!data) event.preventDefault();});
    form.addEventListener('formdata', event => {
        if (data) for (const [name, value] of Object.entries(data)) event.formData.set(name, value);
    });
}
