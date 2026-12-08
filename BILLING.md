# KodPazar paid SaaS billing contract

## Modes and setup

Personal: no SaaS billing routes or tables. Free SaaS: independent e-mail verification and platform approval, without packages or subscriptions. Paid SaaS: no public free/trial registration, no direct customer/company creation by platform and no arbitrary subscription assignment. Existing customers may log in and renew; a verified initial purchase creates only a paid intent until the recipient activates.

Configure the deployment with three independent settings:
- KODPAZAR_CHECKOUT_URL: fixed HTTPS checkout bridge URL, with no existing query, fragment or credentials.
- KODPAZAR_CHECKOUT_KEY: independently generated 32-byte key encoded as 64 hexadecimal characters.
- KODPAZAR_BILLING_WEBHOOK_KEY: a different independently generated 32-byte key encoded as 64 hexadecimal characters.
- KODPAZAR_MAIL_FROM: sender address backed by a configured local MTA.

Never put secrets in source control, browser JavaScript, or logs. No live provider is implemented or selected by this contract. The deployment must supply a trusted bridge that validates the checkout signature, independently verifies provider payment settlement, and sends the normalized signed event below. The Core does not collect card data or accept a browser redirect as payment proof.

## Checkout payload

The Core links to the configured bridge with URL-encoded payload (base64 of the exact JSON bytes) and signature (HMAC-SHA256 over those decoded bytes, hexadecimal output, using the checkout key). Verify the signature and expiry before starting payment. Payload includes exactly one of intent_id (opaque 64 hex characters) or payment_id (integer), plan_id, months (1 or 12), amount (decimal string), currency (TRY), and expires_at (Unix seconds; null only for historical renewal requests). Do not derive the charge amount from any user-editable browser field. The bridge must prevent duplicate charges for the same intent/payment ID and use a provider idempotency key. Intent expiry: 30 minutes; new renewal quote: 30 minutes; upgrade quote: 15 minutes.

## Verified payment notification

POST JSON to /index.php?r=billing-webhook with X-KP-Timestamp (10-digit Unix seconds) and X-KP-Signature (hex HMAC-SHA256 of timestamp + "." + exact raw body using the webhook key). Maximum clock skew 300 seconds. Send a stable event_id and globally unique provider reference; status paid, failed, or cancelled. Payload:
- intent_id (initial purchase) OR payment_id (existing customer payment);
- event_id, reference, plan_id, months, amount (decimal string), currency TRY, status.

A 200 response confirms ingestion, not a new charge. Repeat the identical event body for network retries with a fresh signature. Changed data for the same event ID, reused payment references, inconsistent prices/terms, or late payments are rejected. Verified-but-unapplied paid events are retained in a reconciliation queue visible to platform staff; they do not grant entitlement. The external provider must resolve actual refunds or duplicate charges; the Core never fabricates or initiates them.

An initial paid event generates a single-use activation code, stored only as a hash, emailed to the purchase email address, valid for 24 hours. Resend is rate-limited and invalidates the old code. Activation atomically creates the owner, company, paid subscription, and payment/period history. Subscription term starts at activation; the paid date is independently retained. A deactivated paid plan or pre-existing account conflict requires support reconciliation.

## Subscription policies

- Renewal: exact quoted monthly/yearly price, optional nonzero coupon, confirmed payment only. Same-plan early renewal extends from the already paid end; expired renewal starts from confirmation. Month/year addition clamps calendar month end.
- Upgrade: same current term length, no separately prepaid future period, price difference prorated in integer kuruş by remaining calendar days, with at least one day of difference on the final day. The current end date does not change. The quote freezes the price for 15 minutes. No coupon on upgrade. A legacy subscription without a paid cycle must renew first.
- Downgrade: lower equivalent monthly price, scheduled for the paid end, not retroactive. A verified next-period payment is recorded without changing current entitlement before the boundary. At the boundary the paid target becomes effective. No automatic refund for unused time; already paid future changes require support before cancellation.
- Cancellation: at the end of all paid entitlement, reversible until or after expiry (new payment is required to reactivate after expiry). Scheduled cancellation stops new renewal offers; no automatic charging occurs.
- Grace: default 7 days, platform-adjustable 0–30; read-only operational access (including GET API) during grace, no writes or integration dispatch. Afterwards operations are blocked; profile, renewal and support remain accessible. A deliberate cancellation or suspension does not grant grace. Platform can suspend/restore the preceding recorded status, but cannot invent a paid term.
- Switching package mode cancels unsettled purchase and renewal intents. Existing verified payments, activated memberships and subscription history remain intact. Paid features are unavailable in free mode and activation resumes only when paid mode is enabled.

CI uses signed local fixtures, a non-routable checkout hostname, and a captured test mail transport. The tests do not prove actual provider settlement, actual mail delivery, statutory invoices, or production refunds. Those require provider configuration and separate live acceptance.
