<?php
declare(strict_types=1);
// Espace mairie : actualités, événements et alertes. Les écrire, les programmer, les retirer, en tirer une affiche.

const TYPES = ['actu' => 'Actualité', 'evenement' => 'Événement', 'alerte' => 'Alerte'];

function tableau(array $l): string
{
    $s =
        '<table class="liste"><thead><tr><th scope="col">Titre</th><th scope="col">Type</th><th scope="col">Jusqu\'au</th><th scope="col">Actions</th></tr></thead><tbody>';
    foreach ($l as $x) {
        $fin = $x['type'] === 'evenement' ? $x['jour'] : $x['fin'];
        $s .=
            '<tr><th scope="row"><a href="' .
            chemin("gestion/publier/$x[id]") .
            '">' .
            h($x['titre']) .
            '</a>' .
            (!$x['reseau'] && (int) $x['publie'] === 0
                ? '<br><span class="note etat">Brouillon</span>'
                : (!$x['reseau'] && ($x['debut'] ?? null) > aujourdhui()
                    ? '<br><span class="note etat">En ligne le ' . h(dateFr($x['debut'], false)) . '</span>'
                    : '')) .
            ($x['reseau']
                ? '<br><span class="note">Communauté de communes' .
                    ((int) $x['publie'] === 1
                        ? ''
                        : ((int) $x['publie'] === 0
                            ? ', en attente de votre réponse'
                            : ', masquée')) .
                    '</span>'
                : '') .
            '</th><td>' .
            TYPES[$x['type']] .
            '</td><td>' .
            ($fin ? h(dateFr($fin, false)) . ($fin < aujourdhui() ? ' (retirée)' : '') : 'sans fin') .
            '</td><td><a href="' .
            chemin("gestion/affiche/$x[id]") .
            '">Affiche A4<span class="cache"> : ' .
            h($x['titre']) .
            '</span></a></td></tr>';
    }
    return $s . '</tbody></table>';
}

function publications(): never
{
    $l = lignes('SELECT * FROM articles ORDER BY id DESC');
    g(
        'Publications',
        '<p><a class="btn" href="' .
            chemin('gestion/publier?type=actu') .
            '">Publier une actualité</a></p>' .
            ($l ? tableau($l) : '<p>Rien n\'a encore été publié.</p>'),
        'publications',
    );
}

/** Publication envoyée par la communauté de communes : la commune ne la modifie pas, elle choisit de l'afficher ou non. */
function partagee(array $x, bool $post): never
{
    if ($post && in_array($f = champ('faire'), ['afficher', 'masquer'], true)) {
        faire('UPDATE articles SET publie=? WHERE id=?', [$f === 'afficher' ? 1 : -1, $x['id']]);
        noter(
            ($f === 'afficher'
                ? 'Publication de la communauté de communes affichée : '
                : 'Publication de la communauté de communes masquée : ') . $x['titre'],
        );
        dire($f === 'afficher' ? 'Elle est affichée sur votre site.' : 'Elle n\'est pas affichée sur votre site.');
        aller('gestion/publications');
    }
    $a = "gestion/publier/$x[id]";
    $boutons =
        (int) $x['publie'] === 1
            ? bouton($a, 'masquer', 'Ne plus l\'afficher', 'second')
            : bouton($a, 'afficher', 'L\'afficher sur le site') .
                ((int) $x['publie'] === 0 ? bouton($a, 'masquer', 'Non merci', 'second') : '');
    g(
        'Publication de la communauté de communes',
        '<p class="chapo">Envoyée par : ' .
            h(reglage('reseau')['nom'] ?? 'la communauté de communes') .
            '. Vous ne pouvez pas la modifier, seulement choisir de l\'afficher ou non.</p><div class="etape"><h2>' .
            h($x['titre']) .
            '</h2>' .
            texte($x['texte']) .
            ($x['fin'] ? '<p class="note">Affichée jusqu\'au ' . h(dateFr($x['fin'], false)) . '</p>' : '') .
            '</div><div class="actions">' .
            $boutons .
            '</div>',
        'publications',
    );
}

