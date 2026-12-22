<?php
declare(strict_types=1);
// Espace mairie : la fréquentation du site. Combien de personnes viennent, ce qu'elles lisent, d'où elles arrivent,
// sur quel écran, et ce qu'elles cherchent. Tout vient du compteur sans traceur de app/diffusion.php : des totaux par jour,
// jamais une personne.

/** D'où un visiteur peut arriver : genre gardé par le compteur => nom affiché. */
const SOURCES_VISITES = [
    'moteur' => 'Un moteur de recherche',
    'reseau' => 'Un réseau social ou une application',
    'site' => 'Un autre site',
    'direct' => 'L\'adresse tapée, un favori, un courriel',
];
const ECRANS_VISITES = ['mobile' => 'Téléphone ou tablette', 'ordinateur' => 'Ordinateur'];

/** Un nombre écrit à la française : 1 234. */
function nombre(int $n): string
{
    return number_format($n, 0, ',', "\u{202f}");
}

/** Le total d'un compteur entre deux jours compris. */
function visitesEntre(string $cle, string $du, string $au): int
{
    return (int) valeur('SELECT coalesce(sum(n),0) FROM visites WHERE page=? AND jour BETWEEN ? AND ?', [
        $cle,
        $du,
        $au,
    ]);
}

/** Les totaux des compteurs dont la clé commence par $debut, depuis $du : fin de la clé => total, les plus forts d'abord. */
function visitesPar(string $debut, string $du, int $combien = 12): array
{
    $l = [];
    foreach (
        lignes(
            'SELECT substr(page, ?) cle, sum(n) n FROM visites WHERE page LIKE ? AND jour>=? GROUP BY page ORDER BY n DESC, page LIMIT ?',
            [strlen($debut) + 1, $debut . '%', $du, $combien],
        )
        as $x
    ) {
        $l[(string) $x['cle']] = (int) $x['n'];
    }
    return $l;
}

/** Le nom lisible d'une page comptée : son titre quand on le connaît, son adresse sinon. */
function nomDePageLue(string $page): string
{
    $rubriques = [
        'accueil' => 'Accueil',
        'actualites' => 'Actualités',
        'mairie' => 'Mairie',
        'conseil' => 'Conseil municipal',
        'salles' => 'Salles à louer',
        'vie-pratique' => 'Vie pratique',
        'village' => 'Le village',
        'recherche' => 'Recherche',
        'mentions' => 'Mentions légales',
        'accessibilite' => 'Accessibilité',
    ];
    if (preg_match('~^actualites/(\d+)$~D', $page, $m)) {
        return (string) (valeur('SELECT titre FROM articles WHERE id=?', [$m[1]]) ?? "/$page");
    }
    if (preg_match('~^(vie-pratique|village)/(.+)$~D', $page, $m)) {
        return (string) (valeur('SELECT titre FROM pages WHERE slug=?', [$m[2]]) ?? "/$page");
    }
    if (preg_match('~^salles/(.+)$~D', $page, $m)) {
        return (string) (valeur('SELECT nom FROM salles WHERE slug=?', [$m[1]]) ?? "/$page");
    }
    return $rubriques[$page] ?? (pagesModules()[$page] ?? "/$page");
}

/** Une carte de chiffre : le nombre en grand, ce qu'il compte, et sa pente par rapport à la période d'avant. */
function carteChiffre(string $titre, string $grand, string $quoi, ?array $pente = null): string
{
    $s =
        '<section class="carte chiffre"><h2>' . h($titre) . '</h2><p class="grand">' . h($grand) . '</p><p>' . h($quoi);
    if ($pente) {
        [$maintenant, $avant, $periode] = $pente;
        $s .=
            '<br>' .
            ($avant === 0
                ? ($maintenant
                    ? 'Pas de comparaison : avant, le site ne comptait pas encore.'
                    : '')
                : ($maintenant === $avant
                    ? 'Autant que les ' . $periode . '.'
                    : '<strong class="pente ' .
                        ($maintenant > $avant ? 'monte' : 'baisse') .
                        '">' .
                        ($maintenant > $avant ? '+' : '−') .
                        nombre((int) round((abs($maintenant - $avant) / $avant) * 100)) .
                        "\u{a0}%</strong> par rapport aux " .
                        $periode .
                        '.'));
    }
    return $s . '</p></section>';
}

/**
 * Des barres verticales, une par valeur, qui prennent toute la largeur de leur carte. Le dessin s'étire, pas les lettres :
 * les repères sont écrits sous le dessin, un par barre, la plupart vides. $repere(rang, nom) rend le repère d'une barre.
 */
