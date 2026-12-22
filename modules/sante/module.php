<?php
declare(strict_types=1);
// Module « Se soigner » : la feuille de santé de la commune, telle que la dessine L'atlas des soins, l'autre logiciel libre
// du collectif Irréductix. Médecins, pharmacies, infirmiers, urgences : la mairie n'a rien à saisir, la liste se refait chaque mois.
// Le site recopie lui-même la feuille de l'Atlas (ses pages, ses scripts, ses données) et la montre dans un cadre isolé :
// le navigateur du visiteur ne se connecte à aucun autre site, et le code de l'Atlas ne peut rien lire du site de la commune.

/**
 * Adresse de L'atlas des soins.
 * Pour les essais seulement, et seulement sur le serveur d'essai de PHP, KOMUNAE_ATLAS désigne une copie locale de l'Atlas.
 */
define(
    'ATLAS',
    PHP_SAPI === 'cli-server' && getenv('KOMUNAE_ATLAS')
        ? rtrim((string) getenv('KOMUNAE_ATLAS'), '/') . '/'
        : 'https://atlas-des-soins.irreductix.fr/',
);

/**
 * Ce que le site accepte de recopier de l'Atlas : la feuille et le module, leurs scripts, leur style, leurs polices, leurs données.
 * Toute autre adresse est refusée.
 */
const ATLAS_PERMIS = '~^(?:(?:feuille|module)\.html|(?:outils|fiche|qr|logo|composer|commun|feuille|module)\.js|style\.css|favicon\.svg|irreductix-logo-(?:clair|sombre)-transparent\.svg|polices/[a-z0-9-]+\.woff2|donnees/(?:france|maternites)\.json|donnees/communes/[0-9a-z]{1,3}\.json|donnees/(?:cabinets/[a-z-]+|departements)/[0-9AB]{2,3}\.json)$~D';

/** Combien de temps une copie est gardée avant d'être redemandée à l'Atlas, selon sa sorte, en secondes. */
const ATLAS_DUREES = [
    'html' => 86400,
    'js' => 86400,
    'css' => 86400,
    'json' => 3 * 86400,
    'woff2' => 30 * 86400,
    'svg' => 30 * 86400,
];

/** Les rubriques que l'Atlas sait composer, dans son ordre : clé => [nom, montrée d'office]. À tenir en phase avec lui. */
const RUBRIQUES_SANTE = [
    'generaliste' => ['Médecins généralistes', true],
    'garde' => ['Maison médicale de garde', true],
    'sante' => ['Centres et maisons de santé', true],
    'pharmacie' => ['Pharmacies', true],
    'infirmier' => ['Infirmiers et infirmières', true],
    'dentiste' => ['Dentistes', true],
    'kine' => ['Kinésithérapeutes', true],
    'sage-femme' => ['Sages-femmes', true],
    'labo' => ['Laboratoires d\'analyses', true],
    'urgences' => ['Urgences', true],
    'maternite' => ['Maternités', true],
    'pediatre' => ['Pédiatres', false],
    'gynecologue' => ['Gynécologues', false],
    'ophtalmologue' => ['Ophtalmologues', false],
    'orthophoniste' => ['Orthophonistes', false],
    'podologue' => ['Pédicures-podologues', false],
    'cmp' => ['Centres médico-psychologiques', false],
    'aide-domicile' => ['Aide à domicile', false],
    'soins-domicile' => ['Soins infirmiers à domicile', false],
    'ehpad' => ['EHPAD', false],
    'ambulance' => ['Ambulances', false],
];

/** Les rubriques choisies par la mairie, dans l'ordre de l'Atlas. Sans choix : celles qu'il montre d'office. */
function santeRubriques(): array
{
    $base = array_keys(array_filter(RUBRIQUES_SANTE, fn($r) => $r[1]));
    $choix = reglage('sante', [])['rubriques'] ?? null;
    if (!is_array($choix)) {
        return $base;
    }
    return array_values(array_filter(array_keys(RUBRIQUES_SANTE), fn($k) => in_array($k, $choix, true))) ?: $base;
}

/**
 * La commune telle que l'Atlas la lit à la fin de ses adresses : « #57000/Metz », suivi des rubriques si elles
 * diffèrent de celles qu'il montre d'office. Rend '' quand le code postal de la commune n'est pas connu.
 */
function santeAncre(): string
{
    $cp = (string) reglage('cp');
    if (!preg_match('/^\d{5}$/D', $cp)) {
        return '';
    }
    $base = array_keys(array_filter(RUBRIQUES_SANTE, fn($r) => $r[1]));
    $choix = santeRubriques();
    return "#$cp/" . rawurlencode((string) reglage('nom')) . ($choix === $base ? '' : '/' . implode(',', $choix));
}

