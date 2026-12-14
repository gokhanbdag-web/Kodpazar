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

// A structured editor keeps the stored layout private and preserves published
// content until an administrator explicitly saves its publication state.
document.querySelectorAll('[data-site-builder]').forEach((builder, editorIndex) => {
  const source = builder.querySelector('[data-site-layout]');
  const rows = builder.querySelector('[data-site-rows]');
  const template = builder.querySelector('[data-site-block-template]');
  const status = builder.querySelector('[data-site-builder-status]');
  let initialized = false;
  let sequence = 0;
  const element = (tag, text = '', className = '') => {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    return node;
  };
  const button = (text, action, className = 'btn btn-outline-secondary btn-sm') => {
    const node = element('button', text, className);
    node.type = 'button';
    node.addEventListener('click', action);
    return node;
  };
  const sync = () => {
    if (!initialized) return;
    const layout = Array.from(rows.children, row => ({columns: Array.from(row.querySelector('[data-site-columns]').children, column => ({
      blocks: Array.from(column.querySelector('[data-site-blocks]').children, block => Object.fromEntries(Array.from(block.querySelectorAll('[data-block-field]'), field => [field.dataset.blockField, field.value])))
    }))}));
    source.value = JSON.stringify(layout);
  };
  const announce = text => { status.textContent = text; sync(); };
  const addBlock = (list, data = {type: 'text'}) => {
    if (list.children.length >= 12) { announce('Bir sütuna en fazla 12 bileşen eklenebilir.'); return; }
    if (builder.querySelectorAll('[data-site-blocks] > details').length >= 120) { announce('Bir sayfaya en fazla 120 bileşen eklenebilir.'); return; }
    const block = template.content.firstElementChild.cloneNode(true);
    const fields = block.querySelectorAll('[data-block-field]');
    fields.forEach(field => {
      field.id = 'site-component-' + editorIndex + '-' + sequence++;
      field.closest('label').htmlFor = field.id;
      if (data[field.dataset.blockField] !== undefined) field.value = String(data[field.dataset.blockField]);
    });
    const type = block.querySelector('[data-block-field="type"]');
    const update = () => {
      const groups = {
        type: true, title: type.value !== 'button', body: ['hero', 'text', 'card', 'faq'].includes(type.value),
        image_id: ['hero', 'image', 'card'].includes(type.value), alt: ['hero', 'image', 'card'].includes(type.value),
        label: ['hero', 'card', 'button'].includes(type.value), url: ['hero', 'card', 'button'].includes(type.value),
        new_tab: ['hero', 'card', 'button'].includes(type.value), category: type.value === 'integrations'
      };
      fields.forEach(field => { field.closest('label').hidden = !groups[field.dataset.blockField]; });
      block.querySelector('summary').textContent = type.selectedOptions[0]?.textContent || 'Bileşen';
      sync();
    };
    block.addEventListener('input', sync);
    block.addEventListener('change', update);
    block.querySelector('[data-block-up]').addEventListener('click', () => {
      if (block.previousElementSibling) block.parentElement.insertBefore(block, block.previousElementSibling);
      announce('Bileşen sırası güncellendi.');
    });
    block.querySelector('[data-block-down]').addEventListener('click', () => {
      if (block.nextElementSibling) block.parentElement.insertBefore(block.nextElementSibling, block);
      announce('Bileşen sırası güncellendi.');
    });
    block.querySelector('[data-block-remove]').addEventListener('click', () => { block.remove(); announce('Bileşen kaldırıldı.'); });
    list.append(block);
    update();
  };
  const addColumn = (columns, data = {blocks: []}) => {
    const column = element('div', '', 'site-builder-column');
    const list = element('div');
    list.dataset.siteBlocks = '';
    column.append(list, button('Bileşen ekle', () => { addBlock(list); announce('Bileşen eklendi.'); }, 'btn btn-outline-primary btn-sm'));
    columns.append(column);
    data.blocks.forEach(block => addBlock(list, block));
  };
  const addRow = (data = {columns: [{blocks: []}]}) => {
    if (rows.children.length >= 20) { announce('Bir sayfaya en fazla 20 satır eklenebilir.'); return; }
    const row = element('div', '', 'site-builder-row border rounded-3 p-3 mb-3');
    const controls = element('div', '', 'd-flex flex-wrap align-items-end gap-2 mb-3');
    const label = element('label', 'Sütun sayısı', 'form-label mb-0');
    const count = element('select', '', 'form-select');
    count.id = 'site-columns-' + editorIndex + '-' + sequence++;
    label.htmlFor = count.id;
    [1, 2, 3, 4].forEach(number => { const option = element('option', String(number)); option.value = String(number); count.append(option); });
    count.value = String(data.columns.length);
    label.append(count);
    controls.append(label, button('Satırı yukarı taşı', () => { if (row.previousElementSibling) rows.insertBefore(row, row.previousElementSibling); announce('Satır sırası güncellendi.'); }), button('Satırı aşağı taşı', () => { if (row.nextElementSibling) rows.insertBefore(row.nextElementSibling, row); announce('Satır sırası güncellendi.'); }), button('Satırı kaldır', () => { row.remove(); announce('Satır kaldırıldı.'); }, 'btn btn-outline-danger btn-sm'));
    const columns = element('div', '', 'site-builder-columns');
    columns.dataset.siteColumns = '';
    row.append(controls, columns);
    rows.append(row);
    data.columns.forEach(column => addColumn(columns, column));
    const columnClass = () => { columns.className = 'site-builder-columns site-builder-cols-' + columns.children.length; };
    count.addEventListener('change', () => {
      const desired = Number(count.value);
      if (desired < columns.children.length) {
        const destination = columns.children[desired - 1].querySelector('[data-site-blocks]');
        const incoming = Array.from(columns.children).slice(desired).flatMap(column => Array.from(column.querySelector('[data-site-blocks]').children));
        if (destination.children.length + incoming.length > 12) { count.value = String(columns.children.length); announce('Sütunlar birleşince 12 bileşen sınırı aşılır. Önce bileşenleri düzenleyin.'); return; }
        incoming.forEach(block => destination.append(block));
        while (columns.children.length > desired) columns.lastElementChild.remove();
      }
      while (columns.children.length < desired) addColumn(columns);
      columnClass(); announce('Sütun düzeni güncellendi; mevcut bileşenler korundu.');
    });
    columnClass();
    sync();
  };
  const initialize = () => {
    if (initialized) return;
    let layout;
    try { layout = JSON.parse(source.value); } catch { status.textContent = 'Sayfa düzeni okunamadı. Sayfayı yenileyin.'; return; }
    layout.forEach(row => addRow(row));
    initialized = true;
    sync();
  };
  const details = builder.closest('[data-site-editor]');
  if (!details || details.open) initialize();
  else details.addEventListener('toggle', () => { if (details.open) initialize(); });
  builder.querySelector('[data-site-add-row]').addEventListener('click', () => { initialize(); addRow(); announce('Satır eklendi.'); });
  builder.closest('form').addEventListener('submit', sync);
});

