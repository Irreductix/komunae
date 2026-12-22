<?php
declare(strict_types=1);
// Espace mairie : les demandes de location de salle, leur dossier et le contrat.

const ETATS = [
    'demande' => 'Demande reçue',
    'option' => 'Acceptée, contrat à signer',
    'signee' => 'Contrat signé',
    'refusee' => 'Refusée',
    'annulee' => 'Annulée',
];

function gSalle(bool $post): never
{
    $l = salles(true);
    if (!$l) {
        g(
            'Salles',
            '<p>Ouvrez une salle à la location : les habitants verront ses jours libres et enverront leur demande en ligne.</p><p><a class="btn" href="' .
                chemin('gestion/salles/nouvelle') .
                '">Ajouter une salle</a></p>',
            'salle',
        );
    }
    $k = $post ? champ('salle', 9) : $_GET['s'] ?? '';
    $c = array_values(array_filter($l, fn($x) => (string) $x['id'] === $k))[0] ?? $l[0];
    $e = [];
    if ($post) {
        $j = champ('jour', 10);
        if (!jourValide($j) || $j < aujourdhui()) {
            $e[] = 'Indiquez un jour à venir.';
        } elseif (in_array($j, joursPris($c['id']), true)) {
            $e[] = 'Ce jour est déjà pris.';
        }
        if (champ('nom') === '') {
            $e[] = 'Indiquez pour qui.';
        }
        if (!$e) {
            faire("INSERT INTO reservations (salle_id, jour, etat, nom, tarif, cree) VALUES (?,?,'signee',?,?,?)", [
                $c['id'],
                $j,
                champ('nom'),
                'Réservé par la mairie',
                date('c'),
            ]);
            dire("$c[nom] : le " . dateFr($j) . ' est bloqué.');
            aller("gestion/salle?s=$c[id]");
        }
        http_response_code(422);
    }
    $att = array_column(
        lignes("SELECT salle_id, count(*) n FROM reservations WHERE etat='demande' GROUP BY salle_id"),
        'n',
        'salle_id',
    );
    $s = '<nav class="onglets" aria-label="Salles"><ul>';
    foreach ($l as $x) {
        $s .=
            '<li><a href="' .
            chemin("gestion/salle?s=$x[id]") .
            '"' .
            ($x['id'] === $c['id'] ? ' aria-current="page"' : '') .
            '>' .
            h($x['nom']) .
            (isset($att[$x['id']]) ? ' <b>' . $att[$x['id']] . '<span class="cache"> à traiter</span></b>' : '') .
            ($x['active'] ? '' : ' (masquée)') .
            '</a></li>';
    }
    $s .=
        '<li><a class="ajouter" href="' . chemin('gestion/salles/nouvelle') . '">Ajouter une salle</a></li></ul></nav>';
    $d = [];
    foreach (
        lignes(
            "SELECT * FROM reservations WHERE salle_id=? AND etat IN ('demande','option','signee') AND jour>=? ORDER BY CASE etat WHEN 'demande' THEN 0 ELSE 1 END",
            [$c['id'], date('Y-m-01')],
        )
        as $r
    ) {
        $d[$r['jour']] = $r;
    }
    $s .=
        '<p class="actions"><a class="btn second" href="' .
        chemin("gestion/salles/$c[id]") .
        '">Tarifs, photo et présentation</a></p><p class="legende"><span class="ex demande">12</span> demande <span class="ex option">12</span> contrat à signer <span class="ex signee">12</span> réservé</p>' .
        calendrier(6, null, true, $d);
    $s .= '<h2>Demandes et réservations</h2>';
    $l = lignes(
        "SELECT * FROM reservations WHERE salle_id=? AND jour>=? AND etat IN ('demande','option','signee') ORDER BY jour",
        [$c['id'], aujourdhui()],
    );
    if ($l) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Jour</th><th scope="col">Pour</th><th scope="col">Usage</th><th scope="col">État</th></tr></thead><tbody>';
        foreach ($l as $r) {
            $s .=
                '<tr><th scope="row"><a href="' .
                chemin("gestion/salle/$r[id]") .
                '">' .
                h(dateFr($r['jour'])) .
                '</a></th><td>' .
                h($r['nom']) .
                '</td><td>' .
                h($r['tarif']) .
                '</td><td>' .
                ETATS[$r['etat']] .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .= '<p>Aucune réservation à venir.</p>';
    }
    $s .=
        '<h2>Bloquer un jour</h2><p>Pour l\'école, la mairie, ou les dates données par les associations en début d\'année.</p>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/salle') .
        '" class="cote">' .
        champJeton() .
        '<input type="hidden" name="salle" value="' .
        $c['id'] .
        '"><p><label for="jour">Jour</label><input id="jour" type="date" name="jour" required></p><p><label for="nom">Pour qui</label><input id="nom" name="nom" required maxlength="120"></p><p><button>Bloquer</button></p></form>';
    g($c['nom'], $s, 'salle');
}

