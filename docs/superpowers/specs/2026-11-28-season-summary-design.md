# Szezon-összesítő (egységes évi eredmény JSON-ból) – design

Dátum: 2026-11-28 · Státusz: megvalósítva (2026-11-28) · Branch: `season_result` (a `season-reset`-ből)

## Cél és miért

Az Eredmények oldal (`/#/results`) lezárt évei ma kézzel bemásolt HTML-t mutatnak (`Information` bejegyzés, slug = évszám). Ezt minden szezon végén kézzel kell elkészíteni, és ha közben változott a design, a régi és az új HTML szétcsúszik. 12 év alatt legalább 4–5 féle formátum gyűlt össze, és a bejegyzések mérete 35 KB és 1,8 MB között van.

A cél:
- Minden év **összesítője** egységes adatként (JSON) kerüljön a DB-be, és **egyetlen Twig-részlet** rajzolja ki. Így minden év egyformán néz ki, és csak az adat különbözik.
- A régi éveket egyszer, egy eldobható konverziós szkripttel alakítjuk át. Ez nem kerül az alkalmazásba.
- A szezon végén az aktuális évet az admin felületen, egy gombnyomással lehessen kigenerálni az élő adatokból.
- A szezonnullázás csak akkor legyen engedélyezett, ha a lezárt év összesítője már megvan, és egyezik az élő adatokkal.

## Célok, nem célok, anti-célok

**Célok**
- Évente nincs kézi HTML-másolás. A szezon végén egy admin gomb elmenti az évet.
- Minden év (az aktuális év élő összesítője is) ugyanazzal a kinézettel jelenik meg.
- A régi 12 év (2014–2025) és az `alter-2017/2019/2020` adatai átkerülnek az új formátumba, élesen is.
- Az aktuális év fülén felül az összesítő, alatta a hétvégi táblák látszanak, amíg az év nincs kigenerálva. Kigenerálás után már csak a mentett összesítő.

**Nem célok**
- A hétvégénkénti tippek archiválása. Az archívumban csak az összesítő marad (user döntése: „visszamenőleg senki nem nézi”).
- A tippek nyers pontösszegének archiválása. Csak az adott év végeredménye kell (user döntése).
- A régi HTML-ek konvertálása az alkalmazásból. Ez egyszeri, eldobható szkript, e2e nélkül (user döntése, lásd lent).
- HTTP cache réteg (Symfony HttpCache). Az összesítő kicsi, a renderelése pár ms, ezért elég egy cache-fejléc.
- A régi `Information` bejegyzések törlése. Megmaradnak, csak már nem olvassa őket semmi. A takarítás később, külön SQL-lel jöhet.
- A Kupák oldal (`/#/trophies`) és az oldalsáv VB-táblájának átírása.

**Anti-célok (hiba, még ha technikailag működik is)**
- A konverzió csendben rossz adatot ad (elcsúszott helyezés vagy név, hiányzó játékos).
- Az aktuális év füle befagy, mielőtt az évad kész (minden eseménynek eredménye van).
- A nullázás úgy fut le, hogy a lezárt év összesítője nincs elmentve, vagy elavult.
- Egy mentés vagy törlés után a cache-ből még a régi állapot látszik.
- Valamelyik évhez nem jelenik meg fül, vagy a januári „böngészőóra” hiba visszatér (lásd lent).

## Megközelítések

**1) Tárolás**
- **Új `season_summary` tábla (év, JSON, forrás, generálás ideje).** ← **Választott.** Tiszta, egy sorral ellenőrizhető a szezonváltáskor.
- JSON az `Information.content` mezőben. Elvetve: a CKEditor szétszedné, és keveredne a szöveges tartalommal.

**2) Megjelenítés**
- **Twig, szerveroldalon, egy közös részlettel az élő és az archív évre.** ← **Választott.** Illeszkedik a mostani mintához (a modulok Twig-ben készülnek, a Vue `v-html`-lel tölti be őket), és újrahasznosítja a VB-tábla és a Kupák stílusait.
- Vue komponens a JSON-ból. Elvetve: a stílusokat újra kellene írni, és az aktuális év két technikából állna össze.

**3) A régi évek átalakítása**
- **Eldobható, egyszeri szkript, ami SQL-t ad a `docs/sql/pending.sql`-be.** ← **Választott (user döntése, 2026-11-28).** Egyszer fut, utána nem kell. A helyességét kézi ellenőrzés igazolja, e2e nem kell rá.
- Parser az alkalmazásban, adminból futtatva. Először ezt választottuk, de elvetve: tartós kód és e2e kellene egy egyszer futó dologhoz.
- Konzolparancs. Elvetve: élesen nincs shell.

