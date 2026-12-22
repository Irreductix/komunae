<?php
declare(strict_types=1);
// Thème « Portail » : une grande recherche, la mairie à côté, et tous les services en tuiles. L'en-tête est blanc, avec sa recherche.
// Il écrit son propre haut d'accueil, qui montre déjà les touches : l'accueil ne les répète pas.

/**
 * Le haut de l'accueil : le nom, la recherche, le guichet de la mairie, puis les services en tuiles.
 * Les tuiles sont les touches choisies par la mairie, suivies des pages des modules allumés qui n'y sont pas déjà.
 */
function hautPortail(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $s =
        '<section class="entree entree-portail"><div class="large"><div class="entree-texte"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1><form class="chercher-une" method="get" action="' .
        chemin('recherche') .
        '" role="search"><label for="qu">Que cherchez-vous ?</label><div><input id="qu" name="q" type="search" placeholder="Passeport, salle des fêtes, horaires…"><button>Chercher</button></div></form></div><div class="carte-guichet">' .
        guichetAccueil() .
        '</div></div></section>';
    $deja = array_column($touches, 1);
    foreach (pagesModules() as $adresse => $t) {
        if (!in_array($adresse, $deja, true)) {
            $touches[] = [$t, $adresse];
        }
    }
    $touches = array_slice($touches, 0, 14);
    if (!$touches) {
        return $s;
    }
    $s .= '<nav class="large services" aria-label="Services"><ul>';
    foreach ($touches as [$t, $u]) {
        $dehors = str_starts_with($u, 'https://');
        $s .=
            '<li><a href="' .
            ($dehors ? h($u) . '" rel="noopener' : chemin($u)) .
            '">' .
            icone(pictoDeLaPage($u)) .
            '<span>' .
            h($t) .
            '</span></a></li>';
    }
    return $s . '</ul></nav>';
}

/** Dans l'en-tête des autres pages : la recherche, toujours sous la main. */
function entetePortail(): string
{
    return '<form class="tete-recherche" method="get" action="' .
        chemin('recherche') .
        '" role="search"><label class="cache" for="qt">Chercher dans le site</label><input id="qt" name="q" type="search" placeholder="Chercher dans le site"><button>Chercher</button></form>';
}

return [
    'nom' => 'Portail',
    'resume' => 'Une grande recherche et tous les services en tuiles, comme sur le site d\'une grande ville.',
    'haut' => 'hautPortail',
    'inclut' => ['touches'],
    'entete' => 'entetePortail',
    'rang' => 6,
];
