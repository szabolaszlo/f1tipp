const Helper = require('@codeceptjs/helper');
const {execFileSync} = require('child_process');
const path = require('path');
const {PASSWORD} = require('../data/users');

const REPO_ROOT = path.resolve(__dirname, '../../..');
const CHART_JS_STUB = 'window.Chart = function Chart() { this.destroy = function () {}; this.update = function () {}; }; window.Chart.defaults = {};';
// A headless Chromium nem rejti el a háttérbe került fület (a visibilityState mindig "visible"), és a CDP-ben sincs
// láthatóság-emuláció. Ezért a lap láthatóságát a document visibilityState / hidden getterével emuláljuk, és mi
// küldjük a visibilitychange eseményt – ugyanazt, amit a böngésző fülváltáskor, mobil lezárásakor.
const VISIBILITY_EMULATION = initial => {
    if (window.__e2eVisibility === undefined) {
        Object.defineProperty(document, 'visibilityState', {configurable: true, get: () => window.__e2eVisibility});
        Object.defineProperty(document, 'hidden', {configurable: true, get: () => window.__e2eVisibility === 'hidden'});
    }
    window.__e2eVisibility = initial;
};
const CONSOLE = ['compose', 'exec', '-T', '-u', 'www-data', '-w', '/var/www/f1tipp_sf4', 'php', 'php', 'bin/console'];

/**
 * E2E segédlépések: adatbázis seedelése a Symfony e2e parancsokkal, gyors belépés,
 * külső kérések blokkolása és a böngészőhibák gyűjtése.
 */
class E2eHelper extends Helper {
    constructor(config) {
        super(config);
        this.baseUrl = new URL(config.baseUrl);
        this.problems = [];
    }

    get pw() {
        return this.helpers.Playwright;
    }

