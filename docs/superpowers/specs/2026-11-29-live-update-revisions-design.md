# Élő frissítés revíziókkal (darabszám helyett) – design

Dátum: 2026-11-29 · Státusz: jóváhagyva és megvalósítva (2026-11-29), a két code review után módosítva (2026-11-29, lásd a végén) · Terv: `docs/superpowers/plans/2026-11-29-live-update-revisions.md`

## Cél és miért

Az élő frissítés (`assets/js/module_reload.js`) ma darabszámokat figyel. Egy modul akkor töltődik újra, ha a figyelt táblák sorszáma változott. Amit így nem vesz észre, mert a darabszám nem változik:

- **Az admin javít egy eredményt.** Ilyenkor változnak a pontok, a VB-tabella, a hétvégi összesítő, és a kupák is újraszámolódnak.
- **A szuperadmin átírja a bajnoki pontokat.** Ilyenkor minden kiszámolt hétvége újrapontozódik.
- Egy esemény időpontja vagy neve, egy user vagy pilóta neve, vagy egy üzenet szövege módosul.

A cél: a nyitott lap minden adatváltozást észrevegyen, és csak azokat a modulokat töltse újra, amelyek adatcsoportja változott. Mellékhatásként a 3 s-os lekérdezés ne terhelje az adatbázist.

## Célok, nem célok, anti-célok

**Célok**
- Létrehozás, módosítás és törlés is frissíti a nyitott lapot, újratöltés nélkül.
- A lekérdezés (`/module/entity_counts`) nem futtat COUNT-ot. A revíziók fájl-cache-ből jönnek.
- A frissítés csoportszintű: egy új tipp csak az Aktuális táblát tölti újra, a VB-t, a Kupákat és az üzenőfalat nem.

**Nem célok**
- Tartalomszintű pontosság. Ha az újraszámolás ugyanazokat a kupákat írja újra, a Kupák modul feleslegesen újratöltődhet. Ez elfogadott.
- Az ütem (3 s) és a láthatósági szabályok módosítása. A JS lekérdezési logikája csak a tartósan elbukó letöltés ritkításával változik (lásd lent).
- Push (SSE/WebSocket): Nethely shared hosting, a polling marad.

**Anti-célok (hiba, még ha technikailag működik is)**
- Egy módosítás elveszik. Ilyen az, ha a revízió a tranzakció commitja előtt nő: egy épp lekérdező lap ekkor a régi tartalmat tölti be az új revízióval.
- Minden lekérdezés minden modult újratölt (pl. instabil revízió miatt).
- Az e2e seed vagy egy cache-ürítés után a lap soha többé nem frissül.

## Megközelítések

1. **Revíziók cache-ben, csak revízió (A) – a user ezt választotta (2026-11-29).** Csoportonként egy revízió fájl-cache-ben. Egy Doctrine-figyelő és a cache-ürítések növelik. A lekérdezés 0 SQL.
2. Revízió + COUNT (B). A COUNT biztonsági háló volna a figyelőt megkerülő írásokra, de maradna a lekérdezésenkénti 4 COUNT. Elvetve: a figyelőt megkerülő írások mind cache-ürítéssel zárulnak, ami szintén növeli a revíziót (lásd lent).
3. `updated_at` + `MAX()`, tartalom-hash/ETag, `information_schema.UPDATE_TIME`. Elvetve: sok sémamódosítás, a törlést nem jelzi, minden lekérdezésnél renderelés, illetve megbízhatatlan InnoDB/MariaDB alatt.

## Döntött működés

**Csoportok és ami növeli őket.** A modulok és a csoportok kapcsolata nem változik: Aktuális = bets + results, VB = results, Kupák = trophies, üzenőfal = messages.

| Entitás (létrehozás / módosítás / törlés) | Növelt csoport(ok) |
|---|---|
| Bet, BetAttribute | bets |
| Result, ResultAttribute, AlternativeChampionship, ChampionshipPoint | results |
| Trophy | trophies |
| Message | messages |
| Event, Driver | results, trophies |
| User | results, trophies, messages |
| Feed, Information, Setting, Prize, PrizeDraw, SeasonSummary | – |

A Bet és a BetAttribute csak a `bets` csoportot növeli. Ezért egy új tipp nem tölti újra a VB-t, csak az Aktuális táblát (`data-module-entities`).

