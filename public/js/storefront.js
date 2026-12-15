const filters = document.querySelectorAll('[data-filter]');
const products = document.querySelectorAll('[data-category]');

filters.forEach((button) => {
    button.addEventListener('click', () => {
        const category = button.dataset.filter;

        filters.forEach((filter) => {
            const selected = filter === button;
            filter.classList.toggle('active', selected);
            filter.setAttribute('aria-pressed', String(selected));
        });

        products.forEach((product) => {
            product.hidden = category !== 'all' && product.dataset.category !== category;
        });
    });
});
