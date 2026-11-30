# Pilóta-VB widget: csak a cron hívja a RapidAPI-t – terv

Dátum: 2026-11-30 · Méret: kis változtatás (rövid terv) · Előzmény: a teljesítmény-audit 1. pontja (Obsidian: „2026-11-30 Teljesítmény-audit (mért, rangsorolt)”)

## Miért

Az oldalsáv pilóta- és konstruktőri VB widgetje (`ChampionshipResult.vue`, minden oldalon) üres cache esetén a látogató kérésén belül hívja a RapidAPI-t (`ResultsOfChampionshipController::indexAction` → `getResults`), és hibánál nem jegyez meg semmit. Elérhetetlen API mellett ez **mérten 6,0 s kérésenként**, minden kérésnél újra, és közben egy PHP-FPM workert foglal. Néhány nyitott lap így megállíthatja a Nethelyen az egész oldalt; egészséges API mellett pedig a kvótát égeti.

A cache négy admin műveletnél is kiürül, mert a `FileCache::clearAll()` a kulcsot is törli:
- eredmény módosítása vagy törlése (`EasyAdminSubscriber::reCalculateResults`);
- teljes pontújraszámolás;
- bajnoki pont mentése;
- kézi cache-ürítés.

Csak az `AppCacheFlusher` (szezonváltás, összesítő-mentés) és az e2e seed menti ki és írja vissza.

## Célok

- A látogató kérése **soha** nem hív külső API-t. A RapidAPI-t csak a `/cron/championship_result_cache_warmer` hívja (élesben 15 percenként).
- A tárolt állást semmilyen cache-ürítés nem törli; csak egy sikeres cron-futás írja felül.
- Üres tárolónál a widget azonnal barátságos „nem elérhető” üzenetet mutat, és amint a cron feltöltötte, a következő lekérdezéskor (60 s) magától megjelenik.

**Nem cél:**
- a pollerek ritkítása (audit 8. pont);
- a többi FileCache-tartalom (pl. online-időbélyegek) kezelése;
- a cron ütemezése.

**Anti-cél:**
- deploy után üresen maradó widget;
- az, hogy az e2e a valódi RapidAPI-t hívja.

## Megközelítések

| | Leírás | Mérlegelés |
|---|---|---|
| **A) Csak a cron tölt (választott)** | Üres tárolónál a widget-végpont azonnal „nem elérhető”-t ad. | A látogató sosem vár az API-ra. Ára: ha a cron nem fut, a widget üres marad. |
| B) A widget is frissíthet, oldalszinten legfeljebb 5 percenként egyszer | | Cron nélkül is helyreáll, de ötpercenként egy látogató akár 6 s-ot várhat, ha az API lent van. |
| C) Csak negatív cache / backoff a mostani logikán | | A látogató továbbra is vár az első hívásra, és a kulcs törlése megmarad. Elvetve. |

A user az A-t választotta (2026-11-30).

## Terv

1. **Saját tároló:** `App\Championship\ChampionshipStandingsStore`.
   - FilesystemAdapter, saját mappa:
     - élesben `%kernel.project_dir%/var/cache/championship`, a kernel cache-könyvtárán kívül, így a deploy és az admin „Cache ürítése” sem törli;
     - e2e-ben `%kernel.project_dir%/var/cache/championship-e2e`, szintén a kernel cache-könyvtárán kívül: az admin „Cache ürítése” (`ClearCacheController`) a kernel cache-könyvtárát törli, így a „cache-ürítés után is megmarad” forgatókönyv ott semmit nem bizonyítana.
   - Metódusok: `get(): ?array`, `save(array)`.
   - A `FileCache::clearAll()` nem éri el.
   - **Átállás:** ha a tároló üres, egyszer átveszi a régi FileCache-kulcsot (`result_of_championship`), ha az nem üres. Így deploy után nem lesz üres a widget. *(Az én döntésem; a következő szezonban törölhető.)*
2. **Cserélhető API-hozzáférés:** `ChampionshipApiFetcher` interfész, `fetch(string $url): ?string` (a hírfolyam `IFetcher`-mintájára).
   - Éles implementáció: `RapidApiFetcher`. Guzzle, 3 s connect / 5 s timeout, `x-rapidapi-*` fejlécek; hibánál null.
   - E2e implementáció: `E2eChampionshipFetcher` (`config/services_e2e.yaml`).
     - Az URL alapján a `var/e2e-championship/{drivers|teams}-{év}.json` fájlt adja; hiányzó fájl = elérhetetlen API.
     - Minden hívást naplóz (`calls.log`), hogy az e2e ellenőrizhesse: a látogatás nem hívott API-t.
3. **Frissítő szolgáltatás:** `ChampionshipStandingsUpdater::refresh(): bool`. A mostani `getResults` logikája, változatlanul:
   - idei pilótatabella; ha üres, a tavalyi;
   - konstruktőri tabella ugyanarra az évre;
   - leképezés a mostani adatformára.
   - Csak akkor ír, ha mindkét lista érvényes. Érvénytelen: null, nem JSON, nincs `response` lista.
   - Hibánál a tároló érintetlen marad.
