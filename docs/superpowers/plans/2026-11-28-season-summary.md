# Szezon-összesítő – megvalósítási terv

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Az Eredmények oldal minden éve egy DB-ben tárolt JSON-összesítőből, egyetlen Twig-részlettel jelenjen meg; az aktuális évet az admin generálja, a nullázás ehhez kötött.

**Architecture:** Új `season_summary` tábla (év → JSON). Egy `SeasonSummaryBuilder` az élő adatból állítja elő ugyanazt a JSON-t, amit a mentett évek tárolnak; a `templates/season_summary/_summary.html.twig` rajzolja ki mindkettőt. A `/module/season/{year}` végpont dönti el, hogy mentett vagy élő nézet jár; az évfülek a `/api/seasons`-ből jönnek. A régi 12 év egy eldobható szkripttel, SQL-ként kerül be.

**Tech Stack:** Symfony 6.4, Doctrine ORM 2.20, EasyAdmin 4, Twig, Vue 3 (`Results.vue`), CodeceptJS (magyar Gherkin), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-28-season-summary-design.md`

## Global Constraints

- MySQL 5.6: nincs `JSON` oszloptípus → `LONGTEXT`; InnoDB, `utf8mb4`.
- Nincs Doctrine migráció: a sémaváltozás kézzel, a `docs/sql/pending.sql` új számozott szakaszaként (a meglévő 1–4 után: **5.** `CREATE TABLE`, **6.** a 12 év `INSERT`-jei), eldobható DB-n kipróbálva.
- Minden `season_summary` írás az EasyAdminon kívül történik → mindhárom cache ürítése: 2LC (entity, collection, query régiók), `FileCache::clearAll()` (a `ResultsOfChampionshipController::RESULTS_CACHE_KEY` megtartásával, ahogy a `SeasonReset`), `ResultCache::deleteAll()`.
- Admin oldal: ROLE_SUPER_ADMIN, POST + CSRF minden írásra.
- JSON `schemaVersion` = 1; blokk-kulcsok: `standings[].key` ∈ {`main`, `alternative`}, `bestOf[].key` ∈ {`qualify`, `race`, `weekend`}; kupaértékek 25/18/15.
- Szövegek (pontosan):
  - nullázás tiltása, ha hiányzik: `Hiányzik a(z) {év}. év mentett összesítője. Admin → Karbantartás → Szezon-összesítők.`
  - nullázás tiltása, ha eltér: `A(z) {év}. év mentett összesítője eltér az élő adatoktól. Generáld újra.`
  - admin figyelmeztetés: `Eltér az élő adatoktól, generáld újra`
  - admin, ha nem kész az évad: `Az évad még nem kész: {n} eseménynek nincs eredménye`
- e2e: minden új forgatókönyvre (a konverziós szkriptre nem), magyar Gherkin, `@season-summary` tag, az új lépésfájlok és page objectek regisztrálva a `codecept.conf.js`-ben; a front oldalt betöltő forgatókönyvek végén `nem volt szerverhiba` + `nincs böngészőhiba`. Két e2e futás soha ne fusson egyszerre.
- phpunit a dev DB-n fut: adatot módosító phpunit teszt tilos.
- Commit csak a user kérésére / jóváhagyásával; az üzenet végén `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Nem kész évad közvetlen POST-tal:** a gomb rejtése mellett a szerver is utasítsa el a generálást (Task 6, e2e 2. forgatókönyv POST-része).
2. **Az élő év = lezárt év a következő szezon előre felvitt eseményeivel:** a `previous-season` seedben a 3. hétvége már az idei évben van; a fülek között csak a tavalyi év (élő) lehet, idei nem (Task 5, 15. forgatókönyv).
3. **Holtverseny a legjobbaknál:** több név egy pontszámon egy sorban, vesszővel (Task 3 unit + Task 5 e2e 11.).
4. **Ékezetes nevek a JSON-ban és a `pending.sql`-ben:** `json_encode` `JSON_UNESCAPED_UNICODE`, és `SET NAMES utf8mb4` (Task 1 + Task 8: az `INSERT` eldobható DB-n visszaolvasva ugyanazt az ékezetes nevet adja).
5. **Mentés után cache:** a mentett/törölt év azonnal látszik az Eredmények oldalon, akkor is, ha előtte melegítettük (Task 6 e2e 3. és 7.: előtte betöltjük az oldalt).

---

