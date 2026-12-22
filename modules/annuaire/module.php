<?php
declare(strict_types=1);
// Module « Annuaire » : associations, commerces, santé, services. La mairie crée les fiches, ou relit celles qu'on lui propose.

const GENRES_FICHE = [
    'association' => 'Associations',
    'commerce' => 'Commerces et artisans',
    'sante' => 'Santé',
    'service' => 'Services',
    'autre' => 'Autres',
];

function annuaireCommune(bool $post): never
{
    $e = [];
    if ($post) {
        $e = controleFormulaire('fiche');
        if (!isset(GENRES_FICHE[champ('genre')])) {
            $e[] = 'Choisissez une catégorie.';
        }
        if (champ('site', 300) !== '' && !preg_match('~^https?://[^\s"<>]+\.[^\s"<>]+$~D', champ('site', 300))) {
            $e[] = 'L\'adresse du site commence par https://.';
        }
        if (!$e) {
            noterEssai('fiche');
            noterEssai('fiche', 'tous');
            faire(
                'INSERT INTO fiches (genre, nom, activite, texte, adresse, telephone, courriel, site, publie, cree) VALUES (?,?,?,?,?,?,?,?,0,?)',
                [
                    champ('genre'),
                    champ('nom', 120),
                    champ('activite', 160),
                    champ('texte', 1500),
                    champ('adresse', 200),
                    champ('telephone', 30),
                    champ('courriel'),
                    champ('site', 300),
                    date('c'),
                ],
            );
            prevenir(
                'Une fiche est proposée pour l\'annuaire',
                'Quelqu\'un propose une fiche pour l\'annuaire de la commune. Elle attend votre relecture.',
                'gestion/annuaire',
            );
            dire('Merci. Votre fiche sera en ligne dès que la mairie l\'aura relue.');
            aller('annuaire');
        }
        http_response_code(422);
    }
    $g = is_string($_GET['genre'] ?? null) && isset(GENRES_FICHE[$_GET['genre']]) ? $_GET['genre'] : '';
    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
    $l = lignes(
        'SELECT * FROM fiches WHERE publie=1' . ($g ? ' AND genre=?' : '') . ' ORDER BY nom COLLATE NOCASE',
        $g ? [$g] : [],
    );
    $pli = fn(string $t) => str_replace('-', ' ', slug("$t z"));
    if ($q !== '') {
        $l = array_values(
            array_filter($l, fn($f) => str_contains($pli("$f[nom] $f[activite] $f[texte]"), substr($pli($q), 0, -2))),
        );
    }
    $presents = array_column(lignes('SELECT DISTINCT genre FROM fiches WHERE publie=1'), 'genre');
    $s =
        '<div class="large annuaire"><nav aria-label="Catégories"><ul class="annees"><li><a href="' .
        chemin('annuaire') .
        '"' .
        ($g === '' ? ' aria-current="true"' : '') .
        '>Tout</a></li>';
    foreach (GENRES_FICHE as $k => $t) {
        if (in_array($k, $presents, true)) {
            $s .=
                '<li><a href="' .
                chemin("annuaire?genre=$k") .
                '"' .
                ($g === $k ? ' aria-current="true"' : '') .
                '>' .
                $t .
                '</a></li>';
        }
    }
    $s .=
        '</ul></nav><form class="recherche" method="get" action="' .
        chemin('annuaire') .
        '" role="search">' .
        ($g ? '<input type="hidden" name="genre" value="' . $g . '">' : '') .
        '<label for="q">Chercher dans l\'annuaire</label><div><input id="q" name="q" type="search" value="' .
        h($q) .
        '" maxlength="60"><button>Chercher</button></div></form>';
    if ($l) {
        $s .= '<ul class="fiches cartes-a">';
        foreach ($l as $f) {
            $s .=
                '<li><p class="date">' .
                GENRES_FICHE[$f['genre']] .
                '</p><h2>' .
                h($f['nom']) .
                '</h2>' .
                ($f['activite'] !== '' ? '<p><strong>' . h($f['activite']) . '</strong></p>' : '') .
                ($f['texte'] !== '' ? '<p>' . nl2br(h($f['texte'])) . '</p>' : '') .
                '<p class="contact-a">' .
                implode(
                    '<br>',
                    array_filter([
                        h($f['adresse']),
                        $f['telephone'] !== ''
                            ? '<a href="tel:' .
                                h(preg_replace('/[^0-9+]/', '', $f['telephone'])) .
                                '">' .
                                h($f['telephone']) .
                                '</a>'
                            : '',
                        $f['courriel'] !== ''
                            ? '<a href="' . ecrireA($f['courriel']) . '">' . h($f['courriel']) . '</a>'
                            : '',
                        preg_match('~^https?://~', $f['site'])
                            ? '<a href="' .
                                h($f['site']) .
                                '">' .
                                h(preg_replace('~^https?://(www\.)?|/$~D', '', $f['site'])) .
                                '</a>'
                            : '',
                    ]),
                ) .
                '</p></li>';
        }
        $s .= '</ul>';
    } else {
        $s .=
            '<p role="status">' .
            ($q !== '' || $g
                ? 'Rien trouvé. <a href="' . chemin('annuaire') . '">Voir tout l\'annuaire</a>'
                : 'L\'annuaire se remplit. Revenez bientôt.') .
            '</p>';
    }
    $champ = fn(
        string $n,
        string $t,
        int $max,
        bool $requis = false,
        string $type = 'text',
    ) => "<p><label for=\"f_$n\">$t" .
        ($requis ? '' : ' <span class="facultatif">(facultatif)</span>') .
        "</label><input id=\"f_$n\" name=\"$n\" type=\"$type\" maxlength=\"$max\" value=\"" .
        h(champ($n, $max)) .
        '"' .
        ($requis ? ' required' : '') .
        '></p>';
    $s .=
        '<details class="proposer"' .
        ($e ? ' open' : '') .
        '><summary>Vous tenez une association, un commerce, un cabinet ? Proposez votre fiche</summary>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin('annuaire') .
        '">' .
        champJeton() .
        piege() .
        $champ('nom', 'Nom', 120, true) .
        '<p><label for="f_genre">Catégorie</label><select id="f_genre" name="genre" required><option value="">Choisir</option>';
    foreach (GENRES_FICHE as $k => $t) {
        $s .= "<option value=\"$k\"" . (champ('genre') === $k ? ' selected' : '') . ">$t</option>";
    }
    $s .=
        '</select></p>' .
        $champ('activite', 'Activité, en quelques mots', 160) .
        '<p><label for="f_texte">Présentation <span class="facultatif">(facultatif)</span></label><textarea id="f_texte" name="texte" rows="4" maxlength="1500">' .
        h(champ('texte', 1500)) .
        '</textarea></p>' .
        $champ('adresse', 'Adresse', 200) .
        $champ('telephone', 'Téléphone', 30, false, 'tel') .
        $champ('courriel', 'Courriel', 200, true, 'email') .
        $champ('site', 'Site internet', 300, false, 'url') .
        '<p class="note">Tout ce que vous écrivez ici sera affiché sur le site, courriel compris. La mairie relit chaque fiche avant de la mettre en ligne.</p><p><button class="btn">Proposer cette fiche</button></p></form></details></div>';
    page('Annuaire', $s, '', 'Annuaire');
}

