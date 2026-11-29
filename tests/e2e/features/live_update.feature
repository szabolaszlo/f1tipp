# language: hu
@live
Jellemző: Élő frissítés
  A nyitott oldal (assets/js/module_reload.js) 3 mp-enként lekéri az adatcsoportok (bets, results, trophies, messages)
  revízióit, és ha egy modul csoportjaié változott, oldal-újratöltés nélkül újratölti a modult. A revízió minden
  létrehozáskor, módosításkor és törléskor nő (Doctrine-figyelő), és minden cache-ürítéskor is (FileCache::clearAll()),
  így a darabszámot nem változtató módosítás (pl. eredményjavítás) is látszik. A modul kiinduló értékét a szerver
  rendereli a tartalommal együtt, így a betöltés és az első lekérdezés között történt változás sem vész el. Rejtett lapon nem kérdez (az online jelző sem),
  láthatóvá váláskor azonnal kérdez. Egy elbukott modul-letöltést a következő lekérdezés újra megpróbál.
  Egy másik user (külön böngésző-session) ír / tippel / eredményt rögzít, nekünk újratöltés nélkül kell látnunk.

  Forgatókönyv: Egy másik user üzenete újratöltés nélkül megjelenik
    Amennyiben nyitott hétvége van
    És "E2E User1" belép
    Ha egy másik böngészőben "E2E User2" üzenetet ír az üzenőfalra: "Üzenet a másik böngészőből"
    Akkor újratöltés nélkül megjelenik az üzenőfalon: "Üzenet a másik böngészőből"
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Egy másik user tippje újratöltés nélkül megjelenik a nyitott Aktuális oldalon
    Amennyiben nyitott hétvége van
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor az "IDŐMÉRŐ" táblán nincs tipp, csak ez a megjegyzés: "Még senki sem tippelt."
    Ha egy másik böngészőben "E2E User2" leadja az időmérő tippjét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    Akkor újratöltés nélkül megjelenik az "IDŐMÉRŐ" táblán: "Tippesek: E2E User2"
    És nem volt szerverhiba
    És nincs böngészőhiba

  # A 2026-11-29-i hiba: a -1-gyel induló modul első lekérdezése csak megjegyezte a számot, nem töltött újra,
  # így ami a megnyitás és az első (a háttérben elmaradt) lekérdezés között történt, az elveszett.
  Forgatókönyv: Háttérfülön megnyitott lap: a közben leadott tipp előtérbe kerüléskor megjelenik
    Amennyiben nyitott hétvége van
    Ha háttérfülön nyitja meg az Aktuális oldalt
    Akkor az "IDŐMÉRŐ" táblán nincs tipp, csak ez a megjegyzés: "Még senki sem tippelt."
    Ha egy másik böngészőben "E2E User2" leadja az időmérő tippjét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    És 5 másodperc múlva a lap újra előtérbe kerül
    Akkor előtérbe kerüléskor azonnal lekérdezi a változásokat
    És újratöltés nélkül megjelenik az "IDŐMÉRŐ" táblán: "Tippesek: E2E User2"
    És amíg rejtett volt, a lap nem kérdezte a szervert
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: A megnyitás után rögtön háttérbe tett lap: a közben leadott tipp előtérbe kerüléskor megjelenik
    Amennyiben nyitott hétvége van
    És "E2E User1" belép
    Ha megnyitja az Aktuális oldalt
    És a lap háttérbe kerül
    És egy másik böngészőben "E2E User2" leadja az időmérő tippjét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    És 5 másodperc múlva a lap újra előtérbe kerül
    Akkor előtérbe kerüléskor azonnal lekérdezi a változásokat
    És újratöltés nélkül megjelenik az "IDŐMÉRŐ" táblán: "Tippesek: E2E User2"
    # az online jelző (heartbeat) is szünetel: háttérbe tett lappal a user nem számít online-nak
    És amíg rejtett volt, a lap nem kérdezte a szervert
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a kiinduló számok a szerver szerintiek: semmi nem töltődik újra feleslegesen; az üzenőfal is a teljes
  # darabszámmal indul, nem a megjelenített 100-zal
  Forgatókönyv: Ha semmi nem változik, egyik modul sem töltődik újra
    Amennyiben nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel
    És "E2E User1" belép
    Ha megnyitja az Aktuális oldalt
    Akkor 7 másodpercig egyik élő modul sem töltődik újra
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Egy elbukott modul-letöltést a következő lekérdezés újra megpróbál
    Amennyiben nyitott hétvége van
    Ha vendégként megnyitja az Aktuális oldalt
    És az Aktuális tábla következő letöltése hálózati hiba miatt elbukik
    És egy másik böngészőben "E2E User2" leadja az időmérő tippjét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    Akkor újratöltés nélkül megjelenik az "IDŐMÉRŐ" táblán: "Tippesek: E2E User2"
    És az Aktuális tábla letöltését a következő lekérdezés újra megpróbálta
    És nem volt szerverhiba
    És nincs böngészőhiba

  # tartós hiba (5xx, vagy az üzenőfal 401-e kilépés után): az n. hiba után 2^(n-1) - 1 lekérdezést kihagy
  # (legfeljebb 7-et), és csak az első próbálkozáskor villog; a hiba megszűnése után frissül
  Forgatókönyv: Tartósan elbukó modul-letöltést egyre ritkábban, villogás nélkül próbál újra
    Amennyiben nyitott hétvége van
    Ha vendégként megnyitja az Aktuális oldalt
    És az Aktuális tábla letöltése tartósan hálózati hiba miatt elbukik
    És egy másik böngészőben "E2E User2" leadja az időmérő tippjét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    Akkor az Aktuális tábla letöltését egyre ritkábban próbálja újra
    És az Aktuális tábla csak az első próbálkozáskor villant
    Ha a hálózati hiba megszűnik
    Akkor újratöltés nélkül megjelenik az "IDŐMÉRŐ" táblán: "Tippesek: E2E User2"
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Az eredmények rögzítése után az oldalsáv VB tabellája és Kupák modulja újratöltés nélkül frissül
    Amennyiben mindhárom játékos tippelt, de még nincs eredmény
    Ha vendégként megnyitja az Aktuális oldalt
    És egy másik böngészőben az admin rögzíti az "Időmérő" eredményét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    És egy másik böngészőben az admin rögzíti a "Futam" eredményét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB", safety car: "Igen"
    Akkor újratöltés nélkül a VB tabella élén "E2E User1" áll 15 ponttal
    És újratöltés nélkül a Kupák modulban "E2E User1" aranykupát kapott
    És nem volt szerverhiba
    És nincs böngészőhiba

  # Módosítás, ami nem változtat darabszámot: a darabszámos figyelés ezeket nem vette észre.
  # A javított időmérő eredményt E2E User2 tippelte pontosan: a hétvégét ő nyeri (73 > 64, weekend.feature).
  Forgatókönyv: Az admin kijavítja az eredményt: a VB tabella újratöltés nélkül frissül
    Amennyiben lezajlott hétvége van eredményekkel
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor újratöltés nélkül a VB tabella élén "E2E User1" áll 15 ponttal
    Ha egy másik böngészőben az admin az "Időmérő" eredményét erre javítja: "NOR VER LEC PIA HAM RUS SAI ALO GAS ALB"
    Akkor újratöltés nélkül a VB tabella élén "E2E User2" áll 15 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: A szuperadmin átírja a bajnoki pontokat: a VB tabella újratöltés nélkül frissül
    Amennyiben lezajlott hétvége van eredményekkel
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor újratöltés nélkül a VB tabella élén "E2E User1" áll 15 ponttal
    Ha egy másik böngészőben a szuperadmin az 1. helyezés bajnoki pontját átírja erre: 25
    Akkor újratöltés nélkül a VB tabella élén "E2E User1" áll 25 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: A szuperadmin átnevezi az időmérőt: az Aktuális tábla címe újratöltés nélkül frissül
    Amennyiben nyitott hétvége van
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor az "IDŐMÉRŐ" tábla címe: "E2E Nagydíj"
    Ha egy másik böngészőben a szuperadmin átnevezi az "Időmérő" eseményt erre: "E2E Átnevezett Időmérő"
    Akkor újratöltés nélkül az "IDŐMÉRŐ" tábla címe: "E2E Átnevezett Időmérő"
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: A szuperadmin átír egy üzenetet: az üzenőfalon újratöltés nélkül az új szöveg látszik
    Amennyiben nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel
    És "E2E User1" belép
    Ha egy másik böngészőben a szuperadmin a 105. üzenet szövegét átírja erre: "Átírt üzenet"
    Akkor újratöltés nélkül megjelenik az üzenőfalon: "Átírt üzenet"
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a Doctrine-t megkerülő írások (újraszámolás, szezonváltás, …) mind cache-ürítéssel zárulnak: az is frissít
  Forgatókönyv: Cache-ürítés után minden élő modul pontosan egyszer töltődik újra
    Amennyiben nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel
    És "E2E User1" belép
    Ha megnyitja az Aktuális oldalt
    És egy másik böngészőben az admin üríti a cache-t
    Akkor minden élő modul pontosan egyszer töltődik újra
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a teljes újraszámolás raw SQL-lel nulláz, majd újraszámol: a nyitott lap frissít, és a tartalom ugyanaz marad
  Forgatókönyv: Teljes pontújraszámolás után a nyitott lap frissül, és a tartalom helyes
    Amennyiben lezajlott hétvége van eredményekkel
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor újratöltés nélkül a VB tabella élén "E2E User1" áll 15 ponttal
    Ha egy másik böngészőben az admin újraszámolja az összes pontot
    Akkor minden élő modul újratöltődik
    És újratöltés nélkül a VB tabella élén "E2E User1" áll 15 ponttal
    És újratöltés nélkül a Kupák modulban "E2E User1" aranykupát kapott
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a szezonváltás tisztán DBAL-lal ír (nincs Doctrine-flush): csak a végi cache-ürítés növeli a revíziókat
  Forgatókönyv: Szezonváltás után a nyitott lap VB tabellája újratöltés nélkül kiürül
    Amennyiben a tavalyi szezon lezárult, az összesítője mentve
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor újratöltés nélkül a VB tabella pontjai: "26, 26, 18"
    Ha egy másik böngészőben a szuperadmin nullázza a szezont
    Akkor újratöltés nélkül a VB tabella pontjai: "0, 0, 0"
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a belépés, az online jelző és a tipp nem érinti a VB-t, a Kupákat és az üzenőfalat
  Forgatókönyv: Egy új tipp után csak az Aktuális tábla töltődik újra
    Amennyiben nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel
    És "E2E User1" belép
    Ha megnyitja az Aktuális oldalt
    És egy másik böngészőben "E2E User2" leadja az időmérő tippjét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    Akkor újratöltés nélkül megjelenik az "IDŐMÉRŐ" táblán: "Tippesek: E2E User2"
    És csak az Aktuális tábla töltődött újra
    És nem volt szerverhiba
    És nincs böngészőhiba

  # deploy után a var/cache/prod törlése a revíziókat is viszi: minden nyitott lap egyszer újratölt, utána nyugalom
  Forgatókönyv: Hiányzó revíziók: a nyitott lap egyszer újratölt, utána nem
    Amennyiben nyitott hétvége van
    Ha vendégként megnyitja az Aktuális oldalt
    És a szerveren törlődnek az élő frissítés revíziói
    Akkor minden élő modul pontosan egyszer töltődik újra
    És nem volt szerverhiba
    És nincs böngészőhiba
