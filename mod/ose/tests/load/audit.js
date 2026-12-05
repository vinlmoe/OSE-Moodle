// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Parcours de charge et de design des pages de mod_ose, sur un site de développement rempli par
 * generate.php ($CFG->perfdebug = 15 pour lire les requêtes et la mémoire au pied de page).
 *
 * Pour chaque rôle, le script se connecte, part de la page d'accueil et de l'administration de
 * l'activité et suit les liens de /mod/ose/ (au plus deux adresses par forme d'adresse, jamais un
 * lien qui porte une clé de session, un téléchargement ou une action). Pour chaque page :
 * - charge : statut, temps serveur, temps total, requêtes SQL, mémoire ;
 * - incohérences : avertissements PHP et messages de débogage, exceptions, erreurs JavaScript,
 *   ressources en échec ;
 * - design, sur un écran de bureau et un téléphone : débordement horizontal (et l'élément qui
 *   déborde), tableau trop large hors d'un conteneur défilant, contrôles plus petits que 24 px,
 *   et règles WCAG 2.1 A/AA d'axe-core sur le contenu de la page.
 *
 * node audit.js --base=http://localhost:8000 --cmid=12 --users=oseload_manager,oseload_agent1
 *     --password=... --axe=/chemin/axe.min.js [--max=120] [--out=rapport]
 *
 * Écrit <out>.json et <out>.md ; sort en 1 si une page est en erreur.
 *
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-console */
const fs = require('fs');
const {chromium} = require('playwright');

const args = Object.fromEntries(process.argv.slice(2).map((arg) => {
    const [key, ...value] = arg.replace(/^--/, '').split('=');
    return [key, value.join('=') || '1'];
}));
const base = (args.base || 'http://localhost:8000').replace(/\/$/, '');
const cmid = args.cmid;
const users = (args.users || 'oseload_manager').split(',');
const max = parseInt(args.max || '120', 10);
const out = args.out || 'audit';
// --axe seul : axe-core installé à côté du script (npm install axe-core) ; --axe=chemin : ce fichier.
const axe = args.axe ? fs.readFileSync(args.axe === '1' ? require.resolve('axe-core/axe.min.js') : args.axe, 'utf8') : null;
const SLOW_MS = parseInt(args.slow || '1000', 10);
const MANY_QUERIES = parseInt(args.queries || '300', 10);
const VIEWPORTS = {desktop: {width: 1366, height: 900}, phone: {width: 390, height: 844}};
const SKIP = /sesskey=|download=|format=(pdf|xlsx|csv)|action=|delete|logout|\.xlsx|\.pdf|pluginfile|template=1|export=1|_xlsx\.php|_pdf\.php/i;
const PERPATTERN = 2;

if (!cmid) {
    console.error('--cmid est obligatoire.');
    process.exit(2);
}

/**
 * Forme d'une adresse : chemin et noms des paramètres.
 *
 * @param {URL} url
 * @return {String}
 */
const pattern = (url) => url.pathname + '?' + [...url.searchParams.keys()].sort().join('&');

/**
 * Mesures et contrôles réalisés dans la page.
 *
 * @return {Object}
 */
