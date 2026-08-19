# Aktualizált architektúra – Phase 1 döntések

## Rögzített irány

- A fejlesztés XAMPP alatt történik; a production infrastruktúra külön döntés.
- A rendszer PHP 8.3+ és MySQL 8+ célplatformot használ.
- Moduláris monolit készül vékony HTTP controllerekkel, application service-ekkel, repositorykkal és policykkal.
- A helyi jelszavas bejelentkezés egy `AuthenticationProviderInterface` implementáció. A későbbi Entra OIDC provider ugyanilyen identitási eredményt ad, miközben az RBAC az alkalmazásban marad.
- A felhasználó több szervezeti egység tagja lehet, pontosan egy elsődleges tagsággal.
- A szerepkör-hozzárendelés globális vagy szervezeti scope-pal rendelkezik. A System Admin szerep nem kerüli meg az üzleti policykat.
- A felület magyar és angol fordítási katalógust használ, felhasználói nyelvválasztással.
- UTC adatbázis-időpontok és felhasználói időzónában történő megjelenítés az elvárt működés.

## Authentication és authorization határ

```text
HTTP request
  -> secure session
  -> AuthenticationProvider (Local, később EntraOidc)
  -> application User identity
  -> RBAC permission + assignment scope
  -> resource Policy
  -> Controller / Service
```

Az authentication provider kizárólag a személyazonosságot igazolja. A provider nem oszt üzleti szerepkört, és nem dönt ticket-, hír- vagy esemény-hozzáférésről.

## Ticket adatmodell-kiegészítések

- A publikus azonosítót a szervezeti prefix, év és zárolással kezelt sorszám alkotja.
- Az automatikus `Resolved -> Closed` átmenet konfigurálható; kezdeti alapértéke öt munkanap.
- A `Waiting` SLA-szüneteltetést a kiválasztott `ticket_waiting_reasons.pauses_sla` vezérli.
- A form-sablon verziózott. A meződefiníció típust, kötelezőséget, sorrendet és JSON validációs szabályt tárol.
- A skalár mezőértékek típusos oszlopokban, a select értékek külön kapcsolótáblában tárolódnak. A service-réteg biztosítja, hogy csak a mezőtípusnak megfelelő érték legyen kitöltve.
- A ticketkapcsolatok irányított rekordok. Az inverz megjelenítés (`blocks`/`blocked_by`, `parent`/`child`) alkalmazási leképezésből történik, redundáns második rekord nélkül.

## Adatintegritási elvek

- A polymorphic fájlkapcsolatok helyett erőforrás-specifikus kapcsolótáblák készülnek.
- Minden üzleti állapotváltás tranzakcióban írja az állapotot, historyt, auditot és outbox eseményt.
- A migration checksum megakadályozza már alkalmazott migration csendes átírását.
- A soft delete csak ott használható, ahol az audit- és megőrzési szabály engedi.

## Phase 2 határa

A Foundation létrehozza a későbbi modulok normalizált sémaalapját, de nem tartalmaz teljes News, Ticket, Event, SLA, notification worker, kereső vagy admin üzleti felületet.
