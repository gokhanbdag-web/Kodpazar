<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\Database;

final class Announcements
{
    public function __construct(private Database $db) {}

    public function publish(string $title,string $body): int
    {
        $title=trim($title);$body=trim($body);
        if($title===''||strlen($title)>180||$body===''||strlen($body)>10000)throw new \InvalidArgumentException('Başlık ve duyuru metni gerekli.');
        $this->db->execute('INSERT INTO saas_announcements(title,body) VALUES(?,?)',[$title,$body]);
        return $this->db->id();
    }

    public function toggle(int $id): void
    {
        $this->db->execute('UPDATE saas_announcements SET active=1-active WHERE id=?',[$id]);
    }

    public function rows(bool $platform): array
    {
        return $this->db->all('SELECT * FROM saas_announcements'.($platform?'':' WHERE active=1').' ORDER BY id DESC LIMIT 200');
    }
}
