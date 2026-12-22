<?php
declare(strict_types=1);
// Module « Air et eau » : l'indice ATMO de la commune, aujourd'hui et demain quand la prévision est connue, et le dernier
// contrôle sanitaire de l'eau du robinet.
// L'air vient du flux ouvert d'Atmo France, qui réunit les associations régionales de surveillance (Atmo Grand Est,
// Atmo Nouvelle-Aquitaine, Airparif…) : il vaut pour toutes les régions, sans clé ni compte. Licence ODbL.
// L'eau vient de Hub'Eau, le service public qui diffuse le contrôle sanitaire fait par les agences régionales de santé. Licence ouverte.
// Le site relève ces chiffres lui-même et les garde : le navigateur du visiteur ne va nulle part ailleurs.

/**
 * Le flux d'Atmo France (norme WFS).
 * Pour les essais seulement, et seulement sur le serveur d'essai de PHP, KOMUNAE_AIR désigne un faux flux local.
 */
define(
    'AIR_FLUX',
    PHP_SAPI === 'cli-server' && getenv('KOMUNAE_AIR')
        ? (string) getenv('KOMUNAE_AIR')
        : 'https://data.atmo-france.org/geoserver/ind/ows',
);

/**
 * Les six qualificatifs de l'indice ATMO, du meilleur au pire : code => [nom, ce qu'il dit].
 * Le site décrit, il ne conseille pas : les recommandations de santé appartiennent aux autorités sanitaires.
 */
const AIR_NIVEAUX = [
    1 => ['Bon', 'L\'air est de bonne qualité.'],
    2 => ['Moyen', 'L\'air est de qualité correcte.'],
    3 => ['Dégradé', 'L\'air est un peu chargé en polluants.'],
    4 => ['Mauvais', 'L\'air est pollué.'],
    5 => ['Très mauvais', 'L\'air est très pollué.'],
    6 => ['Extrêmement mauvais', 'L\'air est extrêmement pollué.'],
];

/** Les cinq polluants qui font l'indice : champ du flux => nom. L'indice du jour est celui du plus mauvais des cinq. */
const AIR_POLLUANTS = [
    'code_pm25' => 'Particules fines (PM2,5)',
    'code_pm10' => 'Particules (PM10)',
    'code_o3' => 'Ozone',
    'code_no2' => 'Dioxyde d\'azote',
    'code_so2' => 'Dioxyde de soufre',
];

/** Entre deux relevés : trois heures. Atmo publie une fois par jour, en début d'après-midi, parfois avec une correction. */
const AIR_ATTENTE = 3 * 3600;

/**
 * Le service de Hub'Eau pour l'eau distribuée.
 * Pour les essais seulement, et seulement sur le serveur d'essai de PHP, KOMUNAE_EAU désigne un faux service local.
 */
define(
    'EAU_FLUX',
    PHP_SAPI === 'cli-server' && getenv('KOMUNAE_EAU')
        ? (string) getenv('KOMUNAE_EAU')
        : 'https://hubeau.eaufrance.fr/api/v1/qualite_eau_potable/resultats_dis',
);

/** Entre deux relevés de l'eau : un jour. Une petite commune est contrôlée quelques fois par an. */
const EAU_ATTENTE = 24 * 3600;

/** Ce que dit le dernier contrôle : état => [mot, phrase]. Le site rapporte la conclusion de l'agence régionale de santé, il ne conseille pas. */
const EAU_ETATS = [
    'conforme' => ['Conforme', 'L\'eau du robinet respecte les limites de qualité pour tout ce qui a été mesuré.'],
    'derogation' => ['Conforme, avec dérogation', 'L\'eau est distribuée sous une dérogation accordée par le préfet.'],
    'non' => ['Non conforme', 'Au dernier contrôle, une limite de qualité n\'était pas respectée.'],
];

/** Les deux mesures que les habitants demandent le plus : code du paramètre => nom. */
const EAU_MESURES = ['NO3' => 'Nitrates', 'TH' => 'Dureté (calcaire)'];

/**
 * L'indice de la commune : ['quand' => instant du relevé, 'jours' => [date => ['code', 'source', polluants…]]].
 * Le relevé est refait quand il a plus de trois heures, après la réponse au visiteur. Si Atmo ne répond pas, le dernier relevé sert encore.
 */
function airLire(bool $forcer = false): array
{
    $insee = (string) reglage('code');
    if (!preg_match('/^[0-9AB]{5}$/D', $insee)) {
        return ['quand' => 0, 'essai' => 0, 'jours' => []];
    }
    // la copie qu'on a ; quand elle a plus de trois heures, le relevé se refait après avoir répondu au visiteur
    return copieDistante('air_copie', AIR_ATTENTE, fn() => airRelever($insee), $forcer) + ['jours' => []];
}

