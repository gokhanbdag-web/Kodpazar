# Ekosistem tamamlama programı — başlangıçta 852 kalan iş paketi
13.12.2026 — kullanıcı yeni programla 001/852 başlangıcını onayladı. Kaynak Excel: Ekosistem_Tamamlama_Plani_852_Oturum.xlsx, SHA256 3c76d8f5985adf00dc5fc0a91c4938105f9b234d0fb03d954ce5b35c8e150f39; Oturumlar A2:H853, 852 benzersiz ID; İlk 12 adım A2:E13. Bu metin Excel'in kalıcı kapsam/ID/sıra özeti; ikili Excel ve tüm satır metinlerinin kopyası değildir. Tam satır ayrıntısı için aynı hash'li Excel kaynak alınır. Eski planlar ve bağlayıcı F/AC/D/K/KI/G/UH/UX/HD kodları silinmez.

**Master v1.9 §19 yürürlüktedir:** 852 iş paketi sohbet garantisi değildir. Paket kabulü olmadan proje geçişi yok. Güncel 26 kabul (25 tarihsel + C15-A), 851 kalan; canlı kanıtla güncellenir. İlk aktif paket C15-B; tamamlandıktan sonra P07, K06, C15-C; sonraki açık paketler mevcut bağımlılıklara göre. B01–B08, R07-01–10 ve A01–13 alt kontrol maddeleridir, yeni iş paketi değildir. Mevcut tüm ID, kapsam ve CI/kabul kriterleri korunur.

| Paket | ID | Kalan |
|---|---|---:|
| Core kapanış | C15-A/B/C | 3 |
| Hub | H01–H08 | 8 |
| Pazardayız | P07–P80 | 74 |
| Kuyumcu | K06–K60 | 55 |
| Envanter | I01–I25 | 25 |
| Mevcut sağlayıcı | E001–E086 | 86 |
| Genel ERP | ERP01–ERP15 alt paketleri | 56 |
| Kurumsal ERP | ERP16–ERP22 alt paketleri | 31 |
| Ön muhasebe | MH01–MH08 alt paketleri | 22 |
| Kuyumcu kaynakları | KY01–KY22 alt paketleri + KY-X01/02 (araştırma/rezerv) | 77 |
| Entegratör | EN01–EN24 alt paketleri | 72 |
| E-ticaret | ET01–ET15 alt paketleri | 47 |
| Kaynak POS | POS01–POS08 alt paketleri | 19 |
| Aday araştırma | AR01–AR07 alt paketleri | 7 |
| Ödeme | PAY01–PAY20 | 20 |
| Banka | BANK01–BANK20 | 20 |
| Google | GO01–GO06 | 6 |
| E-posta/SMS | MSG01–MSG06 | 6 |
| Veri okuyucu | READ01–READ16 | 16 |
| Donanım | HD001–HD164 | 164 |
| Nihai kabul | NK01–NK30 | 30 |
| KodPazar POS | KP-POS01–KP-POS08 | 8 |
| TOPLAM | 25 önceki kabul + 852 kalan = 877 planlama bütçesi | 852 |

163 eski ana kabul ID'si izlenir; C15 üç alt paket ve KP-POS ayrı. 867 eski tahmin tarihsel; 877 yeni bütçe, garanti değil. Kaynak/cihaz erişim, gerçek izin ve hukuk BLOCKED olarak görünür; sessiz kapsam azaltma, mükerrer adaptör veya uydurma kabul yok. İlerleme, 852 paketin gerçek kabulü ile sayılır, sıra numarası kabul sayısı değildir. I01–25 ayrı kayıtlı paketler; ilgili envanter kanıtı erken gerekebilir, bu bağımlılığın karşılanması I paketini otomatik kapatmaz.

## İlk 12 geliştirme dilimi (tarihsel Excel sırası; güncel yürütme §19)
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

## Kapanış sınırları
P07/K06: teknik tasarım ve sonlu izole kanıtlar; gerçek dağıtık Hub E2E P65–68/K51, cihaz/üretim/uzman/pilot kendi oturumunda. Bu ayrım gerçek kabulü kaldırmaz. Core 15/A: sonlu kabul matrisi, 35/36 harici Chromium kurulum hatası, PR8/9 ortak sözleşme ve migration delta. 15/B: merkezi katalog/legacy, CSV/XLSX, worker/transition, rol/mod/tenant, stok/finans, güvenlik ve tüm rol ekranları; kritik/yüksek Core açıkları. 15/C: temiz/mevcut DB migration/restore, sürümlü API/SDK, 36/36, resmi kararlı taban. H01 başlamadan C15-C kabulü, kontrollü normal commit ile PR9 delta aktarımı; main merge/deploy/force yok. H01–H08 UH/UX tamamı, §12–15 çok hedefli kategori/tarife, üç kaynak yolu, migration ve kesinti kapsamı. Gerçek sağlayıcı ve cihaz kanıtları kendi paketlerinde. Core değişikliği gerekiyorsa somut Hub sözleşme ihtiyacı + geriye uyum + 36/36 ile izlenir; yeni Core oturum döngüsü başlatılmaz. Üçlü sıra paket tamamlandıktan sonra uygulanır; bir iş açık kalırsa aynı ID ve aynı proje devam eder, bekleyen/başarısız CI'da geçiş yok. Gerçek dış bağımlılık istisnası yalnız §19.1 kapsamında kullanıcı açık izniyle; bağımlı sonraki ID başlamaz. Kabul CI/kanıt olmadan verilmez. Bu süreç düzeltmesi yeni ID, kapsam veya kabul oluşturmaz.


## Güncel main birleştirme kuralı (14.12.2026)
Master v1.10 §20: Kullanıcı her oturumda tüm zorunlu CI başarılı olduğunda güvenli PR merge ile main'e ilerleme yetkisi verdi. Main'den güncel dal, sık push, dosya bütünlüğü, gerçek CI ve merge sonrası doğrulama zorunlu. Kırmızı/bekleyen CI, bağımlı Hub runtime ve güvensiz üretim etkisi merge edilmez. Merge kabul değildir; eski main merge yasağı bu dar yetki için geçersizdir. §19 sırası, bütün özellikler/ID ve kabul şartları değişmez.
