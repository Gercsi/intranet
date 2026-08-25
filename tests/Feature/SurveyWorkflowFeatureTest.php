<?php

declare(strict_types=1);

namespace Tests\Feature;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Modules\Survey\Policies\SurveyPolicy;
use Intranet\Modules\Survey\Repositories\SurveyRepository;
use Intranet\Modules\Survey\Services\SurveyService;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

final class SurveyWorkflowFeatureTest extends DatabaseTestCase
{
    public function testTargetingQuizScoringAnonymousPrivacyAndDuplicateRule(): void
    {
        $suffix=bin2hex(random_bytes(5));$manager=$this->user('survey-manager-'.$suffix);$target=$this->user('survey-target-'.$suffix);$outsider=$this->user('survey-outsider-'.$suffix);$this->role($manager,'survey_manager');$this->role($target,'intranet_user');$this->role($outsider,'intranet_user');
        $pdo=self::$connection->pdo();$pdo->prepare('INSERT INTO user_groups(code,name) VALUES(?,?)')->execute(['survey_'.$suffix,'Survey target']);$group=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO user_group_members(group_id,user_id) VALUES(?,?)')->execute([$group,$target]);
        $repo=new SurveyRepository(self::$connection);$managerService=$this->service($manager,$repo);$id=$managerService->save(['type'=>'quiz','title'=>'Biztonsági quiz','description'=>'Teszt','locale'=>'hu','discoverability'=>'listed','anonymous_allowed'=>1,'multiple_submissions_allowed'=>0,'is_company_wide'=>0,'include_descendants'=>0,'owner_organizational_unit_id'=>'','open_at'=>'','close_at'=>'','completion_message'=>'Kész','group_ids'=>[$group]]);
        $managerService->saveQuestion($id,['question_text'=>'Helyes betű?','question_type'=>'single_choice','options'=>"A\nB",'correct_answer'=>'A','points'=>5,'is_required'=>1,'sort_order'=>10]);$managerService->transition($id,'open');
        self::assertNotNull($repo->findEligible($id,$target));self::assertNull($repo->findEligible($id,$outsider));self::assertCount(1,$repo->hubForUser($target));
        $question=$repo->questions($id)[0];$result=$this->service($target,$repo)->submit($id,[(string)$question['id']=>'A'],true);self::assertSame(5.0,$result['score']);self::assertSame(100.0,$result['percentage']);
        $stored=$pdo->query('SELECT respondent_user_id,respondent_hash,is_anonymous FROM survey_responses WHERE id='.(int)$result['response_id'])->fetch();self::assertNull($stored['respondent_user_id']);self::assertNotEmpty($stored['respondent_hash']);self::assertSame(1,(int)$stored['is_anonymous']);
        $report=$managerService->report($id);self::assertSame(1,(int)$report['summary']['responses']);self::assertSame(100.0,(float)$report['summary']['median_percentage']);self::assertSame(100.0,(float)$report['questions'][0]['correct_rate']);
        $this->expectException(RuntimeException::class);$this->service($target,$repo)->submit($id,[(string)$question['id']=>'B'],false);
    }
    private function service(int$user,SurveyRepository$repo):SurveyService{$auth=new AuthContext();$auth->setUser(new UserIdentity($user,'u'.$user,'User '.$user,'u'.$user.'@test.local','hu'));$policy=new SurveyPolicy(new Authorizer($auth,new PermissionGrantRepository(self::$connection)));return new SurveyService(self::$connection,$repo,$policy,$auth,new AuditLogger(self::$connection),'test-secret');}
    private function user(string$name):int{$q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES(?,?,?,'hu','active')");$q->execute([$name,$name.'@test.local',$name]);return(int)self::$connection->pdo()->lastInsertId();}
    private function role(int$user,string$code):void{$q=self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type) SELECT ?,id,'global' FROM roles WHERE code=?");$q->execute([$user,$code]);}
}