/** Va chercher l'indice auprès d'Atmo France. Rend ['jours' => …], ou null si le flux ne répond pas. */
function airRelever(string $insee): ?array
{
    $d = releveDistant(
        AIR_FLUX .
            '?' .
            http_build_query([
                'service' => 'WFS',
                'version' => '2.0.0',
                'request' => 'GetFeature',
                'typeNames' => 'ind:ind_atmo_2021',
                'outputFormat' => 'application/json',
                'count' => 4,
                'sortBy' => 'date_ech A',
                'CQL_FILTER' => "code_zone='$insee' AND date_ech>='" . aujourdhui() . "'",
            ]),
    );
    if (!is_array($d['features'] ?? null)) {
        return null; // Atmo ne répond pas : on ne redemande pas à chaque visiteur, on réessaiera dans trois heures
    }
    $jours = [];
    foreach ($d['features'] as $f) {
        $p = (array) ($f['properties'] ?? []);
        $date = (string) ($p['date_ech'] ?? '');
        if (!jourValide($date) || ($p['code_zone'] ?? '') !== $insee) {
            continue; // rien n'est gardé qui ne soit une date et la bonne commune
        }
        $jour = ['code' => (int) ($p['code_qual'] ?? 0), 'source' => mb_substr((string) ($p['source'] ?? ''), 0, 60)];
        foreach (array_keys(AIR_POLLUANTS) as $k) {
            $jour[$k] = (int) ($p[$k] ?? 0);
        }
        $jours[$date] = $jour;
    }
    return ['jours' => $jours];
}

/* ====================== La météo ====================== */

/** Le temps qu'il fait est redemandé chaque heure. */
const METEO_ATTENTE = 3600;

/**
 * Le ciel, d'après le code de l'Organisation météorologique mondiale que rend le service : code => [mot, dessin].
 * Les dessins sont ceux de meteoDessin() : faits pour ce logiciel, jamais des émojis.
 */
const METEO_CIELS = [
    0 => ['Ciel dégagé', 'soleil'],
    1 => ['Peu nuageux', 'eclaircie'],
    2 => ['Éclaircies', 'eclaircie'],
    3 => ['Couvert', 'nuage'],
    45 => ['Brouillard', 'brouillard'],
    48 => ['Brouillard givrant', 'brouillard'],
    51 => ['Bruine', 'pluie'],
    53 => ['Bruine', 'pluie'],
    55 => ['Bruine', 'pluie'],
    56 => ['Bruine verglaçante', 'pluie'],
    57 => ['Bruine verglaçante', 'pluie'],
    61 => ['Pluie faible', 'pluie'],
    63 => ['Pluie', 'pluie'],
    65 => ['Forte pluie', 'pluie'],
    66 => ['Pluie verglaçante', 'pluie'],
    67 => ['Pluie verglaçante', 'pluie'],
    71 => ['Neige faible', 'neige'],
    73 => ['Neige', 'neige'],
    75 => ['Forte neige', 'neige'],
    77 => ['Neige en grains', 'neige'],
    80 => ['Averses', 'pluie'],
    81 => ['Averses', 'pluie'],
    82 => ['Fortes averses', 'pluie'],
    85 => ['Averses de neige', 'neige'],
    86 => ['Averses de neige', 'neige'],
    95 => ['Orage', 'orage'],
    96 => ['Orage et grêle', 'orage'],
    99 => ['Orage et grêle', 'orage'],
];

/** Les dessins du ciel, dans une grille de 24 points : nom => tracé. */
const METEO_DESSINS = [
    'soleil' =>
        'M12 7.2a4.8 4.8 0 1 0 0 9.6 4.8 4.8 0 0 0 0-9.6zM11 1.5h2v3.4h-2zM11 19.1h2v3.4h-2zM1.5 11h3.4v2H1.5zM19.1 11h3.4v2h-3.4zM4 5.4 5.4 4l2.4 2.4-1.4 1.4zM16.2 17.6l1.4-1.4 2.4 2.4-1.4 1.4zM18.6 4 20 5.4l-2.4 2.4-1.4-1.4zM6.4 16.2l1.4 1.4L5.4 20 4 18.6z',
    'lune' => 'M14.6 2.4a9.6 9.6 0 1 0 7 13.4A7.7 7.7 0 0 1 14.6 2.4z',
    'nuage' => 'M7 19a5 5 0 0 1-.6-9.96A6.5 6.5 0 0 1 19 10.6 4.2 4.2 0 0 1 18.3 19z',
    'eclaircie' =>
        'M7.6 4.4a3.4 3.4 0 0 0-2.9 5.2A5 5 0 0 1 9.9 6.5a3.4 3.4 0 0 0-2.3-2.1zM6.7 1h1.8v2.2H6.7zM1 6.7h2.2v1.8H1zM2.6 3.8l1.2-1.2 1.6 1.6-1.2 1.2zM11.2 2.6l1.2 1.2-1.6 1.6-1.2-1.2zM9.4 20a4.4 4.4 0 0 1-.5-8.77A5.7 5.7 0 0 1 19.9 12.6a3.7 3.7 0 0 1-.6 7.4z',
    'pluie' =>
        'M7 14a4.5 4.5 0 0 1-.5-8.97A5.8 5.8 0 0 1 17.8 6.6a3.8 3.8 0 0 1-.6 7.4zM8 16h2l-1.6 5.5h-2zM12 16h2l-1.6 5.5h-2zM16 16h2l-1.6 5.5h-2z',
    'neige' =>
        'M7 14a4.5 4.5 0 0 1-.5-8.97A5.8 5.8 0 0 1 17.8 6.6a3.8 3.8 0 0 1-.6 7.4zM8 16l1.5 1.5L8 19l-1.5-1.5zM12.2 18.6l1.5 1.5-1.5 1.5-1.5-1.5zM16.4 16l1.5 1.5-1.5 1.5-1.5-1.5z',
    'orage' =>
        'M7 14a4.5 4.5 0 0 1-.5-8.97A5.8 5.8 0 0 1 17.8 6.6a3.8 3.8 0 0 1-.6 7.4zM11.6 15h4.2l-2.3 3h2.3l-5.3 5 1.5-4.1H9.6z',
    'brouillard' => 'M3 7h18v2.2H3zM6 11.4h12v2.2H6zM3 15.8h18V18H3z',
];

