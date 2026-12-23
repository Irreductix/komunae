<?php
declare(strict_types=1);
// Vitrine du logiciel : le visiteur écrit le nom de sa commune et voit le site que le logiciel lui fabriquerait, avec les données publiques.
// Chaque aperçu est un vrai site, rangé sous donnees/sites/, sans compte, et dont aucun formulaire ne part.
// Ce mode sert à l'installation qui présente le logiciel. Une mairie n'en a pas besoin.

const APERCUS_MAX = 300; // au-delà, les aperçus les moins regardés laissent la place
const APERCUS_JOURS = 30; // un aperçu que personne n'a rouvert depuis un mois est effacé
const APERCUS_HEURE = 90; // nouveaux aperçus par heure, tous visiteurs réunis : chacun coûte une dizaine d'appels aux données publiques
const QUI_DEMANDE = [
    '' => 'Choisir',
    'maire' => 'Maire',
    'elu' => 'Élu ou élue',
    'secretaire' => 'Secrétaire de mairie',
    'agent' => 'Agent de la commune ou de l\'intercommunalité',
    'habitant' => 'Habitant ou habitante',
    'autre' => 'Autre',
];

/** Les deux tables de la vitrine. Elles n'existent que dans une vitrine : le site d'une mairie ne les reçoit jamais. */
function vitrineBase(): void
{
    static $fait = false;
    if ($fait) {
        return;
    }
    $fait = true;
    bd()
        ->exec("CREATE TABLE IF NOT EXISTS apercus (code TEXT PRIMARY KEY, slug TEXT NOT NULL UNIQUE, nom TEXT NOT NULL, cree INTEGER NOT NULL, vu INTEGER NOT NULL, vues INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE IF NOT EXISTS demandes (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, qui TEXT NOT NULL DEFAULT '', commune TEXT NOT NULL DEFAULT '', courriel TEXT NOT NULL, texte TEXT NOT NULL DEFAULT '', lu INTEGER NOT NULL DEFAULT 0, cree TEXT NOT NULL)");
}

function vitrine(array $voie, bool $post): never
{
    vitrineBase();
    if ($voie[0] === 'gestion') {
        require_once RACINE . '/app/gestion.php';
        consoleVitrine(array_slice($voie, 1), $post);
    }
    if ($voie === ['robots.txt'] && !$post) {
        header('Content-Type: text/plain');
        exit("User-agent: *\nDisallow: /gestion\n");
    }
    if (is_file(RACINE . '/vitrine/pages.php')) {
        require_once RACINE . '/vitrine/pages.php'; // le site qui présente le logiciel : seul komunae.fr l'a, une mairie ne le reçoit pas
        pageDuSite($voie, $post);
    }
    if ($voie === ['tester']) {
        vTester($post);
    }
    if ($voie === ['mentions'] && !$post) {
        vMentions();
    }
    if ($voie === ['']) {
        $post ? vFabriquer() : vAccueil();
    }
    vPerdu();
}
function vPerdu(): never
{
    http_response_code(404);
    vPage(
        'Page introuvable',
        '<section class="large v-texte"><h1>Cette page n\'existe pas</h1><p>Si vous cherchiez un aperçu, il a été effacé : un aperçu que personne ne regarde pendant un mois disparaît. Il se refabrique en quelques secondes.</p><p><a class="btn" href="' .
            chemin() .
            '">Chercher une commune</a></p></section>',
    );
}

/* ---------- Les pages publiques ---------- */

function vPage(string $titre, string $corps): never
{
    if (function_exists('gabaritDuSite')) {
        gabaritDuSite($titre, $corps);
    }
    partager(
        'Écrivez le nom de votre commune : ' .
            NOM .
            ' fabrique son site en quelques secondes, avec les données publiques. Logiciel libre et gratuit pour les mairies.',
    );
    $m = motEnAttente();
    entetes();
    echo tete($titre === '' ? NOM . ', le site de votre commune en quelques secondes' : "$titre, " . NOM) .
        '<body class="vitrine"><a class="saut" href="#contenu">Aller au contenu</a><header class="tete"><div class="large"><a class="marque" href="' .
        chemin() .
        '" aria-label="' .
        NOM .
        ', accueil">' .
        logo() .
        '</a>' .
        '<nav aria-label="Menu principal"><ul><li><a href="' .
        chemin('tester') .
        '">Tester pour ma commune</a></li></ul></nav></div></header><main id="contenu">' .
        ($m ? '<div class="large"><p class="succes" role="status">' . h($m) . '</p></div>' : '') .
        $corps .
        '</main><footer>' .
        collectif() .
        '<p class="large espace">Version ' .
        VERSION .
        '. <a href="' .
        chemin('mentions') .
        '">Mentions légales</a>. <a href="' .
        chemin('gestion') .
        '">Espace de l\'équipe</a></p></footer><script src="' .
        actif('vitrine.js') .
        '" defer></script></body></html>';
    exit();
}