/* ---------- La copie de l'Atlas, gardée par le site ---------- */

/**
 * Un fichier de l'Atlas : sa copie si elle est assez récente, sinon il est redemandé. Si l'Atlas ne répond pas,
 * la vieille copie sert encore. Rend null quand il n'y a ni réponse ni copie.
 * Les copies sont rangées dans donnees/atlas, pour toutes les communes d'une même installation ; ce dossier peut être vidé.
 */
function atlasLire(string $chemin): ?string
{
    if (!preg_match(ATLAS_PERMIS, $chemin)) {
        return null;
    }
    $dossier = DEPOT . '/atlas';
    if (!is_dir($dossier)) {
        @mkdir($dossier, 0750);
    }
    $copie = "$dossier/" . sha1(ATLAS . $chemin) . '.' . pathinfo($chemin, PATHINFO_EXTENSION);
    $age = is_file($copie) ? time() - (int) filemtime($copie) : null;
    if ($age !== null && $age < ATLAS_DUREES[pathinfo($chemin, PATHINFO_EXTENSION)]) {
        return (string) file_get_contents($copie);
    }
    if ($age !== null) {
        // la copie a fait son temps : elle sert encore un quart d'heure, et la neuve se télécharge après avoir répondu au visiteur
        @touch($copie, time() - ATLAS_DUREES[pathinfo($chemin, PATHINFO_EXTENSION)] + 900);
        apresLaReponse("atlas:$chemin", fn() => atlasTelecharger($chemin, $copie));
        return (string) file_get_contents($copie);
    }
    return atlasTelecharger($chemin, $copie); // la toute première fois, il faut bien attendre
}

