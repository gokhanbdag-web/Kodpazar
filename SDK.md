# Core modül sözleşmesi

## Core 1.0.2 uyumluluk matrisi

| Yüzey | Sürüm ve sınır | Doğrulama |
|---|---|---|
| Kurulum | PHP 8.0–8.5, MySQL 8.0. Kişisel modda `1.0.0` tabanı ve 86 ortak SQL geçişi, iki SaaS modunda aynı taban, 86 ortak ve 19 SaaS geçişi. Son ortak kayıt `3.83.0-core`, son SaaS kaydı `3.86.0-saas`. | `tests/core-contracts.php` kurulumdan sonra gerçek `schema_versions` kayıtlarını dağıtımdaki SQL dosyaları ve bekleyen geçişlerle karşılaştırır. Ücretsiz SaaS'ta paket işlemleri kapalıdır. |
| REST v1 ve çıkış olayları | `openapi.json` 1.0.1, 11 kaynak, 34 yöntem/kaynak çifti, 22 erişim kapsamı. URL ve yöntemler korunur. | `tests/unit.php` ve `tests/core-contracts.php` rota, erişim, yanıt, olay ve şema eşleşmelerini denetler. |
| Gelen bildirimler | `openapi-provider-webhook.json` 1.0.0 ile doğrulanmış sağlayıcı işi kuyruğa alınır (202). `openapi-billing-webhook.json` 1.0.0 ile ücretli SaaS tahsilat bildirimi işlenir (200). | Üç belge OpenAPI 3.1 doğrulamasından ayrı ayrı geçmelidir. Sağlayıcı ve ödeme bildirimlerinin doğrulama kuralları ayrıdır. |
| Modül SDK | `Adapter::execute`, `WebhookAdapter::verifyWebhook`, `StateMigrationAdapter::migrateState` imzaları korunur. Önceki adaptörlerde merkezi katalog ve otomatik sayfalama kapalı kalır. | `tests/core-contracts.php` belge örneği, asgari sürüm ve arayüzleri, kurulum testleri imzalı paketler ve gerçek yerel iş kuyruğunu sınar. |

Modülün `version` alanı üç sayısal bileşenle en fazla 30 karakterdir. `core_min` ve `php_min` bir ila üç sayısal bileşenden oluşur, her bileşen en fazla altı basamaktır. Yükleme, etkinleştirme ve sürüme dönüşte boş veya bozuk asgari sürüm bildirimleri reddedilir. Eski manifestlerde bu alanları sürüm geçişinden önce denetleyin.

## H01 için kaynak aktarımı

Core inceleme tabanı `2c8ee876619c660dcbcfcb9caf2f5f4bfcfd52af`, PR #9 kaynağı `19d61eb35d3e5e9eea6a50d604cc24f65b973cc5` ve ortak ata `6efff62dfc9e752a3cc451b900044af017ac172a`. Bu iki uçta 69 dosya farklıdır. PR #9'un ortak ataya eklediği değişiklikler 18 dosyayla sınırlıdır. Üç OpenAPI dosyası ve 104 SQL geçişi o iki uçta eşitti. Sonraki Core sözleşme düzeltmelerini koruyun.

1. H01'e kabul edilen Core sürümünden başlayın. Ortak atadan PR #9'a farkı yeniden çıkarın. `FEATURES.md` ve `TEST-RESULTS.md` kayıtlarını elle uzlaştırın. Core'un geçiş korumalarını, API/SDK belgelerini ve testlerini saklayın.
2. Beş `CoreApplication*` sınıfı, `Migrations.php` ekleri ve on tablo kuran `3.84.0-core` ile `3.85.0-core` dosyalarını bir arada inceleyin. Kimlik çakışmasını denetleyin. Onaylı kaynak, mağaza ve hedef ayrımını doğrulayın. `provision()` yalnız doğrulanmış hizmet kimliği kabul eder. İstek gövdesinden güvenilir kimlik üretmeyin.
3. `tests/core-app-schema.php`, iki kurulum testi, Session 12 geri yükleme ve Session 13 eşzamanlılık testleriyle yardımcı sürecini uyarlayın. Session 8 ödeme tarih sınamasıyla güncel Core kapsamını birlikte koruyun. Üç kurulum modunda eski veri, kesilmiş geçiş, tekrar çalıştırma ve yetki testlerini yeni H01 kaynağında çalıştırın. PR #9 uygulama kodu ve iki ek geçiş Core 1.0.2'ye dahil değildir.

## Modül paketi

Modül ZIP kökünde `manifest.json` ve `adapter.php` bulunmalıdır. Ek PHP sınıfları ve dosyalar modül içinde paketlenebilir. Modülün PHP kodu güvenilir olmalı; süreçten izole edilmez. Bağımlılık bildirimi ve sürüm aralığı kontrolü desteklenir. Bağlantıya özel şifreli modül state migration sözleşmesi aşağıdadır. Manifest ile dinamik işlem formu ve dashboard ölçütü bildirme desteklenir; bildirimli özel sayfa sözleşmesi desteklenir.

