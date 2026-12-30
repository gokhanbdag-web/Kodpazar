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

# KodPazar — CI ve kabul kanıtları

## 13.12.2026 — Master v1.8 / C15-A resmi kabul, C15-B başlangıç

Yetkili PR #8, feature/module-contract-expansion. Başlangıç ve kabul kaynağı [285e3b03080a62ed9fedf0b97969f4eb5c2b391b](https://github.com/gokhanbdag-web/Kodpazar/commit/285e3b03080a62ed9fedf0b97969f4eb5c2b391b); main 963e5b689e3d328d207f9b6665f3665754c4179c, Hub PR9 19d61eb35d3e5e9eea6a50d604cc24f65b973cc5 salt okunur. Üç docs head af69cc34/7499c19a/bc2e0019; Master v1.8 blob 5e64c6f47b4c22ee9421e1a937b37620a8221287, plan a006f53dd510c330bc1173154c3f90a0e9b6cf5e; üç eşit SHA ve canlı ref tekrar kontrol edildi. [36 iş + güncel 38 yol envanteri](tests/evidence/core15-c15a-285e3b0.json).

- A01: üç ortak belge çifti eşit; P07 efb9e00 exact 4/4 (dört actual checkout logu), K06 28ed973 exact 4/4 (dört actual checkout logu); ikisi de tasarım kabulü açık. PR8/9 ve main sabit.
- A02: eski 151201829651 logunda Microsoft Ubuntu paket kaynağında üç 403; imzalı resmi Ubuntu APT_CONFIG ve gerçek Playwright kurulum/Chromium smoke korunuyor. [Push 49156530228](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49156530228) 18/18; [PR 49156535260](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49156535260) 18/18; 36 ham logda expected=actual=285e3b03080a62ed9fedf0b97969f4eb5c2b391b, Chromium 134.0.6998.35. Mevcut koşullu atlamalar: taxonomy yalnız PHP8.4 personal (2 iş), screen evidence yalnız PHP8.5 (6 iş); gerekli işler success, koşul dışı adımlar başarı sayılmadı. Tüm mevcut test/CI matrisi korunur.
- A03: CORE-15-CLOSURE.md B01–08/C01–04 sonlu kapsam ve kanıt eşlemesi incelendi; yeni kapsam yok.
- A04: tarihsel e69573bd 628 / Hub 634 blob 36 fark; kabul kaynağı 285e3b0 630 / 634, 38 fark (ek kapanış belgesi ve Chromium betiği). 104 ortak migration dosyası aynı, Hub-only 3.84/3.85, 3 OpenAPI blob aynı, SDK ayrı sürümler envanterde; full I03 semantik denetim C15-C/H01/ayrı I03 içinde açık.

**C15-A ACCEPTED** (yalnız kapanış hazırlığı; 25 tarihsel + 1/852 yeni kabul = 26 kayıtlı kabul / 877 bütçe; ana Core 14/15, Hub 0/8). C15-B açıldı; B01–08 kapanmadı. İlk B01 artışı tests/mysql.php: izole rollback transaction içinde 101 gerçek ürün/varyasyon satırı, ilk 100 merkezi kategori/değer ile hazır, son ürün sınıflandırılmamış. 6 yeni assertion: ilk ve son sayfa exact ID/cursor, son engel, cutover toplam +101/engelli +1, preview yazmama ve rollback. Fixture quota dışı doğrudan ekleme test verisi içindir; production veya sağlayıcı çağrısı yok. Mevcut mysql personal/saas matrisi (24 Push+PR job) yeni fixture'ı çalıştıracak; free SaaS mevcut 12 job regresyonları değişmez. Bu yeni fixture henüz çalıştırılmadı; yeni head 36/36 beklenir; önceki 36/36 yeni head'e taşınmaz. B01 diğer kapıları (legacy ambiguity, gerçek aktivasyon disposable DB, tüm ingress, gerçek seed vb.) ve B02–08, C01–04/I03 açık. Gerçek üretim verisi, cihaz, provider, hukuk/pilot kanıtı yok. Kuyumcu gönderilmemiş adayının uzlaştırması açık; diğer repo yazımı yok.

Sıradaki yetkili proje yalnız Pazardayız P07 devamı (P08 AC07 kabulünden önce yok). Master v1.8, canlı exact-head, R07-01–10/I01, tüm eski regresyonlar ve 4/4; çalışma sırasında diğer depolara yazma yok. Sonra K06 açık ise devam; ardından Core C15-B mevcut kapılarından devam. Hub PR9, main merge, deploy, force, production activation yasak. Yeni commit'in kendisine ait SHA ve CI durumunu PR8 güncel kanıtına kaydet.


> Önceki kayıtlar tarihsel.

## Güncel 003/852 — Core C15-A / Master v1.7 (13.12.2026)
Three master/plan copies verified exact blobs 586aad1768c448fe0290c40896836930207ba3f1 / a006f53dd510c330bc1173154c3f90a0e9b6cf5e. P07 1e17d7fc8331f053cbbb76b644b9ca1e1bee370f exact four jobs 4/4, both 10 tests OK; AC07 open. K06 20a8aa53d8a4566f7ce5b4741baaccaa253fe377 exact four jobs 4/4, new 10 MariaDB checks including actual allocation negative passed; K06 open. Core baseline e69573bd96889646dea8524b1cdc311834d4a50b 35/36, failure job 151201829651 exact checkout; Microsoft Ubuntu external repo 403 three attempts in Playwright dependencies. Changed only CI browser installation procedure: temporary APT_CONFIG official Ubuntu sources, signed apt, Playwright pinned version and actual install-deps/install chromium + real launch, retries, no global source modifications, all tests retained. New CI not yet proven; no local browser runtime claimed. [Finite closure/I03](CORE-15-CLOSURE.md): A01–04, B01–08, C01–04; 36 path delta, 104/106 migration registry and 3 API contracts/SDK baseline; no Hub changes. Full I03 code-level review remains open; external gates separated without removing them. Core 14/15, C15-A not accepted until its own exact 36/36, B/C not started. Hub 0/8. 25 prior acceptances, 0/852 new; 877 planning budget. Next P07 continuation, not P08 until AC07. No main merge, deploy, force, PR9 or other repo write.

## Next single authorized slice — Pazardayız P07 continuation (planned 004/852 P08 blocked)
Verify Master v1.7 and plan equality, Core PR8 current exact-head CI/closure checklist, Kuyumcu PR1 20a8aa5 actual 4/4 and P07 own exact-head 4/4. Finish P07 R07-01..10 and I01 domain/ERD/transaction/threat/source-wire review using actual source, preserve AC06 345/199/1080 checks, D01–D24/11 sectors/concept2 and 4/4. Working Hub not P07 design dependency, actual Hub E2E P65–68/K51. No P08 before AC07, do not count 004 package accepted. Only PZ working branch, no merge/deploy/force or other repo writes. Next Kuyumcu K06 if still open; Core returns to C15-A if not accepted, otherwise C15-B. 

> Earlier records below are historical; current exact-head PR8 evidence controls.


## Güncel Core 15/15 dilimi — 13.12.2026 / Master v1.6

Yetkili PR #8, feature/module-contract-expansion; Core 14/15 kabul, 15 açık. Başlangıç head 6af392581b7a342765e5f8aa8b9e91c8d6ee8e2d, main 963e5b689e3d328d207f9b6665f3665754c4179c. Önceki Push49116556437 ve PR49116560295 job listeleri 18+18=36/36 yeniden doğrulandı; iki seçili logda actual checkout aynı tam kaynak SHA. Önceki PR kapsamlı 36-log kaydı korunur. Üç master v1.6 aynı blob 744d773df594cc4bf4267a53b4ebaeb5c97d5843; Kuyumcu SESSION-HANDOFF ve PR1 b8c0456c96f5d8d68454f7a4efb62a01d819b2ac bu Core dilimini gösterir. Kuyumcu son anlık kontrolde Push/PR spec ve MariaDB 3/4 success; bunların üç gerçek logunda actual head b8c0456c...; yeni signed tariff 44 farklı kontrol MariaDB işinin Python adımında geçti; ayrı DB snapshot transaction kabulü değildir. Windows çalışıyordu; 06 açık. Pazardayız PR1 head 18da02f3f15af68a47e1960287790610bc4c512e 6/80 prototip kabul, exact-head kayıtlı 4/4 ve güncel dört job success; 07 başlamadı. Hub PR9 19d61eb35d3e5e9eea6a50d604cc24f65b973cc5 0/8, Core'a bağımlı. Toplam 25/163 kabul, 867 tahmini program değişmez.

Kaynak incelemesi: Xlsx::read hücre adresinin yalnız sütun kısmını kullanıyor, satır r ve hücre satırını karşılaştırmıyor; duplicate/reversed row ve sheetData dışı/nested satır/hücre yapısını kabul edebiliyordu. CatalogTransfer ve StockTransfer aynı reader'ı mutasyondan önce kullanır. Bu dilim worksheet/sheetData ve doğrudan row/c ilişkisini, kesin 1..1048576 satır adresini, row/c tutarlılığı ve kesin artan row sırasını doğrular; opsiyonel row r hücreden çıkarılır, boş satır ve aralıklar eski kompakt satır davranışını korur. Mevcut formül, duplicate cell, ZIP/XML boyut ve makro/dış bağlantı retleri kaldırılmadı. 19 bağımsız gerçek ZIP/XML regresyon senaryosu CI'a tüm 36 hücrede zorunlu adım olarak eklendi. Yerel PHP 8.4 mevcut fakat DOM/ZipArchive yok; yerel runtime başarı iddiası yok. Yeni head'in 18 Push + 18 PR exact-source CI sonuçları bu kayıt yazılırken bekleniyor. Yeni commit'in sonuçları PR #8 güncel açıklamasında kaynak SHA ile tamamlanır; geçmiş başarı taşınmaz.

Bu sınırlı aktarım doğrulaması tam CSV/XLSX/worker/transition, görsel veya Core 15 nihai kabulü değildir. Mevcut kapsamlı UI, finans-stok/yetki, gerçek eski veri uzlaştırma/restore, gerçek sağlayıcı/cihaz, hukuk ve pilot açıkları korunur; gerçek kanıt olmayan kabul kapanmaz. Master §14 kaynak katılım yolları ve §12–16 bağımlılıkları korunur, Shopify yalnız sabit ilk kaynak davranışı değişmez. Core kabulünden önce Hub uygulaması yok. Main merge/deploy/force push/PR9 veya diğer depo değişikliği/canlı aktivasyon yok.

Sonraki yetkili proje **Pazardayız 07/80**. Aşağıdaki eski 06/80 devir metinleri tarihsel; son yetkili devir talimatı ve PR #8 yeni head/CI kaydı esas alınır.

## Tek güncel sonraki devam talimatı — Pazardayız 07/80

Üç master kopyasını docs/ecosystem-master-prompt dalından tam oku, sürüm ve içerik eşitliğini kontrol et. KodPazar PR8 son head/36 iş CI, PR9, Kuyumcu PR1 b8c0456c... güncel exact-head teknik CI ve son kalıcı kayıtları salt okunur doğrula. 25/163 kabul, 867 tahmini program ve üçlü sıra korunur. Pazardayız PR1 preparation/master-specification, son kayıt 18da02f3f15af68a47e1960287790610bc4c512e; main 40d86ce296dc4c5813fc99bd7c0c268b901413bd. AC06 yalnız tasarım/prototip kabulü, 4/4 ve 1624 browser kontrolü; 07 önceden başlamadı. Yeni head varsa fark ve kendi CI kanıtı ile doğrula. Mevcut bütün bağlayıcı Markdown ve gerçek prototip/test/workflow kaynaklarını oku. Yalnız 07/80 mimari, veritabanı, modüler yapı ve Hub sözleşmesi tasarım kapsamını ilerlet; bağımsız DB, ERP özel veri/tek stok yazarı, üç katılım yolu, D01–D24, D17 default OFF, D19 canonical/Buy Box, D21 arşiv ve D22–24 yalnız Pazardayız, onaylı konsept2, PHP8.5/MariaDB ve WPF hedefi korunur. Master §12–16 ve HD001–164 bağlayıcı; Core nihai kabul edilmeden Hub uygulaması/adapter veya bypass yok. 06'nın v1.2/v1.4/v1.5 ve 345/199/1080 assertion'ları korunur; gerçek native/sağlayıcı/cihaz/hukuk/pilot kabulleri kendi planlı oturumlarında açık. Yalnız Pazardayız çalışma dalına normal commit, gerçek exact-head 4/4 (ve planın gereken ek kanıtı), kalıcı durum/test/devir kaydı. Main merge/deploy/force push/diğer proje yazımı/canlı aktivasyon/ücretli işlem yok. 07 kabulü kanıtsız ilerletilmez. Dilim sonunda sadece sıradaki Kuyumcular Çarşısı açık 06/60 için tam devam butonu sun.


> Aşağıdaki önceki dilimler tarihsel kayıtlardır.


## Güncel durum — 13 Aralık 2026 / Core 15/15 AÇIK

**Yetkili dal `feature/module-contract-expansion`, PR #8.** Başlangıç head'i `008b7a00e7b86dc3d5d8e32f707cef1b13cb1307`; bu dilimin doğrulanmış kod head'i **`4f1a2819d349c9b4ed036567a76d0b2b4a35f0bc`**. Push 49115441869 ve PR 49115445514 toplam 36/36 başarılı; 36 işin tam logunda expected/actual checkout aynı tam kaynak SHA. Aşağıdaki 1–14. oturum kabul kayıtları kendi tarihli ve sınırlı kanıtlarıyla korunur. Core 15'in kapsamlı nihai kabulü açık, Hub uygulaması başlamadı. Yeni arşiv/123 görüntülük inceleme ve açık işler bu dosyanın son kanıt bölümünde ve [yapılandırılmış kayıtta](tests/evidence/core15-4f1a2819.json) bulunur. Sonraki hafıza commit'i aynı sonuçları devralmaz; kendi exact-head CI ve varsa görüntü eşitliği/yeniden inceleme kanıtı [PR #8 güncel açıklamasında](https://github.com/gokhanbdag-web/Kodpazar/pull/8) ayrıca tamamlanır.

Başlangıç incelemesinde PR workflow metadata'sındaki `head_sha` ile checkout edilen merge adayı arasındaki ayrım görüldü. Bundan sonra “exact-head” kanıtı her işte beklenen SHA ile gerçek `git HEAD` eşitliğini gerektirir. Eski bir 36/36 sonucu, checkout kanıtı olmadan çalışma dalının aynı SHA'sında test edildiği biçiminde taşınamaz. PHP 8.0–8.5 × üç kurulum modeli için Push 18 ve PR 18 iş korunur; pending, cancelled veya skipped başarı sayılmaz.

Master v1.6 §9/11/16 rotasyonu ve §13–16 sınırları geçerlidir; **163 sabit ana oturum / 867 tahmini toplam program** korunur. §14'ün üç katılım yolu, eski yalnız-kendi-masaüstü kaynak kısıtına üstündür; tek Hub, özel ERP izolasyonu ve tek stok yazarı değişmez. Shopify sabit ilk tohum davranışı korunur; §16 araştırma adayı ile eski API/sürüm takibi kapsam dışı kararının ilişkisi açık tutulur, canlı entegrasyon başlatılmaz. Sonraki yetkili proje **Pazardayız 06/80**; bu dosyanın sonundaki tam devam talimatı yalnız sonraki kullanıcı başlatmasıyla uygulanır. Main merge, deploy, force push, diğer proje/PR #9 değişikliği, canlı aktivasyon ve ücretli işlem yoktur.

Doğrulanmış dilimin kapsamı ve kalan açık kabul kapıları, tarihsel günlüklerden sonraki “Core 15/15 — kaynak ve ekran kanıtı dilimi” bölümündedir. Kapsamlı görsel/fonksiyonel kabul, gerçek veri uzlaştırması/restore, sağlayıcı/cihaz, hukuk ve pilot kabulü burada tamamlanmış sayılmaz.

## Tarihsel uygulama ve doğrulama günlüğü

## PR #7 — İlk görsel denetim ve rafinasyon

- İlk head `9745ea13f0c808f381814fd669c6d45841ef6952`: Push 18/18 başarılı (48665933246). Ücretli ve ücretsiz SaaS ekran görüntüsü ZIP paketleri 16464647898 ve 16464313891 indirildi; 1440/768/360px ana sayfa ve hero, ücretli paket/CTA ve ücretsiz pazaryeri alanı görsel olarak incelendi. Başlık harf aralığı fazla sıkı, mobil iki CTA gereksiz yere ayrı satırlarda, bazı sağlayıcı logoları küçük. Başlık boyutu/ağırlığı/tracking/word spacing, mobil CTA boyutu ve logo alanı düzeltildi; yeni CSS ve mobil CTA hizası testleri eklendi. Yönetilebilir içerik ve gerçek modül durumu korunur. Nihai commit için 36/36 ve yeni ekran görüntüleriyle görsel kabul henüz açık.

## Editoryal premium ön yüz yeniden tasarımı

- Ana sayfa, header/footer, hero, entegrasyon katalogları, panel tanıtımı, paket/CTA, içerik sayfaları ve ortak giriş/başvuru formu tasarımı yenilendi. Eski ön yüz stilleri birleştirilerek tek public stil bölümü oluşturuldu. Manrope ve Bootstrap korunur; canlı yönetici içeriği ve modül durumları değişmez. Hero yalnız yayımlanmış panel görselini kullanır. Yeni CI ve bağımsız görsel kabul bekleniyor.
- Playwright: önceki tüm kabul koşulları, açık zemin/renk, yayınlanmış hero görselinin decode edilmesi, bölüm düzenleri, 320–1440px responsive kontroller ve 360/768/1440px hero/viewport ekran görüntüleri. Görsel kalite yalnız CI sonucu ile onaylanmış sayılmaz.
- PR #6: head `0f6d6fe31d43db20d8a661dbdb436064821284d0`, [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48662620585), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48662629046); main merge `b452311900bc39e777e2162dcf5efe89e65a21f9`.

## Temiz URL ve premium mobil menü düzeltmesi

- İlk PR #6 Push CI: 12/18 başarılı; altı ücretsiz SaaS işinde oturum 14 testi, önceki ücretsiz SaaS testinin değiştirdiği özel yönetici yolu yerine varsayılan `/admin` adresini bekledi. Oturum 14 artık gerçek fixture adresini, varsayılan yolun kapanmasını ve eski özel adresin temiz özel adrese yönlenmesini ayrı doğrular. Uygulama güvenliği ve test matrisi değiştirilmedi. Yeni 36 CI sonucu bekleniyor.

- Tarayıcı adresleri `/admin`, `/login`, `/personnel/login`, `/register`, `/plans`, `/page`, `/panel/`; özel admin yolu, eski query ve API/webhook uyumluluğu korunur. Apache/OpenLiteSpeed front-controller rewrite dosyası imzalı Core envanterine dahil edildi. Canlı vhost yapılandırması doğrulanmadı.
- Çerçevesiz iki çizgili mobil menü, dokunmada outline/gölge yok, yumuşak geçiş, Escape/dışarı tıklama, reduced-motion ve klavye odağı. Yeni regresyonlar temiz URL ve eski admin yönlendirmesi, kişisel mod izolasyonu, menü CSS kontrolü. Yeni 36 CI sonucu bekleniyor.
- Önceki PR #5: head `a71d2f506cc0feb99c05181de6be9b8dcf0c54f8`, [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48654777709), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48654792070); main merge `b445168fbdf1b9cc8819aed0055d5a495dd4523e`.

## Premium SaaS ön yüzü — navigasyon ve tipografi

- İkinci CI turu: ESLint/Stylelint geçti; ücretli ve ücretsiz SaaS oturum 14 tarayıcı testinde Playwright `waitForFunction` CSP tarafından engellendi. Menü durumları aynı doğrulamalarla locator beklemelerine taşındı; CSP ve test koşulları gevşetilmedi. Yeni commit CI bekleniyor.

- PR #5 ilk CI çalışmasında ESLint `no-undef` Bootstrap global erişimi hatası verdi. `window.bootstrap` erişimi ve tekrarlanan hero lead CSS seçicisi düzeltildi; kalite kuralları değiştirilmedi. Yeni commit için 36 CI sonucu bekleniyor.

- Ön yüz 960 px masaüstü navigasyon/hero eşiği, animasyonlu ve erişilebilir mobil menü, yerel Manrope değişken Google fontu (OFL), daha sade editoryal bölüm düzeni. Backend değiştirilmedi.
- Tarayıcı regresyonları: 320/360/768/959/960/980/1024/1440 px, mobil menü ve Escape, font yükleme ve taşma. CI ve canlı görsel doğrulama bekleniyor.

## Canlı arayüz düzeltmesi — asset sürümleme ve panel giriş noktası

