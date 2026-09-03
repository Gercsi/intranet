<?php

declare(strict_types=1);

namespace Tests\Feature;

use Intranet\Core\Assessment\AnswerEvaluator;
use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Audience\AudienceResolver;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Mail\MailQueueRepository;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Intranet\Modules\Training\Policies\TrainingPolicy;
use Intranet\Modules\Training\Repositories\TrainingRepository;
use Intranet\Modules\Training\Services\TrainingMaintenanceService;
use Intranet\Modules\Training\Services\TrainingNotificationService;
use Intranet\Modules\Training\Services\TrainingService;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

final class TrainingWorkflowFeatureTest extends DatabaseTestCase
{
    private string $suffix;
    private int $organization;
    private int $administrator;
    private int $learner;
    private int $systemAdmin;

    protected function setUp(): void
    {
        parent::setUp();$this->suffix=bin2hex(random_bytes(5));$pdo=self::$connection->pdo();
        $pdo->prepare("INSERT INTO organizational_units(code,name,type) VALUES (?,?,'department')")->execute(['training_'.$this->suffix,'Training '.$this->suffix]);$this->organization=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,0)')->execute([$this->organization,$this->organization]);
        $this->administrator=$this->user('training-admin');$this->learner=$this->user('training-learner');$this->systemAdmin=$this->user('training-system');
        foreach([$this->administrator,$this->learner,$this->systemAdmin] as $user)$pdo->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary) VALUES (?,?,1)')->execute([$user,$this->organization]);
        $this->assign($this->administrator,'training_administrator',$this->organization);$this->assign($this->learner,'intranet_user');$this->assign($this->systemAdmin,'system_admin');
    }

    public function testCompleteCourseExamCertificateAndImmutableVersionFlow(): void
    {
        $admin=$this->service($this->administrator);$repo=new TrainingRepository(self::$connection);
        $course=$admin->saveCourse(['code'=>'LMS-'.$this->suffix,'title'=>'Biztonsági alapképzés','owner_organizational_unit_id'=>$this->organization,'estimated_duration_minutes'=>30,'certificate_validity_months'=>12,'pass_percentage'=>80]);
        $version=(int)$repo->versions($course)[0]['id'];$module=$admin->saveModule(['course_version_id'=>$version,'title'=>'Alapok','sort_order'=>1,'is_mandatory'=>1]);
        $lesson=$admin->saveLesson(['module_id'=>$module,'title'=>'Biztonságos munkavégzés','lesson_type'=>'content','completion_type'=>'manual','sort_order'=>1,'is_mandatory'=>1,'blocks_json'=>'[{"type":"rich_text","html":"<p>Olvasd el</p><script>alert(1)</script>"}]']);$secondLesson=$admin->saveLesson(['module_id'=>$module,'title'=>'Ellenőrzés','lesson_type'=>'content','completion_type'=>'manual','sort_order'=>2,'is_mandatory'=>1,'blocks_json'=>'[]']);
        self::assertStringNotContainsString('<script',(string)$repo->lesson($lesson)['blocks_json']);
        $qualification=$admin->saveQualification(['code'=>'BASE-'.$this->suffix,'name'=>'Alapképzettség','owner_organizational_unit_id'=>$this->organization]);$admin->linkQualification($course,$qualification);$question=$admin->saveQuestion(['owner_organizational_unit_id'=>$this->organization,'question_type'=>'single_choice','question_text'=>'Mi a helyes válasz?','options'=>"A\nB",'correct_answers'=>'A']);
        $assessment=$admin->saveAssessment(['course_version_id'=>$version,'title'=>'Záróvizsga','assessment_type'=>'exam','pass_percentage'=>80,'max_attempts'=>2,'question_ids'=>[$question],'immediate_result'=>1]);
        $admin->publishVersion($version);$classroom=$admin->saveClassroom(['course_version_id'=>$version,'name'=>'2026 önálló','classroom_type'=>'self_paced','linear_progression'=>1]);
        self::assertSame(1,$admin->enroll($classroom,['users'=>[$this->learner]]));$enrollment=(int)self::$connection->pdo()->query('SELECT id FROM training_enrollments WHERE classroom_id='.(int)$classroom.' AND user_id='.(int)$this->learner)->fetchColumn();self::assertCount(1,$repo->myEnrollments($this->learner));self::assertCount(1,$repo->myEnrollments($this->learner,'Biztonsági'));self::assertSame([],$repo->myEnrollments($this->learner,'nem-létező'));self::assertSame([],$repo->myEnrollments($this->systemAdmin));
        $learner=$this->service($this->learner);self::assertFalse($learner->canOpenLesson($repo->enrollment($enrollment),$repo->lesson($secondLesson)));$learner->completeLesson($enrollment,$lesson);self::assertTrue($learner->canOpenLesson($repo->enrollment($enrollment),$repo->lesson($secondLesson)));$learner->completeLesson($enrollment,$secondLesson);self::assertSame('exam_available',$repo->enrollment($enrollment)['status']);
        $attempt=$learner->startAttempt($enrollment,$assessment);try{$this->service($this->systemAdmin)->submitAttempt($attempt,[(string)$question=>'A']);self::fail('Más felhasználó vizsgaválaszaihoz hozzáférés történt.');}catch(RuntimeException$exception){self::assertSame('403',$exception->getMessage());}$failed=$learner->submitAttempt($attempt,[(string)$question=>'B']);self::assertSame('failed',$failed['status']);$retry=$learner->startAttempt($enrollment,$assessment);$result=$learner->submitAttempt($retry,[(string)$question=>'A']);self::assertSame('passed',$result['status']);self::assertSame('completed',$repo->enrollment($enrollment)['status']);
        $certificate=self::$connection->pdo()->query('SELECT * FROM training_certificates WHERE enrollment_id='.(int)$enrollment)->fetch();self::assertIsArray($certificate);self::assertSame('valid',$certificate['status']);self::assertNotEmpty($certificate['verification_code']);self::assertNotNull($repo->certificateForVerification($this->administrator,(string)$certificate['certificate_number']));self::assertNull($repo->certificateForVerification($this->systemAdmin,(string)$certificate['certificate_number']));
        self::assertSame('valid',self::$connection->pdo()->query('SELECT status FROM user_qualifications WHERE user_id='.$this->learner.' AND qualification_id='.$qualification)->fetchColumn());$newVersion=$admin->createVersion($course);self::assertNotSame($version,$newVersion);self::assertSame('draft',$repo->version($newVersion)['status']);self::assertCount(1,$repo->modules($newVersion));self::assertSame('published',$repo->version($version)['status']);$admin->revokeCertificate((int)$certificate['id'],'Tesztes visszavonás');self::assertSame('revoked',self::$connection->pdo()->query('SELECT status FROM training_certificates WHERE id='.(int)$certificate['id'])->fetchColumn());self::assertSame('revoked',self::$connection->pdo()->query('SELECT status FROM user_qualifications WHERE user_id='.$this->learner.' AND qualification_id='.$qualification)->fetchColumn());
    }

    public function testSystemAdminHasNoImplicitTrainingBusinessAccess(): void
    {
        $this->expectException(RuntimeException::class);$this->expectExceptionMessage('403');
        $this->service($this->systemAdmin)->saveCourse(['code'=>'DENY-'.$this->suffix,'title'=>'Tiltott','owner_organizational_unit_id'=>$this->organization]);
    }

    public function testManualGradingCompletesPendingAttempt(): void
    {
        $admin=$this->service($this->administrator);$repo=new TrainingRepository(self::$connection);$course=$admin->saveCourse(['code'=>'MANUAL-'.$this->suffix,'title'=>'Manuális vizsga','owner_organizational_unit_id'=>$this->organization]);$version=(int)$repo->versions($course)[0]['id'];$question=$admin->saveQuestion(['owner_organizational_unit_id'=>$this->organization,'question_type'=>'free_text','question_text'=>'Fejtse ki','grading_mode'=>'manual']);$assessment=$admin->saveAssessment(['course_version_id'=>$version,'title'=>'Szóbeli kifejtés','assessment_type'=>'exam','pass_percentage'=>80,'max_attempts'=>1,'question_ids'=>[$question]]);$admin->publishVersion($version);$classroom=$admin->saveClassroom(['course_version_id'=>$version,'name'=>'Manuális','classroom_type'=>'self_paced']);self::$connection->pdo()->prepare("INSERT INTO training_enrollments(classroom_id,user_id,status,created_by) VALUES(?,?,'exam_available',?)")->execute([$classroom,$this->learner,$this->administrator]);$enrollment=(int)self::$connection->pdo()->lastInsertId();$learner=$this->service($this->learner);$attempt=$learner->startAttempt($enrollment,$assessment);self::assertSame('pending_grading',$learner->submitAttempt($attempt,[(string)$question=>'Részletes válasz'])['status']);$graded=$admin->gradeAttempt($attempt,[$question=>1],'Elfogadva');self::assertSame('passed',$graded['status']);self::assertSame('completed',$repo->enrollment($enrollment)['status']);
    }

    public function testPassedModuleQuizCompletesOnlyItsQuizLesson(): void
    {
        $admin=$this->service($this->administrator);$repo=new TrainingRepository(self::$connection);$pdo=self::$connection->pdo();
        $course=$admin->saveCourse(['code'=>'QUIZ-'.$this->suffix,'title'=>'Modulkvíz','owner_organizational_unit_id'=>$this->organization]);$version=(int)$repo->versions($course)[0]['id'];$module=$admin->saveModule(['course_version_id'=>$version,'title'=>'Első modul','sort_order'=>1,'is_mandatory'=>1]);
        $quizLesson=$admin->saveLesson(['module_id'=>$module,'title'=>'Tudásellenőrzés','lesson_type'=>'knowledge_check','completion_type'=>'quiz_passed','sort_order'=>1,'is_mandatory'=>1,'blocks_json'=>'[]']);$admin->saveLesson(['module_id'=>$module,'title'=>'Hátralévő lecke','lesson_type'=>'content','completion_type'=>'manual','sort_order'=>2,'is_mandatory'=>1,'blocks_json'=>'[]']);
        $question=$admin->saveQuestion(['owner_organizational_unit_id'=>$this->organization,'question_type'=>'single_choice','question_text'=>'Helyes?','options'=>"A\nB",'correct_answers'=>'A']);$quiz=$admin->saveAssessment(['course_version_id'=>$version,'module_id'=>$module,'title'=>'Modulkvíz','assessment_type'=>'quiz','pass_percentage'=>80,'max_attempts'=>2,'question_ids'=>[$question]]);$admin->publishVersion($version);$classroom=$admin->saveClassroom(['course_version_id'=>$version,'name'=>'Kvíz osztály','classroom_type'=>'self_paced']);
        $pdo->prepare("INSERT INTO training_enrollments(classroom_id,user_id,status,created_by) VALUES(?,?,'in_progress',?)")->execute([$classroom,$this->learner,$this->administrator]);$enrollment=(int)$pdo->lastInsertId();$learner=$this->service($this->learner);$attempt=$learner->startAttempt($enrollment,$quiz);self::assertSame('passed',$learner->submitAttempt($attempt,[(string)$question=>'A'])['status']);
        self::assertSame('completed',$pdo->query('SELECT status FROM training_lesson_progress WHERE enrollment_id='.$enrollment.' AND lesson_id='.$quizLesson)->fetchColumn());self::assertSame('in_progress',$repo->enrollment($enrollment)['status']);self::assertSame('50.00',(string)$repo->enrollment($enrollment)['progress_percentage']);self::assertSame(0,(int)$pdo->query('SELECT COUNT(*) FROM training_certificates WHERE enrollment_id='.$enrollment)->fetchColumn());
    }

    public function testQualificationMatrixAndCourseAdministrationAreScoped(): void
    {
        $pdo=self::$connection->pdo();$pdo->prepare("INSERT INTO organizational_units(code,name,type) VALUES (?,?,'department')")->execute(['other_'.$this->suffix,'Más szervezet']);$other=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,0)')->execute([$other,$other]);$own=$this->service($this->administrator)->saveQualification(['code'=>'OWN-'.$this->suffix,'name'=>'Saját képzettség','owner_organizational_unit_id'=>$this->organization]);$pdo->prepare('INSERT INTO qualifications(code,name,owner_organizational_unit_id) VALUES(?,?,?)')->execute(['OTHER-'.$this->suffix,'Más képzettség',$other]);$foreign=(int)$pdo->lastInsertId();$ids=array_map('intval',array_column((new TrainingRepository(self::$connection))->scopedQualificationMatrix($this->administrator),'qualification_id'));self::assertContains($own,$ids);self::assertNotContains($foreign,$ids);
        try{$this->service($this->administrator)->saveCourse(['code'=>'CROSS-'.$this->suffix,'title'=>'Más scope','owner_organizational_unit_id'=>$other]);self::fail('Cross-scope course létrehozás sikerült.');}catch(RuntimeException$exception){self::assertSame('403',$exception->getMessage());}
    }

    public function testFullRecertificationStartsFromBeginning(): void
    {
        $admin=$this->service($this->administrator);$repo=new TrainingRepository(self::$connection);$pdo=self::$connection->pdo();$course=$admin->saveCourse(['code'=>'FULL-'.$this->suffix,'title'=>'Teljes újraképzés','owner_organizational_unit_id'=>$this->organization]);$version=(int)$repo->versions($course)[0]['id'];$admin->publishVersion($version);$classroom=$admin->saveClassroom(['course_version_id'=>$version,'name'=>'Eredeti full','classroom_type'=>'self_paced']);$pdo->prepare("INSERT INTO training_enrollments(classroom_id,user_id,status,created_by) VALUES(?,?,'completed',?)")->execute([$classroom,$this->learner,$this->administrator]);$enrollment=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO training_certificates(certificate_number,verification_code,user_id,enrollment_id,course_id,course_version_id,issued_at,expires_at,issuer_user_id) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)+INTERVAL 3 DAY,?)")->execute(['FULL-'.$this->suffix,hash('sha256','full-'.$this->suffix),$this->learner,$enrollment,$course,$version,$this->administrator]);$certificate=(int)$pdo->lastInsertId();$admin->saveRecertificationPolicy($course,['mode'=>'full_retraining','trigger_days_before'=>5,'reminder_days'=>'1']);self::assertSame(1,$this->maintenance()->run()['recertifications']);$renewal=(int)$pdo->query('SELECT enrollment_id FROM training_recertifications WHERE source_certificate_id='.$certificate)->fetchColumn();self::assertSame('not_started',$repo->enrollment($renewal)['status']);
    }

    public function testExpiryReminderAndRecertificationWorkerAreIdempotent(): void
    {
        $admin=$this->service($this->administrator);$repo=new TrainingRepository(self::$connection);$pdo=self::$connection->pdo();
        $course=$admin->saveCourse(['code'=>'RECERT-'.$this->suffix,'title'=>'Megújítandó képzés','owner_organizational_unit_id'=>$this->organization,'responsible_trainer_user_id'=>$this->administrator,'certificate_validity_months'=>1]);$version=(int)$repo->versions($course)[0]['id'];
        $qualification=$admin->saveQualification(['code'=>'QUAL-'.$this->suffix,'name'=>'Megújítandó jogosítás','owner_organizational_unit_id'=>$this->organization]);$admin->linkQualification($course,$qualification);
        $question=$admin->saveQuestion(['owner_organizational_unit_id'=>$this->organization,'question_type'=>'true_false','question_text'=>'Megújítási kérdés','options'=>"true\nfalse",'correct_answers'=>'true']);$assessment=$admin->saveAssessment(['course_version_id'=>$version,'title'=>'Megújító vizsga','assessment_type'=>'exam','pass_percentage'=>80,'max_attempts'=>2,'question_ids'=>[$question]]);
        $admin->publishVersion($version);$classroom=$admin->saveClassroom(['course_version_id'=>$version,'name'=>'Eredeti','classroom_type'=>'self_paced']);
        $pdo->prepare("INSERT INTO training_enrollments(classroom_id,user_id,status,progress_percentage,completed_at,created_by) VALUES(?,?,'completed',100,UTC_TIMESTAMP(6),?)")->execute([$classroom,$this->learner,$this->administrator]);$enrollment=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO training_certificates(certificate_number,verification_code,user_id,enrollment_id,course_id,course_version_id,qualification_id,issued_at,expires_at,issuer_user_id) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)+INTERVAL 5 DAY,?)")->execute(['TEST-'.$this->suffix,hash('sha256',$this->suffix),$this->learner,$enrollment,$course,$version,$qualification,$this->administrator]);$certificate=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO user_qualifications(user_id,qualification_id,certificate_id,status,valid_from,valid_until) VALUES(?,?,?,'valid',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)+INTERVAL 5 DAY)")->execute([$this->learner,$qualification,$certificate]);
        $admin->saveRecertificationPolicy($course,['mode'=>'exam_only','trigger_days_before'=>10,'reminder_days'=>'7,1']);
        $maintenance=$this->maintenance();$first=$maintenance->run();$second=$maintenance->run();self::assertSame(1,$first['recertifications']);self::assertSame(1,$first['reminders']);self::assertSame(0,$second['recertifications']);self::assertSame(0,$second['reminders']);self::assertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM training_recertifications WHERE source_certificate_id='.$certificate)->fetchColumn());self::assertGreaterThanOrEqual(1,(int)$pdo->query("SELECT COUNT(*) FROM notification_recipients nr INNER JOIN notifications n ON n.id=nr.notification_id WHERE n.type='certificate.expiring' AND nr.user_id=".$this->administrator)->fetchColumn());
        $renewal=(int)$pdo->query('SELECT enrollment_id FROM training_recertifications WHERE source_certificate_id='.$certificate)->fetchColumn();self::assertSame('exam_available',$repo->enrollment($renewal)['status']);$learner=$this->service($this->learner);$attempt=$learner->startAttempt($renewal,$assessment);self::assertSame('passed',$learner->submitAttempt($attempt,[(string)$question=>'true'])['status']);
        self::assertSame('historical',$pdo->query('SELECT status FROM training_certificates WHERE id='.$certificate)->fetchColumn());self::assertSame('completed',$pdo->query('SELECT status FROM training_recertifications WHERE source_certificate_id='.$certificate)->fetchColumn());self::assertSame('valid',$pdo->query('SELECT status FROM user_qualifications WHERE user_id='.$this->learner.' AND qualification_id='.$qualification)->fetchColumn());
        $newCertificate=(int)$pdo->query('SELECT id FROM training_certificates WHERE enrollment_id='.$renewal)->fetchColumn();$pdo->exec('UPDATE training_certificates SET expires_at=UTC_TIMESTAMP(6)-INTERVAL 1 DAY WHERE id='.$newCertificate);$expired=$maintenance->run();self::assertSame(1,$expired['expired']);
    }

    private function service(int $user): TrainingService
    {
        $auth=$this->auth($user);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));$repository=new TrainingRepository(self::$connection);$notifications=new TrainingNotificationService(self::$connection,new MailQueueRepository(self::$connection),new UrlGenerator(''),5);
        return new TrainingService(self::$connection,$repository,new TrainingPolicy($authorizer,$auth),$auth,new AuditLogger(self::$connection),new AudienceResolver(self::$connection),$notifications,new NewsContentSanitizer(dirname(__DIR__,2).'/storage/cache/htmlpurifier-training-tests'),new AnswerEvaluator());
    }
    private function maintenance(): TrainingMaintenanceService {$notifications=new TrainingNotificationService(self::$connection,new MailQueueRepository(self::$connection),new UrlGenerator(''),5);return new TrainingMaintenanceService(self::$connection,$notifications,new AuditLogger(self::$connection));}
    private function auth(int $id): AuthContext {$q=self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();$auth=new AuthContext();$auth->setUser(new UserIdentity($id,$u['username'],$u['display_name'],$u['email'],$u['locale']));return $auth;}
    private function user(string $prefix): int {$name=$prefix.'-'.$this->suffix;$q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES (?,?,?,'hu','active')");$q->execute([$name,$name.'@example.test',ucfirst($prefix)]);return (int)self::$connection->pdo()->lastInsertId();}
    private function assign(int $user,string $role,?int $org=null): void {self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type,scope_organizational_unit_id) SELECT ?,id,?,? FROM roles WHERE code=?")->execute([$user,$org===null?'global':'organizational_unit',$org,$role]);}
}
