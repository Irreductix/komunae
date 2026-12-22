<?php
declare(strict_types=1);
// Module « Rendez-vous » : motifs, plages, créneaux libres, accord de la mairie, confirmation et annulation par lien.
// Un rendez-vous passe par quatre états : « demande » (la mairie ne l'a pas encore relu, le créneau reste libre),
// « pris » (confirmé, le créneau est retenu), « refuse » et « annule ».

const DUREES_RDV = [10, 15, 20, 30, 45, 60];
/** Combien de demandes peuvent attendre l'accord de la mairie. Au-delà, la page renvoie vers le téléphone. */
const RDV_EN_ATTENTE = 40;

/**
 * Vrai si la mairie relit chaque demande avant de la confirmer : c'est le réglage d'origine. Le créneau n'est retenu
 * qu'à son accord, si bien que personne ne peut remplir l'agenda à sa place.
 */
function rdvAvecAccord(): bool
{
    return (bool) reglage('rdv_accord', true);
}

/** Écrit à la personne ce qu'il advient de son rendez-vous. Rend vrai si le courriel est parti. */
function rdvEcrire(array $r, string $motif, string $sujet, string $debut, string $suite = ''): bool
{
    return envoyer(
        $r['courriel'],
        $sujet,
        "Bonjour,\n\n$debut : $motif, le " .
            dateFr($r['jour']) .
            ' à ' .
            heureFr($r['heure']) .
            ', à la mairie ' .
            de((string) reglage('nom')) .
            '.' .
            ($suite !== '' ? "\n\n$suite" : ''),
        [],
        false,
    );
}

/** Les plages ouvertes aux rendez-vous, par jour de la semaine : celles que la mairie a choisies, sinon ses heures d'ouverture. */
function rdvPlages(): array
{
    $p = reglage('rdv_plages');
    return is_array($p) && array_filter($p) ? $p : (array) (reglage('horaires') ?: array_fill(0, 7, []));
}

