<?php
declare(strict_types=1);
// Module « Menus de la cantine », pour les communes qui en ont une. La mairie (ou la personne qui tient la cantine) écrit
// le menu de la semaine et celui de la suivante, un plat par ligne. Le site montre la semaine, met en avant le repas du jour
// et oublie de lui-même les semaines passées. Tout est gardé dans un seul réglage, « cantine ».

/** Combien de semaines à venir la mairie peut préparer, celle en cours comprise. */
const SEMAINES_CANTINE = 4;

/** Ce que la mairie a écrit : les jours où la cantine sert, les menus par semaine (lundi => [jour 1 à 5 => texte]), le mot d'information. */
function cantineReglee(): array
{
    $c = (array) reglage('cantine', []) + ['jours' => [1, 2, 4, 5], 'semaines' => [], 'info' => ''];
    // rien n'est tenu pour sûr à la relecture : le réglage peut venir d'une sauvegarde restaurée
    $semaines = [];
    foreach ((array) $c['semaines'] as $lundi => $menus) {
        foreach (jourValide((string) $lundi) ? (array) $menus : [] as $n => $m) {
            if (is_int($n) && $n >= 1 && $n <= 5 && is_string($m)) {
                $semaines[$lundi][$n] = $m;
            }
        }
    }
    return [
        'jours' => array_values(array_intersect(range(1, 5), array_map('intval', (array) $c['jours']))) ?: [1, 2, 4, 5],
        'semaines' => $semaines,
        'info' => is_string($c['info']) ? $c['info'] : '',
    ];
}

/** Le lundi de la semaine d'un jour. */
function lundiDe(string $jour): string
{
    return plus($jour, 1 - (int) date('N', strtotime($jour)));
}

/** Les plats d'un jour, un par ligne, sans ligne vide. */
function platsDuJour(string $menu): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', $menu)), fn($l) => $l !== ''));
}

/** Le menu d'un jour, ou '' s'il n'est pas écrit. */
function menuDu(string $jour): string
{
    $c = cantineReglee();
    return (string) ($c['semaines'][lundiDe($jour)][(int) date('N', strtotime($jour))] ?? '');
}

/** Une semaine de menus, jour par jour. Rend '' si rien n'est écrit pour elle. */
function semaineCantine(string $lundi, array $c): string
{
    $menus = $c['semaines'][$lundi] ?? [];
    if (!array_filter($menus, fn($m) => trim((string) $m) !== '')) {
        return '';
    }
    $s = '<ol class="menus">';
    foreach ($c['jours'] as $n) {
        $jour = plus($lundi, $n - 1);
        $plats = platsDuJour((string) ($menus[$n] ?? ''));
        $s .=
            '<li' .
            ($jour === aujourdhui() ? ' class="ce-jour"' : '') .
            '><h3><time datetime="' .
            $jour .
            '">' .
            ucfirst(dateFr($jour, true, false)) .
            '</time></h3>' .
            ($plats
                ? '<ul>' . implode('', array_map(fn($p) => '<li>' . h($p) . '</li>', $plats)) . '</ul>'
                : '<p class="note">' . (ferie($jour) ? 'Jour férié.' : 'Pas de repas ce jour-là.') . '</p>') .
            '</li>';
    }
    return $s . '</ol>';
}

/** La page des habitants. */
function cantine(): never
{
    $c = cantineReglee();
    $lundi = lundiDe(aujourdhui());
    partager('Les menus de la cantine ' . a((string) reglage('nom')) . ', cette semaine et la suivante.');
    $s = '<div class="large cantine">';
    $rien = true;
    foreach (['Cette semaine' => $lundi, 'La semaine prochaine' => plus($lundi, 7)] as $titre => $l) {
        if (($sem = semaineCantine($l, $c)) !== '') {
            $s .=
                '<section><h2>' .
                $titre .
                ' <span class="date">du ' .
                h(dateFr($l, false, false)) .
                ' au ' .
                h(dateFr(plus($l, 4), false, false)) .
                '</span></h2>' .
                $sem .
                '</section>';
            $rien = false;
        }
    }
    if ($rien) {
        $s .= '<p class="chapo">Les menus ne sont pas encore publiés pour cette semaine.</p>';
    }
    $s .=
        ($c['info'] !== ''
            ? '<section class="cantine-info"><h2>Inscription et renseignements</h2><div class="texte">' .
                texte($c['info']) .
                '</div></section>'
            : '') . '</div>';
    page('Menus de la cantine', $s, '', 'Menus de la cantine');
}

/** Le rappel de l'accueil : le repas du jour ou, à défaut, le prochain de la semaine. */
function blocCantine(): string
{
    if (!moduleActif('cantine')) {
        return '';
    }
    for ($i = 0; $i < 4; $i++) {
        $jour = plus(aujourdhui(), $i);
        if ($plats = platsDuJour(menuDu($jour))) {
            return '<aside class="large ligne-accueil cantine-une" aria-label="Menu de la cantine"><p><span class="date">À la cantine, ' .
                h($i === 0 ? 'aujourd\'hui' : ($i === 1 ? 'demain' : dateFr($jour, true, false))) .
                '</span><strong>' .
                h(implode(', ', $plats)) .
                '</strong></p><a class="suite" href="' .
                chemin('cantine') .
                '">Les menus de la semaine</a></aside>';
        }
    }
    return '';
}

