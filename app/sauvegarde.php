<?php
declare(strict_types=1);
// Sauvegarde et restauration. Deux protections qui ne font pas le même travail :
// une copie de la base chaque jour, gardée chez l'hébergeur, contre une erreur de manipulation ;
// une archive complète à télécharger, contre la perte de l'hébergement lui-même.

const COPIES_GARDEES = 14; // copies quotidiennes
const COPIES_AVANT = 4; // états gardés juste avant une restauration, pour pouvoir revenir en arrière
const FICHIERS_SAUVES = ['images' => '/^[a-f0-9]{16}\.(jpg|png)$/D', 'fichiers' => '/^[a-f0-9]{20}\.pdf$/D'];

/** Les réglages qui ne regardent que le serveur : ils ne partent jamais dans l'archive « Tout récupérer ». */
const RESTE_AU_SERVEUR = ['boite', 'secret', 'leurre', 'sel_visites', 'secours_servi'];
/** Ce qui tient à l'endroit où le site est installé : une restauration n'y touche pas. */
const RESTE_EN_PLACE = [
    'url_site',
    'https',
    'reseau',
    'reseau_alertes',
    'sel_visites',
    'secret',
    'menage',
    'sauvegarde_sortie',
    'bases_modules', // les tables des modules ne bougent pas pendant une restauration : ce qui dit lesquelles existent non plus
];
/** Ce qu'une sauvegarde ne remplace pas quand le site en place l'a déjà réglé : par où partent les courriels, ce qui est exigé des comptes. */
const RESTE_SI_REGLE = ['boite', 'expediteur', 'double_exigee', 'mdp_longueur'];

function dossierCopies(): string
{
    $d = donnees() . '/sauvegardes';
    if (!is_dir($d)) {
        @mkdir($d, 0700, true);
    }
    return $d;
}

/** Un fichier de travail, dans le dossier des copies : fermé aux voisins de l'hébergeur, à la différence du dossier temporaire commun. */
function fichierProvisoire(): string
{
    return dossierCopies() . '/travail-' . bin2hex(random_bytes(8));
}
/** Copie la base telle qu'elle est à cet instant, même si quelqu'un écrit au même moment. Rend le nom du fichier. */
function copierBase(string $suffixe = ''): ?string
{
    $nom = 'base-' . date('Y-m-d') . $suffixe . '.sqlite';
    $f = dossierCopies() . "/$nom";
    @unlink($f);
    try {
        bd()->exec('VACUUM INTO ' . bd()->quote($f));
    } catch (Throwable $e) {
        error_log((string) $e);
        return null;
    }
    return $nom;
}
/** Les copies gardées, la plus récente d'abord. */
function listeCopies(): array
{
    $l = [];
    foreach (scandir(dossierCopies()) ?: [] as $f) {
        if (preg_match('/^base-(\d{4}-\d\d-\d\d)(?:-avant-(\d\d)(\d\d)\d\d)?\.sqlite$/D', $f, $m)) {
            $l[] = [
                'nom' => $f,
                'jour' => $m[1],
                'avant' => isset($m[2]) ? "$m[2] h $m[3]" : null,
                'poids' => (int) filesize(dossierCopies() . "/$f"),
                'quand' => (int) filemtime(dossierCopies() . "/$f"),
            ];
        }
    }
    usort($l, fn($a, $b) => $b['quand'] <=> $a['quand']);
    return $l;
}
/** Une fois par jour, avec le ménage : la copie du jour, et les plus anciennes laissent la place. */
function copieDuJour(): void
{
    if (!is_file(dossierCopies() . '/base-' . date('Y-m-d') . '.sqlite')) {
        copierBase();
    }
    foreach (glob(dossierCopies() . '/travail-*') ?: [] as $f) {
        if (filemtime($f) < time() - 86400) {
            @unlink($f); // reste d'un travail interrompu
        }
    }
    $n = ['jour' => 0, 'avant' => 0];
    foreach (listeCopies() as $c) {
        if (++$n[$c['avant'] ? 'avant' : 'jour'] > ($c['avant'] ? COPIES_AVANT : COPIES_GARDEES)) {
            @unlink(dossierCopies() . "/$c[nom]");
        }
    }
}

