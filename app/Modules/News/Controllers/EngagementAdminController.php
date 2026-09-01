<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Database\Connection;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Repositories\NewsEngagementRepository;

final class EngagementAdminController
{
    public function __construct(private readonly Connection$db,private readonly NewsEngagementRepository$repo,private readonly Authorizer$authorizer,private readonly AuthContext$auth,private readonly AuditLogger$audit,private readonly ViewRenderer$views,private readonly UrlGenerator$urls){}
    public function reactions(Request$r):Response{if(!$this->authorizer->canAny('news.manage_reactions'))return$this->forbidden();return Response::html($this->views->render('admin/news/reactions',['items'=>$this->repo->reactionTypes(false),'message'=>(string)$r->input('message','')]));}
    public function saveReaction(Request$r):Response{if(!$this->authorizer->canAny('news.manage_reactions'))return$this->forbidden();try{$id=$this->repo->saveType($r->all());$this->audit->record('news.reaction_type_saved',$this->auth->id(),'reaction_type',(string)$id);return Response::redirect($this->urls->to('/admin/news/reactions?message='.rawurlencode('Reakció mentve.')));}catch(\Throwable$e){return$this->error($e);}}
    public function media(Request$r):Response{if(!$this->authorizer->canAny('media.manage'))return$this->forbidden();$q=$this->db->pdo()->query("SELECT JSON_UNQUOTE(setting_value) FROM system_settings WHERE setting_key='media.video.max_bytes'");return Response::html($this->views->render('admin/media/index',['maxBytes'=>(int)$q->fetchColumn(),'message'=>(string)$r->input('message','')]));}
    public function saveMedia(Request$r):Response{if(!$this->authorizer->canAny('media.manage'))return$this->forbidden();$mb=(int)$r->input('max_video_mb');if($mb<1||$mb>500)return$this->error(new \RuntimeException('A videólimit 1–500 MB lehet.'));$bytes=$mb*1048576;$this->db->pdo()->prepare("UPDATE system_settings SET setting_value=?,updated_by=? WHERE setting_key='media.video.max_bytes'")->execute([(string)$bytes,$this->auth->id()]);$this->audit->record('media.video_limit_updated',$this->auth->id(),'system_setting','media.video.max_bytes',newValues:['bytes'=>$bytes]);return Response::redirect($this->urls->to('/admin/system/media?message='.rawurlencode('Médialimit mentve.')));}
    private function forbidden():Response{return Response::html($this->views->render('errors/403'),403);}private function error(\Throwable$e):Response{return Response::html($this->views->render('errors/operation',['details'=>$e->getMessage(),'backUrl'=>$this->urls->to('/admin/news/reactions')]),422);}
}
