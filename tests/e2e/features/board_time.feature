# language: hu
@board-time
Jellemző: Az eseménytáblák fejlécében kiemelten látszik az esemény időpontja
  Az időpont (pl. "Nov. 28. 19:00") a táblafejlécben saját, kiemelt elemben áll (templates/extension/result_table/
  _board_head.html.twig), nem a halvány kiegészítő szövegben. Mellette marad a tippszám ("Tippek: x/y"), ha már
  a játékosok többsége tippelt. Mindhárom táblatípus (csak a tippelők, tippek eredmény előtt, teljes tábla)
  ugyanazt a fejlécet használja.

  Forgatókönyv: Nyitott hétvégén, tippek nélkül
    Amennyiben nyitott hétvége van
    Akkor az "Időmérő" tábla fejlécében kiemelten látszik az időpontja, tippszám nélkül
    És a "Futam" tábla fejlécében kiemelten látszik az időpontja, tippszám nélkül

  Forgatókönyv: Leadott tippekkel, eredmény előtt
    Amennyiben mindhárom játékos tippelt, de még nincs eredmény
    Akkor az "Időmérő" tábla fejlécében kiemelten látszik az időpontja, mellette: "Tippek: 3/3"
    És a "Futam" tábla fejlécében kiemelten látszik az időpontja, mellette: "Tippek: 3/3"

  Forgatókönyv: Eredmények után az Aktuális és az Eredmények oldalon
    Amennyiben lezajlott hétvége van eredményekkel
    Akkor az "Időmérő" tábla fejlécében kiemelten látszik az időpontja, mellette: "Tippek: 3/3"
    És a "Futam" tábla fejlécében kiemelten látszik az időpontja, mellette: "Tippek: 3/3"
    És az Eredmények oldalon az "Időmérő" tábla fejlécében kiemelten látszik az időpontja, mellette: "Tippek: 3/3"
    És az Eredmények oldalon a "Futam" tábla fejlécében kiemelten látszik az időpontja, mellette: "Tippek: 3/3"
