<?php
declare(strict_types=1);
// Module « Démarches » : les démarches qu'on vient faire en mairie, rangées par sujet. Pour chacune, le mot de la mairie
// (« chez nous, sur rendez-vous le mercredi ») et le lien vers la fiche officielle de service-public.gouv.fr, toujours à jour.
// Le site n'explique pas le droit à la place de l'État : il oriente, et dit ce qui est propre à la commune.

/**
 * Les démarches proposées d'office : sujet => [numéro de la fiche de service-public.gouv.fr => [nom, se prépare souvent sur rendez-vous]].
 * Chaque numéro a été vérifié sur service-public.gouv.fr. Pour en ajouter une : relever le numéro à la fin de l'adresse de sa fiche.
 */
const DEMARCHES = [
    'Papiers et identité' => [
        'N358' => ['Carte d\'identité', true],
        'N360' => ['Passeport', true],
        'F1359' => ['Autorisation de sortie du territoire d\'un mineur', false],
        'F2191' => ['Attestation d\'accueil d\'un étranger', true],
        'F1411' => ['Légalisation de signature', false],
    ],
    'État civil' => [
        'F1427' => ['Acte de naissance', false],
        'F1432' => ['Acte de mariage', false],
        'F1444' => ['Acte de décès', false],
        'F887' => ['Reconnaissance d\'un enfant', true],
        'F930' => ['Mariage', true],
        'N144' => ['Pacs', true],
        'F909' => ['Déclaration de décès', false],
        'F11991' => ['Livret de famille', false],
    ],
    'Élections et citoyenneté' => [
        'F1367' => ['Inscription sur les listes électorales', false],
        'F1372' => ['Inscription après un déménagement', false],
        'F1604' => ['Vote par procuration', false],
        'F870' => ['Recensement citoyen, à 16 ans', false],
    ],
    'Urbanisme' => [
        'F1986' => ['Permis de construire', true],
        'F17578' => ['Déclaration préalable de travaux', true],
        'F1633' => ['Certificat d\'urbanisme', false],
    ],
    'Famille et vie quotidienne' => [
        'F1864' => ['Inscription à l\'école maternelle', false],
        'R11193' => ['Changement d\'adresse', false],
        'N367' => ['Carte grise', false],
        'N530' => ['Permis de conduire', false],
    ],
];

/** Ce que la mairie a réglé : démarches masquées, mot de la mairie pour chacune, démarches ajoutées. */
function demarchesReglees(): array
{
    $r = (array) reglage('demarches', []) + ['cachees' => [], 'mots' => [], 'plus' => []];
    // rien n'est tenu pour sûr à la relecture : le réglage peut venir d'une sauvegarde restaurée
    $mot = fn(mixed $v) => is_scalar($v) ? (string) $v : '';
    $plus = [];
    foreach (array_slice((array) $r['plus'], 0, 4) as $x) {
        $x = array_map($mot, (array) $x) + ['titre' => '', 'texte' => '', 'lien' => ''];
        if ($x['titre'] !== '') {
            $plus[] = ['lien' => preg_match(LIEN_SUR, $x['lien']) ? $x['lien'] : ''] + $x;
        }
    }
    return [
        'cachees' => array_values(array_map($mot, (array) $r['cachees'])),
        'mots' => array_map($mot, (array) $r['mots']),
        'plus' => $plus,
    ];
}

/** La page des habitants. */
function demarches(): never
{
    $r = demarchesReglees();
    $rdv = moduleActif('rendezvous');
    partager(
        'Carte d\'identité, état civil, élections, urbanisme : les démarches à faire en mairie ' .
            a((string) reglage('nom')) .
            ', avec la fiche officielle de chacune.',
    );
    $s =
        '<div class="large demarches"><p class="chapo">Ce que vous pouvez faire en mairie ou préparer avant d\'y venir. Pour chaque démarche, la fiche de service-public.gouv.fr dit les pièces à apporter et les délais.</p>';
    foreach (DEMARCHES as $sujet => $liste) {
        $l = '';
        foreach ($liste as $numero => [$nom, $surRdv]) {
            if (in_array($numero, $r['cachees'], true)) {
                continue;
            }
            $mot = trim((string) ($r['mots'][$numero] ?? ''));
            $l .=
                '<li id="' .
                $numero .
                '"><h3>' .
                $nom .
                '</h3>' .
                ($mot !== '' ? '<p>' . nl2br(h($mot)) . '</p>' : '') .
                '<p class="suites"><a href="' .
                ficheOfficielle($numero) .
                '" rel="noopener">La fiche officielle</a>' .
                ($rdv && $surRdv ? ' <a href="' . chemin('rendez-vous') . '">Prendre rendez-vous</a>' : '') .
                '</p></li>';
        }
        $s .= $l === '' ? '' : '<section><h2>' . $sujet . '</h2><ul class="fiches-d">' . $l . '</ul></section>';
    }
    if ($r['plus']) {
        $s .= '<section><h2>Dans la commune</h2><ul class="fiches-d">';
        foreach ($r['plus'] as $x) {
            $s .=
                '<li><h3>' .
                h($x['titre']) .
                '</h3>' .
                ($x['texte'] !== '' ? '<p>' . nl2br(h($x['texte'])) . '</p>' : '') .
                ($x['lien'] !== ''
                    ? '<p class="suites"><a href="' . h($x['lien']) . '" rel="noopener">En savoir plus</a></p>'
                    : '') .
                '</li>';
        }
        $s .= '</ul></section>';
    }
    page(
        'Démarches',
        $s .
            '<p class="note">Les fiches officielles sont celles de <a href="https://www.service-public.gouv.fr/" rel="noopener">service-public.gouv.fr</a>, le site de l\'administration française. Une question ? <a href="' .
            chemin('mairie#ecrire') .
            '">Écrivez à la mairie</a>.</p></div>',
        '',
        'Démarches',
    );
}

