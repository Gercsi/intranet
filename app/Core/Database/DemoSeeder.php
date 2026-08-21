<?php

declare(strict_types=1);

namespace Intranet\Core\Database;

use PDO;
use RuntimeException;

final class DemoSeeder
{
    private const PASSWORD = 'ValamiErosJelszo2026!';

    public function __construct(private readonly Connection $connection, private readonly string $environment)
    {
    }

    /** @return array<string,int> */
    public function run(bool $reset = false): array
    {
        if (in_array(strtolower($this->environment), ['production', 'prod'], true)) {
            throw new RuntimeException('Demo seed production környezetben nem futtatható.');
        }

        return $this->connection->transaction(function (PDO $pdo) use ($reset): array {
            if ($reset) { $this->reset($pdo); }
            $organizations = $this->organizations($pdo);
            $users = $this->users($pdo, $organizations);
            $groups = $this->groups($pdo, $users);
            $this->roles($pdo, $users, $organizations);
            $news = $this->news($pdo, $users, $organizations, $groups);
            $ticketConfig = $this->ticketConfiguration($pdo, $users, $organizations);
            $tickets = $this->tickets($pdo, $users, $organizations, $ticketConfig);
            $events = $this->events($pdo, $users, $organizations);

            return [
                'organizations' => count($organizations), 'users' => count($users), 'groups' => count($groups),
                'news' => $news, 'queues' => count($ticketConfig['queues']), 'ticket_categories' => count($ticketConfig['categories']),
                'ticket_subcategories' => array_sum(array_map('count', $ticketConfig['subcategories'])), 'form_templates' => count($ticketConfig['templates']),
                'routing_rules' => count($ticketConfig['routes']), 'sla_policies' => count($ticketConfig['policies']),
                'tickets' => $tickets, 'events' => $events,
            ];
        });
    }

    /** @return array<string,int> */
    private function organizations(PDO $p): array
    {
        $tree = [
            'aeroplex'=>[null,'Aeroplex','company','AERO'], 'hr'=>['aeroplex','Humánerőforrás','division','HR'],
            'recruitment'=>['hr','Toborzás','team','HRT'], 'payroll'=>['hr','Bérszámfejtés','team','HRB'], 'training'=>['hr','Képzés és fejlesztés','team','HRK'],
            'it'=>['aeroplex','IT','division','IT'], 'infrastructure'=>['it','Infrastructure','team','ITI'], 'development'=>['it','Development','team','ITD'], 'integration'=>['it','System Integration','team','ITS'],
            'facility'=>['aeroplex','Facility','division','FAC'], 'maintenance'=>['facility','Karbantartás','team','FAM'], 'building'=>['facility','Épületüzemeltetés','team','FAB'],
            'procurement'=>['aeroplex','Beszerzés','department','PROC'], 'communication'=>['aeroplex','Kommunikáció','department','COMM'], 'ehs'=>['aeroplex','EHS','department','EHS'],
        ];
        $ids=[];$q=$p->prepare("INSERT INTO organizational_units(parent_id,code,name,type,ticket_prefix,is_active,created_at,updated_at) VALUES (:parent,:code,:name,:type,:prefix,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),name=VALUES(name),type=VALUES(type),ticket_prefix=VALUES(ticket_prefix),is_active=1,deleted_at=NULL");
        foreach($tree as$key=>[$parent,$name,$type,$prefix]){$q->execute(['parent'=>$parent===null?null:$ids[$parent],'code'=>'demo_'.$key,'name'=>$name.' (Demo)','type'=>$type,'prefix'=>'D'.$prefix]);$ids[$key]=$this->id($p,'organizational_units','code','demo_'.$key);}
        $p->exec("DELETE c FROM organizational_unit_closure c INNER JOIN organizational_units ou ON ou.id=c.ancestor_id OR ou.id=c.descendant_id WHERE ou.code LIKE 'demo\_%'");
        $p->exec("INSERT IGNORE INTO organizational_unit_closure(ancestor_id,descendant_id,depth) SELECT id,id,0 FROM organizational_units");
        $p->exec("INSERT IGNORE INTO organizational_unit_closure(ancestor_id,descendant_id,depth) WITH RECURSIVE tree AS (SELECT parent_id ancestor_id,id descendant_id,1 depth FROM organizational_units WHERE parent_id IS NOT NULL UNION ALL SELECT ou.parent_id,t.descendant_id,t.depth+1 FROM tree t INNER JOIN organizational_units ou ON ou.id=t.ancestor_id WHERE ou.parent_id IS NOT NULL) SELECT ancestor_id,descendant_id,depth FROM tree");
        return$ids;
    }

