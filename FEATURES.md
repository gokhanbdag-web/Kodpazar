# KodPazar — tek yetkili özellik envanteri

Durumlar: **Kodlandı** = kaynak mevcut, bütün kabul kriterleri doğrulanmış sayılmaz; **Yerel test** = ilgili birim/görünüm kontrolleri geçti; **Kısmi** = yalnız belirtilen alt işlevler hazır; **Planlandı** = uygulanmadı; **Kapsam dışı** = talep edilmiyor. Sürüm üretime hazır değildir.

| Modül / alt özellik | Durum | Not |
|---|---|---|
| Standalone PHP, kök index.php, query routing | Kodlandı | Rewrite gerekmez |
| MySQL PDO, hazırlanmış sorgular, InnoDB | Kodlandı | PHP 8.0/8.3 ve üç kurulum modelinde MySQL CI doğrulandı; PHP 8.0–8.5 genişletilmiş matrisinin yeni commit sonuçları ayrıca doğrulanacak |
| Tek kullanımlık kurulum anahtarı | Kodlandı | CLI üretimi, web formu |
| Kişisel, paketli SaaS ve ücretsiz SaaS mod seçimi | Kodlandı / CI doğrulandı | PHP 8.0/8.3 üzerinde üç kurulum modeli ve paket modu geçişleri doğrulandı; genişletilmiş matris açık |
| Kişisel tek firma ve yönetici | Kodlandı | Installer |
| SaaS tablolarının kişiselde oluşturulmaması | Kodlandı | MySQL CI testi iki modda çalıştırıldı |
| SaaS rotalarının kişisel modda kapatılması | Kodlandı | Menü ve HTTP rota testleri eklendi; d5e215b commit'inde dört tarayıcı matrisi başarılı |
| Firma veri izolasyonu | Kodlandı | Tenant filtreleri, bileşik FK ve negatif MySQL testleri; bağımsız güvenlik denetimi açık |
| Platform/firma ayrık paneller | Yerel test / Kodlandı | Menü kontrolü |
| Oturum, giriş/çıkış, parola hashleme | Kodlandı | Sabit roller |
| Giriş hızı sınırlama | Kodlandı | E-posta/IP ve genel IP kovası; HTTP yük testi bekliyor |
| CSRF, çıktı kaçışlama, temel güvenlik başlıkları | Kodlandı | HTML kaçış testi geçti |
| API gizli veri şifreleme | Yerel test | Sodium secretbox, yanlış anahtar testi |
| Personel oluşturma ve askıya alma | Kodlandı | Owner/staff sabit rolleri |
| Özel rol/ayrıntılı izin yönetimi | Kodlandı | Firma bazlı rol, personel atama, menü ve sunucu rotası kontrolü; tarayıcı test paketi eklendi |
| Parola sıfırlama | Kodlandı | CLI ve e-posta ile tek kullanımlık hash'li kod, 30 dakika süre, hız sınırı, audit ve oturum iptali; gerçek MTA teslimatı kurulumda doğrulanır |
| Profil ve mevcut parola ile parola değiştirme | Kodlandı | Her iki kurulum; MySQL testi eklendi |
| Firma bilgileri | Kodlandı | Ticari unvan, vergi, iletişim ve adres bilgileri; firma izolasyonu testi eklendi |
| SaaS firma oluşturma, askıya alma | Kodlandı | Platform yönetici ekranı |
| SaaS paket oluşturma ve modül yetkisi | Kodlandı | Ürün ve bağlantı limiti |
| SaaS manuel abonelik tanımlama ve süre | Kodlandı | Aktif/deneme/askıda/iptal |
| SaaS ödeme talebi, manuel ödeme doğrulama ve abonelik yenileme | Kodlandı | SaaS-only tablolar, firma izolasyonu ve idempotent onay; gerçek otomatik tahsilat yok |
| SaaS destek merkezi | Kodlandı | Firma/Platform destek talepleri ve mesajları, kapatma |
| SaaS firma başvurusu ve deneme aboneliği | Kodlandı | Varsayılan kapalı, hız sınırlı, tek kullanımlık e-posta doğrulaması ve platform onayı; posta teslimatı yapılandırılır |
| SaaS kupon | Kodlandı | Yüzde indirim, süre, kullanım sınırı, bekleyen ödeme rezervasyonu ve iptalde serbest bırakma |
| SaaS tanıtım ve paket ekranı | Kısmi | Mevcut paket ekranı dinamik fiyat verisi kullanır; tanıtım metinleri sabittir. Kurulum türüne bağlı dinamik premium ön yüz ve menü yönetimi oturum 14 kapsamında zorunlu. |
| SaaS otomatik ödeme bildirimi ve fatura arşivi | Kısmi | İmzalı tutar/para birimi/olay doğrulaması, idempotent abonelik yenileme, yetkili gerçek fatura PDF arşivi; ödeme başlatma, kart tahsilatı ve yasal belge üretimi gerçek sağlayıcı seçimi gerektirir |
| Abonelik limitleri | Kodlandı | Ürün, bağlantı, personel, depo, varyasyon, etkin API anahtarı; işlem sırasında sınır ve aktif abonelik kontrolü; düşürülen paketler mevcut kayıtları silmez |
| Merkezi ürün oluşturma, düzenleme, liste | Kodlandı | SKU/barkod, açıklama, maliyet/fiyat, kategori/marka/durum araması ve 50 kayıt sayfalama |
| Ürün vergi ve gönderi ölçüleri, varyasyon maliyeti | Kodlandı | KDV, kg, boyut, desi, maliyet override; sipariş anlık kayıtları |
| Katalog arşivleme ve toplu fiyat | Kodlandı | Açık dış kanal kaydında arşiv engeli; toplu ürün ve varyasyon fiyatı; kopyalama ve fiziksel silme açık |
| Merkezi ürün nitelikleri ve değerleri | Kodlandı | Firma bazlı tanım, değer, kategori kapsamı, yayın zorunluluğu, seçimli form; mevcut JSON verileri korunur; tanım yeniden adlandırma açık |
| Otomatik varyasyon üretimi | Kodlandı | Kartezyen kombinasyon, tekrarı önleme, işlem sınırı ve mevcut stok/geçmiş koruması; regresyon testi eklendi |
| Ürün varyasyonları | Kodlandı | Oluşturma, liste, düzenleme; varyasyon görselleri mevcut; bağlı kaydı olmayan ve yayınlanmamış varyasyon güvenli silinebilir |
| Kategori, marka, depo oluşturma/ad değiştirme | Kodlandı | Bağlı kaydı olmayan kayıtlar güvenle silinir; kategori ağacı, üst kategori, döngü/derinlik ve firma sınırı |
| Ürün görselleri ve dosya yönetimi | Kodlandı | Özel depoda JPEG/PNG/WebP, varyasyon, sıra, silme; sağlayıcı aktarım sözleşmesi |
| Toplu ürün içe/dışa aktarma | Kodlandı | CSV ve gerçek XLSX ürün/varyasyon oluşturma/güncelleme, satır hata raporu, formül ve makro reddi |
| Kategori/marka/nitelik/değer eşleştirme | Kodlandı | Aktif mağaza bazında manuel kayıt/güncelleme/kaldırma; otomatik uzak kategori keşfi henüz yok |
| Depo bazlı stok ve hareket kayıtları | Kodlandı | Transaction ve satır kilidi; fiziksel sayım, kritik stok ve güvenlik stoğu, gönderici adresi, öncelik bazlı depo seçimi; bildirim ve hasarlı stok açık |
| Depolar arası transfer | Kodlandı | Stok düşme/artma tek transaction |
| Stok rezervasyonu | Kodlandı | Manuel rezervasyon, sipariş bazlı rezervasyon, ödeme/iptal ve manuel serbest bırakmada sipariş rezervasyonu koruması |
| Manuel ödenmiş sipariş ve stok düşümü | Kodlandı | Tek satır, tekrar sipariş anahtarı; DB testi yazıldı |
| Çok kalemli sipariş, adres, müşteri, vergi, ödeme ve iptal | Kodlandı | KDV dahil satır tutarı, anlık maliyet, depo bazlı rezervasyon, idempotent ödeme/iptal; dış belge/gönderi bulunan siparişler bloke |
| Sipariş detay, operasyon ve notlar | Kodlandı | Ödeme/operasyon geçmişi, doğrusal hazırlama/paketleme/gönderi/teslim durumu, arama, sayfalama, sayfa XLSX ve yazdırma |
| Merkezi iade talepleri | Kodlandı | Neden, adet rezervasyonu, kabul/ret, fiziksel teslim, doğrulanmış iade sonucu; hasarlı ürün satılabilir stoğa alınmaz |
| Kısmi iade ve dış kanal iade süreçleri | Kısmi | Doğrulanmış iade kaydı, adet/referans kontrolü, isteğe bağlı fiziksel stok dönüşü ve finans düzeltmesi; gerçek ödeme, sağlayıcı ve yasal belge işlemleri eksik |
| Stok/fiyat değişimlerinin otomatik dış senkronizasyonu | Kısmi | Aktif yayımlanmış listelere transaction içinde sync_stock/sync_price işi; modül aktivasyonu, abonelik yenilemesi ve paket yetki değişiminde resync; uzak API doğrulaması modül aşamasında |
| Merkezi ürün → çoklu mağaza yayın kuyruğu | Kodlandı | Etkin marketplace modülü, fiyat override, bağımsız işler |
| Uzak listeleme yaşam döngüsü ve kanal içeriği | Kodlandı | Mağaza başlık/açıklama/varyasyon fiyatı, durum sorgusu, güncelleme, satışa kapatma/açma; doğrulanan adaptör sonucu ve açık iş engeli; toplu yayın ve fiyat kuralları açık |
| Pazaryerinden ürün/sipariş içe alma ve durum senkronizasyonu | Kısmi | Sayfalı normalize aktarım kuyruğu, firma izolasyonlu inceleme ve SKU/depo eşleştirme; yeni ürün varyasyon aktarımı ve mevcut SKU kontrolü, kesin eşleşen bekleyen siparişin ödeme/iptal senkronizasyonu; ödenmiş iptal/iade ve uzak sağlayıcı testi açık |
| Modül manifest doğrulama ve uyumluluk | Yerel test | Kimlik, giriş noktası, min core/PHP |
| İmzalı ZIP yükleme, güvenli path, boyut kontrolü | Kodlandı | Path birim testleri, imzalı ZIP yükleme ve sürüm geri alma MySQL fixture testleri |
| Modül global ve firma aktivasyonları | Kodlandı | Paket izinleri dahil |
| Modül güncelleme ve kaldırma | Kısmi | İmzalı sürüm geçmişi, pasifken rollback ve dosya kaldırma; şifreli bağlantı verisi için atomik sürüm migration ve rollback sözleşmesi mevcut |
| Kurulmamış/pasif modülün menü/ayar ve dashboard'da gizlenmesi | Yerel test / Kodlandı | Registry filtreleri, firma bazlı aktivasyon ve kaldırma MySQL testleri; ürün listeleme ekranında aktif bağlantı filtresi |
| Dinamik bağlantı formu ve mağaza hesabı | Kodlandı | Şifreli oluşturma/düzenleme, aktif-pasif, desteklenirse test_connection işi; gerçek sağlayıcı testi modül aşamasında |
| Merkezi e-belge iş kuyruğu ve kayıt | Kısmi | Müşteri/vergi/adres ve satır KDV verileri payload'da; durum sorgulama ve iptal sözleşmesi mevcut; sağlayıcı UBL/PDF arşivi, yetkili indirme; mükellef sorgusu ve gerçek yasal doğrulama modüle bağlı |
| Merkezi kargo iş kuyruğu ve kayıt | Kısmi | Alıcı adresi, desi/ağırlık ve telefon doğrulaması; takip numarası, durum sorgusu ve iptal sözleşmesi; sağlayıcı PDF/PNG etiket arşivi; onaylı iade talebine ayrı gönderi, iade deposu, takip/iptal ve etiket sözleşmesi |
| Dashboard gerçek veri metrikleri, dönem seçimi ve satış grafiği | Kodlandı | Boş veri durumu, gerçek sipariş ve modül ölçütü MySQL testleri |
| Dinamik modül dashboard kartları | Kodlandı | Bağlantı, iş, hata, manifest tanımlı sum/latest ölçütler; yalnız etkin ve yetkili modüller |
| Finans/kârlılık, komisyon, mutabakat, detaylı raporlar | Kısmi | Satış, KDV, maliyet, komisyon/kargo, katkı; manuel sipariş hakediş/vade/doğrulama/fark, genel giderler, ürün/varyasyon/kategori/marka raporu ve stok değerlemesi; sağlayıcı kaynaklı otomatik hakediş, parçalı hakediş, mağaza finansı ve maliyet dağıtımı açık |
| Bildirim merkezi | Kısmi | Domain olaylarından yetkiye göre sipariş/stok bildirimi, kullanıcı bazlı okundu; hata, kritik stok, e-posta ve SaaS süre bildirimleri açık |
| Modül yükleme ve yönetimi ayrı sayfalar | Kodlandı | Yönetim ve imzalı ZIP yükleme ayrı rotalar, kişiselde owner ve SaaS platform yetkisi |
| Rapor Excel/PDF çıktıları, özelleştirilebilir düzen | Kısmi | CSV, gerçek XLSX, gelişmiş rapor CSV/XLSX, tarayıcıdan PDF kaydetme, kart sıralama/gizleme ve üç genişlik seçeneği; doğrudan PDF dosyası eksik |
| Premium Bootstrap 5.3.6 ortak stil sistemi | Kodlandı | Yerel Bootstrap ve ortak stil; Chromium davranış testleri var, görsel tasarım onayı açık |
| Responsive yan menü | Kodlandı | Chromium menü kapatma hatası bulundu ve 7ba112f commit'inde düzeltildi; d5e215b matrisi başarılı |
| Tema ve dil ayarları | Kapsam dışı | Türkçe UI, İngilizce kod |
| İşlem kuyruğu ve CLI worker | Kodlandı | Eski/şüpheli işler review, SafeRetry ile 5 deneme ve gecikme, pasif işlerin kuyruğu tıkamaması; yetkili ve referanslı inceleme, salt sorgu tekrar denemesi, doğrulanmış yayın/belge/gönderi sonuçları |
| Olay sistemi | Kodlandı | Transaction içinde katalog, stok, rezervasyon, sipariş, ödeme/iptal/iade olay kaydı ve manifest aboneliğine göre etkin bağlantılara idempotent kuyruk teslimi |
| REST API | Kısmi | Firma tokeni, kapsam, iptal; ürün GET/POST/PATCH/arşiv, kategori/marka/depo CRUD, nitelik ve varyasyon, sipariş, stok sayımı, iade talebi, etkin sağlayıcı belge/gönderi uçları; tüm liste uçları ile kategori oluşturma/güncelleme/silme için HTTP regresyonu eklendi; diğer mutasyon uçları ve tam OpenAPI şemaları açık |
| API istek sınırlama ve kayıtları | Kodlandı | Kimliği doğrulanmış token başına dakikada 120 istek, yalnız metadata ve HTTP durum kaydı; kötüye kullanım için IP/edge sınırı ayrı |
| Sistem durumu | Kısmi | Owner ekranında PHP/DB, disk, bileşenler, etkin bağlantı kuyruk sayıları, API metadata; yedekleme/geri yükleme, bakım modu ve çekirdek güncelleme açık |
| Webhook | Kısmi | Sağlayıcı doğrulama arayüzü, etkin bağlantı ve olay tekrar engeli; gerçek sağlayıcı imzası modül aşamasında |
| Audit log | Kısmi | Panel/API/güvenlik ve ödeme kayıtları, domain event geçmişi, işlem/tarih/kullanıcı arşiv görünümü ve sayfalama; retention ve değişiklik karşılaştırması açık |
| Veritabanı migration sistemi | Kodlandı | Core sürümlü, yeniden başlatılabilir SQL migration ve CLI; SaaS özel migration ayrımı mevcut; modül bağlantı veri migration sözleşmesi mevcut |
| Modül SDK | Kısmi | Manifest, adaptör, dinamik doğrulamalı işlem formları, ayrı menü/rota ve rapor sayfası (günlük metrik grafikleri), şifreli state migration/rollback; bağımlılıklar ve özel personel izinleri açık |
| Modül zamanlanmış sorguları | Kodlandı | Bağlantı bazlı 5–10080 dakika, test/ürün/sipariş sorguları, aktif/yetkili bağlantı kontrolü; CLI worker çalıştırılması gerekli |
| CI ve PHP 8.x uyumluluğu | Kodlandı / kısmi doğrulandı | Minimum PHP 8.0, hedef PHP 8.0, 8.1, 8.2, 8.3, 8.4 ve 8.5 × kişisel, paketli SaaS, ücretsiz SaaS; 18 Push + 18 PR. PHP 8.0–8.5 üç modda önceki 415e33c commitinde 36/36 başarılı; yeni head ayrı doğrulanır |
| Playwright tarayıcı ve HTTP kabul testleri | Kodlandı | İki mod, CSRF, yetki, menü, mobil, API kapsamları; son test sonucu gerekli |
| PHPStan/PHPCS/Stylelint ve kapsamlı güvenlik/yük testleri | Planlandı | |

