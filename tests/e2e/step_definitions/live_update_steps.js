const assert = require('assert');
const {ctx, eventOf, codes, list, seed} = require('./context');

// Élő frissítés (assets/js/module_reload.js + classes/refresh/visibleInterval.js): a lap láthatósága, a kérések
// számolása és a másik böngészőben (külön session, a nyitott oldal közben marad) történő admin módosítások.
// A láthatóságot emuláljuk (E2eHelper: VISIBILITY_EMULATION), a kéréseket az E2eHelper naplózza.
// A modulok a csoportjaik revízióit figyelik (src/LiveUpdate/LiveRevisions.php), nem darabszámot.
const {I, actualPage, adminPage, adminResultPage, seasonResetPage} = inject();

const COUNTS = '/module/entity_counts';
const HEARTBEAT = '/get_online_user';
const LIVE_MODULES = ['/module/actual_events_result', '/module/trophies', '/module/user_championship', '/module/messages/list'];
const INTERVAL_S = 3;

Given('nyitott hétvége van, az üzenőfalon több mint 100 régi üzenettel', () => seed('many-messages'));

When('háttérfülön nyitja meg az Aktuális oldalt', async () => {
    ctx.hiddenAt = await I.now();
    I.openInBackground('/#/actual');
    I.waitForElement('.f1-board--event');
});

When('a lap háttérbe kerül', async () => {
    I.sendPageToBackground();
    ctx.hiddenAt = await I.now();
});

When('{int} másodperc múlva a lap újra előtérbe kerül', async seconds => {
    // a rejtett idő mérése a háttérbe kerüléstől számít; a másik böngésző lépései ebbe beleszámítanak
    const waitMs = ctx.hiddenAt + seconds * 1000 - await I.now();
    if (waitMs > 0) {
        I.wait(waitMs / 1000);
    }
    ctx.shownAt = await I.now();
    I.bringPageToFront();
});

Then('amíg rejtett volt, a lap nem kérdezte a szervert', async () => {
    for (const path of [COUNTS, HEARTBEAT]) {
        const during = await I.requestsTo(path, ctx.hiddenAt) - await I.requestsTo(path, ctx.shownAt);
        assert.strictEqual(during, 0, `${path}: ${during} kérés ment rejtett lapról`);
    }
});

// a lekérdezési ütem 3 s: az 1 s-on belüli kérés csak a láthatóvá váláskori azonnali frissítés lehet
Then('előtérbe kerüléskor azonnal lekérdezi a változásokat', () => I.waitForRequestTo(COUNTS, ctx.shownAt, 1000));

Then('{int} másodpercig egyik élő modul sem töltődik újra', async seconds => {
    const since = await I.now();
    I.wait(seconds);
    // a lekérdezés közben is ment (nem azért nincs újratöltés, mert nem kérdezett)
    const polls = await I.requestsTo(COUNTS, since);
    assert.ok(polls >= Math.floor(seconds / INTERVAL_S) - 1, `csak ${polls} lekérdezés ${seconds} s alatt`);
    for (const path of LIVE_MODULES) {
        assert.strictEqual(await I.requestsTo(path, 0), 0, `${path} újratöltődött, pedig semmi nem változott`);
    }
});

When('az Aktuális tábla következő letöltése hálózati hiba miatt elbukik', () => I.failNextRequestTo('/module/actual_events_result'));

Then('az Aktuális tábla letöltését a következő lekérdezés újra megpróbálta', async () => {
    const loads = await I.requestsTo('/module/actual_events_result', 0);
    assert.ok(loads >= 2, `${loads} letöltés (az elbukott után nem próbálta újra)`);
});

// tartós hiba: module_reload.js az n. egymás utáni hiba után 2^(n-1) - 1 lekérdezést kihagy (0, 1, 3, 7, 7, …)
const ACTUAL_RESULT = '/module/actual_events_result';
const ACTUAL_MODULE = '[data-module-route="actual_events_result"]';

When('az Aktuális tábla letöltése tartósan hálózati hiba miatt elbukik', async () => {
    ctx.failingSince = await I.now();
    await I.watchFades(ACTUAL_MODULE);
    await I.failRequestsTo(ACTUAL_RESULT);
});

When('a hálózati hiba megszűnik', () => I.restoreRequestsTo(ACTUAL_RESULT));

