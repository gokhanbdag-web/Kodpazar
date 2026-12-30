## 028 — current source and seven-day delivery alignment (30 Aralık 2026)

**User-directed delivery target:** by 6 January 2027, prepare KodPazar and Kuyumcular Çarşısı as the two delivery targets. Pazardayız is explicitly outside this one-week target. This is a delivery objective, not a claim that external approvals or live production deployment have been completed. The fixed ecosystem/session IDs and their acceptance criteria are not renumbered or silently removed.

### Current exact source baseline
- Current Main: `369ea528c5e60400081207948297a3ac119ccb75`.
- PR #35 source: `859a1044ff686275096a3d7f17ceffb91aba8e76`; merge SHA above.
- Main CI run [52761349498](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52761349498): 18/18 jobs successful. All 18 raw logs were inspected; every checkout matched the merge SHA. No PHP fatal, failed assertion, Actions error annotation or non-zero exit was found. Environment warnings did not fail the jobs.
- PR #35 hardens stored OAuth refresh validation and preserves credential revision on malformed/incomplete token bundles. It does not prove a live provider integration.

### Cross-project baseline (read-only)
- Kuyumcu Main: `923bdb6043e8e58dd8dd2281451718d283d8538e`; K13 catalog technical acceptance is recorded.
- Kuyumcu's fixed 60-session plan still records K06 technical design acceptance as open and K07 as not started. Its current repository has PHP HTTP/identity/catalog synchronization foundations and isolated Windows architecture probes; the probe is not a distributable signed ERP/POS client.
- K51 full Hub integration and K59/K60 pilot/final acceptance remain distinct. The one-week objective must not treat synthetic CI probes as real Windows or provider evidence.

### Delivery policy for this target
1. Reuse accepted source and exact-head evidence; do not rebuild completed H01–H08 work without a demonstrated regression.
2. Keep KodPazar's Core/Hub authority and tenant/sector/connection boundaries. Kuyumcu remains an independent ERP/POS and marketplace; it integrates only through its dedicated KodPazar adapter. No direct Kuyumcu↔Pazardayız dependency.
3. Complete all internally executable source, integration, migration, security and test work within the authorized project package; do not split a single package into extra sessions.
4. Keep real-provider authorization, external security assessment, independent off-site DR, public-trust Windows signing and real-business pilot as explicit evidence gates. Green CI or a synthetic probe cannot satisfy them.
5. No production deployment, provider activation, production credential use or production database mutation is implied by this delivery target.

**Current status remains:** H08 automated technical acceptance is complete; 028 production readiness is BLOCKED / accepted=false until its applicable external and operational gates have actual evidence. This alignment record does not change the 852-session plan or grant deployment authority.

---

# 028 — Universal Hub production-readiness gates
## 028 continuation — verified merge and CI correction (30 Aralık 2026)

- PR #33 is merged, not open: source `8f9d21ffe0ec8e8928fbb1ad2eddcd387dec31b4`; Main merge `a2950091c2d2404d3c3228d89698529614c9ab44`; successful Main run `52739290136` is 18/18. All 18 Main logs were re-read and exact checkout SHA matched; no Actions/PHP diagnostic, failed assertion or non-zero exit was found. Duplicate run `52741567162` was cancelled and is not counted.
- PR #34 is merged: source `1ad49a659e873e3ef0ecff8230d21e36bad57a70`; Main merge/current Main `7bc315abf215d14cd2fff8f55a7745d548a4ad38`. Push `52747458531` 18/18 + PR `52747463650` 18/18 + Main `52750810152` 18/18. All 18 Main logs were re-read; each checked out the exact merge SHA and contained no Actions error, PHP fatal/parse/warning/notice/deprecated diagnostic, failed assertion or non-zero exit.
- The older statement that PR #33 was not merged is superseded. PR #34 provides automatic trusted-release schema migration; it does not configure or verify the external hosting webhook.
- No open KodPazar PR was found at this check. 028 remains BLOCKED / accepted=false: independent security review, off-site DR with measured RPO/RTO, real signed Windows pilot, authorized real-provider sandbox/adapter, production-like cutover rehearsal and hosting webhook configuration evidence remain outstanding.
- No deployment, provider activation or production database mutation was performed.

**Status: BLOCKED / NOT PRODUCTION READY.** This document is an evidence register, not a release authorization. No deployment, provider activation, production database mutation, or live credential use is permitted by this session.

## Baseline

- H08 technical acceptance merge: `1e5c65a8b85581ecbdde5b11409204688dc1e5da`.
- Main at 028 start: `6c087d9c9460e19f1272f800b073d3de2d8af053`.
- H08 acceptance proves the repository's automated contract and regression suite only. It does not prove external security certification, off-site disaster recovery, a Windows pilot, or a live provider integration.
- Current KodPazar repository contains PHP Core, Hub contracts and synthetic integration fixtures. It does not contain a Windows `.sln`/`.csproj` pilot client or an installed production provider adapter. `Adapter` is an interface; signed fixture packages are not live provider integrations.
- Existing `tests/hub-restore-fixture.php` proves CI backup/restore quarantine behavior for encrypted test data. It is not independent off-site DR evidence and does not establish measured production RPO/RTO.

## Cross-project Windows pilot evidence checked (read-only)

