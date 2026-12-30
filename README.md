# KodPazar Core — geliştirme sürümü

**[852 oturumluk plan](ECOSYSTEM-COMPLETION-PLAN.md) · [Kaldığımız yer](SESSION-HANDOFF.md) · [Ortak anayasa](ECOSYSTEM-MASTER-PROMPT.md)**

Standalone PHP / MySQL, Türkçe yönetim paneli, Bootstrap 5.3.6, tek kaynak kodu. Bu paket gerçek çalışan Core kaynak kodu içerir; üretime hazır veya eksiksiz Core olarak onaylanmamıştır. Sağlayıcı adaptörleri içermez. Önce `FEATURES.md` ve `TEST-RESULTS.md` dosyalarını okuyun.

## Gereksinimler

- PHP 8.0 minimum; PHP 8.0–8.5 hedef uyumluluk aralığıdır. Doğrulanmış CI sonuçları TEST-RESULTS.md dosyasındadır; üretim için güvenlik desteği devam eden bir PHP sürümü tercih edin.
- `pdo_mysql`, `zip`, `sodium`, `dom`, `session`, `json` uzantıları.
- MySQL 8.0, InnoDB, boş veritabanı; veritabanına özel ayrı bir kullanıcı.
- HTTPS, PHP çalıştıran sunucu kullanıcısı, web kökü dışında yazılabilir özel dizin.
- PHP ile ZIP dosyası yüklemek için uygun `upload_max_filesize` ve `post_max_size` (en fazla 20 MiB paket).

## Kurulum

1. ZIP içindeki `KodPazar/` klasörünün **içeriğini** alan adının document root dizinine koyun; `index.php` kökte olmalı. `public` alt dizini gerekmez. Temiz tarayıcı adresleri için kökteki `.htaccess` dosyasını dağıtın; Apache/OpenLiteSpeed üzerinde vhost rewrite ve `.htaccess` işleme etkin olmalıdır. Nginx için yalnız kök `index.php` ve `panel/index.php` ön denetleyicilerini PHP'ye iletin; yalnız `.htaccess` dosyasında izin verilen sabit asset yollarını statik yayınlayın. Mevcut herhangi bir başka dosya/dizin, gizli nokta yolu, özel yapılandırma veya yedek HTTP erişimine kapalı olmalıdır. Kalan temiz URL'leri özgün REQUEST_URI ve query string ile kök `index.php`'ye yönlendirin; genel `try_files $uri $uri/` ile kaynak/kayıt dosyalarını yayımlamayın. SaaS ön yüzü `/`, platform girişi varsayılan `/admin`, müşteri `/login`, personel `/personnel/login`, panel `/panel/` adresindedir. Özel yönetici yolu korunur; eski varsayılan yönetici GET adresi temiz adrese yönlenir. Eski query rotaları ve API/webhook sözleşmeleri geriye uyumludur. CSS ve JS adresleri dosya içeriğinin SHA-256 özetiyle sürümlenir. Sunucunun belge kökünde `app`, `db`, `bin`, `tests`, `.github` ve Markdown dosyalarının HTTP erişimini sunucu ayarıyla engelleyin. `assets/` ve `index.php` erişilebilir kalmalı. Bu kaynak paketi sunucunun erişim politikası yerine geçmez.
2. Web kökü dışında, örneğin document root'un yanında `kodpazar-storage` oluşturun. Dizin yalnızca uygulamanın sistem kullanıcısına ait ve `0700` olmalı. `KODPAZAR_STORAGE` ortam değişkeni ile alternatif bir **mutlak**, web dışı dizin verilebilir; CLI ve web PHP aynı dizini kullanmalı. Özel dizini başka bir vhost üzerinden yayınlamayın.
3. Uygulamanın sistem kullanıcısıyla, proje kökünden `php bin/setup-key.php` komutunu çalıştırın. Üretilen tek kullanımlık kurulum anahtarını koruyun.
4. Alan adını HTTPS ile açın. Kişisel veya SaaS seçin; SaaS seçildiğinde paket yönetiminin etkin olup olmayacağını belirleyin. Boş MySQL veritabanı bilgilerini ve ilk yönetici hesabını girin. Kişisel modda tek firma, SaaS modunda platform yöneticisi oluşturulur. Kurulumdan sonra giriş yapın.
5. Paketli SaaS modunda önce paket tanımlayın; doğrulanmış ödeme ve tek kullanımlık aktivasyon sonrasında firma/abonelik oluşturulur (BILLING.md); modül erişimleri paket bazındadır. Ücretsiz SaaS modunda paket/abonelik gerekmez; kurulu ve sistemde etkin modüller firma bazında etkinleştirilebilir. Ücretsiz başvuru için e-posta teslimatını yapılandırın. Süper yönetici paket yönetimini sonradan değiştirebilir; geçmiş kayıtlar korunur. Kişisel modda abonelik tabloları oluşturulmaz.

