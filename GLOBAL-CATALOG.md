# Merkezi katalog ilk aktarımı (geliştirme, henüz üretim kabulü yok)

## Güncel 003/852 — Core C15-A / Master v1.7 (13.12.2026)
Three master/plan copies verified exact blobs 586aad1768c448fe0290c40896836930207ba3f1 / a006f53dd510c330bc1173154c3f90a0e9b6cf5e. P07 1e17d7fc8331f053cbbb76b644b9ca1e1bee370f exact four jobs 4/4, both 10 tests OK; AC07 open. K06 20a8aa53d8a4566f7ce5b4741baaccaa253fe377 exact four jobs 4/4, new 10 MariaDB checks including actual allocation negative passed; K06 open. Core baseline e69573bd96889646dea8524b1cdc311834d4a50b 35/36, failure job 151201829651 exact checkout; Microsoft Ubuntu external repo 403 three attempts in Playwright dependencies. Changed only CI browser installation procedure: temporary APT_CONFIG official Ubuntu sources, signed apt, Playwright pinned version and actual install-deps/install chromium + real launch, retries, no global source modifications, all tests retained. New CI not yet proven; no local browser runtime claimed. [Finite closure/I03](CORE-15-CLOSURE.md): A01–04, B01–08, C01–04; 36 path delta, 104/106 migration registry and 3 API contracts/SDK baseline; no Hub changes. Full I03 code-level review remains open; external gates separated without removing them. Core 14/15, C15-A not accepted until its own exact 36/36, B/C not started. Hub 0/8. 25 prior acceptances, 0/852 new; 877 planning budget. Next P07 continuation, not P08 until AC07. No main merge, deploy, force, PR9 or other repo write.

> Earlier records below are historical; current exact-head PR8 evidence controls.


Shopify Product Taxonomy, MIT: https://github.com/Shopify/product-taxonomy
Sabit sürüm: https://github.com/Shopify/product-taxonomy/releases/tag/v2026-08

Kurulumu/migration'ı tamamlanmış geliştirme ortamında yetkili sunucu operatörü:
`sh bin/global-catalog-download.sh`
veya resmi Türkçe gzip dosyaları doğrulandıktan sonra:
`php -d memory_limit=1536M bin/global-catalog-import.php --apply categories.tr.json.gz attributes.tr.json.gz`

İlk yükleme atomiktir. Aynı içerik özetiyle tekrar güvenlidir; aynı sürüme farklı içerik ve başka Shopify sürümü reddedilir. Ürün ve firma tablolarına dokunulmaz. İlk yükleme eski firmaların kategorilerini otomatik dönüştürmez. Kategori kuralları varsayılan isteğe bağlıdır; sağlayıcı zorunlulukları/variasyonlar ayrıca doğrulanmalıdır. Sağlayıcı kimlikleri üretilmez. Kaynak yalnız sabit ilk yüklemedir; yeni Shopify sürümü içe aktarılmaz. Üretim ilk yükleme ve mevcut verilerin merkezi kataloğa geçiş kabulü ayrıdır. Lisans bildirimi upstream veriyle birlikte korunmalıdır.

Platform yöneticisi menüsünden merkezi katalog ve eşleştirme adayları görüntülenebilir. Adaylar yayın için kullanılmaz. Gerçek sürüm CI testi 8.4 personal matrisinde ayrı geçici veritabanı kullanır; müşteri verisi ve test fixture'ları değişmez.

3.77 geçiş köprüsü: ürün detayından merkezi son kategori ve tanımlı değer seçimi yapılabilir. Eski kategori, sipariş ve varyasyon kimlikleri korunur; yeni seçimler henüz sağlayıcı yayınlama motoruna bağlanmamıştır. Bu bir tamamlanmış cutover değildir; eski katalog yazma yolları kapatılmadan ve tüm ürünler doğrulanmadan üretime alınmaz.

Yeni ürün ekranında merkezi kategori araması ve seçim yapılabilir. REST ürün POST/PATCH global_category_id kabul eder; ürün GET yanıtı merkezi kimliği içerir. Ürün CSV/XLSX dosyasında eski başlıklara isteğe bağlı global_category_id son sütunu eklenebilir. Eski veri ilişkileri korunur; henüz zorunlu cutover değildir.

3.78: platform yöneticisi seçimli nitelikleri varyasyon kuralı olarak işaretleyebilir. Mevcut ürün/varyasyon seçimleri olan kurallar kapsam değiştiremez. Firma ürün detayında mevcut SKU'lara merkezi enum değerlerini atayabilir; henüz eski varyasyon motorunun yerini almaz.

