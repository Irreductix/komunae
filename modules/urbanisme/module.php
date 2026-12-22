<?php
declare(strict_types=1);
// Module « Urbanisme » : ce qu'un habitant cherche avant des travaux. Quel document d'urbanisme s'applique à la commune,
// quelle autorisation demander, où déposer sa demande. Le document en vigueur (PLU, PLUi, carte communale ou règlement national)
// est relevé par le site sur le Géoportail de l'urbanisme, le service de l'État où ces documents sont publiés : rien à saisir.
// La mairie ajoute l'adresse de son guichet en ligne, son mot, et les PDF qu'elle veut donner. Licence ouverte.

/**
 * Le service de l'IGN qui interroge le Géoportail de l'urbanisme.
 * Pour les essais seulement, et seulement sur le serveur d'essai de PHP, KOMUNAE_URBA désigne un faux service local.
 */
define(
    'URBA_FLUX',
    PHP_SAPI === 'cli-server' && getenv('KOMUNAE_URBA')
        ? (string) getenv('KOMUNAE_URBA')
        : 'https://apicarto.ign.fr/api/gpu',
);

/** Le Géoportail de l'urbanisme, où se lisent le règlement et les plans. */
const GEOPORTAIL_URBA = 'https://www.geoportail-urbanisme.gouv.fr';

/** Entre deux relevés : une semaine. Un document d'urbanisme change rarement. Après un échec : trois heures. */
const URBA_ATTENTE = 7 * 86400;
const URBA_REESSAI = 3 * 3600;

/** Les documents d'urbanisme : type donné par le Géoportail => nom, avec son article. */
const TYPES_URBA = [
    'PLU' => 'un plan local d\'urbanisme (PLU)',
    'PLUi' => 'un plan local d\'urbanisme intercommunal (PLUi)',
    'CC' => 'une carte communale',
    'POS' => 'un plan d\'occupation des sols (POS)',
    'PSMV' => 'un plan de sauvegarde et de mise en valeur (PSMV)',
];

/**
 * Les autorisations d'urbanisme : fiche de service-public.gouv.fr => [nom, pour quels travaux, délai de base].
 * Chaque numéro a été vérifié. Les délais sont ceux du code de l'urbanisme (articles R. 410-9, R. 410-10 et R. 423-23) :
 * à relire si la règle change. Le site oriente, la fiche officielle fait foi.
 */
const AUTORISATIONS = [
    'F17578' => [
        'Déclaration préalable',
        'Les travaux de faible importance : abri de jardin, petite extension, changement de fenêtres ou de toiture, piscine.',
        'Un mois',
    ],
    'F1986' => [
        'Permis de construire',
        'Une construction neuve, une grande extension, un changement de destination avec travaux sur la structure ou la façade.',
        'Deux mois pour une maison, trois mois dans les autres cas',
    ],
    'F17665' => [
        'Permis d\'aménager',
        'Un lotissement, un camping, une aire de stationnement, selon leur taille.',
        'Trois mois',
    ],
    'F17669' => ['Permis de démolir', 'La démolition d\'une construction, là où ce permis est exigé.', 'Deux mois'],
    'F1633' => [
        'Certificat d\'urbanisme',
        'Connaître les règles qui s\'appliquent à un terrain, avant d\'acheter ou de monter un projet.',
        'Un mois pour le certificat d\'information, deux mois pour le certificat opérationnel',
    ],
];

/** Combien de PDF la mairie peut donner sur la page : règlement, plan de zonage, annexes. */
const MAX_DOCS_URBA = 8;

/** Ce que la mairie a réglé : son guichet en ligne, son mot, ses documents, et si la page reprend ce que dit le Géoportail. */
function urbanismeRegle(): array
{
    $r = (array) reglage('urbanisme', []) + [
        'guichet' => '',
        'guichet_nom' => '',
        'mot' => '',
        'docs' => [],
        'auto' => true,
    ];
    // rien n'est tenu pour sûr à la relecture : le réglage peut venir d'une sauvegarde restaurée
    $mot = fn(mixed $v) => is_scalar($v) ? (string) $v : '';
    $docs = [];
    foreach (array_slice((array) $r['docs'], 0, MAX_DOCS_URBA) as $d) {
        if (is_array($d) && preg_match('/^[a-f0-9]{20}\.pdf$/D', $mot($d[0] ?? '')) && $mot($d[1] ?? '') !== '') {
            $docs[] = [$d[0], $mot($d[1])];
        }
    }
    return [
        'guichet' => preg_match(LIEN_SUR, $mot($r['guichet'])) ? $r['guichet'] : '',
        'guichet_nom' => $mot($r['guichet_nom']),
        'mot' => $mot($r['mot']),
        'docs' => $docs,
        'auto' => (bool) $r['auto'],
    ];
}