**Ami növeli a revíziókat**
- **Doctrine-figyelő.** Az `onFlush`-ban kigyűjti a beszúrt, módosított és törölt entitásokat, valamint a módosult kollekciók tulajdonosait. A `postFlush`-ban, a commit után növeli a hozzájuk tartozó csoportokat. A kérés vagy a parancs végén (`kernel.terminate` / `console.terminate`) a kérés összes flushának csoportjait **mindig** még egyszer növeli, egyszer. Indok: a flush után a kérés még cache-eket ürít (az `EasyAdminSubscriber` ResultCache-kulcsokat és 2LC-régiókat, a Calculator a VB-sorrend cache-ét a saját flusha után, a `reCalculateResults` a `clearAll()` után is), és a flush egy külső tranzakción belül is lehet. Egy ebbe a résbe eső lekérdezés az elavult tartalmat töltené be az új revízióval. Ára: egy változás után egy modul akár kétszer is újratöltődhet.
- **`FileCache::clearAll()` minden csoportot növel.** Minden Doctrine-t megkerülő írás ezzel zárul: az EasyAdmin újraszámolás, a teljes pontújraszámolás (raw SQL), a bajnokipont-újrapontozás, a szezonváltás (`AppCacheFlusher`), az összesítő-mentés és a kézi cache-ürítés. Indok: ha a renderelt modulok cache-e kiürül, a megjelenített modulok is elavulhattak. Az admin „Cache ürítése” gomb így egyben „mindenki frissít” gomb is lesz.

**Tárolás.** Saját fájlrendszer-cache pool. Ezt sem a `FileCache::clearAll()`, sem a `ResultCache::deleteAll()` nem üríti, csak a deploy utáni `var/cache/prod` törlés. A revízió ezredmásodperces időbélyeg: `max(most, előző + 1)`. Ha egy revízió hiányzik (első indulás, deploy), az aktuális időbélyeggel jön létre. Ez minden nyitott lapon egy újratöltést okoz, ami elfogadott. Két egyidejű növelésből az egyik elveszhet, de mindkettő más, mint az előző érték, így a lap a változást észreveszi.

**Végpont és template-ek.** A `/module/entity_counts` URL-je és kulcsai (`results`, `bets`, `trophies`, `messages`) maradnak, az értékük revízió lesz. Így a deploy alatt nyitva maradt régi lapok is működnek: egyszer újratöltenek. A `liveUpdateCount()` Twig függvény a revíziók összegét adja. Az összeg ~3,5·10¹², ami bőven belefér a JS egész-pontosságába. A JS lekérdezési logikája csak a tartósan elbukó letöltésnél változik (lásd lent), a revíziók kezelése nem.

**Kiinduló érték és sorrend.** A revíziókat a kérés elején, a firewall előtt egy pillanatkép olvassa ki egyszer (`kernel.request` listener). A `liveUpdateCount()`, az üzenőfal és a `/module/entity_counts` is ebből adja az értéket. Így a kiinduló érték biztosan a modul adatai előtt olvasódik, és egy közbeeső változás legfeljebb egy felesleges újratöltést okoz. Kérés nélkül (konzol) az első olvasás készíti a pillanatképet.

Miért nem elég a template-beli sorrend: a firewall a belépett usert, a body (pl. a pontgrafikon) a VB-usereket már a sidebar előtt betölti. A Doctrine identity map a sidebar VB-jének ugyanezeket az entitásokat adja vissza, a régi pontokkal. Ha egy eredménymentés commitja a kettő közé esik, a lap az elavult VB-t a friss revízióval tárolná, és a következő eredményig nem frissülne.

**Tartósan elbukó letöltés.** Egy elbukott modul-letöltést a következő lekérdezés újra megpróbál (mint eddig). Az n. egymás utáni hiba után a modul 2^(n-1) - 1 lekérdezést kihagy (0, 1, 3, 7, legfeljebb 7), és nem villog. Egy sikeres letöltés a számlálót törli. Ilyen a tartós 5xx, vagy az üzenőfal 401-e egy másik fülön történt kilépés után.

## A buildelőre hagyva
- A pool konfigurációja (`framework.cache.pools` vagy a `FileCache`-hez hasonló saját `FilesystemAdapter`).
- Az osztályok neve és helye (`src/LiveUpdate/`), az `EntityCounts` átnevezése vagy cseréje. A már nem használt `get*Count()` repository-metódusok közül csak a használtakat kell megtartani.
- Hogy az e2e seed (`app:e2e:scenario`) után induljanak-e friss revíziók. A seed konzolból fut, ugyanazzal a poollal.

## E2e forgatókönyvek (`@live`, mind a nyitott lapon, újratöltés nélkül)

