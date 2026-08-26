<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Repositories;

use Intranet\Core\Database\Connection;

final class TicketConfigRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<array<string, mixed>> */
    public function categories(bool $activeOnly = false): array
    {
        $sql = 'SELECT c.*, ou.name owner_name, w.name workflow_name FROM ticket_categories c INNER JOIN organizational_units ou ON ou.id = c.owner_organizational_unit_id LEFT JOIN ticket_workflows w ON w.id = c.default_workflow_id';
        if ($activeOnly) { $sql .= ' WHERE c.is_active = 1 AND ou.is_active = 1'; }
        return $this->connection->pdo()->query($sql . ' ORDER BY c.sort_order, c.name_hu')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function subcategories(?int $categoryId = null, bool $activeOnly = false): array
    {
        $sql = 'SELECT s.*, c.name_hu category_name FROM ticket_subcategories s INNER JOIN ticket_categories c ON c.id = s.category_id WHERE 1=1';
        $parameters = [];
        if ($categoryId !== null) { $sql .= ' AND s.category_id = :category'; $parameters['category'] = $categoryId; }
        if ($activeOnly) { $sql .= ' AND s.is_active = 1 AND c.is_active = 1'; }
        $query = $this->connection->pdo()->prepare($sql . ' ORDER BY c.sort_order, c.name_hu, s.name_hu');
        $query->execute($parameters);
        return $query->fetchAll();
    }

    public function subcategoryBelongsTo(int $subcategoryId, int $categoryId, bool $activeOnly = true): bool
    {
        $sql = 'SELECT 1 FROM ticket_subcategories s INNER JOIN ticket_categories c ON c.id=s.category_id WHERE s.id=:subcategory AND s.category_id=:category';
        if ($activeOnly) { $sql .= ' AND s.is_active=1 AND c.is_active=1'; }
        $query = $this->connection->pdo()->prepare($sql . ' LIMIT 1');
        $query->execute(['subcategory' => $subcategoryId, 'category' => $categoryId]);
        return $query->fetchColumn() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function priorities(bool $activeOnly = false): array
    {
        return $this->connection->pdo()->query('SELECT * FROM ticket_priorities' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function statuses(bool $activeOnly = false): array
    {
        return $this->connection->pdo()->query('SELECT * FROM ticket_statuses' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function waitingReasons(bool $activeOnly = false): array
    {
        return $this->connection->pdo()->query('SELECT * FROM ticket_waiting_reasons' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name_hu')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function workflows(bool $activeOnly = false): array
    {
        return $this->connection->pdo()->query('SELECT * FROM ticket_workflows' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY is_default DESC, name')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function transitions(?int $workflowId = null): array
    {
        $sql = 'SELECT tr.*, fs.code from_code, COALESCE(fs.name_hu, fs.code) from_name, ts.code to_code, COALESCE(ts.name_hu, ts.code) to_name, w.name workflow_name FROM ticket_workflow_transitions tr INNER JOIN ticket_statuses fs ON fs.id=tr.from_status_id INNER JOIN ticket_statuses ts ON ts.id=tr.to_status_id INNER JOIN ticket_workflows w ON w.id=tr.workflow_id';
        $parameters = [];
        if ($workflowId !== null) { $sql .= ' WHERE tr.workflow_id=:workflow'; $parameters['workflow'] = $workflowId; }
        $query = $this->connection->pdo()->prepare($sql . ' ORDER BY w.name, fs.sort_order, ts.sort_order');
        $query->execute($parameters);
        return $query->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function transition(int $workflowId, int $fromStatusId, int $toStatusId): ?array
    {
        $query = $this->connection->pdo()->prepare('SELECT tr.*,fs.code from_code,COALESCE(fs.name_hu,fs.code) from_name,ts.code to_code,COALESCE(ts.name_hu,ts.code) to_name FROM ticket_workflow_transitions tr INNER JOIN ticket_statuses fs ON fs.id=tr.from_status_id INNER JOIN ticket_statuses ts ON ts.id=tr.to_status_id WHERE tr.workflow_id=:workflow AND tr.from_status_id=:source AND tr.to_status_id=:target AND tr.is_active=1 LIMIT 1');
        $query->execute(['workflow' => $workflowId, 'source' => $fromStatusId, 'target' => $toStatusId]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    public function queues(bool $activeOnly = false): array
    {
        $sql = 'SELECT q.*, ou.name organizational_unit_name, (SELECT COUNT(*) FROM ticket_queue_agents qa WHERE qa.queue_id=q.id) agent_count FROM ticket_queues q INNER JOIN organizational_units ou ON ou.id=q.organizational_unit_id';
        if ($activeOnly) { $sql .= ' WHERE q.is_active=1 AND ou.is_active=1'; }
        return $this->connection->pdo()->query($sql . ' ORDER BY ou.name, q.name_hu')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function queueAgents(?int $queueId = null): array
    {
        $sql = 'SELECT qa.*, u.display_name, u.email, q.name_hu queue_name FROM ticket_queue_agents qa INNER JOIN users u ON u.id=qa.user_id INNER JOIN ticket_queues q ON q.id=qa.queue_id';
        $parameters = [];
        if ($queueId !== null) { $sql .= ' WHERE qa.queue_id=:queue'; $parameters['queue'] = $queueId; }
        $query = $this->connection->pdo()->prepare($sql . ' ORDER BY q.name_hu, u.display_name');
        $query->execute($parameters);
        return $query->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function organizationalUnits(bool $activeOnly = false): array
    {
        return $this->connection->pdo()->query('SELECT id,parent_id,code,name,type,ticket_prefix,is_active FROM organizational_units' . ($activeOnly ? ' WHERE is_active=1' : '') . ' ORDER BY name')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function users(bool $activeOnly = true): array
    {
        return $this->connection->pdo()->query("SELECT id,display_name,email,status FROM users" . ($activeOnly ? " WHERE status='active'" : '') . ' ORDER BY display_name')->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function userOrganizations(int $userId): array
    {
        $q=$this->connection->pdo()->prepare('SELECT ou.*,uo.is_primary FROM user_organizational_units uo INNER JOIN organizational_units ou ON ou.id=uo.organizational_unit_id WHERE uo.user_id=:user AND ou.is_active=1 AND (uo.valid_from IS NULL OR uo.valid_from<=UTC_TIMESTAMP(6)) AND (uo.valid_until IS NULL OR uo.valid_until>UTC_TIMESTAMP(6)) ORDER BY uo.is_primary DESC,ou.name');$q->execute(['user'=>$userId]);return$q->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function templates(?int $categoryId = null): array
    {
        $sql = 'SELECT ft.*, c.name_hu category_name, s.name_hu subcategory_name, u.display_name creator_name FROM ticket_form_templates ft INNER JOIN ticket_categories c ON c.id=ft.category_id LEFT JOIN ticket_subcategories s ON s.id=ft.subcategory_id INNER JOIN users u ON u.id=ft.created_by';
        $parameters = [];
        if ($categoryId !== null) { $sql .= ' WHERE ft.category_id=:category'; $parameters['category'] = $categoryId; }
        $query = $this->connection->pdo()->prepare($sql . ' ORDER BY c.name_hu, s.name_hu, ft.version DESC');
        $query->execute($parameters);
        return $query->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function allFields(): array
    {
        $fields=$this->connection->pdo()->query('SELECT f.*,t.name template_name FROM ticket_form_fields f INNER JOIN ticket_form_templates t ON t.id=f.template_id ORDER BY t.name,f.sort_order')->fetchAll();
        $query=$this->connection->pdo()->prepare('SELECT * FROM ticket_field_options WHERE field_id=:field ORDER BY sort_order,id');
        foreach($fields as&$field){$query->execute(['field'=>$field['id']]);$options=$query->fetchAll();if($options===[]){$options=$this->legacyOptionRows($field);if($options!==[]){$field['validation_rules']='{}';}}$field['options_json']=$this->optionsJson($options);}unset($field);return$fields;
    }
    /** @return list<array<string,mixed>> */
    public function allOptions(): array { return $this->connection->pdo()->query('SELECT o.*,f.label_hu field_name FROM ticket_field_options o INNER JOIN ticket_form_fields f ON f.id=o.field_id ORDER BY f.label_hu,o.sort_order')->fetchAll(); }

    /** @return array<string, mixed>|null */
    public function activeTemplate(int $categoryId, ?int $subcategoryId): ?array
    {
        $sql = 'SELECT * FROM ticket_form_templates WHERE category_id=:category AND is_active=1 AND ' . ($subcategoryId === null ? 'subcategory_id IS NULL' : 'subcategory_id=:subcategory') . ' ORDER BY version DESC LIMIT 1';
        $query = $this->connection->pdo()->prepare($sql);
        $parameters = ['category' => $categoryId];
        if ($subcategoryId !== null) { $parameters['subcategory'] = $subcategoryId; }
        $query->execute($parameters);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    public function templateFields(int $templateId): array
    {
        $query = $this->connection->pdo()->prepare('SELECT * FROM ticket_form_fields WHERE template_id=:template ORDER BY sort_order,id');
        $query->execute(['template' => $templateId]);
        $fields = $query->fetchAll();
        $optionQuery = $this->connection->pdo()->prepare('SELECT * FROM ticket_field_options WHERE field_id=:field AND is_active=1 ORDER BY sort_order,id');
        foreach ($fields as &$field) { $optionQuery->execute(['field' => $field['id']]); $field['options'] = $optionQuery->fetchAll();if($field['options']===[]){$field['options']=$this->legacyOptionRows($field);} }
        unset($field);
        return $fields;
    }

    /** @param list<array<string,mixed>> $options */
    private function optionsJson(array $options): string
    {
        $map=[];foreach($options as$option){if(!(bool)($option['is_active']??true)){continue;}$hu=(string)($option['label_hu']??'');$en=(string)($option['label_en']??$hu);$map[(string)$option['option_key']]=$hu===$en?$hu:['hu'=>$hu,'en'=>$en];}return json_encode($map,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string,mixed> $field @return list<array<string,mixed>> */
    private function legacyOptionRows(array $field): array
    {
        if(!in_array((string)($field['field_type']??''),['single_select','multi_select'],true)){return[];}$json=trim((string)($field['validation_rules']??''));if($json===''||$json==='{}'){return[];}
        try{$decoded=json_decode($json,true,512,JSON_THROW_ON_ERROR);}catch(\Throwable){return[];}if(!is_array($decoded)||array_is_list($decoded)||$decoded===[]||array_intersect(array_keys($decoded),['min','max','regex','required','min_length','max_length'])!==[]){return[];}
        $rows=[];$sort=10;foreach($decoded as$key=>$labels){$optionKey=strtolower(trim((string)$key));if(!preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/',$optionKey)){return[];}if(is_string($labels)){$hu=trim($labels);$en=$hu;}elseif(is_array($labels)){$hu=trim((string)($labels['hu']??''));$en=trim((string)($labels['en']??$hu));}else{return[];}if($hu===''||$en===''){return[];}$rows[]=['option_key'=>$optionKey,'label_hu'=>$hu,'label_en'=>$en,'sort_order'=>$sort,'is_active'=>1];$sort+=10;}return$rows;
    }

    /** @return array<string, mixed>|null */
    public function category(int $id): ?array
    {
        $query = $this->connection->pdo()->prepare('SELECT * FROM ticket_categories WHERE id=:id LIMIT 1'); $query->execute(['id'=>$id]); $row=$query->fetch(); return is_array($row)?$row:null;
    }

    /** @return array<string, mixed>|null */
    public function routing(int $categoryId, ?int $subcategoryId, int $sourceOrgId, int $requestedDestinationOrgId, ?int $priorityId): ?array
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT rr.* FROM ticket_routing_rules rr WHERE rr.is_active=1 '
            . 'AND (rr.category_id IS NULL OR rr.category_id=:category) '
            . 'AND (rr.subcategory_id IS NULL OR rr.subcategory_id=:subcategory) '
            . 'AND (rr.source_organizational_unit_id IS NULL OR rr.source_organizational_unit_id=:source_org) '
            . 'AND (rr.requested_destination_organizational_unit_id IS NULL OR rr.requested_destination_organizational_unit_id=:destination_org) '
            . 'AND (rr.priority_id IS NULL OR rr.priority_id=:priority) '
            . 'ORDER BY rr.priority_order, (rr.subcategory_id IS NOT NULL) DESC, (rr.category_id IS NOT NULL) DESC LIMIT 1',
        );
        $query->execute(['category'=>$categoryId,'subcategory'=>$subcategoryId,'source_org'=>$sourceOrgId,'destination_org'=>$requestedDestinationOrgId,'priority'=>$priorityId]);
        $row=$query->fetch(); return is_array($row)?$row:null;
    }

    /** @return list<array<string, mixed>> */
    public function routingRules(): array
    {
        return $this->connection->pdo()->query('SELECT rr.*, c.name_hu category_name, s.name_hu subcategory_name, src.name source_name, dst.name destination_name, q.name_hu queue_name, u.display_name assignee_name FROM ticket_routing_rules rr LEFT JOIN ticket_categories c ON c.id=rr.category_id LEFT JOIN ticket_subcategories s ON s.id=rr.subcategory_id LEFT JOIN organizational_units src ON src.id=rr.source_organizational_unit_id INNER JOIN organizational_units dst ON dst.id=rr.destination_organizational_unit_id LEFT JOIN ticket_queues q ON q.id=rr.queue_id LEFT JOIN users u ON u.id=rr.default_assignee_user_id ORDER BY rr.priority_order')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function calendars(): array { return $this->connection->pdo()->query('SELECT * FROM business_calendars ORDER BY is_default DESC,name')->fetchAll(); }
    /** @return list<array<string, mixed>> */
    public function holidays(?int $calendarId = null): array { $sql='SELECT h.*,c.name calendar_name FROM business_calendar_holidays h INNER JOIN business_calendars c ON c.id=h.calendar_id'; $p=[]; if($calendarId!==null){$sql.=' WHERE h.calendar_id=:calendar';$p['calendar']=$calendarId;} $q=$this->connection->pdo()->prepare($sql.' ORDER BY h.holiday_date DESC');$q->execute($p);return $q->fetchAll(); }
    /** @return list<array<string, mixed>> */
    public function slaPolicies(): array { return $this->connection->pdo()->query('SELECT sp.*,ou.name destination_name,c.name_hu category_name,bc.name calendar_name FROM ticket_sla_policies sp LEFT JOIN organizational_units ou ON ou.id=sp.destination_organizational_unit_id LEFT JOIN ticket_categories c ON c.id=sp.category_id INNER JOIN business_calendars bc ON bc.id=sp.business_calendar_id ORDER BY sp.priority_order')->fetchAll(); }
    /** @return list<array<string, mixed>> */
    public function slaTargets(): array { return $this->connection->pdo()->query('SELECT st.*,sp.name policy_name,p.name_hu priority_name FROM ticket_sla_targets st INNER JOIN ticket_sla_policies sp ON sp.id=st.policy_id INNER JOIN ticket_priorities p ON p.id=st.priority_id ORDER BY sp.priority_order,p.sort_order')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function memberships(): array { return $this->connection->pdo()->query('SELECT uo.*,u.display_name,ou.name organizational_unit_name FROM user_organizational_units uo INNER JOIN users u ON u.id=uo.user_id INNER JOIN organizational_units ou ON ou.id=uo.organizational_unit_id ORDER BY u.display_name,uo.is_primary DESC')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function groups(): array { return $this->connection->pdo()->query('SELECT g.*,(SELECT COUNT(*) FROM user_group_members gm WHERE gm.group_id=g.id) member_count FROM user_groups g ORDER BY g.name')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function groupMembers(): array { return $this->connection->pdo()->query('SELECT gm.*,g.name group_name,u.display_name FROM user_group_members gm INNER JOIN user_groups g ON g.id=gm.group_id INNER JOIN users u ON u.id=gm.user_id ORDER BY g.name,u.display_name')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function permissions(): array { return $this->connection->pdo()->query("SELECT code,description FROM permissions WHERE module='ticket' ORDER BY code")->fetchAll(); }
}
