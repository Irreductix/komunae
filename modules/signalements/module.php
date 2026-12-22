<?php
declare(strict_types=1);
// Module « Signalements » : l'habitant signale un problème dans la rue et suit ce que la mairie en fait.

const SIGNALER = [
    'voirie' => 'Voirie, trottoir',
    'eclairage' => 'Éclairage public',
    'proprete' => 'Propreté, dépôt sauvage',
    'vert' => 'Espaces verts, arbres',
    'batiment' => 'Bâtiment ou mobilier communal',
    'autre' => 'Autre',
];

const SUIVI = [
    'recu' => 'Reçu par la mairie',
    'encours' => 'Pris en charge',
    'regle' => 'Réglé',
    'sanssuite' => 'Classé sans suite',
];

function signaler(bool $post): never
{
    $e = [];
    if ($post) {
        $e = controleFormulaire('signalement');
        if (!isset(SIGNALER[champ('categorie')])) {
            $e[] = 'Choisissez de quoi il s\'agit.';
        }
        if (champ('lieu', 160) === '') {
            $e[] = 'Indiquez l\'endroit : une rue, un numéro, un repère.';
        }
        if (champ('texte', 1500) === '') {
            $e[] = 'Décrivez le problème en quelques mots.';
        }
        if (!$e) {
            noterEssai('signalement');
            noterEssai('signalement', 'tous');
            $code = bin2hex(random_bytes(8));
            faire(
                'INSERT INTO signalements (code, categorie, lieu, texte, nom, courriel, cree, maj) VALUES (?,?,?,?,?,?,?,?)',
                [
                    $code,
                    champ('categorie'),
                    champ('lieu', 160),
                    champ('texte', 1500),
                    champ('nom'),
                    champ('courriel'),
                    date('c'),
                    date('c'),
                ],
            );
            prevenir(
                'Nouveau signalement d\'un habitant',
                'Un signalement vient d\'arriver par le site : ' . mb_strtolower(SIGNALER[champ('categorie')]) . '.',
                'gestion/signalements',
            );
            dire(
                'Votre signalement est enregistré. Gardez l\'adresse de cette page : elle vous montrera où il en est.',
            );
            aller("signalement/$code");
        }
        http_response_code(422);
    }
    $s =
        '<section class="large ecrire"><div><h2>Ce que vous avez vu</h2><p>Un lampadaire éteint, un trou dans la chaussée, un dépôt sauvage : dites-le à la mairie. Vous pourrez suivre ce qu\'elle en fait.</p><p><strong>Un danger immédiat ?</strong> N\'attendez pas : appelez le 18 ou le 112.</p></div><div>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin('signaler') .
        '">' .
        champJeton() .
        piege() .
        '<fieldset><legend>De quoi s\'agit-il ?</legend>';
    foreach (SIGNALER as $k => $t) {
        $s .=
            '<label class="choix"><input type="radio" name="categorie" value="' .
            $k .
            '"' .
            (champ('categorie') === $k ? ' checked' : '') .
            ' required> ' .
            $t .
            '</label>';
    }
    $s .=
        '</fieldset><p><label for="lieu">Où ?</label><input id="lieu" name="lieu" value="' .
        h(champ('lieu', 160)) .
        '" required maxlength="160" aria-describedby="al"><small id="al">Une rue et un numéro, ou un repère : « devant l\'école ».</small></p>' .
        '<p><label for="texte">Que se passe-t-il ?</label><textarea id="texte" name="texte" rows="5" required maxlength="1500">' .
        h(champ('texte', 1500)) .
        '</textarea></p>' .
        '<p><label for="nom">Votre nom</label><input id="nom" name="nom" value="' .
        h(champ('nom')) .
        '" required autocomplete="name"></p>' .
        '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
        h(champ('courriel')) .
        '" required autocomplete="email" aria-describedby="ac"><small id="ac">Pour vous prévenir quand le problème est réglé. Votre nom et votre courriel ne sont jamais affichés sur le site.</small></p>' .
        '<p><button class="btn">Envoyer le signalement</button></p></form></div></section>';
    page('Signaler un problème', $s, '', 'Signaler');
}

