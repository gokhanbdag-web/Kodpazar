CREATE TABLE IF NOT EXISTS public_site_settings (
    audience ENUM('free','paid') PRIMARY KEY,
    brand VARCHAR(80) NOT NULL,
    tagline VARCHAR(180) NOT NULL,
    footer_text VARCHAR(500) NOT NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS public_site_pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    audience ENUM('free','paid') NOT NULL,
    slug VARCHAR(80) NOT NULL,
    title VARCHAR(180) NOT NULL,
    summary VARCHAR(320) NOT NULL DEFAULT '',
    body MEDIUMTEXT NOT NULL,
    seo_title VARCHAR(180) NOT NULL DEFAULT '',
    seo_description VARCHAR(320) NOT NULL DEFAULT '',
    published TINYINT NOT NULL DEFAULT 0,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE(audience,slug),
    FOREIGN KEY(audience) REFERENCES public_site_settings(audience)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS public_site_links (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    audience ENUM('free','paid') NOT NULL,
    placement ENUM('header','footer') NOT NULL,
    label VARCHAR(80) NOT NULL,
    target VARCHAR(100) NOT NULL,
    position SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    enabled TINYINT NOT NULL DEFAULT 1,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    INDEX(audience,placement,position,id),
    UNIQUE(audience,placement,target),
    FOREIGN KEY(audience) REFERENCES public_site_settings(audience)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
INSERT IGNORE INTO public_site_settings(audience,brand,tagline,footer_text) VALUES
('free','KodPazar','İşletmenizin operasyon merkezi','Ücretsiz üyelik, e-posta doğrulaması ve yönetici onayı ile başlar.'),
('paid','KodPazar','İşletmenizin operasyon merkezi','Paketinizi seçin ve doğrulanmış ödeme sonrasında hesabınızı etkinleştirin.');
INSERT IGNORE INTO public_site_pages(audience,slug,title,summary,body,seo_title,seo_description,published) VALUES
('free','home','İşletmenizi tek merkezden yönetin','Ürün, stok ve sipariş operasyonlarınızı ortak bir çalışma alanında düzenleyin.','<h2>Operasyonlarınız aynı çatı altında</h2><p>Merkezi katalog, depo ve sipariş yönetimi ile ekibinizin çalışmalarını düzenleyin.</p><h2>Üyelik nasıl başlar?</h2><p>Firma başvurusu oluşturun, e-postanızı doğrulayın ve yönetici onayının ardından giriş yapın.</p>','KodPazar ücretsiz işletme platformu','Merkezi katalog, depo ve sipariş yönetimi için ücretsiz üyelik başvurusu.',1),
('paid','home','İşletmenizi tek merkezden yönetin','Ürün, stok ve sipariş operasyonlarınızı ortak bir çalışma alanında düzenleyin.','<h2>Operasyonlarınız aynı çatı altında</h2><p>Merkezi katalog, depo ve sipariş yönetimi ile ekibinizin çalışmalarını düzenleyin.</p><h2>Üyelik nasıl başlar?</h2><p>Etkin paketlerden birini seçin. Ödemeniz doğrulandıktan sonra e-posta kodunuzla hesabınızı etkinleştirin.</p>','KodPazar işletme platformu','Merkezi katalog, depo ve sipariş yönetimi için etkin abonelik paketleri.',1);
INSERT IGNORE INTO public_site_links(audience,placement,label,target,position) VALUES
('free','header','Ana sayfa','home',10),('free','header','Firma başvurusu','register',20),
('paid','header','Ana sayfa','home',10),('paid','header','Paketler','plans-public',20),
('free','footer','Ana sayfa','home',10),('paid','footer','Paketler','plans-public',10);
