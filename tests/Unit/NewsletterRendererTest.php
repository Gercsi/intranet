<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Modules\Newsletter\Services\NewsletterRenderer;
use PHPUnit\Framework\TestCase;

final class NewsletterRendererTest extends TestCase
{
    public function testAceSampleRendersHeroColumnsListAndResponsiveEmail():void{$blocks=[['type'=>'ace_header'],['type'=>'intro','heading'=>'Heti hírek','text'=>'<p>Bevezető</p>'],['type'=>'hero_news'],['type'=>'two_column_news'],['type'=>'news_list'],['type'=>'cta','label'=>'Intranet'],['type'=>'footer']];$newsletter=['title'=>'Teszt','blocks'=>json_encode($blocks),'design_settings'=>'{"content_width":640,"show_excerpt":true,"show_date":true,"cta_label":"Megnyitás"}'];$news=[];for($i=1;$i<=5;$i++)$news[]=['title'=>'Hír '.$i,'summary'=>'Összefoglaló','category_name'=>'Vállalati','locale'=>'hu','published_at'=>'2026-09-01 08:00:00','url'=>'https://example.test/news/'.$i];$html=(new NewsletterRenderer())->html($newsletter,$news,'Teszt User');self::assertStringContainsString('KIEMELT HÍR',$html);self::assertStringContainsString('ace-column',$html);self::assertStringContainsString('@media(max-width:620px)',$html);foreach($news as$n)self::assertSame(1,substr_count($html,$n['title']));}
}