/** Page de suivi : seule la personne qui a l'adresse la voit. Elle ne montre ni nom ni courriel. */
function suiviSignalement(string $code): never
{
    $x = ligne('SELECT * FROM signalements WHERE code=?', [$code]);
    if (!$x) {
        introuvable();
    }
    header('X-Robots-Tag: noindex');
    $s =
        '<div class="large notice suivi"><p class="etat etat-' .
        $x['etat'] .
        '"><strong>' .
        SUIVI[$x['etat']] .
        '</strong> <span>depuis le ' .
        h(dateFr(substr($x['maj'], 0, 10), false)) .
        '</span></p>' .
        '<h2>' .
        h(SIGNALER[$x['categorie']] ?? 'Autre') .
        '</h2><p>' .
        h($x['lieu']) .
        '</p><p>' .
        nl2br(h($x['texte'])) .
        '</p><p class="date">Signalé le ' .
        h(dateFr(substr($x['cree'], 0, 10), false)) .
        '</p>' .
        ($x['reponse'] !== ''
            ? '<h2>La réponse de la mairie</h2><p>' . nl2br(h($x['reponse'])) . '</p>'
            : '<p>La mairie n\'a pas encore répondu. Cette page se mettra à jour.</p>') .
        '</div>';
    page('Suivi de votre signalement', $s, '', 'Signalement');
}

