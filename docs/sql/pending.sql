-- ÉLESEN MÉG NEM FUTTATOTT SÉMAVÁLTOZÁSOK, egyben, a futtatási sorrendben.
-- A kód feltöltése ELŐTT, egyszer kell lefuttatni az éles adatbázison (a feltöltött kód már az új táblákat várja).
-- Lefuttatás után: a fájl átnevezése docs/sql/applied/<éles futtatás dátuma>.sql-re; az új változások egy új pending.sql-be gyűlnek.
-- A szakaszok ékezetes adatot is tartalmaznak: a kapcsolat kódolása utf8mb4 legyen (a SET NAMES ezt beállítja).
SET NAMES utf8mb4;

-- ============================================================================
-- 1. Bajnoki pontozási tábla (extract-static-points branch, 2026-11-23)
-- ============================================================================
-- Bajnoki pontozási tábla (hétvégi helyezés => bajnoki pont), az admin "Bajnoki pontok" menüjében szerkeszthető.
-- Élesben egyszer lefuttatandó a kód feltöltése ELŐTT; a kezdő értékek a korábban kódba égetett tábla.
CREATE TABLE `championship_point` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `place` int(11) NOT NULL,
  `points` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_CHAMPIONSHIP_POINT_PLACE` (`place`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `championship_point` (`place`, `points`) VALUES
  (1, 15),
  (2, 11),
  (3, 9),
  (4, 7),
  (5, 6),
  (6, 5),
  (7, 4),
  (8, 2),
  (9, 1),
  (10, 0);

-- ============================================================================
-- 2. Nyeremény modul (extract-static-points branch, 2026-11-23)
-- ============================================================================
-- Nyeremény modul (helyezés => összeg, megjegyzés, "Még nyitott a nevezés"), az admin "Nyeremény" menüjében szerkeszthető.
-- Élesben egyszer lefuttatandó a kód feltöltése ELŐTT; a kezdő értékek a korábban a sablonba égetett értékek.
-- A prize_draw egyetlen sora (id = 1) kötelező: a kód ezt olvassa (PrizeDraw::ID).

CREATE TABLE `prize_draw` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entry_open` tinyint(1) NOT NULL DEFAULT '0',
  `note` longtext COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A helyezés egyediségét az admin validátora őrzi, nem egyedi index (lásd src/Entity/Prize.php).
