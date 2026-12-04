const assert = require('assert');
const {ctx, TROPHIES, eventOf, list, rowsOf, seed, yearOf, loginAs, currentSeasonYear} = require('./context');

// Szezon-összesítők: az Eredmények oldal évei (mentett és élő összesítő) és az admin "Szezon-összesítők" oldala.
// Az évek a feature-ben a tavalyi (élő) évhez képest: "Y", "Y-2" (src/E2e/E2eScenarios.php: season-archives).
const {I, seasonSummaryPage, sidebarPage, seasonResetPage, adminSeasonSummaryPage: adminPage, adminPage: easyAdminPage} = inject();

/** "Y", "Y-2", "Y+1" -> évszám (Y = a seed szerinti tavalyi év); a sima évszám marad */
const yearOfToken = token => {
    const match = token.trim().match(/^Y([+-]\d+)?$/);
    if (!match) {
        if (!/^\d{4}$/.test(token.trim())) {
            throw new Error(`ismeretlen év: "${token}" (lehet: Y, Y-2, Y+1 vagy évszám)`);
        }
        return Number(token);
    }
    return yearOf(-1) + Number(match[1] || 0);
};

// "1 arany, 2 ezüst" -> {gold: 1, silver: 2}
const trophyCounts = text => Object.fromEntries(list(text).map(item => {
    const [count, type] = item.split(/\s+/);
    if (!TROPHIES[type]) {
        throw new Error(`ismeretlen kupa: "${type}" (lehet: ${Object.keys(TROPHIES).join(', ')})`);
    }
    return [TROPHIES[type], Number(count)];
}));

// --- kiinduló állapotok

Given('a régi szezonok összesítői mentve vannak', () => seed('season-archives'));
Given('a tavalyi szezon félbemaradt: a 2. hétvégének nincs eredménye', () => seed('season-unfinished'));

Given('a szuperadmin elmenti az élő év összesítőjét', async () => {
    await loginAs('E2E Superadmin');
    adminPage.open();
    adminPage.openPreview(yearOfToken('Y'));
    adminPage.save();
    I.waitForElement(locate('.alert-success').withText(`A(z) ${yearOfToken('Y')}. év összesítője elmentve.`), 10);
});

// --- Eredmények oldal

When('az Eredmények oldalon a/az {string} évre kattint', token => seasonSummaryPage.selectYear(yearOfToken(token)));

Then('a/az {string} év összesítője látszik', token => seasonSummaryPage.waitForYear(yearOfToken(token)));

Then('a/az {string} év összesítőjének blokkjai: {string}', async (token, blocks) => {
    assert.deepStrictEqual(await seasonSummaryPage.blocks(yearOfToken(token)), list(blocks));
});

Then('a/az {string} blokk sorai:', async (block, table) => {
    const expected = rowsOf(table).map(r => ({
        hely: Number(r['hely']),
        név: r['név'],
        pont: Number(r['pont']),
        lemaradás: r['lemaradás'],
        kupák: trophyCounts(r['kupák']),
    }));
    assert.deepStrictEqual(await seasonSummaryPage.standingRows(block), expected, `${block} blokk sorai`);
});

// csak a megadott oszlopok (név, pont, kupák), név szerint rendezve: teljes holtversenyben a sorrend nem tárgya a tesztnek
Then('a/az {string} blokk sorai, sorrendtől függetlenül:', async (block, table) => {
    const byName = (a, b) => a.név.localeCompare(b.név);
    const expected = rowsOf(table).map(r => ({név: r['név'], pont: Number(r['pont']), kupák: trophyCounts(r['kupák'])})).sort(byName);
    const actual = (await seasonSummaryPage.standingRows(block)).map(r => ({név: r.név, pont: r.pont, kupák: r.kupák})).sort(byName);
    assert.deepStrictEqual(actual, expected);
});

const NO_CUP_LINE_ISSUES = {idegen: 0, kóbor: 0, üres: 0};
const CUP_ORDER = ['gold', 'silver', 'bronze'];

Then('az összesítő kupatáblája:', async table => {
    // fajtánként külön sor, a sorban a kupák darabonként, darabszám-jelvény nélkül; a "kupák" oszlop sorrendje = a sorok sorrendje
    const expected = rowsOf(table).map(r => ({
        név: r['név'],
        kupasorok: Object.entries(trophyCounts(r['kupák'])).map(([fajta, db]) => ({fajta, db})),
        jelvény: 0,
        pont: Number(r['pont']),
    }));
    assert.deepStrictEqual(await seasonSummaryPage.trophyRows(), expected);
    assert.deepStrictEqual(await seasonSummaryPage.cupLineIssues(), NO_CUP_LINE_ISSUES);
});