    /** @param array<string,int> $orgs @return array<int,int> */
    private function users(PDO $p,array $orgs): array
    {
        $orgKeys=array_keys($orgs);$ids=[];$hash=password_hash(self::PASSWORD,PASSWORD_ARGON2ID);
        $special=['HR Manager','HR Ticket Agent','HR Event Manager','Bérszámfejtési User','Toborzási User','Képzési Résztvevő','IT Manager','IT Ticket Agent','IT Support Agent','Developer','System Integrator','Infrastructure User','Facility Manager','Facility Agent','Karbantartó','Épületüzemeltető','Beszerzési User','Beszerzési Manager','Communication Editor','Communication Publisher','EHS Editor','EHS Event Manager','Normál Munkatárs','Vezetői Riport User','Global Analytics User'];
        while(count($special)<35){$special[]='Munkatárs '.(count($special)+1);}
        $insert=$p->prepare("INSERT INTO users(username,email,display_name,locale,timezone,source,status,created_at,updated_at) VALUES (:username,:email,:name,'hu','Europe/Budapest','LOCAL','active',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE email=VALUES(email),display_name=VALUES(display_name),status='active',source='LOCAL'");
        foreach($special as$i=>$name){$username='demo.user'.str_pad((string)($i+1),2,'0',STR_PAD_LEFT);$insert->execute(['username'=>$username,'email'=>$username.'@example.test','name'=>'Teszt '.$name]);$user=$this->id($p,'users','username',$username);$ids[$i]=$user;$org=$orgs[$orgKeys[$i%count($orgKeys)]];$p->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary,created_at) VALUES (?,?,1,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE is_primary=1')->execute([$user,$org]);$p->prepare("INSERT INTO authentication_identities(user_id,provider,provider_subject,created_at) VALUES (?,'local',?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE provider_subject=VALUES(provider_subject)")->execute([$user,$username]);$p->prepare('INSERT INTO local_credentials(user_id,password_hash,must_change_password,password_changed_at,failed_attempts,locked_until) VALUES (?,?,0,UTC_TIMESTAMP(6),0,NULL) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),must_change_password=0,failed_attempts=0,locked_until=NULL')->execute([$user,$hash]);}
        return$ids;
    }

    /** @param array<int,int> $users @return array<string,int> */
    private function groups(PDO $p,array $users): array
    {
        $names=['leaders'=>'Minden vezető','hr_pilot'=>'HR Pilot','it_pilot'=>'IT Pilot','ehs'=>'EHS felelősök','communication'=>'Communication Editors','training'=>'Képzési résztvevők','first_aid'=>'Elsősegélynyújtók'];$ids=[];$q=$p->prepare("INSERT INTO user_groups(code,name,description,is_active) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),is_active=1");
        foreach($names as$key=>$name){$q->execute(['demo_'.$key,$name.' (Demo)','DEVELOPMENT / UAT demo csoport']);$ids[$key]=$this->id($p,'user_groups','code','demo_'.$key);}
        foreach($ids as$g=>$group){for($i=0;$i<8;$i++){$user=$users[($i+array_search($g,array_keys($ids),true)*3)%count($users)];$p->prepare('INSERT IGNORE INTO user_group_members(group_id,user_id,created_at) VALUES (?,?,UTC_TIMESTAMP(6))')->execute([$group,$user]);}}
        return$ids;
    }

    /** @param array<int,int> $users @param array<string,int> $orgs */
    private function roles(PDO $p,array $users,array $orgs): void
    {
        foreach($users as$user){$this->assign($p,$user,'intranet_user');$this->assign($p,$user,'ticket_requester');}
        foreach([[0,'ticket_manager','hr'],[0,'event_manager','hr'],[1,'ticket_agent','hr'],[2,'event_manager','hr'],[6,'ticket_manager','it'],[7,'ticket_agent','it'],[8,'ticket_agent','it'],[9,'ticket_agent','development'],[10,'ticket_agent','integration'],[12,'ticket_manager','facility'],[13,'ticket_agent','facility'],[17,'ticket_manager','procurement'],[18,'communication_editor','communication'],[19,'communication_publisher','communication'],[20,'communication_editor','ehs'],[21,'event_manager','ehs'],[23,'ticket_manager','aeroplex']]as[$index,$role,$org]){$this->assign($p,$users[$index],$role,$orgs[$org]);}
        $this->assign($p,$users[24],'ticket_analytics_global');
    }