## Onaylanan 32 bağımsız entegrasyon hedefi (tamamı planlandı)

**Pazaryeri (12):** Trendyol, N11, Pazarama, ÇiçekSepeti, idefix, Koçtaş, Teknosa, Beymen, Turkcell Pasaj, Trendruum, ToptanTR, Allesgo.

**E-belge (10):** Nilvera, NES e-Dönüşüm, İzibiz, QNB eSolutions (eFinans), Uyumsoft, Sovos Foriba, EDM Bilişim, Turkcell e-Şirket, Trendyol e-Faturam, BirFatura.

**Kargo (10):** Yurtiçi Kargo, Aras Kargo, DHL eCommerce (MNG), Sürat Kargo, PTT Kargo, hepsiJET, Kolay Gelsin, Scotty, Horoz Lojistik, UPS Türkiye.

Hiçbiri bu Core paketine gömülmedi. Gerçek API erişimi, SaaS ticari izinleri ve her özellik modül bazında ayrı doğrulanacak. Uluslararası pazaryerleri ve zorunlu entegratör onayı olan pazaryerleri kapsam dışı. Aracı kargo platformları, ön muhasebe/ERP henüz onaylanmadı.

## Core kabul kapısı

Core tamamlandı olarak işaretlenmeden önce kısmi ve planlanan Core satırlarının kapatılması veya kapsam değişikliğinin açıkça onaylanması gerekir. Sağlayıcı modülü yazılmadan önce ortak SDK sözleşmeleri, modül veri yükseltme/geri alma politikası, e-belge/gönderi/iade durum geçişleri, uzak olay ve sipariş durum uzlaştırması, tam ürün aktarımı, rapor dışa aktarımı, SaaS paket limitleri, parola kurtarma, ödeme ve faturalama altyapısı doğrulanmalıdır. Otomatik tahsilat için gerçek ödeme sağlayıcısı, yetkili test hesabı ve imzalı bildirim sözleşmesi gereklidir. Yasal e-belge üretimi ve canlı sağlayıcı testleri ilgili yetkili modüllere bağlıdır; Core'da sahte başarılı yanıt üretilemez. Son CI, HTTP/tarayıcı ve güvenlik kabulü yapılmadan main'e birleştirilmez. Bu geliştirme çalışmasında tema/dil ayarı eklenmemiş ve 32 sağlayıcı modülü başlatılmamıştır.

## Onaylanan Core kapsamı — kalan kabul işleri

Bu tablo, önceki envanteri tamamlayan açık iş listesidir. Yukarıdaki **Kodlandı** durumu ilgili alt özelliği ifade eder; bütün grubun tamamlandığı anlamına gelmez. Sağlayıcı modüllerine geçiş için bu açık işler kapatılmalı veya kullanıcı açıkça kapsamı değiştirmelidir.

| Grup | Kalan işler |
|---|---|
| Katalog | Nihai görsel/işlevsel kabul (zengin metin editörü dahil kodlandı) |
| Depo/stok | Mağazalara münhasır fiziksel stok tahsisi (mağaza stok üst sınırı hazır) |
| Sipariş | Nihai parçalı gönderi görsel/işlevsel kabul |
| İade | Dış belge referansı ilişkilendirme, düzeltme ve geçersiz işaretleme kodlandı; nihai kabul ve sağlayıcı belge doğrulaması açık |
| Pazaryeri ortak altyapısı | Keşif/eşleştirme, otomatik aktarım ve soru-cevap/kampanya nihai görsel/işlevsel kabulü |
| E-belge | Gelen belge, itiraz/iade belgesi, pazaryerine fatura iletimi |
| Kargo | Sipariş bazında kayıtlı maliyet/desi ve etkin bağlantı paket durum performansı raporlandı; iade kargosu ayrı durum ve teslim oranı olarak kodlandı; manuel fiyat/desi tarife karşılaştırması kodlandı; canlı/bölgesel teklifler, kapıda ödeme, gerçek taşıma süresi/sağlayıcı zaman damgaları, manuel belgelenmiş paket maliyetleri kodlandı; maliyet düzeltme/geçersiz işaretleme ve revizyon geçmişi kodlandı; otomatik sağlayıcı maliyeti ve nihai kabul açık; Core ilk teslim gözlemi süre analizi kodlandı |
| Finans | Genel tahsilat/ödeme panel filtreleri, CSV/XLSX ve işlevsel HTTP kabul senaryoları kodlandı ve CI doğrulandı; nihai görsel kabul açık |
| Dashboard | Günlük ciro/sipariş/iade tutarı/iade adedi için önceki eşit dönem karşılaştırma grafikleri ve CSV/XLSX kodlandı; doğrudan PDF, diğer gelişmiş grafikler ve nihai kabul açık; günlük sipariş/iade grafikleri mevcut |
| Bildirim | Gerçek MTA teslimat kabulü (panel/e-posta tercihleri, işlem hatası ve SaaS süre uyarıları kodlandı) |
| Kullanıcı/yetki | Depo/mağaza/modül ve işlem seviyesinde izin, alış fiyatı/kâr kısıtı |
| SaaS | Plan değişikliği ve oransal ücret, gecikme politikası, sözleşme geçmişine dayalı MRR/ARR/churn raporları; paket kullanımı ve onaylı tahsilat raporları kodlandı, görsel/işlevsel kabul açık; aylık/yıllık fiyat, duyuru ve destek önceliği kodlandı, son CI doğrulaması bekleniyor; gerçek ödeme başlatma ve otomatik belge için yetkili sağlayıcı seçimi |
| Modül SDK | Tanımlı modül sayfalarında personel görüntüleme/işlem izni ve seçili bağlantı/işlem/sayfa kapsamı kodlandı; etkin bağlantı işlem sağlığı ve durum değişiminde panel/e-posta uyarıları kodlandı; etkin modül sürüm değişikliği bildirimleri kodlandı; diğer modül operasyonları ve nihai kabul açık |
| API/Webhook | Tam OpenAPI şeması, diğer yazma uçlarının HTTP testleri; sağlayıcı doğrulaması modül aşamasında |
| Sistem/kalite | Core güncelleme, hata ekranı nihai görsel kabulü, denetim değişiklik karşılaştırmasının diğer alanlara genişletilmesi, KVKK anonimleştirme, PHPStan/PHPCS/CSS/JS kalite denetimi, eşzamanlılık/yük/güvenlik ve tüm ekranların görsel kabulü |