/**
 * Ce que le Géoportail de l'urbanisme dit de la commune :
 * ['quand', 'essai', 'rnu' => true, false ou null, 'docs' => [['id', 'type', 'titre', 'date'], …]].
 * Le relevé est refait une fois par semaine, après la réponse au visiteur. Si le service ne répond pas, le dernier relevé sert encore.
 */
function urbaLire(bool $forcer = false): array
{
    $vide = ['quand' => 0, 'essai' => 0, 'rnu' => null, 'docs' => []];
    $insee = (string) reglage('code');
    if (!preg_match('/^[0-9AB]{5}$/D', $insee)) {
        return $vide;
    }
    return copieDistante(
        'urba_copie',
        URBA_ATTENTE,
        fn(array $ancienne) => urbaRelever($insee, $ancienne + $vide),
        $forcer,
        URBA_REESSAI,
    ) + $vide;
}

/** Interroge le service. Rend ['rnu' => …, 'docs' => …], ou null s'il ne répond pas. $copie : le relevé d'avant, gardé pour ce qui manque. */
function urbaRelever(string $insee, array $copie): ?array
{
    // Le document qui couvre la mairie : la question se pose par un point, pour trouver aussi un plan intercommunal.
    $docs = null;
    $p = reglage('position');
    if (is_array($p) && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null)) {
        $point = json_encode(['type' => 'Point', 'coordinates' => [round((float) $p[0], 5), round((float) $p[1], 5)]]);
        $d = releveDistant(URBA_FLUX . '/document?' . http_build_query(['geom' => $point]), 4 << 20);
        if (is_array($d['features'] ?? null)) {
            $docs = [];
            foreach ($d['features'] as $f) {
                $pr = is_array($f) ? (array) ($f['properties'] ?? []) : [];
                $id = is_string($pr['gpu_doc_id'] ?? null) ? $pr['gpu_doc_id'] : '';
                $type = typeUrba($pr['du_type'] ?? null);
                if (
                    ($pr['gpu_status'] ?? '') !== 'production' ||
                    !preg_match('/^[a-f0-9]{32}$/D', $id) ||
                    $type === ''
                ) {
                    continue; // ni brouillon, ni document retiré, ni type inconnu
                }
                $nom = is_string($pr['name'] ?? null) ? $pr['name'] : '';
                $docs[$id] = [
                    'id' => $id,
                    'type' => $type,
                    'titre' => mb_substr(trim(is_string($pr['grid_title'] ?? null) ? $pr['grid_title'] : ''), 0, 80),
                    // le nom d'un document finit par la date d'approbation de sa dernière procédure : 57425_PLU_20100826
                    'date' =>
                        preg_match('/_(\d{4})(\d\d)(\d\d)(?:_|$)/D', $nom, $m) && jourValide("$m[1]-$m[2]-$m[3]")
                            ? "$m[1]-$m[2]-$m[3]"
                            : '',
                ];
            }
            $docs = array_slice(array_values($docs), 0, 3);
        }
    }
    // Sans document : la commune relève-t-elle du règlement national d'urbanisme ?
    $rnu = null;
    $m = releveDistant(URBA_FLUX . '/municipality?' . http_build_query(['insee' => $insee]));
    foreach (is_array($m['features'] ?? null) ? $m['features'] : [] as $f) {
        $pr = is_array($f) ? (array) ($f['properties'] ?? []) : [];
        if (($pr['insee'] ?? '') === $insee && is_bool($pr['is_rnu'] ?? null)) {
            $rnu = $pr['is_rnu'];
        }
    }
    if ($docs === null && $rnu === null) {
        return null; // le service ne répond pas : on réessaiera dans trois heures, pas à chaque visiteur
    }
    return ['rnu' => $rnu ?? $copie['rnu'], 'docs' => $docs ?? $copie['docs']];
}

/** Le type d'un document tel que le site le connaît (« PLUI » devient « PLUi »), ou '' s'il ne le connaît pas. */
function typeUrba(mixed $type): string
{
    foreach (array_keys(TYPES_URBA) as $t) {
        if (is_string($type) && strcasecmp($t, $type) === 0) {
            return $t;
        }
    }
    return '';
}