const inspect = () => {
    const nav = performance.getEntriesByType('navigation')[0];
    const perf = document.querySelector('.performanceinfo');
    const text = perf ? perf.textContent : '';
    const queries = /DB reads\/writes:\s*(\d+)\/(\d+)/.exec(text);
    const ram = /RAM peak:\s*([\d.,]+\s*\w+)/.exec(text) || /RAM:\s*([\d.,]+\s*\w+)/.exec(text);
    const main = document.querySelector('#region-main') || document.body;
    const width = document.documentElement.clientWidth;

    // Éléments qui dépassent à droite sans être dans un conteneur qui défile.
    const scrolls = (element) => {
        for (let node = element.parentElement; node; node = node.parentElement) {
            const style = getComputedStyle(node);
            if (['auto', 'scroll', 'hidden'].includes(style.overflowX) && node.scrollWidth > node.clientWidth) {
                return true;
            }
        }
        return false;
    };
    const label = (element) => element.tagName.toLowerCase() + (element.id ? '#' + element.id : '')
        + (element.className && typeof element.className === 'string'
            ? '.' + element.className.trim().split(/\s+/).slice(0, 3).join('.') : '');
    const overflowing = [];
    main.querySelectorAll('*').forEach((element) => {
        const box = element.getBoundingClientRect();
        if (box.width > 0 && box.right > width + 1 && !scrolls(element)
            && !overflowing.some((parent) => parent.contains(element))) {
            overflowing.push(element);
        }
    });
    const widetables = [...main.querySelectorAll('table')].filter((table) => table.parentElement
        && table.scrollWidth > table.parentElement.clientWidth + 1 && !scrolls(table)).map(label);
    const tiny = [...main.querySelectorAll('a[href], button, input:not([type=hidden]), select')].filter((element) => {
        const box = element.getBoundingClientRect();
        const inline = element.tagName === 'A' && getComputedStyle(element).display === 'inline';
        return box.width > 0 && !inline && (box.width < 24 || box.height < 24) && element.type !== 'checkbox'
            && element.type !== 'radio';
    }).map(label);
    const debug = [...document.querySelectorAll('.debuggingmessage, .notifytiny, pre.notifytiny')]
        .map((element) => element.textContent.trim().slice(0, 200));
    const body = document.body.innerText;
    const php = (body.match(/(Notice|Warning|Deprecated|Fatal error):\s[^\n]{0,160}/g) || []);
    // Exception : page d'erreur de Moodle, ou celle du mode développeur (« Whoops »).
    const exception = document.querySelector('.errorbox, [data-rel="fatalerror"]') || /^Whoops/.test(document.title)
        || /Error code:|Code d'erreur|Stack trace:/.test(body) ? (document.querySelector('.errormessage, .errorbox')
            || document.body).innerText.slice(0, 300) : '';
    return {
        title: document.title,
        heading: (document.querySelector('#region-main h2, #region-main h1, h1') || {}).textContent || '',
        serverms: nav ? Math.round(nav.responseStart - nav.requestStart) : null,
        loadms: nav ? Math.round(nav.loadEventEnd - nav.startTime) : null,
        reads: queries ? parseInt(queries[1], 10) : null,
        writes: queries ? parseInt(queries[2], 10) : null,
        ram: ram ? ram[1] : '',
        bytes: document.documentElement.outerHTML.length,
        rows: main.querySelectorAll('tr').length,
        overflow: document.documentElement.scrollWidth > width + 1,
        overflowing: overflowing.slice(0, 4).map(label),
        widetables: widetables.slice(0, 4),
        tiny: [...new Set(tiny)].slice(0, 6),
        tinycount: tiny.length,
        debug: debug.slice(0, 5),
        php: php.slice(0, 5),
        exception,
        links: [...document.querySelectorAll('a[href]')].map((a) => a.href),
    };
};

/**
 * Se connecte.
 *
 * @param {Page} page
 * @param {String} username
 */
const login = async(page, username) => {
    await page.goto(base + '/login/index.php');
    await page.fill('#username', username);
    await page.fill('#password', args.password || '');
    await Promise.all([page.waitForNavigation(), page.click('#loginbtn')]);
    if (page.url().includes('/login/')) {
        throw new Error('Connexion refusée pour ' + username);
    }
};

