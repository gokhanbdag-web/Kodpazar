# Core doğrulama kayıtları — PR #1

## Doğrulanmış CI geçmişi

| Commit | Kontrol | Sonuç |
|---|---|---|
| 8c398e5 | PHP 8.0/8.3 × personal/SaaS, birim ve MySQL | 4/4 başarılı |
| 84fe70c, 9109334, 2bac6f2, cbd644c, 52efbdd, 3f7bc0a, a4e1bd5, 78c4920 | Her commit için önceki PHP/JS/birim/MySQL matrisi | Başarılı |
| 54e61e7d076b11b943e09ba99271f8846dc4e026 | PHP/JS/birim/MySQL, her iki mod ve PHP sürümü | 4/4 başarılı |
| 54e61e7d076b11b943e09ba99271f8846dc4e026 | Chromium HTTP/tarayıcı kabulü | 4/4 başarısız: açık yan menü hamburger düğmesinin üzerine geldi |
| 7ba112f339a42396ff79e767bfadcb4624038c7f | Mobil kapatma düzeltmesi, görünür listeleme filtresi, kısmi iade dahil yeni matriste doğrulama | Bu kayıt yazılırken devam ediyor |

- Başarısız tarayıcı çalışması: https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47838558612
- Düzeltme sonrası PR çalışması: https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47839353749
- İlk Chromium iş akışı yapılandırma hatası ve Ubuntu 26.04 bağımlılık hatası düzeltildi; runner Ubuntu 24.04'e sabitlendi.

## Kabul kapsamı ve açık işler

MySQL fixture'ları kurulum türüne özel şemayı, firma izolasyonunu, modül yaşam döngüsünü, imzalı paketleri, çoklu mağaza yayını, stok rezervasyonunu, sipariş idempotency'sini, rol ve yetkileri, API token kapsamlarını, migration'ı, finans ölçütlerini ve sağlayıcı bağımsız aktarımı sınar. Son committe iade sınırı/tekrar engeli/stok iadesi testleri de var; sonuç beklenmektedir. Browser paketi gerçek HTTP oturum, CSRF, mod ayrımı, rol, mobil menü ve API erişimini kontrol eder. Bu liste bütün işlevlerin veya bütün saldırı senaryolarının test edildiği anlamına gelmez.

Görsel tasarım kabulü, kapsamlı güvenlik/yük testi, statik kalite denetimi, gerçek ödeme ve sağlayıcı API bağlantıları henüz doğrulanmadı. Entegrasyon fixture'ı gerçek sağlayıcı değildir. Üretime hazır onayı yoktur; tüm Core kriterleri geçmeden main'e birleştirilmemelidir. Açık işlerin tek envanteri FEATURES.md'dir.

- d5e215b66377e87d37757ecde94475bcb0f69631: PR CI başarılı (https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47839755886). Yeni şirket profili, güvenli silme ve parola kurtarma testleri bu committen sonraki çalışmada doğrulanmalıdır.

## Core tamamlama turu — 7 Aralık 2026

Aşağıdaki PR CI çalışmaları tamamlanmış ve başarılı olarak doğrulandı. Matris PHP 8.0/8.3 × personal/SaaS; PHP/JS, birim, MySQL ve Chromium kabul kontrollerini içerir.

| Commit | İçerik | CI |
|---|---|---|
| ec1948e | Firma profili, güvenli silme, oturum iptali | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47854525938) |
| 1b88908 | Kargo/belge yaşam döngüsü, kuponlar ve paket limitleri | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47855285979) |
| fcbcc82 | Gelen sipariş durum geçişleri ve varyasyonlar | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47855477833) |
| c3b7836 | E-posta parola kurtarma | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47855823694) |
| 06ee55a | E-posta doğrulama ve SaaS paket tanıtımı | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47856146198) |
| 7955509 | Şifreli modül durumu, migration ve rollback | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47856439969) |
| b5e280f | XLSX ürün aktarımı ve finans raporları | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47856840075) |
| c2ec78c | Sağlayıcı belge ve etiket arşivi | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47857166645) |
| c8625f0 | İmzalı SaaS ödeme bildirimi, fatura arşivi | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47857531165) |
| 7d4c929 | Transaction içi domain olayları ve test SQL düzeltmesi | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47858277968) |
| ae5927a | Dashboard kart genişlikleri | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47858430497) |
| 7f38696 | Kategori ağacı ve kart genişlik regresyonu | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47858692853) |
| 71cfeea | Belirsiz kuyruk işleri için güvenli mutabakat | [Başarılı](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47858966691) |
| 6451dbe | Ürün/varyasyon CSV/XLSX | [Sonuç bekliyor](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47859222251) |
| 6856813 | Denetim filtreleri ve çözülmemiş yayın tekrarı engeli | [Sonuç bekliyor](https://github.com/gokhanbdag-web/Kodpazar/actions/runs/47859473974) |

İlk kargo fixture'ı namespace yazım hatası ve ilk domain olay testi SQL tırnaklama hatası nedeniyle başarısız oldu; düzeltme commit'leri sonraki CI'da başarılı. Bu sonuçlar gerçek sağlayıcı tahsilatı, yasal belge üretimi, posta teslimatı, bağımsız güvenlik denetimi veya yük testi değildir. Core kabul kapısı açık. PR taslak kalır; main ve sağlayıcı modüllerine dokunulmaz.
