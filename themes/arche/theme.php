<?php
declare(strict_types=1);
// Thème « Arche » : la photo sous une grande courbe, le nom dans une carte arrondie qui la chevauche,
// puis les « accès directs » en tuiles rondes à pictogramme. Tout est arrondi. Il écrit son propre haut d'accueil.

/** Le haut de l'accueil : la photo en arche, la carte du nom et du guichet, puis les accès directs. */
function hautArche(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $tuiles = tuilesServices($touches, 12);
    return '<section class="entree entree-arche"><div class="arche-photo">' .
        photo(reglage('photo'), '', '', 'pleine', true) .
        '</div><div class="arche-carte"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1>' .
        guichetAccueil() .
        '</div></section>' .
        ($tuiles !== ''
            ? '<nav class="large acces-directs" aria-labelledby="directs"><h2 id="directs">Accès directs</h2><ul>' .
                $tuiles .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Arche',
    'resume' =>
        'La photo sous une grande courbe, des cartes et des boutons tout en rondeur, les accès directs en tuiles.',
    'haut' => 'hautArche',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 11,
];
