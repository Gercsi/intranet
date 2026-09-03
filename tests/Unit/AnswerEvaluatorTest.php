<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Assessment\AnswerEvaluator;
use PHPUnit\Framework\TestCase;

final class AnswerEvaluatorTest extends TestCase
{
    public function testTextNormalizationSupportsTrimCaseAndOptionalAccentFolding(): void
    {
        $result=(new AnswerEvaluator())->evaluate(['question_type'=>'fill_blank','grading_mode'=>'automatic','accepted_answers_json'=>'["Repülőgép"]','case_sensitive'=>0,'accent_normalization'=>1],'  REPULOGEP  ');
        self::assertTrue($result['correct']);self::assertSame('repulogep',$result['normalized']);
    }

    public function testMultipleChoiceIsOrderIndependentButOrderingIsNot(): void
    {
        $evaluator=new AnswerEvaluator();$base=['grading_mode'=>'automatic','correct_answer_json'=>'["A","C"]'];
        self::assertTrue($evaluator->evaluate($base+['question_type'=>'multiple_choice'],['C','A'])['correct']);
        self::assertFalse($evaluator->evaluate($base+['question_type'=>'ordering'],['C','A'])['correct']);
    }

    public function testManualAnswersAreNeverAutomaticallyMarkedCorrect(): void
    {
        $result=(new AnswerEvaluator())->evaluate(['question_type'=>'free_text','grading_mode'=>'manual'],' válasz ');
        self::assertNull($result['correct']);self::assertTrue($result['manual']);self::assertSame('válasz',$result['normalized']);
    }
}
