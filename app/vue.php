<?php
declare(strict_types=1);
// Gabarits communs aux pages publiques.

/**
 * Vrai quand la page est demandée par l'aperçu de l'onglet Apparence : la mairie, connectée, regarde son site
 * dans un cadre de son espace (adresse terminée par « ?cadre=1 »). Pour tout autre visiteur, cette adresse ne change rien.
 */
function vueDepuisApparence(): bool
{
    static $oui = null;
    return $oui ??= isset($_GET['cadre']) && installe() && compte() !== null;
}

/**
 * Dans l'aperçu d'Apparence, les couleurs et l'ambiance à l'essai suivent l'adresse de la page (c, d, a) jusqu'à la feuille
 * des couleurs. Rend la fin d'adresse à lui ajouter, ou rien. Seules deux couleurs et une ambiance connue passent.
 */
function couleursALEssai(): string
{
    [$c, $d, $a] = array_map(fn($k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '', ['c', 'd', 'a']);
    return vueDepuisApparence() &&
        preg_match('/^[0-9a-f]{6}$/iD', $c) &&
        preg_match('/^[0-9a-f]{6}$/iD', $d) &&
        isset(AMBIANCES[$a])
        ? "&amp;c=$c&amp;d=$d&amp;a=$a"
        : '';
}

function entetes(): void
{
    header_remove('X-Powered-By'); // la version de PHP ne regarde personne
    header('Content-Type: text/html; charset=utf-8');
    // $GLOBALS['komunae_cadre'] : le seul autre site qu'une page a le droit d'afficher en son sein (L'atlas des soins, page « Se soigner »)
    $cadre = $GLOBALS['komunae_cadre'] ?? '';
    header(
        "Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; frame-ancestors " .
            (vueDepuisApparence() ? "'self'" : "'none'") . // aucun autre site ne peut afficher celui-ci dans un cadre ; l'espace mairie, lui, le peut pour son aperçu
            "; form-action 'self'" .
            ($cadre !== '' ? "; frame-src $cadre" : ''),
    );
    header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (enHttps() && reglage('https')) {
        header('Strict-Transport-Security: max-age=15552000');
    } // six mois : le navigateur ne revient plus en adresse non sécurisée
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}
/** À augmenter quand un fichier de police change, ici et dans les trois feuilles de style (« ?v= »). */
const VERSION_POLICES = '1';

/** Adresse d'un fichier du dossier assets : elle change avec lui, le visiteur a toujours le dernier. */
function actif(string $f): string
{
    return fixe("assets/$f") . '?v=' . VERSION . '-' . @filemtime(RACINE . "/assets/$f");
}
/** Le résumé de la page en cours, pour les moteurs de recherche et pour l'aperçu qui s'affiche quand on partage son adresse. */
function partager(string $resume): void
{
    $GLOBALS['komunae_partage'] = $resume;
}
function tete(string $titre, string $feuilles = 'style', ?string $image = null): string
{
    $maq =
        reglage('maquette') || reglage('apercu') || !enLigne()
            ? '<meta name="robots" content="noindex, nofollow">'
            : '';
    $ico = reglage('blason')
        ? '<link rel="icon" href="' . adresseImage(reglage('blason'), 96) . '">'
        : '<link rel="icon" href="' . actif('favicon.svg') . '">';
    $og = '';
    if ($feuilles === 'style' && $maq === '' && installe()) {
        $d =
            $GLOBALS['komunae_partage'] ??
            (reglage('type')
                ? ''
                : 'Mairie ' . de((string) reglage('nom')) . ' : horaires, actualités, conseil municipal et démarches.');
        $b = adressePublique();
        $image ??= reglage('photo');
        $og =
            ($d !== ''
                ? '<meta name="description" content="' .
                    h($d) .
                    '"><meta property="og:description" content="' .
                    h($d) .
                    '">'
                : '') .
            '<meta property="og:title" content="' .
            h($titre) .
            '"><meta property="og:type" content="website"><meta property="og:site_name" content="' .
            h(reglage('nom')) .
            '">' .
            ($b !== '' && ($chemin = cheminImage($image)) && is_file($chemin)
                ? '<meta property="og:image" content="' .
                    h("$b/image/$image") .
                    '"><meta name="twitter:card" content="summary_large_image">'
                : '') .
            ($b !== '' && !reglage('type')
                ? '<link rel="alternate" type="application/atom+xml" title="Actualités" href="' .
                    h("$b/actualites.xml") .
                    '">'
                : '');
    }
    // la police des textes est demandée tout de suite, sans attendre que la feuille de style la réclame : le texte s'affiche plus tôt dans sa forme définitive
    $police =
        '<link rel="preload" as="font" type="font/woff2" crossorigin href="' .
        fixe('assets/mona-sans.woff2') .
        '?v=' .
        VERSION_POLICES .
        '">';
    if ($og !== '' && !reglage('type') && in_array($GLOBALS['komunae_voie'][0] ?? null, ['', 'mairie'], true)) {
        $og .= ficheMairie();
    }
    $public = $feuilles === 'style' && installe();
    $plus =
        $public && ($css = (string) reglage('css_plus', '')) !== '' && !reglage('apercu')
            ? '<link rel="stylesheet" href="' . chemin('perso.css') . '?v=' . substr(md5($css), 0, 8) . '">'
            : '';
    return '<!doctype html><html lang="fr"' .
        ($public && reglage('taille') === 'grande' ? ' class="x-grand"' : '') .
        '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' .
        h($titre) .
        "</title>$maq$og$ico$police" .
        '<link rel="stylesheet" href="' .
        actif("$feuilles.css") .
        '"><link rel="stylesheet" href="' .
        chemin('couleurs.css') .
        '?v=' .
        substr(md5(VERSION . json_encode(couleursDuSite())), 0, 8) .
        couleursALEssai() .
        '">' .
        ($public || $feuilles === 'gestion' ? lienExtensions($feuilles === 'gestion') : '') . // les feuilles du thème et des modules allumés
        $plus .
        '<script src="' .
        actif('tot.js') .
        '"></script></head>';
}

/**
 * La fiche de la mairie telle que les moteurs de recherche la lisent (schema.org) : nom, adresse, téléphone, horaires.
 * Avec elle, les horaires peuvent s'afficher directement dans les résultats, sans que l'habitant ouvre le site.
 * Le courriel n'y figure pas : il serait ramassé par les robots. La position non plus : c'est le centre de la commune, pas la mairie.
 */
function ficheMairie(): string
{
    $b = adressePublique();
    if ($b === '') {
        return '';
    }
    $nom = (string) reglage('nom');
    $f = [
        '@context' => 'https://schema.org',
        '@type' => 'GovernmentOffice',
        'name' => 'Mairie ' . de($nom),
        'url' => "$b/",
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => (string) reglage('adresse'),
            'postalCode' => (string) reglage('cp'),
            'addressLocality' => $nom,
            'addressCountry' => 'FR',
        ],
    ];
    $tel = preg_replace('/\D/', '', (string) reglage('telephone'));
    if (preg_match('/^0[1-9]\d{8}$/D', $tel)) {
        $f['telephone'] = '+33' . substr($tel, 1);
    }
    if (($chemin = cheminImage($bl = reglage('blason'))) && is_file($chemin)) {
        $f['logo'] = "$b/image/$bl";
    }
    $jours = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    foreach ((array) reglage('horaires', []) as $i => $plages) {
        foreach ((array) $plages as $p) {
            if (isset($jours[$i], $p[0], $p[1])) {
                $f['openingHoursSpecification'][] = [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => 'https://schema.org/' . $jours[$i],
                    'opens' => $p[0],
                    'closes' => $p[1],
                ];
            }
        }
    }
    // JSON_HEX_TAG : aucun « < » ne peut refermer la balise, même venu d'un réglage
    return '<script type="application/ld+json">' .
        json_encode($f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) .
        '</script>';
}