/** Un dessin du ciel, prêt à poser dans la page. Il accompagne toujours un mot : il est donc caché aux lecteurs d'écran. */
function meteoDessin(string $nom): string
{
    return '<svg class="ico-meteo" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="' .
        (METEO_DESSINS[$nom] ?? METEO_DESSINS['nuage']) .
        '"/></svg>';
}

/**
 * La météo de la commune : le temps qu'il fait et quatre jours de prévision, relevés auprès d'Open-Meteo, un service ouvert
 * qui réunit les modèles des services météorologiques nationaux. Sans clé. C'est le serveur qui demande, à partir de la
 * position de la mairie ; le visiteur ne contacte personne.
 * Pour les essais seulement, et seulement sur le serveur d'essai de PHP, KOMUNAE_METEO désigne un faux service local.
 */
function meteoLire(bool $forcer = false): array
{
    $vide = ['quand' => 0, 'essai' => 0, 'temp' => null, 'code' => null, 'jour' => 1, 'vent' => null, 'jours' => []];
    $p = reglage('position'); // [longitude, latitude]
    if (!is_array($p) || !is_numeric($p[0] ?? null) || !is_numeric($p[1] ?? null)) {
        return $vide;
    }
    return copieDistante(
        'meteo_copie',
        METEO_ATTENTE,
        fn() => meteoRelever((float) $p[1], (float) $p[0]),
        $forcer,
        1800,
    ) + $vide;
}

/** Va chercher la météo. Rend ce qu'il faut en garder, ou null si le service ne répond pas comme attendu. */
function meteoRelever(float $latitude, float $longitude): ?array
{
    $d = releveDistant(
        (PHP_SAPI === 'cli-server' && getenv('KOMUNAE_METEO')
            ? (string) getenv('KOMUNAE_METEO')
            : 'https://api.open-meteo.com/v1/forecast') .
            '?' .
            http_build_query([
                'latitude' => round($latitude, 3),
                'longitude' => round($longitude, 3),
                'current' => 'temperature_2m,weather_code,is_day,wind_speed_10m',
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min',
                'forecast_days' => 4,
                'timezone' => 'auto',
            ]),
        60000,
    );
    $c = $d['current'] ?? null;
    if (!is_array($c) || !is_numeric($c['temperature_2m'] ?? null) || !is_numeric($c['weather_code'] ?? null)) {
        return null;
    }
    $jours = [];
    $q = is_array($d['daily'] ?? null) ? $d['daily'] : [];
    foreach ((array) ($q['time'] ?? []) as $i => $j) {
        [$code, $min, $max] = [
            $q['weather_code'][$i] ?? null,
            $q['temperature_2m_min'][$i] ?? null,
            $q['temperature_2m_max'][$i] ?? null,
        ];
        if (
            is_string($j) &&
            jourValide($j) &&
            is_numeric($code) &&
            is_numeric($min) &&
            is_numeric($max) &&
            count($jours) < 4
        ) {
            $jours[$j] = [
                'code' => (int) $code,
                'min' => (int) round((float) $min),
                'max' => (int) round((float) $max),
            ];
        }
    }
    return [
        'temp' => (int) round((float) $c['temperature_2m']),
        'code' => (int) $c['weather_code'],
        'jour' => (int) (bool) ($c['is_day'] ?? 1),
        'vent' => is_numeric($c['wind_speed_10m'] ?? null) ? (int) round((float) $c['wind_speed_10m']) : null,
        'jours' => $jours,
    ];
}

