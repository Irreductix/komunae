<?php
declare(strict_types=1);
// Thème « Métropole » : les villes et leurs abords. Une grille à la suisse, des filets noirs, le nom en très grand sur
// toute la largeur, la photo et le guichet dans des cases, les services en panneaux numérotés comme une signalétique.
// Sans photo, la case montre une composition de formes.

/** Une composition de formes simples, pour la case de la photo quand la commune n'en a pas. */
const FORMES_METROPOLE =
    '<svg class="metro-formes" viewBox="0 0 640 360" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' .
    '<rect class="f1" width="240" height="360"/><circle class="f2" cx="240" cy="180" r="150"/>' .
    '<rect class="f3" x="400" y="0" width="120" height="180"/><path class="f4" d="M400 180h240v180z"/>' .
    '<rect class="f4" x="520" y="0" width="120" height="60"/><circle class="f1" cx="560" cy="120" r="34"/></svg>';

/** Le haut de l'accueil : la grille (nom, photo, guichet), puis les panneaux des services. */
function hautMetropole(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $services = tuilesServices($touches, 8);
    return '<section class="entree entree-metropole"><div class="large"><div class="metro-grille"><div class="metro-nom"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1></div><div class="metro-vue">' .
        ($ph !== '' ? $ph : FORMES_METROPOLE) .
        '</div><div class="metro-guichet">' .
        guichetAccueil() .
        '</div></div></div></section>' .
        ($services !== ''
            ? '<nav class="large panneaux-metro" aria-labelledby="services"><h2 id="services">Services</h2><ul>' .
                $services .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Métropole',
    'resume' =>
        'Villes et abords : une grille à filets noirs, le nom en très grand, les services en panneaux numérotés.',
    'haut' => 'hautMetropole',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 21,
];