CREATE TABLE `prize` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `prize_draw_id` int(11) NOT NULL,
  `place` int(11) NOT NULL,
  `amount` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_51C88BC1DF58A3C6` (`prize_draw_id`),
  CONSTRAINT `FK_51C88BC1DF58A3C6` FOREIGN KEY (`prize_draw_id`) REFERENCES `prize_draw` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `prize_draw` (`id`, `entry_open`, `note`) VALUES
  (1, 0, '12 résztvevő X 5000 = 60000 - 12000(üzemeltetés) = 48000');

INSERT INTO `prize` (`prize_draw_id`, `place`, `amount`) VALUES
  (1, 1, 24000),
  (1, 2, 14400),
  (1, 3, 9600);

-- ============================================================================
-- 3. Archív szezonok képei (extract-static-points branch, 2026-11-23)
-- ============================================================================
-- Az Eredmények menü korábbi évei az information tábla elmentett HTML-jei (slug = év), fix kép-URL-ekkel.
-- A 2017-2018-as (régi keretrendszer) és a 2019-2021-es (régi Encore-hash) kupaképek 404-et adnak, a 2022-es
-- kupák és a 2022-2025-ös kockás zászló URL-je hash-függő, a következő hashváltozással eltörne.
-- Mind a hash nélkül kimásolt fájlokra mutat ezután: build/images/trophy/trophy_*.svg és build/images/checkered-flag.png.
-- Újrafuttatható (a lecserélt URL-ek már nem illeszkednek). Utána a prod cache-t üríteni kell (a 2LC tárolja az information sorokat).

UPDATE `information` SET `content` = REPLACE(REPLACE(REPLACE(`content`,
    '/src/view/image/trophy_gold.png?v=1502019288', '/build/images/trophy/trophy_gold.svg'),
    '/build/images/trophy_gold.c61f05af.png', '/build/images/trophy/trophy_gold.svg'),
    '/build/images/trophy_gold.8220f47f.png', '/build/images/trophy/trophy_gold.svg')
WHERE `content` LIKE '%trophy\_gold%';

UPDATE `information` SET `content` = REPLACE(REPLACE(REPLACE(`content`,
    '/src/view/image/trophy_silver.png?v=1502019288', '/build/images/trophy/trophy_silver.svg'),
    '/build/images/trophy_silver.9ef4b3af.png', '/build/images/trophy/trophy_silver.svg'),
    '/build/images/trophy_silver.a8f2bad3.png', '/build/images/trophy/trophy_silver.svg')
WHERE `content` LIKE '%trophy\_silver%';

UPDATE `information` SET `content` = REPLACE(REPLACE(REPLACE(`content`,
    '/src/view/image/trophy_bronze.png?v=1502019288', '/build/images/trophy/trophy_bronze.svg'),
    '/build/images/trophy_bronze.209ef2de.png', '/build/images/trophy/trophy_bronze.svg'),
    '/build/images/trophy_bronze.32870810.png', '/build/images/trophy/trophy_bronze.svg')
WHERE `content` LIKE '%trophy\_bronze%';

UPDATE `information` SET `content` = REPLACE(`content`,
    '/build/images/checkered-flag.6fb7dbeb.png', '/build/images/checkered-flag.png')
WHERE `content` LIKE '%checkered-flag.6fb7dbeb.png%';

-- Ellenőrzés: üres eredményt kell adnia (ha mégis ad sort, abban egy itt nem ismert régi kép-URL maradt).
SELECT `slug` FROM `information`
WHERE `content` LIKE '%/src/view/image/%'
   OR `content` REGEXP 'build/images/(trophy_[a-z]+|checkered-flag)\\.[0-9a-f]{8}\\.png';

-- ============================================================================
-- 4. Szabályzat új szövege (extract-static-points branch, 2026-11-23)
-- ============================================================================
-- Az information 23-as sora (Szabályzat menü) tömörebb, a mostani pontozáshoz igazított szöveget kap (a régi
-- létszámarányos pontozás és az elavult példaképek kikerültek). Fix szélességek nélkül, a mobilos megjelenést
-- a .f1-prose stílus adja. Utána az adminban szerkeszthető marad. Ha élesben a futtatás előtt az adminban
-- módosítják a szabályzatot, ez felülírja. Utána a prod cache-t üríteni kell (2LC).

UPDATE `information` SET `content` = '<p><strong>Röviden:</strong> minden versenyhétvégén megtippeled az időmérő, a sprint és a futam sorrendjét. A találataidért hétvégi pontokat kapsz. A hétvégi pontok sorrendje alapján jár a bajnoki pont, és az éves bajnokságot a legtöbb bajnoki pontot gyűjtő tippelő nyeri.</p>

<h3>Mire tippelsz?</h3>

<table>
	<thead>
		<tr>
			<th>Esemény</th>
			<th>Telitalálat</th>
			<th>Mellétalálat</th>
			<th>Max.</th>
		</tr>
	</thead>
	<tbody>
		<tr>
			<td>Időmérő (első 10)</td>
			<td>4</td>
			<td>1</td>
			<td>40</td>
		</tr>
		<tr>
			<td>Sprint (első 8)</td>
			<td>1</td>
			<td>0</td>
			<td>8</td>
		</tr>
		<tr>
			<td>Futam (első 10)</td>
			<td>3</td>
			<td>1</td>
			<td>30</td>
		</tr>
		<tr>
			<td>Safety Car (igen/nem)</td>
			<td>3</td>
			<td>0</td>
			<td>3</td>
		</tr>
	</tbody>
</table>

<ul>
	<li><strong>Telitalálat:</strong> a versenyző pontosan azon a helyen végzett, ahová tippelted.</li>
	<li><strong>Mellétalálat:</strong> a versenyző bekerült a tippelt első 10-be, csak más helyen.</li>
	<li>Tippelni az adott esemény kezdetéig lehet.</li>
	<li>A hivatalos végeredmény számít, nem a rajtsorrend. Ha utólag változik (pl. büntetés miatt), nálunk is változik. Forrás: <a href="https://www.formula1.com/en/results.html">formula1.com</a>.</li>
</ul>

<h3>Safety Car</h3>

<p>Arra tippelsz, hogy a futamon kiküldik-e a biztonsági autót. Hogy hányszor, az mindegy. Csak a valódi Safety Car számít, a virtuális (VSC) nem.</p>

<ul>
	<li><strong>Számít:</strong> ha a Safety Car mögött mennek és számolódnak a körök, vagy ha a futam a Safety Car mögül indul.</li>
	<li><strong>Nem számít:</strong> ha piros zászlós megszakítás alatt, csak pályaellenőrzésre küldik ki (pl. nagy esőben).</li>
</ul>

<h3>Hétvégi és bajnoki pontok</h3>

<p>A hétvége végén összeadjuk mindenki hétvégi pontjait. Ebből sorrend lesz, és a helyezésed (felső sor) alapján kapsz bajnoki pontot (alsó sor):</p>

<table>
	<thead>
		<tr>
			<th style="text-align:center">1.</th>
			<th>2.</th>
			<th>3.</th>
			<th>4.</th>
			<th>5.</th>
			<th>6.</th>
			<th>7.</th>
			<th>8.</th>
			<th>9.</th>
			<th>10.</th>
		</tr>
	</thead>
	<tbody>
		<tr>
			<td style="text-align:center">15</td>
			<td>11</td>
			<td>9</td>
			<td>7</td>
			<td>6</td>
			<td>5</td>
			<td>4</td>
			<td>2</td>
			<td>1</td>
			<td>0</td>
		</tr>
	</tbody>
</table>

<ul>
	<li>Az éves bajnokságba csak a bajnoki pontok számítanak. A hétvégi pontok csak a hétvégi sorrendet döntik el.</li>
	<li>A 10. helytől hátrébb nem jár bajnoki pont, és 0 hétvégi ponttal sem.</li>
	<li><strong>Holtverseny:</strong> azonos hétvégi pontszám azonos helyezést ér, a következő helyezések kimaradnak. Pl. ha ketten holtversenyben 3.-ok, mindketten 9 pontot kapnak, az utánuk következő tippelő pedig 5., és 6 pontot kap.</li>
</ul>

<h3>Kupák</h3>

<p>A hétvége legtöbb hétvégi pontját gyűjtő tippelő arany, a második ezüst, a harmadik bronz kupát kap. Holtversenyben mindenki megkapja ugyanazt a kupát, és a következő pontszám kapja a következő kupát.</p>

<h3>Bajnokság és nyeremény</h3>

<ul>
	<li>Pontegyenlőségnél a több arany kupa dönt, utána az ezüst, végül a bronz kupák száma.</li>
	<li>Ha a pontok és a kupák is egyeznek, a holtversenyben lévők összeadják az általuk elfoglalt helyek nyereményét, és egyenlően elosztják. Pl. ha az első 3 hely díjazott, és hárman holtversenyben elsők, a három díj összegét harmadolják, a következő tippelő (valójában 4.) már nem kap díjat.</li>
</ul>'
WHERE `id` = 23;

-- ============================================================================
-- 5. Szezon-összesítők (season_result branch, 2026-11-28)
-- ============================================================================
-- Évenként egy sor: az Eredmények oldal lezárt éveinek összesítője JSON-ban (App\SeasonSummary\SummarySchema, 1-es séma).
-- Az élő évet az admin "Karbantartás → Szezon-összesítők" oldala generálja; a régi évek a 6. szakaszban jönnek.
-- A `data` szándékosan LONGTEXT (nem JSON típus): a lokális MySQL 5.6-on nincs JSON oszloptípus.
CREATE TABLE `season_summary` (
  `year` smallint(5) unsigned NOT NULL,
  `data` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `generated_at` datetime NOT NULL COMMENT '(DC2Type:datetime_immutable)',
  PRIMARY KEY (`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. Régi szezonok összesítői (egyszeri konverzió az Információ-bejegyzésekből) (season_result branch, 2026-11-28)
