<div class="account-layout">
        <?php require __DIR__ . '/_nav.php'; ?>
        <div class="account-content">
            <h1>Past receipts</h1>
            <?php if(empty($orders)): ?>
                <div class="receipt-empty">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="var(--color-gold)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                    <h2>No past receipts</h2>
                    <p>Receipts for earlier purchases appear here. To check an enquiry, open Therapy requests or contact our team.</p>
                    <div class="receipt-empty__actions">
                    <?php if ($__modules['campaigns']): ?><a href="/campaigns" class="btn btn-primary">Explore services</a><?php endif; ?>
                    <a href="/contact" class="btn btn-outline">Contact our team</a>
                    </div>
                </div>
            <?php else: ?>
                <p>These receipts cover earlier purchases. For service enquiries, open Therapy requests.</p>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Past receipt details">
                    <table role="table" class="receipt-list">
                        <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Order ID</th><th role="columnheader" scope="col">Status</th><th role="columnheader" scope="col">Total</th><th role="columnheader" scope="col">Delivery Address</th><th role="columnheader" scope="col">Shipped At</th><th role="columnheader" scope="col">Invoice</th></tr></thead>
                        <tbody role="rowgroup">
                        <?php foreach($orders as $order): ?>
                            <tr role="row">
                                <td role="cell"><span class="receipt-label" aria-hidden="true">Order ID</span><div>
                                    <code><?= e(substr($order['id'] ?? '', 0, 12)) ?></code>
                                    <a href="/account/orders/<?= e((string)($order['id'] ?? '')) ?>" class="btn btn-sm">View order</a>
                                </div></td>
                                <td role="cell"><span class="receipt-label" aria-hidden="true">Status</span><div>
                                    <?php
                                    // Customer-facing wording. "confirmed" means paid and queued, which
                                    // reads as "Order placed" to a shopper.
                                    $__raw = (string)($order['status'] ?? 'pending');
                                    $__map = [
                                        'pending'    => ['Order placed', 'default'],
                                        'confirmed'  => ['Order placed', 'default'],
                                        'processing' => ['Processing', 'default'],
                                        'shipped'    => ['Shipped', 'success'],
                                        'delivered'  => ['Delivered', 'success'],
                                        'cancelled'  => ['Cancelled', 'error'],
                                    ];
                                    [$__label, $__tone] = $__map[$__raw] ?? [ucfirst($__raw), 'default'];
                                    ?>
                                    <span class="badge badge--<?= e($__tone) ?>"><?= e($__label) ?></span>
                                </div></td>
                                <td role="cell" class="order-amount"><span class="receipt-label" aria-hidden="true">Total</span><div>INR <?= e((string)($order['total'] ?? 0)) ?></div></td>
                                <td role="cell"><span class="receipt-label" aria-hidden="true">Delivery address</span><div>
                                    <?= e($order['shipping_address'] ?? 'Not recorded') ?><br>
                                    <?= e($order['shipping_city'] ?? '') ?> <?= e($order['shipping_pincode'] ?? '') ?>
                                </div></td>
                                <td role="cell"><span class="receipt-label" aria-hidden="true">Shipped at</span><div>
                                    <?php if (!empty($order['shipped_at'])): ?>
                                        <?= e(date('d M Y', strtotime((string)$order['shipped_at']))) ?>
                                        <?php
                                        $__country = strtolower(trim((string)($order['shipping_country'] ?? 'india')));
                                        $__window = ($__country === '' || str_contains($__country, 'india'))
                                            ? \App\Services\OrderService::DELIVERY_DAYS_DOMESTIC
                                            : \App\Services\OrderService::DELIVERY_DAYS_INTERNATIONAL;
                                        ?>
                                        <?php if ($__raw === 'shipped'): ?><br>Arrives in <?= e($__window) ?><?php endif; ?>
                                        <?php if (!empty($order['tracking_id'])): ?>
                                            <br>Tracking: <code><?= e((string)$order['tracking_id']) ?></code>
                                        <?php endif; ?>
                                        <?php if (!empty($order['tracking_url'])): ?>
                                            <br><a href="<?= e((string)$order['tracking_url']) ?>" target="_blank" rel="noopener noreferrer"
                                                   class="account-track">Track parcel</a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span>Not recorded</span>
                                    <?php endif; ?>
                                </div></td>
                                <td role="cell"><span class="receipt-label" aria-hidden="true">Invoice</span><div>
                                    <?php if (!empty($order['invoice_number'])): ?>
                                        <a href="/account/orders/<?= e($order['id']) ?>/invoice" class="btn btn-sm">View Invoice</a>
                                    <?php else: ?>
                                        Not available
                                    <?php endif; ?>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
</div>