// 4 próbálkozás: a 2. a következő lekérdezéskor (~3 s), a 3. egy kihagyott után (~6 s), a 4. három kihagyott
// után (~12 s). Kihagyás nélkül a köz mindig ~3 s lenne.
Then('az Aktuális tábla letöltését egyre ritkábban próbálja újra', async () => {
    await I.waitForRequestCountTo(ACTUAL_RESULT, ctx.failingSince, 4, 45000);
    const [, second, third, fourth] = await I.requestTimesTo(ACTUAL_RESULT, ctx.failingSince);
    assert.ok(third - second >= 5000, `a 2. és a 3. próbálkozás között csak ${third - second} ms telt el`);
    assert.ok(fourth - third >= 11000, `a 3. és a 4. próbálkozás között csak ${fourth - third} ms telt el`);
});

Then('az Aktuális tábla csak az első próbálkozáskor villant', async () => {
    assert.strictEqual(await I.fadesOf(ACTUAL_MODULE), 1, 'az Aktuális tábla nem pontosan egyszer halványult el');
});

When(/^egy másik böngészőben az admin rögzíti (?:a|az) "([^"]+)" eredményét: "([^"]+)"(?:, safety car: "([^"]+)")?$/, async (label, text, sc) => {
    const {key} = eventOf(label);
    const positions = codes(text);
    await session('admin-bongeszo', async () => {
        await I.loginAs('e2e_admin');
        adminResultPage.openNew();
        await adminResultPage.seeEventOffered(ctx.events[key].id, positions.length + (sc ? 1 : 0));
        adminResultPage.fill(positions, sc || undefined);
        adminResultPage.save();
        adminResultPage.seeSaved();
    });
});

Then('újratöltés nélkül a VB tabella élén {string} áll {int} ponttal', (name, points) => {
    I.waitForFunction(([name, points]) => {
        const row = document.querySelector('.f1-aside .f1-row--user');
        return !!row && row.querySelector('.f1-name').textContent.trim() === name
            && Number(row.querySelector('.f1-num--main').textContent.trim()) === points;
    }, [name, points], 35);
});

Then('újratöltés nélkül a Kupák modulban {string} aranykupát kapott', name => {
    I.waitForElement({
        xpath: `//*[@data-module-route="trophies"]//div[contains(concat(' ', normalize-space(@class), ' '), ' f1-row ')]`
            + `[.//*[contains(@class,'f1-trophy--gold')]][./div[contains(@class,'f1-name') and normalize-space()=${JSON.stringify(name)}]]`,
    }, 35);
});

// --- módosítás a darabszám változása nélkül (a revíziók nőnek: LiveRevisionListener, FileCache::clearAll())

// a másik böngésző lépései előtt: a "pontosan egyszer" lépés innen számolja a modulok letöltését
const markLiveSince = async () => {
    ctx.liveSince = await I.now();
};

const inAdminBrowser = (username, steps) => session('admin-bongeszo', async () => {
    await I.loginAs(username);
    await steps();
});

When(/^egy másik böngészőben az admin (?:a|az) "([^"]+)" eredményét erre javítja: "([^"]+)"(?:, safety car: "([^"]+)")?$/, async (label, text, sc) => {
    const resultId = ctx.results[eventOf(label).key];
    assert.ok(resultId, `a seedben nincs eredmény ehhez: ${label}`);
    await inAdminBrowser('e2e_admin', () => {
        adminResultPage.openEdit(resultId);
        adminResultPage.fill(codes(text), sc || undefined);
        adminResultPage.save();
        adminResultPage.seeSaved();
    });
});

// a seed bajnokipont-sorainak id-ja a helyezés (src/E2e/E2eFixtures.php: POINT_TABLE)
When('egy másik böngészőben a szuperadmin az {int}. helyezés bajnoki pontját átírja erre: {int}', async (place, points) => {
    await inAdminBrowser('e2e_superadmin', () => {
        adminPage.openEdit('ChampionshipPoint', place);
        I.fillField('#ChampionshipPoint_points', points);
        adminPage.saveAndReturn();
    });
});

When('egy másik böngészőben a szuperadmin átnevezi a/az {string} eseményt erre: {string}', async (label, name) => {
    const eventId = ctx.events[eventOf(label).key].id;
    await inAdminBrowser('e2e_superadmin', () => {
        adminPage.openEdit('Event', eventId);
        I.fillField('#Event_name', name);
        adminPage.saveAndReturn();
    });
});

When('egy másik böngészőben a szuperadmin a/az {int}. üzenet szövegét átírja erre: {string}', async (id, text) => {
    await inAdminBrowser('e2e_superadmin', () => {
        adminPage.openEdit('Message', id);
        I.fillField('#Message_content', text);
        adminPage.saveAndReturn();
    });
});

