<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Services;

use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Database\Connection;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Modules\Ticket\Exceptions\TicketValidationException;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;

final class DynamicFieldService
{
    public function __construct(private readonly Connection $connection,private readonly TicketConfigRepository $config,private readonly Authorizer $authorizer)
    {
    }

    /** @param array<string,mixed> $values @return array{template_id:?int,fields:list<array<string,mixed>>,values:array<int,mixed>} */
    public function validate(int $categoryId,?int $subcategoryId,array $values): array
    {
        $template=$this->config->activeTemplate($categoryId,$subcategoryId);
        if($template===null&&$subcategoryId!==null){$template=$this->config->activeTemplate($categoryId,null);}
        if($template===null){return ['template_id'=>null,'fields'=>[],'values'=>[]];}
        $fields=$this->config->templateFields((int)$template['id']);$errors=[];$clean=[];
        foreach($fields as $field){
            $id=(int)$field['id'];$key=(string)$field['field_key'];$value=$values[$key]??null;$type=(string)$field['field_type'];
            if($field['view_permission_code']!==null&&!$this->authorizer->canAny((string)$field['view_permission_code'])){continue;}
            $empty=$value===null||$value===''||$value===[];
            if($empty&&(bool)$field['is_required']){$errors['fields.'.$key][]='Kötelező mező.';continue;}
            if($empty){$clean[$id]=null;continue;}
            $rules=is_string($field['validation_rules'])?json_decode($field['validation_rules'],true):$field['validation_rules'];$rules=is_array($rules)?$rules:[];
            if(in_array($type,['text','textarea'],true)){
                $value=trim((string)$value);$len=mb_strlen($value);
                if(isset($rules['min'])&&$len<(int)$rules['min']){$errors['fields.'.$key][]='Túl rövid érték.';}
                if(isset($rules['max'])&&$len>(int)$rules['max']){$errors['fields.'.$key][]='Túl hosszú érték.';}
                if(isset($rules['pattern'])&&@preg_match((string)$rules['pattern'],$value)!==1){$errors['fields.'.$key][]='Az érték formátuma hibás.';}
            } elseif($type==='number'){
                if(!is_numeric($value)){$errors['fields.'.$key][]='Szám szükséges.';}else{$value=(float)$value;if(isset($rules['min'])&&$value<(float)$rules['min']){$errors['fields.'.$key][]='A szám túl kicsi.';}if(isset($rules['max'])&&$value>(float)$rules['max']){$errors['fields.'.$key][]='A szám túl nagy.';}}
            } elseif(in_array($type,['date','datetime'],true)){
                try{$value=$type==='date'?BusinessDate::date((string)$value):BusinessDate::utcDateTime((string)$value,date_default_timezone_get());}catch(\Throwable){$errors['fields.'.$key][]='Érvénytelen dátum.';}
            } elseif($type==='checkbox'){$value=in_array($value,[1,'1',true,'on'],true);}
            elseif(in_array($type,['single_select','multi_select'],true)){
                $selected=$type==='multi_select'?(is_array($value)?$value:[]):[$value];$allowed=array_map(static fn(array $o):string=>(string)$o['option_key'],$field['options']??[]);
                foreach($selected as $option){if(!in_array((string)$option,$allowed,true)){$errors['fields.'.$key][]='Érvénytelen választási lehetőség.';}}
                $value=$type==='multi_select'?array_values(array_map('strval',$selected)):(string)$value;
            } elseif($type==='user'){$value=(int)$value;if(!$this->exists('users',$value)){$errors['fields.'.$key][]='Ismeretlen felhasználó.';}}
            elseif($type==='organizational_unit'){$value=(int)$value;if(!$this->exists('organizational_units',$value)){$errors['fields.'.$key][]='Ismeretlen szervezeti egység.';}}
            $clean[$id]=$value;
        }
        if($errors!==[]){throw new TicketValidationException($errors);}
        return ['template_id'=>(int)$template['id'],'fields'=>$fields,'values'=>$clean];
    }

    /** @param list<array<string,mixed>> $fields @param array<int,mixed> $values */
    public function store(int $ticketId,array $fields,array $values): void
    {
        $insert=$this->connection->pdo()->prepare('INSERT INTO ticket_field_values(ticket_id,field_id,value_text,value_number,value_date,value_datetime,value_boolean,value_user_id,value_organizational_unit_id,created_at,updated_at) VALUES (:ticket,:field,:text,:number,:date,:datetime,:boolean,:user,:org,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))');
        $optionId=$this->connection->pdo()->prepare('SELECT id FROM ticket_field_options WHERE field_id=:field AND option_key=:key AND is_active=1');
        $link=$this->connection->pdo()->prepare('INSERT INTO ticket_field_value_options(ticket_field_value_id,option_id) VALUES (:value,:option)');
        foreach($fields as $field){$id=(int)$field['id'];if(!array_key_exists($id,$values)||$values[$id]===null){continue;}$value=$values[$id];$type=(string)$field['field_type'];$params=['ticket'=>$ticketId,'field'=>$id,'text'=>null,'number'=>null,'date'=>null,'datetime'=>null,'boolean'=>null,'user'=>null,'org'=>null];
            if(in_array($type,['text','textarea','single_select'],true)){$params['text']=(string)$value;}elseif($type==='number'){$params['number']=$value;}elseif($type==='date'){$params['date']=$value;}elseif($type==='datetime'){$params['datetime']=$value;}elseif($type==='checkbox'){$params['boolean']=$value?1:0;}elseif($type==='user'){$params['user']=$value;}elseif($type==='organizational_unit'){$params['org']=$value;}elseif($type==='multi_select'){$params['text']=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
            $insert->execute($params);$valueId=(int)$this->connection->pdo()->lastInsertId();
            if(in_array($type,['single_select','multi_select'],true)){foreach((array)$value as $key){$optionId->execute(['field'=>$id,'key'=>$key]);$oid=$optionId->fetchColumn();if($oid!==false){$link->execute(['value'=>$valueId,'option'=>(int)$oid]);}}}
        }
    }

    private function exists(string $table,int $id): bool { $q=$this->connection->pdo()->prepare("SELECT 1 FROM {$table} WHERE id=:id LIMIT 1");$q->execute(['id'=>$id]);return$q->fetchColumn()!==false; }
}
