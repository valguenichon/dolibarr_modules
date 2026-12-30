// SPDX-License-Identifier: GPL-3.0-or-later
export async function record(test, ok, token) {
    const trial = document.getElementById('ddc-trial');
    if (!trial) return token;
    const {url, ref, saved, failed} = trial.dataset;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 8000);
    try {
        const response = await fetch(url, {method:'POST', credentials:'same-origin', cache:'no-store',
            signal:controller.signal, redirect:'error', headers:{'X-DDC-Test':'1'},
            body:new URLSearchParams({token, test, ref, ok:ok ? '1' : '0'})});
        const data = await response.json();
        trial.classList.add('ddc-result');
        trial.scrollIntoView?.({block:'nearest'});
        trial.textContent = response.ok ? saved : failed;
        return data.csrf || token;
    } catch {
        trial.textContent = failed;
        return token;
    } finally { clearTimeout(timer); }
}
