<?php
declare(strict_types=1);
// Module « Collecte des déchets » : quel bac sortir, et quand. La mairie décrit chaque collecte une fois
// (« le bac jaune, un mardi sur deux »), le site en tire les prochaines dates, un rappel sur l'accueil
// et un calendrier à ajouter au téléphone. Tout est gardé dans un seul réglage, « dechets ».

/** Les couleurs de bac proposées : clé => nom. Chaque clé a sa couleur dans les feuilles de style (.bac-cle). */
const BACS = [
    'gris' => 'Gris',
    'jaune' => 'Jaune',
    'vert' => 'Vert',
    'marron' => 'Marron',
    'bleu' => 'Bleu',
    'rouge' => 'Rouge',
];

/** Les rythmes de collecte : clé => ce qu'elle veut dire, à lire après le jour (« le mardi, … »). */
const RYTHMES = [
    'toutes' => 'chaque semaine',
    'paires' => 'les semaines paires',
    'impaires' => 'les semaines impaires',
    '1' => 'le premier du mois',
    '2' => 'le deuxième du mois',
    '3' => 'le troisième du mois',
    '4' => 'le quatrième du mois',
    'dernier' => 'le dernier du mois',
];

/** Ce que devient une collecte qui tombe un jour férié. */
const FERIES_DECHETS = [
    'maintenue' => 'Elle a lieu quand même',
    'lendemain' => 'Elle est reportée au lendemain',
    'supprimee' => 'Elle n\'a pas lieu',
];

/** Ce que la mairie a décrit. */
function dechetsRegles(): array
{
    $r = (array) reglage('dechets', []) + ['flux' => [], 'feries' => 'maintenue', 'dates' => [], 'info' => ''];
    // rien n'est tenu pour sûr à la relecture : le réglage peut venir d'une sauvegarde restaurée
    $mot = fn(mixed $v) => is_scalar($v) ? (string) $v : '';
    $flux = [];
    foreach ((array) $r['flux'] as $f) {
        $f = array_map($mot, array_diff_key((array) $f, ['jours' => 0])) + [
            'jours' => array_values(array_intersect(range(1, 7), array_map('intval', (array) ($f['jours'] ?? [])))),
            'nom' => '',
            'couleur' => '',
            'rythme' => '',
            'note' => '',
        ];
        if ($f['nom'] !== '' && $f['jours']) {
            $flux[] = [
                'nom' => $f['nom'],
                'couleur' => isset(BACS[$f['couleur']]) ? $f['couleur'] : 'gris',
                'jours' => $f['jours'],
                'rythme' => isset(RYTHMES[$f['rythme']]) ? $f['rythme'] : 'toutes',
                'note' => $f['note'],
            ];
        }
    }
    $dates = [];
    foreach ((array) $r['dates'] as $d) {
        if (is_array($d) && jourValide($mot($d[0] ?? '')) && $mot($d[1] ?? '') !== '') {
            $dates[] = [$d[0], $mot($d[1])];
        }
    }
    return [
        'flux' => $flux,
        'feries' => isset(FERIES_DECHETS[$mot($r['feries'])]) ? $r['feries'] : 'maintenue',
        'dates' => $dates,
        'info' => $mot($r['info']),
    ];
}

/** Cette collecte passe-t-elle ce jour-là, d'après sa règle ? (sans regarder les jours fériés) */
function collecteCeJour(array $f, string $date): bool
{
    $t = strtotime($date);
    if (!in_array((int) date('N', $t), $f['jours'], true)) {
        return false;
    }
    $rang = (int) ceil((int) date('j', $t) / 7); // combientième de ce jour dans le mois
    return match ($f['rythme']) {
        'toutes' => true,
        'paires' => (int) date('W', $t) % 2 === 0,
        'impaires' => (int) date('W', $t) % 2 === 1,
        'dernier' => (int) date('j', $t) + 7 > (int) date('t', $t),
        default => $rang === (int) $f['rythme'],
    };
}