- CSS/JS içerik özeti, SVG intrinsic boyutları, panel URL ayrımı, SaaS site ziyaret bağlantısı ve oturum açıkken yalnız yayınlanmış ön yüz için birim/tarayıcı regresyonları eklendi.
- PR #4 head `e7dedb17a42401ad8d303dea18453fbb128b0310`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48650865722), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48650876768); main merge `5fa12f7f8c5a60a5dd8a0ffccf7fbf6610`. Canlı dağıtım ayrıca doğrulanmalı.

## Core genişletme turu — 7 Aralık 2026

| Commit | CI | Doğrulama |
|---|---|---|
| cf4ba56 | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47863159706) | Başarılı: merkezi nitelik ve otomatik varyasyon |
| 2909fdf | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47863768393) | MySQL geçti; tarayıcı ürün adı seçici regresyonu |
| 8d376f1 | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47864332938) | MySQL geçti; aynı tarayıcı regresyonu |
| 1116e8e | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47864974545) | Başarılı: önceki regresyon düzeltildi; finans, bildirim, sipariş ve iade |
| a983d84 | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47865529915) | Başarısız: eksik manifest alanı menü birim testinde hata verdi |
| 8dbd34b | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47866222666) | Başarılı: manifest hatası düzeltildi, dinamik modül sayfaları/zamanlama, kanal içeriği ve iade kargo dahil |
| 51e6d81 | [Çalışma](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47867175186) | Bu kayıt hazırlanırken devam ediyor: genişletilmiş API, hız sınırlama, sistem durumu |

Sonraki commit HTTP liste uçları ve kategori CRUD regresyonlarını içerir; son head CI sonucu ayrı kontrol edilmelidir. Her grup için kalan iş listesi FEATURES.md'de açıkça belirtilmiştir. Tam Core kabulü yapılmamıştır.

- ed5a41b: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47867634542), dört matris ve genişletilmiş HTTP testleri. Sonraki katalog/stok commit ayrı doğrulanır.

- c4d79f9: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47869228733), dört matris (katalog/stok toplu işlemleri). MFA ve yönlendirme commitleri ayrı kontrol edilir.

- 9507080: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47870095122), dört matris; 2FA ve belge/kargo yönlendirme dahil. Sonraki rapor ve katalog commitleri ayrı doğrulanır.

- aa3f6ff: [CI başarısız](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47870567445), 3/4 MySQL matrisi aynı saniyede oluşan ödeme kaydının dönem karşılaştırmasında dışarıda kalması nedeniyle başarısız. Bitiş sınırı düzeltildi; yeni head ile doğrulama gerekir.

- b0ca5f0: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47871468224), dört matris. 08c80f9 controller çıkarımında fazla kapanış parantezi nedeniyle PHP lint başarısız; 241b890 ile düzeltildi. Sonraki raporlama ve oturum değişiklikleri ayrı doğrulanır.

- 241b890: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47873860581), dört matris, controller ayrımı ve rapor tarihleri. e76df37: [CI başarısız](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47874330605), eski test oturum kaydı üretmediğinden reddedildi; fixture düzeltildi, güvenlik kuralı korunuyor. Son head ayrı doğrulanır.

- 6213b20: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47874986808), dört matris; oturum, personel parola sıfırlama ve yerel sipariş rezervasyon süreleri.

- 60df583: [PR CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47883163057), [push CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47883151522), dört + dört matris; yıllık ödeme, duyuru ve destek önceliği dahil.

- 78c287a: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47913941544), dört matris; bakım ve denetim saklama.
- 4af3563: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47914306054), dört matris; modül bağımlılıkları. Yedekleme commit'i ayrı doğrulanır.

- 805236c: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47915115585), dört matris; şifreli yedek ve yeni hedefe geri yükleme.
- db1c060: [CI başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47915781002), dört matris; parçalı gönderi ve etiketler.

- 9a2b728: [CI başarısız](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47916695147), dört matris uzak iade testinden önce stokun tükenmesi nedeniyle durdu. Yeni fixture stok sayımı ve yetersiz stokta inceleme testi eklendi; yeni head ayrı doğrulanır.

- `f1827c0`: PR CI 47917517620 dört matris başarılı; stok yetersizliği geri alma, uzak kayıt ve otomatik içe alma testleri dahil.

- `4c405a722021aade66009d7b9087ac891f2bc1f0`: PR run 47920191053 ve push run 47920172391, PHP 8.0/8.3 × personal/SaaS toplam 8 iş başarılı. Sonraki denetim karşılaştırması commit'i ayrı doğrulanmalıdır.

- 07c34ce: [PR CI başarısız](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47922271339), 4/4 MySQL matrisinde kategori değişiklik karşılaştırması. JSON nesne anahtarlarının MySQL tarafından yeniden sıralanabilmesi nedeniyle testler önce/sonra alanlarını ayrı ve strict karşılaştıracak şekilde düzeltildi; değer veya firma güvenliği kontrolü gevşetilmedi. Rol ve kategori regresyonları yeni head ile doğrulanmalıdır.

- 9437915: PR 47922950415 MySQL kabulünde warehouse audit tenant isolation başarısız; diğer firmanın kendi meşru depo denetim kayıtları olabileceği dikkate alınarak hedef kaydın izolasyonu ve yabancı yazma reddi doğrulanır. Yeni CI gerekli.

- `0f0bd638063a78e0cdc51ae2effaaf5c1f7eecb1`: GitHub Actions Core checks, push run [47923261971](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47923261971) and PR run [47923269638](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47923269638), all four PHP 8.0/8.3 × personal/SaaS jobs successful in each (8/8). Subsequent changes require separate CI verification.

- `b5bafe63add1e9fd8071f26fb04e449682a832de`: Push [47930361435](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47930361435) ve PR [47930375469](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47930375469) Core checks, 8/8 matrix jobs passed. New changes require separate verification.

- `3cbfa4ec255515c635359e612f36dcfa149447bb`: Push [47940963685](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47940963685), PR [47940977319](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47940977319): 8/8 completed successfully.
- `2919c99fb805605d30c31c5c68d96de8152364dc`: Push [47941369541](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941369541), PR [47941380050](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941380050): MySQL failure confirmed in PHP 8.0 SaaS (job 147055450441), Invalid audit actor at customer address test. Fixture actor belonged to another tenant or platform; fix uses tenant 2 staff, retaining the rejection test. Other jobs were still running at initial inspection. New head must be verified separately.

- `2919c99fb805605d30c31c5c68d96de8152364dc`: both completed workflows failed all four MySQL jobs (0/8); all eight logs confirmed the same Invalid audit actor fixture failure.
- `0ae3d5cc710220906e99209abd64f64aa3f14a59`: Push [47941633747](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941633747) and PR [47941642648](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941642648) completed, 8/8 successful; fixture correction verified.
- `4f5f701180f574b13e21705d5f4933816b5b1c1b`: Push [47941831344](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941831344) and PR [47941841259](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941841259) at latest inspection 6/8 successful, 2 running, no failure observed; subsequent head requires separate verification.

- `4f5f701180f574b13e21705d5f4933816b5b1c1b`: Push [47941831344](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941831344) and PR [47941841259](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47941841259) completed 8/8 successfully.
- `3902db33962a3a2a2933d40ee60340353167e335`: Push [47942315460](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942315460) and PR [47942324924](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942324924), last observation 3 successful, 5 running. No failure observed at that point; new commit requires separate verification.

- `3902db33962a3a2a2933d40ee60340353167e335`: Push [47942315460](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942315460) and PR [47942324924](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942324924) completed 8/8 successfully.
- `8c10c91acf3081dad473a3efcacbe89c11c3dd63`: Push [47942824730](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942824730) and PR [47942832785](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942832785), observed 3 successes and 5 running, no failures at inspection. New revision tests require CI verification.

- `98f32ddc5f74a66f8adb06fff5f2581ea44c5b17`: Push [47943404073](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47943404073) and PR [47943416271](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47943416271), 8/8 completed successfully. Earlier `8c10c91` observed 7/8 successful, one PR SaaS job running. New finance ledger tests require separate CI verification.

- `8c10c91acf3081dad473a3efcacbe89c11c3dd63`: Push [47942824730](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942824730) and PR [47942832785](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47942832785) completed 8/8 successfully.
- `f3a0298b7423a40d5d1e7024452fa38a3380669d`: Push [47944124199](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47944124199), PR [47944134158](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47944134158) completed 8/8 successfully. Shipping report tests on new head need separate verification.

- `ffd09b0858ff9460bc8da1737c6ad430dae97deb`: Push [47946099869](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47946099869), PR [47946111533](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47946111533) completed 8/8 successfully. Three-mode matrix expands to 12 jobs across push and PR; new tests not yet verified.

- `847998dd309adae864eaf64f622d1e1a1c41509c`: Push [47953086202](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47953086202), PR [47953093114](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47953093114) completed 12/12 successfully (PHP 8.0 and 8.3 × personal, saas, saas-free on both events). Optional package-mode integration and browser checks passed. No failed jobs.
- Next head expands the matrix to PHP 8.0 through 8.5 × all three modes, 18 jobs per event, 36 total. A runtime/extension assertion prevents accidental testing on a substituted PHP version. Results for the expanded matrix remain pending until the actual new-head runs are inspected.

- `415e33c490177ce5c6d45d943461a46f12dd4f9a`: Push [47953973305](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47953973305) 18/18 success; PR [47953981339](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47953981339) last observed 17/18 success, PHP 8.1 saas running. No failed jobs; new module page access checks require separate CI verification.

- `415e33c490177ce5c6d45d943461a46f12dd4f9a`: Push [47953973305](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47953973305) and PR [47953981339](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47953981339) all 36/36 succeeded across PHP 8.0–8.5 and personal/saas/saas-free.
- `94ec50cef89e8c220b6b8b4e481310c4aacc8bda`: Push [47954757380](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47954757380) and PR [47954765651](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47954765651) last observed 11 success, 20 running, 5 queued; no failed jobs at observation. New scoped module page checks pending.

- `94ec50cef89e8c220b6b8b4e481310c4aacc8bda`: Push [47954757380](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47954757380) and PR [47954765651](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47954765651) verified all 36 jobs successful (18+18).
- `b006b2247801d33729a0014aab074a14f213d8ae`: Push [47955234560](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47955234560) and PR [47955244407](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47955244407) completed 36/36 successfully. PHP 8.0–8.5 in all three installation models. New per-page restriction tests pending.

- `bd0679f47f00892af153a72f58f95335c5fe7494`: Push [47957510272](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47957510272) and PR [47957519185](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47957519185) completed 36/36 successfully across PHP 8.0–8.5 and all three installation modes. Per-page scope checks and free SaaS HTTP acceptance passed. No failed jobs. New return shipping reporting checks pending.

- `28ad955964bff160ddab64d3da88008472036938`: Push [47959162389](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47959162389) and PR [47959172689](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47959172689) last observed 1 successful, 19 running and 16 queued; no failures observed. New delivery observation tests pending.

- `28ad955964bff160ddab64d3da88008472036938`: Push [47959162389](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47959162389) and PR [47959172689](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47959172689) verified 36/36 successful.
- `8e69a265b40c3efcf4cf6ca28a84bd65e77d5acb`: Push [47959535911](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47959535911) and PR [47959543248](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47959543248) completed 36/36 successfully, all six PHP versions and three installation modes. New manual tariff regression checks pending.

- `6d4132085a2a19db165ec82e5678442b9952c6ae`: Push [47964146736](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47964146736) 18/18 success, PR [47964154620](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47964154620) 18/18 success, all complete. No failures observed. Documented shipment cost regression tests pending on new head.

- `b8d3c73ab611a65cd47110e604564e323a3774d1`: [47964720631](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47964720631) 18/18 success, 0 not yet successful; [47964727096](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47964727096) 17/18 success, 1 not yet successful. No failures observed. New charge revision regression tests pending.

- `b8d3c73ab611a65cd47110e604564e323a3774d1`: Push [47964720631](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47964720631) and PR [47964727096](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47964727096) verified 36/36 successful.
- `541db982845c8a3f732235e8a2526f2e76d9b470`: [47965245103](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47965245103) 18/18 success, 0 pending; [47965254452](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47965254452) 18/18 success, 0 pending. No failures observed. New connection health checks pending.

- `61db50bacb45f72b82436a87660a761c8265ffdf`: [47965787750](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47965787750) 6/18 success, 12 failed, 0 unfinished; [47965795242](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47965795242) 2/18 success, 12 failed, 4 unfinished. Personal/paid SaaS MySQL jobs failed; inspected PHP 8.1 SaaS, PHP 8.5 personal and PHP 8.0 personal PR logs report call to read() on string at tests/mysql.php:732. Health fixture overwrote existing ModuleState instance $state; renamed fixture variable to $healthJobState, preserving migration checks. Daily comparison changes reapplied on top of concurrent connection-health commit, combined CI pending.

- Final `61db50b`: Push 6/18 and PR 6/18 passed; 24/36 failed, all 24 logs verified identical fixture state collision at tests/mysql.php:732. No test removed; concurrent head `20d2eab` corrects variable collision and adds daily comparison. [47966176589](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47966176589) 18/18 passed, 0 pending; [47966183455](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47966183455) 6/18 passed, 12 pending. New connection health notification and ZIP permission checks pending.

- `20d2eab733ce1ceb314f84ef42cfa580a2c084a1`: [47966176589](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47966176589) 18/18 success, 0 failed, 0 pending; [47966183455](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47966183455) 18/18 success, 0 failed, 0 pending.
- `56479a544af2d69fe7e8915e582e16ad7456153b`: [47966626208](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47966626208) 18/18 success, 0 failed, 0 pending; [47966632167](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47966632167) 18/18 success, 0 failed, 0 pending. Health notification regressions and ZIP permission fix verified; new version observation acceptance pending.

- `68125459bd747e85acd5bff2479558cbc9f2a611`: [47967380750](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47967380750) 18/18 success, 0 failed, 0 pending; [47967388953](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47967388953) 18/18 success, 0 failed, 0 pending. New daily return comparison tests pending on next head.

- `91a8de50ec349a68e7eeef60f1337c08c7c5f74a`: Push [47967997473](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47967997473) and PR [47968007413](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47968007413) 18/18 each, 36/36 successful on PHP 8.0–8.5 and all three installation models. New inventory/channel policy audit regressions pending.

- `cf52c764b75b2af1307550be40192aa49b5f3cb8`: Push [47969002748](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47969002748) 0/18, PR [47969010765](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47969010765) 0/18. All 36 jobs failed MySQL integration step; sampled logs from all modes show price rule audit / free SaaS threshold audit assertions. MySQL JSON member order is not stable; compare exact named before/after values and types instead of associative array order. No assertion removed. Fixed dashboard fixture missing module id; added inbound policy audit regressions. New head pending.

- Full review of `cf52c76`: all 36 failure logs inspected; 24 personal/paid SaaS price-rule assertions and 12 free SaaS threshold assertions. Concurrent `c8cc537` corrects JSON-order-dependent assertions and adds inbound-policy audits; [47969910639](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47969910639) 6/18 success, 12 failed, 0 pending; [47969921991](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47969921991) 0/18 success, 12 failed, 6 pending. New failures in sampled personal/paid SaaS logs: warehouse policy fixture passes tenant 1 actor for tenant 2 at tests/mysql.php:815. Use tenant 2 fixture actor; authorization remains strict. New physical count audit regression checks pending.

- Concurrent `9f1cc2f0d8558771fd3c9d05b04dbd9042aa0675` includes corrected warehouse actor and physical count audit. [47970265563](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47970265563) 1/18 passed, 0 failed, 17 pending; [47970272165](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47970272165) 0/18 passed, 0 failed, 18 pending; [47969910639](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47969910639) 6/18 passed, 12 failed, 0 pending; [47969921991](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47969921991) 6/18 passed, 12 failed, 0 pending. New literal audit search and XLSX actor/rollback assertions pending.

- `9f1cc2f0d8558771fd3c9d05b04dbd9042aa0675`: Push [47970265563](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47970265563) and PR [47970272165](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47970272165) 36/36 passed.
- `de00440edddc961d8dd866e23fc0df660ed2504c`: Push [47970476748](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47970476748) and PR [47970483309](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47970483309) 36/36 passed, PHP 8.0–8.5 and three modes. Literal search and stock count/import audit verified. New adjustment/transfer/manual reservation field audit checks pending.

- `c1a68b7a3040ff8f8f733ee67ed20d1113c87223`: Push [47974746760](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47974746760) and PR [47974751825](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47974751825) 18/18 each, 36/36 passed on PHP 8.0–8.5 and three installation models. Manual adjustments/transfers/reservation audits verified. New timed reservation and damaged inventory audit regressions pending.

- `1b187f3d8a1eb985b30036b9f387908b5b7c774e`: Push [47975941024](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47975941024) and PR [47975946874](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47975946874) 18/18 each, 36/36 passed, PHP 8.0–8.5 and three installation models. Timed reservations and manual damaged stock audits verified. New return lifecycle/refund/receipt audit tests pending.

- `657c6e3f3bd3b93bf70d82a16a7991b55d9489ca`: Push [47977708511](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47977708511) and PR [47977714406](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47977714406) verified 18/18 each, 36/36 successful across PHP 8.0–8.5 and all three installation models. New order stage audit regressions pending on next head.

- `40e767d383d0201b34753eb7cf8e092c3aedfb4e`: Push [48032993112](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48032993112) last observed 4 successful, 12 failed, 2 running; PR [48033001174](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48033001174) 1 successful, 7 failed, 10 running. Sampled personal and SaaS logs show tests/mysql.php:859 using tenant 1 actor for tenant 2 order. Corrected fixture to use tenant 2 warehouse actor, preserving authorization and negative tests. New payment lifecycle tests pending.

- `176292217a404c563c95d0253c293a214dcfddf9`: Push [48033455762](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48033455762) and PR [48033467471](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48033467471) each 12/18 passed, 6/18 failed (24/36 total). All twelve logs verified identical paid SaaS failure at tests/mysql.php:134: platform administrator passed as tenant 1 payment actor. Corrected fixture to existing tenant 1 staff, retaining negative cross-tenant checks. Resource-scope implementation and new tests pending CI.

- `1f7a5fc9fd14df99102662a5329239cbe85db091`: Push [48042366079](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48042366079) 18/18 success; PR [48042375591](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48042375591) last observed {"success":18}. New combined scope and browser regressions pending.

- `8ecc1a197e654750e00f115c5b35754d22cfad5a`: Push [48043434305](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48043434305) 18/18 success, PR [48043442817](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48043442817) 18/18 success, total 36/36 verified. New scoped returns, bulk, local order, stock import, financial report and HTTP negative regressions pending.

- `9cf26e05caacf2c5278b7c1215e07a63fe0dc3b9`: Push [48086384426](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48086384426) 18/18 success, PR [48086399643](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48086399643) 18/18 success, total 36/36 verified. New cost-safe details, multi-line order, return reference permissions and warehouse action contract tests pending.

- `aad43d813fd15fdef02c36b193daa8e6f935f6db`: Push [48100193380](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48100193380) 18/18 success, PR [48100207492](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48100207492) 18/18 success, total 36/36 verified. Cost drafts, scoped catalog, central attributes and job authorization regressions pending.

- `89a4cc3620cc7f2a3d397b8b21b217ab9b5e4876`: Push [48118688272](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48118688272) 18/18 success, PR [48118700995](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48118700995) 18/18 success, total 36/36 verified. New login segregation, default denial, MFA and admin path tests pending.

- `6b51ead8ad21a69c057daca75e551255f28fa392`: Push [48121438575](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48121438575) 6 success / 12 failure; PR [48121449397](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48121449397) 6 success / 12 failure. Total 12/36 success, 24 failures (personal and paid SaaS across PHP 8.0–8.5); inspected job logs show the credential-bound session fixture lacked account_role. Updated fixture without weakening role check. New credential/MFA/session separation and staff invite/quota tests pending.

- `8b1b83769a001b521144cd02020f98c669ba6835`: Push [48124263541](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48124263541) 6 success / 12 failure, PR [48124277572](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48124277572) 6 success / 12 failure, total 12/36. Inspected personal/paid SaaS logs show notification preference fixture missing explicit inventory.read. Explicit persisted role added; prior default denial retained. New account identity migration, quota lock, invitation browser and existing regression CI pending.

- `a6e4b840a2e7d99adcc4176a674a5cff63e455c4`: Push [48126099062](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48126099062) 18/18 success, PR [48126115539](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48126115539) 18/18 success; total 36/36. Legacy migration suite includes preserved credentials, separated accounts, password-free directory, actor/profile continuity, foreign key retargeting, revoked legacy sessions, preserved MFA/recovery and idempotence. New dispatch/revocation tests pending CI.

