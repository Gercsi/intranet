<?php

declare(strict_types=1);

namespace Intranet\Modules\Identity\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Identity\Exceptions\IdentityAdminAccessDenied;
use Intranet\Modules\Identity\Exceptions\IdentityAdminValidationException;
use Intranet\Modules\Identity\Repositories\IdentityAdminRepository;
use Intranet\Modules\Identity\Services\IdentityAdminService;

final class IdentityAdminController
{
    public function __construct(private readonly IdentityAdminRepository $repository,private readonly IdentityAdminService $service,private readonly Authorizer $authorizer,private readonly AuthContext $auth,private readonly ViewRenderer $views,private readonly UrlGenerator $urls)
    {
    }

    public function dashboard(Request $r): Response { return$this->page('dashboard',$r); }
    public function users(Request $r): Response { return$this->page('users',$r); }
    public function organizations(Request $r): Response { return$this->page('organizations',$r); }
    public function memberships(Request $r): Response { return$this->page('memberships',$r); }
    public function groups(Request $r): Response { return$this->page('groups',$r); }
    public function rbac(Request $r): Response { return$this->page('rbac',$r); }
    public function sessions(Request $r): Response { return$this->page('sessions',$r); }
    public function audit(Request $r): Response { return$this->page('audit',$r); }
    public function user(Request $r): Response { $vars=$r->attribute('route_vars',[]);return$this->page('user',$r,(int)($vars['id']??0)); }

    public function save(Request $request): Response
    {
        $vars=$request->attribute('route_vars',[]);$action=(string)($vars['action']??'');$return=$this->returnPath((string)$request->input('return_to','/admin/identity'));
        try{$result=$this->service->execute($action,$request->all(),$this->auth->id()??throw new IdentityAdminAccessDenied());if($action==='user_create'){$return='/admin/identity/users/'.(int)$result;}return Response::redirect($this->urls->to($return.(str_contains($return,'?')?'&':'?').'saved=1'));}
        catch(IdentityAdminAccessDenied){return Response::html($this->views->render('errors/403'),403);}
        catch(IdentityAdminValidationException $e){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to($return),'details'=>implode(' ',array_merge(...array_values($e->errors)))]),422);}
        catch(\Throwable){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to($return)]),409);}
    }

    private function page(string $tab,Request $request,?int $userId=null): Response
    {
        $permission=match($tab){'dashboard'=>'identity.user.view','users','user'=>'identity.user.view','organizations','memberships'=>'organization.view','groups'=>'group.view','rbac'=>'rbac.role.view','sessions'=>'identity.session.view','audit'=>'audit.view',default=>'system.admin'};
        $allowed=$tab==='dashboard'?$this->mayAdmin():$this->authorizer->canAny($permission);if(!$allowed){return Response::html($this->views->render('errors/403'),403);}
        $filters=$request->all();$user=$userId===null?null:$this->repository->user($userId);if($userId!==null&&$user===null){return Response::html($this->views->render('errors/404'),404);}
        $data=['tab'=>$tab,'saved'=>(bool)$request->input('saved'),'dashboard'=>$this->repository->dashboard(),'users'=>$this->repository->users($filters),'user'=>$user,'organizations'=>$this->repository->organizations(),'memberships'=>$this->repository->memberships($userId),'groups'=>$this->repository->groups(),'groupMembers'=>$this->repository->groupMembers(),'roles'=>$this->repository->roles(),'permissions'=>$this->repository->permissions(),'assignments'=>$this->repository->roleAssignments($userId),'sessions'=>$this->repository->sessions($userId),'audits'=>$this->repository->audits(),'activeUsers'=>$this->repository->activeUsers(),'filters'=>$filters];
        return Response::html($this->views->render('admin/identity/index',$data));
    }

    private function returnPath(string $path): string
    {
        if(preg_match('#^/admin/identity(?:/(?:users(?:/\d+)?|organizations|memberships|groups|rbac|sessions|audit))?(?:\?[a-zA-Z0-9_=&%-]*)?$#',$path)!==1){return'/admin/identity';}return$path;
    }
    private function mayAdmin(): bool { foreach(['identity.user.view','organization.view','group.view','rbac.role.view','identity.session.view','audit.view'] as $permission){if($this->authorizer->canAny($permission)){return true;}}return false; }
}
