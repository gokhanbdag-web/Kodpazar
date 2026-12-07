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
