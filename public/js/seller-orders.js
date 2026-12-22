const orderDesk = document.querySelector('[data-orders-revision]');

if (orderDesk) {
    const revisionUrl = orderDesk.dataset.ordersRevisionUrl;
    const currentRevision = orderDesk.dataset.ordersRevision;
    let checkInProgress = false;

    const checkForNewOrders = async () => {
        if (checkInProgress || document.visibilityState !== 'visible') {
            return;
        }

        checkInProgress = true;

        try {
            const response = await fetch(revisionUrl, {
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
                window.location.reload();
            }
        } catch (error) {
            console.error('Unable to check for new orders.', error);
        } finally {
            checkInProgress = false;
        }
    };

    window.setInterval(checkForNewOrders, 5000);
}
