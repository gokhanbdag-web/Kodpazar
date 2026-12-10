CREATE TABLE IF NOT EXISTS public_site_presentation (
    audience ENUM('free','paid') PRIMARY KEY,
    highlights_title VARCHAR(180) NOT NULL,
    highlights TEXT NOT NULL,
    pricing_title VARCHAR(180) NOT NULL DEFAULT '',
    pricing_summary VARCHAR(320) NOT NULL DEFAULT '',
    FOREIGN KEY(audience) REFERENCES public_site_settings(audience)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
INSERT IGNORE INTO public_site_presentation(audience,highlights_title,highlights,pricing_title,pricing_summary) VALUES
('free','Merkezi çalışma alanı','Ürün ve varyasyon yönetimi\nDepo ve stok işlemleri\nSipariş ve raporlama\nEkip ve yetki yönetimi','',''),
('paid','Merkezi çalışma alanı','Ürün ve varyasyon yönetimi\nDepo ve stok işlemleri\nSipariş ve raporlama\nEkip ve yetki yönetimi','İşletmenize uygun paketi seçin','Etkin paketlerin güncel fiyatları ve kaynak limitleri. Ödeme doğrulandıktan sonra hesabınızı etkinleştirin.');
CREATE TABLE IF NOT EXISTS public_plan_profiles (
    plan_id BIGINT UNSIGNED PRIMARY KEY,
    description VARCHAR(320) NOT NULL DEFAULT '',
    position SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    featured TINYINT NOT NULL DEFAULT 0,
    listed TINYINT NOT NULL DEFAULT 1,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY(plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
