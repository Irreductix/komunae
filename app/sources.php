<?php
declare(strict_types=1);
// Données publiques : tout ce qui permet au site d'exister avant que la mairie ait écrit un mot.

// Créer un site allume les modules qui ne demandent rien à saisir : il faut donc connaître les modules, même hors du site (maquette, console).
require_once __DIR__ . '/blocs.php';
require_once __DIR__ . '/modules.php';

/** Télécharge plusieurs adresses en même temps. Une source muette ne bloque jamais les autres. */
function telecharger(array $urls, int $delai = 20, bool $encore = true): array
{
    $m = curl_multi_init();
    $c = [];
    foreach ($urls as $k => $u) {
        $c[$k] = curl_init($u);
        curl_setopt_array($c[$k], [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_TIMEOUT => $delai,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'Komunae/' . VERSION,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXFILESIZE => 40 * 1048576,
        ]);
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
    $r = [];
    foreach ($c as $k => $x) {
        $r[$k] = curl_getinfo($x, CURLINFO_RESPONSE_CODE) === 200 ? curl_multi_getcontent($x) : null;
    }
    $rates = array_filter(
        $c,
        fn($x) => in_array(curl_getinfo($x, CURLINFO_RESPONSE_CODE), [0, 429, 500, 502, 503, 504], true),
    );
    if ($encore && $rates) {
        usleep(600000);
        $r = array_merge($r, telecharger(array_intersect_key($urls, $rates), $delai, false));
    } // une panne passagère a droit à un second essai
    return $r;
}
function telechargerJson(array $urls): array
{
    return array_map(fn($t) => $t === null ? null : json_decode($t, true), telecharger($urls));
}

/** null : l'annuaire des communes n'a pas répondu. Tableau vide : aucune commune de ce nom. */
function chercherCommunes(string $q): ?array
{
    $champ = preg_match('/^\d{5}$/D', $q) ? 'codePostal' : 'nom';
    $r = telechargerJson([
        'c' =>
            'https://geo.api.gouv.fr/communes?' .
            http_build_query([
                $champ => $q,
                'fields' => 'nom,code,codesPostaux,population,departement',
                'boost' => 'population',
                'limit' => 12,
            ]),
    ]);
    return is_array($r['c']) ? $r['c'] : null;
}

/** null : l'annuaire ne répond pas. */
function chercherEpcis(string $q): ?array
{
    $r = telechargerJson([
        'c' =>
            'https://geo.api.gouv.fr/epcis?' .
            http_build_query(['nom' => $q, 'fields' => 'nom,code,population', 'limit' => 12]),
    ]);
    return is_array($r['c']) ? $r['c'] : null;
}
/** La communauté de communes et la liste de ses communes, à partir de son numéro Siren. */
function ficheReseau(string $code): ?array
{
    if (!preg_match('/^\d{9}$/D', $code)) {
        return null;
    }
    $r = telechargerJson([
        'e' => "https://geo.api.gouv.fr/epcis/$code?fields=nom,code,population",
        'c' => "https://geo.api.gouv.fr/epcis/$code/communes?fields=nom,code,population",
    ]);
    if (empty($r['e']['nom']) || !is_array($r['c']) || !$r['c']) {
        return null;
    }
    $communes = array_map(
        fn($c) => [
            'code' => (string) $c['code'],
            'nom' => (string) $c['nom'],
            'population' => (int) ($c['population'] ?? 0),
        ],
        $r['c'],
    );
    usort($communes, fn($a, $b) => strcmp(slug($a['nom']), slug($b['nom'])));
    return [
        'nom' => nomEpci((string) $r['e']['nom']),
        'code' => $code,
        'communes' => $communes,
        'carte' => carte($code, '', null),
    ];
}
function creerReseau(array $f): void
{
    regler('type', 'reseau');
    foreach (['nom', 'code', 'communes', 'carte'] as $k) {
        regler($k, $f[$k]);
    }
    foreach (
        [
            'sites' => [],
            'couleurs' => ['#1f5c4d', '#e3b23c'],
            'en_ligne' => true,
            'https' => enHttps(),
            'installe' => true,
            'cree' => date('c'),
        ]
        as $k => $v
    ) {
        regler($k, $v);
    }
}
function annuaire(string $ou): string
{
    return 'https://api-lannuaire.service-public.fr/api/explore/v2.1/catalog/datasets/api-lannuaire-administration/records?' .
        http_build_query(['where' => $ou, 'limit' => 5]);
}

function nomEpci(string $n): string
{
    return preg_replace(
        ['/^CC /', '/^CA /', '/^CU /'],
        ['Communauté de communes ', 'Communauté d\'agglomération ', 'Communauté urbaine '],
        $n,
    );
}

/** Réunit la fiche complète d'une commune à partir de son code Insee. */
function ficheCommune(string $code): ?array
{
    if (!preg_match('/^\d[\dAB]\d{3}$/D', $code)) {
        return null;
    }
    bd();
    $cache = donnees() . "/fiche-$code.json"; // l'aperçu et la création utilisent la même fiche
    if (is_file($cache) && filemtime($cache) > time() - 3600) {
        return json_decode(file_get_contents($cache), true);
    }
    $q =
        'SELECT ?b ?p WHERE { ?c wdt:P374 "' .
        $code .
        '". OPTIONAL { ?c wdt:P94 ?b } OPTIONAL { ?c wdt:P18 ?p } } LIMIT 1';
    $r = telechargerJson([
        'geo' => "https://geo.api.gouv.fr/communes/$code?fields=nom,code,codesPostaux,population,surface,epci,departement,region,mairie",
        'mairie' => annuaire("code_insee_commune=\"$code\" and pivot like \"mairie\""),
        'ecoles' =>
            'https://data.education.gouv.fr/api/explore/v2.1/catalog/datasets/fr-en-annuaire-education/records?' .
            http_build_query(['where' => "code_commune=\"$code\" and etat=\"OUVERT\"", 'limit' => 20]),
        'assos' =>
            'https://recherche-entreprises.api.gouv.fr/search?' .
            http_build_query([
                'code_commune' => $code,
                'est_association' => 'true',
                'etat_administratif' => 'A',
                'per_page' => 25,
            ]),
        'images' => 'https://query.wikidata.org/sparql?' . http_build_query(['format' => 'json', 'query' => $q]),
    ]);
    $g = $r['geo'];
    if (empty($g['nom'])) {
        return null;
    }
    $f = [
        'nom' => $g['nom'],
        'code' => $code,
        'cp' => $g['codesPostaux'][0] ?? '',
        'population' => $g['population'] ?? null,
        'surface' => isset($g['surface']) ? round($g['surface']) : null,
        'departement' => $g['departement']['nom'] ?? '',
        'region' => $g['region']['nom'] ?? '',
        'epci' => isset($g['epci']) ? ['code' => $g['epci']['code'], 'nom' => nomEpci($g['epci']['nom'])] : null,
        'position' => $g['mairie']['coordinates'] ?? null,
        'telephone' => '',
        'courriel' => '',
        'adresse' => '',
        'horaires' => array_fill(0, 7, []),
        'maj_annuaire' => null,
        'ecoles' => [],
        'associations' => [],
        'blason' => null,
        'photo' => null,
        'carte' => null,
    ];

    foreach ($r['mairie']['results'] ?? [] as $m) {
        if (stripos($m['nom'], 'délégu') !== false) {
            continue;
        }
        $j = fn($k) => json_decode($m[$k] ?? '[]', true) ?: [];
        $f['telephone'] = $j('telephone')[0]['valeur'] ?? '';
        $f['courriel'] = trim(explode(';', $m['adresse_courriel'] ?? '')[0]);
        $f['adresse'] = $j('adresse')[0]['numero_voie'] ?? '';
        $f['maj_annuaire'] = substr($m['date_modification_datetime'] ?? '', 0, 10);
        foreach ($j('plage_ouverture') as $p) {
            $a = array_search(mb_strtolower($p['nom_jour_debut'] ?? ''), JOURS, true);
            $b = array_search(mb_strtolower($p['nom_jour_fin'] ?? ''), JOURS, true);
            if ($a === false) {
                continue;
            }
            for ($i = $a; $i <= ($b === false ? $a : $b); $i++) {
                foreach ([1, 2] as $n) {
                    if (
                        preg_match('/^\d\d:\d\d/', (string) ($p["valeur_heure_debut_$n"] ?? '')) &&
                        preg_match('/^\d\d:\d\d/', (string) ($p["valeur_heure_fin_$n"] ?? ''))
                    ) {
                        $f['horaires'][$i][] = [
                            substr($p["valeur_heure_debut_$n"], 0, 5),
                            substr($p["valeur_heure_fin_$n"], 0, 5),
                        ];
                    }
                }
            }
        }
        foreach ($f['horaires'] as &$h) {
            $h = array_values(array_unique($h, SORT_REGULAR));
            sort($h);
        }
        unset($h);
        break;
    }
    foreach ($r['ecoles']['results'] ?? [] as $e) {
        $f['ecoles'][] = [
            'nom' => $e['nom_etablissement'],
            'adresse' => $e['adresse_1'] ?? '',
            'telephone' => trim(chunk_split((string) ($e['telephone'] ?? ''), 2, ' ')),
            'cantine' => (bool) ($e['restauration'] ?? 0),
            'maternelle' => (bool) ($e['ecole_maternelle'] ?? 0),
            'elementaire' => (bool) ($e['ecole_elementaire'] ?? 0),
        ];
    }
    foreach ($r['assos']['results'] ?? [] as $x) {
        $f['associations'][] = $x['nom_complet'];
    }
    $f['associations'] = array_values(array_unique($f['associations']));
    $w = $r['images']['results']['bindings'][0] ?? [];
    foreach (['b' => 'blason', 'p' => 'photo'] as $k => $n) {
        if (isset($w[$k]['value'])) {
            $f[$n] = rawurldecode(basename(str_replace('http://', 'https://', $w[$k]['value'])));
        }
    }
    if (!empty($f['epci']['code'])) {
        $f['carte'] = carte($f['epci']['code'], $code, $f['position']);
    }
    file_put_contents($cache, json_encode($f));
    return $f;
}

/** Dessine l'intercommunalité en SVG à partir des contours officiels. */
function carte(string $epci, string $code, ?array $mairie): ?array
{
    if (!ctype_digit($epci)) {
        return null;
    }
    $l = telechargerJson(['c' => "https://geo.api.gouv.fr/epcis/$epci/communes?fields=nom,code,contour"])['c'];
    if (!$l) {
        return null;
    }
    $k = cos(deg2rad($mairie[1] ?? 47));
    $xs = $ys = [];
    $formes = [];
    foreach ($l as $c) {
        $poly = $c['contour']['type'] === 'Polygon' ? [$c['contour']['coordinates']] : $c['contour']['coordinates'];
        foreach ($poly as $p) {
            foreach ($p as $a) {
                $pts = array_map(fn($q) => [$q[0] * $k, -$q[1]], $a);
                foreach ($pts as $q) {
                    $xs[] = $q[0];
                    $ys[] = $q[1];
                }
                $formes[$c['code']]['nom'] = $c['nom'];
                $formes[$c['code']]['a'][] = $pts;
            }
        }
    }
    [$x0, $y0] = [min($xs), min($ys)];
    $e = 600 / max(max($xs) - $x0, max($ys) - $y0);
    $pt = fn($q) => [round(($q[0] - $x0) * $e, 1), round(($q[1] - $y0) * $e, 1)];
    $sortie = [];
    foreach ($formes as $c => $f) {
        $d = '';
        foreach ($f['a'] as $a) {
            $av = null;
            $s = [];
            foreach ($a as $q) {
                $q = $pt($q);
                if (!$av || hypot($q[0] - $av[0], $q[1] - $av[1]) > 1.2) {
                    $s[] = "$q[0] $q[1]";
                    $av = $q;
                }
            }
            if (count($s) > 2) {
                $d .= 'M' . implode('L', $s) . 'Z';
            }
        }
        $sortie[] = ['nom' => $f['nom'], 'code' => (string) $c, 'd' => $d, 'ici' => (string) $c === $code];
    }
    usort($sortie, fn($a, $b) => $a['ici'] <=> $b['ici']);
    return [
        'l' => ceil((max($xs) - $x0) * $e),
        'h' => ceil((max($ys) - $y0) * $e),
        'formes' => $sortie,
        'mairie' => $mairie ? $pt([$mairie[0] * $k, -$mairie[1]]) : null,
    ];
}

/** Image de Wikimedia Commons, avec son auteur et sa licence : la citer est obligatoire. */
function imageCommons(string $fichier, int $largeur, bool $transparent): ?array
{
    $f = rawurlencode($fichier);
    $i = telechargerJson([
        'i' => "https://commons.wikimedia.org/w/api.php?action=query&titles=File:$f&prop=imageinfo&iiprop=url%7Cextmetadata&iiurlwidth=$largeur&format=json",
    ])['i'];
    if (!is_array($i['query']['pages'] ?? null)) {
        return null;
    } // Commons ne répond pas, ou répond une erreur : le site se fait sans cette image
    $i = reset($i['query']['pages'])['imageinfo'][0] ?? null;
    if (!$i || !preg_match('~^https://(upload|thumb)\.wikimedia\.org/~', $i['thumburl'] ?? '')) {
        return null;
    }
    $b = telecharger(['b' => $i['thumburl']])['b'];
    if (!$b) {
        return null;
    }
    $t = tempnam(sys_get_temp_dir(), 'prv');
    file_put_contents($t, $b);
    $nom = rangerImage($t, $largeur, $transparent);
    unlink($t);
    $m = $i['extmetadata'] ?? [];
    return $nom
        ? [
            'image' => $nom,
            'auteur' => extrait(html_entity_decode(strip_tags($m['Artist']['value'] ?? 'auteur non précisé')), 90),
            'licence' => $m['LicenseShortName']['value'] ?? '',
            'source' => $i['descriptionurl'] ?? '',
        ]
        : null;
}

/** Crée le site : réglages et premières pages. */
function creerSite(array $f): void
{
    foreach (
        [
            'nom',
            'code',
            'cp',
            'population',
            'surface',
            'departement',
            'region',
            'epci',
            'position',
            'telephone',
            'courriel',
            'adresse',
            'horaires',
            'maj_annuaire',
            'carte',
        ]
        as $k
    ) {
        regler($k, $f[$k]);
    }
    $credits = [];
    if ($f['blason'] && ($b = imageCommons($f['blason'], 500, true))) {
        regler('blason', $b['image']);
        $credits[] = ['quoi' => 'Blason'] + $b;
    }
    if ($f['photo'] && ($p = imageCommons($f['photo'], 1280, false))) {
        regler('photo', $p['image']);
        garderPhoto($p['image']);
        $credits[] = ['quoi' => 'Photo'] + $p;
    }
    regler('credits', $credits);
    regler('couleurs', ($blason = cheminImage(reglage('blason'))) ? couleursDuBlason($blason) : ['#1f5c4d', '#e3b23c']);
    regler('acces', [
        ['Démarches administratives', 'vie-pratique/demarches'],
        ['Conseil municipal', 'conseil'],
        ['Écrire à la mairie', 'mairie#ecrire'],
    ]);
    $n = $f['nom'];
    $page = fn($s, $r, $t, $x, $o) => faire(
        'INSERT OR IGNORE INTO pages (slug, rubrique, titre, texte, ordre) VALUES (?,?,?,?,?)',
        [$s, $r, $t, $x, $o],
    );
    $page(
        'demarches',
        'vie-pratique',
        'Démarches administratives',
        "Les démarches se font sur le site officiel de l'administration, toujours à jour. La mairie reste là pour vous aider.\n\n" .
            "- Carte d'identité : https://www.service-public.gouv.fr/particuliers/vosdroits/N358\n- Passeport : https://www.service-public.gouv.fr/particuliers/vosdroits/N360\n- Acte de naissance, de mariage ou de décès : https://www.service-public.gouv.fr/particuliers/vosdroits/N359\n- Inscription sur les listes électorales : https://www.service-public.gouv.fr/particuliers/vosdroits/N47\n- Permis de construire et déclaration de travaux : https://www.service-public.gouv.fr/particuliers/vosdroits/N319\n- Mariage : https://www.service-public.gouv.fr/particuliers/vosdroits/N142\n- Carte grise : https://www.service-public.gouv.fr/particuliers/vosdroits/N367",
        10,
    );
    if ($f['ecoles']) {
        $t = '';
        foreach ($f['ecoles'] as $e) {
            $niv =
                $e['maternelle'] && $e['elementaire']
                    ? 'De la maternelle au CM2.'
                    : ($e['maternelle']
                        ? 'École maternelle.'
                        : ($e['elementaire']
                            ? 'École élémentaire.'
                            : ''));
            $t .=
                '## ' .
                $e['nom'] .
                "\n\n" .
                trim($niv . ($e['cantine'] ? ' Restauration scolaire sur place.' : '')) .
                "\n\n" .
                trim($e['adresse'] . "\nTéléphone : " . $e['telephone']) .
                "\n\n";
        }
        $page('ecole', 'vie-pratique', count($f['ecoles']) > 1 ? 'Écoles' : "L'école", $t, 20);
    }
    $page(
        'sante',
        'vie-pratique',
        'Se soigner',
        'Médecins, pharmacies, urgences et hôpitaux les plus proches ' .
            de($n) .
            " sont réunis sur l'Atlas des soins : https://atlas-des-soins.irreductix.fr\n\n## En cas d'urgence\n\n- 15 : urgences médicales\n- 18 : pompiers\n- 17 : police et gendarmerie\n- 112 : toutes les urgences, dans toute l'Europe\n- 114 : urgences par SMS",
        30,
    );
    regler('associations_a_valider', $f['associations']);
    regler('en_ligne', false);
    regler('outils', modulesDOffice()); // les modules qui ne demandent rien à saisir sont allumés d'office : la mairie peut les éteindre
    regler('https', enHttps());
    regler('installe', true);
    regler('cree', date('c'));
}