4. **Végpontok:**
   - `/cron/championship_result_cache_warmer`: `refresh()`. Sikerre 200 „OK”, hibára 503 (mint most).
   - `/module/championship_result`: csak a tárolóból olvas, API-t nem hív.
     - Üres tárolónál **200** `{"id": "resultsOfChampionship", "available": false}`. Az üres tároló várt állapot, nem szerverhiba; a 503 a monitorozásban és az e2e szerverhiba-figyelésében is zaj lenne. *(Az én döntésem.)*
     - Egyébként a mostani válasz, csapatszínekkel, plusz `available: true`.
5. **Kimentős trükk törlése:** az `AppCacheFlusher` és az `E2eFixtures::clearCaches` már nem menti ki és írja vissza a kulcsot. Az e2e seed az új tárolóba írja az alapállást.
6. **Frontend (`ChampionshipResult.vue`):**
   - `available: false` esetén a widget fejléce alatt: „A pilóta-VB állása most nem elérhető.” (i18n kulcs).
   - A 60 s-os frissítés ilyenkor is elindul. Olcsó, mert nem hív API-t, így a cron utáni első lekérdezésnél megjelenik az állás.
   - Hálózati vagy szerverhiba esetén a mostani hibaüzenet marad.

## Tesztek

### E2e (`tests/e2e/features/championship_standings.feature`, `@championship`)

Minden forgatókönyv `nem volt szerverhiba` + `nincs böngészőhiba` lépéssel zárul. A cront a lépések Node `fetch`-csel hívják, nem a böngészővel, így a várt 503 nem számít böngészős szerverhibának; a státuszt külön ellenőrzik.

1. **Alap:** a főoldal oldalsávjában a tárolt pilóta- és konstruktőri állás látszik, és **nem volt API-hívás**.
2. **Üres tároló:** a widget a „nem elérhető” üzenetet mutatja, nem volt API-hívás, és a lap betöltése gyors (nem vár timeoutra).
3. **Üres tároló, majd sikeres cron:** a nyitott lapon újratöltés nélkül megjelenik az állás (a következő lekérdezéskor; az időzítőt az e2e gyorsítja vagy kivárja).
4. **Sikeres cron:** a cron 200-at ad, az oldalsávban az új állás látszik (új vezető), és pontosan 2 API-hívás történt (pilóta + konstruktőr).
5. **Szezon eleje:** az idei pilótatabella üres, ezért a cron a tavalyi állást menti.
6. **Elérhetetlen API:** a cron 503-at ad, a korábbi állás látszik változatlanul.
7. **Hibás API-válasz** (nem JSON, illetve nincs `response`): a cron 503-at ad, a korábbi állás marad.
8. **Csak a pilótatabella jön, a konstruktőri nem:** 503, a korábbi állás marad (nincs félig frissített állapot).
9. **Admin műveletek után megmarad az állás, és nem volt API-hívás** (forgatókönyv-vázlat): eredmény módosítása, eredmény törlése, kézi cache-ürítés, teljes pontújraszámolás, bajnoki pont módosítása, szezonváltás.
10. **Átállás:** csak a régi FileCache-kulcs van meg; a widget azt mutatja, és a régi kulcs törlése (cache-ürítés) után is megmarad.
11. **Ami nem változik:** a kézi cache-ürítés után a többi modul továbbra is frissül (a meglévő `@live` forgatókönyvek fedik, a futásuk része az ellenőrzésnek).

### Unit / integráció

- **`ChampionshipStandingsUpdaterTest`:** siker; szezon eleji visszaesés a tavalyira; pilóta-hiba; konstruktőr-hiba; nem JSON; hiányzó `response`. Hibánál a tároló nem íródik.
- **`ChampionshipStandingsStoreTest`:** mentés és olvasás; átállás a régi kulcsból; a `FileCache::clearAll()` nem törli.
- **`ChampionshipResultColorsTest` (integráció) bővítése:** üres tárolónál `available: false`, és a fetcher **nem** hívódik (mock, `never()`); a csapatszínek megmaradnak.
- **`AppCacheFlusher`- és `SeasonResetTest`-igazítás:** a kimentős elvárások kikerülnek.

## Ami a builderre marad

- Osztálynevek és namespace pontos formája.
- Az e2e fixture-fájlok tartalma.
- A 3. forgatókönyvben az időzítő kezelése: gyorsítás vagy kivárás, a meglévő `@live` minták szerint.

## Eltérések az eredeti tervtől

| Dátum | Eredetileg | Most | Miért |
|---|---|---|---|
| 2026-11-30 | e2e tárolómappa: `%kernel.cache_dir%/championship` | `%kernel.project_dir%/var/cache/championship-e2e` | Az admin „Cache ürítése” a kernel cache-könyvtárát törli, így a tároló vele együtt elveszett volna, és a „cache-ürítés után is megmarad” e2e forgatókönyv nem az éles viselkedést tesztelte volna. A megvalósítás közben derült ki; a code review is megerősítette. |
