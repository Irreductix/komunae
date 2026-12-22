<?php
declare(strict_types=1);
// Les pages que voient les habitants : l'aiguillage, l'accueil et les actualités. Le reste est rangé par sujet, dans public-nom.php.

foreach (['mairie', 'conseil', 'salles', 'pages', 'unes'] as $sujet) {
    require_once __DIR__ . "/public-$sujet.php";
}

const VISIBLE = 'publie=1 AND (debut IS NULL OR debut<=:j) AND (fin IS NULL OR fin>=:j)';

function site(array $v, bool $post): never
{
    [$p, $q] = [$v[0], $v[1] ?? null];
    if ($p === 'robots.txt' && !$post) {
        robots();
    }
    if (!enLigne() && !compte()) {
        bientot();
    }
    if (!$post && $q === null) {
        match ($p) {
            'sitemap.xml' => planDuSite(),
            'actualites.xml' => filActus(),
            'agenda.ics' => agendaIcs(
                is_string($_GET['e'] ?? null) && ctype_digit($_GET['e']) ? (int) $_GET['e'] : null,
            ),
            'recherche' => recherche(),
            default => null,
        };
    }
    siteModules($v, $post);
    if ($post && $p === 'salles' && $q !== null && count($v) === 2) {
        demanderSalle($q);
    }
    if ($post && $p === 'mairie') {
        ecrireMairie();
    }
    if ($post) {
        erreur(405, 'Action impossible');
    }
    if (count($v) > 2) {
        introuvable();
    }
    if ($q === null) {
        match ($p) {
            '' => accueil(),
            'actualites' => actualites(),
            'mairie' => mairie(),
            'conseil' => conseil(),
            'salles' => louer(),
            'salle' => aller('salles'),
            'vie-pratique' => rubrique('vie-pratique', 'Vie pratique'),
            'village' => rubrique('village', 'Le village'),
            'mentions' => mentions(),
            'accessibilite' => accessibilite(),
            default => introuvable(),
        };
    }
    if ($p === 'actualites' && ctype_digit($q)) {
        article((int) $q);
    }
    if (in_array($p, ['vie-pratique', 'village'], true)) {
        fiche($p, $q);
    }
    if ($p === 'salles') {
        salle($q);
    }
    if ($p === 'acte' && ctype_digit($q)) {
        acte((int) $q);
    }
    if (
        $p === 'document' &&
        preg_match('/^[a-f0-9]{20}\.pdf$/D', $q) &&
        ($doc = ligne('SELECT * FROM documents WHERE nom=?', [$q]))
    ) {
        envoyerPdf($q, $doc['titre'] ?: 'document');
    } // seuls les documents joints à un texte se lisent ici
    if ($p === 'pv' && ctype_digit($q)) {
        pv((int) $q);
    }
    introuvable();
}

/* ---------- Accueil et actualités ---------- */

function agenda(int $n): array
{
    return lignes(
        "SELECT * FROM articles WHERE type='evenement' AND publie=1 AND " .
            paru() .
            " AND jour>=? ORDER BY jour, heure LIMIT $n",
        [aujourdhui()],
    );
}
function listeAgenda(array $l): string
{
    if (!$l) {
        return '<p>Rien de prévu pour le moment.</p>';
    }
    $s = '<ul class="agenda">';
    foreach ($l as $e) {
        $quand =
            ucfirst(JOURS[date('N', strtotime($e['jour'])) - 1]) .
            ($e['heure'] ? ' à ' . heureFr($e['heure']) : '') .
            ($e['lieu'] ? ', ' . $e['lieu'] : '');
        $s .=
            '<li><time datetime="' .
            h($e['jour']) .
            '"><b>' .
            (int) substr($e['jour'], 8) .
            '</b> ' .
            MOIS[(int) substr($e['jour'], 5, 2)] .
            '</time>' .
            '<div><a href="' .
            chemin("actualites/$e[id]") .
            '">' .
            h($e['titre']) .
            '</a><p>' .
            h($quand) .
            '</p></div></li>';
    }
    return $s . '</ul>';
}
function telephone(string $classe = ''): string
{
    $t = reglage('telephone');
    return $t ? '<a class="' . $classe . '" href="tel:' . h(str_replace(' ', '', $t)) . '">' . h($t) . '</a>' : '';
}
function adresse(): string
{
    return '<address>' . h(reglage('adresse')) . '<br>' . h(reglage('cp') . ' ' . reglage('nom')) . '</address>';
}

