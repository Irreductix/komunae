<?php
declare(strict_types=1);
// Espace mairie : les messages des habitants, les réglages de la commune, les courriels du site, et l'archive « tout récupérer ».

function gMessages(bool $post): never
{
    if ($post && ctype_digit(champ('id'))) {
        if (champ('faire') === 'effacer') {
            faire('DELETE FROM messages WHERE id=?', [(int) champ('id')]);
        } else {
            faire('UPDATE messages SET lu=1 WHERE id=?', [(int) champ('id')]);
        }
        dire(champ('faire') === 'effacer' ? 'Message effacé.' : 'Message marqué comme lu.');
        aller('gestion/messages');
    }
    $s = '';
    foreach (lignes('SELECT * FROM messages ORDER BY lu, id DESC') as $m) {
        $s .=
            '<section class="etape' .
            ($m['lu'] ? ' lu' : '') .
            '"><h2>' .
            h($m['nom']) .
            '</h2><p class="note">' .
            h(dateFr($m['cree'])) .
            ', <a href="' .
            ecrireA($m['courriel']) .
            '">' .
            h($m['courriel']) .
            '</a></p><p>' .
            nl2br(h($m['texte'])) .
            '</p><form method="post" action="' .
            chemin('gestion/messages') .
            '" class="actions">' .
            champJeton() .
            '<input type="hidden" name="id" value="' .
            $m['id'] .
            '">' .
            ($m['lu'] ? '' : '<button name="faire" value="lu" class="second">Marquer comme lu</button>') .
            '<button name="faire" value="effacer" class="danger">Effacer</button></form></section>';
    }
    g('Messages', $s ?: '<p>Aucun message.</p>', 'messages');
}

