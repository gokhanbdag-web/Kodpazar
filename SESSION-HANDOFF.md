# KodPazar · Oturum devri

[852 oturumluk ortak plan](ECOSYSTEM-COMPLETION-PLAN.md) · [Ortak anayasa](ECOSYSTEM-MASTER-PROMPT.md) · [Kabul ölçütleri](CORE-15-CLOSURE.md)

## Güncel kayıt

**006 · KodPazar Core işlevlerini ve ekranlarını doğrula · Devam ediyor**

14 Aralık 2026 UTC · [PR #15](https://github.com/gokhanbdag-web/Kodpazar/pull/15) birleştirildi; kaynak `f2a1e19103275bd4bbea3fb12c438fec593fb67f`, main `57f0b56850460c3ca7d1a5c6e9af89fa36a0b2bb`. Karşılaştırmada kaynak ile merge arasında değişen dosya yok. [Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49190854813) 18/18 + [PR](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49190859871) 18/18; 36 ham logda expected/actual kaynak SHA aynı, Chromium sürümü mevcut, Actions error yok. [Main Push](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/49192487112) job listesi 18/18 başarılı; main ham logları ayrıca doğrulanmalı.

- Üç Push ekran arşivi (16708700195 personal, 16708297089 saas, 16707249983 saas-free) indirildi; GitHub ZIP SHA256, manifest 950 dosya boyutu ve SHA256, 919 PNG + 3 JPEG decode ve 696 viewport kaydı doğrulandı. Ölçüm kayıtlarında tanımlı overflow/label vb. hata listeleri boş; bu manuel kabul değildir. Yeni CMS 360px ücretli ve ücretsiz, 768px ücretli temas sayfalarında hedefli görsel örnekler incelendi. Sabit cihaz genişliği korunduğu için dar yönetim alanında iframe'in sağ kısmı kırpılıyor; kaydırma mümkün fakat görünür yönlendirme yok. Bu mevcut B07 erişilebilirlik eksikliği için görünür açıklama, erişilebilir region, klavye odağı ve gerçek browser yatay kaydırma regresyonu eklendi. Mevcut 1440/768/360 cihaz genişliği ve tüm önceki kontroller korunur. Yeni kaynak CI ve görselleri henüz doğrulanmadı.
- Yetkili yeni çalışma dalı `feature/core-006-preview-accessibility`, güncel main'den; aynı 006 oturumu. PR #15 kaynak geçmişi korunur. Yeni exact-head Push/PR 36/36 ve main kanıtını, bütün benzersiz ekranların dosya/hash/hüküm incelemesini ve B01–B08 izlenebilirliğini tamamla; 006 kabulü verilmedi. 009 Core final ve Hub #9 bağımlılığı korunur. Ayrı canlı dağıtım veya sağlayıcı aktivasyonu yok.

Tamamlanan Oturum: **1** · Toplam Oturum: **852** · Kalan Oturum: **851**. Önceki 25 tarihsel kabul ayrıdır.

## Bu depoda kabul edilen plan oturumları

| Oturum | Tarih | İş ve kanıt |
|---|---|---|
| 003 | 13 Aralık 2026 | [Core kapanış hazırlığı ve kapsam denetimi](https://github.com/gokhanbdag-web/Kodpazar/blob/83be589e47359fb71ed3b7b56f29ff691ac1014a/TEST-RESULTS.md) |

Daha önce tamamlanan 14 Core çalışması eski plana aittir. Yeni pencerede güncel bölümü yerinde güncelle ve her kabul numarasını yalnız bir kez işle.