Then('az összesítő kupatáblájában minden kupafajta külön sorban van', async () => {
    const rows = await seasonSummaryPage.trophyRows();
    assert.ok(rows.some(r => r.kupasorok.length > 0), `nincs egyetlen kupasor sem: ${JSON.stringify(rows)}`);
    for (const row of rows) {
        const order = row.kupasorok.map(l => CUP_ORDER.indexOf(l.fajta));
        assert.ok(order.every((v, i) => v >= 0 && (i === 0 || v > order[i - 1])), `${row.név}: a kupasorok sorrendje ${JSON.stringify(row.kupasorok)}`);
    }
    assert.deepStrictEqual(await seasonSummaryPage.cupLineIssues(), NO_CUP_LINE_ISSUES);
});

When('mobilon nézi \\(390 px széles)', () => I.resizeWindow(390, 844));

Then('nincs vízszintes görgetés', async () => {
    assert.strictEqual(await seasonSummaryPage.hasHorizontalScroll(), false, 'az oldal vízszintesen görgethető');
});

Then('a/az {string} kupasorai mobilon: {int} sor, a/az {string} sor a saját helyén tördel', async (name, count, type) => {
    const layout = await seasonSummaryPage.cupLineLayout(name, TROPHIES[type]);
    assert.ok(layout, `nincs "${name}" sor a kupatáblában`);
    assert.strictEqual(layout.sorok, count, `${name} kupasorainak száma`);
    assert.ok(layout.magasságok > 1, `${name} ${type} sora nem tördel: ${JSON.stringify(layout)}`);
    assert.ok(layout.cellánBelül, `${name} ${type} sora kilóg a cellából: ${JSON.stringify(layout)}`);
});

Then('a/az {string} blokk legjobbjai:', async (block, table) => {
    const expected = rowsOf(table).map(r => [r['nevek'], Number(r['pont'])]);
    assert.deepStrictEqual(await seasonSummaryPage.bestRows(block), expected, `${block} blokk legjobbjai`);
});

Then('a/az {string} év összesítőjének {string} blokkja egyezik az oldalsáv VB-táblájával', async (token, block) => {
    seasonSummaryPage.waitForYear(yearOfToken(token));
    const sidebar = (await sidebarPage.standings()).map(r => ({hely: r.pos, név: r.name, pont: r.points, lemaradás: r.lag, kupák: r.trophyCounts}));
    assert.ok(sidebar.length > 0, 'az oldalsáv VB-táblája üres');
    assert.deepStrictEqual(await seasonSummaryPage.standingRows(block), sidebar);
});

Then('az összesítő alatt a hétvégi táblák: {int} nagydíj', async count => {
    I.waitForElement('#main-component #results .f1-weekend', 15);
    assert.strictEqual(await seasonSummaryPage.weekendCount(), count);
});

Then('nincsenek hétvégi táblák', async () => {
    assert.strictEqual(await seasonSummaryPage.weekendCount(), 0);
});

// "C": az új szezon éve (az események legkésőbbi dátumának éve), a többi token mint a yearOfToken-nél
Then('az Eredmények oldal évfülei: {string}', async tokens => {
    const years = [];
    for (const token of list(tokens)) {
        years.push(String(token === 'C' ? await currentSeasonYear() : yearOfToken(token)));
    }
    assert.deepStrictEqual(await seasonSummaryPage.tabs(), years);
});

Then('az Eredmények oldal évfülei között nincs: {string}', async token => {
    assert.ok(!(await seasonSummaryPage.tabs()).includes(String(yearOfToken(token))));
});

Then('a kiválasztott évfül: {string}', async token => {
    assert.deepStrictEqual(await seasonSummaryPage.selectedTab(), [String(yearOfToken(token))]);
});

// a mentett év nem kerülhet a böngésző cache-ébe újraellenőrzés nélkül (mentés/törlés után azonnal friss legyen),
// de változatlan adatnál az ETag miatt 304 jön, újrarajzolás nélkül
Then('az {string} év összesítőjét a böngésző mindig újraellenőrzi, és változatlanul 304-et kap', async token => {
    const result = await I.executeScript(async url => {
        const first = await fetch(url, {cache: 'no-store'});
        const etag = first.headers.get('ETag');
        const second = await fetch(url, {cache: 'no-store', headers: etag ? {'If-None-Match': etag} : {}});
        return {cacheControl: first.headers.get('Cache-Control') || '', etag, second: second.status};
    }, `/module/season/${yearOfToken(token)}`);
    assert.ok(result.etag, 'nincs ETag');
    assert.ok(/no-cache|max-age=0/.test(result.cacheControl), `a Cache-Control nem kér újraellenőrzést: ${result.cacheControl}`);
    assert.ok(!/max-age=[1-9]/.test(result.cacheControl), `a Cache-Control pozitív max-age-et ad: ${result.cacheControl}`);
    assert.strictEqual(result.second, 304);
});

