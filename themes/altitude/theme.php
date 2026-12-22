<?php
declare(strict_types=1);
// Thème « Altitude » : les communes de montagne. En-tête d'ardoise, grande photo coupée en biais, le nom en lettres
// étroites et hautes posé à cheval sur la coupe, des courbes de niveau, les services en blocs à coin coupé.
// Sans photo, l'ardoise et ses courbes de niveau en tiennent lieu.

/** Des courbes de niveau, comme sur une carte au vingt-cinq millième : un dessin fait pour ce thème. */
const COURBES_ALTITUDE =
    '<svg class="altitude-courbes" viewBox="0 0 600 420" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' .
    '<path d="M-20 330C60 300 90 240 170 232S300 270 360 210 470 90 640 120"/>' .
    '<path d="M-20 374C80 340 110 292 190 284S330 312 396 256 500 150 640 170"/>' .
    '<path d="M-20 284C40 258 74 190 152 180S270 222 322 160 440 30 640 68"/>' .
    '<path d="M-20 236C30 214 56 144 134 130S240 170 284 112 392-20 640 14"/>' .
    '<path d="M-20 420C110 384 140 344 216 338S360 356 432 302 530 210 640 222"/>' .
    '<path d="M196 96c34-12 62 8 50 34s-56 44-84 30-8-50 34-64Z"/>' .
    '<path d="M404 352c28-24 78-22 82 2s-30 40-66 40-40-20-16-42Z"/></svg>';

/** Le haut de l'accueil : la photo coupée en biais, le bloc du nom à cheval sur la coupe, puis le guichet et les services. */
function hautAltitude(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $services = tuilesServices($touches, 8);
    return '<section class="entree entree-altitude"><div class="altitude-vue">' .
        ($ph !== '' ? $ph : COURBES_ALTITUDE) .
        '</div><div class="large altitude-pied"><div class="altitude-nom">' .
        COURBES_ALTITUDE .
        '<h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1></div><div class="altitude-guichet">' .
        guichetAccueil() .
        '</div></div></section>' .
        ($services !== ''
            ? '<nav class="large acces-altitude" aria-labelledby="acces"><h2 id="acces">Accès directs</h2><ul>' .
                $services .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Altitude',
    'resume' =>
        'Montagne : en-tête d\'ardoise, photo coupée en biais, titres hauts et serrés, courbes de niveau, blocs à coin coupé.',
    'haut' => 'hautAltitude',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 17,
];