function barresVisites(array $valeurs, string $dit, callable $repere): string
{
    $max = max(1, ...array_values($valeurs));
    $s =
        '<figure class="graphe"><svg class="barres" viewBox="0 0 ' .
        count($valeurs) .
        ' 100" preserveAspectRatio="none" role="img" aria-label="' .
        h($dit) .
        ' Le plus fort : ' .
        nombre($max) .
        '.">';
    $sous = '';
    $i = 0;
    foreach ($valeurs as $nom => $v) {
        $hh = round(($v / $max) * 100, 1);
        $s .=
            '<rect x="' .
            ($i + 0.1) .
            '" y="' .
            (100 - $hh) .
            '" width="0.8" height="' .
            $hh .
            '"><title>' .
            h((string) $nom) .
            ' : ' .
            nombre($v) .
            '</title></rect>';
        $sous .= '<span>' . h($repere($i, (string) $nom)) . '</span>';
        $i++;
    }
    return $s .
        '</svg><figcaption class="reperes r' .
        count($valeurs) .
        '" aria-hidden="true">' .
        $sous .
        '</figcaption></figure>';
}

/** Une liste de parts : un nom, son nombre, et une barre à la mesure de sa part dans le total. */
function partsVisites(array $l): string
{
    $total = max(1, array_sum($l));
    $s = '<ul class="parts">';
    foreach ($l as $nom => $n) {
        $part = (int) round(($n / $total) * 100);
        $s .=
            '<li><span>' .
            h((string) $nom) .
            '</span><b>' .
            $part .
            "\u{a0}%</b>" .
            '<svg viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="' .
            $part .
            '" height="4"/></svg></li>';
    }
    return $s . '</ul>';
}

