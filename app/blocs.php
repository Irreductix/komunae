<?php
declare(strict_types=1);
// Les blocs libres de l'accueil : le mot du maire, trois encarts au choix de la mairie, les numéros utiles.
// La mairie les remplit dans « Blocs de l'accueil », et choisit leur place avec les autres dans « Apparence ».
// Tout est gardé dans un seul réglage, « blocs ».

/** Les blocs que le cœur sait poser sur l'accueil : clé => nom. Les modules ajoutent les leurs (clé « blocs » de leur déclaration). */
const SECTIONS = [
    'semaine' => 'Les sept prochains jours',
    'actus' => 'Actualités',
    'agenda' => 'À venir',
    'village' => 'Le village et ses photos',
    'mot' => 'Le mot du maire',
    'encarts' => 'Encarts',
    'numeros' => 'Numéros utiles',
];

/** Les blocs que la mairie peut ranger sur l'accueil : ceux du cœur, puis ceux des modules allumés. clé => nom. */
function blocsProposes(): array
{
    $l = SECTIONS;
    foreach (blocsDesModules() as $k => [$nom, , $module]) {
        if (moduleActif($module)) {
            $l[$k] = $nom . ' (module)';
        }
    }
    return $l;
}

/** Les blocs libres : clé => nom. Les mêmes clés figurent dans SECTIONS, qui donne l'ordre de l'accueil. */
const BLOCS = ['mot' => 'Le mot du maire', 'encarts' => 'Encarts', 'numeros' => 'Numéros utiles'];

/** Ce que la mairie a écrit dans ses blocs. */
function blocs(): array
{
    return (array) reglage('blocs', []) + ['mot' => [], 'encarts' => [], 'numeros' => []];
}

/** Le bloc a-t-il quelque chose à montrer ? */
function blocRempli(string $cle): bool
{
    $b = blocs();
    return $cle === 'mot' ? trim((string) ($b['mot']['texte'] ?? '')) !== '' : !empty($b[$cle]);
}

/** Les blocs que l'accueil montre, dans l'ordre : ceux d'origine tant que la mairie n'a rien choisi. */
function sectionsAccueil(): array
{
    $l = reglage('sections');
    return is_array($l) ? array_values(array_filter($l, 'is_string')) : ['semaine', 'actus', 'agenda', 'village'];
}

function blocMot(): string
{
    $m = blocs()['mot'];
    if (trim((string) ($m['texte'] ?? '')) === '') {
        return '';
    }
    return '<section class="large mot-maire" aria-labelledby="mot"><h2 id="mot">' .
        h($m['titre'] ?? '' ?: 'Le mot du maire') .
        '</h2><div class="texte">' .
        texte((string) $m['texte']) .
        '</div>' .
        (($m['signe'] ?? '') !== '' ? '<p class="signe">' . h($m['signe']) . '</p>' : '') .
        '</section>';
}

function blocEncarts(): string
{
    $s = '';
    foreach (blocs()['encarts'] as $x) {
        $vers = (string) ($x['vers'] ?? '');
        // un lien vers un module que la mairie a éteint depuis ne s'affiche pas
        $ferme = pageEteinte($vers);
        $s .=
            '<li><h3>' .
            h($x['titre'] ?? '') .
            '</h3>' .
            (($x['texte'] ?? '') !== '' ? '<p>' . nl2br(h($x['texte'])) . '</p>' : '') .
            ($vers !== '' && !$ferme && ($x['bouton'] ?? '') !== ''
                ? '<p class="suite-encart"><a class="btn" href="' .
                    (str_starts_with($vers, 'https://') ? h($vers) . '" rel="noopener' : chemin($vers)) .
                    '">' .
                    h($x['bouton']) .
                    '</a></p>'
                : '') .
            '</li>';
    }
    return $s === ''
        ? ''
        : '<section class="large encarts" aria-label="À savoir"><ul class="n' .
                count(blocs()['encarts']) .
                '">' .
                $s .
                '</ul></section>';
}

function blocNumeros(): string
{
    $s = '';
    foreach (blocs()['numeros'] as [$nom, $tel]) {
        $s .=
            '<li><span>' .
            h($nom) .
            '</span><a href="tel:' .
            h(preg_replace('/[^\d+]/', '', $tel)) .
            '">' .
            h($tel) .
            '</a></li>';
    }
    return $s === ''
        ? ''
        : '<section class="large numeros" aria-labelledby="num"><h2 id="num">Numéros utiles</h2><ul>' .
                $s .
                '</ul></section>';
}
