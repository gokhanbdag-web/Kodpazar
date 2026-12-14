'use strict';
const siteToggle = document.querySelector('.site-menu-toggle');
const siteNav = document.querySelector('#site-nav');
if (siteToggle && siteNav && window.bootstrap) {
  const collapse = window.bootstrap.Collapse.getOrCreateInstance(siteNav, {toggle:false});
  const desktop = window.matchMedia('(min-width: 960px)');
  siteNav.addEventListener('show.bs.collapse', () => siteToggle.setAttribute('aria-label','Site menüsünü kapat'));
  siteNav.addEventListener('hide.bs.collapse', () => siteToggle.setAttribute('aria-label','Site menüsünü aç'));
  document.addEventListener('pointerdown', event => {
    if (!desktop.matches && siteNav.classList.contains('show') && !siteNav.contains(event.target) && !siteToggle.contains(event.target)) collapse.hide();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !desktop.matches && siteNav.classList.contains('show')) {
      collapse.hide(); siteToggle.focus();
    }
  });
  desktop.addEventListener('change', event => {
    if (event.matches && siteNav.classList.contains('show')) collapse.hide();
  });
  siteNav.addEventListener('shown.bs.collapse', () => { if (desktop.matches) collapse.hide(); });
}

const sidebar = document.querySelector('.sidebar');
const menu = document.querySelector('[data-menu]');
if (menu && sidebar) {
  const close = sidebar.querySelector('[data-menu-close]');
  const setOpen = (open, restoreFocus = false) => {
    sidebar.classList.toggle('open', open);
    menu.setAttribute('aria-expanded', String(open));
    if (open && close) close.focus();
    if (!open && restoreFocus) menu.focus();
  };
  menu.addEventListener('click', () => setOpen(!sidebar.classList.contains('open')));
  if (close) close.addEventListener('click', () => setOpen(false, true));
  document.addEventListener('click', (event) => {
    if (sidebar.classList.contains('open') && !sidebar.contains(event.target) && !menu.contains(event.target)) setOpen(false);
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebar.classList.contains('open')) setOpen(false, true);
  });
}
const personal = document.querySelector('[data-personal]');
if (personal) {
  const update = () => { const saas = document.querySelector('[name="mode"]:checked').value === 'saas'; personal.hidden = saas; const packages = document.querySelector('[data-saas-packages]'); if (packages) packages.hidden = !saas; };
  document.querySelectorAll('[name="mode"]').forEach((radio) => radio.addEventListener('change', update));
  update();
}

const orderForm = document.querySelector('[data-order-form]');
if (orderForm) {
  const lines = orderForm.querySelector('[data-order-lines]');
  const template = orderForm.querySelector('[data-line-template]');
  let index = 1;
  orderForm.querySelector('[data-add-line]').addEventListener('click', () => {
    if (lines.children.length >= 100) return;
    const fragment = template.content.cloneNode(true);
    fragment.querySelectorAll('[name]').forEach((input) => {
      input.name = input.name.replace('__INDEX__', String(index));
    });
    index += 1;
    lines.append(fragment);
  });
  lines.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-line]');
    if (button && lines.children.length > 1) button.closest('[data-order-line]').remove();
  });
}

const layoutList = document.querySelector('[data-layout-list]');
if (layoutList) {
  let dragged = null;
  layoutList.addEventListener('click', (event) => {
    const row = event.target.closest('[data-layout-item]');
    if (!row) return;
    if (event.target.closest('[data-layout-up]') && row.previousElementSibling) {
      layoutList.insertBefore(row, row.previousElementSibling);
    }
    if (event.target.closest('[data-layout-down]') && row.nextElementSibling) {
      layoutList.insertBefore(row.nextElementSibling, row);
    }
  });
  layoutList.addEventListener('dragstart', (event) => {
    dragged = event.target.closest('[data-layout-item]');
    if (dragged && event.dataTransfer) event.dataTransfer.setData('text/plain', 'dashboard-item');
  });
  layoutList.addEventListener('dragover', (event) => {
    if (dragged) event.preventDefault();
  });
  layoutList.addEventListener('drop', (event) => {
    const target = event.target.closest('[data-layout-item]');
    if (dragged && target && target !== dragged) {
      event.preventDefault();
      const after = event.clientY > target.getBoundingClientRect().top + target.offsetHeight / 2;
      layoutList.insertBefore(dragged, after ? target.nextElementSibling : target);
    }
    dragged = null;
  });
  layoutList.addEventListener('dragend', () => { dragged = null; });
}

document.querySelectorAll('[data-print-report]').forEach(button => button.addEventListener('click', () => window.print()));

document.querySelectorAll('[data-variant-generator]').forEach(form => {
  const update = () => {
    const counts = [...form.querySelectorAll('[data-variant-axis]')].map(axis => axis.querySelectorAll('input:checked').length).filter(Boolean);
    const count = counts.length ? counts.reduce((total, n) => total * n, 1) : 0;
    form.querySelector('[data-variant-count]').textContent = count + ' kombinasyon';
    form.querySelector('button[type=submit], button:not([type])').disabled = count === 0 || count > 100;
  };
  form.addEventListener('change', update);
  update();
});

