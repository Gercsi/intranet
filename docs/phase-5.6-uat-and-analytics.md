# Phase 5.6 – UAT fixes és Ticket Analytics

## Provisioning és jogosultsági határok

Az aktív, helyi vállalati felhasználó létrehozása explicit módon hozzárendeli az `intranet_user` és `ticket_requester` alapszerepeket. Ezek adják a `news.view`, `event.view`, `ticket.create` és saját ticket-kezelési self-service permissionöket. A `system_admin` szerepkörhöz továbbra sem kapcsolódik üzleti tartalom- vagy analytics-jogosultság; az esetleg ugyanahhoz a személyhez rendelt employee szerep ettől külön hozzárendelés.

## Analytics permissionök és scope

- `ticket.analytics.view_own_scope`: a felhasználó hozzárendelési/elsődleges szervezeti scope-ja;
- `ticket.analytics.view_org`: a konkrét hozzárendelt szervezeti egység;
- `ticket.analytics.view_descendants`: a scope szervezeti egysége és annak closure-táblában tárolt leszármazottai;
- `ticket.analytics.view_global`: teljes vállalati adat, külön explicit permissionnel.

A dashboard valamennyi ticket-aggregációja SQL-ben történik. A szervezeti lista PHP-oldali feldolgozása kizárólag a kis méretű RBAC/scope feloldásra szolgál, ticket rekordokat nem tölt memóriába. Nagy adatmennyiségnél későbbi opció egy napi statisztikai/materialized tábla.

## KPI-definíciók

- **Nyitott:** jelenlegi státuszkategóriája nem resolved/closed és nem cancelled.
- **Új:** `created_at` a kiválasztott időszakban.
- **Lezárt:** `closed_at` a kiválasztott időszakban.
- **Megoldott:** `resolved_at` vagy `closed_at` a kiválasztott időszakban.
- **Backlog:** az időszak végéig létrejött, addig nem resolved/closed/cancelled ticket.
- **First Response:** `tickets.created_at` → `ticket_sla_instances.first_response_at`.
- **Resolution Time:** `tickets.created_at` → a tárolt első `resolved_at` időpont.
- **SLA compliance:** a mérési pontot elérő ticketek közül a megfelelő breach időbélyeg nélküli ticketek aránya.
- **Közelgő breach:** aktív, még nem breach-elt ticket 24 órán belüli resolution due idővel.
- **Ticket age:** aktív ticket létrehozása és a jelen időpont közötti órák.
- **Reopen rate:** időszaki `ticket_reopened` history esemény / megoldott ticket.
- **Waiting time:** waiting státuszba lépés → következő státuszváltás perceinek átlaga.
- **Assignment changes:** `ticket_reassigned` események ticketenkénti átlaga.
- **FCR:** jelenleg N/A; megbízható számításhoz üzletileg definiált, külön first-contact-resolution jelző vagy esemény kell.

## FUTURE FEATURE – Microsoft 365 Calendar Integration

Az ICS export változatlanul támogatott. Microsoft Graph integráció ebben a fázisban nem készült.

Egy későbbi megoldásnál dönteni kell a delegated és application permission modellről, az Entra hitelesítésről, user- vagy enterprise-consentről, valamint az event create/update/delete és cancellation/időpont-módosítás propagációjáról. Az integrációnak idempotensnek kell lennie; célszerű külön kapcsolótáblában tárolni az intranet occurrence, a felhasználó és az `external_calendar_event_id` kapcsolatát, a sync állapotot, hibát és utolsó sikeres időpontot. A domain service csak outbox eseményt bocsásson ki, a Graph hívást külön worker/integration adapter végezze.
