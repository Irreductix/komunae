<?php
declare(strict_types=1);
// Installation d'une communauté de communes : un portail, une console, et un site par commune sous donnees/sites/.
// Le site racine est lui-même un site KOMUNÆ (comptes, journal, courriels), de type « reseau ».

const GENRES = [
    'info' => ['Information de service', 'En ligne tout de suite dans chaque commune. La commune peut la masquer.'],
    'alerte' => ['Alerte', 'Bandeau en haut de chaque site. À réserver au danger : eau impropre, route coupée.'],
    'proposition' => ['Proposition', 'Chaque commune choisit de l\'afficher ou non.'],
];

function reseau(array $voie, bool $post): never
{
    if ($voie[0] === 'gestion') {
        require_once RACINE . '/app/gestion.php';
        consoleReseau(array_slice($voie, 1), $post);
    }
    if ($voie === ['robots.txt'] && !$post) {
        // le seul fichier que lisent les moteurs de recherche : il parle pour chaque commune
        $s = "User-agent: *\nDisallow: /gestion\n";
        $plans = '';
        $b = adressePublique();
        foreach (sitesDuReseau() as $slug) {
            if (surSite($slug, fn() => enLigne())) {
                $s .= "Disallow: /$slug/gestion\nDisallow: /$slug/recherche\n";
                if ($b !== '') {
                    $plans .= "Sitemap: $b/$slug/sitemap.xml\n";
                }
            } else {
                $s .= "Disallow: /$slug/\n";
            }
        }
        header('Content-Type: text/plain');
        exit($s . $plans);
    }
    if ($post || $voie !== ['']) {
        http_response_code(404);
        portail('Page introuvable');
    }
    portail();
}
/** slug => vrai si le site est ouvert au public. */
function sitesDuReseau(): array
{
    $r = [];
    foreach ((array) reglage('sites', []) as $code => $slug) {
        if (is_file(DEPOT . "/sites/$slug/komunae.sqlite")) {
            $r[(string) $code] = $slug;
        }
    }
    return $r;
}

/* ---------- Le portail public ---------- */

function portail(string $titre = ''): never
{
    entetes();
    $nom = (string) reglage('nom');
    $communes = (array) reglage('communes', []);
    $ouverts = array_filter(sitesDuReseau(), fn($slug) => surSite($slug, fn() => enLigne()));
    $c = reglage('carte');
    $carte = '';
    if ($c) {
        $carte =
            '<div class="carte-reseau"><svg viewBox="-4 -4 ' .
            ((int) $c['l'] + 8) .
            ' ' .
            ((int) $c['h'] + 8) .
            '" role="img" aria-label="Carte des communes. Celles qui ont un site sont en couleur.">';
        foreach ($c['formes'] as $f) {
            $p = '<path d="' . h($f['d']) . '"><title>' . h($f['nom']) . '</title></path>';
            $carte .= isset($ouverts[$f['code']])
                ? '<a href="' . chemin($ouverts[$f['code']] . '/') . '">' . $p . '</a>'
                : $p;
        }
        $carte .= '</svg></div>';
    }
    $avec = $sans = '';
    foreach ($communes as $x) {
        if (isset($ouverts[$x['code']])) {
            $avec .= '<li><a href="' . chemin($ouverts[$x['code']] . '/') . '">' . h($x['nom']) . '</a></li>';
        } else {
            $sans .= '<li>' . h($x['nom']) . '</li>';
        }
    }
    $n = count($ouverts);
    echo tete($titre ?: $nom) .
        '<body class="portail"><a class="saut" href="#contenu">Aller au contenu</a><header class="tete"><div class="large"><a class="marque" href="' .
        chemin() .
        '"><span>' .
        h($nom) .
        '</span></a></div></header><main id="contenu">' .
        '<div class="une"><div class="large"><div class="une-texte"><h1 class="long">' .
        h($titre ?: $nom) .
        '</h1><p class="guichet">' .
        count($communes) .
        ' communes. ' .
        ($n ? $n . ' site' . ($n > 1 ? 's' : '') . ' de commune en ligne.' : 'Les sites des communes arrivent.') .
        '</p></div>' .
        $carte .
        '</div></div>' .
        ($avec ? '<nav class="large acces" aria-label="Les sites des communes"><ul>' . $avec . '</ul></nav>' : '') .
        ($sans
            ? '<section class="large sans-site"><h2>' .
                ($avec ? 'Pas encore de site ici' : 'Les communes') .
                '</h2><ul>' .
                $sans .
                '</ul></section>'
            : '') .
        '</main><footer>' .
        collectif() .
        '<p class="large espace"><a href="' .
        chemin('gestion') .
        '">Espace de la communauté de communes</a></p></footer><script src="' .
        actif('site.js') .
        '" defer></script></body></html>';
    exit();
}

