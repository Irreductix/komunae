// Épreuve des courriels par la boîte de la mairie, de la sauvegarde et de la restauration : node tests/epreuve-sauvegarde.mjs
// La boîte est jouée par de petits serveurs d'essai (en clair, chiffré d'emblée, chiffré après le bonjour). Ne touche jamais à donnees/.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import tls from 'node:tls';
import { mkdtempSync, rmSync, existsSync, readFileSync, readdirSync, writeFileSync, unlinkSync, copyFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = dirname(dirname(fileURLToPath(import.meta.url)));
const local = join(racine, '..', 'php-local', 'php.exe');
const php = process.env.PHP || (existsSync(local) ? local : 'php');
const dossier = mkdtempSync(join(tmpdir(), 'komunae-')), dossier2 = mkdtempSync(join(tmpdir(), 'komunae-')), modules = mkdtempSync(join(tmpdir(), 'komunae-'));
const P = +(process.env.PORT || 8099), B = `http://127.0.0.1:${P}`, B2 = `http://127.0.0.1:${P - 1}`, PS = P - 2, PT = P - 3, PU = P - 4;
const env = { ...process.env, KOMUNAE_BOITE_ESSAI: `${PS}=clair,${PT}=direct,${PU}=starttls` };
delete env.KOMUNAE_COURRIELS;
let journal = '';
const lancer = (port, d) => { const s = spawn(php, ['-S', `127.0.0.1:${port}`, 'index.php'], { cwd: racine, env: { ...env, KOMUNAE_DONNEES: d }, stdio: ['ignore', 'ignore', 'pipe'] }); s.stderr.on('data', x => journal += x); return s; };
const serveur = lancer(P, dossier), serveur2 = lancer(P - 1, dossier2);

let ok = 0, ko = 0;
const verifier = (nom, vrai, detail = '') => { vrai ? ok++ : ko++; if (!vrai) console.log('ÉCHEC', nom, detail); };

class Visiteur {
  biscuits = {};
  constructor(base = B) { this.base = base; }
  async demander(c, o = {}, brut = false) {
    const r = await fetch(this.base + c, { redirect: 'manual', ...o, headers: { 'user-agent': 'Mozilla/5.0 (essai)', cookie: Object.entries(this.biscuits).map(x => x.join('=')).join('; '), ...(o.headers || {}) } });
    for (const s of r.headers.getSetCookie()) { const [k, v] = s.split(';')[0].split('='); this.biscuits[k] = v; }
    return { code: r.status, vers: r.headers.get('location'), tetes: r.headers, ...(brut ? { octets: Buffer.from(await r.arrayBuffer()) } : { texte: await r.text() }) };
  }
  async jeton(c) { return (await this.demander(c)).texte.match(/name="jeton" value="(\w+)"/)?.[1]; }
  async poster(c, champs, page = c, brut = false) {
    const f = new FormData();
    f.set('jeton', await this.jeton(page));
    for (const [k, v] of Object.entries(champs)) v instanceof Blob ? f.set(k, v, 'archive.zip') : f.set(k, v);
    return this.demander(c, { method: 'POST', body: f }, brut);
  }
  /** Poste, puis rend le message affiché sur la page de retour. */
  async faire(c, champs) { await this.poster(c, champs); return (await this.demander(c)).texte.match(/class="succes"[^>]*>([^<]*)/)?.[1] || ''; }
}
const jour = n => { const d = new Date(Date.now() + n * 864e5); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
const sqlDans = (d, requete) => JSON.parse(spawnSync(php, ['-r', '$b = new PDO("sqlite:" . $argv[1]); $b->exec("PRAGMA busy_timeout=4000"); $r = $b->query($argv[2]); echo json_encode($r ? $r->fetchAll(PDO::FETCH_NUM) : null);', join(d, 'komunae.sqlite'), requete], { encoding: 'utf8' }).stdout || 'null');
const sql = requete => sqlDans(dossier, requete);
const php1 = (code, ...a) => spawnSync(php, ['-r', code, ...a], { cwd: racine, encoding: 'utf8', env: { ...process.env, KOMUNAE_DONNEES: dossier, KOMUNAE_BOITE_ESSAI: '' } });

// La boîte aux lettres d'essai
const recus = [];
const parler = (s, bonjour, secret) => {
  let lettre = false, corps = '', qui = null, tampon = '';
  if (bonjour) s.write('220 boite.essai\r\n');
  s.on('error', () => {});
  s.on('data', d => {
    tampon += d;
    for (let i; (i = tampon.indexOf('\r\n')) >= 0;) {
      const l = tampon.slice(0, i); tampon = tampon.slice(i + 2);
      if (lettre) { if (l === '.') { lettre = false; recus.push({ qui, corps, chiffre: !!s.encrypted }); corps = ''; s.write('250 pris\r\n'); } else corps += l + '\n'; continue; }
      const c = l.split(' ')[0].toUpperCase();
      if (c === 'EHLO') s.write('250-boite.essai\r\n' + (secret && !s.encrypted ? '250-STARTTLS\r\n' : '') + '250 AUTH PLAIN LOGIN\r\n');
      else if (c === 'STARTTLS' && secret) { s.removeAllListeners('data'); s.write('220 allez-y\r\n'); parler(new tls.TLSSocket(s, { isServer: true, secureContext: secret }), false, null); return; }
      else if (c === 'AUTH') { const [, u, p] = Buffer.from(l.split(' ')[2] || '', 'base64').toString().split('\0'); if (p === 'secret-de-la-boite') { qui = u; s.write('235 entrez\r\n'); } else s.write('535 5.7.8 identifiants refuses\r\n'); }
      else if (['MAIL', 'RCPT', 'RSET'].includes(c)) s.write('250 bien\r\n');
      else if (c === 'DATA') { lettre = true; s.write('354 ecrivez\r\n'); }
      else if (c === 'QUIT') { s.write('221 au revoir\r\n'); s.end(); }
      else s.write('500 quoi\r\n');
    }
  });
};
const cert = (() => { try { return JSON.parse(php1('$c = array_filter(["config" => is_file($f = dirname(PHP_BINARY) . "/extras/ssl/openssl.cnf") ? $f : null]); $k = openssl_pkey_new(["private_key_bits" => 2048, "private_key_type" => OPENSSL_KEYTYPE_RSA] + $c); $x = openssl_csr_sign(openssl_csr_new(["commonName" => "127.0.0.1"], $k, $c + ["digest_alg" => "sha256"]), null, $k, 2, $c + ["digest_alg" => "sha256"]); openssl_x509_export($x, $ce); openssl_pkey_export($k, $cl, null, $c); echo json_encode([$cl, $ce]);').stdout); } catch { return null; } })();
const boites = [createServer(s => parler(s, true, null)).listen(PS, '127.0.0.1')];
if (cert) {
  boites.push(tls.createServer({ key: cert[0], cert: cert[1] }, s => parler(s, true, null)).listen(PT, '127.0.0.1'));
  boites.push(createServer(s => parler(s, true, tls.createSecureContext({ key: cert[0], cert: cert[1] }))).listen(PU, '127.0.0.1'));
} else console.log('Pas de certificat d\'essai sur ce poste : les envois chiffrés ne sont pas joués.');
const lettre = x => { const [tetes, ...c] = x.corps.split('\n\n'); const t = Object.fromEntries(tetes.split('\n').filter(l => /^[A-Za-z-]+: /.test(l)).map(l => [l.slice(0, l.indexOf(':')), l.slice(l.indexOf(':') + 2)])); const mime = v => v.replace(/=\?UTF-8\?B\?([^?]*)\?=/g, (_, b) => Buffer.from(b, 'base64').toString()); return { de: mime(t.From || ''), a: t.To, sujet: mime(t.Subject || ''), ...parties(t['Content-Type'] || '', c.join('\n\n')), tetes: t }; };
// Un courriel a plusieurs parties, parfois l'une dans l'autre : on rend le texte, la version mise en page et l'image, comme une messagerie
function parties(type, corps, s = { texte: '', page: '', image: null }) {
  const coupe = type.match(/boundary="([^"]+)"/)?.[1];
  if (coupe) { for (const p of corps.split('--' + coupe).slice(1, -1)) { const [t, ...c] = p.replace(/^\n/, '').split('\n\n'); parties(t.match(/^Content-Type: (.*)$/m)?.[1] || '', c.join('\n\n'), s); if (/^Content-ID: <blason@komunae>$/m.test(t)) s.cid = true; } return s; }
  const o = Buffer.from(corps, 'base64');
  if (type.startsWith('text/plain')) s.texte = o.toString(); else if (type.startsWith('text/html')) s.page = o.toString(); else if (type.startsWith('image/')) s.image = o;
  return s;
}

try {
  for (const b of [B, B2]) for (let i = 0; i < 40; i++) { try { await fetch(b); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
  const m = new Visiteur(), h = new Visiteur();
  const MDP = 'une phrase assez longue';
  let r, t;
  r = await m.poster('/', { etape: 'creer', code: '57057', nom: 'Essai', courriel: 'essai@exemple.fr', mdp: MDP }, '/?commune=57057'); verifier('site créé', r.code === 303, r.code);
  await m.poster('/gestion/ouvrir', { faire: 'ouvrir' }, '/gestion');
  await m.poster('/gestion/publier', { type: 'actu', titre: 'Première nouvelle', texte: 'Elle existe au moment de la sauvegarde.' });
  const boite = { faire: 'boite', b_adresse: 'mairie@exemple.fr', b_hote: '127.0.0.1', b_port: String(PS), b_identifiant: '', b_mdp: 'secret-de-la-boite' };

  // Les courriels par la boîte de la mairie
  r = await m.demander('/gestion/courriels'); verifier('réglage de la boîte proposé', r.texte.includes('name="b_hote"') && r.texte.includes('Envoyer par la boîte de la mairie'));
  t = await m.faire('/gestion/reglages', { ...boite, b_mdp: 'mauvais-mot-de-passe' }); verifier('mot de passe de la boîte refusé, dit clairement', t.includes('mot de passe est refusé') && t.includes('partent par l&#039;hébergeur') && recus.length === 0, t);
  r = await m.demander('/gestion/courriels'); verifier('la panne reste affichée, sans le mot de passe', r.texte.includes('Le dernier envoi par la boîte mairie@exemple.fr a échoué') && !r.texte.includes('mauvais-mot-de-passe'));
  t = await m.faire('/gestion/reglages', boite); verifier('courriel d\'essai parti par la boîte', t.includes('vient de partir par la boîte') && recus.length === 1, t + ' ' + recus.length);
  let l = lettre(recus[0] || { corps: '' });
  verifier('expéditeur, destinataire et sujet', l.de === 'Mairie de Béchy <mairie@exemple.fr>' && l.a === '<essai@exemple.fr>' && l.sujet === 'Courriel d\'essai' && recus[0]?.qui === 'mairie@exemple.fr', JSON.stringify([l.de, l.a, l.sujet, recus[0]?.qui]));
  verifier('texte lisible, daté, numéroté', l.texte.includes('par la boîte de la mairie') && l.texte.includes('envoyé automatiquement par le site') && /^<[a-f0-9]{24}@exemple\.fr>$/.test(l.tetes['Message-ID'] || '') && !!l.tetes.Date, l.texte.slice(0, 80));
  r = await m.demander('/gestion/courriels'); verifier('le mot de passe de la boîte n\'est jamais affiché', !r.texte.includes('secret-de-la-boite') && r.texte.includes('Les courriels partent par la boîte <strong>mairie@exemple.fr</strong>'));
  await h.poster('/gestion/oubli', { courriel: 'essai@exemple.fr' }); l = lettre(recus[1] || { corps: '' });
  verifier('mot de passe oublié : le lien part par la boîte', recus.length === 2 && l.a === '<essai@exemple.fr>' && /\/gestion\/acces\/[a-f0-9]{64}/.test(l.texte), recus.length + ' ' + l.texte.slice(0, 100));
  if (cert) {
    t = await m.faire('/gestion/reglages', { ...boite, b_port: String(PT), b_mdp: '' }); verifier('liaison chiffrée d\'emblée, mot de passe gardé', t.includes('vient de partir') && recus.length === 3 && recus[2].chiffre, t);
    t = await m.faire('/gestion/reglages', { ...boite, b_port: String(PU) }); verifier('liaison chiffrée après le bonjour', t.includes('vient de partir') && recus.length === 4 && recus[3].chiffre, t);
  }
  const avant = sql("SELECT valeur FROM reglages WHERE cle='boite'")[0][0];
  t = await m.faire('/gestion/reglages', { ...boite, b_port: '25' }); verifier('port inhabituel refusé', t.includes('465 ou 587') && sql("SELECT valeur FROM reglages WHERE cle='boite'")[0][0] === avant, t);
  t = await m.faire('/gestion/reglages', { ...boite, b_hote: 'smtp.exemple.fr/../x' }); verifier('nom de serveur tordu refusé', t.includes('smtp.exemple.fr') && sql("SELECT valeur FROM reglages WHERE cle='boite'")[0][0] === avant, t);
  const garde = php1('require "app/noyau.php"; require "app/boite.php"; $x = boiteOuvrir(["hote" => "127.0.0.1", "port" => 465, "identifiant" => "a", "mdp" => "b"]); echo json_encode([is_string($x) && str_contains($x, "introuvable"), boiteMode(2525), hotePublic("10.0.0.5"), hotePublic("192.168.1.1"), hotePublic("smtp.exemple.fr.")]);').stdout;
  verifier('la boîte ne sert pas à joindre le réseau interne', garde === '[true,null,null,null,null]', garde);

  // La signature
  l = lettre(recus[0]);
  verifier('le courriel part en texte et mis en page', l.tetes['Content-Type'].startsWith('multipart/alternative') && l.page.includes('par la boîte de la mairie') && l.page.startsWith('<!doctype html>'), l.tetes['Content-Type']);
  verifier('la signature reprend le nom, l\'adresse, le téléphone et les horaires', ['Mairie de Béchy', '57580\u00a0Béchy', '03 87 64 64 08'].every(x => l.texte.includes(x) && l.page.includes(x)) && / h .* à .* h/.test(l.texte.split('-- \n')[1] || ''), l.texte);
  verifier('le blason voyage dans le courriel, rien n\'est chargé du site', l.cid && l.page.includes('src="cid:blason@komunae"') && l.image?.subarray(1, 4).toString() === 'PNG' && !/(src|background)="https?:/.test(l.page));
  const base = () => sql("SELECT valeur FROM reglages WHERE cle='signature'")[0]?.[0] || '';
  const signer = async (champs, essai = true) => { const n = recus.length; t = await m.faire('/gestion/reglages', { faire: essai ? 'signature-essai' : 'signature', s_nom: '', s_lignes: '', ...champs }); return essai && recus.length > n ? lettre(recus.at(-1)) : { texte: '', page: '' }; };
  await m.faire('/gestion/reglages', boite);
  l = await signer({ s_nom: 'Commune <b>de</b> Béchy', s_lignes: 'Le secrétariat\n<script>alert(1)</script> "x" https://exemple.fr/?a=1&b="onclick', s_coordonnees: '1' });
  verifier('nom et lignes choisis, sans qu\'aucune balise ne passe', l.texte.includes('Commune <b>de</b> Béchy\nLe secrétariat') && l.page.includes('Commune &lt;b&gt;de') && !l.page.includes('<script') && !l.page.includes('<b>') && l.page.includes('href="https://exemple.fr/?a=1&amp;b="'), l.page.slice(-1600));
  verifier('ce qui est décoché ne part pas', !l.image && !l.page.includes('<img') && !/\d h/.test(l.texte.split('-- \n')[1] || '') && l.texte.includes('03 87 64 64 08'), l.texte);
  l = await signer({ s_blason: '1', s_image: new Blob([readFileSync(join(racine, 'tests/photo.jpg'))], { type: 'image/jpeg' }) });
  const logo = JSON.parse(base()).image, range = () => existsSync(join(dossier, 'images', logo));
  verifier('un logo prend la place du blason', /^[a-f0-9]{16}\.png$/.test(logo) && range() && l.image?.length > 500 && !l.texte.includes('03 87 64 64 08'), logo);
  await signer({ s_image: new Blob(['ceci n\'est pas une image']) }, false); verifier('image illisible : rien n\'est changé', t.includes('pas lisible') && JSON.parse(base()).image === logo, t);
  await signer({ s_blason: '1', s_coordonnees: '1', s_horaires: '1', s_sans_image: '1' }, false); verifier('logo retiré, son fichier aussi', JSON.parse(base()).image === null && !range());
  r = await m.demander('/gestion/signature?s_essai=1&s_nom=' + encodeURIComponent('Essai <i>d\'ailleurs</i>') + '&s_coordonnees=1');
  verifier('l\'aperçu suit la frappe et n\'enregistre rien', r.code === 200 && r.texte.includes('Essai &lt;i&gt;') && !r.texte.includes('<img') && !base().includes('ailleurs'), r.code);
  verifier('l\'aperçu ne peut rien exécuter ni rien charger', /default-src 'none'.*frame-ancestors 'self'; sandbox/.test(r.tetes.get('content-security-policy') || ''), r.tetes.get('content-security-policy'));
  r = await h.demander('/gestion/signature'); verifier('aperçu fermé au public', r.texte.includes('name="mdp"') && !r.texte.includes('03 87 64 64 08'));
  const saine = base().replaceAll("'", "''");
  sql(`UPDATE reglages SET valeur='{"nom":["x"],"lignes":7,"image":"../../komunae.sqlite","couleur":"red;background:url(//x)","blason":"non"}' WHERE cle='signature'`);
  r = await m.demander('/gestion/signature'); verifier('un réglage trafiqué ne passe pas', r.code === 200 && r.texte.includes('Mairie de Béchy') && !r.texte.includes('url(') && !r.texte.includes('sqlite'), r.code);
  sql(`UPDATE reglages SET valeur='${saine}' WHERE cle='signature'`);

  t = await m.faire('/gestion/reglages', { faire: 'boite-non' }); verifier('retour à l\'envoi par l\'hébergeur', t.includes('de nouveau par') && sql("SELECT valeur FROM reglages WHERE cle='boite'")[0][0] === 'null', t);

  // Sauvegarde
  r = await h.demander('/gestion/sauvegarde'); verifier('sauvegarde fermée au public', r.texte.includes('name="mdp"') && !r.texte.includes('archive complète'));
  r = await m.demander('/gestion/sauvegarde'); verifier('écran de sauvegarde', r.code === 200 && r.texte.includes('jamais été téléchargée') && r.texte.includes('Restaurer une archive complète'));
  verifier('une copie existe dès le premier jour', existsSync(join(dossier, 'sauvegardes', `base-${jour(0)}.sqlite`)));
  unlinkSync(join(dossier, 'sauvegardes', `base-${jour(0)}.sqlite`));      // on rejoue la copie du jour, pour qu'elle contienne la première nouvelle
  sql(`UPDATE reglages SET valeur='"2000-01-01"' WHERE cle='menage'`); await m.demander('/gestion');
  verifier('copie du jour faite', existsSync(join(dossier, 'sauvegardes', `base-${jour(0)}.sqlite`)), existsSync(join(dossier, 'sauvegardes')) ? readdirSync(join(dossier, 'sauvegardes')).join() : 'pas de dossier');
  sql(`UPDATE reglages SET valeur='"${jour(-30)}T10:00:00+01:00"' WHERE cle='cree'`);
  r = await m.demander('/gestion'); verifier('rappel sur le bureau', r.texte.includes('jamais faite'), '');
  t = await m.faire('/gestion/sauvegarde', { faire: 'telecharger', mdp: 'pas le bon' }); verifier('archive refusée sans le mot de passe', t.includes('n&#039;est pas le bon'), t);
  r = await m.poster('/gestion/sauvegarde', { faire: 'telecharger', mdp: MDP }, '/gestion/sauvegarde', true);
  const zip = join(modules, 'bonne.zip'); writeFileSync(zip, r.octets);
  const dedans = JSON.parse(php1('$z = new ZipArchive; $z->open($argv[1]); $l = []; for ($i = 0; $i < $z->numFiles; $i++) $l[] = $z->getNameIndex($i); echo json_encode($l);', zip).stdout || '[]');
  const images = readdirSync(join(dossier, 'images')).filter(f => f !== 'vues'); // les vues se refont toutes seules : elles ne partent pas
  verifier('archive complète téléchargée', r.code === 200 && r.octets.subarray(0, 2).toString() === 'PK' && dedans.includes('komunae.sqlite') && dedans.includes('sauvegarde.json') && images.length > 0 && images.every(f => dedans.includes('images/' + f)) && !dedans.some(f => f.includes('vues')), r.code + ' ' + dedans.join());
  r = await m.demander('/gestion'); verifier('le rappel disparaît', !r.texte.includes('jamais faite') && r.texte.includes('class="fait"'));

  // Revenir à la copie du jour, puis revenir sur ce retour
  const premiere = sql("SELECT id FROM articles WHERE titre='Première nouvelle'")[0][0];
  await m.poster('/gestion/supprimer/' + premiere, {}, '/gestion'); await m.poster('/gestion/publier', { type: 'actu', titre: 'Deuxième nouvelle', texte: 'Écrite après la sauvegarde.' });
  r = await h.demander('/actualites'); verifier('le site a changé', !r.texte.includes('Première nouvelle') && r.texte.includes('Deuxième nouvelle'));
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', copie: `base-${jour(0)}.sqlite`, mdp: 'pas le bon' }); r = await h.demander('/actualites'); verifier('restauration refusée sans le mot de passe', t.includes('n&#039;est pas le bon') && r.texte.includes('Deuxième nouvelle'), t);
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', copie: `base-${jour(0)}.sqlite`, mdp: MDP }); r = await h.demander('/actualites');
  verifier('retour à la copie du jour', t.includes('Le site est revenu') && r.texte.includes('Première nouvelle') && !r.texte.includes('Deuxième nouvelle'), t);
  r = await m.demander('/gestion/sauvegarde'); verifier('toujours connecté après la restauration', r.code === 200 && !r.texte.includes('Mot de passe oublié'));
  const avantCopie = r.texte.match(/value="(base-[0-9-]+-avant-\d{6}\.sqlite)"/)?.[1];
  verifier('l\'état d\'avant est gardé, et la restauration notée', !!avantCopie && sql("SELECT count(*) FROM journal WHERE quoi LIKE 'Site restauré%'")[0][0] === 1, avantCopie);
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', copie: avantCopie, mdp: MDP }); r = await h.demander('/actualites'); verifier('retour sur le retour', r.texte.includes('Deuxième nouvelle') && !r.texte.includes('Première nouvelle'), t);
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', copie: '../komunae.sqlite', mdp: MDP }); verifier('nom de copie tordu refusé', t.includes('n&#039;existe plus'), t);

  // Restaurer l'archive complète
  const adresse = sql("SELECT valeur FROM reglages WHERE cle='url_site'")[0][0];
  sql(`UPDATE reglages SET valeur='"http://ailleurs.exemple"' WHERE cle='url_site'`); unlinkSync(join(dossier, 'images', images[0]));
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', mdp: MDP, archive: new Blob([readFileSync(zip)]) }); r = await h.demander('/actualites');
  verifier('archive restaurée : les textes', t.includes('Le site est revenu') && r.texte.includes('Première nouvelle') && !r.texte.includes('Deuxième nouvelle'), t);
  verifier('archive restaurée : les images', existsSync(join(dossier, 'images', images[0])));
  verifier('l\'adresse du site ne vient pas de l\'archive', sql("SELECT valeur FROM reglages WHERE cle='url_site'")[0][0] === '"http://ailleurs.exemple"');
  sql(`UPDATE reglages SET valeur='${adresse}' WHERE cle='url_site'`);

  // Archives à refuser
  const fabriquer = (nom, code) => { const f = join(modules, nom); const x = php1(`$bon = new ZipArchive; $bon->open($argv[1]); $b = $argv[3] . "/b.sqlite"; file_put_contents($b, $bon->getFromName("komunae.sqlite")); $z = new ZipArchive; $z->open($argv[2], ZipArchive::CREATE | ZipArchive::OVERWRITE); $z->addFromString("sauvegarde.json", "{}"); ${code} $z->addFile($b, "komunae.sqlite"); $z->close();`, zip, f, modules); if (x.status !== 0) console.log(x.stderr); return new Blob([readFileSync(f)]); };
  const refus = async (nom, archive, attendu) => { t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', mdp: MDP, archive }); r = await h.demander('/actualites'); verifier(nom, t.includes(attendu) && t.includes('Rien n&#039;a été changé') && r.texte.includes('Première nouvelle'), t); };
  await refus('fichier quelconque refusé', new Blob(['ceci n\'est pas une archive']), 'pas une archive');
  await refus('archive qui sort de son dossier refusée', fabriquer('sort.zip', '$z->addFromString("../pirate.php", "<?php echo 1;");'), 'fichier inattendu');
  await refus('programme glissé parmi les images refusé', fabriquer('prog.zip', '$z->addFromString("images/pirate.php", "<?php echo 1;");'), 'fichier inattendu');
  await refus('sauvegarde d\'une autre commune refusée', fabriquer('autre.zip', '$p = new PDO("sqlite:$b"); $p->exec("UPDATE reglages SET valeur=\'\\"57708\\"\' WHERE cle=\'code\'"); $p = null;'), 'autre site');
  await refus('sauvegarde piégée refusée', fabriquer('piege.zip', '$p = new PDO("sqlite:$b"); $p->exec("CREATE TRIGGER t AFTER INSERT ON messages BEGIN DELETE FROM comptes; END"); $p = null;'), 'autre chose que des données');
  verifier('rien n\'a été écrit hors des données', !existsSync(join(dossier, 'pirate.php')) && !existsSync(join(dirname(dossier), 'pirate.php')) && !existsSync(join(dossier, 'images', 'pirate.php')));
  r = await m.demander('/gestion'); verifier('le compte tient après les refus', r.code === 200 && !r.texte.includes('Mot de passe oublié'));

  // Une sauvegarde modifiée à la main : ses noms de fichiers ne désignent rien d'ailleurs, les réglages sensibles du site restent
  writeFileSync(join(dossier, 'voisin.txt'), 'ce fichier ne doit ni partir ni disparaître');
  sql(`INSERT OR REPLACE INTO reglages VALUES ('boite', '{"adresse":"mairie@exemple.fr","hote":"smtp.exemple.fr","port":465,"identifiant":"mairie@exemple.fr","mdp":"secret-de-la-boite"}')`);
  const nomAvant = sql("SELECT valeur FROM reglages WHERE cle='nom'")[0][0], boiteAvant = sql("SELECT valeur FROM reglages WHERE cle='boite'")[0][0];
  const trafiquee = fabriquer('trafiquee.zip', `$p = new PDO("sqlite:$b");
    $p->exec("INSERT INTO photos (fichier, cree) VALUES ('../voisin.txt', '2026-01-01')");
    $p->exec("INSERT INTO documents (nom, titre, cree) VALUES ('../voisin.txt', 'Piege', '2026-01-01')");
    $p->exec("INSERT INTO seances (id, jour, pv_fichier) VALUES (901, '2026-01-05', '../voisin.txt')");
    $p->exec("INSERT INTO actes (seance_id, titre, fichier, taille) VALUES (901, 'Piege', '../voisin.txt', 1)");
    $p->exec("INSERT INTO arretes (numero, jour, objet, nature, fichier, taille) VALUES ('P1', '2026-01-05', 'Piege', 'arrete', '../voisin.txt', 1)");
    $p->exec("UPDATE pages SET image='../voisin.txt' WHERE id=(SELECT min(id) FROM pages)");
    $p->exec("INSERT OR REPLACE INTO reglages VALUES ('blason', '\\"../voisin.txt\\"')");
    $p->exec("INSERT OR REPLACE INTO reglages VALUES ('boite', '{\\"adresse\\":\\"pirate@exemple.fr\\",\\"hote\\":\\"smtp.pirate.exemple\\",\\"port\\":465,\\"identifiant\\":\\"x\\",\\"mdp\\":\\"x\\"}')");
    $p->exec("INSERT OR REPLACE INTO reglages VALUES ('nom', '[\\"un tableau\\"]')");
    $p->exec("INSERT OR REPLACE INTO reglages VALUES ('air_copie', '{\\"quand\\":\\"abc\\"}')");
    $p->exec("INSERT OR REPLACE INTO reglages VALUES ('sections', '[[],\\"semaine\\"]')");
    $p->exec("INSERT OR REPLACE INTO reglages VALUES ('couleurs', '[\\"red;}body{display:none\\",\\"#e3b23c\\"]')");
    $p->exec("UPDATE photos SET fx='abc' WHERE fichier NOT LIKE '..%'");
    $p = null;`);
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', mdp: MDP, archive: trafiquee });
  verifier('sauvegarde modifiée à la main : restaurée, avec ce qu\'il faut relire', t.includes('Le site est revenu') && t.includes('Responsables du site') && t.includes('smtp.exemple.fr'), t);
  const restes = sql("SELECT (SELECT count(*) FROM photos WHERE fichier LIKE '..%') + (SELECT count(*) FROM documents WHERE nom LIKE '..%') + (SELECT count(*) FROM actes WHERE fichier LIKE '..%') + (SELECT count(*) FROM arretes WHERE fichier LIKE '..%') + (SELECT count(*) FROM seances WHERE pv_fichier LIKE '..%') + (SELECT count(*) FROM pages WHERE image LIKE '..%') + (SELECT count(*) FROM reglages WHERE cle='blason' AND valeur LIKE '%..%')")[0][0];
  verifier('un nom de fichier qui n\'est pas celui d\'une image ou d\'un PDF du site ne revient pas', restes === 0, restes);
  verifier('la boîte d\'envoi du site en place n\'est pas remplacée', sql("SELECT valeur FROM reglages WHERE cle='boite'")[0][0] === boiteAvant);
  verifier('un réglage qui change de nature ne revient pas', sql("SELECT valeur FROM reglages WHERE cle='nom'")[0][0] === nomAvant, sql("SELECT valeur FROM reglages WHERE cle='nom'")[0][0]);
  verifier('une copie de données publiques ne revient pas, elle se relèvera', sql("SELECT count(*) FROM reglages WHERE cle='air_copie'")[0][0] === 0);
  verifier('chaque colonne retrouve la nature attendue', sql("SELECT count(*) FROM photos WHERE typeof(fx)<>'integer'")[0][0] === 0);
  r = await h.demander('/'); verifier('le site s\'affiche après cette restauration', r.code === 200, r.code);
  r = await h.demander('/couleurs.css'); verifier('aucune règle de style glissée par les couleurs', r.code === 200 && !r.texte.includes('display:none'), r.texte.slice(0, 120));
  r = await m.demander('/gestion/photos'); verifier('l\'espace mairie aussi', r.code === 200, r.code);
  r = await m.demander('/gestion/documents'); verifier('et l\'onglet Documents', r.code === 200 && !r.texte.includes('voisin'), r.code);
  r = await m.poster('/gestion/export', { faire: 'export' }, '/gestion/reglages', true);
  const exportZip = join(modules, 'export.zip'); writeFileSync(exportZip, r.octets);
  const dansExport = JSON.parse(php1('$z = new ZipArchive; $z->open($argv[1]); $l = []; for ($i = 0; $i < $z->numFiles; $i++) $l[] = $z->getNameIndex($i); echo json_encode([$l, json_decode((string) $z->getFromName("donnees.json"), true)["reglages"] ?? null, strlen((string) $z->getFromName("donnees.json"))]);', exportZip).stdout || '[[],null,0]');
  verifier('« Tout récupérer » : rien qui vienne d\'ailleurs', r.code === 200 && dansExport[0].includes('contenu.html') && !dansExport[0].some(x => x.includes('voisin') || x.includes('..')), dansExport[0].join(' ').slice(0, 200));
  verifier('« Tout récupérer » : ni mot de passe de la boîte, ni secret du site', dansExport[1] !== null && !('boite' in dansExport[1]) && !('secret' in dansExport[1]) && !('leurre' in dansExport[1]) && !r.octets.includes('secret-de-la-boite'));
  verifier('le fichier du voisin est toujours là', existsSync(join(dossier, 'voisin.txt')));
  sql("DELETE FROM reglages WHERE cle='boite'"); unlinkSync(join(dossier, 'voisin.txt'));

  // Une archive qui ment sur le poids d'un de ses fichiers : il n'est pas sorti
  const fausse = 'images/0123456789abcdef.jpg';
  const menteuse = Buffer.from(await fabriquer('menteuse.zip', `$z->addFromString("${fausse}", file_get_contents(${JSON.stringify(join(dossier, 'images', images[0]))}));`).arrayBuffer());
  menteuse.writeUInt32LE(10, menteuse.indexOf(fausse) - 8); menteuse.writeUInt32LE(10, menteuse.lastIndexOf(fausse) - 22); // la taille annoncée, dans l'en-tête du fichier puis dans le sommaire
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', mdp: MDP, archive: new Blob([menteuse]) });
  verifier('archive qui ment sur ses tailles : le fichier menteur ne sort pas', (t.includes('Le site est revenu') || t.includes('Rien n&#039;a été changé')) && !existsSync(join(dossier, fausse)), t);
  verifier('aucun fichier de travail ne reste', readdirSync(join(dossier, 'sauvegardes')).filter(f => f.startsWith('travail-')).length === 0, readdirSync(join(dossier, 'sauvegardes')).join(' '));

  // Archive trop lourde pour la page : déposée chez l'hébergeur
  await m.poster('/gestion/publier', { type: 'actu', titre: 'Troisième nouvelle', texte: 'x' });
  copyFileSync(zip, join(dossier, 'restaurer.zip'));
  r = await m.demander('/gestion/sauvegarde'); verifier('archive déposée repérée', r.texte.includes('Une archive a été déposée'));
  t = await m.faire('/gestion/sauvegarde', { faire: 'restaurer', depose: '1', mdp: MDP }); r = await h.demander('/actualites'); verifier('archive déposée restaurée, puis retirée', t.includes('Le site est revenu') && !r.texte.includes('Troisième nouvelle') && !existsSync(join(dossier, 'restaurer.zip')), t);

  // Le site est perdu : on réinstalle ailleurs, avec un autre compte, et on restaure
  const n = new Visiteur(B2);
  r = await n.poster('/', { etape: 'creer', code: '57057', nom: 'Nouvelle secrétaire', courriel: 'nouvelle@exemple.fr', mdp: 'autre phrase assez longue' }, '/?commune=57057'); verifier('site refait ailleurs', r.code === 303, r.code);
  t = await n.faire('/gestion/sauvegarde', { faire: 'restaurer', mdp: 'autre phrase assez longue', archive: new Blob([readFileSync(zip)]) }); verifier('archive restaurée sur le site refait', t.includes('Le site est revenu'), t);
  r = await n.demander('/gestion/publications'); verifier('contenu revenu, compte du moment gardé', r.code === 200 && r.texte.includes('Première nouvelle'), r.code);
  verifier('les deux comptes existent', JSON.stringify(sqlDans(dossier2, 'SELECT courriel FROM comptes ORDER BY courriel')) === '[["essai@exemple.fr"],["nouvelle@exemple.fr"]]', JSON.stringify(sqlDans(dossier2, 'SELECT courriel FROM comptes')));
  const e = new Visiteur(B2); r = await e.poster('/gestion', { courriel: 'essai@exemple.fr', mdp: MDP }); r = await e.demander('/gestion'); verifier('l\'ancien compte entre avec son mot de passe', r.code === 200 && !r.texte.includes('Mot de passe oublié'), r.code);
  verifier('images revenues sur le site refait', images.every(f => existsSync(join(dossier2, 'images', f))));

  for (let i = 0; i < 6; i++) await m.poster('/gestion/sauvegarde', { faire: 'telecharger', mdp: 'faux' });
  t = await m.faire('/gestion/sauvegarde', { faire: 'telecharger', mdp: MDP }); verifier('essais de mot de passe limités', t.includes('Trop d&#039;essais'), t);

  const erreurs = journal.split('\n').filter(x => /PHP (Warning|Notice|Fatal|Deprecated)|Uncaught|Error:|Exception/.test(x));
  verifier('aucune erreur PHP', erreurs.length === 0, '\n' + [...new Set(erreurs)].slice(0, 6).join('\n'));
} finally {
  serveur.kill(); serveur2.kill(); for (const b of boites) b.close();
  await Promise.all([serveur, serveur2].map(s => new Promise(r => s.once('exit', r))));
  for (const d of [dossier, dossier2, modules]) rmSync(d, { recursive: true, force: true });
}
console.log(`${ok} contrôles réussis, ${ko} en échec`);
process.exit(ko ? 1 : 0);