function page(string $titre, string $corps, string $actif = '', string $fil = '', ?string $image = null): never
{
    ob_start(); // rien ne part avant la fin : un biscuit peut encore être posé pendant que la page se fabrique
    $mot = motEnAttente();
    entetes();
    $nom = reglage('nom');
    $menu = ['actualites' => 'Actualités', 'mairie' => 'Mairie', 'conseil' => 'Conseil municipal'];
    if ($sl = salles()) {
        $menu['salles'] = count($sl) > 1 ? 'Salles à louer' : $sl[0]['nom'];
    }
    $menu['vie-pratique'] = 'Vie pratique';
    if (valeur("SELECT 1 FROM pages WHERE rubrique='village' AND brouillon=0")) {
        $menu['village'] = 'Le village';
    }
    $menu['recherche'] = 'Rechercher';
    $rang = array_flip((array) reglage('menu', [])); // l'ordre choisi par la mairie, et ce qu'elle a retiré du menu : la page reste, seul son lien s'en va
    uksort($menu, fn($a, $b) => ($rang[$a] ?? 99) <=> ($rang[$b] ?? 99));
    $menu = array_diff_key($menu, array_flip((array) reglage('menu_cache', [])));
    $nav = '';
    foreach ($menu as $l => $t) {
        $nav .=
            '<li><a href="' .
            chemin($l) .
            '"' .
            ($actif === $l ? ' aria-current="page"' : '') .
            '>' .
            h($t) .
            '</a></li>';
    }
    $bl = reglage('blason')
        ? '<img src="' . adresseImage(reglage('blason'), 96) . '" alt="" width="48" height="54">'
        : '';
    $apercu = (bool) reglage('apercu');
    echo tete(
        $apercu
            ? ($titre === ''
                ? 'Aperçu du site ' . de($nom)
                : "$titre, aperçu du site " . de($nom))
            : ($titre === ''
                ? "$nom, site officiel de la commune"
                : "$titre, " . a($nom)),
        'style',
        $image,
    );
    echo '<body class="t-' .
        theme() .
        finitions() .
        ($apercu ? ' est-apercu' : '') .
        '"><a class="saut" href="#contenu">Aller au contenu</a>' .
        (boutonConfort()
            ? '<a class="saut" href="#confort-bouton" data-confort-lien hidden>Réglages d\'accessibilité</a>'
            : '') . // montré par site.js, avec le bouton
        ($apercu ? bandeauApercu() : '');
    if (reglage('maquette')) {
        echo '<p class="maquette">Maquette d\'essai sur un poste local. Ce n\'est pas le site officiel de la commune. Les titres commençant par « Exemple » sont inventés.</p>';
    }
    if (!enLigne()) {
        echo '<p class="maquette">Ce site n\'est pas encore ouvert : la mairie est seule à le voir. <a href="' .
            chemin('gestion') .
            '">Relire et ouvrir</a></p>';
    }
    foreach (
        lignes(
            "SELECT * FROM articles WHERE type='alerte' AND publie=1 AND " .
                paru() .
                ' AND (fin IS NULL OR fin>=?) ORDER BY id DESC',
            [aujourdhui()],
        )
        as $al
    ) {
        echo '<div class="alerte" role="region" aria-label="Alerte"><div class="large"><strong>' .
            h($al['titre']) .
            '</strong> <span>' .
            h(extrait($al['texte'], 220)) .
            '</span></div></div>';
    }
    echo emplacement('haut'); // ce qu'un module pose au-dessus de l'en-tête : l'air et l'eau du jour, par exemple
    echo '<header class="tete"><div class="large"><a class="marque" href="' .
        chemin() .
        '">' .
        $bl .
        '<span>' .
        h($nom) .
        (($devise = (string) reglage('devise', '')) !== '' ? '<small>' . h($devise) . '</small>' : '') .
        '</span><span class="cache">, accueil</span></a>' . // dit aux lecteurs d'écran où mène ce lien, sans cacher le nom affiché
        '<button class="bouton-menu" type="button" aria-expanded="false" aria-controls="menu" hidden>Menu</button><nav id="menu" aria-label="Menu principal"><ul>' .
        $nav .
        '</ul></nav>' .
        (($entete = themeCourant()['entete']) ? sansCasser('thème ' . theme(), fn() => (string) $entete()) : '') . // ce que le thème ajoute à l'en-tête
        '</div></header>';
    echo '<main id="contenu">';
    $ph = $titre !== '' ? photo($image, '', '', 'moitie', true) : '';
    if ($titre !== '') {
        echo '<div class="titre-page' .
            ($ph ? ' avec-image' : '') .
            '"><div class="large"><p class="bandeau"><span class="miettes"><a href="' .
            chemin() .
            '">Accueil</a>' .
            ($fil ? " / $fil" : '') .
            '</span><i></i><span class="ici-mairie">' .
            h(etatMairie()) .
            '</span></p><div class="intitule"><h1>' .
            h($titre) .
            '</h1></div>' .
            ($ph ? '<span class="vue">' . $ph . '</span>' : '') .
            '</div></div>';
    }
    if ($mot !== null) {
        echo '<div class="large"><p class="succes" role="status">' . h($mot) . '</p></div>';
    }
    echo $corps .
        '</main>' .
        pied() .
        confort() .
        '<script src="' .
        actif('site.js') .
        '" defer></script></body></html>';
    finirLaReponse(); // la page est partie : ce qui suit ne fait attendre personne
    try {
        compterVisite();
    } catch (Throwable $e) {
        error_log((string) $e);
        try {
            bd()->exec('ROLLBACK');
        } catch (Throwable) {
        }
    } // le compteur ne doit jamais empêcher une page de s'afficher
    exit();
}

