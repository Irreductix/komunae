<?php
declare(strict_types=1);
// Module « Lettre aux habitants » : inscription, désinscription, et envoi par petits lots.

/** Inscription en deux temps : rien ne part vers une adresse tant que son propriétaire n'a pas confirmé. La même page sert à confirmer et à se désinscrire. */
function lettre(?string $cle, bool $post): never
{
    if ($cle !== null) {
        $a = preg_match('/^[a-f0-9]{32}$/D', $cle) ? ligne('SELECT * FROM abonnes WHERE cle=?', [$cle]) : null;
        if (!$a) {
            introuvable();
        }
        header('X-Robots-Tag: noindex');
        if ($post) {
            verifierJeton();
            if (champ('faire') === 'quitter') {
                faire('DELETE FROM envois WHERE abonne_id=?', [$a['id']]);
                faire('DELETE FROM abonnes WHERE id=?', [$a['id']]);
                dire('Vous ne recevrez plus la lettre. Votre adresse est effacée.');
                aller('lettre');
            }
            faire('UPDATE abonnes SET confirme=? WHERE id=? AND confirme IS NULL', [date('c'), $a['id']]);
            dire('Votre inscription est confirmée.');
            aller("lettre/$cle");
        }
        $b = fn(string $f, string $t) => '<form method="post" action="' .
            chemin("lettre/$cle") .
            '">' .
            champJeton() .
            '<p><button class="btn" name="faire" value="' .
            $f .
            '">' .
            $t .
            '</button></p></form>';
        page(
            'La lettre de la mairie',
            '<div class="large notice suivi">' .
                ($a['confirme']
                    ? '<p>Vous recevez la lettre à l\'adresse <strong>' .
                        h($a['courriel']) .
                        '</strong>.</p>' .
                        $b('quitter', 'Me désinscrire')
                    : '<p>Vous avez demandé à recevoir la lettre à l\'adresse <strong>' .
                        h($a['courriel']) .
                        '</strong>.</p>' .
                        $b('confirmer', 'Confirmer mon inscription')) .
                '</div>',
            '',
            'Lettre',
        );
    }
    $e = [];
    if ($post) {
        verifierJeton();
        if (champ('site_web') !== '') {
            dire('Merci.');
            aller('lettre');
        }
        $c = mb_strtolower(champ('courriel'));
        if (!courrielValide($c)) {
            $e[] = 'Indiquez un courriel valide.';
        }
        // plafonds bas : chaque inscription fait partir un courriel vers une adresse que rien ne prouve
        elseif (tropDEssais('lettre', 3, 3600) || tropDEssais('lettre', 30, 3600, 'tous')) {
            $e[] = 'Trop de demandes pour le moment. Réessayez dans une heure.';
        } else {
            noterEssai('lettre');
            noterEssai('lettre', 'tous');
            $a = ligne('SELECT * FROM abonnes WHERE courriel=?', [$c]);
            $cle = null;
            if (!$a) {
                faire('INSERT INTO abonnes (courriel, cle, cree) VALUES (?,?,?)', [
                    $c,
                    ($cle = bin2hex(random_bytes(16))),
                    date('c'),
                ]);
            } elseif (!$a['confirme'] && $a['cree'] < date('c', time() - 86400)) {
                faire('UPDATE abonnes SET cree=? WHERE id=?', [date('c'), $a['id']]);
                $cle = $a['cle'];
            } // un seul rappel par jour vers la même adresse
            if ($cle) {
                envoyer(
                    $c,
                    'Confirmez votre inscription à la lettre ' . de(reglage('nom')),
                    "Bonjour,\n\nQuelqu'un a demandé à recevoir la lettre de la mairie à cette adresse.\n\nPour confirmer, ouvrez ce lien :\n" .
                        adresseSite() .
                        "/lettre/$cle\n\nSi la demande ne vient pas de vous, ne faites rien : vous ne recevrez rien d'autre.",
                    [],
                    false,
                );
            }
            dire('Regardez votre boîte de réception : un courriel vous demande de confirmer.'); // même réponse que l'adresse soit déjà inscrite ou non
            aller('lettre');
        }
        http_response_code(422);
    }
    page(
        'La lettre de la mairie',
        '<section class="large ecrire"><div><h2>Les nouvelles de la commune, par courriel</h2><p>La mairie écrit quand elle a quelque chose à dire. Votre adresse ne sert qu\'à cela, et vous vous désinscrivez d\'un clic.</p></div><div>' .
            fautes($e) .
            '<form method="post" action="' .
            chemin('lettre') .
            '">' .
            champJeton() .
            piege() .
            '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
            h(champ('courriel')) .
            '" required autocomplete="email"></p><p><button class="btn">Recevoir la lettre</button></p></form></div></section>',
        '',
        'Lettre',
    );
}