function gAnnuaire(?int $id, bool $nouvelle, bool $post): never
{
    $f = $id ? ligne('SELECT * FROM fiches WHERE id=?', [$id]) : null;
    if ($id && !$f) {
        gErreur();
    }
    if ($post && !$id && !$nouvelle && champ('faire') === 'associations') {
        $c = array_values(
            array_intersect(
                (array) reglage('associations_a_valider', []),
                is_array($_POST['asso'] ?? null) ? $_POST['asso'] : [],
            ),
        );
        foreach ($c as $n) {
            faire("INSERT INTO fiches (genre, nom, cree) VALUES ('association',?,?)", [
                mb_convert_case($n, MB_CASE_TITLE),
                date('c'),
            ]);
        }
        regler('associations_a_valider', []);
        dire(
            $c
                ? count($c) .
                    ' fiche' .
                    (count($c) > 1 ? 's' : '') .
                    ' ajoutée' .
                    (count($c) > 1 ? 's' : '') .
                    ' à l\'annuaire. Complétez-les quand vous voulez.'
                : 'Aucune association ajoutée.',
        );
        aller('gestion/annuaire');
    }
    if ($f || $nouvelle) {
        $e = [];
        $f ??= [
            'genre' => 'association',
            'nom' => '',
            'activite' => '',
            'texte' => '',
            'adresse' => '',
            'telephone' => '',
            'courriel' => '',
            'site' => '',
            'publie' => 1,
        ];
        if ($post) {
            if ($id && champ('faire') === 'supprimer') {
                faire('DELETE FROM fiches WHERE id=?', [$id]);
                dire('Fiche supprimée.');
                aller('gestion/annuaire');
            }
            foreach (
                [
                    'nom' => 120,
                    'activite' => 160,
                    'texte' => 1500,
                    'adresse' => 200,
                    'telephone' => 30,
                    'courriel' => 200,
                    'site' => 300,
                ]
                as $k => $m
            ) {
                $f[$k] = champ($k, $m);
            }
            $f['genre'] = isset(GENRES_FICHE[champ('genre')]) ? champ('genre') : 'autre';
            if ($f['nom'] === '') {
                $e[] = 'Indiquez le nom.';
            }
            if ($f['courriel'] !== '' && !courrielValide($f['courriel'])) {
                $e[] = 'Le courriel n\'est pas valide.';
            }
            if ($f['site'] !== '' && !preg_match('~^https?://[^\s"<>]+\.[^\s"<>]+$~D', $f['site'])) {
                $e[] = 'L\'adresse du site commence par https://.';
            }
            if (!$e) {
                $p = [
                    $f['genre'],
                    $f['nom'],
                    $f['activite'],
                    $f['texte'],
                    $f['adresse'],
                    $f['telephone'],
                    $f['courriel'],
                    $f['site'],
                ];
                if ($id) {
                    faire(
                        'UPDATE fiches SET genre=?, nom=?, activite=?, texte=?, adresse=?, telephone=?, courriel=?, site=?, publie=1 WHERE id=?',
                        [...$p, $id],
                    );
                } else {
                    faire(
                        'INSERT INTO fiches (genre, nom, activite, texte, adresse, telephone, courriel, site, cree) VALUES (?,?,?,?,?,?,?,?,?)',
                        [...$p, date('c')],
                    );
                }
                dire('Fiche en ligne.');
                aller('gestion/annuaire');
            }
            http_response_code(422);
        }
        $champ = fn(
            string $n,
            string $t,
            int $max,
            string $type = 'text',
        ) => "<p><label for=\"$n\">$t</label><input id=\"$n\" name=\"$n\" type=\"$type\" maxlength=\"$max\" value=\"" .
            h($f[$n]) .
            '"' .
            ($n === 'nom' ? ' required' : '') .
            '></p>';
        $s =
            fautes($e) .
            '<form method="post" action="' .
            chemin('gestion/annuaire/' . ($id ?: 'nouvelle')) .
            '" class="etroit">' .
            champJeton() .
            $champ('nom', 'Nom', 120) .
            '<p><label for="genre">Catégorie</label><select id="genre" name="genre">';
        foreach (GENRES_FICHE as $k => $t) {
            $s .= "<option value=\"$k\"" . ($f['genre'] === $k ? ' selected' : '') . ">$t</option>";
        }
        $s .=
            '</select></p>' .
            $champ('activite', 'Activité, en quelques mots', 160) .
            '<p><label for="texte">Présentation</label><textarea id="texte" name="texte" rows="5" maxlength="1500">' .
            h($f['texte']) .
            '</textarea></p>' .
            $champ('adresse', 'Adresse', 200) .
            $champ('telephone', 'Téléphone', 30, 'tel') .
            $champ('courriel', 'Courriel', 200, 'email') .
            $champ('site', 'Site internet', 300, 'url') .
            '<p class="actions"><button>' .
            ($id && !$f['publie'] ? 'Mettre en ligne' : 'Enregistrer') .
            '</button></p></form>' .
            ($id
                ? bouton(
                    "gestion/annuaire/$id",
                    'supprimer',
                    $f['publie'] ? 'Supprimer la fiche' : 'Refuser et supprimer',
                    'danger',
                )
                : '');
        g($id ? $f['nom'] : 'Nouvelle fiche', $s, 'modules');
    }
    $s =
        '<p class="actions"><a class="btn" href="' .
        chemin('gestion/annuaire/nouvelle') .
        '">Nouvelle fiche</a><a href="' .
        chemin('annuaire') .
        '">Voir la page des habitants</a></p>';
    if ($l = lignes('SELECT * FROM fiches WHERE publie=0 ORDER BY id')) {
        $s .=
            '<h2>Fiches proposées, à relire</h2><table class="liste"><thead><tr><th scope="col">Fiche</th><th scope="col">Catégorie</th><th scope="col">Contact</th></tr></thead><tbody>';
        foreach ($l as $x) {
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin("gestion/annuaire/$x[id]") .
                '">' .
                h($x['nom']) .
                '</a><br><span class="note etat">À relire</span></th><td>' .
                GENRES_FICHE[$x['genre']] .
                '</td><td>' .
                h($x['courriel']) .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    $l = lignes('SELECT * FROM fiches WHERE publie=1 ORDER BY genre, nom COLLATE NOCASE');
    $s .=
        '<h2>En ligne</h2>' .
        ($l
            ? '<table class="liste"><thead><tr><th scope="col">Fiche</th><th scope="col">Catégorie</th><th scope="col">Contact</th></tr></thead><tbody>'
            : '<p>Aucune fiche pour le moment.</p>');
    foreach ($l as $x) {
        $s .=
            '<tr><th scope="row"><a href="' .
            chemin("gestion/annuaire/$x[id]") .
            '">' .
            h($x['nom']) .
            '</a>' .
            ($x['activite'] === '' && $x['telephone'] === '' && $x['courriel'] === ''
                ? '<br><span class="note">à compléter</span>'
                : '') .
            '</th><td>' .
            GENRES_FICHE[$x['genre']] .
            '</td><td>' .
            h($x['telephone'] ?: $x['courriel']) .
            '</td></tr>';
    }
    $s .= $l ? '</tbody></table>' : '';
    if ($a = (array) reglage('associations_a_valider', [])) {
        $s .=
            '<h2>Associations repérées dans les données publiques</h2><p class="note">Cochez celles qui existent toujours : chacune aura sa fiche, à compléter. Demandez leur accord si leur nom contient celui d\'une personne.</p><form method="post" action="' .
            chemin('gestion/annuaire') .
            '">' .
            champJeton();
        foreach ($a as $x) {
            $s .=
                '<label class="choix"><input type="checkbox" name="asso[]" value="' .
                h($x) .
                '"> ' .
                h($x) .
                '</label>';
        }
        $s .=
            '<p><button name="faire" value="associations" class="second">Créer les fiches cochées</button></p></form>';
    }
    g('Annuaire', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Chaque fiche publiée se trouve par la recherche du site. */
function rechercheAnnuaire(callable $va, string $q): array
{
    $r = [];
    foreach (lignes('SELECT * FROM fiches WHERE publie=1 ORDER BY nom COLLATE NOCASE') as $x) {
        if ($va($x['nom'], $x['activite'], $x['texte'])) {
            $r[] = [
                'annuaire?q=' . rawurlencode($x['nom']),
                $x['nom'],
                $x['activite'] ?: extrait($x['texte'], 160),
                'Annuaire',
            ];
        }
    }
    return $r;
}

return [
    'nom' => 'Annuaire',
    'resume' =>
        'Associations, commerces, artisans, professionnels de santé : chacun a sa fiche. Ils peuvent la proposer eux-mêmes, vous la relisez avant de la mettre en ligne.',
    'pictogramme' => '*M6 2h14v20H6zM10 6h6.5v5H10z|M2.5 5h2.2v3H2.5z|M2.5 10.5h2.2v3H2.5z|M2.5 16h2.2v3H2.5z',
    'pages' => ['annuaire' => ['Annuaire', pageFormulaire('annuaireCommune')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gAnnuaire($id, $suite === 'nouvelle', $post),
    'attente' => fn() => valeur('SELECT count(*) FROM fiches WHERE publie=0'),
    'a_faire' => fn() => ($n = valeur('SELECT count(*) FROM fiches WHERE publie=0'))
        ? [
            [
                'gestion/annuaire',
                $n . ' fiche' . ($n > 1 ? 's' : '') . ' proposée' . ($n > 1 ? 's' : '') . ' pour l\'annuaire',
                'à relire',
            ],
        ]
        : [],
    'recherche' => 'rechercheAnnuaire',
];
