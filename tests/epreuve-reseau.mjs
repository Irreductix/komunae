// Épreuve d'une installation de communauté de communes : node tests/epreuve-reseau.mjs
// Installe Béchy depuis les données publiques, puis joue la mairie et l'habitant. Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { request } from 'node:http';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const dossier = mkdtempSync(join(tmpdir(), 'komunae-'));
const P = process.env.PORT || 8099, B = process.env.BASE || `http://127.0.0.1:${P}`;   // BASE : juger un serveur déjà lancé, installé de frais
const serveur = process.env.BASE ? null : spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: racine, env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_COURRIELS: join(dossier, 'courriels') }, stdio: ['ignore', 'ignore', 'pipe'] });
mkdirSync(join(dossier, 'courriels'));
let journal = '';
serveur?.stderr.on('data', d => journal += d);

let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };

class Visiteur {
  biscuits = {};
  async demander(c, o = {}) {
    const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
    for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); this.biscuits[k] = v; }
    return { code: r.status, vers: r.headers.get('location'), tetes: r.headers, texte: r.headers.get('content-type')?.match(/text|json/) ? await r.text() : Buffer.from(await r.arrayBuffer()).toString('latin1') };
  }
  async jeton(c) { return (await this.demander(c)).texte.match(/name="jeton" value="(\w+)"/)?.[1]; }
  async poster(c, champs, page = c) {
    const f = new FormData();
    f.set('jeton', await this.jeton(page));
    for (const [k, v] of Object.entries(champs)) f.set(k, v);
    return this.demander(c, { method: 'POST', body: f });
  }
}
const jour = n => { const d = new Date(Date.now() + n * 864e5); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
const pdf = new Blob(['%PDF-1.4\n%%EOF'], { type: 'application/pdf' });

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur();
  const boite = join(dossier, 'courriels'), dernier = () => readdirSync(boite).sort().map(f => readFileSync(join(boite, f), 'utf8')).at(-1) || '';
  let r;

  // Installation
  r = await m.demander('/?reseau=1&q=Sud%20Messin'); const epci = r.texte.match(/\?epci=(\d{9})/)?.[1]; verifier('communauté de communes trouvée', !!epci && r.texte.includes('Sud Messin'), r.texte.slice(-300));
  r = await m.demander('/?epci=' + epci); verifier('aperçu : ses communes', r.texte.includes('Communauté de communes du Sud Messin') && /\d+ communes/.test(r.texte));
  r = await m.poster('/', { etape: 'creer-reseau', code: epci, nom: 'Agent', courriel: 'agent@exemple.fr', mdp: 'court' }, '/?epci=' + epci); verifier('mot de passe court refusé', r.code === 422, r.code);
  r = await m.poster('/', { etape: 'creer-reseau', code: epci, nom: 'Agent', courriel: 'agent@exemple.fr', mdp: 'une phrase assez longue' }, '/?epci=' + epci); verifier('installation créée', r.code === 303, r.code);
  r = await m.demander('/gestion'); verifier('console : tableau des communes', r.code === 200 && r.texte.includes('Verny') && r.texte.includes('Béchy') && r.texte.includes('Ouvrir son site') && r.texte.includes('0 site'));
  r = await h.demander('/'); verifier('portail public', r.code === 200 && r.texte.includes('Communauté de communes du Sud Messin') && r.texte.includes('carte-reseau') && !r.texte.includes('href="/bechy/"'));
  r = await h.demander('/gestion/sites'); verifier('console fermée au public', r.texte.includes('name="mdp"') && r.texte.includes('Espace de la communauté de communes du Sud Messin'));
  r = await h.demander('/nimporte'); verifier('adresse inconnue', r.code === 404, r.code);

  // Ouvrir des sites
  const t0 = Date.now();
  r = await m.poster('/gestion/sites', { faire: 'creer', code: '57057' }, '/gestion'); verifier('site de Béchy ouvert depuis la console', r.code === 303, r.code);
  console.log(`Site de Béchy ouvert en ${((Date.now() - t0) / 1000).toFixed(1)} s`);
  r = await m.poster('/gestion/sites', { faire: 'creer', code: '57708' }, '/gestion'); verifier('site de Verny ouvert', r.code === 303, r.code);
  r = await m.poster('/gestion/sites', { faire: 'creer', code: '75056' }, '/gestion'); verifier('commune hors du territoire refusée', r.code === 404, r.code);
  r = await m.demander('/gestion'); verifier('tableau : deux sites en préparation', r.texte.includes('2 sites') && r.texte.includes('en préparation') && r.texte.includes('dont 0 en ligne'));
  r = await h.demander('/bechy/'); verifier('site en préparation fermé au public', r.texte.includes('arrive bientôt'));
  r = await h.demander('/bechy'); verifier('adresse sans barre finale', r.texte.includes('arrive bientôt'));
  r = await h.demander('/bechy/gestion'); verifier('espace mairie de la commune, à ses adresses', r.texte.includes('Espace mairie de Béchy') && r.texte.includes('action="/bechy/gestion"'));
  verifier('fichiers communs servis à la racine', r.texte.includes('href="/assets/gestion.css') && !r.texte.includes('/bechy/assets'));
  // un visiteur n'a pas de session : seulement le biscuit du jeton des formulaires, un par commune
  verifier('biscuit propre à la commune', 'komunae-bechy-jeton' in h.biscuits && !('komunae-bechy' in h.biscuits) && !('komunae' in h.biscuits), Object.keys(h.biscuits).join(' '));

  // Entrer dans une commune
  r = await m.poster('/gestion/sites', { faire: 'entrer', code: '57057' }, '/gestion'); const pont = r.vers; verifier('passage vers Béchy', r.code === 303 && /^\/bechy\/gestion\/acces\/[a-f0-9]{64}$/.test(pont), pont);
  r = await m.demander(pont); verifier('entrée dans Béchy', r.code === 303 && r.vers === '/bechy/gestion', r.vers);
  r = await m.demander('/bechy/gestion'); verifier('la console est dans l\'espace mairie de Béchy', r.code === 200 && r.texte.includes('Avant d') && r.texte.includes('Communauté de communes du Sud Messin'));
  r = await new Visiteur().demander(pont); verifier('passage à usage unique', r.code === 410, r.code);
  r = await m.demander('/verny/gestion'); verifier('être entré à Béchy n\'ouvre pas Verny', r.texte.includes('name="mdp"'));
  r = await new Visiteur().poster('/bechy/gestion', { courriel: 'reseau@komunae.invalid', mdp: '' }); verifier('le compte de passage n\'a pas de mot de passe', r.code === 422, r.code);
  r = await m.poster('/bechy/gestion/ouvrir', { faire: 'ouvrir' }, '/bechy/gestion'); verifier('Béchy ouvert au public', r.code === 303, r.code);
  r = await h.demander('/bechy/'); verifier('site de Béchy en ligne, à ses adresses', r.texte.includes('Mairie de Béchy') && r.texte.includes('href="/bechy/mairie"') && r.texte.includes('href="/bechy/couleurs.css') && r.texte.includes('href="/assets/style.css'));
  const image = r.texte.match(/\/bechy\/image\/[a-f0-9]{16}\.(png|jpg)/)?.[0]; r = await h.demander(image || '/rien'); verifier('images de la commune', r.code === 200, image);
  r = await h.demander('/bechy/couleurs.css'); verifier('couleurs de la commune', r.code === 200 && r.texte.includes('--commune'));
  r = await h.demander('/'); verifier('portail : Béchy en lien, Verny pas encore', r.texte.includes('href="/bechy/"') && !r.texte.includes('href="/verny/"'));

  // Publier dans les communes
  r = await m.poster('/gestion/partage', { genre: 'info', titre: 'Collecte décalée <b>jeudi</b>', texte: 'La collecte passe jeudi.', fin: jour(20), toutes: '1' }); verifier('information envoyée', r.code === 303, r.code);
  r = await h.demander('/bechy/actualites'); verifier('information en ligne à Béchy, signée et protégée', r.texte.includes('Collecte décalée &lt;b&gt;') && r.texte.includes('Communauté de communes du Sud Messin'));
  r = await m.poster('/gestion/partage', { genre: 'proposition', titre: 'Festival des jardins', texte: 'Tout le mois de juin.', fin: jour(20), toutes: '1' }); verifier('proposition envoyée', r.code === 303, r.code);
  r = await h.demander('/bechy/actualites'); verifier('proposition pas affichée sans accord', !r.texte.includes('Festival des jardins'));
  r = await m.demander('/bechy/gestion'); verifier('proposition annoncée à la mairie', r.texte.includes('1 proposition de la communauté'));
  const idp = (await m.demander('/bechy/gestion/publications')).texte.match(/gestion\/publier\/(\d+)">Festival/)?.[1];
  r = await m.demander(`/bechy/gestion/publier/${idp}`); verifier('publication partagée : lecture seule', r.texte.includes('Vous ne pouvez pas la modifier') && !r.texte.includes('name="titre"'), idp);
  r = await m.poster(`/bechy/gestion/publier/${idp}`, { faire: 'afficher' }); r = await h.demander('/bechy/actualites'); verifier('proposition acceptée par la commune', r.texte.includes('Festival des jardins'));
  await m.poster(`/bechy/gestion/supprimer/${idp}`, {}, '/bechy/gestion/publications'); r = await h.demander('/bechy/actualites'); verifier('la commune ne supprime pas une publication partagée', r.texte.includes('Festival des jardins'));
  r = await m.poster('/gestion/partage', { genre: 'alerte', titre: 'Eau impropre', texte: 'Ne buvez pas l\'eau du robinet.', fin: jour(2), toutes: '1' }); r = await h.demander('/bechy/mairie'); verifier('alerte en bandeau sur le site de la commune', r.texte.includes('Eau impropre') && r.texte.includes('aria-label="Alerte"'));
  r = await m.poster('/bechy/gestion/reglages', { faire: 'alertes-non' }); verifier('la commune demande son accord pour les alertes', r.code === 303, r.code);
  r = await m.poster('/gestion/partage', { genre: 'alerte', titre: 'Route coupée', texte: 'x', fin: jour(2), toutes: '1' }); r = await h.demander('/bechy/mairie'); verifier('alerte en attente si la commune le demande', !r.texte.includes('Route coupée'));
  r = await m.poster('/gestion/partage', { genre: 'alerte', titre: 'Sans fin', texte: 'x', fin: '', toutes: '1' }); verifier('alerte sans date de fin refusée', r.code === 422, r.code);
  r = await m.poster('/gestion/partage', { genre: 'info', titre: 'Pour personne', texte: 'x', fin: jour(5) }); verifier('publication sans commune refusée', r.code === 422, r.code);
  r = await m.poster('/gestion/partage/1', { titre: 'Collecte décalée vendredi', texte: 'Correction.', fin: jour(20) }); r = await h.demander('/bechy/actualites'); verifier('correction répercutée', r.texte.includes('Collecte décalée vendredi') && !r.texte.includes('jeudi'));
  r = await m.poster('/gestion/partage/1', { faire: 'supprimer' }); r = await h.demander('/bechy/actualites'); verifier('retrait répercuté', !r.texte.includes('Collecte décalée'));
  r = await m.demander('/gestion/partage'); verifier('suivi des publications', r.texte.includes('Festival des jardins') && r.texte.includes('1 commune sur 2'));

  // Inviter la mairie, cloisons entre communes
  r = await m.poster('/gestion/sites', { faire: 'inviter', code: '57057', nom: 'Secrétaire', courriel: 'mairie-bechy@exemple.fr' }, '/gestion');
  const lien = (await m.demander('/gestion')).texte.match(/\/bechy\/gestion\/acces\/[a-f0-9]{64}/)?.[0]; verifier('invitation de la mairie', !!lien);
  if (!process.env.BASE) verifier('invitation par courriel, à l\'adresse de la commune', dernier().includes('À : mairie-bechy@exemple.fr') && dernier().includes(B + lien), dernier());
  const s = new Visiteur(); r = await s.poster(lien, { mdp: 'le clocher de la commune', mdp2: 'le clocher de la commune' }); verifier('la mairie entre chez elle', r.code === 303 && r.vers === '/bechy/gestion', r.vers);
  r = await s.demander('/gestion'); verifier('la mairie n\'entre pas dans la console', r.texte.includes('name="mdp"'));
  r = await s.demander('/verny/gestion'); verifier('ni dans une autre commune', r.texte.includes('name="mdp"'));
  await s.poster('/bechy/gestion/mode', { faire: 'avance' }, '/bechy/gestion');
  r = await s.demander('/bechy/gestion/comptes'); verifier('la mairie voit l\'accès de la communauté, sans faux courriel', r.texte.includes('accès de la communauté de communes') && !r.texte.includes('reseau@komunae'));
  await s.poster('/bechy/gestion/comptes', { faire: 'renvoyer', id: '1' }); r = await s.demander('/bechy/gestion/comptes'); verifier('pas de lien d\'entrée pour le compte de passage', !/gestion\/acces\/[a-f0-9]{64}/.test(r.texte));
  await s.poster('/bechy/gestion/comptes', { faire: 'fermer', id: '1' });
  r = await m.demander('/bechy/gestion'); verifier('accès fermé par la commune : la console en sort', r.texte.includes('name="mdp"'));
  r = await m.poster('/gestion/sites', { faire: 'entrer', code: '57057' }, '/gestion'); verifier('accès fermé : entrée refusée', r.code === 303 && r.vers === '/gestion', r.vers);
  r = await m.demander('/gestion'); verifier('la console l\'explique', r.texte.includes('accès fermé par la commune'));

  // La console a ses règles de sécurité, et respecte celles de chaque commune
  r = await m.demander('/gestion/securite'); verifier('la console a son écran Sécurité', r.code === 200 && r.texte.includes('Ce qui est exigé de chacun'), r.code);
  const regle = requete => spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("PRAGMA busy_timeout=4000"); $b->exec($argv[2]);', join(dossier, 'sites/verny/komunae.sqlite'), requete]);
  regle(`INSERT OR REPLACE INTO reglages VALUES ('double_exigee', '"tous"')`);
  r = await m.poster('/gestion/sites', { faire: 'entrer', code: '57708' }, '/gestion'); verifier('commune qui exige la double authentification : la console n\'y entre pas sans elle', r.code === 303 && r.vers === '/gestion', r.vers);
  r = await m.demander('/gestion'); verifier('et elle dit pourquoi', r.texte.includes('exige la double authentification'));
  regle(`DELETE FROM reglages WHERE cle='double_exigee'`);
  for (const c of ['/donnees/sites/bechy/komunae.sqlite', '/sites/bechy/komunae.sqlite', '/bechy/donnees/komunae.sqlite', '/bechy/../donnees/komunae.sqlite', '/bechy/assets/style.css', '/bechy/gestion/partage', '/bechy/gestion/sites']) { r = await s.demander(c); verifier(`${c} inaccessible`, [403, 404].includes(r.code) && !r.texte.startsWith('SQLite'), r.code); }

  // Rédacteur de la console
  await m.poster('/gestion/mode', { faire: 'avance' }, '/gestion');
  await m.poster('/gestion/comptes', { faire: 'inviter', nom: 'Chargée de com', courriel: 'com@exemple.fr', role: 'redacteur' });
  const l2 = (await m.demander('/gestion/comptes')).texte.match(/\/gestion\/acces\/[a-f0-9]{64}/)?.[0]; const c = new Visiteur();
  r = await c.poster(l2, { mdp: 'publier pour le territoire', mdp2: 'publier pour le territoire' }); verifier('rédacteur de la console entré', r.code === 303, r.code);
  r = await c.demander('/gestion'); verifier('rédacteur : voit les communes, sans les actions', r.code === 200 && r.texte.includes('Béchy') && !r.texte.includes('Ouvrir son site') && !r.texte.includes('value="entrer"'));
  r = await c.poster('/gestion/sites', { faire: 'entrer', code: '57708' }, '/gestion'); verifier('rédacteur : n\'entre pas dans les communes', r.code === 403, r.code);
  r = await c.demander('/gestion/comptes'); verifier('rédacteur : pas les comptes', r.code === 403, r.code);
  r = await c.demander('/gestion/partage'); verifier('rédacteur : peut publier partout, sans le genre alerte', r.code === 200 && r.texte.includes('Envoyer aux communes') && !r.texte.includes('value="alerte"'));
  r = await c.poster('/gestion/partage', { genre: 'alerte', titre: 'Fausse alerte', texte: 'x', fin: jour(2), toutes: '1' }); verifier('rédacteur : alerte refusée', r.code === 422, r.code);
  r = await h.demander('/verny/gestion'); r = await h.demander('/bechy/mairie'); verifier('la fausse alerte n\'est sur aucun site', !r.texte.includes('Fausse alerte'));
  r = await c.poster('/gestion/partage/2', { faire: 'supprimer' }, '/gestion/partage'); verifier('rédacteur : ne retire pas la publication d\'un autre', r.code === 403, r.code);
  r = await c.poster('/gestion/partage/2', { titre: 'Détourné', texte: 'x', fin: jour(5) }, '/gestion/partage'); r = await h.demander('/bechy/actualites'); verifier('rédacteur : ne corrige pas la publication d\'un autre', r.texte.includes('Festival des jardins') && !r.texte.includes('Détourné'));
  r = await c.poster('/gestion/partage', { genre: 'info', titre: 'Déchetterie fermée lundi', texte: 'x', fin: jour(5), toutes: '1' }); verifier('rédacteur : information envoyée', r.code === 303, r.code);
  const mien = (await c.demander('/gestion/partage')).texte.match(/gestion\/partage\/(\d+)">Déchetterie/)?.[1]; r = await c.poster('/gestion/partage/' + mien, { faire: 'supprimer' }, '/gestion/partage/' + mien); verifier('rédacteur : retire sa propre publication', r.code === 303, r.code);

  // Pages communes : écrites une fois, lues dans chaque commune
  r = await m.poster('/gestion/contenus/nouvelle', { titre: 'Déchetteries', texte: 'Verny et Rémilly, du mardi au samedi.' }); verifier('page commune écrite', r.code === 303, r.code);
  r = await h.demander('/bechy/vie-pratique'); verifier('page commune dans la commune', r.texte.includes('href="/bechy/vie-pratique/dechetteries"'));
  r = await h.demander('/bechy/vie-pratique/dechetteries'); verifier('page commune lisible et signée', r.code === 200 && r.texte.includes('Verny et Rémilly') && r.texte.includes('pour toutes ses communes'), r.code);
  r = await h.demander('/bechy/recherche?q=verny'); verifier('page commune trouvée par la recherche', r.texte.includes('Déchetteries'));
  r = await h.demander('/bechy/sitemap.xml'); verifier('plan du site de la commune', r.texte.includes('/bechy/vie-pratique/dechetteries</loc>') && r.texte.includes('/bechy/</loc>'), r.texte.slice(0, 200));
  r = await h.demander('/robots.txt'); verifier('robots : chaque commune y est', r.texte.includes('Disallow: /bechy/gestion') && r.texte.includes('/bechy/sitemap.xml') && r.texte.includes('Disallow: /verny/\n'), r.texte);
  r = await h.demander('/gestion/contenus'); verifier('pages communes fermées au public', r.texte.includes('name="mdp"'));
  r = await s.demander('/bechy/gestion/pages'); verifier('la commune voit les pages communes', r.texte.includes('Pages de la communauté de communes') && r.texte.includes('value="masquer"'), (r.texte.match(/<h1>[^<]*/)?.[0] || '') + ' mdp:' + r.texte.includes('name="mdp"') + ' cc:' + r.texte.includes('Pages de la communauté'));
  r = await s.poster('/bechy/gestion/pages', { faire: 'masquer', slug: 'dechetteries' }); r = await h.demander('/bechy/vie-pratique/dechetteries'); verifier('la commune masque une page commune', r.code === 404, r.code);
  r = await m.demander('/gestion/contenus'); verifier('console : qui l\'affiche', r.texte.includes('1 commune sur 2'), r.texte.match(/\d+ communes? sur \d+/)?.[0]);
  const pc = r.texte.match(/gestion\/contenus\/(\d+)"/)?.[1];
  r = await s.poster('/bechy/gestion/pages', { faire: 'afficher', slug: 'dechetteries' });
  r = await m.poster('/gestion/contenus/' + pc, { titre: 'Déchetteries', texte: 'Fermées le lundi.' }); r = await h.demander('/bechy/vie-pratique/dechetteries'); verifier('correction visible dans la commune', r.code === 200 && r.texte.includes('Fermées le lundi'), r.code);
  r = await m.poster('/gestion/contenus/' + pc, { faire: 'supprimer' }); r = await h.demander('/bechy/vie-pratique/dechetteries'); verifier('page commune retirée partout', r.code === 404, r.code);

  // Aucun lien de cet espace ne mène à une page introuvable
  {
    const vus = new Set(['/gestion']), morts = [];
    for (const c of vus) { const x = await m.demander(c); if (x.code >= 400) morts.push(c + ' ' + x.code); for (const [, l] of x.texte.matchAll(/href="(\/gestion[^"#]*)/g)) if (vus.size < 150) vus.add(l.replaceAll('&amp;', '&')); }
    verifier('aucun lien mort dans l\'espace de gestion', vus.size >= 8 && !morts.length, vus.size + ' pages, ' + morts.join(', '));
  }
  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} finally {
  serveur?.kill();
  if (serveur) await new Promise(r => serveur.once('exit', r));
  rmSync(dossier, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
