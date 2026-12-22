<?php
declare(strict_types=1);
// Thème « Cartel » : un en-tête clair avec la recherche, une rubrique « À la une » suivie des touches en pastilles,
// la photo en grand avec une carte blanche qui la chevauche, puis les démarches en petites tuiles, chacune avec son pictogramme.
// Il écrit son propre haut d'accueil, qui montre déjà les touches.

/** Le haut de l'accueil : la rubrique et ses pastilles, la photo et la carte du nom, puis les pages des modules en tuiles. */
function hautCartel(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $pastilles = pastillesLiens($touches, 5);
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $deja = array_column($touches, 1);
    $pages = [];
    foreach (pagesModules() as $adresse => $t) {
        if (!in_array($adresse, $deja, true)) {
            $pages[] = [$t, $adresse];
        }
    }
    $tuiles = tuilesServices($pages, 10, false);
    return '<section class="entree entree-cartel"><div class="large"><div class="cartel-tete"><p class="cartel-rubrique">Bienvenue</p>' .
        ($pastilles !== '' ? '<ul class="cartel-pastilles">' . $pastilles . '</ul>' : '') .
        '</div><div class="cartel-scene">' .
        ($ph !== '' ? '<div class="cartel-photo">' . $ph . '</div>' : '') .
        '<div class="cartel-carte"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1>' .
        guichetAccueil() .
        '</div></div></div></section>' .
        ($tuiles !== ''
            ? '<nav class="demarches-cartel" aria-labelledby="dem"><div class="large"><h2 id="dem">Mes démarches</h2><ul>' .
                $tuiles .
                '</ul></div></nav>'
            : '');
}

/** Dans l'en-tête de chaque page : la recherche, soulignée d'un trait. N'utilise que le noyau. */
function enteteCartel(): string
{
    return '<form class="tete-cartel" method="get" action="' .
        chemin('recherche') .
        '" role="search"><label class="cache" for="qc">Chercher dans le site</label><input id="qc" name="q" type="search" placeholder="Que recherchez-vous ?"><button>Chercher</button></form>';
}

return [
    'nom' => 'Cartel',
    'resume' =>
        'Un en-tête clair avec la recherche, la photo en grand sous une carte blanche, les démarches en petites tuiles.',
    'haut' => 'hautCartel',
    'inclut' => ['touches'],
    'entete' => 'enteteCartel',
    'ambiance' => false,
    'rang' => 13,
];
