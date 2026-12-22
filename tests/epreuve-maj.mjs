// Épreuve des mises à jour signées : node tests/epreuve-maj.mjs
// Travaille sur une copie du logiciel dans un dossier temporaire : ce dossier-ci n'est jamais modifié.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { createSign, createHash, createPublicKey } from 'node:crypto';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readFileSync, readdirSync, writeFileSync, cpSync, utimesSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const T = mkdtempSync(join(tmpdir(), 'komunae-maj-'));
const P = +(process.env.PORT || 8097), PD = P + 1, B = `http://127.0.0.1:${P}`, DEPOT = `http://127.0.0.1:${PD}`;
let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };

// Le site installé, et la future version : deux copies du logiciel
const copier = (vers, version) => {
  for (const d of ['app', 'assets', 'modules', 'themes']) cpSync(join(racine, d), join(vers, d), { recursive: true });
  for (const f of ['index.php', '.htaccess', 'tests/paquet.php', 'tests/publier.php', 'donnees/.htaccess']) { mkdirSync(dirname(join(vers, f)), { recursive: true }); cpSync(join(racine, f), join(vers, f)); }
  if (version) writeFileSync(join(vers, 'app/noyau.php'), readFileSync(join(vers, 'app/noyau.php'), 'utf8').replace(/const VERSION = '[\d.]+';/, `const VERSION = '${version}';`));
};
const site = join(T, 'site'), depot = join(T, 'depot'), cles = join(T, 'cles'), donnees = join(T, 'donnees');
copier(site); writeFileSync(join(site, 'app/vieux.php'), '<?php // fichier que la nouvelle version n\'a plus');
writeFileSync(join(site, 'modules/air/vieux.css'), '/* fichier que la nouvelle version de ce module n\'a plus */');
mkdirSync(join(site, 'modules/venu-d-ailleurs')); writeFileSync(join(site, 'modules/venu-d-ailleurs/module.php'), "<?php\nreturn ['nom' => 'Venu d\\'ailleurs', 'resume' => 'Un module que l\\'archive du logiciel ne contient pas.'];");
mkdirSync(join(site, 'vitrine')); writeFileSync(join(site, 'vitrine/pages.txt'), 'les pages de l\'équipe');
mkdirSync(depot); mkdirSync(donnees);
const lancer = (dossier, ...args) => spawnSync(php, args, { cwd: dossier, encoding: 'utf8' });
lancer(site, 'tests/publier.php', 'cle', cles);
const prive = readFileSync(join(cles, 'komunae-prive.pem'));
lancer(site, 'tests/publier.php', 'cle', cles);
verifier('une clé existante n\'est jamais écrasée', readFileSync(join(cles, 'komunae-prive.pem')).equals(prive));
const source = readFileSync(join(racine, 'app/maj.php'), 'utf8'), pem = source.match(/const MAJ_CLE = <<<'PEM'\n([\s\S]+?)\nPEM;/)?.[1] ?? '';
let publique = null; try { publique = createPublicKey(pem); } catch { /* clé absente ou illisible */ }
verifier('clé publique de l\'équipe : lisible, 3072 bits au moins', publique?.asymmetricKeyType === 'rsa' && publique.asymmetricKeyDetails.modulusLength >= 3072);
verifier('annonce des versions en https', /const MAJ_ADRESSE = 'https:\/\/[^']+\/version\.json';/.test(source));
const publierVersion = version => {      // fabrique l'archive d'une version et rend son annonce signée
  const source = join(T, 'source-' + version); copier(source, version);
  lancer(source, 'tests/paquet.php', join(depot, `komunae-${version}.zip`));
  return annonce(version, `komunae-${version}.zip`);
};
const annonce = (version, fichier, cle = prive) => {
  const sha256 = createHash('sha256').update(readFileSync(join(depot, fichier))).digest('hex'), archive = `${DEPOT}/${fichier}`;
  return { version, archive, sha256, signature: createSign('RSA-SHA256').update(`komunae\n${version}\n${sha256}\n${archive}`).sign(cle, 'base64'), notes: 'Corrections et nouveautés.' };
};
const bonne = publierVersion('9.9.9'), suivante = publierVersion('9.9.10');
lancer(T, '-r', `$z = new ZipArchive(); $z->open('depot/piege.zip', ZipArchive::CREATE); $z->addFromString('index.php', '<?php'); $z->addFromString('app/noyau.php', "<?php const VERSION = '9.9.9';"); $z->addFromString('../pirate.php', '<?php'); $z->addFromString('donnees/pirate.php', '<?php'); $z->close();`);
writeFileSync(join(depot, 'komunae-0.0.1.zip'), readFileSync(join(depot, 'komunae-9.9.9.zip')));
// deux archives bien signées mais fautives : l'une n'a presque rien, l'autre glisse un programme parmi les fichiers servis tels quels
lancer(T, '-r', `$z = new ZipArchive(); $z->open('depot/tronquee.zip', ZipArchive::CREATE); $z->addFromString('index.php', '<?php'); $z->addFromString('app/noyau.php', "<?php const VERSION = '9.9.9';"); $z->close(); copy('depot/komunae-9.9.9.zip', 'depot/programme.zip'); $z = new ZipArchive(); $z->open('depot/programme.zip'); $z->addFromString('assets/pirate.php', '<?php echo 1;'); $z->close();`);
lancer(cles, join(site, 'tests/publier.php'), 'cle', join(T, 'autre'));
const annonces = {
  bonne, suivante,
  'non-signee': { ...bonne, version: '9.9.8' },                                             // annonce retouchée après signature
  'autre-cle': annonce('9.9.9', 'komunae-9.9.9.zip', readFileSync(join(T, 'autre/komunae-prive.pem'))),   // signée, mais pas par l'équipe
  piege: annonce('9.9.9', 'piege.zip'),                                                      // bien signée, mais l'archive veut écrire ailleurs
  tronquee: annonce('9.9.9', 'tronquee.zip'),
  programme: annonce('9.9.9', 'programme.zip'),
  ancienne: annonce('0.0.1', 'komunae-0.0.1.zip'),
};
let mode = 'ancienne', abime = false;      // rien de neuf au départ : la vérification automatique de la première visite ne doit rien installer
const serveurDepot = createServer((q, r) => {
  if (q.url === '/version.json') return r.end(JSON.stringify(annonces[mode]));
  const f = join(depot, q.url.slice(1));
  if (!/^\/[\w.-]+\.zip$/.test(q.url) || !existsSync(f)) { r.statusCode = 404; return r.end(); }
  const b = readFileSync(f); if (abime) b[b.length - 30] ^= 1;      // un octet changé en route
  r.end(b);
}).listen(PD, '127.0.0.1');
const serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: site, env: { ...process.env, KOMUNAE_DONNEES: donnees, KOMUNAE_MAJ: `${DEPOT}/version.json`, KOMUNAE_MAJ_CLE: join(cles, 'komunae-public.pem') }, stdio: ['ignore', 'ignore', 'pipe'] });
let journal = ''; serveur.stderr.on('data', d => journal += d);

