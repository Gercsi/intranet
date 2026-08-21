<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Policies;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Modules\Ticket\Entities\Ticket;
use Intranet\Modules\Ticket\Repositories\TicketAccessRepository;

final class TicketPolicy
{
    public function __construct(private readonly AuthContext $auth, private readonly Authorizer $authorizer, private readonly TicketAccessRepository $access)
    {
    }

    public function canCreate(int $requesterUserId, int $requesterOrgId): bool
    {
        $actor=$this->auth->id();
        return $actor!==null && ($actor===$requesterUserId || $this->authorizer->can('ticket.create',new PermissionScope($requesterOrgId))) && $this->authorizer->canAny('ticket.create');
    }

    public function canView(Ticket $ticket): bool
    {
        $actor=$this->auth->id(); if($actor===null){return false;}
        if($actor===$ticket->requesterUserId && $this->authorizer->can('ticket.view_own',new PermissionScope($ticket->destinationOrganizationalUnitId,$ticket->requesterUserId))){return true;}
        if($actor===$ticket->creatorUserId && $this->authorizer->can('ticket.view_created',new PermissionScope($ticket->destinationOrganizationalUnitId))){return true;}
        if($actor===$ticket->assigneeUserId && $this->authorizer->can('ticket.view_assigned',new PermissionScope($ticket->destinationOrganizationalUnitId))){return true;}
        if($ticket->visibility==='normal'&&$this->access->isWatcher($actor,$ticket->id)&&$this->authorizer->canAny('ticket.view_own')){return true;}
        if($ticket->visibility==='restricted'){
            return $this->authorizer->can('ticket.view_restricted',new PermissionScope($ticket->destinationOrganizationalUnitId))
                && ($this->access->hasExplicitAccess($actor,$ticket->id)||$this->access->canQueueAgentViewRestricted($actor,$ticket->queueId));
        }
        return $this->access->isQueueAgent($actor,$ticket->queueId)&&$this->authorizer->can('ticket.view_department',new PermissionScope($ticket->destinationOrganizationalUnitId));
    }

    public function canActAsAgent(Ticket $ticket,string $permission): bool
    {
        $actor=$this->auth->id();
        if($actor===null||!$this->canView($ticket)||!$this->authorizer->can($permission,new PermissionScope($ticket->destinationOrganizationalUnitId))){return false;}
        return $actor===$ticket->assigneeUserId||$this->access->isQueueAgent($actor,$ticket->queueId)||$this->access->hasExplicitAccess($actor,$ticket->id);
    }

    public function canComment(Ticket $ticket): bool { $actor=$this->auth->id();return $actor!==null&&$this->canView($ticket)&&$this->authorizer->can('ticket.comment',new PermissionScope($ticket->destinationOrganizationalUnitId))&&($actor===$ticket->requesterUserId||$actor===$ticket->creatorUserId||$actor===$ticket->assigneeUserId||$this->access->isQueueAgent($actor,$ticket->queueId)||$this->access->hasExplicitAccess($actor,$ticket->id)); }
    public function canInternalNote(Ticket $ticket): bool { return $this->canActAsAgent($ticket,'ticket.internal_note'); }
    public function canManageWatchers(Ticket $ticket): bool { $actor=$this->auth->id(); return $this->canView($ticket)&&($actor===$ticket->requesterUserId||$actor===$ticket->creatorUserId||$this->canActAsAgent($ticket,'ticket.manage_watchers')); }
    public function canShareWatcherOutsideScope(Ticket $ticket): bool { return $this->canActAsAgent($ticket,'ticket.manage_watchers'); }
    public function canManageRelations(Ticket $ticket): bool { return $this->canActAsAgent($ticket,'ticket.manage_relations'); }
    public function canAssign(Ticket $ticket,bool $reassign): bool { return $this->canActAsAgent($ticket,$reassign?'ticket.reassign':'ticket.assign'); }
    public function canChangePriority(Ticket $ticket): bool { return $this->canActAsAgent($ticket,'ticket.change_priority'); }
    public function canCancel(Ticket $ticket): bool { $actor=$this->auth->id(); return $actor!==null&&$actor===$ticket->requesterUserId&&$this->authorizer->canAny('ticket.cancel')&&!in_array($ticket->statusCode,['resolved','closed','cancelled'],true); }
    public function canRequesterTransition(Ticket $ticket,string $permission): bool { return $this->isRequester($ticket)&&$this->canView($ticket)&&$this->authorizer->can($permission,new PermissionScope($ticket->destinationOrganizationalUnitId)); }
    public function isRequester(Ticket $ticket): bool { return $this->auth->id()===$ticket->requesterUserId; }
}
