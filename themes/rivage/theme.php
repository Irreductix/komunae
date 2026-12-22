<?php
declare(strict_types=1);
// Thème « Rivage » : la photo de la commune en grand, dans un cadre fin aux coins arrondis ; le blason et le nom dans un
// cartouche, la recherche au pied de la photo, qui finit en nuages fondus dans la nuit ; trois grandes entrées dessous,
// puis « En un clic », des services dans des ronds en pointillé. Sans photo, un dégradé aux couleurs de la commune en tient lieu.
// Il écrit son propre haut d'accueil, qui montre déjà les touches.

/** Les nuages au pied de la photo : trois couches, de la plus légère à la plus dense. Un dessin fait pour ce thème. */
const NUAGES_RIVAGE =
    '<svg class="rivage-nuages" viewBox="0 0 1440 180" preserveAspectRatio="none" aria-hidden="true">' .
    '<path class="n1" d="M0 180V104a90 60 0 0 1 180 0a65 44 0 0 1 130 0a125 78 0 0 1 250 0a70 46 0 0 1 140 0a95 62 0 0 1 190 0a130 80 0 0 1 260 0a60 42 0 0 1 120 0a85 56 0 0 1 170 0V180Z"/>' .
    '<path class="n2" d="M0 180V126a50 40 0 0 1 100 0a110 70 0 0 1 220 0a80 50 0 0 1 160 0a60 42 0 0 1 120 0a120 74 0 0 1 240 0a70 46 0 0 1 140 0a100 64 0 0 1 200 0a55 40 0 0 1 110 0a75 48 0 0 1 150 0V180Z"/>' .
    '<path d="M0 180V150a70 46 0 0 1 140 0a100 62 0 0 1 200 0a60 38 0 0 1 120 0a110 66 0 0 1 220 0a75 46 0 0 1 150 0a95 58 0 0 1 190 0a65 40 0 0 1 130 0a105 60 0 0 1 210 0a40 30 0 0 1 80 0V180Z"/></svg>';

/** Le haut de l'accueil : la photo dans son cadre, le cartouche, la recherche, l'onglet des démarches, les trois premières touches en grand, puis les autres services en ronds. */
function hautRivage(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', 'rivage-fond', 'pleine', true);
    $trois = tuilesServices(array_slice($touches, 0, 3), 3, false, true);
    $deja = array_column($touches, 1);
    $reste = array_slice($touches, 3);
    foreach (pagesModules() as $adresse => $t) {
        if (!in_array($adresse, $deja, true)) {
            $reste[] = [$t, $adresse];
        }
    }
    $ronds = tuilesServices($reste, 10, false);
    // l'onglet du bord droit mène aux démarches quand le module est allumé, sinon aux horaires de la mairie
    [$vers, $mots] = isset(pagesModules()['demarches'])
        ? ['demarches', 'Mes démarches']
        : ['mairie', 'Horaires et contact'];
    return '<section class="entree entree-rivage"><div class="rivage-scene">' .
        $ph .
        NUAGES_RIVAGE .
        '<div class="large"><div class="rivage-cadre"><p class="rivage-etat">' .
        h(etatMairie()) .
        '</p><div class="rivage-cartouche">' .
        photo(reglage('blason'), '', 'rivage-blason', 'vignette', true) .
        '<h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1></div>' .
        rechercheTheme('qr', 'chercher-rivage', 'Que recherchez-vous ?') .
        '</div></div><a class="rivage-onglet" href="' .
        chemin($vers) .
        '"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M6.5 17.5 17 7M8.5 7H17v8.5"/></svg><span class="deux">' .
        enDeuxLignes($mots) .
        '</span></a></div>' .
        ($trois !== '' ? '<div class="large"><ul class="rivage-trois">' . $trois . '</ul></div>' : '') .
        '</section>' .
        ($ronds !== ''
            ? '<nav class="large clic-rivage" aria-labelledby="clic"><h2 id="clic">En un clic</h2><ul>' .
                $ronds .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Rivage',
    'resume' =>
        'La photo en grand dans un cadre fin aux coins arrondis, des nuages fondus à son pied, la recherche au centre, les services dans des ronds en pointillé.',
    'haut' => 'hautRivage',
    'inclut' => ['touches'],
    'rang' => 15,
];