/** Le formulaire « nom de la commune » et les communes trouvées. */
function vRecherche(array $e = []): string
{
    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
    $s =
        fautes($e) .
        '<form method="get" action="' .
        chemin() .
        '" class="v-cherche" role="search"><label for="q">Nom de la commune ou code postal</label><div><input id="q" name="q" value="' .
        h($q) .
        '" required maxlength="60" autocomplete="off"' .
        ($q === '' ? ' autofocus' : '') .
        '><button>Chercher</button></div></form>';
    if ($q !== '') {
        require_once RACINE . '/app/sources.php';
        $l = essaiPermis(['cherche', 40, 600, null], ['cherche', 1500, 3600, 'tous']) ? chercherCommunes($q) : false;
        if ($l === false) {
            $s .=
                '<div class="faute" role="alert"><p>Beaucoup de recherches en ce moment. Attendez quelques minutes, puis recommencez.</p></div>';
        } elseif ($l === null) {
            $s .=
                '<div class="faute" role="alert"><p>L\'annuaire des communes ne répond pas pour le moment. Attendez une minute, puis cliquez de nouveau sur « Chercher ».</p></div>';
        } elseif (!$l) {
            $s .= '<p class="v-rien">Aucune commune trouvée. Vérifiez l\'orthographe, ou essayez le code postal.</p>';
        } else {
            $s .= '<ul class="v-communes" aria-label="Communes trouvées">';
            foreach ($l as $c) {
                $s .=
                    '<li><form method="post" action="' .
                    chemin() .
                    '">' .
                    champJeton() .
                    '<input type="hidden" name="code" value="' .
                    h($c['code']) .
                    '"><button data-nom="' .
                    h($c['nom']) .
                    '"><strong>' .
                    h($c['nom']) .
                    '</strong> <span>' .
                    h(($c['departement']['nom'] ?? '') . ', ' . ($c['codesPostaux'][0] ?? '')) .
                    ', ' .
                    number_format((int) ($c['population'] ?? 0), 0, ',', "\u{a0}") .
                    ' habitants</span></button></form></li>';
            }
            $s .= '</ul>';
        }
    }
    return $s;
}

/** Ce que voit le visiteur pendant que le site de sa commune se fabrique. */
function vAttente(): string
{
    return '<div class="v-attente" hidden role="status" aria-live="polite"><div class="large"><p class="v-sur">Fabrication du site</p><p class="v-nom"></p><ol><li>La mairie et ses horaires</li><li>La carte de l\'intercommunalité</li><li>Le blason et ses couleurs</li><li>L\'école</li><li>Les premières pages</li></ol><p class="v-patience">Quelques secondes. Tout vient des annuaires publics.</p></div></div>';
}

function vAccueil(array $e = []): never
{
    if (function_exists('accueilDuSite')) {
        accueilDuSite($e);
    }
    $s =
        '<section class="v-une"><div class="large"><div class="v-question"><p class="v-sur">Logiciel libre et gratuit pour les mairies</p><h1>À quoi ressemblerait le site de votre commune ?</h1>' .
        '<p class="v-chapo">Écrivez son nom. ' .
        NOM .
        ' fabrique le site sous vos yeux avec les données publiques : la mairie, ses horaires, la carte, l\'école.</p>' .
        vRecherche($e) .
        '</div><div class="v-releve"><p class="v-sur">Ce que le site sait déjà, sans rien vous demander</p><dl>';
    foreach (
        [
            'Mairie' => 'adresse, téléphone, courriel',
            'Horaires' => 'ouverte ou fermée, à la minute',
            'Carte' => 'la commune dans son intercommunalité',
            'Chiffres' => 'habitants et superficie',
            'Blason' => 'il donne ses couleurs au site',
            'École' => 'classes, cantine, téléphone',
        ]
        as $k => $v
    ) {
        $s .= "<div><dt>$k</dt><dd>$v</dd></div>";
    }
    $s .=
        '</dl><p class="v-sources">Sources : annuaire de l\'administration, geo.api.gouv.fr, annuaire de l\'éducation, Wikimedia Commons.</p></div></div></section>';

    $s .=
        '<section class="large v-dedans" aria-labelledby="dedans"><div class="tetiere"><h2 id="dedans">Ce que la mairie en fait ensuite</h2></div><ul class="fiches">';
    foreach (
        [
            'Rempli tout seul' =>
                'Le site arrive déjà rempli. La mairie corrige ce qui a changé, elle ne recopie rien.',
            'Publier en deux minutes' =>
                'Une actualité, une date, une alerte : la secrétaire de mairie publie sans formation.',
            'Le conseil municipal' =>
                'Séances, délibérations et procès-verbaux, avec le rappel des délais de publication.',
            'Les salles et le matériel' => 'Un calendrier, une demande en ligne, et le contrat prêt à signer.',
            'Les modules de la mairie' =>
                'Signalements des habitants, arrêtés, cimetière, lettre aux habitants. Chacun s\'allume ou reste éteint.',
            'Pour une communauté de communes' =>
                'Une seule installation porte le site de chaque commune et publie dans toutes à la fois.',
        ]
        as $t => $x
    ) {
        $s .= '<li><h3>' . $t . '</h3><p>' . $x . '</p></li>';
    }
    $s .=
        '</ul></section><section class="v-chez-vous"><div class="large"><h2>Gratuit, libre, et chez vous</h2><ul><li><strong>Pas d\'abonnement.</strong> Le logiciel est libre : la commune l\'utilise, le copie et le fait évoluer sans rien payer.</li>' .
        '<li><strong>Hébergé par la mairie.</strong> Un hébergement ordinaire suffit. Le site et ses données restent à la commune.</li><li><strong>Sans traceur ni publicité.</strong> Le site compte ses visites sans reconnaître personne, et ne dépose rien chez ses visiteurs.</li></ul>' .
        '<p><a class="btn" href="' .
        chemin('tester') .
        '">Je veux tester ' .
        NOM .
        ' pour ma commune</a></p></div></section>' .
        vAttente();
    vPage('', $s);
}

