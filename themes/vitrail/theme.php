<?php
declare(strict_types=1);
// Thème « Vitrail » : la photo de la commune reste en place derrière le haut de page pendant que la page défile ;
// le nom, la recherche et deux rangées de pastilles sont au centre. Il écrit son propre haut d'accueil.

/** Le haut de l'accueil : le blason et le nom au centre, la recherche, les touches en pastilles pleines, puis les pages des modules en pastilles claires. */
function hautVitrail(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $deja = array_column($touches, 1);
    $autres = [];
    foreach (pagesModules() as $adresse => $t) {
        if (!in_array($adresse, $deja, true)) {
            $autres[] = [$t, $adresse];
        }
    }
    [$pleines, $claires] = [pastillesLiens($touches, 7), pastillesLiens($autres, 7)];
    return '<section class="entree entree-vitrail"><div class="vitrail-fond">' .
        photo(reglage('photo'), '', '', 'pleine', true) .
        '</div><div class="large">' .
        photo(reglage('blason'), '', 'vitrail-blason', 'vignette', true) .
        '<h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1><p class="vitrail-etat">' .
        h(etatMairie()) .
        '</p>' .
        rechercheTheme('qv', 'chercher-vitrail', 'Passeport, salle des fêtes, horaires…') .
        ($pleines !== '' ? '<ul class="vitrail-liens pleins">' . $pleines . '</ul>' : '') .
        ($claires !== '' ? '<ul class="vitrail-liens clairs">' . $claires . '</ul>' : '') .
        '</div></section>';
}

return [
    'nom' => 'Vitrail',
    'resume' =>
        'La photo reste en place derrière le haut de page ; au centre, le nom, la recherche et les services en pastilles.',
    'haut' => 'hautVitrail',
    'inclut' => ['touches'],
    'rang' => 9,
];
