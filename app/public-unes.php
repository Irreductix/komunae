<?php
declare(strict_types=1);
// Le haut de l'accueil, et ce dont un thème a besoin pour écrire le sien : le nom à la bonne taille, le guichet de la mairie,
// les touches choisies par la mairie. La plupart des thèmes gardent le haut d'origine, la commune en bloc sur sa carte ;
// un thème qui veut le sien le déclare (clé « haut » de themes/<clé>/theme.php) et se sert des fonctions d'ici.

require_once __DIR__ . '/icones.php';

/** Le pictogramme d'une page du cœur, pour un thème qui montre les services en tuiles : adresse => nom dans ICONES. La page d'un module porte le pictogramme de ce module. */
const PICTOS_PAGES = [
    'actualites' => 'publications',
    'mairie' => 'accueil',
    'mairie#ecrire' => 'messages',
    'conseil' => 'conseil',
    'salles' => 'salle',
    'vie-pratique' => 'pages',
    'village' => 'photos',
    'recherche' => 'apercus',
];

/** Le pictogramme d'une page, pour un thème qui montre les services en tuiles : celui de la page du cœur, ou celui du module qui la tient. */
function pictoDeLaPage(string $adresse): string
{
    return str_starts_with($adresse, 'https://')
        ? 'voir'
        : PICTOS_PAGES[$adresse] ?? (moduleDeLaPage($adresse) ?? 'pages');
}

/**
 * La taille du nom de la commune, selon sa longueur : « court », « moyen » ou « long », puis la place que prend son plus
 * long mot : « mot-7 », sept lettres de largeur moyenne. Un M ou un W compte pour plus d'une lettre. Un thème qui écrit
 * le nom en très grand s'en sert (variable --mot) pour que le mot tienne toujours dans sa case.
 */
function tailleDuNom(string $nom): string
{
    $mots = preg_split('/[\s-]+/u', $nom);
    $mot = max(array_map('mb_strlen', $mots));
    $large = max(array_map(fn($m) => mb_strlen($m) + 0.35 * preg_match_all('/[mw]/iu', $m), $mots));
    return ($mot <= 6 && mb_strlen($nom) <= 8 ? 'court' : ($mot <= 9 && mb_strlen($nom) <= 18 ? 'moyen' : 'long')) .
        ' mot-' .
        max(3, min(24, (int) ceil($large)));
}

/** La mairie est-elle ouverte, son adresse, et les deux gestes : téléphoner, voir les horaires. */
function guichetAccueil(): string
{
    $o = ouverture(reglage('horaires'));
    return '<div class="guichet"><p class="quand"><strong>La mairie est ' .
        ($o['ouverte'] ? 'ouverte' : 'fermée') .
        '</strong>' .
        ($o['phrase'] ? ' <span>' . h(ucfirst($o['phrase'])) . '</span>' : '') .
        '</p>' .
        adresse() .
        '</div><p class="gestes">' .
        telephone('btn') .
        '<a class="btn creux" href="' .
        chemin('mairie') .
        '">Horaires et contact</a></p>';
}

/** Les touches de l'accueil que la mairie a choisies : [[nom, adresse], …]. Une touche vers un module éteint ne s'affiche pas. */
function touchesAccueil(): array
{
    return array_values(array_filter((array) reglage('acces', []), fn($x) => !pageEteinte($x[1])));
}

/** Le haut d'origine : le nom, le guichet, et la commune en bloc taillé sur sa carte. Un thème peut y demander la photo en fond (« photo_en_fond »). */
function uneClassique(): string
{
    $nom = (string) reglage('nom');
    return '<section class="une">' .
        (themeCourant()['photo_en_fond'] ? photo(reglage('photo'), '', 'fond-une', 'pleine', true) : '') .
        '<div class="large"><div class="une-texte"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1>' .
        guichetAccueil() .
        '</div></div>' .
        territoire() .
        '</section>';
}

