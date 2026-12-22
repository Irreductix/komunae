<?php
declare(strict_types=1);
// Thème « Affiche » : le nom de la commune en très grand et la dernière actualité en pleine photo. L'en-tête tient sur deux lignes, comme une manchette.
// Il écrit son propre haut d'accueil, qui montre déjà les actualités et l'agenda : l'accueil ne les répète pas plus bas.

/**
 * Le haut de l'accueil : le nom en très grand, le guichet de la mairie, puis les actualités et l'agenda.
 * Sans actualité ni rendez-vous, la photo de la commune prend la place.
 */
function hautAffiche(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $journal = journalAccueil($voir);
    return '<section class="entree entree-affiche"><div class="large affiche-tete"><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1><div class="affiche-guichet">' .
        guichetAccueil() .
        '</div></div>' .
        ($journal !== ''
            ? $journal
            : (($ph = photo(reglage('photo'), '', '', 'pleine', true)) !== ''
                ? '<div class="large affiche-photo">' . $ph . '</div>'
                : '')) .
        '</section>';
}

/** Dans l'en-tête de chaque page : la date du jour et l'état de la mairie. */
function enteteAffiche(): string
{
    return '<p class="tete-date">' . h(capitale(dateFr(aujourdhui()))) . ' <span>' . h(etatMairie()) . '</span></p>';
}

return [
    'nom' => 'Affiche',
    'resume' =>
        'Le nom de la commune en très grand, la dernière actualité en pleine photo. Comme la une d\'un magazine.',
    'haut' => 'hautAffiche',
    'inclut' => ['journal'],
    'entete' => 'enteteAffiche',
    'rang' => 7,
];
