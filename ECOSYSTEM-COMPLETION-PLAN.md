# 852 oturumluk ortak çalışma planı

**17 Aralık 2026 güncel bağlayıcı ek (kök index.php, Composer'sız teslim):** [Ürün teslim kapıları ve 87 mevcut oturum eşleştirmesi](#17-aralık-2026-ürün-teslim-kapıları). Sayaç **20/852/832**; aşağıdaki 14 Aralık özeti tarihsel kayıttır. Yeni oturum yok, önceki kabuller korunur.

**Kaldığımız yer · 14 Aralık 2026 · KodPazar · Oturum 006**

Core'da açık kalan hataları gider, ekranları incele ve her gereksinimin karşılandığını test sonuçlarıyla göster. [Güncel devir kaydını aç](https://github.com/gokhanbdag-web/Kodpazar/blob/main/SESSION-HANDOFF.md) · [Çalışma kaydı #15](https://github.com/gokhanbdag-web/Kodpazar/pull/15)

| Tamamlanan | Toplam | Kalan |
|---:|---:|---:|
| **1** | **852** | **851** |

Bu tablo 14 Aralık'taki başlangıç kaydıdır. 003 kabul edildi. 001 ve 002 üzerinde çalışıldı, kabul bekliyor. 006 işin sabit numarasıdır. Önceki planda tamamlanan 25 iş bu sayacın dışında kalır. Eski kayıtlarla karşılaştırmak için 25 + 1 = 26 kabul, 25 + 852 = 877 toplam.

## Yeni pencerede devam

Şu cümleyi yeni Codex sohbetine yapıştırabilirsin.

> https://github.com/gokhanbdag-web/Kodpazar/blob/main/ECOSYSTEM-COMPLETION-PLAN.md adresindeki 852 oturumluk planı ve ortak anayasanın 21. bölümünü oku. Üç deponun son devir kaydını, ilgili açık PR'ı ve testleri kontrol et. En güncel kayıttaki oturumu bölmeden kaldığımız yerden devam et. Tamamlanan, toplam ve kalan sayısını bildir.

| Son devir | Bu tarihteki durum | Ayrıntılar |
|---|---|---|
| [KodPazar](https://github.com/gokhanbdag-web/Kodpazar/blob/main/SESSION-HANDOFF.md) | **006 devam ediyor.** Ekran incelemesi ve gereksinimlerin doğrulanması açık. | [Kabul ölçütleri](https://github.com/gokhanbdag-web/Kodpazar/blob/main/CORE-15-CLOSURE.md) |
| [Pazardayız](https://github.com/gokhanbdag-web/Pazardayiz/blob/main/SESSION-HANDOFF.md) | 001 açık. Veri modeli, API ve entegrasyon sorumluluklarını doğrula. | [Proje planı](https://github.com/gokhanbdag-web/Pazardayiz/blob/main/DEVELOPMENT-PLAN.md) |
| [Kuyumcular Çarşısı](https://github.com/gokhanbdag-web/Kuyumcu/blob/main/SESSION-HANDOFF.md) | 002 açık. Tasarım, teknik prototip ve eksik kaynakları doğrula. | [Proje planı](https://github.com/gokhanbdag-web/Kuyumcu/blob/main/DEVELOPMENT-PLAN.md) |

**Sonraki çalışmalar** · Önce 006 bitirilir. Kabul ve kullanıcı geçişiyle sırasıyla 001, 002, 009 ele alınır. KodPazar Core'un son kabulü tamamlanmadan Hub geliştirmesi başlamaz. Daha yeni bir devir varsa oradaki kanıtlı durum geçerlidir.

## Nasıl sayıyoruz?

- Her oturumun tek numarası vardır. Kod, hata düzeltme, test, görsel kontrol ve kayıt aynı oturumda yürür. Yeni harf, alt numara, ara sürüm veya ek oturum açılmaz.
- Aynı iş başka bir sohbette sürerse numarası ve sayaç korunur. Birden fazla PR veya başarılı test sonucu sayacı artırmaz. Bir oturum ancak bütün mevcut şartları kanıtlandığında bir kez sayılır.
- Her projenin `SESSION-HANDOFF.md` dosyasındaki güncel bölüm ile ilgili açık PR'ın son doğrulanmış kaydını karşılaştır. Aynı oturuma ait tekrarları tek say. Üç projede kabulü geçerli benzersiz plan satırlarının sayısı **tamamlanan**, 852 eksi bu sayı **kalan** değeridir. Ortak planın tarihli özetine daha yeni kabulleri ikinci kez ekleme.
- Çalışma bittiğinde yalnız ilgili projenin devir kaydını güncelle. Açık kalan iş, kanıt, tarih, sıra ve tek sonraki eylemi bırak. [Ortak anayasa](ECOSYSTEM-MASTER-PROMPT.md) çalışma yöntemini, proje şartnameleri kabul şartlarını belirler.

Birleştirme için ortak anayasanın 20. bölümü geçerlidir. Gerekli kontrollerin tümü geçmeden, güncel ana dal korunmadan ve güvenlik doğrulanmadan birleştirme yapılmaz. Uygulama kabulü ve canlı yayın ayrıca değerlendirilir.

## İlk 12 oturum

Numaralar ilk Excel'deki sıralarını korur. Çalışma sırasını yukarıdaki devir kaydı belirler.

| Oturum | Proje | Hedef | 14 Aralık'taki durum |
|---|---|---|---|
| 001 | Pazardayız | Veri modeli, API ve Hub ile yetki paylaşımını doğrula. | Kabul bekliyor |
| 002 | Kuyumcular Çarşısı | Veritabanı, API, güvenlik, kategori tarifeleri ve teknik prototipleri doğrula. | Kabul bekliyor |
| 003 | KodPazar | Core kapsamını, test düzenini ve Hub ile farkları belirle. | [Tamamlandı](https://github.com/gokhanbdag-web/Kodpazar/blob/83be589e47359fb71ed3b7b56f29ff691ac1014a/TEST-RESULTS.md) |
| 004 | Pazardayız | Çalışan prototipi ve performans testlerini hazırla. | 001'e bağlı |
| 005 | Kuyumcular Çarşısı | PHP 8.5 ve MariaDB geçiş temelini oluştur. | 002'ye bağlı |
| **006** | **KodPazar** | **Mevcut işlevlerdeki açıkları gider, tüm ekranları ve önceki işlevleri doğrula.** | **Devam ediyor** |
| 007 | Pazardayız | PHP 8.5 ile modüler uygulama temelini kur. | 004'e bağlı |
| 008 | Kuyumcular Çarşısı | Kimlik yönetimi mimarisini uygula. | 005'e bağlı |
| 009 | KodPazar | Kurulumu, yükseltmeyi, geri yüklemeyi ve API uyumunu doğrula. Core'un kararlı sürümünü kabul ölçütlerine göre değerlendir. | 006'ya bağlı |
| 010 | Pazardayız | Kurulum, veri geçişi, güncelleme ve bakım süreçlerini hazırla. | 007'ye bağlı |
| 011 | Kuyumcular Çarşısı | Çok faktörlü girişi, cihaz ve destek kimliklerini doğrula. | 008'e bağlı |
| 012 | KodPazar | Hub uygulama kaydı, işletme bağlantısı ve yetki kurallarını güncel Core ile birleştir. | 009'a bağlı |

## 852 oturumun dağılımı

İlk 12 satır aşağıdaki toplama dahildir. Her satırda planlanan sayı sabittir. Teknik kodlar önceki dosyaları ve kabul kanıtlarını bulmak içindir.

| Çalışma alanı | Kaynak kapsamı | Oturum |
|---|---|---:|
| KodPazar Core | Hazırlık, mevcut işlevleri tamamlama ve son kabul | 3 |
| KodPazar Hub | [Entegrasyon planı](https://github.com/gokhanbdag-web/Kodpazar/blob/19d61eb35d3e5e9eea6a50d604cc24f65b973cc5/UNIVERSAL-INTEGRATION-HUB.md), H01–H08 | 8 |
| Pazardayız | P07–P80 | 74 |
| Kuyumcular Çarşısı | K06–K60 | 55 |
| Envanter ve kapsam doğrulama | I01–I25 | 25 |
| Mevcut 32 sağlayıcı | E001–E086 | 86 |
| Genel ERP | ERP01–ERP15 | 56 |
| Kurumsal ERP | ERP16–ERP22 | 31 |
| Ön muhasebe | MH01–MH08 | 22 |
| Kuyumculuk yazılımları | KY01–KY22 ve iki araştırma kaydı KY-X01/02 | 77 |
| Pazaryeri entegratörleri | EN01–EN24 | 72 |
| E-ticaret altyapıları | ET01–ET15 | 47 |
| Kaynak POS yazılımları | POS01–POS08 | 19 |
| Aday araştırması | AR01–AR07 | 7 |
| Ödeme | PAY01–PAY20 | 20 |
| Banka | BANK01–BANK20 | 20 |
| Google | GO01–GO06 | 6 |
| E-posta ve SMS | MSG01–MSG06 | 6 |
| Veri okuyucuları | READ01–READ16 | 16 |
| Fiziksel donanım | HD001–HD164 | 164 |
| Nihai kabul ve yayın hazırlığı | NK01–NK30 | 30 |
| KodPazar POS | KP-POS01–KP-POS08 | 8 |
| **Toplam** | **22 çalışma alanı** | **852** |

<details>
<summary>Eski belgelerle eşleştirme ve kaynak sınırları</summary>

Bu eşleştirme geriye dönük kayıt aramak içindir. Günlük raporda işin adı ve üç basamaklı numarası yeterlidir. Eski kontrol listeleri ayrıca sayılmaz. 163 ana proje kabulü, 867 tahmini ve 877 tarihsel toplamı 852'ye eklenmez.

| Sıra | ID | Teslim / kapı |
|---|---|---|
| 001 | P07 | ERD/API, Hub ortak sözleşme ve otorite matrisi; AC07 tasarım + exact-head 4/4, I01 izleri |
| 002 | K06 | 163 tablo/115 operation semantik review, kaynak/migration/tarife açıklarının teknik tasarım çözümü; A01–13 sonlu kontrol; gerçek Hub E2E K51; 4/4, I02 |
| 003 | C15-A | CI kök nedeni, Core kapanış matrisi, Hub arayüz/delta envanteri; I03; Core kapsamını dondur |
| 004 | P08 | Çalıştırılabilir teknik prototip ve performans/test matrisi; P07 kabul |
| 005 | K07 | PHP8.5/MariaDB migration temeli; K06 kabul |
| 006 | C15-B | Gerçek Core kapsamındaki açıkları gider; C15-A; regresyon |
| 007 | P09 | PHP8.5 modüler üretim temeli; P08 kabul |
| 008 | K08 | Kimlik mimarisi; K07 kabul |
| 009 | C15-C | Core nihai kabul ve kararlı taban; C15-B; 36/36 exact-head |
| 010 | P10 | Kurulum, migration, update/bakım; P09 kabul |
| 011 | K09 | MFA, cihaz ve destek kimliği; K08 kabul |
| 012 | H01 | Güncel Core tabanına kontrollü PR9 delta; registry/binding/policy; C15-C kabul ve 36/36 |

**Kapsamı koru.** 001 ve 002 kapsamında sonlu teknik tasarım ile izole testler beklenir. Gerçek Hub entegrasyonu Pazardayız 65–68 ve Kuyumcu 51 çalışmalarına aittir. 006 kapsamında merkezi katalog ve eski veriler, CSV/XLSX, kuyruk işlemleri, roller, işletme ayrımı, stok, finans, güvenlik ve ekranlar doğrulanır. 009 kapsamında yeni ve mevcut veritabanı geçişleri, geri yükleme, API/SDK sürümleri, aynı kaynak sürümünde 36/36 kontrol ve kararlı sürüm kabulü korunur. Hub çalışmalarında UH01–UH16, UX01–UX08, çoklu hedef, kategori, tarife, veri taşıma ve kesinti şartları geçerlidir. H01 için PR #9 farkları kabul edilmiş güncel Core'a kontrollü aktarılır. Gerçek cihaz, sağlayıcı, hukuk ve pilot şartları kendi kayıtlarında doğrulanır. I01–I25 envanter kayıtları erken kanıt toplamakla kapanmaz.

[İlk plan özeti](https://github.com/gokhanbdag-web/Kodpazar/blob/e033697eb81fc1a7cb94c85a5d45f3641cf90d7b/ECOSYSTEM-COMPLETION-PLAN.md) · [Önceki teknik kapsam ve bağımlılıklar](https://github.com/gokhanbdag-web/Kodpazar/blob/83be589e47359fb71ed3b7b56f29ff691ac1014a/ECOSYSTEM-COMPLETION-PLAN.md) · [Sağlayıcı, cihaz ve kabul listeleri](ECOSYSTEM-MASTER-PROMPT.md)

Kaynak dosya `Ekosistem_Tamamlama_Plani_852_Oturum.xlsx` · SHA-256 `3c76d8f5985adf00dc5fc0a91c4938105f9b234d0fb03d954ce5b35c8e150f39` · Oturumlar A2:H853 · İlk 12 adım A2:E13.

Depodaki özet ilk 12 sıra ile 22 grubun tamamını doğrular. 013–852 arasındaki tek tek Excel sıra eşleşmeleri depoda bulunmuyor. Bilinen kapsamı proje planlarından ve anayasanın 15–17. bölümlerinden izle. Yeni sıra atamadan önce özgün dosyanın SHA-256 değerini ve satırını doğrula. Tahminle numara verme. Yeni fikirleri mevcut listeye eklemek için kullanıcının açık kararı gerekir.

</details>

## 17 Aralık 2026 ürün teslim kapıları

**Bağlayıcı kapsam düzeltmesi; güncel sayaç 20/852/832 (değişmedi).** Yukarıdaki 14 Aralık tarihli başlangıç kayıtları tarihsel kanıt olarak saklanmıştır. Bu ek yalnız mevcut, henüz kabul edilmemiş 87 iş paketinin özgün kabul şartlarını somutlaştırır; 852 benzersiz Excel ID'si, A2:H853 sırası, 22 çalışma alanı, özgün önkoşullar, 25 tarihsel çalışma ve önceki 20 kabul aynen korunur. Excel kaynak SHA-256: `3c76d8f5985adf00dc5fc0a91c4938105f9b234d0fb03d954ce5b35c8e150f39`. Tablodaki Excel satırı bir dosya adresidir, global çalışma sırası değildir. Global sıra Master/devir ve özgün önkoşullarla belirlenir; bu ek hiçbir yeni sıra/alt oturum üretmez.

### Ortak bağlayıcı teslim standardı

- **Kurulabilir web ürünü:** KodPazar mevcut Core kurulumunun bağımsız sunucu paketini ve üç onaylı kurulum modelini korur. Pazardayız P10 ve Kuyumcu K07 temel kabulleri korunur; kalan entegrasyon sırasıyla P15/P16 ve K12/K16'da gerçekleştirilir. PHP web front controller **gerçek dağıtım ana dizinindeki `index.php`**, ana dizin document root, tek bootstrap/router, onaylı statik asset ve güvenli HTTPS; `public/index.php` veya `/public` zorunluluğu yok. Açık `install.php` şart değil. Tek komutlu belgeli CLI/güvenli kurulum sihirbazı veya eşdeğer ürün kurucu, önkoşul/preflight (onaylı PHP/uzantı/DB/izin), boş DB, yapılandırma ve migration sırası, sürüm bilgisi, fail-closed sağlık ve bakım modu. Yapılandırma, private storage, log, backup, source/test ve secret public root dışında, örnek konfigürasyonda gerçek secret bulunmaz. Kurulmamış/yarım/yanlış sürüm güvenli hata verir, başarılı kurulum tekrar açık kalmaz. Belgeli hedef yapılandırma iş mantığından bağımsız, 15 Aralık kuralına uygun.
- **İlk yönetici ve gerçek ekranlar:** Kurulumda veya güvenli yerel bootstrap ile tek kullanımlık yetkili ilk süper admin; sabit/default kullanıcı şifresi yok, rastgele üretilmiş anahtarlar, parola güvenliği ve zorunlu mevcut MFA/rol/CSRF/oturum politikaları. Yeniden bootstrap ve yetkisiz/çapraz tenant erişimi reddedilir. Yönetim, satıcı/firma/personel, müşteri, ERP/POS, mobil ve Hub ekranları onaylı kapsam/rol/URL/API/DB/kanıt matrisi ile gerçekten kullanılır; ilgili ekranlar placeholder, yalnız API veya ekran görüntüsüyle kapanmaz. Ürün görünürlük/onay, kategori, tarife, stok ve finans otoriteleri önceki kabullere göre bağlanır.
- **Sürümlü dağıtım:** Her ürünün release build komutu, immutable sürüm etiketi/fark edilebilir sürüm, desteklenen platform ve bağımlılık manifesti, SHA-256 manifesti, imza ve doğrulama, SBOM/bağımlılık izi, migration ve üretilmiş asset, gerekli runtime bağımlılıkları, lisans ve işletim kılavuzu. Kaynaklar/migration/build girdileri kabul edilen Main SHA'ya izlenebilir; runtime artifact'ten test verisi, fixture, dev credentials, private key, gerçek config, debug araçları hariç. Artifact içeriği build manifestine uymalı; bozuk/yanlış imza, checksum ve uyumsuz manifest/sürüm reddedilir. Test edilen artifact ile teslim edilen artifact hash'i bire bir aynı olmalı. Kaynak checkout'tan çalışmış CI tek başına paket kabulü değildir.
- **Güncelleme ve geri dönüş:** Desteklenen gerçek önceki kararlı sürüm (N-1 veya belgeli desteklenen başlangıç sürümü), sürüm/şema/bağımlılık uyumu ve imza doğrulaması; bakım/worker drain, tutarlı şifreli yedek ve geri yükleme doğrulaması, migration ve yeniden açılış/smoke. Uygun işlem/versiyon kilidi; yarıda kesme, migration hatası, yanlış sürüm/imza üzerinde fail-closed; tekrar çalıştırma güvenli ve çift işlem yok. Rollback eski artifact ve uyumlu veri/konfigürasyonun izole doğrulanmış restore'u ile; DDL'nin otomatik geri döneceği varsayılmaz, kısmi veri kaybı veya eski erasure/secret/oturumların canlanması kabul edilmez. RPO/RTO mevcut onaylı hedeflerle ölçülür, tüm dış etkiler ve ledger/stock uzlaştırılır; rollback başarısızsa açılmaz ve incident runbook uygulanır. Desteklenen önceki sürüm gerçekten yoksa uydurma N-1 kanıtı yerine durum kayıt altına alınır; gerçek upgrade/rollback şartı nihai kapıda karşılanmadan kapanmaz.
- **Gerçek E2E:** Ayrı servis/tenant/domain/veritabanı, gerçek HTTP/HTTPS, gerçek DB ve worker; kullanıcıya açık arayüzden başlayarak ürünün kalıcı kayıtları ve gerçek akışları doğrulanır. İlk admin, firma/satıcı ve müşteri, Hub binding ve ürün/kategori/tarife, tek stok yazarı, sepet/checkout, sipariş, yetkili ödeme, teslim, iptal/iade, ledger/mutabakat ve audit. Negatifler: rol/tenant deny, CSRF, replay, stale/çift işlem, kesinti, yetki iptali. Üç ürün bağımsız kurulabilir; onaylı entegrasyonlar birlikte gerçek çalışır. Yetkili sandbox/fixture yalnız teknik sözleşme testi; gerçek sağlayıcı, donanım, fiziksel cihaz, işletme pilotu, hukuk/mali kanıt ve izinler ilgili özgün oturumlarda gerçek olarak ayrıca zorunlu. Eksik dış kanıt BLOCKED, sahte başarı veya canlı işlem yok.
- **Kalıcı kanıt ve nihai kapı:** Her ilgili oturumun PR/devir/kabul kaydında özgün şart + bu tablodaki şart, dosya/route/gereksinim, tam SHA, CI run/job kimliği, ham log, test sonucu, artifact SHA/manifest, ortam/sürüm bilgisi ve gerçek kanıt yolu bulunur; gizli bilgi loglanmaz. Mevcut exact-head Push/PR/Main matrisleri ve test eşikleri aynen korunur; geçerli exact-head kaynak ve merge sonrası Main kaynak farkı sıfır doğrulanır. İlgili ek kanıtlar gerçek çalıştırmadan geçmeden merge/kalıcı kabul yok; sadece plan/kod yazılması kabul değildir. Önceki kabulün kanıtı değiştirilmez. Paket başına kapsama özgü stage kanıtı, P80/K60/NK27 release teknik kabulü ve NK28 üç ürün temiz staging tatbikatı ayrı mevcut kapılardır; birbirinin yerine geçmez. NK29 tüm zorunlu ürün/entegrasyon/cihaz/pilot ve diğer NK kanıtlarını bağımsız toplar, tüm mevcut bağımlılıklar tamamlanmadan kapatılamaz. NK30 yalnız ayrı açık kullanıcı onayıyla gerçek canlı yayın (onay yoksa BLOCKED). Bu ek kaynak dalı/CI/merge/dağıtım görevi değildir.

### Kök index.php ve Composer'sız ortak teslim standardı (17 Aralık 2026 ek kararı)

Her ürünün gerçek kaynak/dağıtım ana dizininde kök `index.php` çalışan giriş noktası zorunludur; `/` ve temiz URL'ler ana dizin belge kökünden çalışır. Özel `public/` document root veya URL şartı yok. Onaylı statik asset ve giriş yüzeyi dışındaki hiçbir dosya HTTP ile okunamaz veya çalıştırılamaz: app/src/bootstrap, bin, database/migration, config, state, log, backup, source/test, .git/nokta dosyaları, Markdown ve manifest dahil. Private veriler web root dışındadır; private kod için gerçek sunucu allowlist/deny, routing ve directory listing engeli; desteklenen hedeflerde gerçek HTTPS negatif test ve preflight fail-closed. Eski HTTP testleri kök girişe taşınır, kapsam azaltılmaz ve yeni açık ikinci giriş olmaz. Front controller'a erişim olmayan hedef kapatılır. Kurulum akışı güvenli ve bir defalık olmalıdır.

Ürün, PHP SDK/modül, build, kurulum, update, rollback ve proje CI'da Composer komutu/manifesti/lock'u, composer.phar, Composer `vendor/autoload.php` ve Composer gereksinimi yoktur. PHP yerleşik autoload/require, onaylı uzantılar ve gerekirse açıkça onaylı sabit sürüm lisanslı ve SBOM izli bağımsız PHP kaynakları kullanılır. Composer veya paket deposu erişimi olmayan temiz ortamda artifact kurulum ve tam iş akışı gerçek kanıtı zorunludur. CI'daki KodPazar kalite araçları PHPStan 1.12.28 ve PHPCS 3.13.6 aynı sürüm/ayar/parametrelerle imza veya sabit SHA-256 doğrulanan bağımsız resmi PHAR/dağıtım artifact'inden çağrılır; ürüne dahil edilmez. Bunun temini başarısızsa BLOCKED, test gevşetme/atlama yok. Temin ve kullanım izleri doğrulanır; önceki exact-head kabul ve kalite kapıları korunur. Kaynak/artifact ve aktif iş akışı denetimi Composer gereksiniminin bulunmadığını kanıtlar.

### Mevcut oturumlara bağlayıcı teslim ve kanıt eşleştirmesi

Her satır, özgün Excel'deki kapsam ve kabul kapısına **ek olarak** uygulanır. Aşağıda bulunmayan 765 mevcut satırın özgün kapsamı ve mevcut kabul kapıları aynen yürür; ilgili bağımlılıkların artifact/gerçek kanıtları nihai NK matrisinde izlenir. Bu tablo yeni oturum listesi değildir.

| Mevcut ID | Oturumlar Excel satırı | Bağlayıcı teslim | Zorunlu somut kabul kanıtı |
|---|---:|---|---|
| H04 | 8 | Çalışan Hub yönetim web ekranları ve API; H03 SDK/registry kullanılarak gerçek kategori hedefi ve eşleme sihirbazı. Kök index.php ve mevcut yetkili panel/routing korunur; root private dosya deny ve CI Composer temini kaldırılır, aynı PHPStan/PHPCS sürümleri doğrulanmış bağımsız artifact ile çalıştırılır. | Ekrandan kayıt, önizleme, açık onay ve API/DB doğrulama; yetkisiz ve çapraz tenant deny. Gerçek kök HTTP/HTTPS ve private path deny, Composer komutu/manifest/autoload yok; PHPStan 1.12.28 ve PHPCS 3.13.6 aynı config/parametre, 36+18 exact-head CI, tüm Core/H03 regresyonları. |
| H05 | 9 | İki bağımsız hedefe canlı sözleşme üzerinden kategori/ürün/fiyat ve tek stok otoritesi projeksiyonu. | Farklı tarifeler, snapshot, kaynak kesme, stale, yarış ve mutabakatın gerçek DB/HTTP testi. |
| H06 | 10 | Hub worker/queue/outbox/inbox işletilebilir; yeniden başlatma, kesinti, kontrollü replay; işletim talimatı. | Gerçek ayrı süreç ve DB; imza, duplicate/out-of-order, retry, atomiklik, checkpoint ve idempotency ham sonuçları. |
| H07 | 11 | Hub sürüm uyumluluğu, veri/konfigürasyon restore ve geri dönüş protokolü; credential/deprovision emniyeti. | Eski/yeni gerçek sürüm sözleşmesi, bozuk imza, yetkili export, izole restore, rollback sonrası audit ve tenant kontrolü. |
| H08 | 12 | Core tabanına Hub'ı kurulu çalışır halde bağla; mevcut UH/UX ekran ve API kapsamını iki gerçek test uygulamasıyla tamamla. Kök index.php ve Composer’sız Core+Hub artifact'i. | Temiz izole kurulumda iki uygulama ile gerçek HTTP/DB/worker işlemleri; özgün H08 kapısı ve yürürlükteki exact-head Push/PR/Main matrisi (azaltılmaz); gerçek sağlayıcı/pilot ayrı. Composer bulunmayan temiz ortamda kurulum ve sözleşme E2E. |
| P15 | 21 | P10 yaşam döngüsü ile worker/scheduler/outbox/inbox bağını kur; durdur/başlat, drain, retry, health ve işletim talimatı. | Kurulu uygulamada ayrı gerçek süreç, webhook tekrar/çökme/yeniden başlatma ve queue mutabakatı. |
| P16 | 22 | P10/P11/P12 kabulü korunarak ana dizindeki index.php gerçek kernel ve güvenli kurulum akışı; ilk süper admin, migration, bakım, hazır olma, anahtarlar, örnek konfigürasyon ve release üretim komutu entegrasyonu. Ana dizinde index.php ile tek kernel, eski public girişin güvenli taşınması; Composer’sız kurulum/build. | Sıfır DB/temiz HTTP ortamında kurulum, tekrar kurulum deny, parola/MFA, admin giriş/çıkış, CSRF, yanlış yetki/secret erişimi deny, kurulu runtime smoke; mail/audit/health gerçek. Ana dizin document root ile eski gerçek HTTP/HTTPS ve auth regresyonu, private dosya deny, Composer'sız boş DB kurulum. |
| P21 | 27 | Satıcı onboarding ekranı, firma başvuru/onay ve kayıt akışını gerçek uygulamaya bağla. | Başvuru, yetkili admin onayı, firma sahibinin giriş ve erişimi; reddedilmiş/çapraz firma deny, DB audit. |
| P22 | 28 | Firma panelinde mağaza, şube, depo, personel ve cihaz yönetimi; P11–12 izolasyonunu gerçek HTTP'ye taşı. | İki firma, rol değişikliği, personel erişimi, şube/depo izolasyonu HTTP/DB negatif. |
| P24 | 30 | Gerçek katalog yönetim ekranı, veri aktarım önizlemesi ve kalıcı ürün kaydı. | Kurulu sistemde import, hata/duplicate, mağaza/ürün görünümü ve kayıt sayısı; gerçek okuyucu/pilot kendi paketinde. |
| P25 | 31 | Ana domain ve / public girişinden gerçek mağaza, gezinme, yönetim oturumuna güvenli geçiş; üretim assetleri. Ana dizin index.php üzerinden ana domain/storefront; /public gereksinimi yok. | Dağıtılabilir artifact üzerinde tarayıcı GET/asset/404/redirect; private root, config ve test dosyaları HTTP deny. Kök HTTP, temiz URL ve private/CLI/Markdown/config dosyası deny. |
| P32 | 38 | Müşteri hesabı, profil, adres, güvenli oturum ve kendi kayıt yönetimi gerçek ekranları. | Tarayıcı kayıt/oturum/çıkış, izin ve CSRF negatif; farklı müşteride erişim reddi. |
| P36 | 42 | Çalışan tarayıcı müşteri yolculuğu; katalog, detay, satıcı, sepet, adres, checkout ve ön bilgilendirme. | Temiz kurulumda gerçek API/DB/UI ile checkout ve kayıt; ilk ödeme akışı P38/48'e bağlı, maket/placeholder kabul değil. |
| P38 | 44 | Gerçek tahsilat adapter ve ödeme sonucu, idempotent callback, rezervasyon ve hata akışı. | Yetkili sandbox/gerçek ortam ayrımı; çift tahsilat/replay/timeout, stok ve ödeme kayıtları. |
| P48 | 54 | Checkout–ödeme–alt sipariş–sevkiyat–iptal/iade–ledger uçtan uca uygulama kabulü. | Kurulu sürümde gerçek HTTP/DB, negatif ödeme ve tekrar, finans/stock mutabakatı; yetkili sağlayıcı kanıtı P78/NK12. |
| P50 | 56 | Sürümlü, imzalı Windows EXE/MSI kurucu/updater; doğrulanabilir manifest, doğru sürüm ve güvenli aktivasyon. | Temiz Windows kurulum, yanlış imza/sürüm deny, upgrade ve sürüm geri dönüşü/protokol; gerçek cihaz P64/P77. |
| P63 | 69 | Cihaz ve sunucu operasyon yedekleme/kurtarma; offline kayıtları kaybetmeden güvenli destek. | Şifreli yedek ve bağımsız restore, yeniden bağlantı/oturum/tenant güvenliği, ölçülü sonuçlar. |
| P64 | 70 | Gerçek Windows release artifact'i ile kur/aktive et, offline satış/sync, upgrade ve kurtarma. | İzinli gerçek Windows ve cihaz, imza ve sürüm kanıtı, DB/stock reconciliation, destek cihazı regresyonu. |
| P65 | 71 | Pazardayız ve KodPazar kurulu ayrı instance'larda kayıt/binding, servis kimliği ve tenant yetkisi. | Gerçek HTTPS ve DB; key rotasyonu, kesilen yetki, çapraz firma/tenant deny; H02/H03 korunur. |
| P66 | 72 | Dinamik gerçek entegrasyon yönetim UI; credential giriş/rotasyon/revoke ve provider keşfi. | Tarayıcı + gerçek API ile yetkili bağlama; credential maskeleme, log/HTTP secret deny. |
| P67 | 73 | Hub üzerinden gerçek ürün/fiyat/stok/sipariş/iade işlem zincirini web ve ERP'ye bağla. | İki bağımsız kurulu servis, gerçek DB ve queue; tek stok yazarı, ayrı tarife, tekrar ve mutabakat. |
| P68 | 74 | Ödeme/banka/kargo/e-belge/muhasebe Hub E2E; işletilebilir hata ve yeniden deneme ekranı. | Gerçek adapter+HTTP/DB/queue; test/sandbox ve yetkili gerçek kanıt ayrımı, hata/replay, mali mutabakat. |
| P69 | 75 | Süper admin gerçek yönetim paneli, satıcı/müşteri/ürün ve trafik; kurulu sistemde ilk admin erişimi. | Onaylı ekran matrisi, tarayıcıda gerçek CRUD/filtre/onay, DB değişikliği, audit, RBAC/MFA/CSRF negatif. |
| P70 | 76 | Finans/risk/destek/güvenlik/sistem sağlığı yönetim panelleri, bakım ve operasyon durumları. | Gerçek veri üzerinden mutabakat ve yetkili müdahale, queue/health durumları, hata ve yetkisiz erişim. |
| P72 | 78 | CMS yönetimi, SEO/sitemap/schema ve vitrin arasında gerçek yayın bağlantısı. | Admin içerik değişikliği, storefront görünümü, yetki ve güvenli publish; gerçek asset/URL doğrulaması. |
| P73 | 79 | Kurulabilir PWA, çalışan checkout ve güvenli mobil giriş; güncelleme ve cache sınırları. | Tarayıcı/cihazda manifest/service worker, offline sınırlar, eski cache/oturum ve sürüm smoke. |
| P74 | 80 | Android/iOS dağıtılabilir sürüm paketi ve güvenli gerçek API bağlantısı; imza/versiyon uyumu. | Gerçek desteklenen platform/cihaz ve sürüm kanıtı; test bağlantısı gerçek mağaza yayını değildir. |
| P75 | 81 | Kurulu release üzerinde pen-test ve dağıtım güvenliği: setup, root, secret, config, upload, auth, tenant, CSRF. Kök document root allowlist ve yalnız onaylı HTTP yüzeyi. | Gerçek HTTP negatifleri; kritik/yüksek açık yok; production veri/secret yok. Gerçek HTTPS özel dosya/klasör, kodlanmış yol, doğrudan PHP ve directory listing negatifleri. |
| P76 | 82 | Paketli uygulamanın katalog/sipariş/stock/worker yükü ve eşzamanlılık. | Ölçülen mevcut SLO/eşikler, gerçek DB/HTTP; hata ve stock/ledger mutabakatı. |
| P77 | 83 | Gerçek işletme ve cihazla Windows/POS/offline, kurulum ve günlük operasyon pilotu. | Yetkili pilot/cihaz kayıtları, işlemler ve geri yükleme; eksik izin/kanıt açık engel. |
| P78 | 84 | Yetkili gerçek sağlayıcı/satıcı ile ödeme/banka/kargo/e-belge/pazaryeri işleyişi, hatalar ve mutabakat. | Sandbox ile gerçek sağlayıcı kanıtlarını ayrı dosyala; eksik izin/kanıt açık engel. |
| P79 | 85 | Tüm onaylı özellik/ekran/rol/URL matrisi, gerçek çalışan kaynakların release içeriğiyle bire bir denetimi. | Her satıra gerçek tarayıcı/API/DB/negatif/test/log izi; boş route, mock/fixture ve placeholder ürün kabulü yok. |
| P80 | 86 | İmzalı sürümlü web release, Windows/mobil paket referansları, temiz sunucu kurulum/ilk admin, önceki sürüm upgrade ve rollback, restore ve işletim dokümanı. Kök index.php ve Composer’sız tam sürüm artifact'i. | Checkout yerine release artifact ile bağımsız non-prod temiz sunucu, N-1 veri korunumu, bozuk paket deny, rollback/restore, health ve iş akışı; canlı sadece ayrı onay. Composer yokken temiz hedefte kök domain kur/upgrade/rollback; dosya ve komut denetimi. |
| K12 | 93 | İşleyen ana dizindeki index.php, gerçek HTTP kernel/bootstrap, REST/OpenAPI/webhook ve root/routing güvenliği; kurulmamış durum fail-closed. Gerçek ana dizinde index.php; public/ alt dizini zorunluluğu ve Composer yok. | Temiz test HTTP/HTTPS, / ve sağlık/kurulum durumunun doğru davranışı, API/DB/auth, 404, özel dizin/secret deny; K07–K11 regresyon. Ana dizin root test HTTP/HTTPS; deny, doğrudan PHP, private dosya ve temiz URL negatifleri. |
| K15 | 96 | K11 zorunlu yayın uygunluğu ve üç katılım yolu gerçek firma/katalog/yayın API ve UI akışına bağlanır. | Her katılım yolunda yetkili kayıt/yayın/POS, reddedilen firma, çapraz tenant ve DB state kanıtı. |
| K16 | 97 | K07 migrator üzerine tam güvenli kurulum/ilk admin/upgrade/maintenance/backup-restore/worker yaşam döngüsü; gerçek Admin Core paneli, health, audit, destek ve versioned paket üretimi. Kök index.php'li Composer’sız installer/runtime ve build. | Boş DB ile paket kur, ilk yönetici MFA, yeniden setup deny, gerçek admin ekranı, queue/restore, hatada kilitli güvenli durum, config/secret HTTP deny. Composer olmadan temiz kurulum, ilk admin, root allowlist ve özel dosya deny. |
| K26 | 107 | Tarife, stok, cari, kasa, rafineri ve ERP raporlarını gerçek yetkili yönetim kullanımına bağla. | Kurulu web/API üzerinde iş akışı, rapor ve DB tutarlılık; firma/şube sınırı. |
| K29 | 110 | Masaüstü uygulamasının kurulu gerçek sunucuya güvenli bağlantısı ve cihaz aktivasyonu. | İzinli test instance'ında HTTPS/aktivasyon/revoke ve yanlış tenant/cihaz deny. |
| K36 | 117 | Offline satış/sync, dağıtık kurtarma ve restart; tek stok yazarı. | İki gerçek istemci ve sunucu, bağlantı kes/restore/replay, stok/cari mutabakatı. |
| K38 | 119 | Sürümlü imzalı EXE kurucu/updater; manifest, aktivasyon, destek, yanlış imza ve sürüm deny. | Temiz desteklenen Windows ortamında gerçek kur/upgrade/rollback/teşhis; fiziksel cihaz K59. |
| K39 | 120 | Ana domain vitrini, gerçek gezinme/CMS ve güvenli admin erişimi; üretim asset ve route'ları. Kök index.php üzerinden vitrin ve izinli admin route, /public yok. | Paketli kurulumda gerçek tarayıcı, CMS yayını, admin deny, 404, private root/secret deny. Kök domain ve özel kaynak/CLI/Markdown deny. |
| K40 | 121 | Gerçek arama/kategori/filtre ekranlarını gerçek katalog API/DB'ye bağla. | Ürün/kategori, iki hedef/tarife, filtre karşılaştırması, boş/hatalı arama, yetki. |
| K41 | 122 | Gerçek vitrin, ürün ve sertifika ekranları; satıcı ve admin yetkili düzenleme. | Tarayıcı, gerçek satışa uygun ürün, sertifika ve fiyat, unauthorized publish deny. |
| K42 | 123 | Müşteri hesabı, favori, yorum ve soru; gerçek kimlik/oturum/API. | Tarayıcı aç/kapat, MFA/rol koşulları, kendi kayıt ve başka müşteriye deny. |
| K43 | 124 | Çalışan çok satıcı sepeti, rezervasyon ve checkout; gerçek stok otoritesi. | Tarayıcı/API/DB iş akışı, eşzamanlı stok, iptal/timeout ve çift işlem deny. |
| K44 | 125 | Ödeme, komisyon ve hakediş işletilebilir gerçek akış; finance/admin ekranları. | Yetkili sandbox/gerçek ayrımı, callback/replay hatası, ledger/stock mutabakatı. |
| K48 | 129 | Müşteri uçtan uca satın alma/ödeme/sipariş/kargo/iptal/iade, gerçek bildirim ve SEO/yönetim akışına bağlanır. | Gerçek tarayıcı, HTTP/DB, süper admin/satıcı/müşteri rolü, stock ve ledger mutabakatı; sağlayıcı kanıtı K59. |
| K49 | 130 | İşletilebilir veri import/export UI/CLI, dry-run, kayıpsız yükleme ve kurtarma. | Yetkili örnek gerçek dosya/API/DB, checksum/kayıt toplamı, hata/tekrar, geri dönüş; kaynak okuyucuları ayrı. |
| K51 | 132 | KodPazar ve Kuyumcu (ve ilgili hedef) ayrı kurulu instance'larda SDK/Hub, üç katılım ve veri yetkisi. | Gerçek HTTPS/DB/worker, kategori/tarife, stok/order/return, sır ve tenant deny; gerçek sağlayıcı kendi kabulünde. |
| K54 | 135 | Paketli müşteri mobil uygulaması ve gerçek güvenli API; 95 madde ve sürüm uyumu. | Onaylı platform/cihaz, imza, kurulum ve gerçek ekran/işlem, yanlış sürüm deny. |
| K55 | 136 | PHP/C# kaynak–artifact bütünlüğü, bağımlılıklar, build manifest ve SBOM; özel dosya/fixture dışarıda. Composer manifest/komut/üretimi autoload ve ürün gereksinimi yok; kök index.php artifact kontrolü. | Exact-head yanlış/tamper paket deny, checksum, içerik izi ve kaynak farkı 0. Kaynak/aktif CI/artifact taraması, Composer'sız build ve checksum. |
| K56 | 137 | Bağımsız kurulu sürüm pentest; setup, root, secret, auth, tenant, updater/sync/support. Kök document root allowlist ve yalnız onaylı HTTP yüzeyi. | Kritik/yüksek açık yok; gerçek negatif HTTP/cihaz kanıtı, imzasız release deny. Gerçek HTTPS özel dosya/klasör, kodlanmış yol, doğrudan PHP ve directory listing negatifleri. |
| K57 | 138 | Paketli kurulu sunucu ve çok cihaz yük/kesinti, yedekten kurtarma ve veri uzlaştırma. | Mevcut SLO/RPO/RTO ölçümü, gerçek bağlantı/DB/worker/cihaz, işlem kaybı/çift yazım kontrolü. |
| K58 | 139 | Tüm onaylı web/admin/satıcı/ERP/POS/mobil ekranları (ADM01–13, 95 ve ilgili K/F/KI/G) gerçek fonksiyon ve erişilebilirlikle izlenebilir. | Her ekrana rol/URL, tarayıcı/cihaz, gerçek kayıt, negatif test ve görüntü; eksik veya dekoratif ekran kabul değil. |
| K59 | 140 | Gerçek kuyumcu, izinli donanım, ödeme ve destek pilotu; kurulum ve günlük işletim. | Gerçek yetkili cihaz/sağlayıcı kanıtı, offline/sync, ödeme ve fiziksel işlem mutabakatı; engel açık kalır. |
| K60 | 141 | İmzalı web ve EXE release, mobil paket referansları, ilk admin, temiz sunucu kurulumu, N-1 upgrade/rollback, restore ve nihai kapsam. Kök index.php ve Composer’sız tam sürüm artifact'i. | Checkout değil artifact üzerinden izole temiz sunucu, bozuk paket deny, veri koruyan upgrade/rollback, restore, sağlık ve iş akışı; canlı ayrı onay. Composer olmayan temiz hedefte kök domain kur/upgrade/rollback, dosya ve komut denetimi. |
| KP-POS08 | 853 | KodPazar POS son kabulünde gerçek imzalı paket, kurulum, aktivasyon, offline/sync ve update/rollback izi. | Mevcut POS kabul kapsamını gerçek izinli cihaz ve kurulu Core/Hub ile doğrula; NK25/NK29'a kanıt. |
| NK01 | 816 | Üç proje kapsam matrisi; onaylı özellik, ekran, rol, URL/API, paket ve kanıt sahibi. | Her özgün gereksinim ve teslim maddesi benzersiz ID/SHA/kanıtla izlenebilir; boş/sahipsiz satır yok. |
| NK02 | 817 | Her gerçek sağlayıcı, okuyucu, mobil ve donanım teslimi ile kurulum/uyumluluk matrisi. | Gerçek/sandbox/mock ayrımı; izin, sürüm, platform ve kanıt eşleşmesi. |
| NK03 | 818 | Açık bağımlılık ve işlev farklarını üç kurulu ürün seviyesinde kapat. | Ürün, entegrasyon, cihaz ve ortam eksiklerinin kanıtlı kapanışı; izinsiz kaynak/kanıt BLOCKED. |
| NK04 | 819 | Core/Hub → Pazardayız ve Kuyumcu kategori/ürün/farklı tarife uçtan uca. | Üç ayrı kurulu serviste gerçek HTTP/DB ve web ekranı, yayın yetkisi ve iki farklı tarife. |
| NK05 | 820 | Stock/rezervasyon/sipariş/teslim/iptal/iade ve offline sync uçtan uca. | Gerçek API/DB/UI/worker; çift yazım/replay/yarış, önce/sonra stok ve işlem mutabakatı. |
| NK06 | 821 | Ödeme, komisyon, ledger, migration/import/export uçtan uca. | Yetkili kaynak, gerçek işlem ve veri kayıpsızlığı; sandbox/pilot ayrımı, mutabakat. |
| NK07 | 822 | Core C15-C ve Hub H01–H08 regresyonu üç destekli kurulum modelinde paketli çalıştırılır. Kök index.php ve Composer'sız CI/kurulum matrisi. | Mevcut PHP 8.0–8.5 matrisi ve exact-head kanıt, gerçek kurulum/upgrade smoke, önceki eşikler korunur. PHPStan/PHPCS aynı kalite gate kanıtı ve ürünün Composer gerektirmemesi. |
| NK08 | 823 | Pazardayız tüm AC/P kabulü, web/admin/ERP/mobil artifact ve gerçek HTTP regresyonu. Pazardayız kök giriş/paket ve Composer'sız gerçek regresyon. | P80 paket SHA ve Main kaynak eşleşmesi, önceki kabuller, gerçek iş akışı ve negatifler. Kök HTTPS, private deny, Composer'sız kurulum. |
| NK09 | 824 | Kuyumcu tüm K/F/KI/95/G kabulü, web/admin/ERP/mobil artifact ve gerçek HTTP regresyonu. Kuyumcu kök giriş/paket ve Composer'sız gerçek regresyon. | K60 paket SHA ve Main kaynak eşleşmesi, önceki kabuller, ADM01–13 ve negatifler. Kök HTTPS, private deny, Composer'sız kurulum. |
| NK10 | 825 | Pazardayız yetkili gerçek işletme pilotunda kurulum, ilk admin, satış/ERP/POS ve destek. | P77 gerçek pilot kaydı, gerçek cihaz ve iş kayıtları; eksik izin/kanıt BLOCKED. |
| NK11 | 826 | Kuyumcu yetkili gerçek işletme pilotunda kurulum, ilk admin, satış/ERP/POS ve destek. | K59 gerçek pilot kaydı, gerçek cihaz ve iş kayıtları; eksik izin/kanıt BLOCKED. |
| NK12 | 827 | Yetkili kaynak/sağlayıcı üzerinden gerçek entegrasyon ve hata/kurtarma kabulü. | İzinli pilot, usulüne uygun log/işlem ve mutabakat; mock/sandbox gerçek kabul değil. |
| NK13 | 828 | Üç dağıtılabilir web ürününde bağımsız uygulama güvenliği ve setup/root/secret saldırı testleri. Kök girişli üç üründe yalnız izinli HTTP yüzeyi. | Temiz release üstünde gerçek HTTP pentest, kritik/yüksek açık yok. Her hedefte doğrudan kaynak/CLI/Markdown/.git/config, kodlanmış yol ve directory listing reddi. |
| NK14 | 829 | API/tenant/rol/credential ve kurulu uygulamalar arası sınırların bağımsız pentesti. | Gerçek HTTP/DB, deny, secret redaksiyonu ve replay; kritik/yüksek açık yok. |
| NK15 | 830 | Windows/update/support imza ve güvenlik bağımsız denetimi. | İzinli platformda imzasız/yanlış sürüm/revoke ve destek sınırları; kritik/yüksek açık yok. |
| NK16 | 831 | Kurulu release üzerinde yüksek hacimli katalog performansı. | Mevcut eşikler, ölçüm yöntemi, gerçek DB ve gerçek HTTP; kaynak/host bilgisi. |
| NK17 | 832 | Üç servis arasında sipariş/stock concurrency, queue ve retry yükü. | Mevcut performans eşikleri, gerçek süreçler, kayıp/çift kayıt ve ledger mutabakatı. |
| NK18 | 833 | İzinli cihazlar, bağlantı kesintisi, offline ve tekrar bağlanma yükü. | Ölçülen yük, gerçek cihaz/sunucu, kayıpsız sync/restore. |
| NK19 | 834 | Şifreli, bağımsız immutable offsite yedekten temiz izole ortamda restore. | Backup ID/checksum, anahtar erişimi, restore logu, tenant/iş kayıtları ve erase yükümlülüğü. |
| NK20 | 835 | PITR, ölçülen RPO/RTO ve uygulama/worker yeniden açılma. | Mevcut hedef/eşikler, zaman ölçümü, DB/queue/asset/checksum ve smoke; başarısız restore release engeli. |
| NK21 | 836 | Kurtarma, replay ve rollback sonrası dağıtık finans/stok mutabakatı. | Üç kurulu üründe transaction ID ve ledger/stock toplamları, çift dış etki yok. |
| NK22 | 837 | Kurulu web/admin ürünlerinde onaylı hukuk/KVKK şartları. | Yetkili hukuk ve rıza/erişim/retention/export/erase kanıtları; eksik dış karar BLOCKED. |
| NK23 | 838 | Mali/vergi/GİB/ödeme şartları gerçek iş akışında ve izinli ortamda. | Yetkili kanıt ve mali mutabakat; gerçek yayın/işlem izni ayrı. |
| NK24 | 839 | İşletim/destek readiness: kurulum, setup, health, bakım, scheduler/worker, backup/restore, update/rollback, incident kılavuzları. Kök document root ve Composer'sız kurulum/runbook. | Üç üründe bağımsız operatör runbook ile tatbikat; log, uyarı, süre ve erişim; kaynak düzenleme yok. Bağımsız operatör Composer ve özel public root olmadan kılavuz ile çalıştırır. |
| NK25 | 840 | Üç projenin mevcut onaylı Windows ürünleri için imzalı artifact ve kurulum/updater/rollback. | Temiz Windows, imza ve checksum, eski/yeni sürüm, cihaz/aktivasyon, gerçek kabul kanıtı. |
| NK26 | 841 | Web ve mobil paketleri: P80/K60 web artifact'leri, onaylı mobil imzalı paketler, production asset ve route. P80/K60 web paketleri kök index.php'li ve Composer'sız. | İçerik/manifest/SHA/SBOM ve exact Main ilişiği; paketlerden temiz kurulum, mobil gerçek platform, secret/test sızıntısı yok. Artifact/aktif build ve CI kaynak incelemesi, private deny, Composer olmadan temiz kurulum. |
| NK27 | 842 | KodPazar Core+Hub tam sunucu release'i, üç kurulum modeli, imzalı upgrade/rollback ve restore. Core+Hub kök index.php'li Composer'sız sunucu release. | Kararlı N-1 ve güncel artifact'ler, imza/versiyon, temiz install, failure injection, izole rollback/restore, iş verisi ve sağlık. Composer yokken üç kurulum modeli, root path güvenliği ve exact-head aynı kalite kapıları. |
| NK28 | 843 | Üç ürünü yalnız release dosyalarından bağımsız temiz non-prod sunucu(lar)da kur, bağla, gerçek kullanıcı akışlarını çalıştır ve kontrollü yayın/rollback provası yap. Üç ürünün gerçek ana dizininde index.php, Composer'sız birbirinden bağımsız gerçek hedef kurulum. | Boş DB, ayrı domain/DB/tenant, gerçek HTTPS/worker; ilk admin, vendor/customer, katalog/satış/iade/ledger, N-1 upgrade, restore/rollback, tekrar kurulum deny. Canlı yok. Özel public root yok; Composer/harici paket çözücü olmayan temiz sunucuda gerçek root HTTP/HTTPS, private deny, tüm üç ürün E2E. |
| NK29 | 844 | Bağımsız nihai teslim denetimi: tüm ürün/modül/entegrasyon/cihaz kabulü, release/kurulum/upgrade/rollback/kurtarma ve gerçek pilot kapıları; dağıtım izni hariç. Kök index.php ve Composer'sız teslim/CI kuralı bağımsız denetim kapsamında. | Önceki tüm gerekli mevcut oturumların kalıcı kayıtları (KP-POS ve HD dahil), exact-head CI/loglar, sıfır kaynak farkı, temiz sunucu kanıtı; açık kritik/yüksek/izin veya işlev eksikliği varsa kabul yok. Üç artifact ve aktif iş akışında Composer gereksinimi yok, gerçek root routing ve private deny ham kanıtı. |
| NK30 | 845 | Yalnız ayrıca açık kullanıcı onayıyla kontrollü gerçek yayın; bu plan revizyonu, önceki teknik kabul veya staging yayın izni değildir. | NK29 sonrası açık onay ve hedef ortam kapısı. Onay yoksa canlı değişiklik yok, kapı BLOCKED; sayaç yapay ilerlemez. |

**Değişmezlik:** 87 eşleşme mevcut ID'lerin kabul metnini somutlaştırır; 852 toplamı ve 20/852/832 sayaç değişmez. 018 H03, 019 P14 ve 020 K11 dahil önceki kabuller üzerinde yeniden işlem yapılmaz. Gerçek uygulama sonraki mevcut oturumlarda yapılır.
