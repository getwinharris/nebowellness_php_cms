(() => {
    const enabled = document.getElementById('campaign-payment-enabled');
    const amount = document.getElementById('campaign-payment-fee');
    const price = document.getElementById('campaign-payment-price');
    const preview = document.getElementById('campaign-payment-preview');

    function refresh() {
        price.hidden = !enabled.checked;
        amount.disabled = !enabled.checked;
        amount.required = enabled.checked;
        preview.hidden = !enabled.checked;
        preview.textContent = amount.validity.valid && enabled.checked
            ? 'Programme fee INR ' + amount.value + '. Payment is available after approval.'
            : 'Enter a valid programme price to preview the fee.';
    }

    enabled.addEventListener('change', refresh);
    amount.addEventListener('input', refresh);
    enabled.form.addEventListener('reset', () => requestAnimationFrame(refresh));
    document.querySelectorAll('.edit-item').forEach(button => {
        button.addEventListener('click', () => {
            const item = JSON.parse(button.dataset.item);
            const fee = item.payment_fee_paise;
            enabled.checked = item.payment_enabled === true && Number.isInteger(fee) && fee >= 100 && fee <= 99999999;
            amount.value = enabled.checked ? Math.floor(fee / 100) + '.' + String(fee % 100).padStart(2, '0') : '';
            refresh();
        });
    });

    refresh();
    // Leave the form locked if the custom field editor failed to initialise.
    if (typeof campaignFields !== 'undefined') document.getElementById('save-btn').disabled = false;
})();
