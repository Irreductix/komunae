<?php
declare(strict_types=1);
// Module « Travaux et coupures » : ce qui gêne ou va gêner dans la commune. Une rue barrée, un chantier, une coupure d'eau
// ou d'électricité annoncée par le gestionnaire du réseau. Chaque avis a un début et, s'il est connu, une fin :
// il s'affiche tout seul le jour venu et disparaît tout seul une fois terminé. Tout est gardé dans un seul réglage, « travaux ».

/** Les natures d'avis : clé => [nom, mot court pour l'étiquette]. */
const NATURES_TRAVAUX = [
    'travaux' => ['Travaux', 'Travaux'],
    'route' => ['Route barrée ou déviation', 'Route barrée'],
    'eau' => ['Coupure d\'eau', 'Eau coupée'],
    'electricite' => ['Coupure d\'électricité', 'Électricité coupée'],
    'autre' => ['Autre gêne', 'À savoir'],
];

/** Combien d'avis la mairie peut garder à la fois : bien plus qu'une commune n'en a en même temps. */
const MAX_TRAVAUX = 40;

/** Tous les avis, tels que la mairie les a écrits : [id => ['nature', 'titre', 'lieu', 'debut', 'fin', 'texte']]. */
function avisTravaux(): array
{
    $l = [];
    // rien n'est tenu pour sûr à la relecture : le réglage peut venir d'une sauvegarde restaurée
    foreach ((array) reglage('travaux', []) as $id => $x) {
        $x = array_map(fn($v) => is_scalar($v) ? (string) $v : '', (array) $x) + [
            'nature' => '',
            'titre' => '',
            'lieu' => '',
            'debut' => '',
            'fin' => '',
            'texte' => '',
        ];
        if (
            is_int($id) &&
            $x['titre'] !== '' &&
            jourValide($x['debut']) &&
            ($x['fin'] === '' || jourValide($x['fin']))
        ) {
            $x['nature'] = isset(NATURES_TRAVAUX[$x['nature']]) ? $x['nature'] : 'travaux';
            $l[$id] = $x;
        }
    }
    return $l;
}

/** Les avis à montrer aux habitants, les plus proches d'abord : ['encours' => […], 'avenir' => […]]. Un avis terminé n'y figure plus. */
function travauxVisibles(): array
{
    $j = aujourdhui();
    $l = ['encours' => [], 'avenir' => []];
    foreach (avisTravaux() as $id => $x) {
        if ($x['fin'] !== '' && $x['fin'] < $j) {
            continue;
        }
        $l[$x['debut'] <= $j ? 'encours' : 'avenir'][$id] = $x;
    }
    uasort($l['encours'], fn($a, $b) => [$a['fin'] ?: '9999', $a['debut']] <=> [$b['fin'] ?: '9999', $b['debut']]);
    uasort($l['avenir'], fn($a, $b) => $a['debut'] <=> $b['debut']);
    return $l;
}

/** Les dates d'un avis, en une phrase : « du 3 au 14 mars », « le 5 mars », « depuis le 3 mars ». */
function periodeTravaux(array $x): string
{
    $court = fn(string $d) => dateFr($d, false, substr($d, 0, 4) !== date('Y'));
    if ($x['fin'] === '') {
        return ($x['debut'] <= aujourdhui() ? 'depuis le ' : 'à partir du ') . $court($x['debut']) . ', fin non connue';
    }
    if ($x['fin'] === $x['debut']) {
        return 'le ' . dateFr($x['debut'], true, substr($x['debut'], 0, 4) !== date('Y'));
    }
    $memeMois = substr($x['debut'], 0, 7) === substr($x['fin'], 0, 7);
    return 'du ' .
        ($memeMois
            ? ((int) substr($x['debut'], 8) === 1
                ? '1er'
                : (int) substr($x['debut'], 8))
            : $court($x['debut'])) .
        ' au ' .
        $court($x['fin']);
}

/** Un avis, tel qu'il se lit sur le site. */
function carteTravaux(array $x): string
{
    return '<li class="avis-t nature-' .
        $x['nature'] .
        '"><p class="etiquette">' .
        NATURES_TRAVAUX[$x['nature']][1] .
        '</p><h3>' .
        h($x['titre']) .
        '</h3><p class="date">' .
        h(capitale(periodeTravaux($x))) .
        ($x['lieu'] !== '' ? ', ' . h($x['lieu']) : '') .
        '</p>' .
        ($x['texte'] !== '' ? '<p>' . nl2br(h($x['texte'])) . '</p>' : '') .
        '</li>';
}

