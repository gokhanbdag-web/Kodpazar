# KodPazar API v1

All routes use `index.php?r=api/v1/<resource>`. HTTPS and `Authorization: Bearer kp_...` are required. Tokens have explicit `resource.read` and `resource.write` grants. Writes require an active subscription in paid SaaS only; personal and free SaaS do not require a package. GET supports `after` (ascending numeric ID cursor, up to 100 records). PATCH and DELETE accept a JSON body with id. DELETE products archives rather than erases historical data. Other deletion operations refuse linked records. Authenticated requests are limited to 120 per token per minute. Metadata is recorded without request bodies or credentials.

| Resource | Methods | Body details |
|---|---|---|
| products | GET POST PATCH DELETE | name, sku, cost, price; optional category_id, brand_id, description; PATCH accepts id and active boolean |
| categories | GET POST PATCH DELETE | name, parent_id, id for update/delete |
| brands | GET POST PATCH DELETE | name, id for update/delete |
| attributes | GET POST PATCH DELETE | name, is_variant boolean; attribute_id for adding a value; PATCH/DELETE: id and optional kind (attribute or attribute_value), PATCH also name |
| variants | GET POST PATCH DELETE | product_id, sku, price, optional barcode, attributes or attribute_values; id for update/delete |
| warehouses | GET POST PATCH DELETE | name, address, city, district, postcode, phone, priority; id for update/delete |
| stock | GET POST | variant_id, warehouse_id, quantity (absolute physical count) |
| orders | GET POST | external_id, lines, status, order details; existing order contract |
| returns | GET POST | order_item_id, quantity, reason, note; opens request, does not refund |
| documents | GET POST | connection_id, order_id, kind (e_invoice/e_archive/e_dispatch); queues only |
| shipments | GET POST | connection_id, order_id; queues only |

Successful write returns id; GET returns data and next_after. HTTP 401/403/404/405/409/422/429/500 as appropriate. No provider action is reported as completed merely because a job was queued.

Pending local API orders may specify optional `reservation_minutes` (5–10080). The CLI worker cancels still-pending expired local orders and releases their reservations; no external order is cancelled. Payment recorded before the worker processes the expiry clears the deadline. A late payment after cancellation requires operator reconciliation.

Order creation accepts optional `discount` in the order details (VAT-inclusive TRY). It is allocated to line totals with exact minor-unit rounding, and the recorded order total is discounted. A return amount is limited to the discounted line quantity value.

Local order creation may specify `customer_address_id` for an active address in the authenticated tenant's customer book. Its contact and address data override manual customer fields and are snapshotted into the order; later address edits do not change previous orders.

## Outbound webhooks

The tenant owner creates an HTTPS endpoint and selects event types in API access. The generated 64-character hex signing secret is displayed once and used as the literal HMAC key. Requests contain JSON `delivery_id`, `event_id`, `type`, `data`; `X-KP-Timestamp` is Unix seconds, `X-KP-Signature` is lowercase HMAC-SHA256 of `timestamp + '.' + exact_raw_body`. Verify with constant-time comparison, reject stale timestamps, and deduplicate `delivery_id` persistently. 2xx means accepted; network/408/429/5xx errors retry at most five attempts with stable delivery ID and new timestamp/signature. Other responses fail. No redirects, proxy, private/reserved addresses or arbitrary ports; public IPv4 DNS is pinned before TLS connection. Configure egress firewall for defense in depth. Worker requires cURL. Delivery after a timeout may have already occurred; consumers must be idempotent.

## Validation and partial catalog updates

IDs and cursor values accept integers or canonical decimal digit strings (no fractions, booleans or overflow); `after` defaults to zero. Nullable product category/brand and category parent may be cleared with null or zero. Product category and brand references must belong to the authenticated tenant. A product PATCH with `specs` merges the supplied measurement fields (`vat_rate`, `weight`, `length_cm`, `width_cm`, `height_cm`, `desi`) with the saved measurements. Variant `attributes` accepts a string-to-string object or its JSON serialization; alternatively `attribute_values` maps attribute IDs to value IDs. Do not send both. Variant cost override can be cleared with an empty string. Boolean fields require actual JSON booleans. Duplicate unique records return 409; malformed field types return 422. Last variant deletion remains forbidden.

## Machine-readable contract

[openapi.json](openapi.json) describes the eleven token-authenticated resources using OpenAPI 3.1. The actual URL is `/index.php?r=api/v1/<resource>` (not a rewritten REST path). Each HTTP operation enumerates its supported `r` values and the `x-resource-schemas` extension maps each route to its matching schema. Because the query parameter cannot select a body schema in standard OpenAPI, the operation uses `anyOf` and consumers must use the schema selected by the route. CI checks route/method and scope parity against the implementation. The provider ingress and paid billing contracts are documented separately below; outbound callback schemas are included in the main contract. CI independently validates all three OpenAPI documents. Provider-specific signatures still require adapter-specific verification.

Successful HTTP mutations store the authenticated token's numeric identifier with the operation-level audit entry. Tenant, revocation and write scope are checked again inside the transaction. Token values and hashes are not copied to audit history. Historical identifiers remain after revocation; pre-existing records and trusted internal calls may have no token actor. Detailed field-level change records remain separate.

Field-level `change.*` audit entries created within an authenticated mutation also carry the same numeric token actor. The context is scoped to that database transaction and cleared even after exceptions. Tenant owners can filter audit history by the numeric identifier, including revoked keys; older records are not retroactively attributed.