/** Envoie la lettre par paquets de quarante : les hébergeurs limitent le nombre de courriels par heure. */
function envoyerLot(int $id): void
{
    $l = ligne('SELECT * FROM lettres WHERE id=?', [$id]);
    if (!$l) {
        return;
    }
    set_time_limit(120);
    $partis = $rates = 0;
    foreach (
        lignes('SELECT a.* FROM envois e JOIN abonnes a ON a.id=e.abonne_id WHERE e.lettre_id=? LIMIT 40', [$id])
        as $a
    ) {
        $lien = adresseSite() . "/lettre/$a[cle]";
        envoyer(
            $a['courriel'],
            $l['sujet'],
            $l['texte'] . "\n\nPour ne plus recevoir cette lettre :\n$lien",
            ['List-Unsubscribe' => "<$lien>"],
            false,
        )
            ? $partis++
            : $rates++;
        faire('DELETE FROM envois WHERE lettre_id=? AND abonne_id=?', [$id, $a['id']]);
    }
    faire('DELETE FROM envois WHERE lettre_id=? AND abonne_id NOT IN (SELECT id FROM abonnes)', [$id]);
    $reste = (int) valeur('SELECT count(*) FROM envois WHERE lettre_id=?', [$id]);
    dire(
        "$partis courriel" .
            ($partis > 1 ? 's partis' : ' parti') .
            ($rates ? ", $rates refusé" . ($rates > 1 ? 's' : '') . ' par le serveur' : '') .
            '. ' .
            ($reste
                ? "Il en reste $reste : cliquez sur « Continuer l'envoi »."
                : 'La lettre est partie à tous les abonnés.'),
    );
}