/** Le visiteur a choisi une commune : son aperçu existe déjà, ou on le fabrique. */
function vFabriquer(): never
{
    verifierJeton();
    $code = champ('code', 5);
    $dire = function (string $m, int $http): never {
        http_response_code($http);
        vAccueil([$m]);
    };
    if (!preg_match('/^\d[\dAB]\d{3}$/D', $code)) {
        $dire('Cette commune n\'est pas reconnue. Cherchez-la de nouveau.', 422);
    }
    if (in_array($code, (array) reglage('refus', []), true)) {
        $dire('Cette commune a demandé à ne pas avoir d\'aperçu ici.', 403);
    }
    if ($slug = apercuPret($code)) {
        allerApercu($slug);
    }
    if (!essaiPermis(['apercu', 8, 3600, null], ['apercu', APERCUS_HEURE, 3600, 'tous'])) {
        if (tropDEssais('apercu', APERCUS_HEURE, 3600, 'tous')) {
            prevenir(
                'La vitrine a atteint sa limite d\'aperçus',
                'Plus de ' .
                    APERCUS_HEURE .
                    ' aperçus ont été demandés en une heure. Les suivants sont refusés jusqu\'à ce que l\'heure soit passée.',
                'gestion/apercus',
            );
        }
        $dire('Beaucoup d\'aperçus viennent d\'être fabriqués. Réessayez dans une heure.', 429);
    }
    session_write_close(); // la fabrication dure : les autres pages du visiteur ne doivent pas l'attendre
    set_time_limit(120);
    $slug = fabriquerApercu($code);
    if ($slug === '') {
        $dire('Plusieurs aperçus se fabriquent en ce moment. Réessayez dans un instant.', 503);
    }
    if (!$slug) {
        $dire('Les données publiques ne répondent pas pour cette commune. Réessayez dans une minute.', 503);
    }
    allerApercu($slug);
}
/** Fabrique l'aperçu d'une commune et rend son adresse. null : les données publiques n'ont pas répondu. Chaîne vide : trop de fabrications à la fois. */
function fabriquerApercu(string $code): ?string
{
    require_once RACINE . '/app/sources.php';
    $v = fopen(DEPOT . "/apercu-$code.verrou", 'c'); // deux visiteurs de la même commune au même instant : un seul fabrique, l'autre attend, vingt secondes au plus
    $pris = false;
    for ($n = 0; $v && !($pris = flock($v, LOCK_EX | LOCK_NB)) && $n < 40; $n++) {
        usleep(500000);
    }
    $place = null;
    try {
        if ($slug = apercuPret($code)) {
            return $slug;
        }
        if (!$pris) {
            return '';
        }
        touch(DEPOT . "/apercu-$code.verrou");
        for ($i = 1; $i <= 3 && !$place; $i++) {
            // trois fabrications à la fois au plus : au-delà, le serveur n'aurait plus de quoi servir les pages
            $p = fopen(DEPOT . "/apercu-file-$i.verrou", 'c');
            if ($p && flock($p, LOCK_EX | LOCK_NB)) {
                $place = $p;
            } elseif ($p) {
                fclose($p);
            }
        }
        if (!$place) {
            return '';
        }
        $f = ficheCommune($code);
        @unlink(DEPOT . "/fiche-$code.json");
        if (!$f) {
            return null;
        }
        menageApercus();
        $slug = (trim(mb_substr(slug($f['nom']), 0, 50), '-') ?: 'commune') . '-' . strtolower($code);
        $https = (bool) reglage('https');
        try {
            surSite($slug, function () use ($f, $https) {
                bd()->exec('BEGIN IMMEDIATE');
                if (installe()) {
                    bd()->exec('ROLLBACK');
                    return;
                } // un aperçu resté sur le disque sans sa ligne : on le reprend tel quel
                creerSite($f);
                exemplesApercu($f);
                regler('apercu', true);
                regler('en_ligne', true);
                regler('https', $https); // celui de la vitrine, pas celui que la visite prétend
                bd()->exec('COMMIT');
            });
        } catch (Throwable $e) {
            // une source a répondu de travers : rien n'est gardé, le dossier sera repris ou balayé
            error_log((string) $e);
            surSite($slug, function () {
                try {
                    bd()->exec('ROLLBACK');
                } catch (Throwable) {
                }
            });
            return null;
        }
        faire(
            'INSERT INTO apercus (code, slug, nom, cree, vu) VALUES (?,?,?,?,?) ON CONFLICT(code) DO UPDATE SET slug=excluded.slug, vu=excluded.vu',
            [$code, $slug, $f['nom'], time(), time()],
        );
        return $slug;
    } finally {
        foreach ([$place, $v] as $x) {
            if ($x) {
                flock($x, LOCK_UN);
                fclose($x);
            }
        }
    }
}
/** L'adresse de l'aperçu d'une commune s'il est prêt à être montré. */
function apercuPret(string $code): ?string
{
    $slug = valeur('SELECT slug FROM apercus WHERE code=?', [$code]);
    return $slug && is_file(DEPOT . "/sites/$slug/komunae.sqlite") ? $slug : null;
}
function allerApercu(string $slug): never
{
    header('Location: ' . html_entity_decode(chemin("$slug/")), true, 303);
    exit();
}

