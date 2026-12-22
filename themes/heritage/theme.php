<?php
declare(strict_types=1);
// Thème « Héritage » : les communes historiques et les cités de caractère. Une composition symétrique de beau livre :
// l'en-tête centré, le nom entre deux filets, la photo dans une arcade, le guichet d'un côté, les démarches de l'autre,
// puis un registre des services. Sans photo, l'arcade montre le blason sur la pierre.

/** Le haut de l'accueil : le nom, puis le triptyque (guichet, arcade, démarches) et le registre des autres services. */
function hautHeritage(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $blason = photo(reglage('blason'), '', 'heritage-blason', 'vignette', true);
    $proches = tuilesServices(array_slice($touches, 0, 4), 4, false);
    $deja = array_column($touches, 1);
    $reste = array_slice($touches, 4);
    foreach (pagesModules() as $adresse => $t) {
        if (!in_array($adresse, $deja, true)) {
            $reste[] = [$t, $adresse];
        }
    }
    $registre = tuilesServices($reste, 12, false);
    return '<section class="entree entree-heritage"><div class="large"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1><div class="heritage-triptyque"><div class="heritage-volet heritage-guichet"><h2>La mairie</h2>' .
        guichetAccueil() .
        '</div><div class="heritage-arcade' .
        ($ph !== '' ? '">' . $ph : ' vide">' . $blason) .
        '</div>' .
        ($proches !== ''
            ? '<nav class="heritage-volet heritage-proches" aria-labelledby="proches"><h2 id="proches">Vos démarches</h2><ul>' .
                $proches .
                '</ul></nav>'
            : '<div class="heritage-volet"></div>') .
        '</div></div></section>' .
        ($registre !== ''
            ? '<nav class="large registre-heritage" aria-labelledby="registre"><h2 id="registre">Le registre des services</h2><ul>' .
                $registre .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Héritage',
    'resume' =>
        'Cités de caractère : une composition symétrique de beau livre, la photo sous une arcade, un registre des services.',
    'haut' => 'hautHeritage',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 19,
];