Merkezi kategori atanmış ürünlerin merkezi varyasyon CSV/XLSX aktarımında attribute_values alanı artık global nitelik/değer kimlikleri olarak yorumlanır. REST varyasyon POST/PATCH global_variant_values ile çalışır, GET alanı döndürür. Otomatik kombinasyon üretimi mevcut stok/geçmişi olan tanımsız varyasyonları dönüştürmez.

3.79: merkezi geçiş kilidi sadece platforma ait DB politikasıdır. İlk migration kilidi açmaz. Kilit aktifken firma eski kategori/nitelik tanımı ve katalog eşleştirmesi yazamaz; yeni ürün merkezi son kategori gerektirir. Mevcut sipariş, lojistik ve eski kayıtlar silinmez. Üretim kilidi açma işlemi, tüm ürün/nitelik ve sağlayıcı bağlantıları uzlaştırılıp yayın motoru kabul edilene kadar desteklenmez.

Kayıpsız kategori eşleştirme önizlemesi: `php bin/global-catalog-reconcile.php legacy --preview TENANT_ID`. Onaylı bakım ortamında `--apply` yalnız benzersiz tam yolu olan sınıflandırılmamış ürünlere ek bağlantı yazar. Yetkili ve lisanslı uzak kategori dosyası için `php bin/global-catalog-reconcile.php provider --preview MODULE_ID FILE.json`; dosya dizisi her kayıt için `external_id` ve kökten yaprağa `path` alanları içerir. `--apply` yalnız aday ekler, yayın onayı vermez. 1000 ürün ve 50000 uzak kategori sınırı. Eksik/belirsiz yollar otomatik atanmaz.

Eski nitelik/değer uzlaştırma: `php bin/global-catalog-reconcile.php legacy-values --preview TENANT_ID [AFTER]`. Bakım modunda `--apply`, yalnız çakışmasız ve eksiksiz ürünlerde yeni merkezi seçimleri yazar. `next_after` ile sayfalama yapılır. Eski JSON, nitelik ve değer kayıtları korunur; belirsiz sonuçlar incelemeye kalır.

Yeni adaptör manifesti `central_catalog: true` ile merkezi yayın sözleşmesini seçer. `central_catalog` payload'ı uzak kategori ID'si, merkezi şema özeti, ürün ve varyasyon niteliklerinin gerçek uzak ID'lerini taşır. Eski katalog mapping'leri yerine lojistik mapping'leri bırakılır. Yetkili operatör bakımda `approve-mapping --apply ID FILE.json` ile incelenmiş metadata (schema, attributes) onaylayabilir; kaynak özeti tutulur. `revoke-mapping --apply ID` iptal eder. Bu operatör onayıdır; canlı API doğrulaması değildir.

Kalıcı geçiş: `php bin/global-catalog-reconcile.php activate --preview` tüm ürün ve etkin dış kanal listelemelerini denetler. `activate --apply` bakım kilidi altında yalnız tüm kontroller geçerse politikayı kalıcı açar; geri açma komutu yoktur. Canlı sağlayıcı uyumluluğu ve veritabanı kabulü ayrı zorunludur. Bu oturumda aktivasyon yapılmadı.

Onay dosyası `provider`, `category_id`, `external_id`, `schema`, `attributes` alanlarıyla tam aday kimliğini belirtir. Kişisel kurulumda merkezi katalog menüsü işletme sahibine açıktır; SaaS firma hesaplarına kapalıdır.

3.80 merkezi marka yönetimi operatör CLI: brand-create --apply NAME; brand-approve --apply FILE.json (brand_id, provider, external_id); brand-legacy --preview|--apply TENANT PRODUCT. Marka kanıtı operatör incelemesidir, gerçek API doğrulaması değildir.

Merkezi inbound adapter payload'ı `central_catalog` içinde category_external_id, isteğe bağlı brand_external_id, product_attributes (attribute_external_id + value_external_id veya text_value) taşır. Her variants satırında central_attributes listesi gerekir. Varyasyon listesi ana SKU'yu içermelidir; eski serbest attributes kabul edilmez. Yerel ID kabul edilmez. Belirsiz eşleşmede kayıt beklemede kalır.

Merkezi katalog ekranında marka tanımlama, ürün detayında mevcut ortak marka seçimi ve REST global_brand_id desteği vardır. İzole gerçek taksonomi CI testi boş kurulumda kalıcı geçişi sınar; bu canlı kurulumun geçtiği anlamına gelmez.