/** L'archive complète : la base, les images, les documents. Tout ce qu'il faut pour refaire le site ailleurs. */
function archiveComplete(): never
{
    [$t, $b] = [fichierProvisoire(), fichierProvisoire()];
    bd()->exec('VACUUM INTO ' . bd()->quote($b));
    $z = new ZipArchive();
    $z->open($t, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString(
        'sauvegarde.json',
        json_encode(
            [
                'logiciel' => NOM,
                'version' => VERSION,
                'base' => (int) valeur('PRAGMA user_version'),
                'nom' => reglage('nom'),
                'code' => reglage('code'),
                'type' => reglage('type') ?: 'commune',
                'date' => date('c'),
            ],
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        ),
    );
    $z->addFile($b, 'komunae.sqlite');
    foreach (FICHIERS_SAUVES as $d => $re) {
        foreach (@scandir(donnees() . "/$d") ?: [] as $f) {
            if (preg_match($re, $f)) {
                $z->addFile(donnees() . "/$d/$f", "$d/$f");
                $z->setCompressionName("$d/$f", ZipArchive::CM_STORE);
            }
        }
    } // une photo ne se comprime plus : la ranger telle quelle va bien plus vite
    $z->close();
    @unlink($b);
    regler('sauvegarde_sortie', aujourdhui());
    noter('Sauvegarde complète téléchargée');
    header('Content-Type: application/zip');
    header(
        'Content-Disposition: attachment; filename="sauvegarde-' .
            slug((string) reglage('nom')) .
            '-' .
            aujourdhui() .
            '.zip"',
    );
    header('Content-Length: ' . filesize($t));
    header('Cache-Control: no-store');
    readfile($t);
    unlink($t);
    exit();
}

/**
 * Remet le site dans l'état d'une base sauvegardée. Rend une chaîne vide, ou la raison du refus. Tout ou rien :
 * les visiteurs voient l'ancien état jusqu'à la dernière seconde, puis le nouveau.
 * Ce qui tient à l'endroit où le site est installé (son adresse) ne change pas, et la personne qui restaure garde son compte.
 */
function restaurerBase(string $source): string
{
    if (@file_get_contents($source, false, null, 0, 15) !== 'SQLite format 3') {
        return 'Ce fichier n\'est pas une sauvegarde du site.';
    }
    foreach (glob(donnees() . '/restauration-*', GLOB_ONLYDIR) ?: [] as $v) {
        if (
            preg_match('~/restauration-[a-f0-9]{12}$~D', str_replace('\\', '/', $v)) &&
            filemtime($v) < time() - 86400
        ) {
            // restes d'une restauration passée
            foreach (
                new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($v, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST,
                )
                as $x
            ) {
                $x->isDir() && !$x->isLink() ? @rmdir($x->getPathname()) : @unlink($x->getPathname());
            }
            @rmdir($v);
        }
    }
    $d = donnees() . '/restauration-' . bin2hex(random_bytes(6));
    if (!@mkdir($d, 0700) || !@copy($source, "$d/komunae.sqlite")) {
        return 'Le serveur n\'a pas pu préparer la restauration. La place manque peut-être chez l\'hébergeur.';
    }
    try {
        $r = new PDO("sqlite:$d/komunae.sqlite");
        $r->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $r->exec('PRAGMA trusted_schema=OFF'); // rien de ce que cette base déclare ne s'exécute
        if ($r->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
            return 'Cette sauvegarde est abîmée.';
        }
        if ((int) $r->query("SELECT count(*) FROM sqlite_master WHERE type IN ('trigger','view')")->fetchColumn() > 0) {
            return 'Cette sauvegarde contient autre chose que des données : elle est refusée.';
        }
        $v = (int) $r->query('PRAGMA user_version')->fetchColumn();
        if ($v < 1) {
            return 'Cette sauvegarde est vide.';
        }
        if ($v > (int) valeur('PRAGMA user_version')) {
            return 'Cette sauvegarde vient d\'une version plus récente du logiciel. Mettez d\'abord le site à jour.';
        }
        $lire = function (string $c) use ($r) {
            $q = $r->prepare('SELECT valeur FROM reglages WHERE cle=?');
            $q->execute([$c]);
            $x = $q->fetchColumn();
            return $x === false ? null : json_decode((string) $x, true);
        };
        if (!$lire('installe')) {
            return 'Cette sauvegarde est vide.';
        }
        if (
            (string) ($lire('type') ?: '') !== (string) (reglage('type') ?: '') ||
            (string) $lire('code') !== (string) reglage('code')
        ) {
            return 'Cette sauvegarde est celle d\'un autre site : ' . mb_substr((string) $lire('nom'), 0, 80) . '.';
        }
        $allumes = array_filter((array) $lire('outils'), 'is_string');
        $r = null;
        dansDossier($d, fn() => bd()); // une sauvegarde ancienne est d'abord mise au niveau du logiciel
    } catch (Throwable $e) {
        error_log((string) $e);
        return 'Cette sauvegarde est illisible.';
    }

    $bd = bd();
    $moi = ligne('SELECT * FROM comptes WHERE id=?', [compte()['id']]);
    // les modules allumés dans la sauvegarde retrouvent leurs tables avant que leurs données n'y reviennent
    foreach (array_intersect($allumes, array_keys(modules())) as $cle) {
        try {
            baseDuModule($cle);
        } catch (Throwable $e) {
            error_log("Restauration, tables du module $cle : " . $e->getMessage());
        }
    }
    $avant = array_column(lignes('SELECT cle, valeur FROM reglages'), 'valeur', 'cle');
    $garder = [];
    foreach (RESTE_EN_PLACE as $c) {
        $garder[$c] = $avant[$c] ?? null;
    }
    foreach (RESTE_SI_REGLE as $c) {
        if (isset($avant[$c]) && json_decode($avant[$c], true) !== null) {
            $garder[$c] = $avant[$c];
        }
    }
    $noms = fn(string $sql) => array_column($bd->query($sql)->fetchAll(), 'name');
    $bd->exec('PRAGMA trusted_schema=OFF');
    $bd->exec('ATTACH DATABASE ' . $bd->quote("$d/komunae.sqlite") . ' AS r');
    $erreur = '';
    try {
        $bd->exec('BEGIN IMMEDIATE');
        $bd->exec('PRAGMA defer_foreign_keys=ON');
        $la = $noms("SELECT name FROM r.sqlite_master WHERE type='table'");
        foreach ($noms("SELECT name FROM main.sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $t) {
            if (in_array($t, ['tentatives', 'passants', 'reprise'], true)) {
                continue;
            } // ce qui ne vaut que pour l'instant présent
            if ($t === 'jetons') {
                $bd->exec('DELETE FROM main.jetons');
                continue;
            } // aucun lien d'accès d'avant ne doit rouvrir une porte
            if (!in_array($t, $la, true)) {
                continue;
            }
            $c = implode(
                ', ',
                array_map(
                    fn($x) => "\"$x\"",
                    array_intersect($noms("PRAGMA main.table_info(\"$t\")"), $noms("PRAGMA r.table_info(\"$t\")")),
                ),
            );
            $bd->exec("DELETE FROM main.\"$t\"");
            $bd->exec("INSERT INTO main.\"$t\" ($c) SELECT $c FROM r.\"$t\"");
        }
        if (in_array('sqlite_sequence', $la, true)) {
            $bd->exec('DELETE FROM main.sqlite_sequence');
            $bd->exec('INSERT INTO main.sqlite_sequence SELECT * FROM r.sqlite_sequence');
        }
        // un réglage qui change de nature (un texte devenu une liste) ne revient pas : le site garde celui qu'il avait
        $nature = fn(mixed $v) => is_array($v) ? 'liste' : (is_string($v) ? 'texte' : 'nombre');
        foreach (lignes('SELECT cle, valeur FROM reglages') as $x) {
            $a = isset($avant[$x['cle']]) ? json_decode($avant[$x['cle']], true) : null;
            $n = json_decode((string) $x['valeur'], true);
            if ($a !== null && $n !== null && $nature($a) !== $nature($n)) {
                $garder[$x['cle']] ??= $avant[$x['cle']];
            }
        }
        foreach ($garder as $c => $v) {
            $v === null
                ? faire('DELETE FROM reglages WHERE cle=?', [$c])
                : faire('INSERT INTO reglages VALUES (?,?) ON CONFLICT(cle) DO UPDATE SET valeur=excluded.valeur', [
                    $c,
                    $v,
                ]);
        }
        faire("DELETE FROM reglages WHERE cle LIKE '%\\_copie' ESCAPE '\\'"); // les copies de données publiques se relèveront
        assainirRestauration();
        $id = valeur('SELECT id FROM comptes WHERE courriel=?', [$moi['courriel']]);
        if ($id) {
            faire(
                "UPDATE comptes SET mdp=?, serie=?, totp=?, totp_pas=?, secours=?, actif=1, role='responsable' WHERE id=?",
                [$moi['mdp'], $moi['serie'], $moi['totp'], $moi['totp_pas'], $moi['secours'], $id],
            );
        } else {
            $id = faire(
                "INSERT INTO comptes (nom, courriel, mdp, role, serie, avance, totp, totp_pas, secours) VALUES (?,?,?,'responsable',?,?,?,?,?)",
                [
                    $moi['nom'],
                    $moi['courriel'],
                    $moi['mdp'],
                    $moi['serie'],
                    $moi['avance'],
                    $moi['totp'],
                    $moi['totp_pas'],
                    $moi['secours'],
                ],
            );
        }
        $bd->exec('COMMIT');
        $_SESSION['compte'] = (int) $id;
    } catch (Throwable $e) {
        error_log((string) $e);
        try {
            $bd->exec('ROLLBACK');
        } catch (Throwable) {
        }
        $erreur = 'La restauration a échoué en cours de route.';
    } finally {
        try {
            $bd->exec('DETACH DATABASE r');
        } catch (Throwable) {
        }
    }
    return $erreur;
}

/**
 * Ce qui revient d'une sauvegarde est relu avant de servir, car une sauvegarde peut avoir été modifiée à la main :
 * chaque colonne retrouve la nature que le logiciel attend (un nombre, un texte), et un nom de fichier qui n'est pas
 * celui d'une image ou d'un PDF du site est vidé, ou sa ligne retirée. Appelé pendant la restauration, avant de valider.
 */
function assainirRestauration(): void
{
    foreach (lignes("SELECT name FROM main.sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $t) {
        foreach (
            bd()
                ->query("PRAGMA main.table_info(\"$t[name]\")")
                ->fetchAll()
            as $c
        ) {
            $attendu = match (strtoupper((string) $c['type'])) {
                'INTEGER' => 'integer',
                'TEXT' => 'text',
                default => null,
            };
            if ($attendu) {
                bd()->exec(
                    "UPDATE main.\"$t[name]\" SET \"$c[name]\"=CAST(\"$c[name]\" AS $attendu) WHERE typeof(\"$c[name]\") NOT IN ('$attendu','null')",
                );
            }
        }
    }
    $regles = [
        // table, colonne, ce que le nom doit être, vrai si la ligne entière part avec lui
        ['photos', 'fichier', 'cheminImage', true],
        ['pages', 'image', 'cheminImage', false],
        ['articles', 'image', 'cheminImage', false],
        ['salles', 'image', 'cheminImage', false],
        ['actes', 'fichier', 'cheminPdf', true],
        ['seances', 'pv_fichier', 'cheminPdf', false],
        ['arretes', 'fichier', 'cheminPdf', true],
        ['documents', 'nom', 'cheminPdf', true],
    ];
    foreach ($regles as [$t, $c, $bon, $ligne]) {
        foreach (lignes("SELECT rowid AS r, \"$c\" AS n FROM main.\"$t\" WHERE \"$c\" IS NOT NULL") as $x) {
            if (!$bon($x['n'])) {
                faire(
                    $ligne
                        ? "DELETE FROM main.\"$t\" WHERE rowid=?"
                        : "UPDATE main.\"$t\" SET \"$c\"=NULL WHERE rowid=?",
                    [$x['r']],
                );
            }
        }
    }
    foreach (['blason', 'photo'] as $c) {
        if (($n = reglage($c)) !== null && !cheminImage($n)) {
            faire('DELETE FROM reglages WHERE cle=?', [$c]);
        }
    }
}

/** Ce qu'une restauration vient de ramener et qui mérite un regard : qui peut tout faire, par où partent les courriels. */
function bilanRestauration(): string
{
    $r = array_column(
        lignes("SELECT nom FROM comptes WHERE actif=1 AND role='responsable' AND courriel<>? ORDER BY id", [PONT]),
        'nom',
    );
    $b = reglage('boite');
    return 'Responsables du site : ' .
        implode(', ', $r) .
        '. ' .
        (is_array($b) && !empty($b['hote'])
            ? 'Les courriels partent par ' . $b['hote'] . '.'
            : 'Les courriels partent par l\'hébergeur.') .
        ' Vérifiez-le dans Comptes et dans Courriels.';
}

/** Restaure une archive complète : sa base, puis ses images et ses documents. Un seul fichier inattendu, et rien n'est touché. */
function restaurerArchive(string $zip): string
{
    $z = new ZipArchive();
    if ($z->open($zip, ZipArchive::RDONLY) !== true) {
        return 'Ce fichier n\'est pas une archive de sauvegarde.';
    }
    $total = 0;
    $base = false;
    $notice = false;
    if ($z->numFiles > 60000) {
        $z->close();
        return 'Cette archive contient trop de fichiers.';
    }
    for ($i = 0; $i < $z->numFiles; $i++) {
        $s = $z->statIndex($i);
        if ($s['name'] === 'komunae.sqlite') {
            $base = true;
        } elseif ($s['name'] === 'sauvegarde.json') {
            $notice = true;
        } elseif (!preg_match('~^(images/[a-f0-9]{16}\.(jpg|png)|fichiers/[a-f0-9]{20}\.pdf)$~D', $s['name'])) {
            $z->close();
            return 'Cette archive contient un fichier inattendu (' .
                mb_substr(mb_scrub($s['name']), 0, 60) .
                ') : elle est refusée en entier.';
        }
        $total += $s['size'];
    }
    if (!$base || !$notice) {
        $z->close();
        return 'Cette archive n\'est pas une sauvegarde complète du site.';
    }
    if ($total > 4 * 1024 ** 3 || $total > (float) @disk_free_space(donnees()) * 0.8) {
        $z->close();
        return 'La place manque chez l\'hébergeur pour restaurer cette archive.';
    }
    $sortir = function (string $nom, int $max) use ($z): ?string {
        // un fichier de l'archive, dans un fichier de travail. Son poids réel doit être celui que l'archive annonce,
        // car c'est le poids annoncé qui a été compté plus haut : une archive qui ment sur ses tailles ne remplit pas l'hébergement
        $annonce = (int) ($z->statName($nom)['size'] ?? -1);
        $e = $annonce >= 0 && $annonce <= $max ? $z->getStream($nom) : false;
        if (!$e) {
            return null;
        }
        $t = fichierProvisoire();
        $s = fopen($t, 'wb');
        $n = stream_copy_to_stream($e, $s, $annonce + 1);
        fclose($s);
        fclose($e);
        if ($n !== $annonce) {
            @unlink($t);
            return null;
        }
        return $t;
    };
    $t = $sortir('komunae.sqlite', 1024 ** 3);
    $e = $t ? restaurerBase($t) : 'La base de cette archive est trop lourde.';
    if ($t) {
        @unlink($t);
    }
    if ($e !== '') {
        $z->close();
        return $e;
    }
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = $z->getNameIndex($i);
        if (!str_contains($n, '/') || !($t = $sortir($n, 80 * 1048576))) {
            continue;
        }
        $ext = pathinfo($n, PATHINFO_EXTENSION);
        $bon =
            $ext === 'pdf'
                ? file_get_contents($t, false, null, 0, 5) === '%PDF-'
                : ($g = @getimagesize($t)) && $g[2] === ($ext === 'jpg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG); // le contenu doit être ce que le nom annonce
        if ($bon && @copy($t, donnees() . "/$n")) {
            @chmod(donnees() . "/$n", 0640);
        }
        @unlink($t);
    }
    $z->close();
    return '';
}

/* ---------- L'écran ---------- */

/** Dans les Réglages : où en est la sauvegarde, et le chemin vers son écran. */
function lienSauvegarde(): string
{
    $d = reglage('sauvegarde_sortie');
    return '<h2 id="sauvegarde">Sauvegarde</h2><p>Le site garde une copie de lui-même chaque jour. ' .
        ($d
            ? 'La dernière archive complète a été téléchargée le ' . h(dateFr($d, false)) . '.'
            : 'Aucune archive complète n\'a encore été mise à l\'abri hors de l\'hébergeur.') .
        '</p><p><a class="btn second" href="' .
        chemin('gestion/sauvegarde') .
        '">Sauvegarder ou restaurer le site</a></p>';
}

function gSauvegarde(bool $post): never
{
    $moi = compte();
    $depose = donnees() . '/restaurer.zip';
    if ($post) {
        $faire = champ('faire');
        $qui = 'compte-' . $moi['id'];
        $mdp = (string) valeur('SELECT mdp FROM comptes WHERE id=?', [$moi['id']]);
        if ($mdp === '') {
            dire(
                'Ce compte n\'a pas de mot de passe : une sauvegarde se télécharge et se restaure depuis un compte de la mairie.',
            );
            aller('gestion/sauvegarde');
        }
        if (tropDEssais('sauvegarde', 6, 900, $qui)) {
            dire('Trop d\'essais. Attendez un quart d\'heure.');
            aller('gestion/sauvegarde');
        }
        if (!password_verify(motDePasseEnvoye(), $mdp)) {
            noterEssai('sauvegarde', $qui);
            noter('Mot de passe refusé à la sauvegarde');
            dire('Le mot de passe n\'est pas le bon. Rien n\'a été fait.');
            aller('gestion/sauvegarde');
        }
        set_time_limit(600);
        if ($faire === 'telecharger') {
            archiveComplete();
        }
        if ($faire === 'restaurer') {
            $copie = champ('copie', 60);
            $envoi = $_FILES['archive'] ?? null;
            if ($copie !== '') {
                $source =
                    preg_match('/^base-[0-9a-z-]{10,24}\.sqlite$/D', $copie) && is_file(dossierCopies() . "/$copie")
                        ? dossierCopies() . "/$copie"
                        : null;
                $quoi = 'la copie choisie';
            } elseif (champ('depose') === '1' && is_file($depose)) {
                $source = $depose;
                $quoi = 'l\'archive déposée';
            } elseif (
                is_array($envoi) &&
                ($envoi['error'] ?? 4) === UPLOAD_ERR_OK &&
                is_uploaded_file($envoi['tmp_name'])
            ) {
                $source = $envoi['tmp_name'];
                $quoi = 'l\'archive envoyée';
            } else {
                dire(
                    is_array($envoi) &&
                    in_array($envoi['error'] ?? 4, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                        ? 'Cette archive est trop lourde pour être envoyée par cette page. Déposez-la chez l\'hébergeur, comme expliqué plus bas.'
                        : 'Choisissez une copie, ou une archive à restaurer.',
                );
                aller('gestion/sauvegarde');
            }
            if (!$source) {
                dire('Cette copie n\'existe plus.');
                aller('gestion/sauvegarde');
            }
            $travail = $source;
            if ($copie !== '') {
                $travail = fichierProvisoire();
                copy($source, $travail);
            } // la copie choisie ne doit pas être écrasée par celle qu'on fait juste avant
            copierBase('-avant-' . date('His'));
            $e = $copie !== '' ? restaurerBase($travail) : restaurerArchive($travail);
            if ($copie !== '') {
                @unlink($travail);
            }
            if ($e === '') {
                if ($source === $depose) {
                    @unlink($depose);
                }
                copieDuJour();
                noter("Site restauré depuis $quoi");
                dire(
                    'Le site est revenu à l\'état de ' .
                        $quoi .
                        '. L\'état d\'avant est gardé dans la liste des copies : vous pouvez y revenir. ' .
                        bilanRestauration(),
                );
            } else {
                dire("$e Rien n'a été changé.");
            }
        }
        aller('gestion/sauvegarde');
    }
    $mdp = fn(string $id) => '<p><label for="' .
        $id .
        '">Votre mot de passe</label><input id="' .
        $id .
        '" name="mdp" type="password" required autocomplete="current-password"></p>';
    $poids = fn(int $o) => $o > 900_000 ? number_format($o / 1_048_576, 1, ',', ' ') . ' Mo' : ceil($o / 1024) . ' Ko';
    $sortie = reglage('sauvegarde_sortie');
    $s =
        '<p class="chapo">Deux protections, qui ne servent pas à la même chose.</p>' .
        '<h2>L\'archive complète, à mettre à l\'abri</h2><p>Elle contient tout le site : les textes, les réglages, les comptes, les images et les documents. Rangée hors de l\'hébergeur, elle permet de refaire le site ailleurs s\'il est perdu. ' .
        ($sortie
            ? 'Dernier téléchargement : ' . h(dateFr($sortie, false)) . '.'
            : '<strong>Elle n\'a encore jamais été téléchargée.</strong>') .
        '</p>' .
        '<form method="post" action="' .
        chemin('gestion/sauvegarde') .
        '" class="etroit">' .
        champJeton() .
        $mdp('m1') .
        '<p><button name="faire" value="telecharger">Télécharger l\'archive complète</button></p></form>' .
        '<p class="note">Une fois par mois suffit pour une petite commune. L\'archive contient des coordonnées d\'habitants, les comptes de la mairie et, si le site envoie par une boîte, son mot de passe : rangez-la en lieu sûr, ne l\'envoyez à personne.</p>';
    $s .=
        '<h2>Une copie chaque jour, pour revenir en arrière</h2><p>Chaque jour, le site garde une copie de ses textes, de ses réglages et de ses comptes, pendant ' .
        COPIES_GARDEES .
        ' jours. Une page effacée par erreur, un réglage cassé : revenez à la veille. Ces copies restent chez l\'hébergeur, et ne contiennent ni les images ni les documents.</p>';
    if ($l = listeCopies()) {
        $s .=
            '<form method="post" action="' .
            chemin('gestion/sauvegarde') .
            '" class="etroit">' .
            champJeton() .
            '<p><label for="copie">Revenir à</label><select id="copie" name="copie">';
        foreach ($l as $c) {
            $s .=
                '<option value="' .
                h($c['nom']) .
                '">' .
                h(
                    $c['avant']
                        ? 'l\'état d\'avant la restauration du ' .
                            dateFr($c['jour'], false, false) .
                            ' à ' .
                            $c['avant']
                        : 'la copie du ' . dateFr($c['jour']),
                ) .
                ' (' .
                $poids($c['poids']) .
                ')</option>';
        }
        $s .=
            '</select></p>' .
            $mdp('m2') .
            '<p><button name="faire" value="restaurer" class="danger">Revenir à cette copie</button></p></form>';
    } else {
        $s .= '<p>La première copie se fera aujourd\'hui.</p>';
    }
    $s .=
        '<h2>Restaurer une archive complète</h2><p>Pour refaire le site après une perte, ou le déménager : installez le logiciel, créez le site de la même commune, puis restaurez ici l\'archive. Les textes, les images et les comptes reviennent. Votre compte du moment reste valable.</p>';
    if (is_file($depose)) {
        $s .=
            '<form method="post" action="' .
            chemin('gestion/sauvegarde') .
            '" class="etroit">' .
            champJeton() .
            '<input type="hidden" name="depose" value="1"><p><strong>Une archive a été déposée chez l\'hébergeur</strong> (' .
            $poids((int) filesize($depose)) .
            ').</p>' .
            $mdp('m3') .
            '<p><button name="faire" value="restaurer" class="danger">Restaurer l\'archive déposée</button></p></form>';
    }
    $s .=
        '<form method="post" action="' .
        chemin('gestion/sauvegarde') .
        '" enctype="multipart/form-data" class="etroit">' .
        champJeton() .
        '<p><label for="archive">L\'archive, un fichier .zip</label><input id="archive" name="archive" type="file" accept=".zip,application/zip" required></p>' .
        $mdp('m4') .
        '<p><button name="faire" value="restaurer" class="danger">Restaurer cette archive</button></p></form>' .
        '<p class="note">Cette page accepte une archive jusqu\'à ' .
        h((string) ini_get('upload_max_filesize')) .
        '. Au-delà, déposez-la avec le gestionnaire de fichiers de l\'hébergeur dans le dossier « donnees »' .
        (prefixe() !== '' ? ' de ce site' : '') .
        ', sous le nom <code>restaurer.zip</code>, puis revenez sur cette page.</p>' .
        '<p class="note">Une restauration remplace les textes, les réglages et les comptes par ceux de la sauvegarde. L\'état du moment est gardé juste avant : rien n\'est perdu.</p>';
    if (reglage('type') === 'reseau') {
        $s .=
            '<p class="note">Cette sauvegarde est celle de la console. Chaque commune sauvegarde son site depuis ses propres Réglages.</p>';
    }
    g('Sauvegarde', $s, 'sauvegarde');
}
