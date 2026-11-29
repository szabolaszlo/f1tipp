# language: hu
@live
Jellemző: Élő frissítés
  A nyitott oldal (assets/js/module_reload.js) 3 mp-enként lekéri az entitásszámokat, és ha egy modulé változott,
  oldal-újratöltés nélkül újratölti a modult. A modul kiinduló számát a szerver rendereli a tartalommal együtt, így
  a betöltés és az első lekérdezés között történt változás sem vész el. Rejtett lapon nem kérdez (az online jelző sem),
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

  Forgatókönyv: Az eredmények rögzítése után az oldalsáv VB tabellája és Kupák modulja újratöltés nélkül frissül
    Amennyiben mindhárom játékos tippelt, de még nincs eredmény
    Ha vendégként megnyitja az Aktuális oldalt
    És egy másik böngészőben az admin rögzíti az "Időmérő" eredményét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB"
    És egy másik böngészőben az admin rögzíti a "Futam" eredményét: "VER NOR LEC PIA HAM RUS SAI ALO GAS ALB", safety car: "Igen"
    Akkor újratöltés nélkül a VB tabella élén "E2E User1" áll 15 ponttal
    És újratöltés nélkül a Kupák modulban "E2E User1" aranykupát kapott
    És nem volt szerverhiba
    És nincs böngészőhiba
