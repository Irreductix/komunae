// Épreuve des rendez-vous, des consultations et de l'annuaire : node tests/epreuve-modules.mjs
// Installe Béchy depuis les données publiques, puis joue l'habitant et la mairie. Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, existsSync, readFileSync, readdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const dossier = mkdtempSync(join(tmpdir(), 'komunae-'));
const P = +(process.env.PORT || 8099), B = `http://127.0.0.1:${P}`;
mkdirSync(join(dossier, 'courriels'));
const serveur = spawn(php, ['-S', `127.0.0.1:${P}`, 'index.php'], { cwd: racine, env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_COURRIELS: join(dossier, 'courriels') }, stdio: ['ignore', 'ignore', 'pipe'] });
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
    for (const [k, v] of Object.entries(champs)) f.set(k, v);
    return this.demander(c, { method: 'POST', body: f });
  }
  async faire(c, champs, page = c) { await this.poster(c, champs, page); return (await this.demander(page)).texte.match(/class="succes"[^>]*>([^<]*)/)?.[1] || ''; }
}
const jour = n => { const d = new Date(Date.now() + n * 864e5); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
const fr = j => j.split('-').reverse().join('/');
const sql = requete => JSON.parse(spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("PRAGMA busy_timeout=4000"); $r = $b->query($argv[2]); echo json_encode($r ? $r->fetchAll(PDO::FETCH_NUM) : null);', join(dossier, 'komunae.sqlite'), requete], { encoding: 'utf8' }).stdout || 'null');
const courriels = () => readdirSync(join(dossier, 'courriels')).sort().map(f => readFileSync(join(dossier, 'courriels', f), 'utf8'));

try {
  for (let i = 0; i < 40; i++) { try { await fetch(B); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur(), h2 = new Visiteur('Mozilla/5.0 (autre foyer)');
  let r, t;
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: 'une phrase assez longue' }, '/?commune=57057'); verifier('site créé', r.code === 303, r.code);
  await m.poster('/gestion/ouvrir', { faire: 'ouvrir' }, '/gestion');
  for (const p of ['rendez-vous', 'consultation', 'annuaire']) { r = await h.demander('/' + p); verifier(`module éteint : /${p} n'existe pas`, r.code === 404, r.code); }
  r = await m.demander('/gestion/modules'); verifier('les trois modules sont proposés', ['rendezvous', 'sondages', 'annuaire'].every(o => r.texte.includes(`name="module" value="${o}"`)));
  for (const o of ['rendezvous', 'sondages', 'annuaire']) await m.poster('/gestion/modules', { faire: 'activer', module: o });
  r = await h.demander('/'); verifier('liens en bas du site', ['/rendez-vous"', '/annuaire"', '/consultation"'].every(x => r.texte.includes('href="' + x)));

  // Rendez-vous
  r = await h.demander('/rendez-vous'); verifier('sans motif, la page le dit', r.code === 200 && r.texte.includes('arrive bientôt'));
  r = await m.poster('/gestion/rendezvous', { faire: 'motif', nom: '', duree: '30' }); verifier('motif sans nom refusé', r.code === 422, r.code);
  r = await m.poster('/gestion/rendezvous', { faire: 'motif', nom: 'Carte d\'identité', duree: '30', note: 'Venez avec une photo d\'identité.' }); verifier('motif ajouté', r.code === 303 && sql('SELECT count(*) FROM rdv_motifs')[0][0] === 1, r.code);
  const plages = { faire: 'reglages', accord: '0', plages: 'choisies', horizon: '30', fermes: fr(jour(1)) }; // d'abord sans relecture : le rendez-vous est pris tout de suite
  for (let i = 0; i < 7; i++) { plages[`p${i}_0_d`] = '09:00'; plages[`p${i}_0_f`] = '10:30'; plages[`p${i}_1_d`] = '18:00'; plages[`p${i}_1_f`] = '17:00'; }
  r = await m.poster('/gestion/rendezvous', plages); verifier('plages et jour fermé enregistrés', r.code === 303 && sql("SELECT valeur FROM reglages WHERE cle='rdv_fermes'")[0][0] === `["${jour(1)}"]` && JSON.parse(sql("SELECT valeur FROM reglages WHERE cle='rdv_plages'")[0][0])[0].length === 1, sql("SELECT valeur FROM reglages WHERE cle='rdv_plages'")[0]?.[0]);
  r = await h.demander('/rendez-vous'); const c1 = r.texte.match(/value="(\d{4}-\d\d-\d\d 09:00)"/)?.[1] || '', j1 = c1.slice(0, 10);      // le premier jour ouvert : après le jour fermé, et jamais un jour férié
  verifier('créneaux proposés, pas le jour fermé ni aujourd\'hui', j1 >= jour(2) && r.texte.includes(`value="${j1} 10:00"`) && !r.texte.includes(`value="${j1} 10:30"`) && !r.texte.includes(`value="${jour(1)} `) && !r.texte.includes(`value="${jour(0)} `), c1);
  verifier('cinq jours à la fois, et la suite', (r.texte.match(/<fieldset class="creneaux">/g) || []).length === 5 && r.texte.includes('Voir les jours suivants'));
  const feries = spawnSync(php, ['-r', 'require "app/noyau.php"; echo json_encode(array_map("ferie", ["2026-04-06", "2026-05-14", "2026-05-25", "2026-12-25", "2027-03-29", "2026-12-24", "2026-04-05", "2026-12-26"]));'], { cwd: racine, encoding: 'utf8', env: { ...process.env, KOMUNAE_DONNEES: dossier } }).stdout;
  verifier('jours fériés reconnus, 26 décembre compris en Moselle', feries === '[true,true,true,true,true,false,false,true]', feries);
  const moi = { motif: '1', nom: 'Mme Habitante', courriel: 'habitante@exemple.fr', telephone: '06 00 00 00 00', message: 'Première demande.' };
  r = await h.poster('/rendez-vous', { ...moi, creneau: `${jour(0)} 09:00` }); verifier('créneau d\'aujourd\'hui refusé', r.code === 422, r.code);
  r = await h.poster('/rendez-vous', { ...moi, creneau: `${j1} 09:10` }); verifier('créneau inventé refusé', r.code === 422, r.code);
  r = await h.poster('/rendez-vous', { ...moi, creneau: c1, courriel: 'pas un courriel' }); verifier('courriel refusé', r.code === 422 && sql('SELECT count(*) FROM rdv')[0][0] === 0, r.code);
  r = await h.poster('/rendez-vous', { ...moi, creneau: c1 }); const lien = r.vers;
  verifier('rendez-vous pris', r.code === 303 && /^\/rendez-vous\/[a-f0-9]{16}$/.test(lien) && sql('SELECT jour, heure, duree, etat FROM rdv')[0].join() === `${j1},09:00,30,pris`, r.code + ' ' + lien);
  verifier('confirmation à l\'habitant, avec le lien et la consigne', courriels().some(c => c.includes('À : habitante@exemple.fr') && c.includes(B + lien) && c.includes('photo d\'identité')), courriels().length);
  verifier('la mairie est prévenue, sans le nom', courriels().some(c => c.includes('À : essai@exemple.fr') && c.includes('Nouveau rendez-vous') && !c.includes('Habitante')));
  r = await h2.demander('/rendez-vous'); verifier('le créneau pris n\'est plus proposé', !r.texte.includes(`value="${c1}"`) && r.texte.includes(`value="${j1} 09:30"`));
  r = await h2.poster('/rendez-vous', { ...moi, nom: 'M. Autre', creneau: c1 }); verifier('deux personnes sur le même créneau : la seconde est refusée', r.code === 422 && sql('SELECT count(*) FROM rdv')[0][0] === 1, r.code);
  r = await h2.demander(lien); verifier('page du rendez-vous', r.code === 200 && r.texte.includes('Annuler ce rendez-vous') && r.texte.includes('Carte d&#039;identité') && r.tetes.get('x-robots-tag') === 'noindex');
  r = await h2.demander('/rendez-vous/' + '0'.repeat(16)); verifier('lien inconnu', r.code === 404, r.code);
  r = await m.demander('/gestion/rendezvous'); verifier('la mairie voit sa journée', r.texte.includes('Mme Habitante') && r.texte.includes('06 00 00 00 00') && r.texte.includes('Première demande.'));
  r = await m.demander('/gestion'); verifier('rien à faire pour après-demain, mais Modules est au menu', r.texte.includes('href="/gestion/modules"'));
  r = await h.demander('/gestion/rendezvous'); verifier('agenda fermé au public', r.texte.includes('name="mdp"') && !r.texte.includes('Mme Habitante'));
  r = await h2.poster(lien, {}); r = await h.demander('/rendez-vous'); verifier('annulé par l\'habitant, le créneau revient', sql('SELECT etat FROM rdv')[0][0] === 'annule' && r.texte.includes(`value="${c1}"`));
  r = await h.poster('/rendez-vous', { ...moi, creneau: c1 }); const id2 = sql("SELECT id FROM rdv WHERE etat='pris'")[0][0];
  t = await m.faire('/gestion/rendezvous/' + id2, { faire: 'annuler' }, '/gestion/rendezvous'); verifier('annulé par la mairie, l\'habitant est prévenu', sql(`SELECT etat FROM rdv WHERE id=${id2}`)[0][0] === 'annule' && courriels().some(c => c.includes('est annulé') && c.includes('À : habitante@exemple.fr')), t);
  r = await h.demander('/rendez-vous'); const suite = r.texte.match(/href="(\/rendez-vous\?motif=1&amp;apres=\d{4}-\d\d-\d\d)">Voir les jours suivants/)?.[1];
  verifier('« Voir les jours suivants » : une adresse bien écrite', !!suite && !r.texte.includes('amp;amp;'), (r.texte.match(/href="[^"]*apres[^"]*"/) || [''])[0]);
  r = await h.demander((suite || '/rien').replace('&amp;', '&')); verifier('et elle mène aux jours d\'après', r.code === 200 && !r.texte.includes(`value="${c1}"`) && r.texte.includes('Revenir aux premiers jours'), r.code);
  // une même connexion ne prend pas tous les créneaux de la mairie
  r = await h2.poster('/rendez-vous', { ...moi, nom: 'Troisième', creneau: `${j1} 09:30` }); verifier('troisième rendez-vous du jour depuis la même connexion : pris', r.code === 303, r.code);
  r = await h2.poster('/rendez-vous', { ...moi, nom: 'Quatrième', creneau: `${j1} 10:00` }); verifier('le quatrième est refusé', r.code === 422 && r.texte.includes('appelez la mairie') && sql("SELECT count(*) FROM rdv WHERE nom='Quatrième'")[0][0] === 0, r.code);
  // La mairie relit chaque demande : le créneau n'est retenu qu'à son accord
  sql("DELETE FROM tentatives WHERE quoi IN ('rdv', 'rdv-jour')");
  r = await m.poster('/gestion/rendezvous', { ...plages, accord: '1' }); verifier('réglage : la mairie relit chaque demande', sql("SELECT valeur FROM reglages WHERE cle='rdv_accord'")[0][0] === 'true', r.code);
  const c2 = `${j1} 10:00`;
  r = await h.poster('/rendez-vous', { ...moi, nom: 'Première demande', creneau: c2 }); const lienA = r.vers;
  verifier('demande notée, en attente', r.code === 303 && sql("SELECT etat FROM rdv WHERE nom='Première demande'")[0][0] === 'demande', r.code);
  verifier('l\'habitant sait que rien n\'est encore pris', courriels().some(c => c.includes('Votre demande est bien arrivée') && c.includes('le rendez-vous n\'est pas pris') && c.includes(B + lienA)));
  r = await h2.demander('/rendez-vous'); verifier('le créneau demandé reste libre pour les autres', r.texte.includes(`value="${c2}"`) && r.texte.includes('Demander ce rendez-vous'));
  r = await h2.demander(lienA); verifier('page de suivi : en attente de la mairie', r.texte.includes('En attente de la confirmation de la mairie') && r.texte.includes('Annuler cette demande'));
  r = await h2.poster('/rendez-vous', { ...moi, nom: 'Seconde demande', courriel: 'second@exemple.fr', creneau: c2 }); verifier('une seconde demande pour le même créneau passe', r.code === 303 && sql("SELECT count(*) FROM rdv WHERE etat='demande'")[0][0] === 2, r.code);
  r = await m.demander('/gestion/rendezvous'); verifier('la mairie voit les demandes à valider', r.texte.includes('Demandes à valider') && r.texte.includes('Première demande') && r.texte.includes('value="accepter"'));
  r = await m.demander('/gestion/modules'); verifier('et la pastille les compte', /Rendez-vous<\/a> <b>2<span class="cache"> à traiter/.test(r.texte), (r.texte.match(/Rendez-vous<\/a>[^<]*<b>[^<]*/) || [''])[0]);
  const idA = sql("SELECT id FROM rdv WHERE nom='Première demande'")[0][0], idB = sql("SELECT id FROM rdv WHERE nom='Seconde demande'")[0][0];
  t = await m.faire('/gestion/rendezvous/' + idA, { faire: 'accepter' }, '/gestion/rendezvous');
  verifier('demande acceptée : le rendez-vous est pris, la personne prévenue', sql(`SELECT etat FROM rdv WHERE id=${idA}`)[0][0] === 'pris' && t.includes('confirmé') && courriels().some(c => c.includes('La mairie confirme votre rendez-vous') && c.includes('À : habitante@exemple.fr')), t);
  r = await h.demander('/rendez-vous'); verifier('le créneau n\'est plus proposé', !r.texte.includes(`value="${c2}"`));
  r = await m.demander('/gestion/rendezvous'); verifier('l\'autre demande ne peut plus qu\'être refusée', r.texte.includes('créneau déjà donné') && !r.texte.includes('value="accepter"'));
  t = await m.faire('/gestion/rendezvous/' + idB, { faire: 'accepter' }, '/gestion/rendezvous'); verifier('et l\'accepter de force ne passe pas', sql(`SELECT etat FROM rdv WHERE id=${idB}`)[0][0] === 'demande', t);
  t = await m.faire('/gestion/rendezvous/' + idB, { faire: 'refuser' }, '/gestion/rendezvous'); verifier('demande refusée : la personne est invitée à choisir un autre créneau', sql(`SELECT etat FROM rdv WHERE id=${idB}`)[0][0] === 'refuse' && courriels().some(c => c.includes('ne peut pas vous recevoir au créneau demandé') && c.includes('À : second@exemple.fr')), t);
  r = await h2.demander('/rendez-vous/' + sql(`SELECT code FROM rdv WHERE id=${idB}`)[0][0]); verifier('page de suivi : créneau non retenu', r.texte.includes('pas pu retenir ce créneau') && !r.texte.includes('<button>Annuler'));
  r = await h.poster('/rendez-vous', { ...moi, nom: 'Demande farfelue', creneau: c1 }); const idC = sql("SELECT id FROM rdv WHERE nom='Demande farfelue'")[0]?.[0], nb = courriels().length;
  await m.faire('/gestion/rendezvous/' + idC, { faire: 'ecarter' }, '/gestion/rendezvous'); verifier('demande écartée : effacée, sans écrire à personne', !!idC && sql("SELECT count(*) FROM rdv WHERE nom='Demande farfelue'")[0][0] === 0 && courriels().length === nb);
  r = await m.demander('/gestion'); verifier('plus rien à valider sur le bureau', !r.texte.includes('de rendez-vous</a>') || !r.texte.includes('à accepter ou à refuser'));
  r = await m.poster('/gestion/rendezvous', { faire: 'retirer', motif: '1' }); r = await h.demander('/rendez-vous'); verifier('motif retiré, les anciens rendez-vous gardés', r.texte.includes('arrive bientôt') && sql('SELECT actif FROM rdv_motifs')[0][0] === 0 && sql('SELECT count(*) FROM rdv')[0][0] === 5);

  // Consultation
  const q = { question: 'Faut-il éteindre l\'éclairage <b>la nuit</b> ?', texte: 'De minuit à cinq heures.', choix: 'Oui\nNon\n\nSans avis', fin: jour(10) };
  r = await m.poster('/gestion/sondages', { ...q, choix: 'Oui' }); verifier('une seule réponse possible : refusé', r.code === 422, r.code);
  r = await m.poster('/gestion/sondages', { ...q, fin: jour(-1) }); verifier('date passée refusée', r.code === 422, r.code);
  r = await m.poster('/gestion/sondages', q); verifier('consultation ouverte', r.code === 303 && sql('SELECT choix, ouvert, direct FROM sondages')[0].join('|') === '["Oui","Non","Sans avis"]|1|0', r.code);
  r = await h.demander('/'); verifier('annoncée sur l\'accueil, sans balise', r.texte.includes('Donner mon avis') && r.texte.includes('href="/consultation/1"') && r.texte.includes('&lt;b&gt;la nuit&lt;/b&gt;') && !r.texte.includes('<b>la nuit</b>'));
  r = await h.demander('/consultation/1'); verifier('formulaire de réponse', r.code === 200 && r.texte.includes('name="choix" value="2"') && !r.texte.includes('resultats-s'));
  r = await h.poster('/consultation/1', { choix: '7' }); verifier('réponse inventée non comptée', sql('SELECT count(*) FROM votes')[0][0] === 0);
  r = await h.poster('/consultation/1', { choix: '0' }); verifier('réponse comptée', r.code === 303 && sql('SELECT count(*) FROM votes')[0][0] === 1, r.code);
  r = await h.demander('/consultation/1'); verifier('merci, et pas de résultat avant la fin', r.texte.includes('Votre réponse est comptée') && !r.texte.includes('name="choix"') && !r.texte.includes('resultats-s'));
  r = await new Visiteur().poster('/consultation/1', { choix: '1' }); verifier('une seule réponse par foyer', sql('SELECT count(*) FROM votes')[0][0] === 1);
  await h2.poster('/consultation/1', { choix: '1' }); verifier('un autre foyer répond', sql('SELECT count(*) FROM votes')[0][0] === 2);
  verifier('aucune adresse gardée avec les réponses', sql('SELECT empreinte FROM votes').every(x => /^[a-f0-9]{24}$/.test(x[0])) && !JSON.stringify(sql('SELECT * FROM votes')).includes('127.0.0.1'));
  verifier('le choix n\'est pas gardé avec l\'empreinte : les totaux sont tenus à part', sql('SELECT choix FROM votes').every(x => x[0] === -1) && sql('SELECT resultat FROM sondages WHERE id=1')[0][0] === '[1,1,0]', JSON.stringify(sql('SELECT choix FROM votes')) + ' ' + sql('SELECT resultat FROM sondages WHERE id=1')[0][0]);
  r = await m.demander('/gestion/sondages'); verifier('la mairie suit les réponses', r.texte.includes('2 réponses') && r.texte.includes('value="clore"'));
  await m.poster('/gestion/sondages/1', { faire: 'clore' }, '/gestion/sondages'); verifier('clôture : les totaux restent, le reste est effacé', sql('SELECT ouvert, resultat FROM sondages')[0].join('|') === '0|[1,1,0]' && sql('SELECT count(*) FROM votes')[0][0] === 0, JSON.stringify(sql('SELECT ouvert, resultat FROM sondages')));
  r = await h2.demander('/consultation/1'); verifier('résultat en ligne', r.texte.includes('Résultat') && r.texte.includes('resultats-s') && r.texte.includes('2 réponses') && !r.texte.includes('name="choix"'));
  await new Visiteur('Mozilla/5.0 (retardataire)').poster('/consultation/1', { choix: '0' }); verifier('plus de réponse après la clôture', sql('SELECT resultat FROM sondages')[0][0] === '[1,1,0]' && sql('SELECT count(*) FROM votes')[0][0] === 0);
  r = await h.demander('/'); verifier('une consultation close quitte l\'accueil', !r.texte.includes('Donner mon avis'));
  await m.poster('/gestion/sondages', { ...q, question: 'Seconde question', direct: '1', fin: jour(3) }); await h.poster('/consultation/2', { choix: '2' });
  r = await h.demander('/consultation/2'); verifier('résultat au fil de l\'eau, pour qui a répondu', r.texte.includes('Où en est-on') && r.texte.includes('1 réponse.'));
  r = await h2.demander('/consultation/2'); verifier('pas avant d\'avoir répondu', !r.texte.includes('resultats-s') && r.texte.includes('name="choix"'));
  for (const a of ['A', 'B', 'C', 'D', 'E']) await new Visiteur(`Mozilla/5.0 (appareil ${a})`).poster('/consultation/2', { choix: '0' });
  verifier('une même connexion ne répond pas plus de quatre fois, quel que soit l\'appareil annoncé', sql('SELECT count(*) FROM votes WHERE sondage_id=2')[0][0] === 4 && sql('SELECT resultat FROM sondages WHERE id=2')[0][0] === '[3,0,1]', sql('SELECT count(*) FROM votes WHERE sondage_id=2')[0][0] + ' ' + sql('SELECT resultat FROM sondages WHERE id=2')[0][0]);
  sql(`UPDATE sondages SET fin='${jour(-1)}' WHERE id=2`); r = await h.demander('/consultation'); verifier('une consultation dont la date est passée se clôt seule', sql('SELECT ouvert, resultat FROM sondages WHERE id=2')[0].join('|') === '0|[3,0,1]' && r.texte.includes('Terminée le'));
  await m.poster('/gestion/sondages/2', { faire: 'supprimer' }, '/gestion/sondages'); verifier('consultation supprimée', sql('SELECT count(*) FROM sondages')[0][0] === 1);

  // Annuaire
  const fiche = { nom: 'Boulangerie Martin', genre: 'commerce', activite: 'Pains et pâtisseries', texte: 'Ouverte du mardi au dimanche.', adresse: '3 rue Haute', telephone: '03 00 00 00 01', courriel: 'boulangerie@exemple.fr', site: 'https://boulangerie.exemple.fr' };
  r = await m.poster('/gestion/annuaire/nouvelle', { ...fiche, site: 'javascript:alert(1)' }); verifier('adresse de site piégée refusée', r.code === 422 && sql('SELECT count(*) FROM fiches')[0][0] === 0, r.code);
  r = await m.poster('/gestion/annuaire/nouvelle', fiche); verifier('fiche créée par la mairie', r.code === 303, r.code);
  await m.poster('/gestion/annuaire/nouvelle', { nom: 'Dr <script>alert(1)</script> Petit', genre: 'sante', activite: 'Médecin généraliste' });
  r = await h.demander('/annuaire'); verifier('annuaire en ligne', r.code === 200 && r.texte.includes('Boulangerie Martin') && r.texte.includes('href="tel:0300000001"') && r.texte.includes('href="https://boulangerie.exemple.fr">boulangerie.exemple.fr</a>') && r.texte.includes('mailto:boulangerie@exemple.fr'));
  verifier('rien ne s\'exécute dans une fiche', !r.texte.includes('<script>alert(1)') && r.texte.includes('&lt;script&gt;'));
  r = await h.demander('/annuaire?genre=sante'); verifier('tri par catégorie', r.texte.includes('Médecin généraliste') && !r.texte.includes('Boulangerie Martin'));
  r = await h.demander('/annuaire?q=PATISSERIES'); verifier('recherche dans l\'annuaire, sans accent', r.texte.includes('Boulangerie Martin') && !r.texte.includes('Médecin généraliste'));
  r = await h.demander('/annuaire?q=zzzz'); verifier('recherche sans résultat', r.texte.includes('Rien trouvé'));
  r = await h.poster('/annuaire', { nom: 'Club de football', genre: 'association', activite: 'Football pour tous les âges', courriel: 'pas un courriel' }); verifier('fiche proposée sans courriel valide : refusée', r.code === 422, r.code);
  r = await h.poster('/annuaire', { nom: 'Club de football', genre: 'association', activite: 'Football pour tous les âges', courriel: 'foot@exemple.fr' }); verifier('fiche proposée par un habitant', r.code === 303 && sql("SELECT publie FROM fiches WHERE nom='Club de football'")[0][0] === 0, r.code);
  r = await h.demander('/annuaire'); verifier('pas en ligne avant relecture', !r.texte.includes('Club de football') && r.texte.includes('dès que la mairie'));
  verifier('la mairie est prévenue', courriels().some(c => c.includes('fiche est proposée')));
  r = await m.demander('/gestion'); verifier('à relire, sur le bureau', r.texte.includes('1 fiche proposée'));
  const idf = sql("SELECT id FROM fiches WHERE nom='Club de football'")[0][0];
  r = await m.demander('/gestion/annuaire'); verifier('fiche à relire dans l\'annuaire de la mairie', r.texte.includes('À relire') && r.texte.includes(`href="/gestion/annuaire/${idf}"`));
  r = await m.poster('/gestion/annuaire/' + idf, { nom: 'Club de football', genre: 'association', activite: 'Football pour tous les âges', courriel: 'foot@exemple.fr' }); r = await h.demander('/annuaire'); verifier('fiche relue et mise en ligne', r.texte.includes('Club de football'));
  r = await h.demander('/recherche?q=boulangerie'); verifier('la recherche du site trouve une fiche', r.texte.includes('Boulangerie Martin') && r.texte.includes('href="/annuaire?q=Boulangerie%20Martin"'));
  r = await h.demander('/sitemap.xml'); verifier('plan du site complété', ['/annuaire</loc>', '/rendez-vous</loc>', '/consultation</loc>'].every(x => r.texte.includes(x)));
  await m.poster('/gestion/annuaire/' + idf, { faire: 'supprimer' }, '/gestion/annuaire/' + idf); verifier('fiche supprimée', sql("SELECT count(*) FROM fiches WHERE nom='Club de football'")[0][0] === 0);
  await m.poster('/gestion/modules', { faire: 'eteindre', module: 'annuaire' }); r = await h.demander('/annuaire'); verifier('module éteint : la page disparaît, les fiches restent', r.code === 404 && sql('SELECT count(*) FROM fiches')[0][0] === 2, r.code);

  // Aucun lien de cet espace ne mène à une page introuvable
  {
    const vus = new Set(['/gestion']), morts = [];
    for (const c of vus) { const x = await m.demander(c); if (x.code >= 400) morts.push(c + ' ' + x.code); for (const [, l] of x.texte.matchAll(/href="(\/gestion[^"#]*)/g)) if (vus.size < 150) vus.add(l.replaceAll('&amp;', '&')); }
    verifier('aucun lien mort dans l\'espace de gestion', vus.size >= 15 && !morts.length, vus.size + ' pages, ' + morts.join(', '));
  }
  const erreurs = journal.split('\n').filter(l => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(l));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} catch (x) { ko++; console.log('ARRÊT', x.message, '\n' + journal.split('\n').filter(l => /PHP|Uncaught|Stack|#\d/.test(l)).slice(0, 8).join('\n')); } finally {
  serveur.kill();
  await new Promise(r => serveur.once('exit', r));
  rmSync(dossier, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
