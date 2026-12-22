<?php
declare(strict_types=1);
// Module « Arrêtés et actes » : le registre des actes du maire, publié avec sa date de mise en ligne.

const NATURES = ['arrete' => 'Arrêté du maire', 'decision' => 'Décision du maire', 'autre' => 'Autre acte'];

function arretes(): never
{
    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
    $l = lignes(
        'SELECT * FROM arretes WHERE publie IS NOT NULL AND retire IS NULL' .
            ($q !== '' ? ' AND (objet LIKE ? OR numero LIKE ?)' : '') .
            ' ORDER BY jour DESC, id DESC',
        $q !== '' ? ["%$q%", "%$q%"] : [],
    );
    $c = '';
    $an = null;
    $ans = [];
    foreach ($l as $a) {
        if (($y = substr($a['jour'], 0, 4)) !== $an) {
            $c .= ($an ? '</ol>' : '') . "<h2 id=\"a$y\">$y</h2><ol class=\"actes\">";
            $ans[] = $an = $y;
        }
        $c .=
            '<li><span class="num">' .
            h($a['numero']) .
            '</span><div><a href="' .
            chemin("arrete/$a[id]") .
            '">' .
            h(typo($a['objet'])) .
            '</a> <span class="note">(PDF, ' .
            poids((int) $a['taille']) .
            ')</span><p class="date">' .
            NATURES[$a['nature']] .
            ' du ' .
            h(dateFr($a['jour'], false)) .
            ', mis en ligne le ' .
            h(dateFr($a['publie'], false)) .
            '</p></div></li>';
    }
    $c .= $an ? '</ol>' : '';
    if ($q !== '') {
        $c =
            '<p role="status">' .
            (($n = count($l)) ? "$n acte" . ($n > 1 ? 's' : '') : 'Aucun acte') .
            ' pour « ' .
            h($q) .
            ' ». <a href="' .
            chemin('arretes') .
            '">Tout afficher</a></p>' .
            $c;
    } elseif (!$l) {
        $c = '<p>Les arrêtés et les actes du maire seront publiés ici.</p>';
    }
    $annees =
        count($ans) > 1
            ? '<nav aria-label="Années"><ul class="annees">' .
                implode('', array_map(fn($y) => "<li><a href=\"#a$y\">$y</a></li>", $ans)) .
                '</ul></nav>'
            : '';
    page(
        'Arrêtés et actes',
        '<div class="large registre"><div class="cote"><form class="recherche" method="get" action="' .
            chemin('arretes') .
            '" role="search"><label for="q">Chercher dans les actes</label><div><input id="q" name="q" type="search" value="' .
            h($q) .
            '"><button>Chercher</button></div></form>' .
            $annees .
            '</div><div class="seances">' .
            $c .
            '</div></div>',
        '',
        '<a href="' . chemin('conseil') . '">Conseil municipal</a>',
    );
}

