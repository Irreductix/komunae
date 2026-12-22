<?php
declare(strict_types=1);
// La commune en relief : sa forme taillée dans la photo de l'accueil, posée parmi ses voisines.
// Les contours viennent des données publiques, enregistrés à l'installation dans le réglage « carte ».

/** Contour en points : une liste d'anneaux. */
function anneaux(string $d, float $k = 1): array
{
    $r = [];
    foreach (array_filter(explode('Z', $d)) as $a) {
        preg_match_all('/(-?[\d.]+) (-?[\d.]+)/', $a, $m);
        $r[] = array_map(fn($x, $y) => [$x * $k, $y * $k], $m[1], $m[2]);
    }
    return $r;
}

/**
 * Écrit un contour en tracé SVG court : un point de départ, puis des écarts d'un point au suivant.
 * Les contours des communes voisines font l'essentiel du poids de l'accueil : écrits ainsi, ils pèsent un tiers de moins.
 */
function tracer(array $anneaux, int $decimales = 1): string
{
    $ecrire = function (float $v) use ($decimales): string {
        $t = rtrim(rtrim(number_format($v, $decimales, '.', ''), '0'), '.');
        $t = $t === '' || $t === '-' || $t === '-0' ? '0' : $t;
        return preg_replace('/^(-?)0\./', '$1.', $t); // « 0.5 » s'écrit « .5 »
    };
    $coller = fn(string $x, string $y) => $x . ($y[0] === '-' ? '' : ' ') . $y; // le signe moins sert déjà de séparateur
    $s = '';
    foreach ($anneaux as $a) {
        if (!$a) {
            continue;
        }
        [$x, $y] = [round($a[0][0], $decimales), round($a[0][1], $decimales)];
        $s .= 'M' . $coller($ecrire($x), $ecrire($y));
        $ecarts = '';
        foreach (array_slice($a, 1) as $p) {
            [$nx, $ny] = [round($p[0], $decimales), round($p[1], $decimales)];
            if ($nx === $x && $ny === $y) {
                continue; // deux points confondus une fois arrondis
            }
            $e = $coller($ecrire($nx - $x), $ecrire($ny - $y));
            $ecarts .= ($ecarts === '' || $e[0] === '-' ? '' : ' ') . $e;
            [$x, $y] = [$nx, $ny];
        }
        $s .= ($ecarts === '' ? '' : 'l' . $ecarts) . 'z';
    }
    return $s;
}

/** Le point est-il dans le contour ? (nombre impair de traversées) */
function dansForme(float $x, float $y, array $anneaux): bool
{
    $dedans = false;
    foreach ($anneaux as $a) {
        for ($i = 0, $j = count($a) - 1, $n = count($a); $i < $n; $j = $i++) {
            if (
                $a[$i][1] > $y !== $a[$j][1] > $y &&
                $x < (($a[$j][0] - $a[$i][0]) * ($y - $a[$i][1])) / ($a[$j][1] - $a[$i][1]) + $a[$i][0]
            ) {
                $dedans = !$dedans;
            }
        }
    }
    return $dedans;
}

function boite(array $anneaux): array
{
    $x = array_merge(...array_map(fn($a) => array_column($a, 0), $anneaux));
    $y = array_merge(...array_map(fn($a) => array_column($a, 1), $anneaux));
    return [min($x), min($y), max($x), max($y)];
}