```json
{
  "id": "example-module",
  "name": "Örnek modül",
  "type": "marketplace",
  "version": "1.0.0",
  "core_min": "1.0.0",
  "php_min": "8.0",
  "entrypoint": "adapter.php",
  "capabilities": ["publish_product"],
  "fields": {"api_key": {"label": "API anahtarı", "secret": true, "required": true}}
}
```

`type`: `marketplace`, `invoice`, `shipping`. Kimlik küçük ASCII harf, sayı, tire içermeli ve harfle başlamalı. Entegrasyon ayar alanları manifestten üretilir. Core, kurulu ve etkin modülleri sorgulayıp menü, bağlantı ekranı, ürün yayınlama hedefleri ve genel dashboard istatistiklerini otomatik oluşturur.

`adapter.php` dosyası `KodPazar\Modules\Adapter` arayüzünü uygulayan bir nesne döndürmelidir. Arayüz:

```php
public function execute(string $operation, array $credentials, array $payload, string $idempotencyKey): array;
```

- `publish_product`: `product`, `variants` (kullanılabilir stok), `price_override`, `mappings` ve `product_id` alanları. Dönüş: `status` (`submitted`, `published`, `pending`, `rejected`) ve isteğe bağlı `external_id`.
- `create_document`: `record_id`, `order_id`, `kind`, `order`, `items`. Dönüş: `status` (`submitted`, `completed`, `pending`, `rejected`), `external_id`. Aşağıdaki sipariş veri sözleşmesi müşteri ve vergi alanlarını açıklar; gerçek fatura kesme için yasal/sağlayıcı doğrulaması gereklidir.
- `create_shipment`: `record_id`, `order_id`, `order`, `items`, `kind`. Dönüş: `status`, `external_id`, `tracking_number`. Alıcı adresi/desi alanları aşağıdaki sipariş veri sözleşmesinde yer alır.

Başarısız veya belirsiz dış işlemde exception atın. Gerçek API çağrıları için idempotency anahtarını kullanın veya sağlayıcının sorgulama/uzlaştırma kurallarına uygun güvenli mekanizma geliştirin. Üretimde sahte başarılı sonuç döndürmeyin. Test adaptörü yalnız test dosyasında oluşturulur ve dağıtımda kurulu değildir. Core veritabanına doğrudan müdahale etmeyin.

## Stok ve fiyat değişiklikleri

Modül manifestinde `sync_stock` ve/veya `sync_price` yeteneği bildirilirse etkin ve yayında olan ilgili mağaza listeleri için Core otomatik iş oluşturur. Payload, güncel `product`, `variants`, `external_id`, `price_override`, `product_id` ve `mappings` alanlarını içerir. Adaptör yalnızca uzak güncellemenin tamamlandığı doğrulanınca `{"status":"completed"}` döndürür. Belirsiz sonuçlar incelemeye alınır; kör yeniden deneme yapılmaz. Modül ve bağlantı yeniden etkinleştirildiğinde yayımlanmış listeler için yeni senkronizasyon işleri oluşturulur. Paket değişiklikleri sonrasındaki yeniden senkronizasyon henüz tamamlanmadı.

## Sipariş veri sözleşmesi

Belge ve gönderi işleri artık `details` (müşteri, vergi bilgileri, fatura/teslimat adresi, ölçüler, maliyet alanları) ve her `items` satırında `warehouse_id`, `vat_rate`, `vat_total` içerir. Satış birim fiyatları KDV dahildir. Eksik zorunlu adres veya müşteri alanları olan siparişler iş kuyruğuna alınmaz. Mükellef sorgulama ve sağlayıcıya özgü yasal belge doğrulaması henüz tamamlanmamıştır.

## Dinamik modül raporları

Manifestte isteğe bağlı `reports` listesi: örneğin `[{"key":"sent_count","label":"Gönderiler","aggregate":"sum","format":"number"}]`. Ölçüt türü `sum` (seçili dönemde toplam) veya `latest` (her etkin bağlantının en son değeri, ardından toplam); format `number` veya `money`. Adaptör sonucu `metrics` nesnesiyle bildirilir: `{"status":"completed","metrics":{"sent_count":1}}`. Ondalık değerler string olmalıdır. Bilinmeyen ölçüt veya geçersiz veri kabul edilmez. Core yalnız kurulu, aktif ve yetkili modüllerin kayıtlı ölçütlerini görüntüler, keyfi SQL veya HTML çalıştırmaz. Yeni modüller kullanıcı düzenine otomatik eklenir.

## Güvenli yeniden deneme

Adaptör yalnız isteğin uzak sisteme ulaşmadığından emin olduğunda veya sağlayıcı aynı idempotency anahtarıyla güvenli tekrarı garanti ettiğinde `KodPazar\\Modules\\SafeRetry` atabilir. Core aynı iş anahtarıyla en fazla beş deneme yapar. Diğer hatalar ve belirsiz işlemler incelemeye alınır. Modül sürüm geri alma sadece pasif modülde, kayıtlı ve yerel paketi bulunan sürümlere yapılır. Modül state sürümü değişirse migration/rollback sözleşmesi uygulanır.

## Dinamik modül işlemleri

