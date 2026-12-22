<?php
declare(strict_types=1);
// Module « Bulletin municipal » : les numéros du bulletin, en PDF, du plus récent au plus ancien. La mairie dépose le fichier
// qu'elle envoie déjà à l'imprimeur, lui donne un titre et une date de parution ; le site range le reste par année.
// Les fichiers sont des documents du site comme les autres (onglet Documents) ; la liste des numéros tient dans un réglage, « bulletins ».

/** Combien de numéros le site garde : quarante ans de bulletins trimestriels. */
const MAX_BULLETINS = 160;

/** Les numéros, du plus récent au plus ancien : [id => ['titre', 'jour', 'doc', 'resume']]. */
function bulletins(): array
{
    $l = [];
    // rien n'est tenu pour sûr à la relecture : le réglage peut venir d'une sauvegarde restaurée
    foreach ((array) reglage('bulletins', []) as $id => $x) {
        $x = array_map(fn($v) => is_scalar($v) ? (string) $v : '', (array) $x) + [
            'titre' => '',
            'jour' => '',
            'doc' => '',
            'resume' => '',
        ];
        if (
            is_int($id) &&
            $x['titre'] !== '' &&
            jourValide($x['jour']) &&
            preg_match('/^[a-f0-9]{20}\.pdf$/D', $x['doc'])
        ) {
            $l[$id] = $x;
        }
    }
    uasort($l, fn($a, $b) => [$b['jour'], $b['titre']] <=> [$a['jour'], $a['titre']]);
    return $l;
}

/** Les numéros que les habitants peuvent lire : ceux dont le fichier est toujours là. */
function bulletinsEnLigne(): array
{
    return array_filter(bulletins(), fn($x) => poidsDocument($x['doc']) > 0);
}

/** « décembre 2026 » : un bulletin se date au mois. */
function moisAnnee(string $jour): string
{
    return MOIS[(int) substr($jour, 5, 2)] . ' ' . substr($jour, 0, 4);
}

/** La page des habitants : le dernier numéro en avant, les précédents par année. */
function bulletin(): never
{
    $nom = (string) reglage('nom');
    $l = bulletinsEnLigne();
    partager('Le bulletin municipal ' . de($nom) . ' : le dernier numéro et les précédents, à lire en ligne.');
    if (!$l) {
        page(
            'Bulletin municipal',
            '<div class="large notice"><p>Les numéros du bulletin municipal seront publiés ici.</p></div>',
            '',
            'Bulletin municipal',
        );
    }
    $d = array_shift($l);
    $lien = chemin('document/' . $d['doc']);
    $s =
        '<div class="large bulletin"><article class="dernier-b" aria-labelledby="dernier-b"><a class="couverture-b" href="' .
        $lien .
        '" tabindex="-1" aria-hidden="true"><span>Bulletin municipal</span><b>' .
        capitale(MOIS[(int) substr($d['jour'], 5, 2)]) .
        '</b><i>' .
        substr($d['jour'], 0, 4) .
        '</i><span>' .
        h($nom) .
        '</span></a><div><p class="date">Dernier numéro, ' .
        moisAnnee($d['jour']) .
        '</p><h2 id="dernier-b">' .
        h($d['titre']) .
        '</h2>' .
        ($d['resume'] !== '' ? '<p>' . nl2br(h($d['resume'])) . '</p>' : '') .
        '<p class="lire-b"><a class="btn" href="' .
        $lien .
        '">Lire le bulletin</a> <span class="note">PDF, ' .
        poids(poidsDocument($d['doc'])) .
        '</span></p></div></article>';
    if ($l) {
        $s .= '<section class="anciens-b" aria-labelledby="anciens-b"><h2 id="anciens-b">Les numéros précédents</h2>';
        $an = '';
        foreach ($l as $x) {
            if (($y = substr($x['jour'], 0, 4)) !== $an) {
                $s .= ($an !== '' ? '</ul>' : '') . "<h3>$y</h3><ul class=\"numeros-b\">";
                $an = $y;
            }
            $s .=
                '<li><a href="' .
                chemin('document/' . $x['doc']) .
                '">' .
                h($x['titre']) .
                '</a><span class="date">' .
                capitale(MOIS[(int) substr($x['jour'], 5, 2)]) .
                ', PDF, ' .
                poids(poidsDocument($x['doc'])) .
                '</span></li>';
        }
        $s .= '</ul></section>';
    }
    page('Bulletin municipal', $s . '</div>', '', 'Bulletin municipal');
}

