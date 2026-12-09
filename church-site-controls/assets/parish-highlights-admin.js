/* Repeatable schedule entries, with stable input names and keyboard controls. */
(() => {
  'use strict';
  const entries = document.getElementById('csc-h-entries');
  const template = document.getElementById('csc-h-entry-template');
  const add = document.getElementById('csc-h-add');
  const count = document.getElementById('csc-h-entry-count');
  if (!entries || !template || !add || !count) return;
  const max = 30;
  let next = entries.children.length;
  function sync() {
    const rows = Array.from(entries.querySelectorAll('.csc-h-service'));
    rows.forEach((row,i) => {
      row.querySelector('legend').textContent = 'Schedule entry ' + (i+1);
      row.querySelector('.csc-h-remove').setAttribute('aria-label','Remove schedule entry '+(i+1));
    });
    count.textContent = rows.length + ' of ' + max + ' entries';
    add.disabled = rows.length >= max;
  }
  add.addEventListener('click', () => {
    if (entries.children.length >= max) return;
    const clone = template.content.cloneNode(true);
    for (const field of clone.querySelectorAll('[name]')) {
      field.name = field.name.replace('__INDEX__',String(next));
    }
    next++;
    const row = clone.querySelector('.csc-h-service');
    entries.appendChild(clone);
    sync();
    row.querySelector('input').focus();
  });
  entries.addEventListener('click',event => {
    const button = event.target.closest('.csc-h-remove');
    if (!button || !entries.contains(button)) return;
    const row = button.closest('.csc-h-service');
    const neighbor = row.nextElementSibling || row.previousElementSibling;
    row.remove(); sync();
    if (neighbor) neighbor.querySelector('input').focus(); else add.focus();
  });
  sync();
})();