`actions` manifest listesi örneği: `[{"operation":"lookup_remote","label":"Sorgula","fields":{"query":{"label":"Kimlik","type":"text"}}}]`. İşlem adı capabilities içinde bulunmalıdır; Core'a ayrılmış adlar yeniden tanımlanamaz. Alan türleri text, number, date, textarea, select, multiselect, rows, file; required varsayılan true. En fazla 160 özel işlem, 60 sayfa ve işlem başına 40 alan. Satır listesi JSON, en fazla 50 satır ve 12 alt alan; iç içe rows/file yasak. Normal metin 4096, textarea 16384 bayt; normalize toplam JSON 131072 bayt. Core formu yalnız yetkili, aktif modülde üretir. Sonuç `{"status":"completed","data":{"Durum":"Başarılı"}}` gibi, yalnız gösterilmesi güvenli skaler değerler içermelidir; kimlik doğrulama bilgilerini veya kişisel verileri data içinde döndürmeyin. `test_connection` yeteneği varsa hesap başına test butonu görünür. Test işi gerçekten adapter çalıştırır, sahte başarı yoktur.

## Webhook ve REST API

`webhook_event` yeteneği bildiren adaptör `WebhookAdapter` arayüzünü uygulamalıdır. `verifyWebhook($credentials,$headers,$rawBody)` sağlayıcının gerçek imzasını, hesap kapsamını ve tekrar saldırısı kurallarını doğrular; geçersizde null, başarılıysa event_id ve payload döndürür. Core aynı bağlantı/olay kimliğini yalnız bir kez kuyruğa alır. URL `index.php?r=webhook&connection_id=...`. Ürün/sipariş/stok REST uçları `index.php?r=api/v1/products`, `api/v1/orders`, `api/v1/stock`; Authorization: Bearer kp_... başlığı, sahip tarafından üretilen kapsamlı firma tokeni gerekir. GET için after ile 100 kayıt sayfalama, ürün/sipariş POST için JSON. Token yalnız oluşturulurken gösterilir.

## Ürün görselleri

Yayınlama payload'ındaki `images` alanı sıralı ürün/varyasyon görsel kayıtları içerir: id, variant_id, mime, bytes, position, local_path. İmzalı adaptör bu özel dosyayı okuyup sağlayıcının yükleme API'sini kullanabilir. Dosya yolunu uzak sisteme veya loglara göndermez. Herkese açık URL zorunlu olan sağlayıcılar için marketplace manifestinde public_product_images opt-in vardır; Core tarafından üretilen erişim sınırları kullanılmalı, özel dosya yolu veya sır yayımlanmamalıdır. Gerçek sağlayıcı URL kabulü ayrı doğrulanır.

## Gelen ürün ve siparişler

`import_products` ve `import_orders` yetenekleri Core'da özel işlemlerdir. Payload: `cursor` (ilk çağrı boş). Yanıt: `status=completed`, en fazla 100 `records`, isteğe bağlı `next_cursor`. Ürün kaydı: external_id, sku, name, price, cost (isteğe bağlı), barcode, description. Sipariş: external_id, status (pending veya paid), lines [{sku, quantity, price, vat_rate}], details (OrderData sözleşmesi). Core kayıtları inceleme kuyruğuna alır; açık onay olmadan mevcut SKU veya stok değişmez. Sipariş kaynak kimliği bağlantıya özeldir. Aynı kayıt ikinci kez uygulanmaz. Aşağıdaki durum uzlaştırması ve varyasyon sözleşmesi desteklenir; gerçek sağlayıcı testi ayrıca gereklidir.

## Belge ve gönderi yaşam döngüsü

`document_status`, `cancel_document`, `shipment_status`, `cancel_shipment` Core'a ayrılmış yeteneklerdir. Payload `record_id`, `order_id`, `external_id` içerir. Yanıt yalnız doğrulanmış uzak durumu bildirmelidir: submitted, pending, completed, rejected, cancelled; gönderiler için ayrıca in_transit, delivered, returned ve isteğe bağlı tracking_number. Core iptal isteğini gerçek iptal saymaz; adapter sonucu bekler. Belge/gönderi oluşturma payload'ında `seller` firma profili de bulunur. Gerçek yasal işlem veya dosya üretimi modülün sorumluluğundadır.

### Sipariş durum uzlaştırması ve varyasyonlar

Ürün içe alımında isteğe bağlı `variants` (sku, barcode, price, attributes nesnesi) listesi kabul edilir. Mevcut ürüne bağlamada her SKU açıkça eşleşmelidir; yerel ürün üzerine yazılmaz. Daha önce aktarılmış siparişin güncel durumu, kaynak kimliği ve tüm SKU/adet/fiyat/KDV satırları eşleşirse bekleyen sipariş otomatik ödenir veya iptal edilir. Ödenmiş siparişin kanal iptali, para iadesi ve fiziksel ürün durumu bilinmediğinden incelemeye alınır; otomatik stok dönüşü yoktur. Adaptör doğrulanmış güncel durumu bildirmelidir.

## Modül veri saklama ve migration