### Task 1: `season_summary` tábla, entity, repository

**Files:**
- Create: `src/Entity/SeasonSummary.php`, `src/Repository/SeasonSummaryRepository.php`
- Modify: `docs/sql/pending.sql` (új **5.** szakasz)
- Test: `tests/Unit/SeasonSummary/SeasonSummaryEntityTest.php`

**Interfaces:**
- Produces:
  - `App\Entity\SeasonSummary` (tábla `season_summary`, `#[ORM\Cache(usage: 'NONSTRICT_READ_WRITE')]` a többi entitás mintájára): `__construct(int $year, array $data, string $source, \DateTimeImmutable $generatedAt)`, `getYear(): int`, `getData(): array`, `getSource(): string`, `getGeneratedAt(): \DateTimeImmutable`, `replace(array $data, string $source, \DateTimeImmutable $generatedAt): void`. Konstansok: `SOURCE_LIVE = 'live'`, `SOURCE_INFORMATION = 'information'`.
  - `SeasonSummaryRepository::findYears(): list<int>` (növekvő), `find(int $year): ?SeasonSummary` (örökölt).
- Oszlopok: `year SMALLINT UNSIGNED PK` (nem generált), `data LONGTEXT` (Doctrine `json` típus), `source VARCHAR(32)`, `generated_at DATETIME` (`datetime_immutable`).

- [ ] **Step 1:** Unit teszt: `testReplaceOverwritesDataSourceAndDate` – `new SeasonSummary(2025, ['a'=>1], 'information', d1)`, `replace(['b'=>2], 'live', d2)` után a getterek az újat adják, `getYear()` 2025 marad.
- [ ] **Step 2:** Futtatás: `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit tests/Unit/SeasonSummary` → FAIL (osztály nincs).
- [ ] **Step 3:** Entity + repository megírása.
- [ ] **Step 4:** `php bin/console doctrine:schema:update --dump-sql` a konténerben: csak a `season_summary` `CREATE TABLE` jelenhet meg (más eltérés = hiba, ne futtasd). Ebből készül az 5. szakasz: `CREATE TABLE season_summary (...) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB;` a meglévő szakaszok fejlécformátumával („5. Szezon-összesítők (season_result branch, 2026-11-28)”).
- [ ] **Step 5:** Az 5. szakasz lefuttatása a dev DB-n (`f1tippelek`), majd `--dump-sql` → üres. Teszt PASS.
- [ ] **Step 6:** Commit: `Add the season_summary table`.

### Task 2: A JSON-séma: validálás és összevetés

**Files:**
- Create: `src/SeasonSummary/SummarySchema.php`
- Test: `tests/Unit/SeasonSummary/SummarySchemaTest.php`

**Interfaces:**
- Produces:
  - `SummarySchema::VERSION = 1`
  - `SummarySchema::assertValid(array $data): void` – `\InvalidArgumentException`-t dob, ha: `schemaVersion !== 1`; nincs `standings` vagy nincs benne `main`; egy `standings` sorban hiányzik `place`/`name`/`points`; `trophies` se nem `null`, se nem `{values, rows}`; egy `bestOf` sorban nincs `names` (nem üres lista) vagy `points`.
  - `SummarySchema::sameContent(array $a, array $b): bool` – a `standings`, `trophies`, `bestOf` kulcsok szigorú egyezése (`===`), a `year` és a `schemaVersion` nem számít.

- [ ] **Step 1:** Tesztek: `testValidFullSummaryPasses` (a spec példája), `testMinimalSummaryPasses` (csak `main`, `trophies: null`, `bestOf: []`), `testUnknownSchemaVersionFails` (2), `testMissingMainFails`, `testEmptyBestOfNamesFails`, `testSameContentIgnoresYear`, `testSameContentDetectsPointChange` (egy `points` 204 → 205 → `false`).
- [ ] **Step 2:** Futtatás → FAIL.
- [ ] **Step 3:** Megvalósítás.
- [ ] **Step 4:** Futtatás → PASS.
- [ ] **Step 5:** Commit: `Validate and compare season summary JSON`.

### Task 3: Közös forrás a kupákhoz és a legjobbakhoz

A builder ugyanazt a számítást használja, mint a Kupák oldal és az oldalsáv. A Kupák oldal és az oldalsáv kinézete nem változhat.

