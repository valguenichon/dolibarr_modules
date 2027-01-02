/* Sélection de lignes dans la colonne de cases à cocher native (hors rapprochement). */
(function () {
  'use strict';
  function ready() {
    const toolbar = document.getElementById('bcb-toolbar');
    if (!toolbar || toolbar.dataset.initialized === '1') return;
    toolbar.dataset.initialized = '1';

    const status = document.getElementById('bcb-status');
    if (status && status.form) {
      status.addEventListener('change', function () {
        const form = status.form;
        if (form.elements.page) form.elements.page.value = '0';
        if (form.elements.pageplusone) form.elements.pageplusone.value = '1';
        const search = form.querySelector('[name="button_search"]');
        if (search) search.click();
        else form.requestSubmit();
      });
    }
    const table = document.querySelector('table.tagtable.liste');
    if (!table) return;
    const left = toolbar.dataset.selectionLeft === '1';
    const category = document.getElementById('bcb-category');
    const btn = document.getElementById('bcb-apply');
    const countLabel = document.getElementById('bcb-count');
    const boxes = [];

    // Chaque écriture a un lien vers la fiche line.php (même si la colonne Réf. est masquée).
    table.querySelectorAll('tr.oddeven').forEach(function (tr) {
      const lineLink = Array.from(tr.querySelectorAll('a[href]')).find(function (a) {
        try {
          const u = new URL(a.href, window.location.href);
          return u.pathname.endsWith('/compta/bank/line.php') && /^[1-9][0-9]*$/.test(u.searchParams.get('rowid') || '');
        } catch (_e) { return false; }
      });
      if (!lineLink) return;
      const id = new URL(lineLink.href).searchParams.get('rowid');
      const cells = Array.from(tr.children).filter(function (node) { return node.tagName === 'TD'; });
      const cell = left ? cells[0] : cells[cells.length - 1];
      if (!cell || cell.querySelector('input[type="checkbox"]')) return;
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.className = 'flat bcb-line-checkbox';
      input.value = id;
      input.setAttribute('aria-label', 'Sélectionner l’écriture ' + id);
      input.title = 'Sélectionner cette écriture pour la catégoriser';
      input.addEventListener('change', update);
      cell.appendChild(input);
      boxes.push(input);
    });

    if (!boxes.length) {
      countLabel.textContent = 'Aucune écriture sélectionnable sur cette page';
      btn.disabled = true;
      return;
    }

    const titles = table.querySelectorAll('tr.liste_titre');
    if (titles.length) {
      const title = titles[0];
      const cells = Array.from(title.children).filter(function (node) { return node.tagName === 'TD' || node.tagName === 'TH'; });
      const cell = left ? cells[0] : cells[cells.length - 1];
      if (cell) {
        const all = document.createElement('input');
        all.type = 'checkbox';
        all.className = 'bcb-select-all';
        all.title = 'Tout sélectionner sur cette page';
        all.setAttribute('aria-label', 'Tout sélectionner sur cette page');
        all.style.marginLeft = '6px';
        all.addEventListener('change', function () {
          boxes.forEach(function (box) { box.checked = all.checked; });
          update();
        });
        cell.appendChild(all);
      }
    }

    function update() {
      const selected = boxes.filter(function (b) { return b.checked; });
      const n = selected.length;
      countLabel.textContent = n + (n > 1 ? ' écritures sélectionnées' : ' écriture sélectionnée');
      // Barre d'actions entièrement masquée si rien n'est sélectionné.
      toolbar.style.display = n ? 'flex' : 'none';
      btn.disabled = !n || !category.value;
      const all = table.querySelector('.bcb-select-all');
      if (all) {
        all.checked = n === boxes.length;
        all.indeterminate = n > 0 && n < boxes.length;
      }
    }
    category.addEventListener('change', update);
    btn.addEventListener('click', function () {
      const ids = boxes.filter(function (box) { return box.checked; }).map(function (box) { return box.value; });
      if (!ids.length || !category.value || !/^[1-9][0-9]*$/.test(category.value)) return;
      const form = document.createElement('form');
      form.method = 'post';
      form.action = toolbar.dataset.endpoint;
      form.style.display = 'none';
      function hidden(name, value) {
        const el = document.createElement('input');
        el.type = 'hidden'; el.name = name; el.value = value;
        form.appendChild(el);
      }
      hidden('action', 'preview');
      hidden('token', toolbar.dataset.token);
      hidden('bcbmode', document.getElementById('bcb-mode').value);
      hidden('categoryid', category.value);
      const back = new URL(window.location.href);
      if (status && status.form) {
        back.search = '';
        for (const [name, value] of new FormData(status.form)) {
          if (value && typeof value === 'string' && /^(search_[a-z0-9_]+|bid|id|ref|page|limit|sortfield|sortorder|contextpage)$/i.test(name)) {
            back.searchParams.set(name, value);
          }
        }
      }
      hidden('returnto', back.pathname + back.search);
      ids.forEach(function (id) { hidden('ids[]', id); });
      document.body.appendChild(form);
      form.submit();
    });
    update();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
})();
