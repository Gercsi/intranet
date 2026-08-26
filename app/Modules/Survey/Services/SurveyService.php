<?php

declare(strict_types=1);

namespace Intranet\Modules\Survey\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Database\Connection;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Modules\Survey\Policies\SurveyPolicy;
use Intranet\Modules\Survey\Repositories\SurveyRepository;
use RuntimeException;

final class SurveyService
{
    public function __construct(private readonly Connection $connection,private readonly SurveyRepository $surveys,private readonly SurveyPolicy $policy,private readonly AuthContext $auth,private readonly AuditLogger $audit,private readonly string $appKey,private readonly string $timezone='Europe/Budapest'){}

    /** @param array<string,mixed> $data */
    public function save(array $data): int
    {
        $actor=$this->actor();$owner=filter_var($data['owner_organizational_unit_id']??null,FILTER_VALIDATE_INT)?:null;$id=(int)($data['id']??0);$permission=$id?'survey.edit':'survey.create';if(!$this->policy->can($permission,$owner))throw new RuntimeException('403');
        $data['owner_organizational_unit_id']=$owner;
        foreach(['open_at','close_at']as$key)if(trim((string)($data[$key]??''))!=='')$data[$key]=BusinessDate::utcDateTime((string)$data[$key],$this->timezone);
        return $this->connection->transaction(function()use($data,$actor,$id){$saved=$this->surveys->save($data,$actor);$this->surveys->replaceTargets($saved,['organizational_units'=>$this->ids($data['organizational_unit_ids']??[]),'groups'=>$this->ids($data['group_ids']??[]),'roles'=>$this->ids($data['role_ids']??[]),'users'=>$this->ids($data['user_ids']??[])]);$this->audit->record($id?'survey.updated':'survey.created',$actor,'survey',(string)$saved,newValues:['title'=>$data['title']??'']);return$saved;});
    }
    /** @param array<string,mixed> $data */
    public function saveQuestion(int $surveyId,array $data): int {$survey=$this->requireManaged($surveyId,'survey.manage_questions');$id=$this->surveys->saveQuestion($surveyId,$data);$this->audit->record('survey.question_saved',$this->actor(),'survey_question',(string)$id,metadata:['survey_id'=>$surveyId]);return$id;}
    public function deleteQuestion(int$surveyId,int$questionId):void{$this->requireManaged($surveyId,'survey.manage_questions');$this->surveys->deleteQuestion($surveyId,$questionId);$this->audit->record('survey.question_deleted',$this->actor(),'survey_question',(string)$questionId,metadata:['survey_id'=>$surveyId]);}
    public function transition(int $id,string $status): void {$permission=match($status){'open'=>'survey.publish','closed'=>'survey.close','archived'=>'survey.archive',default=>throw new RuntimeException('Invalid status')};$this->requireManaged($id,$permission);if($status==='open'&&$this->surveys->questions($id)===[])throw new RuntimeException('Legalább egy kérdés szükséges.');$this->surveys->transition($id,$status);$this->audit->record('survey.'.$status,$this->actor(),'survey',(string)$id);}
    public function duplicate(int $id): int {$this->requireManaged($id,'survey.edit');$new=$this->surveys->duplicate($id,$this->actor());$this->audit->record('survey.duplicated',$this->actor(),'survey',(string)$new,metadata:['source'=>$id]);return$new;}

    /** @return array<string,mixed>|null */
    public function completedSubmission(int $surveyId): ?array
    {
        $userId=$this->actor();
        return $this->surveys->completedSubmission($surveyId,$userId,hash_hmac('sha256',$surveyId.':'.$userId,$this->appKey));
    }