- `5a3f837f6f3948f052c811622d7faf83c0b3c652`: Push [48128632000](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48128632000) 12 success/6 failure; PR [48128647406](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48128647406) 12 success/6 failure. Total 24/36 success, 12 failures (free SaaS, all PHP versions). Inspected log shows AuthorizedDispatch rejected reordered JSON manifest. Strict canonical comparison (object key order immaterial, list order and types preserved), current revision locking, entitlement locks and principal checks added. Session 1/14 new CI pending.

- `c3246a48b204b54ea900a511919c1ceb7aea04d3`: Push [48130697788](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48130697788) 18/18 success, PR [48130711183](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48130711183) 18/18 success; 36/36, session 1 verified. Session 2 adds exclusive stock allocation ledger, order reservation/pay/cancel/refund, protected stock mutations, allocated transfers, two-connection locking and HTTP fixture; new CI pending.

- `030d457c3fe95cd1151f8418ff1d0ea95f3c2451`: Push [48132663041](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48132663041) 18/18 success, PR [48132675164](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48132675164) 18/18 success, total 36/36; session 2 verified. Session 3 adds scoped catalog projection, hidden barcode rejection, cost-free imports, central attribute import/export, draft duplication and browser access tests. New CI pending.

- `d4f57d894e9a8933d41912ecf3efb1aec402436a`: Push [48134389760](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48134389760) 18/18 success, PR [48134403642](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48134403642) 18/18 success; 36/36, session 3 verified. Session 4 adds order request fingerprint, deadline enforcement, package/refund attribution, scope and financial mutation checks, concurrency and browser tests; new CI pending.

- `5515b27fd2e714c751fa5983c09ff6878260a968`: Push [48148100263](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48148100263) 6/18 success; PR [48148113759](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48148113759) 6/18 success. Total 12 success, 24 failure (personal/paid SaaS). Inspected logs reject archived product at mysql.php:1098. Regression now explicitly checks rejection and reactivates the fixture before reservation tests. Session 5 adds incoming archive and document exchange tests; verification pending. Paid SaaS purchase-only registration requirement recorded, no implementation claim.

- `e6dbe0ead7aaa5e371c41c26701055bca6f38dec`: Push [48152162003](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48152162003) 6/18; PR [48152174521](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48152174521) 6/18. 24 failures, personal/paid SaaS: mysql.php:1469 attempted partial shipment using uninstalled carrier (logs 147781849678, 147781850299). Regression explicitly denies uninstalled carrier, reinstalls signed fixture for remaining tests, then uninstalls. Added immutable carrier observation, estimate rejection, duplicate accounting protection and stale observation tests. New CI pending; sessions 4/5 not yet verified.

- Creation-time tariff snapshot and immutable estimate regression added; mutual exclusion of manual return invoice reference and queued provider return document implemented. New CI pending.

- `4c39b9e40a49154265343b0e3c687122854f636c`: Push [48161914808](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48161914808) 6/18; PR [48161928249](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48161928249) 6/18. 24 failures: mysql.php:387 expected cancellation after in_transit (logs 147816417971, 147816418375). Negative regression preserves dispatch safety. Shipping report expectations adjusted. New CI pending.

- Added authorized quote fixture, continuation grant/loop tests and immutable tracking event tests. Disabled invoice test account before uninstall to avoid stale paid-plan connection quota. New CI pending.

- `315b2c2d0d8d8b161fdd7ee0e2b1acd229ddf78c`: Push [48164088421](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48164088421) ve PR [48164099396](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48164099396) 18/18 each, 36/36 success. New return reconciliation and carrier delivery aggregate regressions await their own CI. No session acceptance implied.

- `070169569ada9973aeec6317bc71b31d2ed8e22f`: Push [48173462692](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48173462692), PR [48173477041](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48173477041). In progress at inspection; no final conclusion. Lifecycle lock, actual incoming worker pagination, and invalid cursor regression require new CI.

- `2fe21eff0da396b3ad15a06305bced0fc83712cc`: Push [48173966761](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48173966761) 17/18, one PHP 8.1 paid SaaS failure in API rate quota assertion at minute rollover; PR [48173977898](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48173977898) last observed 17 successful, one running. Injected a deterministic test clock and explicitly verify reset in next minute without changing production quota. New mapping and invoice candidate regressions pending.

- `601f29ee7a6187b884aa45dcdfcb6c4ced24af51`: Push [48175231926](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48175231926), PR [48175243494](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48175243494) started; final result not yet observed. Explicit carrier custody-to-delivery and import validation regressions await separate CI.

- `87e83455a60c8f08c2950564ff76caf76a538feb`: new transit-duration, import validation and terminal cancel UI regressions submitted. Shared 4–7 cross-module browser acceptance added for all three models to the next head; results must be verified independently.

- `601f29ee7a6187b884aa45dcdfcb6c4ced24af51`: Push [48175231926](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48175231926) 18/18 and PR [48175243494](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48175243494) 18/18, 36/36 passed. New shared acceptance code (51e65ef) requires separate verification; PHP 8.0 fixture spread corrected and inbound/settlement cases extended.

- `87e83455a60c8f08c2950564ff76caf76a538feb`: Push [48175753061](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48175753061) and PR [48175763514](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48175763514), 36/36 passed. Shared browser run 51e65ef first observed free SaaS strict locator ambiguity (invoice option vs archive cell), fixed on ce9ac66. Latest CI must pass with expanded shared tests and authorization changes.

- `ce9ac663c836ceda6cedfb5d5aaf8a97d8e473dc`: [Push 48176594778](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48176594778) 18/18, [PR 48176603551](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48176603551) 18/18; 36/36. Shared session 4–7 HTTP/browser acceptance, signed fixtures, import, order replay, settlement and invoice/shipping/returns passed. Explicit PASS log observed for all three models.
- `caeb1ef53a9a82d2fd3d57eae636313f813fd1bb`: [Push 48177129838](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48177129838) 18/18, [PR 48177148246](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48177148246) 18/18; 36/36 success, 0 failures, 0 pending. Full PHP 8.0–8.5 × personal/free SaaS/paid SaaS suite including shared session acceptance and final owner authorization/entitlement locking/document reconciliation changes. Sessions 1–7 Core scope accepted; sessions 8–15 planned. Live external providers and global visual/security/load acceptance remain separate. This evidence applies to the named code commit; subsequent documentation-only recording does not alter implementation.

- 126bbb21 documentation head: PR [48178712743](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48178712743) 18/18, Push [48178703895](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48178703895) last observed 17 successful/1 running; same implementation as verified caeb1ef. Session 8 new purchase and activation tests require separate CI.

- 126bbb21: [Push 48178703895](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48178703895) 18/18, [PR 48178712743](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48178712743) 18/18, 36/36 passed. Session 8 purchase code c9c6951 and subsequent lifecycle implementation require their own CI.

- c9c6951: [Push 48180180930](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48180180930) 18/18 and [PR 48180190368](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48180190368) 18/18; 36/36 success. Lifecycle code 4dafb8e and new HTTP acceptance must pass separately.

- 4dafb8e: [Push 48180767751](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48180767751) and [PR 48180778682](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48180778682) 18/18 each, 36/36 success. e9c7b8a adds the dedicated all-mode HTTP acceptance; its result and the new receipt reconciliation/resend hardening require separate verification.

- `e9c7b8aad3c562b5877cc6ac77ddd4442c34fd5e`: [Push 48181452585](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48181452585) 18/18, [PR 48181464453](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48181464453) 18/18, 36/36 passed. Explicit Session 8 HTTP acceptance PASS logs observed in all three modes.
- `1db2458be464f038a4e393c0bafeb58fa9bb2fbb`: [Push 48182030167](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48182030167) 18/18, [PR 48182039300](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48182039300) 18/18. Total 36/36, 0 failed, 0 pending. PHP 8.0–8.5 × personal, paid SaaS, free SaaS, including previous acceptance and new signed checkout, activation expiry/resend, conflict reconciliation, subscription lifecycle, API grace and mode isolation. Session 8 Core accepted. No live payment provider or production mail delivery claimed. Subsequent documentation-only commit is separately checked.

- Session 9 finance report implementation: fresh verification required. Previous 50bb917 documentation CI is checked independently.

- `50bb9179da52983e9031ecfad2c295f1b1da0c24`: [Push 48183242328](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48183242328) 18/18 and [PR 48183252426](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48183252426) 18/18 = 36/36. Session 9 historical fixtures and browser tests require their own matrix.

- Session 9 additional actual billing-writer acceptance, late-renewal split and spreadsheet numeric tests require separate CI verification.

- `f83b2776b1f6bc571f9165bddf8b44b07b40bd85`: [Push 48184667561](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48184667561) 18/18, [PR 48184679070](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48184679070) 18/18; 36/36 passed. Initial historical financial report implementation.
- `bc560a91acacc7216eb61a31b2949ee9548b4dde`: [Push 48184962466](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48184962466) 18/18, [PR 48184973049](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48184973049) 18/18; 36/36 passed. Deterministic financial acceptance and browser/filter/export authorization; explicit PASS logs observed in all three modes.
- `61a460dcbbcc6127bc98d2d66bc4e5fc0505a71e`: [Push 48185501008](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48185501008) 18/18, [PR 48185507592](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48185507592) 18/18; **36/36 passed, 0 failed, 0 pending**. PHP 8.0–8.5 × personal, free SaaS, paid SaaS. Historical finance acceptance, actual signed local checkout/activation/upgrade/prepaid downgrade writer-to-report tests, late renewal, export semantics and mode isolation passed. Prior session acceptance remains included. Session 9 Core accepted. No live payment-provider cash/refunds or statutory accounting claims. Subsequent documentation-only closure commit is separately checked.

- `5dc23c036006e27cdc6c5c3155d4539eadf10810`: [Push 48186815204](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48186815204) 18/18, [PR 48186829336](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48186829336) 18/18 = 36/36. Session 10 PDF implementation needs separate CI.

- Session 10 dashboard personalization and role-scoped charts added; current matrix pending.

- Session 10 notification visibility, pagination, unread and mail handoff hardening requires fresh acceptance.

- Session 10 shared three-mode dashboard/module chart/PDF/browser and notification mail regressions added. Verify the latest Push and PR matrix before acceptance.

- d96c16f old MySQL fixture failed because its purported owner did not belong to tenant 2 (which had no owner at that point). Test now uses an actual active owner of tenant 1 and explicitly rejects tenant 2, without weakening the new identity boundary. Recheck latest matrix.

- ca5fcbd free SaaS: session 10 DB acceptance and PDF text/page parsing passed; shared browser assertion after business operations failed because prior free-SaaS fixture intentionally selected only connection.health. Scenario explicitly opts into panel event types before marking all read. Production visibility remains preference-driven. Latest matrix required.

- Added platform-admin layout and mode-isolated collections chart, local captured MTA handoff test. New head requires 36/36.

- c825f27: SaaS legacy-upgrade acceptance detected that the historical fixture pre-applied 3.50.0-saas before the account-identity split. Recreate only the pre-3.40.0 schema and exercise every later migration through the real migration runner. Latest matrix pending.

## Session 10 — final acceptance

- `278d09dbad64b7a4a86cbf4056802e3baceaeabd`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48188402801) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48188415041) 18/18, 36/36.
- `8011fb43af053ce1f350f43853a437d64a900e80`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48188600372) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48188606925) 18/18, 36/36.
- `82f5e0971809d5bfa6636412fda4b838ac09612f`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48190190813) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48190199662) 18/18, 36/36; tenant dashboard, notification and PDF acceptance passed after correcting fixture identity and notification preferences.
- `7862bbf1a2d273277a200db004480b6034ab28a1`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48191310483) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48191318812) 18/18; **36/36 passed, 0 failed, 0 pending**. PHP 8.0–8.5 × personal, free SaaS, paid SaaS. All previous acceptance plus actual dashboard values and saved layout, platform-specific preference and mode boundaries, dynamic signed fixture module cards/charts, direct PDF extraction and authorization, notification pagination and per-user read/unread, delivery retries/authorization/ambiguous handoff and captured real local mail() transport acceptance, and complete legacy migration order passed. Prior failures in identity/preference test fixtures and historical migration preparation are corrected and covered. Live MTA delivery and live provider transactions were not tested. Session 10 Core accepted; documentation-only closure CI is checked separately.

## Session 11 — initial security fixes

- Session 10 closure `476b2a70234c5c08528dbb8fece1ca47f6bb2ec3`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48192752791) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48192763079) 18/18, 36/36 passed. Session 11 fixes are not yet accepted; fresh matrix and remaining contract/HTTP acceptance required.

- Session 11 additional signed CI-only adapter HTTP replay, invalid signature, freshness, disabled module and positive return/document/shipment acceptance plus separate webhook OpenAPI contracts and independent validator. New head requires 36/36 and any remaining gaps must be reviewed before closure.

- Session 11 read-time reauthorization, active-tenant token issuance, provider entitlement lock, all-mode catalog mutation and per-token quota/tenant isolation HTTP regressions added. New matrix must pass before session 11 closure.

- Fixed duplicate JavaScript fixture declaration and added positive stock count and unlinked category/brand deletion HTTP coverage; new CI required.

- `77696223c3e11a25471afa2dd267f02e522da004`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48205942338) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48205947293) 18/18 = 36/36 passed. `633d19a` browser failure observed in personal and free SaaS: signed fixture HTTP ingress got 404 instead of 401 because the CI adapter guard excluded cli-server; allow only bootstrapped CI CLI or cli-server, not direct HTTP access or production. Logs showed previous REST positive mutations and independent OpenAPI validation passed in sampled failed jobs. Recheck latest matrix before session acceptance.

## Session 11 — final implementation acceptance

- Earlier commits `633d19a` and `40a531e` failed signed fixture ingress because the test adapter excluded cli-server; `75c2a19` also had a duplicate JavaScript declaration. Both issues corrected and the complete suite rerun.
- `25111c7344b1aa5c6284a321bf2c308abb8e0e7b`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48206882426), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48206891389): **36/36 passed, 0 failed, 0 pending**. PHP 8.0–8.5 × personal, free SaaS, paid SaaS. Sampled completed job logs explicitly show all three OpenAPI 3.1 files validated and the session 11 REST API and signed fixture HTTP acceptance PASS in each installation model. The matrix includes the earlier sessions, token revocation and audit, scope denial, seeded rate-limit/Retry-After and isolation, tenant boundaries, positive fulfillment/return mutations, signed fixture invalid/stale/replayed/conflicting events and disabled integration rejection. Live provider signatures and external delivery were not tested. Session 11 defined Core scope accepted; documentation-only closure head is separately checked before session 12.

## Session 12 — initial privacy implementation

- Session 11 closure `0e001c5509f69c555608c3eaed45831451aa0cab`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48208928815) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48208936418) 18/18 = 36/36. Initial customer privacy service requires fresh CI and dedicated acceptance; session 12 remains open.

- Session 12 backup metadata Core version, restore FK integrity validation, incomplete restore maintenance guard, version display and exclusive migration CLI added. Full three-mode acceptance pending.

- Signed Core release workflow and controlled source replacement added, with encrypted pre-update backup, schema-gated rollback and persistent maintenance marker. Dedicated release/restore/privacy acceptance still required.

- Added independent order privacy export/redaction, note protection, self-account metadata export and subscription-independent owner privacy page. Dedicated tests and matrix pending.

- Added inactive staff pseudonymization, credential/session/recovery cleanup, owner confirmation with password/MFA and restore-time session/reset invalidation. Dedicated tests pending.

- `e901ec2` and `5608a9d`: each verified Push 18/18 + PR 18/18. Added dedicated session 12 release/restore/migration and privacy HTTP tests to all 18 matrix jobs per event. Full acceptance pending on the new head.

- `ba46eda` and `57c3810`: each verified Push 18/18 + PR 18/18. Added staff HTTP export denial, erased profile write regression and maintenance/CLI/release path hardening. Dedicated session 12 acceptance still pending.

## Session 12 — final implementation acceptance

- `4a54524d6646ce4e290a21101161af02acd21d6d`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48254940847) + [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48254952497) = **36/36 passed, 0 failed, 0 pending**. Six PHP runtimes (8.0–8.5), three installation models, both events. Sampled actual job logs explicitly show `PASS session 12 signed release, rollback, migrated update, encrypted restore, integrity and maintenance` and `PASS session 12 privacy export, guarded erasure and maintenance HTTP acceptance` in personal (PHP 8.0), free SaaS (PHP 8.5), paid SaaS (PHP 8.1). Dedicated acceptance includes invalid signing key rejection, pre-migration rollback, new-process migration, encrypted restore with session invalidation, nonempty-target rejection, database references, owner/customer/order/staff isolation and redaction, wrong password, financial preservation, staff denial and maintenance HTTP/API/webhook gating. Prior regressions also passed. No production deployment, legal compliance certification or real provider tests claimed. Operational retention, owner closure and post-restore reconciliation remain controlled human processes; see OPERATIONS.md. Session 12 defined Core scope accepted; documentation-only closure head must independently pass the entire matrix before session 13.

## Session 13 — quality and concurrency

- Session 12 closure `2e0fc2f4b00a3752f735bd050fce5d4928e12af1`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48262953510) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48262965434) 18/18 = 36/36. Added database-scoped worker and delivery leases, claim fencing, batched connection discovery and monotonic API minute windows. New CI and dedicated cross-process tests required.

- Session 13: restartable query indexes (3.54.0-core), date-bounded financial aggregate and SQL attribute pagination, route/method validation and stateless API/webhook entry, mandatory PHPStan level 0, PHPCS selected rules, ESLint and Stylelint added. Quality tool execution and performance/concurrency acceptance pending.

- First mandatory quality gate rejected PHPCS 3.11.3 due to Composer security advisory PKSA-rdkp-vv9z-mjkg. Updated the tool constraint without disabling advisory checks. Added concurrent independent process stock/payment/expiry/duplicate/quota/tenant and signed fixture worker race, cursor and index checks. Fresh matrix pending.

- Session 13 queue cursor/CAS claim, tenant-first dispatch locking and outbound reauthorization, malformed CSRF rejection and 64-request parallel HTTP security/load acceptance added. Fresh CI required.

- `8633c09`: 36/36 passed. `e4089f3` sampled PHP 8.0 job: PHPStan level 0 passed, PHPCS 3.13.6 installed successfully; PHPCS flagged PHP-supported short echo tags and two empty statements. Excluded only EchoFound from the short-tag rule and corrected both empty statements; pinned verified PHPCS version. Full CI and new acceptance still pending.

- Session 13 transaction-bound audit comparisons extended to connection, webhook, token and staff activity; current entitlement checks for connection changes, API last-used write throttling. New CI required.

- `4203f78` sampled CI: PHPStan, PHPCS and OpenAPI passed; installer failed with PDO 2014 after the index migration SELECT sentinel. Replaced it with non-result-producing DO. Added >100 dependency-blocked queue regression, secret-safe audit assertion and parallel login throttling test. Full CI pending.

- `ff4c855`: örnek başarısız PHP 8.5 işlerinde PHPCS `curl_close()` deprecation tespit etti; PHPStan temiz. PHP 8.0+ CurlHandle nesnesini `unset` ile serbest bırakan düzeltme yapıldı; tam matris yeniden doğrulanacak. Önceki migration PDO 2014 düzeltmesi başarılı 8.0/8.1/8.4 CI işlerinde kurulum ve testlerden geçti.

## Session 13 — verified implementation acceptance

Implementation commit `01504c477086e352792190df9edf7986876f0310`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48267239344) and [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48267248630), **36/36 successful, zero failures or pending jobs**, six PHP versions (8.0–8.5) × three installation models × two events. The mandatory PHPStan level 0, PHPCS selected rules, ESLint, Stylelint, PHP/JS syntax, OpenAPI, prior regressions, and new session 13 checks passed. No security advisory checks were disabled. PHP 8.5 cURL deprecation fixed.

| PHP 8.5 Push job | Process race/index suite | Signed fixture worker race | Parallel HTTP (64 requests) | P95 | Elapsed |
|---|---|---|---|---:|---:|
| [Personal](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48267239344/job/148175678706) | PASS (1.52 s) | PASS | PASS | 59 ms | 236 ms |
| [Free SaaS](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48267239344/job/148175678485) | PASS (1.50 s) | PASS | PASS | 57 ms | 232 ms |
| [Paid SaaS](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48267239344/job/148175678447) | PASS (2.11 s) | PASS | PASS | 75 ms | 340 ms |

Verified test scope: 16 concurrent reservation attempts against 10 units, 20 payment attempts against 10 orders, idempotent order reference, expiry/payment and manual release races, 160 requests against 120 quota, foreign tenant denial, database worker/delivery leases, 101 dependency-blocked jobs, 215 attribute cursor rows and repeatable index migration/EXPLAIN. HTTP tests cover parallel authenticated reads, scope denial, malformed route and CSRF, method validation, session-free API and login throttling. Bounded CI load is not a production benchmark; independent security audit, actual deployment/edge hardening and real providers remain outside this acceptance. The documentation closure commit must independently pass 36/36 before session 14. No merge or provider development.

