<?php
declare(strict_types=1);
// Thème « Onglets » : un en-tête de couleur avec la recherche, le menu en grands onglets arrondis accrochés dessous,
// le nom à côté de la photo, puis les « accès rapides » sur une bande claire. Il écrit son propre haut d'accueil.

/** Le haut de l'accueil : le nom et le guichet à gauche, la photo à droite, puis les accès rapides. */
function hautOnglets(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'moitie', true);
    $tuiles = tuilesServices($touches, 8);
    return '<section class="entree entree-onglets"><div class="large"><div class="onglets-texte"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1>' .
        guichetAccueil() .
        '</div>' .
        ($ph !== '' ? '<div class="onglets-photo">' . $ph . '</div>' : '') .
        '</div></section>' .
        ($tuiles !== ''
            ? '<nav class="rapides" aria-labelledby="rapides"><div class="large"><h2 id="rapides">Accès rapides</h2><ul>' .
                $tuiles .
                '</ul></div></nav>'
            : '');
}

/** Dans l'en-tête de chaque page : la recherche. N'utilise que le noyau : l'en-tête sert aussi hors du site public. */
function enteteOnglets(): string
{
    return '<form class="tete-chercher" method="get" action="' .
        chemin('recherche') .
        '" role="search"><label class="cache" for="qo">Chercher dans le site</label><input id="qo" name="q" type="search" placeholder="Rechercher"><button>Chercher</button></form>';
}

return [
    'nom' => 'Onglets',
    'resume' =>
        'Un en-tête de couleur avec la recherche, le menu en grands onglets arrondis, les accès rapides sur une bande claire.',
    'haut' => 'hautOnglets',
    'inclut' => ['touches'],
    'entete' => 'enteteOnglets',
    'rang' => 12,
];
