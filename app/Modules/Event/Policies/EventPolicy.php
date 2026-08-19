<?php
declare(strict_types=1);
namespace Intranet\Modules\Event\Policies;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Core\Database\Connection;
final class EventPolicy
{
    public function __construct(private readonly Connection $connection,private readonly AuthContext $auth,private readonly Authorizer $authorizer){}
    public function canCreateFor(int $org): bool{return$this->authorizer->can('event.create',new PermissionScope(organizationalUnitId:$org));}
    /** @param array<string,mixed> $event */
    public function canEdit(array $event): bool{$user=$this->auth->id();if($user===null)return false;$org=(int)$event['owner_organizational_unit_id'];if($this->authorizer->can('event.edit',new PermissionScope(organizationalUnitId:$org)))return true;if(((int)$event['organizer_user_id']===$user||$this->delegated((int)$event['id'],$user))&&$this->authorizer->can('event.edit_own',new PermissionScope(organizationalUnitId:$org)))return true;return false;}
    /** @param array<string,mixed> $event */ public function canSubmit(array $event):bool{return$this->canEdit($event)&&$this->authorizer->can('event.submit_for_approval',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canPublish(array $event):bool{return$this->authorizer->can('event.publish',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canApprove(array $event):bool{return$this->authorizer->can('event.approve',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canCancel(array $event):bool{return$this->authorizer->can('event.cancel',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canArchive(array $event):bool{return$this->authorizer->can('event.archive',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canManageTargets(array $event):bool{return$this->authorizer->can('event.manage_targets',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canManageDelegates(array $event):bool{return$this->authorizer->can('event.manage_delegates',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canManageRecurrence(array $event):bool{return$this->authorizer->can('event.manage_recurrence',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canManageRegistrations(array $event):bool{return$this->authorizer->can('event.manage_registrations',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canManageWaitlist(array $event):bool{return$this->authorizer->can('event.manage_waitlist',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canAttendance(array $event):bool{return$this->authorizer->can('event.manage_attendance',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    /** @param array<string,mixed> $event */ public function canReport(array $event):bool{return$this->authorizer->can('event.view_reports',new PermissionScope(organizationalUnitId:(int)$event['owner_organizational_unit_id']));}
    public function hasGlobalPermission(string $permission):bool{return$this->authorizer->can($permission,new PermissionScope(null));}
    private function delegated(int $event,int $user):bool{$q=$this->connection->pdo()->prepare('SELECT 1 FROM event_managers WHERE event_id=:event AND user_id=:user');$q->execute(compact('event','user'));return$q->fetchColumn()!==false;}
}
