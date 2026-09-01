<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Mail\SafeHtml;
use Intranet\Core\Mail\TemplateRenderer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TemplateRendererTest extends TestCase
{
    public function testHtmlValuesAreEscapedAndExplicitSafeHtmlIsPreserved():void{$r=new TemplateRenderer();$out=$r->render('{user_name} {newsletter_content}',['user_name','newsletter_content'],['user_name'=>'<script>alert(1)</script>','newsletter_content'=>new SafeHtml('<strong>Rendben</strong>')],true);self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt; <strong>Rendben</strong>',$out);}
    public function testUnknownVariableIsRejected():void{$this->expectException(RuntimeException::class);(new TemplateRenderer())->render('{php_expression}',['php_expression'],[]);}
    public function testHeaderInjectionInSubjectIsRejected():void{$this->expectException(RuntimeException::class);(new TemplateRenderer())->validate("Tárgy\r\nBcc: attacker@example.test",'', '',[]);}
}