Gerçek sağlayıcı çağrısı yapılmadı. Test fixture'ı gerçek sağlayıcı değildir. Main'e birleştirme ve modül geliştirme onayı verilmemiştir.

### Katalog ve stok ek geliştirmeleri

- Ürün kopyalama (arşivli, yeni SKU, nitelikler/varyasyon/maliyet; görsel, barkod, stok ve uzak geçmiş kopyalanmaz), güvenli tek/toplu fiziksel silme ve toplu arşiv/aktivasyon kodlandı. Bağlı kayıtlar korunur.
- Etkin mağazalara toplu yayınlama (250 çift sınırı), çift bazlı hata sonucu ve mevcut uzak kaydı tekrar oluşturmayı engelleme kodlandı.
- XLSX fiziksel stok sayımı (1000 satır, atomik), sayım dışa aktarımı, stok hareketi filtre/sayfalama, fiziksel stok kritik eşiği ve yeni iade talebi bildirimi kodlandı. Test sonucu son commit için kontrol edilir.

### Hesap güvenliği ve kritik stok

- TOTP (RFC test vektörü), şifreli anahtar, tek kullanımlık 10 kurtarma kodu, parola doğrulamalı etkinleştirme/kapatma, tekrar kod engeli ve oturum iptali kodlandı. Authenticator uygulamasına elle anahtar girilir; QR yok. CLI parola sıfırlama ikinci faktörü kapatmaz.
- Ad soyad/telefon profil alanları ve stok değişimi, rezervasyon, politika değişiminde kritik eşik bildirimi kodlandı. Son commit test sonucu ayrıca doğrulanır.

### Belge ve kargo yönlendirme

- Varsayılan ve mağazaya özel kurallar, ödeme gerçekleşince kargo/e-İrsaliye kuyruğu veya fatura türü doğrulama görevi, hata inceleme bildirimi ve toplu belge/gönderi (50 sipariş, bağımsız sonuç) kodlandı. Vergi numarasından mükellef statüsü tahmin edilmez; doğrulanmış tür seçimi gerekir. Aynı sipariş için e-Fatura ve e-Arşiv çifti engellenir. Gerçek sağlayıcı testi yapılmadı.

### Operasyon ve raporlama

- Mağaza varyasyon fiyatlarını KDV, komisyon, sabit gider ve net satış marjı ile hesaplama ve kaydetme; dış kanala gönderim ayrıca onaylanır. Kalıcı otomatik fiyat politikası değildir.
- Ödenmiş siparişlerin toplu operasyon durum güncellemesi, geçiş ve firma izolasyonu, çift bazlı sonuç; ödeme ve iptal toplu çalıştırılmaz.
- Eşit uzunluktaki önceki dönem ile ciro/sipariş karşılaştırması, aktif satılmayan ürün raporu. Test sonucu son committe doğrulanır.

### Katalog görselleri ve hasarlı stok

- Nitelik ve değer yeniden adlandırma, merkezi kimlikler korunarak varyasyon JSON etiketlerinin güncellenmesi ve çakışma kontrolü. Uzak güncelleme ayrıca başlatılır.
- Çoklu görsel yükleme (10 dosya, bağımsız sonuç), sürükle-bırak ve klavye düğmeleriyle sıralama, firma ve tam liste doğrulaması.
- Ayrı hasarlı stok defteri: fiziksel iade tesliminde satılamaz ürün kaydı, karantina, geri kazanım ve imha hareketleri. Satılabilir stoktan ayrıdır; muhasebe değer düzeltmesi ayrı kalır. Son CI sonucu ayrıca doğrulanır.

- Dönem karşılaştırmasında aynı saniyede kaydedilen ödemelerin kapsam dışında kalmasına neden olan zaman sınırı düzeltildi; hasarlı stok geçmişi silme korumasına dahil edildi, 2FA kapatma denemeleri sınırlandırıldı. Son CI sonucu ayrı kontrol edilir.

### Controller mimarisi

TenantController merkezi rota ve yetki kontrolünü korur. Katalog, stok, sipariş/iade, firma yönetimi, entegrasyon ve rapor controller'ları ayrı dosyalara ayrıldı. Davranış korunarak çıkarım yapıldı; bütün kaynak kodu için nihai kalite denetimi henüz açık.

- Raporlarda 366 güne kadar özel tarih aralığı, önceki eşit dönem, ödeme tarihine göre ciro, CSV/XLSX ile ortak başlangıç/bitiş sınırları kodlandı. Stok ve katalog anlık ölçümlerdir; modül latest metriği dönem sonundaki son değerdir. Nihai CI kontrolü gereklidir.

- Aktif oturum kaydı, tek oturum sonlandırma, 12 saat boşta/7 gün mutlak süre, personel durum değişiminde oturum iptali, yönetici parola ve etkinse 2FA doğrulamalı personel parola sıfırlama kodlandı. Önceki oturumlar migration sonrası yeniden giriş gerektirir. CI sonucu ayrıca doğrulanır.

- Yerel manuel/API bekleyen siparişler için isteğe bağlı 5–10080 dakika rezervasyon süresi, worker ile atomik iptal ve stok rezervasyonunun serbest bırakılması; ödeme/iptal durumunda süre kaydı temizlenir. Dış pazaryeri siparişleri otomatik iptal edilmez, ayrı manuel stok rezervasyonları süresiz kalır. Worker düzenli çalışmalıdır. CI sonucu ayrı doğrulanır.

- Oturum tablosu nedeniyle eski kimlik bilgisi fixture'ı yeni kayıtlı oturum sözleşmesine uyarlandı; başka firmaya parola sıfırlama yasağı, hedef 2FA'nın korunması ve oturum iptali için testler eklendi.

- Bağımsız süreli manuel stok rezervasyonu (5–10080 dakika), kayıt bazlı bırakma ve worker ile sona erme; süresiz ve sipariş rezervasyonlarından ayrı koruma. Fiziksel stok değişmez.
- Doğrulanmış kısmi tutarlı ürün iadesi: seçilen iade adedinin tutarını aşamaz, gerçek iade tutarı üzerinden KDV düzeltmesi, referans tekrarı kontrolü. Aynı adet ikinci kez iade edilemez; bağımsız bedel düzeltmeleri ve indirim dağıtımı açık. CI doğrulaması son commit için gereklidir.

- Sipariş geneli indirim, komisyon, kargo ve diğer giderler kuruş hassasiyetinde kalemlere dağıtılır; KDV indirim sonrası tutara göre, iade üst sınırı indirimli tutara göre hesaplanır. Yeni kayıtlar için kalem katkısı giderleri içerir, eski dağıtılmamış kalemler raporda işaretlenir. CI sonucu ayrıca doğrulanır.

- Parçalı hakediş tahsilatları: benzersiz referans, değiştirilemeyen kayıtlar, toplam ve fark, kesinleştirme; eski tek ödeme kaydıyla çift tahsilat engeli. Mağaza bazlı katkı ve KDV oranına göre satış/iade raporları; etkin/yetkili mağazalar dışında sağlayıcı ayrıntısı gösterilmez. Otomatik sağlayıcı mutabakat aktarımı açık. CI sonucu ayrıca doğrulanır.

- Etkin mağaza ve ürün bazlı kalıcı otomatik fiyat politikası; yayın/güncelleme/fiyat senkronunda güncel maliyet ve KDV ile hesaplanır, açıkça manuel override önüne geçer. Kapatılınca manuel fiyatlar korunur. Mağaza/varyasyon bazlı stok üst sınırı, merkezi satılabilir stoktan fazla olamaz; münhasır fiziksel tahsis değildir. CI sonucu ayrıca doğrulanır.

- Kullanıcı bazlı panel/e-posta bildirim tercihleri, yetki tekrar kontrolü, etkin bağlantıya özel inceleme bildirimi, kontrollü e-posta kuyruğu ve SaaS kurulumunda abonelik bitişinden önce tek hatırlatma. Posta sunucusunun kabulü teslimat doğrulaması değildir; gerçek MTA testi açık. CI sonucu ayrıca doğrulanır.

- Firma bazlı müşteri ve çoklu adres defteri: arama, düzenleme, aktif/pasif, yerel siparişe kayıtlı adres seçimi ve değişmez sipariş anlık kaydı. Dış sipariş müşterileri otomatik deftere eklenmez. Tüm app PHP dosyalarında 300 satır üst sınırı ve isimli sınıf/interface/trait dosya eşleşmesi için CI mimari kontrolü eklendi; statik analiz ve genel kalite incelemesi açık.

- Merkezi ve mağazaya özel açıklama için Bootstrap uyumlu zengin metin editörü; biçimlendirme, listeler ve başlıklar. Sunucu DOM etiket izin listesi tüm nitelikleri ve aktif içeriği kaldırır; API/CSV/uzak içe aktarma da aynı temizlemeyi kullanır. Gerçek tarayıcı ve tüm ekranlar görsel kabulü açık.

- Yetkili fatura modülünün mükellef sorgusu sözleşmesi, doğrulanmış kayıtlı/kayıtlı değil durumuna göre açıkça etkinleştirilmiş otomatik belge türü seçimi, belirsiz durumda operatör incelemesi. Otomasyon kuralı ve bağlantı yeniden kontrol edilir. Gerçek sağlayıcı doğrulaması ve yasal belge kabulü modül aşamasında. CI sonucu ayrıca doğrulanır.

- SaaS aylık/yıllık ücret seçenekleri, ödeme dönemi ve teklif tutarı snapshot'ı, onayda dönem bazlı uzatma; platform duyuruları ve destek talebi önceliklendirme. SaaS dışı kurulumda ilgili tablolar oluşturulmaz. Plan değişikliği oransal hesaplama ve gerçek tahsilat açık. CI sonucu ayrıca doğrulanır.

- Sunucu yöneticisi için bakım modu CLI: web/API/webhook ve worker ortak kilidi, 503/Retry-After, mevcut işlemleri bitirmeden bakım açılmaz. SaaS firması platform geneli bakımı açamaz. Denetim kaydı saklama CLI: varsayılan kuru çalıştırma, en az 365 gün, bakımda açık --apply, 10000 kayıtlık sınır ve silme denetimi. Finansal kayıtları silmez. Son CI sonucu ayrıca doğrulanır.

- SDK modül bağımlılıkları: minimum/dışlayıcı maksimum sürüm, yükleme/güncelleme/rollback önkoşulu, döngü reddi, etkin bağımlı varken global ve firma bazında kapatma koruması, bağımlılık yetkisi yoksa çalışma/menü engeli. Otomatik harici paket indirme yapılmaz. CI sonucu ayrıca doğrulanır.

