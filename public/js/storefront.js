const filters = document.querySelectorAll('[data-filter]');
const products = document.querySelectorAll('[data-category]');
const productDialog = document.querySelector('#product-details-dialog');
const productDialogPhoto = document.querySelector('#product-dialog-photo');
const productDialogPlaceholder = document.querySelector('#product-dialog-placeholder');
const productDialogCategory = document.querySelector('#product-dialog-category');
const productDialogTitle = document.querySelector('#product-dialog-title');
const productDialogDescription = document.querySelector('#product-dialog-description');
const productDialogClose = document.querySelector('.product-dialog-close');

document.querySelectorAll('.product-trigger').forEach((button) => {
    button.addEventListener('click', () => {
        const { productName, productCategory, productDescription, productImage } = button.dataset;

        productDialogCategory.textContent = productCategory;
        productDialogTitle.textContent = productName;
        productDialogDescription.textContent = productDescription;
        productDialogPhoto.alt = productName;
        productDialogPhoto.hidden = !productImage;
        productDialogPlaceholder.hidden = Boolean(productImage);

        if (productImage) {
            productDialogPhoto.src = productImage;
        } else {
            productDialogPhoto.removeAttribute('src');
        }

        productDialog.showModal();
    });
});

productDialogClose.addEventListener('click', () => {
    productDialog.close();
});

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
