# Élő frissítés revíziókkal – implementációs terv

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Az élő frissítés darabszámok helyett csoportonkénti revíziókat figyeljen, így a módosításokat is észrevegye (pl. eredményjavítás). A 3 s-os lekérdezés ne futtasson SQL-t.

**Architecture:** Négy revízió (`bets`, `results`, `trophies`, `messages`) egy saját fájlrendszer-cache poolban (`LiveRevisions`). Egy Doctrine-figyelő a flush után növeli az érintett csoportokat, és a kérés vagy parancs végén mindig még egyszer. A `FileCache::clearAll()` minden csoportot növel. A `/module/entity_counts` és a `liveUpdateCount()` Twig függvény a revíziókat adja, a kérés elején, a firewall előtt készült pillanatképből (`LiveRevisionSnapshot`). A JS csak a tartósan elbukó letöltés ritkításával változik.

**Tech Stack:** Symfony 6.4, Doctrine ORM 2.20 (doctrine-bundle ^2.5), PHPUnit, CodeceptJS + Playwright (magyar Gherkin).

**Spec:** `docs/superpowers/specs/2026-11-29-live-update-revisions-design.md` (jóváhagyva 2026-11-29). Olvasd el ezt is, és a CLAUDE.md „Live updates”, „Caching” és „Testing” szakaszát.

## Global Constraints

- A `/module/entity_counts` URL-je és a JSON kulcsai (`results`, `bets`, `trophies`, `messages`) nem változnak. A `visibleInterval.js` nem változik. Az `assets/js/module_reload.js` csak a tartósan elbukó letöltés ritkításával változik (code review után).
- A revízió ezredmásodperces időbélyeg (int). Növeléskor `max(most_ms, előző + 1)`. Ha hiányzik, `most_ms` értékkel jön létre és mentődik.
- Csoport-leképezés (`instanceof`, az Event alosztályai: Qualify, Race, SprintQualify):
  - Bet, BetAttribute → `bets`
  - Result, ResultAttribute, AlternativeChampionship, ChampionshipPoint → `results`
  - Trophy → `trophies`
  - Message → `messages`
  - Event, Driver → `results`, `trophies`
  - User → `results`, `trophies`, `messages`
  - minden más → semmi
- A pool sem a `FileCache::clearAll()`, sem a `ResultCache::deleteAll()` hatására nem ürülhet.
- Sémamódosítás nincs, `pending.sql` nem kell.
- e2e szabályok (CLAUDE.md): minden forgatókönyv `I.seedScenario`-val indul, állapotra vár, nem időre. A front oldalt betöltő forgatókönyvek a `nem volt szerverhiba` / `nincs böngészőhiba` lépéssel zárulnak. Két e2e futás nem mehet egyszerre.
- phpunit a dev DB-n fut: nem írhat adatot. Az új unit tesztek DB nélkül futnak.
- Commit, push és deploy CSAK a végén (Task 5), a user kérése szerint. Közben nincs commit.

## Review Focus

1. **Commit előtti növelés:** külső tranzakción belüli flush (pl. `wrapInTransaction`) után a lap a régi tartalmat töltheti be az új revízióval. Elvárás: a terminate-kor újra nő. A terminate-kori növelés feltétel nélküli, mert a flush utáni cache-ürítések résére is kell (lásd a végén). Tesztje a Task 2-ben.
2. **Hiányzó revízió (deploy, `var/cache/prod` törlés):** minden látható modul pontosan egyszer töltődjön újra, utána nyugalom. Ne legyen végtelen újratöltés (pl. ha a hiányzó értéket nem mentjük el). Tesztje: Task 1 unit és Task 4 e2e 7.
3. **Olyan írás, ami nem kéne, hogy frissítsen:** login, online heartbeat (`FileCache::save`), egy új tipp. Ezek nem tölthetik újra a VB-t, a Kupákat és az üzenőfalat. Tesztje: Task 4 e2e 6. Ha elbukik, derítsd ki, melyik entitás flushol, és ne lazítsd a tesztet.
4. **Az Event alosztályai** (Qualify, Race, SprintQualify) és a kollekció-változások (pl. Bet → BetAttribute) is a megfelelő csoportot növelik. Tesztje a Task 2-ben.
5. **Konzolos írások** (e2e seed, parancsok): a pool és a revíziók a webbel közösek (azonos env), és a seed után a lap nem ragad régi értéken. Tesztje: Task 4, minden forgatókönyv friss seeddel indul.