- Kurulum yedekleme/geri yükleme CLI: bakım kilidi altında MySQL InnoDB tabloları (binary dahil), uygulama şifreleme anahtarı, modül paketleri ve ürün görselleri; libsodium XChaCha20-Poly1305 akış şifrelemesi. Yalnız boş hedef DB ve özel depolama dizinine geri yüklenir, yapılandırma son aşamada yazılır ve bakım açık kalır. Harici DB nesneleri/posta sunucusu/env sırları ayrı yedeklenir. CI round-trip sonucu ayrıca doğrulanır.

- Parçalı gönderi: ödenmiş sipariş kalemlerine paket bazlı miktar/ölçü tahsisi, tam gönderiyle çakışma engeli, doğrulanmış taşıyıcı durum ve iptal, ayrı takip ve etiket. İptal doğrulanınca paket tahsisi bırakılır; stok yeniden düşülmez. PDF/PNG/ZPL etiket arşivi ve en fazla 50 etiketi ZIP olarak indirme. ZPL doğrudan yazıcıda çalıştırılmaz. CI sonucu ayrıca doğrulanır.

- Pazaryeri ortak kayıt sözleşmeleri: uzak kategori/marka keşfi, yerel seçimle eşleştirme, kampanya tarih/durum modeli, müşteri soru/yanıt işlemi (doğrulanmış sonuç), uzak iade durumu ve yerel talep bağlantısı; fiziksel iade veya para iadesi otomatik kabul edilmez. Sağlayıcı hakediş/tahsilat aktarımı ve idempotent yerel mutabakat, manuel kayıtla çakışmada inceleme. Zamanlanmış sorgu desteği. Gerçek modül kullanılmadı; CI sonucu ayrıca doğrulanır.

- Mağazaya özgü isteğe bağlı otomatik içe alma: ürün için yalnız SKU eşleştirme veya yeni oluşturma/eşleştirme; sipariş için seçilen depoya aktarım. Varsayılan manuel inceleme, mevcut ürün fiyat/stok üzerine yazılmaz. Uyuşmazlık ve doğrulama hatası incelemeye bırakılır, başarısız kalem işlemi geri alınır. CI sonucu ayrıca doğrulanır.

- Fiziksel stok yetersizliği 409 iş kuralı hatası olarak iletilir; otomatik sipariş aktarımı geri alınır ve inceleme kaydı korunur. Stok sınırı değişmedi.

- Firma sahibi için imzalı dış webhook: opt-in olaylar, şifreli tek gösterim anahtarı, transactional outbox, aynı teslimat kimliğiyle en fazla 5 deneme, etkin firma/abonelik/endpoint kontrolü, HTTPS 443, özel IP/DNS engeli ve IP sabitleme, yönlendirme/proxy kapalı. Yalnız izinli olay metadata alanları gönderilir. Gerçek uzak teslimat değil fixture transport test edilir; sunucu egress politikası ayrıca gereklidir.

- Bağımsız alacak/borç defteri: cari, belge referansı, vade, kalan/gecikmiş tutar, nakit/banka/diğer yöntemle doğrulanmış parçalı tahsilat/ödeme, değişmez ve idempotent kayıt, aşım ve firma izolasyonu. Gerçek para hareketi başlatmaz, sipariş/hakediş/gider raporlarına ikinci kez gelir/gider eklemez. CI sonucu ayrıca doğrulanır.

- REST API nitelik/nitelik değeri PATCH ve DELETE: mevcut merkezi nitelik yeniden adlandırma sözleşmesi, firma kapsamı, bağlı değer/kategori kuralı/ürün/varyasyon/eşleştirme silme koruması, bulunamayan üst kayıt 404. Marka ve nitelik mutasyonları için HTTP kabul testleri eklendi. Diğer mutasyonlar ve tam OpenAPI şeması açık.
- Hata ekranları: HTTP durumuna göre Türkçe başlık, oturum ve mevcut yetkili navigasyonun korunması, güvenli dönüş bağlantısı, 503 Retry-After ve beklenmeyen hatalarda rastgele sunucu log referansı. API başlangıç hataları JSON biçimini korur. 403 tarayıcı regresyonu eklendi. Nihai görsel kabul ve son CI doğrulaması açık.

- SaaS kullanım ve finans görünümü: platformda 50 firma/sayfa, ürün/etkin bağlantı/personel/depo/varyasyon/etkin API anahtarı kullanım ve limitleri; firma sahibi yalnız kendi kullanımını görür. Süresi dolmuş, askıda, iptal ve deneme abonelik sayıları ayrı; etkin firma/paket ve süre kontrolüyle aktif abonelik sayısı. Son 12 takvim ayında onaylanan ödemeler, sıfır aylar dahil. Aktif paketlerin aylık liste fiyatı toplamı açıkça MRR/ARR değildir; gerçek sözleşme dönem ve değişiklik geçmişi, MRR/ARR/churn ve oransal paket değişimi açık. Kişisel modda servis ve rotalar kapalı, yeni tablo yok. MySQL ve tarayıcı kabul testleri eklendi; güncel CI sonucu ayrıca doğrulanır.

- SaaS platform erişim regresyonu: firma yöneticisi için platform rotasının mevcut 404 sözleşmesi korunur; platform raporları firma paneline eklenmez.

- Denetim değişiklik karşılaştırması (kısmi): 3.26.0-core migration ile denetim kaydına bağlı JSON değişiklik ayrıntısı; ürün adı/kategori/marka/maliyet/fiyat, kategori adı ve üst kategori eski/yeni değerleri. Ürün açıklaması ve firma bilgileri için yalnız alan değişim işareti, kişisel iletişim/vergi/adres içeriği saklanmaz. Kayıt işlemle aynı transaction içinde, panel aktörü doğrulanır, no-op ve geri alınan işlemler ayrıntı üretmez. Denetim ekranında açılır karşılaştırma, mevcut firma/owner yetkisi ve filtreler korunur; saklama politikası ayrıntıları da siler. API ve iç servislerde kullanıcı kimliği yoksa NULL; API token kimliği, toplu güncelleme, diğer varlıklar ve KVKK anonimleştirme açık. Birim/MySQL/tarayıcı testleri eklendi. Yeni CI doğrulanacak.

- Denetim karşılaştırması genişletildi: özel rol oluşturma/düzenleme ve personel rol atama/kaldırma aynı transaction içinde kayıtlıdır. Yetkiler sıralı ve tekrarsız karşılaştırılır, rol adı içeriği saklanmaz, rol ID 0 varsayılan rolü ifade eder. Başka firma aktörü işlemi ve denetim kaydını birlikte geri alır; değişiklik olmadan yeni ayrıntı üretilmez. Mevcut audit_changes tablosu kullanılır; yeni migration yok. MySQL ve tarayıcı regresyonları eklendi. Diğer varlıkların karşılaştırması ve KVKK anonimleştirme açık.

- MySQL JSON nesnesinin anahtar sırası değişebildiği için kategori ve rol denetim testlerinde önce/sonra değerleri ayrı strict karşılaştırılır. Yeni head CI sonucu ayrıca doğrulanır.

- Depo profilinde yapılandırılmış denetim: depo adı ve önceliği eski/yeni değerleri, adres/il/ilçe/posta kodu/telefon yalnız değişim işareti. Panel aktörü firma kapsamında, aynı transaction ve mevcut audit_changes tablosu kullanılır. MySQL testi eklendi; diğer varlıklar açık, güncel CI doğrulaması gerekli. Kategori denetim karşılaştırma testi JSON anahtar sırasından bağımsız kesin alan kontrolü kullanır.

- Denetim geçmişi genişletildi: varyasyon SKU/fiyat/özel maliyet, barkod ve nitelik değişim işareti, nitelik/değer adları, ürün arşiv/aktivasyon ve toplu ürün/varyasyon fiyatları. Panel aktörü aktarılır; işlemle aynı transaction, no-op ve rollback kontrolü. Yeni birim/MySQL testleri eklendi. Diğer varlıklar, API anahtarı aktör kimliği ve KVKK anonimleştirme açık; güncel CI sonucu doğrulanacaktır.

- REST API veri doğrulama: JSON nesnesi zorunluluğu, taşma/boolean/kesirli kimlik ve stok miktarı reddi, sipariş kalemlerinin 1–100 sıralı kayıt ve pozitif tam sayı adet doğrulaması; stok sayımında varyasyon/depo firma kapsamı 404. Depo oluşturma/düzenleme, kullanımda silme koruması, stok sayımı, ödenmiş sipariş ve yinelenen siparişte tek stok düşümü, geçersiz iade ve bulunamayan belge/gönderi bağlantısı için HTTP regresyonları eklendi. Gerçek sağlayıcı çağrısı yok; tam OpenAPI ve kalan mutasyonların HTTP kabulü açık. Son CI ayrıca doğrulanır.

- Depo denetim izolasyon testi: diğer firmanın meşru geçmişini yok saymak yerine hedef depo kaydının diğer firmada görünmediği ve yabancı depo güncellemesinin 404 ile reddedildiği doğrulanır. Üretim yetki koşulu değişmedi.

- REST API katalog ve sipariş veri tipleri sıkılaştırıldı: cursor, nullable kategori/marka/üst kategori kimlikleri, metin, boolean, tutar, ölçü, varyasyon nitelikleri, depo önceliği ve iade adedi doğrulaması; ürün kategori/marka bağlantıları firma kapsamıyla kontrol edilir. Kısmi ürün ölçüsü PATCH mevcut diğer ölçüleri korur. Benzersiz kayıt çakışması HTTP 409 döndürür. Ürün oluşturma/güncelleme/arşivleme ve varyasyon oluşturma/güncelleme/silme/son varyasyon koruması için HTTP regresyonları, ölçü birleştirme için MySQL testi eklendi. Tam OpenAPI, olumlu iade ve etkin belge/gönderi HTTP kabulü açık; yeni head CI doğrulanmalıdır.

- OpenAPI 3.1 JSON sözleşmesi: 11 token korumalı Core kaynağının gerçek `/index.php?r=api/v1/...` query routing adresi, yöntem/rota listeleri, istek ve liste yanıtı şemaları, Bearer kimlik doğrulaması ve hata durumları. `x-resource-schemas` ile rota bazlı doğru şema seçimi açıklanır; yöntem/rota ve token kapsamı eşleşmesi birim testine bağlandı. Sağlayıcı ingress, billing ve outbound webhook şemaları, bağımsız OpenAPI conformance doğrulaması ve diğer HTTP kabulü açık. SaaS test fixture ürün limiti mükerrer SKU 409 testine yer açacak şekilde düzenlendi (üretim limitleri değişmedi). CI yeni commit için ayrıca doğrulanmalıdır.

- Raporlama: seçilen tarih aralığında hareket olmayan günler dahil günlük ciro/sipariş/iade tutarı ve adedi; kısmi günlerde gerçek başlangıç/bitiş uygulanır. Günlük sipariş ve iade grafikleri, açılabilir günlük değer tablosu; ürün/kategori/marka performansı kimlik bazında gruplanır. Gelişmiş CSV ve gerçek XLSX çıktıları aynı rapor veri kaynağını kullanır: günlük döküm, dönem karşılaştırması, finans, ilk 20 katalog/iade kırılımı, anlık depo değerlemesi, etkin mağazalar, KDV, genel giderler, en fazla 100 satılmayan ürün. Mevcut özet dışa aktarım korunur, rapor yetkisi zorunlu, CSV formül enjeksiyonu koruması; XLSX metinler formül değildir. Doğrudan PDF ve nihai görsel kabul açık; son CI doğrulanmalıdır.

