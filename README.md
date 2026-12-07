# KodPazar Core — geliştirme sürümü

Standalone PHP / MySQL, Türkçe yönetim paneli, Bootstrap 5.3.6, tek kaynak kodu. Bu paket gerçek çalışan Core kaynak kodu içerir; üretime hazır veya eksiksiz Core olarak onaylanmamıştır. Sağlayıcı adaptörleri içermez. Önce `FEATURES.md` ve `TEST-RESULTS.md` dosyalarını okuyun.

## Gereksinimler

- PHP 8.0+ (yerel sözdizimi kontrolü PHP 8.4 üzerinde; üretim için güvenlik desteği devam eden bir PHP sürümü tercih edin).
- `pdo_mysql`, `zip`, `sodium`, `session`, `json` uzantıları.
- MySQL 8.0, InnoDB, boş veritabanı; veritabanına özel ayrı bir kullanıcı.
- HTTPS, PHP çalıştıran sunucu kullanıcısı, web kökü dışında yazılabilir özel dizin.
- PHP ile ZIP dosyası yüklemek için uygun `upload_max_filesize` ve `post_max_size` (en fazla 20 MiB paket).

## Kurulum

1. ZIP içindeki `KodPazar/` klasörünün **içeriğini** alan adının document root dizinine koyun; `index.php` kökte olmalı. `public` alt dizini veya URL rewrite gerekmez. Sunucunun belge kökünde `app`, `db`, `bin`, `tests`, `.github` ve Markdown dosyalarının HTTP erişimini sunucu ayarıyla engelleyin. `assets/` ve `index.php` erişilebilir kalmalı. Bu kaynak paketi sunucunun erişim politikası yerine geçmez.
2. Web kökü dışında, örneğin document root'un yanında `kodpazar-storage` oluşturun. Dizin yalnızca uygulamanın sistem kullanıcısına ait ve `0700` olmalı. `KODPAZAR_STORAGE` ortam değişkeni ile alternatif bir **mutlak**, web dışı dizin verilebilir; CLI ve web PHP aynı dizini kullanmalı. Özel dizini başka bir vhost üzerinden yayınlamayın.
3. Uygulamanın sistem kullanıcısıyla, proje kökünden `php bin/setup-key.php` komutunu çalıştırın. Üretilen tek kullanımlık kurulum anahtarını koruyun.
4. Alan adını HTTPS ile açın. Kişisel veya SaaS seçin, boş MySQL veritabanı bilgilerini ve ilk yönetici hesabını girin. Kişisel modda tek firma oluşturulur; SaaS modunda platform yöneticisi oluşturulur. Kurulumdan sonra giriş yapın.
5. SaaS modunda önce paket, firma ve abonelik oluşturun. Modül erişimleri paket bazında verilir. Kişisel modda abonelik tabloları oluşturulmaz.

Kurulum hata verirse yarım kalmış veritabanını otomatik silmez. Yeni bir boş test veritabanıyla yeniden deneyin. Mevcut kurulumları güncellemeden önce veritabanı yedeği alın, bakım modunda `php bin/migrate.php` çalıştırın. Yeni kurulumlar ortak migration dosyalarını otomatik uygular. Kurulum modu değiştirme migrasyonu henüz yoktur.

## Modül yükleme ve imza

Modüller web kökü dışındaki özel dizinde tutulur. Yalnızca güvenilir geliştiricinin imzaladığı PHP kodunu yükleyin; PHP modülleri süreç ile aynı yetkilerle çalışır, sandbox değildir.

- Güvenli, tercihen çevrimdışı bir sistemde `php bin/module-key.php /private/module-keys` ile anahtar çifti oluşturun. Özel anahtarı uygulama sunucusuna göndermeyin.
- Sadece `module-public.key` dosyasını uygulamanın özel depolama dizinine kopyalayın.
- Paketi `php bin/sign-module.php module.zip /private/module-keys/module-secret.key` ile imzalayın.
- Yönetim panelinden ZIP ve üretilen Base64 imzayı yükleyin. Modül pasif kurulur; etkinleştirme ayrı işlemdir. SaaS modunda yalnız platform yöneticisi yükleyebilir; firma bazında paket izni ve aktivasyon gerekir.
- Güncelleme için modülü pasifleştirin ve daha yüksek sürümü yükleyin. Eski paket sürümü depoda kalır. Otomatik rollback/migration henüz yoktur. Kaldırma mevcut bağlantı ve iş kayıtlarını korur; paket görünmez olur.

`SDK.md` adaptör sözleşmesini açıklar. Bu pakette hazır sağlayıcı modülü bulunmaz.

## Kuyruk

`php bin/worker.php` en çok 100 uygun işi işler. Aynı anda ikinci worker çalışmasını dosya kilidi önler. Üretim ortamında servis yöneticisi/queue runner ile düzenli çalıştırılmalıdır; burada sunucu servisi kurulmamıştır. Cron zorunlu değildir. Sağlayıcı çağrısı sonucu belirsizse otomatik tekrar yerine `review` durumuna alınır. Bir saatten eski `running` işleri otomatik olarak `review` durumuna alınır; uzak sonuç elle doğrulanmalıdır. Sağlayıcı kimlik doğrulama testi, webhook ve sorgulama süreçleri gerçek modüllerle geliştirilmelidir.

## Testler

```
find . -name '*.php' -print0 | xargs -0 -n1 php -l
node --check assets/app.js
php tests/unit.php
```

Ayrı **boş** test veritabanlarında `MYSQL_HOST`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD` ortam değişkenlerini vererek `php tests/mysql.php personal` ve `php tests/mysql.php saas` çalıştırın. Aynı veritabanını iki kurulum için kullanmayın. GitHub Actions dosyası PHP 8.0/8.3 ve her iki mod için MySQL testi çalıştıracak şekilde hazırdır; henüz CI çalışması yoktur.

## Durum

Bu sürüm Core'un önemli bölümlerini uygular, fakat ticari SaaS ödeme/abonelik tahsilatı, tam sipariş/fatura/gönderi veri modeli, gelişmiş raporlama, güvenlik denetimi, tam ürün/stok senkronizasyonu, webhook, genel REST API, migration/rollback ve diğer eksikler sebebiyle üretime alınmamalıdır. Entegrasyonlara geçiş için önce bu eksikler ve gerçek MySQL kabul testleri kapatılmalıdır.

Bootstrap, MIT lisanslı yerel üçüncü taraf kütüphanesidir; dağıtım dosyalarının lisans başlıkları korunmuştur. Core için tema ve dil yönetimi yoktur.