Manifest `state_version` pozitif tam sayı ile bağlantıya özel şifreli JSON state kullanır. Worker `module_state` payload alanında mevcut state'i verir; başarılı sonuçta `module_state` nesnesi döndürülürse aynı iş transaction'ında saklanır (256 KiB sınırı). Kimlik bilgileri ayrı şifreli bağlantı alanlarındadır. Sürüm yükleme/geri alma sırasında hedef paketin `StateMigrationAdapter::migrateState(array $state,int $fromVersion,int $toVersion):array` işlevi tüm bağlantıların state'ini atomik dönüştürür. Bu saf dönüşüm uzak API veya SQL çağırmamalıdır. Desteklenmeyen geri alma veya dönüşüm hatası eski sürümü/veriyi korur. Kaldırma bağlantı state'ini korur; yeni kurulum farklı şemayla gelirse aynı sözleşme geçerlidir. İmzalı PHP modülleri güvenilir olmalıdır; bu sözleşme PHP sandbox değildir.

### Sağlayıcı dosyaları

Belge veya gönderi oluşturma/durum/iptal sonucunda isteğe bağlı `files` nesnesi: belge için `pdf`, `ubl`; gönderi için `label_pdf`, `label_png`. Değerler Base64 kodlu gerçek sağlayıcı dosyalarıdır (dosya başına 2 MiB). Core dosya türünü ve sınırları kontrol eder, UBL'de DTD/entity reddeder, SHA-256 ile tekrarları önler ve yalnız etkin bağlantı sahibi firmanın yetkili ekranından indirmeye izin verir. UBL kontrolü yapısaldır, yasal imza veya GİB onayı yerine geçmez. Core belge ya da barkod uydurmaz.

## SaaS ödeme bildirimi (yalnız paketli SaaS)

Bu sözleşme herhangi bir gerçek ödeme kuruluşu adaptörü değildir. Güvenilir ödeme köprüsü `index.php?r=billing-webhook` adresine JSON olarak `event_id`, `reference`, `currency` (`TRY`), `status` (`paid`, `failed`, `cancelled`), `amount` (ondalık metin), `plan_id` (tam sayı) ve `months` (1 veya 12) gönderir. Satın alma için `intent_id` (64 küçük harfli hex karakter), abonelik ödemesi için `payment_id` (pozitif tam sayı) kullanılır. Bu iki kimlikten yalnız biri gönderilmelidir. `paid` ancak gerçek tahsilat doğrulandıktan sonra gönderilir. `X-KP-Timestamp` Unix saniyesi ve `X-KP-Signature` küçük harf hex HMAC-SHA256, mesaj `timestamp + '.' + rawBody`, anahtar `KODPAZAR_BILLING_WEBHOOK_KEY` 64 hex karakterinin binary karşılığı. Beş dakika tolerans, aynı olay ve tutar doğrulaması, idempotent yenileme. Anahtar yalnız sunucularda saklanır. Ödeme köprüsü kuruluşun imza doğrulamasını ve gerçek ödeme durumunu bağımsız yapmalıdır; istemci bu anahtara erişemez. Sağlayıcı seçilmeden gerçek checkout/tahsilat yoktur. Platform yöneticisi kesilmiş gerçek fatura PDF'ini doğrulanmış ödemeye ekler; Core yasal fatura uydurmaz.

## Domain olayları

Manifest `events` listesi ile `catalog.created`, `catalog.updated`, `catalog.variant_added`, `catalog.variant_updated`, `stock.changed`, `stock.reserved`, `stock.low`, `return.requested`, `fulfillment.review`, `order.created`, `order.paid`, `order.cancelled`, `order.returned` olaylarına abone olunabilir. `domain_event` yeteneği zorunludur. İş payload'ı `event_id`, `event_type`, `data` içerir; kullanıcı kişisel bilgileri veya API parolası gönderilmez. Olay ve etkin bağlantılara teslim işleri kaynak değişiklikle aynı transaction'da kaydedilir. Adaptör doğrulanmış işlem için `status=completed` döndürür, yeniden denemelerde idempotency anahtarını kullanır. Kapalı bağlantılara eski olaylar otomatik replay edilmez; stok/fiyat resync ayrı sözleşmedir.

## Merkezi nitelikler

Yayınlama ve senkronizasyon payload'ında product_attributes alanı nitelik ve değer ID/ad çiftlerini, variants[].attribute_values alanı merkezi nitelik ID → değer ID eşlemelerini taşır. variants[].attributes eski etiket JSON sözleşmesini korur. mappings içinde category, brand yanında attribute ve attribute_value türleri kullanılabilir. Kategori kuralı gerekli nitelikleri yayın öncesinde doğrular. Eski serbest JSON değerleri silinmez; merkezi eşleştirme yapılmadıkça ID içermez. Sağlayıcıya özel zorunlu alanlar ve uzak nitelik keşfi modülün sorumluluğundadır.

## Katalog ve depo politikaları