function dossier(int $id, bool $post): never
{
    $r = ligne('SELECT * FROM reservations WHERE id=?', [$id]);
    if (!$r) {
        gErreur();
    }
    if ($post) {
        $suite =
            [
                'accepter' => ['demande', 'option'],
                'refuser' => ['demande', 'refusee'],
                'signer' => ['option', 'signee'],
                'annuler' => [null, 'annulee'],
            ][champ('faire')] ?? null;
        if (!$suite || ($suite[0] && $r['etat'] !== $suite[0])) {
            gErreur();
        }
        if (
            champ('faire') === 'accepter' &&
            valeur("SELECT 1 FROM reservations WHERE salle_id=? AND jour=? AND id<>? AND etat IN ('option','signee')", [
                $r['salle_id'],
                $r['jour'],
                $id,
            ])
        ) {
            dire('Ce jour est déjà pris par une autre réservation.');
        } else {
            faire('UPDATE reservations SET etat=? WHERE id=?', [$suite[1], $id]);
            dire(ETATS[$suite[1]] . '.');
        }
        aller("gestion/salle/$id");
    }
    $s = '<p class="etat ' . $r['etat'] . '">' . ETATS[$r['etat']] . '</p><dl class="trouve">';
    $salle = valeur('SELECT nom FROM salles WHERE id=?', [$r['salle_id']]);
    foreach (
        [
            'Salle' => $salle,
            'Pour' => $r['nom'],
            'Usage' => $r['tarif'],
            'Montant' => $r['montant'] ? $r['montant'] . ' €' . ($r['vaisselle'] ? ', vaisselle comprise' : '') : '',
            'Téléphone' => $r['telephone'],
            'Courriel' => $r['courriel'],
            'Précisions' => $r['message'],
            'Demande reçue' => dateFr($r['cree'], false),
        ]
        as $k => $v
    ) {
        if ($v) {
            $s .= "<div><dt>$k</dt><dd>" . h($v) . '</dd></div>';
        }
    }
    $s .= '</dl><div class="actions">';
    if ($r['etat'] === 'demande') {
        $s .=
            bouton("gestion/salle/$id", 'accepter', 'Accepter la demande') .
            bouton("gestion/salle/$id", 'refuser', 'Refuser', 'second');
    }
    if ($r['etat'] === 'option') {
        $s .=
            '<a class="btn" href="' .
            chemin("gestion/salle/$id/contrat") .
            '">Imprimer le contrat</a>' .
            bouton("gestion/salle/$id", 'signer', 'Le contrat est signé');
    }
    if ($r['etat'] === 'signee' && $r['montant']) {
        $s .= '<a class="btn second" href="' . chemin("gestion/salle/$id/contrat") . '">Revoir le contrat</a>';
    }
    if (in_array($r['etat'], ['option', 'signee'], true)) {
        $s .= bouton("gestion/salle/$id", 'annuler', 'Annuler et libérer le jour', 'danger');
    }
    $s .= '</div>';
    if (
        $r['etat'] === 'demande' &&
        ($a = lignes("SELECT * FROM reservations WHERE salle_id=? AND jour=? AND id<>? AND etat='demande'", [
            $r['salle_id'],
            $r['jour'],
            $id,
        ]))
    ) {
        $s .=
            '<p class="note">Autre demande pour ce jour : ' .
            implode(
                ', ',
                array_map(fn($x) => '<a href="' . chemin("gestion/salle/$x[id]") . '">' . h($x['nom']) . '</a>', $a),
            ) .
            '.</p>';
    }
    $s .=
        '<p class="note">Ce prototype n\'envoie pas de courriel : prévenez la personne par téléphone ou par courriel.</p>';
    g(ucfirst(dateFr($r['jour'])), $s, 'salle');
}

function contrat(?int $id): never
{
    $r = $id ? ligne("SELECT * FROM reservations WHERE id=? AND etat IN ('option','signee')", [$id]) : null;
    if (!$r) {
        gErreur();
    }
    $c = salleLue(ligne('SELECT * FROM salles WHERE id=?', [$r['salle_id']]));
    $m = valeur("SELECT nom FROM elus WHERE fonction='Maire'");
    $s =
        '<header>' .
        photo(reglage('blason'), '', 'blason', 'vignette', true) .
        '<p>Commune ' .
        h(de(reglage('nom'))) .
        '<br>' .
        h(reglage('adresse') . ', ' . reglage('cp') . ' ' . reglage('nom')) .
        '</p></header><h1>Contrat de location, ' .
        h($c['nom']) .
        '</h1>' .
        '<p>Entre la commune ' .
        h(de(reglage('nom'))) .
        ', représentée par son maire' .
        ($m ? ', ' . h($m) : '') .
        ', et :</p><p class="cadre"><strong>' .
        h($r['nom']) .
        '</strong><br>Téléphone : ' .
        h($r['telephone'] ?: '................................') .
        '<br>Courriel : ' .
        h($r['courriel'] ?: '................................') .
        '<br>Adresse : ................................................................................</p>' .
        '<h2>Location</h2><p>Jour : <strong>' .
        h(dateFr($r['jour'])) .
        '</strong><br>Usage : ' .
        h($r['tarif']) .
        '<br>Montant : <strong>' .
        (int) $r['montant'] .
        ' €</strong>' .
        ($r['vaisselle'] ? ', vaisselle comprise' : '') .
        '</p><h2>Cautions</h2><ul>';
    foreach ($c['cautions'] as $x) {
        $s .= '<li>' . h($x['nom']) . ' : ' . (int) $x['prix'] . ' €</li>';
    }
    $s .=
        '</ul><h2>Conditions</h2>' .
        texte($c['conditions'] ?? '') .
        '<h2>Remise des clés et état des lieux</h2><table class="lieux"><thead><tr><th></th><th>Date et heure</th><th>Remarques</th></tr></thead><tbody><tr><th>Entrée</th><td></td><td></td></tr><tr><th>Sortie</th><td></td><td></td></tr></tbody></table>' .
        '<p>Fait ' .
        h(a(reglage('nom'))) .
        ', le ....................... en deux exemplaires.</p><div class="signatures"><p>Le locataire</p><p>Pour la commune</p></div>';
    papier('Contrat ' . $r['nom'], $s, 'contrat');
}
