<?php
declare(strict_types=1);
// Ce qui fait connaître le site et le tient propre : plan pour les moteurs de recherche, fil d'actualités, agenda pour le téléphone,
// recherche, compteur de visites sans traceur, adresse pour signaler une faille, effacement des vieilles demandes.

const GARDER_MESSAGES = 365; // jours après leur arrivée
const GARDER_DEMANDES = 730; // jours après la date de la salle ou du prêt, ou après la clôture d'un signalement

/** L'adresse complète du site, pour ce qui se lit hors du site : plan, fil, agenda, partage. */
function adressePublique(): string
{
    return adresseSite() ?: origine();
}
/** Pour écrire dans un fichier XML : un signe de commande collé dans un titre le rendrait illisible aux autres modules. */
function x(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
}

/** Pages écrites une fois par la communauté de communes, montrées dans chaque commune qui ne les a ni masquées ni remplacées par la sienne. */
function pagesCommunes(bool $toutes = false): array
{
    if (prefixe() === '' || !reglage('reseau')) {
        return [];
    }
    $l = surRacine(
        fn() => reglage('type') === 'reseau'
            ? lignes("SELECT * FROM pages WHERE rubrique='vie-pratique' ORDER BY ordre, titre")
            : [],
    );
    $l = array_map(fn($p) => ['commun' => 1, 'image' => null] + $p, $l);
    if ($toutes) {
        return $l;
    }
    $non = array_flip((array) reglage('communes_masquees', []));
    $miennes = array_flip(array_column(lignes('SELECT slug FROM pages WHERE brouillon=0'), 'slug'));
    return array_values(array_filter($l, fn($p) => !isset($non[$p['slug']]) && !isset($miennes[$p['slug']])));
}

/* ---------- Pour les moteurs de recherche et les autres modules ---------- */

function planDuSite(): never
{
    if (reglage('apercu') || reglage('maquette') || !enLigne() || ($b = adressePublique()) === '') {
        introuvable();
    }
    $l = ['', 'actualites', 'mairie', 'conseil', 'vie-pratique', 'mentions', 'accessibilite'];
    foreach (
        lignes(
            "SELECT id FROM articles WHERE type IN ('actu','evenement') AND " .
                VISIBLE .
                " AND (type='actu' OR jour>=:j) ORDER BY id DESC LIMIT 500",
            ['j' => aujourdhui()],
        )
        as $x
    ) {
        $l[] = "actualites/$x[id]";
    }
    foreach (lignes('SELECT rubrique, slug FROM pages WHERE brouillon=0 ORDER BY rubrique, ordre') as $p) {
        $l[] = "$p[rubrique]/$p[slug]";
    }
    foreach (pagesCommunes() as $p) {
        $l[] = "vie-pratique/$p[slug]";
    }
    if (valeur("SELECT 1 FROM pages WHERE rubrique='village' AND brouillon=0")) {
        $l[] = 'village';
    }
    if ($s = salles()) {
        $l[] = 'salles';
        foreach ($s as $x) {
            $l[] = "salles/$x[slug]";
        }
    }
    $l = [...$l, ...array_keys(pagesModules())];
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (array_unique($l) as $p) {
        echo '<url><loc>' . x("$b/$p") . '</loc></url>';
    }
    exit('</urlset>');
}

/** Les vingt dernières actualités, au format Atom : un panneau lumineux, une application ou le site de l'intercommunalité peuvent les relire. */
function filActus(): never
{
    if (reglage('apercu') || ($b = adressePublique()) === '') {
        introuvable();
    } // un aperçu de la vitrine ne se fait pas passer pour la mairie hors du site
    $l = lignes("SELECT * FROM articles WHERE type='actu' AND " . VISIBLE . ' ORDER BY cree DESC, id DESC LIMIT 20', [
        'j' => aujourdhui(),
    ]);
    header('Content-Type: application/atom+xml; charset=utf-8');
    header('Cache-Control: ' . (enLigne() ? 'public, max-age=900' : 'private, no-store'));
    echo '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="http://www.w3.org/2005/Atom"><id>' .
        x("$b/") .
        '</id><title>' .
        x(reglage('nom') . ', actualités') .
        '</title><updated>' .
        x(date('c', strtotime($l[0]['cree'] ?? reglage('cree', 'now')))) .
        '</updated>' .
        '<link rel="self" href="' .
        x("$b/actualites.xml") .
        '"/><link href="' .
        x("$b/actualites") .
        '"/><author><name>' .
        x('Mairie ' . de(reglage('nom'))) .
        '</name></author>';
    foreach ($l as $x) {
        echo '<entry><id>' .
            x("$b/actualites/$x[id]") .
            '</id><title>' .
            x($x['titre']) .
            '</title><updated>' .
            x(date('c', strtotime($x['cree']))) .
            '</updated><link href="' .
            x("$b/actualites/$x[id]") .
            '"/><summary>' .
            x(extrait($x['texte'], 300)) .
            '</summary></entry>';
    }
    exit('</feed>');
}

