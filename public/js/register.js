const showPasswords = document.getElementById('show-passwords');
const passwordFields = [
    document.getElementById('password'),
    document.getElementById('password_confirmation'),
];

showPasswords.addEventListener('change', () => {
    passwordFields.forEach((field) => {
        field.type = showPasswords.checked ? 'text' : 'password';
    });
});

document.getElementById('show-passwords-label').hidden = false;