/** L'écran de la mairie : les menus des semaines à venir, les jours de service, le mot d'information. */
function gCantine(bool $post): never
{
    $c = cantineReglee();
    $lundi = lundiDe(aujourdhui());
    if ($post) {
        $c['jours'] = array_values(array_filter(range(1, 5), fn($n) => champ("jour_$n") === '1')) ?: [1, 2, 4, 5];
        $c['info'] = champ('info', 2000);
        $semaines = [];
        for ($s = 0; $s < SEMAINES_CANTINE; $s++) {
            $l = plus($lundi, 7 * $s);
            foreach (range(1, 5) as $n) {
                if (($m = implode("\n", platsDuJour(champ("m{$s}_$n", 400)))) !== '') {
                    $semaines[$l][$n] = $m;
                }
            }
        }
        $c['semaines'] = $semaines; // les semaines passées ne sont pas reprises : elles s'effacent d'elles-mêmes
        regler('cantine', $c);
        montrerBloc('cantine', champ('voir_cantine') === '1');
        dire('Les menus sont enregistrés.');
        aller('gestion/cantine');
    }
    $s =
        '<p><a href="' .
        chemin('cantine') .
        '">Voir la page des habitants</a></p><form method="post" action="' .
        chemin('gestion/cantine') .
        '">' .
        champJeton() .
        '<p class="chapo">Un plat par ligne : entrée, plat, accompagnement, dessert. Laissez vide un jour sans repas.</p>';
    for ($n = 0; $n < SEMAINES_CANTINE; $n++) {
        $l = plus($lundi, 7 * $n);
        $s .=
            '<h2>' .
            ($n === 0 ? 'Cette semaine' : ($n === 1 ? 'La semaine prochaine' : 'Dans ' . $n . ' semaines')) .
            ' <small>du ' .
            h(dateFr($l, false, false)) .
            ' au ' .
            h(dateFr(plus($l, 4), false, false)) .
            '</small></h2><div class="menus-g">';
        foreach (range(1, 5) as $j) {
            $jour = plus($l, $j - 1);
            $s .=
                '<p' .
                (in_array($j, $c['jours'], true) ? '' : ' class="sans-service"') .
                "><label for=\"m{$n}_$j\">" .
                ucfirst(JOURS[$j - 1]) .
                ' ' .
                (int) substr($jour, 8) .
                (ferie($jour) ? ' <span class="facultatif">(férié)</span>' : '') .
                (in_array($j, $c['jours'], true) ? '' : ' <span class="facultatif">(pas de service)</span>') .
                "</label><textarea id=\"m{$n}_$j\" name=\"m{$n}_$j\" rows=\"5\" maxlength=\"400\">" .
                h((string) ($c['semaines'][$l][$j] ?? '')) .
                '</textarea></p>';
        }
        $s .= '</div>';
    }
    $s .=
        '<div class="deux-colonnes"><div><h2>Jours de service</h2><div class="jours-g" role="group" aria-label="Jours où la cantine sert">';
    foreach (range(1, 5) as $j) {
        $s .=
            '<label class="choix"><input type="checkbox" name="jour_' .
            $j .
            '" value="1"' .
            (in_array($j, $c['jours'], true) ? ' checked' : '') .
            '> ' .
            ucfirst(JOURS[$j - 1]) .
            '</label>';
    }
    $s .=
        '</div><p class="note">Seuls ces jours s\'affichent sur le site.</p></div><div><h2>Inscription et renseignements</h2><p><label for="info">Comment inscrire un enfant, les tarifs, qui prévenir en cas d\'absence, où lire les allergènes</label><textarea id="info" name="info" rows="5" maxlength="2000">' .
        h($c['info']) .
        '</textarea></p></div><div><h2>Sur l\'accueil</h2><label class="choix"><input type="checkbox" name="voir_cantine" value="1"' .
        (in_array('cantine', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Afficher le repas du jour sur l\'accueil</strong><small>Une ligne. Rien ne s\'affiche les jours sans menu.</small></span></label></div></div><p class="valider"><button>Enregistrer</button></p></form>';
    g('Menus de la cantine', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Menus de la cantine',
    'resume' =>
        'Pour les communes qui ont une cantine : le menu de la semaine et de la suivante, et le repas du jour sur l\'accueil.',
    'pictogramme' => 'M4 2h1.8v6h1.4V2H9v6h1.4V2h1.8v8L9.7 12.5V22H6.5v-9.5L4 10z|M15.5 2h3l2 4v8h-1.8v8h-3.2z',
    'pages' => ['cantine' => ['Menus de la cantine', pageSeule('cantine')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gCantine($post),
    'blocs' => ['cantine' => ['Repas du jour à la cantine', 'blocCantine']],
    'recherche' => fn(callable $va, string $q) => $va('cantine menu menus repas ecole restaurant scolaire dejeuner')
        ? [['cantine', 'Menus de la cantine', 'Cette semaine et la suivante.', 'École']]
        : [],
];