Új forgatókönyvek:
1. **Eredményjavítás:** az admin egy másik böngészőben kijavítja a futam eredményét. Az Aktuális táblán megváltoznak a pontok, és a VB-tabella élén más áll.
2. **Bajnoki pontok átírása:** a szuperadmin egy másik böngészőben átírja a bajnoki pontokat. A VB-tabella pontjai megváltoznak.
3. **Esemény módosítása:** a szuperadmin egy másik böngészőben átnevezi vagy áthelyezi az időmérőt. Az Aktuális tábla címe vagy időpontja megváltozik.
4. **Üzenet átírása:** a szuperadmin átír egy üzenetet. A belépett user üzenőfalán az új szöveg látszik.
5. **Teljes pontújraszámolás és cache-ürítés (Doctrine-t megkerülő út):** utána a nyitott lap egyszer frissít, és a tartalom helyes.
6. **Csoportszintű pontosság:** egy új tipp után csak az Aktuális tábla töltődik újra. A VB, a Kupák és az üzenőfal nem (kérésnapló).
7. **Revízió hiányzik (deploy, cache-törlés szimulálva):** a lap egyszer újratölt, utána nyugalom van (nincs végtelen újratöltés).
8. **Tartósan elbukó letöltés:** a próbálkozások egyre ritkábbak (a köz ~3, ~6, ~12 s), a modul csak az első próbálkozáskor villan, és a hiba megszűnése után a változás megjelenik.

A már meglévő `@live` forgatókönyvek változatlanul zöldek: háttérfül, rögtön háttérbe tett lap, nincs változás = nincs újratöltés, elbukott letöltés újrapróbálása, VB és Kupák frissülése eredményrögzítés után, üzenet, tipp.

Unit teszt (amit az e2e nem tud kiváltani): az entitás → csoport leképezés, a revízió monotonitása (`max(most, előző + 1)`), a hiányzó revízió létrehozása, a kérés végi egyszeri újranövelés, az üzenőfal sorrendje (a revízió az üzenetek lekérdezése előtt olvasódik ki), és a kérés eleji pillanatkép: a renderelés közbeni változás nem módosítja a kiinduló értéket, és a pillanatkép a firewall előtt készül (ezredmásodperces versenyek).

## Kockázat

Egy jövőbeli írási útvonal, amely se Doctrine-flusht, se `FileCache::clearAll()`-t nem futtat, változást veszíthet. Ez ugyanaz a fegyelem, amit a cache-szabály (CLAUDE.md, Caching) már ma is megkövetel. A CLAUDE.md Live updates szakaszába bekerül.

## Eltérések az eredeti tervtől

| Dátum | Eredetileg | Most | Miért |
|---|---|---|---|
| 2026-11-29 | A terminate-kori újranövelés csak akkor, ha a `postFlush`-kor még nyitott egy külső tranzakció. | A terminate-kori újranövelés mindig lefut, egyszer. | A flush után a kérés még cache-eket ürít (EasyAdminSubscriber, Calculator, `reCalculateResults`). A résbe eső lekérdezés elavult tartalmat töltene be az új revízióval. A code review megerősítette: a leggyakoribb útvonalon (új eredmény rögzítése) is kell. |
| 2026-11-29 | Nem cél a JS lekérdezési logikájának módosítása. | A tartósan elbukó modul-letöltést a JS egyre ritkábban, villogás nélkül próbálja újra. | Code review: tartós hiba (5xx, üzenőfal 401 kilépés után) esetén a modul 3 s-onként villogott, és minden tick egy teljes Symfony-kérés volt. |
| 2026-11-29 | Az üzenőfal kiinduló értéke a template-ben (`liveUpdateCount('messages')`). | A PHP olvassa ki, az üzenetek lekérdezése előtt. | Code review: az üzeneteket a PHP a renderelés előtt kérdezi le, így a template-beli szám a tartalom UTÁN értékelődött ki. Egy közbeeső üzenet a következő változásig nem látszott volna. |
| 2026-11-29 | A kiinduló érték a template-ben, a modul tartalma előtt értékelődik ki. A JS nem változik. | A kiinduló érték a kérés eleji pillanatképből jön, a firewall előtt (`LiveRevisionSnapshot`); a `/module/entity_counts` is ebből válaszol. A JS-ről lásd az előző sort. | 2. code review: a firewall és a body (pontgrafikon) a VB-usereket már a sidebar előtt betölti, a Doctrine identity map pedig a régi pontokkal adja vissza őket. Egy közbeeső eredménymentés után a VB napokig elavult maradhatott volna. |