Ürün payload'ındaki specs alanı vat_rate, weight, length_cm, width_cm, height_cm ve desi içerir. Varyasyon available, her depodaki rezervasyon ve güvenlik stoğu düşülerek hesaplanır. Sipariş satırında warehouse_id=0 ise öncelik sırasına göre yeterli fiziksel stoku bulunan depo seçilir. Satır maliyeti varyasyon override veya ürün maliyetinden, vergi oranı girilmemişse ürün ayarından anlık kaydedilir. Otomatik seçim tek sipariş kalemini bölmez.

## Bildirimli modül sayfaları ve zamanlanmış sorgular

Manifest `pages`: `[{"id":"lookup","label":"Sorgulama","actions":["lookup_remote"],"reports":["published_count"]}]`. Core yalnız aktif ve yetkili modül için ayrı `module-page:modul-id:lookup` menüsü ve rotası üretir. İzinli deklaratif işlem ve metriklerden oluşur, keyfi PHP/HTML rota kodu çalıştırmaz. Sum metrikleri günlük grafiğe dönüşür. Owner yetkisi gereklidir. Bağlantı bazında `test_connection`, `import_products`, `import_orders` sorguları 5–10080 dakika aralıkla zamanlanabilir; `bin/worker.php` tick çağırır. Çalışmakta veya incelemede olan aynı iş tekrar kuyruğa alınmaz. Bu mekanizma gerçek sağlayıcının tam sayfalamasını veya otomatik içe alma onayını henüz yapmaz.

## Uzak listeleme ve iade kargosu

Marketplace yetenekleri `listing_status`, `update_product`, `unpublish_product`, `republish_product`: record external_id/product_id ile işlem. Doğrulanmış durum published, unpublished, pending, submitted, rejected. Yayınlama ve güncelleme payload'ında `channel_overrides` title, description, variant_prices bulunur; boş değer merkezi kayda döner. `create_return_shipment`, `return_shipment_status`, `cancel_return_shipment` kargo yetenekleri ayrı iade kaydı üzerinde çalışır. İlk işlemde onaylı return_request, recipient_warehouse, sipariş/müşteri/kalem payload'ları vardır. Sağlayıcı external_id ve tracking_number döndürür; PDF/PNG etiketler files sözleşmesini kullanabilir. Kargo teslimi iade talebini veya satılabilir stoku otomatik tamamlamaz; fiziksel kontrol ve doğrulanmış iade gerekir.

## Fulfillment routing

A paid order can trigger the enabled source-specific/default shipment or explicitly configured dispatch rule. An invoice_review rule creates an operator task rather than guessing taxpayer eligibility. Bulk operations queue each order independently; remote confirmation remains the adapter's responsibility. Existing invoice records prevent issuing an alternate invoice type for the same order.

Order details may carry `discount` (gross order discount in TRY); `items[].discount` in fulfillment payload is the allocated gross line discount, not unit discount. `order.total` and `items[].vat_total` already reflect discounts. Historical orders without allocation use zero discount.

When a persistent channel price rule is enabled, publication/update/price sync payloads contain computed channel_overrides.variant_prices and a null price_override. The adapter must prefer the per-variant override. Stock caps reduce variants[].available without changing physical inventory; caps are shared-stock ceilings, not exclusive reserves.

Invoice adapters may declare `taxpayer_lookup`. Payload contains task_id, order_id, tax_number. Return `status: completed`, `taxpayer_status: registered | not_registered | unknown`, and provider `reference` (mandatory for conclusive result). A verified registered result selects e_invoice, not_registered selects e_archive only for an explicitly enabled auto-lookup rule still active for the order and connection. Unknown or failed results leave an operator review. Never infer status from the identifier's format. The adapter is responsible for the actual authorized query and legal compliance.

## Modül bağımlılıkları

`dependencies`: `{"base-module":{"min":"1.0.0","max_exclusive":"2.0.0"}}`. Maksimum isteğe bağlıdır. Bağımlılık önce kurulmalı, uyumlu sürümde olmalı ve global/tenant düzeyinde etkin, SaaS planında yetkili olmalıdır. Döngüler ve uyumsuz yükleme/geri alma reddedilir. Etkin bağımlı modül kapatılmadan gereken modül kapatılamaz. Kaldırma için kurulu bağımlılar önce kaldırılmalıdır. Yetki değişikliği sırasında eksik bağımlılığı olan modül gizlenir ve çalıştırılmaz. Otomatik ağdan paket yükleme yoktur.

## Partial shipping and labels

Shipping adapters may declare `create_partial_shipment`, `partial_shipment_status`, `cancel_partial_shipment`. The create payload includes original order/details, selected `items` with `shipment_quantity` and original `ordered_quantity`, and `package.desi`/`package.weight`. Original financial amounts are not parcel amounts. The adapter must ship only `shipment_quantity`. Each package has its own remote identity and status; confirmed cancellation frees the quantity for another package without changing physical stock. Provider files may contain `label_zpl` (base64 printable ZPL, downloaded only), `label_pdf` or `label_png`.

## Marketplace reference and operational records