## Request and webhook security

Authenticated requests to supported API methods consume the token quota even if the resource scope is denied. Responses are marked `Cache-Control: no-store`. Token-authenticated writes recheck active tenant and, in paid SaaS only, active subscription within the transaction. Free SaaS outbound webhooks do not require a subscription. Inbound provider webhooks use `index.php?r=webhook&connection_id=<positive canonical integer>`; the installed adapter verifies the raw body. Active connection, tenant and module entitlements are locked through receipt creation. Provider-specific signature and replay-window validation remain adapter responsibilities.

## Webhook OpenAPI contracts

The main [openapi.json](openapi.json) also defines the tenant-configured outbound callback. [Provider ingress](openapi-provider-webhook.json) and [paid billing ingress](openapi-billing-webhook.json) are separate OpenAPI 3.1 descriptions because the query router shares one POST path across different authentication/body contracts. The provider body is opaque and signature rules belong to the installed adapter. Normalized identical provider event replays return the original job ID; a changed payload under that event ID returns 409. CI validates all three OpenAPI documents independently and runs signed local fixture HTTP acceptance. No live provider contract is implied.

Read authorization rechecks the active tenant and token in the read transaction; paid SaaS also rechecks current subscription access after lifecycle synchronization. Provider job creation locks the active connection and module entitlement. Scope denial counts against the per-token fixed-minute limit. HTTP regressions cover 429 with Retry-After and separate-token quota, cross-tenant category read/update/delete denial, and all resource methods across the three installation models.

## Core 1.0.2 — central catalog policy

The v1 router is unchanged. OpenAPI document revision 1.0.1 reflects server validation for variant POST and PATCH. Supply at most one of `attributes`, `attribute_values` and `global_variant_values`. Keys in either ID map must be canonical positive decimal IDs. Mixed formats return 422. With the central lock active, category reads include `selectable` and `source_key`. Attribute reads include `data_type` and `category_rules`. Use the matching category's `required` and `variation` flags for that attribute.

Product create/update accepts global_category_id and global_brand_id; reads include both central identities in addition to legacy columns. Variant input/output includes global_variant_values (central attribute ID to value ID). With the installation-wide legacy lock enabled, categories/brands/attributes GET expose the shared catalog; POST/PATCH/DELETE of these definitions are rejected (403), and new products require a selectable central leaf. Legacy category/brand changes and legacy variant definition writes are restricted. Do not use central IDs in legacy fields. Existing history is not deleted. Global values and rules are platform controlled (personal owner in personal installation), not tenant token administration. See GLOBAL-CATALOG.md. Legacy lock remains disabled by default for migration readiness, not an approved production cutover. The three installation modes and token scopes remain enforced. Provider mappings require reviewed metadata; no live API acceptance is implied.

Central catalog request handling is a session-authenticated SaaS owner/platform web workflow, not an API-token taxonomy mutation endpoint. Locked catalog browser reads only active shared definitions, and export/import differentiates global_category_id/global_brand_id from historical tenant IDs. An invalid central brand rejects the entire affected workbook row. The shared definitions remain read-only for tenant tokens.

The locked web product search uses global_category_filter/global_brand_filter (name or #ID); historical category_id/brand_id filters are not accepted there. This does not add a new REST filter contract. The pinned initial taxonomy import is server-operator CLI only; tenant API tokens cannot approve releases. Future Shopify source upgrades are excluded by the 12 December fixed-source decision.

Central catalog projection is an internal adapter/worker contract; REST historical identity reads are unchanged. Bulk price operations reject malformed product identities rather than coercing them; locked duplicate refuses unreconciled historical brand. No new tenant taxonomy mutation endpoint.

Mapping reapproval is CLI-only under maintenance; no tenant token or SaaS user may approve it. Exact prior evidence and unchanged provider/category/external identity are required. History is retained server-side and not exposed to tenant endpoints.

Central stock/price dispatch rejects a stale published listing external identity before calling the adapter. This is an internal Core safety guard, not a new REST route or provider API contract.

### H04 Universal Hub management (candidate)
`POST /index.php?r=api/hub/v1/{action}` is HTTPS-only. See `openapi-hub-management.json`. Existing Core APIs and panel authentication remain separate. No provider operation is dispatched by H04. Set the private server config `hub_audience` to the intended service audience; absent configuration denies access.

The H02 Ed25519 assertion, exact issuer/audience, expiry, nonce, subject and grant checks apply to every action. The signature is canonical standard Base64. For targets, preview, approve and revoke, the payload is the PHP JSON encoding of `["h04.management", client_version, action, arguments]`; normalize arguments in this order: targets {after: integer (default 0)}, preview {mapping_id: integer}, approve {mapping_id, digest, confirmed: true}, revoke {category_id, revision, confirmed: true}. As in H02, the assertion payload hash is SHA-256 of JSON [grant, subject, SHA-256(payload)]. Read grants cannot approve or revoke; these require category.manage. Discover uses the H03 contract. Provision/delegate/delegate-revoke and credential-put use unchanged H02 payload contracts and explicit H03 credential-kind admission.

Only verified, active and selectable global catalog mappings for the entitled marketplace module are eligible. H03 private registry and each policy layer must include the category_map capability and the central category key category-<numeric ID>. Preview never changes the target. Explicit approval records the exact current preview digest and policy/revision state; stale previews are denied. This is routing intent, not product publication, stock registration or any provider mutation.
