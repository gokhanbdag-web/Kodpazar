# Merkezi katalog ilk aktarımı (geliştirme, henüz üretim kabulü yok)

Shopify Product Taxonomy, MIT: https://github.com/Shopify/product-taxonomy
Sabit sürüm: https://github.com/Shopify/product-taxonomy/releases/tag/v2026-08

Kurulumu/migration'ı tamamlanmış geliştirme ortamında yetkili sunucu operatörü:
`sh bin/global-catalog-download.sh`
veya resmi Türkçe gzip dosyaları doğrulandıktan sonra:
`php -d memory_limit=1536M bin/global-catalog-import.php --apply categories.tr.json.gz attributes.tr.json.gz`

İlk yükleme atomiktir. Aynı içerik özetiyle tekrar güvenlidir; aynı sürüme farklı içerik ve başka Shopify sürümü reddedilir. Ürün ve firma tablolarına dokunulmaz. İlk yükleme eski firmaların kategorilerini otomatik dönüştürmez. Kategori kuralları varsayılan isteğe bağlıdır; sağlayıcı zorunlulukları/variasyonlar ayrıca doğrulanmalıdır. Sağlayıcı kimlikleri üretilmez. Tam upstream dosya yüklemesi ve sonraki sürüm yükseltmesi ayrıca kabul gerektirir. Lisans bildirimi upstream veriyle birlikte korunmalıdır.

Platform yöneticisi menüsünden merkezi katalog ve eşleştirme adayları görüntülenebilir. Adaylar yayın için kullanılmaz. Gerçek sürüm CI testi 8.4 personal matrisinde ayrı geçici veritabanı kullanır; müşteri verisi ve test fixture'ları değişmez.

3.77 geçiş köprüsü: ürün detayından merkezi son kategori ve tanımlı değer seçimi yapılabilir. Eski kategori, sipariş ve varyasyon kimlikleri korunur; yeni seçimler henüz sağlayıcı yayınlama motoruna bağlanmamıştır. Bu bir tamamlanmış cutover değildir; eski katalog yazma yolları kapatılmadan ve tüm ürünler doğrulanmadan üretime alınmaz.
