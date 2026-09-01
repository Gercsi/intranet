<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Repositories;

use Intranet\Core\Database\Connection;

final class NewsEngagementRepository
{
    public function __construct(private readonly Connection$db){}
    /** @return list<array<string,mixed>> */ public function comments(int$news):array{$q=$this->db->pdo()->prepare("SELECT c.*,u.display_name FROM news_comments c INNER JOIN users u ON u.id=c.user_id WHERE c.news_id=? AND c.status='visible' ORDER BY c.created_at,c.id");$q->execute([$news]);return$q->fetchAll();}
    public function addComment(int$news,int$user,string$body):int{$q=$this->db->pdo()->prepare("INSERT INTO news_comments(news_id,user_id,body,status) VALUES(?, ?, ?, 'visible')");$q->execute([$news,$user,$body]);return(int)$this->db->pdo()->lastInsertId();}
    public function moderate(int$id,int$user,string$status):?int{$q=$this->db->pdo()->prepare("SELECT news_id FROM news_comments WHERE id=?");$q->execute([$id]);$news=$q->fetchColumn();if($news===false)return null;$this->db->pdo()->prepare("UPDATE news_comments SET status=?,moderated_by=?,moderated_at=UTC_TIMESTAMP(6) WHERE id=?")->execute([$status,$user,$id]);return(int)$news;}
    /** @return list<array<string,mixed>> */ public function reactionTypes(bool$activeOnly=true):array{return$this->db->pdo()->query('SELECT rt.*,(SELECT COUNT(*) FROM news_reactions nr WHERE nr.reaction_type_id=rt.id) usage_count FROM reaction_types rt'.($activeOnly?' WHERE rt.is_active=1':'').' ORDER BY rt.sort_order,rt.id')->fetchAll();}
    /** @return list<array<string,mixed>> */ public function reactionCounts(int$news):array{$q=$this->db->pdo()->prepare('SELECT rt.id,rt.code,rt.display_icon,rt.label,COUNT(nr.user_id) count FROM reaction_types rt LEFT JOIN news_reactions nr ON nr.reaction_type_id=rt.id AND nr.news_id=? WHERE rt.is_active=1 GROUP BY rt.id,rt.code,rt.display_icon,rt.label,rt.sort_order ORDER BY rt.sort_order,rt.id');$q->execute([$news]);return$q->fetchAll();}
    public function currentReaction(int$news,int$user):?int{$q=$this->db->pdo()->prepare('SELECT reaction_type_id FROM news_reactions WHERE news_id=? AND user_id=?');$q->execute([$news,$user]);$id=$q->fetchColumn();return$id===false?null:(int)$id;}
    public function react(int$news,int$user,int$type):void{$q=$this->db->pdo()->prepare('INSERT INTO news_reactions(news_id,user_id,reaction_type_id) SELECT ?,?,id FROM reaction_types WHERE id=? AND is_active=1 ON DUPLICATE KEY UPDATE reaction_type_id=VALUES(reaction_type_id),updated_at=UTC_TIMESTAMP(6)');$q->execute([$news,$user,$type]);if($q->rowCount()===0)throw new \RuntimeException('Érvénytelen reakció.');}
    public function removeReaction(int$news,int$user):void{$this->db->pdo()->prepare('DELETE FROM news_reactions WHERE news_id=? AND user_id=?')->execute([$news,$user]);}
    public function saveType(array$d):int{$id=(int)($d['id']??0);$p=['code'=>preg_replace('/[^a-z0-9_]/','',strtolower((string)$d['code'])),'icon'=>mb_substr(trim((string)$d['display_icon']),0,32),'label'=>mb_substr(trim((string)$d['label']),0,100),'active'=>(int)!empty($d['is_active']),'sort'=>max(0,(int)$d['sort_order'])];if($p['code']===''||$p['icon']===''||$p['label']==='')throw new \RuntimeException('A reakció kódja, ikonja és neve kötelező.');if($id){$p['id']=$id;$this->db->pdo()->prepare('UPDATE reaction_types SET code=:code,display_icon=:icon,label=:label,is_active=:active,sort_order=:sort WHERE id=:id')->execute($p);return$id;}if((int)$this->db->pdo()->query('SELECT COUNT(*) FROM reaction_types')->fetchColumn()>=20)throw new \RuntimeException('Legfeljebb 20 reakciótípus hozható létre.');$this->db->pdo()->prepare('INSERT INTO reaction_types(code,display_icon,label,is_active,sort_order) VALUES(:code,:icon,:label,:active,:sort)')->execute($p);return(int)$this->db->pdo()->lastInsertId();}
}