/** Vrai si la mairie montre la météo. C'est le cas d'origine. */
function meteoMontree(): bool
{
    return (bool) reglage('meteo_voir', true);
}

/** Le mot et le dessin d'un code de ciel. La nuit, le soleil laisse la place à la lune. */
function meteoCiel(mixed $code, bool $deJour = true): array
{
    [$mot, $dessin] = is_int($code) && isset(METEO_CIELS[$code]) ? METEO_CIELS[$code] : ['Ciel variable', 'nuage'];
    if (!$deJour && $dessin === 'soleil') {
        $dessin = 'lune';
    } elseif (!$deJour && $dessin === 'eclaircie') {
        $dessin = 'nuage';
    }
    return [$mot, $dessin];
}

/**
 * Le temps qu'il fait : ['temp' => degrés, 'mot' => …, 'dessin' => …, 'vent' => km/h ou null, 'jours' => prévision],
 * ou null si la mairie ne le montre pas, si le relevé manque, ou s'il date de plus de trois heures.
 */
function meteoMaintenant(): ?array
{
    if (!meteoMontree()) {
        return null;
    }
    $m = meteoLire();
    if (!is_int($m['temp']) || !is_int($m['code']) || time() - $m['quand'] > 3 * 3600) {
        return null;
    }
    [$mot, $dessin] = meteoCiel($m['code'], (bool) $m['jour']);
    return [
        'temp' => $m['temp'],
        'mot' => $mot,
        'dessin' => $dessin,
        'vent' => is_int($m['vent']) ? $m['vent'] : null,
        'jours' => is_array($m['jours']) ? $m['jours'] : [],
    ];
}

/** La section de la page : le temps qu'il fait, puis les jours qui viennent. */
function meteoSection(): string
{
    if (!($m = meteoMaintenant())) {
        return '';
    }
    $s =
        '<section id="meteo" class="meteo" aria-labelledby="meteo-t"><h2 id="meteo-t">Le temps qu\'il fait</h2><p class="meteo-jour">' .
        meteoDessin($m['dessin']) .
        '<strong>' .
        $m['temp'] .
        "\u{a0}°C</strong><span>" .
        h($m['mot']) .
        ($m['vent'] !== null ? ', vent de ' . $m['vent'] . "\u{a0}km/h" : '') .
        '</span></p>';
    $jours = '';
    foreach ($m['jours'] as $j => $x) {
        if (!is_string($j) || !jourValide($j) || !is_array($x) || $j < aujourdhui()) {
            continue;
        }
        [$mot, $dessin] = meteoCiel($x['code'] ?? null);
        $jours .=
            '<li><span class="date">' .
            ($j === aujourdhui() ? 'Aujourd\'hui' : h(capitale(dateFr($j, true, false)))) .
            '</span>' .
            meteoDessin($dessin) .
            '<span>' .
            h($mot) .
            '</span><strong>' .
            (int) ($x['min'] ?? 0) .
            ' à ' .
            (int) ($x['max'] ?? 0) .
            "\u{a0}°C</strong></li>";
    }
    return $s .
        ($jours !== '' ? '<ul class="meteo-jours">' . $jours . '</ul>' : '') .
        '<p class="note">Prévisions d\'<a href="https://open-meteo.com/" rel="noopener">Open-Meteo</a>, d\'après les modèles des services météorologiques nationaux, sous licence CC BY 4.0. Relevées chaque heure pour la position de la mairie. Pour les vigilances, voyez <a href="https://vigilance.meteofrance.fr/" rel="noopener">la carte de Météo-France</a>.</p></section>';
}

/** L'indice d'un jour, ou null s'il n'est pas connu ou s'il n'a pas de qualificatif (mesure absente, événement). */
function airDuJour(string $date): ?array
{
    $j = ((array) airLire()['jours'])[$date] ?? null;
    return is_array($j) && is_int($j['code'] ?? null) && isset(AIR_NIVEAUX[$j['code']]) ? $j : null;
}

/** L'échelle des six qualificatifs, celui du jour mis en avant. Les couleurs sont celles de l'indice ATMO. */
function airEchelle(int $code): string
{
    $s = '<ol class="air-echelle" aria-hidden="true">'; // un dessin : le mot est écrit juste à côté
    foreach (array_keys(AIR_NIVEAUX) as $n) {
        $s .= '<li class="air-' . $n . ($n === $code ? ' ici' : '') . '"></li>';
    }
    return $s . '</ol>';
}

/* ---------- L'eau du robinet ---------- */

/** La mairie veut-elle montrer l'eau du robinet à côté de l'air ? Oui, tant qu'elle n'a pas dit non. */
function eauMontree(): bool
{
    return (bool) reglage('eau_voir', true);
}

