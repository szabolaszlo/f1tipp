# language: hu
@season-summary
Jellemző: Szezon-összesítők
  Az Eredmények oldal minden éve egy mentett JSON-összesítőből (season_summary) jelenik meg, egyetlen Twig-részlettel.
  Az élő év (a legutolsó eredményes esemény éve, eredmény nélkül az események legnagyobb éve), amíg nincs mentve,
  az élő összesítőt és alatta a hétvégi táblákat mutatja. Az évfülek a szerverről jönnek: a mentett évek és az élő év.
  A seed: src/E2e/E2eScenarios.php (season-archives: a previous-season + mentett évek). Y = a tavalyi (élő) év,
  "Y-2" = két évvel korábbi. A mentett évek adatai: E2eScenarios::ARCHIVE_*.

  # --- Eredmények oldal

  Forgatókönyv: Mentett év minden blokkal: a blokkok sorrendje és tartalma, a lemaradás számolva
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha megnyitja az Eredmények oldalt
    És az Eredmények oldalon az "Y-2" évre kattint
    Akkor az "Y-2" év összesítőjének blokkjai: "main, alternative, trophies, best-qualify, best-race, best-weekend"
    És a "main" blokk sorai:
      | hely | név            | pont | lemaradás | kupák            |
      | 1    | Archív Anna    | 300  |           | 2 arany, 1 bronz |
      | 2    | Árvíztűrő Ödön | 280  | + 20      | 1 arany, 1 ezüst |
      | 3    | Archív Béla    | 280  | + 20      | 1 ezüst, 1 bronz |
    És az "alternative" blokk sorai:
      | hely | név            | pont | lemaradás | kupák |
      | 1    | Árvíztűrő Ödön | 150  |           |       |
      | 2    | Archív Anna    | 140  | + 10      |       |
    És az összesítő kupatáblája:
      | név            | kupák            | pont |
      | Archív Anna    | 2 arany, 1 bronz | 65   |
      | Árvíztűrő Ödön | 1 arany, 1 ezüst | 43   |
      | Archív Béla    | 1 ezüst, 1 bronz | 33   |
    És a "best-qualify" blokk legjobbjai:
      | nevek       | pont |
      | Archív Anna | 40   |
    És a "best-race" blokk legjobbjai:
      | nevek                    | pont |
      | Archív Anna, Archív Béla | 22   |
      | Árvíztűrő Ödön           | 19   |
    És a "best-weekend" blokk legjobbjai:
      | nevek          | pont |
      | Árvíztűrő Ödön | 15   |
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Mentett év kupák és legjobbak nélkül: csak a pontverseny jelenik meg
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha megnyitja az Eredmények oldalt
    És az Eredmények oldalon az "Y-3" évre kattint
    Akkor az "Y-3" év összesítőjének blokkjai: "main"
    És a "main" blokk sorai:
      | hely | név        | pont | lemaradás | kupák |
      | 1    | Régi Rozi  | 204  |           |       |
      | 2    | Régi Rudi  | 190  | + 14      |       |
    És nincsenek hétvégi táblák
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Az élő év mentés nélkül: felül az élő összesítő, alatta a hétvégi táblák
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha megnyitja az Eredmények oldalt
    Akkor az "Y" év összesítője látszik
    És az "Y" év összesítőjének "main" blokkja egyezik az oldalsáv VB-táblájával
    És az összesítő alatt a hétvégi táblák: 2 nagydíj
    És nem volt szerverhiba
    És nincs böngészőhiba

  # január: a böngésző órája már a seed évében (Y+1) jár, és Y+1-ben is van esemény (a 3. hétvége), de az élő szezon Y
  Forgatókönyv: Évfülek: csak a mentett évek és az élő év, alapból az élő év
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha megnyitja az Eredmények oldalt
    Akkor az Eredmények oldal évfülei: "Y-4, Y-3, Y-2, Y"
    És a kiválasztott évfül: "Y"
    És az "Y" év összesítője látszik
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a szándékos 404-es kérést a böngésző konzolhibaként naplózza, ezért itt csak a szerverhibát nézzük
  Forgatókönyv: Nem létező év közvetlen kérése 404, és nincs hozzá fül
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha megnyitja az Eredmények oldalt
    És a böngészőből lekéri az "1999" év összesítőjét
    Akkor a szerver 404 státusszal elutasítja
    És az Eredmények oldal évfülei között nincs: "1999"
    És nem volt szerverhiba

  Forgatókönyv: Az élő év eredmény nélkül a nincs eredmény üzenetet mutatja, nem hibát
    Amennyiben nyitott hétvége van
    Ha megnyitja az Eredmények oldalt
    Akkor az oldalon látszik: "Még nincsenek eredmények, nézz vissza az első futam után!"
    És nem látszik a betöltési hibapanel
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Ismeretlen sémaverziójú mentett év: hibaüzenet, nem félig kirajzolt tartalom
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha megnyitja az Eredmények oldalt
    És az Eredmények oldalon az "Y-4" évre kattint
    Akkor az oldalon látszik: "Az év összesítője nem olvasható."
    És az "Y-4" év összesítőjének blokkjai: ""
    És az oldalon nem látszik: "Jövő Jenő"
    És nem volt szerverhiba
    És nincs böngészőhiba
