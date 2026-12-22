/* Front-end behaviour: no dependencies, progressive enhancement. */
(() => {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const rtl = document.documentElement.dir === 'rtl';
  const csrf = $('meta[name="csrf-token"]')?.content;

  /* Mobile menu */
  const toggle = $('[data-menu-toggle]');
  const nav = $('#main-nav');
  toggle?.addEventListener('click', () => {
    const open = nav.classList.toggle('open');
    toggle.setAttribute('aria-expanded', open);
    document.body.style.overflow = open ? 'hidden' : '';
  });

  /* "More" dropdown */
  $$('[data-dropdown]').forEach(btn => btn.addEventListener('click', e => {
    e.stopPropagation();
    const li = btn.parentElement;
    btn.setAttribute('aria-expanded', li.classList.toggle('open'));
  }));
  document.addEventListener('click', () => $$('.has-dropdown.open').forEach(li => li.classList.remove('open')));

  /* Hero slider */
  const slider = $('[data-slider]');
  if (slider) {
    const slides = $$('[data-slide]', slider);
    const dots = $$('[data-dot]', slider);
    let i = 0, timer;
    const go = n => {
      slides[i].classList.remove('is-active'); slides[i].setAttribute('aria-hidden', 'true'); dots[i]?.classList.remove('is-active');
      i = (n + slides.length) % slides.length;
      slides[i].classList.add('is-active'); slides[i].removeAttribute('aria-hidden'); dots[i]?.classList.add('is-active');
    };
    const play = () => { clearInterval(timer); if (slides.length > 1) timer = setInterval(() => go(i + 1), 6500); };
    dots.forEach(d => d.addEventListener('click', () => { go(+d.dataset.dot); play(); }));
    slider.addEventListener('mouseenter', () => clearInterval(timer));
    slider.addEventListener('mouseleave', play);
    let x0 = null;
    slider.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; }, { passive: true });
    slider.addEventListener('touchend', e => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) { go(i + ((dx < 0) !== rtl ? 1 : -1)); play(); }
      x0 = null;
    });
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) play();
  }

  /* Horizontal rows */
  $$('[data-scroller]').forEach(sc => {
    const track = $('.row-track', sc);
    $$('[data-scroll]', sc).forEach(b => b.addEventListener('click', () => {
      const dir = +b.dataset.scroll * (rtl ? -1 : 1);
      track.scrollBy({ left: dir * track.clientWidth * 0.85 });
    }));
  });

  /* Live search suggestions */
  const search = $('[data-search]');
  if (search) {
    const input = $('input', search), box = $('.suggest', search);
    let ctrl, t, active = -1;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const close = () => { box.hidden = true; active = -1; };
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 2) return close();
      t = setTimeout(async () => {
        ctrl?.abort(); ctrl = new AbortController();
        try {
          const res = await fetch(`${input.dataset.suggestUrl}?q=${encodeURIComponent(q)}`, { signal: ctrl.signal, headers: { Accept: 'application/json' } });
          const items = await res.json();
          box.innerHTML = items.length
            ? items.map(m => `<a href="${esc(m.url)}" role="option"><img src="${esc(m.poster)}" alt="" loading="lazy"><span>${esc(m.title)}${m.year ? ` <small class="muted">(${esc(m.year)})</small>` : ''}</span></a>`).join('')
            : `<div class="s-empty">${esc(document.documentElement.lang.startsWith('ar') ? 'لا توجد نتائج' : 'No results')}</div>`;
          box.hidden = false; active = -1;
        } catch (e) { /* aborted */ }
      }, 220);
    });
    input.addEventListener('keydown', e => {
      const links = $$('a', box);
      if (box.hidden || !links.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
        links.forEach((l, k) => l.classList.toggle('active', k === active));
      } else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); links[active].click(); }
      else if (e.key === 'Escape') close();
    });
    document.addEventListener('click', e => { if (!search.contains(e.target)) close(); });
  }

  /* Subscribe forms (AJAX with graceful fallback) */
  $$('[data-subscribe]').forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const msg = $('.form-msg', form), btn = $('button[type=submit]', form);
    msg.className = 'form-msg'; msg.textContent = ''; btn.disabled = true;
    try {
      const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
      const data = await res.json().catch(() => ({}));
      if (res.ok) {
        msg.classList.add('ok'); msg.textContent = data.message; form.reset();
        document.cookie = 'subscribed=1;max-age=31536000;path=/;SameSite=Lax';
        setTimeout(() => closeModal(), 2200);
      } else {
        msg.classList.add('err');
        msg.textContent = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Error');
      }
    } catch { msg.classList.add('err'); msg.textContent = 'Network error'; }
    btn.disabled = false;
  }));

  /* Subscribe popup: once, after 25 s or 60% scroll, never on forms pages */
  const modal = $('#subscribe-modal');
  const closeModal = () => { if (modal && !modal.hidden) { modal.hidden = true; document.body.style.overflow = ''; } };
  if (modal && !localStorage.getItem('sub-popup') && !$('.card-form')) {
    let shown = false;
    const show = () => {
      if (shown) return; shown = true;
      localStorage.setItem('sub-popup', Date.now());
      modal.hidden = false; $('input[type=email]', modal)?.focus();
    };
    setTimeout(show, 25000);
    addEventListener('scroll', () => { if (scrollY / (document.body.scrollHeight - innerHeight) > 0.6) show(); }, { passive: true });
    $$('[data-close]', modal).forEach(el => el.addEventListener('click', closeModal));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
  }

  /* Cookie consent */
  const bar = $('#cookie-bar');
  if (bar && !localStorage.getItem('cookie-consent')) {
    bar.hidden = false;
    $$('[data-consent]', bar).forEach(b => b.addEventListener('click', () => {
      localStorage.setItem('cookie-consent', b.dataset.consent);
      if (b.dataset.consent === 'yes' && typeof gtag === 'function') gtag('consent', 'update', { analytics_storage: 'granted' });
      bar.hidden = true;
    }));
  }

  /* Copy link */
  $$('[data-copy]').forEach(b => b.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(b.dataset.copy); const t = b.textContent; b.textContent = '✔'; setTimeout(() => (b.textContent = t), 1500); } catch {}
  }));

  /* Toasts */
  $$('[data-autohide]').forEach(t => setTimeout(() => { t.style.opacity = 0; setTimeout(() => t.remove(), 500); }, 4500));

  /* Scroll the active episode into view */
  $('.episode-list a.active')?.scrollIntoView({ block: 'center', behavior: 'instant' });
})();