Eski kategori uzlaştırması artık isteğe bağlı AFTER ürün ID'siyle en fazla 1000 sınıflandırılmamış ürünü tarar. Çıktıdaki next_after null olana kadar ilerleyin; eşleşmeyen ürünler sayılır ve değişmez, tarama sonunda ayrı inceleme gerekir. Önizleme yazmaz; apply bakım kilidi ister. Baştan tekrar taramak güvenlidir, merkezi ilişkisi olan ürünler atlanır. Katalog kilidini ancak tam readiness ve ayrı canlı kabul ile açın.

Marka eşleştirmesini iptal etmek için yetkili bakım CLI: brand-revoke --apply BRAND_ID MODULE_ID EXTERNAL_ID. Tam kimlik eşleşmezse reddedilir; eski marka ve ürün bağlantıları silinmez, stale kayıt yayın/ters aktarımda reddedilir. Aynı kesin kimlik, yeni incelenmiş kanıtla brand-approve üzerinden yeniden onaylanabilir; farklı kimlik otomatik değiştirilmez. Bu bir canlı sağlayıcı doğrulaması değildir.

SaaS firma sahibi Katalog talepleri ekranından eksik kategori/marka/nitelik/değer/eşleştirme bildirebilir. Platform yöneticisi incelendi/reddedildi sonucunu ve notu kaydeder. İncelendi, kaydın oluşturulduğu veya sağlayıcı eşleştirmesinin doğrulandığı anlamına gelmez; yetkili katalog işlemi ayrıdır. Kişisel kurulum sahibi doğrudan merkezi yönetimi kullanır. Taleplerde özel ürün, müşteri, maliyet, fiyat ve kimlik bilgisi paylaşılmamalıdır. Günde 20 yeni talep, aynı bekleyen talep için idempotent tekrar, 100 kayıtlık sayfa; denetim kaydında yalnız talep kimliği/durum bulunur.

Kilit etkinleştiğinde kategori, marka ve nitelik liste ekranları salt okunur ortak etkin kayıtları 100'lük sayfalarla gösterir; nitelik değerleri ayrıca sayfalanır. Ürün CSV/XLSX dışa aktarımının kilitli formatı global_category_id ve global_brand_id sütunları taşır. İçe aktarım önceki başlıkları ve isteğe bağlı iki merkezi kimliği kabul eder; kilitli yeni ürün merkezi son kategori ister, yanlış marka satır işlemini geri alır. Merkezi varyasyon dışa aktarımı kilitliyken eski firma nitelik kimliklerini merkezi kimlik olarak kullanmaz. Eski ham kayıtlar geçmiş kanıtı olarak saklanır. Aktivasyon önizlemesi mevcut pasif/yanlış kapsamlı merkezi seçimleri zorunlu olmasalar bile engel olarak bildirir.

Kilitli ürün listesi merkezi kategori ve marka adını veya #ID değerini filtre olarak kabul eder (global_category_filter/global_brand_filter). Eski category_id/brand_id filtreleri kilitliyken reddedilir; firma ve kaynak kapsamı aynı sorguda uygulanır.

Merkezi sözleşmeye sahip adaptörlerde ve kilitli katalog stok/fiyat işlemlerinde eski ürün kategori/marka kimliği, maliyet, eski ürün nitelikleri ve varyasyon serbest JSON/ID seçimleri uzak payload'dan çıkarılır; kaynak kayıtlar veritabanında korunur. Yayın/güncelleme/yeniden yayın güncel doğrulanmış central_catalog snapshot ile yapılır; stok ve fiyat mevcut dış ID/SKU üzerinden taksonomi göndermeden çalışır, stok azaltımı yeni mapping gerektirmez. Yetkili dispatch sızıntı kontrolünü tekrar yapar. Eski kurallar merkezi yayın yerine kullanılmaz.

İptal edilmiş kategori eşleştirmesi için sunucu operatörü bakım kilidi altında reapprove-mapping --apply MAPPING_ID FILE.json kullanabilir. JSON mevcut provider/category_id/external_id ile schema ve attributes yanında previous_evidence_sha256 taşımalıdır. Önceki onay özeti tam eşleşmeli; yeni dosya özeti farklı olmalı. Eski kategori, nitelik ve değer sözleşmesi global_catalog_mapping_history tablosuna yazılır; aynı merkezi kategori eşleştirme kimliği altında yeni çocuk kayıtları tek transaction ile kurulur. Geçersiz yeni kanıt tüm işlemi geri alır. Aktif verified kayıt önce açıkça iptal edilmeden değiştirilemez. Gerçek API doğrulaması yerine geçmez.

