<?php
declare(strict_types=1);
// Thème « Sylve » : les communes forestières et les parcs naturels. Des lettres arrondies, la photo découpée comme une
// clairière, des aplats au contour irrégulier, une lisière qui ouvre sur une bande profonde où sont les services.
// Sans photo, la clairière montre le blason.

/** Une lisière : un bord irrégulier, dessiné à la main, entre la page claire et la bande des services. */
const LISIERE_SYLVE =
    '<svg class="sylve-lisiere" viewBox="0 0 1440 70" preserveAspectRatio="none" aria-hidden="true">' .
    '<path d="M0 70V38C36 30 52 12 92 18S150 46 196 38 262 6 318 12 372 44 430 40 500 14 556 22 612 50 676 42 742 4 812 10 866 40 926 36 1000 10 1058 20 1112 48 1176 40 1236 8 1300 14 1356 42 1398 36 1430 28 1440 32V70Z"/></svg>';

/** Le haut de l'accueil : le nom et le guichet, la clairière en regard, puis la lisière et les services. */
function hautSylve(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $blason = photo(reglage('blason'), '', '', 'vignette', true);
    $services = tuilesServices($touches, 10);
    return '<section class="entree entree-sylve"><div class="large sylve-une"><div class="sylve-texte"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1>' .
        guichetAccueil() .
        '</div><div class="sylve-clairiere' .
        ($ph !== '' ? '"><div class="sylve-vue">' . $ph : ' vide"><div class="sylve-vue">' . $blason) .
        '</div></div></div>' .
        ($services !== ''
            ? LISIERE_SYLVE .
                '<nav class="sylve-sentier" aria-labelledby="sentier"><div class="large"><h2 id="sentier">Par ici</h2><ul>' .
                $services .
                '</ul></div></nav>'
            : '') .
        '</section>';
}

return [
    'nom' => 'Sylve',
    'resume' =>
        'Forêts et parcs naturels : lettres arrondies, la photo en clairière, des contours irréguliers et une lisière.',
    'haut' => 'hautSylve',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 20,
];
