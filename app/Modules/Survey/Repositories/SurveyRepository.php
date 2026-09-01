<?php

declare(strict_types=1);

namespace Intranet\Modules\Survey\Repositories;

use Intranet\Core\Database\Connection;
use PDO;
use RuntimeException;

final class SurveyRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @return list<array<string,mixed>> */
    public function adminList(?int $userId=null): array
    {
        $sql='SELECT s.*,u.display_name creator_name,ou.name owner_name,(SELECT COUNT(*) FROM survey_questions q WHERE q.survey_id=s.id) question_count,(SELECT COUNT(*) FROM survey_responses r WHERE r.survey_id=s.id) response_count FROM surveys s INNER JOIN users u ON u.id=s.creator_user_id LEFT JOIN organizational_units ou ON ou.id=s.owner_organizational_unit_id';
        $params=[];
        if($userId!==null){$sql.=" WHERE s.creator_user_id=:uid OR EXISTS(SELECT 1 FROM user_role_assignments ura INNER JOIN role_permissions rp ON rp.role_id=ura.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE ura.user_id=:uid2 AND p.code IN('survey.edit','survey.publish','survey.view_results','survey.link_news') AND (ura.scope_type='global' OR ura.scope_organizational_unit_id=s.owner_organizational_unit_id))";$params=['uid'=>$userId,'uid2'=>$userId];}
        $sql.=' ORDER BY s.updated_at DESC,s.id DESC';$q=$this->connection->pdo()->prepare($sql);$q->execute($params);return $q->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function hubForUser(int $userId): array
    {
        $q=$this->connection->pdo()->prepare($this->visibleSql(false)." AND s.discoverability='listed' ORDER BY COALESCE(s.open_at,s.created_at) DESC");$q->execute($this->visibilityParams($userId));return $q->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findEligible(int $id,int $userId): ?array
    {
        $q=$this->connection->pdo()->prepare($this->visibleSql().' AND s.id=:id LIMIT 1');$q->execute($this->visibilityParams($userId)+['id'=>$id]);$row=$q->fetch();return is_array($row)?$row:null;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array {$q=$this->connection->pdo()->prepare('SELECT s.*,ou.name owner_name FROM surveys s LEFT JOIN organizational_units ou ON ou.id=s.owner_organizational_unit_id WHERE s.id=:id');$q->execute(['id'=>$id]);$r=$q->fetch();return is_array($r)?$r:null;}
    /** @return array<string,mixed>|null */ public function completedSubmission(int$id,int$userId,string$hash):?array{$q=$this->connection->pdo()->prepare('SELECT id,score,max_score,percentage,submitted_at FROM survey_responses WHERE survey_id=:survey AND (respondent_user_id=:user OR respondent_hash=:hash) ORDER BY submitted_at DESC,id DESC LIMIT 1');$q->execute(['survey'=>$id,'user'=>$userId,'hash'=>$hash]);$row=$q->fetch();return is_array($row)?$row:null;}
    /** @return list<array<string,mixed>> */
    public function questions(int $id): array {$q=$this->connection->pdo()->prepare('SELECT * FROM survey_questions WHERE survey_id=:id ORDER BY sort_order,id');$q->execute(['id'=>$id]);return $q->fetchAll();}

    /** @param array<string,mixed> $data */
    public function save(array $data,int $creatorId): int
    {
        $params=['owner'=>$data['owner_organizational_unit_id']?:null,'type'=>$data['type'],'title'=>trim((string)$data['title']),'description'=>trim((string)$data['description']),'locale'=>$data['locale'],'discoverability'=>$data['discoverability'],'anonymous'=>!empty($data['anonymous_allowed'])?1:0,'multiple'=>!empty($data['multiple_submissions_allowed'])?1:0,'show_results'=>!empty($data['show_results_after_submit'])?1:0,'recurrence'=>trim((string)($data['recurrence_key']??''))?:null,'company'=>!empty($data['is_company_wide'])?1:0,'descendants'=>!empty($data['include_descendants'])?1:0,'open_at'=>$data['open_at']?:null,'close_at'=>$data['close_at']?:null,'completion'=>trim((string)$data['completion_message'])];
        if($params['title']===''||!in_array($params['type'],['survey','quiz','poll','pulse'],true)||!in_array($params['locale'],['hu','en'],true))throw new RuntimeException('Érvénytelen kérdőív adatok.');
        $id=(int)($data['id']??0);
        if($id>0){$params+=['id'=>$id,'version'=>(int)($data['version']??0)];$q=$this->connection->pdo()->prepare('UPDATE surveys SET owner_organizational_unit_id=:owner,type=:type,title=:title,description=:description,locale=:locale,discoverability=:discoverability,anonymous_allowed=:anonymous,multiple_submissions_allowed=:multiple,show_results_after_submit=:show_results,recurrence_key=:recurrence,is_company_wide=:company,include_descendants=:descendants,open_at=:open_at,close_at=:close_at,completion_message=:completion,version=version+1,updated_at=UTC_TIMESTAMP(6) WHERE id=:id AND version=:version');$q->execute($params);if($q->rowCount()!==1)throw new RuntimeException('A kérdőívet közben módosították.');return $id;}
        $params+=['creator'=>$creatorId];$q=$this->connection->pdo()->prepare("INSERT INTO surveys(owner_organizational_unit_id,creator_user_id,type,title,description,locale,status,discoverability,anonymous_allowed,multiple_submissions_allowed,show_results_after_submit,recurrence_key,is_company_wide,include_descendants,open_at,close_at,completion_message,created_at,updated_at) VALUES(:owner,:creator,:type,:title,:description,:locale,'draft',:discoverability,:anonymous,:multiple,:show_results,:recurrence,:company,:descendants,:open_at,:close_at,:completion,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))");$q->execute($params);return(int)$this->connection->pdo()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function saveQuestion(int $surveyId,array $data): int
    {
        $type=(string)($data['question_type']??'');$allowed=['single_choice','multiple_choice','short_text','long_text','number','rating_5','rating_10','yes_no','date'];if(!in_array($type,$allowed,true)||trim((string)($data['question_text']??''))==='')throw new RuntimeException('Érvénytelen kérdés.');
        $options=$this->jsonList((string)($data['options']??''));$correct=$this->jsonList((string)($data['correct_answer']??''));$id=(int)($data['question_id']??0);$params=['survey'=>$surveyId,'text'=>trim((string)$data['question_text']),'help'=>trim((string)($data['help_text']??''))?:null,'type'=>$type,'required'=>!empty($data['is_required'])?1:0,'sort'=>(int)($data['sort_order']??0),'options'=>$options===[]?null:json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'correct'=>$correct===[]?null:json_encode($correct,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'points'=>max(0,(float)($data['points']??0))];
        if($id){$params['id']=$id;$q=$this->connection->pdo()->prepare('UPDATE survey_questions SET question_text=:text,help_text=:help,question_type=:type,is_required=:required,sort_order=:sort,options_json=:options,correct_answer_json=:correct,points=:points WHERE id=:id AND survey_id=:survey');$q->execute($params);return$id;}
        $q=$this->connection->pdo()->prepare('INSERT INTO survey_questions(survey_id,question_text,help_text,question_type,is_required,sort_order,options_json,correct_answer_json,points) VALUES(:survey,:text,:help,:type,:required,:sort,:options,:correct,:points)');$q->execute($params);return(int)$this->connection->pdo()->lastInsertId();
    }

    /** @param array<string,list<int>> $targets */
    public function replaceTargets(int $surveyId,array $targets): void
    {
        $pdo=$this->connection->pdo();foreach(['organizational_units','groups','roles','users'] as $kind){$table='survey_target_'.$kind;$pdo->prepare("DELETE FROM {$table} WHERE survey_id=?")->execute([$surveyId]);$column=rtrim($kind,'s').'_id';if($kind==='organizational_units')$column='organizational_unit_id';foreach(array_unique(array_filter(array_map('intval',$targets[$kind]??[]))) as $id){$pdo->prepare("INSERT INTO {$table}(survey_id,{$column}) VALUES(?,?)")->execute([$surveyId,$id]);}}
    }

    /** @return array<string,list<int>> */
    public function targets(int $id): array {$out=[];foreach(['organizational_units','groups','roles','users'] as$kind){$column=$kind==='organizational_units'?'organizational_unit_id':rtrim($kind,'s').'_id';$q=$this->connection->pdo()->prepare("SELECT {$column} FROM survey_target_{$kind} WHERE survey_id=?");$q->execute([$id]);$out[$kind]=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));}return$out;}
    public function transition(int $id,string $status): void {if(!in_array($status,['open','closed','archived'],true))throw new RuntimeException('Invalid status.');$this->connection->pdo()->prepare('UPDATE surveys SET status=:status,version=version+1,updated_at=UTC_TIMESTAMP(6) WHERE id=:id')->execute(compact('status','id'));}
    public function deleteQuestion(int$surveyId,int$questionId):void{$this->connection->pdo()->prepare('DELETE FROM survey_questions WHERE survey_id=? AND id=?')->execute([$surveyId,$questionId]);}
    public function targetCount(int$id):int
    {
        $q=$this->connection->pdo()->prepare("SELECT COUNT(DISTINCT u.id) FROM surveys s CROSS JOIN users u WHERE s.id=:survey AND u.status='active' AND (s.is_company_wide=1 OR EXISTS(SELECT 1 FROM survey_target_users t WHERE t.survey_id=s.id AND t.user_id=u.id) OR EXISTS(SELECT 1 FROM survey_target_groups t INNER JOIN user_group_members gm ON gm.group_id=t.group_id WHERE t.survey_id=s.id AND gm.user_id=u.id) OR EXISTS(SELECT 1 FROM survey_target_roles t INNER JOIN user_role_assignments ura ON ura.role_id=t.role_id WHERE t.survey_id=s.id AND ura.user_id=u.id) OR EXISTS(SELECT 1 FROM survey_target_organizational_units t INNER JOIN user_organizational_units uou ON uou.user_id=u.id WHERE t.survey_id=s.id AND (uou.organizational_unit_id=t.organizational_unit_id OR (s.include_descendants=1 AND EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=t.organizational_unit_id AND c.descendant_id=uou.organizational_unit_id)))))");$q->execute(['survey'=>$id]);return(int)$q->fetchColumn();
    }
    public function duplicate(int $id,int $creatorId): int {$s=$this->find($id)??throw new RuntimeException('Not found');$s['id']=0;$s['title'].=' (másolat)';$new=$this->save($s,$creatorId);foreach($this->questions($id) as$q){$q['question_id']=0;$q['options']=implode("\n",json_decode((string)($q['options_json']??'[]'),true)?:[]);$q['correct_answer']=implode("\n",json_decode((string)($q['correct_answer_json']??'[]'),true)?:[]);$this->saveQuestion($new,$q);}$this->replaceTargets($new,$this->targets($id));return$new;}

    /** @return list<array<string,mixed>> */
    public function linkedForNews(int $newsId,int $userId): array {$q=$this->connection->pdo()->prepare($this->visibleSql().' AND EXISTS(SELECT 1 FROM news_surveys ns WHERE ns.survey_id=s.id AND ns.news_id=:news)');$q->execute($this->visibilityParams($userId)+['news'=>$newsId]);return$q->fetchAll();}
    /** @param list<int> $surveyIds */
    public function linkNews(int $newsId,array $surveyIds): void {$pdo=$this->connection->pdo();$pdo->prepare('DELETE FROM news_surveys WHERE news_id=?')->execute([$newsId]);foreach(array_unique(array_filter(array_map('intval',$surveyIds)))as$id)$pdo->prepare('INSERT INTO news_surveys(news_id,survey_id) VALUES(?,?)')->execute([$newsId,$id]);}
    /** @return list<int> */ public function linkedIds(int$newsId):array{$q=$this->connection->pdo()->prepare('SELECT survey_id FROM news_surveys WHERE news_id=?');$q->execute([$newsId]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));}

    /** @return list<string> */
    private function jsonList(string $value): array {$value=trim($value);if($value==='')return[];if(str_starts_with($value,'[')){try{$v=json_decode($value,true,512,JSON_THROW_ON_ERROR);return is_array($v)?array_values(array_map('strval',$v)):[];}catch(\Throwable){}}return array_values(array_filter(array_map('trim',preg_split('/\R/',$value)?:[]),fn($v)=>$v!==''));}
    private function visibleSql(bool $availableOnly=true): string
    {
        $availability=$availableOnly?"s.status='open' AND (s.open_at IS NULL OR s.open_at<=UTC_TIMESTAMP(6)) AND (s.close_at IS NULL OR s.close_at>UTC_TIMESTAMP(6))":"s.status IN ('open','closed') AND (s.open_at IS NULL OR s.open_at<=UTC_TIMESTAMP(6))";
        return "SELECT s.*,ou.name owner_name,(s.status='closed' OR (s.close_at IS NOT NULL AND s.close_at<=UTC_TIMESTAMP(6))) is_expired,EXISTS(SELECT 1 FROM survey_responses own_response WHERE own_response.survey_id=s.id AND own_response.respondent_user_id=:uid_completed) completed_by_user FROM surveys s LEFT JOIN organizational_units ou ON ou.id=s.owner_organizational_unit_id WHERE {$availability} AND (s.is_company_wide=1 OR EXISTS(SELECT 1 FROM survey_target_users t WHERE t.survey_id=s.id AND t.user_id=:uid_user) OR EXISTS(SELECT 1 FROM survey_target_groups t INNER JOIN user_group_members gm ON gm.group_id=t.group_id WHERE t.survey_id=s.id AND gm.user_id=:uid_group) OR EXISTS(SELECT 1 FROM survey_target_roles t INNER JOIN user_role_assignments ura ON ura.role_id=t.role_id WHERE t.survey_id=s.id AND ura.user_id=:uid_role) OR EXISTS(SELECT 1 FROM survey_target_organizational_units t INNER JOIN user_organizational_units uou ON uou.user_id=:uid_org WHERE t.survey_id=s.id AND (uou.organizational_unit_id=t.organizational_unit_id OR (s.include_descendants=1 AND EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=t.organizational_unit_id AND c.descendant_id=uou.organizational_unit_id)))))";
    }
    /** @return array<string,int> */ private function visibilityParams(int$uid):array{return['uid_completed'=>$uid,'uid_user'=>$uid,'uid_group'=>$uid,'uid_role'=>$uid,'uid_org'=>$uid];}
}
