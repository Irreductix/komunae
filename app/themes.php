<?php
declare(strict_types=1);
// Les thèmes du site public : le même contenu, un autre caractère ou une autre disposition.
// Chaque thème tient dans son dossier, themes/<clé>/, et se déclare à la fin de themes/<clé>/theme.php. Sa feuille de style,
// themes/<clé>/style.css, s'ajoute à celle du cœur ; sa vignette pour la page Apparence est dans themes/<clé>/vignette.css.
// Le cœur ne connaît aucun thème par son nom, sauf « relief », l'habillage d'origine, qui sert de repli.
// Ce fichier lit les déclarations, les vérifie, et sert les feuilles de style des thèmes et des modules. Voir CONTRIBUER.md.

/** Le thème retenu quand celui d'un site n'existe pas ou plus. Sa feuille est celle du cœur. */
const THEME_D_ORIGINE = 'relief';

/** Ce qu'un thème peut déclarer, et la valeur retenue quand il ne dit rien. « nom » et « resume » sont obligatoires. */
const DECLARATION_THEME = [
    'haut' => null, //           fonction(array $touches, array $voir) : le haut de l'accueil, à la place de celui d'origine
    'inclut' => [], //           ce que ce haut de page montre déjà, pour que l'accueil ne le répète pas : 'touches', 'journal'
    'entete' => null, //         fonction() : ce que le thème ajoute à l'en-tête de chaque page
    'photo_en_fond' => false, // la photo d'accueil en fond du haut de page d'origine
    'ambiance' => true, //       l'ambiance choisie par la mairie (nuit, jour, pleine couleur) s'applique-t-elle à ce thème
    'rang' => 50, //             sa place dans la page Apparence : les plus petits d'abord
];

/* ====================== Tenir bon quand un module ou un thème est mal écrit ====================== */

/** Le nom sous lequel une extension est notée : « modules/air », « themes/kraft ». */
function cleExtension(string $f): string
{
    return basename(dirname($f, 2)) . '/' . basename(dirname($f));
}

/** Ce qui change dès qu'un fichier du dossier d'une extension change : le site sait alors qu'elle mérite un nouvel essai. */
function empreinteExtension(string $f): string
{
    $l = glob(dirname($f) . '/*') ?: [$f];
    return count($l) .
        '-' .
        max(array_map(fn($x) => (int) @filemtime($x), $l)) .
        '-' .
        array_sum(array_map(fn($x) => (int) @filesize($x), $l));
}

/** Les extensions dont le code a arrêté le site : clé => [empreinte, raison]. Un petit fichier commun à toute l'installation. */
function extensionsEcartees(): array
{
    static $l = null;
    return $l ??= (array) json_decode((string) @file_get_contents(DEPOT . '/extensions-ecartees.json'), true);
}

/**
 * Charge la déclaration d'un module ou d'un thème. Une erreur ordinaire remonte à l'appelant, qui écarte l'extension.
 * Certaines erreurs ne se rattrapent pas : deux extensions qui donnent le même nom à une fonction, par exemple. PHP arrête
 * alors tout. Le fichier fautif est noté à cet instant (voir ecarterExtension), et les demandes suivantes ne le chargent plus
 * tant que son dossier n'a pas changé : le site ne tombe qu'une fois, puis repart sans cette extension.
 */
function chargerExtension(string $f): mixed
{
    static $garde = false;
    $note = extensionsEcartees()[cleExtension($f)] ?? null;
    if (is_array($note) && ($note[0] ?? '') === empreinteExtension($f)) {
        throw new RuntimeException((string) ($note[1] ?? 'son code arrête le site'));
    }
    if (!$garde) {
        $garde = true;
        register_shutdown_function('ecarterExtension');
    }
    $GLOBALS['komunae_charge'] = $f;
    try {
        return require $f;
    } finally {
        $GLOBALS['komunae_charge'] = null;
    }
}

