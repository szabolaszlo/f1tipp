const {I} = inject();

// Trófeák oldal (/#/trophies, templates/controller/module/season_trophies.html.twig).
// A kupacella (3. oszlop) a trophy.cupLines makróból: fajtánként egy [data-trophy-line] sor, benne darabonként [data-trophy] képek.
module.exports = {
    open() {
        I.amOnPage('/#/trophies');
        I.waitForElement('#main-component table');
    },

    /** @returns {Promise<string|null>} 'gold' | 'silver' | 'bronze' – a user első kupasorának fajtája */
    async trophyOf(userName) {
        return I.executeScript(name => {
            const row = Array.from(document.querySelectorAll('#main-component tr'))
                .find(tr => Array.from(tr.querySelectorAll('strong')).some(s => s.textContent.trim() === name));
            const line = row && row.querySelector('[data-trophy-line]');
            return line ? line.getAttribute('data-trophy-line') : null;
        }, userName);
    },

    /** @returns {Promise<Array<{name: string, trophies: string[], point: number}>>} a szezon kupatáblázata, sorrendben */
    async seasonTable() {
        return I.executeScript(() => Array.from(document.querySelectorAll('#main-component tbody tr'))
            .filter(tr => tr.querySelectorAll('td').length === 5)
            .map(tr => {
                const cells = tr.querySelectorAll('td');
                return {
                    name: cells[1].textContent.trim(),
                    trophies: Array.from(cells[2].querySelectorAll('[data-trophy-line] [data-trophy]'))
                        .map(img => img.getAttribute('data-trophy')),
                    point: Number(cells[3].textContent.trim()),
                };
            }));
    },

    /**
     * a kupacellák fajtánkénti sorai és összesített hibái (idegen = más fajtájú kép egy fajta sorában,
     * kóbor = soron kívüli kép, üres = kép nélküli sor)
     * @returns {Promise<{rows: Array<{név: string, kupasorok: Array<{fajta: string, db: number}>}>, issues: {idegen: number, kóbor: number, üres: number}}>}
     */
    async cupLines() {
        return I.executeScript(() => {
            const issues = {idegen: 0, kóbor: 0, üres: 0};
            const rows = Array.from(document.querySelectorAll('#main-component tbody tr'))
                .filter(tr => tr.querySelectorAll('td').length === 5)
                .map(tr => {
                    const cell = tr.querySelectorAll('td')[2];
                    const lines = Array.from(cell.querySelectorAll('[data-trophy-line]'));
                    lines.forEach(line => {
                        const imgs = line.querySelectorAll('[data-trophy]');
                        issues.üres += imgs.length === 0 ? 1 : 0;
                        imgs.forEach(img => { issues.idegen += img.getAttribute('data-trophy') !== line.getAttribute('data-trophy-line') ? 1 : 0; });
                    });
                    issues.kóbor += Array.from(cell.querySelectorAll('img')).filter(img => !img.closest('[data-trophy-line]')).length;
                    return {
                        név: tr.querySelectorAll('td')[1].textContent.trim(),
                        kupasorok: lines.map(line => ({fajta: line.getAttribute('data-trophy-line'), db: line.querySelectorAll('[data-trophy]').length})),
                    };
                });
            return {rows, issues};
        });
    },
};