document.querySelectorAll('[data-image-list]').forEach(list => {
  let dragged = null;
  list.addEventListener('click', event => {
    const item = event.target.closest('[data-image-item]');
    if (!item) return;
    if (event.target.closest('[data-image-up]') && item.previousElementSibling) list.insertBefore(item, item.previousElementSibling);
    if (event.target.closest('[data-image-down]') && item.nextElementSibling) list.insertBefore(item.nextElementSibling, item);
  });
  list.addEventListener('dragstart', event => {
    dragged = event.target.closest('[data-image-item][draggable=true]');
    if (dragged && event.dataTransfer) event.dataTransfer.setData('text/plain','image');
  });
  list.addEventListener('dragover', event => { if (dragged) event.preventDefault(); });
  list.addEventListener('drop', event => {
    const target = event.target.closest('[data-image-item]');
    if (dragged && target && target !== dragged) {
      event.preventDefault();
      const after = event.clientX > target.getBoundingClientRect().left + target.offsetWidth / 2;
      list.insertBefore(dragged, after ? target.nextElementSibling : target);
    }
    dragged = null;
  });
  list.addEventListener('dragend', () => { dragged = null; });
});

document.querySelectorAll('[data-rich-editor]').forEach(wrapper => {
  const source = wrapper.querySelector('[data-rich-source]');
  const editor = wrapper.querySelector('[data-rich-content]');
  const toolbar = wrapper.querySelector('[data-rich-toolbar]');
  const sync = () => { source.value = editor.innerHTML; };
  source.hidden = true;
  editor.hidden = false;
  toolbar.hidden = false;
  editor.addEventListener('input', sync);
  editor.addEventListener('paste', event => {
    event.preventDefault();
    document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    sync();
  });
  editor.addEventListener('drop', event => event.preventDefault());
  toolbar.addEventListener('mousedown', event => {
    if (event.target.closest('[data-rich-command]')) event.preventDefault();
  });
  toolbar.addEventListener('click', event => {
    const button = event.target.closest('[data-rich-command]');
    if (!button) return;
    editor.focus();
    document.execCommand(button.dataset.richCommand, false, button.dataset.richCommand === 'formatBlock' ? 'h3' : null);
    sync();
  });
  wrapper.closest('form')?.addEventListener('submit', sync);
});


document.querySelectorAll('[data-purchase-form]').forEach(form => {
  const plans = form.querySelector('[data-purchase-plan]');
  const periods = form.querySelector('[name="months"]');
  const summary = form.querySelector('[data-purchase-price]');
  const submit = form.querySelector('[data-purchase-submit]');
  const update = () => {
    const plan = plans.selectedOptions[0];
    if (!plan) { submit.disabled = true; return; }
    for (const option of periods.options) {
      const amount = option.value === '12' ? plan.dataset.annual : plan.dataset.monthly;
      option.disabled = !(Number(amount) > 0);
    }
    if (periods.selectedOptions[0]?.disabled) {
      const available = Array.from(periods.options).find(option => !option.disabled);
      if (available) periods.value = available.value;
    }
    const amount = periods.value === '12' ? plan.dataset.annual : plan.dataset.monthly;
    submit.disabled = !(Number(amount) > 0);
    summary.textContent = submit.disabled ? 'Bu dönem satışa açık değil.' : amount + ' TL / ' + (periods.value === '12' ? 'yıl' : 'ay');
  };
  plans.addEventListener('change', update);
  periods.addEventListener('change', update);
  update();
});

// Keep the complete order/account identity readable even when a native select
// truncates its closed caption on narrow screens. The select remains native.
document.querySelectorAll('[data-settlement-order]').forEach(wrapper => {
  const select = wrapper.querySelector('select');
  const label = wrapper.querySelector('[data-settlement-order-label]');
  if (!select || !label) return;
  select.setAttribute('aria-describedby', 'settlement-order-summary');
  const update = () => { label.textContent = select.selectedOptions[0]?.textContent ?? ''; };
  select.addEventListener('change', update);
  update();
});

// Preserve the native control and expose the entire price or item description
// when its closed caption does not fit next to the arrow.
document.querySelectorAll('select.form-select[name="plan_id"], select.form-select[name="item_id"]').forEach((select, index) => {
  const detail = document.createElement('span');
  detail.id = 'kp-selection-detail-' + index;
  detail.className = 'selection-detail';
  detail.setAttribute('aria-live', 'polite');
  const prior = select.getAttribute('aria-describedby');
  const measure = document.createElement('canvas').getContext('2d');
  select.after(detail);
  const update = () => {
    const text = select.selectedOptions[0]?.label ?? '';
    const style = window.getComputedStyle(select);
    const space = select.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    if (measure) measure.font = style.fontWeight + ' ' + style.fontSize + ' ' + style.fontFamily;
    const needed = text && space > 0 && (!measure || measure.measureText(text).width + 4 > space);
    detail.hidden = !needed;
    detail.textContent = needed ? text : '';
    if (needed) select.setAttribute('aria-describedby', [prior, detail.id].filter(Boolean).join(' '));
    else if (prior) select.setAttribute('aria-describedby', prior);
    else select.removeAttribute('aria-describedby');
  };
  select.addEventListener('change', update);
  select.form?.addEventListener('reset', () => window.requestAnimationFrame(update));
  if (window.ResizeObserver) new window.ResizeObserver(update).observe(select);
  else window.addEventListener('resize', update);
  document.fonts?.ready.then(update);
  update();
});