/** Les collectes des jours à venir : [date => [[nom, couleur, note], …]], aujourd'hui compris. */
function prochainesCollectes(int $jours = 28): array
{
    $r = dechetsRegles();
    $l = [];
    for ($i = -1; $i < $jours; $i++) {
        $date = plus(aujourdhui(), $i);
        foreach ($r['flux'] as $f) {
            if (!collecteCeJour($f, $date)) {
                continue;
            }
            $jour = $date;
            if (ferie($date)) {
                if ($r['feries'] === 'supprimee') {
                    continue;
                }
                if ($r['feries'] === 'lendemain') {
                    $jour = plus($date, 1);
                }
            }
            $l[$jour][] = [
                $f['nom'],
                $f['couleur'],
                $f['note'] . ($jour !== $date ? ' Reportée, la veille était fériée.' : ''),
            ];
        }
    }
    foreach ($r['dates'] as [$date, $nom]) {
        $l[$date][] = [$nom, 'gris', ''];
    }
    ksort($l);
    return array_filter($l, fn($d) => $d >= aujourdhui() && $d < plus(aujourdhui(), $jours), ARRAY_FILTER_USE_KEY);
}

/** La règle d'une collecte, en une phrase : « le mardi, les semaines paires ». */
function regleEnMots(array $f): string
{
    $j = array_map(fn($n) => JOURS[$n - 1], $f['jours']);
    return 'le ' .
        (count($j) > 1 ? implode(', ', array_slice($j, 0, -1)) . ' et le ' . end($j) : $j[0]) .
        ', ' .
        RYTHMES[$f['rythme']];
}

/** « aujourd'hui », « demain », ou « mardi 23 décembre ». */
function jourProche(string $date): string
{
    return $date === aujourdhui()
        ? 'aujourd\'hui'
        : ($date === plus(aujourdhui(), 1)
            ? 'demain'
            : dateFr($date, true, false));
}

/** La page des habitants. */
function dechets(): never
{
    $r = dechetsRegles();
    partager(
        'Collecte des déchets ' . a((string) reglage('nom')) . ' : les prochains passages et les jours de chaque bac.',
    );
    if (!$r['flux'] && !$r['dates']) {
        page(
            'Collecte des déchets',
            '<div class="large notice"><p>Le calendrier des collectes arrive bientôt.</p></div>',
            '',
            'Collecte des déchets',
        );
    }
    $s = '<div class="large dechets"><section aria-labelledby="proch"><h2 id="proch">Les prochains passages</h2>';
    $p = prochainesCollectes();
    if ($p) {
        $s .= '<ol class="passages">';
        foreach ($p as $date => $l) {
            $s .=
                '<li' .
                ($date === aujourdhui() ? ' class="ce-jour"' : '') .
                '><time datetime="' .
                $date .
                '">' .
                h(ucfirst(jourProche($date))) .
                '</time><ul>';
            foreach ($l as [$nom, $couleur, $note]) {
                $s .=
                    '<li><span class="bac bac-' .
                    $couleur .
                    '"></span><strong>' .
                    h($nom) .
                    '</strong>' .
                    (trim($note) !== '' ? ' <span class="note">' . h(trim($note)) . '</span>' : '') .
                    '</li>';
            }
            $s .= '</ul></li>';
        }
        $s .= '</ol>';
    } else {
        $s .= '<p>Aucun passage dans les quatre semaines qui viennent.</p>';
    }
    $s .=
        '<p><a class="btn creux" href="' .
        chemin('dechets.ics') .
        '">Ajouter les collectes à mon agenda</a></p></section><section aria-labelledby="regles"><h2 id="regles">Chaque collecte</h2><ul class="regles-d">';
    foreach ($r['flux'] as $f) {
        $s .=
            '<li><span class="bac bac-' .
            $f['couleur'] .
            '"></span><div><strong>' .
            h($f['nom']) .
            '</strong><br>' .
            h(ucfirst(regleEnMots($f))) .
            '.' .
            ($f['note'] !== '' ? '<br><span class="note">' . h($f['note']) . '</span>' : '') .
            '</div></li>';
    }
    $s .=
        '</ul>' .
        ($r['flux'] ? '<p class="note">Un jour férié : ' . mb_strtolower(FERIES_DECHETS[$r['feries']]) . '.</p>' : '') .
        ($r['info'] !== ''
            ? '<h2>Déchetterie et autres dépôts</h2><div class="texte">' . texte($r['info']) . '</div>'
            : '') .
        '</section></div>';
    page('Collecte des déchets', $s, '', 'Collecte des déchets');
}

