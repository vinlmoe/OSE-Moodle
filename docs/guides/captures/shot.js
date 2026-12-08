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
 * Captures d'écran des guides : lit plan.json et, pour chaque capture de l'étape demandée, se
 * connecte avec le compte indiqué, ouvre la page, attend le texte prévu et enregistre l'image
 * dans docs/guides/images/.
 *
 * node shot.js --base=http://127.0.0.1:8124 --step=base [--ids=/chemin/ose_demo_ids.json]
 *              [--password=Demo-2026!] [--only=nom]
 *
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

'use strict';

const fs = require('fs');
const path = require('path');
const {chromium} = require('playwright');

const args = Object.fromEntries(process.argv.slice(2).map((arg) => {
    const [key, ...value] = arg.replace(/^--/, '').split('=');
    return [key, value.join('=')];
}));
const base = (args.base || 'http://127.0.0.1:8124').replace(/\/$/, '');
const password = args.password || 'Demo-2026!';
const ids = JSON.parse(fs.readFileSync(args.ids || '/var/tmp/osedata/ose_demo_ids.json', 'utf8'));
const plan = JSON.parse(fs.readFileSync(path.join(__dirname, 'plan.json'), 'utf8'));
const out = path.join(__dirname, '..', 'images');

/**
 * Remplace {cmid}, {campaignid}… par les identifiants du site de démonstration.
 *
 * @param {string} url Adresse du plan.
 * @returns {string}
 */
const resolve = (url) => base + url.replace(/\{(\w+)\}/g, (all, key) => {
    if (!(key in ids)) {
        throw new Error('Identifiant inconnu : ' + key);
    }
    return String(ids[key]);
});

(async() => {
    fs.mkdirSync(out, {recursive: true});
    const browser = await chromium.launch();
    const contexts = {};
    const shots = plan.filter((shot) => shot.step === args.step && (!args.only || shot.file === args.only));
    let failed = 0;
    for (const shot of shots) {
        const width = shot.width || 1280;
        const key = shot.user + ':' + width;
        if (!contexts[key]) {
            const context = await browser.newContext({viewport: {width, height: 900}, deviceScaleFactor: 2, locale: 'fr-FR'});
            const login = await context.newPage();
            await login.goto(base + '/login/index.php', {waitUntil: 'networkidle'});
            await login.fill('#username', shot.user);
            await login.fill('#password', password);
            await Promise.all([login.waitForNavigation(), login.click('#loginbtn')]);
            await login.close();
            contexts[key] = context;
        }
        const page = await contexts[key].newPage();
        try {
            await page.goto(resolve(shot.url), {waitUntil: 'networkidle'});
            for (const action of shot.actions || []) {
                if (action.fill) {
                    await page.fill(action.fill, action.value);
                } else if (action.select) {
                    await page.selectOption(action.select, {label: action.value});
                } else if (action.click) {
                    await Promise.all([page.waitForLoadState(), page.click(action.click)]);
                }
            }
            if (shot.wait) {
                await page.getByText(shot.wait, {exact: false}).first().waitFor({timeout: 10000});
            }
            // Pas de pied de page ni de bandeaux : seule la zone utile figure dans le guide.
            await page.addStyleTag({content: '#page-footer, .btn-footer-popover, .footer-popover, #goto-top-link, .activity-header '
                + '{ display: none !important; }'});
            // « hide » : blocs à masquer sur cette capture seulement (un graphique qui écrase la page).
            if (shot.hide) {
                await page.addStyleTag({content: shot.hide + ' { display: none !important; }'});
            }
            // Une page longue est coupée à « maxheight » pixels CSS (1000 par défaut) : le guide montre
            // le haut de l'écran, ce que l'utilisateur voit en arrivant.
            // Boost fait défiler #page et non la fenêtre : on agrandit la fenêtre à la hauteur voulue,
            // puis on découpe la zone à l'écran.
            const target = page.locator(shot.selector || '#page').first();
            let box = await target.boundingBox();
            const height = Math.min(box.height, shot.maxheight || 1000);
            await page.setViewportSize({width, height: Math.ceil(box.y + height + 20)});
            box = await target.boundingBox();
            // JPEG pour les fichiers .jpg : à la résolution double, le texte reste net et l'image
            // pèse quatre fois moins qu'en PNG.
            const jpeg = /\.jpe?g$/i.test(shot.file);
            await page.screenshot({path: path.join(out, shot.file), type: jpeg ? 'jpeg' : 'png',
                quality: jpeg ? 85 : undefined, clip: {x: box.x, y: box.y, width: box.width, height: Math.min(box.height, height)}});
            console.log('✓ ' + shot.file);
        } catch (error) {
            failed++;
            console.log('✗ ' + shot.file + ' : ' + error.message.split('\n')[0]);
        }
        await page.close();
    }
    await browser.close();
    process.exit(failed ? 1 : 0);
})();