    /** @param array<int,int> $users @param array<string,int> $orgs @param array<string,int> $groups */
    private function news(PDO $p,array $users,array $orgs,array $groups): int
    {
        $categories=['company'=>'Vállalati hírek','hr'=>'HR','it'=>'IT','ehs'=>'EHS','training'=>'Képzés'];$categoryIds=[];$c=$p->prepare("INSERT INTO news_categories(code,slug,name_hu,name_en,is_active,sort_order) VALUES (?,?,?,?,1,?) ON DUPLICATE KEY UPDATE slug=VALUES(slug),name_hu=VALUES(name_hu),name_en=VALUES(name_en),is_active=1");
        $sortOrder=0;foreach($categories as$i=>$name){$code='demo_'.$i;$c->execute([$code,str_replace('_','-',$code),$name,$name,$sortOrder]);$categoryIds[]=$this->id($p,'news_categories','code',$code);$sortOrder+=10;}
        $stages=['published','published','published','published','scheduled','draft','pending_approval','rejected','archived'];$q=$p->prepare("INSERT INTO news(category_id,owner_organizational_unit_id,publication_scope_organizational_unit_id,author_user_id,slug,locale,title,summary,body,status,approval_status,published_by_user_id,is_featured,is_company_wide,requires_acknowledgement,publish_at,published_at,archived_at,created_at,updated_at) VALUES (:category,:owner,:scope,:author,:slug,:locale,:title,:summary,:body,:status,:approval,:publisher,:featured,:company,:ack,:publish,:published,:archived,:created,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE title=VALUES(title),summary=VALUES(summary),body=VALUES(body),status=VALUES(status),approval_status=VALUES(approval_status),is_company_wide=VALUES(is_company_wide)");
        for($i=1;$i<=20;$i++){$stage=$stages[($i-1)%count($stages)];$status=in_array($stage,['pending_approval','rejected'],true)?'draft':$stage;$approval=match($stage){'published','scheduled','archived'=>'approved','pending_approval'=>'pending_approval','rejected'=>'rejected',default=>'not_submitted'};$company=$i%3===0;$created=gmdate('Y-m-d H:i:s',time()-$i*86400*3);$publish=$status==='scheduled'?gmdate('Y-m-d H:i:s',time()+$i*86400):$created;$published=in_array($status,['published','archived'],true)?$created:null;$q->execute(['category'=>$categoryIds[$i%count($categoryIds)],'owner'=>$orgs[$i%2===0?'hr':'it'],'scope'=>$orgs[$i%2===0?'hr':'it'],'author'=>$users[18],'slug'=>'demo-hir-'.$i,'locale'=>$i%4===0?'en':'hu','title'=>($i%4===0?'Demo company update ':'Demo vállalati hír ').$i,'summary'=>'Valószerű UAT hírösszefoglaló a riportok és célzások teszteléséhez.','body'=>'<p>Ez kizárólag fejlesztői és UAT tesztadat.</p>','status'=>$status,'approval'=>$approval,'publisher'=>$published?$users[19]:null,'featured'=>$i<=3?1:0,'company'=>$company?1:0,'ack'=>$i%4===0?1:0,'publish'=>$publish,'published'=>$published,'archived'=>$status==='archived'?$created:null,'created'=>$created]);$newsId=$this->id($p,'news','slug','demo-hir-'.$i);if($company){foreach($users as$user){$p->prepare("INSERT IGNORE INTO news_recipients(news_id,user_id,targeting_reasons,targeted_at) VALUES (?,?,JSON_ARRAY('company'),UTC_TIMESTAMP(6))")->execute([$newsId,$user]);}}else{$org=$i%2===0?$orgs['hr']:$orgs['it'];$p->prepare('INSERT IGNORE INTO news_target_organizational_units(news_id,organizational_unit_id,include_descendants) VALUES (?,?,1)')->execute([$newsId,$org]);foreach(array_slice($users,0,12)as$user){$p->prepare("INSERT IGNORE INTO news_recipients(news_id,user_id,targeting_reasons,targeted_at) VALUES (?,?,JSON_ARRAY('organization'),UTC_TIMESTAMP(6))")->execute([$newsId,$user]);}if($i%4===1){$group=array_values($groups)[$i%count($groups)];$p->prepare('INSERT IGNORE INTO news_target_groups(news_id,group_id) VALUES (?,?)')->execute([$newsId,$group]);}if($i%5===1){$targetUser=$users[($i+20)%count($users)];$p->prepare('INSERT IGNORE INTO news_target_users(news_id,user_id) VALUES (?,?)')->execute([$newsId,$targetUser]);$p->prepare("INSERT INTO news_recipients(news_id,user_id,targeting_reasons,targeted_at) VALUES (?,?,JSON_ARRAY('user'),UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE targeting_reasons=JSON_ARRAY_APPEND(targeting_reasons,'$','user')")->execute([$newsId,$targetUser]);}}if($published){foreach(array_slice($users,0,$i%12)as$user){$p->prepare('INSERT INTO news_reads(news_id,user_id,first_read_at,last_read_at,read_count) VALUES (?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),1) ON DUPLICATE KEY UPDATE last_read_at=VALUES(last_read_at)')->execute([$newsId,$user]);if($i%4===0&&$user%2===0){$p->prepare('INSERT IGNORE INTO news_acknowledgements(news_id,user_id,acknowledged_at) VALUES (?,?,UTC_TIMESTAMP(6))')->execute([$newsId,$user]);}}}}
        return 20;
    }

