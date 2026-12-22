<?php
declare(strict_types=1);
// Reprise de l'ancien site de la commune : le logiciel le parcourt, en retient les pages et les photos, et la mairie choisit ce qu'elle garde.
// Tout se fait par petites étapes, pour tenir dans le temps que laisse un hébergement partagé.

const REPRISE_PAGES = 150; // pages lues au plus
const REPRISE_LOT = 4; // pages lues par étape
const REPRISE_PHOTOS = 6; // photos gardées par page
const REPRISE_DESTINS = [
    'vie-pratique' => 'Vie pratique',
    'village' => 'Le village',
    'conseil' => 'Conseil : une séance',
];

/* ---------- Aller chercher une adresse sans se laisser promener ---------- */

/** Pour l'épreuve seulement, et seulement sur le serveur d'essai de PHP : l'ancien site d'essai tourne sur le poste. Une variable oubliée chez un hébergeur ne lève aucune garde. */
function repriseEssai(): bool
{
    return PHP_SAPI === 'cli-server' && (bool) getenv('KOMUNAE_REPRISE_LOCALE');
}
/**
 * L'adresse chiffrée d'un serveur, seulement s'il est sur Internet. Un serveur du réseau interne de l'hébergeur est refusé :
 * sans cela, cette page servirait à lire ce que seul le serveur peut atteindre.
 */
function reprisePublic(string $hote): ?string
{
    return hotePublic($hote, repriseEssai());
}
/** Une adresse est acceptable si elle est en http ou https, sans mot de passe, sur le port habituel, et mène sur Internet. Rend l'adresse chiffrée du serveur. */
function repriseAdmise(string $url): ?string
{
    $p = parse_url($url);
    if (
        !$p ||
        !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) ||
        empty($p['host']) ||
        isset($p['user']) ||
        isset($p['pass'])
    ) {
        return null;
    }
    if (isset($p['port']) && !in_array($p['port'], [80, 443], true) && !repriseEssai()) {
        return null;
    }
    return reprisePublic($p['host']);
}
/** Lit plusieurs adresses à la fois. Pour chacune : [code, type, corps, redirection]. Aucune redirection n'est suivie d'office. */
function repriseLire(array $urls, int $poids = 3_000_000, int $delai = 15): array
{
    $m = curl_multi_init();
    $c = $r = $recu = $ips = [];
    foreach ($urls as $k => $u) {
        $ip = repriseAdmise($u);
        if (!$ip) {
            $r[$k] = [0, '', '', null];
            continue;
        }
        $recu[$k] = '';
        $ips[$k] = $ip;
        $p = parse_url($u);
        $port = $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80);
        $c[$k] = curl_init($u);
        curl_setopt_array($c[$k], [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $delai,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$p[host]:$port:$ip"],
            CURLOPT_CONNECT_TO => ["::$ip:$port"],
            CURLOPT_PROXY => '', // le serveur vérifié est celui qu'on appelle, même si le nom change de cible entre-temps
            CURLOPT_USERAGENT => 'Komunae/' . VERSION . ' (reprise du site par la mairie)',
            CURLOPT_ENCODING => '',
            CURLOPT_MAXFILESIZE => $poids,
            CURLOPT_HEADER => false,
            CURLOPT_WRITEFUNCTION => function ($x, string $d) use (&$recu, $k, $poids) {
                $recu[$k] .= $d;
                return strlen($recu[$k]) > $poids ? 0 : strlen($d);
            },
        ]); // le poids une fois décompressé : une page de quelques Mo ne se déplie pas en Go
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($c[$k], CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        curl_multi_add_handle($m, $c[$k]);
    }
    do {
        $e = curl_multi_exec($m, $n);
        if ($n) {
            curl_multi_select($m, 0.5);
        }
    } while ($n && $e === CURLM_OK);
    foreach ($c as $k => $x) {
        $loc = curl_getinfo($x, CURLINFO_REDIRECT_URL) ?: null;
        $bon = curl_getinfo($x, CURLINFO_PRIMARY_IP) === $ips[$k] && strlen($recu[$k]) <= $poids; // répondu par un autre serveur que celui vérifié, ou trop lourd : on jette
        $r[$k] = $bon
            ? [
                (int) curl_getinfo($x, CURLINFO_RESPONSE_CODE),
                strtolower((string) curl_getinfo($x, CURLINFO_CONTENT_TYPE)),
                $recu[$k],
                $loc,
            ]
            : [0, '', '', null];
        curl_multi_remove_handle($m, $x);
    }
    return $r;
}

/* ---------- Adresses ---------- */

