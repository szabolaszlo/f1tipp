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
    # kupafajtánként külön sor (arany, ezüst, bronz), csak a meglévő fajták; kupa nélkül üres cella
    És az összesítő kupatáblája:
      | név            | kupák            | pont |
      | Bronz Bence    | 12 bronz         | 180  |
      | Archív Anna    | 2 arany, 1 bronz | 65   |
      | Árvíztűrő Ödön | 1 arany, 1 ezüst | 43   |
      | Archív Béla    | 1 ezüst, 1 bronz | 33   |
      | Kupátlan Kató  |                  | 0    |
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
    És az "Y-2" év összesítőjét a böngésző mindig újraellenőrzi, és változatlanul 304-et kap
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Mentett év kupatáblája mobilon: fajtánként külön sor, vízszintes görgetés nélkül
    Amennyiben a régi szezonok összesítői mentve vannak
    Ha mobilon nézi (390 px széles)
    És megnyitja az Eredmények oldalt
    És az Eredmények oldalon az "Y-2" évre kattint
    Akkor az "Y-2" év összesítője látszik
    És az összesítő kupatáblájában minden kupafajta külön sorban van
    És a "Bronz Bence" kupasorai mobilon: 1 sor, a "bronz" sor a saját helyén tördel
    És nincs vízszintes görgetés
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
    És az összesítő kupatáblájában minden kupafajta külön sorban van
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

  # --- Admin: Karbantartás → Szezon-összesítők (ROLE_SUPER_ADMIN)

  Forgatókönyv: A szuperadmin a menüből megnyitja: az élő év nincs mentve, generálható
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És "E2E Superadmin" belép
    Ha megnyitja az admin eredmény listát
    És a Karbantartás menüben a Szezon-összesítőkre kattint
    Akkor megnyílik a Szezon-összesítők oldal
    És az "Y" év állapota: "nincs mentve (élő szezon)"
    És az "Y" év sorában nincs figyelmeztetés
    És az "Y" év sorában van "Generálás az élő adatokból" gomb
    És az "Y" év sorában nincs "Törlés" gomb

  Forgatókönyv: A mentett régi évek az állapotukkal és törlés gombbal látszanak
    Amennyiben a régi szezonok összesítői mentve vannak
    És "E2E Superadmin" belép
    Ha megnyitja a Szezon-összesítők oldalt
    Akkor a Szezon-összesítők oldal évei: "Y, Y-2, Y-3, Y-4"
    És az "Y-2" év állapota: "mentve · régi bejegyzésből"
    És az "Y-2" év sorában van "Törlés" gomb
    És az "Y-2" év sorában nincs "Generálás az élő adatokból" gomb
    És az "Y" év állapota: "nincs mentve (élő szezon)"

  Forgatókönyv: Nem kész évad: nincs generálás, és a szerver sem enged előnézetet vagy mentést
    Amennyiben a tavalyi szezon félbemaradt: a 2. hétvégének nincs eredménye
    És "E2E Superadmin" belép
    És megjegyzi az adatbázis állapotát
    Ha megnyitja a Szezon-összesítők oldalt
    Akkor az "Y" év figyelmeztetése: "Az évad még nem kész: 2 eseménynek nincs eredménye"
    És az "Y" év sorában nincs "Generálás az élő adatokból" gomb
    Ha a böngészőben közvetlenül megnyitja az "Y" év előnézetét
    Akkor megjelenik az admin hibaüzenet: "Az évad még nem kész, nem generálható."
    Ha a böngészőből hamis tokennel elküldi az "Y" év mentését
    Akkor megjelenik az admin hibaüzenet: "Érvénytelen kérés, semmi nem változott."
    És az adatbázis nem változott

  # a gomb rejtése mellett a szerver is ellenőriz: az előnézet (érvényes tokennel) megnyitása óta törölt eredmény
  Forgatókönyv: Az előnézet megnyitása óta félbemaradt évadot a szerver nem menti el
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És "E2E Superadmin" belép
    Ha megnyitja a Szezon-összesítők oldalt
    És az "Y" év összesítőjét előnézetben generálja
    És megjegyzi az előnézet mentés-űrlapját
    És a szuperadmin törli a "Futam" eredményét
    És megjegyzi az adatbázis állapotát
    És a böngészőből elküldi a megjegyzett mentés-űrlapot
    Akkor megjelenik az admin hibaüzenet: "Az évad még nem kész, nem generálható."
    És az adatbázis nem változott

  # érvényes tokennel sem írható felül egy régi (konvertált) év az élő adatokkal: csak az élő év generálható
  Forgatókönyv: Nem élő évre a szerver érvényes tokennel sem ad előnézetet és nem ment
    Amennyiben a régi szezonok összesítői mentve vannak
    És "E2E Superadmin" belép
    Ha megnyitja a Szezon-összesítők oldalt
    És az "Y" év összesítőjét előnézetben generálja
    És megjegyzi az előnézet mentés-űrlapját
    És megjegyzi az adatbázis állapotát
    És a böngészőből a megjegyzett tokennel, felülírással elküldi az "Y-2" év mentését
    Akkor megjelenik az admin hibaüzenet: "Érvénytelen kérés, semmi nem változott."
    És az adatbázis nem változott
    Ha a böngészőben közvetlenül megnyitja az "Y-2" év előnézetét
    Akkor megjelenik az admin hibaüzenet: "Érvénytelen kérés, semmi nem változott."
    És az adatbázis nem változott

  Forgatókönyv: Kész évad: az előnézet egyezik az élő fül összesítőjével, mentés után csak az összesítő látszik
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És "E2E User1" belép
    Ha megnyitja az Eredmények oldalt
    És megjegyzi az "Y" év "main" sorait
    És "E2E Superadmin" belép
    És megnyitja a Szezon-összesítők oldalt
    És az "Y" év összesítőjét előnézetben generálja
    Akkor az előnézet "main" sorai egyeznek a megjegyzettel
    Ha elmenti az összesítőt
    Akkor megjelenik az összesítő-üzenet: "A(z) {Y}. év összesítője elmentve."
    És az "Y" év állapota: "mentve · élő adatokból"
    És az "Y" év összesítője élő adatokból el van mentve
    Ha "E2E User1" belép
    És megnyitja az Eredmények oldalt
    Akkor az "Y" év összesítője látszik
    És nincsenek hétvégi táblák
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Mentés után módosult eredmény: eltér figyelmeztetés, újragenerálás után eltűnik
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És a szuperadmin elmenti az élő év összesítőjét
    Ha az admin a "Futam" eredményét erre javítja: "TSU STR OCO HUL VER NOR LEC PIA HAM RUS"
    És "E2E Superadmin" belép
    És megnyitja a Szezon-összesítők oldalt
    Akkor az "Y" év figyelmeztetése: "Eltér az élő adatoktól, generáld újra"
    Ha az "Y" év összesítőjét előnézetben generálja
    És bejelöli a felülírást, és elmenti az összesítőt
    Akkor megjelenik az összesítő-üzenet: "A(z) {Y}. év összesítője elmentve."
    És az "Y" év sorában nincs figyelmeztetés

  Forgatókönyv: Felülírás jelölőnégyzet nélkül a szerver elutasítja, a mentett adat nem változik
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És a szuperadmin elmenti az élő év összesítőjét
    És megjegyzi az adatbázis állapotát
    Ha megnyitja a Szezon-összesítők oldalt
    És az "Y" év összesítőjét előnézetben generálja
    Akkor látszik a "Felülírom a meglévőt" jelölőnégyzet
    Ha elmenti az összesítőt
    Akkor megjelenik az admin hibaüzenet: "Már van mentett összesítő. A felülíráshoz jelöld be: „Felülírom a meglévőt”."
    És az adatbázis nem változott

  Forgatókönyv: Felülírással az új adat látszik az Eredmények oldalon
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És a szuperadmin elmenti az élő év összesítőjét
    Ha az admin a "Futam" eredményét erre javítja: "TSU STR OCO HUL VER NOR LEC PIA HAM RUS"
    És "E2E Superadmin" belép
    És megnyitja a Szezon-összesítők oldalt
    És az "Y" év összesítőjét előnézetben generálja
    És bejelöli a felülírást, és elmenti az összesítőt
    Akkor megjelenik az összesítő-üzenet: "A(z) {Y}. év összesítője elmentve."
    Ha "E2E User1" belép
    És megnyitja az Eredmények oldalt
    Akkor az "Y" év összesítőjének "main" blokkja egyezik az oldalsáv VB-táblájával
    És az összesítő legjobbjai egyeznek az oldalsáv legjobbjaival
    És nem volt szerverhiba
    És nincs böngészőhiba

  # előtte a mentett év betöltve (a böngésző cache-elhetné): a törlés után azonnal az élő nézet jár
  Forgatókönyv: Az élő év törlése után a fül visszaáll az élő nézetre
    Amennyiben a tavalyi szezon lezárult, de nincs mentett összesítője
    És a szuperadmin elmenti az élő év összesítőjét
    Ha megnyitja az Eredmények oldalt
    Akkor az "Y" év összesítője látszik
    És nincsenek hétvégi táblák
    Ha megnyitja a Szezon-összesítők oldalt
    És törli az "Y" év összesítőjét
    Akkor megjelenik az összesítő-üzenet: "A(z) {Y}. év összesítője törölve."
    És az "Y" év állapota: "nincs mentve (élő szezon)"
    Ha megnyitja az Eredmények oldalt
    Akkor az "Y" év összesítője látszik
    És az összesítő alatt a hétvégi táblák: 2 nagydíj
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Egy régi év törlése után a füle eltűnik, a többi év változatlan
    Amennyiben a régi szezonok összesítői mentve vannak
    És "E2E Superadmin" belép
    Ha megnyitja az Eredmények oldalt
    És az Eredmények oldalon az "Y-2" évre kattint
    Akkor az "Y-2" év összesítője látszik
    Ha megnyitja a Szezon-összesítők oldalt
    És törli az "Y-2" év összesítőjét
    Akkor megjelenik az összesítő-üzenet: "A(z) {Y-2}. év összesítője törölve."
    Ha megnyitja az Eredmények oldalt
    Akkor az Eredmények oldal évfülei: "Y-4, Y-3, Y"
    Ha az Eredmények oldalon az "Y-3" évre kattint
    Akkor az "Y-3" év összesítőjének blokkjai: "main"
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Az admin (nem szuperadmin) nem látja a menüpontot, az oldal és az írások neki tiltottak
    Amennyiben a régi szezonok összesítői mentve vannak
    És "E2E Admin" belép
    És megjegyzi az adatbázis állapotát
    Ha megnyitja az admin eredmény listát
    Akkor a Karbantartás menüben nincs Szezon-összesítők
    Ha a böngészőből lekéri a Szezon-összesítők oldalt
    Akkor a szerver 403 státusszal elutasítja
    Ha a böngészőből lekéri az "Y" év előnézetét
    Akkor a szerver 403 státusszal elutasítja
    Ha a böngészőből közvetlenül elküldi az "Y" év mentését
    Akkor a szerver 403 státusszal elutasítja
    Ha a böngészőből közvetlenül elküldi az "Y-2" év törlését
    Akkor a szerver 403 státusszal elutasítja
    És az adatbázis nem változott

  # az alkalmazásnak nincs belépési pontja (security.yaml), ezért a vendég 401-et kap, nem a belépés oldalra kerül
  Forgatókönyv: A vendég nem éri el az oldalt, és nem ment vagy töröl
    Amennyiben a régi szezonok összesítői mentve vannak
    És megjegyzi az adatbázis állapotát
    Ha megnyitja a főoldalt
    És a böngészőből lekéri a Szezon-összesítők oldalt
    Akkor a szerver 401 státusszal elutasítja
    Ha a böngészőből közvetlenül elküldi az "Y" év mentését
    Akkor a szerver 401 státusszal elutasítja
    Ha a böngészőből közvetlenül elküldi az "Y-2" év törlését
    Akkor a szerver 401 státusszal elutasítja
    És az adatbázis nem változott

  Forgatókönyv: Hamis CSRF-tokennel sem a mentés, sem a törlés nem változtat semmit
    Amennyiben a régi szezonok összesítői mentve vannak
    És "E2E Superadmin" belép
    És megjegyzi az adatbázis állapotát
    Ha a böngészőből hamis tokennel elküldi az "Y" év mentését
    Akkor megjelenik az admin hibaüzenet: "Érvénytelen kérés, semmi nem változott."
    Ha a böngészőből hamis tokennel elküldi az "Y-2" év törlését
    Akkor megjelenik az admin hibaüzenet: "Érvénytelen kérés, semmi nem változott."
    És az adatbázis nem változott