/** Les dates à venir, au format des agendas. $id : une seule date, pour le bouton de sa page. */
function agendaIcs(?int $id = null): never
{
    if (reglage('apercu')) {
        introuvable();
    }
    $hote = parse_url(adressePublique(), PHP_URL_HOST) ?: 'komunae';
    $b = adressePublique();
    $t = fn(string $s) => str_replace(
        ['\\', ';', ',', "\r\n", "\n", "\r"],
        ['\\\\', '\\;', '\\,', '\\n', '\\n', ''],
        $s,
    );
    $ligne = function (string $l): string {
        // une ligne d'agenda ne dépasse pas 75 octets : la suite commence par un espace
        $r = '';
        while (strlen($l) > 73) {
            $c = mb_strcut($l, 0, 73);
            if ($c === '') {
                $c = substr($l, 0, 73);
            }
            $r .= $c . "\r\n ";
            $l = substr($l, strlen($c));
        }
        return $r . $l . "\r\n";
    };
    $quand = fn(string $jour, ?string $heure) => $heure
        ? ':' . gmdate('Ymd\THis\Z', strtotime("$jour $heure"))
        : ';VALUE=DATE:' . str_replace('-', '', $jour);
    $l =
        $id !== null
            ? lignes("SELECT * FROM articles WHERE id=? AND type='evenement' AND publie=1 AND " . paru(), [$id])
            : lignes(
                "SELECT * FROM articles WHERE type='evenement' AND publie=1 AND " .
                    paru() .
                    ' AND jour>=? ORDER BY jour, heure LIMIT 200',
                [plus(aujourdhui(), -30)],
            );
    if ($id !== null && !$l) {
        introuvable();
    }
    $s =
        $ligne('BEGIN:VCALENDAR') .
        $ligne('VERSION:2.0') .
        $ligne('PRODID:-//' . NOM . '//FR') .
        $ligne('CALSCALE:GREGORIAN') .
        $ligne('X-WR-CALNAME:' . $t((string) reglage('nom')));
    foreach ($l as $e) {
        $s .=
            $ligne('BEGIN:VEVENT') .
            $ligne("UID:evenement-$e[id]@$hote") .
            $ligne('DTSTAMP:' . gmdate('Ymd\THis\Z', strtotime($e['cree']))) .
            $ligne('DTSTART' . $quand($e['jour'], $e['heure'])) .
            $ligne('SUMMARY:' . $t($e['titre'])) .
            ($e['lieu'] ? $ligne('LOCATION:' . $t($e['lieu'])) : '') .
            ($e['texte'] !== '' ? $ligne('DESCRIPTION:' . $t(extrait($e['texte'], 400))) : '') .
            ($b ? $ligne("URL:$b/actualites/$e[id]") : '') .
            $ligne('END:VEVENT');
    }
    if ($id === null) {
        foreach (lignes('SELECT * FROM seances WHERE reprise=0 AND jour>=? ORDER BY jour', [aujourdhui()]) as $e) {
            $s .=
                $ligne('BEGIN:VEVENT') .
                $ligne("UID:conseil-$e[id]@$hote") .
                $ligne('DTSTAMP:' . gmdate('Ymd\THis\Z')) .
                $ligne('DTSTART' . $quand($e['jour'], $e['heure'])) .
                $ligne('SUMMARY:Conseil municipal') .
                ($b ? $ligne("URL:$b/conseil") : '') .
                $ligne('END:VEVENT');
        }
    }
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: inline; filename="' . ($id !== null ? 'date' : 'agenda') . '.ics"');
    exit($s . $ligne('END:VCALENDAR'));
}

