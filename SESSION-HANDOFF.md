# KodPazar · Oturum devri

[852 oturumluk ortak plan](ECOSYSTEM-COMPLETION-PLAN.md) · [Ortak anayasa](ECOSYSTEM-MASTER-PROMPT.md) · [Kabul ölçütleri](CORE-15-CLOSURE.md)

## Güncel kayıt

**009 · KodPazar Core nihai kabulü · Güncel kararlı sürüm adayı**

14 Aralık 2026 UTC. 003/006 önceki Core kabulleri korunur; [006 kesin kanıtı](https://github.com/gokhanbdag-web/Kodpazar/pull/17#issuecomment-7691430069), [001 Pazardayız](https://github.com/gokhanbdag-web/Pazardayiz/pull/4#issuecomment-7699743037) için doğru devir [burada](https://github.com/gokhanbdag-web/Pazardayiz/blob/main/SESSION-HANDOFF.md), [002 Kuyumcu kesin onay](https://github.com/gokhanbdag-web/Kuyumcu/pull/6#issuecomment-7705259854). Kullanıcı geçişiyle 009 yetkili; taban `da2e8f856ee6c5d9acb5d6224fb6a3c3bfc6b008`, dal `feature/core-009-release-acceptance`. [009 kapsam/kanıt](CORE-009-RELEASE.md). Mevcut 1.0.2 üzerine patch sürüm adayı 1.0.3; API v1 ve migration ID'leri korunur. Tüm pending SQL önceden okunur; geç eksik/boş dosya hiçbir DDL başlatmaz. İmzalı paket front controller zorunlu, ciphertext/yanlış anahtar ve private dosya restore testleri ekli. Eski C01/006 ve tüm CI testleri korunur. Exact 36/36 ve main kontrolü, C01–04 sonlu eşleme, kararlı SHA kabulü açık. Hub #9 taslak aynı kaynak; 012 yok. Gerçek canlı TLS/webhook, gerçek üretim DB ve ayrı yayın onayı açık.

Tamamlanan / Toplam / Kalan: **4 / 852 / 848**. Önceki 25 tarihsel kabul ayrıdır.

## Bu depoda kabul edilen plan oturumları

| Oturum | Tarih | İş ve kanıt |
|---|---|---|
| 003 | 13 Aralık 2026 | [Core kapanış hazırlığı ve kapsam denetimi](https://github.com/gokhanbdag-web/Kodpazar/blob/83be589e47359fb71ed3b7b56f29ff691ac1014a/TEST-RESULTS.md) |
| 006 | 14 Aralık 2026 | [Mevcut Core işlevleri, ekranlar ve 54 CI kanıtı](https://github.com/gokhanbdag-web/Kodpazar/pull/17#issuecomment-7691430069) |

Daha önce tamamlanan 14 Core çalışması eski plana aittir. Yeni pencerede güncel bölümü yerinde güncelle ve her kabul numarasını yalnız bir kez işle.


## 14 Aralık 2026 — tarihsel çalışma kaydı (006 kabulünden önce)

**006 · KodPazar Core işlevlerini ve ekranlarını doğrula · Devam ediyor**

14 Aralık 2026 UTC · [PR #15](https://github.com/gokhanbdag-web/Kodpazar/pull/15) birleştirildi; kaynak `f2a1e19103275bd4bbea3fb12c438fec593fb67f`, main `57f0b56850460c3ca7d1a5c6e9af89fa36a0b2bb`. Karşılaştırmada kaynak ile merge arasında değişen dosya yok. [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49190854813) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49190859871) 18/18; 36 ham logda expected/actual kaynak SHA aynı, Chromium sürümü mevcut, Actions error yok. [Main Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49192487112) job listesi 18/18 başarılı; main ham logları ayrıca doğrulanmalı.

- Üç Push ekran arşivi (16708700195 personal, 16708297089 saas, 16707249983 saas-free) indirildi; GitHub ZIP SHA256, manifest 950 dosya boyutu ve SHA256, 919 PNG + 3 JPEG decode ve 696 viewport kaydı doğrulandı. Ölçüm kayıtlarında tanımlı overflow/label vb. hata listeleri boş; bu manuel kabul değildir. Yeni CMS 360px ücretli ve ücretsiz, 768px ücretli temas sayfalarında hedefli görsel örnekler incelendi. Sabit cihaz genişliği korunduğu için dar yönetim alanında iframe'in sağ kısmı kırpılıyor; kaydırma mümkün fakat görünür yönlendirme yok. Bu mevcut B07 erişilebilirlik eksikliği için görünür açıklama, erişilebilir region, klavye odağı ve gerçek browser yatay kaydırma regresyonu eklendi. Mevcut 1440/768/360 cihaz genişliği ve tüm önceki kontroller korunur. Yeni kaynak CI ve görselleri henüz doğrulanmadı.
- Yetkili yeni çalışma dalı `feature/core-006-preview-accessibility`, güncel main'den; aynı 006 oturumu. PR #15 kaynak geçmişi korunur. Yeni exact-head Push/PR 36/36 ve main kanıtını, bütün benzersiz ekranların dosya/hash/hüküm incelemesini ve B01–B08 izlenebilirliğini tamamla; 006 kabulü verilmedi. 009 Core final ve Hub #9 bağımlılığı korunur. Ayrı canlı dağıtım veya sağlayıcı aktivasyonu yok.

- 14 Aralık 2026, PR #17 aday `561d334c7f84d4d3734ad52da68973c2dedd8735`: [Push 49193404126](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49193404126) 6/18 success (kişisel), 12/18 failure (iki SaaS modeli). [PR 49193432321](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49193432321) aynı hatayı tekrarladı. Job 151333650664 ve 151333650442 ham loglarında actual SHA aynı; önceki satın alma/abonelik kabulü geçtikten sonra tests/session14-cms-browser.cjs:247 Playwright waitForFunction, script-src 'self' CSP nedeniyle EvalError verdi. Uygulama CSP'si, izinler, workflow ve eski testler değişmedi. Bu adayın test düzeltmesi: runner tarafında 4s sınırlı gerçek locator scrollLeft okuması, gerçek odak ve sağ/sol ok tuşu, her üç cihaz için 360px kaydırılmış ekran kanıtı. İzole yerel Chromium deneyi üç genişlikte gerçek sağ/sol kaydırmayı doğruladı; tüm uygulama ve CI sonucu değildir.
- Bu incelemede PR #17 Push artifact 16709421938 ZIP digest ve 204 manifest girdisi (196 görsel, 165 viewport, 8 grup) yeniden doğrulandı. İki örnek 360px görseli gerçekten incelendi: central-admin-personal-00-360-focus.png (9ebd4720510d7fc3be49bf42f7efd6b4984756a22aebdb9bcb42b640ed933239, yatay tablo kesiti ve kaydırma açıklaması okunur); owner-personal-07-360-selection-1.png (a94b8d767c1916561c413e0e82921d9c5825f2649f7068d18ff613a881a132da, seçilen kalemin tam kimliği ve tutarı okunur). SaaS artifactları 16709856069/16708608964 ZIP digest doğru fakat başarısız test yüzünden manifest ve CMS grubu yok; tam kabul sayılmaz. Yeni kaynağın 36/36 CI, tüm benzersiz ekran incelemesi ve gereksinim izlenebilirliği açık; 006 aynı oturum olarak sürer. Main/Hub/diğer projeler değişmedi.

Tamamlanan Oturum: **1** · Toplam Oturum: **852** · Kalan Oturum: **851**. Önceki 25 tarihsel kabul ayrıdır.