/** Le calendrier des collectes, pour le téléphone : huit semaines de passages. */
function dechetsIcs(): never
{
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="collectes.ics"');
    $hote = preg_replace(
        '/[^a-z0-9.-]/',
        '',
        strtolower((string) parse_url(adressePublique() ?: 'http://localhost', PHP_URL_HOST)),
    );
    $s = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//KOMUNAE//Collectes//FR\r\nCALSCALE:GREGORIAN\r\n";
    foreach (prochainesCollectes(56) as $date => $l) {
        foreach ($l as $i => [$nom]) {
            $jour = str_replace('-', '', $date);
            $s .=
                "BEGIN:VEVENT\r\nUID:collecte-$jour-$i@$hote\r\nDTSTAMP:" .
                gmdate('Ymd\THis\Z') .
                "\r\nDTSTART;VALUE=DATE:$jour\r\nDTEND;VALUE=DATE:" .
                str_replace('-', '', plus($date, 1)) .
                "\r\nSUMMARY:" .
                addcslashes(preg_replace('/\s+/u', ' ', "Collecte : $nom"), '\\;,') .
                "\r\nEND:VEVENT\r\n";
        }
    }
    exit($s . "END:VCALENDAR\r\n");
}

/** Le rappel de l'accueil : la prochaine collecte, si elle a lieu dans la semaine. */
function blocDechets(): string
{
    if (!moduleActif('dechets')) {
        return '';
    }
    $p = prochainesCollectes(7);
    if (!$p) {
        return '';
    }
    $date = array_key_first($p);
    $bacs = '';
    foreach ($p[$date] as [$nom, $couleur]) {
        $bacs .= '<span><span class="bac bac-' . $couleur . '"></span>' . h($nom) . '</span>';
    }
    return '<aside class="large ligne-accueil collecte-une" aria-label="Prochaine collecte"><p><span class="date">Prochaine collecte, ' .
        h(jourProche($date)) .
        '</span><strong>' .
        $bacs .
        '</strong></p><a class="suite" href="' .
        chemin('dechets') .
        '">Tout le calendrier</a></aside>';
}

