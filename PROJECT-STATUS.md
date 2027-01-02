# KodPazar — güncel proje durumu · 2 Ocak 2027

## Teslimat ve anayasa
6 Ocak 2027 kısa dönem hedefi KodPazar + Kuyumcu'dur; Pazardayız bu hedefin dışındadır. 852 oturumluk ortak plan, sabit proje oturumları ve tek parça çalışma ilkesi değişmez. Teknik PR birleşimi gerçek dış/üretim kabul kapılarının yerine geçmez.

## KodPazar Main / H08 / 028
- Main HEAD: d44d7411ca650f1b660d3b3725889a256beb04d9.
- H08 UH01–UH16 / UX01–UX08 otomatik teknik kabulü tamam.
- 028 üretim hazırlığı: BLOCKED / accepted=false. Açık dış kapılar: bağımsız güvenlik incelemesi, immutable off-site DR + ölçülmüş RPO/RTO, gerçek imzalı Windows pilotu, yetkili gerçek sağlayıcı sandbox/adapter, cutover ve operasyonel hazırlık.
- PR #37, branch session/028-backup-cipher-failure-cleanup: BackupCipher hata yolları, key/plaintext temizliği, partial output cleanup ve private file mode regresyonları. Push 18/18 başarılı; belge güncellemesi sonrası PR exact-head CI yeniden çalıştırılacaktır. PR henüz merge edilmedi.
- 028 dış kapıları kapanmadan production readiness veya deploy beyanı verilmeyecektir.

