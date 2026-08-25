<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Modules\News\Repositories\NewsRepository;
use Tests\Support\DatabaseTestCase;

final class PublicNewsSecurityTest extends DatabaseTestCase
{
    public function testPublicFeedRequiresEveryExplicitPublicBoundary(): void
    {
        $pdo=self::$connection->pdo();$s=bin2hex(random_bytes(5));$pdo->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES(?,?,?,'hu','active')")->execute(['public-'.$s,'public-'.$s.'@test.local','Public author']);$user=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO news_categories(code,slug,name_hu,name_en,sort_order,is_active) VALUES(?,?,?,'Public',1,1)")->execute(['pub_'.$s,'pub-'.$s,'Publikus']);$category=(int)$pdo->lastInsertId();
        $insert=$pdo->prepare("INSERT INTO news(category_id,author_user_id,slug,locale,title,summary,body,status,approval_status,is_company_wide,is_public,published_at,created_at,updated_at) VALUES(:category,:user,:slug,'hu',:title,'Összefoglaló','<p>Tartalom</p>','published','not_required',:company,:public,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))");
        foreach([['visible',1,1],['internal',1,0],['targeted',0,1]]as[$title,$company,$public])$insert->execute(compact('category','user','title','company','public')+['slug'=>$title.'-'.$s]);
        $items=(new NewsRepository(self::$connection))->publicFeed();$matched=array_values(array_filter($items,fn($n)=>str_ends_with($n['slug'],$s)));self::assertCount(1,$matched);self::assertSame('visible',$matched[0]['title']);
        $systemAdminPublic=(int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp INNER JOIN roles r ON r.id=rp.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE r.code='system_admin' AND (p.code='news.publish_public' OR p.code LIKE 'survey.%')")->fetchColumn();self::assertSame(0,$systemAdminPublic);
        $pdo->prepare('DELETE FROM news WHERE slug LIKE ?')->execute(['%-'.$s]);
        $pdo->prepare('DELETE FROM news_categories WHERE id=?')->execute([$category]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
    }
}