/** L'écran de la mairie. */
function gDechets(bool $post): never
{
    $e = [];
    $r = dechetsRegles();
    if ($post) {
        $r = [
            'flux' => [],
            'feries' => isset(FERIES_DECHETS[champ('feries')]) ? champ('feries') : 'maintenue',
            'dates' => [],
            'info' => champ('info', 2000),
        ];
        for ($i = 0; $i < 6; $i++) {
            $nom = champ("f{$i}_nom", 60);
            if ($nom === '') {
                continue;
            }
            $jours = array_values(array_filter(range(1, 7), fn($n) => champ("f{$i}_j$n") === '1'));
            if (!$jours) {
                $e[] = "« $nom » : cochez au moins un jour de passage.";
            }
            $r['flux'][] = [
                'nom' => $nom,
                'couleur' => isset(BACS[champ("f{$i}_couleur")]) ? champ("f{$i}_couleur") : 'gris',
                'jours' => $jours,
                'rythme' => isset(RYTHMES[champ("f{$i}_rythme")]) ? champ("f{$i}_rythme") : 'toutes',
                'note' => champ("f{$i}_note", 160),
            ];
        }
        foreach (preg_split('/\R/u', champ('dates', 1500)) as $ligne) {
            // « 14/03/2027 : Encombrants »
            if (
                preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})\s*:\s*(.{2,60})$~uD', trim($ligne), $m) &&
                checkdate((int) $m[2], (int) $m[1], (int) $m[3])
            ) {
                $r['dates'][] = [sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]), trim($m[4])];
            } elseif (trim($ligne) !== '') {
                $e[] =
                    'Dates à part, ligne « ' .
                    mb_substr(trim($ligne), 0, 40) .
                    ' » : écrivez la date, deux-points, puis ce qui est collecté.';
            }
        }
        if (!$e) {
            regler('dechets', $r);
            montrerBloc('dechets', champ('voir_dechets') === '1');
            dire('Le calendrier des collectes est enregistré.');
            aller('gestion/dechets');
        }
        http_response_code(422);
    }
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('dechets') .
        '">Voir la page des habitants</a></p><form method="post" action="' .
        chemin('gestion/dechets') .
        '">' .
        champJeton() .
        '<p class="chapo">Décrivez chaque collecte une fois : le site calcule les dates. Une ligne sans nom ne compte pas.</p><div class="collectes-g">';
    for ($i = 0; $i < 6; $i++) {
        $f = $r['flux'][$i] ?? [
            'nom' => '',
            'couleur' => ['gris', 'jaune', 'vert', 'marron', 'bleu', 'rouge'][$i],
            'jours' => [],
            'rythme' => 'toutes',
            'note' => '',
        ];
        $s .=
            '<fieldset class="collecte-g"><legend>Collecte ' .
            ($i + 1) .
            "</legend><p><label for=\"f{$i}_nom\">Ce qui est collecté</label><input id=\"f{$i}_nom\" name=\"f{$i}_nom\" maxlength=\"60\" value=\"" .
            h($f['nom']) .
            '"' .
            ($i ? '' : ' placeholder="Ordures ménagères"') .
            "></p><p><label for=\"f{$i}_couleur\">Couleur du bac</label><select id=\"f{$i}_couleur\" name=\"f{$i}_couleur\">";
        foreach (BACS as $k => $n) {
            $s .= "<option value=\"$k\"" . ($f['couleur'] === $k ? ' selected' : '') . ">$n</option>";
        }
        $s .= '</select></p><div class="jours-g" role="group" aria-label="Jours de passage">';
        foreach (JOURS as $n => $j) {
            $s .=
                '<label class="choix"><input type="checkbox" name="f' .
                $i .
                '_j' .
                ($n + 1) .
                '" value="1"' .
                (in_array($n + 1, $f['jours'], true) ? ' checked' : '') .
                '> ' .
                ucfirst(mb_substr($j, 0, 3)) .
                '</label>';
        }
        $s .= "</div><p><label for=\"f{$i}_rythme\">Rythme</label><select id=\"f{$i}_rythme\" name=\"f{$i}_rythme\">";
        foreach (RYTHMES as $k => $n) {
            $s .=
                "<option value=\"$k\"" .
                ((string) $f['rythme'] === (string) $k ? ' selected' : '') .
                '>' .
                ucfirst($n) .
                '</option>';
        }
        $s .=
            "</select></p><p><label for=\"f{$i}_note\">Une consigne (facultatif)</label><input id=\"f{$i}_note\" name=\"f{$i}_note\" maxlength=\"160\" value=\"" .
            h($f['note']) .
            '"' .
            ($i ? '' : ' placeholder="À sortir la veille au soir"') .
            '></p></fieldset>';
    }
    $s .=
        '</div><div class="deux-colonnes"><div><h2>Un jour férié</h2><p class="note">Quand une collecte tombe un jour férié :</p>';
    foreach (FERIES_DECHETS as $k => $n) {
        $s .=
            "<label class=\"choix\"><input type=\"radio\" name=\"feries\" value=\"$k\"" .
            ($r['feries'] === $k ? ' checked' : '') .
            "> $n</label>";
    }
    $s .=
        '</div><div><h2>Dates à part</h2><p><label for="dates">Encombrants, sapins, collecte exceptionnelle : une date par ligne</label><textarea id="dates" name="dates" rows="4" placeholder="14/03/2027 : Encombrants">' .
        h(
            $post
                ? champ('dates', 1500)
                : implode("\n", array_map(fn($d) => date('d/m/Y', strtotime($d[0])) . ' : ' . $d[1], $r['dates'])),
        ) .
        '</textarea></p></div><div><h2>Déchetterie et autres dépôts</h2><p><label for="info">Adresse, horaires, ce qu\'elle accepte</label><textarea id="info" name="info" rows="4" maxlength="2000">' .
        h($r['info']) .
        '</textarea></p></div><div><h2>Sur l\'accueil</h2><label class="choix"><input type="checkbox" name="voir_dechets" value="1"' .
        (in_array('dechets', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Rappeler la prochaine collecte sur l\'accueil</strong><small>Une ligne, la semaine qui précède le passage.</small></span></label></div></div><p class="valider"><button>Enregistrer</button></p></form>';
    g('Collecte des déchets', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Collecte des déchets',
    'resume' =>
        'Quel bac sortir, et quand : vous décrivez chaque collecte une fois, le site calcule les dates, tient compte des jours fériés et propose un calendrier pour le téléphone.',
    'pictogramme' => 'M9 2h6v2H9z|M3 5h18v2.5H3z|*M5 9h14l-1.5 13h-11zM9 11.5h1.8v8H9zM13.2 11.5H15v8h-1.8z',
    'pages' => [
        'dechets' => ['Collecte des déchets', pageSeule('dechets')],
        'dechets.ics' => [null, pageSeule('dechetsIcs')],
    ],
    'gestion' => fn(?int $id, string $suite, bool $post) => gDechets($post),
    'blocs' => ['dechets' => ['Prochaine collecte des déchets', 'blocDechets']],
    'recherche' => fn(callable $va, string $q) => $va(
        'dechets poubelles ordures collecte ramassage tri bac dechetterie encombrants verre',
    )
        ? [['dechets', 'Collecte des déchets', 'Les prochains passages et les jours de chaque bac.', 'Vie pratique']]
        : [],
];