---

### Task 1: `LiveRevisions` szolgáltatás és a pool

**Files:**
- Create: `src/LiveUpdate/LiveRevisions.php`
- Modify: `config/packages/cache.yaml` (pool: `live_revisions.cache`, `adapter: cache.adapter.filesystem`)
- Test: `tests/Unit/LiveUpdate/LiveRevisionsTest.php`

**Interfaces:**
- Produces:
  - `App\LiveUpdate\LiveRevisions`, konstruktor: `(CacheItemPoolInterface $liveRevisionsCache, ?\Closure $nowMs = null)`. A `$nowMs` tesztben órát ad, alapból `(int) floor(microtime(true) * 1000)`.
  - `public const GROUPS = ['results', 'bets', 'trophies', 'messages'];`
  - `all(): array<string,int>` (minden csoport, a hiányzót létrehozza és menti)
  - `sum(string ...$groups): int`
  - `bump(string ...$groups): void`
  - `bumpAll(): void`
  - Ismeretlen csoport: `\InvalidArgumentException('Unknown live update group "x". Valid: results, bets, trophies, messages')`.

- [ ] **Step 1: Write the failing tests.** `ArrayAdapter` és léptethető óra (closure, ami egy változót ad vissza):
  - `testMissingRevisionIsCreatedOnceAndKept`: `all()` két hívása ugyanazt adja (az óra közben lép).
  - `testBumpUsesNowWhenLater`: előző = 1000, most = 5000 → 5000.
  - `testBumpIsMonotonicWhenClockIsBehind`: előző = 5000, most = 1000 → 5001.
  - `testBumpOnlyTouchesGivenGroups`: `bump('bets')` után a `results` változatlan.
  - `testBumpAllChangesEveryGroup`.
  - `testSumAddsGroups`: `sum('bets','results')` = a kettő összege, `sum()` = 0.
  - `testUnknownGroupIsRejected`: a fenti üzenettel.
- [ ] **Step 2: Run** `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit tests/Unit/LiveUpdate/LiveRevisionsTest.php`. Expected: FAIL (az osztály nem létezik).
- [ ] **Step 3: Implement.** `LiveRevisions` és a pool a `config/packages/cache.yaml`-ban:
  ```yaml
  framework:
      cache:
          pools:
              live_revisions.cache:
                  adapter: cache.adapter.filesystem
  ```
  Az autowiring a `$liveRevisionsCache` argumentumnévvel köti a poolhoz.
- [ ] **Step 4: Run** ugyanazt. Expected: PASS. Ellenőrizd a bekötést is: `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/console debug:container App\\LiveUpdate\\LiveRevisions --show-arguments`. Az első argumentum a `live_revisions.cache` legyen.

### Task 2: Doctrine-figyelő (`LiveRevisionListener`)

**Files:**
- Create: `src/LiveUpdate/LiveRevisionListener.php`
- Test: `tests/Unit/LiveUpdate/LiveRevisionListenerTest.php`

**Interfaces:**
- Consumes: `LiveRevisions::bump(string ...$groups)`.
- Produces: `App\LiveUpdate\LiveRevisionListener`.
  - Regisztráció: `#[AsDoctrineListener(event: Events::onFlush)]` és `#[AsDoctrineListener(event: Events::postFlush)]`. Emellett `EventSubscriberInterface` a `KernelEvents::TERMINATE` és a `ConsoleEvents::TERMINATE` eseményre.
  - `public static function groupsFor(object $entity): list<string>`, a Global Constraints leképezése szerint.
  - `onFlush(OnFlushEventArgs $args): void`: a UnitOfWork beszúrás-, módosítás- és törlés-ütemezéséből, valamint a kollekció-frissítések és -törlések tulajdonosaiból gyűjti a csoportokat.
  - `postFlush(PostFlushEventArgs $args): void`: növeli a gyűjtött csoportokat, és a terminate-re is félreteszi őket (mindig).
  - `onTerminate(): void`: a félretett csoportokat még egyszer növeli, majd üríti a listát.