**Files:**
- Create: `src/SeasonSummary/TrophyStandings.php`
- Modify: `src/Controller/Module/SeasonTrophiesController.php` (a számítás kikerül), `src/Repository/Bet.php` (`getTopQualifyBets`, `getTopRaceBets`), `src/Repository/Trophy.php` (`getTopWeekendUsers`), `templates/extension/user_championship.html.twig` (a `record` nevei), `tests/e2e/pages/SidebarPage.js` csak ha a DOM változik (nem kellene).
- Test: `tests/Unit/SeasonSummary/TrophyStandingsTest.php`

**Interfaces:**
- Produces:
  - `TrophyStandings::VALUES = ['gold' => 25, 'silver' => 18, 'bronze' => 15]`
  - `TrophyStandings::rows(iterable $users): list<array{name: string, gold: int, silver: int, bronze: int, points: int}>` – a `User::getPodiumTrophies()`-ból, pont szerint csökkenő, stabil sorrendben (azonos pontnál a bemenet sorrendje marad). Ha minden pont 0, a bemenet sorrendje.
  - A három `getTop*()` visszatérése: `array<int $points, list<string> $names>` (eddig `implode(', ')`-elt string). A ResultCache kulcsok új nevet kapnak (`topQualifyBets_v2`, `topRaceBets_v2`, `topWeekendUsers_v2`), hogy a régi alakú cache-bejegyzés ne kerüljön elő.
- A `user_championship.html.twig`-ben a név: `{{ names|join(', ') }}`. A `SeasonTrophiesController` a sablonnak ugyanazt a `user_trophies` szerkezetet adja, mint eddig (a sablon nem változik), csak a `TrophyStandings`-ből építve.

- [ ] **Step 1:** Unit teszt `TrophyStandingsTest` (User stubokkal, `getPodiumTrophies()` → `['gold' => [t,t], 'silver' => null, 'bronze' => [t]]`): `testPointsAre25_18_15PerTrophy` (2 arany + 1 bronz = 65), `testSortedByPointsDescending`, `testTieKeepsInputOrder`, `testNullTypesCountAsZero`.
- [ ] **Step 2:** FAIL → megvalósítás → PASS.
- [ ] **Step 3:** Repository- és sablonmódosítás.
- [ ] **Step 4:** Regresszió: `npm --prefix tests/e2e test -- --grep "@standings|@season"` és a Kupák oldal feature-je (a `TrophiesPage` használói: `grep -l trophiesPage tests/e2e/step_definitions` alapján a tag) → mind PASS. Kézi szúrópróba: a `http://127.0.0.1:8000/` oldalsáv „Legjobbjai” sorai és a `/#/trophies` változatlanok.
- [ ] **Step 5:** Commit: `Share the trophy standings and best-of lists`.

### Task 4: `SeasonSummaryBuilder` (élő összesítő)

**Files:**
- Create: `src/SeasonSummary/SeasonSummaryBuilder.php`
- Test: `tests/Unit/SeasonSummary/SeasonSummaryBuilderTest.php`

**Interfaces:**
- Consumes: `UserChampionshipOrderResolver::getUserChampionShipOrder()`, `UserRepository::getAlternativeChampionshipUsers()`, `TrophyStandings::rows()`, a Task 3 `getTop*()` metódusai, `SummarySchema::VERSION`.
- Produces: `SeasonSummaryBuilder::build(int $year): array` – a spec JSON-ja:
  - `standings`: egyetlen `main` blokk; `place` = index + 1 a resolver sorrendjében; `points` = `(int) alternativePointSummary` (null → 0); `trophies` = a `getPodiumTrophies()` darabszámai (`{gold, silver, bronze}` int).
  - `trophies`: `{values: TrophyStandings::VALUES, rows: TrophyStandings::rows(...)}`; ha minden sor pontja 0 → `null`.
  - `bestOf`: `qualify`, `race`, `weekend` sorrendben, csak a nem üresek; sorok `{names, points}` a `getTop*()` sorrendjében.
- A kimenet mindig átmegy a `SummarySchema::assertValid`-on (a teszt ellenőrzi).

- [ ] **Step 1:** Tesztek (mockolt resolver/repo-kkal): `testMainStandingsFollowResolverOrder`, `testNullAlternativePointsBecomeZero`, `testEmptyBestOfBlocksAreOmitted`, `testTrophiesNullWhenNobodyHasATrophy`, `testOutputIsValidSchema`.
- [ ] **Step 2:** FAIL → megvalósítás → PASS.
- [ ] **Step 3:** Commit: `Build the live season summary`.