/** Ce qui se fera une fois la page envoyée au visiteur : relever des données publiques, par exemple. Une seule fois par clé. */
function apresLaReponse(string $cle, callable $f): void
{
    $GLOBALS['komunae_apres'][$cle] = $f;
}

/** Envoie la page tout de suite, puis fait ce qui a été remis à plus tard. Appelé à la fin de chaque page, et à la fin de toute demande. */
function finirLaReponse(): void
{
    $reste = $GLOBALS['komunae_apres'] ?? [];
    $GLOBALS['komunae_apres'] = [];
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif ($reste) {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }
    if (!$reste) {
        return;
    }
    fermerSession(); // sinon la page suivante de la même personne attendrait la fin de ce travail
    ignore_user_abort(true);
    foreach ($reste as $f) {
        try {
            $f();
        } catch (Throwable $e) {
            error_log((string) $e);
        }
    }
}

/** Les finitions choisies dans Apparence, sous forme de classes : lettres des titres, largeur des pages, en-tête qui reste visible. */
function finitions(): string
{
    $t = reglage('titres');
    return ($t === 'serif' ? ' p-serif' : ($t === 'sans' ? ' p-sans' : '')) .
        (reglage('largeur') === 'resserree' ? ' l-serre' : '') .
        (reglage('entete') === 'suit' ? ' e-suit' : '');
}

