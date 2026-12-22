<?php
declare(strict_types=1);
// Thème « Latéral » : le menu en colonne à gauche, fixe, avec l'état de la mairie en bas. Le contenu, clair, prend tout le reste.
// Il garde le haut de page d'origine et ajoute à l'en-tête de chaque page le guichet de la mairie.

/** Sous le menu en colonne : la mairie est-elle ouverte, son téléphone, ses horaires. */
function enteteLateral(): string
{
    $tel = (string) reglage('telephone');
    return '<div class="tete-guichet"><p>' .
        h(etatMairie()) .
        '</p>' .
        ($tel !== '' ? '<a href="tel:' . h(str_replace(' ', '', $tel)) . '">' . h($tel) . '</a>' : '') .
        '<a href="' .
        chemin('mairie') .
        '">Horaires et contact</a></div>';
}

return [
    'nom' => 'Latéral',
    'resume' =>
        'Le menu en colonne à gauche, toujours sous la main, avec l\'état de la mairie. Le contenu prend tout le reste.',
    'entete' => 'enteteLateral',
    'rang' => 5,
];
