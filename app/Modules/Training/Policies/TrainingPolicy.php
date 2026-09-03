<?php
declare(strict_types=1);
namespace Intranet\Modules\Training\Policies;
use Intranet\Core\Auth\AuthContext;use Intranet\Core\Authorization\Authorizer;use Intranet\Core\Authorization\PermissionScope;
final class TrainingPolicy
{
    public function __construct(private readonly Authorizer$authorizer,private readonly AuthContext$auth){}
    public function can(string$permission,int$organizationId):bool{return$this->authorizer->can($permission,new PermissionScope(organizationalUnitId:$organizationId));}
    /** @param array<string,mixed>$enrollment */ public function owns(array$enrollment):bool{return$this->auth->id()!==null&&(int)$enrollment['user_id']===$this->auth->id()&&$this->authorizer->canAny('training.view');}
}