## Session 14 — public SaaS site

- Session 13 closure `bbb9ab9ce8b409433314b33e70936db11218093e`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48277268491) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48277277894) 18/18, 36/36 verified. Added SaaS-only site storage and mode-specific CMS/navigation, shared premium Bootstrap site shell and authoritative paid plan presentation. New acceptance pending.

- Session 14 dynamic hero/pricing presentation and plan visibility with server-side new purchase gate. Fresh CI required.

- `d8c279f` 36/36 verified. Session 14 checkout period UI and independent validation, improved form labels, accessibility and shared CSS. Fresh CI required.

- Session 14 browser acceptance added in all three matrix modes, after existing purchase/subscription suite, including actual CMS form interaction, XSS sanitation, optimistic revisions, role and mode isolation, public plan visibility, responsive menu and pricing. Fresh matrix pending.

- `da8d1f0`: 36/36 verified. `d8f2f5d`: personal acceptance jobs passed; sampled paid/free SaaS jobs reached mobile menu check after successful CMS draft/publish/SEO/XSS checks but Playwright waitForFunction required eval, blocked by the existing CSP. Changed test to locator visibility/class waits, did not weaken CSP. Extended home and footer CRUD and mobile admin checks; fresh CI pending.

## Session 14 — verified implementation acceptance

Implementation/test commit `57a0135761958b5f1b585529a8200492e48e0097`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48282897913) and [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48282907926), **36/36 successful, zero failures and zero pending jobs**. PHP 8.0–8.5 × three models × two events. Mandatory quality gates and previous regressions remain green. The intermediate mobile test failure was Playwright's waitForFunction eval blocked by strict CSP; locator waits corrected the test without weakening CSP.

| PHP 8.5 Push job | Session 8 regression | Session 14 browser acceptance |
|---|---|---|
| [Personal](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48282897913/job/148229857453) | PASS | PASS: schema, routes, forms, menu isolation |
| [Free SaaS](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48282897913/job/148229857097) | PASS | PASS: CMS, draft/publish, SEO, menus, role/mode separation, responsive |
| [Paid SaaS](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48282897913/job/148229857371) | PASS: checkout, activation, proration, lifecycle, grace | PASS: CMS, draft/publish, SEO, menus, role/mode separation, responsive |

Verified: SaaS-only schema, platform role/MFA entry, owner and guest denial, actual draft form, draft preview, publishing, HTML/XSS sanitation, SEO metadata, home update/protection, header ordering, footer CRUD/enablement, optimistic revisions, mode switch isolation, hidden/inactive/zero-price package exclusion, new intent denial for hidden package, annual/monthly price and selection, no prepayment account, closed free registration, responsive viewport widths 360/768/1440 and mobile management overflow checks. Live payment/mail providers and subjective final visual review are not claimed; session 15 is the comprehensive final screen/mode acceptance. Documentation-only closure must independently pass all 36 jobs before starting session 15. No merge or provider development.

## Session 15 — start and screen audit implementation

- Session 14 closure `c3e2c09ec1e41cc1b5d25df29dceae771dec3845`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48284691845) and [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48284700544), verified **36/36**, zero failed or pending. Individual job results inspected across PHP 8.0–8.5 × three installation models.
- Added repeated field ID regression, platform error navigation, keyboard skip link, active navigation marker, shared mobile wrapping and authorized menu/public screen audit at 360/768/1440. PHP 8.5 fixture screenshots and JSON diagnostics are uploaded for review. New implementation CI pending; no release acceptance or comprehensive human visual review yet. Existing functional, security, tenant and role regression suites remain mandatory.

- Session 15 additional finding: cost-authorized read-only catalog staff could see product edit forms although server permissions rejected mutation. Added read-only projection view, non-editable attribute display and three-mode browser checks for no content mutation form, visible authorized cost and direct POST 403. Extended owner/staff product detail audit and corrected the deleted CMS page expectation to 404. New CI required.

- First screen-audit commit `c12e4b5`: sample [PHP 8.4 personal job](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48434845020/job/148770777995) passed owner 28 routes/84 viewports, staff 3/9 and guest 5/15. Sample [PHP 8.1 free SaaS job](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48434845020/job/148770777855) and [paid SaaS job](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48434845020/job/148770777997) passed authenticated screen audits, then failed because an intentionally deleted CMS fixture was wrongly expected to return 200 instead of 404. Fixed in `f731583`; full fresh matrix is necessary.
- Added isolated uninstalled wizard browser checks across all three choices, invalid setup key and malformed setup data tests, scalar login input rejection and 503 maintenance screen viewport check with Retry-After. This does not perform a second actual installation; existing MySQL installation matrix remains mandatory. Current head CI pending.

- Visual audit of intermediate PHP 8.5 paid SaaS [artifact 16349701786](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48435178879/artifacts/16349701786) from `f731583`: inspected JSON across 204 viewport checks (68 route entries); no document overflow, duplicate IDs or broken label targets. Reviewed mobile/desktop screenshot samples; found mobile table column compression and wrapped logout button despite the overflow pass. Added shared table minimum width within responsive scroll wrappers, non-wrapping topbar buttons and responsive subtitle/email visibility. New mandatory screen checks for cramped mobile tables, button wrapping and invalid ID/label targets. Current implementation requires fresh 36/36 CI and screenshot recheck; no final release acceptance claimed.

- Verified `38bca0f17ed6cda8ce2345b124ea0ad8a2eda9a4`: Push 48435647825 18/18 and PR 48435657114 18/18 passed. `8e659d817a65bb312765e48c8986ab0475d41403`: Push 48436395197 and PR 48436410642 both 0/18, all 36 failed at Browser and HTTP acceptance. Sample jobs 148776234879 (personal), 148776234533 (paid SaaS), 148776234907 (free SaaS) show orders mobile overflow; personal screenshot JSON artifact 16348444534 confirms 732px at 360px and 970px at 768px. Existing HTTP acceptance passed before screen audit. Applied bounded positioned responsive table wrappers with inline-size/paint containment to contain wide content locally; added actual horizontal scrolling check and root-overflow element diagnostics. Existing strict checks not relaxed. Fresh CI and visual verification pending.

- `410f868aef3506da73bf2e95b5dc03d916686c9a` Push 48438967673 completed 18/18; PR 48438977790 still in progress when audited. Downloaded PHP 8.5 artifacts 16350118420 (personal: 141 checks), 16351425749 (free SaaS: 201), 16351695493 (paid SaaS: 216). All 558 JSON checks have zero root overflow, duplicate IDs, missing label targets, cramped tables, unscrollable tables or topbar wrapping diagnostics. Visual samples across the three models showed unreadably narrow order numeric controls/labels at 768px despite successful overflow checks, and split audit timestamps. Reflow order line using responsive Bootstrap columns, collapse sidebar through tablet breakpoint, keep audit timestamp intact. Add mandatory >=80px visible order numeric controls and default collapsed sidebar at <=991px. Fresh CI and visual samples required; no release acceptance yet.

## Live feedback follow-up — 1.0.1

PR #1 head 72d607524e2f943efe68ab1caf013d293b473b4e passed Push 48439926827 and PR 48439933136 36/36. Merged main 62e9c5da6fad1333d4e705a8fa364554f6348c33 passed Push 48440936156 18/18. User reported live order layout, short home, question-mark Turkish text and mobile header gutters. Added layout improvements and explicit UTF-8 response and SaaS text column charset, restartable seed refresh of revision=1 only, editable richer home sections and browser tests for 320/360/768 header spacing and Turkish text/schema. Existing edited rows retained. Fresh CI and deployed browser verification pending. Live site was not accessible for independent inspection.

- PR #2 initial `e27deceb` runs 48446180308 and 48446189416: observed failures in Session 12 signed release acceptance, `Release must advance the version` (job 148810288823). Fixture target was hard-coded to 1.0.1, equal to new source version. Derive strictly greater patch target from current release, preserving all existing assertions. Fresh CI pending.

## Premium UI Refresh 1/5

Stacked on PR #2 correction 4e15f8694b9df5a61890f21f52a6667d4268f555 while its CI runs. Shared visual tokens and layout consolidated, native collapsible menu groups and local SVG icons, role context, first-login MFA onboarding (same server-side enforcement and recovery flow). Added browser assertions for menu toggle and icon presence; existing authorization route inventory unchanged. PR #3 CI, screenshot review and remaining session acceptance pending. No provider module development.

- PR #2 correction 4e15f869: Push 48447003353 failed screen audit (jobs 148813170281, 148813170812, 360px orders overflow 831). Restored previously verified order table markup and original bounded responsive wrapper, removed new minimum widths and action layout overrides. Preserved strict diagnostics; fresh verification pending.

- Premium 1/5 local QR support added for enrollment, pinned MIT vendor source 83b7e8fe3fddd3b0368dbafd6ce56995bd25e3c8, no third-party QR request; manual fallback. Browser scenario adds disposable platform admin in SaaS CI fixtures, verifies mandatory onboarding, locally generated data GIF, real TOTP, recovery code and restored navigation, mobile overflow and no external request. CI pending. PR #2 remains a prerequisite for retargeting PR #3 to main.

## Premium UI 1/5 acceptance and 2/5 start

- Exact head `652098b32aea709ac8d8a20b389cf34102515cb0`: Push 48448329043 18/18, PR 48448335303 18/18; all 36 passed. Push artifacts personal 16356941712, SaaS 16355769639, free SaaS 16355624386. Actual 16 SaaS PNGs manually sampled at 360/1440: owner dashboard/catalog/orders, all three fixture integration routes, platform/staff dashboards. Shared shell accepted, screen-specific composition in subsequent sessions; not every screenshot manually inspected.
- Session 2: workspace presentation, list-first product/order, integration overview, status and finance cards; added browser checks for catalog ordering and status. Additional screens and new 36/36 pending.

- Premium 2/5 continuation: shared company workspace screens extended to warehouses, returns, scoped stock, staff/company/notifications and detail pages. Added integration type/anchor assertions for all three existing fixture modules. Fresh CI and screenshot acceptance pending; no claim of full acceptance.

- Session 2 visual follow-up: prior head b425199 passed Push 48454181595 18/18; sampled SaaS artifact 16357249039 (16 desktop captures) and identified the bulk catalog import taking priority over records and remaining generic category/brand/customer screens. Updated ordering and workspace presentation, added browser assertions; dff42bd was still running at review. New head acceptance pending; no claims of full visual review yet.

- Premium 2/5 d320ef2 Push 48455260455 18/18. Artifacts: 16359865318 (paid), 16357964107 (free), 16357554287 (personal). Reviewed owner/staff audit JSON: 120+123+114=357 checks, no flagged overflow/table/label/navigation failures; examined all 119 desktop viewport screenshots as contact sheets plus 17 mobile screenshots (paid/free). Manual review identified 360px order heading readability (owner-saas-06-360.png). Fixed order-specific sizing and heading wrapping without changing actions or authorization; added strict DOM checks for header wrapping. New head CI/visual acceptance pending.

- a45c7d9 Push 48456845858 / PR 48456852817: observed Browser and HTTP acceptance failures at 360px for owner orders in all modes; logs 148846992659 (free SaaS: 736px), 148846992439 (paid SaaS: 759px), 148846992692 (personal: 759px), 148847017186 (free SaaS PR: 736px). Replaced expanded order-table minimum width and nonwrapping data-cell rules with the previously accepted minimum, bounded scroll containment, and wrapping data cells. Retained header readability assertion, existing overflow assertion, authorization and operations. Fresh CI pending; no acceptance claim.

- 1202dd4 Push 48457376138: observed 360px orders overflow 575px in personal and free SaaS (148848787115, 148848787364). Inspected actual failed a45c7d9 screenshot owner-saas-06-360.png from artifact 16360490026: readable headings but table extends past panel. Replaced combined class scroll styling with explicitly viewport-bounded data-order-scroll region, separate 48rem table width, keyboard access and extra scroll viewport assertion. Isolated Chromium layout fixture (not the full application) passed 320/360/768px, with document widths 320/360/768 and scroll viewport widths 252/292/700, all headings single-line. Full CI and real screenshots pending.

## Premium UI 2/5 — verified implementation acceptance

- Exact implementation SHA `a3415fa82d30f17021dea2a10c889635cd5ebd7d`: [Push 48458087873](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48458087873) 18/18 and [PR 48458093776](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48458093776) 18/18, all 36 jobs successful, PHP 8.0–8.5 × three models × two events. No failed jobs.
- Downloaded exact SHA Push artifacts [personal 16360566000](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48458087873/artifacts/16360566000), [paid SaaS 16360196451](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48458087873/artifacts/16360196451), [free SaaS 16360054182](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48458087873/artifacts/16360054182). Examined owner/staff JSON: 114, 120, 123 checks respectively (357 total; 119 route entries); zero root overflow, scroll failure, narrow order input, navigation, cramped table, oversized order scroll, wrapped order headings, duplicate ID or missing label diagnostics. Each owner orders screen has document widths 360, 768, 1440 matching the viewport. Actual paid SaaS 360/768, personal 360 and free SaaS 360/768 order screenshots visually reviewed; readable headings and bounded scroll region confirmed. Other visual samples were reviewed on the preceding implementation as recorded above, not every final screenshot manually examined. No provider/live deployment claim.
- This commit is documentation only; tested application and tests unchanged. Its own CI remains to be confirmed before session 3 transition.

## Premium UI 3/5 — implementation start

- Session 2 closing documentation SHA `7018ebaee6422894a4fe34bad6e90f0e1fc94e07`: Push 48459231651 and PR 48459239362 both 18/18 (36/36). Initial platform workspace views and report-derived chart introduced; functional and screenshot validation pending. No provider development or main merge.

- Premium 3/5 extended to all existing platform menu screens plus read-only platform system health. Added browser coverage of workspace intros for 17 paid/13 free platform routes, real monthly report bar count, free-mode paid shortcut exclusion and non-platform health denial. Existing mode switch, financial, MFA and role regressions retained. Current head must pass full Push/PR matrix; actual screenshot review pending.

- `2d70f802aa2d0aed5ef0fdfdd61a1b17fa3578d4` Push 48559364380 18/18. Downloaded platform artifacts 16412152713/16412517254; 90 platform JSON viewport checks (51 paid, 39 free), zero recorded diagnostics. Manually viewed paid desktop 17 and mobile 16 viewport captures and free mobile 8 captures. Narrow mobile status labels and irregular firm row alignment motivated final responsive/localization refinements; no final visual acceptance claimed. Subsequent head must pass 36/36.


- Exact SHA `3a526e937586b4cb636746d6be4d142671f20777`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48560829092) 18/18 and [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48560842412) 18/18 individually confirmed. Downloaded exact Push artifacts [personal 16414110132](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48560829092/artifacts/16414110132), [free SaaS 16413258365](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48560829092/artifacts/16413258365), [paid SaaS 16414375170](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48560829092/artifacts/16414375170). All JSON records: 141+204+219=564, including 42 free and 54 paid platform viewport checks (including intentional 404 routes); zero existing diagnostics or root overflow. All 32 platform 360px viewport captures inspected as contact sheets, plus paid/free desktop and paid tablet samples. Full-size `platform-saas-free-00-1440.png` shows the installed-module metric overflowing its panel vertically and obscuring the dashboard preferences; horizontal overflow assertions did not catch this. The shared metric helper now explicitly permits natural height for standalone module and finance summary metrics, while grid metrics keep equal heights. Added mandatory platform metric containment/sibling overlap checks at all three viewport widths. Fresh 36/36 and corrected screenshot review required. No final acceptance or main merge.


## Premium UI 3/5 — verified implementation acceptance

Exact implementation SHA `1dd66397e3e74a3fb44cc8778039f358c67ff0ce`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48585077472) 18/18, [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48585095045) 18/18; all 36 individual jobs verified successful. Exact Push artifacts: [personal 16424965456](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48585077472/artifacts/16424965456), [free 16424856185](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48585077472/artifacts/16424856185), [paid 16424890137](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48585077472/artifacts/16424890137). Parsed all JSON records: personal 141, free 204, paid 219; 564 total, 96 platform including intentional 404s. Every record contains the new overflowingPlatformMetrics field; zero vertical metric, root overflow, scroll, order input, navigation, topbar, cramped table, platform state, order heading, duplicate ID or missing-label diagnostics. Full-size free dashboard captures at 360/768/1440 and paid dashboard at 1440 visually checked; the previously observed overlap is fixed. Other route visual evidence is from preceding implementation as documented; not all final PNGs manually reviewed. Existing three-mode functional gates passed. No live deployment/provider claim. This documentation-only closure must independently pass 36/36 before starting session 4.


## Premium UI 4/5 — corporate SaaS site implementation

Session 3 documentation closure `26dcd370d0225e209afe76ed0f8fb501a94edc38` verified Push 48587704365 18/18 and PR 48587721646 18/18, all 36 individual jobs successful. Added SaaS-only marketing schema, editorial sections and brand mapping/upload service, public media mode/visibility gate and public presentation. Extended session 14 browser/state tests for personal schema and media denial, twelve sections, three integration categories, explicit uninstalled states, editable text, sanitized script, revision conflict and other-mode denial. Fresh CI, upload/state lifecycle coverage, actual default panel imagery and visual acceptance pending. No acceptance claim.

- `4eba0be7a324bea3fae906d3357aa7a294438e09`: [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48604151550) 0/18 and [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48604164646) 0/18, all 36 failed at ESLint/Stylelint gate. Sample job 149358286592 reports duplicate `.site-shell` and `.site-hero` selectors only; consolidated original declarations and removed duplicates without changing the gate. Small upload input/empty option hardening included. Fresh matrix and browser evidence pending.

- After duplicate CSS correction, observed `16b6124` Push 48619393330 at 17/18, PR 48619410609 at 2/18, no failures at observation. Added comprehensive HTTP multipart marketing media lifecycle and mode denial, explicit actual registry-state fixture, full section screenshot evidence across 360/768/1440 and isolated paid fixture preview capture. New head CI pending; no claim of 4/5 acceptance or default image publication.

- `818c9b115035b932e2426d419d30625702ce8c0d`: Push 48620528469 18/18 + PR 48620543985 18/18, all 36 jobs individually verified. Downloaded personal 16440656592, free 16441092827 and paid 16442050324; 141/204/219 JSON viewport records, zero existing diagnostics; 72 section captures present across both SaaS modes. Inspected paid desktop marketing sample and all three full-size fixture source JPEGs. Catalogue and order controls/headings split at 1280px; new targeted CSS and actual text-line browser assertion at that width. Seeded three genuine historical fixture images using complete sequential base64 transport from exact paid job 149417221781; migration only updates untouched sections, new tests require three JPEG responses on both SaaS audiences. Corrected source images and full visual review pending, not an acceptance claim. Default official brand media not yet supplied; brand upload and true state lifecycle verified by previous matrix. No main merge.

- `842d2b1ede0aa59a5025ddf31cc32f159dced0ca`: Push 48623651306 / PR 48623667930 showed SaaS installation failures. Logs from jobs 149428397313 (paid PHP 8.5) and 149428397408 (free PHP 8.5) both show PDO SQLSTATE HY000 2014 in Migrations::apply at schema version insertion after `SELECT 1`. Replaced only the marker with `DO 0` (no result set); no weakened tests or global PDO workaround. Fresh CI and corrected screenshot evidence pending.

- Exact `dce1d2615834696c8aa5cca031216edec2396c43`: Push 48624285078 18/18, PR 48624300178 18/18. Artifacts personal 16444293893 (141), free 16445321915 (204), paid 16443874142 (219), total 564 route viewport measurements, zero recorded diagnostics; 36 marketing sections per SaaS audience. Inspected three actual source JPEGs and paid desktop section contact sheet; 1280px product/order mid-word break issue resolved. Updated repository images using sequential log capture from job 149430648355 and exact matching artifact Git hashes. Ten shipping PNGs copied with matching source blob hashes; provenance in db/seed-media/README.md. Added 10 public PNG response checks per SaaS model and migration preserving administrator changes. Fresh matrix and final visual acceptance pending; marketplace and invoice logos not supplied. No claim of official brand-kit authorization or live provider integration.

- `3dd633fcf3651b7bd551277bf8ca1995fa9ad72c`: Push 48628721640 18/18, PR 48628733027 last observed 17/18 and one in progress. Three downloaded archives 16447680564/16447960472/16447635662 contain 141/204/219 viewport records, zero diagnostics, 72 marketing-section images. Paid 1440px section contact sheets reviewed: all ten shipping graphics render; dashboard example is intentionally missing after destructive media test, while catalogue/orders render. Moved capture before edits/removal and decode all visible section media. Added 15 source-hash-matched assets and HTTP checks, migration preserves edited records. Three invoice logos inaccessible due to DNS/network limitations; two favicon-only sources disclosed. No full visual acceptance or 36/36 claim for new head.

