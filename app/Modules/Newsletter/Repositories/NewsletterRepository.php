<?php

declare(strict_types=1);

namespace Intranet\Modules\Newsletter\Repositories;

use Intranet\Core\Database\Connection;

final class NewsletterRepository
{
    public function __construct(private readonly Connection$db){}
    /** @return list<array<string,mixed>> */ public function all():array{return$this->db->pdo()->query('SELECT n.*,u.display_name creator_name,(SELECT COUNT(*) FROM newsletter_runs r WHERE r.newsletter_id=n.id) run_count FROM newsletters n INNER JOIN users u ON u.id=n.creator_user_id ORDER BY n.updated_at DESC')->fetchAll();}
    /** @return array<string,mixed>|null */ public function find(int$id):?array{$q=$this->db->pdo()->prepare('SELECT * FROM newsletters WHERE id=?');$q->execute([$id]);return$q->fetch()?:null;}
    /** @param array<string,mixed>$d */ public function save(array$d,int$actor):int
    {
        $p=['owner'=>$d['owner_organizational_unit_id']?:null,'title'=>trim((string)$d['title']),'locale'=>$d['locale'],'mode'=>$d['mode'],'digest'=>$d['digest_mode'],'strategy'=>$d['selection_strategy'],'top'=>(int)$d['top_n'],'weights'=>json_encode($d['ranking_weights'],JSON_THROW_ON_ERROR),'blocks'=>json_encode($d['blocks'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'design'=>json_encode($d['design_settings'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'status'=>$d['status'],'company'=>(int)$d['is_company_wide'],'desc'=>(int)$d['include_descendants']];
        if(!empty($d['id'])){$p['id']=(int)$d['id'];$q=$this->db->pdo()->prepare('UPDATE newsletters SET owner_organizational_unit_id=:owner,title=:title,locale=:locale,mode=:mode,digest_mode=:digest,selection_strategy=:strategy,top_n=:top,ranking_weights=:weights,blocks=:blocks,design_settings=:design,status=:status,is_company_wide=:company,include_descendants=:desc WHERE id=:id');$q->execute($p);return$p['id'];}
        $p['actor']=$actor;$q=$this->db->pdo()->prepare('INSERT INTO newsletters(owner_organizational_unit_id,creator_user_id,title,locale,mode,digest_mode,selection_strategy,top_n,ranking_weights,blocks,design_settings,status,is_company_wide,include_descendants) VALUES(:owner,:actor,:title,:locale,:mode,:digest,:strategy,:top,:weights,:blocks,:design,:status,:company,:desc)');$q->execute($p);return(int)$this->db->pdo()->lastInsertId();
    }
    /** @param array<string,list<int>>$targets */ public function replaceTargets(int$id,array$targets,bool$desc):void{$pdo=$this->db->pdo();foreach(['newsletter_target_organizational_units','newsletter_target_groups','newsletter_target_roles','newsletter_target_users']as$t)$pdo->prepare("DELETE FROM {$t} WHERE newsletter_id=?")->execute([$id]);foreach(['groups'=>'group_id','roles'=>'role_id','users'=>'user_id']as$k=>$column){$q=$pdo->prepare("INSERT INTO newsletter_target_{$k}(newsletter_id,{$column}) VALUES(?,?)");foreach($targets[$k]??[]as$v)$q->execute([$id,$v]);}$q=$pdo->prepare('INSERT INTO newsletter_target_organizational_units(newsletter_id,organizational_unit_id,include_descendants) VALUES(?,?,?)');foreach($targets['organizational_units']??[]as$v)$q->execute([$id,$v,(int)$desc]);}
    /** @return array<string,mixed> */ public function audience(int$id):array{$out=['organizational_units'=>[],'groups'=>[],'roles'=>[],'users'=>[]];foreach(['organizational_units'=>'organizational_unit_id','groups'=>'group_id','roles'=>'role_id','users'=>'user_id']as$k=>$c){$q=$this->db->pdo()->prepare("SELECT {$c} FROM newsletter_target_{$k} WHERE newsletter_id=?");$q->execute([$id]);$out[$k]=array_map('intval',$q->fetchAll(\PDO::FETCH_COLUMN));}return$out;}
    /** @return list<int> */ public function manualNews(int$id):array{$q=$this->db->pdo()->prepare('SELECT news_id FROM newsletter_items WHERE newsletter_id=? AND is_hidden=0 ORDER BY sort_order,news_id');$q->execute([$id]);return array_map('intval',$q->fetchAll(\PDO::FETCH_COLUMN));}
    /** @param list<int>$news */ public function replaceItems(int$id,array$news):void{$this->db->pdo()->prepare('DELETE FROM newsletter_items WHERE newsletter_id=?')->execute([$id]);$q=$this->db->pdo()->prepare('INSERT INTO newsletter_items(newsletter_id,news_id,sort_order) VALUES(?,?,?)');foreach(array_values(array_unique($news))as$i=>$newsId)$q->execute([$id,$newsId,$i]);}
    /** @return list<array<string,mixed>> */ public function runs(int$id):array{$q=$this->db->pdo()->prepare('SELECT * FROM newsletter_runs WHERE newsletter_id=? ORDER BY id DESC');$q->execute([$id]);return$q->fetchAll();}
    /** @return list<array<string,mixed>> */ public function deliveries(int$run):array{$q=$this->db->pdo()->prepare('SELECT d.*,u.display_name,u.email,q.attempt_count,q.last_error,q.sent_at mail_sent_at FROM newsletter_deliveries d INNER JOIN users u ON u.id=d.recipient_user_id LEFT JOIN mail_queue q ON q.id=d.mail_queue_id WHERE d.run_id=? ORDER BY u.display_name');$q->execute([$run]);return$q->fetchAll();}
    /** @return list<array<string,mixed>> */ public function dueSchedules(int$limit=50):array{return$this->db->pdo()->query("SELECT s.*,n.status FROM newsletter_schedules s INNER JOIN newsletters n ON n.id=s.newsletter_id WHERE s.is_active=1 AND n.status='active' AND s.next_run_at<=UTC_TIMESTAMP(6) ORDER BY s.next_run_at LIMIT ".max(1,min(200,$limit)))->fetchAll();}
}
