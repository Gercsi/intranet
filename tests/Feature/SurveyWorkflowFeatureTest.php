<?php

declare(strict_types=1);

namespace Tests\Feature;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\I18n\Translator;
use Intranet\Core\Security\CsrfTokenManager;
use Intranet\Core\Security\Escaper;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Survey\Controllers\SurveyController;
use Intranet\Modules\Survey\Policies\SurveyPolicy;
use Intranet\Modules\Survey\Repositories\SurveyRepository;
use Intranet\Modules\Survey\Services\SurveyService;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ArraySessionStore;

final class SurveyWorkflowFeatureTest extends DatabaseTestCase
{
    public function testTargetingQuizScoringAnonymousPrivacyAndDuplicateRule(): void
    {
        $suffix=bin2hex(random_bytes(5));$manager=$this->user('survey-manager-'.$suffix);$target=$this->user('survey-target-'.$suffix);$outsider=$this->user('survey-outsider-'.$suffix);$this->role($manager,'survey_manager');$this->role($target,'intranet_user');$this->role($outsider,'intranet_user');
        $pdo=self::$connection->pdo();$pdo->prepare('INSERT INTO user_groups(code,name) VALUES(?,?)')->execute(['survey_'.$suffix,'Survey target']);$group=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO user_group_members(group_id,user_id) VALUES(?,?)')->execute([$group,$target]);
        $repo=new SurveyRepository(self::$connection);$managerService=$this->service($manager,$repo);$id=$managerService->save(['type'=>'quiz','title'=>'Biztonsági quiz','description'=>'Teszt','locale'=>'hu','discoverability'=>'listed','anonymous_allowed'=>1,'multiple_submissions_allowed'=>0,'is_company_wide'=>0,'include_descendants'=>0,'owner_organizational_unit_id'=>'','open_at'=>'','close_at'=>'','completion_message'=>'Kész','group_ids'=>[$group]]);
        $managerService->saveQuestion($id,['question_text'=>'Helyes betű?','question_type'=>'single_choice','options'=>"A\nB",'correct_answer'=>'A','points'=>5,'is_required'=>1,'sort_order'=>10]);$managerService->transition($id,'open');
        self::assertNotNull($repo->findEligible($id,$target));self::assertNull($repo->findEligible($id,$outsider));self::assertCount(1,$repo->hubForUser($target));
        $controller=$this->controller($target,$repo);$firstShow=$controller->show((new Request('GET','/surveys/'.$id))->withAttribute('route_vars',['id'=>(string)$id]));self::assertStringContainsString('id="survey-response-form"',$firstShow->body());
        $question=$repo->questions($id)[0];$result=$this->service($target,$repo)->submit($id,[(string)$question['id']=>'A'],true);self::assertSame(5.0,$result['score']);self::assertSame(100.0,$result['percentage']);
        $stored=$pdo->query('SELECT respondent_user_id,respondent_hash,is_anonymous FROM survey_responses WHERE id='.(int)$result['response_id'])->fetch();self::assertNull($stored['respondent_user_id']);self::assertNotEmpty($stored['respondent_hash']);self::assertSame(1,(int)$stored['is_anonymous']);
        $report=$managerService->report($id);self::assertSame(1,(int)$report['summary']['responses']);self::assertSame(100.0,(float)$report['summary']['median_percentage']);self::assertSame(100.0,(float)$report['questions'][0]['correct_rate']);
        $show=$controller->show((new Request('GET','/surveys/'.$id))->withAttribute('route_vars',['id'=>(string)$id]));self::assertSame(200,$show->status());self::assertStringContainsString('már kitöltötted',$show->body());self::assertStringNotContainsString('id="survey-response-form"',$show->body());
        try{$this->service($target,$repo)->submit($id,[(string)$question['id']=>'B'],false);self::fail('Duplicate submission succeeded.');}catch(RuntimeException){self::assertTrue(true);}self::assertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM survey_responses WHERE survey_id='.(int)$id)->fetchColumn());

        $repeat=$managerService->save(['type'=>'survey','title'=>'Ismételhető kérdőív','description'=>'Teszt','locale'=>'hu','discoverability'=>'listed','anonymous_allowed'=>0,'multiple_submissions_allowed'=>1,'is_company_wide'=>0,'include_descendants'=>0,'owner_organizational_unit_id'=>'','open_at'=>'','close_at'=>'','completion_message'=>'Kész','group_ids'=>[$group]]);$managerService->saveQuestion($repeat,['question_text'=>'Vélemény','question_type'=>'short_text','points'=>0,'is_required'=>1,'sort_order'=>10]);$managerService->transition($repeat,'open');$repeatQuestion=$repo->questions($repeat)[0];$targetService=$this->service($target,$repo);$targetService->submit($repeat,[(string)$repeatQuestion['id']=>'Első'],false);$targetService->submit($repeat,[(string)$repeatQuestion['id']=>'Második'],false);self::assertSame(2,(int)$pdo->query('SELECT COUNT(*) FROM survey_responses WHERE survey_id='.(int)$repeat)->fetchColumn());
    }
    public function testQuestionMarkupDoesNotExposeTechnicalAnswerNameAsLabel():void{$view=file_get_contents(dirname(__DIR__,2).'/resources/views/surveys/show.php')?:'';self::assertStringNotContainsString('Answers[',$view);self::assertStringContainsString('aria-labelledby',$view);self::assertStringContainsString('aria-hidden="true">*</span>',$view);self::assertStringContainsString("name=\"<?= \$e(\$name) ?>\"",$view);}
    private function service(int$user,SurveyRepository$repo):SurveyService{$auth=new AuthContext();$auth->setUser(new UserIdentity($user,'u'.$user,'User '.$user,'u'.$user.'@test.local','hu'));$policy=new SurveyPolicy(new Authorizer($auth,new PermissionGrantRepository(self::$connection)));return new SurveyService(self::$connection,$repo,$policy,$auth,new AuditLogger(self::$connection),'test-secret');}
    private function controller(int$user,SurveyRepository$repo):SurveyController{$auth=new AuthContext();$auth->setUser(new UserIdentity($user,'u'.$user,'User '.$user,'u'.$user.'@test.local','hu'));$session=new ArraySessionStore();$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));$views=new ViewRenderer(dirname(__DIR__,2).'/resources/views',new Escaper(),new Translator(dirname(__DIR__,2).'/resources/lang',$session),new UrlGenerator(''),new CsrfTokenManager($session),$auth,$authorizer);return new SurveyController($repo,$this->service($user,$repo),$auth,$views,new UrlGenerator(''));}
    private function user(string$name):int{$q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES(?,?,?,'hu','active')");$q->execute([$name,$name.'@test.local',$name]);return(int)self::$connection->pdo()->lastInsertId();}
    private function role(int$user,string$code):void{$q=self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type) SELECT ?,id,'global' FROM roles WHERE code=?");$q->execute([$user,$code]);}
}