- Denetim geçmişi: müşteri ve adres defteri oluşturma/düzenleme/aktif-pasif işlemleri, marka oluşturma ve yeniden adlandırma işlemle aynı transaction içinde denetlenir. Müşteri adı, e-posta, telefon, vergi ve tüm adres alanlarında yalnız değişim işareti saklanır, eski/yeni kişisel içerik denetim JSON'una kopyalanmaz; aktiflik ve marka adı karşılaştırılır. Panel aktörü firma kapsamıyla doğrulanır, hatalı aktör yazımı geri alır, no-op ayrıntı oluşturmaz; başka firma müşteri/marka işlemleri 404. Marka panel ve REST API ortak servis kullanır; API token aktörü ve diğer varlıklar ile KVKK anonimleştirme açık. Yeni migration yok; birim ve MySQL regresyonları eklendi, CI ayrıca doğrulanmalıdır.

- Müşteri/marka denetim MySQL regresyonunda firma 2'ye ait gerçek fixture personeli kullanılır; yabancı aktörle rollback testi korunur. JSON alan sırası bağımsız kontrol edilir. Üretim güvenlik koşulları değiştirilmedi.

- REST API denetim aktörü: 3.27.0-core migration ile başarılı HTTP mutasyonunun ana denetim kaydına doğrulanmış sayısal API anahtarı kimliği bağlanır; işlem ve aktör bağlantısı atomiktir. İşlem içinde firma, iptal durumu ve yazma kapsamı yeniden doğrulanır. Token değeri/hash'i denetim geçmişine yazılmaz; iptal sonrası tarihsel kimlik korunur; owner denetim ekranında API anahtarı numarası gösterilir. Saklama politikası ana denetim kaydını silerken aktör bağlantısı da silinir. Eski kayıtlar ve iç servisler için aktör bilinmeyebilir; ayrıntılı `change.*` kayıtlarının token ile doğrudan ilişkilendirilmesi, KVKK ve son CI doğrulaması açık. MySQL regresyonları eklendi.

- API denetim ayrıntısı: doğrulanmış token kimliği işlem kapsamına bağlanır ve aynı transaction içindeki `change.*` ayrıntılarına aktarılır. Başka firma bağlamı reddedilir; rollback/exception sonrasında kimlik temizlenir, iç servis veya panel işlemlerine taşınmaz. Denetim ekranında sayısal API anahtarına göre filtre, sayfalama boyunca filtre korunması, yetkisiz personel reddi. Token gizli değeri/hash'i saklanmaz. MySQL rollback/izolasyon ve gerçek HTTP panel kabul testleri eklendi; yeni migration yok. KVKK anonimleştirme ve diğer açık Core alanları devam ediyor.

- İade faturası referansı: 3.28.0-core migration, doğrulanmış iade kaydına dışarıda düzenlenmiş iade ve asıl fatura numarası/tarihinin operatör tarafından onaylanarak bağlanması; firma ve aktör kontrolü, tekrar kayıt idempotent, farklı referans çakışması 409, sipariş işlem geçmişi, iade geçmişi ve tamamlanmış iade talebinde gösterim. Aynı belge birden çok iadeyi kapsayabilir; bir iade için tek referans kaydı tutulur. Belge içeriği doğrulanmaz, yasal fatura oluşturulmaz, para veya stok hareketi yapılmaz; otomatik belge doğrulama/iletim sağlayıcı aşamasında, düzeltme/iptal iş akışı ve nihai görsel kabul açık. MySQL ve tarayıcı testi eklendi.

- İade fatura referans geçmişi: 3.29.0-core migration ile ilk kayıt korunur, firma sahibi gerekçe seçerek yerel referansı düzeltebilir veya geçersiz işaretleyebilir; yeniden ilişkilendirme mümkündür. Sürüm kontrolü eski formun yeni kaydı ezmesini önler, aynı etkin değere düzeltme no-op, firma/owner doğrulaması, işlem geçmişi ve son 200 revizyon + ilk kayıt görüntüleme. Mali belge iptali, sağlayıcı doğrulaması, para ve stok hareketi yapılmaz. MySQL yetki/izolasyon ve HTTP düzeltme/çatışma/geçersiz işaretleme testleri eklendi; yeni CI ve nihai kabul açık.

- Genel finans defteri: cari/belge referansı arama (literal LIKE karakterleri), alacak/borç türü, açık/vadesi geçmiş/tamamlanmış durum filtreleri hem yükümlülük hem ilişkili ödeme listesinde uygulanır. Genel özet tüm kayıtları kapsar; filtreli listeler ve CSV/gerçek XLSX çıktıları bölüm başına 200 kayıtla sınırlandırılır, aşım uyarısı görünür. Sahip yetkisi korunur, CSV formül koruması, XLSX sayısal tutarlar, boş sonuç mesajları. HTTP senaryoları: alacak/borç oluşturma, mükerrer kayıt, kısmi ve nihai tahsilat, fazla ödeme reddi, borç ödeme, filtreli indirme ve personel reddi. Bu bağımsız defter banka işlemi başlatmaz veya satış/kâr toplamlarını değiştirmez. Nihai görsel kabul ve yeni CI doğrulaması açık.

- Kargo raporu: ödeme tarihine göre ödenmiş siparişlerin kayıtlı kargo maliyeti, pozitif maliyetli sipariş sayısı ve desi toplamı; aynı sipariş maliyeti paket sayısıyla çoğaltılmaz. Oluşturma tarihine göre yalnız etkin kargo bağlantılarının tam/parçalı paket adetleri ve güncel teslim, iptal/ret/geri dönüş, sonuçlanmamış durumları, teslim oranı. Rapor ve gelişmiş CSV/XLSX çıktısı; kurulmamış/pasif bağlantı isimleri ve boş bağlantı bölümü gösterilmez. İade gönderileri, tarihsel durum anlık görüntüsü, teslim süresi ve sağlayıcı ücretleri dahil değil; tarife karşılaştırması ve kapıda ödeme açık. MySQL ve tarayıcı testleri eklendi; CI ve nihai kabul bekleniyor.

- Üç kurulum modeli: kişisel/tek firma, paketli SaaS, ücretsiz SaaS. SaaS kurulumunda paket yönetimi seçimi; mevcut kurulumlar varsayılan paketli davranışı korur. Platform yöneticisi onay ve bakım kilidiyle geçiş yapabilir. Ücretsiz modda paket/abonelik/ödeme menüleri, rotaları, ödeme webhook'u, abonelik uyarıları ve paket bazlı limitler kapalı; kayıt doğrulaması ve firma onayı korunur, yeni üyeler için abonelik yaratılmaz. Kurulu ve sistemde etkin modüller paket izni olmadan firma tarafından etkinleştirilebilir, bağımlılık ve firma izolasyonu korunur. Geçmiş ödeme/abonelik kayıtları değiştirilmez; yeniden açılışta eski haklar tekrar geçerli, aboneliği olmayan firmalara yönetici ataması gerekir. Üç kurulum için CI matrisi eklendi; eşzamanlı geçiş, erişim ve geçmiş koruma testlerinin sonucu henüz doğrulanmadı. Sağlayıcı modülleri başlanmadı.

- PHP uyumluluk kabul kapısı: minimum PHP 8.0 korunur; PHP 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 sürümlerinin her biri üç kurulum modelinde sözdizimi, mimari, birim, MySQL ve HTTP/Playwright kontrollerine alınır. Her job istenen PHP major/minor sürümünü ve zorunlu uzantıları doğrular. 18 Push + 18 PR = 36 bağımsız CI job. Tüm güncel head job'ları başarılı olmadan uyumluluk tamamlandı denmez; eski PHP sürümleriyle uyumluluk, güvenlik desteği veya üretim önerisi anlamına gelmez.

- Modül sayfası personel yetkisi: firma sahibi etkin ve tanımlı sayfası olan modül için personel başına erişim yok/görüntüle/işlem yap izni verebilir. Menü ve sunucu tarafında GET/POST ayrımı; API anahtarları, bağlantı ayarları ve genel entegrasyon rotası sahibine özel kalır. Modül dashboard kartları izinsiz personele gösterilmez. Firma izolasyonu ve denetim kaydı; modül pasifken sayfa erişimi Registry tarafından engellenir. Bu ilk kapsam modülün tüm tanımlı sayfalarına ortak izin verir; bağlantı/depo bazlı ve tekil işlem izinleri, ortak katalog/sipariş/rapor verilerindeki mağaza kapsamı ayrı geliştirme gerektirir. MySQL ve birim testleri eklendi; yeni CI bekleniyor.

- Modül operasyon sayfalarında bağlantı ve tekil işlem kapsamı: 3.31.0-core ile personel/modül bazlı isteğe bağlı allowlist; mevcut geniş izinler korunur, kısıtlı modda boş seçim erişim vermez. Firma sahibi etkin bağlantı ve manifestte tanımlanmış sayfa işlemlerini seçer. GET metrikleri yalnız izinli etkin bağlantılardan; POST sırasında personel satırı kilitlenerek güncel izin, bağlantı ve işlem yeniden doğrulanır. Kısıtlı modülün genel dashboard kartı gizlenir; geniş kapsamlı ortak sipariş/katalog/finans raporlarının mağaza/depo izolasyonu henüz tamamlanmadı. Yetki kaldırıldığında kapsam silinir; MySQL üç mod testlerine senaryolar eklendi, yeni CI doğrulaması açık.

- Modül sayfası kapsamına isteğe bağlı tekil sayfa allowlist'i eklendi. Mevcut kapsam kayıtlarında sayfa alanı yoksa önceki erişim korunur; açık ve boş allowlist tüm modül sayfalarını engeller. Menü, GET ve POST rota izni ve işlem sırasında okunan güncel domain kapsamı aynı kuralı uygular. Ücretsiz SaaS Playwright kabul senaryosu: seçili sayfa/bağlantı, yasak doğrudan GET/POST, sahte bağlantı ve izinli kuyruk işlemi; kişisel/paketli MySQL ve ortak birim senaryoları. Yeni head CI ve nihai görsel kabul açık; ortak sipariş/katalog/depo ve maliyet yetkileri ayrıca tamamlanmalıdır.

- İade kargosu performans raporu: etkin kargo bağlantıları için oluşturma tarihi bazında ayrı paket, teslim, iptal/ret/geri dönüş, sonuçlanmamış ve teslim yüzdesi. Normal paketlerle birleştirilmez; yalnız mevcut taşıyıcı durumu raporlanır, fiziksel depo kabulü veya para iadesi çıkarımı yapılmaz. Gelişmiş CSV/XLSX ortak satırlarına eklendi; pasif/kurulmamış bağlantılar ve diğer firmalar kapsam dışı. Tarih ve firma izolasyonu, gerçek fixture teslim oranı, export ve modülsüz üç kurulum senaryoları eklendi. Yeni CI ve görsel kabul açık; gerçek sağlayıcı ve teslim süresi doğrulaması ayrı kalır.

- İlk doğrulanmış teslim gözlemi (3.32.0-core): tam, parçalı ve iade gönderilerinde geçerli teslim durumuna ilk geçişte değişmez gözlem zamanı kaydedilir. Dönemde oluşturulan ve güncel durumu teslim olan paketlerin oluşturma–gözlem arası ortalama/minimum/maksimum saatleri ve ölçüm kapsamı ayrı raporlanır; CSV/XLSX dahil. Geçmiş teslimler için zaman uydurulmaz, ölçüm yoksa boş/veri yok. Gerçek taşıyıcı teslim veya teslim alma zamanı ve SLA doğrulaması değildir; sorgulama gecikmesi dahildir. MySQL ve üç mod kurulum testleri eklendi; yeni CI açık.