### Task 5: Megjelenítés: Twig-részlet, végpontok, `Results.vue`

**Files:**
- Create: `templates/season_summary/_summary.html.twig`, `templates/controller/module/season.html.twig`, `src/Controller/Module/SeasonController.php`, `src/SeasonSummary/SeasonYears.php`, `tests/e2e/features/season_summary.feature`, `tests/e2e/step_definitions/season_summary_steps.js`, `tests/e2e/pages/SeasonSummaryPage.js` (front-rész)
- Modify: `assets/js/components/Results.vue`, `src/E2e/E2eScenarios.php` (+ `season-archives` seed), `tests/e2e/codecept.conf.js`, `tests/e2e/features/admin.feature` (a „korábbi szezon oldal” forgatókönyv), `tests/e2e/pages/ResultsPage.js` (az évválasztás a szerver fülein), `translations/messages.hu.xlf`
- Test: `tests/Unit/SeasonSummary/SeasonYearsTest.php`

**Interfaces:**
- Consumes: Task 1 repository, Task 2 `assertValid`, Task 4 `build()`, `SeasonFactsProvider::load()` (`closingYear`, `currentYear`).
- Produces:
  - `SeasonYears::liveYear(?int $closingYear, ?int $currentYear): ?int` = `$closingYear ?? $currentYear`; `SeasonYears::tabs(list<int> $savedYears, ?int $liveYear): list<int>` = unió, növekvő, duplikáció nélkül.
  - `GET /api/seasons` → `{"years": [..], "selected": <utolsó>}` (JSON).
  - `GET /module/season/{year}` (`requirements: year = \d{4}`) → HTML:
    - mentett év → `_summary` (`archived: true`), `Cache-Control: public, max-age=300`, `ETag` = `md5(year . generatedAt->format('U'))`, `isNotModified` → 304;
    - nincs mentett, és `year === liveYear` → `_summary` a `build()`-ből (`archived: false`), alatta a meglévő hétvégi táblák (a `ResultsController` FileCache-es logikája közös privát/szolgáltatás-metódusba kiemelve, a `results.html.twig` include-olva); fejlécek, mint ma a `/module/results`-nál;
    - különben 404. Hibás séma (`assertValid` kivétel) → 500 helyett a sablon hibapanelje: `Az év összesítője nem olvasható.` (HTTP 200, hogy a Vue ne a generikus hibát mutassa).
  - `_summary.html.twig` változói: `summary` (array), `archived` (bool). Blokkok sorrendje: main → alternative → trophies → bestOf (qualify, race, weekend); hiányzó blokk nem renderel semmit. DOM-horgok az e2e-nek: `#season-summary[data-year]`, `[data-block="main|alternative|trophies|best-qualify|best-race|best-weekend"]`, soronként `.f1-row` `.f1-name`, `.f1-num--main` (pont), `.f1-num--dim` (lemaradás, `+ N`, az első sorban üres). A VB-tábla (`f1-vb-table`) és a `trophy.icon` makró újrahasznosítva; kockás zászló és online pötty nincs.
  - `Results.vue`: a `created()` a `/api/seasons`-ből tölti a füleket (a 2014-es ciklus és a `currentYear` kiesik), minden év a `/module/season/{year}`-t kéri; a mostani `requestId` és hibakezelés marad. A `/module/results` végpont megmarad (a `module_reload.js` és más hívók miatt; ellenőrizd `grep -rn "module/results" assets src templates`).
- Seed `season-archives`: a `previous-season` seed (tavalyi lezárt szezon, Y = tavalyi év) + két `season_summary` sor: **Y−2** minden blokkal (main 3 sor holtversennyel, alternative 2 sor, trophies, bestOf mindhárom, a race-ben 2 név egy pontszámon) és **Y−3** csak `main`-nel (`trophies: null`, `bestOf: []`); + egy **Y−4** sor `schemaVersion: 2`-vel; + egy `Information` slug = `Y−5`. Az értékek konstansokként az `E2eScenarios`-ban, a lépések onnan olvasnak.