/** L'adresse complète d'un lien trouvé dans une page. */
function repriseAbsolue(string $href, string $base): ?string
{
    $href = trim($href);
    if ($href === '' || preg_match('~^(#|mailto:|tel:|javascript:|data:|fax:|sms:)~i', $href)) {
        return null;
    }
    $b = parse_url($base);
    if (empty($b['host'])) {
        return null;
    }
    $racine = strtolower($b['scheme']) . '://' . strtolower($b['host']) . (isset($b['port']) ? ":$b[port]" : '');
    if (preg_match('~^https?://~i', $href)) {
        $u = $href;
    } elseif (str_starts_with($href, '//')) {
        $u = strtolower($b['scheme']) . ':' . $href;
    } elseif ($href[0] === '/') {
        $u = $racine . $href;
    } elseif ($href[0] === '?') {
        $u = $racine . ($b['path'] ?? '/') . $href;
    } else {
        $u = $racine . preg_replace('~[^/]*$~', '', $b['path'] ?? '/') . $href;
    }
    $p = parse_url(preg_replace('/#.*$/s', '', $u));
    if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) {
        return null;
    }
    $s = [];
    foreach (explode('/', $p['path'] ?? '/') as $x) {
        if ($x === '..') {
            if (count($s) > 1) {
                array_pop($s);
            }
        } elseif ($x !== '.') {
            $s[] = $x;
        }
    }
    $chemin = '/' . ltrim(implode('/', $s), '/');
    return str_replace(
        ' ',
        '%20',
        strtolower($p['scheme']) .
            '://' .
            strtolower($p['host']) .
            (isset($p['port']) ? ":$p[port]" : '') .
            $chemin .
            (isset($p['query']) ? '?' . $p['query'] : ''),
    );
}
function repriseHote(string $url): string
{
    $p = parse_url($url);
    return preg_replace('/^www\./', '', strtolower($p['host'] ?? '')) . (isset($p['port']) ? ":$p[port]" : '');
}
/** Une page à lire : du même site, et qui n'est ni un fichier, ni une porte de connexion, ni un piège à robots. */
function repriseALire(string $url, string $site): bool
{
    if (repriseHote($url) !== $site || strlen($url) > 300) {
        return false;
    }
    $c = strtolower((string) parse_url($url, PHP_URL_PATH));
    if (
        preg_match(
            '~\.(jpe?g|png|gif|webp|svg|ico|pdf|docx?|xlsx?|pptx?|od[tsp]|zip|rar|mp[34]|avi|mov|css|js|json|xml|rss|txt|ics|exe)$~',
            $c,
        )
    ) {
        return false;
    }
    return !preg_match(
        '~(wp-admin|wp-login|wp-json|/feed|/tag/|/author/|/login|/connexion|/admin|/panier|/cart|replytocom=|share=|action=|print=|format=pdf|/page/\d{2,})~',
        strtolower($url),
    );
}

/* ---------- Lire une page ---------- */