/** Les créneaux encore libres d'un jour, pour une durée donnée. Un seul rendez-vous à la fois. */
function rdvCreneaux(string $jour, int $duree): array
{
    if ($duree < 5 || ferie($jour) || in_array($jour, (array) reglage('rdv_fermes', []), true)) {
        return [];
    } // jamais un jour férié, ni un jour que la mairie a fermé
    $min = fn(string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    $pris = array_map(
        fn($r) => [$min($r['heure']), $min($r['heure']) + (int) $r['duree']],
        lignes("SELECT heure, duree FROM rdv WHERE jour=? AND etat='pris'", [$jour]),
    );
    $l = [];
    foreach (rdvPlages()[(int) date('N', strtotime($jour)) - 1] ?? [] as [$d, $f]) {
        for ($t = $min($d); $t + $duree <= $min($f); $t += $duree) {
            if (!array_filter($pris, fn($p) => $t < $p[1] && $t + $duree > $p[0])) {
                $l[] = sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
            }
        }
    }
    return $l;
}

/** Combien de rendez-vous une même connexion peut prendre en vingt-quatre heures. */
const RDV_PAR_JOUR = 3;

function rendezVous(?string $code, bool $post): never
{
    if ($code !== null) {
        rdvSuivi($code, $post);
    }
    $motifs = lignes('SELECT * FROM rdv_motifs WHERE actif=1 ORDER BY nom COLLATE NOCASE');
    $voulu = $post ? champ('motif') : (is_string($_GET['motif'] ?? null) ? $_GET['motif'] : '');
    $m =
        array_values(array_filter($motifs, fn($x) => (string) $x['id'] === $voulu))[0] ??
        (count($motifs) === 1 ? $motifs[0] : null);
    $horizon = max(7, min(120, (int) reglage('rdv_horizon', 45)));
    $e = [];
    if ($post) {
        $e = controleFormulaire('rdv');
        if (!$e && tropDEssais('rdv-jour', RDV_PAR_JOUR, 86400)) {
            // sans cette limite, une seule personne pourrait prendre tous les créneaux de la mairie
            $e[] =
                'Plusieurs rendez-vous ont déjà été pris aujourd\'hui depuis votre connexion. Pour en prendre un autre, appelez la mairie.';
        }
        $accord = rdvAvecAccord();
        if (
            !$e &&
            $accord &&
            valeur("SELECT count(*) FROM rdv WHERE etat='demande' AND jour>=?", [aujourdhui()]) >= RDV_EN_ATTENTE
        ) {
            $e[] = 'La mairie a déjà beaucoup de demandes à relire. Réessayez demain, ou appelez-la.';
        }
        [$jour, $heure] = array_pad(explode(' ', champ('creneau', 16)), 2, '');
        $libre = fn() => $m &&
            jourValide($jour) &&
            $jour > aujourdhui() &&
            $jour <= plus(aujourdhui(), $horizon) &&
            in_array($heure, rdvCreneaux($jour, (int) $m['duree']), true);
        if (!$m) {
            $e[] = 'Choisissez le motif du rendez-vous.';
        } elseif (!$libre()) {
            $e[] = 'Choisissez un créneau dans la liste. Celui-ci vient peut-être d\'être pris.';
        }
        if (!$e) {
            bd()->exec('BEGIN IMMEDIATE'); // deux personnes sur le même créneau au même instant : une seule l'obtient
            if (!$libre()) {
                bd()->exec('ROLLBACK');
                $e[] = 'Ce créneau vient d\'être pris. Choisissez-en un autre.';
            } else {
                $c = bin2hex(random_bytes(8));
                faire(
                    'INSERT INTO rdv (motif_id, jour, heure, duree, nom, courriel, telephone, message, code, cree, etat) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [
                        $m['id'],
                        $jour,
                        $heure,
                        $m['duree'],
                        champ('nom'),
                        champ('courriel'),
                        champ('telephone', 30),
                        champ('message', 600),
                        $c,
                        date('c'),
                        $accord ? 'demande' : 'pris', // avec l'accord de la mairie, le créneau reste libre jusqu'à sa réponse
                    ],
                );
                bd()->exec('COMMIT');
                noterEssai('rdv');
                noterEssai('rdv', 'tous');
                noterEssai('rdv-jour');
                $r = ['courriel' => champ('courriel'), 'jour' => $jour, 'heure' => $heure];
                $lien = adressePublique() . "/rendez-vous/$c";
                if ($accord) {
                    rdvEcrire(
                        $r,
                        $m['nom'],
                        'Votre demande de rendez-vous en mairie',
                        'Votre demande est bien arrivée',
                        "La mairie doit encore confirmer ce créneau : vous recevrez un second courriel. Tant qu'il n'est pas arrivé, le rendez-vous n'est pas pris.\n\nPour suivre votre demande ou l'annuler, ouvrez ce lien :\n$lien",
                    );
                    prevenir(
                        'Une demande de rendez-vous attend votre accord',
                        'Une demande de rendez-vous pour le ' . dateFr($jour, false) . ' attend votre accord.',
                        'gestion/rendezvous',
                    );
                } else {
                    rdvEcrire(
                        $r,
                        $m['nom'],
                        'Votre rendez-vous en mairie',
                        'Votre rendez-vous est noté',
                        ($m['note'] !== '' ? "$m[note]\n\n" : '') .
                            "Pour le retrouver ou l'annuler, ouvrez ce lien :\n$lien",
                    );
                    prevenir(
                        'Nouveau rendez-vous en mairie',
                        'Un rendez-vous vient d\'être pris pour le ' . dateFr($jour, false) . '.',
                        'gestion/rendezvous',
                    );
                }
                aller("rendez-vous/$c");
            }
        }
        http_response_code(422);
    }
    $s = '<section class="large ecrire"><div><h2>Pour quoi venez-vous ?</h2>';
    if (!$motifs) {
        $s .=
            '<p>La prise de rendez-vous en ligne arrive bientôt. En attendant, ' .
            (reglage('telephone') ? 'appelez la mairie au ' . h(reglage('telephone')) . '.' : 'contactez la mairie.') .
            '</p>';
    } else {
        $s .= '<ul class="motifs">';
        foreach ($motifs as $x) {
            $s .=
                '<li' .
                ($m && $m['id'] === $x['id'] ? ' class="choisi"' : '') .
                '><a href="' .
                chemin('rendez-vous?motif=' . $x['id']) .
                '"' .
                ($m && $m['id'] === $x['id'] ? ' aria-current="true"' : '') .
                '>' .
                h($x['nom']) .
                '</a> <span class="date">' .
                (int) $x['duree'] .
                ' min</span>' .
                ($x['note'] !== '' ? '<br><span class="note">' . h($x['note']) . '</span>' : '') .
                '</li>';
        }
        $s .= '</ul>';
    }
    $s .= '</div><div>' . fautes($e);
    if ($m) {
        $jours = '';
        $n = 0;
        $apres =
            is_string($_GET['apres'] ?? null) && jourValide($_GET['apres']) && $_GET['apres'] > aujourdhui()
                ? $_GET['apres']
                : aujourdhui(); // la page montre cinq jours ; « apres » fait voir les suivants
        $suite = null;
        for ($j = plus($apres, 1); $j <= plus(aujourdhui(), $horizon); $j = plus($j, 1)) {
            if (!($l = rdvCreneaux($j, (int) $m['duree']))) {
                continue;
            }
            if ($n === 5) {
                $suite = $dernier;
                break;
            }
            $n++;
            $dernier = $j;
            $jours .= '<fieldset class="creneaux"><legend>' . h(ucfirst(dateFr($j, true, false))) . '</legend>';
            foreach ($l as $hh) {
                $jours .=
                    '<label><input type="radio" name="creneau" value="' .
                    "$j $hh" .
                    '"' .
                    (champ('creneau', 16) === "$j $hh" ? ' checked' : '') .
                    ' required><span>' .
                    heureFr($hh) .
                    '</span></label>';
            }
            $jours .= '</fieldset>';
        }
        if ($jours === '') {
            $s .=
                '<p>Aucun créneau n\'est libre' .
                ($apres > aujourdhui()
                    ? ' après cette date. <a href="' .
                        chemin("rendez-vous?motif=$m[id]") .
                        '">Revenir aux premiers jours</a>'
                    : ' pour le moment.') .
                ' ' .
                (reglage('telephone') ? 'Appelez la mairie au ' . h(reglage('telephone')) . '.' : '') .
                '</p>';
        } else {
            $s .=
                '<form method="post" action="' .
                chemin('rendez-vous') .
                '">' .
                champJeton() .
                piege() .
                '<input type="hidden" name="motif" value="' .
                (int) $m['id'] .
                '"><h2>Choisissez un créneau</h2>' .
                $jours .
                '<p class="note">' .
                ($suite
                    ? '<a href="' . chemin("rendez-vous?motif=$m[id]&apres=$suite") . '">Voir les jours suivants</a>'
                    : '') .
                ($apres > aujourdhui()
                    ? ($suite ? ', ' : '') .
                        '<a href="' .
                        chemin("rendez-vous?motif=$m[id]") .
                        '">Revenir aux premiers jours</a>'
                    : '') .
                '</p>' .
                '<p><label for="nom">Votre nom</label><input id="nom" name="nom" value="' .
                h(champ('nom')) .
                '" required autocomplete="name"></p>' .
                '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
                h(champ('courriel')) .
                '" required autocomplete="email"><small>' .
                (rdvAvecAccord()
                    ? 'La mairie vous y confirme le rendez-vous. Le créneau n\'est retenu qu\'à ce moment.'
                    : 'Vous y recevez la confirmation, avec le lien pour annuler.') .
                '</small></p>' .
                '<p><label for="telephone">Votre téléphone <span class="facultatif">(facultatif)</span></label><input id="telephone" name="telephone" type="tel" value="' .
                h(champ('telephone', 30)) .
                '" autocomplete="tel"></p>' .
                '<p><label for="message">Une précision <span class="facultatif">(facultatif)</span></label><textarea id="message" name="message" rows="3" maxlength="600">' .
                h(champ('message', 600)) .
                '</textarea></p>' .
                '<p><button class="btn">' .
                (rdvAvecAccord() ? 'Demander ce rendez-vous' : 'Prendre ce rendez-vous') .
                '</button></p></form>';
        }
    } elseif ($motifs) {
        $s .= '<p>Choisissez d\'abord le motif, dans la liste. Les créneaux libres s\'affichent ensuite.</p>';
    }
    page('Prendre rendez-vous', $s . '</div></section>', '', 'Rendez-vous');
}