/** Les documents relevés, relus avant d'être affichés : identifiant, type et date doivent avoir la bonne forme. */
function urbaDocs(): array
{
    $l = [];
    foreach ((array) urbaLire()['docs'] as $d) {
        $d = array_map(fn($v) => is_scalar($v) ? (string) $v : '', (array) $d) + [
            'id' => '',
            'type' => '',
            'titre' => '',
            'date' => '',
        ];
        if (preg_match('/^[a-f0-9]{32}$/D', $d['id']) && isset(TYPES_URBA[$d['type']])) {
            $l[] = ['date' => jourValide($d['date']) ? $d['date'] : ''] + $d;
        }
    }
    return $l;
}

/** « Les règles qui s'appliquent ici » : ce que dit le Géoportail de l'urbanisme, en une phrase et deux liens. */
function urbaRegles(): string
{
    $nom = (string) reglage('nom');
    $s = '';
    foreach (urbaDocs() as $d) {
        $s .=
            '<div class="regle-u"><p><strong>' .
            h(capitale(a($nom))) .
            ', les règles d\'urbanisme sont celles d\'' .
            TYPES_URBA[$d['type']] .
            '</strong>' .
            ($d['date'] !== '' ? ', dans sa version approuvée le ' . h(dateFr($d['date'], false)) : '') .
            '.</p><p class="suites"><a href="' .
            GEOPORTAIL_URBA .
            '/document/by-id/' .
            $d['id'] .
            '" rel="noopener">Lire le règlement et les plans</a> <a href="' .
            GEOPORTAIL_URBA .
            '/map/?documentId=' .
            $d['id'] .
            '" rel="noopener">Voir le zonage sur la carte</a></p></div>';
    }
    if ($s === '' && urbaLire()['rnu'] === true) {
        $s =
            '<div class="regle-u"><p><strong>' .
            h(capitale(a($nom))) .
            ', il n\'y a pas de document d\'urbanisme propre à la commune</strong> : c\'est le règlement national d\'urbanisme qui s\'applique.</p></div>';
    }
    return $s === ''
        ? ''
        : $s .
                '<p class="note">D\'après le <a href="' .
                GEOPORTAIL_URBA .
                '/" rel="noopener">Géoportail de l\'urbanisme</a>, le site de l\'État où sont publiés les documents d\'urbanisme. Les liens y mènent.</p>';
}

/** La page des habitants. */
function urbanisme(): never
{
    $nom = (string) reglage('nom');
    $r = urbanismeRegle();
    partager(
        'Urbanisme ' .
            a($nom) .
            ' : les règles qui s\'appliquent, quelle autorisation demander avant des travaux, où déposer sa demande.',
    );
    $regles = $r['auto'] ? urbaRegles() : '';
    $docs = '';
    foreach ($r['docs'] as [$doc, $titre]) {
        if (($o = poidsDocument($doc)) > 0) {
            $docs .=
                '<li><a href="' .
                chemin("document/$doc") .
                '">' .
                h($titre) .
                '</a> <span class="note">PDF, ' .
                poids($o) .
                '</span></li>';
        }
    }
    $s = '<div class="large urbanisme">';
    if ($regles !== '' || $docs !== '') {
        $s .=
            '<section class="regles-u" aria-labelledby="u-regles"><h2 id="u-regles">Les règles qui s\'appliquent ici</h2>' .
            $regles .
            ($docs !== '' ? '<h3>À télécharger</h3><ul class="docs-u">' . $docs . '</ul>' : '') .
            '</section>';
    }
    $s .=
        '<section class="depot-u" aria-labelledby="u-depot"><h2 id="u-depot">Déposer une demande</h2>' .
        ($r['guichet'] !== ''
            ? '<p><a class="btn" href="' .
                h($r['guichet']) .
                '" rel="noopener">Déposer en ligne</a></p><p class="note">' .
                h($r['guichet_nom'] !== '' ? $r['guichet_nom'] : 'Le guichet en ligne des autorisations d\'urbanisme') .
                ' : ce lien sort du site de la commune.</p>'
            : '') .
        '<p>' .
        ($r['guichet'] !== '' ? 'Ou en mairie' : 'En mairie') .
        ', aux heures d\'ouverture, ou par courrier recommandé. <a href="' .
        chemin('mairie') .
        '">Horaires et adresse</a>' .
        (moduleActif('rendezvous') ? ' ou <a href="' . chemin('rendez-vous') . '">Prendre rendez-vous</a>' : '') .
        '</p>' .
        ($r['mot'] !== '' ? '<div class="texte">' . texte($r['mot']) . '</div>' : '') .
        '</section><section class="quoi-u" aria-labelledby="u-quoi"><h2 id="u-quoi">Quelle autorisation pour quels travaux ?</h2><ul class="fiches-d">';
    foreach (AUTORISATIONS as $numero => [$titre, $quoi, $delai]) {
        $s .=
            '<li><h3>' .
            $titre .
            '</h3><p>' .
            $quoi .
            '</p><p class="delai-u">Réponse : ' .
            mb_strtolower(mb_substr($delai, 0, 1)) .
            mb_substr($delai, 1) .
            '.</p><p class="suites"><a href="' .
            ficheOfficielle($numero) .
            '" rel="noopener">La fiche officielle</a></p></li>';
    }
    $s .=
        '</ul><p class="note">Ce sont les délais de base : ils s\'allongent dans certains secteurs, près d\'un monument historique par exemple, et la fiche officielle donne les seuils exacts. Pour remplir sa demande, l\'État propose <a href="' .
        ficheOfficielle('R52221') .
        '" rel="noopener">un assistant en ligne</a>. <a href="' .
        ficheOfficielle('N319') .
        '" rel="noopener">Toutes les autorisations d\'urbanisme</a>.</p></section></div>';
    page('Urbanisme', $s, '', 'Urbanisme');
}