/** D'une page : son titre, ses blocs de texte, ses images et ses liens. */
function repriseAnalyser(string $html, string $url): array
{
    if (substr_count($html, '<') > 60000) {
        return ['titre' => '', 'blocs' => [], 'images' => [], 'liens' => []];
    } // une page aussi touffue n'est pas une page de mairie
    if (
        preg_match('~<meta[^>]{0,300}charset=["\']?\s*([a-z0-9_-]+)~i', substr($html, 0, 4096), $m) &&
        !preg_match('/^utf-?8$/i', $m[1]) &&
        in_array(strtoupper($m[1]), array_map('strtoupper', mb_list_encodings()), true)
    ) {
        $html = mb_convert_encoding($html, 'UTF-8', $m[1]);
    } elseif (!mb_check_encoding($html, 'UTF-8')) {
        $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
    }
    $html = preg_replace('~<meta[^>]{0,300}charset[^>]{0,300}>~i', '', $html) ?? $html; // le texte est maintenant en UTF-8 : l'ancienne annonce de codage tromperait la lecture
    $d = new DOMDocument();
    @$d->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $x = new DOMXPath($d);
    $propre = fn(string $t) => trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $t)));
    $liens = [];
    foreach ($x->query('//a[@href]') as $a) {
        if ($u = repriseAbsolue($a->getAttribute('href'), $url)) {
            $liens[$u] = 1;
        }
    }
    $titre =
        $propre((string) $x->evaluate('string(//h1[1])')) ?:
        $propre(preg_split('/ [-|\x{2013}\x{2014}:] /u', (string) $x->evaluate('string(//title[1])'))[0] ?? '');
    foreach (
        iterator_to_array(
            $x->query(
                '//script|//style|//noscript|//iframe|//svg|//form|//nav|//header|//footer|//aside|//select|//button|//comment()',
            ),
        )
        as $n
    ) {
        $n->parentNode?->removeChild($n);
    }
    $total = max(1, mb_strlen((string) $x->evaluate('string(//body)')));
    foreach (iterator_to_array($x->query('//*[@id or @class]')) as $n) {
        // menus et pieds de page désignés par leur nom. Jamais un bloc qui porte la moitié du texte : ce serait la page elle-même
        if (
            !$n->parentNode ||
            in_array($n->tagName, ['html', 'body', 'main', 'article'], true) ||
            mb_strlen($n->textContent) > $total * 0.5
        ) {
            continue;
        }
        foreach (preg_split('/\s+/', trim($n->getAttribute('id') . ' ' . $n->getAttribute('class'))) as $c) {
            if (
                preg_match(
                    '/^(menu|nav|navbar|navigation|sidebar|footer|header|breadcrumbs?|fil-?ariane|cookies?|widget|share|social|pagination|pagenavigation|comments?|skip|search)([-_]|$)|[-_](menu|nav|sidebar|footer|header)$/i',
                    $c,
                )
            ) {
                $n->parentNode->removeChild($n);
                break;
            }
        }
    }
    $racine = $x->query('//body')->item(0); // le contenu, quand l'ancien site le désigne ; sinon toute la page, que le tri des répétitions nettoiera
    foreach (
        [
            '//main',
            '//*[@role="main"]',
            '//article',
            '//*[@id="content" or @id="contenu" or @id="main" or @id="principal"]',
        ]
        as $q
    ) {
        $l = $x->query($q);
        if (
            $l->length === 1 &&
            (mb_strlen($propre($l->item(0)->textContent)) >= 150 || $x->query('.//img', $l->item(0))->length)
        ) {
            $racine = $l->item(0);
            break;
        }
    }
    $images = [];
    foreach (
        $racine ? $x->query('.//img[@src]|.//*[@data-src]|.//*[@data-lazy-src]|.//*[@data-original]', $racine) : []
        as $i
    ) {
        // les diaporamas rangent souvent leurs photos dans un attribut à part
        $u = repriseAbsolue(
            $i->getAttribute('data-src') ?:
            $i->getAttribute('data-lazy-src') ?:
            $i->getAttribute('data-original') ?:
            $i->getAttribute('src'),
            $url,
        );
        $l = (int) $i->getAttribute('width');
        $hh = (int) $i->getAttribute('height');
        if (
            !$u ||
            ($l && $l < 200) ||
            ($hh && $hh < 120) ||
            preg_match(
                '~(logo|icon|picto|sprite|pixel|spacer|banni|banner|bouton|button|facebook|twitter|rss|gif($|\?))~i',
                $u,
            )
        ) {
            continue;
        }
        $images[$u] = mb_substr($propre($i->getAttribute('alt') ?: $i->getAttribute('data-alt')), 0, 120);
    }
    $blocs = [];
    $enLigne = function (DOMNode $n) use (&$enLigne, $url, $propre): string {
        // le texte d'un bloc, liens gardés quand ils mènent ailleurs ou vers un document
        if ($n instanceof DOMText) {
            return $n->nodeValue;
        }
        if (!($n instanceof DOMElement)) {
            return '';
        }
        if ($n->tagName === 'br') {
            return "\n";
        }
        if ($n->tagName === 'img') {
            return '';
        }
        $t = '';
        foreach ($n->childNodes as $c) {
            $t .= $enLigne($c);
        }
        if (
            $n->tagName === 'a' &&
            ($u = repriseAbsolue($n->getAttribute('href'), $url)) &&
            $propre($t) !== '' &&
            (repriseHote($u) !== repriseHote($url) || preg_match('~\.(pdf|docx?|xlsx?|od[ts])($|\?)~i', $u)) &&
            !str_contains($t, '://')
        ) {
            return $propre($t) . ' : ' . $u . ' ';
        }
        return $t;
    };
    $blocsDedans =
        './/p|.//li|.//h1|.//h2|.//h3|.//h4|.//h5|.//h6|.//div|.//table|.//tr|.//td|.//th|.//ul|.//ol|.//dl|.//dt|.//dd|.//blockquote|.//section|.//article|.//address|.//pre|.//figcaption';
    $estBloc = fn(DOMNode $n) => $n instanceof DOMElement &&
        preg_match(
            '/^(p|li|h[1-6]|div|table|tbody|thead|tr|td|th|ul|ol|dl|dt|dd|blockquote|section|article|main|address|pre|figure|figcaption|center)$/',
            $n->tagName,
        );
    $marcher = function (DOMElement $n) use (&$marcher, &$blocs, $enLigne, $propre, $estBloc, $blocsDedans, $x): void {
        if ($x->query($blocsDedans, $n)->length) {
            // un conteneur : ses blocs un à un, et le texte libre entre eux
            $libre = '';
            $vider = function () use (&$libre, &$blocs, $propre) {
                foreach (preg_split('/\n\s*\n/', $libre) as $t) {
                    if (($t = $propre($t)) !== '') {
                        $blocs[] = ['p', mb_substr($t, 0, 4000)];
                    }
                }
                $libre = '';
            };
            foreach ($n->childNodes as $c) {
                if ($c instanceof DOMElement && ($estBloc($c) || $x->query($blocsDedans, $c)->length)) {
                    $vider();
                    $marcher($c);
                } else {
                    $libre .= $enLigne($c);
                }
            }
            $vider();
            return;
        }
        $genre = preg_match('/^h[1-6]$/', $n->tagName) ? 'h' : ($n->tagName === 'li' ? 'l' : 'p');
        foreach ($genre === 'p' ? preg_split('/\n\s*\n/', $enLigne($n)) : [$enLigne($n)] as $t) {
            if (($t = $propre($t)) !== '') {
                $blocs[] = [$genre, mb_substr($t, 0, 4000)];
            }
        }
    };
    if ($racine) {
        $marcher($racine);
    }
    return [
        'titre' => mb_substr($titre, 0, 120),
        'blocs' => array_slice($blocs, 0, 400),
        'images' => array_slice($images, 0, 40, true),
        'liens' => array_slice(array_keys($liens), 0, 600),
    ];
}