function accueil(): never
{
    $voir = sectionsAccueil();
    $t = themeCourant();
    $touches = touchesAccueil();
    // le haut de l'accueil : celui du thème s'il en écrit un, sinon la commune sur sa carte. Puis les touches, si le thème ne les a pas déjà montrées.
    // si le haut de page d'un thème s'arrête sur une erreur, l'accueil prend celui d'origine
    $haut = $t['haut'] ? sansCasser('thème ' . theme(), fn() => (string) $t['haut']($touches, $voir), null) : null;
    if ($haut === null) {
        [$haut, $t['inclut']] = [uneClassique(), []];
    }
    $s = $haut . (in_array('touches', $t['inclut'], true) ? '' : touchesEnLigne($touches));
    $s .= emplacement('accueil'); // ce qu'un module annonce dès l'accueil : une consultation en cours, par exemple
    // les blocs de l'accueil, dans l'ordre choisi par la mairie (Apparence). Actualités et agenda vont ensemble, côte à côte.
    $blocs = [
        'semaine' => fn() => semaine(),
        'journal' => fn() => in_array('journal', $t['inclut'], true) ? '' : journalAccueil($voir), // un thème peut les avoir déjà mis en haut de page
        'village' => fn() => villageAccueil(),
        'mot' => fn() => blocMot(),
        'encarts' => fn() => blocEncarts(),
        'numeros' => fn() => blocNumeros(),
    ];
    foreach (blocsDesModules() as $k => [, $f, $module]) {
        $blocs[$k] = fn() => moduleActif($module) ? sansCasser($module, fn() => (string) $f()) : ''; // les blocs des modules allumés
    }
    foreach (array_unique(array_map(fn($k) => $k === 'actus' || $k === 'agenda' ? 'journal' : $k, $voir)) as $k) {
        $s .= isset($blocs[$k]) ? $blocs[$k]() : '';
    }
    page('', $s);
}
/** Les dernières actualités et ce qui est à venir : côte à côte quand les deux sont montrés. */
function journalAccueil(array $voir): string
{
    $s = '';
    $a = lignes("SELECT * FROM articles WHERE type='actu' AND " . VISIBLE . ' ORDER BY cree DESC, id DESC LIMIT 5', [
        'j' => aujourdhui(),
    ]);
    $ag = in_array('agenda', $voir, true) ? agenda(5) : [];
    $deux = $a && $ag && in_array('actus', $voir, true); // actualités et agenda côte à côte
    if ($deux) {
        $s .= '<div class="large journal">';
    }
    if ($a && in_array('actus', $voir, true)) {
        $k = array_key_first(array_filter($a, fn($x) => $x['image']) ?: [0]) ?? 0;
        $s .=
            '<section class="' .
            ($deux ? '' : 'large ') .
            'actus" aria-labelledby="actu"><div class="tetiere"><h2 id="actu">Actualités</h2><a class="suite" href="' .
            chemin('actualites') .
            '">Toutes les actualités</a></div><div class="a-la-une">' .
            carteActu($a[$k], true) .
            '</div><div class="autres">';
        foreach ($a as $i => $x) {
            if ($i !== $k) {
                $s .= carteActu($x);
            }
        }
        $s .= '</div></section>';
    }
    if ($ag) {
        $s .=
            ($deux ? '<div class="flanc">' : '') .
            '<section class="' .
            ($deux ? 'prochains' : 'large prochains') .
            '" aria-labelledby="ag"><h2 id="ag">À venir</h2>' .
            listeAgenda($ag) .
            '</section>' .
            ($deux
                ? '<section class="signaler" aria-labelledby="sig"><h2 id="sig">Une question, un souci dans la rue ?</h2>' .
                    (emplacement('souci') ?:
                        '<p>Votre message arrive directement au secrétariat, qui vous répond par courriel.</p><p><a class="btn" href="' .
                            chemin('mairie#ecrire') .
                            '">Écrire à la mairie</a></p>') .
                    '</section></div></div>'
                : '');
    }

    return $s;
}
/** Le village en chiffres, et ses pages illustrées. */
function villageAccueil(): string
{
    $nom = reglage('nom');
    $s = '';
    $v = lignes(
        "SELECT * FROM pages WHERE rubrique='village' AND brouillon=0 AND image IS NOT NULL ORDER BY ordre LIMIT 4",
    );
    $chiffre = fn($n) => number_format((float) $n, 0, ',', "\u{a0}");
    $c = reglage('carte');
    $s .=
        '<section class="large village" aria-labelledby="vil"><h2 id="vil"' .
        (reglage('population')
            ? '><span class="compte">' .
                $chiffre(reglage('population')) .
                '</span> habitants' .
                (reglage('surface')
                    ? ' sur <span class="compte">' . $chiffre(reglage('surface')) . '</span> hectares'
                    : '')
            : '>' . h($nom)) .
        '</h2>';
    if ($c && reglage('epci')) {
        $s .=
            '<p>' .
            h($nom) .
            ' est l\'une des ' .
            count($c['formes']) .
            ' communes de la ' .
            h(preg_replace('/^Communauté/u', 'communauté', reglage('epci')['nom'])) .
            '.</p>';
    }
    if ($v) {
        $s .= '<ul class="vues">';
        foreach ($v as $g) {
            $s .=
                '<li><a href="' .
                chemin("village/$g[slug]") .
                '">' .
                vue($g['image']) .
                '<span>' .
                h($g['titre']) .
                '</span></a></li>';
        }
        $s .= '</ul>';
    }
    return $s . '</section>';
}
/** Sept jours d'un coup d'œil : quand la mairie est ouverte, ce qui se passe au village. */
function semaine(): string
{
    $hor = reglage('horaires') ?: [];
    $min = fn(string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    [$de, $a] = [8 * 60, 20 * 60];
    foreach ($hor as $j) {
        foreach ($j as [$d, $f]) {
            $de = min($de, $min($d));
            $a = max($a, $min($f));
        }
    }
    $x = fn(int $m) => round((($m - $de) / ($a - $de)) * 240, 1);
    $s = '<section class="large semaine" aria-labelledby="sem"><h2 id="sem">Les sept prochains jours</h2><ol>';
    for ($i = 0; $i < 7; $i++) {
        $jour = plus(aujourdhui(), $i);
        $n = (int) date('N', strtotime($jour)) - 1;
        $p = $hor[$n] ?? [];
        $s .=
            '<li' .
            ($i === 0 ? ' class="ce-jour"' : '') .
            '><h3><span>' .
            ($i === 0 ? 'Aujourd\'hui' : ucfirst(JOURS[$n])) .
            '</span> <b>' .
            (int) substr($jour, 8) .
            '</b></h3><svg viewBox="0 0 240 14" preserveAspectRatio="none" aria-hidden="true"><rect class="piste" width="240" height="14"/>';
        foreach ($p as [$d, $f]) {
            $s .=
                '<rect class="ouvert" x="' .
                $x($min($d)) .
                '" width="' .
                round($x($min($f)) - $x($min($d)), 1) .
                '" height="14"/>';
        }
        if ($i === 0 && ($m = $min(date('H:i'))) > $de && $m < $a) {
            $s .= '<rect class="maintenant" x="' . ($x($m) - 1.5) . '" width="3" height="14"/>';
        }
        $s .=
            '</svg><p class="heures">' .
            ($p ? implode('<br>', array_map(fn($q) => heureFr($q[0]) . ' à ' . heureFr($q[1]), $p)) : 'Mairie fermée') .
            '</p>';
        foreach (
            lignes(
                "SELECT id, titre, heure FROM articles WHERE type='evenement' AND publie=1 AND " .
                    paru() .
                    ' AND jour=? ORDER BY heure',
                [$jour],
            )
            as $e
        ) {
            $s .=
                '<p class="fait"><a href="' .
                chemin("actualites/$e[id]") .
                '">' .
                h($e['titre']) .
                '</a>' .
                ($e['heure'] ? ' <span>' . heureFr($e['heure']) . '</span>' : '') .
                '</p>';
        }
        foreach (lignes('SELECT heure FROM seances WHERE reprise=0 AND jour=?', [$jour]) as $e) {
            $s .=
                '<p class="fait"><a href="' .
                chemin('conseil') .
                '">Conseil municipal</a>' .
                ($e['heure'] ? ' <span>' . heureFr($e['heure']) . '</span>' : '') .
                '</p>';
        }
        $s .= '</li>';
    }
    return $s . '</ol></section>';
}
/** Une publication venue de la communauté de communes est signée : le maire reste responsable de ce que publie sa mairie. */
function signature(array $x): string
{
    return $x['reseau'] ?? null ? ', ' . (reglage('reseau')['nom'] ?? 'communauté de communes') : '';
}
function carteActu(array $x, bool $grande = false): string
{
    return '<article class="actu' .
        ($grande ? ' premiere' : '') .
        '">' .
        vue($x['image']) .
        '<div><h3><a href="' .
        chemin("actualites/$x[id]") .
        '">' .
        h($x['titre']) .
        '</a></h3><p>' .
        h(extrait($x['texte'], $grande ? 220 : 120)) .
        '</p><p class="date">' .
        h(dateFr($x['cree'], false) . signature($x)) .
        '</p></div></article>';
}
function actualites(): never
{
    $l = lignes("SELECT * FROM articles WHERE type='actu' AND " . VISIBLE . ' ORDER BY cree DESC, id DESC LIMIT 60', [
        'j' => aujourdhui(),
    ]);
    page(
        'Actualités',
        '<div class="large fil-actus"><section aria-labelledby="toutes-a"><h2 id="toutes-a" class="cache">Les dernières actualités</h2>' .
            implode('', array_map('carteActu', $l)) .
            ($l ? '' : '<p>Pas d\'actualité pour le moment.</p>') .
            '</section><section class="cote" aria-labelledby="ag"><h2 id="ag">À venir</h2>' .
            listeAgenda($ag = agenda(30)) .
            ($ag
                ? '<p class="note"><a href="' . chemin('agenda.ics') . '">Ajouter ces dates à mon agenda</a></p>'
                : '') .
            '</section></div>',
        'actualites',
    );
}
function article(int $id): never
{
    $x = ligne('SELECT * FROM articles WHERE id=:i AND ' . VISIBLE, ['i' => $id, 'j' => aujourdhui()]);
    $avant = '';
    if (
        !$x &&
        !reglage('apercu') &&
        compte() &&
        ($x = ligne("SELECT * FROM articles WHERE id=? AND type<>'alerte'", [$id]))
    ) {
        // la mairie relit ce qui n'est pas encore en ligne
        $avant =
            '<p class="pas-en-ligne" role="status"><strong>' .
            ((int) $x['publie'] === 1 && $x['debut'] > aujourdhui()
                ? 'En ligne à partir du ' . h(dateFr($x['debut'], false)) . '.'
                : 'Pas encore en ligne.') .
            '</strong> Vous seul voyez cette page. <a href="' .
            chemin("gestion/publier/$id") .
            '">Reprendre</a></p>';
    }
    if (!$x) {
        introuvable();
    }
    if ($x['type'] === 'evenement') {
        $d =
            '<p class="rendez-vous"><strong>' .
            h(ucfirst(dateFr($x['jour'])) . ($x['heure'] ? ' à ' . heureFr($x['heure']) : '')) .
            '</strong>' .
            ($x['lieu'] ? '<br>' . h($x['lieu']) : '') .
            '</p><p><a href="' .
            chemin("agenda.ics?e=$id") .
            '">Ajouter à mon agenda</a></p>';
    } else {
        $d = '<p class="date">Publié le ' . h(dateFr($x['cree'], false) . signature($x)) . '</p>';
    }
    $a = lignes(
        'SELECT id, titre FROM articles WHERE id<>:i AND type=:t AND ' .
            VISIBLE .
            " AND (type='actu' OR jour>=:j) ORDER BY CASE WHEN type='actu' THEN -id ELSE julianday(jour) END LIMIT 5",
        ['i' => $id, 't' => $x['type'], 'j' => aujourdhui()],
    );
    partager(extrait($x['texte'], 200));
    page(
        $x['titre'],
        '<div class="large corps"><div class="propos">' .
            $avant .
            $d .
            texte($x['texte']) .
            '</div>' .
            aussi(
                $x['type'] === 'actu' ? 'Autres actualités' : 'À venir aussi',
                array_map(fn($y) => ["actualites/$y[id]", $y['titre']], $a),
            ) .
            '</div>',
        'actualites',
        '<a href="' . chemin('actualites') . '">Actualités</a>',
        $x['image'],
    );
}
/** Colonne de droite des pages de lecture. */
function aussi(string $titre, array $l): string
{
    if (!$l) {
        return '';
    }
    return '<nav class="aussi" aria-labelledby="aussi"><h2 id="aussi">' .
        h($titre) .
        '</h2><ul>' .
        implode('', array_map(fn($x) => '<li><a href="' . chemin($x[0]) . '">' . h($x[1]) . '</a></li>', $l)) .
        '</ul></nav>';
}
