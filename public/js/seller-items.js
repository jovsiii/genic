const categorySelect = document.querySelector('#category');
const newCategoryField = document.querySelector('#new-category-field');
const newCategoryInput = document.querySelector('#new_category');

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
