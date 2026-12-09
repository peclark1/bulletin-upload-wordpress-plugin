(() => {
    'use strict';
    const preview = document.getElementById('csc-alert-preview');
    const category = document.getElementById('csc-alert-category');
    const title = document.getElementById('csc-alert-title');
    const message = document.getElementById('csc-alert-message');
    if (!preview || !category || !title || !message) return;
    const labels = { weather: 'Weather alert', cancellation: 'Cancellation', parish: 'Parish alert' };
    function update() {
        preview.dataset.category = category.value;
        preview.querySelector('.csc-alert-label').textContent = labels[category.value] || '';
        preview.querySelector('.csc-alert-title').textContent = title.value;
        preview.querySelector('.csc-alert-message').textContent = message.value;
    }
    [category,title,message].forEach(field => field.addEventListener('input',update));
    category.addEventListener('change',update);
    update();
    const page = document.getElementById('csc-alert-preview-page');
    const open = document.getElementById('csc-alert-open-preview');
    if (page && open) page.addEventListener('change',() => {
        const url = new URL(page.value,location.href);
        if (url.origin === location.origin) open.href = url.href;
    });
})();