- [ ] **Step 1:** `SeasonYearsTest`: `testLiveYearPrefersClosingYear` (2025, 2026 → 2025), `testLiveYearFallsBackToCurrentYear` (null, 2027 → 2027), `testTabsUnionSortedUnique` ([2023, 2025], 2025 → [2023, 2025]). FAIL → megvalósítás → PASS.
- [ ] **Step 2:** A `season_summary.feature` front-forgatókönyvei (a spec 11–19.), Gherkin + lépések + page object, a `season-archives` seeddel:
  - 11. Y−2: a blokkok sorrendje `main, alternative, trophies, best-qualify, best-race, best-weekend`; a main sorai `[név, pont, lemaradás]` a seed szerint; a best-race sora `"<név1>, <név2>" <pont>`.
  - 12. Y−3: csak a `main` blokk van, `trophies`/`best-*` blokk nincs a DOM-ban.
  - 13. Y (élő, mentés nélkül): felül `#season-summary[data-year=Y]` `main` blokkja a VB-tábla pontjaival, alatta a `.f1-weekend` szekciók (2 nagydíj).
  - 14. + 15. A fülek pontosan `[Y−4, Y−3, Y−2, Y]`: nincs Y−5 (csak Information), és nincs idei (Y+1) fül, pedig az idei évben is van esemény; alapból Y van kiválasztva.
  - 16. `/module/season/1999` közvetlenül → 404; a fülek között nem szerepel.
  - 17. `open-weekend` seed (nincs eredmény): az élő év füle a „nincs eredmény” üzenetet mutatja, nem hibapanelt.
  - 18. Y−4 (séma 2): a `Az év összesítője nem olvasható.` szöveg látszik, blokk nincs.
  - Minden forgatókönyv vége: `nem volt szerverhiba`, `nincs böngészőhiba`.
- [ ] **Step 3:** Futtatás `npm --prefix tests/e2e test -- --grep @season-summary` → FAIL.
- [ ] **Step 4:** Megvalósítás (controller, sablonok, `Results.vue`, seed, fordítások). `npm run dev`.
- [ ] **Step 5:** `admin.feature` „Szerkesztett szabályok és egy új, korábbi szezon oldal”: a 2015-ös Információ-rész kikerül (az Információ már nem ad fület); helyette a szabályok része marad. A 14. forgatókönyv fedi, hogy az Információ nem ad fület.
- [ ] **Step 6:** `npm --prefix tests/e2e test -- --grep "@season-summary|@admin|@season"` → PASS.
- [ ] **Step 7:** Commit: `Render every season from one summary template`.

### Task 6: Admin „Szezon-összesítők” oldal

**Files:**
- Create: `src/Controller/Admin/SeasonSummaryController.php`, `templates/admin/season_summary.html.twig`, `src/SeasonSummary/SeasonSummaryStatus.php`, `src/Cache/AppCacheFlusher.php`, `tests/e2e/pages/AdminSeasonSummaryPage.js`
- Modify: `src/Controller/Admin/DashboardController.php` (menü a Karbantartásban, a Szezonváltás elé, `fas fa-archive`, `->setPermission('ROLE_SUPER_ADMIN')`), `src/Season/SeasonReset.php` (a `clearCaches()` az `AppCacheFlusher`-t hívja), `src/E2e/E2eScenarios.php` (+ `season-unfinished` seed), `translations/messages.hu.xlf` (`admin_maintenance_season_summary` = „Szezon-összesítők”), `tests/e2e/features/season_summary.feature`, `tests/e2e/step_definitions/season_summary_steps.js`, `tests/e2e/codecept.conf.js`
- Test: `tests/Unit/SeasonSummary/SeasonSummaryStatusTest.php`

