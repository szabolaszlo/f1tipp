# Pilóta-VB csak cronból – implementációs terv

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A pilóta-VB widget soha ne hívjon RapidAPI-t a látogató kérésén belül, és a tárolt állást semmilyen cache-ürítés ne törölje.

**Architecture:**
- Az állás saját fájltárolóba kerül (`ChampionshipStandingsStore`, a FileCache-en és a kernel cache-en kívül).
- Az API-hozzáférés egy cserélhető `ChampionshipApiFetcher` mögé kerül (éles: Guzzle; e2e: fájl + hívásnapló).
- A letöltés és a leképezés logikája a `ChampionshipStandingsUpdater`-be költözik, ezt csak a cron hívja.
- A widget-végpont csak olvas: üres tárolónál 200 + `available: false`.

**Tech Stack:** Symfony 6.4, PHP 8.4, symfony/cache FilesystemAdapter, Guzzle, Vue 3, CodeceptJS (Playwright, magyar Gherkin), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-30-championship-standings-cron-only-design.md`

## Global Constraints

- A látogatói kérés (`/module/championship_result`, bármely oldal) **soha** nem hív külső API-t; RapidAPI-t csak a `/cron/championship_result_cache_warmer` hív.
- Tároló mappa: élesben `%kernel.project_dir%/var/cache/championship`, e2e-ben `%kernel.project_dir%/var/cache/championship-e2e`; mindkettő a kernel cache-könyvtárán kívül. A `FileCache::clearAll()`, a `var/cache/<env>` törlése és az admin „Cache ürítése” nem érinti.
- Átállás: üres tárolónál egyszer átveszi a régi FileCache-kulcsot (`result_of_championship`), ha az nem üres.
- Widget-válasz üres tárolónál: HTTP 200, `{"id": "resultsOfChampionship", "available": false}`; egyébként a mostani adat + csapatszínek + `"available": true`.
- Cron: siker → 200 `OK`; bármilyen hiba → 503 `RapidAPI error`, a tároló érintetlen.
- Guzzle: `timeout` 5, `connect_timeout` 3; fejlécek: `x-rapidapi-host: api-formula-1.p.rapidapi.com`, `x-rapidapi-key`.
- Az üres állapot szövege a widgetben: „A pilóta-VB állása most nem elérhető.”
- phpunit a dev DB-n fut: adatmódosító teszt tilos; a tesztek ideiglenes mappába írnak, nem a közös `var/cache`-be.
- e2e: minden forgatókönyv `nem volt szerverhiba` + `nincs böngészőhiba` lépéssel zárul; két e2e futás soha ne fusson egyszerre.

## Review Focus

1. **Az e2e alapállás minden seednél visszaáll** (tároló = alapállás, API-fájlok és hívásnapló törölve), különben a forgatókönyvek egymásba folynak. A Task 5 a „nem volt RapidAPI-hívás” lépéssel a forgatókönyvek elején is ellenőrzi.
2. **Félig sikeres API-válasz** (pilóták igen, konstruktőrök nem) nem írhat félkész állapotot. Task 2 unit + Task 5 e2e (8.).
3. **Régi kulcs átvétele:** csak nem üres tömböt vegyen át; az üres `[]` (a FileCache miss-értéke) maradjon „üres tároló”. Task 1 unit.
4. **A widget a tároló sérült vagy hiányos tartalmánál** (pl. nincs `driverStandings`) ne dobjon 500-at: a mostani `?? []` védelem maradjon meg. Task 3 integráció.
5. **A cron 503-a az e2e-ben** nem böngészős kérés, ne jelenjen meg szerverhibaként, de a státuszát a lépés ellenőrizze. Task 5 helper.

---

### Task 1: Saját tároló az állásnak, átvétellel a régi kulcsból

**Files:**
- Create: `src/Championship/ChampionshipStandingsStore.php`
- Modify: `config/services.yaml` (`parameters`: `app.championship_dir: '%kernel.project_dir%/var/cache/championship'`, megjegyzéssel)
- Modify: `config/services_e2e.yaml` (`app.championship_dir: '%kernel.project_dir%/var/cache/championship-e2e'`; nem a kernel cache-könyvtárában, mert azt az admin „Cache ürítése” törli)
- Test: `tests/Unit/Championship/ChampionshipStandingsStoreTest.php`

**Interfaces:**
- Produces:
  - `App\Championship\ChampionshipStandingsStore`
  - `__construct(string $championshipDir, FileCache $fileCache)` (a `$championshipDir`-t a services.yaml köti az `app.championship_dir`-re)
  - `const LEGACY_FILE_CACHE_KEY = 'result_of_championship'`
  - `get(): ?array`: null, ha üres
  - `save(array $standings): void`
  - `clear(): void` (e2e)

- [ ] **Step 1: Write the failing tests.** Mindegyik teszt ideiglenes mappát használ (`sys_get_temp_dir() . '/f1tipp-test-' . uniqid()`, tearDown-ban törölve), és valódi `FileCache` példányt (`new FileCache(new ParameterBag(['app.file_cache_dir' => $tmp . '/file-cache']))`).
  - `test_empty_store_returns_null`: `get()` → `null`
  - `test_saved_standings_are_returned`: `save(['event' => 1, 'driverStandings' => [...]])` → `get()` ugyanazt adja
  - `test_file_cache_clear_all_keeps_standings`: `save(X)`; `$fileCache->clearAll()` → `get()` === X
  - `test_takes_over_legacy_file_cache_key_once`:
    - `$fileCache->save('result_of_championship', X)` → `get()` === X;
    - utána `$fileCache->clearAll()` → `get()` még mindig X (átmásolta)
  - `test_empty_legacy_value_is_not_taken_over`: nincs régi kulcs → `get()` null, és nem jön létre üres bejegyzés (`save` nem futott: egy második `get()` is null)
  - `test_clear_empties_store`: `save(X)`, `clear()` → null; a régi kulcsot sem veszi át újra, ha közben nincs

- [ ] **Step 2: Run, expect FAIL (class not found).** `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit tests/Unit/Championship/ChampionshipStandingsStoreTest.php`

- [ ] **Step 3: Implement.** `FilesystemAdapter('', 0, $championshipDir)`, egyetlen kulcs (`standings`). A `get()` miss esetén `$fileCache->get(LEGACY_FILE_CACHE_KEY)`; ha az nem üres tömb, `save()`, majd visszaadja. Paraméterek a két yaml-ban.

- [ ] **Step 4: Run, expect PASS.** Ugyanaz a parancs.

- [ ] **Step 5: Commit.** `Store the championship standings outside the file cache`

### Task 2: API-hozzáférés és a frissítő (cron logika)

**Files:**
- Create: `src/Championship/ChampionshipApiFetcher.php` (interfész)
- Create: `src/Championship/RapidApiFetcher.php`
- Create: `src/Championship/ChampionshipStandingsUpdater.php`
- Modify: `config/services.yaml` (`App\Championship\ChampionshipApiFetcher: '@App\Championship\RapidApiFetcher'`; `RapidApiFetcher` `$apiKey: '%env(default::RAPIDAPI_KEY)%'`)
- Test: `tests/Unit/Championship/ChampionshipStandingsUpdaterTest.php`

**Interfaces:**
- Consumes: `ChampionshipStandingsStore::save(array)` (Task 1)
- Produces:
  - `interface ChampionshipApiFetcher { public function fetch(string $url): ?string; }`: a nyers választörzs, vagy null bármilyen hálózati vagy HTTP hibánál
  - `RapidApiFetcher::__construct(?string $apiKey)`: Guzzle, a Global Constraints szerinti timeoutokkal és fejlécekkel; `GuzzleException` → null
  - `ChampionshipStandingsUpdater::__construct(ChampionshipApiFetcher $fetcher, ChampionshipStandingsStore $store)`
  - `const DRIVER_URL = 'https://api-formula-1.p.rapidapi.com/rankings/drivers?season=%d'`, `const CONSTRUCT_URL = 'https://api-formula-1.p.rapidapi.com/rankings/teams?season=%d'`
  - `refresh(int $currentYear): bool`

- [ ] **Step 1: Write the failing tests.** A fetcher egy tesztbeli fake: URL → válasz, és rögzíti a hívott URL-eket. A store mock, vagy valódi ideiglenes mappával.
  - `test_saves_mapped_standings_on_success`:
    - pilóta-válasz `{"response":[{"position":1,"points":320,"wins":7,"driver":{"id":20,"name":"Lando Norris","abbr":"NOR","number":4,"image":"i.png"}}]}`;
    - csapat-válasz `{"response":[{"position":1,"points":610,"team":{"name":"McLaren Racing"}}]}`;
    - → `true`, és a mentett tömb pontosan: `['event' => 1, 'driverStandings' => [['position' => 1, 'points' => 320, 'wins' => 7, 'Driver' => ['driverId' => 20, 'givenName' => 'Lando', 'familyName' => 'Norris', 'code' => 'NOR', 'permanentNumber' => 4, 'image' => 'i.png']]], 'constructStandings' => [['position' => 1, 'points' => 610, 'Constructor' => ['name' => 'McLaren Racing']]]]`;
    - a hívott URL-ek: `drivers?season=2026`, `teams?season=2026`.
  - `test_falls_back_to_previous_season_when_current_is_empty`: a 2026-os pilóta-lista `[]` → a 2025-ös pilóta- és csapatlistát menti; a hívott URL-ek: `drivers?season=2026`, `drivers?season=2025`, `teams?season=2025`.
  - `test_driver_error_saves_nothing`: pilóta → null → `false`, a store `save` nem hívódik.
  - `test_team_error_saves_nothing`: pilóták rendben, csapat → null → `false`, nincs `save`.
  - `test_non_json_saves_nothing`: pilóta → `'<html>'` → `false`, nincs `save`.
  - `test_missing_response_list_saves_nothing`: pilóta → `'{"errors":{"token":"invalid"}}'` → `false`, nincs `save`.

- [ ] **Step 2: Run, expect FAIL.** `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit tests/Unit/Championship/ChampionshipStandingsUpdaterTest.php`

- [ ] **Step 3: Implement.** A leképezés és a szezon-visszaesés változatlanul a mostani `ResultsOfChampionshipController::getResults` / `fetchRanking` logikája, a `DriverName::split`-tel. A JSON-dekódolás és a `response`-lista ellenőrzése az updaterben történik, nem a fetcherben.

- [ ] **Step 4: Run, expect PASS.**

- [ ] **Step 5: Commit.** `Move the RapidAPI download behind a fetcher and an updater`

### Task 3: Végpontok átállítása, a kimentős trükk törlése

**Files:**
- Modify: `src/Controller/Module/ResultsOfChampionshipController.php` (a `getResults`/`fetchRanking`, a Guzzle és a `RESULTS_CACHE_KEY` törlése)
- Modify: `src/Cache/AppCacheFlusher.php` (csak `FileCache::clearAll()`, kimentés nélkül; a docblock frissítése)
- Modify: `tests/Integration/Controller/ChampionshipResultColorsTest.php`
- Modify: `tests/Unit/Season/SeasonResetTest.php` (a `get`/`save` sorrend-elvárás törlése; a `clearAll` egyszer)
- Modify: minden további `RESULTS_CACHE_KEY`-hivatkozás (`grep -rn RESULTS_CACHE_KEY src tests`); az `E2eFixtures` a Task 5-ben.

**Interfaces:**
- Consumes: `ChampionshipStandingsStore::get()` (Task 1), `ChampionshipStandingsUpdater::refresh(int)` (Task 2)
- Produces:
  - `GET /module/championship_result`: üres tárolónál 200 `{"id":"resultsOfChampionship","available":false}`; egyébként az adat + `teamColor` + `id` + `"available": true`
  - `GET /cron/championship_result_cache_warmer`: `refresh((int) date('Y'))` → 200 `OK` / 503 `RapidAPI error`

- [ ] **Step 1: Write the failing tests** (`ChampionshipResultColorsTest`). A tárolót ideiglenes mappára cseréli (`static::getContainer()->set(ChampionshipStandingsStore::class, ...)`), a fetchert pedig `createMock(ChampionshipApiFetcher::class)`-ra, `expects($this->never())->method('fetch')`-csel.
  - a meglévő színteszt az új tárolóval, plusz `self::assertTrue($data['available'])`, és a fetcher nem hívódik;
  - `test_empty_store_answers_unavailable_without_calling_the_api`: 200, `['id' => 'resultsOfChampionship', 'available' => false]`;
  - `test_incomplete_store_does_not_fail`: a tárolóban `['event' => 1]` → 200, `available: true`, nincs kivétel;
  - `test_cron_answers_503_and_keeps_store_when_api_fails`: a fetcher mock null-t ad → 503, a tároló tartalma változatlan;
  - a „nem írhat a közös cache-könyvtárba” ellenőrzés maradjon meg, az új mappára is (`var/cache/championship`).

- [ ] **Step 2: Run, expect FAIL.** `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit tests/Integration/Controller/ChampionshipResultColorsTest.php`

- [ ] **Step 3: Implement** a controller két actionjét, az `AppCacheFlusher`-t és a `SeasonResetTest` igazítását.

- [ ] **Step 4: Run the whole phpunit suite, expect PASS.** `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit`

- [ ] **Step 5: Commit.** `Serve the championship widget from the store only`

### Task 4: Widget: „nem elérhető” állapot

**Files:**
- Modify: `assets/js/components/ChampionshipResult.vue`
- Modify: `assets/js/translations.js` (`championshipResult.unavailable: 'A pilóta-VB állása most nem elérhető.'`)

**Interfaces:**
- Consumes: a Task 3 `available` mezője

- [ ] **Step 1: Implement.**
  - `available === false` → a hiba-ág mintájára egy `f1-board` a meglévő fejléccel és egy `f1-board__note` elemmel, a fordítási kulccsal. Legyen egy célzható osztálya is: `f1-board__note--unavailable`.
  - A sikeres válasz utáni `visibleInterval` ilyenkor is induljon el (a kód már így tesz, ha a `.then` ág fut).
  - A `.catch` ág változatlan.
- [ ] **Step 2: Build.** `npm run dev`, és a várt eredmény: hiba nélkül lefut. (A viselkedést a Task 5 e2e-je ellenőrzi.)
- [ ] **Step 3: Commit.** `Show a friendly note while the championship standings are missing`

### Task 5: E2e: fájlos API, seed-parancs, forgatókönyvek

**Files:**
- Create: `src/E2e/E2eChampionshipFetcher.php` (implements `ChampionshipApiFetcher`)
- Create: `src/E2e/E2eChampionship.php` (állapotok írása)
- Create: `src/Command/E2e/E2eChampionshipCommand.php` (`app:e2e:championship`, `E2eGuard`-dal, mint a többi e2e parancs)
- Modify: `config/services.yaml` (`App\E2e\E2eChampionshipFetcher: $dir: '%kernel.project_dir%/var/e2e-championship'`), `config/services_e2e.yaml` (`App\Championship\ChampionshipApiFetcher: '@App\E2e\E2eChampionshipFetcher'`)
- Modify: `src/E2e/E2eFixtures.php::clearCaches()`: `$this->fileCache->clearAll()`, utána `$store->save(self::championshipStandings())`, és `E2eChampionship::reset()` (API-fájlok és `calls.log` törlése). A FileCache-be már nem ír pilóta-VB-t.
- Modify: `tests/e2e/helpers/E2eHelper.js`: `async httpGet(path)` → `{status, body}` Node `fetch`-csel; nem a böngésző kérése, ezért a szerverhiba-gyűjtés nem látja.
- Create: `tests/e2e/pages/ChampionshipPage.js`, `tests/e2e/step_definitions/championship_steps.js`, `tests/e2e/features/championship_standings.feature` (`@championship`)
- Modify: `tests/e2e/codecept.conf.js` (a step-fájl és a `championshipPage` regisztrálása)

**Interfaces:**
- Consumes: `ChampionshipApiFetcher` (Task 2), `ChampionshipStandingsStore::save/clear` + `LEGACY_FILE_CACHE_KEY` (Task 1), widget DOM (Task 4)
- Produces:
  - **`E2eChampionshipFetcher::fetch(string $url)`:**
    - a `rankings/(drivers|teams)?season=(\d{4})` URL-ből a `{dir}/{drivers|teams}-{év}.json` fájlt olvassa;
    - minden hívásnál egy sort fűz a `{dir}/calls.log`-hoz;
    - hiányzó fájl → null;
    - ismeretlen URL → `LogicException`.
  - **`app:e2e:championship store <default|empty|legacy>`:**
    - `legacy`: a tároló üres, az alapállás a FileCache `LEGACY_FILE_CACHE_KEY` kulcsán van.
  - **`app:e2e:championship api <ok|preseason|down|garbage|no-response|drivers-only>`:**
    - `ok`: idei pilóták élén `Lando Norris` (NOR) 320, csapatok élén `McLaren Racing` 610;
    - `preseason`: az idei pilóta-lista `[]`; a tavalyi pilóták élén `Oscar Piastri` (PIA) 290, csapatok élén `McLaren Racing` 580;
    - `down`: nincs fájl;
    - `garbage`: a pilóta-fájl `<html>`;
    - `no-response`: a pilóta-fájl `{"errors":{"token":"invalid"}}`;
    - `drivers-only`: pilóták mint az `ok`-nál, csapat-fájl nincs.
    - Az év a szerver `date('Y')`-ja.
  - **`app:e2e:championship calls`:** utolsó sor `{"calls": [<url>, ...]}`.
  - Minden parancs utolsó sora JSON (a `_console` ezt parse-olja).

- [ ] **Step 1: Write the feature file.** Minden forgatókönyv vendégként, az Aktuális oldalon (főoldal) nézi az oldalsávot. Az alapállás vezetője `Verstappen` 300, a konstruktőröké `McLaren` 500 (`E2eFixtures::championshipStandings`). A forgatókönyvek:
  1. **Alapállás:** `Amennyiben nyitott hétvége van` / `Ha vendégként megnyitja az Aktuális oldalt` / `Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal` / `És a konstruktőri VB élén "McLaren" áll 500 ponttal` / `És nem volt RapidAPI-hívás`
  2. **Üres tároló:** `És a pilóta-VB tároló üres` → `Akkor a pilóta-VB helyén ez áll: "A pilóta-VB állása most nem elérhető."` (legfeljebb 5 s várakozással) / `És nem volt RapidAPI-hívás`
  3. **Üres tároló → cron → újratöltés nélkül:** üres tároló + `a RapidAPI új állást ad`; a lap megnyitása után `Ha lefut a pilóta-VB cron` / `Akkor a cron válasza 200` / `És újratöltés nélkül a pilóta-VB élén "Norris" áll 320 ponttal`. Ez a lépés legfeljebb 75 s-ot vár (a widget 60 s-os ütemben kérdez); az oldal közben nem töltődik újra.
  4. **Sikeres cron:** `a RapidAPI új állást ad` / cron / 200 / a lap megnyitása / `Norris` 320, `McLaren Racing` 610 / `És 2 RapidAPI-hívás volt`
  5. **Szezon eleje:** `a RapidAPI még csak a tavalyi állást adja` → 200, `Piastri` 290, `McLaren Racing` 580, 3 hívás
  6. **Elérhetetlen API:** `a RapidAPI elérhetetlen` → `a cron válasza 503`, `Verstappen` 300
  7. **Hibás válasz (forgatókönyv-vázlat):** `a RapidAPI <hiba>` (Példák: `hibás választ ad` → garbage, `lista nélküli választ ad` → no-response) → 503, `Verstappen` 300
  8. **Félig sikeres:** `a RapidAPI csak a pilóták állását adja` → 503, `Verstappen` 300 és `McLaren` 500
  9. **Admin műveletek után megmarad, API-hívás nélkül:** külön forgatókönyvek, a meglévő lépésekkel, mindegyik után a főoldal megnyitása, `Verstappen` 300, `nem volt RapidAPI-hívás`:
     - eredményjavítás: `lezajlott hétvége van eredményekkel` + `egy másik böngészőben az admin az "Időmérő" eredményét erre javítja: "NOR VER LEC PIA HAM RUS SAI ALO GAS ALB"`;
     - eredménytörlés: `az admin törli a "Futam" eredményét`;
     - cache-ürítés: `egy másik böngészőben az admin üríti a cache-t`;
     - újraszámolás: `egy másik böngészőben az admin újraszámolja az összes pontot`;
     - bajnoki pont: `egy másik böngészőben a szuperadmin az 1. helyezés bajnoki pontját átírja erre: 25`;
     - szezonváltás: `a tavalyi szezon lezárult, az összesítője mentve` + `egy másik böngészőben a szuperadmin nullázza a szezont`.
  10. **Átállás:** `csak a régi cache-ben van pilóta-VB állás` → `Verstappen` 300; utána `egy másik böngészőben az admin üríti a cache-t`, a lap újranyitása → még mindig `Verstappen` 300; nem volt RapidAPI-hívás.

  Minden forgatókönyv vége: `És nem volt szerverhiba` / `És nincs böngészőhiba`.

- [ ] **Step 2: Implement** a PHP-oldalt (fetcher, `E2eChampionship`, parancs, `clearCaches`, yaml), a helper `httpGet`-et, a page objectet és a lépéseket.
  - **Page object:** `scrollTo('#championship-result')`, mert a widget `IntersectionObserver`-rel tölt.
  - **Vezetők leolvasása:** a két `.f1-board` első `.f1-row` sorának `.f1-name` szövegéből (családnév; a konstruktőrnél a teljes név) és `.f1-num--main` értékéből.
  - **A cron-lépés** a `httpGet('/cron/championship_result_cache_warmer')` státuszát `ctx`-be teszi.
  - **A 3. forgatókönyv** az „újratöltés nélkül” állítást egy betöltéskor beállított `window.__e2eNoReload = true` jelzővel ellenőrzi, ami a végén is megvan.
  - **Hívásszám-lépések:** `app:e2e:championship calls`.

- [ ] **Step 3: Run the new feature, expect PASS.** `npm --prefix tests/e2e test -- --grep @championship`

- [ ] **Step 4: Ellenpróba.** Ideiglenesen tedd vissza a régi viselkedést: a widget üres tárolónál hívja az `updater->refresh()`-t. Ekkor a 2. forgatókönyvnek („nem volt RapidAPI-hívás”) buknia kell. Utána állítsd vissza.

- [ ] **Step 5: Commit.** `Cover the cron-only championship standings end to end`

### Task 6: Teljes ellenőrzés és dokumentáció

**Files:**
- Modify: `CLAUDE.md`:
  - „Production Cron Jobs” → championship sor: a tároló (`ChampionshipStandingsStore`, `var/cache/championship`), a widget soha nem hív API-t, e2e: `@championship`, az `app:e2e:championship` és a fájlos fetcher;
  - a Caching résznél egy sor: az állás nem a FileCache-ben van.
- Modify: Obsidian `Projects/F1Tipp/2026-11-30 Teljesítmény-audit (mért, rangsorolt).md` (1. pont: javítva a branchen, a commitok, élesítésre vár) és `Évváltási checklist (szezonváltás).md`, ha a pilóta-VB kulcsot említi.

- [ ] **Step 1: Teljes phpunit.** `docker exec -w /var/www/f1tipp_sf4 f1tipp-php-1 php bin/phpunit`, és a várt eredmény: mind zöld (a meglévő skipek maradnak).
- [ ] **Step 2: Teljes e2e** (egyedüli futásként). `npm run dev && npm run e2e`, és a várt eredmény: mind zöld, az `@live` is.
- [ ] **Step 3: Kézi ellenőrzés lokálisan.** Ürítsd a `var/cache/championship`-et, nyisd meg a http://127.0.0.1:8000/ oldalt: a widget a „nem elérhető” szöveget mutatja, és a válasz azonnali (curl: `/module/championship_result` < 100 ms, 200).
- [ ] **Step 4: Commit.** `Document the cron-only championship standings`

## Eltérések az eredeti tervtől

| Dátum | Eredetileg | Most | Miért |
|---|---|---|---|
| 2026-11-30 | e2e tárolómappa: `%kernel.cache_dir%/championship` (Global Constraints, Task 1) | `%kernel.project_dir%/var/cache/championship-e2e` | Az admin „Cache ürítése” (`ClearCacheController`) a kernel cache-könyvtárát törli, így a tároló vele együtt elveszett volna, és a „cache-ürítés után is megmarad” e2e forgatókönyv nem az éles viselkedést tesztelte volna. A megvalósítás közben derült ki; a code review is megerősítette. |