When('a böngészőből lekéri a/az {string} év összesítőjét', async token => {
    ctx.response = await I.executeScript(url => fetch(url).then(r => ({status: r.status})), `/module/season/${yearOfToken(token)}`);
});

Then('az oldalon nem látszik: {string}', text => I.dontSeeElement(locate('#main-component').withText(text)));

// Results.vue hibapanelje (general.errorOnComponentLoad)
Then('nem látszik a betöltési hibapanel', () => I.dontSee('Hiba történt a betöltésekor', '#main-component'));

// --- admin: Szezon-összesítők

/** a szövegben {Y}, {Y-2} stb. az évszámra cserélve */
const withYears = text => text.replace(/\{(Y(?:[+-]\d+)?)\}/g, (_, token) => String(yearOfToken(token)));

When('megnyitja a Szezon-összesítők oldalt', () => adminPage.open());

When('a Karbantartás menüben a Szezon-összesítőkre kattint', () => {
    adminPage.openMaintenanceMenu();
    I.click(adminPage.maintenanceMenuItem());
});

Then('megnyílik a Szezon-összesítők oldal', () => {
    adminPage.seeTitle();
    adminPage.waitForTable();
});

Then('a Karbantartás menüben nincs Szezon-összesítők', () => {
    adminPage.openMaintenanceMenu();
    I.seeElement(locate('#main-menu a').withText('Cache Törlés'));
    I.dontSeeElement(adminPage.maintenanceMenuItem());
});

Then('a Szezon-összesítők oldal évei: {string}', async tokens => {
    assert.deepStrictEqual(await adminPage.years(), list(tokens).map(t => String(yearOfToken(t))));
});

// az állapot eleje (a mentés ideje utána jön)
Then('az {string} év állapota: {string}', async (token, text) => {
    const status = await adminPage.status(yearOfToken(token));
    assert.ok(status.startsWith(text), `az állapot: "${status}", várt eleje: "${text}"`);
});

Then('az {string} év sorában nincs figyelmeztetés', async token => {
    assert.strictEqual(await adminPage.warning(yearOfToken(token)), '');
});

Then('az {string} év figyelmeztetése: {string}', async (token, text) => {
    assert.strictEqual(await adminPage.warning(yearOfToken(token)), text);
});

Then('az {string} év sorában van {string} gomb', async (token, label) => {
    assert.ok((await adminPage.actions(yearOfToken(token))).includes(label), `nincs "${label}" gomb`);
});

Then('az {string} év sorában nincs {string} gomb', async (token, label) => {
    assert.ok(!(await adminPage.actions(yearOfToken(token))).includes(label), `van "${label}" gomb`);
});

When('az {string} év összesítőjét előnézetben generálja', token => adminPage.openPreview(yearOfToken(token)));

When('elmenti az összesítőt', () => adminPage.save());

When('bejelöli a felülírást, és elmenti az összesítőt', () => {
    adminPage.checkOverwrite();
    adminPage.save();
});

Then('látszik a {string} jelölőnégyzet', label => {
    I.seeElement('#season-summary-overwrite');
    I.see(label, 'label[for="season-summary-overwrite"]');
});

When('törli az {string} év összesítőjét', token => adminPage.delete(yearOfToken(token)));

Then('megjelenik az összesítő-üzenet: {string}', text =>
    I.waitForElement(locate('.alert-success').withText(withYears(text)), 10));

Then('megjelenik az admin hibaüzenet: {string}', text =>
    I.waitForElement(locate('.alert-danger').withText(withYears(text)), 10));

Then('az {string} év összesítője élő adatokból el van mentve', async token => {
    const {seasonSummaries} = await I.dbCounts();
    const saved = seasonSummaries[String(yearOfToken(token))];
    assert.ok(saved, 'nincs mentett sor');
    assert.strictEqual(saved.source, 'live');
});

When('megjegyzi az {string} év {string} sorait', async (token, block) => {
    seasonSummaryPage.waitForYear(yearOfToken(token));
    ctx.rememberedRows = await seasonSummaryPage.standingRows(block);
    assert.ok(ctx.rememberedRows.length > 0, 'nincs megjegyezhető sor');
});

