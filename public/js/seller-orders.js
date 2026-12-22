document.querySelectorAll('[data-order-history-dialog]').forEach((trigger) => {
    const dialogId = trigger.dataset.orderHistoryDialog;
    const dialog = dialogId ? document.getElementById(dialogId) : null;

    if (!(dialog instanceof HTMLDialogElement)) {
        console.error('Seller order history trigger has no matching dialog.', trigger);

        return;
    }

    trigger.addEventListener('click', () => dialog.showModal());
});

const orderDesk = document.querySelector('[data-orders-revision]');
const liveUpdateStatus = document.querySelector('#orders-live-update-status');

if (orderDesk && liveUpdateStatus) {
    const revisionUrl = orderDesk.dataset.ordersRevisionUrl;
    const currentRevision = orderDesk.dataset.ordersRevision;
    let checkInProgress = false;

    const checkForNewOrders = async () => {
        if (checkInProgress || document.visibilityState !== 'visible') {
            return;
        }

        checkInProgress = true;

        try {
            const response = await fetch(`${revisionUrl}?_=${Date.now()}`, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`Order update check failed with HTTP ${response.status}.`);
            }

            const result = await response.json();
            if (typeof result.revision !== 'string') {
                throw new TypeError('Order update response did not include a revision.');
            }

            if (result.revision !== currentRevision) {
                liveUpdateStatus.textContent = 'New order received. Updating the order desk...';
                window.location.reload();

                return;
            }

            liveUpdateStatus.textContent = 'Live updates active';
        } catch (error) {
            console.error('Unable to check for new orders.', error);
            liveUpdateStatus.textContent = 'Live updates unavailable. Retrying...';
        } finally {
            checkInProgress = false;
        }
    };

    checkForNewOrders();
    window.setInterval(checkForNewOrders, 2000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            checkForNewOrders();
        }
    });
}