/** L'écran de la mairie : quelles démarches montrer, et le mot de la mairie pour chacune. */
function gDemarches(bool $post): never
{
    $e = [];
    $r = demarchesReglees();
    $toutes = array_merge(...array_values(array_map('array_keys', DEMARCHES)));
    if ($post) {
        $r['cachees'] = array_values(array_filter($toutes, fn($n) => champ("voir_$n") !== '1'));
        $r['mots'] = [];
        foreach ($toutes as $n) {
            if (($m = champ("mot_$n", 400)) !== '') {
                $r['mots'][$n] = $m;
            }
        }
        $r['plus'] = [];
        for ($i = 0; $i < 4; $i++) {
            $x = [
                'titre' => champ("p{$i}_titre", 80),
                'texte' => champ("p{$i}_texte", 400),
                'lien' => champ("p{$i}_lien", 400),
            ];
            if ($x['titre'] === '') {
                continue;
            }
            if ($x['lien'] !== '' && !preg_match(LIEN_SUR, $x['lien'])) {
                $e[] = "« $x[titre] » : l'adresse doit être complète et commencer par https://.";
            }
            $r['plus'][] = $x;
        }
        if (!$e) {
            regler('demarches', $r);
            dire('Les démarches sont enregistrées.');
            aller('gestion/demarches');
        }
        http_response_code(422);
    }
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('demarches') .
        '">Voir la page des habitants</a></p><form method="post" action="' .
        chemin('gestion/demarches') .
        '">' .
        champJeton() .
        '<p class="chapo">Décochez ce qui ne concerne pas votre mairie, et ajoutez votre mot là où il aide : « sur rendez-vous le mercredi », « notre mairie ne fait pas les passeports : adressez-vous à une mairie équipée ».</p><div class="demarches-g">';
    foreach (DEMARCHES as $sujet => $liste) {
        $s .= '<div><h2>' . $sujet . '</h2>';
        foreach ($liste as $n => [$nom]) {
            $s .=
                '<p class="ligne-d"><label class="choix"><input type="checkbox" name="voir_' .
                $n .
                '" value="1"' .
                (in_array($n, $r['cachees'], true) ? '' : ' checked') .
                '> ' .
                $nom .
                '</label><input name="mot_' .
                $n .
                '" maxlength="400" value="' .
                h($post ? champ("mot_$n", 400) : $r['mots'][$n] ?? '') .
                '" placeholder="Le mot de la mairie (facultatif)" aria-label="Le mot de la mairie pour : ' .
                h($nom) .
                '"></p>';
        }
        $s .= '</div>';
    }
    $s .=
        '</div><h2>Vos propres démarches</h2><p class="note">Ce qui n\'existe que chez vous : carte de déchetterie, inscription au périscolaire, demande de composteur. Quatre au plus.</p><div class="propres-g">';
    for ($i = 0; $i < 4; $i++) {
        $x = $post
            ? [
                'titre' => champ("p{$i}_titre", 80),
                'texte' => champ("p{$i}_texte", 400),
                'lien' => champ("p{$i}_lien", 400),
            ]
            : $r['plus'][$i] ?? ['titre' => '', 'texte' => '', 'lien' => ''];
        $s .=
            '<fieldset class="encart-g touche-reglage"><legend>Démarche ' .
            ($i + 1) .
            "</legend><p><label for=\"p{$i}_titre\">Nom</label><input id=\"p{$i}_titre\" name=\"p{$i}_titre\" maxlength=\"80\" value=\"" .
            h($x['titre']) .
            "\"></p><p><label for=\"p{$i}_lien\">Adresse pour en savoir plus (facultatif)</label><input id=\"p{$i}_lien\" name=\"p{$i}_lien\" type=\"url\" placeholder=\"https://\" value=\"" .
            h($x['lien']) .
            "\"></p><p class=\"toute-ligne\"><label for=\"p{$i}_texte\">Comment faire</label><textarea id=\"p{$i}_texte\" name=\"p{$i}_texte\" rows=\"2\" maxlength=\"400\">" .
            h($x['texte']) .
            '</textarea></p></fieldset>';
    }
    $s .= '</div>';
    g('Démarches', $s . '<p class="valider"><button>Enregistrer</button></p></form>', 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Chaque démarche se trouve par son nom : « passeport » mène droit à sa ligne. */
function rechercheDemarches(callable $va, string $q): array
{
    $r = [];
    $cachees = demarchesReglees()['cachees'];
    foreach (DEMARCHES as $sujet => $liste) {
        foreach ($liste as $numero => [$nom]) {
            if (!in_array($numero, $cachees, true) && $va($nom, $sujet, 'demarche papiers')) {
                $r[] = [
                    "demarches#$numero",
                    $nom,
                    'Ce qu\'il faut savoir en mairie, et la fiche officielle.',
                    'Démarches',
                ];
            }
        }
    }
    return $r;
}

return [
    'nom' => 'Démarches',
    'resume' =>
        'Carte d\'identité, état civil, élections, urbanisme : la liste des démarches, avec pour chacune votre mot et la fiche officielle de service-public.gouv.fr. Déjà remplie, vous n\'avez qu\'à l\'ajuster.',
    'pictogramme' => '*M4 2h16v20H4zM7 6h10v1.8H7zM7 10h10v1.8H7zM7.5 16.2l1.3-1.3 1.7 1.7 3.7-3.7 1.3 1.3-5 5z',
    'pages' => ['demarches' => ['Démarches', pageSeule('demarches')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gDemarches($post),
    'recherche' => 'rechercheDemarches',
];
