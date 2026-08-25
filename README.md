# Vállalati intranet – Foundation + Communication

PHP 8.3+ és MySQL 8+ célplatformra készült, framework nélküli, Composer- és PSR-4-alapú moduláris monolit.

## Helyi telepítés

1. Az Apache `DocumentRoot` mutasson a `public/` könyvtárra. Alternatív fejlesztői URL: `http://localhost/intranet/public`.
2. Másold le a `.env.example` fájlt `.env` néven, majd töltsd ki az adatbázis- és alkalmazásbeállításokat.
3. Generálj legalább 32 bájtos `APP_KEY` értéket.
4. Futtasd: `composer install`. Ha a Composer nincs a PATH-ban, használható a mellékelt lokális példány: `& 'C:\xampp\php\php.exe' composer.phar install`.
5. Hozd létre az üres MySQL adatbázist és a minimális jogosultságú alkalmazásfelhasználót.
6. Futtasd: `& 'C:\xampp\php\php.exe' bin/console migrate`.
7. A csak lokális `.env` fájlban add meg a `SEED_ADMIN_*` értékeket, majd futtasd: `& 'C:\xampp\php\php.exe' bin/console seed:admin`.

Az admin seeder legalább 14 karakteres jelszót követel meg. A System Admin szerepkör csak rendszeradminisztrációs permissionöket kap; érzékeny üzleti tartalomhoz nem ad automatikus hozzáférést.

## Parancsok

```text
php bin/console migrate
php bin/console migrate:status
php bin/console migrate:down
php bin/console assets:verify
php bin/console seed:admin
php bin/console rbac:assign-role <username> <role-code> <global|org-code>
php bin/console news:process-schedule
composer test
```

A `composer install` az asset-telepítést és az ellenőrzést is lefuttatja. Sikertelen `assets:verify` mellett a kiadás nem tekinthető telepíthetőnek.

## Publikus oldal és kérdőívek

A `/` útvonal bejelentkezés nélkül kizárólag a külön `news.publish_public` jogosultsággal nyilvánosnak jelölt, teljes vállalati, publikált és nem lejárt híreket mutatja. A munkatársi portál belépés után a `/portal` útvonalon érhető el. A kérdőív/quiz hub a `/surveys`, kezelőfelülete az `/admin/surveys` címen található. A `survey_manager` scoped szerepkör kezeli a tartalmat; a System Admin nem kap automatikusan kérdőív- vagy nyilvános hírpublikálási jogot.

Production telepítési ellenőrzőlista: `docs/production-deployment.md`.

## Communication modul

A modul hírkategóriákat, célzott magyar/angol híreket, jogosultságalapú publikációs és jóváhagyási workflow-t, fájlokat, olvasottságot, kifejezett tudomásulvételt és címzetti riportokat biztosít. A kategóriák nem kódban rögzítettek: a `communication_category_manager` szerepkörrel rendelkező felhasználó az admin felületen kezeli őket.

Elérhető rendszerszerepkörök:

- `intranet_user`: célzott, publikált hírek olvasása;
- `communication_editor`: létrehozás, saját draft szerkesztése, jóváhagyásra küldés;
- `communication_publisher`: közvetlen publikálás, időzítés, archiválás és riport;
- `communication_approver`: jóváhagyás vagy elutasítás és riport;
- `communication_category_manager`: kategóriakezelés.

Példa globális szerepkör-hozzárendelésre:

```text
php bin/console rbac:assign-role editor communication_editor global
php bin/console rbac:assign-role publisher communication_publisher global
php bin/console rbac:assign-role approver communication_approver global
```

Szervezeti scope esetén a harmadik argumentum a szervezeti egység kódja. A `news.publish` nincs hozzárendelve az editor szerepkörhöz.

Az időzített publikálás végrehajtásához percenként futtasd a `php bin/console news:process-schedule` parancsot Windows Task Schedulerből vagy más megbízható worker/cron infrastruktúrából. Az alkalmazás minden időpontot UTC-ben tárol; a szerkesztő a konfigurált alkalmazási időzónában adja meg azokat.

A futtatás előtt a `composer check-platform-reqs` paranccsal ellenőrizd a célplatformot. A támogatott minimum PHP 8.3 és MySQL 8; a MariaDB-kompatibilitás nem helyettesíti a jóváhagyott production platformot.

Részletes terv: `docs/architecture.md`. Apache példa: `docs/apache-vhost.conf.example`.