/** La page que l'habitant retrouve par le lien de son courriel : son rendez-vous, et le bouton pour l'annuler. */
function rdvSuivi(string $code, bool $post): never
{
    if (
        !preg_match('/^[a-f0-9]{16}$/D', $code) ||
        !($r = ligne('SELECT r.*, m.nom motif FROM rdv r JOIN rdv_motifs m ON m.id=r.motif_id WHERE r.code=?', [$code]))
    ) {
        introuvable();
    }
    $demande = $r['etat'] === 'demande';
    $avenir = in_array($r['etat'], ['pris', 'demande'], true) && $r['jour'] >= aujourdhui();
    if ($post) {
        verifierJeton();
        if ($avenir) {
            faire("UPDATE rdv SET etat='annule' WHERE id=?", [$r['id']]);
            if (!$demande) {
                prevenir(
                    'Un rendez-vous est annulé',
                    'Le rendez-vous du ' .
                        dateFr($r['jour'], false) .
                        ' à ' .
                        heureFr($r['heure']) .
                        ' a été annulé par la personne.',
                    'gestion/rendezvous',
                );
            }
            dire(
                $demande
                    ? 'Votre demande est annulée.'
                    : 'Votre rendez-vous est annulé. Le créneau est de nouveau libre.',
            );
        }
        aller("rendez-vous/$code");
    }
    header('X-Robots-Tag: noindex');
    $autre = ' <a href="' . chemin('rendez-vous') . '">En choisir un autre</a>';
    page(
        $demande ? 'Votre demande de rendez-vous' : 'Votre rendez-vous',
        '<div class="large notice"><p class="rendez-vous"><strong>' .
            h(ucfirst(dateFr($r['jour'])) . ' à ' . heureFr($r['heure'])) .
            '</strong><br>' .
            h($r['motif']) .
            ', à la mairie</p>' .
            match (true) {
                $r['etat'] === 'annule' => '<p><strong>Ce rendez-vous est annulé.</strong>' . $autre . '</p>',
                $r['etat'] === 'refuse' => '<p><strong>La mairie n\'a pas pu retenir ce créneau.</strong>' .
                    $autre .
                    '</p>',
                !$avenir => '<p>Ce rendez-vous est passé.</p>',
                default => ($demande
                    ? '<p><strong>En attente de la confirmation de la mairie.</strong> Vous recevrez un courriel dès qu\'elle aura répondu. D\'ici là, le rendez-vous n\'est pas pris.</p>'
                    : '<p><strong>Rendez-vous confirmé.</strong> Gardez cette page : elle sert à le retrouver.</p>') .
                    '<form method="post" action="' .
                    chemin("rendez-vous/$code") .
                    '">' .
                    champJeton() .
                    '<p><button>' .
                    ($demande ? 'Annuler cette demande' : 'Annuler ce rendez-vous') .
                    '</button></p></form>',
            } .
            '</div>',
        '',
        '<a href="' . chemin('rendez-vous') . '">Rendez-vous</a>',
    );
}

