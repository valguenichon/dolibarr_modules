/* Client-side helper: bulk pre-fill only. The PHP preview/apply workflow validates and saves. */
(function () {
  'use strict';
  function init() {
    const form = document.getElementById('bcb-uc-form');
    if (!form) return;

    const lines = Array.from(form.querySelectorAll('.bcb-uc-row')).map(function (row) {
      return {
        check: row.querySelector('.bcb-uc-checkbox'),
        select: row.querySelector('.bcb-uc-select')
      };
    }).filter(function (line) { return line.check && line.select; });

    const selectAll = document.getElementById('bcb-uc-select-all');
    const bulkToolbar = document.getElementById('bcb-uc-bulk-toolbar');
    const bulkCategory = document.getElementById('bcb-uc-bulk-category');
    const bulkApply = document.getElementById('bcb-uc-bulk-apply');
    const feedback = document.getElementById('bcb-uc-bulk-feedback');
    const submit = document.getElementById('bcb-uc-submit');
    const countLabel = document.getElementById('bcb-uc-selected');
    if (!selectAll || !bulkToolbar || !bulkCategory || !bulkApply || !submit || !countLabel) return;

    function selectedLines() {
      return lines.filter(function (line) { return line.check.checked; });
    }

    function update() {
      const chosen = lines.filter(function (line) { return line.select.value !== '0'; }).length;
      countLabel.textContent = chosen + (chosen > 1 ? ' écritures à catégoriser' : ' écriture à catégoriser');
      submit.disabled = chosen === 0;

      const selected = selectedLines().length;
      bulkToolbar.style.display = selected ? 'flex' : 'none';
      document.getElementById('bcb-uc-bulk-count').textContent = selected + (selected > 1 ? ' écritures sélectionnées' : ' écriture sélectionnée');
      bulkApply.disabled = selected === 0 || bulkCategory.value === '0';
      selectAll.checked = lines.length > 0 && selected === lines.length;
      selectAll.indeterminate = selected > 0 && selected < lines.length;
    }

    selectAll.addEventListener('change', function () {
      lines.forEach(function (line) { line.check.checked = selectAll.checked; });
      update();
    });
    lines.forEach(function (line) {
      line.check.addEventListener('change', update);
      line.select.addEventListener('change', function () {
        if (feedback) feedback.style.display = 'none';
        update();
      });
    });
    bulkCategory.addEventListener('change', update);

    bulkApply.addEventListener('click', function () {
      const checked = selectedLines();
      const categoryId = bulkCategory.value;
      if (!checked.length || categoryId === '0' || !/^[1-9][0-9]*$/.test(categoryId)) return;

      // Choices for checked rows only; other individual choices stay untouched.
      checked.forEach(function (line) {
        const isAvailable = Array.from(line.select.options).some(function (option) { return option.value === categoryId; });
        if (isAvailable) line.select.value = categoryId;
        line.check.checked = false;
      });
      if (feedback) {
        feedback.textContent = 'Catégorie appliquée aux sélecteurs de ' + checked.length + (checked.length > 1 ? ' écritures. Vérifiez puis confirmez les affectations en bas de page.' : ' écriture. Vérifiez puis confirmez l’affectation en bas de page.');
        feedback.style.display = 'block';
      }
      update();
    });
    update();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
