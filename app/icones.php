<?php
declare(strict_types=1);
// Les pictogrammes de l'espace mairie. Ils sont dessinés pour KOMUNÆ, dans l'esprit de son logo : des formes pleines,
// taillées à 45 degrés comme une pierre, sans trait fin ni angle arrondi. Chacun tient dans une grille de 24 points.

/**
 * Le dessin de chaque pictogramme : un ou plusieurs tracés pleins, séparés par « | ».
 * Un tracé qui commence par « * » a des évidements : ce qui est recouvert un nombre pair de fois reste vide.
 * Pour en ajouter un : rester sur des coordonnées entières ou en demi-points, garder au moins un pan coupé,
 * et laisser 1,5 à 2 points de vide entre deux pleins, sinon le dessin se bouche en petite taille.
 */
const ICONES = [
    // la barre du haut
    'sombre' => 'M9 3h5l-2.5 3.5V11l3.5 3.5h5.5L18 19l-5 2.5-5-1L4 17l-1.5-5L4 7z',
    'clair' =>
        'M10 7h4l3 3v4l-3 3h-4l-3-3v-4z|M11 1h2v4h-2z|M11 19h2v4h-2z|M1 11h4v2H1z|M19 11h4v2h-4z|M3.5 5 5 3.5 8 6.5 6.5 8z|M16 6.5l3-3L20.5 5l-3 3z|M3.5 19l3-3L8 17.5l-3 3z|M16 17.5l1.5-1.5 3 3-1.5 1.5z',
    'mode' => 'M3 3h8v8H3z|M13 3h8v8h-8z|M3 13h8v8H3z|M17 13l4 4-4 4-4-4z',
    'sortir' => '*M3 3h11v5h-2.5V5.5H5.5v13h6V16H14v5H3z|M9 10.5h7V7l6 5-6 5v-3.5H9z',
    // le menu de tous les jours
    'accueil' => 'M12 2 22 10.5V22h-7v-7H9v7H2V10.5z',
    'publications' => 'M16 2l6 6-2.3 2.3-6-6z|M12.5 5.5l6 6L9 21H3v-6z',
    'conseil' =>
        'M12 2 22 7.5V10H2V7.5z|M4 11.5h3.5V18H4z|M10.25 11.5h3.5V18h-3.5z|M16.5 11.5H20V18h-3.5z|M2 19.5h20V22H2z',
    'salle' => '*M12 1l5.5 3v6L12 13 6.5 10V4zM10.2 5.2h3.6v3.6h-3.6z|M10.4 14h3.2v2h3.4v2.6h-3.4v1.4h2.4v2.5h-5.6z',
    'messages' => 'M2 5h20l-10 7.2z|M2 7.8l10 7.2 10-7.2V19H2z',
    'modules' => 'M8 3h8l1 1v3h-2.2V5.2H9.2V7H7V4z|M2 8.5h20v4H2z|M2 14.2h20V21H2z|M10.5 11.2h3v4.6h-3z',
    // le site
    'pages' => '*M4 2h10.5L20 7.5V22H4zM7 7h5v1.8H7zM7 11h10v1.8H7zM7 15h10v1.8H7z',
    'photos' => '*M2 4h20v16H2zM4.2 6.2h15.6v11.6H4.2zM4.2 17.8l5-6 3.2 3.6 2.4-2.6 5 5zM14.6 7.8h2.8v2.8h-2.8z',
    'documents' => '*M2 5h7l2 2.5h11V20H2zM5 13h9v1.8H5z',
    'apparence' => 'M3 3h14v6H3z|M18.5 5H21v8h-8v3h-2.2v-5.2h8z|M9.6 17h4.6v5H9.6z',
    'blocs' =>
        'M12 2 22 7l-10 5L2 7z|M4.6 10.6 12 14.3l7.4-3.7L22 12l-10 5-10-5z|M4.6 15.6 12 19.3l7.4-3.7L22 17l-10 5-10-5z',
    // les réglages
    'visites' => 'M3 13.5 4.5 12H7v9H3z|M10 5.5 11.5 4H14v17h-4z|M17 10.5 18.5 9H21v12h-4z',
    'reglages' =>
        'M2 5h8v2H2z|M16 5h6v2h-6z|M11.5 3h3v6h-3z|M2 11h3v2H2z|M11 11h11v2H11z|M6.5 9h3v6h-3z|M2 17h11v2H2z|M19 17h3v2h-3z|M14.5 15h3v6h-3z',
    'comptes' =>
        'M6.5 4h4L12 5.5v3L10.5 10h-4L5 8.5v-3z|M2 21v-5l3-3.5h7l3 3.5v5z|M15.5 5.5h3l1 1v2.5l-1 1h-3l-1-1V6.5z|M16.8 12h2.4L22 15.5V21h-5.2v-5.8l-1.6-1.9z',
    'securite' => '*M12 2l9 3v7l-2.5 5.5L12 22l-6.5-4.5L3 12V5zM10.4 8.5h3.2v3.4l1 4.1H9.4l1-4.1z',
    'courriels' => 'M2 10.8 21 2.6 11.4 12.9z|M22 3.8 17.4 21.4 12.6 14z',
    'sauvegarde' => 'M10 2h4v7.5h4L12 16l-6-6.5h4z|M2 16h3.5v3.5h13V16H22v6H2z',
    'reprise' => 'M2 10.5h7.5V6l7 6-7 6v-4.5H2z|M15.5 3H22v18h-6.5v-2.4h4V5.4h-4z',
    'etat' =>
        '*M2 4h20v13H2zM4 10h3.4l1.4-3 2.6 6.4 2-4.4 1 1.4H20v1.8h-6.5l-.5-.8-2.7 5.6L7.7 10l-.6 1.6H4z|M8 18.5h8V21H8z',
    'moi' => 'M9 3h6l2 2v4l-2 2H9L7 9V5z|M3 22v-5l4-4h10l4 4v5z',
    // communauté de communes et vitrine
    'communes' => '*M12 2l7 3v7l-7 10L5 12V5zM10 7.5h4v4h-4z',
    'partage' => 'M2 9h5l9-5.5v17L7 15H2z|M18 8.5h2.2v7H18z|M6 16.5h3.2l1.2 5H7z',
    'contenus' => '*M4 2h10.5L20 7.5V22H4zM7 7h5v1.8H7zM7 11h10v1.8H7zM7 15h10v1.8H7z',
    'demandes' => 'M10.5 2h3v4.5h3.2L12 11.6 7.3 6.5h3.2z|M2 13h6l1.5 3h5l1.5-3h6v8H2z',
    'apercus' => '*M1 12 7 6h10l6 6-6 6H7zM9 9h6v6H9zM11 11h2v2h-2z',
    // gestes
    'evenement' => '*M3 5h18v16H3zM5.2 10.5h13.6v8.3H5.2zM7.2 12.6h3.4v3.4H7.2z|M7 2h2.4v4.4H7z|M14.6 2H17v4.4h-2.4z',
    'voir' => 'M3 5h8v2.4H5.4v11.2h11.2V13H19v8H3z|M13 3h8v8h-2.4V7.1l-7 7-1.7-1.7 7-7H13z',
    'replier' => 'M11 5l2 2-5 5 5 5-2 2-7-7z|M19 5l2 2-5 5 5 5-2 2-7-7z',
];

/** Un pictogramme du menu ou d'une tuile. Il prend la couleur du texte qui l'entoure. */
function icone(string $n): string
{
    $s = '';
    // un module apporte son pictogramme dans sa déclaration : on le trouve sous la clé du module
    $trace = ICONES[$n] ?? (modules()[$n]['pictogramme'] ?? '' ?: ICONES['pages']);
    foreach (explode('|', $trace) as $d) {
        $s .= $d[0] === '*' ? '<path fill-rule="evenodd" d="' . substr($d, 1) . '"/>' : '<path d="' . $d . '"/>';
    }
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">' . $s . '</svg>';
}
