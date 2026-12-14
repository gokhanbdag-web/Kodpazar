<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

/** Additive and restartable: published content, seed edits and existing IDs are retained. */
final class PublicSiteMigration
{
    public function __construct(private Database $db) {}

    public function apply(): void
    {
        $suffix=' ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $tables=[
            'public_site_menus'=>"id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,audience ENUM('free','paid') NOT NULL,name VARCHAR(80) NOT NULL,enabled TINYINT NOT NULL DEFAULT 1,revision BIGINT UNSIGNED NOT NULL DEFAULT 1,UNIQUE(audience,name),FOREIGN KEY(audience) REFERENCES public_site_settings(audience)",
            'public_site_media'=>"id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,audience ENUM('free','paid') NOT NULL,name VARCHAR(120) NOT NULL,image_mime VARCHAR(20) NOT NULL,image_data MEDIUMBLOB NOT NULL,revision BIGINT UNSIGNED NOT NULL DEFAULT 1,FOREIGN KEY(audience) REFERENCES public_site_settings(audience)",
            'public_site_navigation'=>"audience ENUM('free','paid') PRIMARY KEY,homepage_id BIGINT UNSIGNED NOT NULL,header_menu_id BIGINT UNSIGNED NULL,footer_menu_id BIGINT UNSIGNED NULL,logo_media_id BIGINT UNSIGNED NULL,revision BIGINT UNSIGNED NOT NULL DEFAULT 1,FOREIGN KEY(audience) REFERENCES public_site_settings(audience),FOREIGN KEY(homepage_id) REFERENCES public_site_pages(id),FOREIGN KEY(header_menu_id) REFERENCES public_site_menus(id) ON DELETE SET NULL,FOREIGN KEY(footer_menu_id) REFERENCES public_site_menus(id) ON DELETE SET NULL,FOREIGN KEY(logo_media_id) REFERENCES public_site_media(id)",
            'public_site_page_design'=>"page_id BIGINT UNSIGNED PRIMARY KEY,layout MEDIUMTEXT NOT NULL,FOREIGN KEY(page_id) REFERENCES public_site_pages(id) ON DELETE CASCADE",
            'public_site_page_drafts'=>"page_id BIGINT UNSIGNED PRIMARY KEY,payload MEDIUMTEXT NOT NULL,FOREIGN KEY(page_id) REFERENCES public_site_pages(id) ON DELETE CASCADE",
            'public_site_page_history'=>"id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,page_id BIGINT UNSIGNED NOT NULL,revision BIGINT UNSIGNED NOT NULL,kind VARCHAR(12) NOT NULL,payload MEDIUMTEXT NOT NULL,actor_id BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(page_id,revision),FOREIGN KEY(page_id) REFERENCES public_site_pages(id) ON DELETE CASCADE",
            'public_site_page_routes'=>"audience ENUM('free','paid') NOT NULL,slug VARCHAR(80) NOT NULL,page_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(audience,slug),FOREIGN KEY(page_id) REFERENCES public_site_pages(id) ON DELETE CASCADE",
            'public_site_media_uses'=>"page_id BIGINT UNSIGNED NOT NULL,media_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(page_id,media_id),FOREIGN KEY(page_id) REFERENCES public_site_pages(id) ON DELETE CASCADE,FOREIGN KEY(media_id) REFERENCES public_site_media(id)"
        ];
        foreach($tables as $name=>$definition)$this->db->pdo->exec('CREATE TABLE IF NOT EXISTS '.$name.' ('.$definition.')'.$suffix);
        $existing=array_column($this->db->all('SHOW COLUMNS FROM public_site_links'),'Field');
        foreach(['menu_id'=>'BIGINT UNSIGNED NULL','parent_id'=>'BIGINT UNSIGNED NULL','page_id'=>'BIGINT UNSIGNED NULL','custom_url'=>"VARCHAR(1000) NOT NULL DEFAULT ''",'new_tab'=>'TINYINT NOT NULL DEFAULT 0'] as $name=>$definition){
            if(!in_array($name,$existing,true))$this->db->pdo->exec('ALTER TABLE public_site_links ADD COLUMN '.$name.' '.$definition);
        }
        $indexes=$this->db->all("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) columns_list FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='public_site_links' GROUP BY INDEX_NAME,NON_UNIQUE");
        foreach($indexes as $index)if((int)$index['NON_UNIQUE']===0&&$index['columns_list']==='audience,placement,target'){
            if(!preg_match('/^[A-Za-z0-9_]+$/D',$index['INDEX_NAME']))throw new \RuntimeException('Unexpected site index.');
            $this->db->pdo->exec('ALTER TABLE public_site_links DROP INDEX `'.$index['INDEX_NAME'].'`');
        }
        if(!in_array('kp_site_menu_order',array_column($indexes,'INDEX_NAME'),true))$this->db->pdo->exec('CREATE INDEX kp_site_menu_order ON public_site_links(audience,menu_id,parent_id,position,id)');
        $this->db->transaction(function(){
            foreach(['paid','free'] as $audience){
                // A completed audience already owns its chosen homepage and
                // menus. Replaying the migration must not recreate seed names.
                if($this->db->one('SELECT audience FROM public_site_navigation WHERE audience=?',[$audience]))continue;
                $ids=[];
                foreach(['header'=>'Üst menü','footer'=>'Alt menü'] as $placement=>$name){
                    $this->db->execute('INSERT IGNORE INTO public_site_menus(audience,name) VALUES(?,?)',[$audience,$name]);
                    $ids[$placement]=(int)$this->db->one('SELECT id FROM public_site_menus WHERE audience=? AND name=?',[$audience,$name])['id'];
                    $this->db->execute('UPDATE public_site_links SET menu_id=? WHERE audience=? AND placement=? AND menu_id IS NULL',[$ids[$placement],$audience,$placement]);
                }
                $home=$this->db->one("SELECT id FROM public_site_pages WHERE audience=? AND slug='home'",[$audience]);
                if(!$home)throw new \RuntimeException('Published homepage missing.');
                $this->db->execute('INSERT IGNORE INTO public_site_navigation(audience,homepage_id,header_menu_id,footer_menu_id) VALUES(?,?,?,?)',[$audience,$home['id'],$ids['header'],$ids['footer']]);
                $this->db->execute("UPDATE public_site_links l JOIN public_site_pages p ON p.audience=l.audience AND CONCAT('page:',p.slug)=l.target SET l.page_id=p.id,l.target=CONCAT('page-id:',p.id) WHERE l.audience=? AND l.page_id IS NULL",[$audience]);
            }
        });
    }
}