/** Où signaler une faille : l'équipe du logiciel si elle a donné son adresse, et la mairie, qui répond de son site. */
function securiteTxt(): never
{
    $c = [];
    if (FAILLES !== '') {
        $c[] = courrielValide(FAILLES) ? 'mailto:' . FAILLES : FAILLES;
    }
    if (courrielValide($m = (string) reglage('courriel', ''))) {
        $c[] = "mailto:$m";
    }
    if (!$c) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Aucune adresse n'est encore indiquée.\n");
    }
    header('Content-Type: text/plain; charset=utf-8');
    exit(
        implode('', array_map(fn($x) => "Contact: $x\n", $c)) .
            'Expires: ' .
            gmdate('Y-m-d\TH:i:s\Z', time() + 180 * 86400) .
            "\nPreferred-Languages: fr\n"
    );
}

/* ---------- Recherche dans tout le site ---------- */

function recherche(): never
{
    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
    $pli = fn(string $t) => ' ' . str_replace('-', ' ', substr(slug("$t z"), 0, -1)); // sans accents ni majuscules : « ecole » trouve « École ». Le « z » évite que slug() invente un mot pour un texte vide
    $mots = array_slice(
        array_values(array_unique(array_filter(explode(' ', trim($pli($q))), fn($m) => strlen($m) > 1))),
        0,
        6,
    );
    $va = function (?string ...$t) use ($mots, $pli): bool {
        if (!$mots) {
            return false;
        }
        $texte = $pli(implode(' ', $t));
        foreach ($mots as $m) {
            if (!str_contains($texte, $m)) {
                return false;
            }
        }
        return true;
    };
    $r = [];
    if ($mots) {
        if (
            $va(
                'mairie horaires ouverture adresse telephone contact courriel elus maire adjoints secretariat ecrire message',
            )
        ) {
            $r[] = [
                'mairie',
                'La mairie',
                'Horaires, adresse, téléphone, élus, et le formulaire pour écrire à la mairie.',
                'Mairie',
            ];
        }
        foreach (
            lignes(
                "SELECT * FROM articles WHERE type IN ('actu','evenement') AND " .
                    VISIBLE .
                    " AND (type='actu' OR jour>=:j) ORDER BY id DESC LIMIT 400",
                ['j' => aujourdhui()],
            )
            as $x
        ) {
            if ($va($x['titre'], $x['texte'], $x['lieu'])) {
                $r[] = [
                    "actualites/$x[id]",
                    $x['titre'],
                    $x['type'] === 'evenement'
                        ? ucfirst(dateFr($x['jour'])) . ($x['lieu'] ? ', ' . $x['lieu'] : '')
                        : extrait($x['texte'], 160),
                    $x['type'] === 'evenement' ? 'Agenda' : 'Actualité',
                ];
            }
        }
        foreach (
            [...lignes('SELECT * FROM pages WHERE brouillon=0 ORDER BY rubrique, ordre'), ...pagesCommunes()]
            as $p
        ) {
            if ($va($p['titre'], $p['texte'])) {
                $r[] = [
                    "$p[rubrique]/$p[slug]",
                    $p['titre'],
                    extrait(preg_replace('~ ?:? https?://\S+~', '', $p['texte']), 160),
                    $p['rubrique'] === 'village' ? 'Le village' : 'Vie pratique',
                ];
            }
        }
        foreach (salles() as $x) {
            if ($va($x['nom'], $x['texte'], 'salle louer location reserver')) {
                $r[] = ["salles/$x[slug]", $x['nom'], extrait($x['texte'], 160), 'Salle à louer'];
            }
        }
        $n = count(
            array_filter(
                lignes(
                    'SELECT d.objet FROM deliberations d JOIN seances s ON s.id=d.seance_id WHERE s.liste_publiee IS NOT NULL OR s.reprise=1',
                ),
                fn($d) => $va($d['objet']),
            ),
        );
        if ($n) {
            $r[] = [
                'conseil?q=' . rawurlencode($q),
                $n . ' délibération' . ($n > 1 ? 's' : '') . ' du conseil municipal',
                'Voir ' . ($n > 1 ? 'ces délibérations' : 'cette délibération') . ' dans le registre du conseil.',
                'Conseil municipal',
            ];
        }
        $r = [...$r, ...rechercheDesModules($va, $q)]; // ce que les modules allumés ont à proposer
    }
    $s =
        '<div class="large chercher"><form class="recherche" method="get" action="' .
        chemin('recherche') .
        '" role="search"><label for="q">Chercher dans tout le site</label><div><input id="q" name="q" type="search" value="' .
        h($q) .
        '" required maxlength="80"' .
        ($q === '' ? ' autofocus' : '') .
        '><button>Chercher</button></div></form>';
    if ($q !== '') {
        $s .=
            '<p role="status">' .
            ($r ? count($r) . ' résultat' . (count($r) > 1 ? 's' : '') : 'Rien trouvé') .
            ' pour « ' .
            h($q) .
            ' ».' .
            ($r
                ? ''
                : ' Essayez un seul mot, ou <a href="' .
                    chemin('mairie#ecrire') .
                    '">posez la question à la mairie</a>.') .
            '</p>';
        if ($r) {
            $s .= '<ol class="resultats">';
            foreach (array_slice($r, 0, 60) as [$u, $t, $x, $g]) {
                $s .=
                    '<li><p class="date">' .
                    h($g) .
                    '</p><h2><a href="' .
                    chemin($u) .
                    '">' .
                    h($t) .
                    '</a></h2>' .
                    ($x !== '' ? '<p>' . h($x) . '</p>' : '') .
                    '</li>';
            }
            $s .= '</ol>';
        }
    }
    header('X-Robots-Tag: noindex');
    page('Rechercher', $s . '</div>', 'recherche');
}

