

## 027 H06 — 28 Aralık 2026 güncel devir kaydı

**Durum: DEVAM EDİYOR — teknik kabul verilmedi (`accepted=false`).** Ekosistem sayacı 26/852/826 olarak kalır.

### Ortak anayasa ve plan
- Anayasa v1.12 blob: `e341f2f150f0c5b835f4064e2ac7cf15a19ba535`.
- Ortak 852 oturum planı blob: `abdf241c8d3a379f0beaa8c9d280704036a896b1`.
- Bu iki blob SHA KodPazar, Kuyumcu ve Pazardayız `docs/ecosystem-master-prompt` dallarında yeniden eşit doğrulandı.
- H06, ortak plan Oturumlar satır 10'dur; H05 önkoşulu kabul edilmiş Main kaydıdır. Kuyumcu KI05/KI07 sipariş ve event sözleşmesi korunur; diğer projelerin veri sahipliği/DB sınırları değişmedi.

### Güncel branch ve kaynak kapsamı
- Branch: `session/027-h06-durable-events`
- PR: [#28](https://github.com/gokhanbdag-web/Kodpazar/pull/28)
- Kaynak HEAD (bu doküman commit'inden önce): `59286eac044b323857657a4e0062ea579e0baaf2`.
- Ed25519 signed event envelope, payload digest, consumer-side pinned key fingerprint doğrulaması (`verifyPinned`).
- Transactional outbox/inbox; app/tenant/connection/sector bağları; sequence/checkpoint, dedupe, lease fencing, idempotent ack, capped retry/backoff, review ve kontrollü replay.
- H05 stok hold/close olayları ile KI05 order.requested/order.confirmed bildirimleri iş transaction'ıyla aynı transaction'da kaydedilir. KI05 alan eşlemesi: `order_ref` dış sipariş kimliği, `projection_ref` satır/stok projeksiyon referansı, `event_id` olay kimliği, `order_revision` ve stream `sequence` sürüm, `order_id` korelasyon kimliğidir; tenant/connection ve imza envelope içindedir.
- Karantina yeni hold ve event teslimini engeller; geçerli tarihsel close ve ERP confirmation olaylarının kalıcı kaydını engellemez. Teslim, hedef ve bağlantı yeniden etkinleşene kadar durur.
- Worker, shared Maintenance lock kaynağını tüm çalışma boyunca tutar; iç CLI işlemlerinde dış servis audience ayarına bağlı değildir. Ayrı CLI süreçleriyle gerçek worker restart/idempotent lease recovery testi eklendi.
- MariaDB event fixture personal, SaaS ve free-SaaS test yollarında çalıştırılır. Çok tenant stream fairness, signed pull/ack, retry, dedupe, worker lock/restart, replay guard ve sıra testleri içerir.
- Backup/restore fixture, leased event imza/digest kanıtını korurken stale lease'i temizler, olayı review'a alır, stream'i pause eder ve ack checkpoint'i ilerletmez.
- Session 12 rollback testi H06 tablolarını FK sırasına göre kaldırır ve 3.99.0-core migration yeniden uygulamasını doğrular.

### CI ham log bulguları ve düzeltmeler
- Önceki HEAD `16d3493f7ac52415bec2e28689f47e4ec78be15a`: Push 18/18 + PR 18/18 başarısız; 36 job ham logu indirildi/incelendi. Fixture audience, tenant fixture ve H05 quarantine close uyumluluğu kusurları bulundu.
- Sonraki run'larda MariaDB retry assertion'ında reserved SQL alias `delayed` tespit edildi; `is_delayed` olarak değiştirildi, ileri tarihli retry kontrolü korundu.
- 3775 ara HEAD koşumlarında replay testi helper'ında `InvalidArgumentException` sınıfının üst sınıfından sonra yakalanması ve Session 12 rollback testinde H06 FK tablolarının eksik temizlenmesi bulundu. Exception catch sırası ve FK temizleme/migration listesi düzeltildi; test koşulları gevşetilmedi.
- Worker kod incelemesinde Maintenance lock handle'ın tutulmaması bulundu; worker script düzeltildi ve gerçek ayrı CLI süreçleriyle restart testi eklendi.
- Eski ara HEAD CI'leri güncel HEAD kanıtı değildir. 3775 ve 9308 run'ları eski SHA'lara aittir; 3775'in tüm matrix job'ları henüz tamamlanmamış/queued durumda.

### Şu anki exact-head CI
- Bu devir kaydından önceki kaynak HEAD: `59286eac044b323857657a4e0062ea579e0baaf2`.
- Push run: `52290619153`; PR run: `52290632038`.
- Son sorguda her iki run da **queued**; 18+18 job için tamamlanmış başarı kanıtı yok. Başka SHA'ların CI sonuçları taşınamaz.
- Bağımsız güvenlik incelemesi henüz yapılmadı; PR'da uygulama yazarından farklı bir reviewer onayı yok.

### Açık kabul kapıları
1. Son HEAD'in Push ve PR 18+18 job matrisinin tamamlanması.
2. 36 ham logun tamamının indirilip incelenmesi; başarılı job logları da doğrulanmalı.
3. Bulunan gerçek hataların kaynak/test altyapısında düzeltilmesi ve yeni exact-head CI ile tekrar doğrulanması.
4. Signed HTTP pull/ack, gerçek MariaDB, worker restart, tenant fairness/load, outage/restore, replay ve quarantine senaryolarının geçmesi.
5. Uygulama yazarından bağımsız bir güvenlik incelemesi ve bulguların kapatılması.
6. Bu belgelerin son exact-head kanıtlarıyla yeniden güncellenmesi.

**Main merge, production deploy, provider activation ve production DB müdahalesi yapılmadı.** H06 kabul edilmedi; ekosistem sayacı 26/852/826 olarak korunur.


# KodPazar — güncel proje durumu

Tarih: 28 Aralık 2026

## Ekosistem sayacı
- Kabul edilen oturum: **26 / 852**
- Kalan: **826**
- Önceki 001–026 kabulleri korunur.
- Aktif oturum: **027 — Universal Hub H06**
- Teknik kabul: **AÇIK (accepted=false)**
- Son CI kanıtı incelenen HEAD: `16d3493f7ac52415bec2e28689f47e4ec78be15a`; 18 Push + 18 PR job başarısız.
- Ham loglardan fixture audience ve tenant setup hataları saptandı; H05 projection authorization için boolean tanılaması eklendi.
- Düzeltme HEAD: `5bc8579ffda27ea6163d6b8c47405c4e7a724e5d`; bu SHA'nın Push/PR CI sonucu halen bekleniyor.
- Main merge / canlı dağıtım / sağlayıcı aktivasyonu: **YAPILMADI**

## Ortak bağlayıcı kaynaklar
- Ortak anayasa v1.12: `e341f2f150f0c5b835f4064e2ac7cf15a19ba535`
- Ortak 852 oturum planı: `abdf241c8d3a379f0beaa8c9d280704036a896b1`
- KodPazar, Kuyumcu ve Pazardayız `docs/ecosystem-master-prompt` dallarında iki blob SHA eşitliği doğrulandı.
- 027 eşleşmesi: planın **Oturumlar satır 10 / H06**.
- H05 önkoşulu: KodPazar Main `f99c44152d76cf58024569fc065c6a2eac482f91`.
- Kuyumcu K13 kabulü ve KI05/KI07 entegrasyon şartları salt okunur doğrulandı.

## Aktif kaynak
- Branch: `session/027-h06-durable-events`
- PR: [#28 — Universal Hub H06](https://github.com/gokhanbdag-web/Kodpazar/pull/28)
- Main tabanı: `f99c44152d76cf58024569fc065c6a2eac482f91`
- Son uygulama commit'i: `94623285647da370a188caeb40424cb00e6fd8dd`

## Gerçek geliştirme
- H06 signed envelope ve transactional outbox/inbox altyapısı korunuyor.
- Acknowledgment SQL PHP string quoting hatası düzeltildi.
- H05 sipariş talebi ve kaynak ERP teyidi için order.stock.requested / order.stock.confirmed allowlist payload'ları ve aynı iş transaction'ında enqueue eklendi.
- Uygulama/tenant/connection yanında aktif sektör ve bağlantı bağları kontrol ediliyor.
- Süresi dolan lease için jitter dahil en fazla 900 saniyelik retry; süresi dolmuş lease token ile ack reddi; 10 denemede review.
- Operatör onaylı, imza doğrulamalı replay; stream pause/resume; CLI worker komutları ve audit kayıtları eklendi.
- Gerçek MariaDB test fixture'ı; transactional enqueue, idempotency, conflicting dedupe, transaction guard, order event sequence, retry, pause/resume ve replay korumaları eklendi.

## Açık kabul kapıları
1. Son branch HEAD için Push ve PR CI tamamlanmalı; her job ve exact checkout SHA doğrulanmalı.
2. Bütün başarısız job'ların ham logları indirilmeli ve gerçek nedenleri giderilmeli.
3. Yeni MariaDB fixture'ın bütün PHP/mode matrisinde gerçekten geçtiği ham loglardan doğrulanmalı.
4. Signed pull/ack HTTP akışı, lease yarışları, duplicate/out-of-order, restart, outage/restore ve tenant flood testleri tamamlanmalı.
5. Bağımsız güvenlik incelemesi ve açık bulguların kapatılması gerekli.
6. Devir ve test belgeleri son exact-head CI kanıtlarıyla tekrar güncellenmeli.

Bu kayıt ara devirdir; H06 kabulü, Main merge veya üretim aktivasyonu değildir.


## 027 H06 — exact-head security audit update (28 Dec 2026)

**Current implementation HEAD:** `795793b673b1f92bb9bba005c825e818877533c3` on `session/027-h06-durable-events`; PR [#28](https://github.com/gokhanbdag-web/Kodpazar/pull/28) remains open and Draft.

### Exact-head CI — verified
- Push [52310090033](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52310090033): **18/18 jobs successful**.
- PR [52310097807](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52310097807): **18/18 jobs successful**.
- All 36 job logs were downloaded and inspected individually, including successful jobs. No Actions error annotation, PHP fatal error, uncaught exception, failed exit code or failing assertion was found. H06-specific MariaDB integration PASS output was present across the matrix.
- The regression output explicitly confirms: malformed pinned fingerprint rejected; invalid Ed25519 signature rejected; correctly signed payload above 64 KiB rejected; oversized producer payload rejected. MariaDB output confirms transactional enqueue, per-connection ordering, immutable dedupe, transaction requirement, worker process restart/lease recovery, replay fencing, signed HTTP pull/ack, idempotent ack, tenant fairness and restore quarantine.
- Earlier baseline HEAD `c5606b92dc9c11b3ac78f8aa4f9a9b71be5b4cf2` and its CI are historical evidence only; the current evidence is for the HEAD above.

### Internal security audit update
- Fixed producer/verifier size-policy mismatch: `HubEventEnvelope::verify()` now rejects payload JSON larger than 65,536 bytes, matching `create()`.
- Added negative tests for malformed pinned key fingerprint, invalid Ed25519 signature and correctly signed oversized payload. The exact-head CI above executes and passes these tests.
- This is an implementation-author internal audit, not an independent security review. Independent review remains an unchanged mandatory H06 acceptance gate and has not occurred.
- The review does not claim a complete external threat-model assessment or production readiness. Remaining work includes the final source-level review of authorization/concurrency and restore edge cases, document evidence verification, and any additional negative tests discovered.

### Acceptance / prohibited actions
- `accepted=false`; ecosystem counter remains **26/852/826**.
- Independent security review and closure of its findings remain OPEN.
- No Main merge, deployment, provider activation or production database mutation has been performed or authorized.
- This section supersedes earlier H06 statements in this file that described the previous HEAD/CI as pending. Historical records remain intact.
