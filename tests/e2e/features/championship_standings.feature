# language: hu
@championship
Jellemző: Oldalsáv pilóta-VB: csak a cron hívja a RapidAPI-t
  A widget (minden oldalon) csak a tárolóból olvas: a látogató kérése soha nem hív külső API-t, üres tárolónál
  "nem elérhető" jelzést mutat. A RapidAPI-t csak a /cron/championship_result_cache_warmer hívja, hibánál a korábbi
  állás marad. Az állást semmilyen cache-ürítés nem törli. A RapidAPI e2e-ben fájlból jön, és minden hívása naplózódik
  (src/E2e/E2eChampionship.php). Alapállás: Verstappen 300, McLaren 500.
  Terv: docs/superpowers/specs/2026-11-30-championship-standings-cron-only-design.md

  Forgatókönyv: A widget a tárolt állást mutatja, RapidAPI-hívás nélkül
    Amennyiben nyitott hétvége van
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És a konstruktőri VB élén "McLaren" áll 500 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Üres tárolónál azonnal "nem elérhető", és a látogatás nem hív RapidAPI-t
    Amennyiben nyitott hétvége van
    És a pilóta-VB tároló üres
    És a RapidAPI új állást ad
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB helyén ez áll: "A pilóta-VB állása most nem elérhető."
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a widget 60 s-onként kérdez: ez a forgatókönyv kivárja a következő lekérdezést
  Forgatókönyv: Üres tároló után a cron állása újratöltés nélkül megjelenik a nyitott lapon
    Amennyiben nyitott hétvége van
    És a pilóta-VB tároló üres
    És a RapidAPI új állást ad
    Ha vendégként megnyitja az Aktuális oldalt
    És megjegyzi, hogy a lap nem töltődik újra
    Akkor a pilóta-VB helyén ez áll: "A pilóta-VB állása most nem elérhető."
    Ha lefut a pilóta-VB cron
    Akkor a cron válasza 200
    És újratöltés nélkül megjelenik a pilóta-VB, élén "Norris" 320 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: A cron a RapidAPI új állását menti
    Amennyiben nyitott hétvége van
    És a RapidAPI új állást ad
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 200
    És a pilóta-VB élén "Norris" áll 320 ponttal
    És a konstruktőri VB élén "McLaren Racing" áll 610 ponttal
    És 2 RapidAPI-hívás volt
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Szezon elején, amíg az idei tabella üres, a cron a tavalyi állást menti
    Amennyiben nyitott hétvége van
    És a RapidAPI még csak a tavalyi állást adja
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 200
    És a pilóta-VB élén "Piastri" áll 290 ponttal
    És a konstruktőri VB élén "McLaren Racing" áll 580 ponttal
    És 3 RapidAPI-hívás volt
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Elérhetetlen RapidAPI: a cron 503-at ad, a korábbi állás marad
    Amennyiben nyitott hétvége van
    És a RapidAPI elérhetetlen
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És a konstruktőri VB élén "McLaren" áll 500 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Nem JSON RapidAPI-válasz: a cron 503-at ad, a korábbi állás marad
    Amennyiben nyitott hétvége van
    És a RapidAPI hibás választ ad
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Lista nélküli RapidAPI-válasz (pl. kvótahiba): a cron 503-at ad, a korábbi állás marad
    Amennyiben nyitott hétvége van
    És a RapidAPI lista nélküli választ ad
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  # a RapidAPI (api-sports) a kvóta- és kulcshibát üres listával jelzi, a hiba az "errors" mezőben van
  Forgatókönyv: Kvótahiba: a cron 503-at ad, és nem írja üres tabellával felül a korábbi állást
    Amennyiben nyitott hétvége van
    És a RapidAPI kvótahibát ad
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És a konstruktőri VB élén "McLaren" áll 500 ponttal
    És 1 RapidAPI-hívás volt
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Üres konstruktőri tabella: a cron 503-at ad, a korábbi állás marad
    Amennyiben nyitott hétvége van
    És a RapidAPI üres konstruktőri tabellát ad
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És a konstruktőri VB élén "McLaren" áll 500 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  # jogosultság vagy betelt tárhely: a cron ne jelezzen sikert, ha az új állás nem került a tárolóba
  Forgatókönyv: Nem írható tároló: a cron 503-at ad, és a widget a korábbi állást mutatja
    Amennyiben nyitott hétvége van
    És a pilóta-VB tároló nem írható
    És a RapidAPI új állást ad
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Ha csak a pilóták állása jön meg, semmi nem frissül félig
    Amennyiben nyitott hétvége van
    És a RapidAPI csak a pilóták állását adja
    Ha lefut a pilóta-VB cron
    És vendégként megnyitja az Aktuális oldalt
    Akkor a cron válasza 503
    És a pilóta-VB élén "Verstappen" áll 300 ponttal
    És a konstruktőri VB élén "McLaren" áll 500 ponttal
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Eredményjavítás után megmarad az állás, RapidAPI-hívás nélkül
    Amennyiben lezajlott hétvége van eredményekkel
    Ha egy másik böngészőben az admin az "Időmérő" eredményét erre javítja: "NOR VER LEC PIA HAM RUS SAI ALO GAS ALB"
    És vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Eredmény törlése után megmarad az állás, RapidAPI-hívás nélkül
    Amennyiben lezajlott hétvége van eredményekkel
    Ha az admin törli a "Futam" eredményét
    És vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Kézi cache-ürítés után megmarad az állás, RapidAPI-hívás nélkül
    Amennyiben nyitott hétvége van
    Ha egy másik böngészőben az admin üríti a cache-t
    És vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Teljes pontújraszámolás után megmarad az állás, RapidAPI-hívás nélkül
    Amennyiben lezajlott hétvége van eredményekkel
    Ha egy másik böngészőben az admin újraszámolja az összes pontot
    És vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Bajnoki pont módosítása után megmarad az állás, RapidAPI-hívás nélkül
    Amennyiben lezajlott hétvége van eredményekkel
    Ha egy másik böngészőben a szuperadmin az 1. helyezés bajnoki pontját átírja erre: 25
    És vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  Forgatókönyv: Szezonváltás után megmarad az állás, RapidAPI-hívás nélkül
    Amennyiben a tavalyi szezon lezárult, az összesítője mentve
    Ha egy másik böngészőben a szuperadmin nullázza a szezont
    És vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba

  # deploy előtt az állás a FileCache-ben volt: az első olvasás átmásolja, így a régi kulcs törlése után is megmarad
  Forgatókönyv: Átállás: a régi cache-kulcs állását átveszi, és cache-ürítés után is megtartja
    Amennyiben nyitott hétvége van
    És csak a régi cache-ben van pilóta-VB állás
    Ha vendégként megnyitja az Aktuális oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    Ha egy másik böngészőben az admin üríti a cache-t
    És újratölti az oldalt
    Akkor a pilóta-VB élén "Verstappen" áll 300 ponttal
    És nem volt RapidAPI-hívás
    És nem volt szerverhiba
    És nincs böngészőhiba