/** L'écran de la mairie : ce que le site a relevé, le guichet en ligne, le mot de la mairie, les documents à donner. */
function gUrbanisme(bool $post): never
{
    $e = [];
    $r = urbanismeRegle();
    if ($post && champ('faire') === 'relever') {
        $c = urbaLire(true);
        dire(
            $c['essai']
                ? 'Le Géoportail de l\'urbanisme n\'a pas répondu. Le dernier relevé est gardé.'
                : 'Relevé fait.',
        );
        aller('gestion/urbanisme');
    }
    if ($post && champ('faire') === 'retirer') {
        $nom = champ('nom', 30);
        $r['docs'] = array_values(array_filter($r['docs'], fn($d) => $d[0] !== $nom));
        if (count($r['docs']) < count(urbanismeRegle()['docs'])) {
            regler('urbanisme', $r);
            documentRetire($nom);
            dire('Le document est retiré.');
        }
        aller('gestion/urbanisme');
    }
    if ($post) {
        $r =
            [
                'guichet' => champ('guichet', 400),
                'guichet_nom' => champ('guichet_nom', 120),
                'mot' => champ('mot', 2000),
                'auto' => champ('auto') === '1',
            ] + $r;
        if ($r['guichet'] !== '' && !preg_match(LIEN_SUR, $r['guichet'])) {
            $e[] = 'L\'adresse du guichet en ligne doit être complète et commencer par https://.';
        }
        if (!$e && envoye('pdf')) {
            $titre = champ('doc_titre', 120);
            if ($titre === '') {
                $e[] = 'Donnez un titre au document : « Règlement du PLU », « Plan de zonage ».';
            } elseif (count($r['docs']) >= MAX_DOCS_URBA) {
                $e[] = 'Il y a déjà ' . MAX_DOCS_URBA . ' documents : retirez-en un.';
            } elseif ($nouveau = documentDepose('pdf', $titre)) {
                $r['docs'][] = [$nouveau, $titre];
            } else {
                $e[] = 'Ce fichier n\'est pas un document PDF.';
            }
        }
        if (!$e) {
            regler('urbanisme', $r);
            dire('C\'est enregistré.');
            aller('gestion/urbanisme');
        }
        http_response_code(422);
    }
    $c = urbaLire();
    $vu = urbaDocs();
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('urbanisme') .
        '">Voir la page des habitants</a></p><h2>Ce que dit le Géoportail de l\'urbanisme</h2>';
    foreach ($vu as $d) {
        $s .=
            '<p class="air-etat"><span class="pastille-etat bon">' .
            $d['type'] .
            '</span> ' .
            h($d['titre']) .
            ($d['date'] !== '' ? ', version du ' . h(dateFr($d['date'], false)) : '') .
            '</p>';
    }
    if (!$vu) {
        $s .=
            $c['rnu'] === true
                ? '<p class="air-etat"><span class="pastille-etat conseil">RNU</span> Pas de document propre à la commune : règlement national d\'urbanisme.</p>'
                : '<p>Aucun document en vigueur n\'y est publié pour la commune pour le moment.</p>';
    }
    $s .=
        '<p class="note">' .
        ($c['quand']
            ? 'Dernier relevé le ' . h(dateFr(date('Y-m-d', $c['quand']), false)) . '.'
            : 'Aucun relevé pour le moment.') .
        ' Le site redemande une fois par semaine. Si c\'est faux, décochez la case ci-contre et dites-le dans votre mot.</p>' .
        bouton('gestion/urbanisme', 'relever', 'Relever maintenant', 'second') .
        '<h2 class="large">La page des habitants</h2><form method="post" enctype="multipart/form-data" action="' .
        chemin('gestion/urbanisme') .
        '">' .
        champJeton() .
        '<label class="choix"><input type="checkbox" name="auto" value="1"' .
        ($r['auto'] ? ' checked' : '') .
        '> <span><strong>Reprendre ce que dit le Géoportail de l\'urbanisme</strong><small>Le document en vigueur, avec les liens vers son règlement et sa carte.</small></span></label><p><label for="guichet">Adresse du guichet en ligne <span class="facultatif">(facultatif)</span></label><input id="guichet" name="guichet" type="url" maxlength="400" placeholder="https://" value="' .
        h($r['guichet']) .
        '" aria-describedby="g-aide"><small id="g-aide">Celui de votre commune ou de votre communauté de communes, pour déposer une demande sans se déplacer.</small></p><p><label for="guichet_nom">Son nom <span class="facultatif">(facultatif)</span></label><input id="guichet_nom" name="guichet_nom" maxlength="120" value="' .
        h($r['guichet_nom']) .
        '" placeholder="Guichet numérique de la communauté de communes"></p><p><label for="mot">Le mot de la mairie <span class="facultatif">(facultatif)</span></label><textarea id="mot" name="mot" rows="4" maxlength="2000" placeholder="Le service instructeur est celui de la communauté de communes. Permanence urbanisme le mardi, sur rendez-vous.">' .
        h($r['mot']) .
        '</textarea></p><fieldset class="encart-g touche-reglage"><legend>Ajouter un document</legend><p><label for="doc_titre">Titre</label><input id="doc_titre" name="doc_titre" maxlength="120" placeholder="Règlement du PLU"></p><p><label for="pdf">Fichier PDF</label><input id="pdf" name="pdf" type="file" accept="application/pdf"></p></fieldset><p><button>Enregistrer</button></p></form><h2>Documents à télécharger</h2>';
    if ($r['docs']) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Document</th><th scope="col"><span class="cache">Gestes</span></th></tr></thead><tbody>';
        foreach ($r['docs'] as [$doc, $titre]) {
            $o = poidsDocument($doc);
            $s .=
                '<tr><th scope="row">' .
                ($o ? '<a href="' . chemin("document/$doc") . '">' . h($titre) . '</a>' : h($titre)) .
                '<p class="note">' .
                ($o ? 'PDF, ' . poids($o) : 'Fichier manquant') .
                '</p></th><td><form method="post" action="' .
                chemin('gestion/urbanisme') .
                '" class="simple">' .
                champJeton() .
                '<input type="hidden" name="nom" value="' .
                $doc .
                '"><button name="faire" value="retirer" class="second">Retirer</button></form></td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .=
            '<p>Aucun pour le moment. Le règlement et les plans se lisent déjà sur le Géoportail de l\'urbanisme : ajoutez ici ce qui n\'y est pas, ou ce que vous voulez donner directement.</p>';
    }
    g('Urbanisme', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Urbanisme',
    'resume' =>
        'Quel document d\'urbanisme s\'applique, quelle autorisation demander, où déposer sa demande. Le document en vigueur est relevé sur le Géoportail de l\'urbanisme : il ne reste qu\'à donner l\'adresse de votre guichet en ligne.',
    'pictogramme' => '*M3 2.5 21.5 21H3zM6.8 11.8V17.2h5.4z',
    'pages' => ['urbanisme' => ['Urbanisme', pageSeule('urbanisme')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gUrbanisme($post),
    'recherche' => fn(callable $va, string $q) => $va(
        'urbanisme plu plui permis construire declaration prealable travaux zonage terrain certificat demolir amenager carte communale cloture abri extension',
    )
        ? [
            [
                'urbanisme',
                'Urbanisme',
                'Les règles qui s\'appliquent, quelle autorisation demander, où déposer sa demande.',
                'Vie pratique',
            ],
        ]
        : [],
    'documents' => fn() => array_column(
        array_map(fn($d) => [$d[0], 'Urbanisme : ' . $d[1]], urbanismeRegle()['docs']),
        1,
        0,
    ),
];