## Kuyumcu — gerçek Main ilerleyişi
Kuyumcu Main: 36c9a22b3d47acbe0dbf64bf885be4361dd8b61e (PR #21 docs sync).
- K06 PR #19: Main 831f25284e9a0ca5221368cfecc269fe2a6de116, Main CI 5/5.
- K07 PR #20: source 714d0da85af95598f3adb8c78bd8d61dcb013b41, Push 3/3 + PR 5/5; Main ce7e7151a125eb320cae31a4bd63dbf70ecff198, Main CI 3/3.
- K08 PR #9 Main 9194da71e271b8dd09d30ecc8ce1d7ac0cbec706, accepted=true, 8/8.
- K09 PR #10 Main 0ad429543f913e4cabea4f878c617f90d9a4e7b3, accepted=true teknik kapsam, 8/8.
- K10 PR #11 Main 7d830b280d9d4d261d77955bdba12dddf21d4489, ilgili Main CI işleri 5/5.
- K11 PR #12 Main eadae08102c55f69bc2bdce25e6755cfbea356c2, accepted=true, 8/8.
- K12 PR #13 Main 258c1bdc186c46e282014b13d32daa563ee9f69b, accepted=true, 11/11.
- K13 PR #14/#15 Main 8583550439199e3facf661c4510059f2abc81da7, accepted=true, 11/11.
- K14/60 sıradaki kapsamdır: ürün, varyasyon, sertifika ve medya. K14 branch'i Main'e fast-forward edilmiştir; gerçek uygulama değişiklikleri henüz eklenmemiştir. K08 yeniden açılmayacak veya kimlik altyapısı tekrar yazılmayacaktır.
- K51 tam Hub entegrasyonu, K59 gerçek kuyumcu pilotu, K60 nihai kabul ayrı ileriki kapılardır. WindowsProbe gerçek imzalı/dağıtılabilir ürün değildir.

## Sonraki teknik sıra
KodPazar PR #37'de K08–K13/Main gerçek durumunu koruyan güncel devir metnini exact-head CI ile geçir; tüm Push/PR işlerini ve ham checkout SHA'larını denetle. Ardından normal merge ve Main CI. Kuyumcu K14 çalışmasını K13 snapshot sözleşmesine bağlı yerel katalog projeksiyonu, tenant/branch scoped ürün/variant/certificate/media servisleri ve negatif testlerle sürdür. KodPazar taksonomi yazarı olarak kalır; Kuyumcu Hub taksonomisini değiştirmez.

Güvenlik sınırı: deployment, live provider activation/credentials veya production database mutation yapılmadı ve bu çalışma tarafından yetkilendirilmedi.---

# 027 H08 — Universal Hub final acceptance (30 Aralık 2026)
## 028 continuation — verified merge and CI correction (30 Aralık 2026)

- PR #33 is merged, not open: source `8f9d21ffe0ec8e8928fbb1ad2eddcd387dec31b4`; Main merge `a2950091c2d2404d3c3228d89698529614c9ab44`; successful Main run `52739290136` is 18/18. All 18 Main logs were re-read and exact checkout SHA matched; no Actions/PHP diagnostic, failed assertion or non-zero exit was found. Duplicate run `52741567162` was cancelled and is not counted.
- PR #34 is merged: source `1ad49a659e873e3ef0ecff8230d21e36bad57a70`; Main merge/current Main `7bc315abf215d14cd2fff8f55a7745d548a4ad38`. Push `52747458531` 18/18 + PR `52747463650` 18/18 + Main `52750810152` 18/18. All 18 Main logs were re-read; each checked out the exact merge SHA and contained no Actions error, PHP fatal/parse/warning/notice/deprecated diagnostic, failed assertion or non-zero exit.
- The older statement that PR #33 was not merged is superseded. PR #34 provides automatic trusted-release schema migration; it does not configure or verify the external hosting webhook.
- No open KodPazar PR was found at this check. 028 remains BLOCKED / accepted=false: independent security review, off-site DR with measured RPO/RTO, real signed Windows pilot, authorized real-provider sandbox/adapter, production-like cutover rehearsal and hosting webhook configuration evidence remain outstanding.
- No deployment, provider activation or production database mutation was performed.

**Durum: H08 otomatik teknik kabul tamamlandı (`accepted=true`). Üretim hazırlığı ayrı açık kapıdır. Deploy/provider activation/production DB müdahalesi yapılmadı.**

## Doğrulanmış H06/H07 geçmişi

- **H06 PR #28** [merged](https://github.com/gokhanbdag-web/Kodpazar/pull/28); source HEAD `a9863ac209f450a67336a280501b0916026d6352`, Main merge SHA `174da7a5a590ef04d0ede162d0eb40381127223a`.
- H06 exact-head Push run [52465281969](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52465281969) ve PR run [52465287765](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52465287765): ikisi de 18/18 başarılı. Push job'larının 18 ham logu exact checkout SHA ile okundu; 12/18 logda `app/Views/site_marketing_manage.php:15` için tekrarlanan `Undefined array key "provider"` PHP Warning bulundu. Yeşil job sonucu bu uyarıları yok saymaz.
- **H07 PR #29** [merged](https://github.com/gokhanbdag-web/Kodpazar/pull/29); source HEAD `17c51998306eee6fa940c40a7800301137af21b8`, Main merge SHA `1930cf1df41f5c72b7833cf057da0be5eb19d64d`.
- H07 exact-head Push [52700179764](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52700179764) + PR [52700185123](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52700185123): 18/18 + 18/18. Önceki oturumda 36 ham log ayrı ayrı incelendi; PHP warning/fatal/parse hatası veya assertion hatası yok.
- H07'nin `site_marketing_manage.php` değişikliği, bulunmayan `Marketing::TYPES[$module['type']]` anahtarı için güvenli fallback kullandı. H06 loglarında görülen provider label uyarısının kaynak satırı böylece giderildi.
- H07 Main run [52705626985](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52705626985): **18/18 başarılı**. Bu oturumda 18 ham log ayrı ayrı indirildi; toplam 25,931,638 karakter. 18/18 expected/actual checkout SHA `1930cf1df41f5c72b7833cf057da0be5eb19d64d` ile eşleşti; boş log, Actions error annotation, PHP warning/notice/deprecated/fatal/parse, uncaught exception, assertion veya non-zero exit bulunmadı.

## H08 bağlayıcı kapsam

Ortak Hub planının sabit 8 oturum tablosundaki **08/08: nihai UH01–UH16 / UX01–UX08 kabulü**. Yeni sağlayıcı aktivasyonu veya üretim pilotu değildir. Kabul için:
1. PHP 8.0–8.5 × personal/saas/saas-free matrisinde exact-head Push 18/18 + PR 18/18 (36/36).
2. İki sentetik uygulama arasında gerçek HTTPS/sözleşme testi; app/tenant/sector/connection/target kimlik sınırları ve ayrı hedef DB'leri.
3. Tek stok otoritesi, son birim yarışı, remote close acknowledgement, idempotent order reserve/consume/cancel/return, timeout/replay/out-of-order ve restore recovery.
4. Signed identity/delegation/vault, event outbox/inbox, fairness/bulkhead, replay/lease fencing, profile version/revocation/restore quarantine ve secret redaction negatif testleri.
5. HTTP/API, browser/visual, yük ve eski Core regresyonları. PHP 8.5 üç modelin ekran provenance kontrolleri dahil.
6. Gerçek provider erişimi, Windows pilotu, production migration/cutover ve bağımsız dış güvenlik/DR incelemesi kanıtlanmadıkça ayrı açık kapılar olarak kalır.

## H08 çalışma durumu — nihai teknik kabul

<badge>H08 ACCEPTED</badge>

- PR #30 [birleştirildi](https://github.com/gokhanbdag-web/Kodpazar/pull/30). Kaynak HEAD: `d278fe8c12cfd93aceb202e3743476abc7d436e3`; Merge SHA / main HEAD: `1e5c65a8b85581ecbdde5b11409204688dc1e5da`.
- Exact-head Push run [52707764234](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52707764234): **18/18 başarılı**.
- Exact-head PR run [52707798533](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52707798533): **18/18 başarılı**.
- Post-merge Main run [52709787268](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/52709787268): **18/18 başarılı**.
- 54 ham logun tamamı ayrı ayrı indirildi ve incelendi (Push 18 + PR 18 + Main 18). Her logda beklenen checkout SHA doğrulandı; boş log, Actions error annotation, PHP Warning/Notice/Deprecated/Fatal/Parse, uncaught exception, assertion hatası veya non-zero exit yok.
- 18/18 matris kombinasyonunda H08 iki-app negatif izolasyon testleri ve profil geçmişi browser/export/revoke testi PASS.
- H08 kapsamındaki UH01–UH16 / UX01–UX08 otomatik teknik kabulü **tamamlandı**. `accepted=true` yalnız bu kod/test kabulü içindir.

## Açık üretim kapıları — H08 kabulünün dışında

Gerçek provider hesabı/credentials, provider activation, Windows pilot, production migration/cutover ve bağımsız dış güvenlik/DR incelemesi bu CI kanıtlarıyla tamamlanmış sayılmaz. Bunlar ayrı yetkilendirme ve kanıt gerektirir. **Deploy yapılmadı; production DB değiştirilmedi; provider aktive edilmedi.**

## Sonraki oturum

**028 — KodPazar Universal Hub production-readiness / provider pilot kapıları.** Önce dış güvenlik/DR kanıtı ve Windows pilot planı; provider aktivasyonu veya deploy ancak ayrıca açık talimatla.


## 028 — Production-readiness follow-up (30 Aralık 2026)

**Durum: İç vault hardening kaynağı/testleri tamamlandı; 028 production readiness BLOCKED / accepted=false. Deploy, provider activation ve production DB müdahalesi yapılmadı.**

- Main başlangıç HEAD'i `c68db01700700d90c083cc114eb29321685cfadd`; PR #32 merge SHA. PR #32 exact-head Push [52722368082] 18/18 + PR [52722375583] 18/18; post-merge Main [52724603376] 18/18. 54 ham log tek tek incelendi; her checkout SHA eşleşti, Actions/PHP fatal-warning-parse/assertion/non-zero hata taraması temiz.
- PR #33: `session/028-vault-failure-path-hardening`, [PR #33](https://github.com/gokhanbdag-web/Kodpazar/pull/33), source HEAD `8f9d21ffe0ec8e8928fbb1ad2eddcd387dec31b4`.
- Exact-head Push [52732163412] 18/18 ve PR [52732172895] 18/18 başarılı. 36 ham logun tamamı ayrı ayrı indirildi; expected/actual checkout SHA eşleşti; PHP Warning/Notice/Deprecated/Fatal/Parse, uncaught exception, assertion, Actions error annotation veya non-zero exit bulunmadı. Yeni vault negatifleri (unknown kind, negative revision, nested/non-string input, no-row mutation) ve server-environment keyring loading 18/18 matrisinde PASS.
- Kaynak değişiklikleri: env keyring JSON/Base64/decoded temporary buffers temizliği; write input validation'ı `finally` kapsamına alma; nested array stringlerini recursive zeroize; ilgili regresyon testleri. Mevcut encryption/AAD, delegation, rotation, audit redaction ve restore davranışları korunur.
- Kuyumcu Main `923bdb6043e8e58dd8dd2281451718d283d8538e` salt okunur incelendi. K13 kabul; K51 ve K59/K60 açık. `WindowsProbe.csproj` sentetik CI fixture'ıdır; gerçek pilot EXE değildir.
- Gerçek sağlayıcı hesabı/adapter, bağımsız güvenlik raporu, off-site DR/RPO/RTO ve gerçek Windows pilotu kanıtı yok; bu kapılar BLOCKED kalır.
- **PR #33 merge edilmedi.** Ortak anayasa merge öncesi hosting/deployment webhook hedef allowlist, imza/secret, replay/idempotency, yetki ve rollback/gözlemlenebilirlik doğrulaması ister. GitHub bağlantısı webhook ayarlarını okuyamıyor; bu yüzden merge'in otomatik deploy tetiklemeyeceği kanıtlanamadı. Kullanıcının deploy yasağı korunur. PR açık kalır.
- Sonraki iş: hosting webhook güvenlik kanıtı; bağımsız security/DR imzaları; Kuyumcu Windows pilotunun gerçek signed client hazırlığı; seçilmiş provider için yetkili sandbox hesabı ve gerçek adapter/contract doğrulaması. Bunlar olmadan production-ready/accepted=true denmez.


---

---

# KodPazar — güncel proje durumu

Tarih: 30 Aralık 2026

- Aktif oturum: **027 — Universal Hub H08 final acceptance**
- H06 PR #28 merged; merge SHA `174da7a5a590ef04d0ede162d0eb40381127223a`; Push/PR 18/18 each. H06 Push logs found repeated PHP provider-label warning in 12/18 logs.
- H07 PR #29 merged; merge SHA `1930cf1df41f5c72b7833cf057da0be5eb19d64d`; Push/PR 18/18 each, 36 logs previously inspected.
- H07 Main CI run `52705626985`: 18/18 success; all 18 raw logs checked, exact SHA verified, no warnings/errors.
- H08 scope: final UH01–UH16 / UX01–UX08 acceptance, 36/36 Push+PR, two synthetic app contract, security/load/browser/restore tests.
- H08 accepted=false until every gate is evidenced. Deploy/provider activation/production DB mutation prohibited.

## Current branch
`session/027-h08-final-acceptance` from `1930cf1df41f5c72b7833cf057da0be5eb19d64d`.

## Historical H06 status below
Earlier H06 pending/queued notes are historical snapshots and are superseded by the merge/CI evidence above.

---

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
5. güvenlik testleri ve bulunan somut teknik bulguların kapatılması gerekli.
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
- Bu, uygulama yazarı tarafından yapılan iç güvenlik incelemesidir; üretim güvenlik sertifikasyonu değildir. Kalan teknik güvenlik kontrolleri ve bulunan somut bulguların kapatılması sürer.
- The review does not claim a complete external threat-model assessment or production readiness. Remaining work includes the final source-level review of authorization/concurrency and restore edge cases, document evidence verification, and any additional negative tests discovered.

### Acceptance / prohibited actions
- `accepted=false`; ecosystem counter remains **26/852/826**.
- No Main merge, deployment, provider activation or production database mutation has been performed or authorized.
- This section supersedes earlier H06 statements in this file that described the previous HEAD/CI as pending. Historical records remain intact.
