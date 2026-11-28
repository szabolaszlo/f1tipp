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
     * a kupatábla sorai: {név, kupák, pont}. A kupák a Trófeák oldalhoz hasonlóan darabonként egymás mellett
     * ([data-trophy] képek, darabszám-jelvény nélkül): a darab = az azonos típusú képek száma.
     */
    async trophyRows() {
        return I.executeScript(() => Array.from(document.querySelectorAll('#season-summary [data-block="trophies"] .f1-row')).map(row => {
            const kupák = {};
            row.querySelectorAll('[data-trophy]').forEach(img => {
                const type = img.getAttribute('data-trophy');
                kupák[type] = (kupák[type] || 0) + 1;
            });
            return {
                név: row.querySelector('.f1-name').textContent.trim(),
                kupák,
                jelvény: row.querySelectorAll('.f1-trophy b').length,
                pont: Number(row.querySelector('.f1-num--main').textContent.trim()),
            };
        }));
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