/** Les touches de l'accueil, en ligne sous le haut de page. */
function touchesEnLigne(array $touches): string
{
    if (!$touches) {
        return '';
    }
    $s = '<nav class="large acces" aria-label="Accès rapides"><ul class="n' . count($touches) . '">';
    foreach ($touches as [$t, $u]) {
        $s .= '<li><a href="' . (str_starts_with($u, 'https://') ? h($u) : chemin($u)) . '">' . h($t) . '</a></li>';
    }
    return $s . '</ul></nav>';
}

/**
 * Les services en tuiles à pictogramme, pour le haut de page d'un thème : les touches choisies par la mairie, puis,
 * si $modules, les pages des modules allumés qui n'y sont pas déjà. $deuxLignes écrit chaque nom sur deux lignes
 * (voir enDeuxLignes). Rend les éléments de la liste (<li>), ou une chaîne vide.
 */
function tuilesServices(array $touches, int $max = 12, bool $modules = true, bool $deuxLignes = false): string
{
    if ($modules) {
        $deja = array_column($touches, 1);
        foreach (pagesModules() as $adresse => $t) {
            if (!in_array($adresse, $deja, true)) {
                $touches[] = [$t, $adresse];
            }
        }
    }
    $s = '';
    foreach (array_slice($touches, 0, $max) as [$t, $u]) {
        $s .=
            '<li><a href="' .
            (str_starts_with($u, 'https://') ? h($u) . '" rel="noopener' : chemin($u)) .
            '">' .
            icone(pictoDeLaPage($u)) .
            ($deuxLignes ? '<span class="deux">' . enDeuxLignes($t) : '<span>' . h($t)) .
            '</span></a></li>';
    }
    return $s;
}

/**
 * Un nom de touche sur deux lignes, pour un thème qui l'écrit en grand : le début en maigre, la fin en gras.
 * La coupe se fait entre deux mots, au plus près du milieu, sans laisser un petit mot (« la », « de ») en fin de
 * première ligne. Un mot seul reste entier, en gras. Rend du HTML : <span>Collecte</span> <b>déchets</b>.
 */
function enDeuxLignes(string $nom): string
{
    $mots = preg_split('/\s+/u', trim($nom), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($mots) < 2) {
        return '<b>' . h(trim($nom)) . '</b>';
    }
    $milieu = mb_strlen(implode(' ', $mots)) / 2;
    [$ou, $mieux, $long] = [1, INF, 0];
    for ($i = 1; $i < count($mots); $i++) {
        $long += mb_strlen($mots[$i - 1]) + ($i > 1 ? 1 : 0);
        $ecart = abs($long - $milieu) + (mb_strlen(rtrim($mots[$i - 1], ',;:')) <= 3 ? 4 : 0);
        if ($ecart < $mieux) {
            [$ou, $mieux] = [$i, $ecart];
        }
    }
    return '<span>' .
        h(implode(' ', array_slice($mots, 0, $ou))) .
        '</span> <b>' .
        h(implode(' ', array_slice($mots, $ou))) .
        '</b>';
}

/** Des liens en pastilles, pour le haut de page d'un thème : [[nom, adresse], …]. Rend les éléments de la liste. */
function pastillesLiens(array $liens, int $max = 8): string
{
    $s = '';
    foreach (array_slice($liens, 0, $max) as [$t, $u]) {
        $s .=
            '<li><a href="' .
            (str_starts_with($u, 'https://') ? h($u) . '" rel="noopener' : chemin($u)) .
            '">' .
            h($t) .
            '</a></li>';
    }
    return $s;
}

/** La recherche du site, pour le haut de page ou l'en-tête d'un thème. $id distingue deux recherches d'une même page. */
function rechercheTheme(string $id, string $classe, string $invite = 'Chercher dans le site'): string
{
    return '<form class="' .
        $classe .
        '" method="get" action="' .
        chemin('recherche') .
        '" role="search"><label class="cache" for="' .
        $id .
        '">Chercher dans le site</label><input id="' .
        $id .
        '" name="q" type="search" placeholder="' .
        h($invite) .
        '"><button>Chercher</button></form>';
}
