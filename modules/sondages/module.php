<?php
declare(strict_types=1);
// Module « Consultations » : une question, quelques réponses, une réponse par foyer. Ce n'est pas un vote.

/** Combien de réponses une même connexion peut donner à une consultation : celles d'un foyer, pas davantage. */
const REPONSES_PAR_FOYER = 4;

/** Le compte des réponses, dans l'ordre des choix. */
function sondageCompte(array $s): array
{
    $n = count(json_decode($s['choix'], true) ?: []);
    // les totaux sont tenus à part de ce qui sert à ne compter chaque foyer qu'une fois : rien ne relie une réponse à qui l'a donnée
    $r = array_pad(array_map('intval', json_decode((string) $s['resultat'], true) ?: []), $n, 0);
    // une réponse notée avant cette séparation porte encore son choix : elle compte aussi
    foreach (
        lignes('SELECT choix, count(*) n FROM votes WHERE sondage_id=? AND choix>=0 GROUP BY choix', [$s['id']])
        as $v
    ) {
        if (isset($r[$v['choix']])) {
            $r[$v['choix']] += (int) $v['n'];
        }
    }
    return $r;
}

/** Une consultation terminée ne garde que ses totaux : ce qui servait à ne compter chaque foyer qu'une fois est effacé. */
function cloreSondage(array $s): void
{
    faire('UPDATE sondages SET ouvert=0, resultat=? WHERE id=?', [json_encode(sondageCompte($s)), $s['id']]);
    faire('DELETE FROM votes WHERE sondage_id=?', [$s['id']]);
}

function fermerSondages(): void
{
    foreach (lignes('SELECT * FROM sondages WHERE ouvert=1 AND fin<?', [aujourdhui()]) as $s) {
        cloreSondage($s);
    }
}

function barresSondage(array $s): string
{
    $choix = json_decode($s['choix'], true) ?: [];
    $c = sondageCompte($s);
    $total = max(1, array_sum($c));
    $h = '<ul class="resultats-s">';
    foreach ($choix as $i => $t) {
        $h .=
            '<li><span>' .
            h($t) .
            '</span><b>' .
            $c[$i] .
            '</b><svg viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect class="fond-s" width="100" height="6" rx="1"/><rect width="' .
            round(($c[$i] / $total) * 100, 1) .
            '" height="6" rx="1"/></svg></li>';
    }
    return $h . '</ul><p class="note">' . array_sum($c) . ' réponse' . (array_sum($c) > 1 ? 's' : '') . '.</p>';
}