When('egy másik böngészőben az admin üríti a cache-t', async () => {
    await markLiveSince();
    await inAdminBrowser('e2e_admin', () => {
        I.amOnPage('/admin/maintenance/cache_clear');
        I.waitForElement('.alert-success');
    });
});

When('egy másik böngészőben az admin újraszámolja az összes pontot', async () => {
    await markLiveSince();
    await inAdminBrowser('e2e_admin', () => {
        I.amOnPage('/admin/maintenance/re_calculate_points');
        I.waitForElement('.alert-success');
    });
});

// tisztán DBAL-os írás (src/Season/SeasonReset.php): a revíziókat csak a végi FileCache::clearAll() növeli
When('egy másik böngészőben a szuperadmin nullázza a szezont', async () => {
    await markLiveSince();
    await inAdminBrowser('e2e_superadmin', async () => {
        seasonResetPage.open();
        seasonResetPage.submitCode(await seasonResetPage.grabCode());
        seasonResetPage.seeSuccess('Szezon nullázva:');
    });
});

// mint deploy után a var/cache/prod törlése: a hiányzó revíziók az első lekérdezéskor újra létrejönnek
When('a szerveren törlődnek az élő frissítés revíziói', async () => {
    await markLiveSince();
    await I.clearLiveRevisions();
});

Then('újratöltés nélkül a/az {string} tábla címe: {string}', (tag, title) => {
    I.waitForElement(locate(actualPage.board(tag)).withDescendant(
        `.//span[contains(@class,"f1-board__title") and normalize-space()=${JSON.stringify(title)}]`), 35);
});

// az oldalsáv VB tabellájának pontjai sorrendben (a nevek sorrendje holtversenynél nem számít); a nullázott
// pont üres cella, ezt 0-nak olvassuk (mint a SidebarPage.standings())
Then('újratöltés nélkül a VB tabella pontjai: {string}', points => {
    I.waitForFunction(([expected]) => {
        const rows = Array.from(document.querySelectorAll('.f1-aside .f1-row--user'));
        return rows.length > 0 && rows.map(row => Number(row.querySelector('.f1-num--main').textContent.trim())).join(', ') === expected;
    }, [list(points).map(Number).join(', ')], 35);
});

Then('minden élő modul újratöltődik', async () => {
    const routes = await I.moduleRoutesOnPage();
    assert.ok(routes.length >= 3, `csak ${routes.length} élő modul van a lapon: ${routes.join(', ')}`);
    await I.waitForRequestsToEach(routes, ctx.liveSince, 35000);
});

// minden, a lapon lévő élő modul újratöltődik, de csak egyszer: utána a revíziók stabilak (nincs végtelen újratöltés)
Then('minden élő modul pontosan egyszer töltődik újra', async () => {
    const since = ctx.liveSince !== undefined ? ctx.liveSince : await I.now();
    const routes = await I.moduleRoutesOnPage();
    assert.ok(routes.length >= 3, `csak ${routes.length} élő modul van a lapon: ${routes.join(', ')}`);
    await I.waitForRequestsToEach(routes, since, 35000);
    const quietFrom = await I.now();
    I.wait(7);
    assert.ok(await I.requestsTo(COUNTS, quietFrom) >= 1, 'a nyugalmi idő alatt nem ment lekérdezés');
    for (const route of routes) {
        assert.strictEqual(await I.requestsTo(route, since), 1, `${route}: nem pontosan egyszer töltődött újra`);
    }
});

// egy új tipp csak a bets csoportot növeli: a VB, a Kupák és az üzenőfal nem töltődhet újra (a lap megnyitása óta)
Then('csak az Aktuális tábla töltődött újra', async () => {
    const quietFrom = await I.now();
    I.wait(INTERVAL_S + 1);
    assert.ok(await I.requestsTo(COUNTS, quietFrom) >= 1, 'a várakozás alatt nem ment lekérdezés');
    const routes = await I.moduleRoutesOnPage();
    assert.ok(routes.includes('/module/messages/list'), `az üzenőfal is a lapon van: ${routes.join(', ')}`);
    for (const route of routes) {
        const loads = await I.requestsTo(route, 0);
        if (route === '/module/actual_events_result') {
            assert.ok(loads >= 1, 'az Aktuális tábla nem töltődött újra');
        } else {
            assert.strictEqual(loads, 0, `${route} újratöltődött, pedig csak egy tipp érkezett`);
        }
    }
});