function gSignalements(?int $id, bool $post): never
{
    faire("DELETE FROM signalements WHERE etat IN ('regle','sanssuite') AND maj < ?", [
        date('c', time() - 730 * 86400),
    ]); // deux ans après la clôture, les coordonnées de l'habitant n'ont plus de raison d'être gardées
    if ($id !== null) {
        $x = ligne('SELECT * FROM signalements WHERE id=?', [$id]);
        if (!$x) {
            gErreur();
        }
        if ($post && champ('faire') === 'effacer') {
            faire('DELETE FROM signalements WHERE id=?', [$id]);
            dire('Signalement effacé.');
            aller('gestion/signalements');
        }
        if ($post && isset(SUIVI[($etat = champ('etat'))])) {
            $rep = champ('reponse', 1500);
            faire('UPDATE signalements SET etat=?, reponse=?, note=?, maj=? WHERE id=?', [
                $etat,
                $rep,
                champ('note', 1500),
                $etat !== $x['etat'] || $rep !== $x['reponse'] ? date('c') : $x['maj'],
                $id,
            ]);
            $dit = '';
            if (($etat !== $x['etat'] || $rep !== $x['reponse']) && champ('prevenir') === '1') {
                $dit = envoyer(
                    $x['courriel'],
                    'Votre signalement : ' . mb_strtolower(SUIVI[$etat]),
                    "Bonjour,\n\nVotre signalement du " .
                        dateFr(substr($x['cree'], 0, 10), false) .
                        " ($x[lieu]) a avancé : " .
                        mb_strtolower(SUIVI[$etat]) .
                        '.' .
                        ($rep !== '' ? "\n\nLa réponse de la mairie :\n$rep" : '') .
                        "\n\nPour le suivre :\n" .
                        adresseSite() .
                        "/signalement/$x[code]",
                )
                    ? ' L\'habitant est prévenu par courriel.'
                    : ' Le courriel à l\'habitant n\'a pas pu partir.';
            }
            dire('Signalement mis à jour.' . $dit);
            aller('gestion/signalements');
        }
        $s =
            '<p><a href="' .
            chemin('gestion/signalements') .
            '">Tous les signalements</a></p><div class="deux-colonnes"><div><h2>' .
            h(SIGNALER[$x['categorie']] ?? 'Autre') .
            '</h2><p><strong>' .
            h($x['lieu']) .
            '</strong></p><p>' .
            nl2br(h($x['texte'])) .
            '</p>' .
            '<p class="note">Reçu le ' .
            h(dateFr(substr($x['cree'], 0, 10))) .
            ', de ' .
            h($x['nom']) .
            ', <a href="' .
            ecrireA($x['courriel']) .
            '">' .
            h($x['courriel']) .
            '</a></p><p><a href="' .
            chemin("signalement/$x[code]") .
            '">Voir la page de suivi de l\'habitant</a></p></div>' .
            '<form method="post" action="' .
            chemin("gestion/signalements/$id") .
            '">' .
            champJeton() .
            '<fieldset><legend>Où en est-on ?</legend>';
        foreach (SUIVI as $k => $t) {
            $s .=
                '<label class="choix"><input type="radio" name="etat" value="' .
                $k .
                '"' .
                ($x['etat'] === $k ? ' checked' : '') .
                '> ' .
                $t .
                '</label>';
        }
        $s .=
            '</fieldset><p><label for="reponse">Réponse à l\'habitant (facultatif)</label><textarea id="reponse" name="reponse" rows="4" maxlength="1500" aria-describedby="ar">' .
            h($x['reponse']) .
            '</textarea><small id="ar">Elle s\'affiche sur sa page de suivi.</small></p>' .
            '<label class="choix"><input type="checkbox" name="prevenir" value="1" checked> Le prévenir par courriel si quelque chose change</label>' .
            '<p><label for="note">Note pour la mairie (facultatif)</label><textarea id="note" name="note" rows="3" maxlength="1500" aria-describedby="an">' .
            h($x['note']) .
            '</textarea><small id="an">Jamais montrée à l\'habitant.</small></p>' .
            '<p class="actions"><button>Enregistrer</button><button name="faire" value="effacer" class="danger">Effacer</button></p></form></div>';
        g('Signalement', $s, 'modules');
    }
    $l = lignes("SELECT * FROM signalements ORDER BY etat IN ('regle','sanssuite'), id DESC LIMIT 300");
    $s = '<p><a href="' . chemin('signaler') . '">Voir le formulaire des habitants</a></p>';
    if ($l) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Signalement</th><th scope="col">Lieu</th><th scope="col">Reçu le</th><th scope="col">État</th></tr></thead><tbody>';
        foreach ($l as $x) {
            $s .=
                '<tr' .
                (in_array($x['etat'], ['regle', 'sanssuite'], true) ? ' class="ferme"' : '') .
                '><th scope="row"><a href="' .
                chemin("gestion/signalements/$x[id]") .
                '">' .
                h(SIGNALER[$x['categorie']] ?? 'Autre') .
                '</a><br><span class="note">' .
                h(extrait($x['texte'], 90)) .
                '</span></th><td>' .
                h($x['lieu']) .
                '</td><td>' .
                h(dateFr(substr($x['cree'], 0, 10), false)) .
                '</td><td>' .
                SUIVI[$x['etat']] .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .=
            '<p>Aucun signalement pour le moment. Pour que les habitants trouvent le formulaire, ajoutez une touche « Signaler un problème » dans Apparence.</p>';
    }
    g('Signalements', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Signalements',
    'resume' =>
        'Les habitants signalent un lampadaire en panne, un trou dans la chaussée, un dépôt sauvage. Vous suivez chaque signalement jusqu\'au bout, et l\'habitant voit où il en est.',
    'pictogramme' => '*M12 2 23 21H1zM11 9h2v6h-2zM11 16.5h2v2h-2z',
    'pages' => [
        'signaler' => ['Signaler un problème', pageFormulaire('signaler')],
        // la page de suivi : son adresse est un secret que seul l'habitant connaît
        'signalement' => [
            null,
            fn(array $suite, bool $post) => !$post && preg_match('/^[a-f0-9]{16}$/D', $suite[0] ?? '')
                ? suiviSignalement($suite[0])
                : null,
        ],
    ],
    'gestion' => fn(?int $id, string $suite, bool $post) => gSignalements($id, $post),
    'attente' => fn() => valeur("SELECT count(*) FROM signalements WHERE etat='recu'"),
    'a_faire' => fn() => ($n = valeur("SELECT count(*) FROM signalements WHERE etat IN ('recu','encours')"))
        ? [['gestion/signalements', $n . ' signalement' . ($n > 1 ? 's' : '') . ' d\'habitants', 'à suivre']]
        : [],
    // deux ans après sa clôture, un signalement est effacé
    'chaque_jour' => fn() => effacerVieux(
        "DELETE FROM signalements WHERE substr(maj, 1, 10) < ? AND etat IN ('regle','sanssuite')",
        GARDER_DEMANDES,
    ),
    'emplacements' => [
        'souci' => fn() => '<p>Signalez-le à la mairie, et suivez ce qu\'elle en fait.</p><p><a class="btn" href="' .
            chemin('signaler') .
            '">Signaler un problème</a></p><p><a href="' .
            chemin('mairie#ecrire') .
            '">Ou écrire à la mairie</a></p>',
    ],
];
