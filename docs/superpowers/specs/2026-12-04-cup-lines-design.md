# Kupatáblák: kupafajtánként külön sor (rövid terv)

2026-12-04, branch `cup-lines`. Kis változás.

## Miért

Az Eredmények oldal régi éveinek „Kupák” táblájában a kupák darabonként, egy sorban állnak (arany, ezüst, bronz egymás után). Mobilon ez sok kupánál két sorba törik, és a színek összefolynak, így nehéz megszámolni, kinek hány aranya van. Az élő szezon Trófeák oldalán ugyanez a helyzet, ahogy gyűlnek a kupák.

## Cél

- Mindkét kupatáblában (szezon-összesítő és Trófeák oldal) minden kupafajta **külön sorba** kerül, a cellán belül egymás alá: arany, ezüst, bronz. A kupák továbbra is darabonként jelennek meg.
- Mobilon és desktopon ugyanígy.
- Csak a meglévő fajták kapnak sort: akinek nincs ezüstje, annak nincs üres ezüstsora. Kupa nélküli usernél a cella üres marad, a sor magassága nem változik.
- Ha egy fajtából annyi kupa van, hogy nem fér ki egy sorba (mobilon kb. 10 felett), a fajta sora a saját során belül tördel. Vízszintes görgetés nem lehet.

## Nem cél

- A pontverseny-táblák (fő, alternatív) kupaoszlopa marad a mostani tömör formában (egy ikon a darabszámmal).
- A Trófeák oldal táblaszerkezete (Bootstrap-tábla), sorrendje, pontjai és jelmagyarázata nem változik, csak a kupacella tartalma.
- Semmilyen adat-, séma- vagy pontszámítás-változás.

## Megközelítések

| | Leírás | Döntés |
|---|---|---|
| **A** | Fajtánként külön sor, darabonként a kupák | **Ezt választottad (2026-12-04)** |
| B | Fajtánként egy ikon, benne a darabszám (mint a pontverseny-táblákban) | Elvetve: a sorok rövidek maradnának, de pontosan azt mutatná, amit a fölötte lévő pontverseny-tábla. A Kupák táblának nem maradna saját szerepe. |
| C | A csak mobilon, desktopon marad egy sor | Elvetve: azt kérted, hogy desktopon is így legyen, és ott is könnyebb a számolás. |

## Hogyan (az én döntéseim, javíthatók)

- **Közös makró** a `templates/macro/trophy.html.twig`-ben (pl. `cupLines(counts)`), amely fajtánként egy `[data-trophy-line="gold|silver|bronze"]` sort rajzol, abban a `[data-trophy]` képekkel (`trophy_{type}.svg`, 18 px, `title` a fajta nevével). Mindkét tábla ezt használja, így a két oldal nem tér el egymástól.
- A `SeasonTrophiesController` darabszámot ad át a sablonnak, nem `true`-kkal feltöltött tömböt.
- CSS (`assets/css/theme.css`): a cella függőleges flex (sorköz kb. 3 px); a fajták sorai `flex-wrap: wrap`; a név és a pont függőlegesen középre igazítva marad. A `.f1-cuprow__cups` mostani vízszintes tördelése megszűnik.
- A mentett éveknél nem kell cache-t üríteni: az ETag a kirajzolt HTML-ből számolódik, a sablonváltozás deploy után magától látszik. A Trófeák oldal és az élő év nincs FileCache-ben.

## E2e forgatókönyvek

Mindegyik a `nem volt szerverhiba` / `nincs böngészőhiba` lépéssel zárul.

1. **Mentett év (`@season-summary`):** az „Y-2” év kupatáblájában fajtánként külön sor van, arany–ezüst–bronz sorrendben, és a sorokban a darabszám helyes. Archív Anna: 2 arany és 1 bronz sor, ezüstsor nincs. Árvíztűrő Ödön: arany és ezüst. Archív Béla: ezüst és bronz.
2. **Kupa nélküli user** a mentett év kupatáblájában: a cellában nincs egyetlen sor sem. Ha a seedben nincs ilyen, a seedet bővíteni kell.
3. **Élő (mentetlen) év:** ugyanez az elrendezés az élő összesítőben.
4. **Trófeák oldal:** ugyanez az elrendezés: fajtánként külön sor, helyes sorrend és darabszám. A meglévő lépések (sorrend, pontok, első kupa) továbbra is zöldek.
5. **Sok kupa egy fajtából, mobilon (390 px):** egy fajta sora a saját során belül tördel, nem lóg át a következő fajtába, és nincs vízszintes görgetés (seed: egy usernek legalább 12 egyforma kupa).
6. **Ami nem változhat:** a pontverseny-táblák kupaoszlopa továbbra is tömör (ikon darabszámmal), a jelmagyarázat (25 / 18 / 15) és a pontok változatlanok. Ezt a meglévő `@season-summary` és Trófeák-lépések fedik.

A page objectek (`SeasonSummaryPage.trophyRows`, `TrophiesPage.seasonTable` / `trophyOf`) a sorokat a `[data-trophy-line]` alapján olvassák.
