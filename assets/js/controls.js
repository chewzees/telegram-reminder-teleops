(() => {
  const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

  function closeAll(except) {
    document.querySelectorAll('.cs-wrap.open, .cal-wrap.open').forEach((el) => {
      if (el !== except) el.classList.remove('open');
    });
  }

  function labelForSelect(select) {
    const opt = select.options[select.selectedIndex];
    return opt ? opt.textContent : '';
  }

  function enhanceSelect(select) {
    if (!select || select.dataset.enhanced === '1') return;
    if (select.closest('.cs-wrap')) return;

    select.dataset.enhanced = '1';
    const wrap = document.createElement('div');
    wrap.className = 'cs-wrap';
    if (select.className) wrap.classList.add(...select.className.split(/\s+/).filter(Boolean));

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'cs-trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');

    const menu = document.createElement('div');
    menu.className = 'cs-menu';
    menu.setAttribute('role', 'listbox');

    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(trigger);
    wrap.appendChild(menu);
    wrap.appendChild(select);
    select.classList.add('cs-native');
    select.tabIndex = -1;

    function rebuild() {
      menu.innerHTML = '';
      [...select.options].forEach((opt, index) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'cs-option' + (opt.selected ? ' selected' : '') + (opt.disabled ? ' disabled' : '');
        btn.textContent = opt.textContent;
        btn.disabled = opt.disabled;
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', opt.selected ? 'true' : 'false');
        btn.addEventListener('click', () => {
          if (opt.disabled) return;
          select.selectedIndex = index;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          sync();
          close();
        });
        menu.appendChild(btn);
      });
      trigger.innerHTML = `<span>${labelForSelect(select) || 'Select'}</span><span class="cs-caret" aria-hidden="true"></span>`;
    }

    function sync() {
      rebuild();
    }

    function open() {
      if (select.disabled) return;
      closeAll(wrap);
      wrap.classList.add('open');
      trigger.setAttribute('aria-expanded', 'true');
      const selected = menu.querySelector('.cs-option.selected');
      if (selected) selected.focus();
    }

    function close() {
      wrap.classList.remove('open');
      trigger.setAttribute('aria-expanded', 'false');
    }

    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (wrap.classList.contains('open')) close();
      else open();
    });

    menu.addEventListener('click', (e) => {
      e.stopPropagation();
    });

    select.addEventListener('change', sync);
    const observer = new MutationObserver(sync);
    observer.observe(select, { childList: true, subtree: true, attributes: true });

    rebuild();
  }

  function pad(n) {
    return String(n).padStart(2, '0');
  }

  function parseLocal(value) {
    if (!value) return null;
    const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
    if (!m) return null;
    return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4]), Number(m[5]));
  }

  function formatLocal(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
  }

  function formatDisplay(date) {
    return date.toLocaleString(undefined, {
      year: 'numeric', month: 'short', day: 'numeric',
      hour: '2-digit', minute: '2-digit',
    });
  }

  function enhanceDatetime(input) {
    if (!input || input.dataset.enhanced === '1') return;
    if (input.type !== 'datetime-local' && input.type !== 'date' && input.type !== 'time') return;

    input.dataset.enhanced = '1';
    const wrap = document.createElement('div');
    wrap.className = 'cal-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    input.classList.add('cal-native');

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'cal-trigger';
    wrap.insertBefore(trigger, input);

    const panel = document.createElement('div');
    panel.className = 'cal-panel';
    wrap.appendChild(panel);

    let view = parseLocal(input.value) || new Date();
    let selected = parseLocal(input.value);

    function syncTrigger() {
      selected = parseLocal(input.value);
      trigger.innerHTML = selected
        ? `<span>${formatDisplay(selected)}</span><span class="cal-icon" aria-hidden="true"></span>`
        : `<span class="cal-placeholder">Pick date & time</span><span class="cal-icon" aria-hidden="true"></span>`;
    }

    function setValue(date) {
      input.value = formatLocal(date);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      syncTrigger();
    }

    function render() {
      const year = view.getFullYear();
      const month = view.getMonth();
      const first = new Date(year, month, 1);
      const startPad = first.getDay();
      const daysInMonth = new Date(year, month + 1, 0).getDate();
      const hour = selected ? selected.getHours() : view.getHours();
      const minute = selected ? selected.getMinutes() : view.getMinutes();

      let daysHtml = DAYS.map((d) => `<span class="cal-dow">${d}</span>`).join('');
      for (let i = 0; i < startPad; i += 1) daysHtml += '<span class="cal-day empty"></span>';
      for (let d = 1; d <= daysInMonth; d += 1) {
        const isSelected = selected
          && selected.getFullYear() === year
          && selected.getMonth() === month
          && selected.getDate() === d;
        const isToday = (() => {
          const now = new Date();
          return now.getFullYear() === year && now.getMonth() === month && now.getDate() === d;
        })();
        daysHtml += `<button type="button" class="cal-day${isSelected ? ' selected' : ''}${isToday ? ' today' : ''}" data-day="${d}">${d}</button>`;
      }

      panel.innerHTML = `
        <div class="cal-head">
          <button type="button" class="cal-nav" data-nav="-1" aria-label="Previous month">‹</button>
          <strong>${MONTHS[month]} ${year}</strong>
          <button type="button" class="cal-nav" data-nav="1" aria-label="Next month">›</button>
        </div>
        <div class="cal-grid">${daysHtml}</div>
        <div class="cal-time">
          <label>Hour
            <input type="number" class="cal-hour" min="0" max="23" value="${pad(hour)}">
          </label>
          <label>Minute
            <input type="number" class="cal-minute" min="0" max="59" value="${pad(minute)}">
          </label>
        </div>
        <div class="cal-actions">
          <button type="button" class="btn ghost small" data-cal="today">Today</button>
          <button type="button" class="btn primary small" data-cal="done">Done</button>
        </div>
      `;
    }

    function open() {
      if (input.disabled) return;
      closeAll(wrap);
      selected = parseLocal(input.value);
      view = selected ? new Date(selected) : new Date();
      render();
      wrap.classList.add('open');
    }

    function close() {
      wrap.classList.remove('open');
    }

    function applyFromPanel(day) {
      const hourEl = panel.querySelector('.cal-hour');
      const minuteEl = panel.querySelector('.cal-minute');
      let h = Number(hourEl.value);
      let m = Number(minuteEl.value);
      if (Number.isNaN(h)) h = 0;
      if (Number.isNaN(m)) m = 0;
      h = Math.min(23, Math.max(0, h));
      m = Math.min(59, Math.max(0, m));
      const base = selected || view;
      const next = new Date(
        view.getFullYear(),
        view.getMonth(),
        day ?? (selected ? selected.getDate() : view.getDate()),
        h,
        m
      );
      setValue(next);
      selected = next;
      render();
    }

    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (wrap.classList.contains('open')) close();
      else open();
    });

    panel.addEventListener('click', (e) => {
      e.stopPropagation();
      const nav = e.target.closest('[data-nav]');
      if (nav) {
        view = new Date(view.getFullYear(), view.getMonth() + Number(nav.dataset.nav), 1);
        render();
        return;
      }
      const dayBtn = e.target.closest('.cal-day[data-day]');
      if (dayBtn) {
        applyFromPanel(Number(dayBtn.dataset.day));
        return;
      }
      const action = e.target.closest('[data-cal]');
      if (!action) return;
      if (action.dataset.cal === 'today') {
        const now = new Date();
        view = new Date(now);
        setValue(now);
        selected = now;
        render();
      }
      if (action.dataset.cal === 'done') {
        applyFromPanel();
        close();
      }
    });

    panel.addEventListener('mousedown', (e) => {
      e.stopPropagation();
    });

    panel.addEventListener('change', (e) => {
      if (e.target.matches('.cal-hour, .cal-minute')) applyFromPanel();
    });

    // Keep panel open while typing hour/minute
    panel.addEventListener('focusin', (e) => {
      e.stopPropagation();
    });

    input.addEventListener('change', syncTrigger);
    input.addEventListener('input', syncTrigger);
    syncTrigger();
  }

  function enhanceAll(root = document) {
    root.querySelectorAll('select').forEach(enhanceSelect);
    root.querySelectorAll('input[type="datetime-local"]').forEach(enhanceDatetime);
  }

  function isInsideControl(event) {
    const path = typeof event.composedPath === 'function' ? event.composedPath() : [];
    if (path.some((node) => node instanceof Element && (node.classList.contains('cs-wrap') || node.classList.contains('cal-wrap')))) {
      return true;
    }
    const target = event.target;
    return !!(target && target.closest && target.closest('.cs-wrap, .cal-wrap'));
  }

  document.addEventListener('click', (e) => {
    if (!isInsideControl(e)) closeAll();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAll();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => enhanceAll());
  } else {
    enhanceAll();
  }

  window.TeleOpsControls = { enhanceSelect, enhanceDatetime, enhanceAll };
})();
