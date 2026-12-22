<?php
declare(strict_types=1);
// Les couleurs et les thèmes : les teintes tirées du blason, la palette complète calculée pour que tout texte reste lisible,
// et la liste des rubriques du menu. Les thèmes sont dans app/themes.php.

function rgb(string $hex): array
{
    return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
}

function luminance(array $c): float
{
    [$r, $g, $b] = array_map(fn($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

/** Fonce la couleur jusqu'à ce qu'un texte blanc y soit lisible (contraste d'au moins 6). */
function lisible(string $hex, float $contraste = 6): string
{
    $c = rgb($hex);
    while (1.05 / (luminance($c) + 0.05) < $contraste) {
        $c = array_map(fn($v) => $v * 0.96, $c);
    }
    return vsprintf('#%02x%02x%02x', array_map('intval', $c));
}

/** Fonce une couleur jusqu'à ce qu'un texte de cette couleur se lise sur ce fond (contraste d'au moins 4,6). */
function lisibleSur(string $hex, string $fond, float $voulu = 4.6): string
{
    for ($i = 0; $i < 90 && contraste($hex, $fond) < $voulu; $i++) {
        $hex = vsprintf('#%02x%02x%02x', array_map(fn($v) => (int) ($v * 0.96), rgb($hex)));
    }
    return $hex;
}

const AMBIANCES = ['nuit' => 'Nuit', 'jour' => 'Jour', 'couleur' => 'Pleine couleur'];

/** Les rubriques du menu du site, dans leur ordre d'origine. La mairie peut les ranger autrement et en retirer. « Salles » et « Le village » n'apparaissent que s'ils ont un contenu. */
const MENU = [
    'actualites' => 'Actualités',
    'mairie' => 'Mairie',
    'conseil' => 'Conseil municipal',
    'salles' => 'Salles à louer',
    'vie-pratique' => 'Vie pratique',
    'village' => 'Le village',
    'recherche' => 'Rechercher',
];

function contraste(string $a, string $b): float
{
    $l = [luminance(rgb($a)), luminance(rgb($b))];
    return (max($l) + 0.05) / (min($l) + 0.05);
}

/** Couleurs en vigueur : celles du blason, sauf si la mairie a choisi les siennes. */
function couleursDuSite(): array
{
    $a = reglage('ambiance', 'nuit');
    return [
        ...deuxCouleurs(reglage('couleurs_choisies')) ?? (deuxCouleurs(reglage('couleurs')) ?? ['#1f5c4d', '#e3b23c']),
        is_string($a) && isset(AMBIANCES[$a]) ? $a : 'nuit',
    ];
}

/** Deux couleurs lues dans un réglage, ou null si ce n'en sont pas : rien d'autre qu'une couleur ne part vers une page ou une feuille de style. */
function deuxCouleurs(mixed $v): ?array
{
    $bonne = fn(mixed $c) => is_string($c) && preg_match('/^#[0-9a-f]{6}$/iD', $c);
    return is_array($v) && $bonne($v[0] ?? null) && $bonne($v[1] ?? null) ? [$v[0], $v[1]] : null;
}

/** Toute la palette du site, calculée depuis deux couleurs (espace OKLCH, contrastes tenus quelles que soient les couleurs). */
function palette(string $commune, string $touche, string $ambiance = 'nuit'): array
{
    [, $c, $t] = versOklch(rgb($commune));
    [$lt, $ct, $tt] = versOklch(rgb($touche));
    $c = min($c, 0.19);
    [$lv, $cv] = [max($lt, 0.82), min($ct, 0.15)];
    $p = [
        'commune' => lisible($commune),
        'touche' => $touche,
        'vive' => depuisOklch($lv, $cv, $tt),
        'vive-2' => depuisOklch($lv - 0.13, $cv, $tt),
        'vive-3' => depuisOklch($lv - 0.27, $cv, $tt),
        'nuit' => depuisOklch(0.25, min($c, 0.1), $t),
        'nuit-2' => depuisOklch(0.32, min($c, 0.115), $t),
        'nuit-3' => depuisOklch(0.43, min($c, 0.125), $t),
        'claire' => depuisOklch(0.8, min($c, 0.12), $t), // la couleur de la commune, lisible sur un fond sombre
        'pale' => depuisOklch(0.86, min($c * 0.4, 0.06), $t),
        'trait' => depuisOklch(0.79, min($c * 0.3, 0.045), $t),
        'voile' => depuisOklch(0.945, min($c * 0.16, 0.028), $t),
        'encre' => depuisOklch(0.24, min($c * 0.25, 0.04), $t),
        'gris' => depuisOklch(0.47, min($c * 0.18, 0.03), $t),
        'filet' => depuisOklch(0.87, min($c * 0.12, 0.02), $t),
    ];
    if ($ambiance === 'jour') {
        $s = [
            'sol' => depuisOklch(0.915, min($c * 0.3, 0.045), $t),
            'sol-2' => depuisOklch(0.865, min($c * 0.42, 0.065), $t),
            'sol-3' => depuisOklch(0.77, min($c * 0.6, 0.09), $t),
            'sur-sol' => $p['nuit'],
            'doux' => depuisOklch(0.38, min($c * 0.4, 0.06), $t),
        ];
        $s['eclat'] = lisibleSur($p['commune'], $s['sol-2']); // elle sert de texte sur ces deux fonds clairs
    } elseif ($ambiance === 'couleur') {
        [$l, $c1, $t1] = versOklch(rgb($p['commune']));
        $s = [
            'sol' => $p['commune'],
            'sol-2' => depuisOklch($l - 0.055, $c1, $t1),
            'sol-3' => depuisOklch($l - 0.15, $c1, $t1),
            'sur-sol' => '#ffffff',
            'doux' => depuisOklch(0.95, min($c * 0.16, 0.03), $t),
        ];
        $s['eclat'] = contraste($p['vive'], $s['sol']) >= 4.5 ? $p['vive'] : '#ffffff';
    } else {
        $s = [
            'sol' => $p['nuit'],
            'sol-2' => $p['nuit-2'],
            'sol-3' => $p['nuit-3'],
            'sur-sol' => '#ffffff',
            'doux' => $p['pale'],
            'eclat' => $p['vive'],
        ];
    }
    return $p + $s;
}

function versOklch(array $c): array
{
    [$r, $g, $b] = array_map(fn($v) => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
    $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
    $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
    $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
    $A = 1.9779984951 * $l - 2.428592205 * $m + 0.4505937099 * $s;
    $B = 0.0259040371 * $l + 0.7827717662 * $m - 0.808675766 * $s;
    return [0.2104542553 * $l + 0.793617785 * $m - 0.0040720468 * $s, hypot($A, $B), atan2($B, $A)];
}

/** Réduit la vivacité tant que la teinte sort de ce qu'un écran sait afficher. */
function depuisOklch(float $L, float $C, float $t): string
{
    for (; ; $C *= 0.94) {
        [$a, $b] = [$C * cos($t), $C * sin($t)];
        $l = ($L + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($L - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($L - 0.0894841775 * $a - 1.291485548 * $b) ** 3;
        $v = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.707614701 * $s,
        ];
        if ($C < 0.002 || (min($v) >= -0.001 && max($v) <= 1.001)) {
            break;
        }
    }
    $v = array_map(
        fn($x) => (int) round(
            255 * (($x = max(0, min(1, $x))) <= 0.0031308 ? 12.92 * $x : 1.055 * $x ** (1 / 2.4) - 0.055),
        ),
        $v,
    );
    return vsprintf('#%02x%02x%02x', $v);
}

function teinte(array $c): array
{
    [$r, $g, $b] = array_map(fn($v) => $v / 255, $c);
    $M = max($r, $g, $b);
    $d = $M - min($r, $g, $b);
    if ($d < 0.001) {
        return [0, 0, $M];
    }
    $t = $M === $r ? fmod(($g - $b) / $d + 6, 6) : ($M === $g ? ($b - $r) / $d + 2 : ($r - $g) / $d + 4);
    return [$t * 60, $d / $M, $M];
}

/** Deux couleurs vives du blason : la plus foncée porte les textes, l'autre sert de touche. */
function couleursDuBlason(string $fichier): array
{
    $im = @imagecreatefromstring((string) @file_get_contents($fichier));
    if (!$im) {
        return ['#1f5c4d', '#e3b23c'];
    }
    $p = imagecreatetruecolor(60, 60);
    imagealphablending($p, false);
    imagecopyresampled($p, $im, 0, 0, 0, 0, 60, 60, imagesx($im), imagesy($im));
    $bacs = [];
    for ($x = 0; $x < 60; $x++) {
        for ($y = 0; $y < 60; $y++) {
            $c = imagecolorsforindex($p, imagecolorat($p, $x, $y));
            if ($c['alpha'] > 60) {
                continue;
            }
            [$t, $s, $v] = teinte([$c['red'], $c['green'], $c['blue']]);
            if ($s < 0.45 || $v < 0.25) {
                continue;
            }
            $k = (int) (fmod($t + 15, 360) / 30);
            $bacs[$k] ??= [0, 0, 0, 0];
            foreach ([1, $c['red'], $c['green'], $c['blue']] as $i => $q) {
                $bacs[$k][$i] += $q;
            }
        }
    }
    $bacs = array_filter($bacs, fn($b) => $b[0] > 60);
    usort($bacs, fn($a, $b) => $b[0] <=> $a[0]);
    $cols = array_map(fn($b) => [$b[1] / $b[0], $b[2] / $b[0], $b[3] / $b[0]], array_slice($bacs, 0, 2));
    if (!$cols) {
        return ['#33414e', '#e3b23c'];
    }
    usort($cols, fn($a, $b) => luminance($a) <=> luminance($b));
    $hex = array_map(fn($c) => vsprintf('#%02x%02x%02x', array_map('intval', $c)), $cols);
    return [lisible($hex[0]), $hex[1] ?? '#e3b23c'];
}