/**
 * Le dernier contrôle sanitaire de l'eau distribuée dans la commune :
 * ['quand', 'essai', 'date', 'bact', 'pc', 'conclusion', 'distributeur', 'reseau', 'mesures' => [code => [valeur, unité]]].
 * Le relevé est refait une fois par jour. Si Hub'Eau ne répond pas, le dernier relevé sert encore.
 */
function eauLire(bool $forcer = false): array
{
    $vide = [
        'quand' => 0,
        'essai' => 0,
        'date' => '',
        'bact' => '',
        'pc' => '',
        'conclusion' => '',
        'distributeur' => '',
        'reseau' => '',
        'mesures' => [],
    ];
    $insee = (string) reglage('code');
    if (!preg_match('/^[0-9AB]{5}$/D', $insee)) {
        return $vide;
    }
    return copieDistante('eau_copie', EAU_ATTENTE, fn() => eauRelever($insee, $vide), $forcer) + $vide;
}

/** Va chercher le dernier contrôle auprès de Hub'Eau. Rend ce qu'il faut garder, ou null si le service ne répond pas. */
function eauRelever(string $insee, array $vide): ?array
{
    $d = releveDistant(
        EAU_FLUX .
            '?' .
            http_build_query([
                'code_commune' => $insee,
                'size' => 300,
                'sort' => 'desc',
                'fields' =>
                    'date_prelevement,code_prelevement,conclusion_conformite_prelevement,conformite_limites_bact_prelevement,conformite_limites_pc_prelevement,nom_distributeur,nom_uge,code_parametre_se,resultat_alphanumerique,libelle_unite',
            ]),
    );
    if (!is_array($d['data'] ?? null)) {
        return null; // Hub'Eau ne répond pas : on réessaiera dans trois heures, pas à chaque visiteur
    }
    $lettre = fn(mixed $v) => is_string($v) && preg_match('/^[CNDS]$/D', $v) ? $v : ''; // conforme, non conforme, dérogation, sans objet
    $neuf = $vide;
    $prelevement = null;
    foreach ($d['data'] as $x) {
        if (!is_array($x)) {
            continue;
        }
        $date = substr((string) ($x['date_prelevement'] ?? ''), 0, 10);
        if ($prelevement === null) {
            // les résultats arrivent du plus récent au plus ancien : le premier donne le dernier prélèvement
            if (!jourValide($date) || $date > plus(aujourdhui(), 1)) {
                continue;
            }
            $prelevement = (string) ($x['code_prelevement'] ?? '');
            $neuf =
                [
                    'date' => $date,
                    'bact' => $lettre($x['conformite_limites_bact_prelevement'] ?? null),
                    'pc' => $lettre($x['conformite_limites_pc_prelevement'] ?? null),
                    'conclusion' => mb_substr(trim((string) ($x['conclusion_conformite_prelevement'] ?? '')), 0, 400),
                    'distributeur' => mb_substr(trim((string) ($x['nom_distributeur'] ?? '')), 0, 80),
                    'reseau' => mb_substr(trim((string) ($x['nom_uge'] ?? '')), 0, 80),
                ] + $neuf;
        }
        if (($x['code_prelevement'] ?? '') !== $prelevement) {
            break;
        }
        $code = (string) ($x['code_parametre_se'] ?? '');
        $valeur = trim((string) ($x['resultat_alphanumerique'] ?? ''));
        if (isset(EAU_MESURES[$code]) && preg_match('/^[<>]?\s?\d{1,4}(,\d{1,3})?$/D', $valeur)) {
            $neuf['mesures'][$code] = [$valeur, mb_substr((string) ($x['libelle_unite'] ?? ''), 0, 12)];
        }
    }
    return $neuf;
}

/** L'état de l'eau d'après le dernier contrôle : 'conforme', 'derogation', 'non', ou null s'il n'y a rien à dire. */
function eauEtat(?array $c = null): ?string
{
    $c ??= eauLire();
    $l = [$c['bact'], $c['pc']];
    if ($c['date'] === '' || !array_intersect($l, ['C', 'N', 'D'])) {
        return null;
    }
    return in_array('N', $l, true) ? 'non' : (in_array('D', $l, true) ? 'derogation' : 'conforme');
}

/** Ce qu'une dureté veut dire, en un mot. Les seuils sont ceux d'usage, en degrés français. */
function dureteEnMots(string $valeur): string
{
    $v = (float) str_replace(',', '.', ltrim($valeur, '<> '));
    return $v < 15 ? 'eau douce' : ($v < 30 ? 'eau moyennement dure' : 'eau dure, calcaire');
}