- Manuel kargo tarife karşılaştırması (3.33.0-core): firma sahibi etkin ve gönderi oluşturma yeteneği olan bağlantılar için pozitif üst desi sınırı ve KDV dahil TL tutarı kaydeder/günceller/siler. En küçük kapsayan üst sınır seçilir, fiyat bilinmeyenler sona alınır; sınır üstünde tahmin yapılmaz. Firma/modül/bağlantı ve rol doğrulaması, denetim kaydı, en fazla 100 kademe. Kurulu/etkin olmayan bağlantılar görünmez. Mevcut ödeme veya kargo maliyeti değiştirilmez. Bölge, ek ücret, otomatik sağlayıcı tarifesi, canlı teklif, kapıda ödeme ve nihai görsel kabul açık; yeni CI bekleniyor.

- Belgelenmiş kargo paket maliyeti (3.34.0-core): etkin kargo bağlantısının uzak kimliği doğrulanmış tam/parçalı/iade gönderisine firma sahibi dış fatura referansı, belge tarihi ve KDV dahil toplam TL tutarı kaydeder. Paket türü/bağlantı/id bazında tek değişmez kayıt, tam tekrar idempotent, çelişkili tekrar reddedilir; denetim kaydı ve firma izolasyonu. Belge tarihine göre ayrı rapor ve CSV/XLSX; sipariş maliyeti veya ödeme/stok kayıtlarını değiştirmez. Düzeltme, otomatik fatura doğrulaması ve gerçek sağlayıcı verisi henüz yok. Kapıda ödeme için ödenmemiş siparişin gönderilebilirliği ve tahsilat yaşam döngüsü ayrıca tasarlanmalıdır; mevcut paid koşulu korunmuştur. Yeni CI bekleniyor.

- Belgelenmiş kargo maliyetinin revizyonu (3.35.0-core): firma sahibi ilk kayıt ve önceki revizyonları koruyarak düzeltme, geçersiz işaretleme ve yeniden geçerli kılma yapabilir. Gerekçe, aktör, zaman, önceki revizyon kimliğiyle eşzamanlı değişiklik koruması, firma/etkin bağlantı doğrulaması ve denetim kaydı. Son geçerli belge tarihi ve tutarı raporlanır; geçersiz paket maliyetleri toplama girmez. İlk kayıt üzerinden revizyon atlanamaz. Geçmiş görünümü son 200 revizyon ve ilk kayıt. Sipariş/ödeme/stok etkisi yok. MySQL regresyon senaryoları eklendi; CI ve nihai görsel kabul açık.

- Bağlantı işlem sağlığı: firma sahibi sistem durumu ve etkin modülün entegrasyon ekranında hazır/ertelenmiş/çalışan/15 dakikadan eski çalışan/inceleme/tamamlanmış iş sayılarını ve en eski hazır iş zamanını bağlantı bazında görür. Registry ile firma, paket ve etkinlik kapsamı korunur; pasif veya kurulmamış modüller görünmez. Kuyruk verisine dayalı gözlem, canlı sağlayıcı sağlık testi değildir; otomatik sağlık/versiyon bildirimi ayrı açık iş. MySQL ve ücretsiz SaaS HTTP/tarayıcı testleri eklendi; yeni CI doğrulaması açık.

- Günlük dönem karşılaştırması: ödeme tarihi bazında seçilen ve hemen önceki eşit uzunluktaki dönem, takvim günü sırası ile eşleştirilir; sıfır hareketli günler korunur, kısmi günler açıklanır. Ciro ve ödenmiş sipariş için ortak ölçekli karşılaştırma grafikleri, erişilebilir tablo ve gelişmiş CSV/XLSX dökümü. Firma ve rapor yetkisi mevcut rapor katmanından korunur. Üç kurulum modelinin HTTP ve birim senaryoları eklendi, yeni CI ve nihai görsel kabul açık.
- Bağlantı sağlığı MySQL testindeki durum değişkeni çakışması giderildi; modül state nesnesi korunur. Yeni CI doğrulaması açık.

- Bağlantı sağlık uyarısı (3.36.0-core): mevcut worker etkin firmaların ve Registry kapsamındaki etkin bağlantıların yerel kuyruk durumunu değerlendirir. İnceleme/uzun süren iş durumuna ilk girişte bildirim, sağlıklı gözlem sonrası yeni sorun tekrar bildirim üretir; aynı durum tekrarında mükerrer bildirim yok. Firma sahibinin panel/e-posta tercihleri, pasif/kurulmamış modül görünmezliği ve yerel ID/sayılarla sınırlı bildirim içeriği korunur. Canlı sağlayıcı sağlık testi ve gerçek MTA teslimi değildir. MySQL, ücretsiz SaaS mail fixture ve HTTP testleri eklendi; CI açık.
- ZIP etiket arşivinin 0600 izinleri dosya oluşturulup kapatıldıktan sonra doğrulanır. Yeni CI doğrulaması açık.

- Etkin modül sürüm değişikliği uyarıları (3.37.0-core): mevcut worker firma bazında ilk erişilebilir sürümü referans alır, sonradan gözlenen etkin sürüm değişimini (güncelleme veya rollback) bir kez bildirir. Paket yetkisi, bağımlılık, global ve firma etkinliği Registry ile korunur; eski sürüm gözlemleri saklanır, pasif/kurulmamış modül bildirimleri görünmez. Panel/e-posta tercihleri, sürüm bilgisi ve önceki/yeni sürüm görünümü. Uzak güncelleme kataloğu veya henüz yüklenmemiş yeni sürüm keşfi değildir; iki gözlem arasındaki ara sürümler bildirilmeyebilir. İmzalı fixture güncelleme/rollback ve üç mod regresyonları eklendi, yeni CI açık.

- Günlük iade dönem karşılaştırması: iade kayıt tarihine göre önceki eşit dönemle tutar ve iade edilen ürün adedi karşılaştırılır, satıştan bağımsız hareket ve sıfır günler korunur. Ortak ölçekli iki ek grafik, erişilebilir tablo ve gelişmiş CSV/XLSX sütunları. Firma filtresi ve mevcut rapor yetkisi korunur; banka iadesi veya net kâr doğrulaması değildir. Birim, MySQL ve üç kurulum modeli HTTP kabul senaryoları eklendi; yeni CI ve nihai görsel kabul açık.

- Alan bazlı denetim genişletmesi: depo/varyasyon kritik stok ve güvenlik stoku ayarı, mağaza/ürün otomatik fiyat kuralı (sabit gider, komisyon, hedef marj) ve mağaza/varyasyon stok üst sınırı ekleme, değiştirme, kaldırma işlemlerinde önceki/yeni değer ve kapsam kimliği saklanır. Kullanıcı kimliği HTTP çağrısından aktarılır; değişmeyen değerler mükerrer geçmiş oluşturmaz. Geçersiz aktör veya başarısız işlemde denetim ve değişiklik birlikte geri alınır; yeni alanlar açık allowlist ile sınırlıdır. Ortak birim/MySQL ve ücretsiz SaaS tarayıcı senaryoları eklendi; yeni CI açık. Fiziksel stok tahsisi ve diğer denetim alanları açık kalır.

- Denetim genişletmesi: mağaza bazlı ürün/sipariş otomatik aktarım politikasının önceki/yeni değeri ve sipariş için seçilen depo değişikliği bağlantı kimliği ile kaydedilir. HTTP aktörü, aynı değer için mükerrer kayıt yok, firma izolasyonu ve aynı transaction içinde kayıt. MySQL JSON nesne anahtar sırasından bağımsız fakat değer/tip açısından katı regresyon kontrolleri; dashboard fixture kimliği tamamlandı. Yeni CI bekleniyor.

- Stok sayımı denetimi: manuel fiziksel sayım ve XLSX toplu sayım işlemlerinde depo/varyasyon bazında önceki ve yeni fiziksel adet ve aktör kaydedilir. Değişmeyen sayım kaydı oluşturmaz, başka firmaya ait aktör stok ve denetim işlemini geri alır. MySQL ve ücretsiz SaaS regresyonları eklendi. Depo eşik testi doğru firma aktörünü kullanacak şekilde düzeltildi. Nihai stok tahsisi ve görsel kabul açık; yeni CI bekleniyor.

- Denetim geçmişinde işlem adı araması artık `%`, `_` ve kaçış karakterini düz metin olarak işler. XLSX stok sayımında aktör, önceki/yeni değer ve başarısız aktarımda denetim kaydı oluşmaması için ek regresyon kontrolleri eklendi; yeni CI açık.

- Manuel stok düzeltmesi, depolar arası transfer ve süresiz manuel rezervasyon/serbest bırakma alan bazlı denetimi: HTTP aktörü, varyasyon ve depo kimliği, önceki/yeni fiziksel veya rezerve miktar aynı transaction içinde kaydedilir. Transfer iki depo için ayrı kayıt üretir; geçersiz aktör veya stok hatası tüm stok/denetim değişikliklerini geri alır. Mevcut rezervasyon koruması, stok hareketleri ve senkronizasyon devam eder. Süreli rezervasyon ve hasarlı stok işlemlerinin ayrıntılı aktör denetimi ile fiziksel münhasır mağaza tahsisi açık. Birim, MySQL, ücretsiz SaaS tarayıcı senaryoları eklendi; yeni CI bekleniyor.

- Süreli manuel rezervasyon oluşturma/kaldırma ve otomatik süre sonu denetimi: rezervasyon ID, varyasyon/depo, oluşturma anındaki miktar ve bitiş zamanı, etkinlik değişimi, kullanıcı veya otomatik sistem kaydı. Hasarlı stok karantina, geri kazanım ve imha işlemleri hasarlı miktarın önceki/yeni değerini; karantina ve geri kazanım ayrıca satılabilir stok değişimini kaydeder. Aynı transaction içinde, firma dışı aktörde rollback ve tekrar kaldırmada mükerrer kayıt yok. Otomatik iade kabulünün ayrı mevcut hareket kaydı korunur; bu geliştirme manuel hasarlı stok işlemlerine yöneliktir. Birim/MySQL ve ücretsiz SaaS veri testleri eklendi; yeni CI açık. Münhasır mağaza stok tahsisi açık.

- İade denetim zinciri: talep oluşturma/onay/ret/fiziksel kabul/tamamlama durumları, adet, kodlu gerekçe, stok kabul seçimi ve sonuç iade ID'si; kaydedilen iade tutarı/KDV/geri kazanılan maliyet, satılabilir stoka dönüş veya hasarlı stok kabulünün önceki/yeni miktarı. Firma, kullanıcı veya API bağlamı ve sipariş/kalem/depo kimlikleri korunur. Serbest açıklama ve dış doğrulama referansı ayrıntılı denetime kopyalanmaz. Mükerrer doğrudan iade yeni denetim oluşturmaz, geçersiz aktörde işlem geri alınır. Para transferi veya gerçek sağlayıcı doğrulaması yapılmaz. Birim/MySQL ve ücretsiz SaaS regresyonları eklendi; yeni CI açık.

- Sipariş operasyon durumunun alan bazlı denetimi: hazırlama, paketleme, kargolama ve teslim geçişlerinde önceki/yeni durum, firma, sipariş ve aktör aynı transaction içinde kaydedilir. Toplu operasyon da aynı yolu kullanır; aynı durum tekrarı, geçersiz geçiş ve firma dışı aktör yeni denetim üretmez. Müşteri bilgileri ve sipariş notları değişiklik kaydına kopyalanmaz. Birim, MySQL ve ücretsiz SaaS regresyonları eklendi; yeni CI ve nihai kabul açık.

