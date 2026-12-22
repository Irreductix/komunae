<?php
declare(strict_types=1);
// Espace mairie : le conseil municipal. Séances, délibérations, procès-verbaux, et le rappel des délais légaux.

/** Délais légaux : liste des délibérations sous une semaine, procès-verbal dans la semaine qui suit la séance où il est arrêté. */
function echeances(): array
{
    $r = [];
    $dire = function (string $limite): string {
        $n = (int) round((strtotime($limite) - strtotime(aujourdhui())) / 86400);
        return $n < 0
            ? 'en retard depuis le ' . dateFr($limite, false)
            : ($n === 0
                ? 'dernier jour aujourd\'hui'
                : 'avant le ' . dateFr($limite) . ($n === 1 ? ', demain' : ", dans $n jours"));
    };
    foreach (lignes('SELECT * FROM seances WHERE reprise=0 AND jour<=? ORDER BY jour', [aujourdhui()]) as $s) {
        if (!$s['liste_publiee']) {
            $r[] = [
                'id' => $s['id'],
                'quoi' => 'Publier la liste des délibérations du ' . dateFr($s['jour'], false, false),
                'quand' => $dire(plus($s['jour'], 7)),
                'retard' => plus($s['jour'], 7) < aujourdhui(),
            ];
        }
        if ($s['pv_arrete'] && !$s['pv_publie']) {
            $r[] = [
                'id' => $s['id'],
                'quoi' => 'Publier le procès-verbal du ' . dateFr($s['jour'], false, false),
                'quand' => $dire(plus($s['pv_arrete'], 7)),
                'retard' => plus($s['pv_arrete'], 7) < aujourdhui(),
            ];
        }
    }
    return $r;
}

function gConseil(bool $post): never
{
    $e = [];
    if ($post) {
        if (!jourValide(champ('jour', 10))) {
            $e[] = 'Indiquez le jour de la séance.';
        } elseif (champ('heure', 5) !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', champ('heure', 5))) {
            $e[] = 'L\'heure n\'est pas valide.';
        } else {
            aller(
                'gestion/conseil/' .
                    faire('INSERT INTO seances (jour, heure) VALUES (?,?)', [
                        champ('jour', 10),
                        champ('heure', 5) ?: null,
                    ]),
            );
        }
    }
    $s =
        '<h2>Nouvelle séance</h2>' .
        fautes($e) .
        '<form method="post" class="cote" action="' .
        chemin('gestion/conseil') .
        '">' .
        champJeton() .
        '<p><label for="jour">Jour</label><input id="jour" name="jour" type="date" required></p><p><label for="heure">Heure (facultatif)</label><input id="heure" name="heure" type="time"></p><p><button>Créer</button></p></form><h2>Séances</h2><table class="liste"><thead><tr><th scope="col">Séance</th><th scope="col">Délibérations</th><th scope="col">Liste</th><th scope="col">Procès-verbal</th></tr></thead><tbody>';
    foreach (
        lignes(
            'SELECT s.*, (SELECT count(*) FROM deliberations WHERE seance_id=s.id) n FROM seances s ORDER BY jour DESC',
        )
        as $x
    ) {
        $s .=
            '<tr><th scope="row"><a href="' .
            chemin("gestion/conseil/$x[id]") .
            '">' .
            h(dateFr($x['jour'])) .
            '</a></th><td>' .
            $x['n'] .
            '</td><td>' .
            ($x['reprise'] ? 'reprise de l\'ancien site' : ($x['liste_publiee'] ? 'en ligne' : 'à publier')) .
            '</td><td>' .
            ($x['reprise']
                ? ''
                : ($x['pv_publie']
                    ? 'en ligne'
                    : ($x['pv_arrete']
                        ? 'à publier'
                        : 'pas encore arrêté'))) .
            '</td></tr>';
    }
    g('Conseil municipal', $s . '</tbody></table>', 'conseil');
}