Capabilities `discover_categories`, `discover_brands`, `import_questions`, `import_campaigns`, `import_returns`, `import_settlements` return `status=completed`, `records` (max 100), optional `next_cursor`. Each record has `external_id`; category/brand: `name`, category optional `parent_external_id`; question: `question`, optional `answer`, `product_external_id`, status open/answered/closed; campaign: name, start/end dates, status scheduled/active/ended/cancelled, optional description; return: order_external_id, sku, quantity, normalized reason, status requested/approved/rejected/received/refunded/cancelled, optional refund_amount/refund_reference; settlement: order_external_id, expected_amount, due_date, status expected/partial/settled, receipts [{reference,amount,paid_on}]. `answer_question` accepts external_id/answer and returns completed, question_status=answered, external_id. Only authenticated authoritative provider data may be returned. Local financial and return application is separately reviewed; remote status alone never causes stock receipt or refund.

Inbound import policies are optional per tenant/connection. Product policies are review, match, create_or_match; order policies review or auto with an explicit warehouse. The default is review. Automatic application uses the same validated local import transaction; unresolved SKU, limits and stock errors leave the staged record pending. Existing central product data is not overwritten.

## Core import continuation (optional)
Declare `auto_pagination` as a list of supported import/discovery capabilities. A confirmed page returns `status: completed`, `records`, and optional opaque `next_cursor` (max 500 bytes, no control characters). Empty cursor terminates. Core stages the page and enqueues the next page atomically; no adapter loop or network scheduling is required. Up to 500 pages are followed automatically; at the limit, the current page remains staged and its next cursor is retained for explicit resumption instead of automatically enqueuing another page. Repeated cursors fail to review; continuation retains the original actor grant and module version where present. This documents the existing `ImportPagination::MAX_PAGES` limit, not a new runtime capacity increase; older 50-page session notes are historical. Previously installed adapters without opt-in keep manual pagination. The cursor is scoped to one account and operation; adapters must not include secrets or personal information in cursors.

## Shipping observations and tracking
For existing full/partial/return shipping operations, `shipping_observation` may include `external_id` matching the confirmed shipment, optional `charge` {kind: estimate|billed, gross_amount: decimal string, currency: TRY, invoice_reference and billed_on required only for billed}, optional `delivered_at` ISO 8601 with offset, and `events` (max 100) [{reference, occurred_at: ISO 8601 with offset, status, description?}]. Event reference is stable per shipment, changed content requires review, timestamps stored UTC. Events are historical observations, not permission to alter stock or order status. Accounting accepts only confirmed billed charges through the existing owner workflow. Never fabricate tracking, charge, or delivery data.

### Shipping quote
Optional capability `shipping_quote` (shipping only). Owner-authorized read-only job receives origin_city, origin_district, destination_city, destination_district, desi and weight (decimal strings, kg). Result `status: completed`, `quote: {reference, gross_amount, currency: TRY, valid_until}` with offset-aware ISO timestamp in the future (max 30 days). Price includes tax; this is a quote, not a booked charge. Do not create a shipment or payment. Failed/expired quotes are reviewed and may be retried as read-only operations.

### Completed return document reconciliation
For a completed create_return_document (including its status poll), return the verified UBL artifact and return_document with document_number, original_document_number, original_reference (the original document external ID from the request), issued_on (YYYY-MM-DD), gross_amount (decimal string matching the recorded refund), and currency TRY. A mismatch or ambiguous original requires review; the Core never initiates another refund. Carrier delivery times are reported separately from polling observations; conflicting timestamps are excluded.

Module lifecycle mutations share an installation-wide exclusive lock; a concurrent mutation fails without changing module state. Automatic pagination is type-specific: import_documents requires an invoice module, other supported imports require a marketplace module. Cursor strings must not contain control characters.

A tracking event with status handed_over means explicit verified physical carrier custody. Do not translate an ambiguous created/in_transit timestamp into handed_over. The Core reports custody-to-delivery duration separately; duplicate identical times count once, missing or conflicting timestamps are not fabricated. The duration is not a contractual on-time percentage without an agreed SLA target.

Panel-initiated marketplace imports, discovery and customer replies retain the owner authorization revision and manifest version. A queued reply without a current principal is rejected before dispatch. System jobs also recheck and lock current tenant, connection, module and entitlement state during dispatch. A verified not-applied document exchange may be explicitly requeued; a rejected provider reference or ambiguous response is not automatically retried.

