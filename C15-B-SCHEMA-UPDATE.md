# C15-B ek kapsam — 14.12.2026, kullanıcı onaylı

Mevcut B01–B08, Master v1.10, 36/36 exact-head ve Core önceliği korunur. Yeni paket/oturum ID'si açılmaz. Kullanıcı canlı tarayıcıda bekleyen migration uyarısı gördü; SSH bağımlılığının kaldırılması istendi.

Teslim edilen ilk dilim: güvenilir dağıtım sonrası otomatik CLI orchestrator, bağımsız sunucu operatörü için HTTPS/CSRF korumalı browser işlemi, şifreli pending-schema snapshot, özel durum marker'ı, exclusive bakım kilidi, bütünlük/audit, üç modelde fixture. Mevcut imzalı source release ve restore yetki sınırları korunur. Harici webhook/hosting yapılandırması bu depoda doğrulanmamıştır.

Kabul açık: üç model PHP 8.0–8.5 Push/PR 36/36 exact-head; gerçek HTTP yetki/negatif/concurrency ve timeout; gerçek pending-schema restore/failure senaryosu; B01–B08 kalan kanıtlar. Test fixture kaynak kodu eklenmesi çalıştırılmış test kabulü değildir. Canlı ortamda komut çalıştırılmadı; Hub veya başka depo değişmedi.

İkinci dilim: mevcut zamanlanmış worker için sunucu ortamından açık opt-in (`KODPAZAR_AUTO_SCHEMA_UPDATE=1`); üç modelde gerçek 3.82 DDL + 3.83 sentinel geçişi, yedek hatasında fail-closed, şifreli eski şemanın ayrı veritabanına restore edilmesi ve bakım korunarak yeniden migration testleri. HTTP ve CI kabulü halen açık.
