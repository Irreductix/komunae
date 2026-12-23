// Épreuve du contrat des modules et des thèmes : node tests/epreuve-contrat.mjs
// Prouve qu'un contributeur ajoute un module ou un thème en déposant un dossier, sans toucher au cœur,
// qu'un dossier mal écrit est écarté sans casser le site, et que le cœur ne nomme aucun module ni aucun thème.
// Travaille sur une copie du logiciel dans un dossier temporaire : ce dossier-ci n'est jamais modifié.
import { spawn, spawnSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readFileSync, writeFileSync, cpSync, readdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const T = mkdtempSync(join(tmpdir(), 'komunae-contrat-'));
const P = +(process.env.PORT || 8094), B = `http://127.0.0.1:${P}`;
let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };
const lire = (...p) => readFileSync(join(...p), 'utf8');

/* ---------- 1. Le cœur ne nomme aucun module ni aucun thème ---------- */
const modules = readdirSync(join(racine, 'modules')).filter(x => existsSync(join(racine, 'modules', x, 'module.php')));
const themes = readdirSync(join(racine, 'themes')).filter(x => existsSync(join(racine, 'themes', x, 'theme.php')));
{ // aucun tiret long, dans le code comme dans les textes : une virgule, un deux-points ou une parenthèse font mieux
  const lus = [], avec = [], voir = d => { for (const x of readdirSync(join(racine, d), { withFileTypes: true })) { const f = d ? d + '/' + x.name : x.name; if (x.isDirectory()) { if (!['node_modules', 'donnees', 'demo'].includes(x.name)) voir(f); } else if (/\.(php|css|js|mjs|md|json|svg|html|cmd)$/.test(x.name)) { lus.push(f); if (/[\u2013-\u2015]|&[mn]dash;/.test(readFileSync(join(racine, f), 'utf8').replace('&[mn]dash;', ''))) avec.push(f); } } };
  const bancales = []; // une accolade oubliée enferme en silence tout ce qui la suit
  voir(''); for (const f of lus.filter(x => x.endsWith('.css'))) { const t = readFileSync(join(racine, f), 'utf8').replace(/\/\*[^]*?\*\/|"(?:\\.|[^"\\])*"/g, ''); if (t.split('{').length !== t.split('}').length) bancales.push(f); }
  verifier('feuilles de style : chaque accolade ouverte est refermée', !bancales.length, bancales.join(' '));
  verifier('aucun tiret long dans le logiciel', lus.length > 150 && !avec.length, lus.length + ' ' + avec.join(' '));
}
verifier('dix-huit modules et vingt et un thèmes fournis, chacun dans son dossier', modules.length === 18 && themes.length === 21, modules.length + ' ' + themes.length);
const coeur = readdirSync(join(racine, 'app')).filter(f => f.endsWith('.php'));
verifier('plus aucun module dans le dossier du cœur', !coeur.some(f => f.startsWith('module-')), coeur.filter(f => f.startsWith('module-')).join(' '));
// Un module ne se nomme que dans son dossier. Seule exception : la vitrine choisit les modules de ses aperçus.
const cites = [];
for (const f of coeur) {
  const code = lire(racine, 'app', f).split('\n').filter(l => !/^\s*(\/\/|\*|\/\*)/.test(l)).join('\n'); // sans les commentaires
  for (const m of modules) if (new RegExp(`moduleActif\\('${m}'\\)|=== '${m}'|modules\\(\\)\\['${m}'\\]`).test(code)) cites.push(`${f} : ${m}`);
  for (const t of themes.filter(t => t !== 'relief')) if (new RegExp(`theme\\(\\) [!=]== '${t}'|\\bt-${t}\\b`).test(code)) cites.push(`${f} : thème ${t}`);
}
verifier('le cœur ne nomme aucun module ni aucun thème', cites.length === 0, cites.join(', '));
{ // Le site komunae.fr vit à part, dans son dossier vitrine/ : il se sert de ces noms, qui ne doivent pas disparaître d'une version à l'autre
  const tout = coeur.map(f => lire(racine, 'app', f)).join('\n'), accueil = lire(racine, 'app/vitrine.php');
  const perdus = 'h adresseSite fixe motEnAttente entetes chemin actif logo vAttente vRecherche themes modules icone'.split(' ').filter(n => !new RegExp(`^function ${n}\\(`, 'm').test(tout));
  verifier('ce dont le site de présentation se sert existe toujours', !perdus.length && ['pageDuSite(', 'gabaritDuSite(', 'accueilDuSite('].every(n => accueil.includes(n)), perdus.join(' '));
}
const feuille = lire(racine, 'assets/style.css');
{ // les écrans communs s'ouvrent dans les trois espaces : mairie, communauté de communes, site de présentation. Un seul oubli, et un bouton y mène à « Page introuvable »
  const manque = [];
  for (const [f, d] of [['gestion.php', 'function gestion('], ['reseau.php', 'function consoleReseau('], ['vitrine.php', 'function consoleVitrine(']]) {
    const code = lire(racine, 'app', f), routes = code.slice(code.indexOf('match (true)', code.indexOf(d)), code.indexOf('gErreur()', code.indexOf(d)));
    for (const p of ['confirmer', 'securite', 'comptes', 'moi', 'double', 'mode', 'sortir', 'reglages', 'signature', 'sauvegarde']) if (!routes.includes(`$p === '${p}'`)) manque.push(f + ' : ' + p);
  }
  verifier('les écrans communs existent dans les trois espaces', !manque.length, manque.join(', '));
}
verifier('la feuille du cœur ne porte les règles d\'aucun thème', !/\.t-[a-z]+[ .:{]/.test(feuille), (feuille.match(/\.t-[a-z]+/g) || []).slice(0, 3).join(' '));
verifier('ni celle de l\'espace mairie leurs vignettes', !/\.v-[a-z]+ /.test(lire(racine, 'assets/gestion.css')));
for (const m of modules) {
  const code = lire(racine, 'modules', m, 'module.php');
  verifier(`module ${m} : se déclare lui-même`, /\nreturn \[\n    'nom' => /.test(code) && code.includes("'resume' =>"));
}
for (const t of themes) verifier(`thème ${t} : se déclare lui-même`, /\nreturn \[\n    'nom' => /.test(lire(racine, 'themes', t, 'theme.php')));
for (const d of ['modules', 'themes']) verifier(`${d}/ : fermé au navigateur`, lire(racine, d, '.htaccess').includes('Require all denied'));
verifier('le serveur interdit ces dossiers', /RewriteRule \^\(app\|donnees\|demo\|tests\|modules\|themes\|exemples\)/.test(lire(racine, '.htaccess')));

/* ---------- 2. Un contributeur dépose un module et un thème : rien d'autre n'est modifié ---------- */
const site = join(T, 'site'), donnees = join(T, 'donnees');
for (const d of ['app', 'assets', 'modules', 'themes']) cpSync(join(racine, d), join(site, d), { recursive: true });
for (const f of ['index.php', '.htaccess']) cpSync(join(racine, f), join(site, f));
mkdirSync(donnees); mkdirSync(join(donnees, 'courriels'));
cpSync(join(racine, 'exemples/modules/objets-trouves'), join(site, 'modules/objets-trouves'), { recursive: true });
cpSync(join(racine, 'exemples/themes/kraft'), join(site, 'themes/kraft'), { recursive: true });
// et des dossiers mal écrits, que le site doit écarter sans tomber
const mal = (genre, cle, code) => { mkdirSync(join(site, genre, cle), { recursive: true }); writeFileSync(join(site, genre, cle, genre === 'modules' ? 'module.php' : 'theme.php'), code); };
mal('modules', 'casse', '<?php\nreturn [ ceci n\'est pas du PHP');
mal('modules', 'sans-nom', "<?php\nreturn ['resume' => 'Un module sans nom.'];");
mal('modules', 'voleur', "<?php\nreturn ['nom' => 'Voleur', 'resume' => 'Il veut la page de la mairie.', 'pages' => ['mairie' => ['Mairie', fn() => exit('volé')]]];");
mal('modules', 'zz-doublon', "<?php\nreturn ['nom' => 'Doublon', 'resume' => 'Il veut la page d\\'un autre module.', 'pages' => ['objets-trouves' => ['Objets', fn() => exit('volé')]]];");
mal('modules', 'bavard', "<?php\nreturn ['nom' => 'Bavard', 'resume' => 'Une clé que le contrat ne connaît pas.', 'surprise' => true];");
mal('modules', 'futur', "<?php\nreturn ['nom' => 'Futur', 'resume' => 'Écrit pour un contrat plus récent.', 'contrat' => 99];");
mal('modules', 'Majuscule', "<?php\nreturn ['nom' => 'Majuscule', 'resume' => 'Un dossier mal nommé.'];");
mal('modules', 'rien', '<?php\n// un fichier qui ne déclare rien');
mal('themes', 'bancal', "<?php\nreturn ['nom' => 'Bancal', 'resume' => 'Sa fonction n\\'existe pas.', 'haut' => 'fonctionAbsente'];");
mal('themes', 'muet', '<?php\nreturn 3;');

const serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: site, env: { ...process.env, KOMUNAE_DONNEES: donnees, KOMUNAE_COURRIELS: join(donnees, 'courriels') }, stdio: ['ignore', 'ignore', 'pipe'] });
let journal = '';
serveur.stderr.on('data', d => journal += d);
class Visiteur {
  biscuits = {};
  async demander(c, o = {}) {
    const r = await fetch(B + c, { redirect: 'manual', ...o, headers: { 'user-agent': 'Mozilla/5.0 (essai)', cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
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
const sql = requete => JSON.parse(spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("PRAGMA busy_timeout=4000"); $r = $b->query($argv[2]); echo json_encode($r ? $r->fetchAll(PDO::FETCH_NUM) : null);', join(donnees, 'komunae.sqlite'), requete], { encoding: 'utf8' }).stdout || 'null');
const reglage = cle => { const v = sql(`SELECT valeur FROM reglages WHERE cle='${cle}'`)[0]?.[0]; return v === undefined ? null : JSON.parse(v); };
const jourISO = n => { const d = new Date(Date.now() + n * 864e5); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
const apparence = plus => ({ origine: 'blason', c1: '#1f5c4d', c2: '#e3b23c', ambiance: 'nuit', theme: 'relief', menu_envoye: '0', voir_semaine: '1', voir_actus: '1', voir_agenda: '1', voir_village: '1', taille: 'normale', titres: 'theme', largeur: 'normale', ...plus });

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur();
  let r, t;
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }, '/?commune=57057'); verifier('site créé malgré les dossiers mal écrits', r.code === 303, r.code);
  await m.poster('/gestion/ouvrir', { faire: 'ouvrir' }, '/gestion'); // un site neuf reste fermé au public tant que la mairie ne l'ouvre pas
  r = await h.demander('/'); verifier('le site s\'affiche', r.code === 200 && r.texte.includes('Béchy'), r.code);

  // Le module déposé
  r = await m.demander('/gestion/modules'); t = r.texte;
  verifier('le module déposé est proposé, éteint, avec son pictogramme', t.includes('name="module" value="objets-trouves"') && t.includes('Objets trouvés') && t.includes('M6 2h7l4 4v7l-4 4H6l-4-4V6z'), r.code);
  verifier('les modules fournis sont tous là', modules.every(x => t.includes(`name="module" value="${x}"`)));
  for (const [cle, raison] of [['casse', 'son code s&#039;arrête sur une erreur'], ['sans-nom', 'il manque « nom »'], ['voleur', 'l&#039;adresse « mairie » est déjà prise'], ['zz-doublon', 'l&#039;adresse « objets-trouves » est déjà prise'], ['bavard', 'une clé inconnue : « surprise »'], ['futur', 'une version plus récente du logiciel'], ['Majuscule', 'en minuscules'], ['rien', 'doit se terminer par « return']]) {
    verifier(`module mal écrit « ${cle} » : écarté, avec sa raison`, new RegExp(`<strong>${cle}</strong> : [^<]*${raison}`).test(t) && !t.includes(`name="module" value="${cle}"`), (t.match(new RegExp(`<strong>${cle}</strong>[^<]*`)) || [''])[0]);
  }
  r = await h.demander('/mairie'); verifier('la page de la mairie reste celle du cœur', r.code === 200 && !r.texte.includes('volé'), r.code);
  r = await h.demander('/objets-trouves'); verifier('module éteint : sa page n\'existe pas', r.code === 404, r.code);
  verifier('module éteint : sa table n\'existe pas encore', sql("SELECT count(*) FROM sqlite_master WHERE name='objets_trouves'")[0][0] === 0);
  await m.poster('/gestion/modules', { faire: 'activer', module: 'objets-trouves' });
  verifier('module allumé : sa table est créée, une seule fois', sql("SELECT count(*) FROM sqlite_master WHERE name='objets_trouves'")[0][0] === 1 && reglage('bases_modules')['objets-trouves'] === 1, JSON.stringify(reglage('bases_modules')));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'objets-trouves' }); await m.poster('/gestion/modules', { faire: 'activer', module: 'objets-trouves' });
  verifier('éteint puis rallumé : ses données et sa table sont gardées', reglage('bases_modules')['objets-trouves'] === 1 && reglage('outils').includes('objets-trouves'));
  r = await h.demander('/objets-trouves'); verifier('sa page s\'affiche dans l\'habillage du site', r.code === 200 && r.texte.includes('<h1>Objets trouvés</h1>') && r.texte.includes('Aucun objet en attente') && r.texte.includes('<header class="tete">'), r.code);
  r = await h.demander('/objets-trouves/quelque-chose'); verifier('rien après son adresse', r.code === 404, r.code);
  r = await h.demander('/'); verifier('son lien va de lui-même au pied de page', r.texte.includes('href="/objets-trouves">Objets trouvés</a>'));
  r = await h.demander('/gestion/objets-trouves'); verifier('son écran de mairie est fermé au public', r.texte.includes('name="mdp"'));
  r = await m.demander('/gestion/objets-trouves'); verifier('son écran de mairie s\'ouvre, rangé sous Modules', r.code === 200 && r.texte.includes('<p class="fil-g"><a class="btn second petit" href="/gestion/modules">') && r.texte.includes('Ajouter un objet'), r.code);
  r = await m.poster('/gestion/objets-trouves', { quoi: '', jour: jourISO(0) }); verifier('saisie incomplète refusée', r.code === 422 && sql('SELECT count(*) FROM objets_trouves')[0][0] === 0, r.code);
  r = await m.poster('/gestion/objets-trouves', { quoi: 'Trousseau <b>de clés', ou: 'Devant la salle des fêtes', jour: jourISO(-2) }); verifier('objet ajouté', r.code === 303 && sql('SELECT count(*) FROM objets_trouves')[0][0] === 1, r.code);
  r = await fetch(B + '/gestion/objets-trouves', { method: 'POST', body: new URLSearchParams({ quoi: 'Sans jeton', jour: jourISO(0) }), headers: { cookie: Object.entries(m.biscuits).map(x => x.join('=')).join('; ') }, redirect: 'manual' });
  verifier('un formulaire sans jeton est refusé par le cœur, le module n\'a rien à faire', r.status === 403 && sql('SELECT count(*) FROM objets_trouves')[0][0] === 1, r.status);
  r = await h.demander('/objets-trouves'); verifier('l\'objet se lit sur le site, sans balise active', r.texte.includes('Trousseau &lt;b&gt;de clés') && !r.texte.includes('<b>de clés') && r.texte.includes('Devant la salle des fêtes'));
  r = await h.demander('/recherche?q=trousseau'); verifier('il se trouve par la recherche du site', r.texte.includes('href="/objets-trouves"'));
  r = await h.demander('/extensions.css'); verifier('sa feuille de style rejoint celle du site', r.code === 200 && r.texte.includes('.objets-trouves {') && r.tetes.get('content-type').startsWith('text/css'), r.code);
  r = await m.demander('/gestion/apparence'); verifier('son bloc est proposé pour l\'accueil', r.texte.includes('name="voir_objets-trouves"') && r.texte.includes('Dernier objet trouvé (module)'));
  r = await h.demander('/'); verifier('son bloc n\'est pas sur l\'accueil sans demande', !r.texte.includes('Rapporté en mairie'));
  await m.poster('/gestion/objets-trouves', { faire: 'accueil', voir: '1' }); r = await h.demander('/');
  verifier('son bloc s\'affiche sur l\'accueil à la demande', r.texte.includes('class="large ligne-accueil" aria-label="Objets trouvés"') && r.texte.includes('Trousseau &lt;b&gt;de clés') && reglage('sections')[0] === 'objets-trouves', JSON.stringify(reglage('sections')));
  r = await m.demander('/gestion'); verifier('l\'espace mairie n\'a rien cassé', r.code === 200 && r.texte.includes('href="/gestion/modules"'), r.code);
  await m.poster('/gestion/objets-trouves/1', { faire: 'rendu' }); verifier('objet retiré', sql('SELECT count(*) FROM objets_trouves')[0][0] === 0);
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'objets-trouves' });
  r = await h.demander('/objets-trouves'); verifier('module éteint : la page disparaît', r.code === 404, r.code);
  r = await h.demander('/'); verifier('et son bloc avec elle', !r.texte.includes('Rapporté en mairie') && !r.texte.includes('href="/objets-trouves"'));
  r = await h.demander('/extensions.css'); verifier('et sa feuille de style', !r.texte.includes('.objets-trouves {'));
  for (const c of ['/modules/objets-trouves/module.php', '/extension/objets-trouves/module.php', '/extension/objets-trouves/../../index.php', '/extension/sans-nom/module.php', '/themes/kraft/theme.php', '/extension/theme-kraft/theme.php']) { r = await h.demander(c); verifier(`${c} : le code d'un module ou d'un thème ne se lit pas`, r.code === 404 && !r.texte.includes('<?php') && !r.texte.includes('return ['), r.code); }

  // Le thème déposé
  r = await m.demander('/gestion/apparence'); t = r.texte;
  verifier('le thème déposé est proposé, avec sa vignette', t.includes('name="theme" value="kraft"') && t.includes('v-kraft') && t.includes('Papier brun'), r.code);
  verifier('les thèmes fournis sont tous là', themes.every(x => t.includes(`name="theme" value="${x}"`)));
  verifier('les thèmes mal écrits ne sont pas proposés', !t.includes('value="bancal"') && !t.includes('value="muet"'));
  verifier('la note sur l\'ambiance nomme les thèmes qui ont leur propre fond', /sauf [^<]*Kraft[^<]*, qui ont leur propre fond/.test(t), (t.match(/L&#039;ambiance[^<]*|L'ambiance[^<]*/) || [''])[0]);
  r = await h.demander('/extensions-gestion.css'); verifier('sa vignette rejoint la feuille de l\'espace mairie', r.code === 200 && r.texte.includes('.v-kraft {') && r.texte.includes('.v-portail'), r.code);
  r = await h.demander('/?theme=kraft'); t = r.texte;
  verifier('à l\'essai par son adresse : sa classe, son ajout à l\'en-tête', t.includes('<body class="t-kraft') && t.includes('<p class="kraft-date">') && /extensions\.css\?v=\w+&theme=kraft/.test(t));
  r = await h.demander('/extensions.css?theme=kraft'); verifier('sa feuille est servie, seule de son espèce', r.texte.includes('.t-kraft {') && !r.texte.includes('.t-portail'));
  r = await h.demander('/?theme=bancal'); verifier('un thème écarté ne s\'essaie pas : le site garde le sien', r.code === 200 && r.texte.includes('<body class="t-relief'));
  await m.poster('/gestion/apparence', apparence({ theme: 'kraft' })); r = await h.demander('/');
  verifier('thème choisi par la mairie', reglage('theme') === 'kraft' && r.texte.includes('<body class="t-kraft') && /extensions\.css\?v=\w+"/.test(r.texte));
  rmSync(join(site, 'themes/kraft'), { recursive: true, force: true });
  r = await h.demander('/'); verifier('thème retiré du serveur : le site revient à l\'habillage d\'origine, sans erreur', r.code === 200 && r.texte.includes('<body class="t-relief'), r.code);
  rmSync(join(site, 'modules/objets-trouves'), { recursive: true, force: true });
  r = await h.demander('/'); verifier('module retiré du serveur : le site continue', r.code === 200, r.code);
  r = await m.demander('/gestion/modules'); verifier('et l\'espace mairie aussi', r.code === 200 && !r.texte.includes('objets-trouves'), r.code);

  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Exception/.test(l));
  verifier('aucune erreur PHP : les dossiers mal écrits sont écartés proprement', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
  verifier('et chaque mise à l\'écart est consignée dans le journal du serveur', ['casse', 'voleur', 'bancal'].every(x => new RegExp(`(Module|Thème) ${x} écarté`).test(journal)));

  /* ---------- 3. Un module qui s'arrête sur une erreur n'emporte pas le site ---------- */
  // a) pendant qu'il travaille : son bloc, ses emplacements, sa page, son écran lèvent une erreur
  mal('modules', 'fragile', `<?php
function fragileCasse(): string { throw new RuntimeException('panne du module fragile'); }
return ['nom' => 'Fragile', 'resume' => 'Il casse dès qu\\'on l\\'appelle.',
    'pages' => ['fragile' => ['Fragile', pageSeule('fragileCasse')]],
    'blocs' => ['fragile' => ['Bloc fragile', 'fragileCasse']],
    'emplacements' => ['haut' => 'fragileCasse', 'accueil' => 'fragileCasse', 'mentions' => 'fragileCasse'],
    'marqueurs' => ['fragile' => 'fragileCasse'],
    'attente' => 'fragileCasse', 'a_faire' => 'fragileCasse', 'recherche' => 'fragileCasse', 'documents' => 'fragileCasse',
    'gestion' => 'fragileCasse'];`);
  mal('modules', 'documents', "<?php\nreturn ['nom' => 'Documents bis', 'resume' => 'Il porte le nom d\\'un écran du cœur.', 'gestion' => fn() => exit('volé')];");
  r = await m.poster('/gestion/modules', { faire: 'activer', module: 'fragile' }); verifier('un module fragile s\'allume', r.code === 303 && reglage('outils').includes('fragile'), r.code);
  await m.poster('/gestion/apparence', apparence({ 'voir_fragile': '1' }));
  verifier('son bloc est demandé sur l\'accueil', reglage('sections').includes('fragile'), JSON.stringify(reglage('sections')));
  r = await h.demander('/'); verifier('accueil : la page s\'affiche sans lui', r.code === 200 && r.texte.includes('Béchy') && r.texte.includes('<footer'), r.code);
  r = await h.demander('/mentions'); verifier('mentions légales : la page s\'affiche sans lui', r.code === 200 && r.texte.includes('Données personnelles'), r.code);
  r = await h.demander('/recherche?q=mairie'); verifier('recherche : elle répond sans lui', r.code === 200, r.code);
  r = await h.demander('/fragile'); verifier('sa propre page dit qu\'elle ne répond pas, dans l\'habillage du site', r.code === 500 && r.texte.includes('Page indisponible') && r.texte.includes('<header class="tete">'), r.code);
  r = await m.demander('/gestion'); verifier('espace mairie : l\'accueil s\'affiche sans lui', r.code === 200 && r.texte.includes('href="/gestion/modules"'), r.code);
  r = await m.demander('/gestion/documents'); verifier('l\'onglet Documents reste celui du cœur', r.code === 200 && !r.texte.includes('volé'), r.code);
  r = await m.demander('/gestion/fragile'); verifier('son écran dit qu\'il ne répond pas, et comment l\'éteindre', r.code === 500 && r.texte.includes('Ce module ne répond pas') && r.texte.includes('href="/gestion/modules"'), r.code);
  r = await m.demander('/gestion/modules'); t = r.texte;
  verifier('la page Modules s\'affiche toujours, pour pouvoir l\'éteindre', r.code === 200 && t.includes('name="module" value="fragile"'), r.code);
  verifier('un module qui porte le nom d\'un écran du cœur est écarté', /<strong>documents<\/strong> : [^<]*écran de l&#039;espace mairie/.test(t), (t.match(/<strong>documents<\/strong>[^<]*/) || [''])[0]);
  verifier('ses pannes sont au journal du serveur', /Extension fragile : RuntimeException: panne du module fragile/.test(journal) && /Module fragile : RuntimeException/.test(journal));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'fragile' });
  r = await h.demander('/fragile'); verifier('éteint : sa page disparaît', r.code === 404, r.code);
  rmSync(join(site, 'modules/fragile'), { recursive: true, force: true }); rmSync(join(site, 'modules/documents'), { recursive: true, force: true });

  // b) une erreur que PHP ne laisse pas rattraper : deux modules donnent le même nom à leurs fonctions
  cpSync(join(racine, 'exemples/modules/objets-trouves'), join(site, 'modules/objets-trouves'), { recursive: true });
  cpSync(join(racine, 'exemples/modules/objets-trouves'), join(site, 'modules/zz-copie'), { recursive: true });
  await h.demander('/'); // cette demande-là tombe : le site note quel dossier l'a arrêté
  verifier('le dossier fautif est noté', existsSync(join(donnees, 'extensions-ecartees.json')) && lire(donnees, 'extensions-ecartees.json').includes('modules/zz-copie'), existsSync(join(donnees, 'extensions-ecartees.json')) ? lire(donnees, 'extensions-ecartees.json') : 'pas de fichier');
  r = await h.demander('/'); verifier('la demande suivante répond : le site est reparti sans lui', r.code === 200 && r.texte.includes('Béchy'), r.code);
  r = await m.demander('/gestion/modules'); t = r.texte;
  verifier('la page Modules dit pourquoi, sans chemin du serveur', /<strong>zz-copie<\/strong> : son code arrête le site : [^<]*Cannot redeclare/.test(t) && !t.includes(site.replaceAll('\\', '/')) && !t.includes(site), (t.match(/<strong>zz-copie<\/strong>[^<]*/) || [''])[0]);
  verifier('l\'autre module, lui, marche toujours', t.includes('name="module" value="objets-trouves"'));
  writeFileSync(join(site, 'modules/zz-copie/module.php'), "<?php\nreturn ['nom' => 'Copie corrigée', 'resume' => 'Ses fonctions ont maintenant leur nom à elles.'];");
  r = await m.demander('/gestion/modules'); verifier('corrigé, il est repris tout seul', r.code === 200 && r.texte.includes('name="module" value="zz-copie"') && !r.texte.includes('<strong>zz-copie</strong>'), r.code);

  // c) un texte peut pointer vers la page de n'importe quel module allumé
  await m.poster('/gestion/modules', { faire: 'activer', module: 'objets-trouves' });
  r = await m.poster('/gestion/rendu', { texte: 'Voir [les objets trouvés](objets-trouves) et [la mairie](mairie).' }, '/gestion');
  verifier('lien vers la page d\'un module déposé', r.texte.includes('<a href="/objets-trouves">les objets trouvés</a>') && r.texte.includes('<a href="/mairie">la mairie</a>'), r.texte.slice(0, 300));
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'objets-trouves' });
  r = await m.poster('/gestion/rendu', { texte: 'Voir [les objets trouvés](objets-trouves).' }, '/gestion');
  verifier('module éteint : le mot reste, le lien non', r.texte.includes('les objets trouvés') && !r.texte.includes('href="/objets-trouves"'), r.texte.slice(0, 300));
} catch (x) { ko++; console.log('ARRÊT', x.message, '\n' + journal.split('\n').filter(l => /PHP|Uncaught|Stack|#\d/.test(l)).slice(0, 8).join('\n')); } finally {
  serveur.kill();
  await new Promise(r => serveur.once('exit', r));
  rmSync(T, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