- [ ] **Step 1: Write the failing tests.**
  - `testGroupsFor` (data provider, egy sor entitásonként). Benne van a `new Qualify()` → `['results','trophies']`, a `new User()` → `['results','trophies','messages']`, a `new Feed()` → `[]`.
  - `testPostFlushBumpsCollectedGroupsOnce`: mockolt `EntityManagerInterface` és `UnitOfWork` (beszúrás: Bet, módosítás: Result). Utána a `bets` és a `results` nőtt, a `trophies` nem. Valódi `LiveRevisions` `ArrayAdapter`-rel és léptethető órával.
  - `testCollectionOwnerCounts`: egy kollekció-frissítés, amelynek tulajdonosa Bet → `bets` nő.
  - `testEmptyFlushBumpsNothing`.
  - `testTerminateBumpsTheFlushedGroupsAgainOnce`: postFlush után nő, `onTerminate()` után újra nő (tranzakciótól függetlenül). Egy második `onTerminate()` már nem növel.
- [ ] **Step 2: Run** `... php bin/phpunit tests/Unit/LiveUpdate/LiveRevisionListenerTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** a fenti felülettel.
- [ ] **Step 4: Run.** Expected: PASS. Ellenőrizd a regisztrációt is: `... php bin/console debug:event-dispatcher kernel.terminate` listázza a figyelőt. A Doctrine-figyelőt a `debug:container --tag=doctrine.event_listener` mutatja.

### Task 3: Bekötés – végpont, Twig, `FileCache`, takarítás

**Files:**
- Modify: `src/Controller/Module/ModuleReloaderController.php` (`EntityCounts` helyett `LiveRevisions::all()`)
- Modify: `src/Twig/AppExtension.php` (`liveUpdateCount` → `[LiveRevisions::class, 'sum']`; a `LiveRevisions` implementálja a `RuntimeExtensionInterface`-t, ahogy eddig az `EntityCounts`)
- Modify: `src/Cache/FileCache.php` (konstruktor: `(ParameterBagInterface $parameterBag, ?LiveRevisions $liveRevisions = null)`; a `clearAll()` a törlés után `bumpAll()`-t hív; doc-komment, miért)
- Delete: `src/LiveUpdate/EntityCounts.php`, `tests/Unit/LiveUpdate/EntityCountsTest.php`
- Modify: `src/Repository/Bet.php`, `Trophy.php`, `Message.php` (a már nem használt `getBetCount()`, `getTrophyCount()`, `getMessageCount()` törlése; a `getResultCount()` marad, mert használják)
- Test: `tests/Unit/LiveUpdate/LiveRevisionsTest.php` (új eset), és egy `FileCache` unit teszt: `tests/Unit/Cache/FileCacheLiveRevisionsTest.php`

**Interfaces:**
- Consumes: `LiveRevisions::all()`, `sum()`, `bumpAll()`.
- Produces: `/module/entity_counts` → `{"results":int,"bets":int,"trophies":int,"messages":int}` (revíziók); `liveUpdateCount(...groups)` → int.

- [ ] **Step 1: Write the failing test.** `testClearAllBumpsEveryRevision`: `FileCache` temp könyvtárral és valódi `LiveRevisions`-szel (`ArrayAdapter`). A `clearAll()` után minden csoport nőtt.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** a fenti módosításokat. A template-ekben (`base.html.twig`, `controller/module/actual.html.twig`, `message_wall.html.twig`) nem kell módosítás.
- [ ] **Step 4: Run** a teljes phpunitot: `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit`. Expected: OK (a 2 meglévő, környezetfüggő skip maradhat).
- [ ] **Step 5: Kézi ellenőrzés:**
  - `cache:clear` (dev és e2e).
  - `curl -s http://127.0.0.1:8000/module/entity_counts` → négy ~1,7·10¹² érték, két hívás között azonos.
  - A `/` oldalon a `data-module-count` = a megfelelő revízió.
  - `curl` a `/admin/maintenance/cache_clear`-re nem kell. Ezt az e2e fedi.

### Task 4: e2e (`@live`)

**Files:**
- Modify: `tests/e2e/helpers/E2eHelper.js`. Új `clearLiveRevisions()`: `docker compose exec … php bin/console cache:pool:clear live_revisions.cache --env=e2e`. Ez nem JSON-t ír ki, ezért ne a `_console` JSON-parse ágát használd. Új `moduleRoutesOnPage()` → a `.reload-able-module` elemek `/module/<data-module-route>` listája.
- Modify: `tests/e2e/step_definitions/live_update_steps.js`
- Modify: `tests/e2e/features/live_update.feature` (a fejléc leírása: revíziók, nem darabszám)

