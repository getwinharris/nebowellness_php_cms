'use strict';
const therapyCheckout = document.querySelector('[data-therapy-checkout]');
// https://www.cashfree.com/docs/payments/online/web/redirect
if (therapyCheckout?.dataset.session && typeof window.Cashfree === 'function') {
    const pay = therapyCheckout.querySelector('[data-pay]');
    const status = therapyCheckout.querySelector('[data-status]');
    pay.hidden = false;
    status.textContent = '';
    pay.addEventListener('click', async () => {
        pay.disabled = true;
        status.textContent = 'Opening Cashfree…';
        try {
            const cashfree = window.Cashfree({mode: therapyCheckout.dataset.mode});
            const result = await cashfree.checkout({paymentSessionId: therapyCheckout.dataset.session, redirectTarget: '_modal'});
            if (result?.paymentDetails && !result.error) {
                status.textContent = 'Verifying payment…';
                therapyCheckout.requestSubmit();
                return;
            }
            status.textContent = 'Checkout closed. Check payment status before trying again.';
        } catch {
            status.textContent = 'Cashfree could not open. Check payment status before trying again.';
        }
        pay.disabled = false;
        pay.focus();
    });
} else if (therapyCheckout?.dataset.key && typeof window.Razorpay === 'function') {
    const pay = therapyCheckout.querySelector('[data-pay]');
    const status = therapyCheckout.querySelector('[data-status]');
    pay.hidden = false;
    status.textContent = '';
    pay.addEventListener('click', () => {
        pay.disabled = true;
        const retry = (message) => {
            pay.disabled = false;
            status.textContent = message;
            pay.focus();
        };
        try {
            const checkout = new window.Razorpay({
                key: therapyCheckout.dataset.key,
                order_id: therapyCheckout.dataset.order,
                amount: Number(therapyCheckout.dataset.amount),
                currency: 'INR',
                description: 'Session fee',
                handler(response) {
                    for (const key of ['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature']) {
                        therapyCheckout.elements.namedItem(key).value = response[key] || '';
                    }
                    status.textContent = 'Verifying payment…';
                    therapyCheckout.submit();
                },
                modal: { ondismiss: () => retry('Checkout closed. Your request is saved.') }
            });
            checkout.open();
        } catch {
            retry('Checkout could not open. Please retry.');
        }
    });
}
