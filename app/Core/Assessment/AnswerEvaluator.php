<?php

declare(strict_types=1);

namespace Intranet\Core\Assessment;

final class AnswerEvaluator
{
    /** @param array<string,mixed> $question @return array{correct:?bool,manual:bool,normalized:mixed} */
    public function evaluate(array $question,mixed $answer): array
    {
        $type=(string)$question['question_type'];$manual=($question['grading_mode']??'automatic')==='manual';
        if($manual)return['correct'=>null,'manual'=>true,'normalized'=>$this->clean($answer)];
        $expected=$this->decode($question['correct_answer_json']??null);$accepted=$this->decode($question['accepted_answers_json']??null);
        if(in_array($type,['free_text','fill_blank'],true)){
            $actual=$this->normalize((string)$answer,(bool)($question['case_sensitive']??false),(bool)($question['accent_normalization']??false));
            $values=$accepted?:$expected;$values=array_map(fn($v)=>$this->normalize((string)$v,(bool)($question['case_sensitive']??false),(bool)($question['accent_normalization']??false)),$values);
            return['correct'=>in_array($actual,$values,true),'manual'=>false,'normalized'=>$actual];
        }
        if($type==='numeric')return['correct'=>is_numeric($answer)&&$expected!==[]&&(float)$answer===(float)$expected[0],'manual'=>false,'normalized'=>is_numeric($answer)?(float)$answer:$answer];
        $actual=is_array($answer)?array_values(array_map('strval',$answer)):[(string)$answer];$wanted=array_values(array_map('strval',$expected));
        if(in_array($type,['multiple_choice','ordering','matching'],true)){if($type==='multiple_choice'){sort($actual);sort($wanted);}return['correct'=>$actual===$wanted,'manual'=>false,'normalized'=>$actual];}
        return['correct'=>$actual[0]===($wanted[0]??''),'manual'=>false,'normalized'=>$actual[0]];
    }
    private function normalize(string$value,bool$case,bool$accent):string{$value=trim(preg_replace('/\s+/u',' ',$value)??$value);if(!$case)$value=mb_strtolower($value);if($accent){$map=['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ö'=>'o','ő'=>'o','ú'=>'u','ü'=>'u','ű'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ö'=>'o','Ő'=>'o','Ú'=>'u','Ü'=>'u','Ű'=>'u'];$value=strtr($value,$map);}return$value;}
    /** @return list<mixed> */ private function decode(mixed$value):array{if(is_array($value))return array_values($value);if(!is_string($value)||$value==='')return[];try{$decoded=json_decode($value,true,512,JSON_THROW_ON_ERROR);return is_array($decoded)?array_values($decoded):[$decoded];}catch(\Throwable){return[];}}
    private function clean(mixed$value):mixed{return is_string($value)?trim($value):$value;}
}