/** La page des habitants. */
function travaux(): never
{
    $l = travauxVisibles();
    partager(
        'Travaux, routes barrées, coupures d\'eau ou d\'électricité ' .
            a((string) reglage('nom')) .
            ' : ce qui est en cours et ce qui est annoncé.',
    );
    $s = '<div class="large travaux">';
    if (!$l['encours'] && !$l['avenir']) {
        $s .= '<p class="chapo">Rien à signaler pour le moment : ni chantier, ni coupure annoncée.</p>';
    }
    foreach (['encours' => 'En ce moment', 'avenir' => 'À venir'] as $k => $titre) {
        if ($l[$k]) {
            $s .=
                '<section aria-labelledby="t-' .
                $k .
                '"><h2 id="t-' .
                $k .
                '">' .
                $titre .
                '</h2><ul class="avis-travaux">' .
                implode('', array_map('carteTravaux', $l[$k])) .
                '</ul></section>';
        }
    }
    $s .=
        '<p class="note">Les coupures d\'eau et d\'électricité sont annoncées par les gestionnaires des réseaux : la mairie les relaie dès qu\'elle en est prévenue. ' .
        (moduleActif('signalements')
            ? 'Un souci dans la rue ? <a href="' . chemin('signaler') . '">Signalez-le</a>.'
            : 'Une question ? <a href="' . chemin('mairie#ecrire') . '">Écrivez à la mairie</a>.') .
        '</p></div>';
    page('Travaux et coupures', $s, '', 'Travaux et coupures');
}

/** Le rappel de l'accueil : ce qui gêne aujourd'hui, et ce qui commence dans la semaine. */
function blocTravaux(): string
{
    if (!moduleActif('travaux')) {
        return '';
    }
    $l = travauxVisibles();
    $proches = array_filter($l['avenir'], fn($x) => $x['debut'] <= plus(aujourdhui(), 7));
    $voir = array_slice([...array_values($l['encours']), ...array_values($proches)], 0, 3);
    if (!$voir) {
        return '';
    }
    $s =
        '<section class="large travaux-une" aria-labelledby="trv"><div class="tetiere"><h2 id="trv">Travaux et coupures</h2><a class="suite" href="' .
        chemin('travaux') .
        '">Tout voir</a></div><ul class="avis-travaux n' .
        count($voir) .
        '">';
    foreach ($voir as $x) {
        $s .= carteTravaux(['texte' => ''] + $x); // sur l'accueil, l'essentiel : quoi, où, quand
    }
    return $s . '</ul></section>';
}