/** La partie « eau » de la page des habitants. */
function eauSection(): string
{
    $c = eauLire();
    if (!($etat = eauEtat($c))) {
        return '';
    }
    [$mot, $sens] = EAU_ETATS[$etat];
    $lettres = [
        'C' => 'Conforme',
        'N' => 'Non conforme',
        'D' => 'Conforme, avec dérogation',
        'S' => 'Non mesuré cette fois',
    ];
    $t = '';
    foreach (['bact' => 'Bactériologie', 'pc' => 'Physico-chimie'] as $k => $nom) {
        if ($c[$k] !== '') {
            $t .= '<tr><th scope="row">' . $nom . '</th><td>' . $lettres[$c[$k]] . '</td></tr>';
        }
    }
    foreach (EAU_MESURES as $code => $nom) {
        if (isset($c['mesures'][$code])) {
            [$v, $u] = $c['mesures'][$code];
            $t .=
                '<tr><th scope="row">' .
                $nom .
                '</th><td>' .
                h("$v $u") .
                ($code === 'TH'
                    ? ' <span class="note">' . dureteEnMots($v) . '</span>'
                    : ' <span class="note">limite : 50 mg/L</span>') .
                '</td></tr>';
        }
    }
    return '<section id="eau" class="eau" aria-labelledby="eau-t"><div class="eau-jour eau-' .
        $etat .
        '"><p class="date">L\'eau du robinet, contrôle du ' .
        h(dateFr($c['date'], false)) .
        '</p><h2 id="eau-t">' .
        $mot .
        '</h2><p>' .
        $sens .
        '</p>' .
        ($c['conclusion'] !== ''
            ? '<blockquote><p>' .
                h($c['conclusion']) .
                '</p><footer>Conclusion de l\'agence régionale de santé</footer></blockquote>'
            : '') .
        '</div><div class="air-detail"><h2>Ce qui a été mesuré</h2><table class="horaires"><caption class="cache">Résultats du dernier contrôle de l\'eau</caption><tbody>' .
        $t .
        '</tbody></table>' .
        ($c['distributeur'] !== '' || $c['reseau'] !== ''
            ? '<p class="note">' .
                ($c['distributeur'] !== '' ? 'Distribuée par ' . h($c['distributeur']) . '. ' : '') .
                ($c['reseau'] !== '' ? 'Réseau : ' . h($c['reseau']) . '.' : '') .
                '</p>'
            : '') .
        '</div><p class="note air-source">Contrôle sanitaire de l\'eau distribuée, fait par l\'agence régionale de santé et diffusé par <a href="https://hubeau.eaufrance.fr/" rel="noopener">Hub\'Eau</a> sous licence ouverte. Il porte sur un prélèvement, à une date : en cas de restriction d\'usage, suivez les consignes de la mairie, du distributeur et de l\'agence régionale de santé.</p></section>';
}

/* ---------- Ce que voient les habitants ---------- */

/** La page des habitants : l'air du jour, puis l'eau du robinet. */
function air(): never
{
    $nom = (string) reglage('nom');
    $j = airDuJour(aujourdhui());
    $demain = airDuJour(plus(aujourdhui(), 1));
    $eau = eauMontree() ? eauSection() : '';
    partager(
        $eau !== ''
            ? 'L\'air et l\'eau ' . a($nom) . ' : l\'indice ATMO du jour et le dernier contrôle de l\'eau du robinet.'
            : 'La qualité de l\'air ' . a($nom) . ' aujourd\'hui : l\'indice ATMO, relevé chaque jour.',
    );
    if ($j) {
        [$mot, $sens] = AIR_NIVEAUX[$j['code']];
        $s =
            '<section class="air-jour air-' .
            $j['code'] .
            '" aria-labelledby="air-auj"><p class="date">L\'air aujourd\'hui, ' .
            h(dateFr(aujourdhui(), true, false)) .
            '</p><h2 id="air-auj">' .
            $mot .
            '</h2><p>' .
            $sens .
            '</p>' .
            airEchelle($j['code']) .
            '</section><div class="air-detail"><h2>Polluant par polluant</h2><table class="horaires"><caption class="cache">Indice de chaque polluant aujourd\'hui</caption><tbody>';
        foreach (AIR_POLLUANTS as $k => $t) {
            if (isset(AIR_NIVEAUX[$j[$k]])) {
                $s .=
                    '<tr><th scope="row">' .
                    $t .
                    '</th><td><span class="air-pastille air-' .
                    $j[$k] .
                    '"></span>' .
                    AIR_NIVEAUX[$j[$k]][0] .
                    '</td></tr>';
            }
        }
        $s .=
            '</tbody></table><p class="note">L\'indice du jour est celui du polluant le plus présent.</p>' .
            ($demain
                ? '<h2>Demain</h2><p class="air-demain"><span class="air-pastille air-' .
                    $demain['code'] .
                    '"></span><strong>' .
                    AIR_NIVEAUX[$demain['code']][0] .
                    '</strong>, d\'après la prévision.</p>'
                : '') .
            '</div><p class="note air-source">Indice ATMO calculé par ' .
            h($j['source'] ?: 'l\'association régionale de surveillance de la qualité de l\'air') .
            ', publié par <a href="https://www.atmo-france.org/" rel="noopener">Atmo France</a> sous licence ODbL. Il décrit l\'air de la commune dans son ensemble, pas celui d\'une rue. Pour les conseils de santé, et en cas de pic de pollution, suivez les recommandations des autorités sanitaires et de la préfecture.</p>';
    } else {
        $s =
            '<div class="notice air-attente"><p>L\'indice de l\'air n\'est pas encore connu aujourd\'hui pour ' .
            h($nom) .
            '. Il est publié chaque jour par l\'association de surveillance de la qualité de l\'air de la région.</p><p><a href="https://www.atmo-france.org/" rel="noopener">Voir la carte d\'Atmo France</a></p></div>';
    }
    $meteo = meteoSection();
    $titre = $meteo !== '' ? 'Air, eau et météo ' : ($eau !== '' ? 'Air et eau ' : 'Qualité de l\'air ');
    page($titre . a($nom), '<div class="large air">' . $meteo . $s . $eau . '</div>', '', trim($titre));
}

