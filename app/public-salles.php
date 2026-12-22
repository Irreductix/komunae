<?php
declare(strict_types=1);
// Site public : les salles à louer, leur calendrier et la demande de location.

/** Le public voit « libre » ou « pris », jamais un nom. La mairie voit qui et où en est le dossier. */
function calendrier(int $mois, ?string $choisi, bool $gestion = false, array $detail = [], ?array $salle = null): string
{
    $pris = $gestion ? [] : joursPris($salle['id']);
    $s = '<div class="calendriers">';
    for ($m = 0; $m < $mois; $m++) {
        $t = strtotime(date('Y-m-01') . " +$m month");
        $s .=
            '<table class="cal"><caption>' .
            ucfirst(MOIS[(int) date('n', $t)]) .
            ' ' .
            date('Y', $t) .
            '</caption><thead><tr>';
        foreach (JOURS as $j) {
            $s .= '<th scope="col"><abbr title="' . $j . '">' . mb_substr($j, 0, 2) . '</abbr></th>';
        }
        $deb = (int) date('N', $t) - 1;
        $nb = (int) date('t', $t);
        $s .= '</tr></thead><tbody><tr>' . str_repeat('<td></td>', $deb);
        for ($d = 1; $d <= $nb; $d++) {
            $j = date('Y-m-', $t) . sprintf('%02d', $d);
            $l = dateFr($j);
            $x = $detail[$j] ?? null;
            if ($gestion && $x) {
                $c =
                    '<td><a class="' .
                    h($x['etat']) .
                    '" href="' .
                    chemin("gestion/salle/$x[id]") .
                    "\" aria-label=\"$l, " .
                    h($x['nom']) .
                    "\">$d</a></td>";
            } elseif ($gestion || $j <= aujourdhui()) {
                $c = '<td' . ($j <= aujourdhui() ? ' class="passe"' : '') . "><span>$d</span></td>";
            } elseif (in_array($j, $pris, true)) {
                $c = "<td><span class=\"pris\"><span class=\"cache\">$l, pris</span><span aria-hidden=\"true\">$d</span></span></td>";
            } else {
                $c =
                    '<td><a href="' .
                    chemin("salles/$salle[slug]?jour=$j") .
                    '#demande"' .
                    ($j === $choisi ? ' class="choisi" aria-current="date"' : '') .
                    " aria-label=\"$l, libre\">$d</a></td>";
            }
            $s .= $c . (($deb + $d) % 7 === 0 && $d < $nb ? '</tr><tr>' : '');
        }
        // Six lignes par mois, pour des calendriers de même hauteur.
        $s .=
            str_repeat('<td></td>', (7 - (($deb + $nb) % 7)) % 7) .
            '</tr>' .
            str_repeat('<tr aria-hidden="true"><td><span>&nbsp;</span></td></tr>', 6 - (int) ceil(($deb + $nb) / 7)) .
            '</tbody></table>';
    }
    return $s . '</div>';
}

/** Toutes les salles, ou directement la salle s'il n'y en a qu'une. */
function louer(): never
{
    $l = salles();
    if (!$l) {
        introuvable();
    }
    if (count($l) === 1) {
        salle($l[0]['slug']);
    }
    $s = '<div class="large louables">';
    foreach ($l as $r) {
        $pris = joursPris($r['id']);
        $libres = [];
        for (
            $j = strtotime('next saturday'), $i = 0;
            $i < 26 && count($libres) < 4;
            $i++, $j = strtotime('+7 days', $j)
        ) {
            if (!in_array(date('Y-m-d', $j), $pris, true)) {
                $libres[] = date('Y-m-d', $j);
            }
        }
        $prix = array_column($r['tarifs'], 'prix');
        $s .=
            '<article>' .
            vue($r['image']) .
            '<div><h2><a href="' .
            chemin("salles/$r[slug]") .
            '">' .
            h($r['nom']) .
            '</a></h2><p>' .
            h(extrait($r['texte'], 200)) .
            '</p><dl class="mesures">' .
            ($r['places'] ? '<div><dt>Capacité</dt><dd>' . $r['places'] . ' personnes</dd></div>' : '') .
            ($prix
                ? '<div><dt>Location</dt><dd>' .
                    (min($prix) === max($prix) ? '' : 'de ' . min($prix) . ' à ') .
                    max($prix) .
                    ' €</dd></div>'
                : '') .
            '</dl><h3>Prochains samedis libres</h3><ul class="libres">';
        foreach ($libres as $x) {
            $s .=
                '<li><a href="' .
                chemin("salles/$r[slug]?jour=$x") .
                '#demande">' .
                h(dateFr($x, false, false)) .
                '</a></li>';
        }
        $s .=
            '</ul><p><a class="btn" href="' .
            chemin("salles/$r[slug]") .
            '">Voir le calendrier<span class="cache"> : ' .
            h($r['nom']) .
            '</span></a></p></div></article>';
    }
    page('Salles à louer', $s . '</div>', 'salles');
}

function salleActive(string $slug): array
{
    $r = ligne('SELECT * FROM salles WHERE slug=? AND active=1', [$slug]);
    return $r ? salleLue($r) : introuvable();
}