function seance(int $id, bool $post): never
{
    $x = ligne('SELECT * FROM seances WHERE id=?', [$id]);
    if (!$x) {
        gErreur();
    }
    $e = [];
    if ($post) {
        $f = champ('faire');
        if ($f === 'liste') {
            $l = [];
            foreach (preg_split('/\R/u', champ('liste', 12000)) as $t) {
                if (trim($t) !== '') {
                    $l[] = preg_match('/^(\S*\d\S*)\s*[:.)-]?\s+(.+)$/uD', trim($t), $m)
                        ? [$m[1], $m[2]]
                        : ['', trim($t)];
                }
            }
            bd()->beginTransaction();
            faire('DELETE FROM deliberations WHERE seance_id=?', [$id]);
            foreach ($l as [$n, $o]) {
                faire('INSERT INTO deliberations (seance_id, numero, objet, decision) VALUES (?,?,?,?)', [
                    $id,
                    $n,
                    preg_replace('/\s*\((approuvée|rejetée|ajournée)\)$/iuD', '', $o),
                    preg_match('/\((approuvée|rejetée|ajournée)\)$/iuD', $o, $m) ? mb_strtolower($m[1]) : null,
                ]);
            }
            bd()->commit();
            dire('Liste enregistrée. Elle n\'est visible du public qu\'une fois publiée.');
        } elseif ($f === 'publier') {
            if (!valeur('SELECT 1 FROM deliberations WHERE seance_id=?', [$id])) {
                $e[] = 'Écrivez d\'abord la liste des délibérations.';
            } else {
                faire('UPDATE seances SET liste_publiee=? WHERE id=?', [aujourdhui(), $id]);
                dire('La liste est en ligne depuis aujourd\'hui. Pensez à l\'afficher aussi à la mairie.');
            }
        } elseif ($f === 'acte') {
            $t = envoye('pdf');
            $n = $t ? rangerPdf($t) : null;
            if (!$n) {
                $e[] = 'Choisissez un fichier PDF.';
            } elseif (champ('titre') === '' || champ('auteur') === '') {
                unlink(cheminPdf($n));
                $e[] = 'Indiquez le titre et l\'auteur : la loi demande son prénom, son nom et sa qualité.';
            } elseif (champ('verifie') !== '1') {
                unlink(cheminPdf($n));
                $e[] = 'Confirmez avoir vérifié les données personnelles.';
            } else {
                faire('INSERT INTO actes (seance_id, titre, fichier, taille, auteur, publie) VALUES (?,?,?,?,?,?)', [
                    $id,
                    champ('titre'),
                    $n,
                    filesize(cheminPdf($n)),
                    champ('auteur'),
                    aujourdhui(),
                ]);
                dire('Le document est en ligne, daté d\'aujourd\'hui.');
            }
        } elseif ($f === 'pv') {
            $j = champ('pv_arrete', 10);
            $t = envoye('pdf');
            $n = $t ? rangerPdf($t) : null;
            if (!jourValide($j) || $j < $x['jour']) {
                $e[] = 'Indiquez la date de la séance où le procès-verbal a été arrêté.';
            } elseif ($t && !$n) {
                $e[] = 'Le procès-verbal doit être un fichier PDF.';
            } else {
                faire(
                    'UPDATE seances SET pv_arrete=?, pv_fichier=coalesce(?, pv_fichier), pv_publie=CASE WHEN ? IS NULL THEN pv_publie ELSE ? END WHERE id=?',
                    [$j, $n, $n, aujourdhui(), $id],
                );
                dire($n ? 'Le procès-verbal est en ligne.' : 'Date notée. Il reste à joindre le procès-verbal.');
            }
        } else {
            gErreur();
        }
        if (!$e) {
            aller("gestion/conseil/$id");
        }
        http_response_code(422);
    }
    $ici = chemin("gestion/conseil/$id");
    $l = implode(
        "\n",
        array_map(
            fn($d) => trim("$d[numero] $d[objet]" . ($d['decision'] ? " ($d[decision])" : '')),
            lignes('SELECT * FROM deliberations WHERE seance_id=? ORDER BY id', [$id]),
        ),
    );
    $m = valeur("SELECT nom FROM elus WHERE fonction='Maire'");
    $s = fautes($e) . ($x['note'] ? '<p>' . h($x['note']) . '</p>' : '');
    if ($x['reprise']) {
        $s .= '<p class="note">Séance reprise de l\'ancien site.</p>';
    }
    $s .=
        '<section class="etape"><h2>1. La liste des délibérations</h2><p>' .
        ($x['reprise']
            ? ''
            : ($x['liste_publiee']
                ? 'En ligne depuis le ' . h(dateFr($x['liste_publiee'])) . '.'
                : 'À publier sur le site et à afficher à la mairie avant le <strong>' .
                    h(dateFr(plus($x['jour'], 7))) .
                    '</strong>.')) .
        '</p>' .
        '<form method="post" action="' .
        $ici .
        '">' .
        champJeton() .
        '<p><label for="liste">Une délibération par ligne, le numéro d\'abord</label><textarea id="liste" name="liste" rows="8" aria-describedby="al">' .
        h($l) .
        '</textarea><small id="al">Exemple : 31/2026 Choix de l\'entreprise pour la toiture (approuvée). Vous pouvez écrire approuvée, rejetée ou ajournée.</small></p><p><button name="faire" value="liste" class="second">Enregistrer</button></p></form>' .
        (!$x['liste_publiee'] && !$x['reprise'] ? bouton("gestion/conseil/$id", 'publier', 'Publier la liste') : '') .
        '</section>';
    $s .= '<section class="etape"><h2>2. Les délibérations signées</h2>';
    if ($a = lignes('SELECT * FROM actes WHERE seance_id=?', [$id])) {
        $s .= '<ul>';
        foreach ($a as $y) {
            $s .=
                '<li><a href="' .
                chemin("acte/$y[id]") .
                '">' .
                h($y['titre']) .
                '</a>' .
                ($y['publie'] ? ', en ligne depuis le ' . h(dateFr($y['publie'], false)) : '') .
                '</li>';
        }
        $s .= '</ul>';
    }
    $s .=
        '<p>À garder en ligne deux mois au minimum. Le module note la date de mise en ligne et ne retire jamais un acte de lui-même.</p><form method="post" enctype="multipart/form-data" action="' .
        $ici .
        '">' .
        champJeton() .
        '<p><label for="titre">Titre</label><input id="titre" name="titre" value="' .
        h(champ('titre') ?: 'Délibérations du ' . dateFr($x['jour'], false)) .
        '" required></p><p><label for="auteur">Auteur de l\'acte : prénom, nom, qualité</label><input id="auteur" name="auteur" value="' .
        h(champ('auteur') ?: ($m ? "$m, maire" : '')) .
        '" required></p><p><label for="pdf">Fichier PDF</label><input id="pdf" name="pdf" type="file" accept="application/pdf" required></p><label class="choix"><input type="checkbox" name="verifie" value="1" required> J\'ai vérifié que le document ne contient pas de données personnelles à masquer</label><p><button name="faire" value="acte">Mettre en ligne</button></p></form></section>';
    if (!$x['reprise']) {
        $s .=
            '<section class="etape"><h2>3. Le procès-verbal</h2><p>' .
            ($x['pv_publie']
                ? 'En ligne depuis le ' . h(dateFr($x['pv_publie'])) . '.'
                : 'Il est arrêté au début de la séance suivante, puis mis en ligne dans la semaine.' .
                    ($x['pv_arrete']
                        ? ' À publier avant le <strong>' . h(dateFr(plus($x['pv_arrete'], 7))) . '</strong>.'
                        : '')) .
            '</p><form method="post" enctype="multipart/form-data" action="' .
            $ici .
            '">' .
            champJeton() .
            '<p><label for="pv_arrete">Arrêté pendant la séance du</label><input id="pv_arrete" name="pv_arrete" type="date" value="' .
            h($x['pv_arrete']) .
            '" required></p><p><label for="pvf">Fichier PDF signé</label><input id="pvf" name="pdf" type="file" accept="application/pdf"></p><p><button name="faire" value="pv">Enregistrer</button></p></form></section>';
    }
    g('Séance du ' . dateFr($x['jour']), $s, 'conseil');
}
