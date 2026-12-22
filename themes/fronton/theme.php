<?php
declare(strict_types=1);
// Thème « Fronton » : le nom de la commune au centre de l'en-tête, en lettres à empattements, entre deux filets ; un menu
// centré dont chaque rubrique a sa couleur ; la photo sur toute la largeur, taillée en facettes, avec des éclats de
// couleur ; le guichet de la mairie sur un aplat teinté ; les services en tuiles.
// Il écrit son propre haut d'accueil, qui montre déjà les touches.

/** Le haut de l'accueil : la photo taillée en facettes, le guichet de la mairie dessous, puis les services en tuiles. Le nom, déjà en grand dans l'en-tête, n'est pas répété à l'écran. */
function hautFronton(array $touches, array $voir): string
{
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $tuiles = tuilesServices($touches, 12);
    return '<section class="entree entree-fronton"><h1 class="cache">' .
        h((string) reglage('nom')) .
        '</h1>' .
        ($ph !== ''
            ? '<div class="fronton-scene"><div class="fronton-photo">' . $ph . '</div></div>'
            : '<div class="fronton-scene sans-photo"></div>') .
        '<div class="fronton-aplat"><div class="large fronton-texte">' .
        guichetAccueil() .
        '</div></div></section>' .
        ($tuiles !== ''
            ? '<nav class="large tuiles-fronton" aria-labelledby="services"><h2 id="services">Services</h2><ul>' .
                $tuiles .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Fronton',
    'resume' =>
        'Le nom au centre, en lettres à empattements, un menu aux couleurs de chaque rubrique, la photo sur toute la largeur, taillée en facettes.',
    'haut' => 'hautFronton',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 14,
];