**Interfaces:**
- Consumes: a meglévő `E2eHelper` metódusok (`requestsTo`, `waitForRequestTo`, `now`, `loginAs`), az `adminPage.openEdit(crud, id)` / `saveAndReturn()`, az `adminResultPage.openEdit(resultId)` / `fill(codes, sc)` / `save()` / `seeSaved()`, a `ctx.events`, `ctx.results`, a meglévő Aktuális / VB lépések.
- Produces (új lépések, mind külön `session('admin-bongeszo', …)`-ban, a nyitott lap közben marad):
  - `egy másik böngészőben az admin a/az {string} eredményét erre javítja: {string}` (+ opcionális `, safety car: "…"`, regex, mint az `admin_steps.js`-ben)
  - `egy másik böngészőben a szuperadmin az {int}. helyezés bajnoki pontját átírja erre: {int}`
  - `egy másik böngészőben a szuperadmin átnevezi a/az {string} eseményt erre: {string}` (`#Event_name`)
  - `egy másik böngészőben a szuperadmin a/az {int}. üzenet szövegét átírja erre: {string}` (`#Message_content`)
  - `egy másik böngészőben az admin üríti a cache-t` (`/admin/maintenance/cache_clear`)
  - `a szerveren törlődnek az élő frissítés revíziói` (`clearLiveRevisions()`)
  - `újratöltés nélkül megjelenik az üzenőfalon: {string}` (már létezik, `common_steps.js`)
  - `újratöltés nélkül a/az {string} tábla címe: {string}` (35 s-os várakozással)
  - `minden élő modul pontosan egyszer töltődik újra` (megvárja, hogy minden, a lapon lévő modulra menjen ≥ 1 kérés, utána 7 s-ig nem jön újabb; a számolás a lépés indulásától)
  - `csak az Aktuális tábla töltődött újra` (actual ≥ 1, a többi lapon lévő modul 0)

- [ ] **Step 1: Write the scenarios** (mindegyik `nem volt szerverhiba` + `nincs böngészőhiba` lépéssel zárul):
  1. **Eredményjavítás:** `lezajlott hétvége van eredményekkel` → vendégként megnyitja az Aktuális oldalt → a VB tabella élén „E2E User1” 15 ponttal (meglévő élő lépés) → egy másik böngészőben az admin az „Időmérő” eredményét erre javítja: `NOR VER LEC PIA HAM RUS SAI ALO GAS ALB` → újratöltés nélkül a VB tabella élén „E2E User2” áll 15 ponttal. (Az értékek a `weekend.feature`-ből: javítás után User2 nyer, 73 > 64.)
  2. **Bajnoki pontok:** `lezajlott hétvége van eredményekkel` → vendég, Aktuális → egy másik böngészőben a szuperadmin az 1. helyezés bajnoki pontját átírja erre: 25 → újratöltés nélkül a VB tabella élén „E2E User1” áll 25 ponttal (`point_table.feature` 1. forgatókönyve).
  3. **Esemény átnevezése:** `nyitott hétvége van` → vendég, Aktuális → egy másik böngészőben a szuperadmin átnevezi az „Időmérő” eseményt erre: „E2E Átnevezett Időmérő” → újratöltés nélkül az „IDŐMÉRŐ” tábla címe: „E2E Átnevezett Időmérő”. (Előtte nézd meg, mit ad a `a/az {string} tábla címe` lépés az Event nevéből, és igazítsd az elvárt szöveget.)
  4. **Üzenet átírása:** `nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel` → „E2E User1” belép → egy másik böngészőben a szuperadmin a 105. üzenet szövegét átírja erre: „Átírt üzenet” → újratöltés nélkül megjelenik az üzenőfalon: „Átírt üzenet”.
  5. **Cache-ürítés (Doctrine-t megkerülő út):** `nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel` → „E2E User1” belép → megnyitja az Aktuális oldalt → egy másik böngészőben az admin üríti a cache-t → minden élő modul pontosan egyszer töltődik újra.
  6. **Csak az érintett modul:** ugyanaz a seed → „E2E User1” belép → megnyitja az Aktuális oldalt → egy másik böngészőben „E2E User2” leadja az időmérő tippjét → újratöltés nélkül megjelenik az „IDŐMÉRŐ” táblán: „Tippesek: E2E User2” → csak az Aktuális tábla töltődött újra.
  7. **Hiányzó revízió:** `nyitott hétvége van` → vendég, Aktuális → a szerveren törlődnek az élő frissítés revíziói → minden élő modul pontosan egyszer töltődik újra.
