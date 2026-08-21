<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Http\Middleware\PasswordChangeRequiredMiddleware;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\UrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\CallbackHandler;

final class PasswordChangeRequiredMiddlewareTest extends TestCase
{
    #[DataProvider('blockedPaths')]
    public function testForcedPasswordUserCannotBypassProtectedRoutes(string $path):void
    {
        $auth=new AuthContext();$auth->setUser(new UserIdentity(7,'forced','Forced User','forced@example.test','hu',true));$handler=new CallbackHandler();$response=(new PasswordChangeRequiredMiddleware($auth,new UrlGenerator('/intranet/public')))->process(new Request('GET',$path),$handler);self::assertSame(303,$response->status());self::assertSame('/intranet/public/password/change',$response->headers()['Location']);self::assertFalse($handler->called);
    }
    /** @return array<string,array{string}> */public static function blockedPaths():array{return['dashboard'=>['/'],'news'=>['/news/1'],'tickets'=>['/tickets'],'events'=>['/events'],'admin'=>['/admin/identity']];}
    public function testPasswordChangeAndLogoutRemainAvailable():void{$auth=new AuthContext();$auth->setUser(new UserIdentity(7,'forced','Forced User','forced@example.test','hu',true));foreach(['/password/change','/logout']as$path){$handler=new CallbackHandler();$response=(new PasswordChangeRequiredMiddleware($auth,new UrlGenerator('')))->process(new Request('GET',$path),$handler);self::assertSame(200,$response->status());self::assertTrue($handler->called);}}
}