/** Appelée quand la demande se termine. Si PHP s'est arrêté net pendant le chargement d'une extension, elle est notée : la demande suivante fera sans elle. */
function ecarterExtension(): void
{
    $f = $GLOBALS['komunae_charge'] ?? null;
    $e = error_get_last();
    if (!is_string($f) || !$e || !($e['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
        return;
    }
    $message = str_replace(str_replace('\\', '/', RACINE), '', str_replace('\\', '/', (string) $e['message'])); // sans les chemins du serveur
    $l = array_filter(extensionsEcartees(), fn($k) => is_dir(RACINE . "/$k"), ARRAY_FILTER_USE_KEY); // un dossier disparu s'oublie
    $l[cleExtension($f)] = [
        empreinteExtension($f),
        'son code arrête le site : ' .
        mb_substr($message, 0, 240) .
        '. Il sera réessayé dès que son dossier aura changé',
    ];
    error_log('Extension écartée, ' . cleExtension($f) . ' : ' . $e['message']);
    $note = @file_put_contents(
        DEPOT . '/extensions-ecartees.json',
        json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX,
    );
    if ($note !== false && !headers_sent()) {
        header('Refresh: 1'); // le visiteur n'a rien à faire : la page se recharge, sans l'extension fautive
        echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Un instant</title><p>Le site a rencontré un problème. Cette page se recharge toute seule.</p></html>';
    }
}

/**
 * Appelle une fonction d'un module ou d'un thème sans lui laisser casser la page : si elle s'arrête sur une erreur,
 * l'erreur va au journal du serveur et la page se fait sans elle. $sinon : ce qui est rendu dans ce cas.
 */
function sansCasser(string $qui, callable $f, mixed $sinon = ''): mixed
{
    try {
        return $f();
    } catch (Throwable $e) {
        error_log("Extension $qui : $e");
        return $sinon;
    }
}

/** Lit les déclarations de tous les thèmes présents. Un thème mal écrit est écarté, avec sa raison : il ne casse pas le site. */
function registreThemes(): array
{
    static $r = null;
    if ($r !== null) {
        return $r;
    }
    $r = ['bons' => [], 'defauts' => []];
    foreach (glob(RACINE . '/themes/*/theme.php') ?: [] as $f) {
        $cle = basename(dirname($f));
        try {
            if (!preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $cle)) {
                throw new RuntimeException('le nom de son dossier doit être en minuscules, sans espace ni accent');
            }
            $r['bons'][$cle] = verifierTheme(chargerExtension($f));
        } catch (Throwable $e) {
            $r['defauts'][$cle] =
                $e instanceof RuntimeException ? $e->getMessage() : 'son code s\'arrête sur une erreur';
            error_log("Thème $cle écarté : " . $e->getMessage());
        }
    }
    // le thème d'origine existe toujours, même si son dossier a disparu : sa feuille est celle du cœur
    $r['bons'][THEME_D_ORIGINE] ??=
        ['nom' => 'Relief', 'resume' => 'L\'habillage d\'origine.', 'rang' => 0] + DECLARATION_THEME;
    uasort($r['bons'], fn($a, $b) => [$a['rang'], slug($a['nom'])] <=> [$b['rang'], slug($b['nom'])]);
    return $r;
}

/** Vérifie la déclaration d'un thème et la complète. */
function verifierTheme(mixed $d): array
{
    $non = fn(string $pourquoi) => throw new RuntimeException($pourquoi);
    if (!is_array($d)) {
        $non('theme.php doit se terminer par « return [ … ]; »');
    }
    foreach (['nom', 'resume'] as $k) {
        if (!is_string($d[$k] ?? null) || trim($d[$k]) === '') {
            $non("il manque « $k » dans sa déclaration");
        }
    }
    if ($inconnues = array_diff_key($d, DECLARATION_THEME, ['nom' => 1, 'resume' => 1])) {
        $non('sa déclaration contient une clé inconnue : « ' . array_key_first($inconnues) . ' »');
    }
    $d += DECLARATION_THEME;
    foreach (['haut', 'entete'] as $k) {
        if ($d[$k] !== null && !is_callable($d[$k])) {
            $non("« $k » ne désigne pas une fonction");
        }
    }
    if (!is_array($d['inclut']) || array_diff($d['inclut'], ['touches', 'journal'])) {
        $non('« inclut » ne connaît que « touches » et « journal »');
    }
    if (!is_int($d['rang'])) {
        $non('« rang » doit être un nombre entier');
    }
    return ['photo_en_fond' => (bool) $d['photo_en_fond'], 'ambiance' => (bool) $d['ambiance']] + $d;
}

/** Tous les thèmes présents et bien écrits : clé => déclaration, dans l'ordre de la page Apparence. */
function themes(): array
{
    return registreThemes()['bons'];
}

/** Les thèmes écartés : clé => raison. */
function themesEnDefaut(): array
{
    return registreThemes()['defauts'];
}

/** Le thème du site. « ?theme= » permet de le voir avec un autre avant de choisir : cela ne change que l'habillage de la page demandée. */
function theme(): string
{
    $t =
        is_string($_GET['theme'] ?? null) && isset(themes()[$_GET['theme']])
            ? $_GET['theme']
            : reglage('theme', THEME_D_ORIGINE);
    return is_string($t) && isset(themes()[$t]) ? $t : THEME_D_ORIGINE;
}

/** La déclaration du thème en cours. */
function themeCourant(): array
{
    return themes()[theme()];
}

/* ====================== Les feuilles de style des thèmes et des modules ====================== */

/**
 * Les feuilles à ajouter à celle du cœur. Sur le site : celle du thème en cours, puis celles des modules allumés.
 * Dans l'espace mairie : les vignettes de tous les thèmes, puis les feuilles « gestion.css » des modules allumés.
 */
function feuillesExtensions(bool $gestion): array
{
    $l = [];
    if ($gestion) {
        foreach (array_keys(themes()) as $t) {
            $l[] = RACINE . "/themes/$t/vignette.css";
        }
    } else {
        $l[] = RACINE . '/themes/' . theme() . '/style.css';
    }
    foreach (modulesAllumes() as $m) {
        $l[] = RACINE . "/modules/$m/" . ($gestion ? 'gestion.css' : 'style.css');
    }
    return array_values(array_filter($l, 'is_file'));
}

/** Le lien vers ces feuilles, réunies en une seule. Son adresse change dès qu'un fichier change : le visiteur a toujours le dernier. */
function lienExtensions(bool $gestion): string
{
    if (!($l = feuillesExtensions($gestion))) {
        return '';
    }
    $v = substr(md5(VERSION . implode('|', array_map(fn($f) => $f . filemtime($f), $l))), 0, 10);
    $essai = !$gestion && theme() !== reglage('theme', THEME_D_ORIGINE) ? '&theme=' . theme() : ''; // un thème à l'essai
    return '<link rel="stylesheet" href="' .
        chemin($gestion ? 'extensions-gestion.css' : 'extensions.css') .
        "?v=$v$essai" .
        '">';
}

/** Sert ces feuilles, bout à bout. Rien d'autre que du style ne peut en sortir. */
function servirExtensions(bool $gestion): never
{
    header('Content-Type: text/css; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=31536000, immutable'); // l'adresse porte une empreinte : elle change avec le contenu
    foreach (feuillesExtensions($gestion) as $f) {
        echo '/* ', basename(dirname($f)), " */\n", file_get_contents($f), "\n";
    }
    exit();
}

/**
 * Sert un fichier du dossier d'un module ou d'un thème : script, image, police. Jamais de PHP, jamais de sous-dossier.
 * Adresses : /extension/<module>/<fichier> et /extension/theme-<thème>/<fichier>.
 */
function servirFichierExtension(string $cle, string $fichier): never
{
    $types = [
        'js' => 'application/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'woff2' => 'font/woff2',
    ];
    $dossier = str_starts_with($cle, 'theme-') ? 'themes/' . substr($cle, 6) : "modules/$cle";
    $ext = strtolower(pathinfo($fichier, PATHINFO_EXTENSION));
    $f = RACINE . "/$dossier/$fichier";
    if (
        !preg_match('~^(themes|modules)/[a-z][a-z0-9-]{1,30}$~D', $dossier) ||
        !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,60}$/D', $fichier) ||
        !isset($types[$ext]) ||
        !is_file($f)
    ) {
        http_response_code(404);
        exit();
    }
    header('Content-Type: ' . $types[$ext]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($f));
    header('Cache-Control: public, max-age=31536000, immutable');
    if ($ext === 'svg') {
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'"); // une image, pas une page : aucun script ne s'y exécute
    }
    readfile($f);
    exit();
}

/** L'adresse d'un fichier du dossier d'un thème (image, police) : elle change avec lui. */
function fichierTheme(string $cle, string $fichier): string
{
    return fixe("extension/theme-$cle/$fichier") . '?v=' . VERSION . '-' . @filemtime(RACINE . "/themes/$cle/$fichier");
}
