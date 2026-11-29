const assert = require('assert');
const {ctx, eventOf, codes, seed} = require('./context');

// Élő frissítés (assets/js/module_reload.js + classes/refresh/visibleInterval.js): a lap láthatósága, a kérések
// számolása és a másik böngészőben (külön session, a nyitott oldal közben marad) történő admin eredményrögzítés.
// A láthatóságot emuláljuk (E2eHelper: VISIBILITY_EMULATION), a kéréseket az E2eHelper naplózza.
const {I, adminResultPage} = inject();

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