/** Ce qu'une mairie ajoute les premières semaines, pour que l'aperçu montre un site vivant. Tout est marqué « Exemple ». */
function exemplesApercu(array $f): void
{
    $art = fn(
        string $type,
        string $titre,
        string $texte,
        int $age,
        ?int $dans = null,
        ?string $heure = null,
        ?string $lieu = null,
    ) => faire('INSERT INTO articles (type, titre, texte, cree, jour, heure, lieu) VALUES (?,?,?,?,?,?,?)', [
        $type,
        $titre,
        $texte,
        date('c', time() - $age * 86400),
        $dans === null ? null : plus(aujourdhui(), $dans),
        $heure,
        $lieu,
    ]);
    $art(
        'actu',
        'Exemple : la salle des fêtes se réserve en ligne',
        'Le calendrier de la salle est sur le site. Choisissez un jour libre, envoyez votre demande, puis passez signer le contrat en mairie.',
        2,
    );
    $art(
        'actu',
        'Exemple : la collecte des déchets change de jour',
        'À partir du mois prochain, les ordures ménagères sont ramassées le jeudi matin. Sortez vos bacs la veille au soir.',
        9,
    );
    $art('evenement', 'Exemple : marché des producteurs', 'De 8 h à 13 h.', 0, 3, '08:00', 'Place de la mairie');
    $art(
        'evenement',
        'Exemple : repas des aînés',
        'Inscription en mairie avant la fin du mois.',
        0,
        19,
        '12:00',
        'Salle des fêtes',
    );
    faire('INSERT INTO seances (jour, heure, note) VALUES (?,?,?)', [
        plus(aujourdhui(), 5),
        '20:00',
        'Exemple inventé pour cet aperçu.',
    ]);
    faire(
        'INSERT INTO salles (slug, nom, texte, places, tarifs, cautions, vaisselle, conditions) VALUES (?,?,?,?,?,?,?,?)',
        [
            'salle-des-fetes',
            'Salle des fêtes',
            "Exemple inventé pour cet aperçu. La mairie décrit ici sa salle, ses tarifs et ses conditions.\n\nLe calendrier montre les jours libres. La demande part à la mairie, qui répond par courriel.",
            120,
            json_encode(
                [
                    ['nom' => 'Habitant ' . de($f['nom']), 'prix' => 150],
                    ['nom' => 'Habitant d\'une autre commune', 'prix' => 280],
                    ['nom' => 'Association de la commune', 'prix' => 0],
                ],
                JSON_UNESCAPED_UNICODE,
            ),
            json_encode([['nom' => 'Caution', 'prix' => 300]], JSON_UNESCAPED_UNICODE),
            20,
            "- La réservation prend effet à la signature du contrat.\n- Le nettoyage est à la charge du locataire.",
        ],
    );
    foreach (
        [
            ['Exemple : tables pliantes', 20, 'À retirer à l\'atelier municipal'],
            ['Exemple : bancs', 40, ''],
            ['Exemple : barnum 3 × 6 m', 2, 'Montage à deux personnes'],
        ]
        as $m
    ) {
        faire('INSERT INTO materiels (nom, quantite, note) VALUES (?,?,?)', $m);
    }
    regler('outils', ['signalements', 'materiel', 'lettre']);
    regler('acces', [
        ['Louer la salle des fêtes', 'salles'],
        ['Signaler un problème', 'signaler'],
        ['Démarches administratives', 'vie-pratique/demarches'],
        ['Conseil municipal', 'conseil'],
        ['Écrire à la mairie', 'mairie#ecrire'],
    ]);
}