function gArretes(?int $id, bool $post): never
{
    $e = [];
    if ($post && $id !== null && ($a = ligne('SELECT * FROM arretes WHERE id=?', [$id]))) {
        $f = champ('faire');
        if ($f === 'retirer') {
            faire('UPDATE arretes SET retire=? WHERE id=?', [aujourdhui(), $id]);
            noter("Acte retiré du site : $a[numero]");
            dire("L'acte $a[numero] n'est plus sur le site. Il reste dans votre registre.");
        }
        if ($f === 'remettre') {
            faire('UPDATE arretes SET retire=NULL, publie=coalesce(publie, ?) WHERE id=?', [aujourdhui(), $id]);
            noter("Acte remis en ligne : $a[numero]");
            dire("L'acte $a[numero] est en ligne.");
        }
        if ($f === 'supprimer') {
            faire('DELETE FROM arretes WHERE id=?', [$id]);
            if ($chemin = cheminPdf($a['fichier'])) {
                @unlink($chemin);
            }
            noter("Acte supprimé : $a[numero]");
            dire("L'acte $a[numero] est supprimé.");
        }
        aller('gestion/arretes');
    }
    if ($post && $id === null) {
        $t = envoye('pdf');
        if (champ('numero', 40) === '') {
            $e[] = 'Indiquez le numéro de l\'acte.';
        }
        if (!jourValide(champ('jour', 10)) || champ('jour', 10) > aujourdhui()) {
            $e[] = 'Indiquez la date de l\'acte.';
        }
        if (champ('objet', 300) === '') {
            $e[] = 'Indiquez l\'objet de l\'acte.';
        }
        if (!isset(NATURES[champ('nature')])) {
            $e[] = 'Choisissez la nature de l\'acte.';
        }
        $n = !$e && $t ? rangerPdf($t) : null;
        if (!$e && !$n) {
            $e[] = 'Choisissez le fichier PDF de l\'acte signé.';
        }
        if (!$e) {
            faire('INSERT INTO arretes (numero, jour, objet, nature, fichier, taille, publie) VALUES (?,?,?,?,?,?,?)', [
                champ('numero', 40),
                champ('jour', 10),
                champ('objet', 300),
                champ('nature'),
                $n,
                filesize(cheminPdf($n)),
                champ('publier') === '1' ? aujourdhui() : null,
            ]);
            noter('Acte ajouté : ' . champ('numero', 40));
            dire(
                champ('publier') === '1'
                    ? 'L\'acte est en ligne depuis aujourd\'hui.'
                    : 'L\'acte est dans le registre, pas encore en ligne.',
            );
            aller('gestion/arretes');
        }
        http_response_code(422);
    }
    $s =
        '<p><a href="' .
        chemin('arretes') .
        '">Voir la page des habitants</a></p><h2>Ajouter un acte</h2>' .
        fautes($e) .
        '<form method="post" enctype="multipart/form-data" action="' .
        chemin('gestion/arretes') .
        '" class="etroit">' .
        champJeton() .
        '<div class="cote"><p><label for="numero">Numéro</label><input id="numero" name="numero" value="' .
        h(champ('numero', 40)) .
        '" required maxlength="40" placeholder="2027-014"></p><p><label for="jour">Date de l\'acte</label><input id="jour" name="jour" type="date" value="' .
        h(champ('jour', 10)) .
        '" required></p></div>' .
        '<p><label for="objet">Objet</label><input id="objet" name="objet" value="' .
        h(champ('objet', 300)) .
        '" required maxlength="300" placeholder="Circulation interdite rue Haute pendant les travaux"></p><fieldset><legend>Nature</legend>';
    foreach (NATURES as $k => $t) {
        $s .=
            '<label class="choix"><input type="radio" name="nature" value="' .
            $k .
            '"' .
            ((champ('nature') ?: 'arrete') === $k ? ' checked' : '') .
            '> ' .
            $t .
            '</label>';
    }
    $s .=
        '</fieldset><p><label for="pdf">Acte signé, en PDF</label><input id="pdf" name="pdf" type="file" accept="application/pdf" required aria-describedby="ap"><small id="ap">Un acte qui vise une personne ne se publie pas tel quel : masquez d\'abord ce qui la concerne.</small></p>' .
        '<label class="choix"><input type="checkbox" name="publier" value="1" checked> Le mettre en ligne tout de suite</label><p><button>Ajouter au registre</button></p></form>';
    $l = lignes('SELECT * FROM arretes ORDER BY jour DESC, id DESC');
    if ($l) {
        $s .=
            '<h2>Registre</h2><p class="note">Un acte publié doit rester en ligne au moins deux mois. « Retirer » sert à corriger une erreur.</p><table class="liste"><thead><tr><th scope="col">Acte</th><th scope="col">Date</th><th scope="col">Sur le site</th><th scope="col">Actions</th></tr></thead><tbody>';
        foreach ($l as $a) {
            $enLigne = $a['publie'] && !$a['retire'];
            $b = fn(string $f, string $t, string $cl = 'second') => '<form method="post" action="' .
                chemin("gestion/arretes/$a[id]") .
                '" class="simple">' .
                champJeton() .
                '<button name="faire" value="' .
                $f .
                '" class="petit ' .
                $cl .
                '">' .
                $t .
                '<span class="cache"> : ' .
                h($a['numero']) .
                '</span></button></form>';
            $s .=
                '<tr' .
                ($enLigne ? '' : ' class="ferme"') .
                '><th scope="row">' .
                h($a['numero']) .
                '<br><span class="note">' .
                h($a['objet']) .
                '</span></th><td>' .
                h(dateFr($a['jour'], false)) .
                '</td><td>' .
                ($enLigne
                    ? 'depuis le ' . h(dateFr($a['publie'], false))
                    : ($a['retire']
                        ? 'retiré le ' . h(dateFr($a['retire'], false))
                        : 'pas encore')) .
                '</td><td class="actions">' .
                ($enLigne
                    ? $b('retirer', 'Retirer du site')
                    : $b('remettre', 'Mettre en ligne') . $b('supprimer', 'Supprimer', 'danger')) .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    g('Arrêtés et actes', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Le PDF d'un acte publié, à l'adresse /arrete/numéro. */
function arretePdf(array $suite, bool $post): void
{
    if ($post || !ctype_digit($suite[0] ?? '')) {
        return;
    }
    $a = ligne('SELECT * FROM arretes WHERE id=? AND publie IS NOT NULL AND retire IS NULL', [(int) $suite[0]]);
    $a ? envoyerPdf($a['fichier'], "$a[jour] $a[numero] $a[objet]") : introuvable();
}

/** Ce que le registre propose à la recherche du site. */
function rechercheArretes(callable $va, string $q): array
{
    $n = count(
        array_filter(
            lignes('SELECT objet, numero FROM arretes WHERE publie IS NOT NULL AND retire IS NULL'),
            fn($a) => $va($a['objet'], $a['numero']),
        ),
    );
    return $n
        ? [
            [
                'arretes?q=' . rawurlencode($q),
                $n . ' arrêté' . ($n > 1 ? 's' : '') . ' ou acte' . ($n > 1 ? 's' : ''),
                'Voir dans le registre des arrêtés et des actes.',
                'Arrêtés et actes',
            ],
        ]
        : [];
}

return [
    'nom' => 'Arrêtés et actes',
    'resume' => 'Le registre des arrêtés du maire, publié sur le site avec sa date de mise en ligne.',
    'pictogramme' => '*M4 2h16v20H4zM7 6h10v1.8H7zM7 10h10v1.8H7zM7 14h4v1.8H7zM13.5 14.5h4v4h-4z',
    'pages' => ['arretes' => ['Arrêtés et actes', pageSeule('arretes')], 'arrete' => [null, 'arretePdf']],
    'gestion' => fn(?int $id, string $suite, bool $post) => gArretes($id, $post),
    'recherche' => 'rechercheArretes',
    'emplacements' => [
        'conseil' => fn() => '<p><a href="' . chemin('arretes') . '">Arrêtés et actes du maire</a></p>',
    ],
];