- [ ] **Step 2: Implement** a lépéseket és a helpert.
- [ ] **Step 3: Run** `npm run dev`, a cache ürítése az e2e env-ben, majd `npm --prefix tests/e2e test -- --grep @live`. Expected: 14 passed (7 meglévő + 7 új).
- [ ] **Step 4: Ellenpróba.** `git stash push` a Task 1–3 `src/` és `config/` változásaira (a teszteket hagyd), `npm run dev`, cache ürítés, `@live`. Expected: az új 1–4. és 7. forgatókönyv elbukik. Utána `git stash pop`, újra `npm run dev` és cache ürítés.

### Task 5: Dokumentáció, teljes futás, commit, push, deploy

**Files:**
- Modify: `CLAUDE.md`, a „Live updates” szakasz: darabszám helyett revíziók; mi növeli őket (figyelő, `FileCache::clearAll()`); a fegyelmi szabály (Doctrine-t megkerülő írás → `FileCache::clearAll()` vagy `AppCacheFlusher`); a pool neve; a lekérdezés 0 SQL.
- Modify: `docs/superpowers/specs/2026-11-29-live-update-revisions-design.md` (Státusz: megvalósítva)
- Vault: `Projects/F1Tipp/Élő frissítés (module_reload, polling) – leltár és a Chrome-os elavult tábla.md`. A „Nyitott: a darabszám-alapú figyelés…” sor helyére a megoldás, a leltártáblában a „Mikor tölt újra” oszlop (revízió). Mérföldkő a dátummal.

- [ ] **Step 1:** Dokumentáció a fentiek szerint.
- [ ] **Step 2: Run** a teljes phpunitot és a teljes e2e-t (`npm run e2e`, kb. 20 perc, háttérben, egyszerre csak egy fusson). Expected: phpunit OK, e2e minden zöld (eddig 174 + 7 új).
- [ ] **Step 3: Commit és push** a masterre (a user engedélyezte). Egy commit, angol üzenettel, a `Co-Authored-By` sorral. `git push origin master`.
- [ ] **Step 4: Deploy csomag** a CLAUDE.md „Deploy” szakasza szerint (archive → composer `--no-dev` → `assets:install` → `encore production` → smoke teszt a :8099-en, plusz a `/module/entity_counts` legyen 200, négy revízióval → leállítás a `/proc/*/cmdline` alapján → takarítás). Nincs `pending.sql`. A usernek: feltöltés után törölni kell a `var/cache/prod`-ot. Ez a revíziókat is nullázza, így minden nyitott lap egyszer újratölt, ez várt viselkedés.

## Eltérések az eredeti tervtől

| Dátum | Eredetileg | Most | Miért |
|---|---|---|---|
| 2026-11-29 | Terminate-kori újranövelés csak `isTransactionActive()` esetén (`testInsideOuterTransactionBumpsAgainOnTerminate`). | Mindig, egyszer (`testTerminateBumpsTheFlushedGroupsAgainOnce`). | A flush utáni cache-ürítések (EasyAdminSubscriber, Calculator, `reCalculateResults`) résébe eső lekérdezés elavult tartalmat töltene be az új revízióval. A spec is így módosult. |
| 2026-11-29 | A JS nem változik. | A `module_reload.js` a tartósan elbukó letöltést egyre ritkábban, villogás nélkül próbálja újra (e2e: „Tartósan elbukó modul-letöltést…”). | Code review: tartós 5xx vagy az üzenőfal 401-e kilépés után 3 s-onként villogott. |
| 2026-11-29 | Az üzenőfal kiinduló értéke a template-ben (`liveUpdateCount('messages')`). | A `MessageWallRuntimeExtension` olvassa ki, az üzenetek előtt (`MessageWallLiveCountTest`). | Code review: a template-beli szám az üzenetek lekérdezése UTÁN értékelődött ki. |
| 2026-11-29 | A `liveUpdateCount()` a renderelés pillanatában olvassa a poolt (`LiveRevisions::sum`). | A kérés elején, a firewall előtt készült pillanatképből (`LiveRevisionSnapshot`, `LiveRevisionSnapshotTest`, `LiveRevisionSnapshotWiringTest`); a `/module/entity_counts` is ebből. | 2. code review: a body és a firewall a VB-usereket a sidebar előtt betölti, az identity map a régi pontokat adja vissza; egy közbeeső eredménymentés után a VB napokig elavult maradhatott volna. |
