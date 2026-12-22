(() => {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];

  // Confirm dangerous actions
  $$('[data-confirm]').forEach(btn => btn.addEventListener('click', e => {
    if (!confirm(btn.dataset.confirm)) e.preventDefault();
  }));

  // Select all checkboxes (in the same form, or the form named by the "form" attribute)
  $$('[data-select-all]').forEach(master => master.addEventListener('change', () => {
    const formId = master.getAttribute('form');
    const boxes = formId
      ? $$(`input[type=checkbox][form="${formId}"][name]`)
      : $$('input[type=checkbox][name="ids[]"]', master.closest('form'));
    boxes.filter(b => !b.disabled).forEach(b => (b.checked = master.checked));
  }));

  // Character counters
  $$('[data-counter]').forEach(input => {
    const label = $(`[data-count-for="${input.name}"]`);
    const max = +input.dataset.counter;
    const update = () => {
      if (!label) return;
      const n = input.value.length;
      label.textContent = `${n}/${max}`;
      label.className = n === 0 ? '' : (n > max ? 'over' : (n < max * 0.45 ? 'under' : 'good'));
    };
    input.addEventListener('input', update); update();
  });

  // Live Google (SERP) preview
  const serp = $('[data-serp]');
  if (serp) {
    const title = $('[data-serp-title]', serp), desc = $('[data-serp-desc]', serp);
    const get = s => $(`[data-serp-source="${s}"]`);
    const update = () => {
      title.textContent = (get('title')?.value || get('title-fallback')?.value || '').slice(0, 65) || 'Page title';
      desc.textContent = (get('desc')?.value || get('desc-fallback')?.value || '').slice(0, 160) || 'Meta description will appear here…';
    };
    $$('[data-serp-source]').forEach(el => el.addEventListener('input', update)); update();
  }

  // Loading state on long actions
  $$('[data-loading]').forEach(btn => btn.closest('form')?.addEventListener('submit', () => {
    btn.disabled = true; btn.textContent = btn.dataset.loading;
  }));

  // Mobile sidebar
  $('[data-sidebar-toggle]')?.addEventListener('click', () => $('#sidebar').classList.toggle('open'));
})();