- Kuyumcu Main at the 028 inspection: `923bdb6043e8e58dd8dd2281451718d283d8538e`.
- Kuyumcu `SESSION-HANDOFF.md` records K13 as technically accepted, but explicitly leaves K51 full Hub integration and K59/K60 pilot/production acceptance separate.
- The only Windows project file found in that repository tree is `prototypes/session06/windows/WindowsProbe.csproj`; the probe and MSI script explicitly identify themselves as isolated synthetic CI fixtures, not a shippable ERP client or public-trust signed release.
- `RELEASE-CHECKLIST.md` still requires a real signed Windows EXE, offline/device tests, independent pentest, independent disaster recovery, and a real jeweller pilot before 60/60 live acceptance.
- Therefore the existing 455/471-style WPF/SQLite/MSI CI probe evidence is architecture regression evidence only. It does not qualify as a pilot candidate. No Kuyumcu files were modified in this KodPazar session.

## Gate register

| Gate | Current state | Required evidence before pass |
|---|---|---|
| Independent security assessment | BLOCKED | Independent reviewer identity and scope; threat model; authenticated external penetration/security report; severity-ranked findings; verified fixes and retest; signed final disposition. Internal author review and green CI do not satisfy this gate. |
| Disaster recovery | PARTIAL / BLOCKED | Immutable off-site encrypted backup; independently protected recovery key procedure; isolated restore of DB, files and required key material; measured RPO/RTO; integrity and application smoke tests; proof that restored grants, credentials, projections and event leases remain quarantined; signed restore operator report. |
| Windows pilot | BLOCKED | Correct Kuyumcu Windows client release; signed installer and executable hashes; certificate chain and timestamp validation; clean install/upgrade/rollback/uninstall; encrypted local SQLite; offline queue and conflict/reconciliation tests; Hub TLS contract against isolated staging; device revocation; operator acceptance and pilot incident/rollback plan. |
| Real provider integration | BLOCKED | Named provider and authorized sandbox account; documented API/OAuth permissions; real provider adapter package and version; redacted request/response evidence; signature and webhook replay validation; rate-limit/backoff behavior; idempotent create/update/cancel/return reconciliation; provider-side test order and final state readback. Synthetic fixtures cannot satisfy this gate. |
| Production migration / cutover | BLOCKED | Production-like rehearsal from a current encrypted backup; forward and rollback migration evidence; schema/data invariants; traffic/worker drain and restart plan; monitored canary; tested rollback criteria; data-owner sign-off. |
| Operational readiness | BLOCKED | Separate vault-key custody and rotation runbook; alerting for queue lag, stuck leases, webhook failures and reconciliation; incident ownership/on-call; retention/erase and access-review evidence; capacity/load test results; documented support and escalation process. |

## 028 source changes

The 028 branch hardens the existing Hub credential vault:
- The write path clears serialized credential JSON and temporary normalized/input copies in a `finally` block, including authorization, revision-conflict and persistence failure paths.
- OAuth refresh clears decrypted source token JSON, decoded token fields, adapter result fields, normalized replacement fields and serialized replacement JSON on both success and failure.
- Authentication clears decrypted JSON, the selected adapter token copy and decoded token fields even when the adapter throws; provider exception text remains sanitized.
- Regression tests cover a fresh signed write with a stale expected revision and reject OAuth refresh responses containing unexpected fields; neither failure may advance the committed credential revision.
- Existing encryption, AAD binding, key separation, write-only metadata responses, audit redaction, signature/delegation checks and restore quarantine remain required.

These are source-level hardening changes, not a substitute for external review.

## Explicit non-claims and safety controls

- No provider name, provider sandbox credential, or production provider authorization was supplied in this session. No live provider request has been made.
- No independent auditor or off-site backup/restore operator has signed evidence in this repository.
- No Windows pilot has been executed. The Windows client is a separate project/repository and must be validated there before a pilot can be authorized.
- `accepted=false` for 028 production readiness until every applicable gate above has evidence and independent sign-off.
- Deployment, provider activation and production database changes remain prohibited.

## Next sequence

1. Complete internal source-level security review and exact-head CI for this branch.
2. Obtain an independent security assessment and close its findings.
3. Prepare a Windows pilot candidate from the actual Windows project and run its signed build/install/offline/recovery checks.
4. Select a provider only after API permission and sandbox access are explicitly available; implement and verify its real adapter without activating production credentials.
5. Run isolated DR and production-like migration rehearsals; record measured evidence and rollback outcomes.
6. Re-evaluate the complete gate register. Do not infer production readiness from CI alone.

## 028 — exact-head follow-up evidence (30 Aralık 2026)

- PR #32 merge SHA / Main base: `c68db01700700d90c083cc114eb29321685cfadd`. PR #32 Push 18/18, PR 18/18, Main 18/18; 54 ham log exact checkout SHA ile ayrı ayrı incelendi.
- PR #33 [source/test hardening](https://github.com/gokhanbdag-web/Kodpazar/pull/33), HEAD `8f9d21ffe0ec8e8928fbb1ad2eddcd387dec31b4`: Push run [52732163412] 18/18 + PR run [52732172895] 18/18. 36 ham log ayrı ayrı incelendi; exact expected/actual SHA, zero Actions/PHP/assertion/nonzero hata.
- Vault env keyring loading, invalid credential kind/revision/value rejection and nested buffer cleanup regressions 18/18 matrix PASS.
- PR #33 açık tutuldu; merge edilmedi. Hosting deployment webhook ayarları bu GitHub bağlantısından okunamadığı için merge'in deploy tetiklemeyeceği kanıtlanamıyor. Ortak anayasanın merge öncesi webhook güvenlik şartı ve deploy yasağı korunuyor.
- Bağımsız security/DR, gerçek provider sandbox/adapter ve Kuyumcu Windows pilotu hâlâ BLOCKED. Bu PR kaynak hardening'i production-ready kabulü değildir.
