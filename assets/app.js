'use strict';
const sidebar = document.querySelector('.sidebar');
const menu = document.querySelector('[data-menu]');
if (menu && sidebar) {
  menu.addEventListener('click', () => { sidebar.classList.toggle('open'); });
  document.addEventListener('click', (event) => {
    if (sidebar.classList.contains('open') && !sidebar.contains(event.target) && !menu.contains(event.target)) sidebar.classList.remove('open');
  });
}
const personal = document.querySelector('[data-personal]');
if (personal) {
  const update = () => { personal.hidden = document.querySelector('[name="mode"]:checked').value !== 'personal'; };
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