// The same menu ordering operation is available by keyboard, touch controls
// and drag/drop. The server validates every ID, parent and menu revision.
document.querySelectorAll('[data-site-menu-order]').forEach(form => {
  const list = form.querySelector('[data-site-order-list]');
  const field = form.querySelector('[data-site-order-value]');
  const status = form.querySelector('[data-site-order-status]');
  let dragged = null;
  const sync = () => {
    const items = Array.from(list.children);
    const parentOf = Object.fromEntries(items.map(item => [item.dataset.siteOrderItem, item.querySelector('select').value]));
    items.forEach(item => {
      const seen = new Set();
      let parent = parentOf[item.dataset.siteOrderItem];
      let depth = 0;
      while (parent !== '0' && parentOf[parent] !== undefined && !seen.has(parent) && depth < 4) { seen.add(parent); parent = parentOf[parent]; depth++; }
      item.className = 'site-order-item site-order-depth-' + depth;
    });
    field.value = JSON.stringify(items.map((item, index) => ({id: Number(item.dataset.siteOrderItem), parent_id: Number(item.querySelector('select').value), position: index * 10})));
  };
  list.querySelectorAll('[data-site-order-item]').forEach(item => {
    item.addEventListener('dragstart', event => { dragged = item; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', item.dataset.siteOrderItem); });
    item.addEventListener('dragend', () => { dragged = null; });
    item.addEventListener('dragover', event => { if (dragged && dragged !== item) event.preventDefault(); });
    item.addEventListener('drop', event => {
      if (!dragged || dragged === item) return;
      event.preventDefault();
      if (event.target.closest('[data-site-order-child]')) dragged.querySelector('select').value = item.dataset.siteOrderItem;
      else { dragged.querySelector('select').value = item.querySelector('select').value; list.insertBefore(dragged, item); }
      sync(); status.textContent = 'Menü düzeni güncellendi. Değişiklikleri kaydedin.';
    });
    item.querySelector('[data-site-order-up]').addEventListener('click', () => { if (item.previousElementSibling) list.insertBefore(item, item.previousElementSibling); sync(); status.textContent = 'Bağlantı yukarı taşındı.'; });
    item.querySelector('[data-site-order-down]').addEventListener('click', () => { if (item.nextElementSibling) list.insertBefore(item.nextElementSibling, item); sync(); status.textContent = 'Bağlantı aşağı taşındı.'; });
    item.querySelector('select').addEventListener('change', () => { sync(); status.textContent = 'Üst bağlantı güncellendi.'; });
  });
  form.addEventListener('submit', sync);
  sync();
});
