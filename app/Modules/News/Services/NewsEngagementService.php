<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Modules\News\Repositories\NewsEngagementRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use RuntimeException;

final class NewsEngagementService
{
    public function __construct(private readonly NewsRepository$news,private readonly NewsEngagementRepository$engagement,private readonly Authorizer$authorizer,private readonly AuthContext$auth,private readonly AuditLogger$audit){}
    public function comment(int$id,string$body):void{$user=$this->actor();if(!$this->authorizer->canAny('news.comment'))throw new RuntimeException('403');$news=$this->news->findVisible($id,$user)??throw new RuntimeException('404');if($news->public||!$news->commentsEnabled)throw new RuntimeException('A kommentelés ennél a hírnél nem engedélyezett.');$body=trim(strip_tags($body));if($body===''||mb_strlen($body)>5000)throw new RuntimeException('A komment 1–5000 karakter lehet.');$comment=$this->engagement->addComment($id,$user,$body);$this->audit->record('news.comment_added',$user,'news_comment',(string)$comment,newValues:['news_id'=>$id]);}
    public function react(int$id,?int$type):void{$user=$this->actor();if(!$this->authorizer->canAny('news.react'))throw new RuntimeException('403');$news=$this->news->findVisible($id,$user)??throw new RuntimeException('404');if($news->public||!$news->reactionsEnabled)throw new RuntimeException('A reakció ennél a hírnél nem engedélyezett.');if($type===null)$this->engagement->removeReaction($id,$user);else$this->engagement->react($id,$user,$type);$this->audit->record('news.reaction_changed',$user,'news',(string)$id,newValues:['reaction_type_id'=>$type]);}
    public function moderate(int$comment,string$status):int{if(!$this->authorizer->canAny('news.moderate_comments'))throw new RuntimeException('403');if(!in_array($status,['hidden','deleted'],true))throw new RuntimeException('Érvénytelen moderáció.');$news=$this->engagement->moderate($comment,$this->actor(),$status)??throw new RuntimeException('404');$this->audit->record('news.comment_moderated',$this->actor(),'news_comment',(string)$comment,newValues:['status'=>$status,'news_id'=>$news]);return$news;}
    private function actor():int{return$this->auth->id()??throw new RuntimeException('Authentication required.');}
}