function publier(?int $id, bool $post): never
{
    $x = $id ? ligne('SELECT * FROM articles WHERE id=?', [$id]) : null;
    if ($id && !$x) {
        gErreur();
    }
    if ($x && $x['reseau']) {
        partagee($x, $post);
    }
    $type = $x['type'] ?? ($post ? champ('type') : $_GET['type'] ?? 'actu');
    if (!is_string($type) || !isset(TYPES[$type])) {
        $type = 'actu';
    }
    $e = [];
    $x ??= [
        'titre' => '',
        'texte' => '',
        'image' => null,
        'lieu' => '',
        'jour' => '',
        'heure' => '',
        'debut' => null,
        'publie' => 1,
        'fin' => ['actu' => plus(aujourdhui(), 60), 'alerte' => plus(aujourdhui(), 2), 'evenement' => null][$type],
    ];
    if ($post && $id && champ('faire') === 'reprendre') {
        reprendreVersion('article', $id, $x); // une version gardée revient à la place du texte en cours
        aller("gestion/publier/$id");
    }
    $avant = $x;
    if ($post) {
        foreach (['titre' => 140, 'lieu' => 140, 'jour' => 10, 'heure' => 5, 'fin' => 10] as $k => $m) {
            $x[$k] = champ($k, $m) ?: null;
        }
        $x['texte'] = champ('texte', 12000);
        if (!$x['titre']) {
            $e[] = 'Donnez un titre.';
        }
        if ($type === 'evenement' && !jourValide($x['jour'])) {
            $e[] = 'Indiquez le jour de l\'événement.';
        }
        if ($type !== 'evenement') {
            $x['jour'] = $x['heure'] = $x['lieu'] = null;
        } else {
            $x['fin'] = null;
        }
        if ($x['heure'] && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $x['heure'])) {
            $e[] = 'L\'heure n\'est pas valide.';
        }
        if ($x['fin'] && !jourValide($x['fin'])) {
            $e[] = 'La date de fin n\'est pas valide.';
        }
        $x['image'] = photoRecue('photo', $x['image'], $e);
        $x['debut'] =
            $type !== 'alerte' && jourValide(champ('debut', 10)) && champ('debut', 10) > aujourdhui()
                ? champ('debut', 10)
                : null; // un jour passé ou d'aujourd'hui : en ligne tout de suite
        $faire = $type === 'alerte' ? 'publier' : champ('faire');
        $x['publie'] = in_array($faire, ['brouillon', 'apercu'], true) ? 0 : 1;
        if (!$e) {
            $p = [
                $x['titre'],
                $x['texte'],
                $x['image'],
                $x['lieu'],
                $x['jour'],
                $x['heure'],
                $x['fin'],
                $x['debut'],
                $x['publie'],
            ];
            if ($id) {
                garderVersion('article', $id, $avant, (string) $x['titre'], (string) $x['texte']);
                faire(
                    'UPDATE articles SET titre=?, texte=?, image=?, lieu=?, jour=?, heure=?, fin=?, debut=?, publie=? WHERE id=?',
                    [...$p, $id],
                );
            } else {
                $id = faire(
                    'INSERT INTO articles (titre, texte, image, lieu, jour, heure, fin, debut, publie, type, cree) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [...$p, $type, date('c')],
                );
            }
            if ($faire === 'apercu') {
                aller("actualites/$id");
            }
            if ($faire === 'brouillon') {
                dire('Brouillon enregistré. Vous seul le voyez, tant qu\'il n\'est pas publié.');
                aller("gestion/publier/$id");
            }
            dire(
                $x['debut']
                    ? 'C\'est prêt : la publication sera en ligne le ' . dateFr($x['debut'], false) . '.'
                    : 'C\'est en ligne.',
            );
            aller('gestion/publications');
        }
        http_response_code(422);
    }
    $s =
        fautes($e) .
        '<form method="post" enctype="multipart/form-data" class="fiche" action="' .
        chemin('gestion/publier' . ($id ? "/$id" : '')) .
        '">' .
        champJeton() .
        '<input type="hidden" name="type" value="' .
        $type .
        '">' .
        '<p><label for="titre">Titre</label><input id="titre" name="titre" value="' .
        h($x['titre']) .
        '" required maxlength="140"></p>';
    if ($type === 'evenement') {
        $s .=
            '<div class="cote"><p><label for="jour">Jour</label><input id="jour" name="jour" type="date" value="' .
            h($x['jour']) .
            '" required></p><p><label for="heure">Heure (facultatif)</label><input id="heure" name="heure" type="time" value="' .
            h($x['heure']) .
            '"></p></div><p><label for="lieu">Lieu (facultatif)</label><input id="lieu" name="lieu" value="' .
            h($x['lieu']) .
            '" maxlength="140"></p>';
    }
    $s .=
        '<p><label for="texte">Texte</label><textarea id="texte" name="texte" rows="' .
        ($type === 'alerte' ? 3 : 12) .
        '" maxlength="12000" aria-describedby="aide"' .
        ($type === 'alerte' ? '' : ' data-editeur data-photos' . boutonsEditeur()) .
        '>' .
        h($x['texte']) .
        '</textarea><small id="aide">Laissez une ligne vide entre deux paragraphes. Commencez une ligne par un tiret pour faire une liste. Les adresses internet deviennent des liens toutes seules.</small></p>';
    if ($type !== 'alerte') {
        $s .= choixPhoto('photo', 'Photo', $x['image']);
    }
    if ($type !== 'evenement') {
        $s .=
            '<p><label for="fin">' .
            ($type === 'alerte' ? 'Retirer l\'alerte après le' : 'Retirer automatiquement après le') .
            '</label><input id="fin" name="fin" type="date" value="' .
            h($x['fin']) .
            '"><small>Vide : la publication reste en ligne sans limite.</small></p>';
    }
    $brouillon = $id && (int) $x['publie'] === 0;
    if ($type !== 'alerte') {
        $s .=
            '<p><label for="debut">Mettre en ligne à partir du <span class="facultatif">(facultatif)</span></label><input id="debut" name="debut" type="date" value="' .
            h((string) $x['debut']) .
            '"><small>Vide : en ligne dès que vous publiez.</small></p>';
    }
    if ($brouillon) {
        $s .=
            '<p class="note"><strong>Brouillon.</strong> Vous seul le voyez. <a href="' .
            chemin("actualites/$id") .
            '">Voir la page telle qu\'elle sera</a></p>';
    }
    $s .=
        '<p class="actions"><button name="faire" value="publier">' .
        ($id && !$brouillon ? 'Enregistrer' : 'Publier') .
        '</button>' .
        ($type === 'alerte'
            ? ''
            : '<button name="faire" value="apercu" class="second">Voir avant de publier</button><button name="faire" value="brouillon" class="second">' .
                ($id && !$brouillon ? 'Repasser en brouillon' : 'Enregistrer en brouillon') .
                '</button>') .
        '</p></form>' .
        ($id ? versionsGardees('article', $id, "gestion/publier/$id") : '') .
        ($id ? bouton("gestion/supprimer/$id", 'supprimer', 'Supprimer définitivement', 'danger') : '');
    g(
        $id
            ? 'Modifier'
            : [
                'actu' => 'Publier une actualité',
                'evenement' => 'Annoncer un événement',
                'alerte' => 'Prévenir les habitants',
            ][$type],
        $s,
        'publications',
    );
}

