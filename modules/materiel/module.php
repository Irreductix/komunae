<?php
declare(strict_types=1);
// Module « Prêt de matériel » : tables, bancs, barnums. Les habitants demandent, la mairie accepte, le stock suit les dates.

const PRETS = ['demande' => 'Demande reçue', 'accepte' => 'Accepté', 'refuse' => 'Refusé', 'rendu' => 'Rendu'];

/** Ce qu'il reste d'un matériel entre deux dates, une fois retirés les prêts acceptés qui tombent sur la même période. */
function resteMateriel(int $id, string $debut, string $fin, int $sauf = 0): int
{
    return (int) valeur('SELECT quantite FROM materiels WHERE id=?', [$id]) -
        (int) valeur(
            "SELECT coalesce(sum(quantite), 0) FROM prets WHERE materiel_id=? AND etat='accepte' AND debut<=? AND fin>=? AND id<>?",
            [$id, $fin, $debut, $sauf],
        );
}

function materiel(bool $post): never
{
    $l = lignes('SELECT * FROM materiels WHERE actif=1 ORDER BY nom COLLATE NOCASE');
    $e = [];
    if ($post) {
        $e = controleFormulaire('materiel');
        $m = ctype_digit(champ('materiel'))
            ? ligne('SELECT * FROM materiels WHERE id=? AND actif=1', [(int) champ('materiel')])
            : null;
        [$d, $f, $n] = [champ('debut', 10), champ('fin', 10), (int) champ('quantite', 4)];
        if (!$m) {
            $e[] = 'Choisissez le matériel.';
        }
        if ($n < 1) {
            $e[] = 'Indiquez la quantité.';
        }
        if (!jourValide($d) || !jourValide($f) || $d < aujourdhui() || $f < $d || $f > plus(aujourdhui(), 550)) {
            $e[] = 'Indiquez les deux dates : le jour où vous venez le chercher, puis le jour où vous le rendez.';
        } elseif ($m && $n >= 1 && ($r = resteMateriel((int) $m['id'], $d, $f)) < $n) {
            $e[] = $r > 0 ? "Pour ces dates, il n'en reste que $r." : 'Pour ces dates, tout est déjà prêté.';
        }
        if (!$e) {
            noterEssai('materiel');
            noterEssai('materiel', 'tous');
            faire(
                'INSERT INTO prets (materiel_id, quantite, debut, fin, nom, courriel, telephone, message, cree) VALUES (?,?,?,?,?,?,?,?,?)',
                [
                    $m['id'],
                    $n,
                    $d,
                    $f,
                    champ('nom'),
                    champ('courriel'),
                    champ('telephone', 30),
                    champ('message', 1000),
                    date('c'),
                ],
            );
            prevenir(
                'Nouvelle demande de matériel',
                "Une demande de prêt vient d'arriver : $n × $m[nom], du " .
                    dateFr($d, false) .
                    ' au ' .
                    dateFr($f, false) .
                    '.',
                'gestion/materiel',
            );
            dire('Votre demande est transmise à la mairie, qui vous répondra par courriel.');
            aller('materiel');
        }
        http_response_code(422);
    }
    $s = '<section class="large ecrire"><div><h2>Ce que la commune prête</h2>';
    if ($l) {
        $s .= '<ul class="prets">';
        foreach ($l as $m) {
            $s .=
                '<li><strong>' .
                h($m['nom']) .
                '</strong> <span class="date">' .
                (int) $m['quantite'] .
                ' en tout</span>' .
                ($m['note'] !== '' ? '<br>' . h($m['note']) : '') .
                '</li>';
        }
        $s .= '</ul>';
    } else {
        $s .= '<p>La liste du matériel arrive bientôt.</p>';
    }
    $s .= '</div><div>' . fautes($e);
    if ($l) {
        $s .=
            '<form method="post" action="' .
            chemin('materiel') .
            '">' .
            champJeton() .
            piege() .
            '<fieldset><legend>Que voulez-vous emprunter ?</legend>';
        foreach ($l as $m) {
            $s .=
                '<label class="choix"><input type="radio" name="materiel" value="' .
                $m['id'] .
                '"' .
                (champ('materiel') === (string) $m['id'] ? ' checked' : '') .
                ' required> ' .
                h($m['nom']) .
                '</label>';
        }
        $s .=
            '</fieldset><p><label for="quantite">Combien ?</label><input id="quantite" name="quantite" type="number" min="1" max="999" value="' .
            h(champ('quantite', 4) ?: '1') .
            '" required></p>' .
            '<p><label for="debut">Vous venez le chercher le</label><input id="debut" name="debut" type="date" value="' .
            h(champ('debut', 10)) .
            '" required></p><p><label for="fin">Vous le rendez le</label><input id="fin" name="fin" type="date" value="' .
            h(champ('fin', 10)) .
            '" required></p>' .
            '<p><label for="nom">Votre nom, ou celui de l\'association</label><input id="nom" name="nom" value="' .
            h(champ('nom')) .
            '" required autocomplete="name"></p>' .
            '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
            h(champ('courriel')) .
            '" required autocomplete="email"></p>' .
            '<p><label for="telephone">Votre téléphone <span class="facultatif">(facultatif)</span></label><input id="telephone" name="telephone" type="tel" value="' .
            h(champ('telephone', 30)) .
            '" autocomplete="tel"></p>' .
            '<p><label for="message">Précisions <span class="facultatif">(facultatif)</span></label><textarea id="message" name="message" rows="3" maxlength="1000">' .
            h(champ('message', 1000)) .
            '</textarea></p>' .
            '<p><button class="btn">Envoyer la demande</button></p></form>';
    }
    page('Emprunter du matériel', $s . '</div></section>', '', 'Matériel');
}

