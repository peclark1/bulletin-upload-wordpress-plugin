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
})();
