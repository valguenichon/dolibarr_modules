// SPDX-License-Identifier: GPL-3.0-or-later
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.ddc .ddc-copy').forEach(button => {
        const code = button.parentElement.nextElementSibling;
        const initial = button.textContent;
        let timer;
        button.hidden = false;
        button.addEventListener('click', async () => {
            clearTimeout(timer);
            try {
                await navigator.clipboard.writeText(code.textContent);
                button.textContent = button.dataset.success;
            } catch {
                const range = document.createRange();
                range.selectNodeContents(code);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
                button.textContent = button.dataset.manual;
            }
            timer = setTimeout(() => { button.textContent = initial; }, 2500);
        });
    });
});