(async() => {
    const browser = await chromium.launch();
    const report = [];
    for (const username of users) {
        const context = await browser.newContext({viewport: VIEWPORTS.desktop});
        const page = await context.newPage();
        const jserrors = [];
        const failed = [];
        page.on('pageerror', (error) => jserrors.push(error.message.slice(0, 200)));
        page.on('console', (message) => {
            if (message.type() === 'error') {
                jserrors.push(message.text().slice(0, 200));
            }
        });
        page.on('response', (response) => {
            if (response.status() >= 400 && !response.url().includes('favicon')) {
                failed.push(response.status() + ' ' + response.url().replace(base, ''));
            }
        });
        await login(page, username);

        // Points d'entrée (from nul) : un refus y est attendu pour un rôle sans droit ; atteint par un lien,
        // il signale un lien proposé à tort.
        const queue = [{address: `${base}/mod/ose/view.php?id=${cmid}`, from: null},
            {address: `${base}/mod/ose/administration.php?id=${cmid}`, from: null}];
        const seen = new Set();
        const patterns = {};
        while (queue.length && seen.size < max) {
            const {address, from} = queue.shift();
            const url = new URL(address);
            url.hash = '';
            const key = url.toString();
            if (seen.has(key)) {
                continue;
            }
            const shape = pattern(url);
            if ((patterns[shape] = (patterns[shape] || 0) + 1) > PERPATTERN) {
                continue;
            }
            seen.add(key);
            jserrors.length = 0;
            failed.length = 0;
            let response;
            const started = Date.now();
            try {
                response = await page.goto(key, {waitUntil: 'load', timeout: 120000});
            } catch (error) {
                if (/Download is starting/.test(error.message)) {
                    // Téléchargement (xlsx, pdf) : pas une page, noté sans être audité.
                    report.push({user: username, url: key.replace(base, ''), status: 200, download: true, from});
                } else {
                    report.push({user: username, url: key.replace(base, ''), status: 0, error: error.message.slice(0, 200), from});
                }
                continue;
            }
            const wall = Date.now() - started;
            if (!page.url().startsWith(base + '/mod/ose/')) {
                // Redirection hors du module (connexion, accès refusé) : notée sans être auditée.
                report.push({user: username, url: key.replace(base, ''), status: response ? response.status() : 0,
                    redirected: page.url().replace(base, ''), from});
                continue;
            }
            const result = await page.evaluate(inspect);
            const entry = {user: username, url: key.replace(base, ''), final: page.url().replace(base, ''),
                status: response ? response.status() : 0, wallms: wall, ...result, jserrors: [...jserrors],
                failed: [...failed], design: {}, from};
            delete entry.links;
            // Accès refusé à un point d'entrée : attendu pour ce rôle, la page n'est pas auditée.
            if (from === null && (entry.status === 403 || /permission|requireloginerror/i.test(entry.exception || ''))) {
                report.push({user: username, url: entry.url, status: entry.status, expected: true});
                continue;
            }

            if (axe) {
                await page.addScriptTag({content: axe});
                const violations = await page.evaluate(async() => {
                    // eslint-disable-next-line no-undef
                    const scope = document.querySelector('#region-main') ? '#region-main' : 'body';
                    const results = await axe.run(scope, {runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']});
                    return results.violations.map((violation) => ({id: violation.id, impact: violation.impact,
                        count: violation.nodes.length, target: violation.nodes[0].target.join(' ').slice(0, 120)}));
                });
                entry.design.axe = violations;
            }
            await page.setViewportSize(VIEWPORTS.phone);
            const phone = await page.evaluate(inspect);
            entry.design.phone = {overflow: phone.overflow, overflowing: phone.overflowing, widetables: phone.widetables,
                tinycount: phone.tinycount, tiny: phone.tiny};
            await page.setViewportSize(VIEWPORTS.desktop);
            report.push(entry);
            process.stdout.write(`${username} ${entry.status} ${String(entry.serverms).padStart(5)} ms `
                + `${String(entry.reads).padStart(4)} req ${entry.url}\n`);

            for (const link of result.links) {
                let next;
                try {
                    next = new URL(link);
                } catch (error) {
                    continue;
                }
                if (next.origin + '/' === new URL(base).origin + '/' && next.pathname.startsWith('/mod/ose/')
                    && !SKIP.test(link) && (next.searchParams.get('id') === String(cmid) || next.pathname.endsWith('/index.php'))) {
                    next.hash = '';
                    queue.push({address: next.toString(), from: entry.url});
                }
            }
        }
        await context.close();
    }
    await browser.close();

    // Rapport.
    const problems = (entry) => {
        const list = [];
        if (entry.expected) {
            return ['accès refusé (attendu pour ce rôle)'];
        }
        if (entry.download) {
            return ['téléchargement'];
        }
        if (entry.error || entry.status >= 400 || entry.exception) {
            list.push('ERREUR ' + (entry.error || entry.exception || entry.status).toString().replace(/\s+/g, ' ').slice(0, 120)
                + (entry.from ? ` (lien depuis ${entry.from})` : ''));
        }
        if (entry.serverms > SLOW_MS) {
            list.push(`lente (${entry.serverms} ms)`);
        }
        if (entry.reads > MANY_QUERIES) {
            list.push(`${entry.reads} requêtes`);
        }
        (entry.php || []).concat(entry.debug || []).forEach((text) => list.push('PHP ' + text.replace(/\s+/g, ' ').slice(0, 120)));
        (entry.jserrors || []).forEach((text) => list.push('JS ' + text));
        (entry.failed || []).forEach((text) => list.push('ressource ' + text));
        if (entry.overflow) {
            list.push('déborde (bureau) : ' + entry.overflowing.join(', '));
        }
        if (entry.design && entry.design.phone && entry.design.phone.overflow) {
            list.push('déborde (téléphone) : ' + entry.design.phone.overflowing.join(', '));
        }
        (entry.widetables || []).forEach((table) => list.push('tableau trop large : ' + table));
        ((entry.design && entry.design.axe) || []).forEach((v) => list.push(`a11y ${v.id} (${v.impact}, ${v.count}) ${v.target}`));
        if (entry.design && entry.design.phone && entry.design.phone.tinycount) {
            list.push(`${entry.design.phone.tinycount} cible(s) < 24 px (téléphone) : ${entry.design.phone.tiny.join(', ')}`);
        }
        return list;
    };
    fs.writeFileSync(out + '.json', JSON.stringify(report, null, 1));
    const lines = ['| Rôle | Page | Statut | Serveur (ms) | Requêtes | Mémoire | Lignes | Remarques |', '|---|---|---|---|---|---|---|---|'];
    report.forEach((entry) => {
        lines.push(`| ${entry.user} | \`${entry.url}\` | ${entry.status}${entry.redirected ? ' → ' + entry.redirected : ''} | `
            + `${entry.serverms ?? ''} | ${entry.reads ?? ''} | ${entry.ram || ''} | ${entry.rows ?? ''} | `
            + `${problems(entry).join('<br>').replace(/\|/g, '\\|')} |`);
    });
    fs.writeFileSync(out + '.md', lines.join('\n') + '\n');
    const errors = report.filter((entry) => !entry.expected && (entry.error || entry.status >= 400 || entry.exception
        || (entry.php || []).length || (entry.debug || []).length));
    console.log(`\n${report.length} pages, ${errors.length} en erreur ; rapport : ${out}.md`);
    process.exit(errors.length ? 1 : 0);
})();
