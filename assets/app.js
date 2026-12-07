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