## Adatmodell

### `season_summary` tábla

| Oszlop | Típus | Megjegyzés |
|---|---|---|
| `year` | `SMALLINT UNSIGNED` PK | az évszám |
| `data` | `LONGTEXT` | a JSON (lásd lent), `utf8mb4`, ékezetekkel olvashatóan (`JSON_UNESCAPED_UNICODE`) |
| `source` | `VARCHAR(32)` | `live` (admin generálás) vagy `information` (a régi bejegyzésből konvertálva) |
| `generated_at` | `DATETIME` | mentés ideje, ebből készül az ETag is |

- InnoDB, `utf8mb4`. A MySQL 5.6-ban nincs `JSON` típus, ezért `LONGTEXT`.
- Entity: `App\Entity\SeasonSummary`. A `data` Doctrine `text` típus (LONGTEXT), a JSON kódolását az entity végzi: a `doctrine.yaml` `server_version`-je 5.7.9, amire a `json` típus `JSON` oszlopot generálna, ami a lokális MySQL 5.6-on nem létezik (élesen MariaDB 10.11 fut).
- Prod: a `docs/sql/pending.sql` új szakasza a `CREATE TABLE`, és egy következő szakasza a konvertált 12 év `INSERT`-jei.

### A JSON (1-es séma)

Példa egy 2019-es évre:

```json
{
  "schemaVersion": 1,
  "year": 2019,
  "standings": [
    {
      "key": "main",
      "rows": [
        {"place": 1, "name": "Karlitosz", "points": 638, "trophies": {"gold": 4, "silver": 5, "bronze": 3}},
        {"place": 2, "name": "Blasio", "points": 628, "trophies": {"gold": 1, "silver": 8, "bronze": 4}}
      ]
    },
    {"key": "alternative", "rows": [{"place": 1, "name": "Karlitosz", "points": 378, "trophies": null}]}
  ],
  "trophies": {
    "values": {"gold": 25, "silver": 18, "bronze": 15},
    "rows": [{"name": "Karlitosz", "gold": 4, "silver": 5, "bronze": 3, "points": 235}]
  },
  "bestOf": [
    {"key": "qualify", "rows": [{"names": ["Blasio"], "points": 40}]},
    {"key": "race", "rows": [{"names": ["Blasio", "Hispan", "Karlitosz"], "points": 22}]},
    {"key": "weekend", "rows": [{"names": ["Annci"], "points": 15}]}
  ]
}
```

- **A `main` az adott év végeredménye**, azzal a ponttal, amivel az évet számolták: 2014–2023-ban a tippek pontösszege, 2024-től a bajnoki (VB) pont. Az élő évben a VB-pont (`alternativePointSummary`). A tippek nyers összege az élő évből nem kerül be (user döntése).
- Az `alternative` blokk csak 2017–2020-ban van.
- **A `place` a sorrend szerinti index** (1, 2, 3, …), holtversenyben is, ahogy az élő VB-tábla is mutatja (user jóváhagyta). A konverzió a forrás sorrendjét veszi át, és ahol a forrásban van helyezésszám (2024–), azt használja. A lemaradást („+ 23”) a megjelenítés számolja a `points`-ból.
- **A nevek szövegként mentődnek**, nem user id-ként: az archívumnak a későbbi átnevezést vagy törlést is túl kell élnie.
- A `bestOf` egy sora egy pontszám a holtversenyben lévő nevek listájával (ahogy a mai `getTop*` lekérdezések is pontszám szerint csoportosítanak), legfeljebb 3 sor blokkonként.
- Minden blokk elhagyható: `standings` mindig van, legalább egy `main` táblával. A `trophies` 2017 előtt `null`. A `bestOf` lista üres is lehet, és az elemek száma (1 vagy top 3) évenként eltér.
- A blokkcímek fordítási kulcsból jönnek (`key`), nem a JSON-ból: `main` = „Egyéni pontverseny”, `alternative` = „Alternatív pontverseny”, `qualify`/`race`/`weekend` = a mostani „… Legjobbjai” szövegek. Így a megjelenés évtől függetlenül egységes.
- A `schemaVersion` miatt egy későbbi bővítés felismerhető. Az 1-esnél újabb vagy ismeretlen verziót a megjelenítés hibaként kezeli, nem rajzol ki félig.