- Exact `29bea64ce183276a1f5fbf744c6c53b0b681d252`: Push 48630818194 18/18, PR 48630831986 18/18, individually verified. Artifacts personal 16450075018 (141), free 16447732178 (204), paid 16447602232 (219); 564 JSON viewport records, zero diagnostics. Viewed all 72 initial marketing section screenshots in twelve six-section contact sheets at 360/768/1440 for both audiences. Actual three example panel images render, paid prices are test fixture records and not hardcoded, free membership remains separate, no obvious clipping in these sheets. Three missing invoice logos and two favicon-only graphics remain; several square/padded brand assets render small. Local curl to nilvera.com failed DNS and direct IdeaSoft image download failed. Temporary evidence-only workflow for five named URLs, permissions empty, capped HTTPS downloads and raster MIME gate; no runtime dependency and no new acceptance assertion. Remove temporary workflow after collecting artifacts; fresh CI required. No claim of 4/5 completion.

- Brand evidence run 48634773419 / artifact 16450992273 delivered five candidates. Four accepted; generic Turkcell digital business artwork rejected on manual visual review. Run 48635622025 / job 149471061653 / artifact 16451210171 delivered four trimmed/resized source images and true e-Şirket wordmark cropped from provider documentation. All five opened and visually verified; independent local Git object hashes match reconstructed CI log bytes; original and PNG SHA-256 values recorded in db/seed-media/README.md. Migration 3.62 updates only empty untouched records or exact original favicon bytes, tests require 28 seeded images and exact five HTTP image digests in both SaaS modes. Temporary evidence workflow removed. Prior 29bea64 36/36 and 72 visual section checks remain valid for prior head only. New implementation matrix and fresh screen review pending. No 4/5 closing acceptance yet.


## Premium UI 4/5 — closing acceptance evidence

Implementation head `62d4c1ec505076fee3ae4b9dc85b352e1e3118b2`: [Push 48636247054](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48636247054) 18/18 and [PR 48636260037](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48636260037) 18/18, all 36 individual jobs successful across PHP 8.0–8.5 and personal/paid SaaS/free SaaS. Exact Push artifacts: personal 16452032182 (141 route/viewport records), paid 16452176881 (219), free 16451236664 (204); all 564 records parsed, no recorded DOM/layout diagnostics, expected denial and maintenance statuses retained. All 72 default marketing-section captures (12 sections × 3 widths × 2 audiences) reviewed through contact sheets; both paid and free use 28 sourced brand graphics (8 marketplace, 10 shipping, 10 invoice) and three real synthetic-fixture panel images. Personal login/dashboard/installer samples at 360/768/1440 reviewed; no public marketing screenshots in personal archive. Remaining source-artwork limitations: small/padded marks, NES legacy mark, Turkcell wordmark cropped from official product documentation; no trademark permission or live-provider connectivity asserted. Paid fixture prices are test records. No deployment, provider implementation or main merge. Closing documentation head requires its own 36/36 confirmation before transition to 5/5.

Review method: all 72 individual section images represented in 12 six-section contact sheets; representative nine personal login, owner dashboard and installer images across all three widths; full-size earlier 1280px operational preview regression verified by browser. No claim of manually inspecting every one of the 564 PNG files. Both SaaS PHP 8.5 jobs completed including screen capture and image decode; all 28 HTTP image checks and five exact SHA-256 checks are part of the passing matrix. Public-media mode/audience/visibility denial, malformed upload rejection, editing/removal, revision conflict, dependency states, registration/purchase isolation covered by existing browser acceptance. All 28 final seed files exist and the temporary acquisition workflow is absent. No failure to repair in this matrix. Closing commit itself needs separate fresh matrix confirmation; 5/5 general acceptance is gated on that result.


## Premium UI 5/5 — initial general audit

`1a8488c8e86befd9a974af4b4bb409465ebac6f6` Push 48638668682 and PR 48638679567 each 18/18 (36/36 exact jobs). All three current artifact JSON sets parsed: personal 16452488655 141, free 16451547716 204, paid 16453236161 219; statuses 516 HTTP 200, 30 expected 404, 9 expected 403, 9 expected 503, zero reported structural/overflow/scroll/label/metric diagnostics. 72 default marketing PNGs present. Reviewed paid 360/768/1440 and free 360/768/1440 role-sample contact sheets; full 1440 screenshot `staff-saas-04-1440.png` demonstrates split `Güncelle` and `Sil` buttons on brands. Existing read-only viewer fixture grants catalog.read, cost.read and dashboard.read, not catalog.write; brand/category GET views still rendered write controls though TenantController enforces write permissions on POST. Corrected both views and added no-mutation-form and direct 403 regression tests plus mandatory actual text-line/containment geometry check for writable record actions at all audit widths. No weakened test gates. Fresh CI/screenshot review required; not final acceptance.


## Premium UI 5/5 — final implementation evidence and closure gate

Implementation head `b3520294f3ece6e8c227bdb020cde532c11d15b3`: [Push 48641048069](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48641048069) 18/18 and [PR 48641060762](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48641060762) 18/18, all 36 individual jobs successful on PHP 8.0–8.5 × personal/free SaaS/paid SaaS × Push/PR. Exact Push screen artifacts: personal 16452898126 (141 route/viewport records), free SaaS 16452808323 (204), paid SaaS 16453053212 (219). The preceding final-audit review recorded 564 automated layout records with zero diagnostics including the added record-action text geometry check, 639 image files passing file-integrity inspection (564 route captures, 72 marketing-section captures and three panel previews), and visual review of 36 targeted brand/category captures across three modes, three widths (360/768/1440) and owner/read-only staff. Writable controls remain available and readable; read-only records expose no mutation forms or creation controls, and direct unauthorized POSTs are rejected (403) in the passing browser suite. Prior exact-head visual evidence and its limitations remain recorded above. No claim of individually inspecting all 639 images.

Acceptance scope: all 18 unique PHP/mode combinations independently successful on both Push and PR, including mandatory lint/static analysis, frontend quality gates, architecture/unit and MySQL/HTTP/browser acceptance, installation and screen-audit checks. Previous sessions' regression and manual sampling evidence remains in this file. Final targeted visual review and automated checks found no remaining recorded defect after the brand/category fixes. No assertion of exhaustive manual visual inspection or independent security certification. No live credentials, provider tests or production deployment. Existing source-artwork limitations and trademark authorization caveat remain applicable. This closing update changes only FEATURES.md and TEST-RESULTS.md; the closing commit's exact-head Push and PR results are the final acceptance gate. A later successful 36/36 verification of this unchanged head closes 5/5 without requiring a further documentation-only commit. PR remains open; main merge and provider development not authorized.


## Extended provider module contracts (in progress)

Implemented: bounded 160 custom actions, 60 pages and consistent staff scope limits; typed textarea, enum, multi-select and bounded structured JSON rows with server validation and shared Bootstrap form rendering. Existing scalar contracts retained. Unit assertions added; exact-head CI pending. Secure file exchange, media publication, webhook ingestion, reconciliation and remaining provider contract gaps are not yet accepted. Main merge excluded.


Provider file exchange implementation: declared JPEG/PNG/PDF upload fields, bounded 2 MiB aggregate, authenticated PHP upload and signature/MIME checks; encrypted job payloads opened only after dispatch authorization; completed custom actions can return declared PDF/ZPL/image artifacts, encrypted at rest, owner-only tenant/active-connection download, 30-day expiry. New migration 3.63.0-core. CI and actual HTTP acceptance pending; no claim of complete file lifecycle (failed-job retention and delegated download remain open).


Provider media and webhook refresh: explicit manifest opt-in; trusted deployment HTTPS origin via KODPAZAR_PUBLIC_BASE_URL, signed seven-day product-image URLs bound to tenant/connection/image, active product/listing/entitlement checks, no private image paths for opted-in modules. Core-generated callback URL is exposed only to opted-in adapter context. Verified webhook receipt triggers deduplicated import_orders job; the existing import policies and order identity/stock safety rules remain authoritative. Unit assertions added; actual provider fetch, concurrent webhook, panel and CI acceptance pending. Split/cancel lineage and remaining finance contracts not complete.


Financial comparison infrastructure: every normalized settlement import now compares provider expected/receipt amounts with the tenant/connection paid-order net (integer minor units), persists a scoped comparison snapshot and shows unmatched/expected/partial/matched/review in the existing owner workspace. Returns, fee differences and inconsistent receipt sums require review; comparison never itself confirms a payout/refund or changes stock. Existing explicit settlement application remains separate. Migration 3.64.0-core; five unit assertions. Automatic pagination budget raised to 500 with manual continuation retained at limit, cycle rejection remains. CI pending. Full financial transaction/fee reconciliation, split order lineage, provider attribute extensions, invoice re-delivery and complete live validation are still open.


Core 1.0.2 candidate: extended module HTTP acceptance added to existing matrix (signed fixture package; invalid/forged upload rejection; encrypted upload lifecycle; verified ZPL download; finance discrepancy; duplicate webhook refresh without duplicate order). No provider calls. Adapter contract: webhook_event may return refresh_orders=true and an optional validated order_cursor; receipt and current entitlements required. Uploads are encrypted, delivered as action_files only during authorized execution, and erased after completion/resolution or review retention. Provider-media permits only active listing states or in-progress republish. Exact-head 36/36 still pending. Other gaps in Trendyol report remain open; this is not final acceptance.

Static review: corrected quoting of new SQL statements, allowed artifact MIME values are strictly scalar, settlement checks cascade with deleted jobs, and signed manifest size budget increased to 256 KiB for expanded action schemas. No CI success claimed for the candidate.

### Provider catalog field contract (Core 1.0.2 candidate)
- Implemented: manifest-declared typed product and variant fields, per-tenant/product/connection persistence, owner-only forms, entitlement checks, validation before publishing and update. Supports separate list/sale price and multi-select provider attributes by declaration; does not overwrite central fields. Migration 3.65.0-core.
- Unit assertions added; final CI and real provider validation pending. Dynamic category-driven schemas, provider order split/cancellation, payment metadata, invoice reversal and complete warehouse/carrier mapping remain outside this verified scope.

### Provider order observations (Core 1.0.2 candidate)
- Added bounded, validated order-level payment method, sales channel, discount breakdown and package lineage snapshots; duplicate/cyclic package identifiers rejected and active package totals compared by SKU. Changed package allocation, cancelled children or inconsistent totals block automatic application/synchronization and require review. No automatic split, refund, or stock reversal is claimed. Migration 3.66.0-core; unit assertions added. Review resolution UI, immutable snapshot history, invoice reversal, full remote warehouse/carrier mapping and provider-specific acceptance remain open. Final CI pending.

- Safety follow-up: missing subsequent package metadata marks prior observations for review; pending review is displayed in inbound UI and its apply control is hidden. Reserved file payload field names rejected. Exact-head CI not yet verified.

### Invoice transfer correction (in progress)
Added reserved marketplace `withdraw_invoice_delivery` operation. Explicit owner confirmation and reason; binds to last completed delivery job and provider reference; requires confirmed withdrawal identity before changing transfer state to withdrawn. A new delivery then becomes eligible without deleting or recreating the archived fiscal document. Job-level results retain transfer reference; existing pending status query supported. Requires provider opt-in and exact-head HTTP/CI acceptance. No statutory invoice cancellation or live provider test claimed.

### Provider logistics mapping (in progress)
Added owner-managed warehouse and active shipping-account mappings scoped to the marketplace connection. Reject cross-tenant local IDs and conflicting remote warehouse/carrier IDs; prevent removal of a mapped warehouse; expose only active logistics mappings to opted-in provider context. Mapping is metadata, not permission to perform a physical stock transfer. Exact-head CI and provider label replacement acceptance pending.

### Provider package review (in progress)
- Owner-only review form with current snapshot job precondition, explicit verification reference, audit hash, complete package allocation checks and order identity/line/discount/state validation. Missing metadata, cancelled packages and mismatched payment state cannot be acknowledged as consistent. No stock or payment changes on review; normal separate apply remains required. Real partial cancellation/refund resolution and immutable full snapshot history still open. Exact-head CI pending.

### Dynamic category schema contract (implementation; acceptance pending)
Opt-in marketplace category discovery can return a bounded typed product/variant schema. Core resolves it by tenant, connection and mapped local category, combines with static fields without collisions, renders owner-only forms, rejects stale schema hashes and validates required and selected values before publication. Existing modules retain static fields. Unit assertions added; HTTP acceptance and exact-head CI pending.

### Paid partial cancellation and provider refund safeguards (implementation, CI pending)
Normalized cancellation claims tie provider package, SKU, quantity and payment refund reference to original order allocation. An explicit owner confirmation on the current snapshot, paid-order identity check and unshipped/no-open-return checks are required. Existing OrderReturns ledger performs the single atomic stock restoration and refund accounting; replay returns the existing resolution, changed claim fails. Provider-linked physical returns require matching confirmed remote refund amount and reference at completion. Migration 3.67.0-core. Unit tests added. Unpaid partial reservation adjustments, shipped/ambiguous partial cancellations, provider events with missing evidence remain blocked for separate review. HTTP acceptance and CI pending.

### Financial and cancellation replay hardening (acceptance pending)
Net reconciliation includes recorded refunds and can compare a balanced provider gross/refund/fee/shipping/withholding breakdown. Contradictory receipt totals are blocked; a difference requires the current remote payload hash and explicit owner-confirmed payment-document evidence, audited without exposing the reference. Replayed settlements cannot omit or change prior receipt identities. A previously reconciled cancellation claim must remain unchanged in later snapshots; provider-linked return completion checks order, SKU, quantity, amount and refund reference. No independent bank verification, automatic fiscal document cancellation, or unverified payout/refund execution claimed.

### Extended contract browser regression
Added signed fixture dynamic schema discovery, stale and forged category field rejection, changed schema revalidation and payload check; paid order with two units then one cancelled package, wrong reference/stale snapshot/unconfirmed request rejection, one stock restoration on valid confirmation and repeated import/confirmation idempotency; settlement evidence and stale hash rejection. Tests run in the unchanged PHP 8.0–8.5 × three-mode Push/PR matrix. Exact-head results pending. This does not cover unpaid partial quantity mutation, shipped cancellation or live provider/bank operations; these remain explicit review paths.


### Provider contract CI repair and delivered return reconciliation
Exact predecessor d016998ae8c04262525bfa74f2be1185ff9e054b: Push 48722269205 {"failure":12,"success":6}; PR 48722274246 {"success":6,"failure":12} at inspection. Personal/paid SaaS MySQL acceptance failed because the prior fixture declared a settled 18.00 expected amount with receipts totaling 17.50. The new strict financial rule correctly rejected it. No guard or CI requirement was removed. Updated MySQL fixture tests contradiction denial, proof required for local net discrepancy, stale hash rejection, valid owner evidence and receipt idempotency. Added unit tests for ambiguous cancellation package ancestry and duplicate identities, plus MySQL regression for matching a delivered cancellation to a completed provider-linked physical return without duplicate stock/refund mutation. These new tests have not yet been verified on the final head; prior CI results do not transfer. Unpaid partial reservation handling, remaining ambiguous package paths, immutable history and full contract acceptance remain open. Main merge excluded.


### Unpaid reservation revision and provider observation history — acceptance pending
Predecessor 0a76a1a8466e4ca1f2c152254abc39b731b6955f exact CI: Push 48723104016 6/18, PR 48723109150 6/18; 12/36 passed, 24/36 failed in personal/paid MySQL suite. Logs at jobs 149774044265 and 149774044444 show the delivered cancellation regression attempted to use the previously uninstalled carrier fixture. Restored the signed carrier fixture for that regression only, wrapped test data in a rolled-back transaction, and restored disabled/uninstalled carrier state afterward. No test requirement removed. Added migration 3.68, normalized observation history, stale job guard, owner-confirmed unpaid quantity revision, payment review and explicit provider reservation deadline. Unit and signed-adapter browser regressions exercise validation, wrong/stale evidence, duplicate confirmation, reduced quantity/discount/stock reservation, subsequent payment and one-time expiry. Exact-head results pending; tests added do not constitute successful execution. Full SKU deletion, ambiguous packages, DBA-proof immutability, and remaining provider contract acceptance are not complete. No live provider or bank operation, main merge or deployment.


### Multi-line reservation, SQL observation guards and carrier custody acceptance — pending
Predecessor a7291555fa3fc2581effdc98e80dbce9df493fe9: Push 48771552812 and PR 48771560215 each exposed 18 queued jobs on repeated inspection (36 queued, 0 completed, 0 failures); no completed result or new failure log was available. Prior head success is not inferred. Added normalization/plan unit cases, browser fixture with repeated same-price SKU and full removal of a second SKU, exact reservation and no physical stock movement assertions, replay and direct SQL UPDATE/DELETE denial. Migrations 3.69/3.70 install observation DML guards and carrier custody holds. Existing signed carrier MySQL regression now exercises in-transit hold, wrong carrier evidence denial, idempotency, denied receipt/finalization before verified carrier return, then physical refund linkage without additional stock/refund. Backup now validates the known triggers and restores them from trusted Core definitions rather than arbitrary archived SQL. These acceptance scenarios were added but not yet verified on the closing head. Remaining limitations: mixed-price/VAT repeated SKU ambiguity, multi-package physical-return attribution, partial quantity within one carrier shipment, privileged DBA DDL, comprehensive provider contract audit and live provider acceptance. No main merge or deployment.


### Financial term groups and exact package receipt reconciliation — acceptance pending
Exact predecessor 201c310dac59ed0352f7655d427db3b551965510: Push 48773456608 and PR 48773466775 still each showed 18 queued jobs during repeated inspection. No completed results or new failure logs available; previous successful jobs cannot be credited to this head. Added explicit retained price/VAT group validation, owner display, unit evidence rejection, and signed-adapter browser verification of the retained 21.00/10% VAT line and revised 20.00 total. Migrations 3.71 and 3.72 support exact custody/return links and cumulative carrier package capacity. MySQL acceptance now covers separate partial claims, over-capacity denial, another delivered package not authorizing an in-transit receipt, three exact physical return links and duplicate refund protection; backup regression checks restored observation identities/hashes and known guards. Tests are committed, not reported as passed until CI runs. Remaining review-only cases include ambiguous paid-order duplicate SKU, a single claim spanning multiple packages, legacy unlinked receipts and non-provider returns requiring attribution, plus full contract/security and live-provider acceptance. No merge or deployment.


### CI queue investigation and paid return reconciliation (acceptance pending)
Exact predecessor 4d80abc8ca67dabc78ad0855dbb4c0113b2e91d4: Push 48782344460 and PR 48782356200 each have 18 queued jobs without steps or logs. Repository Actions API reported 85 queued workflow runs, including many intermediate commits, and 5 in-progress runs in the count (details unavailable). Core checks workflow 444188813 is active and uses ubuntu-24.04 hosted runners. No runner/billing administration or cancellation action exposed; exact queue cause beyond backlog not verified. No completed new failures to fix. This change is published as one atomic branch commit rather than triggering CI on intermediate file changes. Added 3.73, explicit financial line terms, exact multi-package claim allocation and owner-evidenced legacy completed-return linking. Unit and MySQL tests committed, including no duplicate stock/refund on replay. No claim of successful execution; full 36/36, security/backup/browser checks remain pending. No main merge/deployment.


### CI migration blocker and event-scoped concurrency (acceptance pending)
Exact predecessor c55b425140af37bac58163491da875d1ac039b38: Push 48783583457 and PR 48783591790 both initially had 18 queued jobs. Branch backlog declined from 84 to 17 queued workflows, one in progress (883d3047). Intermediate 522049fe PR 48781820751 had 18 failures in all three install modes; logs 149971925881 (personal), 149971926427 (free SaaS), 149972098237 (paid SaaS, later intermediate) and 149971345394 show SQLSTATE HY000/2014 at Migrations::apply schema version insertion after PHP-backed SELECT 1 sentinel. Skip exact no-op sentinel, preserve actual DDL and all CI gates. Added repeat migration/guard checks to both MySQL and free SaaS suites and strict observation normalization regression. Separate event/ref concurrency prevents subsequent superseded matrix backlog; preexisting ungrouped runs cannot be cancelled with the connected actions. Added receipt evidence and fee validation and replay correction. New full-head verification pending; no tests reported passed on closing head, no main merge.


### Queue drain and atomic multi-line cancellation (acceptance pending)
Predecessor 47a5c525bd046c807985d7c805bf03820ffdcce3: Push 48802508867 and PR 48802518742 both 18 queued; branch backlog decreased from 84 to 17 to 7 queued workflows. The event/ref concurrency configuration is present and both events have distinct runs; superseded cancellation behavior is not yet observed. Completed intermediate runs 48782302926 and 48782211059 each failed 18/18 in all modes; sampled logs show PDO HY000/2014 before the 47a5c525 sentinel correction, so no new exact-head failure is established. Migration 3.74 and atomic multi-line unshipped allocation, historical zero-delivered direct-refund linking, and associated unit/MySQL regression tests are added in one commit. Dispatched multi-line allocation, cross-financial-group claim support, historical ambiguous coverage and remaining full provider contract acceptance remain open. No 36/36 or test execution claimed; main unchanged.