/** Télécharge un fichier de l'Atlas et le range à la place de sa copie. Rend son contenu, ou null si l'Atlas ne répond pas. */
function atlasTelecharger(string $chemin, string $copie): ?string
{
    $c = curl_init(ATLAS . $chemin);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'Komunae/' . VERSION,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXFILESIZE => 6 * 1048576,
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($c, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $corps = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    if ($code === 200 && is_string($corps) && $corps !== '' && strlen($corps) <= 6 * 1048576) {
        $attente = $copie . '.' . bin2hex(random_bytes(4)); // écrite à côté puis renommée : personne ne lit un fichier à moitié fait
        if (@file_put_contents($attente, $corps) !== false && !@rename($attente, $copie)) {
            @unlink($attente);
        }
        atlasMenage(dirname($copie));
        return $corps;
    }
    return null;
}

/** Le dossier des copies ne grossit pas sans fin : au-delà de 600 fichiers, les cent plus anciens partent. */
function atlasMenage(string $dossier): void
{
    $f = glob("$dossier/*") ?: [];
    if (count($f) <= 600) {
        return;
    }
    usort($f, fn($a, $b) => filemtime($a) <=> filemtime($b));
    foreach (array_slice($f, 0, 100) as $x) {
        @unlink($x);
    }
}

/**
 * Sert une page ou un fichier de l'Atlas depuis le site de la commune, à l'adresse /atlas/…
 * Une page de l'Atlas ne s'affiche que dans un cadre isolé (« sandbox ») : ses scripts tournent, mais ne voient ni les
 * biscuits ni les pages du site. KOMUNÆ y glisse un petit script (atlas-hote.js, dans ce dossier) qui annonce la hauteur de la page.
 */
function atlasServir(string $chemin): never
{
    if (!preg_match(ATLAS_PERMIS, $chemin)) {
        introuvable();
    }
    $sorte = pathinfo($chemin, PATHINFO_EXTENSION);
    $neuf = !is_file(DEPOT . '/atlas/' . sha1(ATLAS . $chemin) . ".$sorte");
    if ($neuf) {
        // seul un fichier pas encore copié coûte une demande à l'Atlas : c'est cela qu'on limite, par visiteur et en tout
        if (tropDEssais('atlas', 240, 3600) || tropDEssais('atlas', 3000, 3600, 'tous')) {
            http_response_code(429);
            exit('Trop de demandes. Réessayez dans un moment.');
        }
        noterEssai('atlas');
        noterEssai('atlas', 'tous');
    }
    $corps = atlasLire($chemin);
    if ($corps === null) {
        http_response_code(502);
        exit('L\'atlas des soins ne répond pas pour le moment.');
    }
    header(
        'Content-Type: ' .
            [
                'html' => 'text/html; charset=utf-8',
                'js' => 'application/javascript; charset=utf-8',
                'css' => 'text/css; charset=utf-8',
                'json' => 'application/json; charset=utf-8',
                'woff2' => 'font/woff2',
                'svg' => 'image/svg+xml',
            ][$sorte],
    );
    header('X-Content-Type-Options: nosniff');
    header('Access-Control-Allow-Origin: *'); // le cadre isolé n'a pas d'origine : il lit ces fichiers publics comme un étranger
    header('Cache-Control: public, max-age=3600');
    $isole = 'sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals';
    if ($sorte === 'svg') {
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; $isole");
    }
    if ($sorte === 'html') {
        $ici = origine() ?: "'self'"; // dans un cadre isolé, « 'self' » ne suffit pas toujours : l'adresse du site est écrite en clair
        header(
            "Content-Security-Policy: default-src 'self' $ici; img-src 'self' $ici data:; style-src 'self' $ici 'unsafe-inline'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; $isole",
        );
        header('X-Robots-Tag: noindex');
        // la page arrive avec ses propres consignes de sécurité et ses liens d'application : les nôtres les remplacent
        $corps = preg_replace(
            '~<meta http-equiv="Content-Security-Policy"[^>]*>|<link rel="(?:manifest|apple-touch-icon|canonical)"[^>]*>~i',
            '',
            $corps,
        );
        $glisse =
            '<link rel="stylesheet" href="' .
            fichierModule('sante', 'atlas-lecture.css') .
            '"><script src="' .
            fichierModule('sante', 'atlas-hote.js') .
            '" data-atlas="' .
            h(ATLAS) .
            '"></script>';
        $corps = preg_replace('~<script\b~i', $glisse . '<script', $corps, 1, $n);
        if (!$n) {
            $corps .= $glisse;
        }
    }
    header('Content-Length: ' . strlen($corps));
    exit($corps);
}

/* ---------- Dans les pages du site ---------- */

/**
 * La feuille de santé de la commune, telle qu'elle se pose dans une page : la page « Se soigner », ou n'importe quelle page
 * où la mairie a écrit [se-soigner] seul sur une ligne. Rend '' quand le code postal de la commune manque.
 * Si l'Atlas n'a jamais pu être copié, un simple lien y mène : le site ne connecte jamais le visiteur ailleurs sans son geste.
 */
function moduleSante(): string
{
    $ancre = santeAncre();
    if ($ancre === '') {
        return '';
    }
    if (!empty($GLOBALS['komunae_esquisse'])) {
        // l'aperçu de l'éditeur montre un encadré à la place
        return '<p class="module-attente">Ici s\'affichera la feuille de santé de la commune, tenue par L\'atlas des soins.</p>';
    }
    $ou = a((string) reglage('nom'));
    if (atlasLire('feuille.html') === null) {
        return '<p class="porte-atlas">La liste des soignants ne peut pas s\'afficher pour le moment. <a href="' .
            h(ATLAS . 'feuille.html' . $ancre) .
            '" rel="noopener">La consulter sur L\'atlas des soins</a></p>';
    }
    return '<iframe class="module-atlas" sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals" src="' .
        chemin('atlas/feuille.html?lecture') .
        h($ancre) .
        '" title="' .
        h("La feuille de santé : se soigner $ou") .
        '" loading="lazy"></iframe><p class="gestes"><button type="button" class="btn creux" data-imprimer-atlas hidden>Imprimer la feuille</button></p>';
}

/** La page des habitants. */
function sante(): never
{
    $feuille = moduleSante();
    if ($feuille === '') {
        introuvable();
    }
    $ou = a((string) reglage('nom'));
    partager("Médecins, pharmacies, infirmiers, urgences : les soignants $ou et aux environs, avec leur téléphone.");
    page(
        "Se soigner $ou",
        '<div class="large sante"><p class="chapo">Médecins, pharmacies, infirmiers, dentistes, urgences : ceux de la commune, et ceux des communes voisines quand il n\'y en a pas ici, avec leur téléphone et la distance.</p>' .
            $feuille .
            '<p class="note">Feuille mise à jour chaque mois par <a href="' .
            h(ATLAS) .
            '" rel="noopener">L\'atlas des soins</a>, d\'après le répertoire des établissements (FINESS) et l\'annuaire santé de l\'Assurance maladie, sans choix ni recommandation. Elle ne dit ni les horaires, ni les gardes, ni qui prend de nouveaux patients : appelez avant de vous déplacer. En cas d\'urgence, composez le 15.</p></div>',
        '',
        'Se soigner',
    );
}

/** L'écran de la mairie : ce que la feuille montre, où la poser, et l'atelier pour l'imprimer avec son logo. */
function gSante(bool $post): never
{
    $e = [];
    $choix = santeRubriques();
    if ($post) {
        $choix = array_values(array_filter(array_keys(RUBRIQUES_SANTE), fn($k) => champ("r_$k") === '1'));
        if (!$choix) {
            $e[] = 'Gardez au moins une rubrique.';
            http_response_code(422);
        } else {
            regler('sante', ['rubriques' => $choix]);
            dire('La page « Se soigner » est à jour.');
            aller('gestion/sante');
        }
    }
    $ancre = santeAncre();
    if ($ancre === '') {
        g(
            'Se soigner',
            '<p>Le code postal de la commune manque : la feuille ne peut pas être demandée à L\'atlas des soins. Complétez l\'adresse de la mairie dans les <a href="' .
                chemin('gestion/reglages') .
                '">réglages</a>.</p>',
            'modules',
        );
    }
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('sante') .
        '">Voir la page des habitants</a></p><h2 class="large">Ce que montre la feuille</h2><form method="post" action="' .
        chemin('gestion/sante') .
        '">' .
        champJeton() .
        '<fieldset class="coches-sante"><legend class="cache">Rubriques</legend>';
    foreach (RUBRIQUES_SANTE as $k => [$nom]) {
        $s .=
            "<label class=\"choix\"><input type=\"checkbox\" name=\"r_$k\" value=\"1\"" .
            (in_array($k, $choix, true) ? ' checked' : '') .
            "> $nom</label>";
    }
    $s .=
        '</fieldset><p><button>Enregistrer</button></p></form>' .
        '<h2>La poser ailleurs</h2><p>Dans n\'importe quelle page du site, écrivez <code>[se-soigner]</code> seul sur une ligne, ou cliquez sur le bouton « Soignants » de l\'éditeur : la feuille s\'affiche à cet endroit. Elle se met à jour toute seule, chaque mois.</p>' .
        '<h2>D\'où vient la feuille</h2><p>De <a href="' .
        h(ATLAS) .
        '">L\'atlas des soins</a>, autre logiciel libre du collectif Irréductix. Il la refait chaque mois à partir du répertoire des établissements (FINESS) et de l\'annuaire santé de l\'Assurance maladie. Votre site en garde une copie et la montre lui-même : le navigateur de vos visiteurs ne se connecte à aucun autre site. Si une ligne est fausse, c\'est à la source qu\'elle se corrige.</p>' .
        '<h2 class="toute">L\'atelier : la feuille avec votre logo</h2><p class="note">Pour l\'afficher en mairie, la glisser dans le bulletin ou la remettre à un nouvel habitant : ajoutez le logo de la mairie et un mot à vous, retirez les lignes que vous savez fausses, puis imprimez. Cet atelier est celui de l\'Atlas, affiché ici.</p><iframe class="module-atlas feuille-atlas" src="' .
        h(ATLAS . 'feuille.html' . $ancre) .
        '" title="L\'atelier de la feuille de santé ' .
        h(de((string) reglage('nom'))) .
        '" loading="lazy" referrerpolicy="no-referrer"></iframe><p><a href="' .
        h(ATLAS . 'feuille.html' . $ancre) .
        '">L\'ouvrir en grand, dans un nouvel écran</a></p>';
    $GLOBALS['komunae_cadre'] = rtrim(ATLAS, '/'); // cet écran, réservé à la mairie, affiche l'atelier de l'Atlas lui-même
    g('Se soigner', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Se soigner',
    'resume' =>
        'Médecins, pharmacies, infirmiers, urgences : la liste de la commune et de ses voisines, tenue à jour chaque mois par L\'atlas des soins, autre logiciel libre du collectif Irréductix. Rien à saisir.',
    'pictogramme' => 'M9 2h6v7h7v6h-7v7H9v-7H2V9h7z',
    'pages' => [
        'sante' => ['Se soigner', pageSeule('sante')],
        // la copie de L'atlas des soins, servie par le site lui-même
        'atlas' => [null, fn(array $suite, bool $post) => $post ? null : atlasServir(implode('/', $suite))],
    ],
    'gestion' => fn(?int $id, string $suite, bool $post) => gSante($post),
    'recherche' => fn(callable $va, string $q) => $va(
        'medecin docteur generaliste pharmacie infirmier infirmiere dentiste kine urgences maternite sante soigner',
    )
        ? [
            [
                'sante',
                'Se soigner ' . a((string) reglage('nom')),
                'Médecins, pharmacies, infirmiers, urgences : ceux de la commune et des environs.',
                'Santé',
            ],
        ]
        : [],
    'emplacements' => [
        'mentions' => fn() => '<p>La page « Se soigner » montre la feuille de santé tenue par L\'atlas des soins (atlas-des-soins.irreductix.fr), site du collectif Irréductix. Ce site-ci en garde une copie et l\'affiche lui-même : votre navigateur ne se connecte à aucun autre site.</p>',
    ],
    // [se-soigner], seul sur sa ligne dans un texte : la feuille s'affiche à cet endroit de la page
    'marqueurs' => ['se-soigner' => 'moduleSante'],
    'editeur' => [['Soignants', "\n\n[se-soigner]\n\n"]],
    'd_office' => true, // la mairie n'a rien à saisir, et peut l'éteindre
];