- Sipariş ödeme/iptal denetimi: ilk sipariş kaydında tutar ve durum, ödeme/iptalde önceki-yeni durum, panel aktörü veya sistem/kanal/rezervasyon süresi kaynağı aynı transaction içinde kaydedilir. API oluşturma mevcut token bağlamını kullanır; geçersiz firma aktörü stok değişiminden önce reddedilir, tekrar işlem yeni kayıt üretmez. Müşteri verisi denetime kopyalanmaz. Gerçek tahsilat veya banka iadesi yapılmaz. Operasyon regresyonundaki yanlış firma aktörü düzeltildi; güvenlik kontrolü korunur. Birim/MySQL/ücretsiz SaaS testleri eklendi, yeni CI açık.

- Personel kaynak yetkileri (3.38.0-core): firma sahibi rol izinlerine ek olarak seçili depo veya seçili mağaza kapsamı tanımlayabilir. Depo kapsamı seçili depoların stok, rezervasyon ve hasarlı stok görünümlerini; seçili işlemlerle stok düzeltme, transferin iki ucu, sayım, politika, rezervasyon ve hasarlı stok mutasyonlarını sınırlar. Depo oluşturma/silme, Excel aktarımı ve kapsamlanmamış ortak ekranlar kapalıdır. Mağaza kapsamı mevcut modül sayfa/işlem izinleriyle kesişir; yalnız etkin seçili marketplace bağlantıları ve ilgili metrikler görünür. Boş kapsam erişim vermez. Firma/aktör doğrulaması, denetim ve mutasyonda personel satırı kilidi eklenmiştir. Depo ve mağaza kapsamı bu aşamada alternatif modlardır; birlikte kapsam, sipariş/rapor/ürün veri filtreleri, kapsamlı Excel ve tam HTTP/görsel kabul açık kalır. Önceki ödeme testi platform aktörü yerine firma personeliyle düzeltildi. Yeni CI bekleniyor.

- Birleşik personel kaynak kapsamı: seçili etkin mağaza ve bütün sipariş kalemlerinin seçili depolarda bulunması şartıyla sipariş liste/detay, ödeme/iptal, not ve durum işlemleri; kapsamlı sipariş Excel, seçili depo stok Excel, ödeme tarihine göre brüt satış raporu CSV/XLSX. Eksik depo verisi veya boş kapsam erişim vermez. Alış maliyeti ve kârlılık için ayrı açık rol izinleri; maliyet izni olmayan personelde maliyet içeren ürün ekranları kapalı, iki finans izni bulunmadığında dashboard/rapor satış özetiyle sınırlı ve modül metrikleri kapalı. Birleşik kapsamda modül yazma, iade, yeni sipariş, toplu sipariş, kapsamlı Excel içe aktarım ve tam finans raporu henüz kapalı; maliyetsiz katalog ekranı ve tam kapsamlı finansal kırılımlar açık iş. Ücretsiz SaaS HTTP/tarayıcı regresyonları eklendi; yeni CI açık.

- Yetki genişletmesi: birleşik kapsamda iade merkezi ve talep aşamaları, toplu durum işlemi (tüm seçilen siparişler önceden doğrulanır), açık yerel sipariş izni ile yetkili depolarda manuel kayıt, satır bazlı Excel stok içe aktarımı ve tüm dosyada atomiklik. Maliyetsiz katalog (kapsamsız ve katalog yetkili personel) satış fiyatı düzenleme; maliyetli detay/aktarım engellenir. Açık maliyet+kâr izniyle sipariş ödeme dönemi ve dönem sonuna kadar iadeler esaslı depo/mağaza finansal katkı raporu CSV/XLSX; işletme giderleri hariç, eksik kalem dağıtımı dışlanır. Birleşik kapsamda mağaza geneli modül işlemleri yalnız ayrıca firma sahibi açık izin verirse ve modülün bağlantı/işlem/sayfa kapsamı varsa etkinleşir; depo bazlı sağlayıcı işlem sözleşmesi ve kapsamlı modül metrikleri açık kalır. Yerel kayıt tek kalem ekranı, kapsamlı katalog detay/düzenleme, iade fatura referansı ve tam görsel kabul açık. Ücretsiz SaaS negatif HTTP/tarayıcı ve MySQL testleri eklendi; yeni CI bekleniyor.

- Yetki genişletmesi: maliyetsiz ürün detay ve varyasyon ekle/düzenle (mevcut maliyetler korunur; varyasyon niteliği değişikliği mevcut kayıtta kapalı), çok kalemli yerel sipariş formu ve zorunlu açık depo, iade fatura referansı kayıt/düzeltme için ayrı açık rol izinleri ve sipariş kapsamı doğrulaması (geçmiş dahil). Modül manifestinde resource_scope=warehouse ve zorunlu sayısal warehouse_id sözleşmesi; seçili mağaza, sayfa, işlem ve depo kesişimi kuyruk öncesi doğrulanır, mağaza geneli işlemler ayrıca izin gerektirir. İmzalı modülün sağlayıcı tarafında doğru depo eşlemesi ve iş yürütülürken yetki iptali kontrolü açık kalır. Ücretsiz SaaS MySQL/HTTP/tarayıcı regresyonları eklendi; yeni CI bekleniyor. Maliyetsiz katalog oluşturma ve kapsamlı katalog filtreleri ile tüm pozitif/negatif mod ve görsel kabul açık.

- Yetkilendirme devamı: maliyetsiz ürün taslağı pasif ve maliyet onayı bekleyen kayıt olarak oluşturulur, onaylanmadan etkinleştirme/yayın/siparişe ekleme engellenir; yetkili normal maliyet güncellemesi işareti kaldırır. Maliyetsiz katalogda merkezi ürün ve varyasyon nitelikleri; depo/mağaza üyeliği SQL filtreleri ve birleşik kapsamda salt okunur katalog. Yeni panel modül işlerinde aktör/sayfa/modül sürümü atomik olarak saklanır, worker adapter çağrısı öncesi etkin kullanıcı, güncel sayfa/işlem/bağlantı/depo kapsamını yeniden doğrular; iptal edilmiş izin review durumuna alınır, uzak çağrı başlatılmaz. Eski aktörsüz işler ve sistem işleri bu kontrolün dışında; devam eden uzak çağrı geri alınamaz. Gerçek provider doğrulaması ve eşzamanlı iptal/dispatch yarış testi açık. Yeni CI bekleniyor.

- Yeni onaylı hesap mimarisi (Core zorunlu): platform_admins / users / personnel_users fiziksel tablo ayrımı, ortak müşteri-personel giriş arayüzü ile ayrı kimlik doğrulama, ayrı oturum kapsamları, değiştirilebilir platform giriş yolu, zorunlu platform MFA, varsayılan yetkisiz personel, sunucu kurtarması, ücretsiz SaaS dahil firma personel limitleri ve davet/aktivasyon. Bu commit: giriş rolü sunucu tarafından seçilir, ortak giriş admin hesabını kabul etmez, oturum rol damgası zorunlu, admin MFA kurulumu tamamlanmadan platform erişimi kapalı, admin MFA kapatılamaz, admin giriş yolu parola ve MFA ile değiştirilir, eski yol 404, public e-posta kurtarma admini kapsamaz, personel varsayılan operasyon yetkisi kaldırıldı. PATH_INFO ile index.php üzerinden yönlendirme gerektirmeyen çok seviyeli yol; kök temiz URL sunucu yönlendirmesine bağlı. Fiziksel tablo/credential ve bağımsız oturum depoları, personel davetleri/limitleri, CLI kurtarma ve kapsamlı migrasyon testleri henüz tamamlanmadı. Yeni CI bekleniyor.

- Hesap güvenliği devamı: 3.40.0-core migrasyonu admin/personel parola hashlerini platform_admins/personnel_users tablolarına taşır; users içindeki eski hashleri temizler; admin/personel MFA ve kurtarma kodlarını ayrı tablolara taşır, eski admin/personel oturumlarını ve kurtarma isteklerini sonlandırır. Yeni oturum, MFA ve parola işlemleri role göre ayrılmış fiziksel depoları kullanır. Ortak users kimlik dizini halen id/e-posta/firma/rol/aktiflik için kullanılır ve mevcut FK/denetim geçmişini korur; users tablosunu yalnız müşteri hesabına dönüştürme ve ayrı kimlik dizinine tam geçiş açık. 3.41.0-core: firma yöneticisi personeli e-posta davetiyle oluşturur, 24 saat tek kullanımlık hashli kod ile personel kendi parolasını belirler, doğrulanmamış hesap etkinleştirilemez; yeniden davet, firma başına 10/15dk ve aktivasyon IP başına 20/15dk limitleri. SaaS (paketli veya ücretsiz) varsayılan 50 personel, platform panelinden 0–10000 firma limiti, paket limitleri ayrıca uygulanır. MTA teslimatı ve gerçek upgrade testi açık; yeni CI bekleniyor.

- 3.42.0-core: ortak eski users tablosu account_identities (parolasız kimlik, rol, firma, e-posta, aktiflik) olarak yeniden adlandırılır; mevcut yabancı anahtar ve aktör ID'leri korunur. Yeni users yalnız müşteri parola kayıtları, platform_admins yalnız platform yönetici, personnel_users yalnız personel parola kayıtları içerir. Müşteri/personel parola kurtarma depoları da ayrılır. Aktör doğrulaması/denetim/operasyon sorguları kimlik dizinini kullanır; hesap oluşturma iki tabloyu atomik yazar. Migrasyon bütünlüğü ve tekrar çalıştırma testleri, iki bağımsız bağlantıyla firma kota kilidi, davet iptali/yeniden gönderim ve tarayıcı aktivasyon/replay/rol ayrımı testleri eklendi. Eski bildirim testi açık inventory.read rolüyle uyumlu hale getirildi. Admin yolu ve ücretsiz SaaS paket modu yedek metadatasında korunur. Yeni CI bekleniyor; gerçek MTA teslimatı, eşzamanlı worker dispatch/iptal ve tüm Core kabulü açık.

- **a6e4b84 doğrulama:** PHP 8.0–8.5 × kişisel/paketli/ücretsiz SaaS × push/PR 36/36 başarı; eski veriyle migrasyon ve FK, MFA, denetim, hesap ayrımı testleri geçti.
- 3.43.0-core: özel modül işlemlerinde hesap yetki sürümü iş kaydına bağlanır. Personel rol ataması, modül sayfası/işlem/bağlantı/depo kapsamı değişikliği, hesap etkinlik değişikliği ve parola/MFA bilgisi değişikliğinde sürüm artar. İzin yeniden verilse dahi önceki iş canlanmaz. Worker hesap satırını, etkin firma/bağlantı/modül ve çalışan iş kaydını kilitleyerek adapter çağrısından hemen önce tekrar doğrular; aynı hesap için yetki iptali çağrı bitene kadar bekler. Daha önce başlamış uzak işlem geri alınamaz. Eski aktörsüz özel işlemler ve sürüm kaydı bulunmayan yetkili işler incelemeye alınır; zamanlanmış sistem test_connection ve diğer ayrılmış sistem işlemleri korunur. Firma sahibi entegrasyon ekranından özel işlemi artık aktörle kaydeder. İptal edilmiş iş yeniden denenemez. İki DB bağlantılı kilit testi, iptal/tekrar izin ve eski işin adapter öncesi reddedilmesi testleri eklendi. Yeni CI bekleniyor; gerçek sağlayıcı timeout ve yük testleri, bağımlılık/paket değişimi için geniş kapsamlı eşzamanlılık doğrulaması açık.

