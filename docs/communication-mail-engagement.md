# Communication, Newsletter, Mail Engine & Engagement

## Üzemeltetés

Az SMTP kizárólag környezeti változókból töltődik. A jelszó nem része a forráskódnak, migrációnak, auditnak vagy admin felületnek. A szükséges változókat a `.env.example` dokumentálja. A queue és az ütemezések feldolgozásához percenként futtatható:

```sh
php bin/console mail:process
```

A parancs feldolgozza a hírlevél- és galériaütemezéseket, a ticket outbox eseményeket, majd batch-ben kézbesíti az esedékes leveleket. A hibák retry/backoff szerint kerülnek újrapróbálásra. Az idempotenciakulcs megakadályozza ugyanazon üzleti esemény ismételt kiküldését.

## Newsletter visibility és ranking

Minden címzettet a közös audience resolver old fel (vállalat, szervezeti egység és leszármazottai, csoport, szerepkör, user). A tartalom kiválasztása ezután is a News szerveroldali visibility lekérdezésén fut át.

- `uniform`: csak olyan hír marad, amelyet a teljes címzetti kör minden tagja láthat.
- `personalized`: címzettenként visibility-safe lista készül; az azonos hírsorok visibility signature alapján azonos variánsnak számítanak.

A vegyes ranking kiszámítható, konfigurálható súlyozást használ:

`score = recency_weight × 1/(1+age_days) + reads_weight × log(1+reads) + reactions_weight × log(1+reactions) + comments_weight × log(1+comments) + acknowledgements_weight × log(1+acknowledgements)`

Az alap súlyok rendre 0,35 / 0,30 / 0,20 / 0,10 / 0,05. A `latest`, `most_read` és `popular` stratégiák külön, egyszerű rendezést használnak.

## Ticket e-mail módok

Immediate módban egy correlation ID alá tartozó komment és státuszváltás egyetlen konszolidált levél. Digest módban a beállított 5/10/15/30/60 perces időablakban címzettenként egy queue rekord készül; ticketenként egy blokk van benne, amely újabb változáskor frissül. Internal note nem képez levelet. Restricted ticketnél minden címzett jogosultsága újraellenőrzött.

## Média és videó

Videónál jelenleg MP4 engedélyezett MIME- és kiterjesztés-ellenőrzéssel, random private storage névvel és jogosultság-ellenőrzött kiszolgálással. Nincs autoplay, a lejátszó responsive HTML5 `controls` módú. Az alkalmazásban 50–500 MB között állítható limit csak felső alkalmazásszintű korlát: a PHP `upload_max_filesize` és `post_max_size`, valamint nginx esetén a `client_max_body_size` legalább ugyanekkora kell legyen. Nagy forgalmú seek/range streaminghez, CDN-hez és transzkódoláshoz később külön média-infrastruktúra szükséges.

## Galéria

A galériaképek private storage-ba kerülnek; JPEG, PNG és WebP támogatott. GD elérhetősége esetén thumbnail készül, különben biztonságos eredeti kép szolgál fallbackként. A feed lapozott, thumbnailt és lazy loadingot használ. A jogosultság és audience szerveroldalon érvényesül minden lista-, részlet- és fájlkérésnél.

## Backup

Az implementáció előtti mentés helye:

`C:\xampp\backups\ace-intranet-mail-engagement-20260901-212057`

Tartalma: `application.tar.gz`, `database.sql`, `manifest.txt`. A mentés a webrooton kívül található.