/** Le bandeau de l'accueil : l'indice du jour en une ligne, quand il est connu, et l'eau du robinet à côté. */
function blocAir(): string
{
    if (!moduleActif('air') || !($j = airDuJour(aujourdhui()))) {
        return '';
    }
    $eau = eauMontree() ? eauEtat() : null;
    return '<aside class="large ligne-accueil air-une air-' .
        $j['code'] .
        '" aria-label="Qualité de l\'air"><p><span class="date">Qualité de l\'air aujourd\'hui</span><strong>' .
        AIR_NIVEAUX[$j['code']][0] .
        '</strong></p>' .
        airEchelle($j['code']) .
        ($eau
            ? '<p class="eau-une"><span class="date">Eau du robinet</span><strong>' .
                EAU_ETATS[$eau][0] .
                '</strong></p>'
            : '') .
        '<a class="suite" href="' .
        chemin('air') .
        '">Le détail</a></aside>';
}

/**
 * L'indicateur du haut du site : l'air du jour et l'eau du robinet, en une ligne fine au-dessus de l'en-tête de chaque page.
 * Il ne s'affiche que si la mairie l'a demandé, et seulement avec ce qui est connu.
 */
function indicateur(): string
{
    if (!moduleActif('air') || !reglage('indicateur')) {
        return '';
    }
    $s = '';
    if ($m = meteoMaintenant()) {
        $s .=
            '<a class="indicateur-meteo" href="' .
            chemin('air#meteo') .
            '">' .
            meteoDessin($m['dessin']) .
            '<span class="cache">Météo : </span>' .
            h($m['mot']) .
            '<strong>' .
            $m['temp'] .
            "\u{a0}°C</strong></a>";
    }
    if ($j = airDuJour(aujourdhui())) {
        $s .=
            '<a href="' .
            chemin('air') .
            '"><span class="air-pastille air-' .
            $j['code'] .
            '"></span>Air : <strong>' .
            mb_strtolower(AIR_NIVEAUX[$j['code']][0]) .
            '</strong></a>';
    }
    if (eauMontree() && ($e = eauEtat())) {
        $s .=
            '<a href="' .
            chemin('air#eau') .
            '"><span class="eau-pastille eau-' .
            $e .
            '"></span>Eau du robinet : <strong>' .
            mb_strtolower(EAU_ETATS[$e][0]) .
            '</strong></a>';
    }
    return $s === ''
        ? ''
        : '<aside class="indicateur" aria-label="Météo, air et eau aujourd\'hui"><div class="large">' .
                $s .
                '</div></aside>';
}

/* ---------- L'écran de la mairie ---------- */