Then('az előnézet {string} sorai egyeznek a megjegyzettel', async block => {
    assert.deepStrictEqual(await seasonSummaryPage.standingRows(block), ctx.rememberedRows);
});

Then('az összesítő legjobbjai egyeznek az oldalsáv legjobbjaival', async () => {
    const records = Object.values(await sidebarPage.records());
    const ours = [];
    for (const block of await seasonSummaryPage.blocks(yearOfToken('Y'))) {
        if (block.startsWith('best-')) {
            ours.push(await seasonSummaryPage.bestRows(block));
        }
    }
    assert.ok(ours.length > 0, 'nincs legjobbak-blokk');
    assert.deepStrictEqual(ours, records);
});

// ugyanabban a sessionben (a felhasználóváltás új sessiont, így új CSRF-tokent adna)
When('a szuperadmin törli a/az {string} eredményét', label => easyAdminPage.deleteRow('Result', ctx.results[eventOf(label).key]));

When('megjegyzi az előnézet mentés-űrlapját', async () => {
    ctx.summaryForm = await adminPage.grabSaveForm();
});

/** POST a böngészőből a saját sessionnel; átirányítást vár, utána az admin oldalon látszik a flash */
const postAndOpen = async (action, body) => {
    const response = await I.executeScript(async ({action, body}) => {
        const r = await fetch(action, {method: 'POST', body: new URLSearchParams(body), redirect: 'manual'});
        return {status: r.status, type: r.type};
    }, {action, body});
    assert.strictEqual(response.type, 'opaqueredirect', `a POST válasza nem átirányítás: ${JSON.stringify(response)}`);
    adminPage.open();
};

When('a böngészőből elküldi a megjegyzett mentés-űrlapot', () => postAndOpen(ctx.summaryForm.action, {_token: ctx.summaryForm.token}));

When('a böngészőből a megjegyzett tokennel, felülírással elküldi az {string} év mentését', token =>
    postAndOpen(adminPage.savePath(yearOfToken(token)), {_token: ctx.summaryForm.token, overwrite: '1'}));

When('a böngészőből hamis tokennel elküldi az {string} év mentését', token =>
    postAndOpen(adminPage.savePath(yearOfToken(token)), {_token: 'hamis', overwrite: '1'}));

When('a böngészőből hamis tokennel elküldi az {string} év törlését', token =>
    postAndOpen(adminPage.deletePath(yearOfToken(token)), {_token: 'hamis'}));

// a válasz státuszát a "a szerver {int} státusszal elutasítja" lépés nézi
const fetchStatus = async (url, method) => {
    ctx.response = await I.executeScript(({url, method}) => fetch(url, method === 'POST'
        ? {method, body: new URLSearchParams({_token: 'x', overwrite: '1'})}
        : {}).then(r => ({status: r.status})), {url, method});
};

When('a böngészőből lekéri a Szezon-összesítők oldalt', () => fetchStatus(adminPage.url, 'GET'));
When('a böngészőből lekéri az {string} év előnézetét', token => fetchStatus(adminPage.previewPath(yearOfToken(token)), 'GET'));
When('a böngészőből közvetlenül elküldi az {string} év mentését', token => fetchStatus(adminPage.savePath(yearOfToken(token)), 'POST'));
When('a böngészőből közvetlenül elküldi az {string} év törlését', token => fetchStatus(adminPage.deletePath(yearOfToken(token)), 'POST'));

When('a böngészőben közvetlenül megnyitja az {string} év előnézetét', token => {
    I.amOnPage(adminPage.previewPath(yearOfToken(token)));
    adminPage.waitForTable();
});

// --- Szezonváltás oldal: link a Szezon-összesítőkre, ha a mentett összesítő hiányzik vagy elavult

Then('a Szezonváltás oldalon van link a Szezon-összesítőkre', () => {
    I.seeElement('#season-reset-summary-link');
    I.click('#season-reset-summary-link');
    adminPage.seeTitle();
});

Then('az {string} ellenőrzés linkje a Szezon-összesítők oldalra visz', key => {
    seasonResetPage.open();
    seasonResetPage.clickCheckLink(key);
    adminPage.seeTitle();
    adminPage.waitForTable();
});

Then('a Szezonváltás oldalon nincs link a Szezon-összesítőkre a tiltásoknál', () => I.dontSeeElement('#season-reset-summary-link'));

module.exports = {yearOfToken};
