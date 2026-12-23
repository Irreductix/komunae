// Épreuve des finitions : photos en plusieurs tailles, carte allégée, fiche pour les moteurs de recherche,
// personnalisation du site, rangement de l'espace mairie et page « Se soigner » : node tests/epreuve-finitions.mjs
// Installe Béchy depuis les données publiques, puis joue l'habitant et la mairie. Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readdirSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const dossier = mkdtempSync(join(tmpdir(), 'komunae-'));
const P = +(process.env.PORT || 8098), B = `http://127.0.0.1:${P}`;
mkdirSync(join(dossier, 'courriels'));
// De faux services, sur ce poste : une copie de L'atlas des soins réduite à trois fichiers, un flux d'Atmo France, le service de l'eau et celui de l'urbanisme.
// L'épreuve ne dépend ainsi ni de l'un ni de l'autre, et compte ce que le site leur demande vraiment.
const F = P - 2, vus = {}, faux = { atlasEnPanne: false, air: 'bon', airCode: 3, eau: 'conforme', eauCommune: null, urba: 'plu', urbaPoint: null, meteoPoint: null };
const jourISO = n => { const d = new Date(Date.now() + n * 864e5); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
const services = createServer((q, rep) => {
  const u = new URL(q.url, 'http://x'); vus[u.pathname] = (vus[u.pathname] || 0) + 1;
  const dire = (code, type, corps) => rep.writeHead(code, { 'content-type': type }).end(corps);
  if (u.pathname === '/air') {
    if (faux.air === 'panne') return dire(500, 'text/plain', 'panne');
    const zone = (u.searchParams.get('CQL_FILTER') || '').match(/code_zone='(\w+)'/)?.[1];
    const ligne = (date, code, z = zone) => ({ type: 'Feature', properties: { date_ech: date, code_qual: code, code_zone: z, code_pm25: code, code_pm10: 1, code_o3: 2, code_no2: 1, code_so2: 0, source: 'Atmo <b>d\'essai', lib_zone: 'x' } });
    return dire(200, 'application/json', JSON.stringify({ features: faux.air === 'vide' ? [] : [ligne(jourISO(0), faux.airCode), ligne(jourISO(1), 2), ligne(jourISO(0), 6, '99999'), ligne('pas-une-date', 5)] }));
  }
  if (u.pathname === '/meteo') {
    faux.meteoPoint = u.searchParams.get('latitude') + ',' + u.searchParams.get('longitude');
    return dire(200, 'application/json', JSON.stringify({ current: { temperature_2m: 5.6, weather_code: 61, is_day: 1, wind_speed_10m: 12.2 }, daily: { time: [jourISO(0), jourISO(1)], weather_code: [61, 3], temperature_2m_min: [2.2, 3.9], temperature_2m_max: [6.4, 7.1] } }));
  }
  if (u.pathname === '/eau') {
    faux.eauCommune = u.searchParams.get('code_commune');
    if (faux.eau === 'panne') return dire(500, 'text/plain', 'panne');
    const b = faux.eau === 'non' ? 'N' : 'C';
    const pre = (code, date, param, valeur, unite, bact = b) => ({ code_prelevement: code, code_parametre_se: param, resultat_alphanumerique: valeur, libelle_unite: unite, nom_uge: 'RESEAU <i>ESSAI', nom_distributeur: 'EAUX D\'ESSAI', date_prelevement: date + 'T08:00:00Z', conclusion_conformite_prelevement: 'Eau <b>conforme', conformite_limites_bact_prelevement: bact, conformite_limites_pc_prelevement: 'C' });
    // 206 : le vrai service répond ainsi quand il reste d'autres pages. Le dernier prélèvement d'abord, puis un plus ancien, non conforme.
    return dire(206, 'application/json', JSON.stringify({ count: 6, data: faux.eau === 'vide' ? [] : [pre('A2', jourISO(-40), 'NO3', '16', 'mg/L'), pre('A2', jourISO(-40), 'TH', '35,7', '°f'), pre('A2', jourISO(-40), 'PH', '7,8', 'unité pH'), pre('A2', jourISO(-40), 'TH', '<script>', '°f'), 'pas une ligne', pre('A1', jourISO(-400), 'NO3', '48', 'mg/L', 'N')] }));
  }
  if (u.pathname === '/urba/document' || u.pathname === '/urba/municipality') {
    if (faux.urba === 'panne') return dire(500, 'text/plain', 'panne');
    if (u.pathname === '/urba/municipality') return dire(200, 'application/json', JSON.stringify({ features: [{ properties: { insee: u.searchParams.get('insee'), is_rnu: faux.urba === 'rnu' } }, { properties: { insee: '99999', is_rnu: true } }] }));
    faux.urbaPoint = u.searchParams.get('geom');
    const doc = (id, type, name, statut = 'production') => ({ type: 'Feature', properties: { gpu_doc_id: id, du_type: type, name, gpu_status: statut, grid_title: 'BECHY <i>ESSAI' } });
    // un document en vigueur, puis ce que le site doit écarter : un document retiré, un identifiant piégé, un type inconnu, une ligne qui n'en est pas une
    return dire(200, 'application/json', JSON.stringify({ features: faux.urba === 'rnu' || faux.urba === 'rien' ? [] : [doc('a'.repeat(32), faux.urba === 'plui' ? 'PLUI' : 'PLU', '57057_PLU_20120709'), doc('b'.repeat(32), 'PLU', '57057_PLU_20010101', 'deleted'), doc('"><script>alert(6)</script>', 'PLU', 'x'), doc('c'.repeat(32), 'INCONNU', 'x'), 'pas un document'] }));
  }
  if (faux.atlasEnPanne) return dire(500, 'text/plain', 'panne');
  if (u.pathname === '/atlas/feuille.html') return dire(200, 'text/html', '<!doctype html><html lang="fr"><head><meta http-equiv="Content-Security-Policy" content="default-src \'self\'"><link rel="manifest" href="atlas.webmanifest"><link rel="stylesheet" href="style.css"></head><body class="page"><main class="atelier"><div class="reglages">Réglages</div><article class="feuille" id="apercu">Feuille d\'essai</article></main><script src="outils.js"></script></body></html>');
  if (u.pathname === '/atlas/outils.js') return dire(200, 'application/javascript', '// outils');
  if (u.pathname === '/atlas/style.css') return dire(200, 'text/css', 'body{margin:0}');
  if (u.pathname === '/atlas/donnees/france.json') return dire(200, 'application/json', '{"besoins":[]}');
  dire(404, 'text/plain', 'rien');
}).listen(F, '127.0.0.1');
const ATLAS = `http://127.0.0.1:${F}/atlas/`;
const serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: racine, env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_COURRIELS: join(dossier, 'courriels'), KOMUNAE_ATLAS: ATLAS, KOMUNAE_AIR: `http://127.0.0.1:${F}/air`, KOMUNAE_EAU: `http://127.0.0.1:${F}/eau`, KOMUNAE_URBA: `http://127.0.0.1:${F}/urba`, KOMUNAE_METEO: `http://127.0.0.1:${F}/meteo` }, stdio: ['ignore', 'ignore', 'pipe'] });
let journal = '';
serveur.stderr.on('data', d => journal += d);

let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };

class Visiteur {
  biscuits = {};
  async demander(c, o = {}) {
    const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { 'user-agent': 'Mozilla/5.0 (essai)', cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
    for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); this.biscuits[k] = v; }
    return { code: r.status, vers: r.headers.get('location'), tetes: r.headers, octets: Buffer.from(await r.clone().arrayBuffer()), texte: await r.text() };
  }
  async jeton(c) { return (await this.demander(c)).texte.match(/name="jeton" value="(\w+)"/)?.[1]; }
  async poster(c, champs, page = c) {
    const f = new FormData();
    f.set('jeton', await this.jeton(page));
    for (const [k, v] of Object.entries(champs)) f.set(k, v);
    return this.demander(c, { method: 'POST', body: f });
  }
}
const sql = requete => JSON.parse(spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("PRAGMA busy_timeout=4000"); $r = $b->query($argv[2]); echo json_encode($r ? $r->fetchAll(PDO::FETCH_NUM) : null);', join(dossier, 'komunae.sqlite'), requete], { encoding: 'utf8' }).stdout || 'null');
const reglage = cle => { const v = sql(`SELECT valeur FROM reglages WHERE cle='${cle}'`)[0]?.[0]; return v === undefined ? null : JSON.parse(v); };
// une photo de 1200 points de large, fabriquée sur place : l'épreuve ne dépend d'aucun fichier
const photo = Buffer.from(spawnSync(php, ['-r', '$i = imagecreatetruecolor(1200, 800); for ($x = 0; $x < 1200; $x++) { imageline($i, $x, 0, $x, 799, imagecolorallocate($i, (int) (90 + 80 * sin($x / 190)), (int) (120 + $x / 12), (int) (200 - $x / 9))); } for ($n = 0; $n < 40; $n++) { imagefilledellipse($i, 30 * $n + 20, 400 + (int) (300 * sin($n)), 90, 60, imagecolorallocate($i, 40 + 5 * $n, 90, 60)); } ob_start(); imagejpeg($i, null, 90); echo base64_encode(ob_get_clean());'], { encoding: 'utf8' }).stdout, 'base64');
const webp = spawnSync(php, ['-r', 'echo function_exists("imagewebp") ? 1 : 0;'], { encoding: 'utf8' }).stdout === '1';
const vues = () => existsSync(join(dossier, 'images', 'vues')) ? readdirSync(join(dossier, 'images', 'vues')) : [];
// le formulaire Apparence tel que la mairie l'envoie
const apparence = plus => ({ origine: 'blason', c1: '#1f5c4d', c2: '#e3b23c', ambiance: 'nuit', theme: 'relief', menu_envoye: '0', voir_semaine: '1', voir_actus: '1', voir_agenda: '1', voir_village: '1', taille: 'normale', titres: 'theme', largeur: 'normale', ...plus });

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur();
  let r, t;
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }, '/?commune=57057'); verifier('site créé', r.code === 303, r.code);

  // Premiers pas : ils restent tant que le site n'est pas ouvert, puis la mairie peut les ranger
  r = await m.demander('/gestion'); verifier('avant l\'ouverture, les étapes sont là', r.texte.includes('class="carte pas"') && r.texte.includes('Avant d\'ouvrir le site') && !r.texte.includes('Ne plus afficher ces rappels'));
  await m.poster('/gestion/pas', { faire: 'ranger' }, '/gestion'); r = await m.demander('/gestion'); verifier('impossible de les ranger avant l\'ouverture', r.texte.includes('class="carte pas"'));
  await m.poster('/gestion/pas', { faire: 'ressortir' }, '/gestion');
  await m.poster('/gestion/ouvrir', { faire: 'ouvrir' }, '/gestion');
  r = await m.demander('/gestion'); verifier('site ouvert : le bouton pour les ranger apparaît', r.texte.includes('class="carte pas"') && r.texte.includes('Ne plus afficher ces rappels'));
  r = await m.poster('/gestion/pas', { faire: 'ranger' }, '/gestion'); verifier('premiers pas rangés', r.code === 303 && reglage('pas_ranges') === true, r.code);
  r = await m.demander('/gestion'); verifier('rangés : la carte disparaît, un rappel discret reste', !r.texte.includes('class="carte pas"') && r.texte.includes('Les premiers pas sont rangés'));
  await m.poster('/gestion/pas', { faire: 'ressortir' }, '/gestion'); r = await m.demander('/gestion'); verifier('ressortis à la demande', r.texte.includes('class="carte pas"') && reglage('pas_ranges') === false);
  r = await h.demander('/gestion/pas', { method: 'POST', body: new URLSearchParams({ faire: 'ranger' }) }); verifier('route fermée au public', reglage('pas_ranges') === false && r.code !== 303, r.code);

  // Espace mairie : menu repliable, cartes qui se partagent la largeur
  r = await m.demander('/gestion'); verifier('bouton pour replier le menu', r.texte.includes('class="replier-g"') && r.texte.includes('aria-controls="menu-g"'));
  r = await h.demander('/assets/tot.js'); verifier('le choix du menu replié est relu dès l\'en-tête', r.texte.includes('komunae-menu') && r.texte.includes('menu-replie'));
  await m.poster('/gestion/mode', { faire: 'avance' }, '/gestion');
  r = await m.demander('/gestion/comptes'); verifier('comptes : le tableau et l\'invitation côte à côte', /<div class="rangee"><section class="carte large">/.test(r.texte) && r.texte.includes('class="etroit en-ligne"') && r.texte.includes('href="/gestion/securite"') && !r.texte.includes('<h2>Journal'), r.texte.match(/<div class="(cartes|rangee)[^>]*>.{0,60}/g)?.join(' | '));
  r = await m.demander('/gestion/moi'); verifier('mon compte : rangé en cartes', r.texte.includes('<div class="cartes"><section class="carte toute">') && r.texte.includes('<div class="bandeau"><h2>Double authentification'));
  r = await m.demander('/gestion/reglages'); verifier('réglages : les petites cartes en colonnes', r.texte.includes('class="rangee pile"') && r.texte.indexOf('id="elus"') < r.texte.indexOf('Coordonnées'));

  // Photos : plusieurs tailles, format plus léger, chargement à l'arrivée dans l'écran
  r = await h.demander('/'); const blason = r.texte.match(/<img src="(\/image\/[a-f0-9]{16}-96\.png)"/)?.[1];
  verifier('blason servi en petit', !!blason, r.texte.match(/<img src="[^"]*"/)?.[0]);
  if (blason) { const petit = await h.demander(blason), grand = await h.demander(blason.replace('-96', '')); verifier('le petit blason pèse moins que l\'original', petit.tetes.get('content-type') === 'image/png' && petit.octets.length > 100 && petit.octets.length < grand.octets.length, `${petit.octets.length} / ${grand.octets.length}`); }
  verifier('la police du site est demandée dès l\'en-tête', /<link rel="preload" as="font" type="font\/woff2" crossorigin href="\/assets\/mona-sans\.woff2\?v=\d+">/.test(r.texte));
  t = r.texte.match(/<link rel="preload"[^>]*href="([^"]+)"/)?.[1]; r = await h.demander(t || '/rien'); verifier('et elle existe', r.code === 200 && r.octets.length > 20000, r.code);
  r = await m.poster('/gestion/televerser', { fichier: new Blob([photo]) }, '/gestion'); const ph = JSON.parse(r.texte), cle = ph.nom?.slice(0, 16);
  verifier('photo déposée, vignette rendue à l\'éditeur', r.code === 200 && ph.url === `/image/${cle}-480.jpg`, r.texte);
  const entiere = await h.demander(`/image/${cle}.jpg`), v480 = await h.demander(`/image/${cle}-480.jpg`), v960 = await h.demander(`/image/${cle}-960.jpg`);
  verifier('vues de 480 et 960 points', v480.tetes.get('content-type') === 'image/jpeg' && v960.tetes.get('content-type') === 'image/jpeg' && v480.octets.length < v960.octets.length && v960.octets.length <= entiere.octets.length, `${v480.octets.length} ${v960.octets.length} ${entiere.octets.length}`);
  verifier('une vue se garde un an', v480.tetes.get('cache-control') === 'public, max-age=31536000, immutable' && v480.tetes.get('x-content-type-options') === 'nosniff');
  t = spawnSync(php, ['-r', '$t = getimagesize($argv[1]); echo $t[0], "x", $t[1];', join(dossier, 'images', 'vues', `${cle}-480.jpg`)], { encoding: 'utf8' }).stdout; verifier('la vue garde les proportions', t === '480x320', t);
  if (webp) { r = await h.demander(`/image/${cle}-480.webp`); verifier('format WebP proposé en plus', r.tetes.get('content-type') === 'image/webp' && r.octets.subarray(8, 12).toString() === 'WEBP', r.tetes.get('content-type')); }
  for (const x of [`${cle}-123.jpg`, `${cle}-480.png`, `${cle}-4800.jpg`, `${cle}-96.gif`, `${cle}-480.jpg/..`, `..%2F${cle}.jpg`]) { r = await h.demander('/image/' + x); verifier(`adresse refusée : ${x}`, r.code === 404 && !r.tetes.get('content-type')?.startsWith('image/'), r.code); }
  const cleBlason = JSON.parse(sql("SELECT valeur FROM reglages WHERE cle='blason'")[0]?.[0] || '""').slice(0, 16); // sa petite vue pour les courriels est la seule autre taille
  verifier('rien d\'autre n\'est fabriqué', vues().every(f => /^[a-f0-9]{16}(-(96|480|960))?\.(jpg|png|webp)$/.test(f) || (cleBlason && new RegExp(`^${cleBlason}-1[0-9]{2}\\.png$`).test(f))), vues().join(' '));
  if (cleBlason) { const f = vues().find(f => /-1\d\d\.png$/.test(f)); if (f) { r = await h.demander('/image/' + f); verifier('la vue faite pour les courriels n\'est pas servie', r.code === 404, r.code); } }
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Fête du lavoir', texte: `Venez nombreux.\n\n![Le lavoir](${ph.nom})` }); verifier('actualité avec photo publiée', r.code === 303, r.code + ' ' + r.texte.match(/class="faute"[^>]*>(.{0,200})/)?.[1]);
  const ida = sql("SELECT id FROM articles WHERE titre='Fête du lavoir'")[0]?.[0]; r = await h.demander('/actualites/' + ida);
  verifier('la photo propose ses tailles au navigateur', r.texte.includes('<picture>') && r.texte.includes(`/image/${cle}-480.jpg 480w, /image/${cle}-960.jpg 960w, /image/${cle}.jpg 1200w`) && r.texte.includes('loading="lazy"') && r.texte.includes('sizes="') && r.texte.includes('alt="Le lavoir"') && (!webp || r.texte.includes(`<source type="image/webp" srcset="/image/${cle}-480.webp 480w`)), r.texte.match(/<picture>.{0,400}/)?.[0]);
  const idp = sql(`SELECT id FROM photos WHERE fichier='${ph.nom}'`)[0]?.[0];
  await m.poster('/gestion/publier/' + ida, { type: 'actu', titre: 'Fête du lavoir', texte: 'Venez nombreux.' });
  r = await m.poster('/gestion/photos/' + idp, { faire: 'supprimer' }, '/gestion/photos/' + idp); verifier('photo supprimée : ses vues partent avec elle', !existsSync(join(dossier, 'images', ph.nom)) && !vues().some(f => f.startsWith(cle)), vues().join(' '));

  // Carte de l'accueil : des contours écrits court
  r = await h.demander('/'); const accueil = r.texte;
  verifier('contours des voisines en écarts', /<path class="onde-\d" pathLength="1"[^>]* d="M-?[\d.]+[ -][\d.]+l[-\d. ]+z/.test(accueil) && !/<path class="onde-\d"[^>]* d="M[\d. ]+L/.test(accueil), accueil.match(/<path class="onde-\d"[^>]{0,200}/)?.[0]);
  verifier('la commune elle-même aussi', /<path class="tour" pathLength="1" d="M-?[\d.]+[ -][\d.]+l[-\d. ]+z/.test(accueil));

  // Fiche de la mairie pour les moteurs de recherche
  spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("UPDATE reglages SET valeur=\'\\"1 rue </script><b>Haute\\"\' WHERE cle=\'adresse\'");', join(dossier, 'komunae.sqlite')]);
  r = await h.demander('/'); const brut = r.texte.match(/<script type="application\/ld\+json">(.*?)<\/script>/s)?.[1]; let fiche = null; try { fiche = JSON.parse(brut); } catch {}
  verifier('fiche de la mairie lisible par les moteurs', fiche?.['@type'] === 'GovernmentOffice' && fiche.name === 'Mairie de Béchy' && fiche.address?.addressCountry === 'FR' && /^\d{5}$/.test(fiche.address?.postalCode) && fiche.url.endsWith('/'), brut?.slice(0, 300));
  const horaires = reglage('horaires') || [], attendues = horaires.reduce((n, j) => n + (j ? j.length : 0), 0);
  verifier('ses horaires, jour par jour', (fiche?.openingHoursSpecification || []).length === attendues && (attendues === 0 || /^https:\/\/schema\.org\/(Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day$/.test(fiche.openingHoursSpecification[0].dayOfWeek) && /^\d\d:\d\d$/.test(fiche.openingHoursSpecification[0].opens)), `${fiche?.openingHoursSpecification?.length} / ${attendues}`);
  verifier('un réglage piégé ne referme pas la balise', fiche?.address?.streetAddress === '1 rue </script><b>Haute' && !brut.includes('</script') && !r.texte.includes('<b>Haute'));
  verifier('ni courriel ni position dans la fiche', !('email' in (fiche || {})) && !('geo' in (fiche || {})));
  r = await h.demander('/mairie'); verifier('fiche aussi sur la page de la mairie', r.texte.includes('application/ld+json'));
  r = await h.demander('/actualites'); verifier('mais pas ailleurs', !r.texte.includes('application/ld+json'));

  // Apparence : devise, taille, lettres des titres, largeur, pied de page, ordre de l'accueil
  r = await m.demander('/gestion/apparence'); verifier('nouvelles finitions proposées', ['name="devise"', 'name="taille"', 'name="titres"', 'name="largeur"', 'name="pied_mot"', 'name="s0_site"', 'name="vp_semaine"', 'name="css_plus"'].every(x => r.texte.includes(x)));
  r = await m.poster('/gestion/apparence', apparence({ devise: 'Village <script>du Saulnois', taille: 'grande', titres: 'serif', largeur: 'resserree', pied_mot: 'Permanence le samedi.', s0_nom: 'Facebook', s0_site: 'https://www.facebook.com/bechy', vp_village: '1', vp_actus: '2', vp_agenda: '3', vp_semaine: '4', css_plus: '.tete { border-bottom: 4px solid red; }' }));
  verifier('apparence enregistrée', r.code === 303 && reglage('devise') === 'Village <script>du Saulnois' && reglage('taille') === 'grande' && JSON.stringify(reglage('sections')) === '["village","actus","agenda","semaine"]', r.code + ' ' + r.texte.match(/class="faute"[^>]*>(.{0,300})/)?.[1]);
  r = await h.demander('/'); t = r.texte;
  verifier('devise sous le nom, sans balise active', t.includes('<small>Village &lt;script&gt;du Saulnois</small>') && !t.includes('<script>du'));
  verifier('texte plus grand, titres à empattements, pages resserrées', t.includes('<html lang="fr" class="x-grand">') && /<body class="t-relief p-serif l-serre">/.test(t), t.match(/<body[^>]*>/)?.[0]);
  verifier('pied de page : le mot et le lien vers l\'extérieur', t.includes('<p class="pied-mot">Permanence le samedi.</p>') && t.includes('<h2>Suivre la commune</h2><ul><li><a href="https://www.facebook.com/bechy" rel="noopener">Facebook</a></li></ul>'));
  verifier('accueil dans l\'ordre choisi : le village avant les sept jours', t.indexOf('id="vil"') > 0 && t.indexOf('id="vil"') < t.indexOf('id="sem"'), `${t.indexOf('id="vil"')} ${t.indexOf('id="sem"')}`);
  t = t.match(/<link rel="stylesheet" href="(\/perso\.css\?v=\w+)">/)?.[1]; r = await h.demander(t || '/rien'); verifier('feuille de style en plus, servie à part', r.code === 200 && r.tetes.get('content-type').startsWith('text/css') && r.tetes.get('x-content-type-options') === 'nosniff' && r.texte === '.tete { border-bottom: 4px solid red; }', r.texte);
  r = await m.demander('/gestion'); verifier('l\'espace mairie garde sa propre mise en forme', !r.texte.includes('perso.css') && !r.texte.includes('x-grand'));
  r = await m.poster('/gestion/apparence', apparence({ s0_nom: 'Piège', s0_site: 'javascript:alert(1)' })); verifier('lien du pied de page : adresse piégée refusée', r.code === 422 && r.texte.includes('https://') && reglage('suivre')[0][1] === 'https://www.facebook.com/bechy', r.code);
  r = await m.poster('/gestion/apparence', apparence({ taille: 'énorme', titres: '<b>', largeur: 'x' })); verifier('choix inconnus ramenés à ceux d\'origine', r.code === 303 && reglage('taille') === 'normale' && reglage('titres') === 'theme' && reglage('largeur') === 'normale', r.code);
  r = await h.demander('/'); verifier('tout retiré : le site reprend sa forme d\'origine', r.texte.includes('<html lang="fr">') && r.texte.includes('<body class="t-relief">') && !r.texte.includes('perso.css') && !r.texte.includes('pied-mot') && !r.texte.includes('Suivre la commune') && r.texte.indexOf('id="sem"') < r.texte.indexOf('id="vil"'));
  await m.poster('/gestion/mode', { faire: 'simple' }, '/gestion');
  r = await m.poster('/gestion/apparence', apparence({ css_plus: 'body { display: none; }' })); verifier('en mode simple, la feuille de style ne se change pas', r.code === 303 && reglage('css_plus') === '', JSON.stringify(reglage('css_plus')));
  await m.poster('/gestion/mode', { faire: 'avance' }, '/gestion');

  // Se soigner : la feuille de L'atlas des soins, recopiée et servie par le site dans un cadre isolé
  const cp = reglage('cp'), isole = 'sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals"';
  verifier('un site neuf a « Se soigner » d\'office', JSON.stringify(reglage('outils')) === '["sante"]', JSON.stringify(reglage('outils')));
  r = await h.demander('/sante');
  verifier('page des habitants : la feuille, dans un cadre isolé, servie par le site', r.code === 200 && r.texte.includes('Se soigner à Béchy') && r.texte.includes(`<iframe class="module-atlas" ${isole} src="/atlas/feuille.html?lecture#${cp}/B%C3%A9chy"`) && r.texte.includes('data-imprimer-atlas'), r.texte.match(/<iframe[^>]*>/)?.[0]);
  verifier('aucun autre site n\'est affiché ni contacté par le visiteur', !r.tetes.get('content-security-policy').includes('frame-src') && !r.texte.includes(ATLAS + 'module') && !/<iframe[^>]*src="https?:/.test(r.texte), r.tetes.get('content-security-policy'));
  r = await h.demander('/atlas/feuille.html?lecture'); t = r.tetes.get('content-security-policy') || '';
  verifier('la feuille de l\'Atlas est servie par le site', r.code === 200 && r.texte.includes('Feuille d\'essai') && r.tetes.get('content-type').startsWith('text/html') && r.tetes.get('access-control-allow-origin') === '*' && r.tetes.get('x-robots-tag') === 'noindex', r.code);
  verifier('elle ne peut vivre que dans un cadre isolé de ce site', t.includes('sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals') && t.includes("frame-ancestors 'self'") && !t.includes('allow-same-origin') && t.includes("form-action 'none'"), t);
  verifier('ses consignes d\'origine sont remplacées, le script du site est glissé avant les siens', !r.texte.includes('http-equiv') && !r.texte.includes('rel="manifest"') && /<link rel="stylesheet" href="\/extension\/sante\/atlas-lecture\.css\?v=[^"]+"><script src="\/extension\/sante\/atlas-hote\.js\?v=[^"]+" data-atlas="http:\/\/127\.0\.0\.1:\d+\/atlas\/"><\/script><script src="outils\.js">/.test(r.texte), r.texte.slice(0, 400));
  r = await h.demander('/atlas/outils.js'); verifier('ses scripts aussi', r.code === 200 && r.tetes.get('content-type').startsWith('application/javascript') && r.texte === '// outils' && r.tetes.get('x-content-type-options') === 'nosniff', r.code);
  await h.demander('/atlas/outils.js'); await h.demander('/atlas/feuille.html'); verifier('une copie est gardée : l\'Atlas n\'est demandé qu\'une fois', vus['/atlas/outils.js'] === 1 && vus['/atlas/feuille.html'] === 1, JSON.stringify(vus));
  for (const x of ['secret.txt', 'atlas.js', 'donnees/recherche.json', 'donnees/cabinets/x/../../../secret.json', 'feuille.html/x', 'module.php']) { r = await h.demander('/atlas/' + x); verifier(`hors de la liste permise : ${x}`, r.code === 404, r.code); }
  verifier('et rien de cela n\'a été demandé à l\'Atlas', Object.keys(vus).every(k => ['/atlas/feuille.html', '/atlas/outils.js'].includes(k)), Object.keys(vus).join(' '));
  r = await h.demander('/assets/site.js'); verifier('le cadre prend la hauteur que la feuille annonce, et n\'écoute qu\'elle', r.texte.includes("e.data.atlas !== 'hauteur'") && r.texte.includes('cadre.contentWindow === e.source') && r.texte.includes("postMessage('imprimer'"));
  r = await h.demander('/extension/sante/atlas-hote.js'); verifier('le script glissé annonce la hauteur et n\'écoute que le site', r.code === 200 && r.texte.includes("atlas: 'hauteur'") && r.texte.includes('e.source === parent') && r.texte.includes('replaceState'));
  r = await h.demander('/'); verifier('lien en bas du site', r.texte.includes('href="/sante">Se soigner</a>'));
  r = await m.poster('/gestion/publier', { type: 'actu', titre: 'Où se soigner', texte: 'Voici la liste.\n\n[se-soigner]\n\nBonne santé.' }); const ids = sql("SELECT id FROM articles WHERE titre='Où se soigner'")[0]?.[0];
  r = await h.demander('/actualites/' + ids); verifier('la feuille se pose dans n\'importe quelle page', r.texte.includes(`<p>Voici la liste.</p><iframe class="module-atlas" ${isole} src="/atlas/feuille.html?lecture#`) && r.texte.includes('<p>Bonne santé.</p>') && !r.texte.includes('[se-soigner]'), r.texte.match(/Voici la liste.{0,200}/)?.[0]);
  r = await m.poster('/gestion/rendu', { texte: 'Avant\n\n[se-soigner]' }, '/gestion'); verifier('dans l\'aperçu de l\'éditeur, un encadré la remplace', r.texte.includes('class="module-attente"') && !r.texte.includes('<iframe'), r.texte);
  r = await m.demander('/gestion/publier/' + ids); verifier('bouton « Soignants » offert à l\'éditeur', r.texte.includes('data-boutons="[[&quot;Soignants&quot;'));
  r = await m.demander('/gestion/sante'); verifier('écran de la mairie : rubriques, et l\'atelier de l\'Atlas pour imprimer avec son logo', r.code === 200 && r.texte.includes('name="r_generaliste" value="1" checked') && r.texte.includes('name="r_ehpad" value="1">') && !r.texte.includes('name="direct"') && r.texte.includes(`<iframe class="module-atlas feuille-atlas" src="${ATLAS}feuille.html#${cp}/B%C3%A9chy"`) && r.tetes.get('content-security-policy').includes(`frame-src http://127.0.0.1:${F}`), r.code);
  r = await m.poster('/gestion/sante', {}); verifier('aucune rubrique : refusé', r.code === 422 && reglage('sante') === null, r.code);
  r = await m.poster('/gestion/sante', { r_pharmacie: '1', r_generaliste: '1', r_ehpad: '1', r_inconnue: '1' }); verifier('rubriques choisies', r.code === 303 && JSON.stringify(reglage('sante')) === '{"rubriques":["generaliste","pharmacie","ehpad"]}', JSON.stringify(reglage('sante')));
  r = await h.demander('/sante'); verifier('elles passent dans l\'adresse de la feuille', r.texte.includes(`src="/atlas/feuille.html?lecture#${cp}/B%C3%A9chy/generaliste,pharmacie,ehpad"`));
  for (const x of readdirSync(join(dossier, 'atlas'))) rmSync(join(dossier, 'atlas', x)); faux.atlasEnPanne = true;
  r = await h.demander('/sante'); verifier('Atlas muet et aucune copie : un simple lien, jamais de cadre vers un autre site', r.code === 200 && !r.texte.includes('<iframe') && r.texte.includes(`href="${ATLAS}feuille.html#${cp}/B%C3%A9chy/generaliste,pharmacie,ehpad"`) && r.texte.includes('ne peut pas s\'afficher'), r.texte.match(/porte-atlas.{0,200}/)?.[0]);
  r = await h.demander('/atlas/outils.js'); verifier('et le fichier demandé le dit', r.code === 502, r.code);
  faux.atlasEnPanne = false; r = await h.demander('/sante'); verifier('Atlas revenu : la feuille revient', r.texte.includes('<iframe class="module-atlas"'));
  faux.atlasEnPanne = true; r = await h.demander('/atlas/feuille.html'); verifier('Atlas muet mais copie gardée : la copie sert', r.code === 200 && r.texte.includes('Feuille d\'essai'), r.code); faux.atlasEnPanne = false;
  r = await h.demander('/sitemap.xml'); verifier('dans le plan du site', r.texte.includes('/sante</loc>'));
  r = await h.demander('/recherche?q=pharmacie'); verifier('trouvée par la recherche', r.texte.includes('href="/sante"'));
  r = await h.demander('/mentions'); verifier('dite dans les mentions légales', r.texte.includes('atlas-des-soins.irreductix.fr') && r.texte.includes('aucun autre site'));
  r = await h.demander('/sante', { method: 'POST', body: new URLSearchParams({ x: '1' }) }); verifier('rien à envoyer à cette page', r.code !== 200, r.code);
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'sante' }); r = await h.demander('/sante'); verifier('module éteint : la page disparaît', r.code === 404, r.code);
  r = await h.demander('/atlas/feuille.html'); verifier('la copie de l\'Atlas n\'est plus servie', r.code === 404, r.code);
  r = await h.demander('/actualites/' + ids); verifier('et la feuille posée dans une page ne laisse aucune trace', !r.texte.includes('<iframe') && !r.texte.includes('[se-soigner]') && r.texte.includes('<p>Bonne santé.</p>'));
  r = await h.demander('/'); verifier('son lien non plus', !r.texte.includes('href="/sante"'));

  // Qualité de l'air : l'indice ATMO relevé par le site auprès d'Atmo France
  r = await h.demander('/air'); verifier('module éteint : la page n\'existe pas', r.code === 404 && !vus['/air'], r.code);
  await m.poster('/gestion/modules', { faire: 'activer', module: 'air' });
  r = await h.demander('/air'); t = r.texte;
  verifier('indice du jour affiché', r.code === 200 && t.includes('<section class="air-jour air-3"') && t.includes('>Dégradé</h2>') && t.includes('Air, eau et météo à Béchy'), r.code);
  verifier('eau demandée pour la bonne commune, une seule fois', faux.eauCommune === '57057' && vus['/eau'] === 1, faux.eauCommune + ' ' + vus['/eau']);
  verifier('polluant par polluant, sans celui qui n\'est pas mesuré', t.includes('Particules fines (PM2,5)</th><td><span class="air-pastille air-3"></span>Dégradé') && t.includes('Ozone</th><td><span class="air-pastille air-2"></span>Moyen') && !t.includes('Dioxyde de soufre'));
  verifier('prévision du lendemain', t.includes('<h2>Demain</h2>') && t.includes('<strong>Moyen</strong>'));
  verifier('source citée, sans balise active', t.includes('Atmo &lt;b&gt;d&#039;essai') && !t.includes('<b>d') && t.includes('ODbL'));
  verifier('seules la bonne commune et de vraies dates sont gardées', Object.keys(reglage('air_copie').jours).length === 2 && !JSON.stringify(reglage('air_copie')).includes('99999'), JSON.stringify(reglage('air_copie')));
  verifier('le visiteur ne contacte personne : le site relève lui-même', !t.includes('data.atmo-france.org') && !/<(script|img|iframe)[^>]*src="https?:/.test(t));
  await h.demander('/air'); await h.demander('/'); verifier('un relevé sert trois heures', vus['/air'] === 1, vus['/air']);
  r = await h.demander('/'); verifier('pas sur l\'accueil tant que la mairie ne le demande pas', !r.texte.includes('air-une') && r.texte.includes('href="/air">Air, eau et météo</a>'));
  r = await m.demander('/gestion/air'); verifier('écran de la mairie', r.code === 200 && r.texte.includes('class="pastille-etat air-g3">Dégradé') && r.texte.includes('name="voir_air"') && r.texte.includes('Relever maintenant'), r.code);
  await m.poster('/gestion/air', { voir_air: '1' }); r = await h.demander('/'); verifier('affiché sur l\'accueil à la demande', reglage('sections')[0] === 'air' && r.texte.includes('<aside class="large ligne-accueil air-une air-3"') && r.texte.includes('<strong>Dégradé</strong>'), JSON.stringify(reglage('sections')));
  faux.air = 'panne'; await m.poster('/gestion/air', { faire: 'relever' }); r = await h.demander('/air'); verifier('Atmo muet : le dernier relevé est gardé', vus['/air'] === 2 && r.texte.includes('>Dégradé</h2>') && reglage('air_copie').essai > 0, vus['/air']);
  await h.demander('/air'); verifier('et le site ne redemande pas à chaque visite', vus['/air'] === 2, vus['/air']);
  faux.air = 'vide'; await m.poster('/gestion/air', { faire: 'relever' }); r = await h.demander('/air'); verifier('commune sans indice : la page le dit', r.code === 200 && r.texte.includes('pas encore connu') && !r.texte.includes('air-jour'), r.code);
  r = await h.demander('/'); verifier('et l\'accueil n\'affiche rien', !r.texte.includes('air-une'));
  await m.poster('/gestion/air', {}); verifier('retiré de l\'accueil', !reglage('sections').includes('air'));
  r = await h.demander('/recherche?q=pollution'); verifier('trouvée par la recherche', r.texte.includes('href="/air"'));
  // Une copie périmée sert encore : le visiteur n'attend pas le relevé, qui se refait une fois sa page partie
  faux.air = 'bon'; await m.poster('/gestion/air', { faire: 'relever' });
  const vieillir = (cle, secondes) => sql(`UPDATE reglages SET valeur=json_set(valeur, '$.quand', ${Math.floor(Date.now() / 1000) - secondes}) WHERE cle='${cle}'`);
  const airVu = vus['/air']; vieillir('air_copie', 4 * 3600); faux.airCode = 2;
  r = await h.demander('/air'); verifier('copie périmée : le visiteur reçoit celle qu\'on a, sans attendre', r.texte.includes('>Dégradé</h2>'), r.code);
  for (let i = 0; i < 30 && vus['/air'] === airVu; i++) await new Promise(f => setTimeout(f, 100));
  verifier('et le relevé se refait une fois sa page partie', vus['/air'] === airVu + 1 && Object.values(reglage('air_copie').jours)[0].code === 2, vus['/air'] - airVu);
  r = await h.demander('/air'); verifier('le visiteur suivant a le nouvel indice, sans nouveau relevé', r.texte.includes('>Moyen</h2>') && vus['/air'] === airVu + 1, vus['/air'] - airVu);
  faux.airCode = 3;

  // L'eau du robinet, sur la même page que l'air, et l'indicateur du haut du site
  faux.air = 'bon'; await m.poster('/gestion/air', { faire: 'relever' }); await m.poster('/gestion/air', { voir_air: '1', eau_voir: '1' });
  r = await h.demander('/air'); t = r.texte;
  verifier('eau : dernier contrôle affiché', t.includes('<section id="eau" class="eau"') && t.includes('class="eau-jour eau-conforme"') && t.includes('>Conforme</h2>') && t.includes('Air et eau à Béchy'), r.code);
  verifier('eau : nitrates et dureté, rien d\'autre', t.includes('Nitrates</th><td>16 mg/L') && t.includes('35,7 °f') && t.includes('eau dure') && !t.includes('7,8'));
  verifier('eau : textes du service écrits sans balise active', t.includes('Eau &lt;b&gt;conforme') && t.includes('RESEAU &lt;i&gt;ESSAI') && !t.includes('<b>conforme') && !t.includes('<i>ESSAI'));
  let eau = reglage('eau_copie');
  verifier('eau : seul le dernier prélèvement est gardé, valeurs douteuses écartées', eau.date === jourISO(-40) && Object.keys(eau.mesures).join() === 'NO3,TH' && eau.bact === 'C' && !JSON.stringify(eau).includes('script'), JSON.stringify(eau));
  verifier('eau : le visiteur ne contacte personne', !/<(script|img|iframe|link)[^>]*(src|href)="https?:\/\/hubeau/.test(t));
  r = await h.demander('/'); verifier('accueil : l\'eau à côté de l\'air', r.texte.includes('class="eau-une"') && r.texte.includes('<strong>Conforme</strong>'));
  verifier('pas d\'indicateur tant que la mairie ne le demande pas', !r.texte.includes('class="indicateur"'));
  r = await m.demander('/gestion/air'); verifier('écran de la mairie : l\'eau et ses réglages', r.texte.includes('class="pastille-etat bon">Conforme') && r.texte.includes('name="eau_voir" value="1" checked') && r.texte.includes('name="indicateur" value="1">'));
  await m.poster('/gestion/air', { voir_air: '1', eau_voir: '1', indicateur: '1' });
  for (const c of ['/', '/mairie', '/actualites']) { r = await h.demander(c); verifier(`indicateur en haut de ${c}`, /<aside class="indicateur".*Air : <strong>dégradé<\/strong>.*Eau du robinet : <strong>conforme<\/strong>.*<header class="tete">/s.test(r.texte)); }
  r = await m.demander('/gestion'); verifier('indicateur absent de l\'espace mairie', !r.texte.includes('class="indicateur"'));
  // La météo : le temps qu'il fait, relevé par le serveur, dans l'indicateur et sur la page
  verifier('météo : pas dans l\'indicateur quand la mairie l\'a décochée', !(await h.demander('/')).texte.includes('indicateur-meteo'));
  const meteoVue = vus['/meteo'];
  await m.poster('/gestion/air', { voir_air: '1', eau_voir: '1', indicateur: '1', meteo_voir: '1' });
  r = await h.demander('/'); verifier('météo dans l\'indicateur : un dessin, un mot, la température', /class="indicateur-meteo" href="\/air#meteo"><svg class="ico-meteo"[^>]*><path d="[^"]+"\/><\/svg><span class="cache">Météo : <\/span>Pluie faible<strong>6\u00a0°C<\/strong>/.test(r.texte), (r.texte.match(/class="indicateur-meteo".{0,400}/s) || [''])[0].replace(/<svg.*?<\/svg>/s, '[dessin]'));
  r = await h.demander('/air'); t = r.texte;
  verifier('météo sur la page : le temps qu\'il fait et les jours qui viennent', t.includes('<section id="meteo" class="meteo"') && t.includes('vent de 12') && t.includes("Aujourd'hui") && t.includes('2 à 6') && t.includes('Couvert') && t.includes('open-meteo.com') && t.includes('Air, eau et météo à Béchy'), (t.match(/id="meteo".{0,300}/s) || [''])[0].replace(/<svg.*?<\/svg>/gs, '[dessin]'));
  verifier('météo demandée pour la position de la mairie, et pas à chaque visite', faux.meteoPoint === '48.986,6.378' && meteoVue >= 1 && vus['/meteo'] === meteoVue, faux.meteoPoint + ' ' + (vus['/meteo'] - meteoVue));
  // Un relevé de plus de trois heures ne dit plus le temps qu'il fait : on le tait, et il se refait une fois la page partie
  vieillir('meteo_copie', 4 * 3600);
  verifier('météo vieille de plus de trois heures : elle ne s\'affiche pas', !(await h.demander('/')).texte.includes('indicateur-meteo'));
  for (let i = 0; i < 30 && vus['/meteo'] === meteoVue; i++) await new Promise(f => setTimeout(f, 100));
  r = await h.demander('/'); verifier('et le relevé se refait une fois la page partie, une seule fois', vus['/meteo'] === meteoVue + 1 && r.texte.includes('indicateur-meteo'), vus['/meteo'] - meteoVue);
  verifier('météo : le visiteur ne contacte personne, et aucun émoji', !/<(script|img|iframe|link)[^>]*(src|href)="https?:\/\/[^"]*open-meteo/.test(t) && !/\p{Emoji_Presentation}/u.test(t));
  await m.poster('/gestion/air', { voir_air: '1', eau_voir: '1', indicateur: '1' });
  verifier('météo décochée : elle quitte l\'indicateur et la page', !(await h.demander('/')).texte.includes('indicateur-meteo') && !(await h.demander('/air')).texte.includes('id="meteo"'));
  const eauVue = vus['/eau']; await h.demander('/air'); await h.demander('/'); verifier('eau : un relevé sert un jour', vus['/eau'] === eauVue, vus['/eau']);
  faux.eau = 'non'; await m.poster('/gestion/air', { faire: 'relever' }); r = await h.demander('/air');
  verifier('eau non conforme : dit tel quel', r.texte.includes('class="eau-jour eau-non"') && r.texte.includes('>Non conforme</h2>') && r.texte.includes('Eau du robinet : <strong>non conforme</strong>'));
  faux.eau = 'panne'; await m.poster('/gestion/air', { faire: 'relever' }); eau = reglage('eau_copie'); verifier('service de l\'eau muet : le dernier contrôle est gardé', eau.essai > 0 && eau.bact === 'N', JSON.stringify(eau));
  const eauVue2 = vus['/eau']; await h.demander('/air'); await h.demander('/'); verifier('et le site ne redemande pas à chaque visite', vus['/eau'] === eauVue2, vus['/eau']);
  faux.eau = 'vide'; await m.poster('/gestion/air', { faire: 'relever' }); r = await h.demander('/air'); verifier('commune sans contrôle : pas de partie eau', !r.texte.includes('id="eau"') && r.texte.includes('Qualité de l&#039;air à Béchy') && !r.texte.includes('Eau du robinet'));
  faux.eau = 'conforme'; await m.poster('/gestion/air', { faire: 'relever' }); await m.poster('/gestion/air', { voir_air: '1', indicateur: '1' });
  r = await h.demander('/air'); verifier('eau masquée à la demande de la mairie', !r.texte.includes('id="eau"') && !r.texte.includes('Eau du robinet') && r.texte.includes('Air : <strong>dégradé</strong>'));
  await m.poster('/gestion/air', { eau_voir: '1' }); r = await h.demander('/'); verifier('indicateur retiré', !r.texte.includes('class="indicateur"') && !reglage('sections').includes('air'));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'air' }); r = await h.demander('/air'); verifier('module éteint : la page disparaît', r.code === 404, r.code);
  r = await h.demander('/'); verifier('module éteint : plus d\'indicateur', !r.texte.includes('class="indicateur"'));

  // Sept thèmes au choix, dont trois qui disposent le site autrement
  r = await m.demander('/gestion/apparence'); verifier('vingt et un thèmes proposés', ['relief', 'editorial', 'horizon', 'ardoise', 'lateral', 'portail', 'affiche', 'belvedere', 'vitrail', 'tribune', 'arche', 'onglets', 'cartel', 'fronton', 'rivage', 'littoral', 'altitude', 'sillons', 'heritage', 'sylve', 'metropole'].every(x => r.texte.includes(`name="theme" value="${x}"`) && r.texte.includes(`v-${x}`)) && (r.texte.match(/name="theme"/g) || []).length === 21);
  verifier('Apparence : l\'aperçu est le vrai site, dans un cadre', r.texte.includes('class="apercu-cadre"') && /<iframe title="Aperçu de l&#039;accueil du site"|<iframe title="Aperçu de l'accueil du site"/.test(r.texte) && r.texte.includes('?cadre=1&amp;theme='));
  { const a = await m.demander('/?cadre=1&theme=portail&c=112233&d=445566&a=jour'), b = await h.demander('/?cadre=1&theme=portail&c=112233&d=445566&a=jour');
    verifier('la mairie peut afficher son site dans un cadre de son espace, personne d\'autre', /frame-ancestors 'self'/.test(a.tetes.get('content-security-policy')) && /frame-ancestors 'none'/.test(b.tetes.get('content-security-policy')), a.tetes.get('content-security-policy'));
    verifier('l\'aperçu porte le thème, les couleurs et l\'ambiance à l\'essai, pour la mairie seulement', a.texte.includes('<body class="t-portail') && a.texte.includes('&amp;c=112233&amp;d=445566&amp;a=jour"') && !b.texte.includes('c=112233'));
    const c = await m.demander('/?cadre=1&c=112233&d=%22%3E%3Cb&a=jour'); verifier('une couleur qui n\'en est pas une ne passe pas', !c.texte.includes('c=112233') && !c.texte.includes('d="><b'));
  }
  const relief = (await h.demander('/')).texte, compter = (texte, motif) => (texte.match(motif) || []).length;
  for (const x of ['lateral', 'portail', 'affiche', 'belvedere', 'vitrail', 'tribune', 'arche', 'onglets', 'cartel', 'fronton', 'rivage', 'littoral', 'altitude', 'sillons', 'heritage', 'sylve', 'metropole']) { r = await h.demander('/?theme=' + x); verifier(`thème ${x} : à l'essai par son adresse, un seul grand titre`, r.code === 200 && r.texte.includes(`<body class="t-${x}`) && compter(r.texte, /<h1/g) === 1, r.code); }
  for (const [x, regle] of [['lateral', '.t-lateral .tete {'], ['portail', '.t-portail .tete {'], ['affiche', '.t-affiche .tete > .large {']]) { r = await h.demander('/extensions.css?theme=' + x); verifier(`thème ${x} : sa feuille est servie à part, seule`, r.code === 200 && r.tetes.get('content-type').startsWith('text/css') && r.texte.includes(regle) && ['lateral', 'portail', 'affiche'].filter(y => r.texte.includes('.t-' + y + ' ')).length === 1, r.code); }
  // Les cinq thèmes inspirés de la disposition d'autres sites de communes : chacun son haut de page, les touches jamais répétées
  const accesAvant = sql("SELECT valeur FROM reglages WHERE cle='acces'")[0]?.[0]; // deux touches le temps de ces contrôles, puis l'état d'avant
  sql(`INSERT OR REPLACE INTO reglages VALUES ('acces', '[["Conseil municipal","conseil"],["Horaires et contact","mairie"]]')`);
  for (const [x, marques] of [['belvedere', ['class="entree entree-belvedere"', 'class="chercher-belvedere"', 'class="belvedere-touches"']], ['vitrail', ['class="entree entree-vitrail"', 'class="vitrail-fond"', 'class="vitrail-liens pleins"']], ['tribune', ['class="tete-utiles"', 'class="tribune-panneau"', 'class="en-un-clic"']], ['arche', ['class="arche-photo"', 'class="arche-carte"', 'class="large acces-directs"']], ['onglets', ['class="tete-chercher"', 'class="entree entree-onglets"', 'class="rapides"']], ['cartel', ['class="tete-cartel"', 'class="cartel-carte"', 'class="cartel-pastilles"']], ['fronton', ['class="entree entree-fronton"', 'class="large fronton-texte"', 'class="large tuiles-fronton"']], ['rivage', ['class="rivage-cadre"', 'class="chercher-rivage"', 'class="rivage-trois"']], ['littoral', ['class="littoral-vague"', 'class="large littoral-pied"', 'class="large cap-littoral"']], ['altitude', ['class="altitude-nom"', 'class="altitude-courbes"', 'class="large acces-altitude"']], ['sillons', ['class="sillons-champ"', 'class="large sillons-photo"', 'class="large sommaire-sillons"']], ['heritage', ['class="heritage-triptyque"', 'class="heritage-arcade', 'class="heritage-volet heritage-proches"']], ['sylve', ['class="sylve-clairiere', 'class="sylve-lisiere"', 'class="sylve-sentier"']], ['metropole', ['class="metro-grille"', 'class="metro-guichet"', 'class="large panneaux-metro"']]]) {
    r = await h.demander('/?theme=' + x);
    verifier(`thème ${x} : son haut de page, sans répéter les touches`, marques.every(q => r.texte.includes(q)) && !r.texte.includes('<nav class="large acces"') && !r.texte.includes('class="territoire'), marques.filter(q => !r.texte.includes(q)).join(' '));
    r = await h.demander('/mairie?theme=' + x); verifier(`thème ${x} : les autres pages gardent le gabarit du site`, r.code === 200 && r.texte.includes(`<body class="t-${x}`) && r.texte.includes('<header class="tete">') && compter(r.texte, /<h1/g) === 1, r.code);
  }
  // Rivage, Fronton et Cartel, repris sur les retours d'usage : la photo en grand, les noms sur deux lignes, des pictogrammes
  r = await h.demander('/?theme=rivage'); t = r.texte;
  verifier('Rivage : la scène, ses nuages, son onglet', t.includes('<div class="rivage-scene">') && /<svg class="rivage-nuages"[^>]*aria-hidden="true">(<path[^>]*\/>){3}<\/svg>/.test(t) && /<a class="rivage-onglet" href="\/(demarches|mairie)">/.test(t), (t.match(/class="rivage-onglet"[^>]*>/) || [''])[0]);
  verifier('Rivage : les grandes entrées, le nom sur deux lignes', t.includes('<span class="deux"><span>Conseil</span> <b>municipal</b></span>') && t.includes('<span class="deux"><span>Horaires</span> <b>et contact</b></span>'), (t.match(/class="rivage-trois">.{0,400}/s) || [''])[0].replace(/<svg.*?<\/svg>/gs, '[dessin]'));
  r = await h.demander('/?theme=fronton'); t = r.texte;
  verifier('Fronton : le nom, déjà dans l\'en-tête, n\'est plus répété à l\'écran', /<h1 class="cache">[^<]+<\/h1>/.test(t) && /class="fronton-scene( sans-photo)?"/.test(t) && t.includes('class="fronton-aplat"') && t.includes('class="guichet"'));
  await m.poster('/gestion/modules', { faire: 'activer', module: 'demarches' });
  r = await h.demander('/?theme=cartel'); t = r.texte;
  verifier('Cartel : un pictogramme dans chaque tuile de « Mes démarches »', /class="demarches-cartel".*?<ul>(<li><a href="[^"]+"><svg class="ico"[^>]*>.*?<\/svg><span>[^<]+<\/span><\/a><\/li>)+<\/ul>/s.test(t), (t.match(/class="demarches-cartel".{0,300}/s) || [''])[0]);
  r = await h.demander('/?theme=rivage'); verifier('Rivage : l\'onglet mène aux démarches quand le module est allumé', r.texte.includes('<a class="rivage-onglet" href="/demarches">') && r.texte.includes('<span class="deux"><span>Mes</span> <b>démarches</b></span>'));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'demarches' });
  for (const x of ['rivage', 'fronton', 'cartel']) { r = await h.demander('/?theme=' + x); verifier(`thème ${x} : ni style en ligne ni émoji`, !/<[^>]+\sstyle=/.test(r.texte) && !/\p{Emoji_Presentation}/u.test(r.texte)); }
  r = await h.demander('/?theme=metropole'); verifier('le nom porte la largeur de son plus long mot : un thème le borne à sa case', /<h1 class="(court|moyen|long) mot-\d+">/.test(r.texte), (r.texte.match(/<h1[^>]*>/) || [''])[0]);
  // Les six thèmes des territoires : ils tiennent sans photo, et deux apportent leur police
  const photoAvant = sql("SELECT valeur FROM reglages WHERE cle='photo'")[0]?.[0];
  sql("DELETE FROM reglages WHERE cle='photo'");
  for (const [x, repli] of [['littoral', 'class="littoral-mer"'], ['altitude', 'class="altitude-courbes"'], ['sillons', 'class="sillons-champ seul"'], ['heritage', 'class="heritage-arcade vide"'], ['sylve', 'class="sylve-clairiere vide"'], ['metropole', 'class="metro-formes"']]) {
    r = await h.demander('/?theme=' + x); verifier(`thème ${x} : sans photo, un dessin en tient lieu, ni style en ligne ni émoji`, r.code === 200 && r.texte.includes(repli) && !/<[^>]+\sstyle=/.test(r.texte) && !/\p{Emoji_Presentation}/u.test(r.texte) && !/(Warning|Notice|Deprecated|Fatal error)\b/.test(r.texte), r.code);
  }
  if (photoAvant !== undefined) sql(`INSERT OR REPLACE INTO reglages VALUES ('photo', '${photoAvant.replaceAll("'", "''")}')`);
  for (const [x, police] of [['heritage', 'cormorant.woff2'], ['sylve', 'nunito.woff2']]) {
    r = await h.demander('/extensions.css?theme=' + x); const feuille = r.texte.includes(`url(extension/theme-${x}/${police}`);
    r = await h.demander(`/extension/theme-${x}/${police}`); verifier(`thème ${x} : sa police vient de son dossier`, feuille && r.code === 200 && r.tetes.get('content-type') === 'font/woff2', r.code);
  }
  accesAvant === undefined ? sql("DELETE FROM reglages WHERE cle='acces'") : sql(`INSERT OR REPLACE INTO reglages VALUES ('acces', '${accesAvant.replaceAll("'", "''")}')`);

  // La barre du haut de l'espace mairie, le mode sombre et les palettes
  r = await m.demander('/gestion'); t = r.texte;
  verifier('barre du haut : des boutons, et un interrupteur pour le mode sombre', /<button type="button" class="nuit-g" role="switch" aria-checked="false" aria-label="Mode sombre"[^>]* hidden>(<svg class="ico".*?<\/svg>){2}<\/button>/s.test(t) && /<button class="second petit" formaction="[^"]*gestion\/mode"/.test(t) && /<\/svg>Se déconnecter<\/button>/.test(t), (t.match(/<header class="barre-g">.{0,200}/s) || [''])[0]);
  verifier('menu : le logo du logiciel en bas, entier ou réduit à son sigle, mène à son site', /<a class="marque-g" href="https:\/\/[^"]+" aria-label="KOMUNÆ[^"]*"[^>]*><img class="logo"[^>]*><img class="sigle"[^>]*><\/a>/.test(t), (t.match(/class="marque-g".{0,200}/s) || [''])[0]);
  r = await h.demander((t.match(/src="(\/assets\/tot\.js[^"]*)"/) || [])[1] || '/rien'); verifier('mode sombre : remis avant le premier affichage', r.texte.includes("localStorage.getItem('komunae-sombre')"));
  r = await h.demander((t.match(/href="(\/assets\/gestion\.css[^"]*)"/) || [])[1] || '/rien'); verifier('mode sombre : ses règles', r.texte.includes('html.g-sombre .g {') && r.texte.includes('.barre-enreg {') && !/\.barre-g \{ position: sticky; bottom/.test(r.texte));
  r = await m.demander('/couleurs.css'); verifier('couleurs : une variante claire pour le mode sombre', /--claire:#[0-9a-f]{6}/.test((await h.demander('/couleurs.css')).texte));
  r = await m.demander('/gestion/apparence'); verifier('dix-huit palettes, dont celles des territoires', (r.texte.match(/<button type="button" data-c="#[0-9a-f]{6}" data-d="#[0-9a-f]{6}">/g) || []).length === 18 && ['Lagon', 'Outremer', 'Cassis', 'Argile', 'Littoral', 'Altitude', 'Sillons', 'Héritage', 'Sylve', 'Métropole'].every(x => r.texte.includes(`</svg>${x}</button>`)), (r.texte.match(/data-d="#[0-9a-f]{6}">/g) || []).length);

  // Le bouton d'accessibilité, en bas à droite de chaque page, et l'en-tête qui reste visible au défilement
  r = await h.demander('/'); t = r.texte;
  verifier('accessibilité : le bouton et son panneau, cachés tant que le script ne les montre pas', t.includes('<div class="confort" data-confort hidden><button class="confort-bouton" id="confort-bouton" type="button" aria-expanded="false" aria-controls="confort-panneau">') && t.includes('<section class="confort-panneau" id="confort-panneau" aria-labelledby="confort-titre" hidden>') && t.includes('<a class="saut" href="#confort-bouton" data-confort-lien hidden>'));
  verifier('accessibilité : quatre tailles de texte et quatre réglages', compter(t, /data-taille="\d" aria-pressed/g) === 4 && ['contraste', 'aere', 'liens', 'calme'].every(x => t.includes(`data-option="${x}" aria-pressed="false"`)) && t.includes('data-remise') && t.includes('role="status" data-confort-dit'));
  verifier('accessibilité : ni style en ligne ni script en ligne', !/<div class="confort".*?style=/s.test(t) && !/<script(?![^>]*\bsrc=)(?![^>]*ld\+json)/.test(t));
  r = await h.demander((t.match(/src="(\/assets\/tot\.js[^"]*)"/) || [])[1] || '/rien'); verifier('accessibilité : les choix du visiteur sont remis avant le premier affichage', r.code === 200 && r.texte.includes("localStorage.getItem('komunae-confort')") && r.texte.includes('contraste|aere|liens|calme'));
  r = await h.demander((t.match(/href="(\/assets\/style\.css[^"]*)"/) || [])[1] || '/rien'); verifier('accessibilité : chaque réglage a ses règles', ['.c-t3 {', 'html.c-contraste {', '.c-aere ', '.c-liens ', '.c-calme *'].every(x => r.texte.includes(x)) && r.texte.includes('var(--agrandi, 1)'), r.code);
  r = await m.demander('/gestion'); verifier('accessibilité : le bouton reste sur le site public', !r.texte.includes('data-confort'));
  r = await m.demander('/gestion/apparence'); verifier('Apparence : en-tête au défilement et bouton d\'accessibilité', ['name="entete" value="defile" checked', 'name="entete" value="suit"', 'name="confort" value="oui" checked', 'name="confort" value="non"'].every(x => r.texte.includes(x)), ['entete', 'confort'].map(x => (r.texte.match(new RegExp(`name="${x}"[^>]*>`, 'g')) || []).join(' ')).join(' | '));
  verifier('en-tête : il part avec la page tant que la mairie n\'a rien choisi', !/<body class="[^"]*e-suit/.test(t));
  r = await m.poster('/gestion/apparence', apparence({ entete: 'suit', confort: 'non' })); verifier('Apparence : les deux réglages enregistrés', r.code === 303 && reglage('entete') === 'suit' && reglage('confort') === 'non', r.code);
  r = await h.demander('/mairie'); verifier('en-tête qui reste visible : la page le dit au script et à la feuille de style', /<body class="t-relief e-suit">/.test(r.texte), (r.texte.match(/<body[^>]*>/) || [''])[0]);
  verifier('bouton d\'accessibilité retiré par la mairie : plus rien dans la page', !r.texte.includes('data-confort'));
  r = await m.poster('/gestion/apparence', apparence({ entete: '<b>', confort: 'peut-être' })); verifier('choix inconnus : l\'en-tête et le bouton reviennent à l\'origine', r.code === 303 && reglage('entete') === 'defile' && reglage('confort') === 'oui', r.code);
  r = await h.demander('/'); verifier('et le site reprend sa forme d\'origine', /<body class="t-relief">/.test(r.texte) && r.texte.includes('data-confort hidden'));
  // PanneauPocket : le panneau de la commune par le widget officiel, sur sa page seulement
  await m.poster('/gestion/modules', { faire: 'activer', module: 'panneaupocket' });
  const cadres = x => x.tetes.get('content-security-policy').match(/frame-src [^;]*/)?.[0] || '';
  r = await h.demander('/panneaupocket'); verifier('PanneauPocket : sans réglage, la page le dit et ne charge rien', r.code === 200 && r.texte.includes('arrive bientôt') && !r.texte.includes('<iframe') && cadres(r) === '', cadres(r));
  r = await m.poster('/gestion/panneaupocket', { colle: 'https://exemple.fr/ville/123456-ailleurs' }); verifier('PanneauPocket : une autre adresse est refusée', r.code === 422 && reglage('panneaupocket') === null, r.code);
  r = await m.poster('/gestion/panneaupocket', { colle: '<iframe src="https://app.panneaupocket.com/embeded/1387824406" width="300" height="518" frameborder="0">' }); verifier('PanneauPocket : le code du widget est reconnu, seul son numéro est gardé', r.code === 303 && JSON.stringify(reglage('panneaupocket')) === '{"id":"1387824406","page":""}', JSON.stringify(reglage('panneaupocket')));
  r = await m.poster('/gestion/panneaupocket', { colle: 'https://app.panneaupocket.com/ville/123456789-exemple-57000?panneau=12"><script>' }); verifier('PanneauPocket : l\'adresse de la page est reconnue, sans ce qui la suit', JSON.stringify(reglage('panneaupocket')) === '{"id":"123456789","page":"https://app.panneaupocket.com/ville/123456789-exemple-57000"}', JSON.stringify(reglage('panneaupocket')));
  r = await h.demander('/panneaupocket'); t = r.texte;
  verifier('PanneauPocket : le widget dans un cadre isolé, et la marche à suivre', t.includes('src="https://app.panneaupocket.com/embeded/123456789"') && t.includes('sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"') && t.includes('referrerpolicy="no-referrer"') && t.includes('Les recevoir sur votre téléphone') && t.includes('href="https://app.panneaupocket.com/ville/123456789-exemple-57000"') && !t.includes('<script>'));
  verifier('PanneauPocket : cette page, et elle seule, peut afficher le service', cadres(r) === 'frame-src https://app.panneaupocket.com' && cadres(await h.demander('/')) === '' && cadres(await h.demander('/mairie')) === '', cadres(r));
  await m.poster('/gestion/panneaupocket', { faire: 'accueil', voir_panneaupocket: '1' }); r = await h.demander('/');
  verifier('PanneauPocket : sur l\'accueil, un lien, jamais le cadre', r.texte.includes('aria-label="PanneauPocket"') && r.texte.includes('href="/panneaupocket">Voir le panneau</a>') && !r.texte.includes('<iframe'));
  r = await h.demander('/mentions'); verifier('PanneauPocket : les mentions légales disent que cette page se connecte ailleurs', r.texte.includes('app.panneaupocket.com'));
  sql("UPDATE reglages SET valeur='{\"id\":\"12\\\"><script>\",\"page\":\"javascript:alert(1)\"}' WHERE cle='panneaupocket'"); r = await h.demander('/panneaupocket');
  verifier('PanneauPocket : un réglage abîmé n\'affiche rien', r.code === 200 && r.texte.includes('arrive bientôt') && !r.texte.includes('<script>') && !r.texte.includes('javascript:'), r.code);
  await m.poster('/gestion/panneaupocket', { colle: '' }); verifier('PanneauPocket : champ vidé, le panneau est débranché', reglage('panneaupocket') === null);
  await m.poster('/gestion/panneaupocket', { faire: 'accueil' }); verifier('PanneauPocket : son rappel quitte l\'accueil', !reglage('sections').includes('panneaupocket'), JSON.stringify(reglage('sections')));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'panneaupocket' }); r = await h.demander('/panneaupocket'); verifier('PanneauPocket : éteint, sa page disparaît', r.code === 404, r.code);
  // Distinctions : les panneaux de l'entrée de la commune, dessinés par le site
  await m.poster('/gestion/modules', { faire: 'activer', module: 'distinctions' });
  r = await m.poster('/gestion/distinctions', { faire: 'ajouter', nom: 'Villes et villages <b>fleuris</b>', detail: '2 fleurs', annee: '2019', lien: 'https://exemple.fr/label', dessin: 'fleur' }); verifier('distinction ajoutée', r.code === 303 && reglage('distinctions').length === 1, r.code);
  for (const [cas, plus] of [['nom trop court', { nom: 'x' }], ['année mal écrite', { annee: 'hier' }], ['adresse qui n\'en est pas une', { lien: 'javascript:alert(1)' }], ['dessin inconnu', { dessin: 'tete-de-mort' }]]) { r = await m.poster('/gestion/distinctions', { faire: 'ajouter', nom: 'Village étoilé', detail: '', annee: '', lien: '', dessin: 'etoile', ...plus }); verifier(`distinction refusée : ${cas}`, r.code === 422 && reglage('distinctions').length === 1, r.code); }
  r = await h.demander('/'); verifier('distinctions : pas sur l\'accueil sans demande', !r.texte.includes('class="panneaux-d"'));
  await m.poster('/gestion/distinctions', { faire: 'accueil', voir_distinctions: '1' }); r = await h.demander('/'); t = r.texte;
  verifier('distinctions : sur l\'accueil, un panneau dessiné, sans balise active ni émoji', t.includes('class="large distinctions"') && t.includes('<a class="panneau-d" href="https://exemple.fr/label" rel="noopener"><svg') && t.includes('Villes et villages &lt;b&gt;fleuris&lt;/b&gt;') && t.includes('2 fleurs, depuis 2019') && !/\p{Emoji_Presentation}/u.test(t), (t.match(/class="panneau-d".{0,200}/s) || [''])[0].replace(/<svg.*?<\/svg>/s, '[dessin]'));
  r = await m.poster('/gestion/rendu', { texte: 'Avant\n\n[distinctions]\n\nAprès' }, '/gestion'); verifier('distinctions : le marqueur les pose dans une page', r.texte.includes('class="panneaux-d"') && r.texte.includes('class="panneau-d"'), r.texte.slice(0, 200));
  sql(`UPDATE reglages SET valeur='[{"nom":["x"]},{"nom":"Bon","dessin":"<script>","lien":"javascript:x","annee":"19"},"rien"]' WHERE cle='distinctions'`); r = await h.demander('/');
  verifier('distinctions : d\'un réglage abîmé, seul ce qui a la bonne forme s\'affiche', r.code === 200 && r.texte.includes('<span class="panneau-d">') && r.texte.includes('<strong>Bon</strong>') && !r.texte.includes('javascript:') && !r.texte.includes('<script>'), r.code);
  await m.poster('/gestion/distinctions/0', { faire: 'retirer' }, '/gestion/distinctions'); verifier('distinctions : panneau retiré', reglage('distinctions').every(d => d?.nom !== 'Bon'), JSON.stringify(reglage('distinctions')));
  await m.poster('/gestion/distinctions', { faire: 'accueil' }); await m.poster('/gestion/modules', { faire: 'eteindre', module: 'distinctions' });
  verifier('distinctions : le rappel quitte l\'accueil avec le module', !reglage('sections').includes('distinctions'), JSON.stringify(reglage('sections')));
  r = await h.demander('/assets/style.css'); verifier('la feuille du cœur ne porte plus aucun thème', !/\.t-[a-z]+ /.test(r.texte) && r.texte.length < 70000, r.texte.length);
  r = await h.demander('/?theme=lateral'); verifier('Latéral : l\'état de la mairie sous le menu, la carte gardée', r.texte.includes('class="tete-guichet"') && r.texte.includes('<section class="une">') && r.texte.includes('class="territoire'));
  r = await h.demander('/?theme=portail'); t = r.texte;
  verifier('Portail : une recherche, la mairie, des tuiles à pictogramme', t.includes('class="entree entree-portail"') && t.includes('<form class="chercher-une" method="get" action="/recherche" role="search">') && t.includes('class="carte-guichet"'), r.code);
  verifier('Portail : ni carte ni touches en ligne, et le reste de l\'accueil inchangé', !t.includes('class="territoire') && !t.includes('<nav class="large acces"') && compter(t, /id="sem"/g) === compter(relief, /id="sem"/g) && compter(t, /Toutes les actualités/g) === compter(relief, /Toutes les actualités/g));
  await m.poster('/gestion/modules', { faire: 'activer', module: 'arretes' }); r = await h.demander('/?theme=portail'); const tuiles = r.texte.match(/<nav class="large services".*?<\/nav>/s)?.[0] || '';
  verifier('Portail : un module allumé a sa tuile, avec son pictogramme', tuiles.includes('href="/arretes"><svg class="ico"') && !tuiles.includes('href="/air"') && compter(tuiles, /<svg class="ico"/g) === compter(tuiles, /<li>/g), tuiles.slice(0, 300));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'arretes' });
  r = await h.demander('/mairie?theme=portail'); verifier('Portail : la recherche dans l\'en-tête des autres pages', r.texte.includes('<form class="tete-recherche"'));
  r = await h.demander('/?theme=affiche'); t = r.texte;
  verifier('Affiche : le nom en grand, la date dans l\'en-tête', t.includes('class="entree entree-affiche"') && t.includes('class="large affiche-tete"') && t.includes('class="tete-date"'));
  verifier('Affiche : les actualités montent en haut de page sans être répétées', compter(t, /Toutes les actualités/g) === compter(relief, /Toutes les actualités/g) && compter(t, /id="ag"/g) === compter(relief, /id="ag"/g) && t.indexOf('entree-affiche') < t.indexOf('id="sem"') && (compter(relief, /class="actu premiere"/g) === 0 || t.indexOf('class="actu premiere"') < t.indexOf('id="sem"')), [compter(t, /Toutes les actualités/g), compter(relief, /Toutes les actualités/g), compter(t, /id="ag"/g), compter(relief, /id="ag"/g)].join(' '));
  r = await h.demander('/'); verifier('sans rien demander, le thème d\'origine reste', r.texte.includes('<body class="t-relief') && !r.texte.includes('tete-guichet') && !r.texte.includes('tete-date') && !r.texte.includes('tete-recherche'));
  r = await m.poster('/gestion/apparence', apparence({ theme: 'portail' })); r = await h.demander('/'); verifier('thème choisi par la mairie', reglage('theme') === 'portail' && r.texte.includes('<body class="t-portail') && r.texte.includes('entree-portail'));
  r = await m.poster('/gestion/apparence', apparence({ theme: 'terroir' })); verifier('thème inconnu, ou retiré depuis, ignoré', reglage('theme') === 'portail');
  await m.poster('/gestion/apparence', apparence({ theme: 'relief' }));

  // Menu de l'espace mairie : davantage d'onglets, un par module allumé, des pictogrammes pleins
  await m.poster('/gestion/modules', { faire: 'activer', module: 'rendezvous' });
  r = await m.demander('/gestion'); t = r.texte.match(/<nav.*?<\/nav>/s)[0];
  verifier('nouveaux onglets au menu', ['documents', 'blocs', 'courriels', 'securite', 'etat', 'reprise', 'modules'].every(x => t.includes(`href="/gestion/${x}"`)), t.match(/href="[^"]*"/g).join(' '));
  verifier('un seul onglet pour tous les modules', t.includes('href="/gestion/modules"') && t.includes('<span>Modules</span>') && !t.includes('href="/gestion/rendezvous"'));
  r = await m.demander('/gestion/modules'); verifier('la page Modules les montre tous, allumés d\'abord', Object.keys({ signalements: 1, arretes: 1, materiel: 1, lettre: 1, rendezvous: 1, sondages: 1, annuaire: 1, demarches: 1, dechets: 1, travaux: 1, cantine: 1, bulletin: 1, urbanisme: 1, sante: 1, air: 1, cimetiere: 1, panneaupocket: 1, distinctions: 1 }).every(o => r.texte.includes(`name="module" value="${o}"`)) && (r.texte.match(/class="pastille-etat bon">Allumé/g) || []).length === 1 && (r.texte.match(/class="pastille-etat eteint">Éteint/g) || []).length === 17 && r.texte.indexOf('value="rendezvous"') < r.texte.indexOf('value="signalements"') && r.texte.includes('href="/gestion/rendezvous">Ouvrir</a>'), (r.texte.match(/pastille-etat \w+/g) || []).join(' '));
  r = await m.demander('/gestion/outils'); verifier('l\'ancienne adresse y mène', r.code === 303 && r.vers.endsWith('/gestion/modules'), r.code + ' ' + r.vers);
  verifier('pictogrammes pleins, sans trait', (t.match(/<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path/g) || []).length >= 14 && !t.includes('stroke'));
  r = await m.demander('/gestion/rendezvous'); verifier('dans un module : l\'onglet Modules reste allumé, et un lien y ramène', /href="\/gestion\/modules" aria-current="page"/.test(r.texte) && r.texte.includes('<p class="fil-g"><a class="btn second petit" href="/gestion/modules">'));
  await m.poster('/gestion/mode', { faire: 'simple' }, '/gestion'); r = await m.demander('/gestion'); t = r.texte.match(/<nav.*?<\/nav>/s)[0];
  verifier('mode simple : les onglets avancés quittent le menu, Modules reste tant qu\'un module est allumé', !['documents', 'blocs', 'courriels', 'securite', 'etat'].some(x => t.includes(`href="/gestion/${x}"`)) && t.includes('href="/gestion/modules"'));
  await m.poster('/gestion/mode', { faire: 'avance' }, '/gestion');
  for (const p of ['courriels', 'securite', 'documents', 'blocs', 'etat', 'reprise']) { r = await m.demander('/gestion/' + p); verifier(`onglet ${p}`, r.code === 200 && r.texte.includes('aria-current="page"'), r.code); r = await h.demander('/gestion/' + p); verifier(`onglet ${p} fermé au public`, r.texte.includes('name="mdp"') && !r.texte.includes('aria-current'), r.code); }
  r = await m.demander('/gestion/courriels'); verifier('courriels : la boîte de la mairie se règle ici', r.texte.includes('name="b_hote"')); r = await m.demander('/gestion/reglages'); verifier('et plus dans les réglages', !r.texte.includes('name="b_hote"'));
  r = await m.demander('/gestion/etat'); verifier('état du site : points, poids, fiche d\'aide', r.texte.includes('class="points-etat"') && r.texte.includes('pas en https') && r.texte.includes('En tout') && r.texte.includes('class="fiche-aide"') && /PHP \d+\.\d+/.test(r.texte), r.code);

  // Démarches : la liste est déjà remplie, la mairie l'ajuste
  r = await h.demander('/demarches'); verifier('démarches : module éteint, pas de page', r.code === 404, r.code);
  for (const o of ['demarches', 'dechets', 'travaux', 'cantine']) await m.poster('/gestion/modules', { faire: 'activer', module: o });
  for (const o of ['demarches', 'dechets', 'travaux', 'cantine']) { r = await m.demander('/gestion/' + o); verifier(`écran ${o}`, r.code === 200 && r.texte.includes('<p class="fil-g"><a class="btn second petit" href="/gestion/modules">'), r.code); r = await h.demander('/gestion/' + o); verifier(`écran ${o} fermé au public`, r.texte.includes('name="mdp"') && !r.texte.includes('fil-g'), r.code); }
  r = await h.demander('/demarches'); t = r.texte;
  verifier('démarches : liste d\'office, fiches officielles', r.code === 200 && t.includes('<li id="N358"><h3>Carte d\'identité</h3>') && t.includes('href="https://www.service-public.gouv.fr/particuliers/vosdroits/N358" rel="noopener"') && (t.match(/La fiche officielle/g) || []).length === 24, (t.match(/La fiche officielle/g) || []).length);
  verifier('démarches : rendez-vous proposé quand ce module est allumé', t.includes('href="/rendez-vous">Prendre rendez-vous</a>'));
  const dem = {}; for (const n of (t.match(/<li id="[A-Z]\d+"/g) || []).map(x => x.slice(8, -1))) dem['voir_' + n] = '1';
  delete dem.voir_N530;
  r = await m.poster('/gestion/demarches', { ...dem, mot_N358: 'Sur <b>rendez-vous</b> le mercredi', p0_titre: 'Carte de déchetterie', p0_texte: 'En mairie.', p0_lien: 'https://exemple.fr/carte' });
  verifier('démarches : enregistrées', r.code === 303 && reglage('demarches').cachees.join() === 'N530', r.code + ' ' + JSON.stringify(reglage('demarches')));
  r = await h.demander('/demarches'); t = r.texte;
  verifier('démarches : une masquée, le mot de la mairie, une démarche propre', !t.includes('id="N530"') && t.includes('Sur &lt;b&gt;rendez-vous&lt;/b&gt; le mercredi') && !t.includes('<b>rendez-vous') && t.includes('<h3>Carte de déchetterie</h3>') && t.includes('href="https://exemple.fr/carte" rel="noopener"'));
  r = await m.poster('/gestion/demarches', { ...dem, p0_titre: 'Piège', p0_lien: 'javascript:alert(1)' }); verifier('démarches : adresse douteuse refusée', r.code === 422 && !JSON.stringify(reglage('demarches')).includes('javascript'), r.code);
  r = await h.demander('/recherche?q=passeport'); verifier('démarches : trouvées par la recherche', r.texte.includes('href="/demarches#N360"'));
  r = await h.demander('/'); verifier('démarches : lien au pied de page', r.texte.includes('href="/demarches">Démarches</a>'));

  // Collecte des déchets : la mairie décrit les collectes, le site calcule les dates
  r = await h.demander('/dechets'); verifier('déchets : page d\'attente tant que rien n\'est décrit', r.code === 200 && r.texte.includes('arrive bientôt'), r.code);
  const jourSemaine = (new Date(jourISO(0) + 'T12:00:00').getDay() + 6) % 7 + 1; // 1 = lundi
  r = await m.poster('/gestion/dechets', { f0_nom: 'Ordures <i>ménagères', f0_couleur: 'gris', ['f0_j' + jourSemaine]: '1', f0_rythme: 'toutes', f1_nom: 'Sans jour', f1_couleur: 'jaune', f1_rythme: 'paires', feries: 'maintenue' });
  verifier('déchets : une collecte sans jour est refusée', r.code === 422 && r.texte.includes('cochez au moins un jour') && reglage('dechets') === null, r.code);
  r = await m.poster('/gestion/dechets', { f0_nom: 'Ordures <i>ménagères', f0_couleur: 'gris', ['f0_j' + jourSemaine]: '1', f0_rythme: 'toutes', f0_note: 'La veille au soir', f1_nom: 'Tri', f1_couleur: 'inconnue', ['f1_j' + jourSemaine]: '1', f1_rythme: 'bizarre', feries: 'maintenue', dates: jourISO(10).split('-').reverse().join('/') + ' : Encombrants', info: 'Déchetterie ouverte le samedi.', voir_dechets: '1' });
  const dec = reglage('dechets');
  verifier('déchets : enregistrés, valeurs inconnues ramenées à celles d\'origine', r.code === 303 && dec.flux.length === 2 && dec.flux[1].couleur === 'gris' && dec.flux[1].rythme === 'toutes' && dec.dates[0][0] === jourISO(10) && reglage('sections')[0] === 'dechets', JSON.stringify(dec));
  r = await m.poster('/gestion/dechets', { f0_nom: 'Verre', ['f0_j' + jourSemaine]: '1', f0_rythme: 'toutes', feries: 'maintenue', dates: 'le 3 mars : Sapins' }); verifier('déchets : date mal écrite refusée', r.code === 422 && reglage('dechets').flux.length === 2, r.code);
  r = await h.demander('/dechets'); t = r.texte;
  verifier('déchets : la collecte du jour en tête, puis chaque semaine', t.includes('<li class="ce-jour"><time datetime="' + jourISO(0) + '">Aujourd') && t.includes('datetime="' + jourISO(7) + '"') && t.includes('datetime="' + jourISO(21) + '"') && !t.includes('datetime="' + jourISO(28) + '"') && t.includes('<strong>Encombrants</strong>'), (t.match(/datetime="[^"]+"/g) || []).join(' '));
  verifier('déchets : noms écrits sans balise active', t.includes('Ordures &lt;i&gt;ménagères') && !t.includes('<i>ménagères'));
  verifier('déchets : la règle en mots, la déchetterie', t.includes(', chaque semaine.') && t.includes('Déchetterie ouverte le samedi.') && t.includes('class="bac bac-gris"'));
  r = await h.demander('/dechets.ics'); verifier('déchets : calendrier pour le téléphone', r.code === 200 && r.tetes.get('content-type').startsWith('text/calendar') && r.texte.startsWith('BEGIN:VCALENDAR') && r.texte.includes('DTSTART;VALUE=DATE:' + jourISO(0).replaceAll('-', '')) && r.texte.includes('SUMMARY:Collecte : Encombrants') && (r.texte.match(/BEGIN:VEVENT/g) || []).length === 17, (r.texte.match(/BEGIN:VEVENT/g) || []).length);
  r = await h.demander('/'); verifier('déchets : la prochaine collecte sur l\'accueil', r.texte.includes('class="large ligne-accueil collecte-une"') && r.texte.includes('Prochaine collecte, aujourd') && r.texte.includes('class="bac bac-gris"'));
  r = await h.demander('/recherche?q=poubelles'); verifier('déchets : trouvés par la recherche', r.texte.includes('href="/dechets"'));

  // Travaux et coupures : un avis s'affiche le jour venu et s'efface une fois terminé
  r = await h.demander('/travaux'); verifier('travaux : rien à signaler', r.code === 200 && r.texte.includes('Rien à signaler'), r.code);
  r = await m.poster('/gestion/travaux', { nature: 'eau', titre: 'Coupure <b>d\'eau', lieu: 'Rue Haute', debut: jourISO(-1), fin: jourISO(1), texte: 'De 8 h à 12 h.' }); verifier('travaux : avis enregistré', r.code === 303 && Object.keys(reglage('travaux')).length === 1, r.code);
  await m.poster('/gestion/travaux', { nature: 'route', titre: 'Route barrée', debut: jourISO(3) });
  await m.poster('/gestion/travaux', { nature: 'inconnue', titre: 'Chantier fini', debut: jourISO(-9), fin: jourISO(-2) });
  r = await m.poster('/gestion/travaux', { nature: 'travaux', titre: 'À l\'envers', debut: jourISO(5), fin: jourISO(2) }); verifier('travaux : fin avant le début refusée', r.code === 422 && Object.keys(reglage('travaux')).length === 3, r.code);
  r = await m.poster('/gestion/travaux', { nature: 'travaux', titre: 'Sans date', debut: 'demain' }); verifier('travaux : date illisible refusée', r.code === 422 && Object.keys(reglage('travaux')).length === 3, r.code);
  verifier('travaux : nature inconnue ramenée à « travaux »', reglage('travaux')[3].nature === 'travaux');
  r = await h.demander('/travaux'); t = r.texte;
  verifier('travaux : en cours et à venir, le terminé a disparu', t.includes('id="t-encours"') && t.includes('id="t-avenir"') && t.indexOf('Coupure') < t.indexOf('Route barrée') && !t.includes('Chantier fini'));
  verifier('travaux : titre écrit sans balise active, nature en étiquette', t.includes('Coupure &lt;b&gt;d&#039;eau') && !t.includes('<b>d') && t.includes('class="avis-t nature-eau"') && t.includes('Eau coupée') && t.includes('fin non connue'));
  r = await m.demander('/gestion/travaux'); verifier('travaux : la mairie voit aussi l\'avis terminé', r.texte.includes('Chantier fini') && r.texte.includes('class="pastille-etat eteint">Terminé') && r.texte.includes('class="pastille-etat bon">En cours') && r.texte.includes('class="pastille-etat conseil">À venir'));
  r = await h.demander('/'); verifier('travaux : pas sur l\'accueil sans demande', !r.texte.includes('travaux-une'));
  await m.poster('/gestion/travaux', { faire: 'accueil', voir_travaux: '1' }); r = await h.demander('/');
  verifier('travaux : sur l\'accueil, ce qui gêne cette semaine', r.texte.includes('class="large travaux-une"') && r.texte.includes('Route barrée') && r.texte.includes('Coupure &lt;b&gt;') && !r.texte.includes('De 8 h à 12 h.') && Object.keys(reglage('travaux')).length === 3);
  await m.poster('/gestion/travaux/1', { nature: 'eau', titre: 'Coupure reportée', lieu: 'Rue Haute', debut: jourISO(30), fin: jourISO(30) }); verifier('travaux : avis repris', reglage('travaux')[1].titre === 'Coupure reportée' && Object.keys(reglage('travaux')).length === 3);
  r = await h.demander('/'); verifier('travaux : un avis lointain ne s\'affiche pas sur l\'accueil', !r.texte.includes('Coupure reportée') && r.texte.includes('Route barrée'));
  await m.poster('/gestion/travaux/3', { faire: 'retirer' }); verifier('travaux : avis retiré', Object.keys(reglage('travaux')).join() === '1,2', Object.keys(reglage('travaux')).join());
  r = await m.demander('/gestion/travaux/99'); verifier('travaux : avis inconnu', r.code === 404, r.code);

  // Menus de la cantine, pour les communes qui en ont une
  r = await h.demander('/cantine'); verifier('cantine : pas encore de menus', r.code === 200 && r.texte.includes('pas encore publiés'), r.code);
  const sem = {}; for (let j = 1; j <= 5; j++) { sem['m0_' + j] = 'Entrée <b>du jour\n\nPlat ' + j + '\nDessert'; sem['m1_' + j] = 'Soupe\nGratin ' + j; sem['jour_' + j] = '1'; }
  r = await m.poster('/gestion/cantine', { ...sem, info: 'Inscription en mairie.', voir_cantine: '1' });
  let can = reglage('cantine');
  verifier('cantine : deux semaines enregistrées, lignes vides retirées', r.code === 303 && Object.keys(can.semaines).length === 2 && Object.values(can.semaines)[0][1] === 'Entrée <b>du jour\nPlat 1\nDessert' && can.jours.length === 5 && reglage('sections')[0] === 'cantine', JSON.stringify(can).slice(0, 300));
  r = await h.demander('/cantine'); t = r.texte;
  verifier('cantine : cette semaine et la suivante', t.includes('Cette semaine') && t.includes('La semaine prochaine') && (t.match(/<ol class="menus">/g) || []).length === 2 && t.includes('<li>Plat 3</li>') && t.includes('<li>Gratin 5</li>') && t.includes('Inscription en mairie.'));
  verifier('cantine : plats écrits sans balise active', t.includes('Entrée &lt;b&gt;du jour') && !t.includes('<b>du jour'));
  r = await h.demander('/'); verifier('cantine : le prochain repas sur l\'accueil', r.texte.includes('class="large ligne-accueil cantine-une"') && r.texte.includes('À la cantine, ') && (r.texte.includes('Dessert') || r.texte.includes('Gratin')));
  delete sem.jour_3; delete sem.jour_5; await m.poster('/gestion/cantine', { ...sem, voir_cantine: '1' }); r = await h.demander('/cantine');
  verifier('cantine : seuls les jours de service s\'affichent', (r.texte.match(/<h3><time /g) || []).length === 6 && !r.texte.includes('<li>Plat 3</li>') && reglage('cantine').jours.join() === '1,2,4', (r.texte.match(/<h3><time /g) || []).length);
  r = await h.demander('/recherche?q=cantine'); verifier('cantine : trouvée par la recherche', r.texte.includes('href="/cantine"'));

  // Un réglage venu d'une sauvegarde restaurée n'est jamais tenu pour sûr
  const poser = (cle, v) => sql(`UPDATE reglages SET valeur='${JSON.stringify(v).replaceAll("'", "''")}' WHERE cle='${cle}'`);
  const bons = { dechets: reglage('dechets'), travaux: reglage('travaux'), demarches: reglage('demarches'), cantine: reglage('cantine') };
  await m.poster('/gestion/dechets', { f0_nom: 'Verre', ['f0_j' + jourSemaine]: '1', f0_rythme: '2', feries: 'lendemain', voir_dechets: '1' }); r = await m.demander('/gestion/dechets');
  verifier('déchets : le rythme et le choix des jours fériés sont rappelés', r.texte.includes('<option value="2" selected>') && r.texte.includes('value="lendemain" checked') && r.texte.includes('value="Verre"'));
  poser('dechets', { flux: [{ nom: 'Piège', couleur: 'gris"><script>alert(1)</script>', jours: [1, 2, 3, 4, 5, 6, 7], rythme: ['x'], note: { a: 1 } }, 'pas une collecte'], feries: [], dates: [['pas une date', 'x'], 7], info: [] });
  poser('travaux', { 1: { nature: 'eau"><script>alert(2)</script>', titre: 'Piège deux', debut: jourISO(0), fin: '', lieu: [], texte: '' }, 2: 'pas un avis', 3: { titre: 'Sans date', debut: '<script>alert(4)</script>' } });
  poser('demarches', { cachees: 'N358', mots: { N360: ['x'] }, plus: [{ titre: 'Piège trois', lien: 'javascript:alert(3)', texte: '' }] });
  poser('cantine', { jours: 'tous', semaines: { 'pas une date': ['x'], [jourISO(0)]: 'rien' }, info: { a: 1 } });
  for (const c of ['/dechets', '/dechets.ics', '/travaux', '/demarches', '/cantine', '/']) { r = await h.demander(c); verifier(`réglage abîmé : ${c} tient bon`, r.code === 200 && !/<script>alert|javascript:alert/.test(r.texte), r.code); }
  for (const c of ['dechets', 'travaux', 'demarches', 'cantine']) { r = await m.demander('/gestion/' + c); verifier(`réglage abîmé : l'écran ${c} tient bon`, r.code === 200 && !/<script>alert|javascript:alert/.test(r.texte), r.code); }
  r = await h.demander('/dechets'); verifier('réglage abîmé : la couleur inconnue redevient grise', r.texte.includes('class="bac bac-gris"') && r.texte.includes('Piège'));
  r = await h.demander('/travaux'); verifier('réglage abîmé : la nature inconnue redevient « travaux », l\'avis sans date est écarté', r.texte.includes('class="avis-t nature-travaux"') && r.texte.includes('Piège deux') && !r.texte.includes('Sans date'));
  r = await h.demander('/demarches'); verifier('réglage abîmé : l\'adresse douteuse n\'est pas un lien', r.texte.includes('Piège trois') && !r.texte.includes('En savoir plus'));
  for (const [k, v] of Object.entries(bons)) poser(k, v);

  // Modules éteints : leurs pages et leurs blocs s'en vont, leur place sur l'accueil est gardée
  r = await m.demander('/gestion/apparence'); verifier('Apparence propose les blocs des modules allumés', ['dechets', 'travaux', 'cantine'].every(x => r.texte.includes(`name="voir_${x}" value="1" checked`)) && !r.texte.includes('name="voir_air"'));
  for (const o of ['demarches', 'dechets', 'travaux', 'cantine']) await m.poster('/gestion/modules', { faire: 'eteindre', module: o });
  for (const c of ['/demarches', '/dechets', '/dechets.ics', '/travaux', '/cantine']) { r = await h.demander(c); verifier(`${c} : module éteint, page disparue`, r.code === 404, r.code); }
  r = await h.demander('/'); verifier('modules éteints : leurs blocs quittent l\'accueil', !/collecte-une|travaux-une|cantine-une/.test(r.texte));
  r = await m.demander('/gestion/apparence'); verifier('et ne sont plus proposés dans Apparence', !r.texte.includes('name="voir_dechets"') && r.texte.includes('name="voir_semaine"'));
  await m.poster('/gestion/apparence', apparence({})); verifier('mais gardent leur place pour le jour où le module revient', ['dechets', 'travaux', 'cantine'].every(x => reglage('sections').includes(x)) && reglage('sections')[0] === 'semaine', JSON.stringify(reglage('sections')));
  verifier('et leurs réglages sont gardés', reglage('dechets').flux.length === 2 && Object.keys(reglage('travaux')).length === 2);
  for (const o of ['dechets', 'travaux', 'cantine']) await m.poster('/gestion/modules', { faire: 'activer', module: o });
  await m.poster('/gestion/apparence', apparence({})); verifier('un bloc décoché pendant que son module est allumé sort de la liste', reglage('sections').join() === 'semaine,actus,agenda,village', reglage('sections').join());
  for (const o of ['dechets', 'travaux', 'cantine']) await m.poster('/gestion/modules', { faire: 'eteindre', module: o });

  // Mots de passe forts, double authentification proposée puis exigée
  const changer = mdp => m.poster('/gestion/moi', { nom: 'Essai', courriel: 'essai@exemple.fr', mdp, mdp2: mdp, actuel: 'une phrase assez longue' });
  r = await changer('abcdefghijkl'); verifier('douze minuscules : pas assez fort', r.code === 422 && r.texte.includes('pas assez fort'), r.code);
  r = await changer('Bonjour2026!!'); verifier('un mot courant entouré de chiffres : refusé', r.code === 422 && r.texte.includes('trop facile à deviner'), r.code);
  r = await changer('Essai-Bechy-1'); verifier('le nom de la commune : refusé', r.code === 422, r.code);
  r = await m.demander('/gestion/moi'); verifier('jauge de force branchée', r.texte.includes('/assets/force.js') && r.texte.includes('autocomplete="new-password"'));
  r = await h.demander('/assets/force.js'); verifier('la jauge suit les règles du serveur', r.code === 200 && r.texte.includes('new-password') && r.texte.includes('16'));
  r = await m.poster('/gestion/securite', { double_exigee: 'tous', mdp_longueur: '16' }); verifier('exiger la double authentification sans l\'avoir soi-même : refusé', r.code === 422 && reglage('double_exigee') === null, r.code);
  r = await m.poster('/gestion/securite', { double_exigee: 'libre', mdp_longueur: '16' }); verifier('longueur des mots de passe portée à 16', r.code === 303 && reglage('mdp_longueur') === 16, r.code);
  r = await changer('Tournesol-42x'); verifier('treize caractères ne suffisent plus', r.code === 422 && r.texte.includes('16 caractères'), r.code);
  r = await m.demander('/gestion/moi'); verifier('le formulaire annonce la nouvelle longueur', r.texte.includes('16 caractères au moins') && r.texte.includes('minlength="16"'));
  await m.poster('/gestion/securite', { double_exigee: 'libre', mdp_longueur: '12' });
  r = await changer('Tournesol-42x'); verifier('mot de passe fort accepté', r.code === 303, r.code + ' ' + r.texte.match(/class="faute"[^>]*>(.{0,200})/)?.[1]);
  r = await m.demander('/gestion/securite'); verifier('sécurité : qui est protégé, et le journal', r.texte.includes('pas encore') && r.texte.includes('Google Authenticator') && r.texte.includes('<h2>Journal</h2>') && r.texte.includes('Mot de passe changé') && r.texte.includes('Règles de sécurité'));
  r = await m.demander('/gestion'); verifier('premiers pas : protéger son compte', r.texte.includes('Protéger votre compte par un code sur votre téléphone') && r.texte.includes('sur 9'));
  r = await m.demander('/gestion/double'); verifier('les applications sont nommées', r.texte.includes('Google Authenticator') && r.texte.includes('Microsoft Authenticator'));
  sql(`INSERT INTO reglages VALUES ('double_exigee', '"tous"') ON CONFLICT(cle) DO UPDATE SET valeur=excluded.valeur`);
  r = await m.demander('/gestion/comptes'); verifier('exigée : sans code, on est conduit à l\'activer', r.code === 303 && r.vers.endsWith('/gestion/double'), r.code + ' ' + r.vers);
  r = await m.demander('/gestion/double'); verifier('et l\'écran d\'activation reste ouvert', r.code === 200 && r.texte.includes('La mairie demande à chacun'));
  sql(`UPDATE reglages SET valeur='"responsables"' WHERE cle='double_exigee'`); r = await m.demander('/gestion'); verifier('exigée des responsables : même conduite', r.code === 303, r.code);
  sql(`UPDATE reglages SET valeur='"libre"' WHERE cle='double_exigee'`); r = await m.demander('/gestion'); verifier('libre : on entre', r.code === 200, r.code);

  // Documents
  r = await m.poster('/gestion/documents', { faire: 'ajouter', fichier: new Blob(['<?php echo 1;']), titre: 'Faux' }); verifier('un fichier qui n\'est pas un PDF est refusé', r.code === 422 && sql('SELECT count(*) FROM documents')[0][0] === 0, r.code);
  r = await m.poster('/gestion/documents', { faire: 'ajouter', fichier: new Blob(['%PDF-1.4\nrèglement\n%%EOF']), titre: 'Règlement <b>du cimetière' }); const doc = sql('SELECT nom, titre FROM documents')[0];
  verifier('document ajouté', r.code === 303 && /^[a-f0-9]{20}\.pdf$/.test(doc?.[0]) && doc[1] === 'Règlement <b>du cimetière', r.code);
  r = await m.demander('/gestion/documents'); verifier('listé, titre sans balise active', r.texte.includes('value="Règlement &lt;b&gt;du cimetière"') && r.texte.includes('nulle part') && r.texte.includes('value="supprimer"'));
  await m.poster('/gestion/documents', { faire: 'renommer', nom: doc[0], titre: 'Règlement du cimetière' }); verifier('renommé', sql('SELECT titre FROM documents')[0][0] === 'Règlement du cimetière');
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Où se soigner', texte: `Le [règlement](document/${doc[0]}).` });
  r = await m.demander('/gestion/documents'); verifier('cité dans un texte : plus de bouton pour le supprimer', r.texte.includes('Où se soigner') && !r.texte.includes('value="supprimer"'));
  await m.poster('/gestion/documents', { faire: 'supprimer', nom: doc[0] }); verifier('et la demande forcée est refusée', sql('SELECT count(*) FROM documents')[0][0] === 1 && existsSync(join(dossier, 'fichiers', doc[0])));
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Où se soigner', texte: 'Plus de lien.' });
  await m.poster('/gestion/documents', { faire: 'supprimer', nom: doc[0] }); verifier('plus cité : supprimé, fichier compris', sql('SELECT count(*) FROM documents')[0][0] === 0 && !existsSync(join(dossier, 'fichiers', doc[0])));
  r = await m.poster('/gestion/documents', { faire: 'supprimer', nom: '../komunae.sqlite' }); verifier('nom piégé sans effet', existsSync(join(dossier, 'komunae.sqlite')));

  // Bulletin municipal : les numéros en PDF, le dernier en avant
  r = await h.demander('/bulletin'); verifier('bulletin : module éteint, pas de page', r.code === 404, r.code);
  for (const o of ['bulletin', 'urbanisme']) await m.poster('/gestion/modules', { faire: 'activer', module: o });
  r = await h.demander('/bulletin'); verifier('bulletin : page d\'attente', r.code === 200 && r.texte.includes('seront publiés ici'), r.code);
  const pdf = (texte, nom = 'bulletin.pdf') => new File(['%PDF-1.4\n' + texte + '\n%%EOF'], nom, { type: 'application/pdf' });
  const rangees = () => readdirSync(join(dossier, 'fichiers')).length, documents = () => sql('SELECT count(*) FROM documents')[0][0], fichiersAvant = rangees();
  r = await m.poster('/gestion/bulletin', { titre: 'Bulletin <b>n° 12', jour: '2026-06-15', resume: 'Le budget.', pdf: new Blob(['<?php echo 1;']) }); verifier('bulletin : un fichier qui n\'est pas un PDF est refusé', r.code === 422 && reglage('bulletins') === null && documents() === 0 && rangees() === fichiersAvant, r.code);
  r = await m.poster('/gestion/bulletin', { titre: '', jour: '2026-06-15', pdf: pdf('a') }); verifier('bulletin : titre exigé, et rien n\'est rangé', r.code === 422 && documents() === 0 && rangees() === fichiersAvant, r.code);
  r = await m.poster('/gestion/bulletin', { titre: 'Bulletin <b>n° 12', jour: '2026-06-15', resume: 'Le budget.', pdf: pdf('douze') }); verifier('bulletin : numéro mis en ligne', r.code === 303 && Object.keys(reglage('bulletins')).length === 1 && sql('SELECT titre FROM documents')[0][0] === 'Bulletin <b>n° 12', r.code);
  await m.poster('/gestion/bulletin', { titre: 'Bulletin n° 13', jour: '2026-12-01', pdf: pdf('treize') });
  await m.poster('/gestion/bulletin', { titre: 'Bulletin n° 11', jour: '2025-12-01', pdf: pdf('onze') });
  const bul = reglage('bulletins');
  r = await h.demander('/bulletin'); t = r.texte;
  verifier('bulletin : le plus récent en avant, les autres par année', t.includes('<h2 id="dernier-b">Bulletin n° 13</h2>') && t.includes('Dernier numéro, décembre 2026') && t.indexOf('<h3>2026</h3>') > 0 && t.indexOf('<h3>2026</h3>') < t.indexOf('<h3>2025</h3>') && t.includes(`href="/document/${bul[2].doc}"`), Object.keys(bul).join());
  verifier('bulletin : titre écrit sans balise active', t.includes('Bulletin &lt;b&gt;n° 12') && !t.includes('<b>n° 12'));
  r = await h.demander('/document/' + bul[1].doc); verifier('bulletin : le PDF se lit', r.code === 200 && r.tetes.get('content-type') === 'application/pdf' && r.texte.includes('douze'), r.code);
  r = await m.demander('/gestion/documents'); verifier('bulletin : ses fichiers sont dans Documents, sans bouton pour les supprimer', r.texte.includes('Bulletin municipal : Bulletin n° 13') && !r.texte.includes('value="supprimer"'));
  await m.poster('/gestion/documents', { faire: 'supprimer', nom: bul[2].doc }); verifier('bulletin : la suppression forcée depuis Documents est refusée', existsSync(join(dossier, 'fichiers', bul[2].doc)) && documents() === 3);
  await m.poster('/gestion/bulletin/1', { titre: 'Bulletin n° 12', jour: '2026-06-15', resume: '', pdf: pdf('douze bis') }); const bul2 = reglage('bulletins');
  verifier('bulletin : numéro repris, fichier remplacé, l\'ancien effacé', bul2[1].titre === 'Bulletin n° 12' && bul2[1].doc !== bul[1].doc && !existsSync(join(dossier, 'fichiers', bul[1].doc)) && documents() === 3 && sql(`SELECT titre FROM documents WHERE nom='${bul2[1].doc}'`)[0][0] === 'Bulletin n° 12', JSON.stringify(bul2[1]));
  await m.poster('/gestion/bulletin/2', { titre: 'Bulletin n° 13, hiver', jour: '2026-12-01' }); verifier('bulletin : titre repris sans toucher au fichier', reglage('bulletins')[2].doc === bul[2].doc && reglage('bulletins')[2].titre === 'Bulletin n° 13, hiver');
  r = await h.demander('/'); verifier('bulletin : pas sur l\'accueil sans demande', !r.texte.includes('bulletin-une'));
  await m.poster('/gestion/bulletin', { faire: 'accueil', voir_bulletin: '1' }); r = await h.demander('/'); verifier('bulletin : annoncé sur l\'accueil', r.texte.includes('class="large ligne-accueil bulletin-une"') && r.texte.includes('Bulletin n° 13, hiver') && reglage('sections').at(-1) === 'bulletin' && Object.keys(reglage('bulletins')).length === 3, reglage('sections').join());
  r = await h.demander('/recherche?q=bulletin'); verifier('bulletin : trouvé par la recherche', r.texte.includes('href="/bulletin"'));
  await m.poster('/gestion/bulletin/3', { faire: 'retirer' }); verifier('bulletin : numéro retiré, fichier compris', Object.keys(reglage('bulletins')).join() === '1,2' && !existsSync(join(dossier, 'fichiers', bul[3].doc)) && documents() === 2);
  r = await m.demander('/gestion/bulletin/99'); verifier('bulletin : numéro inconnu', r.code === 404, r.code);
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Où se soigner', texte: `Le [bulletin](document/${bul2[1].doc}).` });
  await m.poster('/gestion/bulletin/1', { faire: 'retirer' }); verifier('bulletin : un numéro cité dans une actualité reste parmi les documents', existsSync(join(dossier, 'fichiers', bul2[1].doc)) && documents() === 2 && Object.keys(reglage('bulletins')).join() === '2');
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Où se soigner', texte: 'Plus de lien.' }); await m.poster('/gestion/documents', { faire: 'supprimer', nom: bul2[1].doc });
  const bonsB = reglage('bulletins');
  poser('bulletins', { 1: { titre: 'Piège', jour: '2026-01-01', doc: '../komunae.sqlite' }, 2: { titre: '<script>alert(5)</script>', jour: 'x', doc: bonsB[2].doc }, 3: 'rien', 4: { titre: 'Sans fichier', jour: '2026-02-01', doc: 'aaaaaaaaaaaaaaaaaaaa.pdf' } });
  r = await h.demander('/bulletin'); verifier('bulletin : réglage abîmé, la page tient bon', r.code === 200 && !r.texte.includes('alert(5)') && !r.texte.includes('komunae.sqlite') && !r.texte.includes('Sans fichier') && r.texte.includes('seront publiés ici'), r.code);
  r = await m.demander('/gestion/bulletin'); verifier('bulletin : et l\'écran de la mairie aussi', r.code === 200 && r.texte.includes('Fichier manquant') && !r.texte.includes('alert(5)') && !r.texte.includes('komunae.sqlite'), r.code);
  poser('bulletins', bonsB);

  // Urbanisme : le document en vigueur relevé sur le Géoportail de l'urbanisme, le guichet de la mairie, les autorisations
  r = await h.demander('/urbanisme'); t = r.texte;
  verifier('urbanisme : le document en vigueur, relevé sans rien saisir', r.code === 200 && t.includes('À Béchy, les règles d\'urbanisme sont celles d\'un plan local d\'urbanisme (PLU)</strong>, dans sa version approuvée le 9 juillet 2012') && t.includes('href="https://www.geoportail-urbanisme.gouv.fr/document/by-id/' + 'a'.repeat(32) + '"') && t.includes('/map/?documentId=' + 'a'.repeat(32)), r.code);
  verifier('urbanisme : ni document retiré, ni type inconnu, ni identifiant douteux', !t.includes('b'.repeat(32)) && !t.includes('c'.repeat(32)) && !t.includes('alert(6)') && reglage('urba_copie').docs.length === 1, JSON.stringify(reglage('urba_copie')));
  verifier('urbanisme : la question est posée par le point de la mairie', /^\{"type":"Point","coordinates":\[-?\d+(\.\d+)?,-?\d+(\.\d+)?\]\}$/.test(faux.urbaPoint || ''), faux.urbaPoint);
  verifier('urbanisme : cinq autorisations, leurs fiches officielles et l\'assistant', ['F17578', 'F1986', 'F17665', 'F17669', 'F1633', 'R52221', 'N319'].every(n => t.includes(`href="https://www.service-public.gouv.fr/particuliers/vosdroits/${n}" rel="noopener"`)) && t.includes('Réponse : un mois.'));
  verifier('urbanisme : le visiteur ne contacte personne', !/<(script|img|iframe)[^>]*src="https?:/.test(t));
  const urbaVu = vus['/urba/document']; await h.demander('/urbanisme'); verifier('urbanisme : un relevé sert une semaine', vus['/urba/document'] === urbaVu && urbaVu === 1, urbaVu);
  r = await m.poster('/gestion/urbanisme', { auto: '1', guichet: 'javascript:alert(7)', guichet_nom: 'Guichet', mot: '' }); verifier('urbanisme : adresse de guichet douteuse refusée', r.code === 422 && reglage('urbanisme') === null, r.code);
  r = await m.poster('/gestion/urbanisme', { auto: '1', guichet: 'https://exemple.fr/guichet', guichet_nom: 'Guichet <b>numérique', mot: 'Permanence le **mardi**.', doc_titre: 'Règlement <i>du PLU', pdf: pdf('règlement', 'reglement.pdf') });
  const urb = reglage('urbanisme');
  verifier('urbanisme : réglages et document enregistrés', r.code === 303 && urb.guichet === 'https://exemple.fr/guichet' && urb.docs.length === 1 && /^[a-f0-9]{20}\.pdf$/.test(urb.docs[0][0]) && documents() === 2, JSON.stringify(urb));
  r = await h.demander('/urbanisme'); t = r.texte;
  verifier('urbanisme : guichet, mot de la mairie, document à télécharger', t.includes('<a class="btn" href="https://exemple.fr/guichet" rel="noopener">Déposer en ligne</a>') && t.includes('Guichet &lt;b&gt;numérique') && t.includes('<strong>mardi</strong>') && t.includes(`href="/document/${urb.docs[0][0]}">Règlement &lt;i&gt;du PLU</a>`) && t.includes('href="/rendez-vous">Prendre rendez-vous</a>'));
  r = await m.poster('/gestion/urbanisme', { auto: '1', guichet: 'https://exemple.fr/guichet', pdf: pdf('sans titre') }); verifier('urbanisme : un document sans titre est refusé', r.code === 422 && reglage('urbanisme').docs.length === 1 && documents() === 2, r.code);
  await m.poster('/gestion/urbanisme', { faire: 'retirer', nom: reglage('bulletins')[2].doc }); verifier('urbanisme : on ne retire d\'ici que ses propres documents', existsSync(join(dossier, 'fichiers', reglage('bulletins')[2].doc)) && documents() === 2);
  faux.urba = 'plui'; await m.poster('/gestion/urbanisme', { faire: 'relever' }); r = await h.demander('/urbanisme'); verifier('urbanisme : plan intercommunal reconnu', r.texte.includes('celles d\'un plan local d\'urbanisme intercommunal (PLUi)</strong>'));
  faux.urba = 'rnu'; await m.poster('/gestion/urbanisme', { faire: 'relever' }); r = await h.demander('/urbanisme'); verifier('urbanisme : commune sans document, règlement national', r.texte.includes('règlement national d\'urbanisme') && !r.texte.includes('document/by-id'));
  faux.urba = 'panne'; await m.poster('/gestion/urbanisme', { faire: 'relever' }); r = await h.demander('/urbanisme'); verifier('urbanisme : service muet, le dernier relevé est gardé', reglage('urba_copie').essai > 0 && r.texte.includes('règlement national d\'urbanisme'));
  const urbaVu2 = vus['/urba/municipality']; await h.demander('/urbanisme'); verifier('urbanisme : et le site ne redemande pas à chaque visite', vus['/urba/municipality'] === urbaVu2, urbaVu2);
  faux.urba = 'plu'; await m.poster('/gestion/urbanisme', { faire: 'relever' });
  r = await m.demander('/gestion/urbanisme'); verifier('urbanisme : écran de la mairie', r.texte.includes('class="pastille-etat bon">PLU</span>') && r.texte.includes('BECHY &lt;i&gt;ESSAI') && r.texte.includes('name="guichet"') && r.texte.includes('Relever maintenant'));
  await m.poster('/gestion/urbanisme', { guichet: '', mot: '' }); r = await h.demander('/urbanisme'); verifier('urbanisme : la mairie peut taire le relevé et son guichet', !r.texte.includes('document/by-id') && !r.texte.includes('Déposer en ligne') && r.texte.includes('En mairie, aux heures') && r.texte.includes('id="u-quoi"') && r.texte.includes('À télécharger'));
  r = await h.demander('/recherche?q=permis'); verifier('urbanisme : trouvé par la recherche', r.texte.includes('href="/urbanisme"'));
  poser('urbanisme', { guichet: 'javascript:alert(8)', guichet_nom: ['x'], mot: { a: 1 }, docs: [['../komunae.sqlite', 'Piège'], 'rien', [urb.docs[0][0], '<script>alert(9)</script>']], auto: 'oui' });
  poser('urba_copie', { quand: Math.floor(Date.now() / 1000), essai: 0, rnu: 'peut-être', docs: [{ id: '"><script>alert(10)</script>', type: 'PLU', titre: 'x', date: 'x' }, { id: 'd'.repeat(32), type: '<b>', titre: 'x', date: '' }, 'rien'] });
  for (const c of ['/urbanisme', '/gestion/urbanisme']) { r = await (c.startsWith('/gestion') ? m : h).demander(c); verifier(`urbanisme : réglage abîmé, ${c} tient bon`, r.code === 200 && !/<script>alert|javascript:alert|komunae\.sqlite/.test(r.texte) && !r.texte.includes('d'.repeat(32)), r.code); }
  poser('urbanisme', urb); await m.poster('/gestion/urbanisme', { faire: 'retirer', nom: urb.docs[0][0] }); verifier('urbanisme : document retiré, fichier compris', reglage('urbanisme').docs.length === 0 && !existsSync(join(dossier, 'fichiers', urb.docs[0][0])) && documents() === 1);

  // On range : plus de numéro, plus de bloc, modules éteints
  await m.poster('/gestion/bulletin/2', { faire: 'retirer' }); await m.poster('/gestion/bulletin', { faire: 'accueil' });
  for (const o of ['bulletin', 'urbanisme']) await m.poster('/gestion/modules', { faire: 'eteindre', module: o });
  for (const c of ['/bulletin', '/urbanisme']) { r = await h.demander(c); verifier(`${c} : module éteint, page disparue`, r.code === 404, r.code); }
  verifier('rangé : plus aucun document, bloc retiré de l\'accueil', documents() === 0 && rangees() === fichiersAvant && !reglage('sections').includes('bulletin'), documents() + ' ' + reglage('sections').join());

  // Historique : chaque enregistrement garde la version d'avant, et la mairie peut la reprendre
  verifier('base en version 11', sql('PRAGMA user_version')[0][0] === 11, sql('PRAGMA user_version')[0][0]);
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Premier titre', texte: 'Premier texte.' });
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Deuxième titre', texte: 'Deuxième <b>texte</b>.' });
  let hist = sql(`SELECT id, titre, texte, par FROM versions WHERE genre='article' AND cible=${ids} ORDER BY id DESC`);
  verifier('publication : la version d\'avant est gardée, avec qui l\'a remplacée', hist[0]?.[1] === 'Premier titre' && hist[0][2] === 'Premier texte.' && hist[0][3] === 'Essai', JSON.stringify(hist[0]));
  const nbHist = hist.length; await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Deuxième titre', texte: 'Deuxième <b>texte</b>.' });
  verifier('enregistrer sans rien changer ne garde rien', sql(`SELECT count(*) FROM versions WHERE genre='article' AND cible=${ids}`)[0][0] === nbHist);
  r = await m.demander('/gestion/publier/' + ids); verifier('la liste des versions est sous le formulaire', r.texte.includes('class="versions-g"') && r.texte.includes('Premier titre') && r.texte.includes('value="reprendre"'));
  await m.poster('/gestion/publier/' + ids, { type: 'actu', titre: 'Troisième titre', texte: 'Troisième.' });
  r = await m.demander('/gestion/publier/' + ids); verifier('un ancien texte s\'y lit sans balise active', r.texte.includes('Deuxième &lt;b&gt;texte&lt;/b&gt;.') && !r.texte.includes('Deuxième <b>texte</b>'));
  await m.poster('/gestion/publier/' + ids, { faire: 'reprendre', version: String(hist[0][0]) });
  verifier('version reprise : le texte revient, celui qu\'il remplace est gardé', sql(`SELECT titre, texte FROM articles WHERE id=${ids}`)[0].join('|') === 'Premier titre|Premier texte.' && sql(`SELECT titre FROM versions WHERE genre='article' AND cible=${ids} ORDER BY id DESC`)[0][0] === 'Troisième titre');
  r = await h.demander('/actualites/' + ids); verifier('et le site montre la version reprise', r.texte.includes('Premier texte.'), r.code);
  await m.poster('/gestion/publier/' + ids, { faire: 'reprendre', version: '999999' }); verifier('version inconnue : rien ne change', sql(`SELECT titre FROM articles WHERE id=${ids}`)[0][0] === 'Premier titre');
  await m.poster('/gestion/pages/nouvelle', { titre: 'Page à histoire', texte: 'Un.', rubrique: 'vie-pratique' }); const idh = sql("SELECT id FROM pages WHERE titre='Page à histoire'")[0]?.[0];
  await m.poster('/gestion/pages/' + idh, { titre: 'Page à histoire', texte: 'Deux.', rubrique: 'vie-pratique' });
  hist = sql(`SELECT id, texte FROM versions WHERE genre='page' AND cible=${idh}`); verifier('page : la version d\'avant est gardée', hist.length === 1 && hist[0][1] === 'Un.', JSON.stringify(hist));
  await m.poster('/gestion/pages/' + idh, { faire: 'reprendre', version: String(hist[0]?.[0]) }); verifier('page : version reprise', sql(`SELECT texte FROM pages WHERE id=${idh}`)[0][0] === 'Un.' && sql(`SELECT count(*) FROM versions WHERE genre='page' AND cible=${idh}`)[0][0] === 2);
  await m.poster('/gestion/pages/' + idh, { faire: 'reprendre', version: String(sql(`SELECT id FROM versions WHERE genre='article' AND cible=${ids}`)[0][0]) }); verifier('la version d\'un autre texte ne se reprend pas ici', sql(`SELECT texte FROM pages WHERE id=${idh}`)[0][0] === 'Un.');
  for (let i = 0; i < 23; i++) await m.poster('/gestion/pages/' + idh, { titre: 'Page à histoire', texte: 'Texte ' + i, rubrique: 'vie-pratique' });
  verifier('vingt versions gardées, pas davantage', sql(`SELECT count(*) FROM versions WHERE genre='page' AND cible=${idh}`)[0][0] === 20);
  await m.poster('/gestion/pages/' + idh, { faire: 'supprimer' }); verifier('page supprimée : son historique aussi', sql(`SELECT count(*) FROM versions WHERE genre='page' AND cible=${idh}`)[0][0] === 0 && sql(`SELECT count(*) FROM pages WHERE id=${idh}`)[0][0] === 0);

  // Blocs de l'accueil : mot du maire, encarts, numéros utiles
  const blocs = plus => ({ mot_titre: 'Le mot du maire', mot_texte: 'Chers habitants,\n\nBienvenue sur **notre site** <script>alert(1)</script>.', mot_signe: 'Claire Dupont, maire', e0_titre: 'Inscriptions à l\'école', e0_texte: 'Jusqu\'au 30 avril.', e0_bouton: 'Écrire à la mairie', e0_vers: 'mairie#ecrire', e1_titre: 'Encombrants', e1_texte: 'Le premier mardi du mois.', numeros: 'Gendarmerie : 03 87 00 00 01\nPharmacie de garde : 32 37', voir_mot: '1', voir_encarts: '1', voir_numeros: '1', ...plus });
  r = await m.poster('/gestion/blocs', blocs({ numeros: 'Gendarmerie 03 87' })); verifier('numéro mal écrit : refusé, avec la ligne en cause', r.code === 422 && r.texte.includes('Gendarmerie 03 87') && reglage('blocs') === null, r.code);
  r = await m.poster('/gestion/blocs', blocs({ e1_bouton: 'Piège', e1_vers: 'site', e1_site: 'javascript:alert(1)' })); verifier('encart : adresse piégée refusée', r.code === 422 && reglage('blocs') === null, r.code);
  r = await m.poster('/gestion/blocs', blocs({})); verifier('blocs enregistrés et posés sur l\'accueil', r.code === 303 && JSON.stringify(reglage('sections')) === '["semaine","actus","agenda","village","mot","encarts","numeros"]' && reglage('blocs').encarts.length === 2, JSON.stringify(reglage('sections')));
  r = await h.demander('/'); t = r.texte;
  verifier('mot du maire sur l\'accueil, mis en forme, sans balise active', t.includes('<section class="large mot-maire"') && t.includes('<strong>notre site</strong>') && t.includes('&lt;script&gt;') && !t.includes('<script>alert') && t.includes('<p class="signe">Claire Dupont, maire</p>'));
  verifier('encarts, avec leur bouton', t.includes('<section class="large encarts"') && t.includes('<h3>Inscriptions à l&#039;école</h3>') && t.includes('<a class="btn" href="/mairie#ecrire">Écrire à la mairie</a>') && t.includes('<h3>Encombrants</h3>'), t.match(/<section class="large encarts".{0,300}/)?.[0]);
  verifier('numéros utiles, à composer d\'un appui', t.includes('<a href="tel:0387000001">03 87 00 00 01</a>') && t.includes('<a href="tel:3237">32 37</a>'));
  r = await m.demander('/gestion/apparence'); verifier('leur place se règle dans Apparence', ['vp_mot', 'vp_encarts', 'vp_numeros'].every(x => r.texte.includes(`name="${x}"`)));
  r = await m.poster('/gestion/blocs', blocs({ voir_mot: '0', voir_numeros: '0' })); r = await h.demander('/'); verifier('case décochée : le bloc quitte l\'accueil, son texte est gardé', !r.texte.includes('mot-maire') && !r.texte.includes('class="large numeros"') && r.texte.includes('class="large encarts"') && reglage('blocs').mot.signe === 'Claire Dupont, maire');
  r = await m.poster('/gestion/blocs', { mot_titre: '', mot_texte: '', numeros: '', voir_mot: '1', voir_encarts: '1', voir_numeros: '1' }); r = await h.demander('/'); verifier('bloc vidé : rien ne s\'affiche', !r.texte.includes('mot-maire') && !r.texte.includes('class="large encarts"') && JSON.stringify(reglage('sections')) === '["semaine","actus","agenda","village"]', JSON.stringify(reglage('sections')));

  // Réglages du serveur fournis avec le logiciel
  t = readFileSync(join(racine, '.htaccess'), 'utf8');
  verifier('compression et mémoire du navigateur demandées, sans jamais bloquer un serveur qui ne les connaît pas', /<IfModule mod_deflate\.c>\s*<IfModule mod_filter\.c>\s*AddOutputFilterByType DEFLATE/.test(t) && /<IfModule mod_headers\.c>\s*<FilesMatch "\\\.\(css\|js\|woff2\|svg\)\$">\s*Header set Cache-Control "public, max-age=31536000, immutable"/.test(t) && (t.match(/<IfModule/g) || []).length === (t.match(/<\/IfModule>/g) || []).length);
  r = await h.demander('/'); t = [...r.texte.matchAll(/(?:href|src)="(\/assets\/[^"]+)"/g)].map(x => x[1]); verifier('chaque fichier est appelé avec sa version', t.length > 4 && t.every(x => /\?v=[\w.-]+$/.test(x)), t.filter(x => !/\?v=/.test(x)).join(' '));
  for (const f of ['style.css', 'gestion.css', 'papier.css']) { t = readFileSync(join(racine, 'assets', f), 'utf8'); verifier(`${f} : polices appelées avec leur version`, !/url\([a-z-]+\.woff2\)/.test(t) && /url\(mona-sans\.woff2\?v=\d+\)/.test(t)); }

  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} catch (x) { ko++; console.log('ARRÊT', x.message, '\n' + journal.split('\n').filter(l => /PHP|Uncaught|Stack|#\d/.test(l)).slice(0, 8).join('\n')); } finally {
  serveur.kill(); services.close();
  await new Promise(r => serveur.once('exit', r));
  rmSync(dossier, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