Stok/fiyat gönderiminde uzak listeleme kimliği dispatch transaction içinde yeniden okunur ve paylaşımlı kilitle korunur. Eski uzak kimlik ile hazırlanmış işlem gönderilmez. Varyasyonun sağlayıcıya özgü kategori alanları da stok/fiyat payload'ından çıkarılır. Tarihsel JSON kayıtları silinmez.

**Sabit kaynak kararı (12 Aralık 2026):** Shopify yalnız başlangıç için alınan açık kaynak Türkçe katalog verisinin kaynağıdır. Shopify entegrasyonu, sürekli senkronizasyon veya yeni upstream sürümleri takip etme yoktur. KodPazar yerel merkezi katalog otoritesidir. İlk aktarım ve mevcut verilerin uzlaştırılması, merkezi katalog yönetimi ve gerçek sağlayıcı eşleştirmeleri korunur. Kullanıcı onayı dışında yeni kapsam açılmaz.

Yetkili merkezi yönetim ekranında platform yöneticisi (kişisel modelde işletme sahibi) ilk sabit aktarım sonrasında yerel kategori, nitelik ve seçimli değer ekler; mevcut niteliği etkin son kategoriye bağlar. Kullanılan son kategori alt kategoriye dönüştürülemez; mevcut kimlikler korunur. Firma/personel tanım yazma yetkisi verilmez. Üretim geçişi ayrıca kabul edilir.

Kategori kuralı düzenleme yalnız etkin son kategori ve etkin kategori-nitelik bağlantısı/nitelik için yetkilidir. Pasif veya üst kategoriye dönüşmüş tarihsel kurallar görünür, salt okunur; mevcut bayraklar silinmez. Yeni regresyon CI ile doğrulanır; üretim kilidi değişmez.

Master v1.2 §12 EKOSİSTEM-02 (blob f8c96db97489ddc4803a58886624aa5b8fe52715): KodPazar yerel merkezi kategori/nitelik/varyasyon/değer otoritesi korunur. Kendi pazaryerlerine dinamik many-to-many kategori dağıtımı ve target+category sürümlü komisyon tarife yönetimi, Core nihai kabulünden sonraki mevcut 8 Hub oturumunun kapsamıdır; Core'da yeni uygulama/gerçek oran yok. İlgili pazaryeri own-order tahakkuk/hakediş otoritesi; harici provider mapping ve tenant/sector sınırları aynen. Mobil kural düzenleme ve salt okunur tarihsel kural görünümünde yatay kaydırıldığında nitelik adı aynı hücre içinde gösterilir; yeni UI kanıtı CI bekler.

13 Aralık 2026: Merkezi yönetim kategori aramasında #ID kesin pozitif kimlik seçimi, ad ve kaynak araması korunur; bozuk rule-save checkbox değerleri 422, eksik checkbox=false ve açık 0/1 desteklenir. EKOSİSTEM-02 uygulama açıklaması: kendi pazaryeri ilk kurulumunda doğrulanmış yetkili hedefe atanmış kategori ağacı (üst yol, nitelik, varyasyon, değer) ileride Hub üzerinden kendi bağımsız DB'sine aktarılır; manuel ikinci tanım gerekmez. Sonraki sürümlü/idempotent güncelleme pazaryerinin yerel görsel/SEO/açıklama/menü/sıralama/vitrin/URL sunum alanlarını ezmez; merkez kapalıyken son doğrulanmış yerel okuma, yeni sync bekleme. Kategori kimliği satış yetkisi değildir. Bu Core kapsamı dışındaki Hub/pazaryeri uygulaması değil, mevcut v1.2 kararının açıklaması; canlı oran veya aktivasyon yok. PR #9 ve diğer çalışma dalları değiştirilmez.


## Core 15 — XLSX yapısal doğrulama
Ürün/varyasyon ve stok sayımı ortak XLSX okuyucusu, veriyi uygulamadan önce worksheet/sheetData, satır-hücre adres tutarlılığı ve artan satır sırasını doğrular. Hatalı adres veya çelişkili satır tüm dosya için ret; boş/sparse geçerli satırlar önceki kompakt aktarım davranışını korur. Eski başlık/tenant/yetki ve merkezi nitelik/marka kontrolleri değişmez. Yeni exact-head CI kanıtı PR #8'den izlenir; bu değişiklik Hub veya gerçek kaynak migrasyonu kabulü değildir.