## Az élő összesítő (aktuális év)

Egy `SeasonSummaryBuilder` service állítja elő ugyanezt a struktúrát az élő adatokból. Ugyanezt a kimenetet mutatja az aktuális év fülén, és ugyanezt menti el kigeneráláskor. Így pontosan az kerül az archívumba, amit a játékosok egész évben láttak.

- `main`: a VB-tábla sorrendje (`UserChampionshipOrderResolver::getUserChampionShipOrder()`), `alternativePointSummary` pontokkal, `getPodiumTrophies()` kupákkal.
- `trophies`: a `SeasonTrophiesController` számítása (`getAlternativeChampionshipUsers()` + kupánként 25/18/15), kiemelve a közös `TrophyStandings`-be, hogy a Kupák oldal és a builder ugyanazt használja. Sorrend: pont, arany, ezüst, bronz szerint csökkenő, végül a bemenet sorrendje.
- Holtversenyben minden lekérdezés determinisztikus (név, majd id): a „Legjobbjai” listák, a VB-sorrend és a Kupák bemenete. Enélkül az újragenerált összesítő tartalma lekérdezésenként változhatna, és hamis „eltér” figyelmeztetés tiltaná a nullázást.
- `bestOf`: `Bet::getTopQualifyBets()`, `Bet::getTopRaceBets()`, `Trophy::getTopWeekendUsers()`, ugyanúgy, mint az oldalsáv.
- Élő `alternative` blokk nincs.
- A builder a meglévő cache-elt lekérdezéseket használja (2LC, ResultCache), új cache réteget nem vezet be. A hideg és meleg utat a megvalósítás után meg kell mérni (CLAUDE.md: tudatos cache-stratégia).

## A régi évek egyszeri konverziója

Eldobható szkript (nem kerül az alkalmazásba és nem kap e2e-t, user döntése). A Claude-munkamenet scratchpadjében fut, és a kimenete kerül a repóba: egy `INSERT`-szakasz a `docs/sql/pending.sql`-ben.

- **Forrás:** az `Information` bejegyzések (`{év}` és `alter-{év}`) a dev DB-ből. Előtte összevetjük az éles oldal nyilvános `/information_content/{év}` válaszával, és ha valamelyik év élesen eltér, az éles változat a forrás.
- **DOM-alapú** feldolgozás, nem regex. Csak az összesítő részeket olvassa, a hétvégi tipptáblákat átugorja.
- A bejegyzésekben talált formátumok (2026-11-28-i felmérés a dev DB-n, kulcsszó- és ikonszámlálással; a konverzió írásakor évenként meg kell nézni a tényleges szerkezetet):

| Évek | Összesítő | Kupák | Legjobbak | Alternatív |
|---|---|---|---|---|
| 2014 | név + pont tábla, címsor nélkül | – | – | – |
| 2015–2016 | név + pont tábla | – | „Időmérők/Futamok legjobbja:” (1 név) | – |
| 2017 | „EGYÉNI PONTVERSENY” panel, kupaikonok | az ikonokból | 1 név | külön `alter-2017` bejegyzés |
| 2018 | „EGYÉNI PONTVERSENY” + kupaképek „xN” | „KUPÁK” tábla | 1 név, holtversenyben több | „ALTERNATÍV PONTVERSENY” ugyanabban a bejegyzésben |
| 2019–2020 | „EGYÉNI PONTVERSENY”, kupaikonok | az ikonokból | „Legjobbjai (TOP 3)” | külön `alter-{év}` bejegyzés |
| 2021–2022 | „EGYÉNI PONTVERSENY”, kupaikonok | „KUPÁK” tábla | „Legjobbjai (TOP 3)” | – |
| 2023 | „EGYÉNI PONTVERSENY”, kupaikonok | az ikonokból | nincs | – |
| 2024 | „EGYÉNI PONTVERSENY”, helyezésszám, kupa ikon + darabszám | az ikonokból | TOP 3: időmérő, futam, hétvége | – |
| 2025 | mint 2024 | az ikonokból | nincs | – |

- Ha egy évben van „KUPÁK” tábla, az az irányadó. Ha eltér az összesítő sorok ikonjaitól, azt a szkript jelzi.
- **Szigorú:** ha egy blokk nem egyértelmű, a szkript hibát ad az évre, és kézzel kell megnézni. Nem tippel.