### f695a938 exact-head CI and explicit mixed/physical refund parts
Predecessor f695a938a57f540a6d2c8e82509672f30eb9e1e5: Push 48805536318 18/18 success, PR 48805546945 17/18 success (35/36). Job 150054794479 PHP 8.3 paid SaaS failed Session 10 because packages.microsoft.com returned HTTP 403 to apt-get update; pdftotext unavailable, exit 127. No application assertion failure in that step was reported. Scoped apt to signed Ubuntu sources with retries and explicit tool presence; all PDF assertions and 36 matrix jobs preserved. Added explicit mixed financial part normalization, unique references, exact physical return linkage and no-repeat tests. New tests not yet executed on closing commit. Full contract acceptance still pending, including ambiguous historical receipts and pre-receipt multi-line custody allocation. No merge/deployment.


### d421dc6d full CI and exact return package evidence
Exact predecessor d421dc6d26e64c935f33537d23d90bce17d354fb: Push 48813818097 18/18 and PR 48813828621 18/18 completed success (36/36). All six PHP versions and three installation modes retained. No failed job to fix. Migration 3.75 adds return-level carrier evidence and package allocations, capacity checks, current signed evidence validation and historical owner linkage. Unit and MySQL cases added for two financial lines and four carrier packages, one in-transit denial, legacy receipt binding, exact replay and no extra stock/refund. These new changes are not yet certified by CI; prior 36/36 is not carried over. Remaining review-only cases include ambiguous historic receipts, existing overlapping custody, rejected allocation release, partially completed batches and full contract/live-provider acceptance. No main merge/deployment.


### 9e8045e9 CI inspection and released package capacity
Predecessor 9e8045e97e1adf93be7fc31c0da5229f1a4aea89: initial inspection Push 48816692794 18 in progress, PR 48816702115 2 in progress and 16 queued. No failed jobs available at inspection. Last completed verified baseline d421dc6d was 36/36; do not attribute that result to later commits. Added status-scoped released capacity, distinct-reference coexistence, per-line never-shipped guard and partial batch reconciliation; MySQL regression scenarios committed, not yet certified. Legacy ambiguous receipt attribution, unresolved legacy holds, mixed outstanding dispatched parts, and complete security/browser/backup and provider-contract acceptance remain open. Main unchanged.

- Added compatibility regression: existing two-package hold accepts identical new-format evidence without a duplicate allocation; a distinct third carrier parcel can be processed through the new ledger. Not yet executed.

- Subsequent predecessor inspection before publishing: Push 18/18 successful, PR 11/18 successful and 7 in progress (29/36, zero failures so far). Added assertions for over-capacity rollback and non-reuse of the rejected request's financial reference.

- Added direct refund bypass denial for a previously rejected package reference.

- Final predecessor verification before publishing: exact 9e8045e97e1adf93be7fc31c0da5229f1a4aea89 Push 48816692794 18/18 and PR 48816702115 18/18 succeeded (36/36, zero failures). All predecessor jobs finished before updating the branch. New commit requires its own complete matrix.


### 5a277b60 syntax failure and central catalog foundation
Exact head 5a277b60f13497d2e44cdd680f5741e7df201b6c: Push 48818603154 and PR 48818617198 completed 0/18 each; all 36 stopped at PHP lint. Job 150100985021 reports an extra closing square bracket in tests/mysql.php line 1000. Corrected in 98dca60599a7538fd886450d18c9658cfc68b9ff; its exact-head runs 48826247749 and 48826255812 were in progress/queued at inspection. Added additive global catalog schema and migration smoke assertions in the subsequent commit. No real taxonomy imported, no provider mappings verified, no tenant mutation paths changed yet; no execution or 36/36 claimed. Main remains unchanged.


### d8ab1b83 exact CI and pinned taxonomy importer
Exact d8ab1b838ec172303bfa8af4adbe90d2580baa9d: Push 48826554177 6/18 success, PR 48826568616 6/18 success; 12/36 total. All free SaaS jobs passed; personal/paid SaaS stopped at MySQL multi-carrier compatibility. Jobs 150129426248 and 150129426259 show ChannelRecordApply line 32 strict comparison failure after JSON persistence. Normalize both package lists to canonical structure without relaxing exact references/quantities. Added pinned 2026-08 Turkish distribution initial-import CLI, downloader, parent/attribute/value validation, atomic release activation and fixture tests. New tests and full upstream import not run here; no claim of 36/36. Existing tenant catalog permissions and provider mappings still require integration. Main unchanged.

### b900cd8c exact CI and upstream acceptance setup
Exact b900cd8c7c8365d9fc7c8e799a30023ef56c256f: Push 48830137169 and PR 48830149693 both 0/18, all 36 stopped at PHP lint; job 150141988727 shows unmatched bracket in tests/mysql.php line 26. Replaced nested literal with explicitly named fixture rows. Added isolated real upstream import acceptance to existing 8.4 personal jobs, platform global catalog browse and candidate registration. Actual full release not downloaded in this environment (DNS unavailable); CI is required to verify. No verified mappings, no tenant mutation enforcement or product migration yet. Main unchanged.

### a48806e2 exact CI and product classification bridge
Exact a48806e2945b0e4ba26ccf9ca029acf9ef993575: Push 48831603396 18/18 success, PR 48831615270 18/18 success (36/36). Real Turkish upstream import jobs 150147191797 and 150147243822 both completed success and logged 14606 categories, 8240 attributes and 74820 value records. Isolated DB only; no deployment. Added 3.77 additive product classification, tenant-scoped leaf and value selection, legacy identity preservation, product copy integration and negative fixture checks. New commit not yet executed; no 36/36 carry-over. No live verified provider IDs. Remaining: central variant attributes, creation/REST/bulk/inbound transitions, legacy mutation restrictions and migration, approved mappings, provider contract/security acceptance. Main unchanged.

### 8d2093d5 exact CI and Unicode search / product creation
Exact 8d2093d5ab42d6463f5971793fb79adee22deaf4: Push 48838812707 6/18 success, PR 48838824464 6/18 success, 12/36 total. Paid SaaS and personal MySQL jobs 150172813179 and 150172813279 failed with SQLSTATE 3988 at GlobalProductCatalog::read on Turkish search against ASCII source key. Both platform and product search now explicitly compare source keys as utf8mb4_bin. Added Unicode and source-ID regression, atomic invalid-category creation rollback, optional central classification via product creation UI, REST product creation/update and CSV/XLSX optional final column. New head not yet tested; no carry-over of 36/36. Legacy mutations, variants and provider mappings remain open. Main unchanged.

- Added 3.78 central variant selection relation, platform rule mutation with refusal to reinterpret existing values, product UI and MySQL tenant/selection guards. Tests not run yet. Existing JSON variant representations are not replaced; full variant creation/generation/publication and API/import migration remain open.

### dfed916d CI observation and central variant workflows
At inspection Push 48874683854 and PR 48874698014 were still running/queued; 4/36 successes observed, no completed failures, no final verdict. Added bounded transactional generation and replay tests, REST and central variant import/export support. No execution claim for new head. Main unchanged.

- Later exact-head observation for dfed916d: Push 18/18, PR 3/18 successful, 15 ongoing, no failures seen. Added 3.79 platform-controlled legacy mutation guard, tested by dedicated fixture with policy temporarily enabled. Default remains unlocked pending full migration and provider contract acceptance; no claim of enforced production cutover. No deployment or merge.

- Added exact full-path matcher and preview regression, maintenance-gated operator migration/candidate CLI; no live provider data, no automatic approval. Existing CI not rerun on new head yet.

Final exact-head confirmation for dfed916d119218c61495dd96518c06e83f55d037: Push 48874683854 completed success 18/18; PR 48874698014 completed success 18/18; 36/36, no failures. This verifies the previous Unicode correction only and does not carry over to the new combined changes. Central taxonomy transition lock is not activated; legacy attribute/value reconciliation and real provider publication mapping acceptance are open.

### 399859d1 exact CI and legacy value reconciliation
Exact 399859d1c128b95d9d604b99898d3b69ba8e03b4: Push 48876341395 success 18/18; PR 48876351255 success 18/18; 36/36. Added additive per-product legacy attribute and variant reconciliation, conflict reports and fixture tests. New head not yet tested. No live migration or verified provider data.

- Added explicit opt-in central publication contract, operator-reviewed metadata approval/revocation, candidate/stale rejection and cross-store fixture translation. Queue and dispatch revalidate. No real provider credentials or metadata; fixture evidence is not API validation. New CI pending.

- Added one-way maintenance-gated cutover readiness/activation, legacy variation write guards, shared catalog API reads and locked UI restrictions. No live cutover performed. Remaining real-data and inbound/product acceptance must be completed before marking Core ready. New CI pending; main unchanged.

- Added personal-owner central management route with SaaS rejection, exact candidate identity binding in approval CLI, new variant form correction and cutover refusal fixture. Latest combined commit requires its own 36 CI runs.

### 8aba63a3 follow-up
Push 48958010475 and PR 48958015141 still running on inspection: 4 successes, no completed failures, 32 pending. Added brand relation, explicit reviewed metadata mapping, publication and negative tenant fixture. New head requires exact CI.

- Later exact-head observation: 8aba63a3 Push 18/18, PR 2/18, 16 running, no failures. Added reverse mapping and reject-unmapped-value fixture, central inbound bridge; full new CI and actual provider adapter still pending.

- Added isolated positive cutover activation to real upstream import CI test, central brand UI/REST and copy support. This is a new test, not yet executed. No production activation, no real API data. Prior CI latest observed 27/36 success, 9 pending; exact final head needs all 36 jobs.

Final exact-head confirmation for 8aba63a394bff5d3b61683e2c2a1ccfb89ae4aeb: Push 48958010475 18/18 success; PR 48958015141 18/18 success; 36/36. This verifies the previous commit, not the new combined brand/inbound/cutover changes. Real provider metadata and live API unavailable; no production cutover or merge. End-to-end new inbound adapter dispatch and complete locked-mode acceptance remain required.

### f3b92062 follow-up acceptance
Exact head Push 48958882228 and PR 48958887253 initially in progress; both real upstream import/isolated cutover steps reported success in job metadata; logs temporarily unavailable (BlobNotFound). At later observation 17/36 successful, 19 running, no failures. Added locked inbound transaction fixture, brand/legacy generator restrictions, REST negative tests and unique reverse category mapping guard. New head must run its own matrix. No live API or production cutover.

- Exact f3b92062 upstream logs: Push job 150583212346 and PR job 150583227144 both recorded 14606 categories, 8240 attributes, 74820 values and isolated_cutover_activated=true. Exact f3b92062f94d2275786afddf88487e0c4fac9555 final: Push 48958882228 18/18, PR 48958887253 18/18, 36/36 success. New fixture executes inbound staging and automatic policy, not real provider transport. New guards and tests require fresh CI. No production lock activation, no live provider verification, no main merge.

### bc82d67b exact-head verification and next acceptance increment
Verified exact predecessor bc82d67b1065bf47f193801271a0d437ea283df5: Push https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48959683040 18/18; PR https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48959687052 18/18. Both PHP 8.4 personal logs (150585753355 and 150585766693) record 14606 categories, 8240 attributes, 74820 values, isolated_cutover_activated=true, automatic central inbound policy, replay and pending mapping error success. All 36 matrix jobs completed successfully. Previous pending statements are historical. Added cursor-resumable legacy category preview/apply, exact central brand revocation and same-identity reapproval, forward/reverse denial and identity preservation regression, free-SaaS locked catalog API/mapping/create negatives. New tests have not yet been run; new exact head requires 36/36. No real provider metadata/transport, production migration, manual screenshot acceptance or comprehensive new Core closure claimed. No main merge or deployment.

### Central catalog request acceptance increment
Observed 83b956bdca884b45c97db4077b1d68ed34e64b57 PR 48989150993 18/18 success; Push 48989146016 at inspection 2/18 success, 16 running, no failed jobs. Added SaaS-only request migration, owner/platform role and active identity checks, tenant-scoped list, pending replay dedup and bounded daily request count; review cannot create taxonomy or approve publication. Free-SaaS DB cases and browser owner/personal/staff negatives added; new tests unexecuted at commit time. Real provider/production and manual screenshot review remain open.

### 1ade24b2 exact-head acceptance and locked catalog follow-up
Exact head 1ade24b29c77f64ec0d4d4f61bc85e7db237fe2c: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48989860827), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48989867336), 36/36. Sampled jobs 150681745396, 150681745486, 150681745539: real upstream isolated activation (14606 categories, 8240 attributes, 74820 values), brand revoke, legacy cursor, inbound replay, free SaaS request owner/admin and negative REST, multi-package and financial HTTP acceptance. Downloaded Push PHP 8.5 screenshot ZIPs 16624170165 personal (147 PNG), 16624120725 paid (273 PNG, 3 JPG), 16623208916 free (258 PNG). Parsed 594 JSON viewport records at 360/768/1440, no horizontal document overflow, selected icon/table/asset checks clear. Manually reviewed 26 representative desktop/mobile screenshots (catalog management/request, product and return screens), no evident clipped primary controls. Not every screenshot manually reviewed; old screenshots show unlocked legacy UI, not production or new locked view.
Added bounded central browse, invalid persisted optional selection cutover denial, central product export/import IDs, no legacy variant export fallback under lock, real second-tenant and rate-limit/revoked owner tests, XLSX rollback and locked-browser assertions/screens. New tests unexecuted at commit time; exact new head requires 36/36 and fresh visual inspection. Real provider and production acceptance remain open.

### 3c705b80 exact-head and additive catalog release follow-up
Exact head 3c705b8084c488d104e21a90c34e38b4dfe8f84a: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48991815437), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/48991821424). Sampled PHP 8.5 logs 150687896101, 150687896147, 150687896237: inactive optional selection blocks cutover, retained evidence, XLSX category and brand / invalid brand rollback, locked REST, request rate limit, revoked owner, multi-package replay, partial cancellation and financial evidence HTTP. Downloaded exact Push archives personal 16623453700 (156 PNG), paid 16623973948 (282 PNG), free 16624028655 (267 PNG). Manually reviewed all 27 new locked category/brand/attribute images at 360/768/1440; viewport records show no overflow. Paid/personal fixture populated; free fixture empty. This is not real production or whole screenshot archive acceptance.
Added locked central name/#ID product filtering with tenant/resource isolation, populated browser fixtures, additive-only reviewed version upgrade and preview hash, immutable existing identity tests and negative plan checks. New tests pending exact head CI; real new upstream release, destructive upgrade, provider and production verification not executed.

### aa9c9126 exact-head evidence and worker isolation increment
Exact head aa9c9126eb107f5523da28d424ef3dd8693e87b1: Push 48999877263 18/18, PR 48999881531 18/18. PHP 8.5 jobs 150713791643, 150713791765, 150713791676 show additive taxonomy preview/approval rejection/identity preservation/replay (personal/paid), central filter tenant/resource isolation, historic direct refund and package reconciliation without new refund or stock, all three populated locked browser suites (4 routes x 3 widths each), financial HTTP acceptance. Downloaded artifacts 16627985770 personal 159 PNG, 16628170264 paid 285 PNG, 16627641944 free 270 PNG. Reviewed 36 locked browser images (not all 714), mobile filters lengthy but usable, no evident horizontal page overflow; fixture only.
Added central worker payload projection and dispatch assertion, legacy validation bypass only for explicit central publication, strict bulk price IDs and duplicate brand reconciliation. Added projection, negative dispatch and real worker stock fixture checks. New head CI pending. Destructive taxonomy migration and real provider/production data reconciliation remain open.

### Reviewed central category mapping reapproval increment
At inspection exact predecessor 6a13cad30e2cde3fce01666e0542981a36b1f974 Push 49002737046: 18 running; PR 49002743692: 2 running, 16 queued; no failures observed, no final acceptance. New screenshot artifacts unavailable at inspection. Added 3.82.0-core mapping history and stale-only exact prior evidence reapproval, atomic archive/replace, rollback negative tests, forward/reverse new values and retired value rejection. Tests not yet executed for the new commit. Real provider metadata and historical production reconciliation remain separate.

### Reapproval CI correction and predecessor evidence
6a13cad30e2cde3fce01666e0542981a36b1f974 finished 15/18 Push and 2/18 PR successfully; remaining 19 jobs cancelled after supersession, not failures or acceptance. Push PHP 8.5 paid job 150723065270 passed central projection, dispatch rejection, real worker stock isolation, bulk ID and stock/price fixtures, historical refund and package reconciliation. Downloaded exact predecessor screenshot artifacts 16628298799 (159 PNG personal), 16629510341 (285 PNG paid), 16629301452 (195 PNG free, cancelled run partial); manually reviewed 36 locked catalog screenshots, not entire archives.
84381659c92de01fd68982f39a2e61a15e29681a Push 49003153838 showed 12 failing personal/paid jobs in the new archive-equality assertion. Sampled 150724494120 and 150724494411: incorrect prior evidence denial and invalid reapproval rollback passed; full archived evidence assertion failed. Correction uses recursive canonical object member ordering with exact scalar types and array ordering, compares every category/attribute/value field (MySQL JSON normalizes object key order); no acceptance bypass or runtime migration change. Correction head CI remains pending.

### Exact head acceptance and central dispatch follow-up
53a8fefaa49f9303aa8c37ca1f85cfe7bad06174: Push 49003426514 18/18, PR 49003431515 18/18. Sample PHP 8.5 jobs 150725399916 and 150725400105 passed prior evidence rejection, invalid reapproval rollback, full archive equality, updated forward/reverse translation, retired mapping denial, explicit brand reapproval, real central stock isolation, historical direct/multi-package reconciliation. All three PHP 8.5 jobs passed locked 4-route/12-viewport and financial HTTP acceptance. Downloaded exact Push artifacts 16628828379 personal 159 PNG, 16628424717 paid 285 PNG, 16629282236 free 270 PNG; manually inspected 36 central locked screenshots at 360/768/1440. Product filters extend below viewport on mobile, no evident horizontal page overflow. Test fixtures, not production.
New shared-lock external listing identity recheck, nested sync field stripping and signed fixture worker tests for publication/price, stale identity rejection before adapter invocation and retained historical JSON. New tests await exact-head CI. Actual provider access, real production historical reconciliation and destructive taxonomy migration are still open.

### Exact head 5e4b4c66 and reviewed taxonomy label increment
5e4b4c66b22e8f367270e0fece3b98674720b7e5: Push 49005153833 18/18, PR 49005159084 18/18. PHP 8.5 personal 150730889259 and paid 150730889308 passed real worker stock/price/publication isolation, second authorized store, stale external identity denial, historical variant JSON preservation, mapping reapproval/archive and historical refund/package reconciliation. Free 150730889209 and both other models passed 4-route/12-viewport locked browser and financial HTTP acceptance. Downloaded Push artifacts 16630087168 personal 159 PNG, 16629453939 paid 285 PNG, 16629787010 free 270 PNG; manually reviewed 36 locked screens at 360/768/1440, no evident horizontal overflow, long mobile filters. Not production.
Added direct dependency sample and explicit unused leaf reviewed label correction with historical labels and approved plan digest, default removal rejection and stable ID tests. New head pending CI; remaining reference-bearing semantic migration and actual production reconciliation are not accepted.

### 2026-12-12 — PR #8 continuation / exact head 104ea10a
- Exact predecessor `104ea10a0d71a343276fd651eb9b475418518b7c`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49008832392), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49008836876). Push PHP 8.5 personal 150742772947 and paid 150742772557 logs sampled: default label change blocked, removal rejected, incorrect digest rejected, additive identity/provenance and replay verified, reviewed label history preserved, historical package reconciliation no new refund/stock, 4-route/12-viewport locked browser pass. Three PHP 8.5 Push job step summaries confirm browser/HTTP, quality, security/load and screen evidence steps succeeded. Screen artifact IDs: personal 16630854534, paid 16632270091, free 16631478422; artifacts listed but not manually inspected in this session. Pinned full upstream import step skipped in these three sampled jobs; no new production/provider verification.
- New increment rejects duplicate trimmed exact sibling labels for reviewed leaf corrections in incoming taxonomy (including newly added siblings). Added MySQL regression for duplicate label, stale mapping dependency, and post-preview mapping insertion invalidating approval with no release/history/name mutation. Existing fixture still exercises successful apply. New exact-head 36/36 and negative test logs pending; no claims of execution yet. Production lock remains unchanged; referenced semantic migration, real-data reconciliation/restore, provider evidence and manual visual acceptance remain open. PR #8 stays draft; no PR #9, Hub, merge or deploy.

