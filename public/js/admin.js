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
    const group = master.dataset.group;
    const boxes = group
      ? $$(`input[type=checkbox][name][data-group="${group}"]`)
      : formId
        ? $$(`input[type=checkbox][form="${formId}"][name]`)
        : $$('input[type=checkbox][name="ids[]"]', master.closest('form'));
    boxes.filter(b => !b.disabled).forEach(b => (b.checked = master.checked));
    updateSelectedCounts();
  }));

  // Live progress of a website crawl (Admin → Import): refresh the numbers every 5 seconds.
  const crawlBox = document.querySelector('[data-crawl-live]');
  if (crawlBox) {
    const fmt = n => Number(n).toLocaleString('en');
    const set = (field, text) => { const el = crawlBox.querySelector(`[data-field="${field}"]`); if (el) el.textContent = text; };
    const poll = async () => {
      try {
        const res = await fetch(crawlBox.dataset.crawlStatus, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return;
        const p = await res.json();
        set('visited', fmt(p.visited)); set('waiting', fmt(p.waiting)); set('titles', fmt(p.titles));
        set('pending_imports', fmt(p.pending_imports)); set('message', p.message || '');
        const bar = crawlBox.querySelector('[data-field="bar"]'); if (bar) bar.value = Math.min(p.visited, p.max_pages);
        if (p.status !== 'running' || p.stalled) { location.reload(); return; }
      } catch (e) { /* network hiccup: try again next time */ }
      setTimeout(poll, 5000);
    };
    setTimeout(poll, 5000);
  }

  // "N ticked" counters for grouped checkbox lists (catalogue import).
  function updateSelectedCounts() {
    $$('[data-count-selected]').forEach(out => {
      const n = $$(`input[type=checkbox][name][data-group]:checked`, out.closest('form')).length;
      out.textContent = `${n} ticked`;
    });
  }
  document.addEventListener('change', e => { if (e.target.matches('input[name][data-group]')) updateSelectedCounts(); });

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

  // ✨ AI assistant: Claude writes text into the form, Nano Banana / Higgsfield make images. Nothing is saved until "Save".
  const ai = $('[data-ai]');
  if (ai) {
    const form = ai.closest('form');
    const target = ai.dataset.ai;
    const status = $('[data-ai-status]', ai);
    const buttons = () => $$('[data-ai-write],[data-ai-image]', ai);
    const csrf = $('meta[name="csrf-token"]')?.content || '';
    const FIELDS = {
      movie: ['title', 'original_title', 'type', 'year', 'duration', 'quality', 'language', 'country', 'director', 'cast', 'excerpt', 'description'],
      page: ['title', 'content'],
      category: ['name', 'description'],
    };
    const LABELS = { excerpt: 'Short summary', description: 'Description', content: 'Content', meta_title: 'Meta title', meta_description: 'Meta description', focus_keyword: 'Focus keyword' };

    const say = (text, kind = '') => { status.textContent = text; status.className = 'ai-status small ' + kind; };
    const busy = on => { buttons().forEach(b => (b.disabled = on)); ai.classList.toggle('is-busy', on); };
    const valueOf = el => el?.tagName === 'SELECT' ? (el.value ? el.selectedOptions[0]?.text || '' : '') : (el?.value || '');

    const context = () => {
      const ctx = {};
      FIELDS[target].forEach(n => { const v = valueOf(form.elements[n]).trim(); if (v) ctx[n] = v; });
      const cats = $$('input[name="categories[]"]:checked', form).map(b => b.parentElement.textContent.trim());
      if (cats.length) ctx.categories = cats.join(', ');
      const notes = $('[data-ai-notes]', ai)?.value.trim();
      if (notes) ctx.notes = notes;
      return ctx;
    };

    const post = async (url, body) => {
      const res = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(body),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) {
        const firstError = data.errors && Object.values(data.errors)[0]?.[0];
        throw new Error(data.message && !firstError ? data.message : firstError
          || (res.status === 429 ? 'Too many AI requests. Wait a minute and try again.'
          : res.status === 419 ? 'Your session expired. Reload the page.' : `Request failed (${res.status}).`));
      }
      return data;
    };

    const setField = (name, value) => {
      const el = form.elements[name];
      if (!el) return;
      el.value = value;
      el.dispatchEvent(new Event('input', { bubbles: true })); // refresh counters and the Google preview
    };

    $('[data-ai-write]', ai)?.addEventListener('click', async () => {
      busy(true); say('Claude is writing… this can take up to a minute.', 'is-working');
      try {
        const { fields } = await post(ai.dataset.aiTextUrl, { target, context: context() });
        const filled = Object.keys(fields).filter(k => k in LABELS && fields[k] && form.elements[k]?.value.trim());
        if (filled.length && !confirm('Replace the text already in: ' + filled.map(k => LABELS[k]).join(', ') + '?')) {
          say('Nothing was changed.'); return;
        }
        Object.entries(fields).forEach(([k, v]) => { if (k in LABELS && v) setField(k, v); });
        const prompt = $('[data-ai-prompt]', ai);
        if (fields.poster_prompt && prompt && !prompt.value.trim()) prompt.value = fields.poster_prompt;
        say('Done. Review the text below, edit anything you like, then click Save.', 'is-ok');
      } catch (e) { say(e.message, 'is-error'); } finally { busy(false); }
    });

    $$('[data-ai-image]', ai).forEach(btn => btn.addEventListener('click', async () => {
      const kind = btn.dataset.aiImage;
      const slot = $(`[data-ai-slot="${kind}"]`, form);
      busy(true); say(`Generating the ${kind}… this can take up to two minutes.`, 'is-working');
      try {
        const data = await post(ai.dataset.aiImageUrl, {
          kind,
          provider: $('[data-ai-provider]', ai)?.value,
          prompt: $('[data-ai-prompt]', ai)?.value.trim(),
          title: form.elements.title?.value.trim(),
          excerpt: form.elements.excerpt?.value.trim(),
        });
        if (slot) {
          $('[data-ai-preview]', slot).src = data.url;
          $('[data-ai-input]', slot).value = data.path;
          slot.hidden = false;
          slot.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        say(`The new ${kind} is ready on the right. Click Save to use it.`, 'is-ok');
      } catch (e) { say(e.message, 'is-error'); } finally { busy(false); }
    }));

    $$('[data-ai-discard]', form).forEach(b => b.addEventListener('click', () => {
      const slot = b.closest('[data-ai-slot]');
      $('[data-ai-input]', slot).value = '';
      slot.hidden = true;
    }));
  }

  // Mobile sidebar
  $('[data-sidebar-toggle]')?.addEventListener('click', () => $('#sidebar').classList.toggle('open'));
})();
