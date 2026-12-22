<?php
declare(strict_types=1);
// Thème « Littoral » : les communes de bord de mer. Une grande photo panoramique qui finit en vague, le nom en lettres
// claires et espacées, le guichet décalé sur la droite, les services en lignes d'horizon plutôt qu'en tuiles.
// Sans photo, des bandes de mer aux couleurs de la commune en tiennent lieu.

/** Deux vagues superposées, au pied de la photo. La seconde prend la couleur du fond de page : la photo s'y fond. */
const VAGUES_LITTORAL =
    '<svg class="littoral-vague" viewBox="0 0 1440 90" preserveAspectRatio="none" aria-hidden="true">' .
    '<path class="v1" d="M0 46C160 14 320 14 480 40S800 76 960 56 1280 10 1440 34V90H0Z"/>' .
    '<path class="v2" d="M0 66C180 40 330 42 500 62S820 92 1000 74 1290 36 1440 56V90H0Z"/></svg>';

/** La mer sans photo : un ciel, puis trois houles, en aplats. */
const MER_LITTORAL =
    '<svg class="littoral-mer" viewBox="0 0 1440 420" preserveAspectRatio="none" aria-hidden="true">' .
    '<rect class="ciel" width="1440" height="420"/><circle class="soleil" cx="1130" cy="120" r="56"/>' .
    '<path class="h1" d="M0 230C240 196 420 256 720 228S1220 196 1440 232V420H0Z"/>' .
    '<path class="h2" d="M0 292C200 320 460 252 760 290S1240 330 1440 286V420H0Z"/>' .
    '<path class="h3" d="M0 356C260 322 520 388 820 352S1260 330 1440 362V420H0Z"/></svg>';

/** Le haut de l'accueil : la vue et sa vague, le nom et le guichet, puis les services en lignes. */
function hautLittoral(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $services = tuilesServices($touches, 10);
    return '<section class="entree entree-littoral"><div class="littoral-vue">' .
        ($ph !== '' ? $ph : MER_LITTORAL) .
        VAGUES_LITTORAL .
        '</div><div class="large littoral-pied"><div class="littoral-nom"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1></div><div class="littoral-guichet">' .
        guichetAccueil() .
        '</div></div></section>' .
        ($services !== ''
            ? '<nav class="large cap-littoral" aria-labelledby="cap"><h2 id="cap">Vos services</h2><ul>' .
                $services .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Littoral',
    'resume' =>
        'Bord de mer : une grande photo qui finit en vague, des lettres claires et espacées, les services en lignes d\'horizon.',
    'haut' => 'hautLittoral',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 16,
];
