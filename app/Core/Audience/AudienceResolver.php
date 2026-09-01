<?php

declare(strict_types=1);

namespace Intranet\Core\Audience;

use Intranet\Core\Database\Connection;

final class AudienceResolver
{
    public function __construct(private readonly Connection$connection){}

    /** @param array{company_wide?:bool,organizational_units?:list<array{id:int,include_descendants?:bool}>,groups?:list<int>,roles?:list<int>,users?:list<int>} $audience @return list<array<string,mixed>> */
    public function resolve(array$audience):array
    {
        $ids=[];$merge=function(string$sql,array$params=[])use(&$ids):void{$q=$this->connection->pdo()->prepare($sql);$q->execute($params);foreach($q->fetchAll(\PDO::FETCH_COLUMN)as$id)$ids[(int)$id]=true;};
        if(!empty($audience['company_wide']))$merge("SELECT id FROM users WHERE status='active'");
        foreach($audience['organizational_units']??[]as$org){$sql="SELECT DISTINCT uou.user_id FROM user_organizational_units uou INNER JOIN users u ON u.id=uou.user_id AND u.status='active' WHERE ".(!empty($org['include_descendants'])?'EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=? AND c.descendant_id=uou.organizational_unit_id)':'uou.organizational_unit_id=?')." AND (uou.valid_from IS NULL OR uou.valid_from<=UTC_TIMESTAMP(6)) AND (uou.valid_until IS NULL OR uou.valid_until>UTC_TIMESTAMP(6))";$merge($sql,[(int)$org['id']]);}
        if(($audience['groups']??[])!==[]){$marks=implode(',',array_fill(0,count($audience['groups']),'?'));$merge("SELECT DISTINCT ugm.user_id FROM user_group_members ugm INNER JOIN users u ON u.id=ugm.user_id AND u.status='active' WHERE ugm.group_id IN ({$marks})",$audience['groups']);}
        if(($audience['roles']??[])!==[]){$marks=implode(',',array_fill(0,count($audience['roles']),'?'));$merge("SELECT DISTINCT ura.user_id FROM user_role_assignments ura INNER JOIN users u ON u.id=ura.user_id AND u.status='active' WHERE ura.role_id IN ({$marks}) AND (ura.valid_from IS NULL OR ura.valid_from<=UTC_TIMESTAMP(6)) AND (ura.valid_until IS NULL OR ura.valid_until>UTC_TIMESTAMP(6))",$audience['roles']);}
        foreach($audience['users']??[]as$id)$ids[(int)$id]=true;if($ids===[])return[];$marks=implode(',',array_fill(0,count($ids),'?'));$q=$this->connection->pdo()->prepare("SELECT id,email,display_name,locale FROM users WHERE status='active' AND id IN ({$marks}) ORDER BY id");$q->execute(array_keys($ids));return$q->fetchAll();
    }
}
