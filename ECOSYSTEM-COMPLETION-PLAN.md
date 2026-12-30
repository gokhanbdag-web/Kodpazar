# 852 oturumluk ortak çalışma planı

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
