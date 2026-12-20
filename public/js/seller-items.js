const categorySelect = document.querySelector('#category');
const newCategoryField = document.querySelector('#new-category-field');
const newCategoryInput = document.querySelector('#new_category');
const imageInput = document.querySelector('#images');
const imagePreviews = document.querySelector('#image-previews');
const imageSelectionStatus = document.querySelector('#image-selection-status');

if (categorySelect && newCategoryField && newCategoryInput) {
    const updateNewCategoryField = () => {
        const isAddingCategory = categorySelect.value === categorySelect.dataset.newCategoryOption;
        newCategoryField.hidden = !isAddingCategory;
        newCategoryInput.disabled = !isAddingCategory;
        newCategoryInput.required = isAddingCategory;
    };

    categorySelect.addEventListener('change', updateNewCategoryField);
    updateNewCategoryField();
}

if (imageInput && imagePreviews && imageSelectionStatus) {
    const selectedImages = [];
    const previewUrls = new Map();
    const itemForm = imageInput.closest('form');

    const syncImageInput = () => {
        const transfer = new DataTransfer();
        selectedImages.forEach((file) => transfer.items.add(file));
        imageInput.files = transfer.files;
    };

    const renderImagePreviews = () => {
        imagePreviews.replaceChildren();
        imagePreviews.hidden = selectedImages.length === 0;
        imageSelectionStatus.textContent = selectedImages.length === 0
            ? ''
            : `${selectedImages.length} ${selectedImages.length === 1 ? 'photo' : 'photos'} selected`;

        selectedImages.forEach((file, index) => {
            if (!previewUrls.has(file)) {
                previewUrls.set(file, URL.createObjectURL(file));
            }

            const preview = document.createElement('div');
            preview.className = 'seller-image-preview';
            preview.setAttribute('role', 'listitem');

            const image = document.createElement('img');
            image.src = previewUrls.get(file);
            image.alt = `Preview of ${file.name}`;

            const fileName = document.createElement('span');
            fileName.className = 'seller-image-preview-name';
            fileName.textContent = file.name;

            const removeButton = document.createElement('button');
            removeButton.className = 'seller-image-preview-remove';
            removeButton.type = 'button';
            removeButton.textContent = 'REMOVE PHOTO';
            removeButton.setAttribute('aria-label', `Remove ${file.name}`);
            removeButton.addEventListener('click', () => {
                URL.revokeObjectURL(previewUrls.get(file));
                previewUrls.delete(file);
                selectedImages.splice(index, 1);
                syncImageInput();
                renderImagePreviews();
            });

            preview.append(image, fileName, removeButton);
            imagePreviews.append(preview);
        });
    };

    const releasePreviewUrls = () => {
        previewUrls.forEach((url) => URL.revokeObjectURL(url));
        previewUrls.clear();
    };

    imageInput.addEventListener('change', () => {
        Array.from(imageInput.files).forEach((file) => {
            const isAlreadySelected = selectedImages.some((selectedImage) => (
                selectedImage.name === file.name
                && selectedImage.size === file.size
                && selectedImage.lastModified === file.lastModified
            ));

            if (!isAlreadySelected) {
                selectedImages.push(file);
            }
        });

        syncImageInput();
        renderImagePreviews();
    });

    itemForm?.addEventListener('reset', () => {
        selectedImages.length = 0;
        releasePreviewUrls();
        renderImagePreviews();
    });

    window.addEventListener('pagehide', releasePreviewUrls, { once: true });
}