**Ellenőrzés (e2e helyett):**
- Automatikus keresztellenőrzés évenként: a játékosok száma, a pontok csökkenő sorrendje, a kupák darabszáma (tábla vs. ikonok), a kupapontok (25/18/15 × darab).
- Kirajzolás: a konvertált JSON-t a végleges Twig-részlettel kirajzolva, az eredeti bejegyzés mellett, évenként összevetve. Az eredményt a user is átnézi.
- Az `INSERT`-szakaszt eldobható DB-n kipróbáljuk (a CLAUDE.md szerint).

## Admin: „Szezon-összesítők” oldal

Új menüpont: Admin → Karbantartás → **Szezon-összesítők** (ROLE_SUPER_ADMIN, `SeasonSummaryController`, a `season_reset` mintájára `MenuItem::linkToRoute`).

Az oldal évenként egy sort mutat (a mentett évek és az élő év):

```
Év    Állapot                                         Műveletek
2026  nincs mentve (élő szezon) – az évad még nem kész: 3 eseménynek nincs eredménye
2026  nincs mentve (élő szezon)                       [Generálás az élő adatokból]
2026  mentve · élő adatokból · 2026-12-08 21:14 · ⚠ eltér az élő adatoktól   [Újragenerálás] [Törlés]
2025  mentve · régi bejegyzésből · 2026-12-01 10:00                          [Törlés]
```

**Folyamat:** gomb → **előnézet** (a megjelenítő Twig-részlettel kirajzolva, ugyanúgy, ahogy az Eredmények oldalon fog kinézni) → **Mentés** gomb (POST, CSRF). Előnézet nélkül nincs mentés.

**Szabályok:**
- *Generálás az élő adatokból:* csak az élő évre (a legutolsó eredményes esemény éve, `SeasonFacts::closingYear`), és **csak ha az év minden eseményéhez van eredmény**, vagyis az évad kész (user döntése). Addig a gomb nem látszik, helyette az ok és a hiányzó eredmények száma, és a szerver is elutasítja a kérést.
- *Elavulás:* ha a mentés után még módosul egy eredmény, a mentett és az élő összesítő eltérhet. Az élő évre (`source = live`) az admin oldal és a szezonváltás összeveti a mentett JSON-t a builder mostani kimenetével (`standings`, `trophies`, `bestOf`). Eltérés esetén „Eltér az élő adatoktól, generáld újra” figyelmeztetés látszik, és a nullázás tiltva van, amíg újra nem generálod. A nullázás után nincs élő adat, ilyenkor nincs összevetés.
- *Felülírás:* ha az évhez már van mentett összesítő, a mentés gomb mellett egy „Felülírom a meglévőt” jelölőnégyzet is kell. Nélküle a szerver elutasítja.
- *Törlés:* POST + CSRF + böngészős megerősítés. Az élő év törlése után a fül visszaáll az élő nézetre. Egy konvertált régi év törlése után az év füle eltűnik (az újbóli betöltés a `pending.sql`-ből történhet).
- Minden mentés vagy törlés üríti az érintett cache-eket (lásd: Cache).

## Az Eredmények oldal

### Évfülek a szerverről

- A fülek ma a böngésző órájából jönnek (2014 → `new Date().getFullYear()`). Ez januárban hibás (az új év füle a régi szezont mutatja, a tavalyi fül hibát ad).
- **Új:** a `Results.vue` egy végpontból kapja az évek listáját: a mentett összesítők évei ∪ az élő év, növekvő sorrendben. **Az élő év** a legutolsó eredményes esemény éve (`SeasonFacts::closingYear`), ha nincs eredmény, akkor az események legnagyobb éve (`SeasonFacts::currentYear`). Így a következő szezon előre felvitt eseményei nem nyitnak külön fület. Alapból az utolsó van kiválasztva.
- Ha az élő évhez még semmi sincs (új szezon, nincs eredmény), a fül megjelenik, és a mostani „nincs eredmény” üzenetet mutatja.

### Egy év tartalma

Egy végpont: `GET /module/season/{year}` → HTML.
- Van mentett összesítő → csak az összesítő (a Twig-részlettel).
- Nincs, és ez az élő év → az élő összesítő a builderből, alatta a mostani hétvégi táblák (a `/module/results` tartalma, változatlanul, a meglévő FileCache-sel).
- Egyébként → 404 (a Vue a mostani hibapanelt mutatja).