function salle(string $slug, array $e = []): never
{
    $r = salleActive($slug);
    $url = "salles/$r[slug]";
    $j = $_POST['jour'] ?? ($_GET['jour'] ?? '');
    $j = is_string($j) && jourValide($j) && $j > aujourdhui() ? $j : null;
    $s =
        '<div class="large salle"><div class="propos">' .
        texte($r['texte']) .
        ($r['places'] ? '<p><strong>' . $r['places'] . ' personnes au plus.</strong></p>' : '') .
        '</div><section aria-labelledby="tar"><h2 id="tar">Tarifs</h2><table class="tarifs"><tbody>';
    foreach ($r['tarifs'] as $t) {
        $s .= '<tr><th scope="row">' . h($t['nom']) . '</th><td>' . (int) $t['prix'] . ' €</td></tr>';
    }
    if ($r['vaisselle']) {
        $s .= '<tr><th scope="row">Vaisselle, en supplément</th><td>' . (int) $r['vaisselle'] . ' €</td></tr>';
    }
    foreach ($r['cautions'] as $c) {
        $s .= '<tr class="caution"><th scope="row">' . h($c['nom']) . '</th><td>' . (int) $c['prix'] . ' €</td></tr>';
    }
    $s .=
        '</tbody></table></section></div><section class="bande" aria-labelledby="dispo"><div class="large"><h2 id="dispo">Choisir un jour</h2><p class="legende"><span class="ex libre">12</span> libre <span class="ex pris">12</span> déjà pris</p>' .
        calendrier(6, $j, false, [], $r) .
        '</div></section>' .
        '<section class="large ecrire" id="demande"><div><h2>Faire une demande</h2><p>Une demande ne bloque pas la date. La salle est réservée une fois le contrat signé en mairie.</p></div><div>' .
        fautes($e);
    if (!$j) {
        $s .= '<p>Choisissez d\'abord un jour libre dans le calendrier.</p>';
    } else {
        $s .=
            '<form method="post" action="' .
            chemin($url) .
            '#demande">' .
            champJeton() .
            piege() .
            '<input type="hidden" name="jour" value="' .
            $j .
            '"><p class="rendez-vous"><strong>' .
            h(ucfirst(dateFr($j))) .
            '</strong><br>' .
            h($r['nom']) .
            '</p><fieldset><legend>Pour quel usage ?</legend>';
        foreach ($r['tarifs'] as $i => $t) {
            $s .=
                '<label class="choix"><input type="radio" name="tarif" value="' .
                $i .
                '" required' .
                (champ('tarif') === (string) $i ? ' checked' : '') .
                '> <span>' .
                h($t['nom']) .
                ', ' .
                (int) $t['prix'] .
                ' €</span></label>';
        }
        $s .=
            '</fieldset>' .
            ($r['vaisselle']
                ? '<label class="choix"><input type="checkbox" name="vaisselle" value="1"' .
                    (champ('vaisselle') ? ' checked' : '') .
                    '> <span>Avec la vaisselle, ' .
                    (int) $r['vaisselle'] .
                    ' € de plus</span></label>'
                : '') .
            saisie('nom', 'Votre nom, ou celui de l\'association', 'text', true, 'name') .
            saisie('courriel', 'Votre courriel', 'email', true, 'email') .
            saisie('telephone', 'Votre téléphone', 'tel', false, 'tel') .
            '<p><label for="message">Précisions <span class="facultatif">(facultatif)</span></label><textarea id="message" name="message" rows="3" maxlength="1000">' .
            h(champ('message', 1000)) .
            '</textarea></p>' .
            '<p class="note">Vos coordonnées ne servent qu\'à cette location.</p><p><button>Envoyer la demande</button></p></form>';
    }
    page(
        $r['nom'],
        $s . '</div></section>',
        'salles',
        count(salles()) > 1 ? '<a href="' . chemin('salles') . '">Salles à louer</a>' : '',
        $r['image'],
    );
}

function demanderSalle(string $slug): never
{
    $r = salleActive($slug);
    $e = controleFormulaire('salle');
    $t = ctype_digit(champ('tarif')) ? $r['tarifs'][(int) champ('tarif')] ?? null : null;
    $j = champ('jour');
    if (!$t) {
        $e[] = 'Choisissez un usage.';
    }
    if (!jourValide($j) || $j <= aujourdhui() || $j > plus(aujourdhui(), 550)) {
        $e[] = 'Choisissez un jour à venir.';
    } elseif (in_array($j, joursPris($r['id']), true)) {
        $e[] = 'Ce jour vient d\'être pris. Choisissez-en un autre.';
    }
    if ($e) {
        http_response_code(422);
        salle($slug, $e);
    }
    noterEssai('salle');
    noterEssai('salle', 'tous');
    $v = champ('vaisselle') === '1' && $r['vaisselle'];
    faire(
        "INSERT INTO reservations (salle_id, jour, etat, nom, courriel, telephone, tarif, montant, vaisselle, message, cree) VALUES (?,?,'demande',?,?,?,?,?,?,?,?)",
        [
            $r['id'],
            $j,
            champ('nom'),
            champ('courriel'),
            champ('telephone', 30),
            $t['nom'],
            (int) $t['prix'] + ($v ? (int) $r['vaisselle'] : 0),
            $v ? 1 : 0,
            champ('message', 1000),
            date('c'),
        ],
    );
    prevenir(
        'Nouvelle demande de salle',
        'Une demande vient d\'arriver pour : ' . $r['nom'] . ', ' . dateFr($j) . '.',
        'gestion/salle',
    );
    dire('Votre demande pour le ' . dateFr($j) . ' est transmise à la mairie, qui vous répondra.');
    aller("salles/$slug");
}
