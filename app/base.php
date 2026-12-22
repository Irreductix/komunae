<?php
declare(strict_types=1);
// La base de données du site : un seul fichier SQLite, créé puis mis à niveau tout seul, version après version.
// Pour changer la structure : écrire une fonction versOnze() à la suite, et l'appeler dans bd().

function bd(): PDO
{
    static $ouvertes = []; // une base par site
    if (isset($ouvertes[($ici = donnees())])) {
        return $ouvertes[$ici];
    }
    foreach (['', '/images', '/fichiers'] as $d) {
        if (!is_dir(donnees() . $d)) {
            mkdir(donnees() . $d, 0750, true);
        }
    }
    if (!is_file(donnees() . '/.htaccess')) {
        @file_put_contents(donnees() . '/.htaccess', "Require all denied\n");
    } // au cas où le transfert des fichiers l'aurait oublié
    if (!is_file(donnees() . '/temoin.txt')) {
        @file_put_contents(donnees() . '/temoin.txt', 'komunae');
    } // sans secret : l'espace mairie vérifie que personne ne peut le lire
    $bd = new PDO('sqlite:' . donnees() . '/komunae.sqlite');
    $bd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $bd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $bd->exec('PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=4000');
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 1) {
        $bd->exec(
            <<<SQL
            CREATE TABLE reglages (cle TEXT PRIMARY KEY, valeur TEXT NOT NULL);
            CREATE TABLE comptes (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, courriel TEXT NOT NULL UNIQUE, mdp TEXT NOT NULL);
            CREATE TABLE tentatives (ip TEXT NOT NULL, quoi TEXT NOT NULL, quand INTEGER NOT NULL);
            CREATE TABLE articles (id INTEGER PRIMARY KEY, type TEXT NOT NULL, titre TEXT NOT NULL, texte TEXT NOT NULL DEFAULT '',
                image TEXT, lieu TEXT, jour TEXT, heure TEXT, fin TEXT, publie INTEGER NOT NULL DEFAULT 1, cree TEXT NOT NULL);
            CREATE TABLE pages (id INTEGER PRIMARY KEY, slug TEXT NOT NULL UNIQUE, rubrique TEXT NOT NULL, titre TEXT NOT NULL,
                texte TEXT NOT NULL DEFAULT '', image TEXT, ordre INTEGER NOT NULL DEFAULT 50);
            CREATE TABLE elus (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, fonction TEXT NOT NULL DEFAULT 'Conseil municipal', ordre INTEGER NOT NULL DEFAULT 50);
            CREATE TABLE seances (id INTEGER PRIMARY KEY, jour TEXT NOT NULL, heure TEXT, note TEXT, reprise INTEGER NOT NULL DEFAULT 0,
                liste_publiee TEXT, pv_arrete TEXT, pv_fichier TEXT, pv_publie TEXT);
            CREATE TABLE deliberations (id INTEGER PRIMARY KEY, seance_id INTEGER NOT NULL REFERENCES seances(id) ON DELETE CASCADE,
                numero TEXT NOT NULL, objet TEXT NOT NULL, decision TEXT);
            CREATE TABLE actes (id INTEGER PRIMARY KEY, seance_id INTEGER NOT NULL REFERENCES seances(id) ON DELETE CASCADE,
                titre TEXT NOT NULL, fichier TEXT NOT NULL, taille INTEGER NOT NULL, auteur TEXT, publie TEXT);
            CREATE TABLE reservations (id INTEGER PRIMARY KEY, jour TEXT NOT NULL, etat TEXT NOT NULL, nom TEXT NOT NULL, courriel TEXT, telephone TEXT,
                tarif TEXT, montant INTEGER NOT NULL DEFAULT 0, vaisselle INTEGER NOT NULL DEFAULT 0, message TEXT, cree TEXT NOT NULL);
            CREATE INDEX i_resa ON reservations(jour, etat);
            CREATE TABLE messages (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, courriel TEXT NOT NULL, texte TEXT NOT NULL, lu INTEGER NOT NULL DEFAULT 0, cree TEXT NOT NULL);
            PRAGMA user_version = 1;
            SQL
            ,
        );
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 2) {
        versDeux($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 3) {
        versTrois($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 4) {
        versQuatre($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 5) {
        versCinq($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 6) {
        versSix($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 7) {
        versSept($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 8) {
        versHuit($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 9) {
        versNeuf($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 10) {
        versDix($bd);
    }
    if ((int) $bd->query('PRAGMA user_version')->fetchColumn() < 11) {
        versOnze($bd);
    }
    return $ouvertes[$ici] = $bd;
}

/** Version 2 : plusieurs salles et une photothèque. L'ancienne base est copiée avant d'être modifiée. */
function versDeux(PDO $bd): void
{
    if (
        $bd->query('SELECT 1 FROM reglages LIMIT 1')->fetchColumn() &&
        !is_file($c = donnees() . '/avant-version-2.sqlite')
    ) {
        $bd->exec('VACUUM INTO ' . $bd->quote($c));
    }
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        CREATE TABLE salles (id INTEGER PRIMARY KEY, slug TEXT NOT NULL UNIQUE, nom TEXT NOT NULL, texte TEXT NOT NULL DEFAULT '', image TEXT, places INTEGER NOT NULL DEFAULT 0,
            tarifs TEXT NOT NULL DEFAULT '[]', cautions TEXT NOT NULL DEFAULT '[]', vaisselle INTEGER NOT NULL DEFAULT 0, conditions TEXT NOT NULL DEFAULT '', active INTEGER NOT NULL DEFAULT 1, ordre INTEGER NOT NULL DEFAULT 50);
        CREATE TABLE photos (id INTEGER PRIMARY KEY, fichier TEXT NOT NULL UNIQUE, legende TEXT NOT NULL DEFAULT '', auteur TEXT NOT NULL DEFAULT '', fx INTEGER NOT NULL DEFAULT 50, fy INTEGER NOT NULL DEFAULT 50, cree TEXT NOT NULL);
        ALTER TABLE reservations ADD COLUMN salle_id INTEGER REFERENCES salles(id);
        SQL
        ,
    );
    $lire = function (string $c) use ($bd) {
        $r = $bd->prepare('SELECT valeur FROM reglages WHERE cle=?');
        $r->execute([$c]);
        return json_decode((string) $r->fetchColumn(), true);
    };
    $garder = $bd->prepare('INSERT OR IGNORE INTO photos (fichier, legende, cree) VALUES (?,?,?)');
    if ($p = $lire('photo')) {
        $garder->execute([$p, (string) $lire('photo_legende'), date('c')]);
    }
    $s = $lire('salle');
    if ($s && ($s['active'] || $s['tarifs'])) {
        $bd->prepare(
            'INSERT INTO salles (id, slug, nom, texte, image, tarifs, cautions, vaisselle, conditions, active) VALUES (1,?,?,?,?,?,?,?,?,?)',
        )->execute([
            slug($s['nom']) ?: 'salle',
            $s['nom'],
            $s['texte'],
            $s['image'],
            json_encode($s['tarifs'], JSON_UNESCAPED_UNICODE),
            json_encode($s['cautions'], JSON_UNESCAPED_UNICODE),
            $s['vaisselle'],
            $s['conditions'] ?? '',
            (int) $s['active'],
        ]);
        $bd->exec('UPDATE reservations SET salle_id=1');
        if ($s['image']) {
            $garder->execute([$s['image'], $s['nom'], date('c')]);
        }
    }
    foreach (
        $bd
            ->query(
                'SELECT image, titre FROM pages WHERE image IS NOT NULL UNION ALL SELECT image, titre FROM articles WHERE image IS NOT NULL',
            )
            ->fetchAll()
        as $x
    ) {
        $garder->execute([$x['image'], $x['titre'], date('c')]);
    }
    if (is_array($a = $lire('acces'))) {
        $bd->prepare("UPDATE reglages SET valeur=? WHERE cle='acces'")->execute([
            json_encode(array_map(fn($x) => [$x[0], $x[1] === 'salle' ? 'salles' : $x[1]], $a), JSON_UNESCAPED_UNICODE),
        ]);
    }
    $bd->exec("DELETE FROM reglages WHERE cle IN ('salle','photo_legende'); PRAGMA user_version = 2");
    $bd->commit();
}

/** Version 3 : plusieurs comptes avec des rôles, liens à usage unique, journal, suivi des courriels. */
function versTrois(PDO $bd): void
{
    if (
        $bd->query('SELECT 1 FROM comptes LIMIT 1')->fetchColumn() &&
        !is_file($c = donnees() . '/avant-version-3.sqlite')
    ) {
        $bd->exec('VACUUM INTO ' . $bd->quote($c));
    }
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        ALTER TABLE comptes ADD COLUMN role TEXT NOT NULL DEFAULT 'responsable';
        ALTER TABLE comptes ADD COLUMN actif INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE comptes ADD COLUMN serie INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE comptes ADD COLUMN prevenir INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE comptes ADD COLUMN vu TEXT;
        CREATE TABLE jetons (id INTEGER PRIMARY KEY, compte_id INTEGER NOT NULL REFERENCES comptes(id) ON DELETE CASCADE, quoi TEXT NOT NULL, empreinte TEXT NOT NULL UNIQUE, expire INTEGER NOT NULL);
        CREATE TABLE journal (id INTEGER PRIMARY KEY, quand TEXT NOT NULL, qui TEXT NOT NULL, quoi TEXT NOT NULL);
        CREATE TABLE courriels (id INTEGER PRIMARY KEY, quand TEXT NOT NULL, a TEXT NOT NULL, sujet TEXT NOT NULL, parti INTEGER NOT NULL);
        CREATE INDEX i_tentatives ON tentatives(ip, quoi, quand);
        PRAGMA user_version = 3;
        SQL
        ,
    );
    $bd->commit();
}

/** Version 4 : mode simple ou avancé par personne, et les modules de gestion (signalements, arrêtés, cimetière). Rien n'est modifié, tout est ajouté. */
function versQuatre(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        ALTER TABLE comptes ADD COLUMN avance INTEGER NOT NULL DEFAULT 0;
        UPDATE comptes SET avance=1;
        CREATE TABLE signalements (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, categorie TEXT NOT NULL, lieu TEXT NOT NULL, texte TEXT NOT NULL, nom TEXT NOT NULL, courriel TEXT NOT NULL,
            etat TEXT NOT NULL DEFAULT 'recu', reponse TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', cree TEXT NOT NULL, maj TEXT NOT NULL);
        CREATE TABLE arretes (id INTEGER PRIMARY KEY AUTOINCREMENT, numero TEXT NOT NULL, jour TEXT NOT NULL, objet TEXT NOT NULL, nature TEXT NOT NULL, fichier TEXT NOT NULL, taille INTEGER NOT NULL, publie TEXT, retire TEXT);
        CREATE TABLE concessions (id INTEGER PRIMARY KEY AUTOINCREMENT, emplacement TEXT NOT NULL, genre TEXT NOT NULL, titulaire TEXT NOT NULL, contact TEXT NOT NULL DEFAULT '', debut TEXT, duree INTEGER NOT NULL DEFAULT 0,
            fin TEXT, numero TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '');
        CREATE TABLE defunts (id INTEGER PRIMARY KEY, concession_id INTEGER NOT NULL REFERENCES concessions(id) ON DELETE CASCADE, nom TEXT NOT NULL, naissance TEXT, deces TEXT, inhumation TEXT);
        CREATE INDEX i_defunts ON defunts(concession_id);
        PRAGMA user_version = 4;
        SQL
        ,
    );
    $bd->commit();
}

/** Version 5 : publications envoyées par la communauté de communes. Dans le site d'une commune, « reseau » relie l'article à son original. */
function versCinq(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        ALTER TABLE articles ADD COLUMN reseau INTEGER;
        CREATE INDEX i_articles_reseau ON articles(reseau);
        CREATE TABLE partages (id INTEGER PRIMARY KEY AUTOINCREMENT, genre TEXT NOT NULL, titre TEXT NOT NULL, texte TEXT NOT NULL, fin TEXT, cibles TEXT NOT NULL, auteur TEXT NOT NULL, cree TEXT NOT NULL, maj TEXT NOT NULL);
        PRAGMA user_version = 5;
        SQL
        ,
    );
    $bd->commit();
}

/** Version 6 : prêt de matériel et lettre aux habitants. */
function versSix(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        CREATE TABLE materiels (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, quantite INTEGER NOT NULL DEFAULT 1, note TEXT NOT NULL DEFAULT '', actif INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE prets (id INTEGER PRIMARY KEY AUTOINCREMENT, materiel_id INTEGER NOT NULL REFERENCES materiels(id) ON DELETE CASCADE, quantite INTEGER NOT NULL, debut TEXT NOT NULL, fin TEXT NOT NULL,
            nom TEXT NOT NULL, courriel TEXT NOT NULL, telephone TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', etat TEXT NOT NULL DEFAULT 'demande', cree TEXT NOT NULL);
        CREATE INDEX i_prets ON prets(materiel_id, etat);
        CREATE TABLE abonnes (id INTEGER PRIMARY KEY AUTOINCREMENT, courriel TEXT NOT NULL UNIQUE, cle TEXT NOT NULL UNIQUE, confirme TEXT, cree TEXT NOT NULL);
        CREATE TABLE lettres (id INTEGER PRIMARY KEY AUTOINCREMENT, sujet TEXT NOT NULL, texte TEXT NOT NULL, cree TEXT NOT NULL, auteur TEXT NOT NULL, total INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE envois (lettre_id INTEGER NOT NULL, abonne_id INTEGER NOT NULL, PRIMARY KEY (lettre_id, abonne_id));
        PRAGMA user_version = 6;
        SQL
        ,
    );
    $bd->commit();
}

/** Version 7 : double authentification. Le secret du téléphone, la dernière tranche de temps acceptée, les condensés des codes de secours. */
function versSept(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        "ALTER TABLE comptes ADD COLUMN totp TEXT; ALTER TABLE comptes ADD COLUMN totp_pas INTEGER NOT NULL DEFAULT 0; ALTER TABLE comptes ADD COLUMN secours TEXT NOT NULL DEFAULT '[]'; PRAGMA user_version = 7;",
    );
    $bd->commit();
}

/** Version 8 : compteur de visites sans traceur, et file d'attente de la reprise d'un ancien site. */
function versHuit(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        CREATE TABLE visites (jour TEXT NOT NULL, page TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (jour, page));
        CREATE TABLE passants (jour TEXT NOT NULL, empreinte TEXT NOT NULL, PRIMARY KEY (jour, empreinte));
        CREATE TABLE reprise (id INTEGER PRIMARY KEY AUTOINCREMENT, url TEXT NOT NULL UNIQUE, etat TEXT NOT NULL DEFAULT 'attente', niveau INTEGER NOT NULL DEFAULT 0,
            titre TEXT NOT NULL DEFAULT '', blocs TEXT NOT NULL DEFAULT '[]', images TEXT NOT NULL DEFAULT '[]');
        PRAGMA user_version = 8;
        SQL
        ,
    );
    $bd->commit();
}

/** Version 9 : publication à une date choisie, pages en brouillon, documents joints aux textes. */
function versNeuf(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec("ALTER TABLE articles ADD COLUMN debut TEXT; ALTER TABLE pages ADD COLUMN brouillon INTEGER NOT NULL DEFAULT 0;
        CREATE TABLE documents (nom TEXT PRIMARY KEY, titre TEXT NOT NULL DEFAULT '', cree TEXT NOT NULL); PRAGMA user_version = 9;");
    $bd->commit();
}

/** Version 10 : rendez-vous en mairie, consultation des habitants, annuaire de la commune. */
function versDix(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        <<<SQL
        CREATE TABLE rdv_motifs (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, duree INTEGER NOT NULL DEFAULT 20, note TEXT NOT NULL DEFAULT '', actif INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE rdv (id INTEGER PRIMARY KEY AUTOINCREMENT, motif_id INTEGER NOT NULL REFERENCES rdv_motifs(id), jour TEXT NOT NULL, heure TEXT NOT NULL, duree INTEGER NOT NULL, nom TEXT NOT NULL, courriel TEXT NOT NULL,
            telephone TEXT NOT NULL DEFAULT '', message TEXT NOT NULL DEFAULT '', code TEXT NOT NULL UNIQUE, etat TEXT NOT NULL DEFAULT 'pris', cree TEXT NOT NULL);
        CREATE INDEX i_rdv ON rdv(jour, etat);
        CREATE TABLE sondages (id INTEGER PRIMARY KEY AUTOINCREMENT, question TEXT NOT NULL, texte TEXT NOT NULL DEFAULT '', choix TEXT NOT NULL, fin TEXT NOT NULL, ouvert INTEGER NOT NULL DEFAULT 1, direct INTEGER NOT NULL DEFAULT 0,
            sel TEXT NOT NULL, resultat TEXT, cree TEXT NOT NULL);
        CREATE TABLE votes (sondage_id INTEGER NOT NULL REFERENCES sondages(id) ON DELETE CASCADE, empreinte TEXT NOT NULL, choix INTEGER NOT NULL, PRIMARY KEY (sondage_id, empreinte));
        CREATE TABLE fiches (id INTEGER PRIMARY KEY AUTOINCREMENT, genre TEXT NOT NULL, nom TEXT NOT NULL, activite TEXT NOT NULL DEFAULT '', texte TEXT NOT NULL DEFAULT '', adresse TEXT NOT NULL DEFAULT '',
            telephone TEXT NOT NULL DEFAULT '', courriel TEXT NOT NULL DEFAULT '', site TEXT NOT NULL DEFAULT '', publie INTEGER NOT NULL DEFAULT 1, cree TEXT NOT NULL);
        PRAGMA user_version = 10;
        SQL
        ,
    );
    $bd->commit();
}

/** Version 11 : l'historique des pages et des publications. Chaque enregistrement garde la version d'avant. */
function versOnze(PDO $bd): void
{
    $bd->beginTransaction();
    $bd->exec(
        <<<'SQL'
        CREATE TABLE versions (id INTEGER PRIMARY KEY, genre TEXT NOT NULL, cible INTEGER NOT NULL, titre TEXT NOT NULL, texte TEXT NOT NULL,
            par TEXT NOT NULL DEFAULT '', quand TEXT NOT NULL);
        CREATE INDEX versions_cible ON versions (genre, cible);
        PRAGMA user_version = 11;
        SQL
        ,
    );
    $bd->commit();
}

/** Pour une requête : la publication a atteint le jour choisi pour sa mise en ligne. */
function paru(): string
{
    return "(debut IS NULL OR debut<='" . aujourdhui() . "')";
}

function lignes(string $sql, array $p = []): array
{
    $r = bd()->prepare($sql);
    $r->execute($p);
    return $r->fetchAll();
}

function ligne(string $sql, array $p = []): ?array
{
    return lignes($sql, $p)[0] ?? null;
}

function valeur(string $sql, array $p = []): mixed
{
    $l = ligne($sql, $p);
    return $l ? reset($l) : null;
}

function faire(string $sql, array $p = []): int
{
    bd()->prepare($sql)->execute($p);
    return (int) bd()->lastInsertId();
}

function reglage(string $cle, mixed $defaut = null): mixed
{
    $v = valeur('SELECT valeur FROM reglages WHERE cle=?', [$cle]);
    return $v === null ? $defaut : json_decode($v, true);
}

function regler(string $cle, mixed $v): void
{
    faire('INSERT INTO reglages VALUES (?,?) ON CONFLICT(cle) DO UPDATE SET valeur=excluded.valeur', [
        $cle,
        json_encode($v, JSON_UNESCAPED_UNICODE),
    ]);
}

/**
 * Modifie un réglage d'un seul geste : $f reçoit sa valeur du moment et rend la nouvelle.
 * La base est verrouillée le temps de lire puis d'écrire : deux personnes qui enregistrent en même temps
 * la même liste (avis de travaux, numéros du bulletin, blocs de l'accueil) ne s'écrasent plus.
 */
function modifierReglage(string $cle, callable $f): mixed
{
    $bd = bd();
    $seul = !$bd->inTransaction();
    if ($seul) {
        $bd->exec('BEGIN IMMEDIATE');
    }
    try {
        $v = $f(reglage($cle));
        regler($cle, $v);
        if ($seul) {
            $bd->exec('COMMIT');
        }
        return $v;
    } catch (Throwable $e) {
        if ($seul) {
            $bd->exec('ROLLBACK');
        }
        throw $e;
    }
}

function installe(): bool
{
    return (bool) reglage('installe', false);
}
