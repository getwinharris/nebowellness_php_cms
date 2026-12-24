# Approved service payments with Cashfree

This contract covers #199 and the payment branch of #63. It depends on the existing owner triage, customer account and remoteDB calendar lock. It adds no retail checkout or agent payment ability.

## Reference and native adaptation

The native skill `rea-abilities-api-implement` points to the [pinned source graph](../evidence/woo-source.json). The WooCommerce 11.3.0 members [WC_Order::payment_complete](https://github.com/woocommerce/woocommerce/blob/11.3.0/plugins/woocommerce/includes/class-wc-order.php) and [OrderUpdateStatus::execute](https://github.com/woocommerce/woocommerce/blob/11.3.0/plugins/woocommerce/src/Internal/Abilities/Domain/OrderUpdateStatus.php) match the recorded SHA-256 digests. They check the current state, store a transaction ID on payment and avoid repeating a completed transition. Here the existing TherapySessionService state machine owns that boundary. Payment and calendar confirmation remain independent. A captured fee can arrive after cancellation, rescheduling or loss of a slot and must still be recorded. Only an available future time accepted by the customer can become confirmed automatically.

1. Publication, programme opt-in and a positive price in paise are required both at intake and when opening a new order. The signed-in customer's original price is binding even after repricing. The serving database locks the contact and programme rows and checks the stable campaign ID and customer. Missing snapshots confer no payment authority. A guest can submit an enquiry. A priced approval requires a customer account.
2. The owner approves a time and a read-only fee with a description. Admin authorization, CSRF, revision checks and the triage audit remain mandatory. The customer opens checkout from their own account via a CSRF-protected POST. Collect the Indian mobile number at checkout only. Send Cashfree a pseudonymous customer ID, phone, amount, currency and callback URLs. Do not send clinical details or persist the payment session token.
3. A deterministic merchant order ID and UUID idempotency key allow retry after a network interruption. A duplicate order is retrieved and checked. An expired or otherwise inactive order stops checkout. Reconcile it with the merchant before further action. There is no automatic replacement charge or refund.
4. [Hosted checkout](https://www.cashfree.com/docs/payments/online/web/redirect) receives the payment session ID and SDK mode. The return GET checks ownership and redirects without writing. The account status button repeats a CSRF-protected verification POST. A [signed webhook](https://www.cashfree.com/docs/payments/online/webhooks/signature-verification) uses the exact request bytes and millisecond timestamp with a five-minute freshness window. Other event types never settle a session.
5. Both paths fetch the [order](https://www.cashfree.com/docs/api-reference/payments/latest/orders/get-order) and its [payments](https://www.cashfree.com/docs/api-reference/payments/latest/payments/get-payments-for-order). Require a matching paid order, customer identity, currency, amount and exactly one captured successful transaction. The webhook payment ID must match. The locked write rejects a different provider, mode, payment ID or amount. A matching duplicate leaves the revision unchanged.
6. Existing Razorpay orders, including interrupted creation, retain their original keys, webhook and verification paths. Preserve both sets of credentials until reconciliation is complete. Disabling a programme stops new payments. It does not delete records or prevent a previously opened order from settling.

## Operations and verification

### Scheduled consultations

The Cashfree panel links to the consultation catalogue independently of
programme approval. Each saved fee controls collection at booking. The
selection screen reads the published service, and review uses the server's
held fee and payment flag. A changed revision invalidates a stale confirmation.
Only a verified capture within the hold confirms a paid appointment. A late
capture requires review. Check both toggle directions and pending checkout
with the booking fixture, and the settings link with the cash fixture.
Record saved read-back, the most recent connection probe, a real provider
capture and inbox delivery separately.

Use Admin → Integrations and the [Cashfree PG API](https://www.cashfree.com/docs/api-reference/payments/latest/overview) for the selected environment. Use HTTPS, configure the allowed checkout domain and point success notifications at `/payment/therapy/cashfree/webhook/test` or `/payment/therapy/cashfree/webhook/live`. The per-order notification URL matches this path. Keep the configured APP_URL origin stable. Use isolated staging data and test credentials with the explicit sandbox origin. Localhost and .test HTTPS origins are sandbox only. The reference production host rejects sandbox mode. The application and serving remoteDB each enforce the environment. Do not share a staging database with production.

The read-only probe requests a random absent order. A documented [order_not_found response](https://www.cashfree.com/docs/api-reference/payments/latest/payments/get-payment-by-id) proves endpoint reachability only. Never treat a positive probe as proof of settlement or webhook delivery.

Under Therapy requests, a customer can check a pending Cashfree payment even after the proposed time has passed. Resume checkout only for an approved future time and the same order. A return URL never establishes payment. A verified capture stays distinct from a confirmed appointment.

`GET /account/therapy/{id}/receipt` is a private, read-only acknowledgement for the owning customer. Use the persisted captured service fee, payment environment, provider and at most the last four payment-reference characters. Exclude intake details, full identifiers and scheduling data. Never infer a transaction date from the last edit. This document is neither a tax invoice nor a refund ledger. Clearly identify simulated payments. The admin inbox shows the corresponding masked reference.

Run `node tests/browser/cashfree-settings.cjs customer` with Chromium to exercise receipt ownership, printing, pending verification and fallback navigation with scripts on and off. Run `./bapXcms ci` including `tests/cashfree.php`. In an isolated browser fixture exercise desktop and mobile checkout, dismissal, failure, retry, an unavailable SDK, a pending provider result and verified success. Confirm that browser success alone cannot write a receipt. With owner-authorized staging credentials, separately verify a sandbox order, signed delivery and duplicate delivery, owner and customer views, and persistence through the deployed serving endpoint. Do not use live payment methods or customer records for tests. Record external acceptance separately. On rollout failure disable new programme offers, retain order identifiers and credentials, and reconcile open orders before any rollback that removes webhook handling.

## Credential protection and recovery

Admin → Integrations → Cashfree Payments accepts independent write-only pairs. Saving a live pair leaves Sandbox selected unless the owner chooses Live payments and confirms. The saved-connection controls read the last stored values. They ignore unsaved fields. The owner must confirm working merchant access separately. Preserve existing credentials during reconciliation.

The existing encrypted secrets row contains a second authenticated envelope. The application creates a 0600 key on first save in a private 0700 sibling of the project named `.bapxcms-payments-<first 24 hex characters of SHA-256 of the resolved project path>/settings.key`. New pairs use PHP OpenSSL AES-256-GCM. Existing Sodium envelopes still need Sodium to open. The host needs write access to this private location. Run Check private storage before entering a pair. It creates the key on first use and verifies an authenticated round trip without saving credentials or contacting a provider. A settings save also checks the revision read back from storage. Back up this key to independent protected storage alongside the recovery plan for the encrypted record. Never include it in a repository, web root, database, log or exported installation. Restore the same key before enabling checkout after a move. The application fails closed if it cannot read a previously used key. A separate serving node that validates the sandbox origin requires the same authorized private provisioning. Use independent keys, credentials and data for independent installations.

The secrets mutation uses the current row revision or an insert-only `absent` precondition. Deploy both ends of the protocol before attempting setup. Verify that a second stale tab cannot replace a newer save. Switching environments blocks launching a checkout for the previous environment. Continue verifying returns and notifications with the original credentials. Disabling an offer leaves previously approved amounts intact.

### Reading saved settings

In **Integrations → Cashfree Payments**, **Live credentials saved** means the
server can read both encrypted values. They stay hidden after reload. The
checkout summary shows the last saved environment, even while editing. A
connection check uses that pair without creating an order. It cannot prove
webhook delivery or settlement. If storage fails, suppress the summary and
all actions. Verify each state in `node tests/browser/cashfree-settings.cjs cash`.

### Customer presentation for #233

The customer request view reads the saved session fee and approval state.
It labels the phone field, explains the Cashfree handoff and retains a return
path to requests. Display changes create no payment and cannot signal success.
The customer browser fixture rejects remote writes. It also exercises ownership
of older receipts and invoices. Those historical documents do not establish
a new service receipt or provider settlement.

### Enquiry sign-in for #238

The existing guest enquiry offers sign-in before submission. Its link carries
only the public slug, including when the form is embedded in an authored page.
The authentication controller keeps that choice with each form and the local
Google transaction. AuthService resolves the module and publication again on
customer success, retaining ordinary landings on failure. No new record,
approval, price or payment authority is derived from this link. The native
rea-blueprint fixture uses the existing router and a disposable customer
store to verify password, registration, cancellation and role boundaries.

### Price display and named fee checks (#239 and #128)

Use the native rea-blueprint and rea-abilities-api-implement checks. An owner
publishes an amount in minor units and a supported currency. Contact and the
CMS fee section render that record using its currency code. The public
catalogue keeps its existing display_price field. Both agent surfaces use
SupportBotService::matchesRetrievedFacts. For named fee questions the answer
must associate each requested title with the published amount and currency.
A wrong unit, a duration alone or swapped amounts fail the reply check.
This is a conservative check on known titles, not general language validation.
Run tests/run.php and tests/browser/cashfree-settings.cjs campaign for the
retrieved facts, native selection and owner price controls. No gateway call,
credential, record migration or settlement is required for these checks.
