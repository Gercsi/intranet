<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Services;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Database\Connection;
use RuntimeException;

final class BusinessCalendarService
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function addMinutes(int $calendarId,string $utcStart,int $minutes): string
    {
        if($minutes<0){throw new RuntimeException('SLA minutes cannot be negative.');}
        $calendar=$this->calendar($calendarId);$timezone=new DateTimeZone((string)$calendar['timezone']);
        $cursor=(new DateTimeImmutable($utcStart,new DateTimeZone('UTC')))->setTimezone($timezone);$remaining=$minutes;$guard=0;
        while($remaining>0&&$guard++<3700){
            $intervals=$this->intervalsFor($calendarId,$calendar,$cursor);
            foreach($intervals as [$start,$end]){
                if($cursor>=$end){continue;}if($cursor<$start){$cursor=$start;}
                $available=(int)floor(($end->getTimestamp()-$cursor->getTimestamp())/60);
                if($available<=0){continue;}
                if($remaining<=$available){return $cursor->modify('+'.$remaining.' minutes')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
                $remaining-=$available;$cursor=$end;
            }
            $cursor=$cursor->modify('tomorrow')->setTime(0,0);
        }
        if($remaining===0){return $cursor->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
        throw new RuntimeException('Unable to calculate SLA deadline from business calendar.');
    }

    /** @return array<string,mixed> */
    private function calendar(int $id): array { $q=$this->connection->pdo()->prepare('SELECT * FROM business_calendars WHERE id=:id');$q->execute(['id'=>$id]);$r=$q->fetch();return is_array($r)?$r:throw new RuntimeException('Business calendar not found.'); }
    /** @return list<array{0:DateTimeImmutable,1:DateTimeImmutable}> */
    private function intervalsFor(int $calendarId,array $calendar,DateTimeImmutable $day): array
    {
        $q=$this->connection->pdo()->prepare('SELECT is_working_day,working_hours FROM business_calendar_holidays WHERE calendar_id=:calendar AND holiday_date=:date');$q->execute(['calendar'=>$calendarId,'date'=>$day->format('Y-m-d')]);$holiday=$q->fetch();
        if(is_array($holiday)){$hours=(bool)$holiday['is_working_day']?json_decode((string)$holiday['working_hours'],true):[];}else{$schedule=json_decode((string)$calendar['weekly_schedule'],true);$hours=$schedule[(string)$day->format('N')]??[];}
        if(!is_array($hours)||$hours===[]){return[];}
        if(isset($hours[0])&&is_string($hours[0])){$hours=[$hours];}
        $result=[];foreach($hours as $pair){if(!is_array($pair)||count($pair)<2){continue;}$start=$day->setTime((int)substr((string)$pair[0],0,2),(int)substr((string)$pair[0],3,2));$end=$day->setTime((int)substr((string)$pair[1],0,2),(int)substr((string)$pair[1],3,2));if($end>$start){$result[]=[$start,$end];}}
        return$result;
    }
}