/* ---------- Compteur de visites, sans biscuit ni traceur ---------- */

/**
 * Compte les pages lues et, chaque jour, le nombre de visiteurs différents. Pour ne pas compter deux fois la même personne dans la journée,
 * on garde un condensé de son adresse, brouillé par un secret tiré au hasard chaque matin et effacé le lendemain : rien ne permet de reconnaître
 * quelqu'un, ni de le suivre d'un jour à l'autre. Les robots et les personnes connectées à l'espace mairie ne sont pas comptés.
 * La table « visites » ne garde que des totaux par jour : une ligne par page lue, « * » pour les visiteurs, et des compteurs
 * dont le nom commence par « @ » : d'où l'on vient (@source, @venu), sur quel écran (@ecran), ce qu'on cherche (@cherche).
 */
function compterVisite(): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (
        http_response_code() !== 200 ||
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ||
        reglage('apercu') ||
        isset($_SESSION['compte']) ||
        $ua === ''
    ) {
        return;
    }
    if (
        preg_match(
            '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|facebookexternalhit|feed/i',
            $ua,
        ) ||
        isset($_SERVER['HTTP_SEC_PURPOSE']) ||
        isset($_SERVER['HTTP_PURPOSE'])
    ) {
        return;
    }
    $j = aujourdhui();
    $sel = reglage('sel_visites');
    if (($sel[0] ?? '') !== $j) {
        // première visite du jour : nouveau secret, et le ménage
        regler('sel_visites', $sel = [$j, bin2hex(random_bytes(16))]);
        faire('DELETE FROM passants WHERE jour<>?', [$j]);
        faire('DELETE FROM visites WHERE jour<?', [plus($j, -400)]);
        menageDuJour();
    }
    $v = $GLOBALS['komunae_voie'] ?? ['']; // le détail seulement là où il n'y a rien de secret : l'adresse d'un suivi de signalement ou d'un abonnement ne se range pas ici
    $page =
        mb_substr(
            in_array($v[0], ['actualites', 'vie-pratique', 'village', 'salles'], true)
                ? implode('/', array_slice($v, 0, 2))
                : $v[0],
            0,
            80,
        ) ?:
        'accueil';
    $compter = fn(string $cle) => faire(
        'INSERT INTO visites VALUES (?,?,1) ON CONFLICT(jour, page) DO UPDATE SET n=n+1',
        [$j, $cle],
    );
    bd()->exec('BEGIN IMMEDIATE');
    $compter($page);
    $r = bd()->prepare('INSERT OR IGNORE INTO passants VALUES (?,?)');
    $r->execute([$j, substr(hash('sha256', $sel[1] . adresseVisiteur() . $ua), 0, 20)]);
    if ($r->rowCount()) {
        // la première page d'un visiteur ce jour-là dit d'où il arrive et sur quel écran : compté une fois, sans rien garder de lui
        $compter('*');
        [$genre, $hote] = sourceDeLaVisite((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $compter("@source:$genre");
        if ($hote !== '') {
            $compter("@venu:$hote");
        }
        $compter('@ecran:' . (preg_match('/Mobi|Android|iPhone|iPad|Tablet/i', $ua) ? 'mobile' : 'ordinateur'));
    }
    // ce que les habitants tapent dans la recherche du site : les mots, jamais qui les a tapés. Deux cents mots différents par jour au plus.
    $q = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', is_string($_GET['q'] ?? null) ? $_GET['q'] : '')));
    if (
        $v[0] === 'recherche' &&
        mb_strlen($q) <= 40 &&
        preg_match('/[\\p{L}\\p{N}]{2}/u', $q) &&
        valeur("SELECT count(*) FROM visites WHERE jour=? AND page LIKE '@cherche:%'", [$j]) < 200
    ) {
        $compter("@cherche:$q");
    }
    bd()->exec('COMMIT');
}

/**
 * D'où arrive un visiteur, d'après l'adresse de la page qui l'a envoyé : [genre, nom du site].
 * Genres : « moteur » de recherche, « reseau » social ou application, autre « site », ou « direct » quand rien ne le dit
 * (adresse tapée, favori, lien dans un courriel). Seul le nom du site est gardé, jamais l'adresse de la page.
 */
function sourceDeLaVisite(string $venuDe): array
{
    $hote = preg_replace('/^www\./', '', mb_strtolower((string) parse_url($venuDe, PHP_URL_HOST)));
    $ici = preg_replace(
        '/^www\./',
        '',
        mb_strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')),
    );
    if ($hote === '' || $hote === $ici || !preg_match('/^[a-z0-9]([a-z0-9.-]{1,58}[a-z0-9])?$/D', $hote)) {
        return ['direct', ''];
    }
    if (preg_match('/(^|\.)(google|bing|duckduckgo|qwant|ecosia|yahoo|startpage|lilo|brave|yandex)\./', $hote)) {
        return ['moteur', $hote];
    }
    if (
        preg_match(
            '/(^|\.)(facebook|fb|instagram|messenger|whatsapp|twitter|x|t|linkedin|lnkd|youtube|tiktok|mastodon|bsky|panneaupocket|intramuros|illiwap)\./',
            $hote,
        )
    ) {
        return ['reseau', $hote];
    }
    return ['site', $hote];
}
/** [visiteurs, pages lues] sur les $n derniers jours. */
function frequentation(int $n = 30): array
{
    $d = plus(aujourdhui(), 1 - $n);
    return [
        (int) valeur("SELECT coalesce(sum(n),0) FROM visites WHERE page='*' AND jour>=?", [$d]),
        (int) valeur("SELECT coalesce(sum(n),0) FROM visites WHERE page<>'*' AND page NOT LIKE '@%' AND jour>=?", [$d]),
    ];
}
/* ---------- Ne pas garder plus longtemps qu'il ne faut ---------- */

/** Efface ce qui est plus vieux que tant de jours, et rend combien de lignes sont parties. La requête attend une date. */
function effacerVieux(string $sql, int $jours): int
{
    $r = bd()->prepare($sql);
    $r->execute([date('Y-m-d', time() - $jours * 86400)]);
    return $r->rowCount();
}

/** Une fois par jour : les messages d'habitants et les demandes anciennes sont effacés. */
function menageDuJour(): void
{
    if (reglage('menage') === aujourdhui()) {
        return;
    }
    regler('menage', aujourdhui());
    try {
        copieDuJour();
    } catch (Throwable $e) {
        error_log((string) $e);
    } // la copie du jour, avant d'effacer quoi que ce soit
    $vieux = fn(int $jours) => date('Y-m-d', time() - $jours * 86400);
    $n = 0;
    foreach (
        [
            ['DELETE FROM messages WHERE substr(cree, 1, 10) < ?', GARDER_MESSAGES],
            ['DELETE FROM reservations WHERE jour < ?', GARDER_DEMANDES],
        ]
        as [$sql, $jours]
    ) {
        $r = bd()->prepare($sql);
        $r->execute([$vieux($jours)]);
        $n += $r->rowCount();
    }
    $n += menageDesModules(); // chaque module efface ce qu'il n'a plus à garder
    if ($n) {
        noter("Effacement automatique : $n message" . ($n > 1 ? 's ou demandes anciens' : ' ou demande ancien'), NOM);
    }
}
