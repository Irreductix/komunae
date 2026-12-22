// Audit automatique d'accessibilité d'un site en marche : npm run accessibilite -- http://localhost:8090
// Passe chaque page au crible des règles WCAG 2.1, niveaux A et AA, avec axe-core dans Chrome.
// Il ne trouve qu'une partie des défauts : un parcours au clavier et un essai à 200 % restent à faire à la main.
// Chaque page est jugée une fois ses animations d'entrée finies : au milieu d'un fondu, un texte paraît trop pâle.
// PAGES="nom=/adresse,…" choisit les pages ; CHROME donne le chemin du navigateur ; L la largeur de l'écran ;
// QUI et MDP ouvrent l'espace mairie avant l'audit, pour auditer ses écrans. AVANT est un script joué dans chaque page
// avant l'audit : ouvrir un panneau, poser un réglage d'accessibilité (document.documentElement.classList.add('c-contraste')).
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const base = process.argv[2];
if (!base) { console.log('Donnez l\'adresse du site : npm run accessibilite -- http://localhost:8090'); process.exit(2); }
const moteur = join(racine, 'node_modules/axe-core/axe.min.js');
if (!existsSync(moteur)) { console.log('Il manque axe-core : lancez « npm install » dans le dossier du logiciel.'); process.exit(2); }
const chrome = process.env.CHROME || ['C:/Program Files/Google/Chrome/Application/chrome.exe', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'].find(existsSync);
if (!chrome) { console.log('Chrome est introuvable : donnez son chemin dans la variable CHROME.'); process.exit(2); }
const PAR_DEFAUT = 'accueil=/,actualites=/actualites,mairie=/mairie,conseil=/conseil,vie-pratique=/vie-pratique,recherche=/recherche?q=mairie,mentions=/mentions,accessibilite=/accessibilite,introuvable=/page-qui-n-existe-pas';
const pages = (process.env.PAGES || PAR_DEFAUT).split(',').map(x => [x.slice(0, x.indexOf('=')), x.slice(x.indexOf('=') + 1)]);
const port = +(process.env.PORTC || 9390), largeur = +(process.env.L || 1440);

const profil = mkdtempSync(join(tmpdir(), 'komunae-audit-'));
const navigateur = spawn(chrome, ['--headless=new', `--remote-debugging-port=${port}`, '--user-data-dir=' + profil, '--no-first-run', '--hide-scrollbars', 'about:blank'], { stdio: 'ignore' });
let version;
for (let i = 0; i < 80 && !version; i++) { try { version = await (await fetch(`http://127.0.0.1:${port}/json/version`)).json(); } catch { await new Promise(r => setTimeout(r, 150)); } }
const fil = new WebSocket(version.webSocketDebuggerUrl); await new Promise(r => fil.onopen = r);
let numero = 0; const attentes = new Map(), arrivees = new Map();
fil.onmessage = m => { const d = JSON.parse(m.data); if (d.id) { attentes.get(d.id)?.(d.result ?? d.error); attentes.delete(d.id); } else if (d.method === 'Page.loadEventFired') arrivees.get(d.sessionId)?.(); };
const envoyer = (method, params = {}, sessionId) => new Promise(r => { attentes.set(++numero, r); fil.send(JSON.stringify({ id: numero, method, params, sessionId })); });
const { targetId } = await envoyer('Target.createTarget', { url: 'about:blank' });
const { sessionId } = await envoyer('Target.attachToTarget', { targetId, flatten: true });
const page = (m, p) => envoyer(m, p, sessionId);
await page('Page.enable'); await page('Runtime.enable');
await page('Emulation.setDeviceMetricsOverride', { width: largeur, height: 900, deviceScaleFactor: 1, mobile: largeur < 600 });
const POSEE = 'new Promise(r => setTimeout(r, 400)).then(() => Promise.race([Promise.all(document.getAnimations().map(a => a.finished.catch(() => 0))), new Promise(r => setTimeout(r, 4000))])).then(() => 1)';
const evaluer = async x => (await page('Runtime.evaluate', { expression: x, awaitPromise: true, returnByValue: true })).result?.value;
const aller = async u => { const p = new Promise(r => arrivees.set(sessionId, r)); await page('Page.navigate', { url: base + u }); await Promise.race([p, new Promise(r => setTimeout(r, 10000))]); await evaluer('document.fonts.ready.then(()=>1)'); await evaluer(POSEE); };
if (process.env.MDP) {
  await aller('/gestion');
  const p = new Promise(r => arrivees.set(sessionId, r));
  await evaluer(`document.querySelector('[name=courriel]').value=${JSON.stringify(process.env.QUI)};document.querySelector('[name=mdp]').value=${JSON.stringify(process.env.MDP)};document.querySelector('form').requestSubmit();1`);
  await p;
}
const axe = readFileSync(moteur, 'utf8');
let defauts = 0;
for (const [nom, adresse] of pages) {
  await aller(adresse);
  if (process.env.AVANT) { await evaluer(`(() => { ${process.env.AVANT} })(); 1`); await evaluer(POSEE); }
  await evaluer(axe + ';1');
  const r = await evaluer(`axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] }).then(r => r.violations.map(v => ({ regle: v.id, gravite: v.impact, criteres: v.tags.filter(t => /^wcag\\d{3,}/.test(t)).join(' '), aide: v.help, n: v.nodes.length, ou: v.nodes.slice(0, 3).map(x => x.target.join(' ')) })))`);
  if (!r) { console.log(`${nom} : audit impossible (la page n'a pas répondu)`); defauts++; continue; }
  console.log(`${nom} (${adresse}) : ${r.length ? r.length + ' règle(s) en défaut' : 'rien à signaler'}`);
  for (const x of r) { defauts++; console.log(`  ${x.gravite}, ${x.regle} (${x.criteres}), ${x.n} élément(s), ${x.aide}\n    ${x.ou.join('\n    ')}`); }
}
console.log(`${pages.length} page(s) auditée(s), ${defauts} défaut(s).`);
fil.close(); navigateur.kill();
await new Promise(r => navigateur.once('exit', r));
try { rmSync(profil, { recursive: true, force: true }); } catch {}
process.exit(defauts ? 1 : 0);
