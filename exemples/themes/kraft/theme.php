<?php
declare(strict_types=1);
// Thème d'exemple « Kraft » : papier brun, encre sombre, angles nets. Il sert de modèle.
// Pour écrire le vôtre : copiez ce dossier dans themes/, donnez-lui un nom en minuscules, puis changez sa feuille de style.
// Un thème tient en trois fichiers : celui-ci, qui le déclare ; style.css, ses règles ; vignette.css, son aperçu dans la page Apparence.
// Aucun fichier du cœur n'est à toucher. Le contrat complet est dans CONTRIBUER.md.

/** Ce que ce thème ajoute à l'en-tête de chaque page : la date du jour. N'y utilisez que les fonctions du noyau et de app/vue.php. */
function enteteKraft(): string
{
    return '<p class="kraft-date">' . h(capitale(dateFr(aujourdhui()))) . '</p>';
}

return [
    'nom' => 'Kraft',
    'resume' => 'Papier brun, encre sombre, angles nets. Un thème d\'exemple, à copier pour écrire le vôtre.',
    'entete' => 'enteteKraft', // facultatif
    'ambiance' => false, //      ce thème a son propre fond : l'ambiance choisie par la mairie ne s'y applique pas
    'rang' => 90, //             sa place dans la page Apparence
    // Pour disposer l'accueil autrement, déclarez aussi « haut » : une fonction(array $touches, array $voir) qui rend le haut de la page.
    // Voyez themes/portail/theme.php et themes/affiche/theme.php.
];