    /** @param array<int,int> $users @param array<string,int> $orgs @return array<string,mixed> */
    private function ticketConfiguration(PDO $p,array $users,array $orgs): array
    {
        $categories=['hr'=>['HR',$orgs['hr'],['Bérszámfejtés','Toborzás','Munkáltatói igazolás','Cafeteria','Képzés']],'it'=>['IT',$orgs['it'],['Hardver','Szoftver','Jogosultság','Hálózat','Fejlesztési igény']],'facility'=>['Facility',$orgs['facility'],['Világítás','Klíma','Épület','Eszközhiba']],'procurement'=>['Beszerzés',$orgs['procurement'],['Beszerzési igény','Szállító','Megrendelés']]];$workflow=(int)$p->query("SELECT id FROM ticket_workflows WHERE code='default' LIMIT 1")->fetchColumn();$categoryIds=[];$subcategoryIds=[];
        foreach($categories as$key=>[$name,$owner,$subs]){$code='demo_'.$key;$p->prepare('INSERT INTO ticket_categories(owner_organizational_unit_id,code,name_hu,name_en,sort_order,default_workflow_id,is_active) VALUES (?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE owner_organizational_unit_id=VALUES(owner_organizational_unit_id),name_hu=VALUES(name_hu),is_active=1')->execute([$owner,$code,$name,$name,count($categoryIds)*10,$workflow]);$categoryIds[$key]=$this->id($p,'ticket_categories','code',$code);foreach($subs as$index=>$sub){$subCode='demo_'.$key.'_'.($index+1);$p->prepare('INSERT INTO ticket_subcategories(category_id,code,name_hu,name_en,is_active) VALUES (?,?,?,?,1) ON DUPLICATE KEY UPDATE category_id=VALUES(category_id),name_hu=VALUES(name_hu),is_active=1')->execute([$categoryIds[$key],$subCode,$sub,$sub]);$subcategoryIds[$key][$index]=$this->id($p,'ticket_subcategories','code',$subCode);}}
        $queueDefs=['hr'=>['HR Support',$orgs['hr'],0,1],'it'=>['IT Support',$orgs['it'],1,7],'development'=>['IT Development',$orgs['development'],1,9],'facility'=>['Facility Support',$orgs['facility'],1,13],'procurement'=>['Procurement Support',$orgs['procurement'],0,17]];$queues=[];foreach($queueDefs as$key=>[$name,$org,$restricted,$agent]){$code='demo_'.$key.'_support';$p->prepare('INSERT INTO ticket_queues(organizational_unit_id,code,name_hu,name_en,description,is_restricted_capable,is_active,created_at,updated_at) VALUES (?,?,?,?,?,?,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE name_hu=VALUES(name_hu),organizational_unit_id=VALUES(organizational_unit_id),is_restricted_capable=VALUES(is_restricted_capable),is_active=1')->execute([$org,$code,$name,$name,'Demo queue',$restricted]);$queues[$key]=$this->id($p,'ticket_queues','code',$code);$p->prepare('INSERT INTO ticket_queue_agents(queue_id,user_id,can_view_restricted,is_manager,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE can_view_restricted=VALUES(can_view_restricted),is_manager=VALUES(is_manager)')->execute([$queues[$key],$users[$agent],$restricted,$agent===0||$agent===17?1:0]);}
        $p->prepare("INSERT INTO business_calendars(code,name,timezone,weekly_schedule,is_default) VALUES ('demo_business','Demo munkanaptár','Europe/Budapest',?,0) ON DUPLICATE KEY UPDATE weekly_schedule=VALUES(weekly_schedule)")->execute(['{"1":["08:00","16:00"],"2":["08:00","16:00"],"3":["08:00","16:00"],"4":["08:00","16:00"],"5":["08:00","16:00"]}']);$calendar=$this->id($p,'business_calendars','code','demo_business');$policies=[];foreach(['hr','it','facility']as$i=>$key){$name='Demo '.strtoupper($key).' SLA';$query=$p->prepare('SELECT id FROM ticket_sla_policies WHERE name=?');$query->execute([$name]);$policy=$query->fetchColumn();if($policy===false){$p->prepare('INSERT INTO ticket_sla_policies(name,destination_organizational_unit_id,category_id,business_calendar_id,priority_order,warning_percent,is_active) VALUES (?,?,?,?,?,80,1)')->execute([$name,$orgs[$key],$categoryIds[$key],$calendar,10+$i]);$policy=(int)$p->lastInsertId();}$policies[$key]=(int)$policy;foreach(['critical'=>[60,240],'high'=>[240,480],'normal'=>[480,1440],'low'=>[960,2400]]as$priority=>[$response,$resolution]){$priorityId=(int)$p->query("SELECT id FROM ticket_priorities WHERE code=".$p->quote($priority))->fetchColumn();$p->prepare('INSERT INTO ticket_sla_targets(policy_id,priority_id,response_minutes,resolution_minutes) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE response_minutes=VALUES(response_minutes),resolution_minutes=VALUES(resolution_minutes)')->execute([$policy,$priorityId,$response,$resolution]);}}
        $templateDefinitions=[
            ['it',2,'IT jogosultságigénylés',['system_name'=>['text','Rendszer neve'],'access_type'=>['single_select','Jogosultság típusa'],'affected_user'=>['user','Érintett felhasználó'],'justification'=>['textarea','Indoklás'],'required_date'=>['date','Szükséges dátum']]],
            ['it',0,'IT hardverhiba',['device'=>['single_select','Eszköz'],'asset_tag'=>['text','Asset tag'],'location'=>['organizational_unit','Helyszín'],'issue_description'=>['textarea','Hiba leírása'],'urgency'=>['single_select','Sürgősség']]],
            ['hr',2,'HR igazolás',['certificate_type'=>['single_select','Igazolás típusa'],'language'=>['single_select','Nyelv'],'copies'=>['number','Példányszám'],'required_date'=>['date','Szükséges dátum'],'note'=>['textarea','Megjegyzés']]],
            ['facility',3,'Facility hiba',['building'=>['single_select','Épület'],'room'=>['text','Helyiség'],'issue_type'=>['single_select','Hibatípus'],'description'=>['textarea','Leírás'],'access_allowed'=>['checkbox','Belépés engedélyezett']]],
        ];
        $selectOptionDefinitions=[
            'access_type'=>['read'=>['Olvasási hozzáférés','Read access'],'write'=>['Írási hozzáférés','Write access'],'admin'=>['Adminisztrátori hozzáférés','Administrator access']],
            'device'=>['laptop'=>['Laptop','Laptop'],'desktop'=>['Asztali gép','Desktop computer'],'monitor'=>['Monitor','Monitor'],'mobile'=>['Mobiltelefon','Mobile phone']],
            'urgency'=>['normal'=>['Normál','Normal'],'urgent'=>['Sürgős','Urgent'],'critical'=>['Kritikus','Critical']],
            'certificate_type'=>['employment'=>['Munkáltatói igazolás','Employment certificate'],'income'=>['Jövedelemigazolás','Income certificate'],'other'=>['Egyéb','Other']],
            'language'=>['hu'=>['Magyar','Hungarian'],'en'=>['Angol','English'],'bilingual'=>['Kétnyelvű','Bilingual']],
            'building'=>['a'=>['Főépület','Main building'],'b'=>['72A','72A'],'c'=>['36-os épület','Building 36']],
            'issue_type'=>['power'=>['Áramkimaradás','Power outage'],'pipe'=>['Csőtörés','Pipe burst'],'voltage'=>['Feszültségingadozás','Voltage fluctuation']],
        ];
        $templates=[];foreach($templateDefinitions as[$key,$subIndex,$name,$fields]){$category=$categoryIds[$key];$subcategory=$subcategoryIds[$key][$subIndex];$find=$p->prepare('SELECT id FROM ticket_form_templates WHERE category_id=? AND subcategory_id=? AND version=1');$find->execute([$category,$subcategory]);$template=$find->fetchColumn();if($template===false){$p->prepare('INSERT INTO ticket_form_templates(category_id,subcategory_id,version,name,is_active,published_at,created_by,created_at) VALUES (?,?,1,?,1,UTC_TIMESTAMP(6),?,UTC_TIMESTAMP(6))')->execute([$category,$subcategory,$name,$users[6]]);$template=(int)$p->lastInsertId();}$templates[]=(int)$template;$sort=10;foreach($fields as$fieldKey=>[$type,$label]){$fieldCode='demo_'.$fieldKey;$p->prepare('INSERT INTO ticket_form_fields(template_id,field_key,field_type,label_hu,label_en,is_required,sort_order,validation_rules) VALUES (?,?,?,?,?,1,?,?) ON DUPLICATE KEY UPDATE label_hu=VALUES(label_hu),label_en=VALUES(label_en),field_type=VALUES(field_type),sort_order=VALUES(sort_order)')->execute([$template,$fieldCode,$type,$label,$label,$sort,'{}']);if(isset($selectOptionDefinitions[$fieldKey])){$fieldQuery=$p->prepare('SELECT id FROM ticket_form_fields WHERE template_id=? AND field_key=?');$fieldQuery->execute([$template,$fieldCode]);$fieldId=(int)$fieldQuery->fetchColumn();$optionSort=10;foreach($selectOptionDefinitions[$fieldKey]as$optionKey=>[$labelHu,$labelEn]){$p->prepare('INSERT INTO ticket_field_options(field_id,option_key,label_hu,label_en,sort_order,is_active) VALUES (?,?,?,?,?,1) ON DUPLICATE KEY UPDATE label_hu=VALUES(label_hu),label_en=VALUES(label_en),sort_order=VALUES(sort_order),is_active=1')->execute([$fieldId,$optionKey,$labelHu,$labelEn,$optionSort]);$optionSort+=10;}}$sort+=10;}}
        $routes=[];foreach([['it',2,'it'],['it',4,'development'],['hr',0,'hr'],['facility',null,'facility']]as$i=>[$key,$subIndex,$queueKey]){$name='Demo routing '.($i+1);$find=$p->prepare('SELECT id FROM ticket_routing_rules WHERE name=?');$find->execute([$name]);$route=$find->fetchColumn();if($route===false){$subcategory=$subIndex===null?null:$subcategoryIds[$key][$subIndex];$p->prepare('INSERT INTO ticket_routing_rules(name,priority_order,category_id,subcategory_id,destination_organizational_unit_id,queue_id,default_priority_id,sla_policy_id,is_active,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))')->execute([$name,10+$i,$categoryIds[$key],$subcategory,$orgs[$queueKey==='development'?'development':$key],$queues[$queueKey],(int)$p->query("SELECT id FROM ticket_priorities WHERE code='normal'")->fetchColumn(),$policies[$key]??$policies['it']]);$route=(int)$p->lastInsertId();}$routes[]=(int)$route;}
        return['categories'=>$categoryIds,'subcategories'=>$subcategoryIds,'queues'=>$queues,'templates'=>$templates,'routes'=>$routes,'policies'=>$policies,'calendar'=>$calendar,'workflow'=>$workflow];
    }