Kurulum hata verirse yarım kalmış veritabanını otomatik silmez. Yeni bir boş test veritabanıyla yeniden deneyin. Mevcut kurulumları güncellemeden önce veritabanı yedeği alın, bakım modunda `php bin/migrate.php` çalıştırın. Yeni kurulumlar ortak migration dosyalarını otomatik uygular. Kurulum modu değiştirme migrasyonu henüz yoktur.

## Hesap kurtarma

Sunucu yöneticisi, uygulamanın sistem kullanıcısı olarak `php bin/reset-password.php email` komutuna yeni parolayı güvenli standart giriş üzerinden iletebilir. Parolayı komut satırı argümanı veya shell geçmişinde saklamayın. Mevcut oturumlar parola değiştiğinde geçersiz olur. E-posta ile kurtarma için web PHP ortamına `KODPAZAR_MAIL_FROM` geçerli gönderici adresini tanımlayın ve sunucunun güvenli posta aktarımını yapılandırın. Ayar yoksa kurtarma rotası kapalı kalır. Gerçek e-posta teslimatını kurulumda test edin. Kodlar e-postada iletilir, URL'ye veya loglara yazılmaz.

## Modül yükleme ve imza

Modüller web kökü dışındaki özel dizinde tutulur. Yalnızca güvenilir geliştiricinin imzaladığı PHP kodunu yükleyin; PHP modülleri süreç ile aynı yetkilerle çalışır, sandbox değildir.

- Güvenli, tercihen çevrimdışı bir sistemde `php bin/module-key.php /private/module-keys` ile anahtar çifti oluşturun. Özel anahtarı uygulama sunucusuna göndermeyin.
- Sadece `module-public.key` dosyasını uygulamanın özel depolama dizinine kopyalayın.
- Paketi `php bin/sign-module.php module.zip /private/module-keys/module-secret.key` ile imzalayın.
- Yönetim panelinden ZIP ve üretilen Base64 imzayı yükleyin. Modül pasif kurulur; etkinleştirme ayrı işlemdir. SaaS modunda yalnız platform yöneticisi yükleyebilir; paketli SaaS'ta paket izni ve firma aktivasyonu, ücretsiz SaaS'ta yalnız firma aktivasyonu ve bağımlılık koşulları gerekir.
- Güncelleme için modülü pasifleştirin ve daha yüksek sürümü yükleyin. Eski paket sürümü depoda kalır. Pasif modül, kayıtlı ve yerel dosyası bulunan önceki sürüme geri alınabilir. Modüle özgü şifreli bağlantı state migration/rollback sözleşmesi SDK.md'de tanımlıdır; gerçek sağlayıcı paketi kabulü ayrıca gerekir. Kaldırma mevcut bağlantı ve iş kayıtlarını korur; paket görünmez olur.

`SDK.md` adaptör sözleşmesini açıklar. Bu pakette hazır sağlayıcı modülü bulunmaz.

## SaaS ödeme bildirimi

İsteğe bağlı imzalı ödeme bildirimi için `KODPAZAR_BILLING_WEBHOOK_KEY` (32 rastgele baytın 64 haneli hex karşılığı) sunucu ortamında yapılandırılır. Yalnız gerçek tahsilatı doğrulayan güvenilir sunucu tarafı ödeme köprüsü bu uç noktayı kullanabilir. Sağlayıcı sözleşmesi SDK.md'de bulunur; hazır ödeme sağlayıcısı/checkout bu pakete dahil değildir. Kişisel kurulumda rota ve tablolar kapalıdır.

## Kuyruk