**Interfaces:**
- Consumes: Task 1–4, `SeasonFactsProvider`, `SeasonYears::liveYear()`.
- Produces:
  - `AppCacheFlusher::flushAll(): void` – `em->clear()`, 2LC entity/collection/query régiók ürítése, `ResultCache::deleteAll()`, `FileCache::clearAll()` a pilóta-VB kulcs megtartásával (a mostani `SeasonReset::clearCaches()` törzse, áthelyezve).
  - `SeasonSummaryStatus` (tiszta logika): `missingResults(int $year): int` (DBAL: az év eseményei közül azok száma, amelyekhez nincs `result`), `isStale(SeasonSummary $saved, array $live): bool` = `source === live` és `!SummarySchema::sameContent(saved->getData(), live)`.
  - Útvonalak (mind `#[IsGranted('ROLE_SUPER_ADMIN')]`):
    - `GET /admin/maintenance/season_summary` (`season_summary`): sorok a mentett évekre + az élő évre; oszlopok: év, állapot (`nincs mentve (élő szezon)` / `mentve · élő adatokból|régi bejegyzésből · Y-m-d H:i`), figyelmeztetés (`Eltér az élő adatoktól, generáld újra` vagy `Az évad még nem kész: {n} eseménynek nincs eredménye`), gombok. DOM: `tr[data-year]`, `[data-status]`, `[data-action="generate|delete"]`.
    - `GET /admin/maintenance/season_summary/{year}/preview` (`season_summary_preview`): csak az élő évre és kész évadra (különben flash + vissza); kirajzolja a `_summary`-t a `build()`-ből, alatta a mentés-űrlap (`_token` `season_summary_save`, ha már van sor: `overwrite` jelölőnégyzet „Felülírom a meglévőt”).
    - `POST /admin/maintenance/season_summary/{year}/save`: sorrend: CSRF → élő év és `missingResults === 0` → ha létezik és nincs `overwrite=1` → elutasítás; különben `build()` újra (nem a böngészőből jövő adat!), `assertValid`, mentés `SOURCE_LIVE`-val, `flushAll()`, flash siker.
    - `POST /admin/maintenance/season_summary/{year}/delete`: CSRF (`season_summary_delete`) → törlés → `flushAll()`. A gombon `onclick="return confirm('Biztosan törlöd a(z) {év}. év összesítőjét?')"`.
  - Flash szövegek: siker `A(z) {év}. év összesítője elmentve.` / `A(z) {év}. év összesítője törölve.`; hiba `Érvénytelen kérés, semmi nem változott.` (CSRF), `Az évad még nem kész, nem generálható.`, `Már van mentett összesítő. A felülíráshoz jelöld be: „Felülírom a meglévőt”.`
- Seed `season-unfinished`: tavalyi év (fix dátumok, mint a `previous-season`): 1. hétvége eredménnyel, 2. hétvége (Y-07-04/05) tippekkel, eredmény nélkül.

- [ ] **Step 1:** `SeasonSummaryStatusTest` (csak az `isStale`, DB nélkül): `testInformationSourceIsNeverStale`, `testLiveSourceStaleWhenContentDiffers`, `testLiveSourceFreshWhenEqual`. FAIL → megvalósítás → PASS.
- [ ] **Step 2:** e2e (a spec 1–10.), a `season_summary.feature`-ben:
  1. Szuperadmin a menüből megnyitja: `previous-season` seeddel az Y sor `nincs mentve (élő szezon)` + generálás gomb; `season-archives` seeddel a Y−2 sor `mentve · régi bejegyzésből` (a seed `source = information`).
  2. `season-unfinished`: az Y sorban `Az évad még nem kész: 2 eseménynek nincs eredménye`, generálás gomb nincs; a böngészőből közvetlenül küldött save POST → flash `Az évad még nem kész, nem generálható.`, és `season_summary`-ben nincs Y sor (adatbázis-ellenőrző lépés, az `app:e2e:counts` bővítésével: `season_summaries`).
  3. `previous-season`: előbb „E2E User1” megnyitja az Eredmények oldalt (meleg cache), majd a szuperadmin előnézet → az előnézet `main` sorai = az élő év fülének `main` sorai → mentés → az Eredmények oldal Y füle: van `#season-summary`, nincs `.f1-weekend`.
  4. Mentés után az admin átírja az 1. hétvége futameredményét `Q_OUTSIDERS`-re (a `season_fix.feature` eredményjavító lépésével; ha nincs illeszkedő, új lépés az `AdminResultPage`-re építve) → admin oldalon `Eltér az élő adatoktól, generáld újra`; újragenerálás (felülírással) után nincs figyelmeztetés.
  5. Felülírás jelölőnégyzet nélkül → flash `Már van mentett összesítő…`; a mentett `generated_at` nem változott.
  6. Felülírással → flash siker, `generated_at` újabb.
  7. Törlés az élő évnél (előtte az Eredmények oldal betöltve) → az Y fül újra `#season-summary` + `.f1-weekend`.
  8. Törlés Y−2-nél → a fülek között nincs Y−2, Y−3 és Y marad.
  9. „E2E Admin”: menüpont nincs; GET 403; save és delete POST 403; vendég: GET 401, POST 401 (a `season_reset.feature` mintájára); adatbázis változatlan.
  10. Hamis CSRF token save-nél és delete-nél → `Érvénytelen kérés, semmi nem változott.`; adatbázis változatlan.
  - A front oldalt érintők végén: `nem volt szerverhiba`, `nincs böngészőhiba`.