    async _before() {
        this.problems = [];
        this.requestLog = [];
        const context = this.pw.browserContext;

        // csak az e2e app hostja érhető el: Google fontok/ikon, gtag, rapidapi stb. tiltva.
        // Kivétel: a CDN-ről töltött Chart.js (pontgrafikon) helyett csonk, hogy ne legyen "Chart is not defined".
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.host === this.baseUrl.host) {
                return route.continue();
            }
            if (url.host === 'cdn.jsdelivr.net' && url.pathname.startsWith('/npm/chart.js')) {
                return route.fulfill({contentType: 'application/javascript', body: CHART_JS_STUB});
            }
            return route.abort();
        });

        const watch = page => {
            // a saját host kérései (útvonal + időpont): az élő frissítés lépései ebből számolnak
            page.on('request', request => {
                const url = new URL(request.url());
                if (url.host === this.baseUrl.host) {
                    this.requestLog.push({path: url.pathname, at: Date.now()});
                }
            });
            page.on('console', msg => {
                if (msg.type() === 'error' && !this._isExpectedNoise(msg.text(), (msg.location() || {}).url)) {
                    this.problems.push(`console.error: ${msg.text()}`);
                }
            });
            page.on('pageerror', err => this.problems.push(`pageerror: ${err.message}`));
            page.on('response', response => {
                const url = new URL(response.url());
                if (url.host === this.baseUrl.host && response.status() >= 500) {
                    this.problems.push(`HTTP ${response.status()}: ${response.url()}`);
                }
            });
        };
        context.pages().forEach(watch);
        context.on('page', watch);
    }

    // "Failed to load resource" zaj, ami nem hiba: a szándékosan blokkolt külső kérések (net::ERR_FAILED),
    // és a vendégként várt 401 az /is_logged-ra (Navigation.vue így dönti el, ki van-e lépve).
    // Minden más 4xx/5xx saját erőforrás hibának számít.
    _isExpectedNoise(text, url) {
        if (text.includes('net::ERR_FAILED') || text.includes('ERR_BLOCKED')) {
            return true;
        }
        if (!text.includes('Failed to load resource') || !url) {
            return false;
        }
        const {host, pathname} = new URL(url);
        return host === this.baseUrl.host
            && pathname === '/is_logged'
            && text.includes('status of 401');
    }

    _console(args) {
        const out = execFileSync('docker', [...CONSOLE, ...args, '--env=e2e'], {
            cwd: REPO_ROOT,
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'ignore'],
            timeout: 120000,
        });
        const lines = out.trim().split('\n');
        return JSON.parse(lines[lines.length - 1]);
    }

    /**
     * Adatbázis nulláról + nevesített szenárió (lásd App\E2e\E2eScenarios).
     * @returns {{serverNow: number, year: number, events: Object<string, {id: number, deadline: number}>, results?: Object<string, number>}}
     */
    async seedScenario(name, opts = {}) {
        const args = ['app:e2e:scenario', name];
        if (opts.deadlineIn) {
            args.push(`--deadline-in=${opts.deadlineIn}`);
        }
        this.lastScenario = this._console(args);
        this.lastScenario.hostNow = Math.floor(Date.now() / 1000);
        return this.lastScenario;
    }

    /**
     * Az adatbázis pillanatképe (app:e2e:counts): táblák sorszáma, felhasználók és pilóták pontjai, események időpontja.
     * @returns {Promise<{tables: Object<string, number>, users: Object, drivers: Object, events: Object<string, string>}>}
     */
    async dbCounts() {
        return this._console(['app:e2e:counts']);
    }

    async resetDb() {
        this._console(['app:e2e:reset']);
    }

    /**
     * A pilóta-VB tároló / fájlos RapidAPI állapota, vagy a RapidAPI-hívások naplója (app:e2e:championship).
     * @returns {Promise<{calls: string[]}>}
     */
    async championshipState(...args) {
        return this._console(['app:e2e:championship', ...args]);
    }

    /**
     * Közvetlen HTTP GET a böngészőn kívül (Node fetch), pl. egy cron-URL. Nem a lap kérése, így a várt 5xx
     * (cron: 503) nem kerül a szerverhibák közé; a hívó a státuszt maga ellenőrzi.
     * @returns {Promise<{status: number, body: string}>}
     */
    async httpGet(path) {
        const response = await fetch(new URL(path, this.baseUrl));
        return {status: response.status, body: await response.text()};
    }

    /**
     * Belépés a /login JSON végponton (a Login UI-t a login_test nyomkodja végig).
     *
     * Felhasználóváltás előtt elnavigálunk a nyitott oldalról: a pollingjai (app.js: /get_online_user,
     * module_reload.js) különben a régi session cookie-val és a régi REMEMBERME cookie-val futhatnak a
     * login alatt. A session-zár miatt ezek a login után futnak le, a migrált (már nem létező) régi session
     * helyett a remember-me visszalépteti a régi usert, és a válasz Set-Cookie-ja felülírja az új belépést.
     * Az about:blank-re navigálás leállítja az oldal JS-ét, és a még úton lévő kérések válaszát eldobatja.
     */
    async loginAs(username) {
        await this.pw.page.goto('about:blank');
        const response = await this.pw.page.request.post(new URL('/login', this.baseUrl).href, {data: {username, password: PASSWORD}});
        if (!response.ok()) {
            throw new Error(`loginAs(${username}) failed: HTTP ${response.status()}`);
        }
        await this.pw.amOnPage('/');
    }

    /**
     * Megvárja, hogy a szerver órája biztosan túllépje az epoch-ot. A host és a konténer órája közti
     * eltérést a seedeléskori serverNow / hostNow párból korrigálja.
     */
    async waitUntilServerTime(epoch, serverNow) {
        const scenario = this.lastScenario || {};
        const skew = (scenario.hostNow !== undefined && scenario.serverNow === serverNow)
            ? scenario.hostNow - serverNow
            : 0;
        const targetHostMs = (epoch + 1 + skew) * 1000;
        const waitMs = targetHostMs - Date.now();
        if (waitMs > 0) {
            await new Promise(resolve => setTimeout(resolve, waitMs));
        }
    }

    /** csak a saját host 5xx válaszai (a validációs hibás űrlap 422-je, és az általa naplózott konzolhiba, rendben van) */
    async seeNoServerErrors() {
        const errors = this.problems.filter(p => p.startsWith('HTTP 5'));
        if (errors.length) {
            throw new Error(`Server errors:\n  ${errors.join('\n  ')}`);
        }
    }

    // --- élő frissítés: láthatóság és kérések

    /** megnyitja az oldalt háttérfülként (pl. középső kattintással nyitott link): a lap rejtettként indul */
    async openInBackground(path) {
        await this.pw.page.addInitScript(VISIBILITY_EMULATION, 'hidden');
        await this.pw.amOnPage(path);
    }

    /** a lap háttérbe kerül (másik fül, lezárt telefon) */
    async sendPageToBackground() {
        await this._setVisibility('hidden');
    }

    /** a lap újra előtérbe kerül */
    async bringPageToFront() {
        await this._setVisibility('visible');
    }

    async _setVisibility(state) {
        await this.pw.page.evaluate(VISIBILITY_EMULATION, state);
        await this.pw.page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        this.visibilityChangedAt = Date.now();
    }

    /** a lap következő kérése erre az útvonalra hálózati hibával elbukik (net::ERR_FAILED; a többi átmegy) */
    async failNextRequestTo(path) {
        await this.pw.page.route(url => new URL(url).pathname === path, route => route.abort(), {times: 1});
    }

    /** a lap minden kérése erre az útvonalra hálózati hibával elbukik, amíg a restoreRequestsTo() fel nem oldja */
    async failRequestsTo(path) {
        this.failedRoutes = this.failedRoutes || {};
        this.failedRoutes[path] = url => new URL(url).pathname === path;
        await this.pw.page.route(this.failedRoutes[path], route => route.abort());
    }

    async restoreRequestsTo(path) {
        await this.pw.page.unroute(this.failedRoutes[path]);
        delete this.failedRoutes[path];
    }

    /**
     * Számolja, hányszor halványul el (fadeTo: inline opacity < 1) a selectorral megadott elem a hívás óta.
     * A fadesOf() adja vissza. A villogást (module_reload.js animáció) így mérjük.
     */
    async watchFades(selector) {
        await this.pw.page.evaluate(sel => {
            const el = document.querySelector(sel);
            window.__e2eFades = window.__e2eFades || {};
            window.__e2eFades[sel] = 0;
            let faded = false;
            new MutationObserver(() => {
                const opacity = el.style.opacity === '' ? 1 : Number(el.style.opacity);
                if (opacity < 1 && !faded) {
                    window.__e2eFades[sel]++;
                }
                faded = opacity < 1;
            }).observe(el, {attributes: true, attributeFilter: ['style']});
        }, selector);
    }

    async fadesOf(selector) {
        return this.pw.page.evaluate(sel => window.__e2eFades[sel], selector);
    }

    /** host-időbélyeg (ms), a requestsTo() / waitForRequestTo() kezdőpontjához */
    async now() {
        return Date.now();
    }

    /** a nyitott lap (és a hozzá tartozó context) kérései erre az útvonalra, a megadott időpont óta */
    async requestsTo(path, since = 0) {
        return this.requestLog.filter(r => r.path === path && r.at >= since).length;
    }

    /** a kérések időpontjai (ms) erre az útvonalra, a megadott időpont óta, időrendben */
    async requestTimesTo(path, since = 0) {
        return this.requestLog.filter(r => r.path === path && r.at >= since).map(r => r.at);
    }

    /** megvárja, hogy legalább `count` kérés menjen erre az útvonalra a megadott időpont óta */
    async waitForRequestCountTo(path, since, count, timeoutMs) {
        const deadline = Date.now() + timeoutMs;
        while (Date.now() < deadline) {
            if (await this.requestsTo(path, since) >= count) {
                return;
            }
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        throw new Error(`${timeoutMs} ms alatt csak ${await this.requestsTo(path, since)} kérés ment ide: ${path} (várt: ${count})`);
    }

    async waitForRequestTo(path, since, timeoutMs) {
        const deadline = Date.now() + timeoutMs;
        while (Date.now() < deadline) {
            if (await this.requestsTo(path, since)) {
                return;
            }
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        throw new Error(`nem ment kérés ide: ${path} ${timeoutMs} ms alatt`);
    }

    /**
     * Az élő frissítés revízióinak törlése a szerveren (mint deploy után a var/cache/prod törlése).
     * A cache:pool:clear nem JSON-t ír ki, ezért nem a _console()-on megy.
     */
    async clearLiveRevisions() {
        execFileSync('docker', [...CONSOLE, 'cache:pool:clear', 'live_revisions.cache', '--env=e2e'], {
            cwd: REPO_ROOT,
            stdio: ['ignore', 'ignore', 'pipe'],
            timeout: 120000,
        });
    }

    /** a nyitott lap élő moduljainak letöltési útvonalai (/module/<data-module-route>) */
    async moduleRoutesOnPage() {
        return this.pw.page.evaluate(() => Array.from(document.querySelectorAll('.reload-able-module'))
            .map(m => '/module/' + m.getAttribute('data-module-route')));
    }

    /** megvárja, hogy mindegyik útvonalra menjen legalább egy kérés a megadott időpont óta */
    async waitForRequestsToEach(paths, since, timeoutMs) {
        const missing = () => paths.filter(path => !this.requestLog.some(r => r.path === path && r.at >= since));
        const deadline = Date.now() + timeoutMs;
        while (missing().length && Date.now() < deadline) {
            await new Promise(resolve => setTimeout(resolve, 100));
        }
        if (missing().length) {
            throw new Error(`nem ment kérés ide ${timeoutMs} ms alatt: ${missing().join(', ')}`);
        }
    }

    async seeNoConsoleErrors() {
        if (this.problems.length) {
            throw new Error(`Browser problems:\n  ${this.problems.join('\n  ')}`);
        }
    }
}

module.exports = E2eHelper;
