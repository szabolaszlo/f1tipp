import visibleInterval from './classes/refresh/visibleInterval';

/**
 * Élő frissítés: a nyitott oldal 3 s-onként lekéri az adatcsoportok revízióit (/module/entity_counts; a név a
 * darabszámos időkből maradt), és újratölti azt a .reload-able-module blokkot, amelynek csoportjai
 * (data-module-entities) összesen mást adnak, mint amit a blokk utoljára látott (data-module-count). A revíziók
 * minden létrehozáskor, módosításkor, törléskor és cache-ürítéskor nőnek (src/LiveUpdate/LiveRevisions.php).
 *
 * - A kiinduló data-module-count-ot a szerver rendereli a blokk tartalmával együtt (Twig: liveUpdateCount()), így
 *   a betöltés és az első lekérdezés között történt változás sem vész el (pl. ha a lap rögtön háttérbe kerül).
 *   Ha egy blokknak nincs érvényes kiinduló száma (-1 vagy hiányzik), az első lekérdezés biztosan újratölti.
 * - Az új számot csak sikeres újratöltés után jegyezzük meg: ha a letöltés elbukik (pl. ébredés utáni
 *   hálózati hiba), a következő lekérdezés újra próbálja.
 * - Rejtett lapon nem kérdezünk; láthatóvá váláskor azonnal (lásd visibleInterval).
 */
const INTERVAL_MS = 3000;
const REQUEST_TIMEOUT_MS = 10000;

let countsInFlight = false;

function moduleCount($module, counts) {
    const entities = JSON.parse($module.attr('data-module-entities'));
    return Object.values(entities).reduce((sum, entity) => sum + (counts[entity] || 0), 0);
}

function storedCount($module) {
    const stored = parseInt($module.attr('data-module-count'), 10);
    return Number.isNaN(stored) ? -1 : stored;
}

function reloadModule($module, count) {
    const url = '/module/' + $module.attr('data-module-route');
    const animate = !parseInt($module.attr('data-module-no-animation'), 10);

    $module.attr('data-module-loading', '1');

    const load = done => $.ajax({url, dataType: 'html', timeout: REQUEST_TIMEOUT_MS})
        .done(html => {
            $module.html(html);
            $module.attr('data-module-count', count);
        })
        .always(() => {
            $module.removeAttr('data-module-loading');
            done();
        });

    if (!animate) {
        load(() => {});
        return;
    }
    $module.fadeTo(500, 0.2, () => load(() => $module.fadeTo(900, 1)));
}

function reloadModules() {
    if (countsInFlight) {
        return;
    }
    countsInFlight = true;

    $.ajax({url: '/module/entity_counts', dataType: 'json', timeout: REQUEST_TIMEOUT_MS})
        .done(counts => {
            $('.reload-able-module').each(function () {
                const $module = $(this);
                if ($module.attr('data-module-loading')) {
                    return;
                }
                try {
                    const count = moduleCount($module, counts);
                    if (storedCount($module) !== count) {
                        reloadModule($module, count);
                    }
                } catch (e) {
                }
            });
        })
        .always(() => {
            countsInFlight = false;
        });
}

$(document).ready(function () {
    visibleInterval(reloadModules, INTERVAL_MS);
});