/** Ce que le site a relevé, et où l'afficher. */
function gAir(bool $post): never
{
    if ($post) {
        if (champ('faire') === 'relever') {
            $c = airLire(true);
            $e = eauLire(true);
            meteoLire(true);
            dire(
                ($c['essai']
                    ? 'Atmo France n\'a pas répondu : le dernier indice est gardé.'
                    : 'Indice de l\'air relevé.') .
                    ' ' .
                    ($e['essai']
                        ? 'Hub\'Eau n\'a pas répondu : le dernier contrôle de l\'eau est gardé.'
                        : 'Contrôle de l\'eau relevé.'),
            );
        } else {
            montrerBloc('air', champ('voir_air') === '1');
            regler('eau_voir', champ('eau_voir') === '1');
            regler('indicateur', champ('indicateur') === '1');
            regler('meteo_voir', champ('meteo_voir') === '1');
            dire('C\'est enregistré.');
        }
        aller('gestion/air');
    }
    $c = airLire();
    $j = airDuJour(aujourdhui());
    $eau = eauLire();
    $etat = eauEtat($eau);
    $s =
        '<p><a href="' .
        chemin('air') .
        '">Voir la page des habitants</a></p><h2>L\'air aujourd\'hui</h2>' .
        ($j
            ? '<p class="air-etat"><span class="pastille-etat air-g' .
                $j['code'] .
                '">' .
                AIR_NIVEAUX[$j['code']][0] .
                '</span> ' .
                h($j['source']) .
                '</p>'
            : '<p>L\'indice du jour n\'est pas connu pour le moment.</p>') .
        '<p class="note">' .
        ($c['quand']
            ? 'Dernier relevé le ' .
                h(dateFr(date('Y-m-d', $c['quand']), false)) .
                ' à ' .
                date('H:i', $c['quand']) .
                '.'
            : 'Aucun relevé pour le moment.') .
        ' Le site redemande l\'indice toutes les trois heures.</p><h2>L\'eau du robinet</h2>' .
        ($etat
            ? '<p class="air-etat"><span class="pastille-etat ' .
                ($etat === 'conforme' ? 'bon' : ($etat === 'non' ? 'alerte' : 'conseil')) .
                '">' .
                EAU_ETATS[$etat][0] .
                '</span> Contrôle du ' .
                h(dateFr($eau['date'], false)) .
                ($eau['reseau'] !== '' ? ', réseau ' . h($eau['reseau']) : '') .
                '</p>'
            : '<p>Aucun contrôle de l\'eau n\'est connu pour la commune pour le moment.</p>') .
        '<p class="note">Le site redemande le dernier contrôle une fois par jour.</p>' .
        bouton('gestion/air', 'relever', 'Relever maintenant', 'second') .
        '<h2 class="large">Ce que le site affiche</h2><form method="post" action="' .
        chemin('gestion/air') .
        '">' .
        champJeton() .
        '<label class="choix"><input type="checkbox" name="meteo_voir" value="1"' .
        (meteoMontree() ? ' checked' : '') .
        '> <span><strong>Montrer la météo</strong><small>Le temps qu\'il fait, la température et quatre jours de prévision, relevés chaque heure.</small></span></label>' .
        '<label class="choix"><input type="checkbox" name="eau_voir" value="1"' .
        (eauMontree() ? ' checked' : '') .
        '> <span><strong>Montrer aussi l\'eau du robinet</strong><small>Le dernier contrôle sanitaire, sur la même page que l\'air.</small></span></label><label class="choix"><input type="checkbox" name="voir_air" value="1"' .
        (in_array('air', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Afficher l\'air et l\'eau sur l\'accueil</strong><small>Une ligne, sous les touches. Sa place se règle ensuite dans « Apparence ».</small></span></label><label class="choix"><input type="checkbox" name="indicateur" value="1"' .
        (reglage('indicateur') ? ' checked' : '') .
        '> <span><strong>Afficher un indicateur en haut de chaque page</strong><small>Une ligne fine au-dessus du nom de la commune : « Couvert, 6 °C. Air : bon. Eau du robinet : conforme ».</small></span></label><p><button>Enregistrer</button></p></form>' .
        '<h2 class="large">D\'où viennent ces chiffres</h2><p>L\'air : d\'<a href="https://www.atmo-france.org/">Atmo France</a>, qui réunit les associations agréées de surveillance de la qualité de l\'air de chaque région. Elles calculent l\'indice chaque jour pour chaque commune, à partir de cinq polluants.</p><p>L\'eau : du contrôle sanitaire des agences régionales de santé, diffusé par <a href="https://hubeau.eaufrance.fr/">Hub\'Eau</a>, service public d\'information sur l\'eau.</p><p>Votre site relève ces chiffres lui-même : rien n\'est demandé au navigateur de vos visiteurs.</p>';
    g('Air, eau et météo', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Air, eau et météo',
    'resume' =>
        'L\'indice ATMO de la commune, relevé chaque jour auprès d\'Atmo France, et le dernier contrôle de l\'eau du robinet. Pour toutes les régions. Rien à saisir. Un indicateur peut s\'afficher en haut du site.',
    'pictogramme' => 'M2 5h12l3 2.5-3 2.5H2z|M2 12h17l3 2.5-3 2.5H2z|M2 19h8l3 1.5-3 1.5H2z',
    'pages' => ['air' => ['Air, eau et météo', pageSeule('air')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gAir($post),
    'blocs' => ['air' => ['Air et eau du jour', 'blocAir']],
    'recherche' => fn(callable $va, string $q) => $va(
        'air pollution qualite atmo ozone particules eau robinet potable nitrates calcaire durete meteo temps temperature pluie',
    )
        ? [
            [
                'air',
                'Air et eau ' . a((string) reglage('nom')),
                'L\'indice ATMO du jour et le dernier contrôle de l\'eau du robinet.',
                'Environnement',
            ],
        ]
        : [],
    'emplacements' => ['haut' => 'indicateur'],
];
