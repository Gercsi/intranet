# Demo accountok

> **DEVELOPMENT / UAT ONLY** – ezt a fájlt és a demo seedert production release package-ből ki kell zárni. A felhasználónevek, jelszó és adatok nem valódi dolgozókhoz tartoznak.

Minden LOCAL demo account jelszava: `ValamiErosJelszo2026!`

Minden demo account aktív, elsődleges szervezeti tagsággal rendelkezik, és `must_change_password = false` értékkel jön létre.

| User | Jelszó | Szerepkör | Scope | Mire használható |
|---|---|---|---|---|
| `demo.user01` | `ValamiErosJelszo2026!` | Ticket Manager, Event Manager | HR | HR ticket- és eseménykezelés, descendant analytics |
| `demo.user02` | `ValamiErosJelszo2026!` | Ticket Agent | HR | HR queue és ticket workflow |
| `demo.user03` | `ValamiErosJelszo2026!` | Event Manager | HR | HR események, regisztráció és attendance |
| `demo.user07` | `ValamiErosJelszo2026!` | Ticket Manager | IT | IT subtree analytics és ticketkezelés |
| `demo.user08` | `ValamiErosJelszo2026!` | Ticket Agent | IT | IT Support queue |
| `demo.user10` | `ValamiErosJelszo2026!` | Ticket Agent | Development | Development scope és IT Development queue |
| `demo.user13` | `ValamiErosJelszo2026!` | Ticket Manager | Facility | Facility ticketek és riportok |
| `demo.user19` | `ValamiErosJelszo2026!` | Communication Editor | Kommunikáció | hírdraft és approval workflow |
| `demo.user20` | `ValamiErosJelszo2026!` | Communication Publisher | Kommunikáció | közvetlen hírpublikálás |
| `demo.user22` | `ValamiErosJelszo2026!` | Event Manager | EHS | EHS események scoped kezelése |
| `demo.user24` | `ValamiErosJelszo2026!` | Ticket Manager | Aeroplex | teljes Aeroplex subtree drill-down |
| `demo.user25` | `ValamiErosJelszo2026!` | Ticket Analytics Global | Global | globális analytics, ticketmódosítási jog nélkül |

A többi `demo.userXX` account employee/self-service jogosultságot kap. A szervezeti tagságok, csoporttagságok és role assignmentek az Identity adminban ellenőrizhetők.

## Seeder használata

```text
php bin/console seed:demo
php bin/console seed:demo --reset
```

A `--reset` csak a `demo_`, `demo.` és `DEMO-` prefixszel létrehozott seedadatokat törli, majd újraépíti őket. Production környezetben mindkét parancs megtagadja a futást.
