// Épreuve de l'installation : node tests/epreuve-installation.mjs
// L'installateur en un fichier, la clé d'installation, les données fermées à Internet et les relais de confiance.
// Travaille sur une copie du logiciel dans un dossier temporaire : ce dossier-ci n'est jamais modifié.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readFileSync, writeFileSync, copyFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const T = mkdtempSync(join(tmpdir(), 'komunae-installation-'));
const P = +(process.env.PORT || 8097), B = `http://127.0.0.1:${P}`;
let ok = 0, ko = 0, journal = '';
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };
const lire = (...p) => readFileSync(join(...p), 'utf8');
const { KOMUNAE_DONNEES, KOMUNAE_CLE, KOMUNAE_RELAIS, ...env } = process.env;
const site = join(T, 'site'), cle = join(site, 'donnees/cle-installation.txt');
mkdirSync(site);

class Visiteur {
  biscuits = {};
  async demander(c, o = {}) {
    const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
    for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); if (/expires=Thu, 01.Jan.1970/i.test(s)) delete this.biscuits[k]; else this.biscuits[k] = v; }
    return { code: r.status, vers: r.headers.get('location'), biscuits: r.headers.getSetCookie(), texte: await r.text() };
  }
  async poster(c, champs, page = c) {
    const f = new FormData();
    f.set('jeton', (await this.demander(page)).texte.match(/name="jeton" value="(\w+)"/)?.[1] ?? '');
    for (const [k, v] of Object.entries(champs)) f.set(k, v);
    return this.demander(c, { method: 'POST', body: f });
  }
}
const creer = { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' };
let serveur, faux;

try {
  /* ---------- L'installateur en un fichier, et sa clé ---------- */
  spawnSync(php, [join(racine, 'tests/paquet.php'), join(T, 'komunae.zip')]);
  copyFileSync(join(T, 'installer-komunae.php'), join(site, 'installer-komunae.php'));
  serveur = spawn(php, ['-S', `127.0.0.1:${P}`], { cwd: site, env, stdio: ['ignore', 'ignore', 'pipe'] });
  serveur.stderr.on('data', d => journal += d);
  for (let i = 0; i < 40; i++) { try { await fetch(B + '/rien.txt'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur();
  let r = await m.demander('/installer-komunae.php');
  verifier('l\'installateur se déplie, s\'efface et mène au site', r.code === 302 && r.vers === './' && existsSync(join(site, 'app/entree.php')) && !existsSync(join(site, 'installer-komunae.php')), r.code + ' ' + r.texte.slice(0, 200));
  verifier('il pose une clé tirée au hasard', /^[a-f0-9]{32}\n$/.test(existsSync(cle) ? lire(cle) : ''));
  verifier('et la donne à ce navigateur, sans qu\'un script puisse la lire', r.biscuits.some(x => x.startsWith('komunae-cle=' + lire(cle).trim()) && /httponly/i.test(x) && /samesite=lax/i.test(x)), r.biscuits.join(' | '));
  serveur.kill(); await new Promise(f => serveur.once('exit', f));

  // Le même dossier, servi comme un site : les données sont dedans, et le serveur d'essai ne peut pas se rendre visite
  serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: site, env, stdio: ['ignore', 'ignore', 'pipe'] });
  serveur.stderr.on('data', d => journal += d);
  for (let i = 0; i < 40; i++) { try { await fetch(B + '/assets/favicon.svg'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }

  r = await h.demander('/'); verifier('sans la clé : rien que la demande de clé', r.code === 403 && r.texte.includes('name="cle"') && !r.texte.includes('name="q"') && !r.texte.includes('installation.js'), r.code);
  verifier('la clé n\'est écrite nulle part dans la page', !r.texte.includes(lire(cle).trim()));
  for (const u of ['/?commune=57057', '/?vitrine=1', '/?reseau=1', '/?arret=donnees', '/gestion', '/mairie']) { r = await h.demander(u); verifier(`sans la clé : ${u} fermé`, r.code === 403 && r.texte.includes('name="cle"'), r.code); }
  for (const etape of ['creer', 'creer-reseau', 'creer-vitrine']) { r = await h.poster('/', { ...creer, etape, garde: 'vue' }); verifier(`sans la clé : « ${etape} » refusé`, r.code === 403 && r.texte.includes('name="cle"'), r.code); }
  r = await h.poster('/', { etape: 'cle', cle: 'a'.repeat(32) }); verifier('mauvaise clé refusée', r.code === 422 && r.texte.includes('pas la bonne clé') && !h.biscuits['komunae-cle'], r.code);
  h.biscuits['komunae-cle'] = 'b'.repeat(32); r = await h.demander('/'); verifier('biscuit inventé refusé', r.code === 403, r.code); delete h.biscuits['komunae-cle'];
  const autre = new Visiteur(); r = await autre.poster('/', { etape: 'cle', cle: ` ${lire(cle).trim()} ` }); verifier('la bonne clé ouvre depuis un autre appareil', r.code === 303, r.code);
  r = await autre.demander('/'); verifier('puis l\'installation commence', r.code === 200 && r.texte.includes('name="q"'), r.code);
  r = await m.demander('/'); verifier('le navigateur de l\'installateur passe sans rien taper', r.code === 200 && r.texte.includes('name="q"') && r.texte.includes('data-temoin="/donnees/temoin.txt"'), r.code);

  /* ---------- Les données fermées à Internet ---------- */
  r = await m.demander('/?arret=donnees'); verifier('données ouvertes : l\'écran d\'arrêt dit quoi faire', r.texte.includes('ne protège pas les données') && r.texte.includes('.htaccess') && r.texte.includes('location ~ ^/(app|donnees|') && !r.texte.includes('installation.js'), r.code);
  r = await m.demander('/?arret=adresses'); verifier('adresses qui n\'aboutissent pas : idem', r.texte.includes('aboutissent pas') && r.texte.includes('try_files'), r.code);
  r = await m.demander('/?arret=%3Cb%3E'); verifier('rien d\'autre ne s\'affiche par cette adresse', r.texte.includes('name="q"'));
  r = await m.poster('/', creer, '/?commune=57057'); verifier('ni le serveur ni le navigateur n\'ont vérifié : rien n\'est créé', r.code === 422 && r.texte.includes('Une vérification manque') && existsSync(cle), r.code);
  r = await m.poster('/', { ...creer, garde: 'vue' }, '/?commune=57057'); verifier('le navigateur a vérifié : le site est créé', r.code === 303 && r.vers === '/gestion', r.code + ' ' + r.texte.slice(-300));
  verifier('la clé est effacée, sur le serveur et dans le navigateur', !existsSync(cle) && !m.biscuits['komunae-cle']);
  r = await h.demander('/'); verifier('le site répond, sans demander de clé', r.code === 200 && !r.texte.includes('name="cle"'), r.code);
  r = await m.demander('/gestion'); verifier('l\'espace mairie continue de vérifier', r.texte.includes('data-temoin="/donnees/temoin.txt"'), r.code);

  // Ce que le serveur conclut quand il se rend visite, face à un faux serveur
  let regle; const vus = [];
  faux = createServer((q, s) => { vus.push(q.url); const [c, t] = regle(q.url); s.writeHead(c, c === 302 ? { location: '/ailleurs' } : {}); s.end(t); });
  const F = await new Promise(f => faux.listen(0, '127.0.0.1', () => f(faux.address().port))); // un port libre, quel qu'il soit
  const icone = lire(site, 'assets/favicon.svg');
  const demande = (plus = {}, code = 'echo json_encode(donneesLisibles());') => new Promise(f => {
    const o = spawn(php, ['-r', `$_SERVER = json_decode($argv[1], true) + $_SERVER; require 'app/noyau.php'; require 'app/garde.php'; ${code}`, JSON.stringify({ HTTP_HOST: `127.0.0.1:${F}`, SERVER_ADDR: '127.0.0.1', SERVER_PORT: String(F), SCRIPT_NAME: '/index.php', DOCUMENT_ROOT: site, ...plus.serveur })], { cwd: site, env: { ...env, ...plus.env } });
    let t = ''; o.stdout.on('data', d => t += d); o.stderr.on('data', d => t += d); o.on('close', () => f(t));
  });
  const publics = suite => u => u.endsWith('/assets/favicon.svg') ? [200, icone] : suite;
  for (const [nom, r1, attendu] of [
    ['lisibles', publics([200, 'komunae']), 'true'], ['interdites', publics([403, 'non']), 'false'], ['introuvables', publics([404, 'non']), 'false'],
    ['une page à la place du témoin', publics([200, '<!doctype html>']), 'false'], ['le serveur peine', publics([500, '']), 'null'],
    ['un autre serveur répond', () => [404, 'autre'], 'null'], ['un pare-feu refuse tout', () => [403, 'non'], 'null'], ['un renvoi vers ailleurs', () => [302, ''], 'null'],
  ]) { regle = r1; const x = await demande(); verifier(`le site se rend visite, ${nom} : ${attendu}`, x === attendu, x); }
  regle = publics([200, 'komunae']); vus.length = 0;
  let x = await demande({ serveur: { SCRIPT_NAME: '/mairie/index.php' } }); verifier('site dans un sous-dossier : les bonnes adresses', x === 'true' && vus.includes('/mairie/donnees/temoin.txt'), x + ' ' + vus.join(' '));
  x = await demande({ serveur: { SERVER_PORT: '1' } }); verifier('personne ne répond : on ne sait pas', x === 'null', x);
  mkdirSync(join(T, 'ailleurs')); x = await demande({ env: { KOMUNAE_DONNEES: join(T, 'ailleurs') } }); verifier('données hors du dossier publié : fermées, sans rien demander', x === 'false', x);
  mkdirSync(join(site, 'cache')); x = await demande({ env: { KOMUNAE_DONNEES: join(site, 'cache') } }, 'echo adresseTemoin();'); verifier('données déplacées dans un dossier publié : on vérifie là', x === '/cache/temoin.txt', x);
  x = await demande({ env: { KOMUNAE_CLE: 'courte' } }, 'echo cleInstallation();'); verifier('la clé se donne aussi par une variable', x === 'courte', x);

  /* ---------- Les relais ---------- */
  const essai = async (relais, ip, suite, proto = '') => demande({ env: relais ? { KOMUNAE_RELAIS: relais } : {}, serveur: { REMOTE_ADDR: ip, HTTP_X_FORWARDED_FOR: suite, HTTP_X_FORWARDED_PROTO: proto } }, 'echo adresseVisiteur(), " ", enHttps() ? "https" : "http";');
  for (const [nom, a, attendu] of [
    ['sans réglage, visite directe : l\'en-tête ne compte pas', ['', '203.0.113.9', '198.51.100.1'], '203.0.113.9 http'],
    ['sans réglage, relais interne : la dernière adresse', ['', '10.0.0.1', '198.51.100.1, 203.0.113.9'], '203.0.113.9 http'],
    ['sans réglage, https annoncé par un relais du commerce', ['', '203.0.113.9', '', 'https'], '203.0.113.9 https'],
    ['relais déclaré : la dernière adresse', ['203.0.113.0/24', '203.0.113.9', '6.6.6.6, 198.51.100.1', 'https'], '198.51.100.1 https'],
    ['deux relais déclarés à la suite', ['10.0.0.1, 203.0.113.0/24', '10.0.0.1', '6.6.6.6, 198.51.100.1, 203.0.113.9'], '198.51.100.1 http'],
    ['réseau interne, hors des relais déclarés : rien n\'est cru', ['10.0.0.1', '10.0.0.2', '198.51.100.1', 'https'], '10.0.0.2 http'],
    ['« aucun » : rien n\'est cru', ['aucun', '10.0.0.1', '198.51.100.1', 'https'], '10.0.0.1 http'],
    ['une plage mal écrite n\'ouvre rien', ['10.0.0.0/x 10.0.0.0/99 /', '10.0.0.1', '198.51.100.1', 'https'], '10.0.0.1 http'],
    ['plage qui coupe un octet, dedans', ['172.16.0.0/12', '172.31.255.1', '198.51.100.1'], '198.51.100.1 http'],
    ['plage qui coupe un octet, dehors', ['172.16.0.0/12', '172.32.0.1', '198.51.100.1'], '172.32.0.1 http'],
    ['plage en IPv6', ['2001:db8::/32', '2001:db8::1', '198.51.100.1'], '198.51.100.1 http'],
  ]) { const x = await essai(...a); verifier(`relais, ${nom}`, x === attendu, x); }

  /* ---------- La documentation et le code disent la même chose ---------- */
  const fermes = lire(racine, '.htaccess').match(/RewriteRule \^\(([a-z|]+)\)/)[1], doc = lire(racine, 'LISEZMOI.md');
  verifier('la règle nginx de la documentation ferme les mêmes dossiers que le .htaccess', doc.includes(`location ~ ^/(${fermes})(/|$) { return 403; }`));
  verifier('celle de l\'écran d\'arrêt aussi', lire(racine, 'app/garde.php').includes(`/(${fermes})(/|$) { return 403; }`));
  verifier('le lien de l\'écran d\'arrêt mène à ce chapitre', doc.includes('\n## Sur votre propre serveur\n'));
  verifier('aucune erreur de PHP', !/PHP (Warning|Fatal|Notice|Deprecated|Parse)/.test(journal), journal.match(/PHP (Warning|Fatal|Notice|Deprecated|Parse).*/)?.[0]);
} catch (e) { ko++; console.log('ÉCHEC : l\'épreuve s\'est arrêtée', e); } finally {
  serveur?.kill(); faux?.close();
  await new Promise(r => setTimeout(r, 300));
  try { rmSync(T, { recursive: true, force: true }); } catch {}
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
