<?php
declare(strict_types=1);
// Espace mairie : les pages qui restent (vie pratique, village, conseil), leur ordre, leurs brouillons.

function gPages(?int $id, bool $nouvelle, bool $post): never
{
    $p = $id ? ligne('SELECT * FROM pages WHERE id=?', [$id]) : null;
    if ($id && !$p) {
        gErreur();
    }
    if ($post && !$id && champ('faire') === 'associations') {
        $c = array_values(
            array_intersect(
                reglage('associations_a_valider', []),
                is_array($_POST['asso'] ?? null) ? $_POST['asso'] : [],
            ),
        );
        if ($c) {
            faire(
                "INSERT INTO pages (slug, rubrique, titre, texte, ordre) VALUES ('associations','vie-pratique','Associations',?,25) ON CONFLICT(slug) DO UPDATE SET texte=texte || char(10) || excluded.texte",
                [implode("\n", array_map(fn($x) => '- ' . mb_convert_case($x, MB_CASE_TITLE), $c))],
            );
        }
        regler('associations_a_valider', []);
        dire($c ? count($c) . ' associations ajoutées à la page « Associations ».' : 'Aucune association publiée.');
        aller('gestion/pages');
    }
    if (
        $post &&
        !$id &&
        in_array(champ('faire'), ['monter', 'descendre'], true) &&
        ($x = ligne('SELECT * FROM pages WHERE id=?', [(int) champ('page')]))
    ) {
        $l = array_map(
            'intval',
            array_column(lignes('SELECT id FROM pages WHERE rubrique=? ORDER BY ordre, titre', [$x['rubrique']]), 'id'),
        );
        $i = (int) array_search((int) $x['id'], $l, true);
        $j = $i + (champ('faire') === 'monter' ? -1 : 1);
        if (isset($l[$j])) {
            [$l[$i], $l[$j]] = [$l[$j], $l[$i]];
            foreach ($l as $k => $n) {
                faire('UPDATE pages SET ordre=? WHERE id=?', [($k + 1) * 10, $n]);
            }
        }
        aller('gestion/pages');
    }
    if ($post && !$id && in_array(champ('faire'), ['masquer', 'afficher'], true)) {
        if (!in_array(champ('slug', 120), array_column(pagesCommunes(true), 'slug'), true)) {
            aller('gestion/pages');
        }
        $m = array_values(array_diff((array) reglage('communes_masquees', []), [champ('slug', 120)]));
        if (champ('faire') === 'masquer') {
            $m[] = champ('slug', 120);
        }
        regler('communes_masquees', $m);
        dire(
            champ('faire') === 'masquer'
                ? 'Cette page ne s\'affiche plus sur votre site.'
                : 'Cette page s\'affiche de nouveau sur votre site.',
        );
        aller('gestion/pages');
    }
    if ($p || $nouvelle) {
        $e = [];
        $p ??= ['titre' => '', 'texte' => '', 'rubrique' => 'vie-pratique', 'image' => null, 'ordre' => 50];
        if ($post) {
            if ($id && champ('faire') === 'supprimer') {
                faire('DELETE FROM pages WHERE id=?', [$id]);
                oublierVersions('page', $id);
                dire('Page supprimée.');
                aller('gestion/pages');
            }
            if ($id && champ('faire') === 'reprendre') {
                reprendreVersion('page', $id, $p); // une version gardée revient à la place du texte en cours
                aller("gestion/pages/$id");
            }
            $avant = $p;
            $p['titre'] = champ('titre', 120);
            $p['texte'] = champ('texte', 40000);
            $p['rubrique'] = champ('rubrique') === 'village' ? 'village' : 'vie-pratique';
            if ($p['titre'] === '') {
                $e[] = 'Donnez un titre.';
            }
            $p['image'] = photoRecue('photo', $p['image'], $e);
            if (!$e) {
                $br = (int) in_array(champ('faire'), ['brouillon', 'apercu'], true);
                if ($id) {
                    garderVersion('page', $id, $avant, $p['titre'], $p['texte']);
                    faire('UPDATE pages SET titre=?, texte=?, rubrique=?, image=?, brouillon=? WHERE id=?', [
                        $p['titre'],
                        $p['texte'],
                        $p['rubrique'],
                        $p['image'],
                        $br,
                        $id,
                    ]);
                    $sl = $p['slug'];
                } else {
                    $sl = $b = slug($p['titre']);
                    for ($i = 2; valeur('SELECT 1 FROM pages WHERE slug=?', [$sl]); $i++) {
                        $sl = "$b-$i";
                    }
                    $id = faire(
                        'INSERT INTO pages (slug, titre, texte, rubrique, image, brouillon, ordre) VALUES (?,?,?,?,?,?,?)',
                        [
                            $sl,
                            $p['titre'],
                            $p['texte'],
                            $p['rubrique'],
                            $p['image'],
                            $br,
                            10 +
                            (int) valeur('SELECT coalesce(max(ordre), 0) FROM pages WHERE rubrique=?', [
                                $p['rubrique'],
                            ]),
                        ],
                    );
                }
                if (champ('faire') === 'apercu') {
                    aller("$p[rubrique]/$sl");
                }
                dire(
                    $br
                        ? 'Brouillon enregistré. Vous seul le voyez, tant qu\'il n\'est pas publié.'
                        : 'Page enregistrée.',
                );
                aller($br ? "gestion/pages/$id" : 'gestion/pages');
            }
            http_response_code(422);
        }
        $s =
            fautes($e) .
            '<form method="post" enctype="multipart/form-data" class="fiche" action="' .
            chemin('gestion/pages/' . ($id ?: 'nouvelle')) .
            '">' .
            champJeton() .
            '<p><label for="titre">Titre</label><input id="titre" name="titre" value="' .
            h($p['titre']) .
            '" required maxlength="120"></p><p><label for="rubrique">Rubrique</label><select id="rubrique" name="rubrique"><option value="vie-pratique">Vie pratique</option><option value="village"' .
            ($p['rubrique'] === 'village' ? ' selected' : '') .
            '>Le village</option></select></p><p><label for="texte">Texte</label><textarea id="texte" name="texte" rows="18" aria-describedby="aide" data-editeur data-photos' .
            boutonsEditeur() .
            '>' .
            h($p['texte']) .
            '</textarea><small id="aide">Ligne vide : nouveau paragraphe. Tiret en début de ligne : liste. Deux dièses et un espace en début de ligne : intertitre.</small></p>' .
            choixPhoto('photo', 'Photo en tête de page', $p['image']) .
            ($p['brouillon'] ?? 0
                ? '<p class="note"><strong>Brouillon.</strong> Vous seul voyez cette page.</p>'
                : '') .
            '<p class="actions"><button name="faire" value="publier">' .
            ($id && !($p['brouillon'] ?? 0) ? 'Enregistrer' : 'Publier') .
            '</button><button name="faire" value="apercu" class="second">Voir avant de publier</button><button name="faire" value="brouillon" class="second">' .
            ($id && !($p['brouillon'] ?? 0) ? 'Repasser en brouillon' : 'Enregistrer en brouillon') .
            '</button></p></form>' .
            ($id ? versionsGardees('page', $id, "gestion/pages/$id") : '') .
            ($id ? bouton("gestion/pages/$id", 'supprimer', 'Supprimer la page', 'danger') : '');
        g($id ? $p['titre'] : 'Nouvelle page', $s, 'pages');
    }
    $s =
        '<p><a class="btn" href="' .
        chemin('gestion/pages/nouvelle') .
        '">Nouvelle page</a></p><table class="liste"><thead><tr><th scope="col">Page</th><th scope="col">Rubrique</th><th scope="col">Ordre dans la rubrique</th></tr></thead><tbody>';
    $l = lignes('SELECT * FROM pages ORDER BY rubrique, ordre, titre');
    foreach ($l as $i => $x) {
        $b = fn(string $faire, string $t, bool $ok) => $ok
            ? '<button name="faire" value="' .
                $faire .
                '" class="petit second">' .
                $t .
                '<span class="cache"> ' .
                h($x['titre']) .
                '</span></button>'
            : '';
        $s .=
            '<tr><th scope="row"><a href="' .
            chemin("gestion/pages/$x[id]") .
            '">' .
            h($x['titre']) .
            '</a>' .
            ($x['brouillon'] ? '<br><span class="note etat">Brouillon</span>' : '') .
            '</th><td>' .
            ($x['rubrique'] === 'village' ? 'Le village' : 'Vie pratique') .
            '</td><td><form method="post" action="' .
            chemin('gestion/pages') .
            '" class="simple">' .
            champJeton() .
            '<input type="hidden" name="page" value="' .
            (int) $x['id'] .
            '">' .
            $b('monter', 'Monter', ($l[$i - 1]['rubrique'] ?? '') === $x['rubrique']) .
            ' ' .
            $b('descendre', 'Descendre', ($l[$i + 1]['rubrique'] ?? '') === $x['rubrique']) .
            '</form></td></tr>';
    }
    $s .= '</tbody></table>';
    $s .=
        '<p><a href="' .
        chemin('gestion/reprise') .
        '">Reprendre les pages et les photos de l\'ancien site de la commune</a></p>';
    if ($c = pagesCommunes(true)) {
        $non = (array) reglage('communes_masquees', []);
        $miennes = array_column(lignes('SELECT slug FROM pages'), 'slug');
        $s .=
            '<h2>Pages de la communauté de communes</h2><p class="note">Elles sont écrites une fois pour toutes les communes et s\'affichent dans « Vie pratique ». Vous pouvez en masquer une, ou écrire la vôtre sous le même titre : elle prend alors sa place.</p><table class="liste"><thead><tr><th scope="col">Page</th><th scope="col">Sur votre site</th><th scope="col">Action</th></tr></thead><tbody>';
        foreach ($c as $x) {
            $etat = in_array($x['slug'], $miennes, true)
                ? 'remplacée par la vôtre'
                : (in_array($x['slug'], $non, true)
                    ? 'masquée'
                    : 'affichée');
            $s .=
                '<tr' .
                ($etat === 'affichée' ? '' : ' class="ferme"') .
                '><th scope="row">' .
                ($etat === 'affichée'
                    ? '<a href="' . chemin("vie-pratique/$x[slug]") . '">' . h($x['titre']) . '</a>'
                    : h($x['titre'])) .
                '</th><td>' .
                $etat .
                '</td><td>' .
                ($etat === 'remplacée par la vôtre'
                    ? ''
                    : '<form method="post" action="' .
                        chemin('gestion/pages') .
                        '" class="simple">' .
                        champJeton() .
                        '<input type="hidden" name="slug" value="' .
                        h($x['slug']) .
                        '"><button name="faire" value="' .
                        ($etat === 'masquée' ? 'afficher' : 'masquer') .
                        '" class="petit second">' .
                        ($etat === 'masquée' ? 'Afficher' : 'Masquer') .
                        '<span class="cache"> : ' .
                        h($x['titre']) .
                        '</span></button></form>') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    if ($a = reglage('associations_a_valider', [])) {
        $s .=
            '<h2 id="associations">Associations repérées</h2><p>Elles viennent du répertoire public des entreprises. Cochez celles à afficher sur le site, et demandez leur accord si leur nom contient celui d\'une personne.</p><form method="post" action="' .
            chemin('gestion/pages') .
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
        $s .= '<p><button name="faire" value="associations">Ajouter les associations cochées</button></p></form>';
    }
    g('Pages', $s, 'pages');
}