`php bin/worker.php` en çok 100 uygun işi işler. Aynı anda ikinci worker çalışmasını dosya kilidi önler. Üretim ortamında servis yöneticisi/queue runner ile düzenli çalıştırılmalıdır; burada sunucu servisi kurulmamıştır. Cron zorunlu değildir. Sağlayıcı çağrısı sonucu belirsizse otomatik tekrar yerine `review` durumuna alınır. Bir saatten eski `running` işleri otomatik olarak `review` durumuna alınır; uzak sonuç elle doğrulanmalıdır. Bağlantı testi, doğrulanmış webhook giriş sözleşmesi, dinamik işlemler, güvenli yeniden deneme ve ürün/sipariş içe alma kuyruğu Core'da mevcuttur. Gerçek uzak API doğrulaması sağlayıcı modüllerine bağlıdır.

## Testler

```
find . -name '*.php' -print0 | xargs -0 -n1 php -l
node --check assets/app.js
php tests/unit.php
```

Ayrı **boş** test veritabanlarında `MYSQL_HOST`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD` ortam değişkenlerini vererek `php tests/mysql.php personal`, `php tests/mysql.php saas` ve `php tests/free-saas.php` çalıştırın. Her kurulum için ayrı özel depolama dizini kullanın. GitHub Actions PHP 8.0, 8.1, 8.2, 8.3, 8.4 ve 8.5 sürümlerinde üç kurulum modeli için gerçek PHP sürümü/uzantıları, sözdizimi, mimari, birim, MySQL ve Playwright Chromium HTTP/tarayıcı kontrollerini çalıştırır. Her Push ve PR için 18 job, toplam 36 job bulunur. Doğrulanmış sonuç ve son commit durumunu TEST-RESULTS.md ile PR #8 üzerinden takip edin.

Core 15/15'in bu diliminde kanıt kapıları güçlendirilmektedir: PR'de fiilen checkout edilen kaynak SHA'sı beklenen çalışma dalı head'iyle eşleşmeli; tarayıcı hataları yardımcı bağlamlar ve son adımlar dahil izlenmeli; ekran raporları ve görüntü hash'leri aynı SHA/run/PHP/model ile bağlanıp modelin zorunlu rol grupları ve 360/768/1440px kapsamı doğrulanmalıdır. Yeni commit'in gerçek CI, artifact ve manuel incelemesi TEST-RESULTS.md'de ayrı kaydedilir; bu açıklama başarılı çalıştırma veya Core 15 kapanışı değildir.

## Durum

Bu sürüm Core'un önemli bölümlerini uygular: çok kalemli sipariş ve stok rezervasyonu, özel roller, dinamik modül işlemleri/raporları, sürümlü Core ve SaaS migration'ları, temel REST API, doğrulanmış webhook giriş sözleşmesi, modül rollback, ürün görselleri, CSV, gelen veri inceleme kuyruğu, manuel doğrulanmış iade, SaaS ödeme kaydı ve deneme başvurusu. Otomatik tahsilat, tam fatura/gönderi/iade durum akışı, gelişmiş veri aktarımı, rapor dışa aktarımı, modül veri migration'ı ve kapsamlı güvenlik/kalite kabulü açık olduğundan üretime hazır değildir. FEATURES.md yetkili kapsam ve eksik listesi olarak kullanılmalıdır.

Bootstrap, MIT lisanslı yerel üçüncü taraf kütüphanesidir; dağıtım dosyalarının lisans başlıkları korunmuştur. Core için tema ve dil yönetimi yoktur.

Worker ayrıca isteğe bağlı rezervasyon süresi dolmuş yerel bekleyen siparişleri, ödeme ve stok durumunu transaction içinde yeniden doğrulayarak iptal eder. Dış siparişleri otomatik iptal etmez. Süre sonu işlemi düzenli worker çalışmasına bağlıdır.

Bildirim e-postaları varsayılan olarak kapalıdır; kullanıcı tercihinden açılır. CLI worker gönderim kuyruğunu işler. KODPAZAR_MAIL_FROM ve yapılandırılmış yerel MTA gereklidir. `accepted` posta taşıyıcısının kabulüdür; gerçek teslimat değildir. Kesintide `sending` kalan kayıt otomatik tekrarlanmaz.

## Bakım ve denetim kayıtları (sunucu yöneticisi)

`php bin/maintenance.php on` mevcut web/worker işlemlerinin bitmesini bekler; yeni istekler 503 alır. `php bin/maintenance.php off` erişimi açar. `status` mevcut durumu bildirir. Bakım sırasında sağlayıcı webhook'larının yeniden teslimi sağlayıcıya bağlıdır; uzun bakım öncesi bağlantıları gözden geçirin. CLI migration ve diğer yönetim komutları ayrıca koordine edilmelidir.

`php bin/audit-retention.php 730` iki yıldan eski denetim kayıtlarının sayısını gösterir. Önce yedek alıp bakım modunu açtıktan sonra `php bin/audit-retention.php 730 --apply` en fazla 10000 eski kaydı siler ve denetim kaydı bırakır. Saklama süresi yasal/işletme yükümlülüklerine göre belirlenmelidir; otomatik silme yapılmaz.

## Şifreli kurulum yedeği (CLI)

Sunucu yöneticisi, güvenli bir ortamda ayrı 32 bayt rastgele yedekleme anahtarını (64 hex karakter) `KODPAZAR_BACKUP_KEY` ortam değişkenine yüklemelidir. Anahtarı arşivden ayrı saklayın; kaybı geri yüklemeyi engeller. Önce `php bin/maintenance.php on`, ardından `php bin/backup.php create nightly-01`. Çıktı özel depolamadaki `backups/nightly-01.kpb` dosyasıdır. Yedek mevcut dosyayı ezmez. Başarılı yedekten sonra `php bin/maintenance.php off`. Arşivi güvenli uzak depoya kopyalayın.

Geri yükleme: aynı Core sürümünü hazırlayın; **yeni boş MySQL veritabanı ve yeni web kökü dışı özel depolama dizini** kullanın. Yeni DB'nin host, port, database, username, password alanlarını içeren, yalnız sunucu sahibinin okuyabildiği JSON dosyasını oluşturun. KODPAZAR_STORAGE yeni dizine ayarlanmışken bakım açın ve `php bin/backup.php restore /private/old.kpb /private/target-db.json` çalıştırın. Mevcut kurulum/DB asla ezilmez. Geri yükleme sırasında hata olursa hedefi inceleyip yeni boş hedefle başlayın; DDL atomik değildir. Başarılı geri yükleme sonrasında bakım açık kalır, veri ve bağlantı kontrollerinden sonra açın. Aynı Core sürümü ve güvenilir modül paketleri gereklidir. Webhook sırları, dış ortam değişkenleri, MTA, Core kaynak sürümü ve özel sunucu yapılandırması ayrıca yedeklenmelidir. Özel modül tabloları InnoDB olmalıdır; view/trigger desteklenmez. Diğer CLI ve doğrudan SQL işlemlerini bakım sırasında durdurun. Arşiv şifreli, fakat geçici hazırlık dosyaları 0700 özel dizindedir; kesinti sonrası artık stage dizinlerini kontrol edin.

Core 1.0.2 adayında genişletilmiş sağlayıcı sözleşmeleri ve merkezi katalog geçişi PR #8 kapsamında geliştirilmektedir. GLOBAL-CATALOG.md merkezi Türkçe taksonomi, kayıpsız geçiş, marka ve sağlayıcı eşleştirmesi ile bakım kontrollü kalıcı aktivasyonun yetkili operatör rehberidir. Eski katalog kilidi ilk kurulum/migration sonrasında varsayılan kapalıdır; gerçek veri, restore ve adaptör uyumu doğrulanmadan açılmaz. Ücretsiz SaaS, ücretli SaaS ve kişisel kurulum ayrımı korunur. Güncel CI için ilgili PR kesin head'i ve TEST-RESULTS.md esas alınır; yeşil CI gerçek sağlayıcı veya üretim kabulü değildir.

### Güvenli otomatik veritabanı güncellemesi (C15-B)

Güvenilir dağıtım sonrasında `php bin/schema-update.php` komutunu sunucu dağıtım süreci otomatik çalıştırabilir. Şifreli yedek anahtarı ve isteğe bağlı HTTPS operatör ekranının bağımsız yetki anahtarı için [OPERATIONS.md](OPERATIONS.md) bölümüne bakın. Mevcut CLI kurtarma ve imzalı Core sürüm akışı korunur. Bu yeni yolun CI ve canlı sunucu yapılandırma kabulü henüz tamamlanmadı.