-- ============================================================================
-- A 2014–2025-ös archív Információ-bejegyzések (és az alter-2017/2019/2020) összesítői season_summary JSON-ként
-- (1-es séma), egy eldobható szkripttel konvertálva és évenként összevetve. A régi Információ-bejegyzések megmaradnak.
-- Az 5. szakasz (CREATE TABLE season_summary) után futtatandó.
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2014, '{"schemaVersion":1,"year":2014,"standings":[{"key":"main","rows":[{"place":1,"name":"Karlitosz","points":111,"trophies":null},{"place":2,"name":"Zola","points":90,"trophies":null},{"place":3,"name":"Blasio","points":85,"trophies":null},{"place":4,"name":"Sovi666","points":75,"trophies":null},{"place":5,"name":"Agneta","points":62,"trophies":null},{"place":6,"name":"Sanya85","points":40,"trophies":null},{"place":7,"name":"LalaDM","points":30,"trophies":null},{"place":8,"name":"Ratcs","points":28,"trophies":null}]}],"trophies":null,"bestOf":[]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2015, '{"schemaVersion":1,"year":2015,"standings":[{"key":"main","rows":[{"place":1,"name":"Karlitosz","points":396,"trophies":null},{"place":2,"name":"Sanya85","points":389,"trophies":null},{"place":3,"name":"Blasio","points":386,"trophies":null},{"place":4,"name":"Ratcs","points":372,"trophies":null},{"place":5,"name":"Zola","points":363,"trophies":null},{"place":6,"name":"Hispan","points":357,"trophies":null},{"place":7,"name":"Agneta","points":352,"trophies":null},{"place":8,"name":"LalaDM","points":334,"trophies":null},{"place":9,"name":"Sovi666","points":297,"trophies":null},{"place":10,"name":"Quazi","points":179,"trophies":null},{"place":11,"name":"Mnorbi","points":89,"trophies":null}]}],"trophies":null,"bestOf":[{"key":"qualify","rows":[{"names":["Sanya85"],"points":24}]},{"key":"race","rows":[{"names":["Sovi666"],"points":21}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2016, '{"schemaVersion":1,"year":2016,"standings":[{"key":"main","rows":[{"place":1,"name":"Zola","points":477,"trophies":null},{"place":2,"name":"Ratcs","points":458,"trophies":null},{"place":3,"name":"Karlitosz","points":446,"trophies":null},{"place":4,"name":"Sanya85","points":440,"trophies":null},{"place":5,"name":"Hispan","points":433,"trophies":null},{"place":6,"name":"Shade","points":421,"trophies":null},{"place":7,"name":"Agneta","points":413,"trophies":null},{"place":8,"name":"LalaDM","points":401,"trophies":null},{"place":9,"name":"Blasio","points":399,"trophies":null},{"place":10,"name":"Quazi","points":390,"trophies":null},{"place":11,"name":"Sovi666","points":212,"trophies":null}]}],"trophies":null,"bestOf":[{"key":"qualify","rows":[{"names":["Karlitosz","LalaDM","Shade","Karlitosz","Blasio"],"points":24}]},{"key":"race","rows":[{"names":["Hispan"],"points":21}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2017, '{"schemaVersion":1,"year":2017,"standings":[{"key":"main","rows":[{"place":1,"name":"Karlitosz","points":393,"trophies":{"gold":2,"silver":3,"bronze":2}},{"place":2,"name":"Quazi","points":390,"trophies":{"gold":3,"silver":4,"bronze":2}},{"place":3,"name":"Sanya85","points":386,"trophies":{"gold":4,"silver":0,"bronze":3}},{"place":4,"name":"Ratcs","points":380,"trophies":{"gold":5,"silver":0,"bronze":2}},{"place":5,"name":"Shade","points":368,"trophies":{"gold":2,"silver":2,"bronze":4}},{"place":6,"name":"k_hena","points":363,"trophies":{"gold":3,"silver":1,"bronze":3}},{"place":7,"name":"Agneta","points":359,"trophies":{"gold":1,"silver":3,"bronze":2}},{"place":8,"name":"LalaDM","points":356,"trophies":{"gold":2,"silver":3,"bronze":1}},{"place":9,"name":"Zola","points":342,"trophies":{"gold":1,"silver":4,"bronze":3}},{"place":10,"name":"Hispan","points":331,"trophies":{"gold":2,"silver":3,"bronze":0}},{"place":11,"name":"Sovi666","points":324,"trophies":{"gold":1,"silver":4,"bronze":1}},{"place":12,"name":"Blasio","points":301,"trophies":{"gold":1,"silver":1,"bronze":2}},{"place":13,"name":"Anita","points":269,"trophies":{"gold":1,"silver":1,"bronze":1}}]},{"key":"alternative","rows":[{"place":1,"name":"Quazi","points":242,"trophies":null},{"place":2,"name":"Sanya85","points":226,"trophies":null},{"place":3,"name":"Karlitosz","points":220,"trophies":null},{"place":4,"name":"Ratcs","points":215,"trophies":null},{"place":5,"name":"Shade","points":205,"trophies":null},{"place":6,"name":"k_hena","points":200,"trophies":null},{"place":7,"name":"Agneta","points":172,"trophies":null},{"place":8,"name":"LalaDM","points":166,"trophies":null},{"place":9,"name":"Zola","points":154,"trophies":null},{"place":10,"name":"Blasio","points":146,"trophies":null},{"place":11,"name":"Hispan","points":140,"trophies":null},{"place":12,"name":"Sovi666","points":129,"trophies":null},{"place":13,"name":"Anita","points":78,"trophies":null}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Quazi","gold":3,"silver":4,"bronze":2,"points":177},{"name":"Ratcs","gold":5,"silver":0,"bronze":2,"points":155},{"name":"Shade","gold":2,"silver":2,"bronze":4,"points":146},{"name":"Sanya85","gold":4,"silver":0,"bronze":3,"points":145},{"name":"Zola","gold":1,"silver":4,"bronze":3,"points":142},{"name":"k_hena","gold":3,"silver":1,"bronze":3,"points":138},{"name":"Karlitosz","gold":2,"silver":3,"bronze":2,"points":134},{"name":"LalaDM","gold":2,"silver":3,"bronze":1,"points":119},{"name":"Sovi666","gold":1,"silver":4,"bronze":1,"points":112},{"name":"Agneta","gold":1,"silver":3,"bronze":2,"points":109},{"name":"Hispan","gold":2,"silver":3,"bronze":0,"points":104},{"name":"Blasio","gold":1,"silver":1,"bronze":2,"points":73},{"name":"Anita","gold":1,"silver":1,"bronze":1,"points":58}]},"bestOf":[{"key":"qualify","rows":[{"names":["Karlitosz"],"points":24}]},{"key":"race","rows":[{"names":["Karlitosz","Ratcs","Anita"],"points":15}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2018, '{"schemaVersion":1,"year":2018,"standings":[{"key":"main","rows":[{"place":1,"name":"Karlitosz","points":638,"trophies":{"gold":4,"silver":5,"bronze":3}},{"place":2,"name":"Sanya85","points":628,"trophies":{"gold":1,"silver":8,"bronze":4}},{"place":3,"name":"Blasio","points":597,"trophies":{"gold":6,"silver":2,"bronze":1}},{"place":4,"name":"LalaDM","points":587,"trophies":{"gold":2,"silver":0,"bronze":3}},{"place":5,"name":"Shade","points":580,"trophies":{"gold":3,"silver":1,"bronze":4}},{"place":6,"name":"Zola","points":570,"trophies":{"gold":2,"silver":3,"bronze":5}},{"place":7,"name":"Agneta","points":553,"trophies":{"gold":1,"silver":1,"bronze":0}},{"place":8,"name":"Quazi","points":526,"trophies":{"gold":2,"silver":3,"bronze":2}},{"place":9,"name":"K_hena","points":510,"trophies":{"gold":1,"silver":1,"bronze":2}},{"place":10,"name":"Hispan","points":473,"trophies":{"gold":1,"silver":2,"bronze":2}},{"place":11,"name":"Sovi666","points":317,"trophies":{"gold":1,"silver":0,"bronze":1}}]},{"key":"alternative","rows":[{"place":1,"name":"Karlitosz","points":378,"trophies":null},{"place":2,"name":"Sanya85","points":346,"trophies":null},{"place":3,"name":"Blasio","points":333,"trophies":null},{"place":4,"name":"Shade","points":314,"trophies":null},{"place":5,"name":"Quazi","points":288,"trophies":null},{"place":6,"name":"Sovi666","points":221,"trophies":null}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Karlitosz","gold":4,"silver":5,"bronze":3,"points":235},{"name":"Sanya85","gold":1,"silver":8,"bronze":4,"points":229},{"name":"Blasio","gold":6,"silver":2,"bronze":1,"points":201},{"name":"Zola","gold":2,"silver":3,"bronze":5,"points":179},{"name":"Shade","gold":3,"silver":1,"bronze":4,"points":153},{"name":"Quazi","gold":2,"silver":3,"bronze":2,"points":134},{"name":"LalaDM","gold":2,"silver":0,"bronze":3,"points":95},{"name":"Hispan","gold":1,"silver":2,"bronze":2,"points":91},{"name":"K_hena","gold":1,"silver":1,"bronze":2,"points":73},{"name":"Agneta","gold":1,"silver":1,"bronze":0,"points":43},{"name":"Sovi666","gold":1,"silver":0,"bronze":1,"points":40}]},"bestOf":[{"key":"qualify","rows":[{"names":["Blasio"],"points":40}]},{"key":"race","rows":[{"names":["Blasio","Hispan","Karlitosz","Karlitosz"],"points":22}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2019, '{"schemaVersion":1,"year":2019,"standings":[{"key":"main","rows":[{"place":1,"name":"Agneta","points":579,"trophies":{"gold":5,"silver":2,"bronze":4}},{"place":2,"name":"Hbrctika","points":578,"trophies":{"gold":6,"silver":3,"bronze":2}},{"place":3,"name":"Karlitosz","points":570,"trophies":{"gold":1,"silver":4,"bronze":5}},{"place":4,"name":"Blasio","points":562,"trophies":{"gold":3,"silver":1,"bronze":6}},{"place":5,"name":"Pisti","points":558,"trophies":{"gold":2,"silver":1,"bronze":4}},{"place":6,"name":"Zola","points":534,"trophies":{"gold":0,"silver":3,"bronze":3}},{"place":7,"name":"LalaDM","points":529,"trophies":{"gold":3,"silver":1,"bronze":1}},{"place":8,"name":"Sanya85","points":523,"trophies":{"gold":4,"silver":3,"bronze":0}},{"place":9,"name":"Quazi","points":499,"trophies":{"gold":1,"silver":4,"bronze":3}},{"place":10,"name":"K_hena","points":416,"trophies":{"gold":1,"silver":1,"bronze":2}},{"place":11,"name":"Hispan","points":391,"trophies":{"gold":2,"silver":0,"bronze":4}},{"place":12,"name":"Shade","points":382,"trophies":{"gold":0,"silver":0,"bronze":1}},{"place":13,"name":"Sovi666","points":320,"trophies":{"gold":1,"silver":1,"bronze":2}}]},{"key":"alternative","rows":[{"place":1,"name":"Karlitosz","points":320,"trophies":null},{"place":2,"name":"Sanya85","points":250,"trophies":null},{"place":3,"name":"Blasio","points":250,"trophies":null},{"place":4,"name":"Sovi666","points":160,"trophies":null},{"place":5,"name":"Shade","points":130,"trophies":null}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Hbrctika","gold":6,"silver":3,"bronze":2,"points":234},{"name":"Agneta","gold":5,"silver":2,"bronze":4,"points":221},{"name":"Blasio","gold":3,"silver":1,"bronze":6,"points":183},{"name":"Karlitosz","gold":1,"silver":4,"bronze":5,"points":172},{"name":"Sanya85","gold":4,"silver":3,"bronze":0,"points":154},{"name":"Quazi","gold":1,"silver":4,"bronze":3,"points":142},{"name":"Pisti","gold":2,"silver":1,"bronze":4,"points":128},{"name":"Hispan","gold":2,"silver":0,"bronze":4,"points":110},{"name":"LalaDM","gold":3,"silver":1,"bronze":1,"points":108},{"name":"Zola","gold":0,"silver":3,"bronze":3,"points":99},{"name":"K_hena","gold":1,"silver":1,"bronze":2,"points":73},{"name":"Sovi666","gold":1,"silver":1,"bronze":2,"points":73},{"name":"Shade","gold":0,"silver":0,"bronze":1,"points":15}]},"bestOf":[{"key":"qualify","rows":[{"names":["Hbrctika"],"points":29},{"names":["Zola","Agneta"],"points":26}]},{"key":"race","rows":[{"names":["Pisti","K_hena"],"points":25},{"names":["Agneta"],"points":24}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2020, '{"schemaVersion":1,"year":2020,"standings":[{"key":"main","rows":[{"place":1,"name":"Karlitosz","points":524,"trophies":{"gold":7,"silver":6,"bronze":1}},{"place":2,"name":"Agneta","points":476,"trophies":{"gold":3,"silver":3,"bronze":4}},{"place":3,"name":"Tom","points":460,"trophies":{"gold":2,"silver":4,"bronze":1}},{"place":4,"name":"Blasio","points":458,"trophies":{"gold":4,"silver":1,"bronze":5}},{"place":5,"name":"LalaDM","points":430,"trophies":{"gold":2,"silver":2,"bronze":0}},{"place":6,"name":"Zola","points":427,"trophies":{"gold":1,"silver":0,"bronze":5}},{"place":7,"name":"Quazi","points":403,"trophies":{"gold":1,"silver":5,"bronze":0}},{"place":8,"name":"Pisti","points":376,"trophies":{"gold":1,"silver":1,"bronze":5}},{"place":9,"name":"Sanya85","points":311,"trophies":{"gold":2,"silver":2,"bronze":1}},{"place":10,"name":"Hispan","points":174,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":11,"name":"Hbrctika","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":12,"name":"K_hena","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":13,"name":"Shade","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":14,"name":"Sovi666","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}}]},{"key":"alternative","rows":[{"place":1,"name":"Karlitosz","points":280,"trophies":null},{"place":2,"name":"Blasio","points":215,"trophies":null},{"place":3,"name":"Tom","points":205,"trophies":null},{"place":4,"name":"Pisti","points":165,"trophies":null}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Karlitosz","gold":7,"silver":6,"bronze":1,"points":298},{"name":"Blasio","gold":4,"silver":1,"bronze":5,"points":193},{"name":"Agneta","gold":3,"silver":3,"bronze":4,"points":189},{"name":"Tom","gold":2,"silver":4,"bronze":1,"points":137},{"name":"Pisti","gold":1,"silver":1,"bronze":5,"points":118},{"name":"Quazi","gold":1,"silver":5,"bronze":0,"points":115},{"name":"Sanya85","gold":2,"silver":2,"bronze":1,"points":101},{"name":"Zola","gold":1,"silver":0,"bronze":5,"points":100},{"name":"LalaDM","gold":2,"silver":2,"bronze":0,"points":86},{"name":"Hispan","gold":0,"silver":0,"bronze":0,"points":0},{"name":"Hbrctika","gold":0,"silver":0,"bronze":0,"points":0},{"name":"K_hena","gold":0,"silver":0,"bronze":0,"points":0},{"name":"Shade","gold":0,"silver":0,"bronze":0,"points":0},{"name":"Sovi666","gold":0,"silver":0,"bronze":0,"points":0}]},"bestOf":[{"key":"qualify","rows":[{"names":["Blasio"],"points":28},{"names":["Blasio","Sanya85"],"points":27}]},{"key":"race","rows":[{"names":["Agneta"],"points":26},{"names":["Quazi"],"points":22},{"names":["Karlitosz"],"points":20}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2021, '{"schemaVersion":1,"year":2021,"standings":[{"key":"main","rows":[{"place":1,"name":"Barbie","points":621,"trophies":{"gold":2,"silver":3,"bronze":5}},{"place":2,"name":"Matt","points":616,"trophies":{"gold":4,"silver":2,"bronze":1}},{"place":3,"name":"Karlitosz","points":614,"trophies":{"gold":1,"silver":3,"bronze":4}},{"place":4,"name":"Blasio","points":612,"trophies":{"gold":3,"silver":1,"bronze":2}},{"place":5,"name":"Sanya85","points":599,"trophies":{"gold":1,"silver":3,"bronze":5}},{"place":6,"name":"Szeliii","points":595,"trophies":{"gold":4,"silver":2,"bronze":0}},{"place":7,"name":"Zola","points":594,"trophies":{"gold":3,"silver":1,"bronze":1}},{"place":8,"name":"Veresniki02","points":586,"trophies":{"gold":0,"silver":3,"bronze":3}},{"place":9,"name":"Tom","points":582,"trophies":{"gold":2,"silver":5,"bronze":1}},{"place":10,"name":"Agneta","points":563,"trophies":{"gold":0,"silver":0,"bronze":3}},{"place":11,"name":"LalaDM","points":563,"trophies":{"gold":2,"silver":1,"bronze":0}},{"place":12,"name":"Hbrctika","points":551,"trophies":{"gold":3,"silver":2,"bronze":2}},{"place":13,"name":"Pisti","points":517,"trophies":{"gold":0,"silver":3,"bronze":2}},{"place":14,"name":"Quazi","points":458,"trophies":{"gold":0,"silver":3,"bronze":1}},{"place":15,"name":"Hispan","points":183,"trophies":{"gold":1,"silver":1,"bronze":2}},{"place":16,"name":"Imi12king","points":18,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":17,"name":"K_hena","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":18,"name":"Shade","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":19,"name":"Sovi666","points":0,"trophies":{"gold":0,"silver":0,"bronze":0}}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Barbie","gold":2,"silver":3,"bronze":5,"points":179},{"name":"Tom","gold":2,"silver":5,"bronze":1,"points":155},{"name":"Sanya85","gold":1,"silver":3,"bronze":5,"points":154},{"name":"Matt","gold":4,"silver":2,"bronze":1,"points":151},{"name":"Hbrctika","gold":3,"silver":2,"bronze":2,"points":141},{"name":"Karlitosz","gold":1,"silver":3,"bronze":4,"points":139},{"name":"Szeliii","gold":4,"silver":2,"bronze":0,"points":136},{"name":"Blasio","gold":3,"silver":1,"bronze":2,"points":123},{"name":"Zola","gold":3,"silver":1,"bronze":1,"points":108},{"name":"Veresniki02","gold":0,"silver":3,"bronze":3,"points":99},{"name":"Pisti","gold":0,"silver":3,"bronze":2,"points":84},{"name":"Hispan","gold":1,"silver":1,"bronze":2,"points":73},{"name":"Quazi","gold":0,"silver":3,"bronze":1,"points":69},{"name":"LalaDM","gold":2,"silver":1,"bronze":0,"points":68},{"name":"Agneta","gold":0,"silver":0,"bronze":3,"points":45},{"name":"K_hena","gold":0,"silver":0,"bronze":0,"points":0},{"name":"Shade","gold":0,"silver":0,"bronze":0,"points":0},{"name":"Sovi666","gold":0,"silver":0,"bronze":0,"points":0},{"name":"Imi12king","gold":0,"silver":0,"bronze":0,"points":0}]},"bestOf":[{"key":"qualify","rows":[{"names":["Barbie"],"points":27},{"names":["LalaDM","Tom"],"points":25}]},{"key":"race","rows":[{"names":["Szeliii"],"points":29},{"names":["Hbrctika"],"points":25},{"names":["Karlitosz"],"points":24}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2022, '{"schemaVersion":1,"year":2022,"standings":[{"key":"main","rows":[{"place":1,"name":"Blasio","points":207,"trophies":{"gold":3,"silver":2,"bronze":8}},{"place":2,"name":"Karlitosz","points":184,"trophies":{"gold":2,"silver":6,"bronze":2}},{"place":3,"name":"Zola","points":179,"trophies":{"gold":2,"silver":6,"bronze":4}},{"place":4,"name":"Szeliii","points":166,"trophies":{"gold":2,"silver":3,"bronze":6}},{"place":5,"name":"AataiPlex","points":157,"trophies":{"gold":3,"silver":1,"bronze":2}},{"place":6,"name":"Matt","points":142,"trophies":{"gold":3,"silver":2,"bronze":2}},{"place":7,"name":"Kosztocs","points":131,"trophies":{"gold":2,"silver":1,"bronze":4}},{"place":8,"name":"Barbie","points":125,"trophies":{"gold":3,"silver":2,"bronze":1}},{"place":9,"name":"Sanya85","points":98,"trophies":{"gold":2,"silver":3,"bronze":0}},{"place":10,"name":"Agneta","points":93,"trophies":{"gold":1,"silver":0,"bronze":1}},{"place":11,"name":"Veresniki02","points":73,"trophies":{"gold":2,"silver":0,"bronze":1}},{"place":12,"name":"Chipyke","points":58,"trophies":{"gold":1,"silver":1,"bronze":0}},{"place":13,"name":"Borintius","points":40,"trophies":{"gold":0,"silver":0,"bronze":0}},{"place":14,"name":"Pisti","points":25,"trophies":{"gold":0,"silver":1,"bronze":1}}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Blasio","gold":3,"silver":2,"bronze":8,"points":231},{"name":"Zola","gold":2,"silver":6,"bronze":4,"points":218},{"name":"Szeliii","gold":2,"silver":3,"bronze":6,"points":194},{"name":"Karlitosz","gold":2,"silver":6,"bronze":2,"points":188},{"name":"Matt","gold":3,"silver":2,"bronze":2,"points":141},{"name":"Kosztocs","gold":2,"silver":1,"bronze":4,"points":128},{"name":"Barbie","gold":3,"silver":2,"bronze":1,"points":126},{"name":"AataiPlex","gold":3,"silver":1,"bronze":2,"points":123},{"name":"Sanya85","gold":2,"silver":3,"bronze":0,"points":104},{"name":"Veresniki02","gold":2,"silver":0,"bronze":1,"points":65},{"name":"Chipyke","gold":1,"silver":1,"bronze":0,"points":43},{"name":"Agneta","gold":1,"silver":0,"bronze":1,"points":40},{"name":"Pisti","gold":0,"silver":1,"bronze":1,"points":33},{"name":"Borintius","gold":0,"silver":0,"bronze":0,"points":0}]},"bestOf":[{"key":"qualify","rows":[{"names":["Blasio","Matt"],"points":27},{"names":["Zola"],"points":26}]},{"key":"race","rows":[{"names":["Szeliii","Chipyke","Szeliii"],"points":24}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2023, '{"schemaVersion":1,"year":2023,"standings":[{"key":"main","rows":[{"place":1,"name":"Blasio","points":201,"trophies":{"gold":4,"silver":6,"bronze":3}},{"place":2,"name":"Karlitosz","points":189,"trophies":{"gold":2,"silver":6,"bronze":3}},{"place":3,"name":"Barala94","points":176,"trophies":{"gold":5,"silver":4,"bronze":1}},{"place":4,"name":"Petra","points":169,"trophies":{"gold":1,"silver":5,"bronze":5}},{"place":5,"name":"Sanya85","points":165,"trophies":{"gold":4,"silver":5,"bronze":3}},{"place":6,"name":"Beneimi","points":157,"trophies":{"gold":3,"silver":2,"bronze":5}},{"place":7,"name":"Agneta","points":154,"trophies":{"gold":3,"silver":1,"bronze":4}},{"place":8,"name":"Tom","points":132,"trophies":{"gold":2,"silver":2,"bronze":3}},{"place":9,"name":"Barbie","points":128,"trophies":{"gold":2,"silver":1,"bronze":6}},{"place":10,"name":"Steve","points":73,"trophies":{"gold":2,"silver":1,"bronze":0}},{"place":11,"name":"Matt","points":65,"trophies":{"gold":0,"silver":2,"bronze":0}},{"place":12,"name":"Veresniki02","points":49,"trophies":{"gold":0,"silver":1,"bronze":0}},{"place":13,"name":"Borintius","points":42,"trophies":{"gold":1,"silver":0,"bronze":2}},{"place":14,"name":"Rabmate","points":7,"trophies":{"gold":0,"silver":0,"bronze":0}}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Blasio","gold":4,"silver":6,"bronze":3,"points":253},{"name":"Sanya85","gold":4,"silver":5,"bronze":3,"points":235},{"name":"Barala94","gold":5,"silver":4,"bronze":1,"points":212},{"name":"Karlitosz","gold":2,"silver":6,"bronze":3,"points":203},{"name":"Petra","gold":1,"silver":5,"bronze":5,"points":190},{"name":"Beneimi","gold":3,"silver":2,"bronze":5,"points":186},{"name":"Barbie","gold":2,"silver":1,"bronze":6,"points":158},{"name":"Agneta","gold":3,"silver":1,"bronze":4,"points":153},{"name":"Tom","gold":2,"silver":2,"bronze":3,"points":131},{"name":"Steve","gold":2,"silver":1,"bronze":0,"points":68},{"name":"Borintius","gold":1,"silver":0,"bronze":2,"points":55},{"name":"Matt","gold":0,"silver":2,"bronze":0,"points":36},{"name":"Veresniki02","gold":0,"silver":1,"bronze":0,"points":18},{"name":"Rabmate","gold":0,"silver":0,"bronze":0,"points":0}]},"bestOf":[]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2024, '{"schemaVersion":1,"year":2024,"standings":[{"key":"main","rows":[{"place":1,"name":"Annci","points":211,"trophies":{"gold":1,"silver":5,"bronze":8}},{"place":2,"name":"Blasio","points":210,"trophies":{"gold":7,"silver":3,"bronze":4}},{"place":3,"name":"Karlitosz","points":205,"trophies":{"gold":3,"silver":7,"bronze":3}},{"place":4,"name":"Barala94","points":177,"trophies":{"gold":4,"silver":2,"bronze":3}},{"place":5,"name":"AataiPlex","points":167,"trophies":{"gold":2,"silver":3,"bronze":6}},{"place":6,"name":"Steve","points":126,"trophies":{"gold":3,"silver":1,"bronze":2}},{"place":7,"name":"Tom","points":114,"trophies":{"gold":2,"silver":2,"bronze":1}},{"place":8,"name":"Matt","points":105,"trophies":{"gold":1,"silver":3,"bronze":1}},{"place":9,"name":"Petra","points":105,"trophies":{"gold":0,"silver":3,"bronze":2}},{"place":10,"name":"Agneta","points":96,"trophies":{"gold":1,"silver":1,"bronze":4}},{"place":11,"name":"Szeliii","points":77,"trophies":{"gold":2,"silver":0,"bronze":3}},{"place":12,"name":"Beni890","points":63,"trophies":{"gold":2,"silver":0,"bronze":1}},{"place":13,"name":"Sanya85","points":54,"trophies":{"gold":1,"silver":0,"bronze":2}}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Blasio","gold":7,"silver":3,"bronze":4,"points":289},{"name":"Karlitosz","gold":3,"silver":7,"bronze":3,"points":246},{"name":"Annci","gold":1,"silver":5,"bronze":8,"points":235},{"name":"AataiPlex","gold":2,"silver":3,"bronze":6,"points":194},{"name":"Barala94","gold":4,"silver":2,"bronze":3,"points":181},{"name":"Steve","gold":3,"silver":1,"bronze":2,"points":123},{"name":"Agneta","gold":1,"silver":1,"bronze":4,"points":103},{"name":"Tom","gold":2,"silver":2,"bronze":1,"points":101},{"name":"Szeliii","gold":2,"silver":0,"bronze":3,"points":95},{"name":"Matt","gold":1,"silver":3,"bronze":1,"points":94},{"name":"Petra","gold":0,"silver":3,"bronze":2,"points":84},{"name":"Beni890","gold":2,"silver":0,"bronze":1,"points":65},{"name":"Sanya85","gold":1,"silver":0,"bronze":2,"points":55}]},"bestOf":[{"key":"qualify","rows":[{"names":["Barala94","Beni890"],"points":30},{"names":["Karlitosz","Karlitosz"],"points":27},{"names":["Blasio"],"points":26}]},{"key":"race","rows":[{"names":["Karlitosz"],"points":27},{"names":["Karlitosz","Tom","Petra"],"points":26},{"names":["Blasio"],"points":25}]},{"key":"weekend","rows":[{"names":["Karlitosz"],"points":47},{"names":["Beni890"],"points":44},{"names":["Barala94"],"points":43}]}]}', 'information', '2026-11-28 00:00:00');
INSERT INTO `season_summary` (`year`, `data`, `source`, `generated_at`) VALUES
  (2025, '{"schemaVersion":1,"year":2025,"standings":[{"key":"main","rows":[{"place":1,"name":"Karlitosz","points":204,"trophies":{"gold":3,"silver":8,"bronze":5}},{"place":2,"name":"Blasio","points":181,"trophies":{"gold":6,"silver":3,"bronze":2}},{"place":3,"name":"Quazi","points":163,"trophies":{"gold":3,"silver":4,"bronze":4}},{"place":4,"name":"Sanya85","points":159,"trophies":{"gold":4,"silver":1,"bronze":4}},{"place":5,"name":"Matt","points":131,"trophies":{"gold":3,"silver":1,"bronze":4}},{"place":6,"name":"Steve","points":130,"trophies":{"gold":2,"silver":2,"bronze":5}},{"place":7,"name":"Agneta","points":127,"trophies":{"gold":2,"silver":5,"bronze":2}},{"place":8,"name":"Barbie","points":115,"trophies":{"gold":1,"silver":3,"bronze":4}},{"place":9,"name":"Barala94","points":83,"trophies":{"gold":0,"silver":1,"bronze":3}},{"place":10,"name":"Beni890","points":81,"trophies":{"gold":1,"silver":1,"bronze":3}},{"place":11,"name":"Borintius","points":40,"trophies":{"gold":2,"silver":1,"bronze":0}}]}],"trophies":{"values":{"gold":25,"silver":18,"bronze":15},"rows":[{"name":"Karlitosz","gold":3,"silver":8,"bronze":5,"points":294},{"name":"Blasio","gold":6,"silver":3,"bronze":2,"points":234},{"name":"Quazi","gold":3,"silver":4,"bronze":4,"points":207},{"name":"Sanya85","gold":4,"silver":1,"bronze":4,"points":178},{"name":"Agneta","gold":2,"silver":5,"bronze":2,"points":170},{"name":"Steve","gold":2,"silver":2,"bronze":5,"points":161},{"name":"Matt","gold":3,"silver":1,"bronze":4,"points":153},{"name":"Barbie","gold":1,"silver":3,"bronze":4,"points":139},{"name":"Beni890","gold":1,"silver":1,"bronze":3,"points":88},{"name":"Borintius","gold":2,"silver":1,"bronze":0,"points":68},{"name":"Barala94","gold":0,"silver":1,"bronze":3,"points":63}]},"bestOf":[]}', 'information', '2026-11-28 00:00:00');