## Core 1.0.2 — merkezi katalog ve dosya sözleşmesi
Marketplace modülü central_catalog=true bildirebilir (publish_product yeteneği zorunlu). Core onaylı tekil kategori/nitelik/değer/marka eşleştirmesini kullanır; yayın snapshot'ı category_external_id, brand_external_id (markasızsa null), schema_hash, mapping_id, category_id, product_attributes ve variant_attributes taşır. Her nitelik kaydı attribute_external_id ve value_external_id veya text_value içerir; variant_attributes yerel varyasyon kimliğine göre gruplanır. Yerel ID'leri uzak ID olarak kullanmayın. Kilit açıkken eski adaptör yayın/aktarımına güvenilmez. Lojistik eşleştirmeleri ayrı kalır. Queue ve dispatch güncel policy/mapping/entitlement doğrular.
Gelen ürün central_catalog içinde category_external_id, isteğe bağlı brand_external_id ve product_attributes taşır; her variants satırı central_attributes listesi taşır. Ana SKU varyasyon listesinde bulunur; çoklu varyasyon boş/tekrar kombinasyon reddedilir. Onaylı ters mapping eksikse pending; mevcut ürün merkezi seçimleri eşleşmeden otomatik bağlanmaz ve fiyat/stok üzerine yazılmaz. GLOBAL-CATALOG.md ayrıntılı geçiş ve operatör onay/iptal sözleşmesidir.
İşlem dosya alanı mimes ile JPEG/PNG/PDF kabul eder; toplam 2 MiB, yetkili dispatch sırasında action_files içinde mime/base64/checksum verilir; özel path verilmez. Adapter action_artifacts çıktısı manifest artifact_mimes allowlist'inden, en fazla 5 dosya/toplam 2 MiB, JPEG/PNG/PDF/ZPL; Core şifreli saklar ve 30 gün süreli yetkili indirme sağlar. PDF yapısal kontrolü yasal veya zararsız içerik garantisi değildir. ZPL otomatik çalıştırılmaz. Sonuç data sınırları ayrıca geçerlidir.
Dinamik marketplace product_fields / variant_fields tipli alan sözleşmesi file/rows hariç; category_schemas ile onaylı uzak kategori şeması ve statik alanların çakışmasız bileşimi. provider_category schema_hash değişirse yeniden doğrulama gerekir. webhook_order_refresh opt-in, webhook_event ve import_orders yetenekleri zorunlu. Gerçek sağlayıcı API, sözleşme uyumu, dosya ve uçtan uca kabul henüz ayrı doğrulanmalıdır.

Merkezi katalog kilitli durumunda eski firma kimlikleri merkezi kimlikler gibi yorumlanmaz; ortak katalog browse ve ürün CSV/XLSX kolonları global_category_id/global_brand_id ayrımını korur. Aktivasyon için mevcut opsiyonel seçimler dahil etkin kategori kuralları ve değerler doğrulanmalıdır. SaaS katalog talebi yalnız platform incelemesi olup hiçbir adaptör yetkisi veya doğrulanmış mapping sağlamaz.

The pinned initial Turkish taxonomy is a local seed, not an external synchronization contract. Locked catalog filtering is by central name or #ID, not historical tenant identifiers. Provider mapping evidence remains separately reviewed; no provider implementation or new live mapping is implied.

For central_catalog adapters (and locked catalog stock/price jobs), legacy product.category_id, product.brand_id, product.cost, product_attributes, variants[].attributes, variants[].attribute_values, variants[].cost/variant_cost are omitted. Only warehouse/carrier entries remain in mappings. Publish/update/republish use the reviewed central_catalog snapshot. Existing-listing sync_stock/sync_price uses external_id and SKU/variant price/available, without taxonomy snapshot or provider category fields; do not require a fresh mapping to reduce stock. Before dispatch Core asserts the projection. Legacy unlocked adapters retain the original contract.

Stale central category mappings can be explicitly reapproved by a server operator with exact previous evidence digest and new reviewed metadata. The old contract is archived; new mappings are validated atomically. Forward/reverse translation uses only the currently verified mapping; a stale or removed child cannot be used. Provider schema and publication snapshot checks continue to apply.

Central stock/price jobs revalidate the currently published external listing identity under a shared lock immediately before dispatch. If the remote identity changed after payload preparation, the adapter is not called. Sync excludes nested provider_fields in addition to legacy taxonomy and central publication schema fields. Central publication uses the verified snapshot and retains historical source rows locally.


## 018 · H03 Universal Integration SDK (technical candidate)

Existing Adapter, WebhookAdapter, StateMigrationAdapter, legacy manifest, REST and webhook contracts are unchanged. No new public route, provider dispatch or data import. Only the installed/enabled module and tenant/plan entitlement can participate. H03 adds an internal SDK to the same Core/Hub; it does not install new provider types or claim real-provider access.