/** Le rappel de l'accueil : le dernier numéro, en une ligne. */
function blocBulletin(): string
{
    if (!moduleActif('bulletin') || !($l = bulletinsEnLigne())) {
        return '';
    }
    $d = reset($l);
    return '<aside class="large ligne-accueil bulletin-une" aria-label="Bulletin municipal"><p><span class="date">Bulletin municipal, ' .
        moisAnnee($d['jour']) .
        '</span><strong>' .
        h($d['titre']) .
        '</strong></p><a class="suite" href="' .
        chemin('bulletin') .
        '">Lire le bulletin</a></aside>';
}

/** L'écran de la mairie : la liste des numéros, et le formulaire pour en déposer ou en reprendre un. */
function gBulletin(?int $id, bool $post): never
{
    $e = [];
    $tous = bulletins();
    if ($id !== null && !isset($tous[$id])) {
        gErreur();
    }
    $x = $id !== null ? $tous[$id] : ['titre' => '', 'jour' => aujourdhui(), 'doc' => '', 'resume' => ''];
    if ($post && champ('faire') === 'retirer' && $id !== null) {
        modifierReglage('bulletins', fn($l) => array_diff_key((array) $l, [$id => 0]));
        documentRetire($x['doc']);
        noter('Bulletin retiré : ' . $x['titre']);
        dire('Le numéro est retiré.');
        aller('gestion/bulletin');
    }
    if ($post && champ('faire') === 'accueil') {
        montrerBloc('bulletin', champ('voir_bulletin') === '1', false);
        dire('C\'est enregistré.');
        aller('gestion/bulletin');
    }
    if ($post) {
        $x = [
            'titre' => champ('titre', 120),
            'jour' => champ('jour', 10),
            'doc' => $x['doc'],
            'resume' => champ('resume', 400),
        ];
        if ($x['titre'] === '') {
            $e[] = 'Donnez un titre au numéro : « Bulletin n° 42 », « Bulletin de décembre ».';
        }
        if (!jourValide($x['jour']) || $x['jour'] > plus(aujourdhui(), 366)) {
            $e[] = 'Indiquez la date de parution.';
        }
        if ($id === null && count($tous) >= MAX_BULLETINS) {
            $e[] = 'Il y a déjà ' . MAX_BULLETINS . ' numéros : retirez les plus anciens.';
        }
        if (!$e && ($id === null || envoye('pdf'))) {
            $nouveau = documentDepose('pdf', $x['titre']);
            if (!$nouveau) {
                $e[] =
                    'Choisissez le fichier PDF du bulletin. S\'il est refusé, il est sans doute trop lourd pour cet hébergement (' .
                    limiteDepot() .
                    ' au plus).';
            } else {
                if ($x['doc'] !== '') {
                    documentRetire($x['doc']); // le fichier remplacé ne reste pas en ligne
                }
                $x['doc'] = $nouveau;
            }
        }
        if (!$e) {
            modifierReglage(
                'bulletins',
                fn($l) => [$id ?? ($l ? max(array_keys((array) $l)) : 0) + 1 => $x] + (array) $l,
            );
            faire('UPDATE documents SET titre=? WHERE nom=?', [$x['titre'], $x['doc']]);
            noter('Bulletin enregistré : ' . $x['titre']);
            dire('Le numéro est en ligne.');
            aller('gestion/bulletin');
        }
        http_response_code(422);
    }
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('bulletin') .
        '">Voir la page des habitants</a></p><h2 class="large">Les numéros</h2>';
    if ($tous) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Numéro</th><th scope="col">Parution</th><th scope="col">Fichier</th><th scope="col"><span class="cache">Gestes</span></th></tr></thead><tbody>';
        foreach ($tous as $n => $b) {
            $o = poidsDocument($b['doc']);
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin("gestion/bulletin/$n") .
                '">' .
                h($b['titre']) .
                '</a>' .
                ($b['resume'] !== '' ? '<p class="note">' . h(extrait($b['resume'], 90)) . '</p>' : '') .
                '</th><td>' .
                capitale(moisAnnee($b['jour'])) .
                '</td><td>' .
                ($o
                    ? '<a href="' . chemin('document/' . $b['doc']) . '">PDF, ' . poids($o) . '</a>'
                    : '<span class="pastille-etat alerte">Fichier manquant</span>') .
                '</td><td>' .
                bouton("gestion/bulletin/$n", 'retirer', 'Retirer', 'second') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .=
            '<p>Aucun numéro pour le moment. Déposez le dernier bulletin ci-contre : c\'est le fichier PDF que vous envoyez à l\'imprimeur.</p>';
    }
    $s .=
        '<h2>' .
        ($id !== null ? 'Reprendre le numéro' : 'Déposer un numéro') .
        '</h2><form method="post" enctype="multipart/form-data" action="' .
        chemin('gestion/bulletin' . ($id !== null ? "/$id" : '')) .
        '">' .
        champJeton() .
        '<p><label for="titre">Titre</label><input id="titre" name="titre" maxlength="120" required value="' .
        h($x['titre']) .
        '" placeholder="Bulletin n° 42"></p><p><label for="jour">Date de parution</label><input id="jour" name="jour" type="date" required value="' .
        h($x['jour']) .
        '"></p><p><label for="resume">Au sommaire <span class="facultatif">(facultatif)</span></label><textarea id="resume" name="resume" rows="3" maxlength="400" placeholder="Le budget, les travaux de l\'école, la fête du village.">' .
        h($x['resume']) .
        '</textarea></p><p><label for="pdf">' .
        ($id !== null ? 'Remplacer le fichier PDF <span class="facultatif">(facultatif)</span>' : 'Le fichier PDF') .
        '</label><input id="pdf" name="pdf" type="file" accept="application/pdf"' .
        ($id !== null ? '' : ' required') .
        ' aria-describedby="pdf-aide"><small id="pdf-aide">Cet hébergement accepte un fichier de ' .
        limiteDepot() .
        ' au plus. Un bulletin plus lourd se réduit en l\'enregistrant « pour le web » depuis le logiciel de mise en page.</small></p><p><button>' .
        ($id !== null ? 'Enregistrer' : 'Mettre en ligne') .
        '</button>' .
        ($id !== null ? ' <a href="' . chemin('gestion/bulletin') . '">Annuler</a>' : '') .
        '</p></form><h2>Sur l\'accueil</h2><form method="post" action="' .
        chemin('gestion/bulletin') .
        '">' .
        champJeton() .
        '<label class="choix"><input type="checkbox" name="voir_bulletin" value="1"' .
        (in_array('bulletin', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Annoncer le dernier numéro sur l\'accueil</strong><small>Une ligne. Sa place se règle ensuite dans « Apparence ».</small></span></label><p><button name="faire" value="accueil">Enregistrer</button></p></form>';
    g('Bulletin municipal', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Le bulletin se trouve par son nom, et par le titre ou le sommaire d'un de ses numéros. */
function rechercheBulletin(callable $va, string $q): array
{
    $numeros = bulletinsEnLigne();
    $textes = [];
    foreach ($numeros as $b) {
        array_push($textes, $b['titre'], $b['resume']);
    }
    return $va('bulletin municipal journal magazine gazette numero', ...$textes)
        ? [
            [
                'bulletin',
                'Bulletin municipal',
                count($numeros) . ' numéro' . (count($numeros) > 1 ? 's' : '') . ' à lire en ligne.',
                'Vie municipale',
            ],
        ]
        : [];
}

return [
    'nom' => 'Bulletin municipal',
    'resume' =>
        'Les numéros du bulletin, en PDF : vous déposez le fichier envoyé à l\'imprimeur, le site met le dernier en avant et range les précédents par année.',
    'pictogramme' => '*M3 3h13v18H3zM6 6h7v4H6zM6 12h7v1.8H6zM6 15.6h7v1.8H6z|M17.5 8H21v11l-1.8 2h-1.7z',
    'pages' => ['bulletin' => ['Bulletin municipal', pageSeule('bulletin')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gBulletin($id, $post),
    'blocs' => ['bulletin' => ['Dernier bulletin municipal', 'blocBulletin']],
    'recherche' => 'rechercheBulletin',
    // l'onglet Documents ne propose pas de supprimer un fichier dont le bulletin se sert
    'documents' => fn() => array_column(
        array_map(fn($b) => [$b['doc'], 'Bulletin municipal : ' . $b['titre']], bulletins()),
        1,
        0,
    ),
];