function consultation(?string $q, bool $post): never
{
    fermerSondages();
    if ($q === null) {
        if ($post) {
            erreur(405, 'Action impossible');
        }
        $l = lignes('SELECT * FROM sondages ORDER BY ouvert DESC, fin DESC LIMIT 40');
        $s = '<div class="large"><ul class="fiches">';
        foreach ($l as $x) {
            $s .=
                '<li><p class="date">' .
                ($x['ouvert']
                    ? 'Ouverte jusqu\'au ' . h(dateFr($x['fin'], false))
                    : 'Terminée le ' . h(dateFr($x['fin'], false))) .
                '</p><h2><a href="' .
                chemin("consultation/$x[id]") .
                '">' .
                h($x['question']) .
                '</a></h2><p>' .
                ($x['ouvert'] ? 'Donner mon avis' : 'Voir le résultat') .
                '</p></li>';
        }
        page(
            'Consultations',
            $l ? $s . '</ul></div>' : '<div class="large notice"><p>Aucune consultation pour le moment.</p></div>',
            '',
            'Consultations',
        );
    }
    if (!ctype_digit($q) || !($s = ligne('SELECT * FROM sondages WHERE id=?', [(int) $q]))) {
        introuvable();
    }
    $choix = json_decode($s['choix'], true) ?: [];
    // l'empreinte sert seulement à ne compter chaque foyer qu'une fois. Sa première moitié vient de la connexion seule,
    // la seconde de la connexion et de l'appareil : deux personnes d'un même foyer peuvent répondre, pas une seule cent fois
    $foyer = substr(hash('sha256', $s['sel'] . adresseVisiteur()), 0, 12);
    $moi = $foyer . substr(hash('sha256', $s['sel'] . adresseVisiteur() . ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 12);
    $deja = (bool) valeur('SELECT 1 FROM votes WHERE sondage_id=? AND empreinte=?', [$s['id'], $moi]);
    if ($post) {
        verifierJeton();
        $c = ctype_digit(champ('choix')) ? (int) champ('choix') : -1;
        if (!$s['ouvert']) {
            dire('Cette consultation est terminée.');
        } elseif ($deja) {
            dire('Votre réponse est déjà comptée : une seule par foyer.');
        } elseif (!isset($choix[$c])) {
            dire('Choisissez une réponse.');
        } elseif (
            tropDEssais('sondage', 30, 3600) ||
            valeur('SELECT count(*) FROM votes WHERE sondage_id=? AND substr(empreinte, 1, 12)=?', [
                $s['id'],
                $foyer,
            ]) >= REPONSES_PAR_FOYER
        ) {
            dire('Plusieurs réponses sont déjà venues de votre connexion : le maximum est atteint.');
        } else {
            noterEssai('sondage');
            bd()->exec('BEGIN IMMEDIATE'); // l'empreinte et le total avancent ensemble, ou pas du tout
            faire('INSERT OR IGNORE INTO votes VALUES (?,?,-1)', [$s['id'], $moi]); // l'empreinte seule, sans le choix
            if ((int) valeur('SELECT changes()') === 1) {
                $total = array_pad(
                    array_map(
                        'intval',
                        json_decode((string) valeur('SELECT resultat FROM sondages WHERE id=?', [$s['id']]), true) ?:
                        [],
                    ),
                    count($choix),
                    0,
                );
                $total[$c]++;
                faire('UPDATE sondages SET resultat=? WHERE id=?', [json_encode($total), $s['id']]);
            }
            bd()->exec('COMMIT');
            dire('Merci, votre réponse est comptée.');
        }
        aller("consultation/$s[id]");
    }
    $h = '<div class="large corps"><div class="propos">' . texte($s['texte']);
    if ($s['ouvert'] && !$deja) {
        $h .=
            '<form method="post" action="' .
            chemin("consultation/$s[id]") .
            '" class="avis">' .
            champJeton() .
            '<fieldset><legend class="cache">' .
            h($s['question']) .
            '</legend>';
        foreach ($choix as $i => $t) {
            $h .=
                '<label class="choix"><input type="radio" name="choix" value="' .
                $i .
                '" required> ' .
                h($t) .
                '</label>';
        }
        $h .=
            '</fieldset><p><button>Donner mon avis</button></p><p class="note">Une réponse par foyer, jusqu\'au ' .
            h(dateFr($s['fin'], false)) .
            '. Votre avis est anonyme. Cette consultation éclaire la mairie : ce n\'est pas un vote.</p></form>';
    } elseif ($s['ouvert']) {
        $h .=
            '<p><strong>Votre réponse est comptée.</strong> ' .
            ($s['direct'] ? '' : 'Le résultat sera affiché ici après le ' . h(dateFr($s['fin'], false)) . '.') .
            '</p>';
    }
    if (!$s['ouvert'] || ($s['direct'] && $deja)) {
        $h .= '<h2>' . ($s['ouvert'] ? 'Où en est-on ?' : 'Résultat') . '</h2>' . barresSondage($s);
    }
    page($s['question'], $h . '</div></div>', '', '<a href="' . chemin('consultation') . '">Consultations</a>');
}

function gSondages(?int $id, bool $post): never
{
    fermerSondages();
    $e = [];
    if ($post && $id !== null && ($x = ligne('SELECT * FROM sondages WHERE id=?', [$id]))) {
        if (champ('faire') === 'clore' && $x['ouvert']) {
            cloreSondage($x);
            noter("Consultation close : $x[question]");
            dire('La consultation est close. Son résultat est en ligne.');
        }
        if (champ('faire') === 'supprimer') {
            faire('DELETE FROM sondages WHERE id=?', [$id]);
            noter("Consultation supprimée : $x[question]");
            dire('Consultation supprimée.');
        }
        aller('gestion/sondages');
    }
    if ($post && $id === null) {
        $choix = array_values(
            array_filter(
                array_map(fn($l) => mb_substr(trim($l), 0, 140), preg_split('/\R/u', champ('choix', 2000))),
                fn($l) => $l !== '',
            ),
        );
        if (champ('question', 200) === '') {
            $e[] = 'Écrivez la question.';
        }
        if (count($choix) < 2 || count($choix) > 8) {
            $e[] = 'Proposez de deux à huit réponses, une par ligne.';
        }
        if (
            !jourValide(champ('fin', 10)) ||
            champ('fin', 10) < aujourdhui() ||
            champ('fin', 10) > plus(aujourdhui(), 366)
        ) {
            $e[] = 'Indiquez le dernier jour pour répondre.';
        }
        if (!$e) {
            faire('INSERT INTO sondages (question, texte, choix, fin, direct, sel, cree) VALUES (?,?,?,?,?,?,?)', [
                champ('question', 200),
                champ('texte', 4000),
                json_encode($choix, JSON_UNESCAPED_UNICODE),
                champ('fin', 10),
                (int) (champ('direct') === '1'),
                bin2hex(random_bytes(16)),
                date('c'),
            ]);
            noter('Consultation ouverte : ' . champ('question', 200));
            dire(
                'La consultation est ouverte. Annoncez-la par une actualité : les habitants la trouveront aussi sur l\'accueil.',
            );
            aller('gestion/sondages');
        }
        http_response_code(422);
    }
    $s = '<p><a href="' . chemin('consultation') . '">Voir la page des habitants</a></p>';
    foreach (lignes('SELECT * FROM sondages ORDER BY ouvert DESC, id DESC') as $x) {
        $s .=
            '<h2>' .
            h($x['question']) .
            '</h2><p class="note">' .
            ($x['ouvert']
                ? 'Ouverte jusqu\'au ' .
                    h(dateFr($x['fin'], false)) .
                    ($x['direct'] ? ', résultat visible au fil des réponses' : ', résultat affiché à la clôture')
                : 'Terminée le ' . h(dateFr($x['fin'], false))) .
            '. <a href="' .
            chemin("consultation/$x[id]") .
            '">Voir sur le site</a></p>' .
            barresSondage($x) .
            '<p class="actions">' .
            ($x['ouvert'] ? bouton("gestion/sondages/$x[id]", 'clore', 'Clore maintenant', 'second') : '') .
            bouton("gestion/sondages/$x[id]", 'supprimer', 'Supprimer', 'danger') .
            '</p>';
    }
    $s .=
        '<h2>Ouvrir une consultation</h2>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/sondages') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="question">La question</label><input id="question" name="question" maxlength="200" required value="' .
        h(champ('question', 200)) .
        '" placeholder="Faut-il éteindre l\'éclairage public de minuit à cinq heures ?"></p>' .
        '<p><label for="texte">De quoi s\'agit-il ? <span class="facultatif">(facultatif)</span></label><textarea id="texte" name="texte" rows="4" maxlength="4000">' .
        h(champ('texte', 4000)) .
        '</textarea></p>' .
        '<p><label for="choix">Les réponses possibles, une par ligne</label><textarea id="choix" name="choix" rows="4" required placeholder="Oui&#10;Non&#10;Sans avis">' .
        h(champ('choix', 2000)) .
        '</textarea></p>' .
        '<p><label for="fin">Dernier jour pour répondre</label><input id="fin" name="fin" type="date" required value="' .
        h(champ('fin', 10) ?: plus(aujourdhui(), 21)) .
        '"></p>' .
        '<label class="choix"><input type="checkbox" name="direct" value="1"' .
        (champ('direct') === '1' ? ' checked' : '') .
        '> Montrer où en sont les réponses à ceux qui ont déjà répondu</label>' .
        '<p class="note">Une réponse par foyer, sans compte ni courriel. C\'est une consultation, pas un vote : quelqu\'un de décidé peut répondre plusieurs fois depuis plusieurs appareils.</p><p><button>Ouvrir la consultation</button></p></form>';
    g('Consultations', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

/** Une consultation ouverte se voit dès l'accueil. */
function consultationSurLAccueil(): string
{
    $c = ligne('SELECT id, question, fin FROM sondages WHERE ouvert=1 AND fin>=? ORDER BY id DESC LIMIT 1', [
        aujourdhui(),
    ]);
    return $c
        ? '<aside class="large avis-une" aria-label="Consultation en cours"><p><span class="date">Consultation, jusqu\'au ' .
                h(dateFr($c['fin'], false)) .
                '</span><strong>' .
                h($c['question']) .
                '</strong></p><a class="btn" href="' .
                chemin("consultation/$c[id]") .
                '">Donner mon avis</a></aside>'
        : '';
}

return [
    'nom' => 'Consultations',
    'resume' =>
        'Une question, quelques réponses possibles, et les habitants donnent leur avis en un geste. Le résultat s\'affiche à la clôture.',
    'pictogramme' => '*M2 3h20v14H9.5L4.5 21.5V17H2zM6 7h8v1.8H6zM6 11h12v1.8H6z',
    'pages' => [
        'consultation' => ['Consultations', fn(array $suite, bool $post) => consultation($suite[0] ?? null, $post)],
    ],
    'gestion' => fn(?int $id, string $suite, bool $post) => gSondages($id, $post),
    'emplacements' => ['accueil' => 'consultationSurLAccueil'],
];
