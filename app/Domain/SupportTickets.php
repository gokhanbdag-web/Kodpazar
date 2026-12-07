<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};

final class SupportTickets
{
    public function __construct(private Database $db) {}

    private function validate(string $body): string
    {
        $body=trim($body);
        if($body===''||strlen($body)>10000)throw new \InvalidArgumentException('Mesaj boş veya çok uzun.');
        return $body;
    }

    public function open(int $tenant,string $subject,string $body): int
    {
        $subject=trim($subject);$body=$this->validate($body);
        if($subject===''||strlen($subject)>180)throw new \InvalidArgumentException('Konu gerekli.');
        return $this->db->transaction(function()use($tenant,$subject,$body){
            $this->db->execute('INSERT INTO support_tickets(tenant_id,subject) VALUES(?,?)',[$tenant,$subject]);
            $id=$this->db->id();
            $this->db->execute("INSERT INTO support_messages(ticket_id,author_role,body) VALUES(?,'owner',?)",[$id,$body]);
            return $id;
        });
    }

    private function ticket(?int $tenant,int $id,bool $lock=false): array
    {
        $sql='SELECT * FROM support_tickets WHERE id=?';
        $args=[$id];
        if($tenant!==null){$sql.=' AND tenant_id=?';$args[]=$tenant;}
        $row=$this->db->one($sql.($lock?' FOR UPDATE':''),$args);
        if(!$row)throw new HttpError(404,'Destek kaydı bulunamadı.');
        return $row;
    }

    public function reply(?int $tenant,int $id,string $body): void
    {
        $body=$this->validate($body);
        $this->db->transaction(function()use($tenant,$id,$body){
            $ticket=$this->ticket($tenant,$id,true);
            if($ticket['status']!=='open')throw new HttpError(409,'Destek kaydı kapalı.');
            $this->db->execute('INSERT INTO support_messages(ticket_id,author_role,body) VALUES(?,?,?)',[$id,$tenant===null?'platform_admin':'owner',$body]);
        });
    }

    public function close(?int $tenant,int $id): void
    {
        $this->db->transaction(function()use($tenant,$id){
            $this->ticket($tenant,$id,true);
            $this->db->execute("UPDATE support_tickets SET status='closed' WHERE id=?",[$id]);
        });
    }

    public function rows(?int $tenant): array
    {
        $sql='SELECT s.*,t.name company FROM support_tickets s JOIN tenants t ON t.id=s.tenant_id';
        return $tenant===null?$this->db->all($sql.' ORDER BY s.id DESC LIMIT 200'):$this->db->all($sql.' WHERE s.tenant_id=? ORDER BY s.id DESC LIMIT 200',[$tenant]);
    }

    public function detail(?int $tenant,int $id): array
    {
        return ['ticket'=>$this->ticket($tenant,$id),'messages'=>$this->db->all('SELECT * FROM support_messages WHERE ticket_id=? ORDER BY id',[$id])];
    }
}
