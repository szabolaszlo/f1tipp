const assert = require('assert');
const {ctx} = require('./context');

// Oldalsáv pilóta-VB (ResultsOfChampionshipController, App\Championship): a widget csak a tárolóból olvas, a
// RapidAPI-t csak a cron hívja. A tároló és a fájlos RapidAPI állapota: app:e2e:championship (src/E2e/E2eChampionship.php);
// minden seed az alapállást írja a tárolóba (Verstappen 300, McLaren 500), az API elérhetetlen, a hívásnapló üres.
const {I, championshipPage} = inject();

const CRON = '/cron/championship_result_cache_warmer';

Given('a pilóta-VB tároló üres', () => I.championshipState('store', 'empty'));
Given('csak a régi cache-ben van pilóta-VB állás', () => I.championshipState('store', 'legacy'));

Given('a RapidAPI új állást ad', () => I.championshipState('api', 'ok'));
Given('a RapidAPI még csak a tavalyi állást adja', () => I.championshipState('api', 'preseason'));
Given('a RapidAPI elérhetetlen', () => I.championshipState('api', 'down'));
Given('a RapidAPI hibás választ ad', () => I.championshipState('api', 'garbage'));
Given('a RapidAPI lista nélküli választ ad', () => I.championshipState('api', 'no-response'));
Given('a RapidAPI csak a pilóták állását adja', () => I.championshipState('api', 'drivers-only'));
Given('a RapidAPI kvótahibát ad', () => I.championshipState('api', 'quota'));
Given('a RapidAPI üres konstruktőri tabellát ad', () => I.championshipState('api', 'empty-teams'));
Given('a pilóta-VB tároló nem írható', () => I.championshipState('store', 'readonly'));

// élesben a Nethely cronja hívja 15 percenként; itt a böngészőn kívülről (a várt 503 így nem böngészős szerverhiba)
When('lefut a pilóta-VB cron', async () => {
    ctx.cron = await I.httpGet(CRON);
});

Then('a cron válasza {int}', status => assert.strictEqual(ctx.cron.status, status, `cron: ${ctx.cron.body}`));

Then('a pilóta-VB élén {string} áll {int} ponttal', async (name, points) => {
    assert.deepStrictEqual((await championshipPage.leaders()).driver, [name, points]);
});

Then('a konstruktőri VB élén {string} áll {int} ponttal', async (name, points) => {
    assert.deepStrictEqual((await championshipPage.leaders()).construct, [name, points]);
});

Then('a pilóta-VB helyén ez áll: {string}', async text => {
    assert.strictEqual(await championshipPage.unavailableNote(), text);
});

// a lap betöltésekor jelzőt teszünk a window-ra: ha az oldal közben újratöltődne, eltűnne
When('megjegyzi, hogy a lap nem töltődik újra', () => I.executeScript(() => { window.__e2eNoReload = true; }));

// a widget 60 s-onként kérdez (ChampionshipResult.vue: REFRESH_INTERVAL_MS); a cron után a következő lekérdezésig várunk
Then('újratöltés nélkül megjelenik a pilóta-VB, élén {string} {int} ponttal', async (name, points) => {
    I.waitForElement(`${championshipPage.root} .f1-row`, 75);
    assert.deepStrictEqual((await championshipPage.leaders()).driver, [name, points]);
    assert.strictEqual(await I.executeScript(() => window.__e2eNoReload === true), true, 'a lap közben újratöltődött');
});

Then('nem volt RapidAPI-hívás', async () => {
    assert.deepStrictEqual((await I.championshipState('calls')).calls, []);
});

Then('{int} RapidAPI-hívás volt', async count => {
    const {calls} = await I.championshipState('calls');
    assert.strictEqual(calls.length, count, `hívások: ${calls.join(', ')}`);
});
