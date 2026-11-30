const {I} = inject();

// Oldalsáv pilóta- és konstruktőri VB (assets/js/components/ChampionshipResult.vue, #championship-result).
// A widget lustán tölt (IntersectionObserver), ezért előbb oda kell görgetni.
module.exports = {
    root: '#championship-result',

    show() {
        I.waitForElement(this.root, 10);
        I.scrollTo(this.root);
    },

    /**
     * A két tabella vezetője: pilóta (családnév) és konstruktőr (teljes név), pontszámmal.
     * @returns {Promise<{driver: [string, number], construct: [string, number]}>}
     */
    async leaders(timeout = 10) {
        this.show();
        I.waitForElement(`${this.root} .f1-row`, timeout);
        return I.executeScript(root => {
            const leader = board => {
                const row = board.querySelector('.f1-row');
                const name = row.querySelector('.f1-name');
                const given = name.querySelector('small');
                return [
                    (given ? name.textContent.replace(given.textContent, '') : name.textContent).trim(),
                    Number(row.querySelector('.f1-num--main').textContent.trim()),
                ];
            };
            const boards = Array.from(document.querySelectorAll(`${root} .f1-board`)).filter(b => b.querySelector('.f1-row'));
            return {driver: leader(boards[0]), construct: leader(boards[1])};
        }, this.root);
    },

    /** a "nem elérhető" jelzés szövege (Vue: available === false) */
    async unavailableNote(timeout = 5) {
        this.show();
        const note = `${this.root} .f1-board__note--unavailable`;
        I.waitForElement(note, timeout);
        return (await I.grabTextFrom(note)).trim();
    },
};
