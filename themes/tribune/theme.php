<?php
declare(strict_types=1);
// Thème « Tribune » : une barre de liens utiles tout en haut, un menu en capitales, la photo en large avec un panneau
// de couleur posé dessus, puis les services dans une bande « En un clic ». Il écrit son propre haut d'accueil.

/** Le haut de l'accueil : la photo en large, le panneau de couleur avec le nom et le guichet, puis la bande des services. */
function hautTribune(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $tuiles = tuilesServices($touches, 8);
    return '<section class="entree entree-tribune">' .
        photo(reglage('photo'), '', 'fond-une', 'pleine', true) .
        '<div class="tribune-panneau"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1>' .
        guichetAccueil() .
        '</div></section>' .
        ($tuiles !== ''
            ? '<nav class="en-un-clic" aria-labelledby="clic"><div class="large"><h2 id="clic">En un clic</h2><ul>' .
                $tuiles .
                '</ul></div></nav>'
            : '');
}

/** Dans l'en-tête de chaque page : la barre des liens utiles. N'utilise que le noyau : l'en-tête sert aussi hors du site public. */
function enteteTribune(): string
{
    $s = '';
    foreach (
        ['mairie' => 'Horaires et contact', 'recherche' => 'Recherche', 'accessibilite' => 'Accessibilité']
        as $u => $t
    ) {
        $s .= '<li><a href="' . chemin($u) . '">' . $t . '</a></li>';
    }
    return '<ul class="tete-utiles">' . $s . '</ul>';
}

return [
    'nom' => 'Tribune',
    'resume' =>
        'Une barre de liens utiles, un menu en capitales, un panneau de couleur posé sur la photo, les services « en un clic ».',
    'haut' => 'hautTribune',
    'inclut' => ['touches'],
    'entete' => 'enteteTribune',
    'rang' => 10,
];