/** Efface les aperçus que plus personne ne regarde, fait de la place s'il y en a trop, et balaie ce qu'une fabrication ratée a laissé. */
function menageApercus(): void
{
    faire('DELETE FROM demandes WHERE cree < ?', [date('c', time() - 365 * 86400)]);
    foreach (lignes('SELECT code FROM apercus WHERE vu < ?', [time() - APERCUS_JOURS * 86400]) as $a) {
        effacerApercu($a['code']);
    }
    $trop = (int) valeur('SELECT count(*) FROM apercus') - APERCUS_MAX + 1;
    if ($trop > 0) {
        foreach (lignes('SELECT code FROM apercus ORDER BY vues > 1, vu LIMIT ' . $trop) as $a) {
            effacerApercu($a['code']);
        }
    } // d'abord ceux que personne n'est revenu voir
    $connus = array_flip(array_column(lignes('SELECT slug FROM apercus'), 'slug'));
    foreach (glob(DEPOT . '/sites/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (!isset($connus[basename($d)]) && filemtime($d) < time() - 3600) {
            effacerDossier(basename($d));
        }
    }
    foreach (glob(DEPOT . '/apercu-*.verrou') ?: [] as $x) {
        if (!str_contains($x, 'apercu-file-') && filemtime($x) < time() - 3600) {
            @unlink($x);
        }
    }
}
function effacerApercu(string $code): void
{
    $slug = (string) valeur('SELECT slug FROM apercus WHERE code=?', [$code]);
    faire('DELETE FROM apercus WHERE code=?', [$code]);
    effacerDossier($slug);
}
/** Supprime le dossier d'un aperçu, et rien d'autre : un nom de dossier simple, sous donnees/sites/. */
function effacerDossier(string $slug): void
{
    $d = DEPOT . "/sites/$slug";
    if (!preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $slug) || !is_dir($d)) {
        return;
    }
    $l = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($l as $x) {
        $x->isDir() && !$x->isLink() ? @rmdir($x->getPathname()) : @unlink($x->getPathname());
    }
    @rmdir($d);
}

/* ---------- « Je veux tester » ---------- */

function vTester(bool $post, array $e = []): never
{
    if ($post && !$e) {
        verifierJeton();
        if (champ('site_web') !== '') {
            dire('Merci, votre demande est bien arrivée.');
            aller('');
        } // champ invisible : seuls les robots le remplissent
        if (champ('nom', 80) === '') {
            $e[] = 'Indiquez votre nom.';
        }
        if (!courrielValide(champ('courriel'))) {
            $e[] = 'Indiquez un courriel valide, pour que nous puissions vous répondre.';
        }
        if (champ('commune', 80) === '') {
            $e[] = 'Indiquez votre commune.';
        }
        if (!$e && !essaiPermis(['demande', 4, 3600, null], ['demande', 60, 3600, 'tous'])) {
            $e[] = 'Trop de demandes envoyées en ce moment. Réessayez dans une heure.';
        }
        if ($e) {
            http_response_code(422);
            vTester(true, $e);
        }
        faire('INSERT INTO demandes (nom, qui, commune, courriel, texte, cree) VALUES (?,?,?,?,?,?)', [
            champ('nom', 80),
            isset(QUI_DEMANDE[champ('qui')]) ? champ('qui') : '',
            champ('commune', 80),
            champ('courriel'),
            champ('message', 2000),
            date('c'),
        ]);
        prevenir('Une commune veut tester ' . NOM, 'Une demande vient d\'arriver par la vitrine.', 'gestion');
        dire('Merci, votre demande est bien arrivée. Nous vous répondons par courriel.');
        aller('tester');
    }
    $commune = champ('commune', 80);
    if (!$post && is_string($c = $_GET['commune'] ?? null)) {
        $commune = (string) valeur('SELECT nom FROM apercus WHERE code=?', [$c]);
    }
    $qui = '';
    foreach (QUI_DEMANDE as $k => $t) {
        $qui .= '<option value="' . $k . '"' . (champ('qui') === $k ? ' selected' : '') . '>' . h($t) . '</option>';
    }
    $champ = fn(
        string $n,
        string $l,
        string $type,
        string $v,
        string $auto,
    ) => "<p><label for=\"$n\">$l</label><input id=\"$n\" name=\"$n\" type=\"$type\" value=\"" .
        h($v) .
        "\" maxlength=\"200\" required autocomplete=\"$auto\"></p>";
    vPage(
        'Tester pour ma commune',
        '<section class="large v-tester"><div><h1>Tester ' .
            NOM .
            ' pour votre commune</h1>' .
            texte(
                (string) (reglage('texte_tester') ?:
                "Dites-nous qui vous êtes. Nous vous répondons par courriel pour vous aider à installer le site de votre commune.\n\nLe logiciel est gratuit. Il s'installe chez l'hébergeur de la mairie, avec un guide écrit pour quelqu'un dont ce n'est pas le métier."),
            ) .
            '</div><div>' .
            fautes($e) .
            '<form method="post" action="' .
            chemin('tester') .
            '">' .
            champJeton() .
            '<p class="piege" aria-hidden="true"><label>Ne pas remplir <input name="site_web" tabindex="-1" autocomplete="off"></label></p>' .
            $champ('nom', 'Votre nom', 'text', champ('nom', 80), 'name') .
            '<p><label for="qui">Vous êtes <span class="facultatif">(facultatif)</span></label><select id="qui" name="qui">' .
            $qui .
            '</select></p>' .
            $champ('commune', 'Votre commune', 'text', $commune, 'off') .
            $champ('courriel', 'Votre courriel', 'email', champ('courriel'), 'email') .
            '<p><label for="message">Une question, une précision <span class="facultatif">(facultatif)</span></label><textarea id="message" name="message" rows="5" maxlength="2000">' .
            h(champ('message', 2000)) .
            '</textarea></p>' .
            '<p class="note">Vos coordonnées servent seulement à vous répondre. Elles sont effacées dès que vous le demandez. <a href="' .
            chemin('mentions') .
            '">En savoir plus</a></p><p><button>Envoyer</button></p></form></div></section>',
    );
}