### Kinézet

- A pontversenyek a VB-tábla stílusát használják (`f1-vb-table`, `f1-row`, `trophy.icon` makró darabszámmal). A kupablokkban a kupák a Trófeák oldalhoz hasonlóan darabonként egymás mellett állnak (sok kupánál tördelve). A kockás zászló és az online pötty archív évben nem jelenik meg.
- A blokkok sorrendje: Egyéni pontverseny → Alternatív pontverseny (ha van) → Kupák (ha van) → Legjobbak (ha van). A hiányzó blokk nem jelenik meg, üres helyet sem hagy.
- Mobilon is a panelben marad (a meglévő VB-tábla mobil viselkedése szerint).

## Cache

- **Mentett év:** a válasz `Cache-Control: no-cache` + `ETag` (`year` + `generated_at`), `isNotModified` kezeléssel: a böngésző minden alkalommal újraellenőriz, változatlan adatnál 304-et kap, mentés/törlés után azonnal friss. (A session-listener a választ úgyis `private, max-age=0`-ra írja, mert minden látogató kap sessiont.)
- **Élő év:** ugyanaz a cache-viselkedés, mint ma a `/module/results`-nak (nincs `max-age`, a `module_reload.js` miatt).
- **Mentés/törlés után:** a `season_summary` írás az EasyAdminon kívül történik, ezért a CLAUDE.md szerint mindhárom cache-t üríteni kell: 2LC régiók, `FileCache::clearAll()`, `ResultCache::deleteAll()`.
- HTTP cache réteg nincs (nem cél).

## Szezonváltás

- `SeasonFacts::archiveExists` mostantól azt jelenti: **van `season_summary` sor a `closingYear`-re** (nem az `Information` bejegyzést nézi).
- A nullázás tiltásának szövege: „Hiányzik a(z) {év}. év mentett összesítője. Admin → Karbantartás → Szezon-összesítők.” (linkkel).
- Új tiltás: a lezárt év mentett összesítője **eltér az élő adatoktól** (lásd: Elavulás). Szöveg: „A(z) {év}. év mentett összesítője eltér az élő adatoktól. Generáld újra.”
- A checklistben az `archive` pont szövege ugyanígy változik. Az `alter_archive` és a `hashed_images` pont megszűnik: az alternatív adat a JSON része, az archív HTML-t pedig már semmi nem mutatja.
- A `SeasonFactsProvider::informationExists` és az `alterArchiveExists` mező törlődik, ha más nem használja.

## Tesztelés (a CLAUDE.md szabálya szerint e2e minden új forgatókönyvre)

A konverziós szkriptre nem készül e2e (user döntése). Minden másra igen. Az e2e seed a `season_summary` sorokat közvetlenül tölti fel kitalált adatokkal (`E2eFixtures`/`E2eScenarios`), több formájú évvel: kupák nélkül, alternatív blokkal, legjobbak nélkül, top 3 legjobbakkal.

### e2e (`@season-summary`, új feature fájl)

Admin oldal:
1. Super admin megnyitja a Szezon-összesítők oldalt: a mentett évek és az élő év a helyes állapottal és gombokkal látszik.
2. Az évad nem kész (van eredmény nélküli esemény): a generálás gomb nem látszik, az ok és a hiányzó eredmények száma igen; a közvetlen POST-ot a szerver elutasítja, és nem ment semmit.
3. Az évad kész: a generálás előnézete egyezik az élő év fülén látható összesítővel; mentés után az élő év füle már csak az összesítőt mutatja, a hétvégi táblák eltűnnek.
4. Mentés után egy eredmény módosul az adminban: az admin oldalon az „eltér” figyelmeztetés látszik; újragenerálás után eltűnik.
5. Felülírás jelölőnégyzet nélkül: a szerver elutasítja, a meglévő adat nem változik.
6. Felülírás jelölőnégyzettel: az új adat látszik.
7. Törlés: az élő év füle visszaáll az élő nézetre (összesítő + hétvégi táblák).
8. Törlés egy régi évnél: a fül eltűnik az Eredmények oldalról, a többi év változatlan.
9. Jogosultság: ROLE_ADMIN (nem super) 403-at kap az oldalra és a POST-okra is; vendég a belépéshez kerül.
10. Hibás CSRF token mentésnél és törlésnél: semmi nem változik.