- `UniversalRegistry` accepts **private server-owned** `Config.universal_sdk.registry` definitions: `types[type][version] = [capabilities]`; `profiles[module_id][module_version]` declares type/type_version, metadata_version, min_client, auth (api_key/oauth/none), fields (label/type/required/write_only/max_length), operations (label/schema/max_bytes/ui/extension_required), sector->schema_version, country/product/category allowlists, quota and health. Health is server metadata, not a live provider result. No supplied code/default secret or arbitrary renderer markup; write-only fields carry no values. Explicit module/manifest/type/version intersection and no wildcard grant. A declared new type is metadata only until separate installation/real-provider acceptance.
- `Config.universal_sdk.grants["app:binding:tenant:sector:connection"]` is explicit server policy: module/module_version, application/sector/tenant/role/provider operation lists, countries/products/categories, mode and quota. H02 verifies the current signed identity, owner grant, context, revisions, revocation and tenant isolation; Core checks module dependencies, connection and paid plan. The SDK rereads policy on each admission and intersects all allowlists. No policy = no capabilities. Independent Core owner can discover using an explicitly granted unbound local connection (app=0,binding=0); attached connections cannot bypass via local discovery. No client can submit the policy. Quota is published as the lower limit, not a new provider-side rate limiter. Actual management, lifecycle and dispatch enforcement are later H04+ scopes.
- `HubCapabilities::discover` uses H02 connection.read with exact JSON body `["sdk.discovery",clientVersion]`. `validate` binds `["sdk.validate",clientVersion,operation,sha256(exactEnvelopeBytes)]`. H02 signs `[grant,subject,sha256(body)]` as before. Validation is read-only, not permission to dispatch. Unknown/missing operation, stale revocation, external sector, unauthorized product/category/country and unsupported client are denied. No provider credentials are read or returned.
- Envelope v1: `{"version":"1","id":"batch-1","payload":{...},"extensions":[{"namespace":"jewelry","version":"1","data":{...}}]}`. Strict bounded JSON Schema subset (closed objects, bounded arrays, strings/integers/booleans, enumerations and reviewed patterns). Decimal strings preserve exact scale, never floats/exponents or guessed conversions. Jewelry weight.value + unit=gram, fineness.value + unit=milyem; food menu_id and typed modifiers; retail SKU. Unknown namespace/version, foreign sector, duplicate property/extension, unknown fields and wrong units fail closed. Additional explicitly registered namespace/version schemas may be supplied by trusted server configuration without rewriting the SDK. Discovery includes actual extension and operation schemas.
- `MigrationReader` is a separately authorized **local-only, read-only** source adapter interface: pinned product/version/source ID/immutable snapshot digest, explicit independent source capabilities (continuous API, migration API, migration file, authorized local/DB), groups, bounded page and opaque cursor. `LocalJsonLinesReader` implements a generic local NDJSON export reader; only a specifically approved directory/file, bounded file/line/page sizes and matching source SHA256. No network, DB credentials, path discovery or source writes. Real source adapters and source license/read privileges are separate gates.
- `MigrationProtocol` performs a local dry-run with explicit trusted host owner/read grant and versioned one-to-one field mapping. Unknown/secret fields, invalid data, duplicate source IDs/cursors or source changes are denied or quarantined; per-row source and normalized digests preserve lineage. Exact preview digest and explicit verified local owner confirmation are required before page approval; quarantined rows block approval. No target DB reference, mutation, new order, ledger entry or cutover. Local host must authenticate the owner and keep preview rows private. Receipt is a preview-page approval only, not import/production migration acceptance. Target domain import, full reconciliation and controlled cutover remain in their planned stages.

CI adds a mandatory pure SDK/migration test step in every existing PHP 8.0–8.5 × personal/saas/saas-free job; H03 signed database policy fixtures run from the original Core application acceptance alongside unchanged H02 tests. Exact-head Push/PR/Main, job logs and final acceptance are recorded separately.

## H05 order synchronization client (technical candidate)

`HubOrderSync` is a transport-neutral first-party contract implementation. The actual separately authenticated target and canonical ERP source host supply pinned/verified TLS, fresh Ed25519 assertions, current authorization, and tenant-local durable storage. It does not register a new provider, handle buyer identity, trigger payment or mutate a physical inventory/finance ledger. Persist the opaque target line reference, exact historical projection JSON/digest, quantity, action and previous revision in the target transaction **before** calling `targetRequest`. Retries use the unchanged request with a fresh nonce. A pending result is not permission to fulfill, consume, cancel or return. `targetRead` verifies latest status or exact historical event and the stored original projection bytes, including historical price/tariff.

The source `sourcePage` validates the complete bounded page before processing any event; the caller resumes the returned cursor only after the page completes and periodically restarts from the empty cursor. `settle` re-reads the exact source event before local work; a host callback must apply the physical stock transition and write a unique (order ID, revision, event digest, terms digest, receipt, accepted) record atomically in the **source ERP's own** transaction. Return the same local receipt after a restart/retry; do not invent a rejection from a timeout. Only then does the SDK send the signed source acknowledgment. A previously confirmed event is read without applying local stock again. `reconcileReceipt` independently compares persisted source receipts with exact remote event history and re-acknowledges a pending exact event; missing/conflicting remote history blocks instead of recreating orders. The host must retain the local event and receipt, audit all locally committed events after restore and resolve missing histories through reviewed recovery. The SDK cannot prove that an arbitrary host callback really committed, guarantee atomicity across networks or roll back external effects.

`order-event` and `source-order-event` expose scope-restricted exact historical revisions. Every OrderEvent carries the original projection's allowed commercial terms (minor-unit unit price, currency/scale, central product/category/source version and exact target-specific tariff including category/version/rates/mode/rounding), a domain-separated terms digest bound to the projection digest, and created/confirmed UTC times. No late tariff lookup or calculated finance ledger entry. The actual ERP and independent marketplace remain their own order/payment/financial authorities; integration and production acceptance in their authorized sessions are separate. Signed DB and independent restricted target/ERP DB with real HTTPS tests cover a committed target intent with lost response, ERP commit before lost acknowledgment, committed remote acknowledgment with lost response and exact historical receipt/terms. A synchronized two-connection order-reservation race also verifies that only one request obtains the last held unit. Pure malformed response/page/cursor and disagreement tests supplement, not replace, those real contract tests.