/** Réglages des courriels : les mêmes pour le site d'une commune et pour la console d'une communauté de communes. */
/** L'onglet « Courriels » : l'adresse du site, l'expéditeur, la boîte aux lettres de la mairie. */
function gCourriels(bool $post): never
{
    g('Courriels', courrielsDuSite($post, 'gestion/courriels'), 'courriels');
}
/** L'aperçu de la signature, dans le cadre de cette page. */
function gSignature(): never
{
    require_once RACINE . '/app/signature.php';
    signatureApercu();
}
function courrielsDuSite(bool $post, string $retour): string
{
    if ($post && in_array($x = champ('faire'), ['url', 'expediteur', 'essai'], true)) {
        $a = champ('expediteur');
        if ($x === 'url' && origine() !== '') {
            regler('url_site', origine());
            noter('Adresse du site : ' . origine());
            dire('Adresse du site mise à jour.');
        } elseif ($x !== 'url' && $a !== '' && !courrielValide($a)) {
            dire('Cette adresse d\'expédition n\'est pas valide. Rien n\'a été changé.');
        } elseif ($x !== 'url') {
            regler('expediteur', $a);
            dire('Adresse d\'expédition enregistrée.');
            if ($x === 'essai') {
                dire(
                    envoyer(
                        compte()['courriel'],
                        'Courriel d\'essai',
                        "Bonjour,\n\nSi vous lisez ce message, les courriels du site fonctionnent.",
                    )
                        ? 'Courriel d\'essai envoyé à ' .
                            compte()['courriel'] .
                            '. S\'il n\'arrive pas dans dix minutes, regardez dans les indésirables. Toujours rien ? Branchez une vraie boîte, plus bas : c\'est le plus sûr.'
                        : 'Le serveur a refusé d\'envoyer le courriel. Demandez à votre hébergeur si la fonction mail() de PHP est activée.',
                );
            }
        }
        aller("$retour#courriels");
    }
    require_once RACINE . '/app/signature.php';
    if ($post && in_array(champ('faire'), ['signature', 'signature-essai'], true)) {
        $dit = signatureEnregistree();
        if (champ('faire') === 'signature-essai') {
            $dit .= envoyer(
                compte()['courriel'],
                'Essai de la signature',
                "Bonjour,\n\nVoici à quoi ressemblent les courriels du site, avec leur signature.",
            )
                ? ' Un essai vient de partir vers ' . compte()['courriel'] . '.'
                : ' Mais l\'essai n\'est pas parti : vérifiez les réglages d\'envoi, sur cette page.';
        }
        dire($dit);
        aller("$retour#signature");
    }
    if ($post && in_array(champ('faire'), ['boite', 'boite-non'], true)) {
        confirmationExigee("$retour#boite"); // qui tient la boîte d'envoi lit les liens « mot de passe oublié »
    }
    if ($post && champ('faire') === 'boite-non') {
        regler('boite', null);
        regler('boite_erreur', '');
        noter('Les courriels ne passent plus par une boîte');
        dire('Les courriels partent de nouveau par l\'hébergeur.');
        aller("$retour#boite");
    }
    if ($post && champ('faire') === 'boite') {
        require_once RACINE . '/app/boite.php';
        $avant = (array) reglage('boite', []);
        $b = [
            'adresse' => mb_strtolower(champ('b_adresse')),
            'hote' => mb_strtolower(champ('b_hote', 120)),
            'port' => (int) champ('b_port', 5),
            'identifiant' => champ('b_identifiant') ?: mb_strtolower(champ('b_adresse')),
            'mdp' => motDePasseEnvoye('b_mdp') !== '' ? motDePasseEnvoye('b_mdp') : (string) ($avant['mdp'] ?? ''),
        ];
        $e = !courrielValide($b['adresse'])
            ? 'L\'adresse de la boîte n\'est pas valide.'
            : (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,120}[a-z0-9])?$/D', $b['hote'])
                ? 'Le nom du serveur d\'envoi ressemble à smtp.exemple.fr.'
                : (boiteMode($b['port']) === null
                    ? 'Le port doit être 465 ou 587.'
                    : ($b['mdp'] === ''
                        ? 'Indiquez le mot de passe de la boîte.'
                        : '')));
        if ($e !== '') {
            dire("$e Rien n'a été changé.");
            aller("$retour#boite");
        }
        regler('boite', $b);
        noter('Courriels envoyés par la boîte ' . $b['adresse']);
        unset($GLOBALS['komunae_boite_erreur']);
        envoyer(
            compte()['courriel'],
            'Courriel d\'essai',
            "Bonjour,\n\nSi vous lisez ce message, le site envoie ses courriels par la boîte de la mairie.",
        );
        $e = (string) ($GLOBALS['komunae_boite_erreur'] ?? '');
        dire(
            $e === ''
                ? 'Réglage enregistré. Un courriel d\'essai vient de partir par la boîte, vers ' .
                    compte()['courriel'] .
                    '.'
                : "Réglage enregistré, mais la boîte ne répond pas comme prévu. $e En attendant, les courriels partent par l'hébergeur.",
        );
        aller("$retour#boite");
    }
    $s = '';
    $s .=
        '<h2 id="courriels">Courriels</h2><p>Le site écrit pour les mots de passe oubliés, pour les invitations, et pour prévenir les responsables quand un habitant écrit. Les liens de ces courriels mènent à <strong>' .
        h(adresseSite() ?: 'aucune adresse pour le moment') .
        '</strong>.</p>' .
        (origine() !== '' && origine() !== adresseSite()
            ? '<p>Vous êtes en ce moment sur une autre adresse.</p>' .
                bouton('gestion/reglages', 'url', 'Utiliser ' . origine(), 'second')
            : '') .
        '<form method="post" action="' .
        chemin('gestion/reglages') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="expediteur">Adresse d\'expédition</label><input id="expediteur" name="expediteur" type="email" value="' .
        h(reglage('expediteur', '')) .
        '" aria-describedby="ax"><small id="ax">Laissez vide pour l\'adresse habituelle, ne-pas-repondre@ suivi de votre nom de domaine. Une adresse d\'un autre domaine finit souvent dans les indésirables.</small></p>' .
        '<p class="actions"><button name="faire" value="expediteur" class="second">Enregistrer l\'adresse</button><button name="faire" value="essai" class="second">M\'envoyer un courriel d\'essai</button></p></form>';
    $b = (array) reglage('boite', []);
    $panne = (string) reglage('boite_erreur', '');
    $s .=
        '<h2 id="boite">Envoyer par la boîte de la mairie</h2><p>' .
        (!empty($b['hote'])
            ? ($panne === ''
                ? 'Les courriels partent par la boîte <strong>' . h($b['adresse']) . '</strong>.'
                : '<strong>Le dernier envoi par la boîte ' .
                    h($b['adresse']) .
                    ' a échoué.</strong> ' .
                    h($panne) .
                    ' En attendant, les courriels partent par l\'hébergeur.')
            : (prefixe() !== '' && boiteDuSite()
                ? 'Les courriels partent par la boîte de la communauté de communes. Vous pouvez indiquer la vôtre à la place.'
                : 'Un courriel envoyé par une vraie boîte aux lettres arrive ; celui que l\'hébergeur envoie de lui-même finit souvent dans les indésirables. Indiquez ici la boîte de la mairie : le site s\'en servira pour écrire.')) .
        '</p>' .
        '<form method="post" action="' .
        chemin('gestion/reglages') .
        '" class="etroit" autocomplete="off">' .
        champJeton() .
        '<p><label for="b_adresse">Adresse de la boîte</label><input id="b_adresse" name="b_adresse" type="email" value="' .
        h($b['adresse'] ?? '') .
        '" required></p>' .
        '<p><label for="b_hote">Serveur d\'envoi</label><input id="b_hote" name="b_hote" value="' .
        h($b['hote'] ?? '') .
        '" required maxlength="120" placeholder="smtp.exemple.fr" aria-describedby="bx"><small id="bx">Le fournisseur de la boîte le donne dans son aide, sous le nom « serveur SMTP » ou « serveur sortant ».</small></p>' .
        '<p><label for="b_port">Port</label><select id="b_port" name="b_port"><option value="465"' .
        (($b['port'] ?? 465) == 465 ? ' selected' : '') .
        '>465, le plus courant</option><option value="587"' .
        (($b['port'] ?? 465) == 587 ? ' selected' : '') .
        '>587</option>' .
        (!in_array($b['port'] ?? 465, [465, 587]) ? '<option selected>' . (int) $b['port'] . '</option>' : '') .
        '</select></p>' .
        '<p><label for="b_identifiant">Identifiant <span class="facultatif">(facultatif)</span></label><input id="b_identifiant" name="b_identifiant" value="' .
        h($b['identifiant'] ?? '') .
        '" maxlength="200" aria-describedby="bi"><small id="bi">Le plus souvent, c\'est l\'adresse de la boîte : laissez alors vide.</small></p>' .
        '<p><label for="b_mdp">Mot de passe de la boîte</label><input id="b_mdp" name="b_mdp" type="password" autocomplete="new-password"' .
        (empty($b['mdp']) ? ' required' : ' aria-describedby="bm"') .
        '>' .
        (empty($b['mdp']) ? '' : '<small id="bm">Laissez vide pour garder celui qui est enregistré.</small>') .
        '</p>' .
        '<p class="note">Le mot de passe est gardé dans les données du site, que seul le serveur peut lire. Il n\'est jamais affiché.</p>' .
        '<p class="actions"><button name="faire" value="boite" class="second">Enregistrer et m\'envoyer un courriel d\'essai</button>' .
        (!empty($b['hote'])
            ? '<button name="faire" value="boite-non" class="second" formnovalidate>Ne plus passer par cette boîte</button>'
            : '') .
        '</p></form>';
    if ($l = lignes('SELECT * FROM courriels ORDER BY id DESC LIMIT 5')) {
        $s .= '<table class="liste journal"><caption>Derniers courriels</caption><tbody>';
        foreach ($l as $x) {
            $s .=
                '<tr><td>' .
                h(dateFr(substr($x['quand'], 0, 10), false) . ' à ' . substr($x['quand'], 11, 5)) .
                '</td><td>' .
                h($x['a']) .
                '</td><td>' .
                h($x['sujet']) .
                '</td><td>' .
                ($x['parti'] ? 'parti' : 'refusé par le serveur') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    return $s . signatureReglages();
}

function gReglages(bool $post): never
{
    $e = [];
    if ($post && str_starts_with(champ('faire'), 'alertes-') && reglage('reseau')) {
        regler('reseau_alertes', champ('faire') === 'alertes-oui');
        noter(
            champ('faire') === 'alertes-oui'
                ? 'Alertes de la communauté de communes : affichées sans attendre'
                : 'Alertes de la communauté de communes : accord demandé',
        );
        dire('C\'est noté.');
        aller('gestion/reglages');
    }
    if ($post) {
        courrielsDuSite(true, 'gestion/courriels'); // un ancien formulaire envoyé ici est encore traité, puis renvoyé à son onglet
    }
    $courriels = majBloc($post, 'gestion/reglages');
    $hor = reglage('horaires');
    $elus = implode(
        "\n",
        array_map(
            fn($x) => $x['nom'] . ($x['fonction'] === 'Conseil municipal' ? '' : ', ' . $x['fonction']),
            lignes('SELECT * FROM elus ORDER BY ordre, id'),
        ),
    );
    if ($post) {
        $elus = champ('elus', 6000);
        foreach (JOURS as $i => $j) {
            $hor[$i] = [];
            foreach ([0, 1] as $n) {
                [$a, $b] = [champ("h{$i}_{$n}_d", 5), champ("h{$i}_{$n}_f", 5)];
                if ($a === '' && $b === '') {
                    continue;
                }
                if (!preg_match('/^\d\d:\d\d$/D', $a) || !preg_match('/^\d\d:\d\d$/D', $b) || $a >= $b) {
                    $e[] = ucfirst($j) . ' : vérifiez les heures.';
                } else {
                    $hor[$i][] = [$a, $b];
                }
            }
        }
        $c = champ('courriel');
        if ($c !== '' && !courrielValide($c)) {
            $e[] = 'Le courriel n\'est pas valide.';
        }
        if (!$e) {
            regler('horaires', $hor);
            foreach (['adresse' => 200, 'telephone' => 30, 'courriel' => 200, 'hebergeur' => 300] as $k => $m) {
                regler($k, champ($k, $m));
            }
            regler('horaires_confirmes', aujourdhui());
            bd()->beginTransaction();
            faire('DELETE FROM elus');
            foreach (array_values(array_filter(array_map('trim', preg_split('/\R/u', $elus)))) as $i => $l) {
                [$n, $f] = array_map('trim', explode(',', $l, 2)) + [1 => ''];
                faire('INSERT INTO elus (nom, fonction, ordre) VALUES (?,?,?)', [
                    $n,
                    $f === '' ? 'Conseil municipal' : mb_strtoupper(mb_substr($f, 0, 1)) . mb_substr($f, 1),
                    $i,
                ]);
            }
            bd()->commit();
            regler('elus_note', '');
            noter('Réglages modifiés');
            dire('Réglages enregistrés.');
            aller('gestion/reglages');
        }
        http_response_code(422);
    }
    $s =
        fautes($e) .
        '<form method="post" enctype="multipart/form-data" class="fiche" action="' .
        chemin('gestion/reglages') .
        '">' .
        champJeton() .
        '<h2>Horaires de la mairie</h2><p>' .
        (reglage('horaires_confirmes')
            ? 'Confirmés le ' . h(dateFr(reglage('horaires_confirmes'), false))
            : 'Repris de l\'annuaire de l\'administration' .
                (reglage('maj_annuaire') ? ', mis à jour le ' . h(dateFr(reglage('maj_annuaire'), false)) : '')) .
        '. Laissez vide un jour fermé.</p><table class="saisie-horaires"><thead><tr><th scope="col">Jour</th><th scope="col">Matin ou journée</th><th scope="col">Après-midi</th></tr></thead><tbody>';
    foreach (JOURS as $i => $j) {
        $s .= '<tr><th scope="row">' . ucfirst($j) . '</th>';
        foreach ([0, 1] as $n) {
            $s .=
                '<td><input type="time" name="h' .
                $i .
                '_' .
                $n .
                '_d" value="' .
                h($hor[$i][$n][0] ?? '') .
                '" aria-label="' .
                $j .
                ', plage ' .
                ($n + 1) .
                ', ouverture"> à <input type="time" name="h' .
                $i .
                '_' .
                $n .
                '_f" value="' .
                h($hor[$i][$n][1] ?? '') .
                '" aria-label="' .
                $j .
                ', plage ' .
                ($n + 1) .
                ', fermeture"></td>';
        }
        $s .= '</tr>';
    }
    // les élus sous les horaires, les coordonnées en face : les deux colonnes se remplissent à la même hauteur
    $s .=
        '</tbody></table><h2>Élus</h2><p><label for="elus">Un élu par ligne, le maire en premier</label><textarea id="elus" name="elus" rows="8" aria-describedby="ae">' .
        h($elus) .
        '</textarea><small id="ae">Ajoutez la fonction après une virgule. Exemple : Claire Dupont, Première adjointe</small></p>';
    $s .= '<h2 class="suite-colonne">Coordonnées</h2>';
    foreach (
        [
            'adresse' => 'Adresse',
            'telephone' => 'Téléphone',
            'courriel' => 'Courriel',
            'hebergeur' => 'Hébergeur du site : nom, adresse, téléphone',
        ]
        as $k => $t
    ) {
        $s .= "<p><label for=\"$k\">$t</label><input id=\"$k\" name=\"$k\" value=\"" . h(reglage($k, '')) . '"></p>';
    }
    $s .= '<p><button>Enregistrer</button></p></form>';
    $s .= $courriels;
    if ($r = reglage('reseau')) {
        $oui = (bool) reglage('reseau_alertes', true);
        $s .=
            '<h2>' .
            h($r['nom']) .
            '</h2><p>' .
            ($oui
                ? 'Ses alertes (eau impropre, route coupée) s\'affichent sur votre site sans attendre votre accord.'
                : 'Ses alertes attendent votre accord avant de s\'afficher sur votre site.') .
            '</p>' .
            bouton(
                'gestion/reglages',
                $oui ? 'alertes-non' : 'alertes-oui',
                $oui ? 'Me demander mon accord à chaque alerte' : 'Afficher ses alertes sans attendre',
                'second',
            );
    }
    if (enLigne()) {
        $s .=
            '<h2>Refermer le site</h2><p>Les habitants verront une page « Le site arrive bientôt ». Rien n\'est perdu, et vous le rouvrez quand vous voulez.</p>' .
            bouton('gestion/ouvrir', 'fermer', 'Refermer le site', 'second');
    }
    $s .=
        lienSauvegarde() .
        '<h2>Tout récupérer</h2><p>Une archive avec les textes, les images et les documents, lisible sans ce logiciel. Elle contient aussi les messages et les demandes des habitants : gardez-la pour vous.</p>' .
        bouton('gestion/export', 'export', 'Télécharger l\'archive', 'second');
    g('Réglages', $s, 'reglages');
}

/** Le droit de partir : tout le contenu, dans un format qui s'ouvre partout. */
function export(): never
{
    confirmationExigee('gestion/reglages');
    noter('Archive complète téléchargée');
    $t = fichierProvisoire();
    $z = new ZipArchive();
    $z->open($t, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $pdf = function (mixed $nom, string $sous) use ($z): bool {
        // un document ne part dans l'archive que si son nom est bien celui d'un PDF du site
        return ($f = cheminPdf($nom)) && is_file($f) && $z->addFile($f, $sous);
    };
    $s =
        '<!doctype html><html lang="fr"><meta charset="utf-8"><title>' .
        h(reglage('nom')) .
        '</title><h1>' .
        h(reglage('nom')) .
        '</h1><h2>Pages</h2>';
    $img = function (?string $i) use ($z): string {
        if (!($f = cheminImage($i)) || !is_file($f)) {
            return '';
        }
        $z->addFile($f, "images/$i");
        return "<p><img src=\"images/$i\" width=\"400\" alt=\"\"></p>";
    };
    foreach (lignes('SELECT * FROM pages ORDER BY rubrique, ordre') as $p) {
        $s .= '<h3>' . h($p['titre']) . '</h3>' . $img($p['image']) . texte($p['texte']);
    }
    $s .= '<h2>Actualités, événements, alertes</h2>';
    foreach (lignes('SELECT * FROM articles ORDER BY id DESC') as $p) {
        $s .=
            '<h3>' .
            h($p['titre']) .
            '</h3><p>' .
            h($p['jour'] ?: substr($p['cree'], 0, 10)) .
            '</p>' .
            $img($p['image']) .
            texte($p['texte']);
    }
    $s .= '<h2>Conseil municipal</h2>';
    foreach (lignes('SELECT * FROM seances ORDER BY jour DESC') as $x) {
        $s .= '<h3>' . h(dateFr($x['jour'])) . '</h3><ul>';
        foreach (lignes('SELECT * FROM deliberations WHERE seance_id=? ORDER BY id', [$x['id']]) as $d) {
            $s .= '<li>' . h("$d[numero] $d[objet] $d[decision]") . '</li>';
        }
        foreach (lignes('SELECT * FROM actes WHERE seance_id=?', [$x['id']]) as $a) {
            $n = 'documents/' . slug($x['jour']) . '-' . slug($a['titre']) . '-' . (int) $a['id'] . '.pdf';
            if (!$pdf($a['fichier'], $n)) {
                continue;
            }
            $s .=
                "<li><a href=\"$n\">" .
                h($a['titre']) .
                '</a>' .
                ($a['publie'] ? ', mis en ligne le ' . h($a['publie']) : '') .
                '</li>';
        }
        if ($pdf($x['pv_fichier'], $n = 'documents/' . slug($x['jour']) . '-proces-verbal.pdf')) {
            $s .= "<li><a href=\"$n\">Procès-verbal</a></li>";
        }
        $s .= '</ul>';
    }
    $img(reglage('blason'));
    $img(reglage('signature')['image'] ?? null);
    foreach (lignes('SELECT fichier FROM photos') as $p) {
        $img($p['fichier']);
    }
    $z->addFromString('contenu.html', $s . '</html>');
    $d = [];
    foreach (lignes('SELECT * FROM arretes') as $a) {
        $pdf(
            $a['fichier'],
            'documents/arretes/' . slug($a['jour']) . '-' . slug($a['numero']) . '-' . (int) $a['id'] . '.pdf',
        );
    }
    foreach (
        [
            'pages',
            'articles',
            'elus',
            'seances',
            'deliberations',
            'actes',
            'salles',
            'reservations',
            'photos',
            'messages',
            'signalements',
            'arretes',
            'concessions',
            'defunts',
            'materiels',
            'prets',
            'abonnes',
            'lettres',
        ]
        as $n
    ) {
        $d[$n] = lignes("SELECT * FROM $n");
    }
    $d['abonnes'] = array_map(fn($a) => array_diff_key($a, ['cle' => 1]), $d['abonnes']); // la clé de désinscription ne regarde que l'abonné
    // ce qui ne regarde que le serveur ne part pas : le mot de passe de la boîte d'envoi, les secrets du site
    $d['reglages'] = array_diff_key(
        array_map(fn($r) => json_decode($r, true), array_column(lignes('SELECT * FROM reglages'), 'valeur', 'cle')),
        array_flip(RESTE_AU_SERVEUR),
    );
    $z->addFromString(
        'donnees.json',
        json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
    $z->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . slug(reglage('nom')) . '-' . aujourdhui() . '.zip"');
    header('Content-Length: ' . filesize($t));
    readfile($t);
    unlink($t);
    exit();
}
