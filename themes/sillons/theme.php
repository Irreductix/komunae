<?php
declare(strict_types=1);
// Thème « Sillons » : les villages de plaine et de cultures. Une mise en page de journal de pays : le nom en grandes
// lettres à empattements, le guichet en regard, la photo en bandeau posée sur des sillons qui filent vers l'horizon,
// puis les services présentés comme un sommaire. Sans photo, les sillons prennent toute la place.

/** Des sillons vus en perspective : des bandes qui partent d'un même point de l'horizon, tracées pour ce thème. */
function champDeSillons(int $hauteur, string $classe): string
{
    $fuite = 940; // où se rejoignent les sillons, au-dessus du dessin
    $s =
        '<svg class="' .
        $classe .
        '" viewBox="0 0 1440 ' .
        $hauteur .
        '" preserveAspectRatio="none" aria-hidden="true">';
    $s .= '<rect class="s0" width="1440" height="' . $hauteur . '"/>';
    for ($i = -12; $i < 14; $i++) {
        $x = $fuite + $i * 170;
        $s .=
            '<path class="s' .
            (abs($i) % 3 === 0 ? '3' : (abs($i) % 3 === 1 ? '1' : '2')) .
            '" d="M' .
            $fuite .
            ' -60Q' .
            ($fuite + (int) ($i * 30)) .
            ' ' .
            (int) ($hauteur * 0.35) .
            ' ' .
            $x .
            ' ' .
            $hauteur .
            'h92Q' .
            ($fuite + (int) ($i * 30) + 26) .
            ' ' .
            (int) ($hauteur * 0.35) .
            ' ' .
            $fuite .
            ' -60Z"/>';
    }
    return $s . '</svg>';
}

/** Le haut de l'accueil : le titre et le guichet face à face, la photo sur ses sillons, puis le sommaire des services. */
function hautSillons(array $touches, array $voir): string
{
    $nom = (string) reglage('nom');
    $ph = photo(reglage('photo'), '', '', 'pleine', true);
    $services = tuilesServices($touches, 12);
    return '<section class="entree entree-sillons"><div class="large sillons-une"><div class="sillons-titre"><p class="sillons-salut">Bienvenue</p><h1 class="' .
        tailleDuNom($nom) .
        '">' .
        h($nom) .
        '</h1></div><div class="sillons-guichet">' .
        guichetAccueil() .
        '</div></div>' .
        ($ph !== ''
            ? '<div class="large sillons-photo">' . $ph . '</div>' . champDeSillons(130, 'sillons-champ')
            : champDeSillons(320, 'sillons-champ seul')) .
        '</section>' .
        ($services !== ''
            ? '<nav class="large sommaire-sillons" aria-labelledby="sommaire"><h2 id="sommaire">Au sommaire</h2><ul>' .
                $services .
                '</ul></nav>'
            : '');
}

return [
    'nom' => 'Sillons',
    'resume' =>
        'Plaine et cultures : une mise en page de journal de pays, la photo posée sur des sillons, les services en sommaire.',
    'haut' => 'hautSillons',
    'inclut' => ['touches'],
    'ambiance' => false,
    'rang' => 18,
];