/** Les mentions légales de la vitrine : qui la tient, qui l'héberge, ce que devient une demande. L'équipe écrit les deux premières dans ses Réglages. */
function vMentions(): never
{
    [$qui, $chez] = [trim((string) reglage('vitrine_editeur', '')), trim((string) reglage('vitrine_hebergeur', ''))];
    $vide = '<p>Pas encore renseigné.</p>';
    vPage(
        'Mentions légales',
        '<section class="large v-texte"><h1>Mentions légales</h1><h2>Qui tient ce site</h2>' .
            ($qui !== '' ? texte($qui) : $vide) .
            '<h2>Qui l\'héberge</h2>' .
            ($chez !== '' ? texte($chez) : $vide) .
            '<h2>Les aperçus de communes</h2><p>Ils sont fabriqués avec des données publiques et ne sont pas des sites officiels. Un aperçu que personne ne regarde pendant un mois est effacé. Une mairie peut demander que le sien le soit tout de suite, et qu\'il ne soit plus proposé : elle <a href="' .
            chemin('tester') .
            '">nous écrit</a>.</p><h2>Vos données</h2><p>Le formulaire « Tester pour ma commune » recueille votre nom, votre commune, votre courriel et votre message. Ils servent seulement à vous répondre, ne sont transmis à personne et sont effacés au plus tard un an après votre demande. Vous pouvez demander à les voir, à les corriger ou à les faire effacer par ce même formulaire, et saisir la CNIL si la réponse ne vous convient pas.</p><p>Ce site ne pose aucun traceur.</p></section>',
    );
}

/* ---------- Dans un aperçu ---------- */

/** Un aperçu se regarde, et c'est tout : pas d'espace mairie, aucun formulaire ne part, les moteurs de recherche ne le retiennent pas. */
function gardeApercu(array $voie, bool $post): void
{
    header('X-Robots-Tag: noindex, nofollow');
    require_once RACINE . '/app/public.php';
    $code = (string) reglage('code');
    $compter = !$post && $voie === [''];
    surRacine(function () use ($code, $compter) {
        vitrineBase();
        if (in_array($code, (array) reglage('refus', []), true)) {
            vPerdu();
        } // la commune a demandé à ne plus être montrée : même un aperçu resté sur le disque ne s'affiche plus
        if ($compter) {
            faire('UPDATE apercus SET vues=vues+1, vu=CASE WHEN vu < ? THEN ? ELSE vu END WHERE code=?', [
                time() - 86400,
                time(),
                $code,
            ]);
        } // une visite par jour suffit à le garder : le rafraîchir sans cesse ne le protège pas mieux
    });
    $suite =
        '<p><a class="btn" href="' .
        fixe('tester?commune=' . rawurlencode($code)) .
        '">Je veux ce site pour ma commune</a></p>';
    if ($voie[0] === 'gestion') {
        page(
            'L\'espace mairie',
            '<div class="large notice"><p>Dans le vrai site, la mairie se connecte ici pour publier une actualité, répondre aux demandes de salle ou suivre les signalements.</p><p>Cet aperçu n\'a pas d\'espace mairie : personne ne peut le modifier.</p>' .
                $suite .
                '</div>',
        );
    }
    if ($post) {
        http_response_code(403);
        page(
            'Rien n\'a été envoyé',
            '<div class="large notice"><p>Ce site est un aperçu. Votre demande n\'a pas été enregistrée et la mairie ne l\'a pas reçue.</p><p>Pour joindre la mairie ' .
                h(de((string) reglage('nom'))) .
                ', servez-vous de son adresse et de son téléphone, en bas de cette page.</p><p><a href="' .
                chemin() .
                '">Revenir à l\'aperçu</a></p></div>',
        );
    }
}

/* ---------- L'espace de l'équipe ---------- */

