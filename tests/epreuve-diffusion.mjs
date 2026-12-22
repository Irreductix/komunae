// Épreuve de ce qui fait connaître le site : node tests/epreuve-diffusion.mjs
// Plan du site, partage, fil d'actualités, agenda, recherche, compteur de visites, effacement automatique,
// et reprise d'un ancien site, joué ici par un petit serveur d'essai. Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { mkdtempSync, rmSync, existsSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const dossier = mkdtempSync(join(tmpdir(), 'komunae-'));
const P = +(process.env.PORT || 8099), B = `http://127.0.0.1:${P}`, PA = P - 2, PX = P - 3;
const serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: racine, env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_REPRISE_LOCALE: '1' }, stdio: ['ignore', 'ignore', 'pipe'] });
let journal = '';
serveur.stderr.on('data', d => journal += d);

let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };

class Visiteur {
  biscuits = {};
  constructor(agent = 'Mozilla/5.0 (essai)') { this.agent = agent; }
  async demander(c, o = {}) {
    const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { 'user-agent': this.agent, cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
    for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); this.biscuits[k] = v; }
    return { code: r.status, vers: r.headers.get('location'), tetes: r.headers, texte: await r.text() };
  }
  async jeton(c) { return (await this.demander(c)).texte.match(/name="jeton" value="(\w+)"/)?.[1]; }
  async poster(c, champs, page = c) {
    const f = new FormData();
    f.set('jeton', await this.jeton(page));
    for (const [k, v] of Object.entries(champs)) v instanceof Blob ? f.set(k, v, 'Reglement_interieur.pdf') : f.set(k, v);
    return this.demander(c, { method: 'POST', body: f });
  }
}
const jour = n => { const d = new Date(Date.now() + n * 864e5); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
const sql = requete => JSON.parse(spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("PRAGMA busy_timeout=4000"); $r = $b->query($argv[2]); echo json_encode($r ? $r->fetchAll(PDO::FETCH_NUM) : null);', join(dossier, 'komunae.sqlite'), requete], { encoding: 'utf8' }).stdout || 'null');

// L'ancien site de la commune : un habillage répété sur chaque page, des accents en vieux codage, un document, une photo, des pièges.
const photo = readFileSync(join(racine, 'tests/photo.jpg'));
const habillage = corps => `<html><head><title>Testville - site officiel</title></head><body><table><tr><td><img src="/logo.gif" width="90"><p>Bienvenue sur le site officiel de la commune de Testville</p></td></tr>
<tr><td><div id="menu"><a href="/">Accueil</a> <a href="ecole.html">École</a> <a href="/histoire.php?id=2">Histoire</a> <a href="/dechets.html">Déchets</a> <a href="/contact.html">Contact</a> <a href="/vieux">Ancien lien</a> <a href="/ailleurs">Ailleurs</a> <a href="/doc.pdf">Bulletin</a> <a href="/delib.html">Conseil</a> <a href="http://127.0.0.1:${PX}/dehors">Partenaire</a></div></td></tr>
<tr><td>${corps}</td></tr><tr><td><p>Mairie de Testville, 1 place de la Mairie. Tous droits réservés, réalisation Agence Web 2009.</p></td></tr></table><script>alert('pirate')</script></body></html>`;
const pages = {
  '/': habillage('<h1>Accueil</h1><p>Le conseil municipal vous souhaite la bienvenue. Découvrez nos pages au fil du menu et revenez souvent nous voir.</p>'),
  '/ecole.html': habillage('<h1>L\'école des Tilleuls</h1><p>L\'école accueille soixante élèves de la maternelle au CM2.<br>La cantine fonctionne quatre jours par semaine.</p><ul><li>Garderie dès 7 h 30</li><li>Étude jusqu\'à 18 h</li></ul><p><a href="/doc.pdf">Règlement de la cantine</a></p><img src="/photos/ecole.jpg" alt="La cour de l\'école" width="800">'),
  '/histoire.php?id=2': habillage('<h1>Histoire du village</h1><p>Testville apparaît dans les textes en 1203. Son église romane date du douzième siècle et son lavoir de 1854.</p><h2>Le lavoir</h2><p>Restauré en 1998 par les habitants.</p>'),
  '/delib.html': habillage('<h1>Séance du 12 mars 2025</h1><p><a href="/delib.pdf">Délibérations du 12 mars 2025</a></p><p>N° 01/2025 : vote du budget primitif</p><p>N° 02/2025 : subventions aux associations</p>'),
  '/contact.html': habillage('<h1>Contact</h1><p>Pour nous écrire, utilisez le formulaire ci-dessous ou passez en mairie aux heures d\'ouverture habituelles.</p>'),
};
const requetes = [], dehors = [];
const ancien = createServer((q, r) => {
  requetes.push(q.url);
  if (q.url === '/vieux') return r.writeHead(301, { location: '/ecole.html' }).end();
  if (q.url === '/ailleurs') return r.writeHead(302, { location: `http://127.0.0.1:${PX}/secret` }).end();
  if (q.url === '/dechets.html') return r.writeHead(200, { 'content-type': 'text/html' }).end(Buffer.from(habillage('<meta charset="iso-8859-1"><h1>Déchets ménagers</h1><p>La collecte a lieu le jeudi. La déchèterie est ouverte le mercredi et le samedi, été comme hiver.</p>').replace('<head>', '<head><meta charset="iso-8859-1">'), 'latin1'));
  if (q.url === '/photos/ecole.jpg') return r.writeHead(200, { 'content-type': 'image/jpeg' }).end(photo);
  if (q.url === '/doc.pdf' || q.url === '/delib.pdf') return r.writeHead(200, { 'content-type': 'application/pdf' }).end('%PDF-1.4\n' + q.url + '\n%%EOF');
  if (q.url === '/logo.gif') return r.writeHead(200, { 'content-type': 'image/gif' }).end('GIF89a');
  if (pages[q.url]) return r.writeHead(200, { 'content-type': 'text/html; charset=utf-8' }).end(pages[q.url]);
  r.writeHead(404).end('rien');
}).listen(PA, '127.0.0.1');
const autre = createServer((q, r) => { dehors.push(q.url); r.end('<html><body><h1>Secret</h1><p>Ce texte ne doit jamais être lu par la reprise, il est sur un autre serveur.</p></body></html>'); }).listen(PX, '127.0.0.1');

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur();
  let r;
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }, '/?commune=57057'); verifier('site créé', r.code === 303, r.code);
  r = await m.poster('/gestion/ouvrir', { faire: 'ouvrir' }, '/gestion'); verifier('site ouvert', r.code === 303, r.code);
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Fête du village', texte: 'Rendez-vous devant l\'école samedi, avec vos chaises.' }); verifier('actualité publiée', r.code === 303, r.code);
  r = await m.poster('/gestion/publier', { type: 'evenement', titre: 'Loto; des aînés, salle 2', texte: 'Ouverture des portes à 19 h.', jour: jour(5), heure: '20:00', lieu: 'Salle des fêtes' }, '/gestion/publier?type=evenement'); verifier('événement publié', r.code === 303, r.code);
  const actu = sql("SELECT id FROM articles WHERE type='actu'")[0][0], evt = sql("SELECT id FROM articles WHERE type='evenement'")[0][0];

  // Être trouvé et partagé
  r = await h.demander('/'); verifier('accueil : résumé pour les moteurs', r.texte.includes('<meta name="description" content="Mairie de Béchy') && r.texte.includes('property="og:title"') && r.texte.includes('property="og:site_name" content="Béchy"'));
  verifier('accueil : fil annoncé, recherche au menu', r.texte.includes(`type="application/atom+xml" title="Actualités" href="${B}/actualites.xml"`) && r.texte.includes('href="/recherche"'));
  const img = r.texte.match(/property="og:image" content="([^"]+)"/)?.[1];
  verifier('image de partage en adresse complète', sql("SELECT valeur FROM reglages WHERE cle='photo'").length ? !!img && img.startsWith(B + '/image/') : !img, img);
  if (img) { r = await fetch(img); verifier('image de partage lisible', r.status === 200 && r.headers.get('content-type').startsWith('image/')); }
  r = await h.demander('/actualites/' + actu); verifier('actualité : son résumé', r.texte.includes('property="og:description" content="Rendez-vous devant l&#039;école samedi'), r.texte.match(/og:description[^>]+/)?.[0]);
  r = await h.demander('/sitemap.xml'); verifier('plan du site', r.code === 200 && r.tetes.get('content-type').includes('xml') && r.texte.includes(`<loc>${B}/actualites/${actu}</loc>`) && r.texte.includes(`<loc>${B}/vie-pratique/demarches</loc>`) && r.texte.includes(`<loc>${B}/</loc>`) && !r.texte.includes('gestion'), r.texte.slice(0, 300));
  r = await h.demander('/robots.txt'); verifier('robots : le plan est annoncé', r.texte.includes(`Sitemap: ${B}/sitemap.xml`) && r.texte.includes('Disallow: /gestion'));
  r = await h.demander('/actualites.xml'); verifier('fil d\'actualités', r.code === 200 && r.tetes.get('content-type').includes('atom') && r.texte.includes('<title>Fête du village</title>') && r.texte.includes(`<link href="${B}/actualites/${actu}"/>`) && !r.texte.includes('Loto'));
  verifier('fil : du XML bien formé', spawnSync(php, ['-r', 'exit(simplexml_load_string(stream_get_contents(STDIN)) ? 0 : 1);'], { input: r.texte }).status === 0);

  // Agenda
  r = await h.demander('/agenda.ics'); verifier('agenda pour le téléphone', r.code === 200 && r.tetes.get('content-type').includes('text/calendar') && r.texte.startsWith('BEGIN:VCALENDAR\r\n') && r.texte.endsWith('END:VCALENDAR\r\n'));
  verifier('agenda : la date, en heure universelle', new RegExp(`DTSTART:${jour(5).replaceAll('-', '')}T(18|19)0000Z`).test(r.texte), r.texte.match(/DTSTART.*/)?.[0]);
  verifier('agenda : signes protégés', r.texte.includes('SUMMARY:Loto\\; des aînés\\, salle 2') && r.texte.includes('LOCATION:Salle des fêtes'), r.texte.match(/SUMMARY.*/)?.[0]);
  r = await h.demander('/agenda.ics?e=' + evt); verifier('une seule date', (r.texte.match(/BEGIN:VEVENT/g) || []).length === 1);
  r = await h.demander('/agenda.ics?e=' + actu); verifier('une actualité n\'est pas une date', r.code === 404, r.code);
  r = await h.demander('/actualites/' + evt); verifier('bouton sur la page de la date', r.texte.includes(`href="/agenda.ics?e=${evt}"`));
  r = await h.demander('/actualites'); verifier('lien sous les dates à venir', r.texte.includes('href="/agenda.ics"'));

  // Recherche
  r = await h.demander('/recherche?q=ecole'); verifier('recherche sans accent', r.code === 200 && r.texte.includes('Fête du village') && r.texte.includes(`href="/actualites/${actu}"`), r.texte.match(/role="status">[^<]*/)?.[0]);
  r = await h.demander('/recherche?q=LOTO+a%C3%AEn%C3%A9s'); verifier('recherche de deux mots, en majuscules', r.texte.includes('Loto; des aînés') && !r.texte.includes('Fête du village'));
  r = await h.demander('/recherche?q=horaires'); verifier('recherche : la mairie', r.texte.includes('href="/mairie"'));
  r = await h.demander('/recherche?q=passeport'); verifier('recherche dans les pages', r.texte.includes('href="/vie-pratique/demarches"'));
  r = await h.demander('/recherche?q=zzzqqq'); verifier('recherche sans résultat', r.texte.includes('Rien trouvé'));
  r = await h.demander('/recherche?q=%3Cscript%3Ealert(1)%3C/script%3E'); verifier('recherche : rien ne s\'exécute', !r.texte.includes('<script>alert(1)') && r.texte.includes('&lt;script&gt;'));

  // Compteur de visites
  const vues = () => sql("SELECT coalesce(sum(n),0) FROM visites WHERE page<>'*' AND page NOT LIKE '@%'")[0][0], gens = () => sql("SELECT coalesce(sum(n),0) FROM visites WHERE page='*'")[0][0];
  let [v0, g0] = [vues(), gens()];
  verifier('visites comptées, une seule personne', v0 >= 10 && g0 === 1, `${v0} ${g0}`);
  await new Visiteur('Mozilla/5.0 (autre essai)').demander('/'); verifier('un autre visiteur', vues() === v0 + 1 && gens() === g0 + 1, `${vues()} ${gens()}`);
  [v0, g0] = [vues(), gens()];
  await new Visiteur('Mozilla/5.0 (compatible; Googlebot/2.1)').demander('/'); await m.demander('/'); await h.demander('/pas-de-page'); await h.demander('/agenda.ics');
  verifier('ni robot, ni mairie connectée, ni page introuvable', vues() === v0 && gens() === g0, `${vues()} ${gens()}`);
  verifier('aucun biscuit pour compter', Object.keys(h.biscuits).every(k => /^komunae-(jeton|message)$/.test(k)), Object.keys(h.biscuits).join());
  verifier('rien qui reconnaisse quelqu\'un', sql('SELECT empreinte FROM passants').every(x => /^[a-f0-9]{20}$/.test(x[0])) && !JSON.stringify(sql('SELECT * FROM passants')).includes('127.0.0.1'));
  await h.demander('/signalement/abcdef0123456789'); await h.demander('/mairie/secret-dans-l-adresse');
  verifier('aucune adresse secrète dans le compteur', sql('SELECT DISTINCT page FROM visites').every(x => /^(\*|[a-z-]+|(actualites|vie-pratique|village|salles)\/[^\/]+|@(source|ecran):[a-z]+|@venu:[a-z0-9.-]+|@cherche:.{2,40})$/.test(x[0])), JSON.stringify(sql('SELECT DISTINCT page FROM visites')));
  r = await h.demander('/recherche?q=!!!'); verifier('recherche sans mot : rien n\'est inventé', r.texte.includes('Rien trouvé'));
  await new Visiteur('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148').demander('/', { headers: { referer: 'https://www.google.fr/search?q=mairie+secret' } });
  await h.demander('/recherche?q=D%C3%A9chetterie'); await h.demander('/recherche?q=d%C3%A9chetterie');
  const compte = cle => sql(`SELECT coalesce(sum(n),0) FROM visites WHERE page='${cle}'`)[0][0];
  verifier('d\'où l\'on vient et sur quel écran : comptés une fois par visiteur, sans l\'adresse de la page d\'origine', compte('@source:moteur') === 1 && compte('@venu:google.fr') === 1 && compte('@ecran:mobile') === 1 && compte('@source:direct') === 2 && compte('@ecran:ordinateur') === 2 && !JSON.stringify(sql('SELECT page FROM visites')).includes('secret'), JSON.stringify(sql("SELECT page, n FROM visites WHERE page LIKE '@%'")));
  verifier('les mots cherchés sont comptés sans majuscules, pas ce qui ne veut rien dire', compte('@cherche:déchetterie') === 2 && compte('@cherche:!!!') === 0, JSON.stringify(sql("SELECT page, n FROM visites WHERE page LIKE '@cherche%'")));
  r = await m.demander('/gestion/visites'); verifier('page Fréquentation', r.code === 200 && r.texte.includes('<p class="grand">3</p>') && r.texte.includes('class="barres"') && r.texte.includes('Fête du village') && r.texte.includes('Un moteur de recherche') && r.texte.includes('google.fr') && r.texte.includes('Téléphone ou tablette') && r.texte.includes('>déchetterie</a>'), (r.texte.match(/class="grand">[^<]*/g) || []).join(' '));
  r = await m.demander('/gestion'); verifier('fréquentation sur le bureau', r.texte.includes('href="/gestion/visites"'));
  sql(`UPDATE reglages SET valeur='["2000-01-01","vieux"]' WHERE cle='sel_visites'`); sql(`INSERT INTO passants VALUES ('2000-01-01','hier')`);
  await h.demander('/mairie'); verifier('les empreintes de la veille sont effacées', sql("SELECT count(*) FROM passants WHERE jour='2000-01-01'")[0][0] === 0);

  // Signaler une faille
  r = await h.demander('/.well-known/security.txt');
  const courriel = JSON.parse(sql("SELECT valeur FROM reglages WHERE cle='courriel'")[0]?.[0] || '""');
  verifier('adresse pour signaler une faille : l\'équipe, puis la mairie', r.code === 200 && /Contact: https:\/\/\S+/.test(r.texte) && (!courriel || r.texte.includes(`Contact: mailto:${courriel}`)) && /Expires: 20\d\d-/.test(r.texte), r.code + ' ' + r.texte);

  // Effacement automatique
  sql(`INSERT INTO messages (nom, courriel, texte, cree) VALUES ('Vieux','v@exemple.fr','x','${jour(-400)}T10:00:00+01:00'), ('Récent','r@exemple.fr','x','${jour(-300)}T10:00:00+01:00')`);
  sql(`INSERT INTO reservations (jour, etat, nom, cree) VALUES ('${jour(-800)}','signee','Ancienne','x'), ('${jour(-800)}','demande','Sans réponse','x'), ('${jour(-100)}','signee','Récente','x')`);
  sql(`UPDATE reglages SET valeur='"2000-01-01"' WHERE cle='menage'`);
  await m.demander('/gestion');
  verifier('vieux messages effacés, les autres gardés', JSON.stringify(sql('SELECT nom FROM messages ORDER BY nom')) === '[["Récent"]]', JSON.stringify(sql('SELECT nom FROM messages')));
  verifier('vieilles demandes de salle effacées, même restées sans réponse', JSON.stringify(sql('SELECT nom FROM reservations ORDER BY nom')) === '[["Récente"]]', JSON.stringify(sql('SELECT nom FROM reservations')));
  verifier('effacement noté au journal', sql("SELECT count(*) FROM journal WHERE quoi LIKE 'Effacement automatique : 3 %'")[0][0] === 1);
  r = await h.demander('/mentions'); verifier('durées dites aux habitants', r.texte.includes('effacé au bout d&#039;un an') || r.texte.includes('effacé au bout d\'un an'));

  // Reprise de l'ancien site
  const garde = spawnSync(php, ['-r', 'require "app/noyau.php"; require "app/reprise.php"; echo json_encode(array_map("repriseAdmise", ["http://127.0.0.1/", "http://192.168.1.10/", "http://10.0.0.1/", "http://169.254.169.254/latest", "http://100.64.1.1/", "file:///etc/passwd", "ftp://93.184.216.34/", "http://u:p@93.184.216.34/", "http://93.184.216.34:8080/", "http://93.184.216.34/page"]));'], { cwd: racine, encoding: 'utf8', env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_REPRISE_LOCALE: '' } }).stdout;
  verifier('la reprise refuse le réseau interne', garde === '[null,null,null,null,null,null,null,null,null,"93.184.216.34"]', garde);
  r = await h.demander('/gestion/reprise'); verifier('reprise fermée au public', r.texte.includes('name="mdp"'));
  r = await m.poster('/gestion/reprise', { faire: 'lancer', adresse: 'pas une adresse' }); r = await m.demander('/gestion/reprise'); verifier('adresse refusée avec un mot clair', r.texte.includes('ne mène à aucun site'));
  r = await m.poster('/gestion/reprise', { faire: 'lancer', adresse: `127.0.0.1:${PA}` }); verifier('lecture lancée', r.code === 303, r.code);
  for (let i = 0; i < 20; i++) { r = await m.demander('/gestion/reprise'); if (!r.texte.includes('en attente')) break; verifier('page d\'avance', r.texte.includes('data-suite')); await m.poster('/gestion/reprise', { faire: 'avancer' }); }
  verifier('pages trouvées', r.texte.includes('Histoire du village') && r.texte.includes('L&#039;école des Tilleuls') && r.texte.includes('Déchets ménagers'), r.texte.match(/chapo">[^<]*/)?.[0]);
  verifier('vieux codage lu', r.texte.includes('La déchèterie est ouverte le mercredi'));
  verifier('habillage retiré', !r.texte.includes('Tous droits réservés') && !r.texte.includes('Bienvenue sur le site officiel') && !r.texte.includes('pirate'));
  verifier('redirection interne suivie, lien vers l\'école non doublé', requetes.includes('/vieux') && (r.texte.match(/L&#039;école des Tilleuls<\/label>/g) || []).length === 1);
  verifier('aucun autre serveur appelé', dehors.length === 0 && !r.texte.includes('Secret'), dehors.join());
  verifier('accueil et contact décochés d\'avance', /name="garder\[\d+\]" value="1"><label class="cache" for="g\d+">Reprendre Contact/.test(r.texte) && /name="garder\[\d+\]" value="1" checked><label class="cache" for="g\d+">Reprendre Histoire du village/.test(r.texte));
  const ids = Object.fromEntries([...r.texte.matchAll(/for="g(\d+)">Reprendre ([^<]+)</g)].map(x => [x[2], x[1]]));
  const hist = ids['Histoire du village'], ecole = ids['L&#039;école des Tilleuls'], dech = ids['Déchets ménagers'], seance = ids['Séance du 12 mars 2025'];
  verifier('page de délibérations proposée comme séance', !!seance && new RegExp(`name="garder\\[${seance}\\]" value="1" checked`).test(r.texte) && r.texte.includes('<option value="conseil" selected>Conseil : séance du 12 mars 2025') && r.texte.includes('2 délibérations'), seance);
  r = await m.poster('/gestion/reprise', { faire: 'choisir', [`garder[${hist}]`]: '1', [`ou[${hist}]`]: 'village', [`titre[${hist}]`]: 'Histoire de Testville', [`garder[${ecole}]`]: '1', [`ou[${ecole}]`]: 'vie-pratique', [`titre[${ecole}]`]: 'L\'école des Tilleuls', [`garder[${dech}]`]: '1', [`ou[${dech}]`]: 'ailleurs', [`titre[${dech}]`]: '', [`garder[${seance}]`]: '1', [`ou[${seance}]`]: 'conseil', [`titre[${seance}]`]: 'Séance du 12 mars 2025' }); verifier('choix enregistré', r.code === 303, r.code);
  for (let i = 0; i < 10; i++) { r = await m.demander('/gestion/reprise'); if (!r.texte.includes('Reprise en cours')) break; await m.poster('/gestion/reprise', { faire: 'importer' }); }
  verifier('bilan de la reprise', r.texte.includes('Repris : 3 pages, 1 photo, 2 documents, 1 séance du conseil'), r.texte.match(/succes"[^>]*>[^<]*/)?.[0]);
  r = await h.demander('/village/histoire-de-testville'); verifier('page reprise, titre corrigé', r.code === 200 && r.texte.includes('Testville apparaît dans les textes en 1203') && r.texte.includes('<h2>Le lavoir</h2>') && !r.texte.includes('Tous droits réservés'), r.code);
  r = await h.demander('/vie-pratique/l-ecole-des-tilleuls'); verifier('page reprise : liste, document et photo', r.code === 200 && r.texte.includes('<li>Garderie dès 7 h 30</li>') && /href="\/document\/[a-f0-9]{20}\.pdf">Règlement de la cantine<\/a>/.test(r.texte) && !r.texte.includes(`127.0.0.1:${PA}`) && /src="\/image\/[a-f0-9]{16}\.jpg"/.test(r.texte), r.code);
  const copie = r.texte.match(/\/document\/[a-f0-9]{20}\.pdf/)?.[0]; r = await h.demander(copie || '/rien'); verifier('le document copié se lit sur le nouveau site', r.code === 200 && r.tetes.get('content-type').includes('pdf') && r.texte.includes('/doc.pdf'), r.code);
  r = await h.demander('/document/' + 'a'.repeat(20) + '.pdf'); verifier('un document inconnu ne se lit pas', r.code === 404, r.code);
  verifier('séance du conseil reprise', JSON.stringify(sql("SELECT jour, reprise FROM seances")) === '[["2025-03-12",1]]' && sql('SELECT count(*) FROM deliberations')[0][0] === 2 && sql('SELECT count(*) FROM actes')[0][0] === 1, JSON.stringify(sql('SELECT jour, reprise FROM seances')));
  r = await h.demander('/conseil'); verifier('la séance et son document sont en ligne', r.texte.includes('Vote du budget primitif') && /href="\/acte\/\d+"/.test(r.texte));
  r = await h.demander(r.texte.match(/\/acte\/\d+/)?.[0] || '/rien'); verifier('le document de la séance se lit', r.code === 200 && r.texte.includes('/delib.pdf'), r.code);
  r = await h.demander('/vie-pratique/dechets-menagers'); verifier('rangement inconnu : vie pratique', r.code === 200 && r.texte.includes('La collecte a lieu le jeudi'), r.code);
  verifier('photo rangée dans la photothèque', sql("SELECT count(*) FROM photos WHERE auteur='ancien site de la commune'")[0][0] === 1);
  r = await m.poster('/gestion/reprise', { faire: 'vider' }); verifier('liste effacée, pages gardées', sql('SELECT count(*) FROM reprise')[0][0] === 0 && sql("SELECT count(*) FROM pages WHERE slug='histoire-de-testville'")[0][0] === 1);
  r = await h.demander('/recherche?q=lavoir'); verifier('la recherche trouve une page reprise', r.texte.includes('Histoire de Testville'));

  // Éditeur : mise en forme, photos, documents
  r = await m.poster('/gestion/rendu', { texte: '## Titre\n\n**gras**, *penché*, [un lien](https://exemple.fr/a?b=1&c=2), [une page](vie-pratique/demarches), [un piège](javascript:alert(1))\n\n<script>alert(1)</script>' }, '/gestion');
  verifier('aperçu : mise en forme', r.texte.includes('<h2>Titre</h2>') && r.texte.includes('<strong>gras</strong>') && r.texte.includes('<em>penché</em>') && r.texte.includes('<a href="https://exemple.fr/a?b=1&amp;c=2">un lien</a>') && r.texte.includes('<a href="/vie-pratique/demarches">une page</a>'), r.texte);
  verifier('aperçu : ni script ni adresse piégée', !r.texte.includes('href="javascript') && !r.texte.includes('<script>') && r.texte.includes('&lt;script&gt;'));
  r = await h.demander('/gestion/rendu', { method: 'POST', body: new URLSearchParams({ texte: 'x' }) }); verifier('aperçu fermé au public', r.code === 403 || r.texte.includes('name="mdp"'), r.code);
  r = await m.poster('/gestion/televerser', { fichier: new Blob([photo]) }, '/gestion'); const ph = JSON.parse(r.texte);
  verifier('photo déposée par l\'éditeur', r.code === 200 && ph.type === 'photo' && /^[a-f0-9]{16}\.jpg$/.test(ph.nom) && ph.url === '/image/' + ph.nom.replace('.jpg', '-480.jpg'), r.texte);   // l'éditeur montre une vignette
  r = await m.poster('/gestion/televerser', { fichier: new Blob(['%PDF-1.4\nrèglement\n%%EOF']) }, '/gestion'); const doc = JSON.parse(r.texte);
  verifier('document déposé par l\'éditeur', doc.type === 'document' && doc.titre === 'Reglement interieur' && /^[a-f0-9]{20}\.pdf$/.test(doc.nom), r.texte);
  r = await m.poster('/gestion/televerser', { fichier: new Blob(['<?php echo 1;']) }, '/gestion'); verifier('fichier quelconque refusé', r.code === 422 && !!JSON.parse(r.texte).erreur, r.code);
  r = await m.demander('/gestion/televerser'); verifier('photothèque proposée à l\'éditeur', JSON.parse(r.texte).photos.some(x => x.nom === ph.nom));
  r = await h.demander('/gestion/televerser'); verifier('dépôt fermé au public', r.texte.includes('name="mdp"'));
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Galerie du lavoir', texte: `Deux vues.\n\n![Le lavoir en été](${ph.nom})\n![](${ph.nom})\n\n[Le règlement](document/${doc.nom})` }); const gal = sql("SELECT id FROM articles WHERE titre='Galerie du lavoir'")[0][0];
  r = await h.demander('/actualites/' + gal); verifier('galerie et document dans la page', r.texte.includes('class="galerie n2"') && r.texte.includes('<figcaption>Le lavoir en été</figcaption>') && r.texte.includes(`href="/document/${doc.nom}">Le règlement</a>`) && r.texte.includes('property="og:description" content="Deux vues.'), r.texte.match(/og:description[^>]+/)?.[0]);
  r = await m.demander('/gestion/publier/' + gal); verifier('éditeur branché sur la publication', r.texte.includes('data-editeur data-photos') && r.texte.includes('editeur.js'));

  // Brouillon, aperçu avant publication, mise en ligne à une date choisie
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Secret de brouillon', texte: 'Pas encore prêt.', faire: 'brouillon' }); const br = sql("SELECT id FROM articles WHERE titre='Secret de brouillon'")[0][0];
  verifier('brouillon enregistré', r.code === 303 && r.vers === '/gestion/publier/' + br && sql(`SELECT publie FROM articles WHERE id=${br}`)[0][0] === 0, r.vers);
  r = await h.demander('/actualites/' + br); verifier('brouillon invisible des habitants', r.code === 404, r.code);
  const partout = async () => (await Promise.all(['/', '/actualites', '/actualites.xml', '/sitemap.xml', '/recherche?q=secret'].map(u => h.demander(u)))).map(x => x.texte).join('');
  verifier('brouillon nulle part sur le site', !(await partout()).includes('Secret de brouillon'));
  r = await m.demander('/actualites/' + br); verifier('la mairie relit son brouillon', r.code === 200 && r.texte.includes('Pas encore en ligne.') && r.texte.includes('Pas encore prêt.'), r.code);
  r = await m.demander('/gestion/publications'); verifier('brouillon signalé dans la liste', r.texte.includes('class="note etat">Brouillon'));
  r = await m.poster('/gestion/publier/' + br, { type: 'actu', titre: 'Secret de brouillon', texte: 'Prêt.', faire: 'apercu' }); verifier('voir avant de publier', r.code === 303 && r.vers === '/actualites/' + br && sql(`SELECT publie FROM articles WHERE id=${br}`)[0][0] === 0, r.vers);
  r = await m.poster('/gestion/publier/' + br, { type: 'actu', titre: 'Secret de brouillon', texte: 'Prêt.', debut: jour(3) }); r = await h.demander('/actualites/' + br);
  verifier('mise en ligne à une date : pas avant', r.code === 404 && !(await partout()).includes('Secret de brouillon') && sql(`SELECT publie, debut FROM articles WHERE id=${br}`)[0].join() === '1,' + jour(3), r.code);
  r = await m.demander('/actualites/' + br); verifier('la mairie voit la date prévue', r.texte.includes('En ligne à partir du'));
  sql(`UPDATE articles SET debut='${jour(0)}' WHERE id=${br}`); r = await h.demander('/actualites/' + br); verifier('le jour venu, c\'est en ligne', r.code === 200 && (await partout()).includes('Secret de brouillon'), r.code);
  r = await m.poster('/gestion/pages/nouvelle', { titre: 'Page en chantier', rubrique: 'vie-pratique', texte: 'À finir.', faire: 'brouillon' }); r = await h.demander('/vie-pratique/page-en-chantier');
  verifier('page en brouillon invisible', r.code === 404 && !(await h.demander('/vie-pratique')).texte.includes('Page en chantier') && !(await h.demander('/sitemap.xml')).texte.includes('page-en-chantier'), r.code);
  r = await m.demander('/vie-pratique/page-en-chantier'); verifier('la mairie relit sa page', r.code === 200 && r.texte.includes('Brouillon.'), r.code);

  // Ordre des pages et du menu
  const ordre = async () => [...(await h.demander('/vie-pratique')).texte.matchAll(/href="\/vie-pratique\/([a-z0-9-]+)"/g)].map(x => x[1]);
  const o1 = await ordre(), dernier = sql(`SELECT id FROM pages WHERE slug='${o1.at(-1)}'`)[0][0];
  r = await m.poster('/gestion/pages', { faire: 'monter', page: String(dernier) }); const o2 = await ordre();
  verifier('une page monte d\'un rang', o1.length > 2 && o2.at(-2) === o1.at(-1) && o2.at(-1) === o1.at(-2), o1.join() + ' / ' + o2.join());
  const menu = async () => [...(await h.demander('/mairie')).texte.match(/<nav id="menu"[\s\S]*?<\/nav>/)[0].matchAll(/href="\/([a-z-]+)"/g)].map(x => x[1]).join();
  const m1 = await menu();
  r = await m.poster('/gestion/apparence', { theme: 'relief', origine: 'blason', ambiance: 'nuit', menu_envoye: '1', mp_recherche: '1', mv_recherche: '1', mp_mairie: '2', mv_mairie: '1', mp_actualites: '3', mv_actualites: '1', mp_conseil: '4', mp_salles: '5', mv_salles: '1', 'mp_vie-pratique': '6', 'mv_vie-pratique': '1', mp_village: '7', mv_village: '1' });
  const m2 = await menu(); verifier('menu rangé par la mairie', m2.startsWith('recherche,mairie,actualites') && !m2.includes('conseil') && m1.includes('conseil'), m1 + ' / ' + m2);
  r = await h.demander('/conseil'); verifier('une rubrique retirée du menu existe toujours', r.code === 200, r.code);

  // Thèmes
  r = await h.demander('/'); verifier('thème d\'origine', r.texte.includes('<body class="t-relief"') && !r.texte.includes('fond-une'));
  r = await h.demander('/?theme=horizon'); verifier('aperçu d\'un autre thème par l\'adresse', r.texte.includes('<body class="t-horizon"') && (sql("SELECT valeur FROM reglages WHERE cle='photo'").length === 0 || r.texte.includes('fond-une')));
  r = await h.demander('/?theme=%22%3E%3Cscript%3E'); verifier('thème inconnu ignoré', r.texte.includes('<body class="t-relief"'));
  r = await m.demander('/gestion/apparence'); verifier('choix du thème proposé', r.texte.includes('name="theme" value="editorial"') && r.texte.includes('name="theme" value="ardoise"') && r.texte.includes('class="cote-g"'));
  r = await m.poster('/gestion/apparence', { theme: 'editorial', origine: 'blason', ambiance: 'nuit', voir_semaine: '1', voir_actus: '1', voir_agenda: '1', voir_village: '1' }); verifier('thème enregistré', r.code === 303, r.code);
  r = await h.demander('/mairie'); verifier('thème appliqué à tout le site', r.texte.includes('<body class="t-editorial"'));
  r = await m.poster('/gestion/apparence', { theme: 'pirate', origine: 'blason', ambiance: 'nuit' }); r = await h.demander('/'); verifier('thème inventé refusé', r.texte.includes('<body class="t-editorial"'));

  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} finally {
  serveur.kill(); ancien.close(); autre.close();
  await new Promise(r => serveur.once('exit', r));
  rmSync(dossier, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
