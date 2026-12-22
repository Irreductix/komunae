<?php
declare(strict_types=1);
// Thème « Belvédère » : la photo de la commune sur tout l'écran, le blason, le nom et la recherche à son pied,
// et une découpe en pointe qui mène à la suite. Il écrit son propre haut d'accueil, qui montre déjà les touches.

/** Le haut de l'accueil : la photo en fond, puis le blason, le nom, l'état de la mairie, la recherche et les touches en pastilles. */
function hautBelvedere(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $pastilles = pastillesLiens($touches, 6);
    return '<section class="entree entree-belvedere">' .
        photo(reglage('photo'), '', 'fond-une', 'pleine', true) .
        '<div class="large">' .
        photo(reglage('blason'), '', 'belvedere-blason', 'vignette', true) .
        '<h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1><p class="belvedere-etat">' .
        h(etatMairie()) .
        '</p>' .
        rechercheTheme('qb', 'chercher-belvedere', 'Je recherche…') .
        ($pastilles !== '' ? '<ul class="belvedere-touches">' . $pastilles . '</ul>' : '') .
        '</div></section>';
}

return [
    'nom' => 'Belvédère',
    'resume' =>
        'La photo de la commune sur tout l\'écran, le nom et la recherche à son pied, une découpe en pointe vers la suite.',
    'haut' => 'hautBelvedere',
    'inclut' => ['touches'],
    'rang' => 8,
];
