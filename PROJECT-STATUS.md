# KodPazar — güncel proje durumu

Tarih: 28 Aralık 2026

## Ekosistem sayacı
- Kabul edilen oturum: **26 / 852**
- Kalan: **826**
- Önceki 001–026 kabulleri korunur.
- Aktif oturum: **027 — Universal Hub H06**
- Teknik kabul: **AÇIK (accepted=false)**
- Son CI kanıtı incelenen HEAD: `16d3493f7ac52415bec2e28689f47e4ec78be15a`; 18 Push + 18 PR job başarısız.
- Ham loglardan fixture audience ve tenant setup hataları saptandı; H05 projection authorization için boolean tanılaması eklendi.
- Düzeltme HEAD: `5bc8579ffda27ea6163d6b8c47405c4e7a724e5d`; bu SHA'nın Push/PR CI sonucu halen bekleniyor.
- Main merge / canlı dağıtım / sağlayıcı aktivasyonu: **YAPILMADI**

## Ortak bağlayıcı kaynaklar
- Ortak anayasa v1.12: `e341f2f150f0c5b835f4064e2ac7cf15a19ba535`
- Ortak 852 oturum planı: `abdf241c8d3a379f0beaa8c9d280704036a896b1`
- KodPazar, Kuyumcu ve Pazardayız `docs/ecosystem-master-prompt` dallarında iki blob SHA eşitliği doğrulandı.
- 027 eşleşmesi: planın **Oturumlar satır 10 / H06**.
- H05 önkoşulu: KodPazar Main `f99c44152d76cf58024569fc065c6a2eac482f91`.
- Kuyumcu K13 kabulü ve KI05/KI07 entegrasyon şartları salt okunur doğrulandı.

## Aktif kaynak
- Branch: `session/027-h06-durable-events`
- PR: [#28 — Universal Hub H06](https://github.com/gokhanbdag-web/Kodpazar/pull/28)
- Main tabanı: `f99c44152d76cf58024569fc065c6a2eac482f91`
- Son uygulama commit'i: `94623285647da370a188caeb40424cb00e6fd8dd`

## Gerçek geliştirme
- H06 signed envelope ve transactional outbox/inbox altyapısı korunuyor.
- Acknowledgment SQL PHP string quoting hatası düzeltildi.
- H05 sipariş talebi ve kaynak ERP teyidi için order.stock.requested / order.stock.confirmed allowlist payload'ları ve aynı iş transaction'ında enqueue eklendi.
- Uygulama/tenant/connection yanında aktif sektör ve bağlantı bağları kontrol ediliyor.
- Süresi dolan lease için jitter dahil en fazla 900 saniyelik retry; süresi dolmuş lease token ile ack reddi; 10 denemede review.
- Operatör onaylı, imza doğrulamalı replay; stream pause/resume; CLI worker komutları ve audit kayıtları eklendi.
- Gerçek MariaDB test fixture'ı; transactional enqueue, idempotency, conflicting dedupe, transaction guard, order event sequence, retry, pause/resume ve replay korumaları eklendi.

## Açık kabul kapıları
1. Son branch HEAD için Push ve PR CI tamamlanmalı; her job ve exact checkout SHA doğrulanmalı.
2. Bütün başarısız job'ların ham logları indirilmeli ve gerçek nedenleri giderilmeli.
3. Yeni MariaDB fixture'ın bütün PHP/mode matrisinde gerçekten geçtiği ham loglardan doğrulanmalı.
4. Signed pull/ack HTTP akışı, lease yarışları, duplicate/out-of-order, restart, outage/restore ve tenant flood testleri tamamlanmalı.
5. Bağımsız güvenlik incelemesi ve açık bulguların kapatılması gerekli.
6. Devir ve test belgeleri son exact-head CI kanıtlarıyla tekrar güncellenmeli.

Bu kayıt ara devirdir; H06 kabulü, Main merge veya üretim aktivasyonu değildir.