/** Les flancs du bloc, face par face : trois teintes selon l'orientation, comme une pierre taillée. */
function flancs(array $anneaux, float $h): array
{
    $f = ['', '', ''];
    $q = fn(float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    foreach ($anneaux as $a) {
        for ($i = 0, $n = count($a); $i < $n; $i++) {
            [$p, $s] = [$a[$i], $a[($i + 1) % $n]];
            if ($p[0] === $s[0] && $p[1] === $s[1]) {
                continue;
            }
            [$mx, $my] = [($p[0] + $s[0]) / 2, ($p[1] + $s[1]) / 2];
            if (dansForme($mx, $my + 0.05, $anneaux) || !dansForme($mx, $my - 0.05, $anneaux)) {
                continue;
            } // seuls les bords tournés vers nous se voient
            if ($p[0] > $s[0]) {
                [$p, $s] = [$s, $p];
            }
            $pente = ($s[1] - $p[1]) / max(0.001, $s[0] - $p[0]);
            $f[$pente > 0.55 ? 1 : ($pente < -0.55 ? 2 : 0)] .=
                'M' .
                $q($p[0]) .
                ' ' .
                $q($p[1]) .
                'L' .
                $q($s[0]) .
                ' ' .
                $q($s[1]) .
                'v' .
                $q($h) .
                'L' .
                $q($p[0]) .
                ' ' .
                $q($p[1] + $h) .
                'Z';
        }
    }
    return $f;
}

/** La photo de l'accueil taillée à la forme exacte de la commune, en bloc posé parmi ses voisines. */
function territoire(): string
{
    $c = reglage('carte');
    $photo = reglage('photo');
    $info = infoPhoto($photo);
    $nom = reglage('nom');
    $legende = $info['legende'] ?? '' ?: 'Vue ' . de($nom);
    $ici = null;
    foreach ($c['formes'] ?? [] as $f) {
        if ($f['ici']) {
            $ici = $f['d'];
        }
    }
    if (!$ici) {
        return $photo ? '<div class="territoire simple">' . photo($photo, $legende, '', 'moitie', true) . '</div>' : '';
    }
    [$x0, $y0, $x1, $y1] = boite(anneaux($ici));
    $k = 100 / max($x1 - $x0, $y1 - $y0); // la commune mesure toujours 100 : même relief et mêmes traits d'un village à l'autre
    [$x0, $y0, $l, $t] = [$x0 * $k, $y0 * $k, ($x1 - $x0) * $k, ($y1 - $y0) * $k];
    $A = anneaux($ici, $k);
    $r = fn(float $v) => round($v, 2);
    $aire = array_sum(
        array_map(function ($a) {
            $s = 0;
            for ($i = 0, $n = count($a); $i < $n; $i++) {
                $s += $a[$i][0] * $a[($i + 1) % $n][1] - $a[($i + 1) % $n][0] * $a[$i][1];
            }
            return abs($s) / 2;
        }, $A),
    );
    $km = reglage('surface') && $aire ? sqrt(reglage('surface') / 100 / $aire) : 0; // kilomètres pour une unité du dessin
    $s =
        '<div class="territoire"><svg viewBox="' .
        $r($x0 - 7) .
        ' ' .
        $r($y0 - 9) .
        ' ' .
        $r($l + 14) .
        ' ' .
        $r($t + 25) .
        '" role="img" aria-label="' .
        h("$legende. La photo est découpée à la forme de la commune, entourée de ses voisines.") .
        '" data-centre="' .
        $r($x0 + $l / 2) .
        ' ' .
        $r($y0 + $t / 2) .
        '"><g class="plan"><g class="voisines" transform="scale(' .
        round($k, 5) .
        ')" stroke-width="' .
        round(1.4 / $k, 3) .
        '">';
    foreach ($c['formes'] as $f) {
        if ($f['ici']) {
            continue;
        }
        $contour = anneaux($f['d']);
        [$a, $b, $a2, $b2] = array_map(fn($v) => $v * $k, boite($contour));
        [$cx, $cy] = [($a + $a2) / 2, ($b + $b2) / 2];
        [$dx, $dy] = [$cx - $x0 - $l / 2, $cy - $y0 - $t / 2];
        if (abs($dx) > 340 || abs($dy) > 170) {
            continue;
        }
        $ou = [
            'à l\'est',
            'au sud-est',
            'au sud',
            'au sud-ouest',
            'à l\'ouest',
            'au nord-ouest',
            'au nord',
            'au nord-est',
        ][((int) round(rad2deg(atan2($dy, $dx)) / 45) + 8) % 8];
        $s .=
            '<path class="onde-' .
            min(5, (int) (hypot($dx, $dy) / 55)) .
            '" pathLength="1" data-centre="' .
            $r($cx) .
            ' ' .
            $r($cy) .
            '" data-dit="' .
            h($f['nom'] . ($km ? ', ' . max(1, round(hypot($dx, $dy) * $km)) . ' km' : '') . " $ou") .
            '" d="' .
            tracer($contour) .
            '"/>';
    }
    $s .= '</g><path class="liaison" d=""/></g><g class="bloc">';
    foreach (flancs($A, 8) as $i => $d) {
        if ($d) {
            $s .= '<path class="flanc-' . ($i + 1) . '" d="' . $d . '"/>';
        }
    }
    $s .= '<g class="haut">'; // le dessus monte, les flancs apparaissent dessous
    $trace = tracer($A, 2);
    if (($chemin = cheminImage($photo)) && ($g = @getimagesize($chemin))) {
        $e = max($l / $g[0], $t / $g[1]); // la photo couvre la commune, en gardant le point choisi par la mairie
        $s .=
            '<clipPath id="forme"><path d="' .
            $trace .
            '"/></clipPath><image href="' .
            adresseImage($photo, $g[0] > 960 ? 960 : 0) .
            '" x="' .
            $r($x0 - (($g[0] * $e - $l) * ($info['fx'] ?? 50)) / 100) .
            '" y="' .
            $r($y0 - (($g[1] * $e - $t) * ($info['fy'] ?? 50)) / 100) .
            '" width="' .
            $r($g[0] * $e) .
            '" height="' .
            $r($g[1] * $e) .
            '" clip-path="url(#forme)"/>';
    }
    $s .=
        '<path class="dessus' .
        ($photo ? '' : ' plein') .
        '" d="' .
        $trace .
        '"/><path class="tour" pathLength="1" d="' .
        $trace .
        '"/></g></g></svg>';
    $p = reglage('position');
    $coord = $p
        ? number_format(abs($p[1]), 2, ',', '') .
            '° ' .
            ($p[1] >= 0 ? 'N' : 'S') .
            '  ' .
            number_format(abs($p[0]), 2, ',', '') .
            '° ' .
            ($p[0] >= 0 ? 'E' : 'O')
        : $nom;
    return $s . '<p class="releve" aria-hidden="true" data-repos="' . h($coord) . '">' . h($coord) . '</p></div>';
}