    /** @param array<string,mixed> $answers */
    public function submit(int $surveyId,array $answers,bool $anonymous): array
    {
        $userId=$this->actor();if(!$this->policy->can('survey.view'))throw new RuntimeException('403');$survey=$this->surveys->findEligible($surveyId,$userId)??throw new RuntimeException('A kérdőív nem érhető el.');if($anonymous&&!$survey['anonymous_allowed'])throw new RuntimeException('Anonim kitöltés nem engedélyezett.');
        $hash=hash_hmac('sha256',$surveyId.':'.$userId,$this->appKey);$pdo=$this->connection->pdo();if(!(bool)$survey['multiple_submissions_allowed']){$q=$pdo->prepare('SELECT 1 FROM survey_responses WHERE survey_id=:survey AND (respondent_user_id=:user OR respondent_hash=:hash) LIMIT 1');$q->execute(['survey'=>$surveyId,'user'=>$userId,'hash'=>$hash]);if($q->fetchColumn())throw new RuntimeException('Ezt a kérdőívet már kitöltötte.');}
        $questions=$this->surveys->questions($surveyId);$validated=[];$score=0.0;$max=0.0;foreach($questions as$q){$raw=$answers[(string)$q['id']]??null;$value=$this->validateAnswer($q,$raw);$correct=null;$awarded=null;if($survey['type']==='quiz'){$correctValues=json_decode((string)($q['correct_answer_json']??'null'),true);$max+=(float)$q['points'];if(is_array($correctValues)&&$correctValues!==[]){$actual=is_array($value)?$value:[$value];sort($actual);sort($correctValues);$correct=$actual===$correctValues;$awarded=$correct?(float)$q['points']:0.0;$score+=$awarded;}}$validated[]=['question'=>(int)$q['id'],'value'=>$value,'correct'=>$correct,'points'=>$awarded];}
        $responseId=$this->connection->transaction(function()use($pdo,$surveyId,$userId,$anonymous,$hash,$score,$max,$validated){$q=$pdo->prepare('INSERT INTO survey_responses(survey_id,respondent_user_id,respondent_hash,is_anonymous,score,max_score,percentage,submitted_at) VALUES(:survey,:user,:hash,:anonymous,:score,:max,:percentage,UTC_TIMESTAMP(6))');$q->execute(['survey'=>$surveyId,'user'=>$anonymous?null:$userId,'hash'=>$anonymous?$hash:null,'anonymous'=>$anonymous?1:0,'score'=>$max>0?$score:null,'max'=>$max>0?$max:null,'percentage'=>$max>0?round($score/$max*100,2):null]);$id=(int)$pdo->lastInsertId();$a=$pdo->prepare('INSERT INTO survey_answers(response_id,question_id,answer_json,is_correct,points_awarded) VALUES(:response,:question,:answer,:correct,:points)');foreach($validated as$v)$a->execute(['response'=>$id,'question'=>$v['question'],'answer'=>json_encode($v['value'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'correct'=>$v['correct']===null?null:($v['correct']?1:0),'points'=>$v['points']]);return$id;});$this->audit->record('survey.submitted',$anonymous?null:$userId,'survey',(string)$surveyId,metadata:['response_id'=>$responseId,'anonymous'=>$anonymous]);return['response_id'=>$responseId,'score'=>$max>0?$score:null,'max_score'=>$max>0?$max:null,'percentage'=>$max>0?round($score/$max*100,2):null,'message'=>$survey['completion_message']];
    }

    /** @return array<string,mixed> */
    public function report(int $id): array {$this->requireManaged($id,'survey.view_results');$pdo=$this->connection->pdo();$q=$pdo->prepare('SELECT COUNT(*) responses,SUM(is_anonymous) anonymous_count,AVG(percentage) average_percentage FROM survey_responses WHERE survey_id=?');$q->execute([$id]);$summary=$q->fetch();$scores=$pdo->prepare('SELECT percentage FROM survey_responses WHERE survey_id=? AND percentage IS NOT NULL ORDER BY percentage');$scores->execute([$id]);$values=array_map('floatval',$scores->fetchAll(\PDO::FETCH_COLUMN));$summary['median_percentage']=$values===[]?null:($values[(int)floor((count($values)-1)/2)]+$values[(int)ceil((count($values)-1)/2)])/2;$summary['target_count']=$this->surveys->targetCount($id);$summary['completion_rate']=$summary['target_count']>0?round((int)$summary['responses']/$summary['target_count']*100,2):null;$q=$pdo->prepare('SELECT q.id,q.question_text,q.question_type,a.answer_json,a.is_correct FROM survey_questions q LEFT JOIN survey_answers a ON a.question_id=q.id WHERE q.survey_id=? ORDER BY q.sort_order,q.id,a.id');$q->execute([$id]);$details=[];foreach($q->fetchAll()as$row){$qid=(int)$row['id'];$details[$qid]??=['id'=>$qid,'question_text'=>$row['question_text'],'question_type'=>$row['question_type'],'answer_count'=>0,'distribution'=>[],'text_answers'=>[],'average'=>null,'correct_rate'=>null,'_numbers'=>[],'_correct'=>[]];if($row['answer_json']===null)continue;$value=json_decode($row['answer_json'],true);$details[$qid]['answer_count']++;if(in_array($row['question_type'],['short_text','long_text'],true))$details[$qid]['text_answers'][]=(string)$value;elseif(is_numeric($value))$details[$qid]['_numbers'][]=(float)$value;else foreach(is_array($value)?$value:[$value]as$v)$details[$qid]['distribution'][(string)$v]=($details[$qid]['distribution'][(string)$v]??0)+1;if($row['is_correct']!==null)$details[$qid]['_correct'][]=(int)$row['is_correct'];}foreach($details as&$d){if($d['_numbers']!==[])$d['average']=round(array_sum($d['_numbers'])/count($d['_numbers']),2);if($d['_correct']!==[])$d['correct_rate']=round(array_sum($d['_correct'])/count($d['_correct'])*100,2);unset($d['_numbers'],$d['_correct']);}return['summary'=>$summary,'questions'=>array_values($details)];}
    /** @return array<string,mixed> */ private function requireManaged(int$id,string$permission):array{$s=$this->surveys->find($id)??throw new RuntimeException('Not found');if(!$this->policy->can($permission,$s['owner_organizational_unit_id']===null?null:(int)$s['owner_organizational_unit_id']))throw new RuntimeException('403');return$s;}
    private function actor():int{return$this->auth->id()??throw new RuntimeException('Authentication required');}
    /** @return list<int> */ private function ids(mixed$v):array{return is_array($v)?array_values(array_unique(array_filter(array_map('intval',$v)))):[];}
    private function validateAnswer(array$q,mixed$raw):mixed{$required=(bool)$q['is_required'];$type=$q['question_type'];if(($raw===null||$raw===''||$raw===[])&&$required)throw new RuntimeException('Kötelező kérdés: '.$q['question_text']);if($raw===null||$raw===''||$raw===[])return null;$options=json_decode((string)($q['options_json']??'null'),true)?:[];if($type==='multiple_choice'){$raw=is_array($raw)?array_values(array_unique(array_map('strval',$raw))):[];if(array_diff($raw,$options)!==[])throw new RuntimeException('Érvénytelen válasz.');return$raw;}if($type==='single_choice'&&!in_array((string)$raw,$options,true))throw new RuntimeException('Érvénytelen válasz.');if($type==='number'&&!is_numeric($raw))throw new RuntimeException('Szám szükséges.');if($type==='rating_5'&&(!is_numeric($raw)||(int)$raw<1||(int)$raw>5))throw new RuntimeException('1–5 közötti érték szükséges.');if($type==='rating_10'&&(!is_numeric($raw)||(int)$raw<1||(int)$raw>10))throw new RuntimeException('1–10 közötti érték szükséges.');if($type==='yes_no'&&!in_array((string)$raw,['yes','no'],true))throw new RuntimeException('Érvénytelen válasz.');if($type==='date'&&preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$raw)!==1)throw new RuntimeException('Érvénytelen dátum.');return is_string($raw)?trim($raw):$raw;}
}