/** Vrai si le site montre le bouton d'accessibilité. C'est le cas d'origine ; la mairie peut le retirer dans Apparence. */
function boutonConfort(): bool
{
    return reglage('confort', 'oui') !== 'non';
}

/** Les réglages que le bouton d'accessibilité propose : clé (la classe « c-<clé> » se pose sur la page) => nom affiché. */
const CONFORT = [
    'contraste' => 'Contrastes renforcés',
    'aere' => 'Texte plus aéré',
    'liens' => 'Liens soulignés',
    'calme' => 'Animations arrêtées',
];

/**
 * Le bouton d'accessibilité, en bas à droite de chaque page : le visiteur grossit le texte, renforce les contrastes,
 * écarte les lignes, souligne les liens, arrête les animations. Ses choix restent sur son appareil (site.js les garde,
 * tot.js les applique avant le premier affichage). Sans JavaScript, le bouton ne s'affiche pas : il ne pourrait rien faire.
 */
function confort(): string
{
    if (!boutonConfort()) {
        return '';
    }
    $tailles = '';
    foreach (['Normale', 'Grande', 'Très grande', 'La plus grande'] as $i => $nom) {
        $tailles .=
            '<button type="button" class="taille-' .
            $i .
            '" data-taille="' .
            $i .
            '" aria-pressed="' .
            ($i ? 'false' : 'true') .
            '"><span aria-hidden="true">A</span><span class="cache">' .
            $nom .
            '</span></button>';
    }
    $options = '';
    foreach (CONFORT as $k => $nom) {
        $options .=
            '<li><button type="button" data-option="' . $k . '" aria-pressed="false">' . $nom . '</button></li>';
    }
    return '<div class="confort" data-confort hidden><button class="confort-bouton" id="confort-bouton" type="button" aria-expanded="false" aria-controls="confort-panneau">' .
        '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><circle cx="12" cy="4.6" r="1.8"/><path d="M5 8.2c2.3.8 4.6 1.2 7 1.2s4.7-.4 7-1.2M12 9.4v4.8M8.6 20l3.4-5.8 3.4 5.8"/></svg>' .
        '<span class="cache">Accessibilité : régler l\'affichage</span></button>' .
        '<section class="confort-panneau" id="confort-panneau" aria-labelledby="confort-titre" hidden><h2 id="confort-titre" tabindex="-1">Accessibilité</h2>' .
        '<p class="confort-note">Réglez l\'affichage à votre vue. Vos choix restent sur cet appareil.</p>' .
        '<div role="group" aria-labelledby="confort-taille"><h3 id="confort-taille">Taille du texte</h3><p class="confort-tailles">' .
        $tailles .
        '</p></div><ul class="confort-options">' .
        $options .
        '</ul><p class="confort-pied"><button type="button" data-remise>Tout remettre comme avant</button> <a href="' .
        chemin('accessibilite') .
        '">Accessibilité du site</a></p><p class="cache" role="status" data-confort-dit></p>' .
        '<button type="button" class="confort-fermer" data-fermer>Fermer</button></section></div>';
}
function bandeauApercu(): string
{
    return '<aside class="apercu" aria-label="À propos de cet aperçu"><div class="large">' .
        logo() .
        '<p><strong>Ceci est un aperçu, pas le site officiel de la commune.</strong> <span>Fabriqué avec les données publiques. Les titres « Exemple » sont inventés.</span></p>' .
        '<form class="apercu-theme" method="get"><label for="apercu-theme">Thème</label><select id="apercu-theme" name="theme">' .
        implode(
            '',
            array_map(
                fn($k, $t) => "<option value=\"$k\"" .
                    ($k === theme() ? ' selected' : '') .
                    '>' .
                    h($t['nom']) .
                    '</option>',
                array_keys(themes()),
                themes(),
            ),
        ) .
        '</select><button>Voir</button></form>' .
        '<p class="apercu-gestes"><a class="btn" href="' .
        fixe('tester?commune=' . rawurlencode((string) reglage('code'))) .
        '">Je veux ce site pour ma commune</a> <a class="autre" href="' .
        fixe('') .
        '">Essayer une autre commune</a></p></div></aside>';
}
function etatMairie(): string
{
    $o = ouverture(reglage('horaires') ?: []);
    return 'Mairie ' .
        ($o['ouverte'] ? 'ouverte' : 'fermée') .
        ($o['phrase'] ? ', ' . mb_strtolower(mb_substr($o['phrase'], 0, 1)) . mb_substr($o['phrase'], 1) : '');
}
function pied(): string
{
    $nom = reglage('nom');
    $tel = reglage('telephone');
    $jours = '';
    foreach (reglage('horaires') ?: [] as $i => $p) {
        if ($p) {
            $jours .=
                '<li>' .
                ucfirst(JOURS[$i]) .
                ' <span>' .
                implode(
                    ', ',
                    array_map(fn($x) => str_replace(' ', "\u{a0}", heureFr($x[0]) . ' à ' . heureFr($x[1])), $p),
                ) .
                '</span></li>';
        }
    }
    $e = reglage('epci');
    $modules = '';
    foreach (pagesModules() as $p => $t) {
        $modules .= '<li><a href="' . chemin($p) . '">' . h($t) . '</a></li>';
    }
    $ailleurs = ''; // la commune ailleurs : page Facebook, application d'alertes. Ces liens sortent du site.
    foreach ((array) reglage('suivre', []) as [$t, $u]) {
        $ailleurs .= '<li><a href="' . h($u) . '" rel="noopener">' . h($t) . '</a></li>';
    }
    $ailleurs = $ailleurs !== '' ? '<div><h2>Suivre la commune</h2><ul>' . $ailleurs . '</ul></div>' : '';
    return '<footer><div class="large pied"><div class="pied-mairie"><p class="pied-nom">Mairie ' .
        h(de($nom)) .
        '</p><p>' .
        h(reglage('adresse')) .
        '<br>' .
        h(reglage('cp') . ' ' . $nom) .
        '</p><p>' .
        ($tel ? '<a class="pied-tel" href="tel:' . h(str_replace(' ', '', $tel)) . '">' . h($tel) . '</a><br>' : '') .
        '<a href="' .
        chemin('mairie#ecrire') .
        '">Écrire à la mairie</a></p>' .
        (($mot = (string) reglage('pied_mot', '')) !== '' ? '<p class="pied-mot">' . h($mot) . '</p>' : '') .
        '</div>' .
        ($jours ? '<div><h2>Ouverture</h2><ul class="pied-heures">' . $jours . '</ul></div>' : '') .
        ($e
            ? '<div><h2>Intercommunalité</h2><p>' .
                (reglage('reseau') ? '<a href="' . fixe('') . '">' . h($e['nom']) . '</a>' : h($e['nom'])) .
                '</p></div>'
            : '') .
        $ailleurs .
        '<div><h2>Ce site</h2><ul>' .
        $modules .
        '<li><a href="' .
        chemin('mentions') .
        '">Mentions légales</a></li><li><a href="' .
        chemin('accessibilite') .
        '">Accessibilité : non conforme</a></li><li><a href="' .
        chemin('gestion') .
        '">Espace mairie</a></li></ul></div></div>' .
        collectif() .
        '</footer>';
}
function erreur(int $code, string $titre, string $texte = ''): never
{
    http_response_code($code);
    if (!installe()) {
        entetes();
        echo tete($titre) .
            '<body><main class="seul"><h1>' .
            h($titre) .
            '</h1><p>' .
            h($texte) .
            '</p></main></body></html>';
        exit();
    }
    if (reglage('type') === 'vitrine' && function_exists('vPage')) {
        // le site qui présente le logiciel a son propre habillage : il n'est pas une mairie
        vPage(
            $titre,
            '<section class="large v-texte"><h1>' .
                h($titre) .
                '</h1><p>' .
                h($texte) .
                '</p><p><a class="btn" href="' .
                chemin() .
                '">Revenir à l\'accueil</a></p></section>',
        );
    }
    page(
        $titre,
        '<div class="large notice"><p>' .
            h($texte) .
            '</p><p><a href="' .
            chemin() .
            '">Revenir à l\'accueil</a></p></div>',
    );
}
function introuvable(): never
{
    http_response_code(404);
    page(
        'Vous êtes sorti ' . de(reglage('nom')),
        '<div class="large notice"><p>Cette page n\'existe pas ou n\'existe plus.</p><p><a href="' .
            chemin() .
            '">Faire demi-tour vers l\'accueil</a></p></div>',
    );
}
/** Le logo du logiciel : « sombre » se pose sur un fond foncé, « clair » sur un fond clair. */
function fautes(array $e): string
{
    return $e ? '<div class="faute" role="alert"><p>' . implode('<br>', array_map('h', $e)) . '</p></div>' : '';
}
function collectif(): string
{
    return '<div class="collectif"><div class="large">' .
        logo() .
        '<p>Le logiciel libre des communes</p><a href="https://irreductix.fr/"><img src="' .
        actif('irreductix.svg') .
        '" alt="Irréductix" width="2530" height="646"></a></div></div>';
}
function logo(string $fond = 'sombre'): string
{
    return '<img class="logo" src="' . actif("komunae-$fond.svg") . '" alt="' . NOM . '" width="464" height="68">';
}
function tableHoraires(array $hor): string
{
    $s = '<table class="horaires"><caption class="cache">Horaires d\'ouverture de la mairie</caption><tbody>';
    foreach (JOURS as $i => $j) {
        $s .=
            '<tr' .
            ((int) date('N') - 1 === $i ? ' class="ce-jour"' : '') .
            '><th scope="row">' .
            ucfirst($j) .
            '</th><td>' .
            ($hor[$i]
                ? implode('<br>', array_map(fn($p) => heureFr($p[0]) . ' à ' . heureFr($p[1]), $hor[$i]))
                : 'Fermé') .
            '</td></tr>';
    }
    return $s . '</tbody></table>';
}
