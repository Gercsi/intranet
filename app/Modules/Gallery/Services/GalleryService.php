<?php

declare(strict_types=1);

namespace Intranet\Modules\Gallery\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Core\Database\Connection;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Modules\Gallery\Repositories\GalleryRepository;
use RuntimeException;

final class GalleryService
{
    public function __construct(private readonly Connection$db,private readonly GalleryRepository$repo,private readonly Authorizer$authorizer,private readonly AuthContext$auth,private readonly AuditLogger$audit,private readonly string$timezone){}
    /** @param array<string,mixed>$in */ public function save(array$in):int{$id=(int)($in['id']??0);$owner=(int)($in['owner_organizational_unit_id']??0)?:null;$permission=$id?'gallery.edit':'gallery.create';if(!$this->authorizer->can($permission,new PermissionScope($owner)))throw new RuntimeException('403');$status=in_array($in['status']??'draft',['draft','scheduled','published','archived'],true)?$in['status']:'draft';if(in_array($status,['published','scheduled'],true)&&!$this->authorizer->can('gallery.publish',new PermissionScope($owner)))throw new RuntimeException('403');$d=['id'=>$id,'owner_organizational_unit_id'=>$owner,'title'=>trim((string)$in['title']),'description'=>trim((string)($in['description']??'')),'status'=>$status,'is_company_wide'=>!empty($in['is_company_wide']),'include_descendants'=>!empty($in['include_descendants']),'publish_at'=>$this->date($in['publish_at']??null)??($status==='published'?gmdate('Y-m-d H:i:s'):null),'expires_at'=>$this->date($in['expires_at']??null)];if($d['title']==='')throw new RuntimeException('A galéria címe kötelező.');$targets=['organizational_units'=>$this->ids($in['organizational_unit_ids']??[]),'groups'=>$this->ids($in['group_ids']??[]),'roles'=>$this->ids($in['role_ids']??[]),'users'=>$this->ids($in['user_ids']??[]),'include_descendants'=>(bool)$d['include_descendants']];if(!$d['is_company_wide']&&array_sum([count($targets['organizational_units']),count($targets['groups']),count($targets['roles']),count($targets['users'])])===0)throw new RuntimeException('Legalább egy célcsoport szükséges.');return$this->db->transaction(function()use($d,$targets,$id):int{$saved=$this->repo->save($d,$this->actor());$this->repo->targets($saved,$targets);$this->audit->record($id?'gallery.updated':'gallery.created',$this->actor(),'gallery',(string)$saved,newValues:['title'=>$d['title'],'status'=>$d['status']]);return$saved;});}
    public function archive(int$id):void{$g=$this->repo->find($id)??throw new RuntimeException('404');if(!$this->authorizer->can('gallery.archive',new PermissionScope($g['owner_organizational_unit_id']===null?null:(int)$g['owner_organizational_unit_id'])))throw new RuntimeException('403');$this->db->pdo()->prepare("UPDATE galleries SET status='archived',archived_at=UTC_TIMESTAMP(6) WHERE id=?")->execute([$id]);$this->audit->record('gallery.archived',$this->actor(),'gallery',(string)$id);}
    public function updateImage(int$gallery,int$image,string$caption,int$sort,bool$cover):void{if(!$this->authorizer->canAny('gallery.manage'))throw new RuntimeException('403');$this->repo->updateImage($gallery,$image,$caption,$sort,$cover);$this->audit->record('gallery.image_updated',$this->actor(),'gallery_image',(string)$image,newValues:['gallery_id'=>$gallery,'cover'=>$cover]);}
    private function date(mixed$v):?string{return is_string($v)&&trim($v)!==''?BusinessDate::utcDateTime($v,$this->timezone):null;}/** @return list<int> */private function ids(mixed$v):array{return is_array($v)?array_values(array_unique(array_filter(array_map('intval',$v)))):[];}private function actor():int{return$this->auth->id()??throw new RuntimeException('Authentication required.');}
}