function supprimer(int $id): never
{
    if (valeur('SELECT 1 FROM articles WHERE id=? AND reseau IS NULL', [$id])) {
        oublierVersions('article', $id);
    }
    faire('DELETE FROM articles WHERE id=? AND reseau IS NULL', [$id]); // une publication de la communauté de communes se masque, elle ne se supprime pas ici
    dire('Publication supprimée.');
    aller('gestion/publications');
}

/** Feuille A4 pour le panneau d'affichage. */
function affiche(int $id): never
{
    $x = ligne('SELECT * FROM articles WHERE id=?', [$id]);
    if (!$x) {
        gErreur();
    }
    $q =
        $x['type'] === 'evenement'
            ? '<p class="quand">' .
                h(ucfirst(dateFr($x['jour'])) . ($x['heure'] ? ', ' . heureFr($x['heure']) : '')) .
                ($x['lieu'] ? '<br>' . h($x['lieu']) : '') .
                '</p>'
            : '';
    papier(
        'Affiche : ' . $x['titre'],
        '<header>' .
            photo(reglage('blason'), '', 'blason', 'vignette', true) .
            '<p class="commune">' .
            h(reglage('nom')) .
            '</p>' .
            '</header><h1>' .
            h($x['titre']) .
            '</h1>' .
            $q .
            photo($x['image'], '', 'pleine', 'pleine', true) .
            '<div class="texte">' .
            texte($x['texte']) .
            '</div><footer>Mairie ' .
            h(de(reglage('nom')) . ', ' . reglage('telephone')) .
            '. Affiché le ' .
            h(dateFr(aujourdhui(), false)) .
            '.</footer>',
        'affiche',
    );
}

function papier(string $titre, string $corps, string $classe): never
{
    entetes();
    echo tete($titre, 'papier') .
        '<body class="' .
        $classe .
        '"><p class="gestes-papier"><button type="button" data-imprimer>Imprimer</button> <a href="' .
        chemin('gestion') .
        '">Revenir</a></p><article>' .
        $corps .
        '</article><script src="' .
        actif('gestion.js') .
        '" defer></script></body></html>';
    exit();
}