/** L'écran de la mairie : la liste des avis, et le formulaire pour en écrire ou en reprendre un. */
function gTravaux(?int $id, bool $post): never
{
    $e = [];
    $tous = avisTravaux();
    if ($id !== null && !isset($tous[$id])) {
        gErreur();
    }
    $x =
        $id !== null
            ? $tous[$id]
            : ['nature' => 'travaux', 'titre' => '', 'lieu' => '', 'debut' => aujourdhui(), 'fin' => '', 'texte' => ''];
    if ($post && champ('faire') === 'retirer' && $id !== null) {
        modifierReglage('travaux', fn($l) => array_diff_key((array) $l, [$id => 0]));
        noter('Avis de travaux retiré : ' . $x['titre']);
        dire('L\'avis est retiré.');
        aller('gestion/travaux');
    }
    if ($post && champ('faire') === 'accueil') {
        montrerBloc('travaux', champ('voir_travaux') === '1');
        dire('C\'est enregistré.');
        aller('gestion/travaux');
    }
    if ($post) {
        $x = [
            'nature' => isset(NATURES_TRAVAUX[champ('nature')]) ? champ('nature') : 'travaux',
            'titre' => champ('titre', 120),
            'lieu' => champ('lieu', 120),
            'debut' => champ('debut', 10),
            'fin' => champ('fin', 10),
            'texte' => champ('texte', 1200),
        ];
        if ($x['titre'] === '') {
            $e[] = 'Donnez un titre à l\'avis.';
        }
        if (!jourValide($x['debut'])) {
            $e[] = 'Indiquez le premier jour.';
        }
        if ($x['fin'] !== '' && (!jourValide($x['fin']) || $x['fin'] < $x['debut'])) {
            $e[] = 'Le dernier jour ne peut pas être avant le premier.';
        }
        if ($id === null && count($tous) >= MAX_TRAVAUX) {
            $e[] = 'Il y a déjà ' . MAX_TRAVAUX . ' avis : retirez ceux qui sont terminés.';
        }
        if (!$e) {
            // le numéro du nouvel avis se choisit base verrouillée : deux avis écrits en même temps ne prennent pas le même
            modifierReglage(
                'travaux',
                fn($l) => [$id ?? ($l ? max(array_keys((array) $l)) : 0) + 1 => $x] + (array) $l,
            );
            noter('Avis de travaux enregistré : ' . $x['titre']);
            dire('L\'avis est enregistré.');
            aller('gestion/travaux');
        }
        http_response_code(422);
    }
    $j = aujourdhui();
    uasort($tous, fn($a, $b) => $b['debut'] <=> $a['debut']);
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('travaux') .
        '">Voir la page des habitants</a></p><h2 class="large">Les avis</h2>';
    if ($tous) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Avis</th><th scope="col">Quand</th><th scope="col">État</th><th scope="col"><span class="cache">Gestes</span></th></tr></thead><tbody>';
        foreach ($tous as $n => $t) {
            $etat =
                $t['fin'] !== '' && $t['fin'] < $j
                    ? ['eteint', 'Terminé']
                    : ($t['debut'] <= $j
                        ? ['bon', 'En cours']
                        : ['conseil', 'À venir']);
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin("gestion/travaux/$n") .
                '">' .
                h($t['titre']) .
                '</a><p class="note">' .
                NATURES_TRAVAUX[$t['nature']][0] .
                ($t['lieu'] !== '' ? ', ' . h($t['lieu']) : '') .
                '</p></th><td>' .
                h(capitale(periodeTravaux($t))) .
                '</td><td><span class="pastille-etat ' .
                $etat[0] .
                '">' .
                $etat[1] .
                '</span></td><td>' .
                bouton("gestion/travaux/$n", 'retirer', 'Retirer', 'second') .
                '</td></tr>';
        }
        $s .=
            '</tbody></table><p class="note">Un avis terminé ne s\'affiche plus sur le site. Vous pouvez le retirer d\'ici, ou le garder pour le reprendre.</p>';
    } else {
        $s .=
            '<p>Aucun avis pour le moment. Écrivez le premier ci-dessous : il s\'affichera le jour venu et s\'effacera tout seul une fois terminé.</p>';
    }
    $s .=
        '<h2>' .
        ($id !== null ? 'Reprendre l\'avis' : 'Écrire un avis') .
        '</h2><form method="post" action="' .
        chemin('gestion/travaux' . ($id !== null ? "/$id" : '')) .
        '">' .
        champJeton() .
        '<p><label for="nature">De quoi s\'agit-il</label><select id="nature" name="nature">';
    foreach (NATURES_TRAVAUX as $k => [$n]) {
        $s .= "<option value=\"$k\"" . ($x['nature'] === $k ? ' selected' : '') . '>' . $n . '</option>';
    }
    $s .=
        '</select></p><p><label for="titre">Titre</label><input id="titre" name="titre" maxlength="120" required value="' .
        h($x['titre']) .
        '" placeholder="Réfection de la chaussée, rue de l\'Église"></p><p><label for="lieu">Où <span class="facultatif">(facultatif)</span></label><input id="lieu" name="lieu" maxlength="120" value="' .
        h($x['lieu']) .
        '" placeholder="Rue de l\'Église, du n° 2 au n° 18"></p><div class="cote"><p><label for="debut">Premier jour</label><input id="debut" name="debut" type="date" required value="' .
        h($x['debut']) .
        '"></p><p><label for="fin">Dernier jour <span class="facultatif">(vide si on ne sait pas)</span></label><input id="fin" name="fin" type="date" value="' .
        h($x['fin']) .
        '"></p></div><p><label for="texte">Ce qu\'il faut savoir <span class="facultatif">(facultatif)</span></label><textarea id="texte" name="texte" rows="4" maxlength="1200" placeholder="Circulation alternée, stationnement interdit, accès riverains maintenu.">' .
        h($x['texte']) .
        '</textarea></p><p><button>Enregistrer l\'avis</button>' .
        ($id !== null ? ' <a href="' . chemin('gestion/travaux') . '">Annuler</a>' : '') .
        '</p></form><h2>Sur l\'accueil</h2><form method="post" action="' .
        chemin('gestion/travaux') .
        '">' .
        champJeton() .
        '<label class="choix"><input type="checkbox" name="voir_travaux" value="1"' .
        (in_array('travaux', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Montrer sur l\'accueil ce qui gêne en ce moment</strong><small>Trois avis au plus : ceux qui sont en cours, et ceux qui commencent dans la semaine. Rien ne s\'affiche quand il n\'y a rien.</small></span></label><p><button name="faire" value="accueil">Enregistrer</button></p></form>';
    g('Travaux et coupures', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Travaux et coupures',
    'resume' =>
        'Rue barrée, chantier, coupure d\'eau ou d\'électricité : un avis s\'affiche le jour venu et s\'efface tout seul une fois terminé.',
    'pictogramme' => 'M10 2h4l1.2 5H8.8z|M8.3 9h7.4l1.2 5H7.1z|M6.6 16h10.8l.7 3H22v3H2v-3h3.9z',
    'pages' => ['travaux' => ['Travaux et coupures', pageSeule('travaux')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gTravaux($id, $post),
    'blocs' => ['travaux' => ['Travaux et coupures en cours', 'blocTravaux']],
    'recherche' => fn(callable $va, string $q) => $va(
        'travaux chantier route barree deviation coupure eau electricite voirie',
    )
        ? [['travaux', 'Travaux et coupures', 'Ce qui est en cours et ce qui est annoncé.', 'Vie pratique']]
        : [],
];