### 2026-12-12 — user-directed scope cleanup
Exact predecessor d96db8caa1f25c3690e68dc2eb8e0414128b2e01: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49020011481), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49020015782). Prior upgrade-related results are historical only; the user explicitly excluded following future Shopify taxonomy releases. Removed dedicated upgrade/impact services, four CLI modes, upgrade-only tests and fresh-install label-history DDL. Retained a no-op migration marker for existing draft schema version compatibility, without deleting existing DB data. Pinned initial import, digest/replay and source-version rejection, local catalog, mappings, tenant/worker/financial safeguards remain. Added focused assertions for rejection of other source versions without mutation and no fresh-install label-history table. New exact-head CI pending; no new production/visual/provider acceptance claimed. No additional scope, no PR #9, no merge/deploy/activation.

### Local central definition management / 2026-12-12
Predecessor e31a2b1e: Push 49021009013 18/18; PR 49021012923 9/18 at inspection, remainder running. Added local-only category/attribute/value creation and attachment under existing central management role, DB rollback fixture assertions and personal HTTP/visual coverage plus SaaS owner POST denial. No new schema, provider, pricing or Hub implementation; new head acceptance pending. Existing production cutover remains disabled; do not claim final Core closure.


### 2026-12-13 — exact-head acceptance and local definition guard
Exact predecessor `6efff62dfc9e752a3cc451b900044af017ac172a`: [Push 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49021952006), [PR 18/18](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49021955599), all 36 jobs completed successfully; no failure, cancellation or pending job. PHP 8.4 personal logs 150785439262 and 150785450217 record 14606 categories, 8240 attributes, 74820 values and isolated_cutover_activated=true. PHP 8.5 personal/paid logs 150785439351 and 150785439267 show local definition tests; all three Push PHP 8.5 jobs passed browser/HTTP, security/load and locked catalog 4-route/12-viewport checks. Screenshot archive IDs personal 16637840028, paid 16636942390, free 16637875069 were listed, not manually inspected. New change rejects an inactive category-attribute attachment rather than reporting misleading success; active duplicate remains idempotent. Adds MySQL duplicate attribute/value, non-leaf and inactive attachment negatives, personal end-to-end definition creation/attachment/replay and SaaS owner POST denials. These new tests are not yet executed; new exact head requires fresh 36/36. Real provider credentials/production reconciliation and manual visual review remain open. No PR #9, provider implementation, main merge, deployment or live cutover.


### 2026-12-13 — Core 15/15 acceptance continuation
Exact predecessor `4926f77081c6a45c177fa320eb2c80e4a37e07c6`: Push 49082625725 18/18 + PR 49082629519 18/18, all 36 jobs successful. Both PHP 8.4 personal logs 150980850999/150980862872 confirm 14606 categories, 8240 attributes, 74820 values, isolated_cutover_activated=true. PHP 8.5 personal log 150980851019 confirms duplicate category/attribute/value, non-leaf and inactive attachment regressions. Three Push screenshot artifacts 16663470142/16662659557/16662558205 downloaded: 717 PNG and 633 structured route/viewport records (personal 162, paid 243, free 228), zero recorded layout diagnostics or root overflow. Targeted manual contact-sheet review of all 39 central-admin/locked catalog screenshots at 360/768/1440; not exhaustive review of every screenshot or real production. Source review found inactive category rules were still rendered with editable controls although the server rejects writes. New narrow UI correction preserves inactive historical flags without offering edit controls, including an inactive attribute; existing server deny remains. Added MySQL negative and personal browser active-save, inactive-read-only, forged POST 404 and retained flags checks; fresh exact-head CI and new screenshots required. Core 15/15 remains open, broader visual and real-data/provider gates remain distinct. No test weakening, Hub changes, main merge, deployment or live catalog activation. Next: verify new exact-head 36/36, inspect new inactive-rule and remaining role/viewport evidence, complete Core acceptance before PR #9.


### 2026-12-13 — Core 15/15 rotating round 2
Exact predecessor `93f766bdf80ac46f9d83e24b52d48c1a4717a880`: Push 49091720740 18/18 + PR 49091725560 18/18 = 36/36, every PHP 8.0–8.5 x 3 mode job completed success. PHP 8.5 personal Push 151009528758 / PR 151009544293 show inactive rule write denial and central-admin-inactive 3 viewport checks; PHP 8.4 personal Push 151009528702 / PR 151009544137 confirm 14606 categories, 8240 attributes, 74820 values, isolated_cutover_activated=true. Push PHP 8.5 paid 151009528692/free 151009528668 and personal cover HTTP/E2E, session 13 parallel 64 requests and worker race, session 14 CMS/mode, locked catalog. All 3 Push artifacts 16667230619/16667156552/16667017173 downloaded (720 PNG; 636 JSON viewport records personal 165/paid 243/free 228); no root overflow or recorded layout diagnostics. Manually reviewed 54 selected viewport images across owner/staff/platform/guest/setup and catalog at 360/768/1440; not full-page/manual exhaustive. The existing inactive row falls below the initial screenshot; DOM tests prove it but screenshot does not. New focus screenshots supplement existing captures, retaining all original assertions. Source review found category status itself not included in rule-edit guard; now only active selectable leaves can edit, inactive attributes/rules/category or non-leaf historical rules remain read-only without deleting flags. Added MySQL negatives, and real authenticated platform-admin create category/attribute/value/attach/rule and non-leaf denied edit browser flow in both SaaS modes. No production activation or provider contract changes. Fresh exact-head 36/36, focused visual evidence and remaining final acceptance needed; actual provider and production-data reconciliation separate. Master v1.1 rotating handoff to Pazardayız 06/80, then Kuyumcu 06/60; Core remains open and Hub not started. No main merge/deploy/other project writes.


### 2026-12-13 — Core 15/15 rotating round 3 / Master v1.2
Exact predecessor `8b9b64c21b1497f95782fe42a81bdea2e04ea3db`: Push 49092936948 and PR 49092940902 both 18/18, actual 36/36, PHP 8.0–8.5 x 3 installation modes. PHP 8.5 paid/free Push 151013359282/151013359193 and PR 151013372267/151013372309 show central-platform-active and central-platform-parent 3 viewport checks each, authenticated platform creation/attachment, parent historical readonly; personal 151013359288/151013372357 active/inactive checks. PHP 8.4 personal 151013359321/151013372276 actual pinned initial import 14606 categories, 8240 attributes, 74820 values, isolated_cutover_activated=true. Push artifacts 16667760597/16666863502/16666969380 downloaded: 750 PNG incl 18 focus, 648 JSON viewport records (165/249/234), zero recorded root overflow and list diagnostics. Manual inspection of all 18 focused screens at 360/768/1440 confirms active and read-only flags; at 360 horizontal scroll to the last rule column hides the attribute name. Added matching mobile-only rule context in both editable and read-only states, wrapping long names; existing scroll/table and visual checks retained, new focused checks verify identity equality and full horizontal visibility on smaller widths, no duplicate visible label on desktop. Fresh exact-head 36/36 and screenshot verification pending. No live provider contract evidence, production-data reconciliation/restore or exhaustive visual approval; PR #8 draft and Core 15/15 open. Master v1.2 EKOSİSTEM-02 central catalog authority retained; dynamic own-market category distribution/tariffs reserved for the existing 8 Hub sessions after Core acceptance, no implementation or new rate. PHP 8.0–8.5, three modes, no live cutover, no PR #9 or other working branch writes, main merge/deploy prohibited. Next Pazardayız 06/80, then Kuyumcu 06/60.


### 2026-12-13 — Core 15/15 rotating round 4 / Master v1.2
Exact predecessor `62f4616f2ea61ec012d48cf92021efffe4817ebe`: Push 49097166299 and PR 49097172023 actual 18/18+18/18, 36/36. PHP 8.5 Push jobs 151026730256/151026730147/151026730190 confirm active/inactive/parent focused audit and concurrent order/stock/worker, 64-request HTTP, CMS and role/mode checks; PHP 8.4 personal Push/PR 151026730253/151026746256 confirm fixed initial import 14606/8240/74820 and isolated cutover. Three Push artifacts 16669655099/16669322482/16669381960 downloaded, 750 PNG and 648 JSON viewport measurements (165/249/234); zero recorded root overflow, structural and diagnostic failures. All 18 focus images manually reviewed: mobile rule context visible, historical state preserved; no exhaustive visual acceptance. New functional fixes: central rule POST rejects malformed scalar or array flags with 422 before mutation, preserves absent checkbox=false and explicit 0/1; central category #ID lookup uses strict positive integer and exact match, old name/source search remains. Browser regressions in personal and both SaaS platform-admin modes exercise malformed input and preserved flags, valid clear/reset and exact lookup/invalid ID. New exact-head 36/36 pending. Master v1.2 EKOSİSTEM-02 initial own-market assigned category tree import through future Hub into independent DB; subsequent identity/version sync must preserve local presentation metadata (image/SEO/description/menu/order/showcase/URL), no second manual category definition, last validated local read on outage. This is a design clarification from the conversation, not new Hub code, no shared DB, no new real tariffs. Actual provider/production reconciliation/restore and wider visual acceptance remain open, no false Core closure. No PR #9/main/other branch writes, deploy or live activation. Pazardayiz local v1.3/384 checks transfer remains open and is next Pazardayiz 06/80 priority, then Kuyumcu 06/60.

## 2026-12-13 — Core 15/15 — kaynak ve ekran kanıtı dilimi

### Kaynak, yetki ve kapsam

Doğrulanmış kod head'i **`4f1a2819d349c9b4ed036567a76d0b2b4a35f0bc`**, normal tek ebeveyni `008b7a00e7b86dc3d5d8e32f707cef1b13cb1307`dir. Main `963e5b689e3d328d207f9b6665f3665754c4179c` olarak salt okunur doğrulandı. Yalnız PR #8 çalışma dalında dokuz dosya değişti; PHP/SQL ürün davranışı veya Hub uygulaması eklenmedi. Sonraki kayıt commit'i yalnız hafıza/kanıt dosyalarını taşır ve ayrıca test edilmelidir.

Üç ortak master dosyası tam okundu ve UTF-8 bayt eşitliği doğrulandı: v1.6, 58.591 bayt, ortak blob `744d773df594cc4bf4267a53b4ebaeb5c97d5843`, SHA256 `b4cdde63513001457b3b4b59d8caec20e3e57bd7ed0b3743279c5c2599163d28`. §9/11/16 ve Kuyumcu'nun son handoff'u bu Core dilimini, ardından Pazardayız 06/80'i gösterir. Core dalındaki 10 mevcut Markdown belge ve ilgili PHP/SQL/HTTP/browser/workflow sözleşmeleri incelendi. AGENTS, PROJECT-MEMORY veya SESSION-HANDOFF adlı dosya varmış gibi davranılmadı; gerçek kalıcı kayıtlar FEATURES ve TEST-RESULTS'tır.

Başlangıç `008b7a00…` Push 49101787644 için 18 başarılı iş vardı; PR 49101791558'in incelenen checkout logu kaynak head yerine `d069620cef9c0cd2cecdbacc0772f9e0cb2b1383` birleşim adayını gösteriyordu. Yeni CI bu boşluğu aşağıdaki 36 gerçek kaynak checkout'u ile giderir. Hub PR #9 `19d61eb35d3e5e9eea6a50d604cc24f65b973cc5` ve eski PR checkout'u `1ab2f263bee1fdc4206b77a10d38f036b0fb5fa7` yalnız kaydedildi; Hub dalı değiştirilmedi. Kaynak head testi ilerideki bir main birleşim adayının entegrasyon kabulü değildir.

### Kök nedenleri giderilen kabul boşlukları

- Workflow, Push ve PR için açık kaynak SHA'yı checkout eder ve ilk adımda gerçek `git HEAD` ile eşitliğini zorunlu kılar. Run metadata'sı tek başına kanıt sayılmaz.
- Session acceptance'ın erken hata kontrolünden sonra çalışan API/webhook/privacy/staff/maintenance adımlarının JavaScript hataları artık sonda da denetlenir. İki browser paketinin altı context'inde `weberror` izleme sayfa oluşturulmadan başlar; yardımcı sekme, popup ve geç hata dışarıda kalmaz. 216 +183 mevcut assertion içeren satır aynı içerik/sırayla korunmuş, son hata assertion'ı eklenmiştir.
- Ekran raporları gerçek kaynak SHA, run/attempt/event, olay SHA'sı, model, istenen/gerçek PHP, Node ve gerçek browser sürümünü taşır. Ortamın tamamı, cookie, header veya gizli anahtarlar arşive yazılmaz. Kaynak checkout'unun temizliği ayrıca kontrol edilir.
- `screen-evidence.cjs`, 8/9/9 rol grubunun mevcut 55/83/78 rota ve HTTP 200/403/404/503 durum envanterini, her rota için üç viewport'u ve zorunlu etkin/geçmiş kategori yakın planlarını doğrular. Son rota üçlüsünü bütünüyle silmek veya focus'u kaldırmak kabul edilmez. PNG parça CRC'leri, IDAT açılımı, piksel satırları, sonlandırma ve boyutları doğrulanır; her rapor/görüntünün byte uzunluğu ve SHA256 envantere girer. Eksik artifact artık uyarıyla geçmez.
- SDK'deki güncel otomatik sayfalama açıklaması mevcut `ImportPagination::MAX_PAGES=500` ile uyumlandı: sınırdaki sayfa stage edilir, sonraki cursor açık devam için korunur. Runtime kapasitesi değiştirilmedi; eski 50 sayfa günlükleri tarihseldir. FEATURES'te Master §14'ün önceki yalnız-kendi-masaüstü kaynak kısıtına üstünlüğü ve açık Shopify araştırma adayı çelişkisi kayda geçirildi.

### Gerçek kod head CI'sı

| Olay | Koşum | Gerçek sonuç | 18 işte beklenen ve actual checkout |
|---|---|---:|---|
| Push | [49115441869](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49115441869) | 18/18 success | `4f1a2819d349c9b4ed036567a76d0b2b4a35f0bc` |
| PR | [49115445514](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49115445514) | 18/18 success | `4f1a2819d349c9b4ed036567a76d0b2b4a35f0bc` |

36 job'ın tam logları yeniden alındı; expected/actual kaynak, PHP matrisi, mandatory step sonuçları ve test çıktıları ayrı doğrulandı. Gerçek PHP sürümleri 8.0.30 /8.1.34 /8.2.36 /8.3.37 /8.4.28 /8.5.13; MySQL 8.0.46. Playwright 1.51.1'in Chromium 134.0.6998.35 build1161'i çalıştı. Mimari denetimi 415 uygulama PHP dosyasını kontrol etti. Her işte birim testi 366 PASS satırı; temel entegrasyon çıktıları personal 704, saas 745, saas-free 151. Bunlar çıktı sayılarıdır; matris tekrarları yeni senaryo sayılmaz. Birim betiğinin ara “96 checks” yazısı bütün son assertion'ların toplamı değildir.

Mevcut lint, PHPStan/PHPCS, ESLint/Stylelint, OpenAPI, MySQL/FK/tenant/rol, finans-stok-idempotency, signed worker/outbox, legacy upgrade, sentetik signed release/restore, PDF/Türkçe içerik, concurrent stok ve 64 isteklik HTTP, kurulum, CMS ve tarayıcı kabul adımları korundu ve geçti. Merkezi kural POST'unun hatalı scalar/array 422 reddi, eksik checkbox=false, açık 0/1 ve kesin pozitif #ID araması üç modeldeki gerçek HTTP/browser loglarında mevcut.

Sabit Shopify v2026-08 ilk kaynağının gerçek import'u yalnız her olayın PHP8.4 personal işinde çalıştı: her ikisinde 14.606 kategori /8.240 nitelik /74.820 değer ve **izole test veritabanında** cutover. Diğer 34 hücrede bu özel adım skipped'tir; çalışmış sayılmadı. Ekran kapısı ve upload yalnız altı PHP8.5 işinde çalıştı; diğer 30 hücredeki koşullu skip'ler de başarılı ekran üretimi sayılmaz. Hiçbir job pending/cancelled/skipped olarak başarı toplamına eklenmedi. Gerçek sağlayıcı veya canlı katalog açılmadı.

### Yeni ekran arşivleri ve sınırlı manuel inceleme

Aşağıdaki üç arşiv doğrudan yeni kod head'inin Push49115441869 koşumundan indirildi. GitHub ZIP digest'i, manifest kaynak kimliği, bütün dosya hash'leri ve PNG açılımı bağımsız tekrar doğrulandı. Eski 750 PNG/648 ölçüm kaydı aktarılmadı; bu sayılar yeni arşivlerden yeniden hesaplandı. Altı Push/PR PHP8.5 job'ının kendi manifest kapısı da logda başarılıdır; aşağıdaki manuel örneklem yalnız üç Push arşivine aittir.

| Model | Artifact | Grup / rota | Viewport kaydı | PNG | JPG | Elle incelenen PNG |
|---|---:|---:|---:|---:|---:|---:|
| personal | 16677270248 | 8 /55 | 165 | 171 | 0 | 39 |
| saas | 16675974957 | 9 /83 | 249 | 297 | 3 | 42 |
| saas-free | 16676453986 | 9 /78 | 234 | 282 | 0 | 42 |
| Toplam | 3 Push arşivi | 26 /216 | 648 | 750 | 3 | 123 |

Her artifact'in gerçek PHP'si 8.5.13, Node'u v22.23.5, browser'ı Chromium134.0.6998.35'tir. 648 raporda kayıtlı root overflow, yapısal veya diğer teşhis hatası yoktur. 750 PNG'nin 648'i temel viewport, 18'i zorunlu kategori focus'u, 84'ü mevcut yardımcı public-home/hero/marketing/preview görüntüsüdür; 84 yardımcı görüntü ek DOM ölçümü sayılmaz. Üç JPG de ek browser kontrolü sayılmaz.