const biscuits = {};
const demander = async (c, o = {}) => { const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { cookie: Object.entries(biscuits).map(x => x.join('=')).join('; ') } }); for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); biscuits[k] = v; } return { code: r.status, texte: await r.text() }; };
const poster = async (c, champs, page = c) => { const f = new FormData(); f.set('jeton', (await demander(page)).texte.match(/name="jeton" value="(\w+)"/)?.[1]); for (const [k, v] of Object.entries(champs)) f.set(k, v); return demander(c, { method: 'POST', body: f }); };
const reglages = async () => (await demander('/gestion/reglages')).texte.replace(/&#039;/g, "'");
const version = () => readFileSync(join(site, 'app/noyau.php'), 'utf8').match(/const VERSION = '([\d.]+)';/)[1];
const essai = async (m, faire) => { mode = m; await poster('/gestion/reglages', { faire }); return reglages(); };

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  let r = await poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }, '/?commune=57057'); verifier('site installé', r.code === 303, r.code);
  await poster('/gestion/mode', { faire: 'avance' }, '/gestion');
  const depart = version();
  let t = await reglages(); verifier('réglages : version en place et mises à jour proposées', t.includes(`version ${depart}`) && t.includes('Vérifier maintenant'));

  t = await essai('non-signee', 'maj-voir'); verifier('annonce retouchée refusée', t.includes('pas signée par') && !t.includes('est disponible'));
  t = await essai('autre-cle', 'maj-voir'); verifier('annonce signée par une autre clé refusée', t.includes('pas signée par') && !t.includes('est disponible'));
  t = await essai('ancienne', 'maj-voir'); verifier('version plus ancienne ignorée', t.includes('le site est à jour') && !t.includes('est disponible'));
  t = await essai('piege', 'maj-voir'); verifier('annonce signée acceptée', t.includes('La version 9.9.9 est disponible'));
  r = await poster('/gestion/reglages', { faire: 'maj-installer' }); r = await demander('/gestion/reglages');
  verifier('archive qui écrit hors du logiciel refusée', version() === depart && !existsSync(join(T, 'pirate.php')) && !existsSync(join(site, '..', 'pirate.php')) && !existsSync(join(site, 'donnees/pirate.php')) && !existsSync(join(donnees, 'pirate.php')), version());
  const coeur = () => readdirSync(join(site, 'app')).filter(f => f.endsWith('.php')).length, plein = coeur();
  await essai('tronquee', 'maj-voir'); await poster('/gestion/reglages', { faire: 'maj-installer' });
  verifier('archive signée mais incomplète refusée : aucun fichier du cœur n\'est effacé', version() === depart && coeur() === plein && plein > 40, `${plein} puis ${coeur()}`);
  await essai('programme', 'maj-voir'); await poster('/gestion/reglages', { faire: 'maj-installer' });
  verifier('archive qui glisse un programme parmi les fichiers servis refusée', version() === depart && !existsSync(join(site, 'assets/pirate.php')), version());
  t = await essai('bonne', 'maj-voir'); abime = true;
  await poster('/gestion/reglages', { faire: 'maj-installer' }); verifier('archive modifiée en route refusée', version() === depart, version());
  abime = false;
  r = await poster('/gestion/reglages', { faire: 'maj-installer' }); verifier('installation de la version signée', r.code === 303 && version() === '9.9.9', version());
  t = await reglages(); verifier('le site tourne sur la nouvelle version, session gardée', t.includes('version 9.9.9') && t.includes('Vérifier maintenant'));
  verifier('ancienne version gardée dans donnees', existsSync(join(donnees, `avant-maj-${depart}/app/noyau.php`)) && existsSync(join(donnees, `avant-maj-${depart}/index.php`)));
  verifier('fichier disparu de la nouvelle version retiré', !existsSync(join(site, 'app/vieux.php')));
  verifier('dans le dossier d\'un module fourni aussi', !existsSync(join(site, 'modules/air/vieux.css')) && existsSync(join(site, 'modules/air/module.php')) && existsSync(join(site, 'themes/portail/style.css')));
  verifier('un module venu d\'ailleurs n\'est pas touché', existsSync(join(site, 'modules/venu-d-ailleurs/module.php')));
  verifier('le dossier vitrine, qui n\'est pas au logiciel, n\'est pas touché', readdirSync(join(site, 'vitrine')).join() === 'pages.txt' && readFileSync(join(site, 'vitrine/pages.txt'), 'utf8') === 'les pages de l\'équipe');
  verifier('aucun reste de l\'installation', !existsSync(join(donnees, 'maj.verrou')) && !existsSync(join(donnees, 'maj-9.9.9.zip')) && !existsSync(join(site, 'index.php.maj')));
  r = await demander('/'); verifier('le site public répond', r.code === 200 && r.texte.includes('Béchy'));
  r = await demander('/gestion/securite'); verifier('la mise à jour est au journal', r.texte.includes('Mise à jour de la version'));
  t = await essai('bonne', 'maj-voir'); verifier('déjà à jour : rien à installer', t.includes('le site est à jour') && !t.includes('est disponible'));

  // Toute seule, une fois par jour, à la fin d'une visite ordinaire
  mode = 'suivante'; const hier = new Date(Date.now() - 2 * 864e5); utimesSync(join(donnees, 'maj.json'), hier, hier);
  await fetch(B + '/');
  for (let i = 0; i < 40 && version() !== '9.9.10'; i++) await new Promise(r => setTimeout(r, 250));
  verifier('mise à jour automatique après une visite', version() === '9.9.10', version());
  r = await demander('/gestion/securite'); verifier('la mise à jour automatique est au journal', r.texte.includes('Mise à jour automatique de la version 9.9.9'));
  r = await demander('/'); verifier('le site répond après la mise à jour automatique', r.code === 200, r.code);
  await poster('/gestion/reglages', { faire: 'maj-auto-non' }); t = await reglages(); verifier('la mairie peut arrêter l\'installation automatique', t.includes('attendent que vous les installiez'));

  // Sur le poste d'un développeur, le logiciel ne se remplace jamais lui-même
  const PS = P + 2, seul = join(T, 'donnees-seul'); mkdirSync(seul);
  const { KOMUNAE_MAJ, KOMUNAE_MAJ_CLE, ...sans } = process.env;
  const poste = spawn(php, ['-S', `127.0.0.1:${PS}`, 'index.php'], { cwd: site, env: { ...sans, KOMUNAE_DONNEES: seul }, stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { await fetch(`http://127.0.0.1:${PS}/`); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  await fetch(`http://127.0.0.1:${PS}/`); await new Promise(r => setTimeout(r, 300));
  verifier('sur un poste d\'essai, rien n\'est cherché ni remplacé', !existsSync(join(seul, 'maj.json')) && version() === '9.9.10');
  poste.kill(); await new Promise(r => poste.once('exit', r));

  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} finally {
  serveur.kill(); serveurDepot.close();
  await new Promise(r => serveur.once('exit', r));
  rmSync(T, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
