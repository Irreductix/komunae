// Épreuve de bout en bout, sur une copie vierge : node tests/epreuve.mjs
// Installe Béchy depuis les données publiques, puis joue la mairie et l'habitant. Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { request } from 'node:http';
import { createHmac } from 'node:crypto';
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
  let r;

  // Installation
  r = await m.demander('/?q=B%C3%A9chy'); verifier('recherche de commune', r.texte.includes('?commune=57057'), r.texte.slice(-400));
  r = await m.demander('/?commune=57057'); verifier('aperçu prérempli', /Béchy/.test(r.texte) && /Communauté de communes du Sud Messin/.test(r.texte));
  r = await m.demander('/?commune=57057%22%20or'); verifier('code Insee invalide refusé', r.texte.includes('introuvable'));
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'court' }, '/?commune=57057'); verifier('mot de passe court refusé', r.code === 422);
  const t0 = Date.now();
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }, '/?commune=57057'); verifier('site créé', r.code === 303, r.code);
  console.log(`Site de Béchy créé en ${((Date.now() - t0) / 1000).toFixed(1)} s`);
  r = await h.demander('/'); verifier('site fermé avant ouverture', r.texte.includes('arrive bientôt') && !r.texte.includes('class="acces"') && r.tetes.get('x-robots-tag') === 'noindex');
  r = await h.demander('/robots.txt'); verifier('moteurs écartés avant ouverture', r.texte.includes('Disallow: /\n'));
  r = await m.demander('/'); verifier('la mairie voit son site avant ouverture', r.texte.includes('Mairie de Béchy') && r.texte.includes('pas encore ouvert'));
  { const img = r.texte.match(/\/image\/[a-f0-9]{16}(?:-\d+)?\.(?:png|jpg)/)?.[0], a = await h.demander(img || '/rien'), b = await m.demander(img || '/rien'); verifier('images fermées au public tant que le site n\'est pas ouvert', !!img && !a.tetes.get('content-type')?.startsWith('image/') && b.tetes.get('content-type')?.startsWith('image/') && b.tetes.get('cache-control')?.includes('private'), img); }
  r = await m.demander('/gestion'); verifier('relecture proposée', r.texte.includes('Ouvrir le site au public') && r.texte.includes('à remplir'));
  r = await m.poster('/gestion/ouvrir', { faire: 'ouvrir' }, '/gestion'); verifier('ouverture', r.code === 303, r.code);
  r = await h.demander('/'); verifier('accueil public', r.code === 200 && r.texte.includes('Mairie de Béchy') && r.texte.includes('La mairie est '));
  verifier('blason et carte présents', r.texte.includes('/image/') && r.texte.includes('class="dessus'));
  verifier('politique de contenu', r.tetes.get('content-security-policy')?.includes("default-src 'self'"));
  verifier('logiciel et collectif cités dans le pied', r.texte.includes('alt="KOMUNÆ"') && r.texte.includes('href="https://irreductix.fr/"') && r.texte.includes('alt="Irréductix"'));
  r = await h.demander('/mentions'); verifier('auteur des images cité', /Blason : .+/.test(r.texte) && r.texte.includes('commons.wikimedia.org'));
  r = await h.poster('/', { etape: 'creer', code: '57708' }, '/mairie'); verifier('réinstallation impossible', r.code === 405, r.code);

  // Accès
  for (const c of ['publier', 'salle', 'salles/nouvelle', 'photos', 'apparence', 'conseil', 'reglages', 'messages', 'pages', 'affiche/1']) { r = await h.demander('/gestion/' + c); verifier(`/gestion/${c} fermé au public`, r.texte.includes('name="mdp"') && !r.texte.includes('Se déconnecter')); }
  r = await h.poster('/gestion/export', { faire: 'export' }, '/gestion'); verifier('export fermé au public', r.code === 403 && r.texte.includes('name="mdp"') && !r.texte.startsWith('PK'), r.code);
  r = await m.demander('/gestion/publier', { method: 'POST', body: new URLSearchParams({ type: 'actu', titre: 'Pirate' }) }); verifier('envoi sans jeton refusé', r.code === 403, r.code);

  // Publications
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Titre <script>alert(1)</script>', texte: 'Bonjour\n\n- un\n- deux\n\nhttps://exemple.fr/a?b=1&c="x' }); verifier('publication', r.code === 303, r.code);
  r = await h.demander('/actualites/1'); verifier('texte protégé et mis en forme', !r.texte.includes('<script>alert') && r.texte.includes('<li>un</li>') && r.texte.includes('href="https://exemple.fr/a?b=1&amp;c='), r.texte.match(/<main.*main>/s)?.[0].slice(0, 600));
  const image = readFileSync(join(racine, 'tests/photo.jpg'));
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Avec photo', photo: new Blob([image]) , texte: '' }); verifier('photo acceptée', r.code === 303, r.code);
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Fausse photo', photo: new Blob(['<?php echo 1;']) }); verifier('fausse photo refusée', r.code === 422, r.code);
  await m.poster('/gestion/publier', { type: 'alerte', titre: 'Eau coupée', texte: 'Rue haute', fin: jour(1) }, '/gestion/publier?type=alerte');
  await m.poster('/gestion/publier', { type: 'alerte', titre: 'Vieille alerte', fin: jour(-1) }, '/gestion/publier?type=alerte');
  r = await h.demander('/mairie'); verifier('alerte sur toutes les pages, périmée retirée', r.texte.includes('Eau coupée') && !r.texte.includes('Vieille alerte'));
  r = await m.poster('/gestion/publier', { type: 'evenement', titre: 'Sans date' }, '/gestion/publier?type=evenement'); verifier('événement sans date refusé', r.code === 422);
  r = await m.demander('/gestion/affiche/2'); verifier('affiche A4', r.code === 200 && r.texte.includes('Avec photo'));

  // Conseil
  r = await m.poster('/gestion/conseil', { jour: jour(-9) }); const s = r.vers; verifier('séance créée', /conseil\/\d+$/.test(s || ''), s);
  r = await m.demander('/gestion'); verifier('retard signalé après une semaine', r.texte.includes('en retard depuis'));
  await m.poster(s, { faire: 'liste', liste: '1/2026 Toiture de l’école (approuvée)\n2/2026 Achat d’un tracteur (rejetée)' });
  r = await h.demander('/conseil'); verifier('liste invisible avant publication', !r.texte.includes('tracteur'));
  await m.poster(s, { faire: 'publier' });
  r = await h.demander('/conseil?q=ECOLE'); verifier('recherche sans accent ni casse', r.texte.includes('1 délibération') && r.texte.includes('Toiture') && !r.texte.includes('tracteur'));
  r = await m.poster(s, { faire: 'acte', titre: 'Signées', auteur: 'A. Essai, maire', pdf }); verifier('acte sans vérification refusé', r.code === 422);
  r = await m.poster(s, { faire: 'acte', titre: 'Signées', auteur: 'A. Essai, maire', verifie: '1', pdf: new Blob(['MZ']) }); verifier('faux PDF refusé', r.code === 422);
  r = await m.poster(s, { faire: 'acte', titre: 'Signées', auteur: 'A. Essai, maire', verifie: '1', pdf }); verifier('acte en ligne', r.code === 303, r.code);
  r = await h.demander('/acte/1'); verifier('acte téléchargeable', r.texte.startsWith('%PDF-') && r.tetes.get('content-type') === 'application/pdf');
  r = await h.demander('/conseil'); verifier('date et auteur affichés', r.texte.includes('Mis en ligne le') && r.texte.includes('A. Essai, maire'));
  await m.poster(s, { faire: 'pv', pv_arrete: jour(-1) });
  r = await m.demander('/gestion'); verifier('rappel du procès-verbal', r.texte.includes('Publier le procès-verbal'));
  r = await h.demander('/pv/1'); verifier('procès-verbal non publié introuvable', r.code === 404);

  // Messages et formulaires
  r = await h.poster('/mairie', { nom: 'Habitante', courriel: 'pas-un-courriel', message: 'Bonjour' }); verifier('courriel invalide refusé', r.code === 422 && r.texte.includes('courriel valide'));
  r = await h.poster('/mairie', { nom: 'Habitante', courriel: 'h@exemple.fr', message: 'Le lampadaire <b>clignote</b>' }); verifier('message transmis', r.code === 303, r.code);
  r = await m.demander('/gestion/messages'); verifier('message protégé', r.texte.includes('&lt;b&gt;clignote'));
  await h.poster('/mairie', { nom: 'Robot', courriel: 'r@exemple.fr', message: 'pub', site_web: 'x' });
  r = await m.demander('/gestion/messages'); verifier('robot écarté', !r.texte.includes('Robot'));
  r = await h.demander('/salles'); verifier('pas de page de location sans salle', r.code === 404);

  // Réglages
  const hor = {}; for (let i = 0; i < 7; i++) { hor[`h${i}_0_d`] = '00:00'; hor[`h${i}_0_f`] = '23:59'; }
  r = await m.poster('/gestion/reglages', { ...hor, adresse: '1 rue', telephone: '03', courriel: 'a@exemple.fr' }); verifier('réglages', r.code === 303, r.code);
  r = await h.demander('/'); verifier('mairie ouverte', r.texte.includes('est ouverte'));
  r = await m.poster('/gestion/reglages', { ...hor, h0_0_d: '18:00', h0_0_f: '09:00' }); verifier('horaires inversés refusés', r.code === 422);

  // Élus et salle
  const base = { ...hor, adresse: '1 rue', telephone: '03', courriel: 'a@exemple.fr', elus: 'Claire Dupont, maire\nPaul Petit' };
  const foyer = { active: '1', nom: 'Foyer', places: '80', tarifs: 'Habitant : 120\nAssociation : 40 €', cautions: 'Caution : 200', vaisselle: '15', conditions: '- Nettoyer' }, N = '/gestion/salles/nouvelle';
  r = await m.poster(N, { ...foyer, tarifs: 'gratuit' }); verifier('tarif illisible refusé', r.code === 422);
  r = await m.poster('/gestion/reglages', base); verifier('élus réglés', r.code === 303, r.code);
  r = await m.poster(N, foyer); verifier('salle créée', r.code === 303, r.code);
  r = await h.demander('/salles'); verifier('une seule salle : sa page s’ouvre directement', r.code === 200 && r.texte.includes('Foyer') && r.texte.includes('80 personnes'), r.code);
  r = await m.poster(N, { ...foyer, nom: 'Foyer', tarifs: 'Tous : 60' }); verifier('deuxième salle, même nom', r.code === 303, r.code);
  r = await h.demander('/salles'); verifier('les deux salles sont proposées', r.texte.includes('/salles/foyer"') && r.texte.includes('/salles/foyer-2"'));
  r = await m.poster(N, { ...foyer, active: '', nom: 'Grange' }); r = await h.demander('/salles/grange'); verifier('salle masquée introuvable', r.code === 404, r.code);
  r = await h.demander('/mairie'); verifier('élus affichés par fonction', r.texte.includes('<h3>Maire</h3>') && r.texte.includes('Paul Petit'));
  const J = jour(40), dem = { jour: J, tarif: '0', vaisselle: '1', nom: 'Anne', courriel: 'anne@exemple.fr' };
  r = await h.poster('/salles/foyer', { ...dem, jour: jour(-1) }, `/salles/foyer?jour=${J}`); verifier('jour passé refusé', r.code === 422);
  for (const nom of ['Anne', 'Bruno']) { r = await h.poster('/salles/foyer', { ...dem, nom }, `/salles/foyer?jour=${J}`); verifier(`demande de ${nom}`, r.code === 303, r.code); }
  r = await h.demander('/salles/foyer'); verifier('une demande ne bloque pas le jour', r.texte.includes(`jour=${J}#`) && !r.texte.includes('Anne'));
  await m.poster('/gestion/salle/1', { faire: 'accepter' });
  r = await m.demander('/gestion/salle/1/contrat'); verifier('contrat calculé', r.texte.includes('135 €') && r.texte.includes('Claire Dupont'));
  r = await h.demander('/salles/foyer'); verifier('jour pris, sans nom', !r.texte.includes(`jour=${J}#`) && !r.texte.includes('Anne'));
  await m.poster('/gestion/salle/2', { faire: 'accepter' }); r = await m.demander('/gestion/salle/2'); verifier('double réservation empêchée', r.texte.includes('Demande reçue</p>'));
  r = await h.poster('/salles/foyer', dem, '/mairie'); verifier('demande sur un jour pris refusée', r.code === 422);
  await m.poster('/gestion/salle/1', { faire: 'signer' }); r = await m.demander('/gestion/salle/1'); verifier('contrat signé', r.texte.includes('Contrat signé'));
  await m.poster('/gestion/salle/1', { faire: 'annuler' }); r = await h.demander('/salles/foyer'); verifier('annulation libère le jour', r.texte.includes(`jour=${J}#`));

  // Deux salles, deux calendriers
  await h.poster('/salles/foyer', dem, `/salles/foyer?jour=${J}`); await m.poster('/gestion/salle/3', { faire: 'accepter' });
  r = await h.demander('/salles/foyer'); const f2 = await h.demander('/salles/foyer-2'); verifier('le jour pris dans une salle reste libre dans l’autre', !r.texte.includes(`jour=${J}#`) && f2.texte.includes(`jour=${J}#`));
  r = await h.poster('/salles/foyer-2', { ...dem, vaisselle: '' }, `/salles/foyer-2?jour=${J}`); verifier('demande pour la deuxième salle', r.code === 303, r.code);
  await m.poster('/gestion/salle/4', { faire: 'accepter' }); r = await m.demander('/gestion/salle/4/contrat'); verifier('le contrat suit les tarifs de sa salle', r.texte.includes('60 €') && !r.texte.includes('120 €'));
  r = await m.poster('/gestion/salle', { salle: '2', jour: J, nom: 'École' }); verifier('bloquer un jour déjà pris refusé', r.code === 422, r.code);
  await m.poster('/gestion/salles/2', { faire: 'supprimer' }); r = await h.demander('/salles/foyer-2'); verifier('salle avec réservations jamais supprimée', r.code === 200, r.code);
  await m.poster('/gestion/salles/3', { faire: 'supprimer' }); r = await m.demander('/gestion/salles/3'); verifier('salle sans réservation supprimée', r.code === 404, r.code);

  // Photos
  const idPhoto = async () => [...(await m.demander('/gestion/photos')).texte.matchAll(/gestion\/photos\/(\d+)"/g)].map(q => +q[1]);
  const avant = await idPhoto();
  r = await m.poster('/gestion/photos', { 'photos[]': new Blob([image]) }); const apres = await idPhoto(), p = apres.find(q => !avant.includes(q)); verifier('photo ajoutée à la photothèque', !!p, [r.code, avant, apres]);
  await m.poster('/gestion/photos', { 'photos[]': new Blob(['<?php echo 1;']) }); verifier('fausse photo écartée de la photothèque', (await idPhoto()).length === apres.length);
  await m.poster(`/gestion/photos/${p}`, { fx: '900', fy: '20', legende: 'Le <b>lavoir</b>', auteur: 'P. Essai' });
  await m.poster(`/gestion/photos/${p}`, { faire: 'accueil' });
  r = await h.demander('/'); verifier('photo d’accueil et légende protégée', r.texte.includes('Le &lt;b&gt;lavoir') && !r.texte.includes('<b>lavoir'));
  r = await h.demander('/mentions'); verifier('auteur de la photo cité', r.texte.includes('P. Essai'));
  await m.poster(`/gestion/photos/${p}`, { faire: 'supprimer' }); verifier('photo utilisée jamais supprimée', (await idPhoto()).includes(p));

  // Apparence
  const A = '/gestion/apparence', app = { origine: 'choisies', c1: '#7a1f3d', c2: '#b9cf6a', ambiance: 'jour', voir_semaine: '1', a0_titre: 'Ma touche', a0_vers: 'conseil' };
  r = await m.poster(A, { ...app, c1: 'red;}' }); verifier('couleur invalide refusée', r.code === 422, r.code);
  r = await m.poster(A, { ...app, a0_vers: 'site', a0_site: 'javascript:alert(1)' }); verifier('adresse de touche dangereuse refusée', r.code === 422, r.code);
  r = await m.poster(A, { ...app, a0_vers: '../../etc' }); verifier('destination inconnue refusée', r.code === 422, r.code);
  const css0 = (await h.demander('/couleurs.css')).texte;
  r = await m.poster(A, app); verifier('apparence enregistrée', r.code === 303, r.code);
  r = await h.demander('/couleurs.css'); verifier('couleurs changées', r.texte !== css0 && r.tetes.get('content-type').startsWith('text/css'));
  r = await h.demander('/'); verifier('touche et sections choisies', r.texte.includes('Ma touche') && r.texte.includes('Les sept prochains jours') && !r.texte.includes('<h2>Actualités'));
  r = await h.demander('/couleurs.css?c=%7D*%7B&d=zz&a=x'); verifier('aperçu : valeurs invalides ignorées', r.code === 200 && !r.texte.includes('}*{') && !r.texte.includes('zz'));

  // Contrastes : 4,5 au moins, sur des couleurs très diverses et les trois ambiances
  const lum = q => [1, 3, 5].map(i => parseInt(q.slice(i, i + 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((a, v, i) => a + v * [.2126, .7152, .0722][i], 0);
  const ctr = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((u, v) => v - u); return (x + .05) / (y + .05); };
  const teintes = ['000000', 'ffffff', '808080', 'ff0000', '00ff00', '0000ff', 'ffff00', '00ffff', 'ff00ff', '7a1f3d', 'e3b23c', '8fd0c8'], paires = [['sur-sol', 'sol'], ['sur-sol', 'sol-2'], ['doux', 'sol'], ['doux', 'sol-2'], ['eclat', 'sol'], ['nuit', 'vive'], ['encre', '#ffffff'], ['gris', '#ffffff'], ['gris', 'voile'], ['encre', 'voile'], ['commune', '#ffffff'], ['commune', 'voile'], ['pale', 'nuit']];
  let pire = [99], couples = 0;
  const calcul = spawnSync(php, ['-r', `require 'app/noyau.php'; $t = explode(' ', $argv[1]); $r = []; foreach ($t as $c) foreach ($t as $d) foreach (array_keys(AMBIANCES) as $a) $r[] = [$c, $d, $a, palette("#$c", "#$d", $a)]; echo json_encode($r);`, teintes.join(' ')], { cwd: racine, encoding: 'utf8', env: { ...process.env, KOMUNAE_DONNEES: dossier } });
  for (const [c, d, a, v] of JSON.parse(calcul.stdout)) for (const [x, y] of paires) { const n = ctr(v[x], v[y] || y); couples++; if (n < pire[0]) pire = [n, x, y, c, d, a]; }
  verifier('textes lisibles quelles que soient les couleurs', pire[0] >= 4.5 && couples === 432 * paires.length, [couples, ...pire].join(' '));

  // Export, chemins, connexion
  r = await m.poster('/gestion/export', { faire: 'export' }, '/gestion/reglages'); verifier('archive', r.texte.startsWith('PK') && r.texte.includes('contenu.html') && r.texte.includes('donnees.json'));
  verifier('pas de mot de passe dans l’archive', !r.texte.includes('$2y$'));
  { // Comptes, rôles, mots de passe
  const local = !process.env.BASE, boite = join(dossier, 'courriels');
  const courriels = () => readdirSync(boite).sort().map(f => readFileSync(join(boite, f), 'utf8')), dernier = () => courriels().at(-1) || '';
  const lienDans = t => t.match(/\/gestion\/acces\/[a-f0-9]{64}/)?.[0];
  // Modules de gestion : éteints par défaut, activés un par un
  r = await h.demander('/signaler'); verifier('module éteint : page absente du site', r.code === 404, r.code);
  r = await h.demander('/arretes'); verifier('arrêtés éteints : page absente du site', r.code === 404, r.code);
  r = await m.demander('/gestion/cimetiere'); verifier('module éteint : absent de l\'espace mairie', r.code === 404, r.code);
  r = await m.demander('/gestion'); verifier('mode simple : menu court', !r.texte.match(/<nav.*?<\/nav>/s)[0].includes('gestion/apparence') && r.texte.includes('Mode avancé'));
  await m.poster('/gestion/mode', { faire: 'avance' }, '/gestion'); r = await m.demander('/gestion'); verifier('mode avancé : menu complet', r.texte.match(/<nav.*?<\/nav>/s)[0].includes('gestion/apparence') && r.texte.includes('Mode simple'));
  for (const o of ['signalements', 'arretes', 'cimetiere', 'materiel', 'lettre']) await m.poster('/gestion/modules', { module: o, faire: 'activer' });
  r = await m.demander('/gestion/modules'); verifier('cinq modules activés, en plus de « Se soigner » allumé d\'office', (r.texte.match(/Éteindre/g) || []).length === 6);
  { const v = new Visiteur();
    r = await v.poster('/signaler', { categorie: 'eclairage', lieu: '', texte: 'x', nom: 'Luc', courriel: 'luc@exemple.fr' }); verifier('signalement sans lieu refusé', r.code === 422, r.code);
    r = await v.poster('/signaler', { categorie: 'eclairage', lieu: 'Devant <b>la mairie</b>', texte: 'Lampadaire <script>x</script> éteint', nom: 'Luc Secret', courriel: 'luc@exemple.fr' }); verifier('signalement reçu', r.code === 303 && /\/signalement\/[a-f0-9]{16}$/.test(r.vers), r.vers);
    const suivi = r.vers; r = await new Visiteur().demander(suivi); verifier('page de suivi : ni nom, ni courriel, ni balise', r.code === 200 && r.texte.includes('Reçu par la mairie') && !r.texte.includes('Luc Secret') && !r.texte.includes('luc@exemple.fr') && !r.texte.includes('<script>x') && r.tetes.get('x-robots-tag') === 'noindex');
    r = await new Visiteur().demander('/signalement/0123456789abcdef'); verifier('suivi inconnu introuvable', r.code === 404);
    r = await m.demander('/gestion'); verifier('signalement annoncé à l\'accueil de la mairie', r.texte.includes('1 signalement'));
    r = await m.poster('/gestion/signalements/1', { etat: 'regle', reponse: 'Ampoule changée', note: 'vu avec le SIVU', prevenir: '1' }); verifier('signalement traité', r.code === 303, r.code);
    r = await new Visiteur().demander(suivi); verifier('suivi mis à jour, note interne cachée', r.texte.includes('Réglé') && r.texte.includes('Ampoule changée') && !r.texte.includes('SIVU'));
    if (!process.env.BASE) { const c = readdirSync(join(dossier, 'courriels')).sort().map(f => readFileSync(join(dossier, 'courriels', f), 'utf8')).at(-1); verifier('habitant prévenu de la réponse', c.includes('À : luc@exemple.fr') && c.includes('Ampoule changée') && c.includes(B + suivi), c); }
  }
  r = await m.poster('/gestion/arretes', { numero: '2027-001', jour: jour(-3), objet: 'Faux', nature: 'arrete', publier: '1', pdf: new Blob(['<?php echo 1;']) }); verifier('faux PDF refusé au registre', r.code === 422, r.code);
  r = await m.poster('/gestion/arretes', { numero: '2027-001', jour: jour(-3), objet: 'Circulation <i>interdite</i> rue Haute', nature: 'arrete', publier: '1', pdf }); verifier('arrêté ajouté et publié', r.code === 303, r.code);
  r = await m.poster('/gestion/arretes', { numero: '2027-002', jour: jour(-2), objet: 'Pas encore public', nature: 'decision', pdf }); verifier('acte gardé hors ligne', r.code === 303, r.code);
  r = await h.demander('/arretes'); verifier('registre public : l\'acte publié seulement, texte protégé', r.texte.includes('2027-001') && r.texte.includes('Circulation &lt;i&gt;') && !r.texte.includes('2027-002'));
  r = await h.demander('/arrete/1'); verifier('PDF de l\'arrêté servi', r.code === 200 && r.tetes.get('content-type') === 'application/pdf');
  r = await h.demander('/arrete/2'); verifier('PDF de l\'acte hors ligne fermé', r.code === 404, r.code);
  await m.poster('/gestion/arretes/1', { faire: 'retirer' }, '/gestion/arretes'); r = await h.demander('/arrete/1'); verifier('acte retiré : PDF fermé', r.code === 404, r.code);
  r = await m.poster('/gestion/cimetiere/nouvelle', { emplacement: 'Carré A, tombe 4', genre: 'caveau', titulaire: 'Famille Durand', debut: jour(-10800), duree: '30' }); verifier('concession ajoutée', r.code === 303 && r.vers.endsWith('/gestion/cimetiere/1'), r.vers);
  r = await m.poster('/gestion/cimetiere/nouvelle', { emplacement: 'Carré B', genre: 'terre', titulaire: 'Famille Petit', perpetuelle: '1' }); verifier('concession perpétuelle', r.code === 303, r.code);
  r = await m.poster('/gestion/cimetiere/nouvelle', { emplacement: 'Carré C', genre: 'terre', titulaire: 'Sans durée' }); verifier('concession sans durée refusée', r.code === 422, r.code);
  await m.poster('/gestion/cimetiere/1', { faire: 'defunt', nom: 'Marie Durand', naissance: '1931', deces: '2019' });
  r = await m.demander('/gestion/cimetiere?q=marie'); verifier('recherche par le nom d\'un défunt', r.texte.includes('Carré A, tombe 4') && !r.texte.includes('Carré B'));
  r = await m.demander('/gestion/cimetiere?vue=echeances'); verifier('échéances de l\'année', r.texte.includes('Carré A, tombe 4') && !r.texte.includes('Carré B'));
  r = await m.demander('/gestion'); verifier('échéance annoncée à l\'accueil de la mairie', r.texte.includes('1 concession à renouveler'));
  await m.poster('/gestion/cimetiere/1', { faire: 'renouveler' }); r = await m.demander('/gestion/cimetiere?vue=echeances'); verifier('renouvellement', !r.texte.includes('Carré A, tombe 4'));
  r = await m.poster('/gestion/materiel', { faire: 'ajouter', nom: 'Tables pliantes', quantite: '10', note: 'À retirer à l\'atelier' }); verifier('matériel ajouté', r.code === 303, r.code);
  { const v = new Visiteur(), qui = { materiel: '1', nom: 'Asso des fêtes', courriel: 'asso@exemple.fr' };
    r = await v.poster('/materiel', { ...qui, quantite: '12', debut: jour(10), fin: jour(12) }); verifier('prêt au-delà du stock refusé', r.code === 422 && r.texte.includes('reste que 10'), r.code);
    r = await v.poster('/materiel', { ...qui, quantite: '1', debut: jour(5), fin: jour(3) }); verifier('dates inversées refusées', r.code === 422, r.code);
    r = await v.poster('/materiel', { ...qui, quantite: '6', debut: jour(10), fin: jour(12) }); verifier('demande de prêt reçue', r.code === 303, r.code);
    r = await m.demander('/gestion'); verifier('demande de matériel annoncée à l\'accueil', r.texte.includes('1 demande de matériel'));
    r = await m.poster('/gestion/materiel/1', { faire: 'accepter' }, '/gestion/materiel'); verifier('prêt accepté', r.code === 303, r.code);
    if (local) verifier('demandeur prévenu', dernier().includes('À : asso@exemple.fr') && dernier().includes('acceptée') && dernier().includes('6 × Tables pliantes'), dernier());
    r = await v.poster('/materiel', { ...qui, quantite: '6', debut: jour(11), fin: jour(11) }); verifier('stock restant calculé sur les dates', r.code === 422 && r.texte.includes('reste que 4'), r.code);
    r = await v.poster('/materiel', { ...qui, quantite: '6', debut: jour(13), fin: jour(14) }); verifier('mêmes tables, autres dates : accepté', r.code === 303, r.code);
    r = await m.poster('/gestion/materiel/1', { faire: 'rendu' }, '/gestion/materiel'); r = await v.poster('/materiel', { ...qui, quantite: '10', debut: jour(10), fin: jour(12) }); verifier('une fois rendu, le stock revient', r.code === 303, r.code);
  }
  { const v = new Visiteur();
    r = await v.poster('/lettre', { courriel: 'pas-bon' }); verifier('lettre : courriel invalide refusé', r.code === 422, r.code);
    r = await v.poster('/lettre', { courriel: 'habitant@exemple.fr' }); verifier('lettre : inscription demandée', r.code === 303, r.code);
    r = await m.demander('/gestion/lettre'); verifier('lettre : un inscrit non confirmé ne compte pas', r.texte.includes('0 abonné'));
    if (local) {
      const cle = dernier().match(/\/lettre\/([a-f0-9]{32})/)?.[1]; verifier('lettre : courriel de confirmation', dernier().includes('À : habitant@exemple.fr') && !!cle);
      r = await v.demander('/lettre/' + cle); verifier('lettre : page de confirmation', r.texte.includes('Confirmer mon inscription'));
      await v.poster('/lettre/' + cle, { faire: 'confirmer' }); r = await m.demander('/gestion/lettre'); verifier('lettre : inscription confirmée', r.texte.includes('1 abonné'));
      const n = courriels().length; r = await v.poster('/lettre', { courriel: 'habitant@exemple.fr' }); verifier('lettre : déjà inscrit, même réponse et aucun courriel', r.code === 303 && courriels().length === n);
      r = await m.poster('/gestion/lettre', { faire: 'envoyer', sujet: 'Lettre de janvier', texte: 'Bonjour à tous.' }); verifier('lettre envoyée', r.code === 303, r.code);
      verifier('lettre reçue, avec le lien pour se désinscrire', dernier().includes('À : habitant@exemple.fr') && dernier().includes('Sujet : Lettre de janvier') && dernier().includes(B + '/lettre/' + cle), dernier());
      await v.poster('/lettre/' + cle, { faire: 'quitter' }); r = await m.demander('/gestion/lettre'); verifier('lettre : désinscription', r.texte.includes('0 abonné'));
      r = await v.demander('/lettre/' + cle); verifier('lettre : adresse effacée', r.code === 404, r.code);
      r = await m.demander('/gestion/reglages'); verifier('adresses des abonnés absentes de la liste des courriels', !r.texte.includes('habitant@exemple.fr'));
    }
  }
  for (const c of ['/cimetiere', '/gestion/materiel', '/gestion/lettre', '/gestion/cimetiere/1', '/gestion/signalements/1', '/gestion/arretes', '/gestion/modules']) { r = await h.demander(c); verifier(`${c} fermé au public`, r.code === 404 || (r.texte.includes('name="mdp"') && !r.texte.includes('Durand') && !r.texte.includes('Luc')), r.code); }
  r = await new Visiteur().demander('/mairie', { method: 'POST', body: new URLSearchParams({ jeton: '', nom: 'Pirate', courriel: 'p@exemple.fr', message: 'sans jeton' }) }); verifier('jeton vide refusé sur un formulaire public', r.code === 403, r.code);
  r = await new Visiteur().demander('/gestion', { method: 'POST', body: new URLSearchParams({ jeton: '', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }) }); verifier('connexion forcée depuis un autre site refusée', r.code === 403, r.code);
  { const q = new Visiteur(), j1 = await q.jeton('/gestion'); r = await q.poster('/gestion', { courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }); verifier('le jeton change à la connexion', r.code === 303 && j1 !== await q.jeton('/gestion/moi')); }
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Liens', texte: 'Voir https://exemple.fr/?a=b@c.fr ou écrire à mairie@exemple.fr' });
  r = await h.demander('/actualites/' + (await h.demander('/actualites')).texte.match(/actualites\/(\d+)/)[1]); verifier('adresses et courriels cliquables, sans lien dans le lien', r.texte.includes('href="https://exemple.fr/?a=b@c.fr"') && r.texte.includes('href="mailto:mairie@exemple.fr"') && !r.texte.includes('?a=<a'), r.texte.match(/<main.*main>/s)?.[0].slice(0, 600));
  r = await m.poster('/gestion/conseil', { jour: jour(40), heure: ':<s>' }); verifier('heure de séance contrôlée', r.code !== 303 && r.texte.includes('pas valide'), r.code);
  r = await m.demander('/gestion/comptes'); verifier('page des comptes', r.code === 200 && r.texte.includes('Inviter une personne') && r.texte.includes('(vous)'));
  r = await m.poster('/gestion/comptes', { faire: 'inviter', nom: 'Paul Redac', courriel: 'paul@exemple.fr', role: 'redacteur' }); verifier('invitation', r.code === 303, r.code);
  r = await m.demander('/gestion/comptes'); const lien = lienDans(r.texte); verifier('lien d\'invitation montré au responsable', !!lien);
  r = await m.demander('/gestion/comptes'); verifier('lien montré une seule fois', !lienDans(r.texte) && r.texte.includes('invitation en attente'));
  if (local) verifier('invitation partie par courriel, à l\'adresse du site', dernier().includes('À : paul@exemple.fr') && dernier().includes(B + lien));
  const p = new Visiteur();
  r = await p.poster('/gestion', { courriel: 'paul@exemple.fr', mdp: '' }); verifier('compte invité sans mot de passe : entrée impossible', r.code === 422);
  r = await p.poster(lien, { mdp: 'court', mdp2: 'court' }); verifier('invité : mot de passe court refusé', r.code === 422);
  r = await p.poster(lien, { mdp: 'paul redac 2027', mdp2: 'paul redac 2027' }); verifier('invité : mot de passe trop proche du nom refusé', r.code === 422 && r.texte.includes('ressemble'));
  r = await p.poster(lien, { mdp: '123456789012', mdp2: '123456789012' }); verifier('invité : suite de chiffres refusée', r.code === 422 && r.texte.includes('deviner'));
  r = await p.poster(lien, { mdp: 'la grotte et le lavoir', mdp2: 'la grotte et le lavoir' }); verifier('invité entré', r.code === 303, r.code);
  r = await new Visiteur().demander(lien); verifier('lien d\'invitation à usage unique', r.code === 410, r.code);
  r = await p.demander('/gestion'); verifier('rédacteur : accueil réduit', r.texte.includes('Publier une actualité') && !r.texte.includes('gestion/reglages') && !r.texte.includes('gestion/messages') && !r.texte.includes('gestion/salle/'), r.texte.match(/<nav.*?<\/nav>/s)?.[0]);
  for (const c of ['reglages', 'comptes', 'messages', 'salle', 'conseil', 'apparence', 'salles/nouvelle', 'modules', 'signalements/1', 'arretes', 'cimetiere/1', 'materiel', 'lettre']) { r = await p.demander('/gestion/' + c); verifier(`/gestion/${c} fermé au rédacteur`, r.code === 403, r.code); }
  r = await p.poster('/gestion/export', { faire: 'export' }, '/gestion'); verifier('archive fermée au rédacteur', r.code === 403 && !r.texte.startsWith('PK'));
  r = await p.poster('/gestion/ouvrir', { faire: 'fermer' }, '/gestion'); verifier('fermeture du site refusée au rédacteur', r.code === 403);
  r = await p.poster('/gestion/comptes', { faire: 'role', id: '2', role: 'responsable' }, '/gestion'); verifier('un rédacteur ne se promeut pas', r.code === 403);
  r = await p.demander('/gestion/publier?type=actu'); verifier('rédacteur : peut publier', r.code === 200);
  { const hero = async () => (await h.demander('/')).texte.match(/class="territoire.*?<\/svg>/s)?.[0]; const avant = await hero(); r = await p.poster('/gestion/photos/1', { faire: 'accueil' }); verifier('rédacteur : ne change pas la photo d\'accueil', !!avant && avant === await hero()); }
  r = await m.poster('/gestion/comptes', { faire: 'fermer', id: '1' }); r = await m.demander('/gestion/comptes'); verifier('un responsable ne ferme pas son propre accès', r.code === 200 && r.texte.includes('(vous)'));
  r = await m.poster('/gestion/comptes', { faire: 'renvoyer', id: '2' }); r = await m.demander('/gestion/comptes'); verifier('pas de lien d\'entrée pour un compte déjà actif', !lienDans(r.texte));
  r = await m.poster('/gestion/moi', { nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'encore une phrase longue', mdp2: 'encore une phrase longue', actuel: 'faux' }); verifier('changer de mot de passe demande l\'actuel', r.code === 422);

  { // Double authentification
    const octets = s => Buffer.from([...s].map(c => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('').match(/.{8}/g).map(b => parseInt(b, 2)));
    const totp = (s, pas) => { const b = Buffer.alloc(8); b.writeBigUInt64BE(BigInt(pas)); const h = createHmac('sha1', octets(s)).update(b).digest(), o = h[19] & 15; return String((h.readUInt32BE(o) & 0x7fffffff) % 1e6).padStart(6, '0'); };
    let mdp = 'deux verrous valent mieux'; const dora = () => ({ courriel: 'dora@exemple.fr', mdp });
    await m.poster('/gestion/comptes', { faire: 'inviter', nom: 'Dora Facteur', courriel: 'dora@exemple.fr', role: 'responsable' }); const ld = lienDans((await m.demander('/gestion/comptes')).texte);
    const d = new Visiteur(); await d.poster(ld, { mdp, mdp2: mdp });
    r = await d.demander('/gestion/double'); const secret = r.texte.match(/<code>([A-Z2-7 ]{30,})<\/code>/)?.[1].replace(/ /g, ''); verifier('double authentification : clé et QR code proposés', !!secret && r.texte.includes('<svg class="qr"'), r.code);
    r = await d.poster('/gestion/double', { actuel: mdp, code: '000000' }); verifier('activation : mauvais code refusé', r.code === 422, r.code);
    const pas0 = Math.floor(Date.now() / 30000);
    r = await d.poster('/gestion/double', { actuel: 'pas le bon', code: totp(secret, pas0) }); verifier('activation : mot de passe exigé', r.code === 422, r.code);
    r = await d.poster('/gestion/double', { actuel: mdp, code: totp(secret, pas0) }); verifier('double authentification activée', r.code === 303, r.code);
    r = await d.demander('/gestion/double'); const secours = [...r.texte.matchAll(/<code>([a-f0-9]{4}-[a-f0-9]{4})<\/code>/g)].map(x => x[1]); verifier('huit codes de secours montrés', secours.length === 8, secours.length);
    r = await d.demander('/gestion/double'); verifier('codes de secours montrés une seule fois', !/<code>[a-f0-9]{4}-[a-f0-9]{4}<\/code>/.test(r.texte));
    const e = new Visiteur(); r = await e.poster('/gestion', dora()); verifier('après le mot de passe, le code est demandé', r.code === 303 && r.vers === '/gestion/code', r.vers);
    r = await e.demander('/gestion/comptes'); verifier('sans le code, pas d\'entrée', r.texte.includes('name="mdp"') && !r.texte.includes('Inviter une personne'));
    r = await e.poster('/gestion/code', { code: '123456' }); verifier('mauvais code refusé', r.code === 422, r.code);
    r = await e.poster('/gestion/code', { code: totp(secret, pas0) }); verifier('code déjà servi refusé', r.code === 422, r.code);
    r = await e.poster('/gestion/code', { code: totp(secret, pas0 + 1) }); verifier('bon code : entrée', r.code === 303 && r.vers === '/gestion', r.vers);
    const f = new Visiteur(); await f.poster('/gestion', dora()); r = await f.poster('/gestion/code', { code: secours[0] }); verifier('code de secours accepté', r.code === 303 && r.vers === '/gestion', r.code);
    const f2 = new Visiteur(); await f2.poster('/gestion', dora()); r = await f2.poster('/gestion/code', { code: secours[0] }); verifier('code de secours à usage unique', r.code === 422, r.code);
    if (local) { await new Visiteur().poster('/gestion/oubli', { courriel: 'dora@exemple.fr' }); const l = lienDans(dernier()), g = new Visiteur(); mdp = 'un nouveau verrou solide'; r = await g.poster(l, { mdp, mdp2: mdp }); verifier('le lien reçu par courriel ne dispense pas du code', r.code === 303 && r.vers === '/gestion/code', r.vers); }
    r = await m.demander('/gestion/comptes'); verifier('la double authentification se voit dans les comptes', r.texte.includes('Retirer la double authentification'));
    await m.poster('/gestion/comptes', { faire: 'sans2fa', id: '3' }); r = await new Visiteur().poster('/gestion', dora()); verifier('un responsable la retire pour un collègue : le mot de passe suffit', r.code === 303 && r.vers === '/gestion', r.vers);
    await m.poster('/gestion/comptes', { faire: 'fermer', id: '3' }); await m.poster('/gestion/comptes', { faire: 'supprimer', id: '3' });
  }

  // Mot de passe oublié
  const o = new Visiteur();
  r = await o.poster('/gestion/oubli', { courriel: 'inconnu@exemple.fr' }); const reponse = r.texte;
  r = await o.poster('/gestion/oubli', { courriel: 'essai@exemple.fr' }); verifier('même réponse, que le compte existe ou non', r.code === 200 && r.texte === reponse);
  if (local) {
    const l2 = lienDans(dernier()); verifier('courriel de mot de passe', dernier().includes('À : essai@exemple.fr') && dernier().includes(B + l2));
    const n = courriels().length;
    r = await o.poster('/gestion/oubli', { courriel: 'essai@exemple.fr' }); verifier('pas deux courriels coup sur coup', courriels().length === n);
    // une visite truquée (autre nom de site) ne doit pas faire partir un lien vers ce nom
    const x = new Visiteur(), j = await x.jeton('/gestion/oubli');
    await new Promise(fin => { const q = request({ host: '127.0.0.1', port: P, path: '/gestion/oubli', method: 'POST', headers: { Host: 'pirate.example', Cookie: Object.entries(x.biscuits).map(v => v.join('=')).join('; '), 'Content-Type': 'application/x-www-form-urlencoded' } }, a => { a.resume(); a.on('end', fin); }); q.end(`jeton=${j}&courriel=paul%40exemple.fr`); });
    verifier('lien toujours vers l\'adresse enregistrée', courriels().length === n + 1 && dernier().includes('À : paul@exemple.fr') && dernier().includes(B + '/gestion/acces/') && !dernier().includes('pirate'), dernier());
    r = await o.poster(l2, { mdp: 'une autre phrase longue', mdp2: 'une autre phrase longue' }); verifier('nouveau mot de passe choisi', r.code === 303, r.code);
    r = await m.demander('/gestion'); verifier('les autres sessions sont fermées', r.texte.includes('name="mdp"'));
    r = await new Visiteur().demander(l2); verifier('lien de mot de passe à usage unique', r.code === 410);
    r = await m.poster('/gestion', { courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }); verifier('ancien mot de passe refusé', r.code === 422);
    r = await m.poster('/gestion', { courriel: 'essai@exemple.fr', mdp: 'une autre phrase longue' }); verifier('reconnexion', r.code === 303);
    r = await new Visiteur().poster('/mairie', { nom: 'Jean', courriel: 'jean@exemple.fr', message: 'Contenu confidentiel' });
    { const alertes = courriels().filter(c => c.includes('Sujet : Un habitant a écrit')); verifier('responsable prévenu une fois, sans le contenu des messages', r.code === 303 && alertes.length === 1 && alertes[0].includes('À : essai@exemple.fr') && alertes[0].includes('/gestion/messages') && !/confidentiel|lampadaire|Jean|Habitante/.test(alertes[0]), alertes.join('\n---\n')); }

    // Entrer sans courriel
    const s = new Visiteur(), secours = { courriel: 'essai@exemple.fr', mdp: 'secours phrase longue', mdp2: 'secours phrase longue' };
    r = await s.poster('/gestion/secours', { mot: 'girouette-42', ...secours }); verifier('secours fermé sans fichier', r.code === 422 && !r.texte.includes('paul@'));
    writeFileSync(join(dossier, 'secours.txt'), 'girouette-42\n');
    r = await s.poster('/gestion/secours', { mot: 'girouette-43', ...secours }); verifier('secours : mauvais mot refusé', r.code === 422 && !r.texte.includes('paul@'));
    r = await s.poster('/gestion/secours', { mot: 'girouette-42', ...secours, courriel: 'qui@exemple.fr' }); verifier('secours : comptes rappelés seulement avec le bon mot', r.code === 422 && r.texte.includes('paul@exemple.fr'));
    r = await s.poster('/gestion/secours', { mot: 'girouette-42', ...secours }); verifier('secours : entrée', r.code === 303 && !existsSync(join(dossier, 'secours.txt')), r.code);
    r = await m.demander('/gestion'); verifier('secours : anciennes sessions fermées', r.texte.includes('name="mdp"'));
    r = await s.demander('/gestion/securite'); verifier('journal tenu', r.texte.includes('Entrée par le fichier de secours') && r.texte.includes('Compte créé pour Paul Redac'));
    const p2 = new Visiteur(); await p2.poster('/gestion', { courriel: 'paul@exemple.fr', mdp: 'la grotte et le lavoir' });
    r = await s.poster('/gestion/comptes', { faire: 'supprimer', id: '2' }); r = await p2.demander('/gestion'); verifier('un compte actif ne se supprime pas', r.texte.includes('Publier une actualité'));
    r = await s.poster('/gestion/comptes', { faire: 'fermer', id: '2' }); r = await p2.demander('/gestion'); verifier('accès fermé : session coupée tout de suite', r.texte.includes('name="mdp"'));
    // le numéro d'un compte supprimé ressert : l'ancienne session de Paul, restée ouverte, ne doit pas devenir celle de Nadia
    await s.poster('/gestion/comptes', { faire: 'supprimer', id: '2' });
    await s.poster('/gestion/comptes', { faire: 'inviter', nom: 'Nadia Maire', courriel: 'nadia@exemple.fr', role: 'responsable' });
    const l3 = lienDans((await s.demander('/gestion/comptes')).texte); r = await new Visiteur().poster(l3, { mdp: 'nadia arrive au conseil', mdp2: 'nadia arrive au conseil' });
    r = await p.demander('/gestion/comptes'); verifier('session d\'un compte supprimé : jamais celle du compte suivant', r.texte.includes('name="mdp"') && !r.texte.includes('(vous)'), r.code);
    r = await p.poster('/gestion', { courriel: 'paul@exemple.fr', mdp: 'la grotte et le lavoir' }); verifier('accès fermé : entrée refusée', r.code === 422);

    // Un geste lourd redemande le mot de passe quand il n'a pas été donné depuis un quart d'heure
    const seance = join(dossier, 'sessions', 'sess_' + s.biscuits.komunae);
    writeFileSync(seance, readFileSync(seance, 'utf8').replace(/confirme\|i:\d+;/, 'confirme|i:1;')); // comme si le mot de passe datait d'hier
    r = await s.poster('/gestion/comptes', { faire: 'inviter', nom: 'Trop Tard', courriel: 'tard@exemple.fr', role: 'redacteur' });
    verifier('comptes : le mot de passe est redemandé', r.code === 303 && r.vers === '/gestion/confirmer', `${r.code} ${r.vers}`);
    r = await s.demander('/gestion/comptes'); verifier('et le geste n\'est pas fait', r.code === 200 && !r.texte.includes('Trop Tard'));
    r = await s.poster('/gestion/export', { faire: 'export' }, '/gestion/reglages'); verifier('archive de tout le site : redemandé aussi', r.code === 303 && r.vers === '/gestion/confirmer' && !r.texte.startsWith('PK'), r.code);
    r = await s.poster('/gestion/securite', { double_exigee: 'libre', mdp_longueur: '16' }); verifier('règles de sécurité : redemandé aussi', r.code === 303 && r.vers === '/gestion/confirmer', r.code);
    r = await s.poster('/gestion/confirmer', { mdp: 'pas le bon' }); verifier('mauvais mot de passe refusé', r.code === 422 && r.texte.includes('pas le bon'), r.code);
    r = await s.poster('/gestion/confirmer', { mdp: 'secours phrase longue' }); verifier('bon mot de passe : retour à la page d\'où l\'on vient', r.code === 303 && r.vers === '/gestion/securite', `${r.code} ${r.vers}`);
    await s.poster('/gestion/comptes', { faire: 'inviter', nom: 'Trop Tard', courriel: 'tard@exemple.fr', role: 'redacteur' }); r = await s.demander('/gestion/comptes'); verifier('ensuite le geste passe', r.texte.includes('Trop Tard'));
    r = await s.poster('/gestion/comptes', { faire: 'inviter', nom: 'Faux Pont', courriel: 'reseau@komunae.invalid', role: 'responsable' }); verifier('l\'adresse réservée à la communauté de communes est refusée', r.code === 422, r.code);
    r = await s.poster('/gestion/comptes', { faire: 'inviter', nom: 'Saut De Ligne', courriel: '"a\r\nb"@exemple.fr', role: 'redacteur' }); verifier('un courriel avec guillemets ou saut de ligne est refusé', r.code === 422, r.code);

    // Un visiteur ne laisse aucun fichier de session : seuls les comptes de la mairie en ont une
    const seances = () => readdirSync(join(dossier, 'sessions')).length, avant = seances();
    for (const c of ['/', '/mairie', '/robots.txt', '/page-qui-n-existe-pas', '/actualites', '/gestion', '/gestion/oubli']) { await new Visiteur().demander(c); await (await fetch(B + c, { headers: { cookie: 'komunae=abcdef0123456789abcdef0123' }, redirect: 'manual' })).text(); }
    verifier('quatorze visites anonymes, dont sept avec un faux biscuit : aucun fichier de session de plus', seances() === avant, `${avant} puis ${seances()}`);
    const v = new Visiteur(); r = await v.demander('/mairie');
    verifier('le jeton d\'un visiteur tient dans un biscuit, sans session', /^[a-f0-9]{48}$/.test(v.biscuits['komunae-jeton'] || '') && !('komunae' in v.biscuits) && r.texte.includes(`name="jeton" value="${v.biscuits['komunae-jeton']}"`), Object.keys(v.biscuits).join(' '));
    r = await fetch(B + '/mairie', { method: 'POST', body: new URLSearchParams({ jeton: v.biscuits['komunae-jeton'], nom: 'x' }), redirect: 'manual' }); await r.text(); verifier('ce jeton ne vaut rien sans son biscuit', r.status === 403, r.status);
    r = await v.poster('/mairie', { nom: 'Jeanne Essai', courriel: 'jeanne@exemple.fr', message: 'Un message envoyé sans session.' }); verifier('son formulaire part', r.code === 303, r.code);
    r = await v.demander('/mairie'); verifier('le mot de retour s\'affiche, une seule fois', r.texte.includes('class="succes"') && !(await v.demander('/mairie')).texte.includes('class="succes"'));
    r = await fetch(B + '/mairie', { headers: { cookie: 'komunae-message=' + '0'.repeat(64) + '.Appelez%20le%200800' } }); verifier('un mot fabriqué de l\'extérieur ne s\'affiche pas', !(await r.text()).includes('Appelez le 0800'));
    verifier('toujours aucun fichier de session de plus', seances() === avant, `${avant} puis ${seances()}`);
  }

  }
  for (const c of ['/donnees/komunae.sqlite', '/app/noyau.php', '/image/..%2Fkomunae.sqlite', '/assets/../donnees/komunae.sqlite', '/demo/charger.php', '/nimporte/quoi/ici']) { r = await h.demander(c); verifier(`${c} inaccessible`, [403, 404].includes(r.code) && !r.texte.startsWith('SQLite'), r.code); }
  const x = new Visiteur(); let c;
  for (let i = 0; i < 9; i++) c = await x.poster('/gestion', { courriel: 'essai@exemple.fr', mdp: 'faux' });
  verifier('essais de connexion limités', c.texte.includes('Trop d\'essais') || c.texte.includes('Trop d&#039;essais'));
  await m.poster('/gestion/sortir', {}, '/gestion');
  r = await m.demander('/gestion/pages'); verifier('déconnexion', r.texte.includes('name="mdp"'));
  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
  // Reprise d'une base de la première version : la salle et ses réservations changent de place
  const ancien = mkdtempSync(join(tmpdir(), 'komunae-v1-'));
  const php1 = code => spawnSync(php, ['-r', code], { cwd: racine, encoding: 'utf8', env: { ...process.env, KOMUNAE_DONNEES: ancien } });
  php1(`$b = new PDO('sqlite:' . getenv('KOMUNAE_DONNEES') . '/komunae.sqlite'); $b->exec(file_get_contents('tests/version-1.sql'));`);
  const lu = php1(`require 'app/noyau.php'; $s = salles(true); echo json_encode([count($s), $s[0]['nom'] ?? '', $s[0]['tarifs'][0]['prix'] ?? 0, joursPris($s[0]['id'] ?? 0), valeur('PRAGMA user_version'), file_exists(donnees() . '/avant-version-2.sqlite'), reglage('salle'), valeur("SELECT count(*) FROM pragma_table_info('comptes') WHERE name IN ('role','actif','serie')")]);`);
  verifier('ancienne base reprise', lu.stdout.trim() === '[1,"Salle des fêtes",90,["2031-05-04"],11,true,null,3]'.replace('ê', '\\u00ea'), lu.stdout + lu.stderr);
  rmSync(ancien, { recursive: true, force: true });
} finally {
  serveur?.kill();
  if (serveur) await new Promise(r => serveur.once('exit', r));
  rmSync(dossier, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