123 özgün PNG, 41 native boyutlu üçlü görüntüleme içinde gerçekten açıldı; gerektiğinde özgün dosyaya dönüldü. Seçim: her rol/durum grubunun ilk rotası için 360/768/1440, bütün 18 kategori focus'u ve her modelde owner orders/inventory/finance rotalarının dokuzar görüntüsü. Dosya adları ve SHA256'ları [kalıcı kanıt JSON'unda](tests/evidence/core15-4f1a2819.json) vardır. Seçili örnekte yeni engelleyici düzen kusuru saptanmadı; merkezi etkin kaydetme ile pasif/üst kategori salt okunurluğu, mobil nitelik bağlamı, rol menüleri, kurulum/bakım ve ayrı sipariş-stok-finans formları görüldü.

**Görsel kabul sınırı:** Bu 123 görüntü bütün 750 PNG veya bütün ekran/mutasyon kabulü değildir. Kadrajlar 900px yüksekliğindedir; alt içerik ve açılmış kontroller kapsam dışıdır. Dar ekran tabloları iç yatay kaydırma gerektirir; otomatik kontroller root taşmasını ve kaydırmanın çalışmasını ayrıca doğrular. 360px finance kapalı native-select alanında uzun hesap eki kesilir, birincil sipariş kimliği görünür; açılan liste/klavye/dokunma ile tam bağlam okuması ayrıca incelenmelidir. Merkezi ordinary karelerin viewport'lar arasında düşey kaydırma konumu farklıdır. 403/404 davranışları otomatik kabulde vardır, bu manuel örneklemde yoktur. Tam WCAG, gerçek cihaz veya üretim görsel kabulü verilmedi.

### Ek yerel ve negatif kanıt

- PHP8.4.27 / Oracle MySQL8.0.46 / Playwright1.51.1 / Chromium134.0.6998.35 / Node24.24.0 ile üç modelde **33 mevcut test betiği çağrısı** geçti; üç disposable DB reset'i test sayılmaz. Bu koşum commit öncesinde başlamış ve ekran capture kapalıdır; exact-head GitHub CI yerine geçmez. Yerel PHP session dizini başlangıçta yoktu; yalnız geçici `session.save_path` düzeltilerek başlık uyarısı/404 sorunu giderildi, ürün veya assertion değiştirilmedi.
- Altı context'te gerçek browser ile ana sayfa, yardımcı sekme, popup başlangıç betiği ve erken temiz kontrolden sonraki geç hata olmak üzere **24 uncaught-error olayı** bilerek üretildi. Hepsi toplandı ve son hata assertion'ını başarısız kıldı; hata temizleme/yok sayma yok.
- Tarihsel008b arşivlerinin byte'ları ile açıkça sentetik inceleme metadata'sı kullanılarak üç geçerli corpus kabul edildi; her modelde 24-byte PNG, silinmiş son owner rota üçlüsü, kaldırılmış zorunlu focus ve stale kaynak metadata'sı reddedildi (**12 olumsuz validator denemesi**). Bunlar yeni gerçek ekran çekimi veya üretim kabulü değildir.

### Açık kabul, gerçek durum ve devir

**Core15 nihai kabul AÇIK.** Tüm rol/ekran/mutasyon varyasyonları ve UI/CSV/worker/geçiş uzlaştırması; gerçek eski veri/restore; gerçek sağlayıcı metadata/transport; belirsiz tarihsel iade/çoklu paket/mali kayıtlar; bağımsız güvenlik ve üretim edge/kapasite; gerçek cihaz, hukuk ve pilot kanıtları kapanmadı. Fixture imzası/izole restore veya test cutover'ı bunların yerine geçmez. Shopify sabit ilk tohum ile Master§16 araştırma adayı kapsam kararı açık; sonraki dış taksonomi takibi/API aktivasyonu yok. Core kabulünden önce Hub uygulaması yok.

| Program | Gerçek kabul | Güncel açık dilim | Bu turda salt okunur doğrulanan diğer kaynak/CI |
|---|---:|---|---|
| KodPazar Core | 14/15 | 15/15 | Bu bölümdeki kod SHA/36 kaynak-head iş; hafıza commit'i ayrıca doğrulanır |
| KodPazar Hub | 0/8 | 01/08 hazırlık, Core'a bağımlı | PR9 `19d61eb3…`; eski PR merge checkout farkı açık kaydedildi |
| Pazardayız | 5/80 | 06/80 AC06 açık,07 başlamadı | PR1 `b46143c54e2297d7ee9e1d7970376beebe1a4232`; Push49111336259 +PR49111341543 actual-head4/4; v1.2 345 ve v1.4 345+199=544 |
| Kuyumcu | 5/60 | 06/60 AC06 açık,07 başlamadı | PR1 `4aabf86355d4f1aa19f07aff3365f9300bc0768d`; Pushspec49113693995 +PRspec49113698108 +teknik49113693871 actual-head4/4; teknik726 çıktı/464 farklı kontrol |

**24/163 kabul; 163 sabit ana oturum /867 tahmini program** korunur. Pazardayız v1.4 GitHub v1.2'den türetilmiş yeni sürümdür; eski kişisel v1.3/384 kurtarılmış sayılmaz. Master§14 üç katılım yolu, tek Hub, bağımsız DB, özel yerel veri, tek stok yazarı ve §13–16 kapsamı korunur; D22–D24 ticari oranları diğer projelere taşınmaz.

Sonraki yetkili proje yalnız kullanıcı geçişiyle **Pazardayız 06/80**. Main merge/deploy/force push, PR9 veya diğer depo/dal değişikliği, gerçek sağlayıcı/cihaz/katalog aktivasyonu, gerçek ödeme veya ücretli işlem yapılmadı. Bu dilim merge izni içermez. Bu dosyanın kayıt commit'inin kendi gelecek SHA'sı uydurulmaz: final head, gerçek yeni Push/PR URL'leri, 36 actual checkout ve yeni artifact/inceleme kanıtı [PR #8 güncel açıklamasında](https://github.com/gokhanbdag-web/Kodpazar/pull/8) ayrıca doğrulanır. Önceki SHA'nın kabulü yeni head'e kanıtsız taşınmaz.

## Tek sonraki devam talimatı — Pazardayız 06/80

Bu metin mevcut KodPazar diliminde başka depoya yazma yetkisi vermez. Sonraki kullanıcı başlatmasında güncel head ve sıra yeniden doğrulanır.

```text
PAZARDAYIZ 06/80 — ÜÇLÜ GELİŞTİRME DÖNGÜSÜ, YETKİLİ DEVAM DİLİMİ.

Üç GitHub deposunun docs/ecosystem-master-prompt dalındaki ECOSYSTEM-MASTER-PROMPT.md belgesini tam oku; güncel sürümü, UTF-8 içerik eşitliğini ve hash'leri doğrula. Son bilinen v1.6 ortak blob 744d773df594cc4bf4267a53b4ebaeb5c97d5843 ve SHA256 b4cdde63513001457b3b4b59d8caec20e3e57bd7ed0b3743279c5c2599163d28 yalnız tarihli referanstır. §9, §11 ve §16 uyarınca son KodPazar Core handoff/PR kaydıyla sırayı yeniden doğrula. KodPazar PR #8/#9, Pazardayız PR #1 ve Kuyumcu PR #1 güncel head, main, gerçek kalıcı hafıza/handoff ve exact-head Push/PR/teknik CI kayıtlarını salt okunur incele. Run head_sha ile fiilen test edilen git HEAD'i ayır; eski SHA veya merge adayı sonucunu yeni head kabulü diye taşıma.

Son KodPazar kod referansı 4f1a2819d349c9b4ed036567a76d0b2b4a35f0bc; main 963e5b689e3d328d207f9b6665f3665754c4179c. Push 49115441869 ve PR 49115445514 toplam 36/36, her job actual checkout aynı tam kaynak head; PHP 8.0–8.5 ve üç model korunmuştu. Kaynak/run/model/PHP/browser bağlı yeni ekran manifestleri 750 PNG/648 viewport kaydını doğruladı; 123 seçili PNG gözle incelendi, tam görsel kabul verilmedi. Bu talimatı taşıyan sonraki hafıza commit'inin güncel head ve kendi CI/ekran kanıtını PR #8 açıklamasından yeniden al; 4f1a2819 sonucu ona otomatik taşınmaz. Core 14/15 kabul,15 açık; Hub 0/8,01 hazırlığı Core'a bağımlı. Hub PR #9 19d61eb35d3e5e9eea6a50d604cc24f65b973cc5 ayrı ve salt okunur; eski PR checkout'u 1ab2f263bee1fdc4206b77a10d38f036b0fb5fa7 merge adayıdır. Kuyumcu son head 4aabf86355d4f1aa19f07aff3365f9300bc0768d; Push specification 49113693995, PR specification 49113698108 ve teknik Push 49113693871 actual-head toplam 4/4, teknik 726 çıktı/464 farklı kontrol; 06 genel kabulü açık,07 başlamadı. Bunları güncel kaynakla tekrar doğrula.

Yalnız gokhanbdag-web/Pazardayiz PR #1 preparation/master-specification dalında çalış. Son bilinen head b46143c54e2297d7ee9e1d7970376beebe1a4232, main 40d86ce296dc4c5813fc99bd7c0c268b901413bd; yeniden doğrula. Bu head'in Push49111336259 ve PR49111341543 koşumları documents/specification toplam4/4; dört actual checkout da tam b46143c54e2297d7ee9e1d7970376beebe1a4232 olarak logdan doğrulanmıştı. Her iki specification job'ında korunmuş v1.2 için345, v1.4 için345 baseline+199 ek=544 gerçek Chromium kontrolü geçti; Playwright1.57.0/Chromium143.0.7499.4,0JS hatası/0HTTP(S). İki sürümde889 kontrol,889 farklı yeni özellik değildir. Yeni çalışma için aynı kanıtları yeniden oku ve yeni commit'in kendi sonuçlarını doğrula. 01–05/80 kabul; AC06 genel kabulü OPEN,07 başlamadı.

Mevcut 48 bağlayıcı Markdown şartnamesinin tamamını güncel çalışma dalından oku: AGENTS, MASTER-PROMPT, PROJECT-CONSTITUTION, PROJECT-MEMORY, PROJECT-STATUS, SESSION-HANDOFF, DOCUMENT-INDEX, DEVELOPMENT-PLAN, FEATURES, ACCEPTANCE-CRITERIA, TEST-PLAN, TEST-RESULTS, SPECIFICATION-AUDIT, DECISIONS, CHANGELOG ve bütün mimari/veri/ERP/POS/desktop/marketplace/mobile/tasarım/ekran/envanter/sektör/finans/fiyat/Hub/API/SDK/senkronizasyon/güvenlik/tehdit/yedek/kurtarma/uzak destek/hukuk/performans/iş modeli/rekabet/kabul belgeleri dahildir. Varsa yeni bağlayıcı belgeleri de envantere dahil et; eski durum satırları yerine en son kanıtlı kayıt esas alınır. Mevcut HTML prototipleri, Python Playwright testleri ve .github/workflows kaynaklarını bütünüyle oku. Kullanıcıya tasarım PNG'si veya geçmiş kararlarını yeniden anlattırma; D14 yazılı konsept korunur.

GitHub v1.2 prototypes/session06/pazardayiz-v1.2.html aynı baytlarla arşiv olarak korunur. Güncel prototypes/session06/pazardayiz-v1.4.html, GitHub v1.2'den türetilmiş yeni izlenebilir sürümdür; kişisel hesaptaki eski v1.3/384 dosyası bulunamamıştı. Onu kurtarılmış, aktarılmış veya yeniden test edilmiş sayma. Önceki 345 assertion ve 199 yeni kapsam kontrolünü kaldırma, gevşetme veya anlamsız eşdeğeriyle değiştirme. Yeni prototip sürümü oluşturulursa v1.4'ten izlenebilir gelişim olarak kaydet; gerçek geçmiş dosya kimliği uydurma.

Yalnız açık06 prototip ve ilgili tasarım/kabul dilimini gerçek kodla ilerlet. Güncel açık işler: W06-E01–E18, W06-A01–A09 ve W06-M01–M09 ekranlarının ayrıntılı domain akışları/etkileşim ve boş-hata-yükleniyor-çevrimdışı-yetkisiz durumları; gerçek Manrope kullanımı, tutarlı focus/klavye/label/kontrast ve kapsamlı görsel inceleme. C06-01–10, R06-01–23 ve önceki 36 ekran/108 düzen/180 alternatif durum/57 temel işlev kontrolü korunur. Kalan tasarım ve işlev boşluklarını kapsam izleriyle somutlaştır, yetkili prototip kodunu tamamla ve ilgili gerçek browser/negatif test kanıtını üret. Prototip erişilebilirlik kontrolleri tam WCAG/native sertifikası veya üretim güvenliği değildir. AC06 bütün kendi kabul koşulları karşılanmadan07'ye geçme; sonraki oturumlara ait gerçek native/sağlayıcı/hukuk kapılarını erkenden tamamlandı gösterme.

Mevcut v1.4 kapsamını koru: E01 üç katılım yolu ve işletme bazlı tek stok yazarı; E17 kaynak seçimi, sınırlı CSV dry-run, açık/benzersiz alan ve profil eşleştirme, görünür karantina, kayıt sayısı/birim/tutar önizlemesi ve işletme sahibi onayı; E11 donanım yönetimi, eşleştirme/bağlantı testi/kanıt durumu ve mali unknown/query/retry; ayrı Merkez C01 yalnız KodPazar süper yönetici yetki sözleşmesi gösterimi. A03/A05 yerel pazaryeri yönetimi merkezi seçim/tarife/aktivasyon yetkisi kazanmaz. Alt ağaç/tekil seçim/istisna/üst yol, ad ve #ID arama, sayfa/profil sürekliliği, hedef/rol/kapsam/sürüm değişince eski onayın ve tekrar durumunun geçersizleşmesi, yarım aktarım/retry/iptal/geçmiş ve yerel SEO/görsel/URL sunum alanlarının korunması regresyonları değişmez. Gerçek büyük katalog ve iki hedef dağıtımı Hub kabulü olarak uydurulmaz.

Kaynak dosya/alan/kimlik/decimal/formül/sır başlığı ve boş-bozuk-mükerrer kayıt negatiflerini koru; sessiz satır kaybı veya karantinalı veriye tamamlandı gösterimi yok. Asenkron kaynak okuması eski önizleme/onayı geri getirmemeli; doğrudan event handler çağrısı da yetki ve geçerli durum şartlarını denetlemeli. Tarihsel satış yeni online sipariş/komisyon/mali belge veya ikinci stok etkisi yaratmaz. ERP özel maliyet/cari/fiziksel satış/müşteri/personel verisi admin/mobil/Hub projeksiyonuna taşınmaz. HTML render izolasyonu gerçek backend yetkilendirmesi olarak sunulmaz. Bilinmeyen/bekleyen mali sonucu sorgulamadan tekrar tahsilat/fiş yok; tüketilmiş tekrar hakkı yeni sorgu ile açılmaz, PAN/CVV veya sahte mali fiş eklenmez. Sentetik cihaz durumu gerçek model/firmware/driver/üretici/GİB test kabulü değildir.

D01–D24,11 sektör,konsept2 gökyüzü mavisi/sarı/beyaz/lacivert-sarı çanta-Manrope,80 oturum ve 48 mevcut belge korunur. D17 default OFF; gerekli hukuki ve kullanıcı onayı olmadan fiziksel işlemi kapatma. D19 canonical/Buy Box ve tek publish yetki sınırı, D21 ücretsiz bağımsız salt okunur arşiv/backup/export korunur. D22–D24 yalnız Pazardayız: azami%8+KDV ve3yüzde puanı net hakediş hedefi gerçek maliyet/hukuk kapılarına bağlı; satıcı kanal fiyatları başlangıçta boş ve manuel, açık Gönder onayı; net nakit/ekonomik kâr ayrımı ve vergi/tevkifat/KDV/yuvarlama varsayımları şeffaf. D24 yalnız birebir aynı izinli güncel kamu fiyatı/kaynak/tarih; veri yoksa değer uydurma, rakip fiyatına otomatik eşitleme yok. Akakçe/Cimri, fiziksel müşteriyi QR/fiş/afişle online komisyona yönlendirme kapsam dışı kararları korunur.

Master§13–16 ve en son §14 üç katılım yolu, önceki yalnız kendiERP kaynak kısıtına üstündür. Ücretsiz kendi sektör ERP/POS, ücretsiz KodPazar web entegrasyonu ve yetkili hariciERP bağlantısı ayrı kaynak yollarıdır; web paneli sektörERP'sinin web/mobil kopyası değildir. App/sector/tenant/actor/device/store/target/capability/version sınırları, bağımsız DB, yerel özel veri, tekHub ve tekstok yazarı korunur. Fiziksel/harici satışta bizim komisyonumuz sıfır; ilgili kendi doğrulanmış online satış komisyonu ayrı. Core nihai kabulünden önce Hub uygulaması yok; KodPazar'a yazma, ikinciHub, pazaryerleri arası bağ veya doğrudan bypass yok. 15Core+8Hub+80Pazardayız+60Kuyumcu=163 sabit ana oturum ve867 tahmini toplam program; düzeltilmiş HD001–164 ve sağlayıcı/cihaz/nihai kabul iş listesi daraltılmaz.

Hataları kök nedeninden gider. Gerçek Playwright/Chromium kontrollerini çalıştır; korunmuş v1.2'nin345 ve yeni sürümün en az mevcut345+199 kontrollerinin tamamını, yeni davranışlara özgü gerekli negatifleri doğrula. Doğrulanmış ubuntu-24.04/Playwright1.57.0 uyumunu, exact-source checkout ve expected/actual HEAD denetimini bozma. Commit sonrası Push/PR documents+specification toplam4job ve browser adımlarını tam head/job/step/log üzerinden doğrula; pending/cancelled/skipped başarı değildir. Yerel test, GitHubCI, manuel görsel, native, gerçek sağlayıcı/cihaz, hukuk ve pilot kanıtlarını birbirine karıştırma.

Yalnız Pazardayız çalışma dalına normal commit ve ilgili kalıcı hafıza/handoff/TEST-RESULTS güncellemesi yap. Main merge, deploy,force push,diğer depo/dal değişikliği,gerçek sağlayıcı/cihaz/ödeme/Hub/katalog aktivasyonu veya ücretli işlem yok. Yeni kanıt commit'inin kendiCI'ını da doğrula; dosyanın kendiSHA'sını önceden uydurma, son head kanıtını PR kaydında tamamla. Dilim sonunda gerçek üçlü kabul/açık iş/CI panelini göster ve yalnız sıradaki Kuyumcu'nun güncel açık06/60 dilimi için eksiksiz kapsam ve yasakları taşıyan tek devam talimatı sun. Bu metin yalnız kullanıcı sonraki Pazardayız dilimini başlattığında uygulanır; mevcut KodPazar oturumunda Pazardayız'a yazma yetkisi vermez.
```

## 012 H01 controlled delta candidate
Base d2de497b94f37ba60506dd0cf67118c46288c753; historic PR9 19d61eb35d3e5e9eea6a50d604cc24f65b973cc5 retained unchanged. S01 clean and restored populated migration/restart; S02 registry actor and revisions; S03 concurrent binding, conflict; S04 all three installation models; S05 owner/source revocation; S06 jewelry/food and three source profiles; S07 tenant/app/sector and connection entitlements; S08 existing Core and cumulative finance midnight regression; S09 audit correlation/revocation; S10 mandatory existing matrix. Exact-head results pending; no prior success inherited. H02 authentication and other downstream gates not claimed.


## 28 Aralık 2026 — 027 H06 ara uygulama ve CI bulgusu (kabul edilmedi)

- Plan: ortak plan Oturumlar satır 10 / H06; ortak anayasa v1.12 ve plan blobları üç depodaki docs dalında eşit.
- Branch: `session/027-h06-durable-events`; PR #28; Main base `f99c44152d76cf58024569fc065c6a2eac482f91`.
- İlk exact source head: `087bc668e0b3a4465f5031c180537eda6fe79e2c`.
- Push run `52277085269`, PR run `52277093099`: ikisi de failure. Push job `161667927936` ham logunda PHP lint aşaması `app/Domain/HubEventOutbox.php:97` parse hatası verdi: SQL içindeki tek tırnaklı `active` ifadesi PHP string'i sonlandırıyordu. Bu gerçek kaynak hatası çift tırnaklı SQL string ile düzeltildi.
- Sonraki uygulama: H05 order request/confirmed event payload allowlist ve transactional enqueue; active app/tenant/sector/connection checks; ack lease expiry fencing; operator replay/pause/resume ve worker CLI; MariaDB integration fixture.
- Ara Push/PR run'ları sonraki commit'lerle concurrency tarafından cancelled oldu; bunlar başarı sayılmaz. Son uygulama commit'i `94623285647da370a188caeb40424cb00e6fd8dd`; bu commit için nihai Push/PR job ve ham log doğrulaması açık.
- MariaDB fixture gerçek workflow çalıştırmasında doğrulanmadan test PASS sayılmaz. Signed HTTP pull/ack, retry/restart/outage/restore/flood ve tüm H06 kabul kriterleri açık.
- Main merge, production activation ve deploy yok. H06 accepted=false; ekosistem sayacı **26/852/826** olarak kalır.



94623285647da370a188caeb40424cb00e6fd8dd ayrıca retry jitter dahil gecikme üst sınırını 900 saniyeye sabitler ve MariaDB fixture'ında ileri tarihli retry kontrolü ekler. Bu kaynak düzeltmesinin exact-head CI sonucu henüz bekleniyor.


## 027 H06 — ham günlük incelemesi ve düzeltme artımı

- Önceki exact-head `16d3493f7ac52415bec2e28689f47e4ec78be15a` için Push run `52279727781` ve PR run `52279738685` tamamlandı; iki tarafta da 18/18 job başarısızdı.
- Her iki run'ın bütün 36 job ham logları incelendi. Tekrarlanan ilk kök nedenler:
  1. `tests/h06-events-db.php` audience `h06-fixture` kullanıyordu; `HubServiceIdentity` izinli karakter kümesi tireyi kabul etmiyor.
  2. Fixture tenant satırını varsayıyordu; SaaS testinde tenant henüz yokken `tenant_modules` FK hatası veriyordu. MariaDB fixture çağrısı daha sonra tenant seed aşamasına taşındı; ayrıca tenant fallback eklendi.
  3. `tests/free-saas.php` H05 regression, H06 enqueue'da `activeProjectionTarget` reddiyle duruyordu. Yeni HEAD'de yalnızca test çıktısına güvenli boolean tanılama eklenerek hangi authorization koşulunun başarısız olduğu tespit edilecek.
- Kaynak düzeltme/diagnostic commit: `5bc8579ffda27ea6163d6b8c47405c4e7a724e5d`.
- Bu commit için exact-head CI henüz başlatılmadı/doğrulanmadı; eski 36 job yeni SHA için kanıt değildir.
- Kabul, Main merge ve deploy yok. ve restart/outage/flood testleri açık.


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

### Açık kabul kapıları
1. Son HEAD'in Push ve PR 18+18 job matrisinin tamamlanması.
2. 36 ham logun tamamının indirilip incelenmesi; başarılı job logları da doğrulanmalı.
3. Bulunan gerçek hataların kaynak/test altyapısında düzeltilmesi ve yeni exact-head CI ile tekrar doğrulanması.
4. Signed HTTP pull/ack, gerçek MariaDB, worker restart, tenant fairness/load, outage/restore, replay ve quarantine senaryolarının geçmesi.
5. Uygulama yazarından bağımsız bir güvenlik incelemesi ve bulguların kapatılması.
6. Bu belgelerin son exact-head kanıtlarıyla yeniden güncellenmesi.

**Main merge, production deploy, provider activation ve production DB müdahalesi yapılmadı.** H06 kabul edilmedi; ekosistem sayacı 26/852/826 olarak korunur.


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