    /** @param array<int,int> $users @param array<string,int> $orgs @param array<string,mixed> $config */
    private function tickets(PDO $p,array $users,array $orgs,array $config): int
    {
        $statusCodes=['open','assigned','in_progress','waiting','resolved','closed','cancelled'];
        $priorityCodes=['low','normal','high','critical'];$status=[];$priority=[];
        foreach($statusCodes as$code){$status[$code]=(int)$p->query("SELECT id FROM ticket_statuses WHERE code=".$p->quote($code))->fetchColumn();}
        foreach($priorityCodes as$code){$priority[$code]=(int)$p->query("SELECT id FROM ticket_priorities WHERE code=".$p->quote($code))->fetchColumn();}
        $categoryKeys=array_keys($config['categories']);$organizationIds=array_values($orgs);
        for($i=1;$i<=80;$i++){
            $public='DEMO-2026-'.str_pad((string)$i,5,'0',STR_PAD_LEFT);
            if($this->optionalId($p,'tickets','public_id',$public)!==null){continue;}
            $key=$categoryKeys[$i%count($categoryKeys)];$category=$config['categories'][$key];$subList=$config['subcategories'][$key];$subPosition=$i%count($subList);$subcategory=$subList[$subPosition];
            $routeKey=$key==='it'&&$subPosition===4?'development':$key;$statusCode=$statusCodes[$i%count($statusCodes)];$priorityCode=$priorityCodes[$i%count($priorityCodes)];
            $requester=$users[$i%count($users)];$requesterOrg=$organizationIds[$i%count($organizationIds)];$destination=$orgs[$routeKey]??$orgs[$key];$queue=$config['queues'][$routeKey]??$config['queues'][$key]??$config['queues']['it'];
            $assignee=in_array($statusCode,['open','cancelled'],true)?null:$users[$routeKey==='hr'?1:($routeKey==='facility'?13:($routeKey==='development'?9:7))];$restricted=$i%13===0;
            $created=gmdate('Y-m-d H:i:s',time()-(($i*2)%150)*86400-($i%12)*3600);$resolved=in_array($statusCode,['resolved','closed'],true)?gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+($i%5+1)*86400):null;$closed=$statusCode==='closed'?gmdate('Y-m-d H:i:s',strtotime((string)$resolved.' UTC')+86400):null;$cancelled=$statusCode==='cancelled'?gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+7200):null;
            $p->prepare('INSERT INTO tickets(public_id,title,description,creator_user_id,requester_user_id,requester_organizational_unit_id,destination_organizational_unit_id,queue_id,visibility,assignee_user_id,category_id,subcategory_id,priority_id,status_id,workflow_id,due_at,resolved_at,closed_at,cancelled_at,cancelled_by_user_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$public,'Demo '.$key.' ticket '.$i,'Valószerű UAT ticket leírás legalább tíz karakterrel.',$requester,$requester,$requesterOrg,$destination,$queue,$restricted?'restricted':'normal',$assignee,$category,$subcategory,$priority[$priorityCode],$status[$statusCode],$config['workflow'],gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+3*86400),$resolved,$closed,$cancelled,$cancelled?$requester:null,$created,$closed??$resolved??$created]);
            $ticket=(int)$p->lastInsertId();$policy=$config['policies'][$key]??$config['policies']['it'];$response=gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+($i%10+1)*3600);$responseDue=gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+8*3600);$resolutionDue=gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+3*86400);$pause=$statusCode==='waiting'?14400:0;
            $p->prepare('INSERT INTO ticket_sla_instances(ticket_id,policy_id,business_calendar_id,response_target_minutes,resolution_target_minutes,response_due_at,resolution_due_at,first_response_at,resolved_at,response_breached_at,resolution_breached_at,accumulated_pause_seconds,response_pause_seconds,resolution_pause_seconds,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$ticket,$policy,$config['calendar'],480,1440,$responseDue,$resolutionDue,$response,$resolved,strtotime($response.' UTC')>strtotime($responseDue.' UTC')?$response:null,$resolved&&strtotime($resolved.' UTC')>strtotime($resolutionDue.' UTC')?$resolved:null,$pause,$pause,$pause,$created]);
            $history=$p->prepare('INSERT INTO ticket_history(ticket_id,actor_user_id,event_type,field_name,old_value,new_value,occurred_at) VALUES (?,?,?,?,?,?,?)');$history->execute([$ticket,$requester,'ticket_created',null,null,json_encode(['public_id'=>$public]),$created]);
            if($assignee){$history->execute([$ticket,$assignee,'ticket_assigned','assignee_user_id',json_encode(['id'=>null]),json_encode(['id'=>$assignee]),gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+1800)]);}
            if(in_array($statusCode,['waiting','resolved','closed'],true)){$history->execute([$ticket,$assignee,'status_changed','status',json_encode(['code'=>'in_progress']),json_encode(['code'=>$statusCode==='waiting'?'waiting':'resolved']),gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+86400)]);}
            if($i%17===0){$history->execute([$ticket,$assignee,'ticket_reopened','status',json_encode(['code'=>'resolved']),json_encode(['code'=>'in_progress']),gmdate('Y-m-d H:i:s',strtotime($created.' UTC')+2*86400)]);}
            if($i%3===0){$this->demoWatcher($p,$ticket,$users[22],$assignee??$requester,$restricted);}
            if($i%10===0){$this->demoWatcher($p,$ticket,$users[18],$assignee??$requester,$restricted);$p->prepare("INSERT INTO audit_logs(actor_user_id,event_type,entity_type,entity_id,new_values,metadata,occurred_at) VALUES (?,'ticket.watcher_added_outside_scope','ticket',?,JSON_OBJECT('user_id',?),JSON_OBJECT('outside_scope',true,'demo_seed',true),UTC_TIMESTAMP(6))")->execute([$assignee??$requester,(string)$ticket,$users[18]]);}
        }
        return 80;
    }

    private function demoWatcher(PDO $p,int $ticket,int $user,int $grantedBy,bool $restricted): void
    {
        if($restricted){$p->prepare('INSERT IGNORE INTO ticket_explicit_access(ticket_id,user_id,granted_by,created_at) VALUES (?,?,?,UTC_TIMESTAMP(6))')->execute([$ticket,$user,$grantedBy]);}
        $p->prepare('INSERT IGNORE INTO ticket_watchers(ticket_id,user_id,created_at) VALUES (?,?,UTC_TIMESTAMP(6))')->execute([$ticket,$user]);
    }

    /** @param array<int,int> $users @param array<string,int> $orgs */
    private function events(PDO $p,array $users,array $orgs): int
    {
        $categoryNames=['HR képzés','EHS oktatás','IT workshop','Vállalati esemény','Onboarding','Vezetői tájékoztató'];$categories=[];foreach($categoryNames as$i=>$name){$code='demo_event_'.($i+1);$p->prepare('INSERT INTO event_categories(code,name_hu,name_en,description,sort_order,is_active) VALUES (?,?,?,?,?,1) ON DUPLICATE KEY UPDATE name_hu=VALUES(name_hu),is_active=1')->execute([$code,$name,$name,'Demo event kategória',$i*10]);$categories[]=$this->id($p,'event_categories','code',$code);}$statuses=['published','published','published','draft','scheduled','cancelled','completed'];
        for($i=1;$i<=20;$i++){$public='DEMO-EVT-'.str_pad((string)$i,4,'0',STR_PAD_LEFT);$existing=$this->optionalId($p,'events','public_id',$public);if($existing!==null)continue;$status=$statuses[$i%count($statuses)];$offset=($i-7)*4;$start=gmdate('Y-m-d H:i:s',time()+$offset*86400);$end=gmdate('Y-m-d H:i:s',strtotime($start.' UTC')+7200);$owner=$i%3===0?$orgs['ehs']:($i%2===0?$orgs['hr']:$orgs['it']);$organizer=$i%3===0?$users[21]:($i%2===0?$users[2]:$users[6]);$published=in_array($status,['published','completed','cancelled'],true)?gmdate('Y-m-d H:i:s',strtotime($start.' UTC')-10*86400):null;$p->prepare('INSERT INTO events(public_id,category_id,owner_organizational_unit_id,organizer_user_id,title,summary,language,description,location,starts_at,ends_at,registration_deadline,max_attendees,status,publish_at,published_by,published_at,cancelled_by,cancelled_at,cancellation_reason,is_company_wide,registration_enabled,registration_open_at,registration_company_wide,waitlist_enabled,recurrence_type,reminder_24h,reminder_1h,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$public,$categories[$i%count($categories)],$owner,$organizer,'Demo esemény '.$i,'UAT esemény összefoglaló.',$i%5===0?'en':'hu','<p>Fejlesztői/UAT tesztesemény.</p>','Demo tárgyaló',$start,$end,gmdate('Y-m-d H:i:s',strtotime($start.' UTC')-86400),$i%4===0?5:20,$status,$status==='scheduled'?gmdate('Y-m-d H:i:s',time()+86400):$published,$published?$organizer:null,$published,$status==='cancelled'?$organizer:null,$status==='cancelled'?gmdate('Y-m-d H:i:s',time()-3600):null,$status==='cancelled'?'Demo lemondási ok':null,$i%3===0?1:0,$i%5===0?0:1,$published,$i%3===0?1:0,$i%4===0?1:0,'none',1,1,gmdate('Y-m-d H:i:s',strtotime($start.' UTC')-20*86400),gmdate('Y-m-d H:i:s')]);$event=(int)$p->lastInsertId();$occStatus=$status==='cancelled'?'cancelled':($status==='completed'?'completed':'scheduled');$p->prepare('INSERT INTO event_occurrences(event_id,sequence_no,starts_at,ends_at,status,cancellation_reason) VALUES (?,1,?,?,?,?)')->execute([$event,$start,$end,$occStatus,$status==='cancelled'?'Demo lemondási ok':null]);$occurrence=(int)$p->lastInsertId();foreach($users as$user){$p->prepare("INSERT IGNORE INTO event_audience_recipients(event_id,user_id,audience_type,targeting_reasons,targeted_at) VALUES (?,?,'visibility',JSON_ARRAY('demo'),UTC_TIMESTAMP(6))")->execute([$event,$user]);if($i%5!==0){$p->prepare("INSERT IGNORE INTO event_audience_recipients(event_id,user_id,audience_type,targeting_reasons,targeted_at) VALUES (?,?,'registration',JSON_ARRAY('demo'),UTC_TIMESTAMP(6))")->execute([$event,$user]);}}if($i%5!==0){for($u=0;$u<min(8,count($users));$u++){$regStatus=$i%4===0&&in_array($u,[5,6],true)?'waitlisted':($u===7?'cancelled':'registered');$attendance=$status==='completed'?($u%4===0?'no_show':'attended'):'unknown';$p->prepare('INSERT INTO event_registrations(event_id,occurrence_id,user_id,status,queue_position,registered_at,waitlisted_at,cancelled_at,attendance_status,attendance_recorded_at,attendance_recorded_by,managed_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$event,$occurrence,$users[$u],$regStatus,$regStatus==='waitlisted'?$u-4:null,gmdate('Y-m-d H:i:s',strtotime($start.' UTC')-5*86400),$regStatus==='waitlisted'?gmdate('Y-m-d H:i:s',strtotime($start.' UTC')-5*86400):null,$regStatus==='cancelled'?gmdate('Y-m-d H:i:s',strtotime($start.' UTC')-4*86400):null,$attendance,$attendance!=='unknown'?$end:null,$attendance!=='unknown'?$organizer:null,$organizer]);}}
        }
        foreach([4,8,12,16] as$eventNumber){$event=$this->optionalId($p,'events','public_id','DEMO-EVT-'.str_pad((string)$eventNumber,4,'0',STR_PAD_LEFT));if($event===null){continue;}$repair=$p->prepare("UPDATE event_registrations SET status='waitlisted',queue_position=?,waitlisted_at=COALESCE(waitlisted_at,UTC_TIMESTAMP(6)),cancelled_at=NULL WHERE event_id=? AND user_id=?");$repair->execute([2,$event,$users[6]]);$repair->execute([1,$event,$users[5]]);}
        return 20;
    }

    private function reset(PDO $p): void
    {
        $p->exec("DELETE FROM audit_logs WHERE JSON_EXTRACT(metadata,'$.demo_seed')=true");$p->exec("DELETE FROM events WHERE public_id LIKE 'DEMO-EVT-%'");$p->exec("DELETE FROM news WHERE slug LIKE 'demo-hir-%'");$p->exec("DELETE FROM tickets WHERE public_id LIKE 'DEMO-2026-%'");$p->exec("DELETE FROM ticket_routing_rules WHERE name LIKE 'Demo routing %'");$p->exec("DELETE f FROM ticket_form_fields f INNER JOIN ticket_form_templates t ON t.id=f.template_id INNER JOIN ticket_categories c ON c.id=t.category_id WHERE c.code LIKE 'demo\_%'");$p->exec("DELETE t FROM ticket_form_templates t INNER JOIN ticket_categories c ON c.id=t.category_id WHERE c.code LIKE 'demo\_%'");$p->exec("DELETE FROM ticket_sla_policies WHERE name LIKE 'Demo % SLA'");$p->exec("DELETE FROM business_calendars WHERE code='demo_business'");$p->exec("DELETE FROM ticket_queues WHERE code LIKE 'demo\_%'");$p->exec("DELETE FROM ticket_subcategories WHERE code LIKE 'demo\_%'");$p->exec("DELETE FROM ticket_categories WHERE code LIKE 'demo\_%'");$p->exec("DELETE FROM event_categories WHERE code LIKE 'demo_event_%'");$p->exec("DELETE FROM news_categories WHERE code LIKE 'demo\_%'");$p->exec("DELETE FROM user_groups WHERE code LIKE 'demo\_%'");$p->exec("DELETE FROM users WHERE username LIKE 'demo.user%'");$p->exec("UPDATE organizational_units SET parent_id=NULL WHERE code LIKE 'demo\_%'");$p->exec("DELETE FROM organizational_units WHERE code LIKE 'demo\_%'");
    }

    private function assign(PDO $p,int $user,string $role,?int $org=null): void{$p->prepare("INSERT IGNORE INTO user_role_assignments(user_id,role_id,scope_type,scope_organizational_unit_id,created_at) SELECT ?,id,?,?,UTC_TIMESTAMP(6) FROM roles WHERE code=? AND is_active=1")->execute([$user,$org===null?'global':'organizational_unit',$org,$role]);}
    private function id(PDO $p,string $table,string $column,string $value): int{return$this->optionalId($p,$table,$column,$value)??throw new RuntimeException("Demo seed lookup failed: {$table}.{$column}");}
    private function optionalId(PDO $p,string $table,string $column,string $value): ?int{if(!preg_match('/^[a-z_]+$/',$table.$column)){throw new RuntimeException('Unsafe demo seed lookup.');}$q=$p->prepare("SELECT id FROM {$table} WHERE {$column}=? LIMIT 1");$q->execute([$value]);$id=$q->fetchColumn();return$id===false?null:(int)$id;}
}
