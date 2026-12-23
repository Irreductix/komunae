// Épreuve de la vitrine : node tests/epreuve-vitrine.mjs
// Installe une vitrine, fabrique de vrais aperçus depuis les données publiques, puis joue le visiteur et l'équipe. Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readFileSync, readdirSync, writeFileSync, utimesSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const dossier = mkdtempSync(join(tmpdir(), 'komunae-'));
const P = process.env.PORT || 8099, B = `http://127.0.0.1:${P}`;
const serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: racine, env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_COURRIELS: join(dossier, 'courriels') }, stdio: ['ignore', 'ignore', 'pipe'] });
mkdirSync(join(dossier, 'courriels'));
let journal = '';
serveur.stderr.on('data', d => journal += d);

let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };

class Visiteur {
  biscuits = {};
  async demander(c, o = {}) {
    const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
    for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); this.biscuits[k] = v; }
    return { code: r.status, vers: r.headers.get('location'), tetes: r.headers, texte: await r.text() };
  }
  async jeton(c) { return (await this.demander(c)).texte.match(/name="jeton" value="(\w+)"/)?.[1]; }
  async poster(c, champs, page = c) {
    const f = new FormData();
    f.set('jeton', await this.jeton(page));
    for (const [k, v] of Object.entries(champs)) f.set(k, v);
    return this.demander(c, { method: 'POST', body: f });
  }
}
// Lire ou écrire dans une base, comme le ferait quelqu'un qui a la main sur le serveur.
const sql = (base, requete) => JSON.parse(spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $r = $b->query($argv[2]); echo json_encode($r ? $r->fetchAll(PDO::FETCH_NUM) : null);', base, requete], { encoding: 'utf8' }).stdout || 'null');
const racineBd = join(dossier, 'komunae.sqlite');

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const e = new Visiteur(), h = new Visiteur();
  const boite = join(dossier, 'courriels'), courriels = () => readdirSync(boite).sort().map(f => readFileSync(join(boite, f), 'utf8'));
  let r;

  // Installation
  r = await e.demander('/'); verifier('aucun lien vers la vitrine dans l\'installation d\'une mairie', !r.texte.includes('vitrine'));
  r = await e.demander('/?vitrine=1'); verifier('écran d\'installation de la vitrine', r.texte.includes('creer-vitrine'));
  r = await e.poster('/?vitrine=1', { etape: 'creer-vitrine', nom: 'Équipe', courriel: 'equipe@exemple.fr', mdp: 'court' }); verifier('mot de passe court refusé', r.code === 422, r.code);
  r = await e.poster('/?vitrine=1', { etape: 'creer-vitrine', nom: 'Équipe', courriel: 'equipe@exemple.fr', mdp: 'une phrase assez longue' }); verifier('vitrine créée', r.code === 303 && r.vers === '/gestion', r.code + ' ' + r.vers);
  r = await e.demander('/gestion'); verifier('espace de l\'équipe', r.code === 200 && r.texte.includes('Aucune demande') && r.texte.includes('Aperçus'));
  r = await h.demander('/?vitrine=1'); verifier('installation refermée', !r.texte.includes('creer-vitrine'));

  // La page d'accueil et la recherche
  r = await h.demander('/'); verifier('accueil de la vitrine', r.code === 200 && r.texte.includes('À quoi ressemblerait le site de votre commune') && !r.texte.includes('noindex'));
  r = await h.demander('/?q=Verny'); verifier('commune trouvée', r.texte.includes('name="code" value="57708"') && r.texte.includes('Moselle'));
  verifier('aucun lien ne fabrique un aperçu', !/href="[^"]*(commune|code)=57708/.test(r.texte));
  r = await h.demander('/?q=zzzzqqqq'); verifier('commune inconnue', r.texte.includes('Aucune commune trouvée'));
  r = await new Visiteur().demander('/', { method: 'POST', body: new URLSearchParams({ code: '57708' }) }); verifier('fabrication sans jeton refusée', r.code === 403, r.code);
  r = await h.poster('/', { code: '5742' }, '/?q=Verny'); verifier('code mal formé refusé', r.code === 422, r.code);
  verifier('rien n\'est fabriqué avant la demande', !existsSync(join(dossier, 'sites')));

  // Fabriquer un aperçu
  let t0 = Date.now();
  r = await h.poster('/', { code: '57708' }, '/?q=Verny'); verifier('aperçu de Verny fabriqué', r.code === 303 && r.vers === '/verny-57708/', r.code + ' ' + r.vers + ' ' + r.texte.slice(0, 300));
  console.log(`Aperçu de Verny fabriqué en ${((Date.now() - t0) / 1000).toFixed(1)} s`);
  t0 = Date.now();
  r = await new Visiteur().poster('/', { code: '57708' }, '/?q=Verny'); verifier('un aperçu existant ne se refabrique pas', r.code === 303 && r.vers === '/verny-57708/' && Date.now() - t0 < 3000, Date.now() - t0);
  verifier('un seul dossier', readdirSync(join(dossier, 'sites')).join() === 'verny-57708', readdirSync(join(dossier, 'sites')).join());
  verifier('pas de fiche oubliée', !readdirSync(dossier).some(f => /^fiche-/.test(f)), readdirSync(dossier).join());

  const v = new Visiteur();
  r = await v.demander('/verny-57708/');
  verifier('l\'aperçu est un vrai site', r.code === 200 && r.texte.includes('<h1') && r.texte.includes('Verny') && r.texte.includes('La mairie est'));
  verifier('bandeau : pas le site officiel', r.texte.includes('Ceci est un aperçu, pas le site officiel de la commune') && r.texte.includes('href="/tester?commune=57708"'));
  verifier('titre de l\'aperçu', r.texte.includes('<title>Aperçu du site de Verny</title>') && !r.texte.includes('site officiel de la commune</title>'), r.texte.match(/<title>.*?<\/title>/)?.[0]);
  verifier('caché aux moteurs de recherche', r.texte.includes('content="noindex, nofollow"') && r.tetes.get('x-robots-tag') === 'noindex, nofollow', r.tetes.get('x-robots-tag'));
  verifier('exemples marqués', r.texte.includes('Exemple : la salle des fêtes se réserve en ligne') && r.texte.includes('Exemple : marché des producteurs'));
  for (const p of ['actualites', 'mairie', 'conseil', 'salles', 'salles/salle-des-fetes', 'vie-pratique', 'materiel', 'signaler', 'lettre', 'accessibilite']) { r = await v.demander('/verny-57708/' + p); verifier('page ' + p, r.code === 200 && r.texte.includes('Ceci est un aperçu'), r.code); }
  verifier('aucun biscuit pour regarder, même les pages à formulaire', Object.keys(v.biscuits).length === 0 && !existsSync(join(dossier, 'sites', 'verny-57708', 'sessions')), Object.keys(v.biscuits).join());
  r = await v.demander('/verny-57708/mairie'); verifier('formulaires sans jeton dans un aperçu', !r.texte.includes('name="jeton"'));
  r = await v.demander('/verny-57708/mentions'); verifier('mentions : ni auteur ni éditeur', r.texte.includes('Un aperçu, pas un site officiel') && r.texte.includes('ni l\'auteur ni l\'éditeur'));
  r = await v.demander('/verny-57708/robots.txt'); verifier('robots de l\'aperçu', r.texte.includes('Disallow: /\n'));

  // Rien ne part d'un aperçu, personne n'y entre
  r = await v.demander('/verny-57708/gestion'); verifier('pas d\'espace mairie', r.code === 200 && r.texte.includes('n\'a pas d\'espace mairie') && !r.texte.includes('name="mdp"'));
  r = await v.demander('/verny-57708/gestion/oubli'); verifier('pas de mot de passe oublié', !r.texte.includes('name="courriel"') && r.texte.includes('n\'a pas d\'espace mairie'));
  r = await v.demander('/verny-57708/gestion/acces/' + 'a'.repeat(64)); verifier('pas de lien d\'accès', r.texte.includes('n\'a pas d\'espace mairie'));
  r = await v.poster('/verny-57708/mairie', { nom: 'Habitant', courriel: 'habitant@exemple.fr', message: 'Bonjour' }); verifier('message à la mairie arrêté', r.code === 403 && r.texte.includes('la mairie ne l\'a pas reçue'), r.code);
  r = await v.poster('/verny-57708/signaler', { categorie: 'voirie', lieu: 'Rue', texte: 'Trou', nom: 'Habitant', courriel: 'habitant@exemple.fr' }); verifier('signalement arrêté', r.code === 403, r.code);
  r = await v.poster('/verny-57708/lettre', { courriel: 'habitant@exemple.fr' }); verifier('inscription à la lettre arrêtée', r.code === 403, r.code);
  r = await v.poster('/verny-57708/gestion', { courriel: 'equipe@exemple.fr', mdp: 'une phrase assez longue' }, '/verny-57708/mairie'); verifier('connexion arrêtée', !r.vers && r.texte.includes('n\'a pas d\'espace mairie'), r.code + ' ' + r.vers);
  const bdVerny = join(dossier, 'sites', 'verny-57708', 'komunae.sqlite');
  verifier('rien d\'enregistré dans l\'aperçu', sql(bdVerny, 'SELECT (SELECT count(*) FROM messages) + (SELECT count(*) FROM signalements) + (SELECT count(*) FROM abonnes) + (SELECT count(*) FROM comptes)')[0][0] === 0);
  verifier('seul le courriel de bienvenue est parti, avec l\'adresse de l\'espace', courriels().length === 1 && courriels()[0].includes('Votre vitrine est prête') && courriels()[0].includes('/gestion') && courriels()[0].includes('À : equipe@exemple.fr'), courriels().length);

  // Je veux tester
  r = await v.demander('/tester?commune=57708'); verifier('formulaire prérempli', r.code === 200 && r.texte.includes('name="commune" type="text" value="Verny"'));
  r = await v.poster('/tester', { nom: 'Mme Exemple', qui: 'secretaire', commune: 'Verny', courriel: 'pas-un-courriel' }); verifier('courriel refusé', r.code === 422, r.code);
  r = await v.poster('/tester', { nom: 'Mme Exemple', qui: 'secretaire', commune: 'Verny', courriel: 'secretaire@exemple.fr', message: 'Nous n\'avons pas de site.' }); verifier('demande envoyée', r.code === 303 && r.vers === '/tester', r.code);
  r = await v.demander('/tester'); verifier('remerciement', r.texte.includes('votre demande est bien arrivée'));
  r = await new Visiteur().poster('/tester', { nom: 'Robot', commune: 'X', courriel: 'robot@exemple.fr', site_web: 'http://exemple.fr' }); verifier('robot écarté sans bruit', r.code === 303 && sql(racineBd, 'SELECT count(*) FROM demandes')[0][0] === 1);
  verifier('l\'équipe est prévenue, sans le message', courriels().length === 2 && courriels().at(-1).includes('Une commune veut tester') && courriels().at(-1).includes('À : equipe@exemple.fr') && !courriels().at(-1).includes('pas de site'), courriels().at(-1));
  r = await new Visiteur().poster('/tester', { nom: 'Malin', commune: 'X', courriel: 'a?subject=piege@exemple.fr' }, '/tester');
  r = await h.demander('/gestion'); verifier('demandes fermées au public', r.texte.includes('name="mdp"') && !r.texte.includes('Mme Exemple'));
  r = await e.demander('/gestion'); verifier('demande lue par l\'équipe', r.texte.includes('Mme Exemple') && r.texte.includes('secretaire@exemple.fr') && r.texte.includes('Secrétaire de mairie') && r.texte.includes('Nous n&#039;avons pas de site.'));
  verifier('une adresse ne préremplit pas le message', !r.texte.includes('mailto:a?subject') && (!r.texte.includes('Malin') || r.texte.includes('mailto:a%3Fsubject')), r.texte.match(/mailto:a[^"]*/)?.[0]);
  r = await e.poster('/gestion', { faire: 'lu', id: '1' }); verifier('demande marquée lue', r.code === 303 && sql(racineBd, 'SELECT lu FROM demandes')[0][0] === 1);
  r = await e.poster('/gestion/reglages', { faire: 'texte', texte: 'Écrivez-nous, la version 1.0 arrive.' }); r = await h.demander('/tester'); verifier('texte de la page modifiable', r.texte.includes('la version 1.0 arrive'));

  // Les limites
  r = await v.demander('/mentions'); verifier('mentions légales : la page existe et dit ce qui manque', r.code === 200 && (r.texte.match(/Pas encore renseigné/g) || []).length === 2 && r.texte.includes('CNIL'), r.code);
  r = await e.poster('/gestion/reglages', { faire: 'mentions', editeur: 'Équipe <b>Essai', hebergeur: 'Hébergeur Exemple' }); verifier('mentions légales enregistrées', r.code === 303, r.code);
  r = await v.demander('/mentions'); verifier('mentions légales affichées, sans balise active, en lien partout', r.texte.includes('Équipe &lt;b&gt;Essai') && r.texte.includes('Hébergeur Exemple') && !r.texte.includes('Pas encore renseigné') && (await v.demander('/')).texte.includes('/mentions">Mentions légales</a>') && (await v.demander('/tester')).texte.includes('/mentions">En savoir plus</a>'));
  r = await e.demander('/gestion/apercus'); verifier('liste des aperçus', r.texte.includes('href="/verny-57708/"') && r.texte.includes('1 aperçu'));
  verifier('visites comptées', sql(racineBd, 'SELECT vues FROM apercus')[0][0] >= 1);
  sql(racineBd, `INSERT INTO tentatives SELECT '127.0.0.1', 'apercu', strftime('%s','now') FROM (SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7)`);
  r = await h.poster('/', { code: '57057' }, '/?q=Verny'); verifier('trop d\'aperçus depuis une connexion', r.code === 429 && !existsSync(join(dossier, 'sites', 'bechy-57057')), r.code);
  sql(racineBd, `DELETE FROM tentatives WHERE quoi='apercu'`);

  // Une commune ne veut pas d'aperçu
  r = await e.poster('/gestion/apercus', { faire: 'refuser', code: '57708' }); verifier('aperçu effacé par l\'équipe', r.code === 303 && !existsSync(join(dossier, 'sites', 'verny-57708')), existsSync(join(dossier, 'sites', 'verny-57708')) ? readdirSync(join(dossier, 'sites', 'verny-57708')).join() : '');
  r = await v.demander('/verny-57708/'); verifier('adresse d\'un aperçu effacé', r.code === 404 && r.texte.includes('Chercher une commune'), r.code);
  r = await h.poster('/', { code: '57708' }, '/?q=Verny'); verifier('commune qui ne veut pas d\'aperçu', r.code === 403 && r.texte.includes('ne pas avoir d'), r.code);
  r = await e.poster('/gestion/apercus', { faire: 'rouvrir', code: '57708' }); r = await e.demander('/gestion/apercus'); verifier('commune de nouveau permise', !r.texte.includes('Permettre de nouveau'));

  r = await e.poster('/gestion/apercus', { faire: 'refuser', code: '75056' }); r = await h.poster('/', { code: '75056' }, '/?q=Verny'); verifier('commune refusée d\'avance', r.code === 403 && !existsSync(join(dossier, 'sites', 'paris-75056')), r.code);
  r = await e.poster('/gestion/apercus', { faire: 'refuser', code: 'abc' }); verifier('code de commune mal formé', sql(racineBd, "SELECT valeur FROM reglages WHERE cle='refus'")[0][0] === '["75056"]', sql(racineBd, "SELECT valeur FROM reglages WHERE cle='refus'")[0][0]);

  // Corse : un code avec une lettre. Puis le ménage des aperçus que personne ne regarde.
  t0 = Date.now();
  r = await h.poster('/', { code: '2A004' }, '/?q=Verny'); verifier('aperçu d\'Ajaccio fabriqué', r.code === 303 && r.vers === '/ajaccio-2a004/', r.code + ' ' + r.vers);
  console.log(`Aperçu d'Ajaccio fabriqué en ${((Date.now() - t0) / 1000).toFixed(1)} s`);
  r = await v.demander('/ajaccio-2a004/'); verifier('aperçu d\'Ajaccio lisible', r.code === 200 && r.texte.includes('Ajaccio') && r.texte.includes('tester?commune=2A004'));
  sql(racineBd, `UPDATE reglages SET valeur='["75056","2A004"]' WHERE cle='refus'`);
  r = await v.demander('/ajaccio-2a004/'); verifier('aperçu resté sur le disque d\'une commune refusée', r.code === 404 && !r.texte.includes('Ajaccio'), r.code);
  sql(racineBd, `UPDATE reglages SET valeur='["75056"]' WHERE cle='refus'`);
  const vieux = new Date(Date.now() - 7200e3);
  mkdirSync(join(dossier, 'sites', 'reste-00000')); writeFileSync(join(dossier, 'sites', 'reste-00000', 'komunae.sqlite'), ''); utimesSync(join(dossier, 'sites', 'reste-00000'), vieux, vieux);
  writeFileSync(join(dossier, 'apercu-99999.verrou'), ''); utimesSync(join(dossier, 'apercu-99999.verrou'), vieux, vieux);
  mkdirSync(join(dossier, 'sites', 'bechy-57057')); writeFileSync(join(dossier, 'sites', 'bechy-57057', 'komunae.sqlite'), '');
  r = await h.poster('/', { code: '57057' }, '/?q=Verny'); verifier('dossier d\'une fabrication ratée repris', r.code === 303 && r.vers === '/bechy-57057/', r.code + ' ' + r.vers);
  r = await v.demander('/bechy-57057/'); verifier('aperçu repris lisible', r.code === 200 && r.texte.includes('Béchy') && r.texte.includes('Ceci est un aperçu'));
  verifier('restes d\'une fabrication ratée balayés', !existsSync(join(dossier, 'sites', 'reste-00000')) && !existsSync(join(dossier, 'apercu-99999.verrou')));
  sql(racineBd, `UPDATE apercus SET vu = vu - 40 * 86400`);
  r = await h.poster('/', { code: '57708' }, '/?q=Verny'); verifier('aperçu refabriqué après effacement', r.code === 303 && r.vers === '/verny-57708/', r.code);
  verifier('aperçu oublié depuis un mois effacé', !existsSync(join(dossier, 'sites', 'ajaccio-2a004')) && !existsSync(join(dossier, 'sites', 'bechy-57057')) && sql(racineBd, 'SELECT count(*) FROM apercus')[0][0] === 1);
  const v6 = spawnSync(php, ['-r', 'require $argv[1]; $_SERVER["REMOTE_ADDR"] = "2001:db8:1:2:3:4:5:6"; echo adresseVisiteur();', join(racine, 'app', 'noyau.php')], { encoding: 'utf8', env: { ...process.env, KOMUNAE_DONNEES: dossier } }).stdout;
  verifier('adresses IPv6 comptées par réseau', v6 === '2001:db8:1:2::/64', v6);

  // Un dossier de site resté sans installation ne s'installe pas par son adresse
  mkdirSync(join(dossier, 'sites', 'orphelin')); writeFileSync(join(dossier, 'sites', 'orphelin', 'komunae.sqlite'), '');
  r = await h.demander('/orphelin/'); verifier('site sans installation fermé', r.code === 404 && !r.texte.includes('Quelle est votre commune') && !r.texte.includes('name="mdp"'), r.code);
  r = await h.poster('/orphelin/', { etape: 'creer', code: '57708', nom: 'Intrus', courriel: 'intrus@exemple.fr', mdp: 'une phrase assez longue' }, '/'); verifier('personne ne s\'y fait un compte', r.code === 404 && sql(join(dossier, 'sites', 'orphelin', 'komunae.sqlite'), 'SELECT count(*) FROM comptes')[0][0] === 0, r.code);

  // Aucun lien de cet espace ne mène à une page introuvable
  {
    const vus = new Set(['/gestion']), morts = [];
    for (const c of vus) { const x = await e.demander(c); if (x.code >= 400) morts.push(c + ' ' + x.code); for (const [, l] of x.texte.matchAll(/href="(\/gestion[^"#]*)/g)) if (vus.size < 150) vus.add(l.replaceAll('&amp;', '&')); }
    verifier('aucun lien mort dans l\'espace de gestion', vus.size >= 8 && !morts.length, vus.size + ' pages, ' + morts.join(', '));
  }
  // Un geste protégé plus d'un quart d'heure après la connexion : le mot de passe est redemandé, puis le geste passe
  {
    const seance = join(dossier, 'sessions', 'sess_' + e.biscuits.komunae), vieillir = () => writeFileSync(seance, readFileSync(seance, 'utf8').replace(/confirme\|i:\d+;/, 'confirme|i:1;'));
    const boite = { faire: 'boite', b_adresse: 'contact@exemple.fr', b_hote: 'smtp.exemple.fr', b_port: '465', b_identifiant: '', b_mdp: 'secret-de-la-boite' }, enregistree = () => sql(racineBd, "SELECT valeur FROM reglages WHERE cle='boite'")[0]?.[0] || '';
    vieillir(); r = await e.poster('/gestion/reglages', boite); verifier('boîte d\'envoi : le mot de passe est redemandé, rien n\'est enregistré', r.code === 303 && r.vers === '/gestion/confirmer' && !enregistree(), `${r.code} ${r.vers}`);
    r = await e.demander('/gestion/confirmer'); verifier('l\'écran qui le redemande s\'affiche', r.code === 200 && r.texte.includes('name="mdp"'), r.code);
    if (r.code === 200) {
      r = await e.poster('/gestion/confirmer', { mdp: 'pas le bon' }); verifier('mauvais mot de passe refusé ici aussi', r.code === 422, r.code);
      r = await e.poster('/gestion/confirmer', { mdp: 'une phrase assez longue' }); verifier('le bon ramène aux réglages', r.code === 303 && r.vers === '/gestion/reglages#boite', `${r.code} ${r.vers}`);
      r = await e.poster('/gestion/reglages', boite); verifier('ensuite la boîte s\'enregistre', r.vers === '/gestion/reglages#boite' && enregistree().includes('smtp.exemple.fr'), r.vers);
      vieillir(); r = await e.poster('/gestion/comptes', { faire: 'inviter', nom: 'Une collègue', courriel: 'collegue@exemple.fr', role: 'redacteur' }); verifier('comptes : redemandé aussi', r.vers === '/gestion/confirmer', r.vers);
      vieillir(); r = await e.poster('/gestion/securite', { double_exigee: 'libre', mdp_longueur: '14' }); verifier('règles de sécurité : redemandé aussi', r.vers === '/gestion/confirmer', `${r.code} ${r.vers}`);
      await e.poster('/gestion/confirmer', { mdp: 'une phrase assez longue' }); await e.poster('/gestion/securite', { double_exigee: 'libre', mdp_longueur: '14' }); verifier('puis elles s\'enregistrent', sql(racineBd, "SELECT valeur FROM reglages WHERE cle='mdp_longueur'")[0]?.[0] === '14');
      sql(racineBd, "INSERT INTO reglages VALUES ('double_exigee','\"tous\"') ON CONFLICT(cle) DO UPDATE SET valeur=excluded.valeur");
      r = await e.demander('/gestion/reglages'); verifier('la double authentification exigée l\'est vraiment', r.code === 303 && r.vers === '/gestion/double', `${r.code} ${r.vers}`);
      sql(racineBd, "UPDATE reglages SET valeur='\"libre\"' WHERE cle='double_exigee'");
    }
  }
  { const f = new FormData(); f.set('jeton', 'perime'); f.set('code', '57708'); r = await h.demander('/', { method: 'POST', body: f }); verifier('jeton périmé : la page garde l\'habillage du site', r.code === 403 && r.texte.includes('La page a expiré') && r.texte.includes('class="vitrine"') && !r.texte.includes('Mairie'), r.code); }
  r = await h.demander('/nimporte'); verifier('adresse inconnue', r.code === 404, r.code);
  r = await h.demander('/robots.txt'); verifier('robots de la vitrine', r.texte.includes('Disallow: /gestion') && !r.texte.includes('Disallow: /\n'));
  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} finally {
  serveur.kill();
  await new Promise(r => serveur.once('exit', r));
  rmSync(dossier, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