Eredmények oldal:
11. Mentett év minden blokkal (egyéni, alternatív, kupák, legjobbak): a blokkok a helyes sorrendben, a helyes adatokkal, a lemaradás számolva.
12. Mentett év kupák és legjobbak nélkül: ezek a blokkok nem jelennek meg, üres hely sem marad.
13. Élő év mentés nélkül: felül az összesítő, alatta a hétvégi táblák.
14. Évfülek: csak a mentett évek és az élő év látszik; egy `Information` bejegyzés (slug = évszám) önmagában nem ad fület.
15. Januári eset: a böngésző órája a következő évben jár, az élő szezon még a tavalyi → nincs fül a következő évre, az élő év fülén az élő adat látszik.
16. Nem létező év közvetlen kérése (`/module/season/1999`): 404, a Vue hibapanelje.
17. Élő év eredmény nélkül (új szezon): „nincs eredmény” üzenet, nem hiba.
18. Ismeretlen `schemaVersion` egy mentett évben: hibaüzenet, nem félig kirajzolt tartalom.
19. Minden front oldalt érintő forgatókönyv végén: `nem volt szerverhiba`, `nincs böngészőhiba`.

Szezonváltás:
20. A lezárt év összesítője hiányzik → a nullázás tiltva, az új szöveggel, akkor is, ha az `Information` bejegyzés megvan.
21. A mentett összesítő eltér az élő adatoktól → a nullázás tiltva, az „eltér” szöveggel; újragenerálás után engedélyezett.
22. Mentett, az élő adatokkal egyező összesítővel a nullázás engedélyezett; utána a lezárt év füle a mentett összesítőt mutatja, az `Information` bejegyzések és a `season_summary` érintetlenek.

### Unit tesztek (kiegészítés)
- Builder → JSON séma és az összevetés (eltér / egyezik) logikája. DB-t nem író teszt, a CLAUDE.md szerint a phpunit a dev DB-n fut.

### Mérés
- A CLAUDE.md szerint: `/module/season/{év}` mentett évre, és az élő év hideg és meleg úton, összevetve a mostani `/module/results`-szal.

## Élesítés

1. `docs/sql/pending.sql`: új szakasz a `season_summary` `CREATE TABLE`-jével, és egy következő a 12 konvertált év `INSERT`-jeivel (eldobható DB-n kipróbálva).
2. Feltöltés előtt a `pending.sql` lefuttatása élesen, utána az Eredmények oldalon szúrópróba.
3. A 2026-os szezon végén: Admin → Szezon-összesítők → Generálás az élő adatokból → mentés → utána engedélyezett a nullázás.
4. Obsidian évváltási checklist frissítése (az „archív bejegyzés kézzel” lépés helyett a generálás).

## A megvalósítóra bízott részletek

- A JSON-ra DTO-k vagy tömbök, a validálás módja.
- A végpontok pontos nevei, a Twig-részlet szerkezete, a fordítási kulcsok neve.
- A konverziós szkript nyelve és felépítése.
- Hogy a `/module/results` megmarad-e külön végpontként, vagy beolvad a `/module/season/{year}`-be (a `module_reload.js` használatát ellenőrizni kell).

## Eltérések az eredeti tervtől

| Dátum | Eredetileg | Most | Miért |
|---|---|---|---|
| 2026-11-28 | `data`: Doctrine `json` típus | Doctrine `text` (LONGTEXT), az entity kódol | A `server_version: 5.7.9` miatt a `json` típus `JSON` oszlopot generálna, ami a lokális MySQL 5.6-on nincs (user döntése; a Docker → MariaDB 10.11 igazítás külön backlog). |
| 2026-11-28 | Mentett év: `public, max-age=300` + ETag | `no-cache` + ETag | A max-age ütközött az anti-céllal (mentés/törlés után régi állapot); élesen a session-listener miatt amúgy sem érvényesült (user döntése). |
| 2026-11-28 | Holtversenyes sorrend nem szabályozott | Név, majd id szerint mindenhol | Az e2e kimutatta, hogy enélkül az újragenerált összesítő hamisan „eltér” (user döntése). |
| 2026-11-28 | Kupák: a Kupák oldal tábláját használja | Darabonként egymás mellé rakott kupák, tördelve | A user kérése: látványosabb, mint az ikon + darabszám. |
| 2026-11-28 | Konverzió: a forrás minden sora | A 2019-es `TesztElek` tesztfiók kihagyva | A user döntése a konverziós riport után. |