function gRendezvous(?int $id, bool $post): never
{
    faire('DELETE FROM rdv WHERE jour < ?', [plus(aujourdhui(), -90)]); // un rendez-vous passé depuis trois mois n'a plus à être gardé
    if (
        $post &&
        $id !== null &&
        ($r = ligne('SELECT r.*, m.nom motif FROM rdv r JOIN rdv_motifs m ON m.id=r.motif_id WHERE r.id=?', [$id]))
    ) {
        $lien = adressePublique() . "/rendez-vous/$r[code]";
        $parti = fn(bool $ok) => $ok
            ? ' La personne est prévenue par courriel.'
            : ' Le courriel n\'a pas pu partir : prévenez la personne.';
        if (champ('faire') === 'accepter' && $r['etat'] === 'demande') {
            bd()->exec('BEGIN IMMEDIATE'); // deux demandes acceptées au même instant pour le même créneau : une seule passe
            $libre = in_array($r['heure'], rdvCreneaux($r['jour'], (int) $r['duree']), true);
            if ($libre) {
                faire("UPDATE rdv SET etat='pris' WHERE id=?", [$id]);
            }
            bd()->exec('COMMIT');
            if (!$libre) {
                dire('Ce créneau n\'est plus libre : un autre rendez-vous y est déjà confirmé. Refusez cette demande.');
                aller('gestion/rendezvous');
            }
            $note = (string) valeur('SELECT note FROM rdv_motifs WHERE id=?', [$r['motif_id']]);
            dire(
                'Rendez-vous confirmé.' .
                    $parti(
                        rdvEcrire(
                            $r,
                            $r['motif'],
                            'Votre rendez-vous en mairie est confirmé',
                            'La mairie confirme votre rendez-vous',
                            ($note !== '' ? "$note\n\n" : '') .
                                "Pour le retrouver ou l'annuler, ouvrez ce lien :\n$lien",
                        ),
                    ),
            );
        }
        if (champ('faire') === 'refuser' && $r['etat'] === 'demande') {
            faire("UPDATE rdv SET etat='refuse' WHERE id=?", [$id]);
            dire(
                'Demande refusée.' .
                    $parti(
                        rdvEcrire(
                            $r,
                            $r['motif'],
                            'Votre demande de rendez-vous en mairie',
                            'La mairie ne peut pas vous recevoir au créneau demandé',
                            "Pour en choisir un autre :\n" . adressePublique() . '/rendez-vous',
                        ),
                    ),
            );
        }
        if (champ('faire') === 'ecarter' && $r['etat'] === 'demande') {
            faire('DELETE FROM rdv WHERE id=?', [$id]); // une demande farfelue : effacée, sans écrire à personne
            dire('Demande écartée. Personne n\'a été prévenu.');
        }
        if (champ('faire') === 'annuler' && $r['etat'] === 'pris') {
            faire("UPDATE rdv SET etat='annule' WHERE id=?", [$id]);
            dire(
                'Rendez-vous annulé.' .
                    (envoyer(
                        $r['courriel'],
                        'Votre rendez-vous en mairie est annulé',
                        "Bonjour,\n\nLa mairie doit annuler votre rendez-vous du " .
                            dateFr($r['jour']) .
                            ' à ' .
                            heureFr($r['heure']) .
                            " ($r[motif]).\n\nPour en prendre un autre :\n" .
                            adressePublique() .
                            '/rendez-vous',
                        [],
                        false,
                    )
                        ? ' La personne est prévenue par courriel.'
                        : ' Le courriel n\'a pas pu partir : prévenez la personne.'),
            );
        }
        aller('gestion/rendezvous');
    }
    $e = [];
    if ($post && $id === null) {
        $f = champ('faire');
        $mid = ctype_digit(champ('motif')) ? (int) champ('motif') : 0;
        if ($f === 'retirer' && $mid) {
            valeur('SELECT 1 FROM rdv WHERE motif_id=?', [$mid])
                ? faire('UPDATE rdv_motifs SET actif=0 WHERE id=?', [$mid])
                : faire('DELETE FROM rdv_motifs WHERE id=?', [$mid]);
            dire('Ce motif n\'est plus proposé.');
            aller('gestion/rendezvous');
        }
        if ($f === 'motif') {
            if (champ('nom', 100) === '') {
                $e[] = 'Indiquez le motif, par exemple « Carte d\'identité ».';
            }
            if (!in_array((int) champ('duree'), DUREES_RDV, true)) {
                $e[] = 'Choisissez la durée.';
            }
            if (!$e) {
                faire('INSERT INTO rdv_motifs (nom, duree, note) VALUES (?,?,?)', [
                    champ('nom', 100),
                    (int) champ('duree'),
                    champ('note', 300),
                ]);
                dire('Motif ajouté.');
                aller('gestion/rendezvous');
            }
        }
        if ($f === 'reglages') {
            $plages = array_fill(0, 7, []);
            if (champ('plages') === 'choisies') {
                for ($i = 0; $i < 7; $i++) {
                    for ($n = 0; $n < 2; $n++) {
                        [$d, $fin] = [champ("p{$i}_{$n}_d", 5), champ("p{$i}_{$n}_f", 5)];
                        if (
                            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $d) &&
                            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $fin) &&
                            $d < $fin
                        ) {
                            $plages[$i][] = [$d, $fin];
                        }
                    }
                }
            }
            $fermes = [];
            foreach (preg_split('/[\s,;]+/', champ('fermes', 2000)) as $x) {
                if (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~D', $x, $m)) {
                    $x = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                }
                if (jourValide($x)) {
                    $fermes[] = $x;
                }
            }
            regler('rdv_plages', $plages);
            regler('rdv_fermes', array_values(array_unique($fermes)));
            regler('rdv_horizon', max(7, min(120, (int) champ('horizon', 3))));
            regler('rdv_accord', champ('accord') !== '0');
            dire('Réglages des rendez-vous enregistrés.');
            aller('gestion/rendezvous');
        }
        if ($e) {
            http_response_code(422);
        }
    }
    $s = '<p><a href="' . chemin('rendez-vous') . '">Voir la page des habitants</a></p>';
    $qui = fn(array $r) => h($r['nom']) .
        '<br><a href="' .
        ecrireA($r['courriel']) .
        '">' .
        h($r['courriel']) .
        '</a>' .
        ($r['telephone'] !== '' ? '<br>' . h($r['telephone']) : '');
    $quoi = fn(array $r) => h($r['motif']) .
        ($r['message'] !== '' ? '<br><span class="note">' . nl2br(h($r['message'])) . '</span>' : '');
    $demandes = lignes(
        "SELECT r.*, m.nom motif FROM rdv r JOIN rdv_motifs m ON m.id=r.motif_id WHERE r.jour>=? AND r.etat='demande' ORDER BY r.jour, r.heure, r.id",
        [aujourdhui()],
    );
    if ($demandes) {
        $s .=
            '<h2 class="toute">Demandes à valider <b>' .
            count($demandes) .
            '</b></h2><p class="note">Le créneau d\'une demande reste libre tant que vous ne l\'avez pas acceptée. « Écarter » efface une demande farfelue sans écrire à personne.</p>' .
            '<table class="liste"><thead><tr><th scope="col">Quand</th><th scope="col">Qui</th><th scope="col">Motif</th><th scope="col">Votre réponse</th></tr></thead><tbody>';
        foreach ($demandes as $r) {
            $libre = in_array($r['heure'], rdvCreneaux($r['jour'], (int) $r['duree']), true);
            $s .=
                '<tr><th scope="row">' .
                h(ucfirst(dateFr($r['jour'], true, false))) .
                '<br>' .
                heureFr($r['heure']) .
                '</th><td>' .
                $qui($r) .
                '</td><td>' .
                $quoi($r) .
                '</td><td class="actions">' .
                ($libre
                    ? bouton("gestion/rendezvous/$r[id]", 'accepter', 'Accepter', 'petit')
                    : '<span class="pastille-etat conseil">créneau déjà donné</span> ') .
                bouton("gestion/rendezvous/$r[id]", 'refuser', 'Refuser', 'petit second') .
                bouton("gestion/rendezvous/$r[id]", 'ecarter', 'Écarter', 'petit discret') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    $l = lignes(
        "SELECT r.*, m.nom motif FROM rdv r JOIN rdv_motifs m ON m.id=r.motif_id WHERE r.jour>=? AND r.etat='pris' ORDER BY r.jour, r.heure",
        [aujourdhui()],
    );
    $s .= '<h2>Rendez-vous à venir</h2>';
    if ($l) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Quand</th><th scope="col">Qui</th><th scope="col">Motif</th><th scope="col">Action</th></tr></thead><tbody>';
        foreach ($l as $r) {
            $s .=
                '<tr><th scope="row">' .
                h(ucfirst(dateFr($r['jour'], true, false))) .
                '<br>' .
                heureFr($r['heure']) .
                '</th><td>' .
                $qui($r) .
                '</td><td>' .
                $quoi($r) .
                '</td><td>' .
                bouton("gestion/rendezvous/$r[id]", 'annuler', 'Annuler', 'petit second') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .= '<p>Aucun rendez-vous à venir.</p>';
    }
    $s .= '<h2>Motifs proposés</h2>';
    foreach (lignes('SELECT * FROM rdv_motifs WHERE actif=1 ORDER BY nom COLLATE NOCASE') as $m) {
        $s .=
            '<form method="post" action="' .
            chemin('gestion/rendezvous') .
            '" class="simple ligne-module">' .
            champJeton() .
            '<input type="hidden" name="motif" value="' .
            (int) $m['id'] .
            '"><span><strong>' .
            h($m['nom']) .
            '</strong>, ' .
            (int) $m['duree'] .
            ' min' .
            ($m['note'] !== '' ? '<br><span class="note">' . h($m['note']) . '</span>' : '') .
            '</span><button name="faire" value="retirer" class="petit second">Retirer<span class="cache"> : ' .
            h($m['nom']) .
            '</span></button></form>';
    }
    $s .=
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/rendezvous') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="nom">Nouveau motif</label><input id="nom" name="nom" maxlength="100" required placeholder="Carte d\'identité, passeport, urbanisme…"></p><p><label for="duree">Durée</label><select id="duree" name="duree">';
    foreach (DUREES_RDV as $d) {
        $s .= "<option value=\"$d\"" . ($d === 20 ? ' selected' : '') . ">$d minutes</option>";
    }
    $s .=
        '</select></p><p><label for="note">À dire à la personne <span class="facultatif">(facultatif)</span></label><input id="note" name="note" maxlength="300" placeholder="Venez avec une photo d\'identité et un justificatif de domicile."></p><p><button name="faire" value="motif">Ajouter ce motif</button></p></form>';
    $pl = reglage('rdv_plages');
    $choisies = is_array($pl) && array_filter($pl);
    $s .=
        '<h2>Quand recevez-vous ?</h2><form method="post" action="' .
        chemin('gestion/rendezvous') .
        '">' .
        champJeton() .
        '<fieldset><legend>Comment un rendez-vous est-il confirmé ?</legend><label class="choix"><input type="radio" name="accord" value="1"' .
        (rdvAvecAccord() ? ' checked' : '') .
        '> <span><strong>Après votre accord</strong><small>Vous relisez chaque demande. Le créneau n\'est retenu qu\'à ce moment : personne ne peut remplir votre agenda à votre place.</small></span></label><label class="choix"><input type="radio" name="accord" value="0"' .
        (rdvAvecAccord() ? '' : ' checked') .
        '> <span><strong>Tout de suite</strong><small>Rien à relire, mais le premier venu retient un créneau.</small></span></label></fieldset>' .
        '<fieldset><legend>À quelles heures ?</legend>' .
        '<label class="choix"><input type="radio" name="plages" value="mairie"' .
        ($choisies ? '' : ' checked') .
        '> Aux heures d\'ouverture de la mairie</label><label class="choix"><input type="radio" name="plages" value="choisies"' .
        ($choisies ? ' checked' : '') .
        '> Aux heures ci-dessous</label></fieldset>' .
        '<table class="heures"><thead><tr><th scope="col">Jour</th><th scope="col">Première plage</th><th scope="col">Seconde plage</th></tr></thead><tbody>';
    foreach (JOURS as $i => $j) {
        $s .= '<tr><th scope="row">' . ucfirst($j) . '</th>';
        foreach ([0, 1] as $n) {
            $s .=
                '<td><input type="time" name="p' .
                $i .
                '_' .
                $n .
                '_d" value="' .
                h($choisies ? $pl[$i][$n][0] ?? '' : '') .
                '" aria-label="' .
                $j .
                ', plage ' .
                ($n + 1) .
                ', début"> à <input type="time" name="p' .
                $i .
                '_' .
                $n .
                '_f" value="' .
                h($choisies ? $pl[$i][$n][1] ?? '' : '') .
                '" aria-label="' .
                $j .
                ', plage ' .
                ($n + 1) .
                ', fin"></td>';
        }
        $s .= '</tr>';
    }
    $s .=
        '</tbody></table><p><label for="horizon">On peut réserver jusqu\'à combien de jours à l\'avance ?</label><input id="horizon" name="horizon" type="number" min="7" max="120" value="' .
        (int) reglage('rdv_horizon', 45) .
        '"></p>' .
        '<p><label for="fermes">Jours sans rendez-vous <span class="facultatif">(facultatif)</span></label><textarea id="fermes" name="fermes" rows="2" placeholder="24/12/2026 31/12/2026">' .
        h(
            implode(
                ' ',
                array_map(
                    fn($x) => date('d/m/Y', strtotime($x)),
                    array_filter((array) reglage('rdv_fermes', []), fn($x) => $x >= aujourdhui()),
                ),
            ),
        ) .
        '</textarea><small>Congés, jours fériés : une date par jour fermé, écrite 24/12/2026.</small></p><p><button name="faire" value="reglages">Enregistrer</button></p></form>';
    g('Rendez-vous', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Les rendez-vous d'aujourd'hui et de demain, pour le bureau de l'espace mairie. */
function rendezvousAFaire(): array
{
    $n = valeur("SELECT count(*) FROM rdv WHERE etat='pris' AND jour BETWEEN ? AND ?", [
        aujourdhui(),
        plus(aujourdhui(), 1),
    ]);
    $d = rdvEnAttente();
    return [
        ...$d
            ? [
                [
                    'gestion/rendezvous',
                    $d . ' demande' . ($d > 1 ? 's' : '') . ' de rendez-vous',
                    'à accepter ou à refuser',
                ],
            ]
            : [],
        ...$n ? [['gestion/rendezvous', $n . ' rendez-vous', 'aujourd\'hui et demain']] : [],
    ];
}

/** Les demandes qui attendent l'accord de la mairie : la pastille du menu les compte. */
function rdvEnAttente(): int
{
    return (int) valeur("SELECT count(*) FROM rdv WHERE etat='demande' AND jour>=?", [aujourdhui()]);
}

return [
    'nom' => 'Rendez-vous',
    'resume' =>
        'Carte d\'identité, passeport, urbanisme : les habitants demandent un créneau libre, vous l\'acceptez ou non, ils reçoivent la confirmation et peuvent annuler. Vous voyez la journée d\'un coup d\'œil.',
    'pictogramme' => '*M3 5h18v16H3zM5.2 10.5h13.6v8.3H5.2zM13.2 13h3.6v3.6h-3.6z|M7 2h2.4v4.4H7z|M14.6 2H17v4.4h-2.4z',
    'pages' => [
        'rendez-vous' => ['Prendre rendez-vous', fn(array $suite, bool $post) => rendezVous($suite[0] ?? null, $post)],
    ],
    'gestion' => fn(?int $id, string $suite, bool $post) => gRendezvous($id, $post),
    'attente' => 'rdvEnAttente',
    'a_faire' => 'rendezvousAFaire',
    'recherche' => fn(callable $va, string $q) => $va('rendez vous rdv carte identite passeport creneau')
        ? [['rendez-vous', 'Prendre rendez-vous en mairie', 'Choisissez un créneau libre, en ligne.', 'Rendez-vous']]
        : [],
    // trois mois après sa date, un rendez-vous est effacé
    'chaque_jour' => fn() => effacerVieux('DELETE FROM rdv WHERE jour < ?', 90),
];
