const filters = document.querySelectorAll('[data-filter]');
const products = document.querySelectorAll('[data-category]');
const productDialog = document.querySelector('#product-details-dialog');
const productDialogPhoto = document.querySelector('#product-dialog-photo');
const productDialogPlaceholder = document.querySelector('#product-dialog-placeholder');
const productDialogThumbnails = document.querySelector('#product-dialog-thumbnails');
const productDialogCategory = document.querySelector('#product-dialog-category');
const productDialogTitle = document.querySelector('#product-dialog-title');
const productDialogPrice = document.querySelector('#product-dialog-price');
const productDialogDescription = document.querySelector('#product-dialog-description');
const productDialogStockStatus = document.querySelector('#product-dialog-stock-status');
const productDialogSizeStock = document.querySelector('#product-dialog-size-stock');
const productDialogAddForm = document.querySelector('#product-dialog-add-form');
const productDialogProductId = document.querySelector('#product-dialog-product-id');
const productDialogSizeField = document.querySelector('#product-dialog-size-field');
const productDialogSize = document.querySelector('#product-dialog-size');
const productDialogQuantity = document.querySelector('#product-dialog-quantity');
const productDialogActionButtons = productDialogAddForm?.querySelectorAll('.product-dialog-actions button');
const productDialogClose = document.querySelector('.product-dialog-close');
let currentProductStockBySize = {};

function updateSelectedSizeStock() {
    const selectedSize = productDialogSize.value;
    if (selectedSize === '') {
        productDialogStockStatus.hidden = true;
        productDialogSizeStock.textContent = 'Choose a size to see available stock.';
        productDialogQuantity.disabled = true;
        const hasAvailableSize = Object.values(currentProductStockBySize).some((stock) => stock > 0);
        productDialogActionButtons.forEach((button) => {
            button.disabled = !hasAvailableSize;
        });

        return;
    }

    const sizeStock = currentProductStockBySize[selectedSize];
    productDialogStockStatus.hidden = true;
    productDialogSizeStock.textContent = sizeStock === 0
        ? `Size ${selectedSize} is sold out.`
        : `${sizeStock} available in size ${selectedSize}.`;
    productDialogQuantity.max = String(Math.min(99, sizeStock));
    productDialogQuantity.value = '1';
    productDialogQuantity.disabled = sizeStock === 0;
    productDialogActionButtons.forEach((button) => {
        button.disabled = sizeStock === 0;
    });
}

if (productDialogSize) {
    productDialogSize.addEventListener('change', updateSelectedSizeStock);
}

function showProductPhoto(imageUrl, productName, position) {
    productDialogPhoto.src = imageUrl;
    productDialogPhoto.alt = `${productName}, photo ${position + 1}`;

    productDialogThumbnails.querySelectorAll('button').forEach((button, index) => {
        button.setAttribute('aria-pressed', String(index === position));
    });
}

document.querySelectorAll('.product-trigger').forEach((button) => {
    button.addEventListener('click', () => {
        const product = button.closest('.product-card');
        const { productName, productCategory, productDescription, productPrice, productId } = product.dataset;
        const stockQuantity = Number(product.dataset.productStock || 0);
        const productImages = JSON.parse(product.dataset.productImages || '[]');
        const productSizes = JSON.parse(product.dataset.productSizes || '[]');
        const stockBySize = JSON.parse(product.dataset.productStockBySize || '{}');

        if (!Array.isArray(productImages) || !productImages.every((imageUrl) => typeof imageUrl === 'string')) {
            throw new TypeError('Product photo data must be an array of URLs.');
        }

        if (!Array.isArray(productSizes) || !productSizes.every((size) => typeof size === 'string')) {
            throw new TypeError('Product size data must be an array of strings.');
        }

        if (stockBySize === null || typeof stockBySize !== 'object' || Array.isArray(stockBySize)
            || !productSizes.every((size) => Number.isInteger(stockBySize[size]) && stockBySize[size] >= 0)) {
            throw new TypeError('Product size stock data must map each size to a non-negative integer.');
        }

        productDialogCategory.textContent = productCategory;
        productDialogTitle.textContent = productName;
        productDialogPrice.textContent = productPrice;
        productDialogPrice.hidden = productPrice === '';
        productDialogDescription.textContent = productDescription;
        const soldOut = !Number.isInteger(stockQuantity) || stockQuantity < 1;
        if (productDialogAddForm) {
            productDialogAddForm.hidden = productId === '' || productPrice === '' || (productSizes.length === 0 && soldOut);
            productDialogProductId.value = productId;
            productDialogSize.replaceChildren();
            productDialogSizeField.hidden = productSizes.length === 0;
            productDialogSize.disabled = productSizes.length === 0;
            productDialogSize.required = productSizes.length > 0;
            productDialogSizeStock.hidden = productSizes.length === 0;
            productDialogQuantity.value = '1';
            productDialogQuantity.disabled = false;
            productDialogActionButtons.forEach((button) => {
                button.disabled = false;
            });

            if (productSizes.length > 0) {
                currentProductStockBySize = stockBySize;
                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = 'SELECT SIZE TO CHECK STOCK';
                productDialogSize.append(placeholder);

                productSizes.forEach((size) => {
                    const option = document.createElement('option');
                    option.value = size;
                    option.textContent = size;
                    productDialogSize.append(option);
                });

                productDialogStockStatus.hidden = true;
                productDialogSizeStock.hidden = false;
                productDialogSizeStock.textContent = 'Choose a size to see available stock.';
                productDialogSize.dispatchEvent(new Event('change'));
            } else {
                productDialogStockStatus.hidden = !soldOut;
                productDialogStockStatus.textContent = soldOut ? 'SOLD OUT' : '';
                productDialogQuantity.max = '99';
            }
        }

        productDialogPhoto.hidden = productImages.length === 0;
        productDialogPlaceholder.hidden = productImages.length > 0;
        productDialogThumbnails.replaceChildren();
        productDialogThumbnails.hidden = productImages.length < 2;

        if (productImages.length > 0) {
            showProductPhoto(productImages[0], productName, 0);

            if (productImages.length > 1) {
                productImages.forEach((imageUrl, index) => {
                    const thumbnail = document.createElement('button');
                    thumbnail.type = 'button';
                    thumbnail.className = 'product-dialog-thumbnail';
                    thumbnail.setAttribute('aria-label', `Show photo ${index + 1} of ${productImages.length}`);
                    thumbnail.setAttribute('aria-pressed', String(index === 0));
                    thumbnail.addEventListener('click', () => showProductPhoto(imageUrl, productName, index));

                    const image = document.createElement('img');
                    image.src = imageUrl;
                    image.alt = '';
                    image.loading = 'lazy';
                    thumbnail.append(image);
                    productDialogThumbnails.append(thumbnail);
                });
            }
        } else {
            productDialogPhoto.removeAttribute('src');
            productDialogPhoto.alt = '';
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
