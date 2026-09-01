<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use Intranet\Core\Database\Connection;

final class MessageTemplateRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @return list<array<string,mixed>> */
    public function all(): array { return $this->connection->pdo()->query('SELECT * FROM message_templates ORDER BY flow_name,locale')->fetchAll(); }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array { $q=$this->connection->pdo()->prepare('SELECT * FROM message_templates WHERE id=?');$q->execute([$id]);return$q->fetch()?:null; }

    /** @return array<string,mixed>|null */
    public function activeFor(string $flow,string $locale): ?array
    {
        $q=$this->connection->pdo()->prepare("SELECT * FROM message_templates WHERE flow_name=? AND channel='email' AND locale=? AND is_active=1 LIMIT 1");
        $q->execute([$flow,$locale]);$row=$q->fetch();
        if(!$row&&$locale!=='hu'){$q->execute([$flow,'hu']);$row=$q->fetch();}
        return$row?:null;
    }

    /** @param array<string,mixed> $data */
    public function save(array $data,int $actor): int
    {
        $params=[
            'flow'=>trim((string)$data['flow_name']),'trigger'=>trim((string)$data['trigger_event']),'locale'=>(string)$data['locale'],
            'subject'=>(string)$data['subject_template'],'html'=>(string)$data['html_template'],'text'=>(string)$data['text_template'],
            'description'=>trim((string)($data['description']??''))?:null,'allowed'=>json_encode(array_values($data['allowed_variables']),JSON_THROW_ON_ERROR),
            'active'=>(int)!empty($data['is_active']),'actor'=>$actor,
        ];
        if(!empty($data['id'])){$params['id']=(int)$data['id'];$q=$this->connection->pdo()->prepare('UPDATE message_templates SET flow_name=:flow,trigger_event=:trigger,locale=:locale,subject_template=:subject,html_template=:html,text_template=:text,description=:description,allowed_variables=:allowed,is_active=:active,updated_by=:actor WHERE id=:id');$q->execute($params);return$params['id'];}
        $q=$this->connection->pdo()->prepare("INSERT INTO message_templates(flow_name,trigger_event,channel,locale,subject_template,html_template,text_template,description,allowed_variables,is_active,created_by,updated_by) VALUES(:flow,:trigger,'email',:locale,:subject,:html,:text,:description,:allowed,:active,:actor,:actor)");$q->execute($params);return(int)$this->connection->pdo()->lastInsertId();
    }
}
