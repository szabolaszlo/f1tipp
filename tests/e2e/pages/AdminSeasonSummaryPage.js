const {I} = inject();

// Admin "Karbantartás / Szezon-összesítők" oldal (src/Controller/Admin/SeasonSummaryController.php,
// templates/admin/season_summary.html.twig): évenként egy sor (tr[data-year]) az állapottal ([data-status]),
// a figyelmeztetéssel ([data-warning]) és a gombokkal ([data-action="generate|delete"]).
// Az előnézet (templates/admin/season_summary_preview.html.twig) a front összesítőjét és a mentés-űrlapot mutatja.
const URL = '/admin?routeName=season_summary';
const TABLE = '#season-summaries';

module.exports = {
    url: URL,
    previewPath: year => `/admin/maintenance/season_summary/${year}/preview`,
    savePath: year => `/admin/maintenance/season_summary/${year}/save`,
    deletePath: year => `/admin/maintenance/season_summary/${year}/delete`,

    open() {
        I.amOnPage(URL);
        this.waitForTable();
    },

    waitForTable() {
        I.waitForElement(TABLE, 10);
    },

    maintenanceMenuItem() {
        return locate('#main-menu a').withText('Szezon-összesítők');
    },

    openMaintenanceMenu() {
        I.click(locate('#main-menu a.submenu-toggle').withText('Karbantartás'));
    },

    seeTitle() {
        I.waitForElement(locate('.content-header-title h1').withText('Szezon-összesítők'), 10);
    },

    row(year) {
        return `${TABLE} tr[data-year="${year}"]`;
    },

    async years() {
        this.waitForTable();
        return I.executeScript(table => Array.from(document.querySelectorAll(`${table} tr[data-year]`))
            .map(tr => tr.getAttribute('data-year')), TABLE);
    },

    async status(year) {
        I.waitForElement(this.row(year), 10);
        return I.executeScript(row => document.querySelector(`${row} [data-status]`).textContent.replace(/\s+/g, ' ').trim(), this.row(year));
    },

    async warning(year) {
        I.waitForElement(this.row(year), 10);
        return I.executeScript(row => {
            const el = document.querySelector(`${row} [data-warning]`);
            return el ? el.textContent.replace(/\s+/g, ' ').trim() : '';
        }, this.row(year));
    },

    async actions(year) {
        I.waitForElement(this.row(year), 10);
        return I.executeScript(row => Array.from(document.querySelectorAll(`${row} [data-action]`))
            .map(el => el.textContent.replace(/\s+/g, ' ').trim()), this.row(year));
    },

    /** a sor "Generálás"/"Újragenerálás" gombja: az előnézet */
    openPreview(year) {
        I.click(`${this.row(year)} [data-action="generate"]`);
        this.waitForPreview();
    },

    waitForPreview() {
        I.waitForElement('#season-summary-save-form', 10);
    },

    checkOverwrite() {
        I.checkOption('#season-summary-overwrite');
    },

    save() {
        I.click('#season-summary-save');
        this.waitForTable();
    },

    delete(year) {
        I.amAcceptingPopups();
        I.click(`${this.row(year)} [data-action="delete"]`);
        this.waitForTable();
    },

    /** az előnézet mentés-űrlapja: {action, token} */
    async grabSaveForm() {
        return I.executeScript(() => {
            const form = document.querySelector('#season-summary-save-form');
            return {action: form.getAttribute('action'), token: form.querySelector('input[name="_token"]').value};
        });
    },
};
