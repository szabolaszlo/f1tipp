const assert = require('assert');
const {ctx, TROPHIES, list, rowsOf, seed, yearOf} = require('./context');

// Szezon-összesítők: az Eredmények oldal évei (mentett és élő összesítő) és az admin "Szezon-összesítők" oldala.
// Az évek a feature-ben a tavalyi (élő) évhez képest: "Y", "Y-2" (src/E2e/E2eScenarios.php: season-archives).
const {I, seasonSummaryPage, sidebarPage} = inject();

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

Then('az összesítő kupatáblája:', async table => {
    const expected = rowsOf(table).map(r => ({név: r['név'], kupák: trophyCounts(r['kupák']), pont: Number(r['pont'])}));
    assert.deepStrictEqual(await seasonSummaryPage.trophyRows(), expected);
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

Then('az Eredmények oldal évfülei: {string}', async tokens => {
    assert.deepStrictEqual(await seasonSummaryPage.tabs(), list(tokens).map(t => String(yearOfToken(t))));
});

Then('az Eredmények oldal évfülei között nincs: {string}', async token => {
    assert.ok(!(await seasonSummaryPage.tabs()).includes(String(yearOfToken(token))));
});

Then('a kiválasztott évfül: {string}', async token => {
    assert.deepStrictEqual(await seasonSummaryPage.selectedTab(), [String(yearOfToken(token))]);
});

When('a böngészőből lekéri a/az {string} év összesítőjét', async token => {
    ctx.response = await I.executeScript(url => fetch(url).then(r => ({status: r.status})), `/module/season/${yearOfToken(token)}`);
});

Then('az oldalon nem látszik: {string}', text => I.dontSeeElement(locate('#main-component').withText(text)));

// Results.vue hibapanelje (general.errorOnComponentLoad)
Then('nem látszik a betöltési hibapanel', () => I.dontSee('Hiba történt a betöltésekor', '#main-component'));

module.exports = {yearOfToken};
