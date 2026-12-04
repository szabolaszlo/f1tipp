const {I} = inject();

// Szezon-összesítő az Eredmények oldalon (templates/season_summary/_summary.html.twig, /module/season/{év}):
// #season-summary[data-year] alatt [data-block] blokkok (main, alternative, trophies, best-qualify, best-race,
// best-weekend), soronként .f1-row (.f1-pos, .f1-name, .f1-num--main pont, .f1-num--dim lemaradás, .f1-trophy kupák).
// Az évfülek a #main-component gombjai (Results.vue, /api/seasons).
module.exports = {
    tabSelector: '#main-component .f1-season-tabs button',

    waitForYear(year) {
        I.waitForElement(`#main-component #season-summary[data-year="${year}"]`, 15);
    },

    /** a blokkok data-block értékei a megjelenés sorrendjében */
    async blocks(year) {
        this.waitForYear(year);
        return I.executeScript(year => Array.from(document.querySelectorAll(`#season-summary[data-year="${year}"] [data-block]`))
            .map(el => el.getAttribute('data-block')), year);
    },

    /** pontverseny-blokk sorai: {hely, név, pont, lemaradás, kupák: {gold: 2, ...}} */
    async standingRows(block) {
        return I.executeScript(block => Array.from(document.querySelectorAll(`#season-summary [data-block="${block}"] .f1-row`)).map(row => ({
            hely: Number(row.querySelector('.f1-pos').textContent.trim()),
            név: row.querySelector('.f1-name').textContent.trim(),
            pont: Number(row.querySelector('.f1-num--main').textContent.trim()),
            lemaradás: row.querySelector('.f1-num--dim').textContent.trim().replace(/\s+/g, ' '),
            kupák: Object.fromEntries(Array.from(row.querySelectorAll('.f1-trophy')).map(t => [
                (t.className.match(/f1-trophy--(gold|silver|bronze)/) || [])[1],
                Number((t.querySelector('b') || {textContent: '1'}).textContent.trim()),
            ])),
        })), block);
    },

    /**
     * a kupatábla sorai: {név, kupasorok, jelvény, pont}. A kupák fajtánként külön sorban ([data-trophy-line]),
     * darabonként ([data-trophy] képek, darabszám-jelvény nélkül): kupasorok = [{fajta, db}] a megjelenés sorrendjében.
     */
    async trophyRows() {
        return I.executeScript(() => Array.from(document.querySelectorAll('#season-summary [data-block="trophies"] .f1-row')).map(row => ({
            név: row.querySelector('.f1-name').textContent.trim(),
            kupasorok: Array.from(row.querySelectorAll('[data-trophy-line]')).map(line => ({
                fajta: line.getAttribute('data-trophy-line'),
                db: line.querySelectorAll('[data-trophy]').length,
            })),
            jelvény: row.querySelectorAll('.f1-trophy b').length,
            pont: Number(row.querySelector('.f1-num--main').textContent.trim()),
        })));
    },

    /**
     * a kupatábla celláinak hibái összesítve: idegen = más fajtájú kép egy fajta sorában, kóbor = soron kívüli kép,
     * üres = kép nélküli sor
     */
    async cupLineIssues() {
        return I.executeScript(() => {
            const issues = {idegen: 0, kóbor: 0, üres: 0};
            document.querySelectorAll('#season-summary [data-block="trophies"] .f1-row').forEach(row => {
                row.querySelectorAll('[data-trophy-line]').forEach(line => {
                    const imgs = line.querySelectorAll('[data-trophy]');
                    issues.üres += imgs.length === 0 ? 1 : 0;
                    imgs.forEach(img => { issues.idegen += img.getAttribute('data-trophy') !== line.getAttribute('data-trophy-line') ? 1 : 0; });
                });
                row.querySelectorAll('[data-trophy]').forEach(img => { issues.kóbor += img.closest('[data-trophy-line]') ? 0 : 1; });
            });
            return issues;
        });
    },

    /**
     * a megadott user kupacellájának geometriája: sorok száma, a megadott fajta sorában a képek eltérő függőleges
     * helyeinek száma (>1 = tördel), és hogy a sor a cellán belül marad-e
     */
    async cupLineLayout(name, type) {
        return I.executeScript(([name, type]) => {
            const row = Array.from(document.querySelectorAll('#season-summary [data-block="trophies"] .f1-row'))
                .find(r => r.querySelector('.f1-name').textContent.trim() === name);
            if (!row) {
                return null;
            }
            const line = row.querySelector(`[data-trophy-line="${type}"]`);
            const cell = line && line.closest('.f1-cuprow__cups');
            return {
                sorok: row.querySelectorAll('[data-trophy-line]').length,
                magasságok: line ? new Set(Array.from(line.querySelectorAll('[data-trophy]')).map(img => Math.round(img.getBoundingClientRect().top))).size : 0,
                cellánBelül: !!line && line.getBoundingClientRect().right <= cell.getBoundingClientRect().right + 0.5,
            };
        }, [name, type]);
    },

    /** van-e vízszintes görgetés az oldalon */
    async hasHorizontalScroll() {
        return I.executeScript(() => document.documentElement.scrollWidth > window.innerWidth);
    },

    /** egy legjobbak-blokk sorai: [nevek, pont] */
    async bestRows(block) {
        return I.executeScript(block => Array.from(document.querySelectorAll(`#season-summary [data-block="${block}"] .f1-row`)).map(row => [
            row.querySelector('.f1-name').textContent.trim(),
            Number(row.querySelector('.f1-num--main').textContent.trim()),
        ]), block);
    },

    /** az évfülek felirata, sorrendben (megvárja, hogy betöltődjenek) */
    async tabs() {
        I.waitForElement(this.tabSelector, 15);
        return I.executeScript(selector => Array.from(document.querySelectorAll(selector)).map(b => b.textContent.trim()), this.tabSelector);
    },

    async selectedTab() {
        I.waitForElement(`${this.tabSelector}[aria-pressed="true"]`, 15);
        return I.executeScript(selector => Array.from(document.querySelectorAll(`${selector}[aria-pressed="true"]`))
            .map(b => b.textContent.trim()), this.tabSelector);
    },

    selectYear(year) {
        I.waitForElement(locate(this.tabSelector).withText(String(year)), 15);
        I.click(locate(this.tabSelector).withText(String(year)));
    },

    /** az élő összesítő alatti hétvégi táblák száma (a /module/results tartalma) */
    async weekendCount() {
        return I.executeScript(() => document.querySelectorAll('#main-component #results .f1-weekend').length);
    },
};
