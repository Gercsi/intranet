<?php

declare(strict_types=1);

namespace Intranet\Modules\Training\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Database\Connection;
use PDO;

final class TrainingMaintenanceService
{
    public function __construct(
        private readonly Connection $db,
        private readonly TrainingNotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{expired:int,reminders:int,recertifications:int,overdue:int} */
    public function run(): array
    {
        $pdo = $this->db->pdo();
        $expired = $pdo->exec("UPDATE training_certificates SET status='expired' WHERE status='valid' AND expires_at IS NOT NULL AND expires_at<=UTC_TIMESTAMP(6)");
        $pdo->exec("UPDATE user_qualifications uq INNER JOIN training_certificates ce ON ce.id=uq.certificate_id SET uq.status='expired' WHERE ce.status='expired' AND uq.status IN('valid','expiring','renewal_in_progress')");
        $overdue = $pdo->exec("UPDATE training_enrollments SET status='overdue' WHERE due_at IS NOT NULL AND due_at<UTC_TIMESTAMP(6) AND status IN('not_started','in_progress','exam_available')");

        $reminders = 0;
        $query = $pdo->query("SELECT ce.id,ce.user_id,ce.expires_at,c.title,c.responsible_trainer_user_id,p.reminder_days_json FROM training_certificates ce INNER JOIN training_courses c ON c.id=ce.course_id INNER JOIN training_recertification_policies p ON p.course_id=ce.course_id AND p.is_active=1 WHERE ce.status='valid' AND ce.expires_at IS NOT NULL AND ce.expires_at>UTC_TIMESTAMP(6)");
        $log = $pdo->prepare('INSERT IGNORE INTO training_reminder_deliveries(certificate_id,user_id,threshold_days) VALUES(?,?,?)');
        foreach ($query->fetchAll() as $certificate) {
            $daysLeft = (int) floor((strtotime((string)$certificate['expires_at']) - time()) / 86400);
            $thresholds = json_decode((string)$certificate['reminder_days_json'], true) ?: [];
            foreach ($thresholds as $threshold) {
                $threshold = (int)$threshold;
                if ($daysLeft > $threshold) continue;
                $log->execute([$certificate['id'],$certificate['user_id'],$threshold]);
                if ($log->rowCount() < 1) continue;
                $recipients=[(int)$certificate['user_id']];if($certificate['responsible_trainer_user_id'])$recipients[]=(int)$certificate['responsible_trainer_user_id'];$this->notifications->emit('certificate.expiring','training_certificate',(int)$certificate['id'],$recipients,['title'=>$certificate['title'],'deadline'=>$certificate['expires_at'],'path'=>'/training','idempotency_suffix'=>(string)$threshold]);
                $reminders++;
            }
        }

        $recertifications = 0;
        $due = $pdo->query("SELECT ce.id certificate_id,ce.user_id,ce.course_id,ce.issuer_user_id,p.mode,p.trigger_days_before FROM training_certificates ce INNER JOIN training_recertification_policies p ON p.course_id=ce.course_id AND p.is_active=1 WHERE ce.status='valid' AND ce.expires_at BETWEEN UTC_TIMESTAMP(6) AND DATE_ADD(UTC_TIMESTAMP(6),INTERVAL p.trigger_days_before DAY) AND NOT EXISTS(SELECT 1 FROM training_recertifications r WHERE r.source_certificate_id=ce.id)")->fetchAll();
        foreach ($due as $row) {
            $classroom = $pdo->prepare("SELECT cl.id FROM training_classrooms cl INNER JOIN training_course_versions v ON v.id=cl.course_version_id WHERE v.course_id=? AND v.status='published' AND cl.status='open' AND NOT EXISTS(SELECT 1 FROM training_enrollments e WHERE e.classroom_id=cl.id AND e.user_id=?) ORDER BY v.version_number DESC,cl.id DESC LIMIT 1");
            $classroom->execute([$row['course_id'],$row['user_id']]); $classroomId = (int)$classroom->fetchColumn();
            if ($classroomId < 1) {$v=$pdo->prepare("SELECT id FROM training_course_versions WHERE course_id=? AND status='published' ORDER BY version_number DESC LIMIT 1");$v->execute([$row['course_id']]);$version=(int)$v->fetchColumn();if($version<1)continue;$pdo->prepare("INSERT INTO training_classrooms(course_version_id,name,classroom_type,status,linear_progression,created_by) VALUES(?,?,'self_paced','open',1,?)")->execute([$version,'Automatikus újraminősítés '.gmdate('Y-m'),$row['issuer_user_id']?:$row['user_id']]);$classroomId=(int)$pdo->lastInsertId();}
            $status = $row['mode']==='exam_only' ? 'exam_available' : 'not_started';
            $pdo->prepare('INSERT IGNORE INTO training_enrollments(classroom_id,user_id,source_type,status,created_by) VALUES(?,?,\'recertification\',?,?)')->execute([$classroomId,$row['user_id'],$status,$row['user_id']]);
            $find=$pdo->prepare('SELECT id FROM training_enrollments WHERE classroom_id=? AND user_id=?');$find->execute([$classroomId,$row['user_id']]);$enrollment=(int)$find->fetchColumn();
            $insert=$pdo->prepare('INSERT IGNORE INTO training_recertifications(source_certificate_id,enrollment_id,mode) VALUES(?,?,?)');$insert->execute([$row['certificate_id'],$enrollment,$row['mode']]);
            if ($insert->rowCount()) {$pdo->prepare("UPDATE user_qualifications SET status='renewal_in_progress' WHERE certificate_id=?")->execute([$row['certificate_id']]);$recertifications++;}
        }
        if ($expired || $overdue || $recertifications) $this->audit->record('training.maintenance.completed',null,'training',null,newValues:['expired'=>$expired,'overdue'=>$overdue,'recertifications'=>$recertifications,'reminders'=>$reminders]);
        return ['expired'=>(int)$expired,'reminders'=>$reminders,'recertifications'=>$recertifications,'overdue'=>(int)$overdue];
    }
}