## Core bitirme planı — 15 oturum

Her oturum önce mevcut head Push/PR CI sonuçlarını denetler, açık hataları giderir, ilgili iş grubunu geliştirir ve yeni CI çalışmasını doğrular. Bir önceki oturumun henüz sonuçlanmamış CI kontrolleri sonraki oturuma devredilir. Tamamlanmamış özellikler açık kalır; 15 oturum hedef olup garanti değildir. Main birleştirme ve sağlayıcı modülleri nihai Core kabulünden önce yasak.

| Oturum | Kapsam | Durum |
|---|---|---|
| 1 | Önceki CI, kimlik ve eşzamanlı yetkilendirme | Doğrulandı: 36/36 |
| 2 | Münhasır mağaza stok tahsisi, rezervasyon, fazla satış | Doğrulandı: 36/36 |
| 3 | Katalog, varyasyon ve personel kapsamı | Doğrulandı: 36/36 |
| 4 | Sipariş, parçalı gönderi, iptal, iade | Kodlandı; yeni CI bekleniyor |
| 5 | E-belge ortak altyapısı | Planlandı |
| 6 | Kargo, maliyet, teslimat ve mutabakat | Planlandı |
| 7 | Pazaryeri ortak altyapısı ve SDK | Planlandı |
| 8 | SaaS paket değişikliği, oransal ücret, abonelik | Planlandı |
| 9 | SaaS gelir ve finans analizleri | Planlandı |
| 10 | Dashboard, PDF, grafik, bildirim | Planlandı |
| 11 | REST API, OpenAPI ve Webhook | Planlandı |
| 12 | Core güncelleme, yedek, KVKK | Planlandı |
| 13 | Kalite, güvenlik, performans ve eşzamanlılık | Planlandı |
| 14 | Premium SaaS ön yüzü, dinamik sayfalar ve menü yönetimi | Planlandı |
| 15 | Tüm ekranlar, üç kurulum modeli, nihai kabul | Planlandı |

Oturum 1: JSON nesne anahtarı sırası nedeniyle yanlış manifest değişikliği reddi düzeltildi; iç içe nesnelerde sıralama, liste sırası ve veri türleri korunur. Bilinmeyen aktörsüz özel işler artık manifestten kaldırılmış olsa bile reddedilir. Firma/modül/bağımlılık/paket erişim kayıtlarının paylaşımlı kilitleri adapter çağrısı süresince tutulur. Yetki sürümü güncel kilitli okuma, rol izin düzenlemesi üyelerinin sürümünü geçersizleştirme, parola güncelleme ve giriş işlemlerinde hesap kilidi, modül ve depo yetkisi değişikliklerinde etkin firma yöneticisini tekrar doğrulama eklendi. Gerçek sağlayıcı çağrı süre sınırı, kapsamlı operasyon ve yük kabulü 7/13. oturumlarda açık. Yeni CI sonuçlanmadan tamamlandı sayılmaz.

- Oturum 2 (3.44.0-core): mağaza/depo/varyasyon fiziksel tahsis defteri (quantity, reserved), kalem bazlı tahsis kaynağı, ilk tahsisle kalıcı münhasır varyasyon modu (0 tahsis ortak moda dönmez). Mağaza yalnız kendi tahsisinden, yerel satış/rezervasyon/transfer yalnız tahsis edilmemiş stoktan karşılanır. Bekleyen sipariş tahsis rezervasyonu, ödeme tüketimi, iptal ve fiziksel iade özgün mağazaya dönüş, stok sayımı/hasar/transfer koruması; mevcut tahsissiz varyasyonlarda geriye uyumlu ortak stok davranışı. Firma yöneticisi ekranı, serbest tahsis bırakma ve aynı mağaza tahsisli depo transferi; denetim ve güncel stok senkronizasyonu. Firma kilidi ve fiziksel stok/tahsis satır kilitleri; iki bağlantılı satış/kota/transfer, iade ve tarayıcı testleri eklendi. Pasif mağazanın serbest tahsisi düşürülebilir, yeni tahsis yapılamaz. Gerçek uzak pazaryeri stok yayılımı gecikmesi ve dağıtık fazla satış garantisi bu Core testinin dışında; stok/rezervasyon dış sistemde doğrulanmalı. Yeni CI bekleniyor.

- Oturum 3: kapsamlı personel için salt okunur ürün detayı, varyasyon düzeyinde depo/mağaza filtrelerinin kesişimi ve münhasır tahsis erişimi, görünmez varyasyon barkoduyla arama sızıntısının önlenmesi; maliyet/finans verisi seçilmeden detay projeksiyonu; kapsamlı personel tüm katalog mutasyonlarından ve dışa aktarımdan men edilir. Maliyet yetkisiz ancak genel katalog yazma yetkili personel için kategori/marka seçimi, CSV/XLSX maliyetsiz ürün taslağı oluşturma/güncelleme (mevcut maliyet korunur), merkezi nitelik ID'leriyle varyasyon içe aktarımı, otomatik varyasyon üretimi. Yönetici merkezi varyasyon CSV/XLSX dışa aktarımı, maliyet onayı göstergesi, onaysız kopyanın taslak kalması, kategori değişiminde mevcut merkezi nitelik uyumu, tekrarlı varyasyon kombinasyonu koruması, atomik ürün+çoklu mağaza yayına alma, sayfalama filtreleri. Yeni DB ve tarayıcı testleri eklendi. Gerçek sağlayıcı yayınlama, tam görsel çapraz ekran kabulü ve yüksek yük doğrulaması sonraki ilgili oturumlarda; CI henüz tamamlanmadı.

- Oturum 4 (3.45.0-core): sipariş oluşturma içerik hash'i, yeni kayıtlarda aynı referans farklı içerikle reddedilir; eski kayıtlarda önceki idempotent davranış korunur. Tam sayı girişleri, süresi dolmuş rezervasyonun ödeme kaydı, arşiv ürünü yerel satışa ekleme, aktif hesap ve kapsam kontrollü yerel SKU seçimi, maliyet yetkisiz personelin maliyet POST'u reddi; panelde ödenmiş sipariş iptali dış ödeme iadesi ve fiziksel stok dönüşü açık teyidi gerektirir (para transferi yapılmaz). Parçalı gönderi/iade miktarları ortak tenant/sipariş kilidi, teslim edilmiş paketten iade edilen adet ayrı tutulur; gönderilmeden iade edilen adet yeni paket hakkından düşer, açık iade yeni paket adayını durdurur, belirsiz gönderiyle çakışan fiili iade reddedilir. Tam gönderi/iade çakışması engellenir; kargoya verilen parçalı paket iptali yerine dönüş akışı, paket kapsamı tamamlanmadan manuel sevk/teslim işaretleme engeli, detay ekranında miktar tablosu. Katalog yayınlama ve yeniden yayınlama onayı adapter öncesinde yeniden doğrulanır. Aynı durumlu uzak sipariş tekrarında satır mutabakatı yapılır. Migrasyon eski iade atıflarını otomatik varsaymaz; önceki iadeler konservatif biçimde gönderilmemiş sayılır, belirsiz geçmiş manuel mutabakat gerektirir. İki bağlantılı paket kilidi, iade atfı, süresi geçmiş ödeme, referans uyuşmazlığı, kapsam ve HTTP testleri eklendi. Gerçek kargo/ödeme/e-belge sonuçları sağlayıcı doğrulamasına, bütün ekran görsel kabulü 14. oturuma bağlı. Yeni CI bekleniyor.

## Oturum 14 — SaaS ön yüzü ve web sitesi yönetimi (onaylı gereksinimler)

Durum: Planlandı. Bu kayıt kodlama veya kabul testi yapıldığı anlamına gelmez.

- Kişisel kurulumda tanıtım sayfaları, web sitesi yönetimi ve SaaS rotaları bulunmaz; kök adres müşteri/personel girişini gösterir. Ücretli ve ücretsiz SaaS kurulumlarında kök adres oturum açılsa bile kamuya açık landing page gösterir; yönetim paneli ayrı rotadır.
- İlk kurulumda premium, responsive başlangıç sayfaları, bileşen içerikleri, header/footer ve menüler veri olarak otomatik üretilir; yeniden çalıştırma yönetici düzenlemelerini ezmez. PHP şablonlarında sabit tanıtım yazısı, görsel adresi veya siteye özel menü öğesi bulunmaz. Başlangıç içeriği ayrı seed verisidir. Yalnız gerçek, mevcut Core özellikleri ve doğrulanmış entegrasyonlar tanıtılır.
- Ücretli SaaS: ana sayfa, özellikler, entegrasyonlar, paketler/fiyatlandırma, kayıt ve müşteri/personel giriş bağlantıları otomatik hazırlanır. Ücretsiz SaaS: aynı yapı paket/fiyat sayfası olmadan ve kayıt durumu dikkate alınarak hazırlanır. Ücretsiz modda paket sayfası, bileşeni ve menü öğesi sunucu tarafında erişilemez; ücretli moda geçişte uygun varsayılanlar kayıpsız eklenir. Etkin paket ve kayıt durumu veritabanından gelir.
- Yalnız platform yöneticisi Web Sitesi Yönetimi: sayfa oluşturma/düzenleme/kaldırma, slug/yol ve SEO alanları, ana sayfa seçimi, merkezi bileşen düzenleyici (satır/sütun, hero, metin, görsel, kart, buton, SSS, dinamik paketler ve entegrasyonlar), header/footer, medya, logo/site bilgileri, masaüstü/tablet/mobil önizleme, taslak-yayın ve sürüm geçmişi. Mevcut panel tema/dil yönetimi kapsam dışıdır.
- Menü yönetimi: birden çok adlandırılmış menü oluşturma, düzenleme, silme, çoğaltma; header/footer veya uygun menü konumuna atama; kurulum türünün varsayılan menü ve öğelerinin otomatik oluşturulması; iç içe alt menüler, sürükle-bırak sıra ve hiyerarşi, başlık, sayfa referansı veya güvenli özel bağlantı, yeni sekme, görünürlük/yayın durumu. Sayfa öğesi kalıcı sayfa ID'sine bağlanır; slug değişince menü URL'si otomatik güncellenir. Sistem giriş ve kayıt bağlantıları güvenli rota referanslarıyla çözülür; silinen/taslak sayfalar menüde yayımlanmaz. Menünün yerleşim, içerik ve görünürlüğü panelden yönetilir; ücretsiz SaaS'ta paket bağlantısı özel URL ile de açılamaz.
- Yol yönetimi: çakışma ve ayrılmış API/panel/auth/admin yollarının doğrulaması, güvenli iç ve HTTP(S) dış bağlantılar, açık yönlendirme ve XSS koruması; eski sayfa yolu için isteğe bağlı güvenli 301. Özel admin giriş adresi hiçbir menü, sitemap veya ön yüzde görünmez; menüden ya da sayfa slug'ından admin yoluna erişim kestirmesi oluşturulamaz. Temiz URL sunucu desteği ve index.php uyumlu güvenli alternatif test edilir.
- Kabul: üç kurulum modeli, mod geçişi, oturumlu/oturumsuz kök adres, CRUD, slug değişiminden sonra menü çözümü, yeni menü/alt menü, sıralama ve header/footer ataması, yayınlama, silme, XSS/CSRF ve yetki testleri; kişisel/ücretsiz mod negatif rota testleri, responsive görsel kabul. Nihai doğrulama oturum 15.