- [ ] **Step 3:** FAIL → megvalósítás (controller, sablon a `season_reset.html.twig` stílusában, menü, `AppCacheFlusher`, `SeasonReset` átállítása, seed) → `npm --prefix tests/e2e test -- --grep "@season-summary|@season-reset"` PASS.
- [ ] **Step 4:** Commit: `Generate and manage season summaries in the admin`.

### Task 7: Szezonváltás: a mentett összesítőhöz kötve

**Files:**
- Modify: `src/Season/SeasonFacts.php` (`archiveExists` jelentése; új `bool $archiveStale`; `alterArchiveExists` törölve), `src/Season/SeasonFactsProvider.php` (`season_summary` sor létezése; stale = `SeasonSummaryStatus::isStale(saved, builder->build(closingYear))`, csak ha van eredmény), `src/Season/SeasonResetGuard.php`, `src/Season/SeasonChecklist.php` (`archive` szöveg; `hashedImages`, `alterArchive`, `findHashedImageUrls` törölve), `templates/admin/season_reset.html.twig` (`archive` link → `season_summary` route; „Megmarad” szövegbe: „szezon-összesítők”), `src/E2e/E2eScenarios.php` (a `previous-season*` seed: az Információ mellett `season_summary` sor Y-ra, a builderből; `previous-season-no-archive`: nincs `season_summary` sor, de az Információ megvan), `tests/e2e/features/season_reset.feature`, `tests/e2e/step_definitions/season_reset_steps.js`
- Test: `tests/Unit/Season/SeasonResetGuardTest.php`, `SeasonChecklistTest.php`, `SeasonFactsProviderTest.php` (meglévők frissítése)

**Interfaces:**
- Consumes: Task 4 `build()`, Task 6 `SeasonSummaryStatus::isStale()`.
- Produces: `SeasonResetGuard::blockReasons()` új szövegei (Global Constraints); a checklist `archive` OK: `A(z) {év}. év összesítője elmentve`, FAIL: `Hiányzik a(z) {év}. év mentett összesítője (a nullázás tiltva)`, stale: FAIL `A(z) {év}. év mentett összesítője eltér az élő adatoktól (a nullázás tiltva)`.

- [ ] **Step 1:** Unit tesztek: `testMissingSummaryBlocks`, `testStaleSummaryBlocks`, `testFreshSummaryAllows` (guard); checklist: az `archive` három állapota, és hogy nincs `hashed_images`/`alter_archive` kulcs. FAIL → megvalósítás → PASS.
- [ ] **Step 2:** `season_reset.feature` átírása:
  - „Archív Információ nélkül…” → „Mentett összesítő nélkül tiltott a nullázás, generálás után engedélyezett” (spec 20.): `previous-season-no-archive` (Információ VAN) → tiltás a hiányzó-szöveggel, nincs gomb; szuperadmin generál és ment a Szezon-összesítők oldalon → van gomb.
  - Új (spec 21.): mentés után eredményjavítás → tiltás az „eltér” szöveggel; újragenerálás után van gomb.
  - „A megnyitás óta tiltottá vált…”: az Információ törlése helyett a `season_summary` sor törlése az admin oldalon; a visszavétel újragenerálással.
  - Checklist-forgatókönyvek: az `archive` szövegei az újak; a „hash-es kép-URL” és az „alter-bejegyzés” forgatókönyvek törölve.
  - „A nullázás után a front azonnal az üres szezont mutatja”: a végén a tavalyi fül a mentett összesítőt mutatja (`#season-summary[data-year=Y]`, a `main` sorai a nullázás előtti VB-pontokkal), nem az „E2E archív” szöveget (spec 22.); és az `Information` + `season_summary` sorok száma változatlan (a „minden más adat változatlan” lépés `app:e2e:counts` listája bővül `season_summaries`-szel).
- [ ] **Step 3:** `npm --prefix tests/e2e test -- --grep @season-reset` → PASS; phpunit teljes → PASS.
- [ ] **Step 4:** Commit: `Tie the season reset to the saved season summary`.

### Task 8: A régi 12 év egyszeri konverziója (eldobható, e2e nélkül)

A szkript a scratchpadben él, nem kerül a repóba. Csak a kimenete (6. SQL-szakasz) kerül be.