/* ---------- La console ---------- */

function consoleReseau(array $v, bool $post): never
{
    header('Cache-Control: no-store');
    if ($post) {
        verifierJeton();
    }
    $p = $v[0] ?? '';
    $id = isset($v[1]) && ctype_digit($v[1]) ? (int) $v[1] : null;
    if ($p === 'acces') {
        acces((string) ($v[1] ?? ''), $post);
    }
    $moi = compte();
    if (!$moi) {
        avantConnexion($p, $post);
    }
    if ($p === 'oubli' || $p === 'secours' || $p === 'code') {
        aller('gestion/moi');
    }
    if (
        $moi['role'] !== 'responsable' &&
        !in_array($p, ['', 'sortir', 'moi', 'mode', 'double', 'partage', 'rendu'], true)
    ) {
        http_response_code(403);
        g('Réservé aux responsables', '<p>Votre compte ne permet pas d\'ouvrir cette page.</p>');
    }
    if (doubleAttendue($moi) && !in_array($p, ['double', 'sortir', 'mode'], true)) {
        dire(
            'La communauté de communes demande à chacun de protéger son compte par un code sur son téléphone. Deux minutes suffisent.',
        );
        aller('gestion/double');
    }
    if ($moi['role'] === 'responsable' && adresseSite() === '' && origine() !== '') {
        regler('url_site', origine());
    }
    match (true) {
        $p === '' => rCommunes(),
        $p === 'securite' => gSecurite($post),
        $p === 'confirmer' => gConfirmer($post),
        $p === 'sortir' && $post => sortir(),
        $p === 'moi' => gMoi($post),
        $p === 'double' => gDouble($post),
        $p === 'mode' && $post => changerMode(),
        $p === 'comptes' => gComptes($post),
        $p === 'sites' && $post => rSites(),
        $p === 'partage' => rPartage($id, $post),
        $p === 'reglages' => rReglages($post),
        $p === 'signature' => gSignature(),
        $p === 'rendu' && $post => rendu(),
        $p === 'sauvegarde' => gSauvegarde($post),
        $p === 'contenus' => rContenus($id, ($v[1] ?? '') === 'nouvelle', $post),
        default => gErreur(),
    };
}
function rCommunes(): never
{
    $sites = sitesDuReseau();
    $resp = responsable();
    $lignes = '';
    $ouverts = 0;
    foreach ((array) reglage('communes', []) as $x) {
        $slug = $sites[$x['code']] ?? null;
        $f = fn(string $faire, string $t, string $cl = 'second') => '<form method="post" action="' .
            chemin('gestion/sites') .
            '" class="simple">' .
            champJeton() .
            '<input type="hidden" name="code" value="' .
            h($x['code']) .
            '"><button name="faire" value="' .
            $faire .
            '" class="petit ' .
            $cl .
            '">' .
            $t .
            '<span class="cache"> : ' .
            h($x['nom']) .
            '</span></button></form>';
        if (!$slug) {
            $lignes .=
                '<tr class="ferme"><th scope="row">' .
                h($x['nom']) .
                '<br><span class="note">' .
                number_format((int) $x['population'], 0, ',', ' ') .
                ' habitants</span></th><td>pas de site</td><td></td><td></td><td class="actions">' .
                ($resp ? $f('creer', 'Ouvrir son site', '') : '') .
                '</td></tr>';
            continue;
        }
        $i = surSite(
            $slug,
            fn() => [
                'ouvert' => enLigne(),
                'actu' => valeur("SELECT max(cree) FROM articles WHERE reseau IS NULL AND type<>'alerte'"),
                'horaires' => reglage('horaires_confirmes'),
                'retards' => count(array_filter(echeances(), fn($e) => $e['retard'])),
                'comptes' => (int) valeur("SELECT count(*) FROM comptes WHERE actif=1 AND mdp<>''"),
                'invites' => (int) valeur("SELECT count(*) FROM comptes WHERE actif=1 AND mdp='' AND courriel<>?", [
                    PONT,
                ]),
                'pont' => valeur('SELECT actif FROM comptes WHERE courriel=?', [PONT]) ?? 1,
                'attente' => (int) valeur(
                    'SELECT count(*) FROM articles WHERE reseau IS NOT NULL AND publie=0 AND (fin IS NULL OR fin>=?)',
                    [aujourdhui()],
                ),
            ],
        );
        $ouverts += (int) $i['ouvert'];
        $suivre = array_filter([
            $i['retards']
                ? $i['retards'] . ' publication' . ($i['retards'] > 1 ? 's' : '') . ' du conseil en retard'
                : '',
            $i['attente'] ? $i['attente'] . ' proposition' . ($i['attente'] > 1 ? 's' : '') . ' sans réponse' : '',
            !$i['horaires']
                ? 'horaires jamais confirmés'
                : ($i['horaires'] < plus(aujourdhui(), -183)
                    ? 'horaires confirmés il y a plus de six mois'
                    : ''),
            !$i['comptes']
                ? ($i['invites']
                    ? 'mairie invitée, pas encore entrée'
                    : 'personne à la mairie n\'a de compte')
                : '',
        ]);
        $lignes .=
            '<tr><th scope="row"><a href="' .
            chemin("$slug/") .
            '">' .
            h($x['nom']) .
            '</a><br><span class="note">' .
            number_format((int) $x['population'], 0, ',', ' ') .
            ' habitants</span></th><td>' .
            ($i['ouvert'] ? 'en ligne' : 'en préparation') .
            '</td><td>' .
            ($i['actu'] ? h(dateFr(substr($i['actu'], 0, 10), false)) : 'aucune') .
            '</td><td' .
            ($suivre ? ' class="alerte-date"' : '') .
            '>' .
            h(implode(', ', $suivre) ?: 'rien') .
            '</td><td class="actions">' .
            ($resp
                ? ($i['pont'] ? $f('entrer', 'Entrer') : '<span class="note">accès fermé par la commune</span>') .
                    '<a href="' .
                    chemin('gestion?code=' . $x['code']) .
                    '#inviter">Inviter la mairie</a>'
                : '') .
            '</td></tr>';
    }
    $s =
        '<p class="chapo">' .
        count($sites) .
        ' site' .
        (count($sites) > 1 ? 's' : '') .
        ' pour ' .
        count((array) reglage('communes', [])) .
        ' communes, dont ' .
        $ouverts .
        ' en ligne.</p><table class="liste"><thead><tr><th scope="col">Commune</th><th scope="col">Site</th><th scope="col">Dernière actualité</th><th scope="col">À suivre</th><th scope="col">Actions</th></tr></thead><tbody>' .
        $lignes .
        '</tbody></table>';
    if ($resp && $sites) {
        $s .=
            '<h2 id="inviter">Inviter une mairie</h2><p class="note">La personne reçoit un lien pour choisir son mot de passe. Elle devient responsable du site de sa commune.</p><form method="post" action="' .
            chemin('gestion/sites') .
            '" class="etroit">' .
            champJeton() .
            '<p><label for="code">Commune</label><select id="code" name="code">';
        foreach ((array) reglage('communes', []) as $x) {
            if (isset($sites[$x['code']])) {
                $s .=
                    '<option value="' .
                    h($x['code']) .
                    '"' .
                    (($_GET['code'] ?? '') === $x['code'] ? ' selected' : '') .
                    '>' .
                    h($x['nom']) .
                    '</option>';
            }
        }
        $s .=
            '</select></p><p><label for="nom">Son nom</label><input id="nom" name="nom" required maxlength="80"></p><p><label for="courriel">Son courriel</label><input id="courriel" name="courriel" type="email" required></p><p><button name="faire" value="inviter">Envoyer l\'invitation</button></p></form>';
    }
    g('Communes', $s, '');
}
/** Ouvrir le site d'une commune, y entrer, y inviter la mairie. */
function rSites(): never
{
    $code = champ('code', 5);
    $commune = array_values(array_filter((array) reglage('communes', []), fn($x) => $x['code'] === $code))[0] ?? null;
    if (!$commune) {
        gErreur();
    }
    $sites = sitesDuReseau();
    $slug = $sites[$code] ?? null;
    $faire = champ('faire');
    if ($faire === 'creer' && !$slug) {
        require_once RACINE . '/app/sources.php';
        set_time_limit(120);
        $slug = $base = slug($commune['nom']);
        $pris = fn(string $s) => is_file(DEPOT . "/sites/$s/komunae.sqlite") && surSite($s, fn() => installe()); // un dossier resté d'une création ratée se reprend
        for (
            $n = 2;
            $pris($slug) || in_array($slug, ['gestion', 'assets', 'image', 'donnees', 'app', 'sites'], true);
            $n++
        ) {
            $slug = "$base-$n";
        }
        $moi = reglage('nom');
        $ici = adresseSite();
        $f = ficheCommune($code); // lue avant d'ouvrir le dossier du site : si les données publiques se taisent, rien n'est créé
        @unlink(DEPOT . "/fiche-$code.json");
        try {
            $fait =
                $f &&
                surSite($slug, function () use ($f, $moi, $ici) {
                    bd()->beginTransaction();
                    creerSite($f);
                    regler('reseau', ['nom' => $moi, 'adresse' => $ici]);
                    regler('reseau_alertes', true);
                    if (origine() !== '') {
                        regler('url_site', origine());
                    }
                    noter('Site créé par la communauté de communes', $moi);
                    bd()->commit();
                    return true;
                });
        } catch (Throwable $e) {
            error_log((string) $e);
            surSite($slug, function () {
                try {
                    bd()->rollBack();
                } catch (Throwable) {
                }
            });
            $fait = false;
        }
        if (!$fait) {
            dire('Les données publiques ne répondent pas pour ' . $commune['nom'] . '. Réessayez dans une minute.');
            aller('gestion');
        }
        $l = (array) reglage('sites', []);
        $l[$code] = $slug;
        regler('sites', $l);
        noter("Site ouvert pour $commune[nom]");
        dire("Le site de $commune[nom] existe, en préparation. Entrez-y pour le relire, ou invitez la mairie.");
        aller('gestion');
    }
    if (!$slug) {
        aller('gestion');
    }
    if ($faire === 'entrer') {
        $moi = reglage('nom');
        $qui = compte()['nom'];
        $protege = (bool) valeur('SELECT totp FROM comptes WHERE id=?', [compte()['id']]);
        $lien = surSite($slug, function () use ($moi, $qui, $protege) {
            if (!$protege && reglage('double_exigee', 'libre') !== 'libre') {
                return false; // cette commune exige la double authentification de ses responsables : on n'y entre pas sans elle
            }
            $c = ligne('SELECT * FROM comptes WHERE courriel=?', [PONT]);
            if (!$c) {
                $c = [
                    'id' => faire(
                        "INSERT INTO comptes (nom, courriel, mdp, role, serie, avance, prevenir) VALUES (?,?,'','responsable',?,1,0)",
                        [$moi, PONT, random_int(1000, 2000000000)],
                    ),
                    'actif' => 1,
                ];
            }
            if (!$c['actif']) {
                return null;
            }
            noter("Entrée de la communauté de communes ($qui)", $moi);
            return html_entity_decode(chemin('gestion/acces/' . creerJeton((int) $c['id'], 'pont', 60))); // valable une minute, une seule fois
        });
        if ($lien === false) {
            dire(
                "$commune[nom] exige la double authentification de ses responsables. Activez-la d'abord sur votre compte, dans « Mon compte », puis revenez.",
            );
            aller('gestion');
        }
        if (!$lien) {
            dire(
                "La commune a fermé l'accès de la communauté de communes. Elle seule peut le rouvrir, dans ses Comptes.",
            );
            aller('gestion');
        }
        noter("Entrée dans le site de $commune[nom]");
        header('Location: ' . $lien, true, 303);
        exit();
    }
    if ($faire === 'inviter') {
        $nom = champ('nom', 80);
        $courriel = mb_strtolower(champ('courriel'));
        $par = reglage('nom');
        if ($nom === '' || !courrielValide($courriel) || str_ends_with($courriel, '.invalid')) {
            dire('Indiquez le nom et un courriel valide.');
            aller('gestion');
        }
        $r = surSite($slug, function () use ($nom, $courriel, $par) {
            if (valeur('SELECT 1 FROM comptes WHERE courriel=?', [$courriel])) {
                return null;
            }
            $id = faire("INSERT INTO comptes (nom, courriel, mdp, role, serie) VALUES (?,?,'','responsable',?)", [
                $nom,
                $courriel,
                random_int(1000, 2000000000),
            ]);
            noter("Compte créé pour $nom par la communauté de communes", $par);
            $lien = lienAcces(creerJeton($id, 'invitation', 7 * 86400));
            return [
                $lien,
                envoyer(
                    $courriel,
                    'Le site de votre commune vous attend',
                    "Bonjour $nom,\n\nLa $par a préparé le site " .
                        de(reglage('nom')) .
                        " et vous en ouvre l'accès.\n\nPour choisir votre mot de passe, ouvrez ce lien dans les sept jours :\n$lien",
                ),
            ];
        });
        if (!$r) {
            dire("Un compte existe déjà avec ce courriel dans le site de $commune[nom].");
        } else {
            noter("Mairie de $commune[nom] invitée : $nom");
            dire(
                ($r[1]
                    ? "Invitation envoyée à $courriel. Si elle n'arrive pas, transmettez ce lien vous-même"
                    : "Le courriel n'a pas pu partir. Transmettez ce lien vous-même à $nom") .
                    ", il est valable sept jours : $r[0]",
            );
        }
    }
    aller('gestion');
}
/** Publier dans les communes : une alerte, une information de service, ou une proposition que chaque commune accepte ou non. */
function rPartage(?int $id, bool $post): never
{
    $sites = sitesDuReseau();
    $x = $id !== null ? ligne('SELECT * FROM partages WHERE id=?', [$id]) : null;
    if ($id !== null && !$x) {
        gErreur();
    }
    $resp = responsable();
    if ($x && !$resp && $x['auteur'] !== compte()['nom']) {
        http_response_code(403);
        g(
            'Réservé',
            '<p>Seul un responsable, ou la personne qui a envoyé cette publication, peut la corriger ou la retirer.</p>',
            'partage',
        );
    }
    $e = [];
    if ($post && $x && champ('faire') === 'supprimer') {
        foreach ($sites as $slug) {
            surSite($slug, fn() => faire('DELETE FROM articles WHERE reseau=?', [$id]));
        }
        faire('DELETE FROM partages WHERE id=?', [$id]);
        noter("Publication retirée de toutes les communes : $x[titre]");
        dire('La publication est retirée de toutes les communes.');
        aller('gestion/partage');
    }
    if ($post) {
        $genre = $x['genre'] ?? champ('genre');
        $titre = champ('titre', 140);
        $texte = champ('texte', 6000);
        $fin = champ('fin', 10) ?: null;
        $cibles = $x
            ? json_decode($x['cibles'], true)
            : (champ('toutes') === '1'
                ? array_values($sites)
                : array_values(array_intersect($sites, is_array($_POST['cibles'] ?? null) ? $_POST['cibles'] : [])));
        if (!isset(GENRES[$genre])) {
            $e[] = 'Choisissez le genre de publication.';
        } elseif ($genre === 'alerte' && !$resp) {
            $e[] = 'Seul un responsable peut envoyer une alerte : elle s\'affiche en bandeau sur tous les sites.';
        }
        if ($titre === '') {
            $e[] = 'Donnez un titre.';
        }
        if ($fin !== null && (!jourValide($fin) || $fin < aujourdhui())) {
            $e[] = 'La date de fin doit être à venir.';
        }
        if ($genre === 'alerte' && $fin === null) {
            $e[] = 'Une alerte a toujours une date de fin.';
        }
        if (!$cibles) {
            $e[] = 'Choisissez au moins une commune.';
        }
        if (!$e && $x) {
            faire('UPDATE partages SET titre=?, texte=?, fin=?, maj=? WHERE id=?', [
                $titre,
                $texte,
                $fin,
                date('c'),
                $id,
            ]);
            foreach ($sites as $slug) {
                surSite(
                    $slug,
                    fn() => faire('UPDATE articles SET titre=?, texte=?, fin=? WHERE reseau=?', [
                        $titre,
                        $texte,
                        $fin,
                        $id,
                    ]),
                );
            }
            noter("Publication corrigée dans les communes : $titre");
            dire('La correction est faite dans toutes les communes.');
            aller('gestion/partage');
        }
        if (!$e) {
            $id = faire(
                'INSERT INTO partages (genre, titre, texte, fin, cibles, auteur, cree, maj) VALUES (?,?,?,?,?,?,?,?)',
                [$genre, $titre, $texte, $fin, json_encode($cibles), compte()['nom'], date('c'), date('c')],
            );
            $directes = 0;
            foreach ($cibles as $slug) {
                $directes += surSite($slug, function () use ($genre, $titre, $texte, $fin, $id) {
                    $publie = $genre === 'info' || ($genre === 'alerte' && reglage('reseau_alertes', true)) ? 1 : 0; // 0 : la commune doit répondre
                    faire(
                        'INSERT INTO articles (type, titre, texte, fin, publie, cree, reseau) VALUES (?,?,?,?,?,?,?)',
                        [$genre === 'alerte' ? 'alerte' : 'actu', $titre, $texte, $fin, $publie, date('c'), $id],
                    );
                    return $publie;
                });
            }
            noter(GENRES[$genre][0] . ' envoyée à ' . count($cibles) . " communes : $titre");
            dire(
                GENRES[$genre][0] .
                    ' envoyée à ' .
                    count($cibles) .
                    ' commune' .
                    (count($cibles) > 1 ? 's' : '') .
                    '. En ligne tout de suite dans ' .
                    $directes .
                    ', en attente de réponse dans ' .
                    (count($cibles) - $directes) .
                    '.',
            );
            aller('gestion/partage');
        }
        http_response_code(422);
    }
    $v = fn(string $k, int $n = 200) => h($post ? champ($k, $n) : $x[$k] ?? '');
    $s =
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/partage' . ($x ? "/$id" : '')) .
        '" class="etroit">' .
        champJeton();
    if ($x) {
        $s .=
            '<p><strong>' .
            GENRES[$x['genre']][0] .
            '</strong>, envoyée le ' .
            h(dateFr(substr($x['cree'], 0, 10), false)) .
            ' par ' .
            h($x['auteur']) .
            '. Une correction se répercute dans toutes les communes.</p>';
    } else {
        $s .= '<fieldset><legend>Genre</legend>';
        foreach (GENRES as $k => [$t, $d]) {
            if ($k !== 'alerte' || $resp) {
                $s .=
                    '<label class="choix"><input type="radio" name="genre" value="' .
                    $k .
                    '"' .
                    ((champ('genre') ?: 'info') === $k ? ' checked' : '') .
                    '> <span><strong>' .
                    $t .
                    '</strong><br><span class="note">' .
                    $d .
                    '</span></span></label>';
            }
        }
        $s .= '</fieldset>';
    }
    $s .=
        '<p><label for="titre">Titre</label><input id="titre" name="titre" value="' .
        $v('titre', 140) .
        '" required maxlength="140"></p><p><label for="texte">Texte</label><textarea id="texte" name="texte" rows="7" maxlength="6000">' .
        $v('texte', 6000) .
        '</textarea></p>' .
        '<p><label for="fin">Affichée jusqu\'au</label><input id="fin" name="fin" type="date" value="' .
        h($post ? champ('fin', 10) : ($x ? (string) $x['fin'] : plus(aujourdhui(), 30))) .
        '"></p>';
    if (!$x) {
        $s .=
            '<fieldset><legend>Pour quelles communes ?</legend><label class="choix"><input type="checkbox" name="toutes" value="1"' .
            (!$post || champ('toutes') === '1' ? ' checked' : '') .
            '> Toutes les communes qui ont un site (' .
            count($sites) .
            ')</label><details><summary>Ou choisir les communes</summary>';
        $noms = array_column((array) reglage('communes', []), 'nom', 'code');
        foreach ($sites as $code => $slug) {
            $s .=
                '<label class="choix"><input type="checkbox" name="cibles[]" value="' .
                h($slug) .
                '"> ' .
                h($noms[$code] ?? $slug) .
                '</label>';
        }
        $s .= '<p class="note">Décochez « Toutes les communes » pour que ce choix compte.</p></details></fieldset>';
    }
    $s .=
        '<p class="actions"><button>' .
        ($x ? 'Corriger partout' : 'Envoyer aux communes') .
        '</button>' .
        ($x ? '<button name="faire" value="supprimer" class="danger">Retirer de toutes les communes</button>' : '') .
        '</p></form>';
    if (!$x && ($l = lignes('SELECT * FROM partages ORDER BY id DESC LIMIT 100'))) {
        $s .=
            '<h2>Déjà envoyé</h2><table class="liste"><thead><tr><th scope="col">Titre</th><th scope="col">Genre</th><th scope="col">Jusqu\'au</th><th scope="col">Affichée dans</th></tr></thead><tbody>';
        foreach ($l as $y) {
            $c = array_intersect((array) json_decode($y['cibles'], true), $sites);
            $n = array_sum(
                array_map(
                    fn($slug) => (int) surSite(
                        $slug,
                        fn() => valeur('SELECT count(*) FROM articles WHERE reseau=? AND publie=1', [$y['id']]),
                    ),
                    $c,
                ),
            );
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin("gestion/partage/$y[id]") .
                '">' .
                h($y['titre']) .
                '</a></th><td>' .
                GENRES[$y['genre']][0] .
                '</td><td>' .
                ($y['fin']
                    ? h(dateFr($y['fin'], false)) . ($y['fin'] < aujourdhui() ? ' (terminée)' : '')
                    : 'sans fin') .
                '</td><td>' .
                $n .
                ' commune' .
                ($n > 1 ? 's' : '') .
                ' sur ' .
                count($c) .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    g($x ? 'Corriger une publication' : 'Publier dans les communes', $s, 'partage');
}
/** Pages écrites une fois pour toutes les communes : déchets, petite enfance, transports. Chaque commune peut en masquer une ou écrire la sienne à la place. */
function rContenus(?int $id, bool $nouvelle, bool $post): never
{
    $p = $id ? ligne('SELECT * FROM pages WHERE id=?', [$id]) : null;
    if ($id && !$p) {
        gErreur();
    }
    if ($p || $nouvelle) {
        $e = [];
        $p ??= ['titre' => '', 'texte' => ''];
        if ($post) {
            if ($id && champ('faire') === 'supprimer') {
                faire('DELETE FROM pages WHERE id=?', [$id]);
                noter("Page commune retirée : $p[titre]");
                dire('La page est retirée de toutes les communes.');
                aller('gestion/contenus');
            }
            $p['titre'] = champ('titre', 120);
            $p['texte'] = champ('texte', 40000);
            if ($p['titre'] === '') {
                $e[] = 'Donnez un titre.';
            }
            if (!$e) {
                if ($id) {
                    faire('UPDATE pages SET titre=?, texte=? WHERE id=?', [$p['titre'], $p['texte'], $id]);
                } else {
                    $sl = $b = slug($p['titre']);
                    for ($i = 2; valeur('SELECT 1 FROM pages WHERE slug=?', [$sl]); $i++) {
                        $sl = "$b-$i";
                    }
                    faire("INSERT INTO pages (slug, titre, texte, rubrique, ordre) VALUES (?,?,?,'vie-pratique',60)", [
                        $sl,
                        $p['titre'],
                        $p['texte'],
                    ]);
                }
                noter(($id ? 'Page commune corrigée : ' : 'Page commune écrite : ') . $p['titre']);
                dire(
                    $id
                        ? 'La correction est visible dans toutes les communes.'
                        : 'La page est en ligne dans toutes les communes.',
                );
                aller('gestion/contenus');
            }
            http_response_code(422);
        }
        g(
            $id ? $p['titre'] : 'Nouvelle page commune',
            fautes($e) .
                '<form method="post" action="' .
                chemin('gestion/contenus/' . ($id ?: 'nouvelle')) .
                '" class="etroit">' .
                champJeton() .
                '<p><label for="titre">Titre</label><input id="titre" name="titre" value="' .
                h($p['titre']) .
                '" required maxlength="120"></p>' .
                '<p><label for="texte">Texte</label><textarea id="texte" name="texte" rows="14" maxlength="40000">' .
                h($p['texte']) .
                '</textarea><small>Une ligne vide sépare deux paragraphes. « ## » en début de ligne fait un intertitre, « - » une liste. Une adresse internet devient un lien.</small></p>' .
                '<p class="actions"><button>' .
                ($id ? 'Corriger partout' : 'Mettre en ligne dans toutes les communes') .
                '</button>' .
                ($id
                    ? '<button name="faire" value="supprimer" class="danger">Retirer de toutes les communes</button>'
                    : '') .
                '</p></form>',
            'contenus',
        );
    }
    $sites = sitesDuReseau();
    $etats = array_map(
        fn($slug) => surSite(
            $slug,
            fn() => [(array) reglage('communes_masquees', []), array_column(lignes('SELECT slug FROM pages'), 'slug')],
        ),
        $sites,
    );
    $s =
        '<p class="chapo">Écrivez une fois ce qui vaut pour toutes les communes : collecte des déchets, déchetteries, petite enfance, transports. La page s\'affiche dans « Vie pratique » de chaque site. Une commune peut la masquer, ou écrire la sienne à la place.</p><p><a class="btn" href="' .
        chemin('gestion/contenus/nouvelle') .
        '">Nouvelle page commune</a></p>';
    if ($l = lignes('SELECT * FROM pages ORDER BY ordre, titre')) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Page</th><th scope="col">Affichée dans</th></tr></thead><tbody>';
        foreach ($l as $x) {
            $n = count(
                array_filter(
                    $etats,
                    fn($e) => !in_array($x['slug'], $e[0], true) && !in_array($x['slug'], $e[1], true),
                ),
            );
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin("gestion/contenus/$x[id]") .
                '">' .
                h($x['titre']) .
                '</a></th><td>' .
                $n .
                ' commune' .
                ($n > 1 ? 's' : '') .
                ' sur ' .
                count($sites) .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    g('Pages communes', $s, 'contenus');
}
function rReglages(bool $post): never
{
    g(
        'Réglages',
        courrielsDuSite($post, 'gestion/reglages') . lienSauvegarde() . majBloc($post, 'gestion/reglages'),
        'reglages',
    );
}