function gLettre(?int $id, bool $post): never
{
    faire('DELETE FROM abonnes WHERE confirme IS NULL AND cree < ?', [date('c', time() - 7 * 86400)]);
    $n = (int) valeur('SELECT count(*) FROM abonnes WHERE confirme IS NOT NULL');
    $e = [];
    $sujet = $texte = '';
    if ($post) {
        $f = champ('faire');
        $sujet = champ('sujet', 140);
        $texte = champ('texte', 8000);
        if ($f === 'continuer' && $id !== null) {
            envoyerLot($id);
            aller('gestion/lettre');
        }
        if ($f === 'retirer') {
            $a = ligne('SELECT id FROM abonnes WHERE courriel=?', [mb_strtolower(champ('courriel'))]);
            if ($a) {
                faire('DELETE FROM envois WHERE abonne_id=?', [$a['id']]);
                faire('DELETE FROM abonnes WHERE id=?', [$a['id']]);
            }
            dire($a ? 'Cette adresse est retirée.' : 'Cette adresse n\'est pas dans la liste.');
            aller('gestion/lettre');
        }
        if ($sujet === '') {
            $e[] = 'Donnez un objet à la lettre.';
        }
        if ($texte === '') {
            $e[] = 'Écrivez la lettre.';
        }
        if (!$e && $f === 'essai') {
            dire(
                envoyer(compte()['courriel'], $sujet, $texte . "\n\n(Essai : cette lettre n'est partie qu'à vous.)")
                    ? 'Essai envoyé à ' . compte()['courriel'] . '. Relisez-le, puis envoyez la lettre.'
                    : 'Le serveur a refusé d\'envoyer l\'essai. Vérifiez les courriels dans les Réglages.',
            );
        } elseif (!$e && !$n) {
            $e[] = 'Personne n\'est encore inscrit.';
        } elseif (!$e) {
            $lid = faire('INSERT INTO lettres (sujet, texte, cree, auteur, total) VALUES (?,?,?,?,?)', [
                $sujet,
                $texte,
                date('c'),
                compte()['nom'],
                $n,
            ]);
            faire('INSERT INTO envois (lettre_id, abonne_id) SELECT ?, id FROM abonnes WHERE confirme IS NOT NULL', [
                $lid,
            ]);
            noter("Lettre envoyée à $n abonnés : $sujet");
            envoyerLot($lid);
            aller('gestion/lettre');
        }
        if ($f !== 'essai') {
            http_response_code(422);
        }
    } else {
        foreach (
            lignes(
                "SELECT id, titre FROM articles WHERE type='actu' AND publie=1 AND " .
                    paru() .
                    ' AND cree>=? ORDER BY id DESC LIMIT 8',
                [date('c', time() - 30 * 86400)],
            )
            as $x
        ) {
            $texte .= "$x[titre]\n" . adresseSite() . "/actualites/$x[id]\n\n";
        }
    }
    $s =
        '<p><a href="' .
        chemin('lettre') .
        '">Voir la page d\'inscription des habitants</a></p><p class="chapo">' .
        $n .
        ' abonné' .
        ($n > 1 ? 's' : '') .
        '.</p>';
    foreach (
        lignes(
            'SELECT l.*, (SELECT count(*) FROM envois WHERE lettre_id=l.id) reste FROM lettres l ORDER BY id DESC LIMIT 5',
        )
        as $x
    ) {
        if ($x['reste']) {
            $s .=
                '<div class="faute"><p>La lettre « ' .
                h($x['sujet']) .
                ' » n\'est pas partie à tout le monde : il reste ' .
                (int) $x['reste'] .
                ' abonnés.</p>' .
                bouton("gestion/lettre/$x[id]", 'continuer', 'Continuer l\'envoi') .
                '</div>';
        }
    }
    $s .=
        '<h2>Écrire une lettre</h2>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/lettre') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="sujet">Objet</label><input id="sujet" name="sujet" value="' .
        h($sujet) .
        '" required maxlength="140"></p><p><label for="texte">Texte</label><textarea id="texte" name="texte" rows="12" maxlength="8000" required aria-describedby="at">' .
        h($texte) .
        '</textarea><small id="at">Texte simple, sans mise en forme. Les adresses deviennent des liens chez la plupart des lecteurs. Un lien de désinscription est ajouté tout seul.</small></p>' .
        '<p class="actions"><button name="faire" value="essai" class="second">M\'envoyer un essai</button><button name="faire" value="envoyer">Envoyer aux ' .
        $n .
        ' abonnés</button></p><p class="note">L\'envoi part par paquets de 40, parce que les hébergeurs limitent le nombre de courriels par heure.</p></form>';
    if ($l = lignes('SELECT * FROM lettres ORDER BY id DESC LIMIT 12')) {
        $s .= '<h2>Déjà envoyées</h2><table class="liste journal"><tbody>';
        foreach ($l as $x) {
            $s .=
                '<tr><td>' .
                h(dateFr(substr($x['cree'], 0, 10), false)) .
                '</td><td>' .
                h($x['sujet']) .
                '</td><td>' .
                (int) $x['total'] .
                ' abonnés</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    $s .=
        '<h2>Retirer une adresse</h2><form method="post" action="' .
        chemin('gestion/lettre') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="courriel">Courriel d\'un habitant qui vous le demande</label><input id="courriel" name="courriel" type="email" autocomplete="email"></p><p><button name="faire" value="retirer" class="second" formnovalidate>Retirer</button></p></form>';
    g('Lettre aux habitants', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Lettre aux habitants',
    'resume' =>
        'Les habitants s\'inscrivent, vous leur écrivez par courriel quand vous avez quelque chose à dire. Sans passer par un service étranger.',
    'pictogramme' => '*M3 3h18v18H3zM5.6 5.6h12.8v4.4H5.6zM5.6 12.4h12.8v1.7H5.6zM5.6 16.2h8v1.7h-8z',
    'pages' => [
        'lettre' => [
            'Recevoir la lettre de la mairie',
            fn(array $suite, bool $post) => lettre($suite[0] ?? null, $post),
        ],
    ],
    'gestion' => fn(?int $id, string $suite, bool $post) => gLettre($id, $post),
    'a_faire' => fn() => valeur('SELECT 1 FROM envois LIMIT 1')
        ? [['gestion/lettre', 'Une lettre aux habitants n\'est pas partie à tout le monde', 'envoi à continuer']]
        : [],
];