**Files:**
- Create (scratchpad): `convert_archives.py` (Python, `-I`, stdlib `html.parser` vagy `lxml`, ha elérhető), kimenet `out/{év}.json`, `out/report.txt`
- Modify: `docs/sql/pending.sql` (új **6.** szakasz: „Régi szezonok összesítői (egyszeri konverzió az Információ-bejegyzésekből)”, évenként `INSERT INTO season_summary (year, data, source, generated_at) VALUES (…, 'information', '2026-11-28 00:00:00');`)

- [ ] **Step 1:** Forrás: a dev DB `information` `{év}` és `alter-{év}` tartalma, `--default-character-set=utf8mb4`-gyel kimentve. Összevetés az éles nyilvános `https://f1tippelek.hu/information_content/{év}` válaszával (a hash-képcsere – `pending.sql` 3. szakasz – miatti eltérésen kívül): ha egy év élesen más, az éles a forrás. Az eltéréseket a `report.txt` rögzíti.
- [ ] **Step 2:** Évenként a spec formátumtáblája szerint: `main` (név, pont, `place` = sorrend, 2024–2025-ben a forrás helyezésszáma), `alternative` (2018 a bejegyzésből, 2017/2019/2020 az `alter-` bejegyzésből: a végső összesítő táblája), `trophies` („KUPÁK” tábla, ha van, különben az ikonok darabszáma; 2014–2016: `null`), `bestOf` (névcsoportok pontszám szerint). A hétvégi tipptáblákat átugorja. Nem egyértelmű blokknál leáll az évre.
- [ ] **Step 3:** Automatikus keresztellenőrzés a `report.txt`-be, évenként: játékosszám; a `main` pontjai nem növekvők; KUPÁK-tábla vs. ikonok darabszáma (eltérés = figyelmeztetés); kupapontok = 25·arany + 18·ezüst + 15·bronz; minden JSON átmegy a `SummarySchema::assertValid`-on (egy kis PHP-hívással a konténerben).
- [ ] **Step 4:** A 6. szakasz generálása (`json_encode` `JSON_UNESCAPED_UNICODE`, SQL-escape), és kipróbálás eldobható DB-n: `CREATE DATABASE f1tipp_tmp`, 5. + 6. szakasz, 12 sor, egy ékezetes név visszaolvasva helyes, `DROP DATABASE`.
- [ ] **Step 5:** A 6. szakasz lefuttatása a dev DB-n, majd az Eredmények oldalon (`http://127.0.0.1:8000/#/results`) mind a 12 év kirajzolva. Évenkénti összevetés az eredeti `/information_content/{év}`-vel; az összevetésről a usernek egy rövid riport (évenként: játékosszám, első 3, kupák, legjobbak, eltérések).
- [ ] **Step 6:** A user jóváhagyása után commit: `Convert the 2014–2025 archives to season summaries`.

### Task 9: Mérés, dokumentáció

**Files:**
- Modify: `CLAUDE.md` (Domain rules → „Results page”: az évek a `season_summary`-ből, az élő év szabálya, a régi „Archive HTML may only use hash-free image URLs” sor törlése; a Notes szezonváltás-bekezdésében az archív feltétel), `docs/superpowers/specs/2026-11-28-season-summary-design.md` (Státusz: megvalósítva)
- Obsidian: `Projects/F1Tipp/Évváltási checklist (szezonváltás).md` (1. pont: az Információ-bejegyzés helyett Admin → Szezon-összesítők → generálás; a hash-kép figyelmeztetés kivezetése), és egy új jegyzet `Projects/F1Tipp/2026-11-28 Szezon-összesítő (season_result).md` (döntések: JSON + Twig, HttpCache elvetve, konverzió eldobható szkripttel; mérési eredmények)

- [ ] **Step 1:** Mérés prod kernellel (a backlog-jegyzet módszerével): `/module/season/{mentett év}` meleg és hideg (cache ürítés után), az élő év `/module/season/{Y}` meleg és hideg, összevetve a mostani `/module/results`-szal. Elvárás: mentett év meleg < 10 ms; az élő év hideg útja legfeljebb a mostani `/module/results` hideg útja + a builder (ezt mérni, nem feltételezni).
- [ ] **Step 2:** Dokumentáció frissítése.
- [ ] **Step 3:** Teljes e2e (`npm run e2e`) és phpunit → PASS.
- [ ] **Step 4:** Commit: `Document the season summaries`.