function consoleVitrine(array $v, bool $post): never
{
    header('Cache-Control: no-store');
    if ($post) {
        verifierJeton();
    }
    $p = $v[0] ?? '';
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
    if ($moi['role'] !== 'responsable' && !in_array($p, ['', 'sortir', 'moi', 'mode', 'double'], true)) {
        http_response_code(403);
        g('Réservé aux responsables', '<p>Votre compte ne permet pas d\'ouvrir cette page.</p>');
    }
    if (doubleAttendue($moi) && !in_array($p, ['double', 'sortir', 'mode'], true)) {
        dire(
            'L\'équipe demande à chacun de protéger son compte par un code sur son téléphone. Deux minutes suffisent.',
        );
        aller('gestion/double');
    }
    if ($moi['role'] === 'responsable' && adresseSite() === '' && origine() !== '') {
        regler('url_site', origine());
    }
    match (true) {
        $p === '' => vDemandes($post),
        $p === 'securite' => gSecurite($post),
        $p === 'confirmer' => gConfirmer($post),
        $p === 'sortir' && $post => sortir(),
        $p === 'moi' => gMoi($post),
        $p === 'double' => gDouble($post),
        $p === 'mode' && $post => changerMode(),
        $p === 'comptes' => gComptes($post),
        $p === 'apercus' => vApercus($post),
        $p === 'reglages' => vReglages($post),
        $p === 'signature' => gSignature(),
        $p === 'sauvegarde' => gSauvegarde($post),
        default => gErreur(),
    };
}
function vDemandes(bool $post): never
{
    if ($post) {
        $id = (int) champ('id');
        if (champ('faire') === 'lu') {
            faire('UPDATE demandes SET lu=1 WHERE id=?', [$id]);
        }
        if (champ('faire') === 'supprimer' && responsable()) {
            faire('DELETE FROM demandes WHERE id=?', [$id]);
            noter('Demande effacée');
        }
        aller('gestion');
    }
    faire('DELETE FROM demandes WHERE cree < ?', [date('c', time() - 365 * 86400)]); // une demande ne se garde pas plus d'un an, la page des mentions le dit
    $l = lignes('SELECT * FROM demandes ORDER BY lu, id DESC LIMIT 300');
    $s =
        '<p class="chapo">' .
        (count($l)
            ? count($l) .
                ' demande' .
                (count($l) > 1 ? 's' : '') .
                ' reçue' .
                (count($l) > 1 ? 's' : '') .
                ' par le formulaire « Tester pour ma commune ».'
            : 'Aucune demande pour le moment. Elles arrivent par le formulaire « Tester pour ma commune ».') .
        '</p>';
    if ($l) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Qui</th><th scope="col">Commune</th><th scope="col">Message</th><th scope="col">Reçue le</th><th scope="col">Actions</th></tr></thead><tbody>';
        foreach ($l as $x) {
            $b = fn(string $faire, string $t) => '<form method="post" action="' .
                chemin('gestion') .
                '" class="simple">' .
                champJeton() .
                '<input type="hidden" name="id" value="' .
                (int) $x['id'] .
                '"><button name="faire" value="' .
                $faire .
                '" class="petit second">' .
                $t .
                '<span class="cache"> : ' .
                h($x['nom']) .
                '</span></button></form>';
            $s .=
                '<tr' .
                ($x['lu'] ? ' class="ferme"' : '') .
                '><th scope="row">' .
                h($x['nom']) .
                ($x['qui'] ? '<br><span class="note">' . h(QUI_DEMANDE[$x['qui']] ?? '') . '</span>' : '') .
                '<br><a href="' .
                ecrireA($x['courriel']) .
                '">' .
                h($x['courriel']) .
                '</a></th><td>' .
                h($x['commune']) .
                '</td><td>' .
                nl2br(h($x['texte'])) .
                '</td><td>' .
                h(dateFr(substr($x['cree'], 0, 10), false)) .
                '</td><td><div class="actions">' .
                ($x['lu'] ? '' : $b('lu', 'Marquer comme lue')) .
                (responsable() ? $b('supprimer', 'Effacer') : '') .
                '</div></td></tr>';
        }
        $s .= '</tbody></table>';
    }
    g('Demandes', $s, '');
}
function vApercus(bool $post): never
{
    if ($post) {
        $code = champ('code', 5);
        $nom = (string) valeur('SELECT nom FROM apercus WHERE code=?', [$code]);
        if (champ('faire') === 'rouvrir') {
            regler('refus', array_values(array_diff((array) reglage('refus', []), [$code])));
            noter("Aperçus de nouveau permis pour la commune $code");
        } elseif (champ('faire') === 'refuser' && $nom === '') {
            if (preg_match('/^\d[\dAB]\d{3}$/D', $code)) {
                regler('refus', array_values(array_unique([...(array) reglage('refus', []), $code])));
                noter("La commune $code ne sera plus proposée");
            } else {
                dire('Un code de commune a cinq signes, par exemple 57425.');
            }
        } elseif ($nom !== '') {
            effacerApercu($code);
            if (champ('faire') === 'refuser') {
                regler('refus', array_values(array_unique([...(array) reglage('refus', []), $code])));
                noter("Aperçu $nom effacé, et la commune ne sera plus proposée");
            } else {
                noter("Aperçu $nom effacé");
            }
        }
        aller('gestion/apercus');
    }
    $l = lignes('SELECT * FROM apercus ORDER BY vues DESC, vu DESC');
    $s =
        '<p class="chapo">' .
        count($l) .
        ' aperçu' .
        (count($l) > 1 ? 's' : '') .
        ' en ce moment, ' .
        APERCUS_MAX .
        ' au plus. Un aperçu que personne ne regarde pendant ' .
        APERCUS_JOURS .
        ' jours s\'efface tout seul.</p>';
    if ($l) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Commune</th><th scope="col">Fabriqué le</th><th scope="col">Regardé le</th><th scope="col">Visites de l\'accueil</th><th scope="col">Actions</th></tr></thead><tbody>';
        foreach ($l as $x) {
            $b = fn(string $faire, string $t) => '<form method="post" action="' .
                chemin('gestion/apercus') .
                '" class="simple">' .
                champJeton() .
                '<input type="hidden" name="code" value="' .
                h($x['code']) .
                '"><button name="faire" value="' .
                $faire .
                '" class="petit second">' .
                $t .
                '<span class="cache"> : ' .
                h($x['nom']) .
                '</span></button></form>';
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin($x['slug'] . '/') .
                '">' .
                h($x['nom']) .
                '</a><br><span class="note">' .
                h($x['code']) .
                '</span></th><td>' .
                h(dateFr(date('Y-m-d', (int) $x['cree']), false)) .
                '</td><td>' .
                h(dateFr(date('Y-m-d', (int) $x['vu']), false)) .
                '</td><td>' .
                (int) $x['vues'] .
                '</td><td><div class="actions">' .
                $b('effacer', 'Effacer') .
                $b('refuser', 'Effacer et ne plus proposer') .
                '</div></td></tr>';
        }
        $s .= '</tbody></table>';
    }
    $s .=
        '<h2>Communes qui ne veulent pas d\'aperçu</h2><p class="note">Une mairie peut demander que sa commune ne soit plus proposée.</p><form method="post" action="' .
        chemin('gestion/apercus') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="code">Code Insee de la commune</label><input id="code" name="code" required maxlength="5" pattern="[0-9][0-9AB][0-9]{3}"></p><p><button name="faire" value="refuser">Ne plus proposer cette commune</button></p></form>';
    if ($r = (array) reglage('refus', [])) {
        $s .= '<ul>';
        foreach ($r as $code) {
            $s .=
                '<li>' .
                h($code) .
                ' <form method="post" action="' .
                chemin('gestion/apercus') .
                '" class="simple">' .
                champJeton() .
                '<input type="hidden" name="code" value="' .
                h($code) .
                '"><button name="faire" value="rouvrir" class="petit second">Permettre de nouveau<span class="cache"> : ' .
                h($code) .
                '</span></button></form></li>';
        }
        $s .= '</ul>';
    }
    g('Aperçus', $s, 'apercus');
}
function vReglages(bool $post): never
{
    if ($post && champ('faire') === 'texte') {
        regler('texte_tester', champ('texte', 1500));
        noter('Texte de la page « Tester » modifié');
        dire('Le texte est enregistré.');
        aller('gestion/reglages');
    }
    if ($post && champ('faire') === 'mentions') {
        regler('vitrine_editeur', champ('editeur', 600));
        regler('vitrine_hebergeur', champ('hebergeur', 600));
        noter('Mentions légales de la vitrine modifiées');
        dire('Les mentions légales sont enregistrées.');
        aller('gestion/reglages');
    }
    $s =
        '<h2>Mentions légales</h2><form method="post" action="' .
        chemin('gestion/reglages') .
        '" class="etroit">' .
        champJeton() .
        '<p class="note">La loi les demande dès que le site est public. Elles s\'affichent sur la page « Mentions légales », en lien au pied de chaque page.</p><p><label for="editeur">Qui tient ce site</label><textarea id="editeur" name="editeur" rows="3" maxlength="600" placeholder="Nom du responsable, adresse ou moyen de le joindre">' .
        h((string) reglage('vitrine_editeur', '')) .
        '</textarea></p><p><label for="hebergeur">Qui l\'héberge</label><textarea id="hebergeur" name="hebergeur" rows="3" maxlength="600" placeholder="Nom, adresse et téléphone de l\'hébergeur">' .
        h((string) reglage('vitrine_hebergeur', '')) .
        '</textarea></p><p><button name="faire" value="mentions">Enregistrer</button></p></form><h2>La page « Tester pour ma commune »</h2><form method="post" action="' .
        chemin('gestion/reglages') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="texte">Le texte à gauche du formulaire</label><textarea id="texte" name="texte" rows="6" maxlength="1500">' .
        h((string) reglage('texte_tester', '')) .
        '</textarea><small>Laissez vide pour garder le texte d\'origine. Une ligne vide sépare deux paragraphes.</small></p><p><button name="faire" value="texte">Enregistrer</button></p></form>';
    g(
        'Réglages',
        $s . courrielsDuSite($post, 'gestion/reglages') . lienSauvegarde() . majBloc($post, 'gestion/reglages'),
        'reglages',
    );
}