function gMateriel(?int $id, bool $post): never
{
    faire("DELETE FROM prets WHERE etat IN ('rendu','refuse') AND fin < ?", [plus(aujourdhui(), -730)]);
    if (
        $post &&
        $id !== null &&
        ($p = ligne('SELECT p.*, m.nom materiel FROM prets p JOIN materiels m ON m.id=p.materiel_id WHERE p.id=?', [
            $id,
        ]))
    ) {
        $f = champ('faire');
        $ecrire = fn(string $sujet, string $suite) => envoyer(
            $p['courriel'],
            $sujet,
            "Bonjour,\n\nVotre demande de prêt : $p[quantite] × $p[materiel], du " .
                dateFr($p['debut'], false) .
                ' au ' .
                dateFr($p['fin'], false) .
                ".\n\n$suite",
        )
            ? ' Le demandeur est prévenu par courriel.'
            : ' Le courriel n\'a pas pu partir : prévenez le demandeur.';
        if ($f === 'accepter' && $p['etat'] === 'demande') {
            if (($r = resteMateriel((int) $p['materiel_id'], $p['debut'], $p['fin'], $id)) < $p['quantite']) {
                dire("Impossible : pour ces dates, il n'en reste que $r.");
            } else {
                faire("UPDATE prets SET etat='accepte' WHERE id=?", [$id]);
                dire(
                    'Prêt accepté.' .
                        $ecrire(
                            'Votre demande de matériel est acceptée',
                            'La mairie l\'accepte. ' .
                                (reglage('telephone')
                                    ? 'Pour convenir de l\'heure : ' . reglage('telephone') . '.'
                                    : ''),
                        ),
                );
            }
        }
        if ($f === 'refuser' && $p['etat'] === 'demande') {
            faire("UPDATE prets SET etat='refuse' WHERE id=?", [$id]);
            dire(
                'Demande refusée.' .
                    $ecrire(
                        'Votre demande de matériel',
                        'La mairie ne peut pas y répondre favorablement.' .
                            (reglage('telephone') ? ' Pour en parler : ' . reglage('telephone') . '.' : ''),
                    ),
            );
        }
        if ($f === 'rendu' && $p['etat'] === 'accepte') {
            faire("UPDATE prets SET etat='rendu' WHERE id=?", [$id]);
            dire('Matériel noté comme rendu.');
        }
        if ($f === 'effacer') {
            faire('DELETE FROM prets WHERE id=?', [$id]);
            dire('Demande effacée.');
        }
        aller('gestion/materiel');
    }
    $e = [];
    if ($post && $id === null) {
        $f = champ('faire');
        $nom = champ('nom', 120);
        $q = (int) champ('quantite', 4);
        $mid = ctype_digit(champ('materiel')) ? (int) champ('materiel') : 0;
        if ($f === 'retirer' && $mid) {
            if (valeur('SELECT 1 FROM prets WHERE materiel_id=?', [$mid])) {
                faire('UPDATE materiels SET actif=0 WHERE id=?', [$mid]);
            } else {
                faire('DELETE FROM materiels WHERE id=?', [$mid]);
            }
            dire('Ce matériel n\'est plus proposé.');
            aller('gestion/materiel');
        }
        if ($nom === '') {
            $e[] = 'Indiquez le nom du matériel.';
        }
        if ($q < 1 || $q > 9999) {
            $e[] = 'Indiquez combien la commune en possède.';
        }
        if (!$e) {
            if ($f === 'modifier' && $mid) {
                faire('UPDATE materiels SET nom=?, quantite=?, note=? WHERE id=?', [
                    $nom,
                    $q,
                    champ('note', 300),
                    $mid,
                ]);
            } else {
                faire('INSERT INTO materiels (nom, quantite, note) VALUES (?,?,?)', [$nom, $q, champ('note', 300)]);
            }
            dire('Matériel enregistré.');
            aller('gestion/materiel');
        }
        http_response_code(422);
    }
    $s = '<p><a href="' . chemin('materiel') . '">Voir la page des habitants</a></p>';
    $l = lignes(
        "SELECT p.*, m.nom materiel FROM prets p JOIN materiels m ON m.id=p.materiel_id ORDER BY CASE p.etat WHEN 'demande' THEN 0 WHEN 'accepte' THEN 1 ELSE 2 END, p.debut LIMIT 300",
    );
    if ($l) {
        $s .=
            '<h2>Demandes et prêts</h2><table class="liste"><thead><tr><th scope="col">Quoi</th><th scope="col">Quand</th><th scope="col">Qui</th><th scope="col">État</th><th scope="col">Actions</th></tr></thead><tbody>';
        foreach ($l as $p) {
            $b = fn(string $f, string $t, string $cl = 'second') => '<form method="post" action="' .
                chemin("gestion/materiel/$p[id]") .
                '" class="simple">' .
                champJeton() .
                '<button name="faire" value="' .
                $f .
                '" class="petit ' .
                $cl .
                '">' .
                $t .
                '<span class="cache"> : ' .
                h($p['nom']) .
                '</span></button></form>';
            $a = match ($p['etat']) {
                'demande' => $b('accepter', 'Accepter', '') . $b('refuser', 'Refuser'),
                'accepte' => $b('rendu', 'C\'est rendu'),
                default => $b('effacer', 'Effacer', 'danger'),
            };
            $s .=
                '<tr' .
                (in_array($p['etat'], ['rendu', 'refuse'], true) ? ' class="ferme"' : '') .
                '><th scope="row">' .
                (int) $p['quantite'] .
                ' × ' .
                h($p['materiel']) .
                ($p['message'] !== '' ? '<br><span class="note">' . h($p['message']) . '</span>' : '') .
                '</th><td>du ' .
                h(dateFr($p['debut'], false, false)) .
                ' au ' .
                h(dateFr($p['fin'], false)) .
                '</td><td>' .
                h($p['nom']) .
                '<br><span class="note"><a href="' .
                ecrireA($p['courriel']) .
                '">' .
                h($p['courriel']) .
                '</a>' .
                ($p['telephone'] !== '' ? ', ' . h($p['telephone']) : '') .
                '</span></td><td>' .
                PRETS[$p['etat']] .
                '</td><td class="actions">' .
                $a .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    $s .= '<h2>Le matériel</h2>' . fautes($e);
    $ligne = fn(array $m, string $faire, string $bouton) => '<form method="post" action="' .
        chemin('gestion/materiel') .
        '" class="materiel">' .
        champJeton() .
        ($m['id'] ? '<input type="hidden" name="materiel" value="' . $m['id'] . '">' : '') .
        '<p><label for="n' .
        $m['id'] .
        '">Nom</label><input id="n' .
        $m['id'] .
        '" name="nom" value="' .
        h($m['nom']) .
        '" required maxlength="120"></p><p><label for="q' .
        $m['id'] .
        '">Combien</label><input id="q' .
        $m['id'] .
        '" name="quantite" type="number" min="1" max="9999" value="' .
        h($m['quantite']) .
        '" required></p>' .
        '<p><label for="o' .
        $m['id'] .
        '">Conditions, lieu de retrait (facultatif)</label><input id="o' .
        $m['id'] .
        '" name="note" value="' .
        h($m['note']) .
        '" maxlength="300"></p><p class="actions"><button name="faire" value="' .
        $faire .
        '" class="second">' .
        $bouton .
        '</button>' .
        ($m['id'] ? '<button name="faire" value="retirer" class="danger" formnovalidate>Retirer</button>' : '') .
        '</p></form>';
    foreach (lignes('SELECT * FROM materiels WHERE actif=1 ORDER BY nom COLLATE NOCASE') as $m) {
        $s .= $ligne($m, 'modifier', 'Enregistrer');
    }
    $s .=
        '<h3>Ajouter</h3>' .
        $ligne(
            [
                'id' => 0,
                'nom' => $post && champ('faire') === 'ajouter' ? champ('nom', 120) : '',
                'quantite' => '',
                'note' => '',
            ],
            'ajouter',
            'Ajouter',
        );
    g('Prêt de matériel', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Prêt de matériel',
    'resume' =>
        'Tables, bancs, barnums : les habitants et les associations demandent en ligne, vous acceptez, et le stock se tient à jour selon les dates.',
    'pictogramme' => 'M2 7h20v3H2z|M4 11.5h2.6V21H4z|M17.4 11.5H20V21h-2.6z|M8.5 14.5h7v2.4h-7z',
    'pages' => ['materiel' => ['Emprunter du matériel', pageFormulaire('materiel')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gMateriel($id, $post),
    'attente' => fn() => valeur("SELECT count(*) FROM prets WHERE etat='demande'"),
    'a_faire' => fn() => ($n = valeur("SELECT count(*) FROM prets WHERE etat='demande'"))
        ? [['gestion/materiel', $n . ' demande' . ($n > 1 ? 's' : '') . ' de matériel', 'à accepter ou à refuser']]
        : [],
    // un matériel prêté et jamais rendu garde sa trace
    'chaque_jour' => fn() => effacerVieux("DELETE FROM prets WHERE fin < ? AND etat<>'accepte'", GARDER_DEMANDES),
];
