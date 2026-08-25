# Production deployment ellenőrzőlista

1. Készíts adatbázis- és fájlmentést; migrációt csak ellenőrzött mentés után futtass.
2. A webszerver DocumentRoot könyvtára az alkalmazás `public/` könyvtára legyen. Alkatalógusos telepítésnél az `APP_BASE_PATH` pontosan egyezzen a publikus URL előtagjával.
3. A kiadási csomag tartalmazza a `public/assets/vendor` könyvtárat. Ezek verziózott, lokális fájlok; a felület nem függ CDN-től.
4. Futtasd a production PHP-val: `composer install --no-dev --classmap-authoritative`, majd `php bin/console assets:verify`. Hiányzó vagy üres fájl esetén állítsd le a deploymentet.
5. Ellenőrizd közvetlen HTTP-kéréssel, hogy az `/assets/...css` válasz `200` és `text/css`, a JavaScript `200` és JavaScript MIME-típust ad. HTML/404 válasz asset URL-en hibás DocumentRoot vagy hiányos csomag jele.
6. Futtasd: `php bin/console migrate:status`, majd `php bin/console migrate`. A 014 és 015 migráció csak akkor fut le, ha még nincs bejegyezve a `schema_migrations` táblában.
7. Az `/admin/tickets` hozzáférését az alkalmazás RBAC-ja szabályozza. A 014 migráció kijavítja a korábban hiányosan provisionált System Admin ticket-konfigurációs permissionöket; a webszerver-szabályok módosítása nem megoldás.
8. Smoke teszt: `/`, `/login`, belépés utáni `/portal`, `/admin/identity/users` DataTables, `/admin/tickets`, `/admin/surveys`, egy publikus és egy belső hír, kérdőívbeküldés.
9. Ellenőrizd a business boundary-t: a System Admin továbbra sem kap `news.publish`, `news.publish_public`, `survey.*`, ticket-tartalom vagy más business-content hozzáférést automatikusan.

Rollback előtt vizsgáld meg az új táblákban lévő adatokat. A migrációk `migrate:down` ága adatvesztéssel járhat; production környezetben csak külön jóváhagyással használd.
