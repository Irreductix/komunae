<?php
declare(strict_types=1);
// Module « Cimetière » : concessions, titulaires, défunts, échéances. Rien n'est publié sur le site.

const SEPULTURES = [
    'terre' => 'Pleine terre',
    'caveau' => 'Caveau',
    'columbarium' => 'Case de columbarium',
    'cavurne' => 'Cavurne',
    'commun' => 'Terrain commun',
];

/** Fin d'une concession : la date de début plus la durée. Une durée de zéro veut dire perpétuelle, sans fin. */
function finConcession(?string $debut, int $duree): ?string
{
    return $debut && $duree > 0 ? date('Y-m-d', strtotime("$debut +$duree year")) : null;
}

function echeance(?string $fin): string
{
    if (!$fin) {
        return 'perpétuelle';
    }
    $j = (int) round((strtotime($fin) - strtotime(aujourdhui())) / 86400);
    return $j < 0
        ? 'échue depuis le ' . dateFr($fin, false)
        : dateFr($fin, false) . ($j <= 365 ? ', dans ' . ($j < 60 ? "$j jours" : round($j / 30.4) . ' mois') : '');
}

function gCimetiere(?int $id, bool $nouvelle, bool $post): never
{
    if ($id === null && !$nouvelle) {
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
        $ech = ($_GET['vue'] ?? '') === 'echeances';
        $m = "%$q%";
        $l = lignes(
            'SELECT c.*, (SELECT count(*) FROM defunts WHERE concession_id=c.id) n FROM concessions c WHERE 1' .
                ($ech ? ' AND fin IS NOT NULL AND fin<=?' : '') .
                ($q !== ''
                    ? ' AND (titulaire LIKE ? OR emplacement LIKE ? OR numero LIKE ? OR EXISTS (SELECT 1 FROM defunts d WHERE d.concession_id=c.id AND d.nom LIKE ?))'
                    : '') .
                ' ORDER BY ' .
                ($ech ? 'fin' : 'emplacement COLLATE NOCASE') .
                ' LIMIT 2000',
            [...$ech ? [plus(aujourdhui(), 365)] : [], ...$q !== '' ? [$m, $m, $m, $m] : []],
        );
        $s =
            '<div class="barre"><form method="get" action="' .
            chemin('gestion/cimetiere') .
            '" class="recherche" role="search"><label for="q">Chercher un nom, un emplacement, un numéro</label><div><input id="q" name="q" type="search" value="' .
            h($q) .
            '"><button class="second">Chercher</button></div></form><p><a class="btn" href="' .
            chemin('gestion/cimetiere/nouvelle') .
            '">Ajouter une concession</a></p></div>' .
            '<p>' .
            ($ech
                ? '<strong>Échues ou à échéance dans l\'année.</strong> <a href="' .
                    chemin('gestion/cimetiere') .
                    '">Tout afficher</a>'
                : '<a href="' .
                    chemin('gestion/cimetiere?vue=echeances') .
                    '">Voir seulement les échéances de l\'année</a>') .
            '</p>';
        if ($l) {
            $s .=
                '<table class="liste"><thead><tr><th scope="col">Emplacement</th><th scope="col">Titulaire</th><th scope="col">Défunts</th><th scope="col">Échéance</th></tr></thead><tbody>';
            foreach ($l as $c) {
                $s .=
                    '<tr><th scope="row"><a href="' .
                    chemin("gestion/cimetiere/$c[id]") .
                    '">' .
                    h($c['emplacement']) .
                    '</a><br><span class="note">' .
                    SEPULTURES[$c['genre']] .
                    '</span></th><td>' .
                    h($c['titulaire']) .
                    '</td><td>' .
                    (int) $c['n'] .
                    '</td><td' .
                    ($c['fin'] && $c['fin'] <= plus(aujourdhui(), 365) ? ' class="alerte-date"' : '') .
                    '>' .
                    h(echeance($c['fin'])) .
                    '</td></tr>';
            }
            $s .= '</tbody></table>';
        } else {
            $s .=
                '<p>' .
                ($q !== '' || $ech
                    ? 'Rien ne correspond.'
                    : 'Aucune concession enregistrée. Commencez par la première.') .
                '</p>';
        }
        g('Cimetière', $s, 'modules');
    }
    $c =
        $id !== null
            ? ligne('SELECT * FROM concessions WHERE id=?', [$id])
            : [
                'emplacement' => '',
                'genre' => 'terre',
                'titulaire' => '',
                'contact' => '',
                'debut' => '',
                'duree' => 30,
                'numero' => '',
                'note' => '',
            ];
    if (!$c) {
        gErreur();
    }
    $e = [];
    if ($post) {
        $f = champ('faire');
        if ($id !== null && $f === 'supprimer') {
            faire('DELETE FROM concessions WHERE id=?', [$id]);
            noter("Concession supprimée : $c[emplacement]");
            dire('Concession supprimée.');
            aller('gestion/cimetiere');
        }
        if ($id !== null && $f === 'retirer' && ctype_digit(champ('defunt'))) {
            faire('DELETE FROM defunts WHERE id=? AND concession_id=?', [(int) champ('defunt'), $id]);
            aller("gestion/cimetiere/$id");
        }
        if ($id !== null && $f === 'defunt') {
            if (champ('nom', 120) === '') {
                dire('Indiquez le nom du défunt.');
            } else {
                faire('INSERT INTO defunts (concession_id, nom, naissance, deces, inhumation) VALUES (?,?,?,?,?)', [
                    $id,
                    champ('nom', 120),
                    champ('naissance', 20),
                    champ('deces', 20),
                    champ('inhumation', 20),
                ]);
            }
            aller("gestion/cimetiere/$id");
        }
        if ($id !== null && $f === 'renouveler' && $c['fin'] && $c['duree'] > 0) {
            $d = $c['fin'];
            faire('UPDATE concessions SET debut=?, fin=? WHERE id=?', [$d, finConcession($d, (int) $c['duree']), $id]);
            noter("Concession renouvelée : $c[emplacement]");
            dire('Concession renouvelée pour ' . (int) $c['duree'] . ' ans, à partir du ' . dateFr($d, false) . '.');
            aller("gestion/cimetiere/$id");
        }
        foreach (
            [
                'emplacement' => 80,
                'titulaire' => 160,
                'contact' => 300,
                'debut' => 10,
                'numero' => 40,
                'note' => 1500,
                'genre' => 20,
            ]
            as $k => $n
        ) {
            $c[$k] = champ($k, $n);
        }
        $c['duree'] = champ('perpetuelle') === '1' ? 0 : (int) champ('duree', 3);
        if ($c['emplacement'] === '') {
            $e[] = 'Indiquez l\'emplacement : carré, rang, numéro.';
        }
        if ($c['titulaire'] === '') {
            $e[] = 'Indiquez le titulaire.';
        }
        if (!isset(SEPULTURES[$c['genre']])) {
            $e[] = 'Choisissez le type de sépulture.';
        }
        if ($c['debut'] !== '' && !jourValide($c['debut'])) {
            $e[] = 'La date de début n\'est pas valide.';
        }
        if ($c['duree'] < 0 || $c['duree'] > 99 || (champ('perpetuelle') !== '1' && $c['duree'] === 0)) {
            $e[] = 'Indiquez la durée en années, ou cochez « perpétuelle ».';
        }
        if (!$e) {
            $p = [
                $c['emplacement'],
                $c['genre'],
                $c['titulaire'],
                $c['contact'],
                $c['debut'] ?: null,
                $c['duree'],
                finConcession($c['debut'] ?: null, $c['duree']),
                $c['numero'],
                $c['note'],
            ];
            if ($id !== null) {
                faire(
                    'UPDATE concessions SET emplacement=?, genre=?, titulaire=?, contact=?, debut=?, duree=?, fin=?, numero=?, note=? WHERE id=?',
                    [...$p, $id],
                );
            } else {
                $id = faire(
                    'INSERT INTO concessions (emplacement, genre, titulaire, contact, debut, duree, fin, numero, note) VALUES (?,?,?,?,?,?,?,?,?)',
                    $p,
                );
                noter("Concession ajoutée : $c[emplacement]");
            }
            dire('Concession enregistrée.');
            aller("gestion/cimetiere/$id");
        }
        http_response_code(422);
    }
    $s =
        '<p><a href="' .
        chemin('gestion/cimetiere') .
        '">Toutes les concessions</a></p><div class="deux-colonnes"><form method="post" action="' .
        chemin('gestion/cimetiere/' . ($id ?? 'nouvelle')) .
        '">' .
        champJeton() .
        fautes($e) .
        '<p><label for="emplacement">Emplacement</label><input id="emplacement" name="emplacement" value="' .
        h($c['emplacement']) .
        '" required maxlength="80" placeholder="Carré B, rang 3, tombe 12"></p><fieldset><legend>Type de sépulture</legend>';
    foreach (SEPULTURES as $k => $t) {
        $s .=
            '<label class="choix"><input type="radio" name="genre" value="' .
            $k .
            '"' .
            ($c['genre'] === $k ? ' checked' : '') .
            '> ' .
            $t .
            '</label>';
    }
    $s .=
        '</fieldset><p><label for="titulaire">Titulaire</label><input id="titulaire" name="titulaire" value="' .
        h($c['titulaire']) .
        '" required maxlength="160"></p>' .
        '<p><label for="contact">Pour joindre la famille (facultatif)</label><textarea id="contact" name="contact" rows="2" maxlength="300">' .
        h($c['contact']) .
        '</textarea></p>' .
        '<div class="cote"><p><label for="debut">Début</label><input id="debut" name="debut" type="date" value="' .
        h($c['debut']) .
        '"></p><p><label for="duree">Durée, en années</label><input id="duree" name="duree" type="number" min="1" max="99" value="' .
        ((int) $c['duree'] ?: '') .
        '"></p></div>' .
        '<label class="choix"><input type="checkbox" name="perpetuelle" value="1"' .
        ($id !== null && (int) $c['duree'] === 0 ? ' checked' : '') .
        '> Concession perpétuelle</label>' .
        '<p><label for="numero">Numéro du titre (facultatif)</label><input id="numero" name="numero" value="' .
        h($c['numero']) .
        '" maxlength="40"></p>' .
        '<p><label for="note">Notes (facultatif)</label><textarea id="note" name="note" rows="3" maxlength="1500">' .
        h($c['note']) .
        '</textarea></p>' .
        '<p class="actions"><button>Enregistrer</button>' .
        ($id !== null ? '<button name="faire" value="supprimer" class="danger">Supprimer la concession</button>' : '') .
        '</p></form>';
    if ($id !== null) {
        $s .=
            '<div><h2>Échéance</h2><p' .
            ($c['fin'] && $c['fin'] <= plus(aujourdhui(), 365) ? ' class="alerte-date"' : '') .
            '>' .
            h(ucfirst(echeance($c['fin'] ?? null))) .
            '</p>' .
            ($c['fin'] && $c['duree'] > 0
                ? bouton(
                    "gestion/cimetiere/$id",
                    'renouveler',
                    'Renouveler pour ' . (int) $c['duree'] . ' ans',
                    'second',
                )
                : '') .
            '<h2>Défunts</h2>';
        $d = lignes('SELECT * FROM defunts WHERE concession_id=? ORDER BY id', [$id]);
        if ($d) {
            $s .= '<ul class="afaire">';
            foreach ($d as $x) {
                $s .=
                    '<li><span><strong>' .
                    h($x['nom']) .
                    '</strong>' .
                    ($x['naissance'] || $x['deces']
                        ? ' <span class="note">' .
                            h(implode(' - ', array_filter([$x['naissance'], $x['deces']]))) .
                            '</span>'
                        : '') .
                    ($x['inhumation'] ? '<br><span class="note">Inhumation : ' . h($x['inhumation']) . '</span>' : '') .
                    '</span><form method="post" action="' .
                    chemin("gestion/cimetiere/$id") .
                    '" class="simple">' .
                    champJeton() .
                    '<input type="hidden" name="defunt" value="' .
                    $x['id'] .
                    '"><button name="faire" value="retirer" class="petit danger">Retirer<span class="cache"> : ' .
                    h($x['nom']) .
                    '</span></button></form></li>';
            }
            $s .= '</ul>';
        } else {
            $s .= '<p>Aucun défunt enregistré.</p>';
        }
        $s .=
            '<form method="post" action="' .
            chemin("gestion/cimetiere/$id") .
            '">' .
            champJeton() .
            '<p><label for="nom">Ajouter un défunt : nom et prénom</label><input id="nom" name="nom" maxlength="120" required></p><div class="cote"><p><label for="naissance">Naissance</label><input id="naissance" name="naissance" maxlength="20" placeholder="1931"></p><p><label for="deces">Décès</label><input id="deces" name="deces" maxlength="20" placeholder="12/03/2019"></p><p><label for="inhumation">Inhumation</label><input id="inhumation" name="inhumation" maxlength="20"></p></div><p><button name="faire" value="defunt" class="second">Ajouter</button></p></form></div>';
    }
    g($id !== null ? 'Concession ' . $c['emplacement'] : 'Nouvelle concession', $s . '</div>', 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Les concessions échues ou à échéance dans l'année, pour le bureau de l'espace mairie. */
function cimetiereAFaire(): array
{
    $n = valeur('SELECT count(*) FROM concessions WHERE fin IS NOT NULL AND fin<=?', [plus(aujourdhui(), 365)]);
    return $n
        ? [
            [
                'gestion/cimetiere?vue=echeances',
                $n . ' concession' . ($n > 1 ? 's' : '') . ' à renouveler',
                'échue' . ($n > 1 ? 's' : '') . ' ou à échéance dans l\'année',
            ],
        ]
        : [];
}

return [
    'nom' => 'Cimetière',
    'resume' =>
        'Les concessions, leurs titulaires, les défunts et les échéances à venir. Rien n\'est publié sur le site.',
    'pictogramme' => '*M6 19V8l3-5h6l3 5v11zM9 9.5h6v1.7H9zM9 12.8h6v1.7H9z|M3 20.2h18V22H3z',
    'gestion' => fn(?int $id, string $suite, bool $post) => gCimetiere($id, $suite === 'nouvelle', $post),
    'a_faire' => 'cimetiereAFaire',
];