function gVisites(): never
{
    $j = aujourdhui();
    $comptage =
        '<p class="note">Une visite, c\'est une personne un jour donné. Le site compte sans biscuit ni traceur : il garde des totaux par jour, jamais une personne. Il ne sait donc pas qui vient, et ne peut suivre quelqu\'un ni d\'une page à l\'autre, ni d\'un jour à l\'autre. Les robots et les personnes connectées à cet espace ne sont pas comptés. Les chiffres sont gardés treize mois.</p>';
    if (!valeur("SELECT 1 FROM visites WHERE page='*' LIMIT 1")) {
        g(
            'Fréquentation',
            '<p class="chapo">Pas encore de visite comptée. Les chiffres arrivent avec les premiers visiteurs : combien ils sont, ce qu\'ils lisent, d\'où ils viennent et ce qu\'ils cherchent.</p>' .
                $comptage,
            'visites',
        );
    }
    [$d7, $d30] = [plus($j, -6), plus($j, -29)];
    [$v1, $v7, $v30] = [visitesEntre('*', $j, $j), visitesEntre('*', $d7, $j), visitesEntre('*', $d30, $j)];
    $lues = (int) valeur("SELECT coalesce(sum(n),0) FROM visites WHERE page<>'*' AND page NOT LIKE '@%' AND jour>=?", [
        $d30,
    ]);
    $s =
        '<div class="cartes"><div class="rangee chiffres">' .
        carteChiffre('Aujourd\'hui', nombre($v1), $v1 > 1 ? 'visites depuis ce matin.' : 'visite depuis ce matin.') .
        carteChiffre('Sept derniers jours', nombre($v7), $v7 > 1 ? 'visites.' : 'visite.', [
            $v7,
            visitesEntre('*', plus($j, -13), plus($j, -7)),
            'sept jours d\'avant',
        ]) .
        carteChiffre('Trente derniers jours', nombre($v30), $v30 > 1 ? 'visites.' : 'visite.', [
            $v30,
            visitesEntre('*', plus($j, -59), plus($j, -30)),
            'trente jours d\'avant',
        ]) .
        carteChiffre(
            'Pages lues par visite',
            $v30 ? number_format($lues / $v30, 1, ',', '') : '0',
            nombre($lues) . ($lues > 1 ? ' pages lues' : ' page lue') . ' en trente jours.',
        ) .
        '</div>';

    // jour par jour, puis mois par mois
    $parJour = array_column(lignes("SELECT jour, n FROM visites WHERE page='*' AND jour>=?", [$d30]), 'n', 'jour');
    $jours = [];
    for ($i = 29; $i >= 0; $i--) {
        $x = plus($j, -$i);
        $jours[dateFr($x, true, false)] = (int) ($parJour[$x] ?? 0);
    }
    $dates = array_map(fn($i) => plus($j, $i - 29), range(0, 29));
    $parMois = array_column(
        lignes("SELECT substr(jour, 1, 7) m, sum(n) n FROM visites WHERE page='*' AND jour>=? GROUP BY m", [
            date('Y-m-01', strtotime(substr($j, 0, 7) . '-01 -12 months')),
        ]),
        'n',
        'm',
    );
    $mois = [];
    for ($i = 12; $i >= 0; $i--) {
        $m = date('Y-m', strtotime(substr($j, 0, 7) . "-01 -$i months"));
        $mois[MOIS[(int) substr($m, 5)] . ' ' . substr($m, 0, 4)] = (int) ($parMois[$m] ?? 0);
    }
    $s .=
        '<div class="rangee"><section class="carte large"><h2>Jour par jour, depuis trente jours</h2>' .
        barresVisites(
            $jours,
            'Visites par jour, ces trente derniers jours.',
            fn(int $i) => $i % 7 === 1 ? (int) substr($dates[$i], 8) . '/' . (int) substr($dates[$i], 5, 2) : '',
        ) .
        '</section><section class="carte"><h2>Mois par mois, depuis un an</h2>' .
        barresVisites(
            $mois,
            'Visites par mois, depuis un an.',
            fn(int $i, string $nom) => $i % 3 === 0 ? trim(mb_substr($nom, 0, 4)) : '',
        ) .
        '</section></div>';

    // ce qui est lu, et d'où l'on vient
    $s .=
        '<div class="rangee"><section class="carte large"><h2>Les pages les plus lues, en trente jours</h2><table class="liste"><thead><tr><th scope="col">Page</th><th scope="col">Lectures</th></tr></thead><tbody>';
    foreach (
        lignes(
            "SELECT page, sum(n) n FROM visites WHERE page<>'*' AND page NOT LIKE '@%' AND jour>=? GROUP BY page ORDER BY n DESC, page LIMIT 10",
            [$d30],
        )
        as $x
    ) {
        $s .=
            '<tr><th scope="row"><a href="' .
            chemin($x['page'] === 'accueil' ? '' : $x['page']) .
            '">' .
            h(nomDePageLue($x['page'])) .
            '</a></th><td>' .
            nombre((int) $x['n']) .
            '</td></tr>';
    }
    $s .= '</tbody></table></section><section class="carte"><h2>D\'où viennent les visiteurs</h2>';
    $sources = visitesPar('@source:', $d30);
    if ($sources) {
        $nommees = [];
        foreach (SOURCES_VISITES as $k => $nom) {
            if (isset($sources[$k])) {
                $nommees[$nom] = $sources[$k];
            }
        }
        arsort($nommees);
        $s .= partsVisites($nommees);
        if ($sites = visitesPar('@venu:', $d30, 5)) {
            $s .= '<h3>Les sites qui envoient le plus de monde</h3><ol class="cherches">';
            foreach ($sites as $site => $n) {
                $s .=
                    '<li><strong>' .
                    h((string) $site) .
                    '</strong> <span class="note">' .
                    nombre($n) .
                    ' visites</span></li>';
            }
            $s .= '</ol>';
        }
    } else {
        $s .= '<p>Pas encore assez de visites pour le dire.</p>';
    }
    if ($ecrans = visitesPar('@ecran:', $d30)) {
        $nommes = [];
        foreach (ECRANS_VISITES as $k => $nom) {
            if (isset($ecrans[$k])) {
                $nommes[$nom] = $ecrans[$k];
            }
        }
        arsort($nommes);
        $s .=
            '<h3>Sur quel écran</h3>' .
            partsVisites($nommes) .
            '<p class="note">Regardez votre site sur un téléphone avant de publier : c\'est souvent là qu\'il est lu.</p>';
    }
    $s .= '</section></div>';

    // ce qui est cherché, et comment le site compte
    $s .= '<div class="rangee"><section class="carte large"><h2>Ce que les habitants cherchent sur le site</h2>';
    if ($mots = visitesPar('@cherche:', $d30, 12)) {
        $s .= '<ol class="cherches">';
        foreach ($mots as $mot => $n) {
            $s .=
                '<li><a href="' .
                chemin('recherche?q=' . rawurlencode((string) $mot)) .
                '">' .
                h((string) $mot) .
                '</a> <span class="note">' .
                nombre($n) .
                ' fois</span></li>';
        }
        $s .=
            '</ol><p class="note">Les mots tapés dans la recherche du site, en trente jours, sans savoir qui les a tapés. Un mot qui revient souvent mérite une touche sur l\'accueil.</p>';
    } else {
        $s .=
            '<p>Personne n\'a encore utilisé la recherche du site. Les mots les plus tapés s\'afficheront ici : ils disent ce qui manque sur l\'accueil.</p>';
    }
    $s .= '</section><section class="carte"><h2>Comment le site compte</h2>' . $comptage . '</section></div></div>';
    g('Fréquentation', $s, 'visites', true);
}