/** Une étape de lecture : quelques pages, et leurs liens mis en attente. */
function repriseAvancer(): void
{
    $site = (string) reglage('reprise_site', '');
    $l = lignes("SELECT * FROM reprise WHERE etat='attente' ORDER BY niveau, id LIMIT " . REPRISE_LOT);
    foreach ($l as $p) {
        faire("UPDATE reprise SET etat='echec' WHERE id=?", [$p['id']]);
    } // si une page fait tomber l'étape, elle ne sera pas relue sans fin
    $r = repriseLire(array_column($l, 'url', 'id'));
    foreach ($l as $p) {
        [$code, $type, $corps, $vers] = $r[$p['id']];
        if (
            $code >= 300 &&
            $code < 400 &&
            $vers &&
            ($u = repriseAbsolue($vers, $p['url'])) &&
            repriseALire($u, $site) &&
            (int) valeur('SELECT count(*) FROM reprise') < REPRISE_PAGES
        ) {
            // une redirection à l'intérieur du site se suit, à la main
            faire('INSERT OR IGNORE INTO reprise (url, niveau) VALUES (?,?)', [$u, $p['niveau']]);
            faire("UPDATE reprise SET etat='echec' WHERE id=?", [$p['id']]);
            continue;
        }
        if ($code !== 200 || !str_contains($type, 'html') || $corps === '') {
            faire("UPDATE reprise SET etat='echec' WHERE id=?", [$p['id']]);
            continue;
        }
        $a = repriseAnalyser($corps, $p['url']);
        faire("UPDATE reprise SET etat='lue', titre=?, blocs=?, images=? WHERE id=?", [
            $a['titre'],
            json_encode($a['blocs'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            json_encode($a['images'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            $p['id'],
        ]);
        if ($p['niveau'] < 3) {
            foreach ($a['liens'] as $u) {
                if ((int) valeur('SELECT count(*) FROM reprise') >= REPRISE_PAGES) {
                    break;
                }
                if (repriseALire($u, $site)) {
                    faire('INSERT OR IGNORE INTO reprise (url, niveau) VALUES (?,?)', [$u, $p['niveau'] + 1]);
                }
            }
        }
    }
}

/**
 * Les pages lues, débarrassées de ce qui se répète de page en page (menu, bandeau, pied de page) : un bloc ou une image présents
 * dans une bonne part des pages appartiennent à l'habillage de l'ancien site, pas à son contenu.
 */
function reprisePages(string $etats = "'lue'"): array
{
    $toutes = lignes("SELECT * FROM reprise WHERE etat NOT IN ('attente','echec') ORDER BY id");
    $n = count($toutes);
    $vus = [];
    foreach ($toutes as &$p) {
        $p['blocs'] = json_decode($p['blocs'], true) ?: [];
        $p['images'] = json_decode($p['images'], true) ?: [];
        foreach (
            array_unique([
                ...array_map(fn($b) => 't' . md5($b[1]), $p['blocs']),
                ...array_map(fn($u) => 'i' . md5($u), array_keys($p['images'])),
            ])
            as $k
        ) {
            $vus[$k] = ($vus[$k] ?? 0) + 1;
        }
    }
    unset($p);
    $seuil = max(3, (int) ceil($n * 0.4));
    $r = [];
    $deja = [];
    foreach ($toutes as $p) {
        $avant = null;
        $p['blocs'] = array_values(
            array_filter($p['blocs'], function ($b) use ($vus, $seuil, &$avant) {
                $garde =
                    $vus['t' . md5($b[1])] < $seuil &&
                    $b[1] !== $avant &&
                    !preg_match(
                        '/^(clics|affichages|vues|hits|cat[eé]gorie|publi[eé] le|publication|cr[eé]ation|mis à jour|mise à jour|[eé]crit par|d[eé]tails|imprimer|e-?mail|partager|lire la suite|retour|pr[eé]c[eé]dent|suivant)\s*:?\s*[\w\s\/.,:-]{0,40}$/iu',
                        $b[1],
                    ); // ce que l'ancien logiciel ajoutait de lui-même
                $avant = $b[1];
                return $garde;
            }),
        );
        $p['images'] = array_filter($p['images'], fn($u) => $vus['i' . md5($u)] < $seuil, ARRAY_FILTER_USE_KEY);
        $s = '';
        $liste = false;
        foreach ($p['blocs'] as $i => [$g, $t]) {
            if ($g === 'h' && $i === 0 && mb_strtolower($t) === mb_strtolower($p['titre'])) {
                continue;
            }
            $s .=
                ($s === '' ? '' : ($g === 'l' && $liste ? "\n" : "\n\n")) .
                ($g === 'h' ? '## ' : ($g === 'l' ? '- ' : '')) .
                $t;
            $liste = $g === 'l';
        }
        $p['texte'] = mb_substr($s, 0, 40000);
        $p['seance'] = repriseDate($p['titre'] . "\n" . mb_substr($p['texte'], 0, 400));
        $p['delibs'] = [];
        foreach ($p['blocs'] as [, $t]) {
            if (preg_match('/^(?:N°|n°|No\.?)\s*([\w.\/-]{2,24})\s*[:\x{2013}-]\s*(.{4,500})$/u', $t, $m)) {
                $p['delibs'][] = [$m[1], $m[2]];
            }
        }
        preg_match_all('~https?://[^\s)\]]+\.pdf\b~i', $p['texte'], $m);
        $p['docs'] = array_values(
            array_unique(array_filter($m[0], fn($u) => repriseHote($u) === (string) reglage('reprise_site', ''))),
        );
        $p['conseil'] =
            $p['seance'] &&
            ($p['delibs'] ||
                ($p['docs'] &&
                    preg_match(
                        '~d[eé]lib|proc[eè]s|compte[- ]rendu|conseil|s[eé]ance~iu',
                        $p['titre'] . ' ' . mb_substr($p['texte'], 0, 300),
                    )));
        if ($p['titre'] === '') {
            $p['titre'] = mb_substr(strtok($s, "\n") ?: 'Page sans titre', 0, 80);
        }
        $cle = md5($p['texte']);
        if ((mb_strlen($p['texte']) < 80 && !$p['images']) || isset($deja[$cle])) {
            continue;
        } // page vide une fois l'habillage retiré, ou copie d'une autre
        $deja[$cle] = 1;
        $r[] = $p;
    }
    return $etats === '*' ? $r : array_values(array_filter($r, fn($p) => str_contains($etats, "'$p[etat]'")));
}

/** Le jour dont parle une page, écrit 2026/07/20, 20/07/2026 ou 20 juillet 2026. Sert à reconnaître une séance du conseil. */
function repriseDate(string $t): ?string
{
    $mois = [
        'janvier' => 1,
        'fevrier' => 2,
        'mars' => 3,
        'avril' => 4,
        'mai' => 5,
        'juin' => 6,
        'juillet' => 7,
        'aout' => 8,
        'septembre' => 9,
        'octobre' => 10,
        'novembre' => 11,
        'decembre' => 12,
    ];
    $t = strtr(mb_strtolower($t), ['é' => 'e', 'û' => 'u', 'è' => 'e']);
    if (preg_match('~\b((?:19|20)\d\d)[/.-](\d{1,2})[/.-](\d{1,2})\b~', $t, $m)) {
        [$a, $mm, $j] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('~\b(\d{1,2})[/.-](\d{1,2})[/.-]((?:19|20)\d\d)\b~', $t, $m)) {
        [$a, $mm, $j] = [(int) $m[3], (int) $m[2], (int) $m[1]];
    } elseif (preg_match('~\b(\d{1,2})(?:er)? (' . implode('|', array_keys($mois)) . ') ((?:19|20)\d\d)\b~', $t, $m)) {
        [$a, $mm, $j] = [(int) $m[3], $mois[$m[2]], (int) $m[1]];
    } else {
        return null;
    }
    return checkdate($mm, $j, $a) && $a <= (int) date('Y') + 1 ? sprintf('%04d-%02d-%02d', $a, $mm, $j) : null;
}
/** Télécharge un PDF de l'ancien site et le range avec les documents du nouveau. Rend son nom. */
function reprisePdf(string $url): ?string
{
    [$code, , $corps] = repriseLire([$url], 25_000_000, 25)[0];
    if ($code !== 200 || !str_starts_with($corps, '%PDF-')) {
        return null;
    }
    $t = tempnam(sys_get_temp_dir(), 'rep');
    file_put_contents($t, $corps);
    $nom = rangerPdf($t);
    @unlink($t);
    return $nom;
}
/** Les documents PDF d'une page reprise sont copiés ici, et leurs liens mènent à la copie : ils ne disparaîtront pas avec l'ancien site. Rend [texte, nombre]. */
function repriseDocuments(string $texte, array $docs): array
{
    $n = 0;
    foreach (array_slice($docs, 0, 8) as $u) {
        if (!str_contains($texte, $u) || !($nom = reprisePdf($u))) {
            continue;
        }
        $titre = 'Document à télécharger';
        $texte = implode(
            "\n",
            array_map(function (string $l) use ($u, $nom, &$titre): string {
                if (
                    !str_contains($l, $u) ||
                    !preg_match('~^(\s*[-•]\s+|## )?(.*?)(?: ?: ?)?' . preg_quote($u, '~') . '(.*)$~u', $l, $m)
                ) {
                    return $l;
                }
                if (($t = trim(str_replace(['[', ']'], '', $m[2]))) !== '') {
                    $titre = $t;
                }
                return $m[1] . "[$titre](document/$nom)" . $m[3];
            }, explode("\n", $texte)),
        );
        faire('INSERT OR IGNORE INTO documents (nom, titre, cree) VALUES (?,?,?)', [
            $nom,
            mb_substr($titre, 0, 120),
            date('c'),
        ]);
        $n++;
    }
    return [$texte, $n];
}
/** Une page de délibérations devient une séance du conseil : ses délibérations, et ses PDF comme actes. Rend le nombre de documents repris. */
function repriseSeance(array $p): int
{
    $id =
        (int) (valeur('SELECT id FROM seances WHERE jour=?', [$p['seance']]) ?:
        faire('INSERT INTO seances (jour, reprise) VALUES (?,1)', [$p['seance']]));
    foreach ($p['delibs'] as [$num, $objet]) {
        if (!valeur('SELECT 1 FROM deliberations WHERE seance_id=? AND numero=?', [$id, $num])) {
            faire('INSERT INTO deliberations (seance_id, numero, objet) VALUES (?,?,?)', [
                $id,
                $num,
                mb_strtoupper(mb_substr($objet, 0, 1)) . mb_substr($objet, 1, 499),
            ]);
        }
    }
    $n = 0;
    foreach (array_slice($p['docs'], 0, 3) as $u) {
        if ($nom = reprisePdf($u)) {
            faire('INSERT INTO actes (seance_id, titre, fichier, taille) VALUES (?,?,?,?)', [
                $id,
                'Délibérations',
                $nom,
                (int) filesize(donnees() . "/fichiers/$nom"),
            ]);
            $n++;
        }
    }
    return $n;
}
/** Reprend une page choisie : son texte, ses photos assez grandes pour servir, ses documents PDF. Rend [photos, documents]. */
function repriseImporter(array $p, string $rubrique): array
{
    $photos = [];
    foreach (array_slice($p['images'], 0, REPRISE_PHOTOS * 2, true) as $u => $alt) {
        // une à la fois : douze photos en mémoire dépasseraient ce que laisse un hébergement partagé
        if (count($photos) >= REPRISE_PHOTOS) {
            break;
        }
        [$code, $type, $corps] = repriseLire([$u], 8_000_000, 20)[0];
        if ($code !== 200 || !str_starts_with($type, 'image/') || strlen($corps) < 12_000) {
            continue;
        }
        $t = tempnam(sys_get_temp_dir(), 'rep');
        file_put_contents($t, $corps);
        $d = @getimagesize($t);
        if ($d && $d[0] >= 400 && $d[1] >= 250 && $d[0] * $d[1] <= 16_000_000 && ($nom = rangerImage($t))) {
            garderPhoto($nom, $alt ?: $p['titre'], 'ancien site de la commune');
            $photos[] = $nom;
        }
        @unlink($t);
    }
    $sl = $b = slug($p['titre']);
    $communes = array_column(pagesCommunes(true), 'slug'); // une page reprise ne prend pas la place d'une page de la communauté de communes sans que la mairie l'ait voulu
    for ($i = 2; valeur('SELECT 1 FROM pages WHERE slug=?', [$sl]) || in_array($sl, $communes, true); $i++) {
        $sl = "$b-$i";
    }
    [$texte, $docs] = repriseDocuments($p['texte'], $p['docs']);
    faire('INSERT INTO pages (slug, rubrique, titre, texte, image, ordre) VALUES (?,?,?,?,?,?)', [
        $sl,
        $rubrique,
        $p['titre'],
        $texte,
        $photos[0] ?? null,
        10 + (int) valeur('SELECT coalesce(max(ordre), 0) FROM pages WHERE rubrique=?', [$rubrique]),
    ]);
    return [count($photos), $docs];
}

/* ---------- L'écran de la mairie ---------- */

function gReprise(bool $post): never
{
    $faire = champ('faire');
    $compte = fn(string $etat) => (int) valeur('SELECT count(*) FROM reprise WHERE etat=?', [$etat]);
    if ($post) {
        set_time_limit(90);
        if ($faire === 'lancer') {
            $u = champ('adresse', 300);
            if ($u !== '' && !preg_match('~^https?://~i', $u)) {
                $u = 'http://' . $u;
            }
            $u = repriseAbsolue($u, $u) ?? '';
            if ($u === '' || !repriseAdmise($u)) {
                dire(
                    'Cette adresse ne mène à aucun site. Recopiez celle qui s\'affiche en haut de votre navigateur quand vous ouvrez l\'ancien site.',
                );
                aller('gestion/reprise');
            }
            faire('DELETE FROM reprise');
            regler('reprise_site', repriseHote($u));
            regler('reprise_bilan', [0, 0, 0, 0]);
            faire('INSERT INTO reprise (url) VALUES (?)', [$u]);
            noter('Reprise de l\'ancien site commencée : ' . repriseHote($u));
            repriseAvancer();
        } elseif ($faire === 'avancer') {
            repriseAvancer();
        } elseif ($faire === 'arreter') {
            faire("UPDATE reprise SET etat='echec' WHERE etat='attente'");
            faire("UPDATE reprise SET etat='lue' WHERE etat LIKE 'choisie-%'");
        } elseif ($faire === 'vider') {
            faire('DELETE FROM reprise');
            dire('La liste est effacée. Les pages déjà reprises restent dans « Pages ».');
            aller('gestion/pages');
        } elseif ($faire === 'choisir') {
            $garder = is_array($_POST['garder'] ?? null) ? $_POST['garder'] : [];
            $n = 0;
            foreach (reprisePages() as $p) {
                if (!isset($garder[$p['id']])) {
                    continue;
                }
                $r =
                    is_string($_POST['ou'][$p['id']] ?? null) && isset(REPRISE_DESTINS[$_POST['ou'][$p['id']]])
                        ? $_POST['ou'][$p['id']]
                        : 'vie-pratique';
                if ($r === 'conseil' && !$p['seance']) {
                    $r = 'vie-pratique';
                } // sans date reconnue, ce n'est pas une séance
                $t = is_string($_POST['titre'][$p['id']] ?? null)
                    ? mb_substr(trim(str_replace("\0", '', mb_scrub($_POST['titre'][$p['id']]))), 0, 120)
                    : '';
                faire('UPDATE reprise SET etat=?, titre=? WHERE id=?', [
                    "choisie-$r",
                    $t !== '' ? $t : $p['titre'],
                    $p['id'],
                ]);
                $n++;
            }
            if (!$n) {
                dire('Cochez au moins une page à reprendre.');
            }
        } elseif ($faire === 'importer') {
            $bilan = (array) reglage('reprise_bilan', []) + [0, 0, 0, 0]; // pages, photos, documents, séances
            $lot = array_slice(reprisePages("'choisie-vie-pratique','choisie-village','choisie-conseil'"), 0, 2);
            if (!$lot) {
                faire("UPDATE reprise SET etat='lue' WHERE etat LIKE 'choisie-%'");
            } // plus rien à reprendre parmi les pages choisies : on ne tourne pas en rond
            foreach ($lot as $p) {
                faire("UPDATE reprise SET etat='importee' WHERE id=?", [$p['id']]); // marquée d'abord : si elle fait tomber l'étape, elle ne sera pas retentée sans fin
                if ($p['etat'] === 'choisie-conseil') {
                    $bilan[3]++;
                    regler('reprise_bilan', $bilan);
                    $bilan[2] += repriseSeance($p);
                } else {
                    $bilan[0]++;
                    regler('reprise_bilan', $bilan);
                    [$ph, $dc] = repriseImporter($p, substr($p['etat'], 8));
                    $bilan[1] += $ph;
                    $bilan[2] += $dc;
                }
            }
            regler('reprise_bilan', $bilan);
            if (!valeur("SELECT 1 FROM reprise WHERE etat LIKE 'choisie-%'")) {
                noter(
                    "Reprise de l'ancien site : $bilan[0] pages, $bilan[1] photos, $bilan[2] documents, $bilan[3] séances du conseil",
                );
            }
        }
        aller('gestion/reprise');
    }
    if (!class_exists('DOMDocument')) {
        g(
            'Reprendre l\'ancien site',
            '<p>Cet hébergement ne sait pas lire une page internet : il lui manque l\'extension « dom » de PHP. Demandez à votre hébergeur de l\'activer, ou recopiez les textes de l\'ancien site à la main dans « Pages ».</p>',
            'pages',
        );
    }
    $suite = fn(string $faire, string $bouton, string $plus = '') => '<form method="post" action="' .
        chemin('gestion/reprise') .
        '" data-suite>' .
        champJeton() .
        '<p class="actions"><button name="faire" value="' .
        $faire .
        '">' .
        $bouton .
        '</button>' .
        $plus .
        '</p></form>';
    $site = (string) reglage('reprise_site', '');

    if (!valeur('SELECT 1 FROM reprise')) {
        g(
            'Reprendre l\'ancien site',
            '<p class="chapo">Si la commune avait déjà un site, le logiciel peut le lire et en reprendre les pages et les photos. Vous choisissez ensuite ce que vous gardez : rien n\'est mis en ligne sans vous.</p>' .
                '<form method="post" action="' .
                chemin('gestion/reprise') .
                '" class="etroit">' .
                champJeton() .
                '<p><label for="adresse">Adresse de l\'ancien site</label><input id="adresse" name="adresse" required maxlength="300" placeholder="www.mairie-exemple.fr" inputmode="url" autocomplete="off"><small>Celle qui s\'affiche en haut de votre navigateur quand vous l\'ouvrez.</small></p><p><button name="faire" value="lancer">Lire l\'ancien site</button></p></form>' .
                '<p class="note">La lecture prend une à deux minutes et s\'arrête à ' .
                REPRISE_PAGES .
                ' pages. Ne reprenez que ce qui appartient à la commune : pour une photo prise par quelqu\'un d\'autre, il faut son accord.</p>',
            'pages',
        );
    }

    if ($n = $compte('attente')) {
        g(
            'Lecture de l\'ancien site',
            '<p class="chapo" role="status">' .
                h($site) .
                ' : ' .
                $compte('lue') .
                ' page' .
                ($compte('lue') > 1 ? 's' : '') .
                ' lue' .
                ($compte('lue') > 1 ? 's' : '') .
                ', ' .
                $n .
                ' en attente.</p>' .
                $suite(
                    'avancer',
                    'Continuer la lecture',
                    '<button name="faire" value="arreter" class="second">Arrêter là et voir ce qui est trouvé</button>',
                ) .
                '<p class="note">La page avance toute seule. Vous pouvez la laisser ouverte.</p>',
            'pages',
        );
    }

    if ($n = (int) valeur("SELECT count(*) FROM reprise WHERE etat LIKE 'choisie-%'")) {
        g(
            'Reprise en cours',
            '<p class="chapo" role="status">Encore ' .
                $n .
                ' page' .
                ($n > 1 ? 's' : '') .
                ' à reprendre, avec ' .
                ($n > 1 ? 'leurs' : 'ses') .
                ' photos.</p>' .
                $suite(
                    'importer',
                    'Continuer',
                    '<button name="faire" value="arreter" class="second">Arrêter la reprise</button>',
                ) .
                '<p class="note">La page avance toute seule. Vous pouvez la laisser ouverte.</p>',
            'pages',
        );
    }

    $l = reprisePages();
    $bilan = (array) reglage('reprise_bilan', []) + [0, 0, 0, 0];
    $fait = $bilan[0] + $bilan[3];
    $s = '';
    if ($fait) {
        $pl = fn(int $n, string $un, string $des) => $n . ' ' . ($n > 1 ? $des : $un);
        $s .=
            '<p class="succes" role="status">Repris : ' .
            implode(
                ', ',
                array_filter([
                    $bilan[0] ? $pl($bilan[0], 'page', 'pages') : '',
                    $bilan[1] ? $pl($bilan[1], 'photo', 'photos') : '',
                    $bilan[2] ? $pl($bilan[2], 'document', 'documents') : '',
                    $bilan[3] ? $pl($bilan[3], 'séance du conseil', 'séances du conseil') : '',
                ]),
            ) .
            '. <a href="' .
            chemin('gestion/pages') .
            '">Relisez les pages dans « Pages »</a>' .
            ($bilan[3] ? ' et les séances dans « Conseil »' : '') .
            ' : l\'ancien texte a pu vieillir.</p>' .
            '<p class="note">Les documents PDF de l\'ancien site ont été copiés ici, ils ne disparaîtront pas avec lui. Les autres fichiers (tableaux, traitements de texte) pointent encore vers l\'ancien site.</p>';
    }
    if (!$l) {
        g(
            'Reprendre l\'ancien site',
            $s .
                ($fait
                    ? ''
                    : '<p>Aucune page n\'a pu être lue sur ' .
                        h($site) .
                        '. Le site est peut-être fermé aux robots, ou fait d\'images. Vous pouvez recopier ses textes à la main dans « Pages ».</p>') .
                '<form method="post" action="' .
                chemin('gestion/reprise') .
                '">' .
                champJeton() .
                '<p><button name="faire" value="vider" class="second">' .
                ($fait ? 'Terminer' : 'Recommencer avec une autre adresse') .
                '</button></p></form>',
            'pages',
        );
    }

    $s .=
        '<p class="chapo">' .
        count($l) .
        ' page' .
        (count($l) > 1 ? 's' : '') .
        ' trouvée' .
        (count($l) > 1 ? 's' : '') .
        ' sur ' .
        h($site) .
        '. Cochez celles à reprendre, et dites où les ranger. Vous pourrez tout corriger ensuite.</p><form method="post" action="' .
        chemin('gestion/reprise') .
        '">' .
        champJeton() .
        '<table class="liste"><thead><tr><th scope="col">Reprendre</th><th scope="col">Page</th><th scope="col">Où la ranger</th></tr></thead><tbody>';
    foreach ($l as $p) {
        $i = (int) $p['id'];
        $doute =
            preg_match(
                '~accueil|bienvenue|contact|mentions|plan du site|horaires|connexion|actualit|news|agenda|recherche|d[eé]lib[eé]ration|proc[eè]s-verbal|compte[- ]rendu|^\d{4}[/ -]\d\d~iu',
                $p['titre'],
            ) || parse_url($p['url'], PHP_URL_PATH) === '/'; // déjà couvert par le nouveau site, ou vite périmé
        if ($p['conseil']) {
            $doute = false;
        }
        $ou = $p['conseil']
            ? 'conseil'
            : (preg_match(
                '~histoire|patrimoine|[eé]glise|lavoir|ch[aâ]teau|monument|tourisme|village|pr[eé]sentation|galerie|photos|randonn~iu',
                $p['titre'],
            )
                ? 'village'
                : 'vie-pratique');
        $s .=
            '<tr><td><input type="checkbox" id="g' .
            $i .
            '" name="garder[' .
            $i .
            ']" value="1"' .
            ($doute ? '' : ' checked') .
            '><label class="cache" for="g' .
            $i .
            '">Reprendre ' .
            h($p['titre']) .
            '</label></td><td><input name="titre[' .
            $i .
            ']" value="' .
            h($p['titre']) .
            '" maxlength="120" aria-label="Titre de la page"><p class="note">' .
            h(extrait($p['texte'], 180)) .
            '</p><p class="note">' .
            ($p['images']
                ? count($p['images']) .
                    ' image' .
                    (count($p['images']) > 1 ? 's' : '') .
                    ' repérée' .
                    (count($p['images']) > 1 ? 's' : '') .
                    '. '
                : '') .
            '' .
            ($p['docs'] ? count($p['docs']) . ' document' . (count($p['docs']) > 1 ? 's' : '') . ' PDF. ' : '') .
            ($p['delibs'] ? count($p['delibs']) . ' délibération' . (count($p['delibs']) > 1 ? 's' : '') . '. ' : '') .
            '<a href="' .
            h($p['url']) .
            '" rel="noreferrer">Voir la page d\'origine</a></p></td><td><select name="ou[' .
            $i .
            ']" aria-label="Où ranger ' .
            h($p['titre']) .
            '">';
        foreach (REPRISE_DESTINS as $k => $t) {
            if ($k !== 'conseil' || $p['seance']) {
                $s .=
                    '<option value="' .
                    $k .
                    '"' .
                    ($k === $ou ? ' selected' : '') .
                    '>' .
                    ($k === 'conseil' ? 'Conseil : séance du ' . h(dateFr($p['seance'], false)) : $t) .
                    '</option>';
            }
        }
        $s .= '</select></td></tr>';
    }
    g(
        'Ce que nous avons trouvé',
        $s .
            '</tbody></table><p class="actions"><button name="faire" value="choisir">Reprendre les pages cochées</button><button name="faire" value="vider" class="second">Tout laisser et effacer cette liste</button></p></form>' .
            '<p class="note">Les pages décochées d\'avance sont celles que le nouveau site fait déjà (accueil, contact, horaires), et celles qui vieillissent vite (actualités). Une page de délibérations datée est proposée comme séance du conseil, avec son document. Les photos trop petites ne sont pas reprises.</p>',
        'pages',
    );
}
