const copyPaymentAmountButton = document.querySelector('[data-copy-payment-amount]');
const paymentCopyStatus = document.querySelector('#payment-copy-status');

if (copyPaymentAmountButton && paymentCopyStatus) {
    copyPaymentAmountButton.addEventListener('click', async () => {
        const amount = copyPaymentAmountButton.dataset.copyPaymentAmount;

        if (!amount) {
            console.error('Payment amount is missing from the copy button.');
            paymentCopyStatus.textContent = 'Unable to copy the amount. Please copy it manually.';

            return;
        }

        try {
            await navigator.clipboard.writeText(amount);
            paymentCopyStatus.textContent = 'Amount copied.';
        } catch (error) {
            console.error('Unable to copy the payment amount.', error);
            paymentCopyStatus.textContent = 'Unable to copy the amount. Please copy it manually.';
        }
    });
}
