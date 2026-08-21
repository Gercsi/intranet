<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Modules\Ticket\Repositories\TicketAnalyticsRepository;
use Tests\Support\DatabaseTestCase;

final class TicketAnalyticsTest extends DatabaseTestCase
{
    public function testKpiScopeDescendantAggregationAndSystemAdminBoundary():void
    {
        $p=self::$connection->pdo();$suffix=bin2hex(random_bytes(4));$root=$this->org('analytics_root_'.$suffix,null);$child=$this->org('analytics_child_'.$suffix,$root);$p->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,0),(?,?,0),(?,?,1)')->execute([$root,$root,$child,$child,$root,$child]);$manager=$this->user('analytics-manager-'.$suffix,$root);$system=$this->user('analytics-system-'.$suffix,$root);$this->assign($manager,'ticket_manager','organizational_unit',$root);$this->assign($system,'system_admin','global',null);
        $category=(int)$p->query('SELECT id FROM ticket_categories WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();$priority=(int)$p->query("SELECT id FROM ticket_priorities WHERE code='normal'")->fetchColumn();$workflow=(int)$p->query("SELECT id FROM ticket_workflows WHERE code='default'")->fetchColumn();$open=(int)$p->query("SELECT id FROM ticket_statuses WHERE code='open'")->fetchColumn();$closed=(int)$p->query("SELECT id FROM ticket_statuses WHERE code='closed'")->fetchColumn();$insert=$p->prepare('INSERT INTO tickets(public_id,title,description,creator_user_id,requester_user_id,requester_organizational_unit_id,destination_organizational_unit_id,category_id,priority_id,status_id,workflow_id,created_at,updated_at,resolved_at,closed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,DATE_SUB(UTC_TIMESTAMP(6),INTERVAL ? MINUTE),UTC_TIMESTAMP(6),?,?)');$insert->execute(['AN-'.$suffix.'-1','Nyitott analytics ticket','Leírás',$manager,$manager,$root,$child,$category,$priority,$open,$workflow,30,null,null]);$resolved=gmdate('Y-m-d H:i:s',time()-3600);$closedAt=gmdate('Y-m-d H:i:s',time()-1800);$insert->execute(['AN-'.$suffix.'-2','Lezárt analytics ticket','Leírás',$manager,$manager,$root,$root,$category,$priority,$closed,$workflow,120,$resolved,$closedAt]);
        $repository=new TicketAnalyticsRepository(self::$connection);$orgs=$repository->accessibleOrganizations($manager,false,true);self::assertContains($root,array_column($orgs,'id'));self::assertContains($child,array_column($orgs,'id'));$scope=$repository->selectedScope($root,array_column($orgs,'id'),true);$dashboard=$repository->dashboard(['from'=>gmdate('Y-m-d',time()-86400),'to'=>gmdate('Y-m-d')],$scope,false);self::assertGreaterThanOrEqual(2,$dashboard['kpi']['new_count']);self::assertGreaterThanOrEqual(1,$dashboard['kpi']['open_count']);self::assertArrayHasKey('volume',$dashboard['charts']);
        $auth=$this->auth($system);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));self::assertFalse($authorizer->canAny('ticket.analytics.view_global'));self::assertFalse($authorizer->canAny('ticket.analytics.view_org'));
    }
    private function org(string$code,?int$parent):int{$q=self::$connection->pdo()->prepare("INSERT INTO organizational_units(parent_id,code,name,type,ticket_prefix,is_active) VALUES (?,?,?,'department',?,1)");$q->execute([$parent,$code,$code,strtoupper(substr(hash('sha256',$code),0,8))]);return(int)self::$connection->pdo()->lastInsertId();}
    private function user(string$name,int$org):int{$q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,status) VALUES (?,?,?,'active')");$q->execute([$name,$name.'@example.test',$name]);$id=(int)self::$connection->pdo()->lastInsertId();self::$connection->pdo()->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary) VALUES (?,?,1)')->execute([$id,$org]);return$id;}
    private function assign(int$user,string$role,string$scope,?int$org):void{self::$connection->pdo()->prepare('INSERT INTO user_role_assignments(user_id,role_id,scope_type,scope_organizational_unit_id) SELECT ?,id,?,? FROM roles WHERE code=?')->execute([$user,$scope,$org,$role]);}
    private function auth(int$id):AuthContext{$q=self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();$a=new AuthContext();$a->setUser(new UserIdentity($id,$u['username'],$u['display_name'],$u['email'],$u['locale']));return$a;}
}
