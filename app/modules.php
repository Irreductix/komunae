<?php
declare(strict_types=1);
// Les modules : des services en plus, que chaque mairie allume ou non. Un module éteint n'existe ni dans l'espace mairie, ni sur le site.
// Chaque module tient dans son dossier, modules/<clé>/, et se déclare lui-même à la fin de modules/<clé>/module.php :
// son nom, ses pages, son écran de mairie, ses blocs d'accueil. Le cœur ne connaît aucun module par son nom.
// Ce fichier lit ces déclarations, les vérifie et aiguille. Le contrat est décrit pas à pas dans CONTRIBUER.md.

/** Version du contrat entre le cœur et les modules. Un module peut dire celle qu'il attend (clé « contrat ») : trop récente, il est écarté. */
const CONTRAT = 1;

/** Les adresses que le cœur garde pour lui : aucun module ne peut les prendre. */
const ADRESSES_DU_COEUR = [
    'actualites',
    'mairie',
    'conseil',
    'salles',
    'salle',
    'vie-pratique',
    'village',
    'mentions',
    'accessibilite',
    'recherche',
    'gestion',
    'image',
    'document',
    'acte',
    'pv',
    'assets',
    'extension',
    'extensions.css',
    'extensions-gestion.css',
    'couleurs.css',
    'perso.css',
    'sitemap.xml',
    'robots.txt',
    'actualites.xml',
    'agenda.ics',
    'tester',
    'index.php',
];

/** Les écrans que l'espace mairie garde pour lui : aucun module ne peut porter l'un de ces noms. */
const ECRANS_DU_COEUR = [
    'sortir',
    'publier',
    'supprimer',
    'affiche',
    'publications',
    'salle',
    'salles',
    'conseil',
    'pages',
    'photos',
    'apparence',
    'messages',
    'reglages',
    'export',
    'moi',
    'double',
    'comptes',
    'visites',
    'rendu',
    'televerser',
    'sauvegarde',
    'reprise',
    'mode',
    'modules',
    'outils',
    'ouvrir',
    'courriels',
    'securite',
    'documents',
    'blocs',
    'etat',
    'pas',
    'acces',
    'oubli',
    'secours',
    'code',
    'confirmer',
    'partage',
    'contenus',
    'sites',
    'apercus',
];

/**
 * Les emplacements : des endroits des pages du cœur où un module peut ajouter quelque chose.
 * « haut » : au-dessus de l'en-tête de chaque page. « accueil » : sur l'accueil, sous les touches.
 * « souci » : dans l'encart « Une question, un souci dans la rue ? » de l'accueil, à la place du renvoi vers la mairie.
 * « conseil » : sur la page du conseil municipal. « mentions » : dans les mentions légales.
 */
const EMPLACEMENTS = ['haut', 'accueil', 'souci', 'conseil', 'mentions'];

/** Ce qu'un module peut déclarer, et la valeur retenue quand il ne dit rien. « nom » et « resume » sont obligatoires. */
const DECLARATION = [
    'pictogramme' => '', //   son dessin, écrit comme ceux de app/icones.php
    'pages' => [], //         ses pages publiques : adresse => [nom du lien ou null, fonction(array $suite, bool $post)]
    'gestion' => null, //     son écran dans l'espace mairie : fonction(?int $id, string $suite, bool $post)
    'blocs' => [], //         ses blocs pour l'accueil : clé => [nom dans Apparence, fonction qui rend le HTML]
    'recherche' => null, //   fonction(callable $va, string $q) : ce qu'il a à proposer à la recherche du site
    'attente' => null, //     fonction() : combien de choses attendent un geste de la mairie (pastille du menu)
    'a_faire' => null, //     fonction() : lignes pour le bureau de l'espace mairie, [adresse, texte, précision]
    'documents' => null, //   fonction() : les documents PDF dont il se sert, nom du fichier => où
    'chaque_jour' => null, // fonction() : son ménage quotidien ; rend le nombre de choses effacées
    'emplacements' => [], //  nom d'un emplacement => fonction qui rend le HTML
    'marqueurs' => [], //     mot à écrire entre crochets dans un texte => fonction qui rend le HTML
    'editeur' => [], //       boutons en plus dans l'éditeur de texte : [[nom, texte inséré], …]
    'base' => [], //          ses tables : numéro de version => SQL, joué une seule fois chacun
    'd_office' => false, //   allumé sur un site neuf
    'contrat' => CONTRAT,
];

/* ====================== Le registre ====================== */

/** Lit les déclarations de tous les modules présents. Un module mal écrit est écarté, avec sa raison : il ne casse pas le site. */
function registreModules(): array
{
    static $r = null;
    if ($r !== null) {
        return $r;
    }
    $r = ['bons' => [], 'defauts' => []];
    [$pages, $blocs, $marqueurs] = [[], [], []];
    foreach (glob(RACINE . '/modules/*/module.php') ?: [] as $f) {
        $cle = basename(dirname($f));
        try {
            if (!preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $cle) || str_starts_with($cle, 'theme-')) {
                throw new RuntimeException(
                    'le nom de son dossier doit être en minuscules, sans espace ni accent, et ne pas commencer par « theme- »',
                );
            }
            if (in_array($cle, ECRANS_DU_COEUR, true)) {
                throw new RuntimeException('le nom de son dossier est déjà celui d\'un écran de l\'espace mairie');
            }
            $r['bons'][$cle] = verifierModule(chargerExtension($f), $pages, $blocs, $marqueurs);
        } catch (Throwable $e) {
            $r['defauts'][$cle] =
                $e instanceof RuntimeException ? $e->getMessage() : 'son code s\'arrête sur une erreur';
            error_log("Module $cle écarté : " . $e->getMessage());
        }
    }
    uasort($r['bons'], fn($a, $b) => slug($a['nom']) <=> slug($b['nom']));
    return $r;
}

/** Vérifie une déclaration et la complète. Refuse ce qui prendrait la place du cœur ou d'un autre module. */
function verifierModule(mixed $d, array &$pages, array &$blocs, array &$marqueurs): array
{
    $non = fn(string $pourquoi) => throw new RuntimeException($pourquoi);
    if (!is_array($d)) {
        $non('module.php doit se terminer par « return [ … ]; »');
    }
    foreach (['nom', 'resume'] as $k) {
        if (!is_string($d[$k] ?? null) || trim($d[$k]) === '') {
            $non("il manque « $k » dans sa déclaration");
        }
    }
    if ($inconnues = array_diff_key($d, DECLARATION, ['nom' => 1, 'resume' => 1])) {
        $non('sa déclaration contient une clé inconnue : « ' . array_key_first($inconnues) . ' »');
    }
    $d += DECLARATION;
    if (!is_int($d['contrat']) || $d['contrat'] > CONTRAT) {
        $non('il est écrit pour une version plus récente du logiciel');
    }
    if (!is_string($d['pictogramme']) || !preg_match('~^[*MmLlHhVvZz0-9 .,|-]*$~D', $d['pictogramme'])) {
        $non('son pictogramme n\'est pas un tracé');
    }
    foreach (['gestion', 'recherche', 'attente', 'a_faire', 'documents', 'chaque_jour'] as $k) {
        if ($d[$k] !== null && !is_callable($d[$k])) {
            $non("« $k » ne désigne pas une fonction");
        }
    }
    foreach (['pages', 'blocs', 'emplacements', 'marqueurs', 'editeur', 'base'] as $k) {
        if (!is_array($d[$k])) {
            $non("« $k » doit être une liste");
        }
    }
    foreach ($d['pages'] as $adresse => $p) {
        if (!is_string($adresse) || !preg_match('/^[a-z0-9][a-z0-9.-]{1,40}$/D', $adresse)) {
            $non("l'adresse « $adresse » n'est pas permise : minuscules, chiffres, tirets et points seulement");
        }
        if (in_array($adresse, ADRESSES_DU_COEUR, true) || isset($pages[$adresse])) {
            $non("l'adresse « $adresse » est déjà prise");
        }
        if (!is_array($p) || !(is_string($p[0] ?? null) || ($p[0] ?? null) === null) || !is_callable($p[1] ?? null)) {
            $non("la page « $adresse » doit s'écrire [nom du lien ou null, fonction]");
        }
    }
    foreach ($d['blocs'] as $cle => $b) {
        if (
            !is_string($cle) ||
            !preg_match('/^[a-z][a-z0-9-]{1,30}$/D', $cle) ||
            isset(SECTIONS[$cle]) ||
            isset($blocs[$cle])
        ) {
            $non("la clé de bloc « $cle » est déjà prise ou mal écrite");
        }
        if (!is_array($b) || !is_string($b[0] ?? null) || !is_callable($b[1] ?? null)) {
            $non("le bloc « $cle » doit s'écrire [nom, fonction]");
        }
    }
    foreach ($d['emplacements'] as $nom => $f) {
        if (!in_array($nom, EMPLACEMENTS, true) || !is_callable($f)) {
            $non("l'emplacement « $nom » n'existe pas, ou ne désigne pas une fonction");
        }
    }
    foreach ($d['marqueurs'] as $mot => $f) {
        if (
            !is_string($mot) ||
            !preg_match('/^[a-z][a-z-]{1,30}$/D', $mot) ||
            isset($marqueurs[$mot]) ||
            !is_callable($f)
        ) {
            $non("le marqueur « $mot » est déjà pris, mal écrit, ou ne désigne pas une fonction");
        }
    }
    foreach ($d['editeur'] as $b) {
        if (!is_array($b) || !is_string($b[0] ?? null) || !is_string($b[1] ?? null)) {
            $non('un bouton d\'éditeur doit s\'écrire [nom, texte inséré]');
        }
    }
    foreach ($d['base'] as $n => $sql) {
        if (!is_int($n) || $n < 1 || !is_string($sql)) {
            $non('« base » doit s\'écrire [1 => "CREATE TABLE …", 2 => …]');
        }
    }
    // tout est bon : ses adresses, ses blocs et ses marqueurs sont pris
    $pages += $d['pages'];
    $blocs += $d['blocs'];
    $marqueurs += $d['marqueurs'];
    return ['d_office' => (bool) $d['d_office']] + $d;
}

/** Tous les modules présents et bien écrits : clé => déclaration, rangés par nom. */
function modules(): array
{
    return registreModules()['bons'];
}

/** Les modules écartés : clé => raison. La page Modules les montre à la mairie. */
function modulesEnDefaut(): array
{
    return registreModules()['defauts'];
}

/** Les modules allumés. Le réglage garde son premier nom, « outils » : les sauvegardes faites avant le renommage restent lisibles. */
function modulesAllumes(bool $relire = false): array
{
    static $vus = []; // relu une fois par site et par demande : la question est posée des dizaines de fois par page
    if ($relire) {
        unset($vus[donnees()]);
    }
    return $vus[donnees()] ??= array_values(array_intersect((array) reglage('outils', []), array_keys(modules())));
}

function moduleActif(string $cle): bool
{
    return in_array($cle, modulesAllumes(), true);
}

/** Allume ou éteint un module, et crée ses tables s'il en a. */
function allumerModule(string $cle, bool $allume): void
{
    if (!isset(modules()[$cle])) {
        return;
    }
    if ($allume) {
        baseDuModule($cle);
    }
    modifierReglage('outils', function ($l) use ($cle, $allume) {
        $l = array_values(array_diff((array) $l, [$cle]));
        return $allume ? [...$l, $cle] : $l;
    });
    modulesAllumes(true);
}

/** Les modules allumés d'office sur un site neuf. */
function modulesDOffice(): array
{
    return array_keys(array_filter(modules(), fn($m) => $m['d_office']));
}

/** Joue les étapes de base qu'un module n'a pas encore jouées sur ce site. Chaque étape ne passe qu'une fois. */
function baseDuModule(string $cle): void
{
    $etapes = modules()[$cle]['base'] ?? [];
    ksort($etapes);
    foreach ($etapes as $n => $sql) {
        $faites = (array) reglage('bases_modules', []);
        if ($n > ($faites[$cle] ?? 0)) {
            bd()->exec($sql);
            regler('bases_modules', [$cle => $n] + $faites);
        }
    }
}

/** Les pages que les modules allumés ouvrent aux habitants : adresse => nom du lien. Elles vont d'elles-mêmes au pied de page et au plan du site. */
function pagesModules(): array
{
    $l = [];
    foreach (modulesAllumes() as $cle) {
        foreach (modules()[$cle]['pages'] as $adresse => [$lien]) {
            if ($lien !== null) {
                $l[$adresse] = $lien;
            }
        }
    }
    return $l;
}

/** Le module qui tient cette adresse, allumé ou non, ou null si elle n'est à aucun. */
function moduleDeLaPage(string $adresse): ?string
{
    foreach (modules() as $cle => $m) {
        if (isset($m['pages'][$adresse])) {
            return $cle;
        }
    }
    return null;
}

/** Vrai si cette adresse mène à la page d'un module éteint : un lien vers elle ne doit pas s'afficher. */
function pageEteinte(string $adresse): bool
{
    $m = moduleDeLaPage($adresse);
    return $m !== null && !moduleActif($m);
}

/** Ce que les modules allumés ajoutent à un emplacement d'une page du cœur. */
function emplacement(string $nom): string
{
    $s = '';
    foreach (modulesAllumes() as $cle) {
        if ($f = modules()[$cle]['emplacements'][$nom] ?? null) {
            $s .= sansCasser($cle, fn() => (string) $f());
        }
    }
    return $s;
}

/** Les blocs d'accueil de tous les modules : clé => [nom, fonction, module]. */
function blocsDesModules(): array
{
    $l = [];
    foreach (modules() as $cle => $m) {
        foreach ($m['blocs'] as $k => [$nom, $f]) {
            $l[$k] = [$nom, $f, $cle];
        }
    }
    return $l;
}

/**
 * Un marqueur écrit seul sur sa ligne dans un texte, comme [se-soigner] : rend ce que son module affiche à cet endroit,
 * une chaîne vide si ce module est éteint, et null si aucun module ne connaît ce mot.
 */
function marqueurModule(string $mot): ?string
{
    foreach (modules() as $cle => $m) {
        if (isset($m['marqueurs'][$mot])) {
            return moduleActif($cle) ? sansCasser($cle, fn() => (string) $m['marqueurs'][$mot]()) : '';
        }
    }
    return null;
}

/** Tous les marqueurs que les modules connaissent, allumés ou non : un résumé de page ne doit en garder aucun. */
function marqueursDesModules(): array
{
    return array_merge(...array_values(array_map(fn($m) => array_keys($m['marqueurs']), modules())) ?: [[]]);
}

/** Les boutons que les modules allumés ajoutent à l'éditeur de texte, prêts à poser sur la zone de saisie. */
function boutonsEditeur(): string
{
    $l = [];
    foreach (modulesAllumes() as $cle) {
        $l = [...$l, ...modules()[$cle]['editeur']];
    }
    return $l ? ' data-boutons="' . h(json_encode($l, JSON_UNESCAPED_UNICODE)) . '"' : '';
}

/** Ce qui attend un geste de la mairie dans chaque module allumé : module => nombre. Sert à la pastille du menu et à celles de la page Modules. */
function comptesModules(): array
{
    $n = [];
    foreach (modulesAllumes() as $cle) {
        if ($f = modules()[$cle]['attente']) {
            $n[$cle] = sansCasser($cle, fn() => (int) $f(), 0);
        }
    }
    return array_filter($n);
}

/** Ce qui attend dans les modules allumés, pour l'accueil de l'espace mairie : [adresse, texte, précision]. */
function attentesModules(): array
{
    $l = [];
    foreach (modulesAllumes() as $cle) {
        if ($f = modules()[$cle]['a_faire']) {
            $l = [...$l, ...sansCasser($cle, fn() => [...$f()], [])];
        }
    }
    return $l;
}

/** Ce que les modules allumés proposent à la recherche du site : [adresse, titre, résumé, étiquette]. */
function rechercheDesModules(callable $va, string $q): array
{
    $l = [];
    foreach (modulesAllumes() as $cle) {
        if ($f = modules()[$cle]['recherche']) {
            $l = [...$l, ...sansCasser($cle, fn() => [...$f($va, $q)], [])];
        }
    }
    return $l;
}

/** Le ménage quotidien des modules, allumés ou non : un module éteint garde ses données, pas plus longtemps que prévu. Rend le nombre de choses effacées. */
function menageDesModules(): int
{
    $n = 0;
    $bases = (array) reglage('bases_modules', []);
    foreach (modules() as $cle => $m) {
        // un module qui a ses propres tables ne fait le ménage que là où elles existent : là où il a été allumé au moins une fois
        if ($m['chaque_jour'] && (!$m['base'] || isset($bases[$cle]))) {
            try {
                $n += (int) $m['chaque_jour']();
            } catch (Throwable $e) {
                error_log("Ménage du module $cle : " . $e->getMessage());
            }
        }
    }
    return $n;
}

/** Les documents dont un module se sert : nom du fichier => où. L'onglet Documents ne propose pas de les supprimer. */
function documentsDesModules(): array
{
    $l = [];
    foreach (modules() as $cle => $m) {
        if ($m['documents']) {
            $l += sansCasser($cle, fn() => (array) $m['documents'](), []);
        }
    }
    return $l;
}

/* ====================== Pour écrire un module plus vite ====================== */

/** Une page qui se lit, sans rien après son adresse : pageSeule('air') appelle air() quand on demande /air. */
function pageSeule(callable $f): Closure
{
    return fn(array $suite, bool $post) => !$suite && !$post ? $f() : null;
}

/** Une page avec un formulaire, sans rien après son adresse : la fonction reçoit vrai quand le formulaire est envoyé. */
function pageFormulaire(callable $f): Closure
{
    return fn(array $suite, bool $post) => !$suite ? $f($post) : null;
}

/** L'adresse d'un fichier du dossier d'un module (script, image, police) : elle change avec lui, le visiteur a toujours le dernier. */
function fichierModule(string $cle, string $fichier): string
{
    return fixe("extension/$cle/$fichier") . '?v=' . VERSION . '-' . @filemtime(RACINE . "/modules/$cle/$fichier");
}

/**
 * Demande une adresse et rend sa réponse lue comme du JSON, ou null. Délais courts : un visiteur attend peut-être derrière.
 * Sert aux modules qui relèvent des données publiques (air, eau, urbanisme). $max : le poids accepté, en octets.
 */
function releveDistant(string $url, int $max = 1048576): ?array
{
    $essai = PHP_SAPI === 'cli-server'; // sur un poste, les épreuves jouent les services publics en http, à une adresse locale
    $hote = (string) parse_url($url, PHP_URL_HOST);
    if (!preg_match($essai ? '~^https?://~i' : '~^https://~i', $url) || hotePublic($hote, $essai) === null) {
        return null; // en https, vers un serveur d'Internet : jamais un fichier du serveur, jamais une machine du réseau interne
    }
    $corps = '';
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => $essai ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_USERAGENT => 'Komunae/' . VERSION,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXFILESIZE => $max,
        // le poids se compte à l'arrivée, une fois la réponse dépliée : une réponse compressée ne peut pas enfler au-delà de $max
        CURLOPT_WRITEFUNCTION => function ($c, string $bout) use (&$corps, $max): int {
            $corps .= $bout;
            return strlen($corps) > $max ? -1 : strlen($bout);
        },
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($c, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    // 206 : certains services répondent ainsi quand il reste d'autres pages de résultats
    $d =
        curl_exec($c) === true && in_array(curl_getinfo($c, CURLINFO_RESPONSE_CODE), [200, 206], true)
            ? json_decode($corps, true)
            : null;
    return is_array($d) ? $d : null;
}

/**
 * Une copie de données publiques, gardée dans un réglage : ['quand' => instant du relevé, 'essai' => instant du dernier échec, …].
 * $relever($ancienne) va chercher les données et rend ce qu'il faut garder, ou null si le service ne répond pas.
 * La première fois, le relevé se fait tout de suite. Ensuite, quand la copie a plus de $duree secondes, le visiteur reçoit
 * la copie qu'on a, et le relevé se refait après lui avoir répondu : personne n'attend un service lent.
 * Après un échec, on ne redemande pas avant $reessai secondes. $forcer : relever maintenant, quoi qu'il en soit.
 * Nommez la clé « <module>_copie » : une copie ne revient pas d'une sauvegarde, elle se relève de nouveau.
 */
function copieDistante(string $cle, int $duree, callable $relever, bool $forcer = false, int $reessai = 10800): array
{
    // la copie telle qu'elle est gardée ; ses deux instants sont toujours des nombres, même si le réglage a été abîmé
    $lire = function (mixed $v): array {
        $v = is_array($v) ? $v : [];
        return ['quand' => (int) ($v['quand'] ?? 0), 'essai' => (int) ($v['essai'] ?? 0)] + $v;
    };
    $perimee = fn(array $c) => $forcer || (time() - $c['quand'] >= $duree && time() - $c['essai'] >= $reessai);
    $copie = $lire(reglage($cle));
    if (!$perimee($copie)) {
        return $copie;
    }
    $faire = function () use ($cle, $relever, $lire, $perimee): array {
        // un seul prend la main : celui qui note le premier qu'il relève. Cent visiteurs arrivés ensemble ne lancent pas cent relevés.
        $pris = false;
        $ancienne = $lire(
            modifierReglage($cle, function ($v) use ($lire, $perimee, &$pris) {
                $v = $lire($v);
                $pris = $perimee($v);
                return $pris ? ['essai' => time()] + $v : $v;
            }),
        );
        if (!$pris) {
            return $ancienne;
        }
        $neuve = $relever($ancienne);
        $neuve = is_array($neuve) ? ['quand' => time(), 'essai' => 0] + $neuve : ['essai' => time()] + $ancienne;
        regler($cle, $neuve);
        return $neuve;
    };
    if ($forcer || ($copie['quand'] === 0 && $copie['essai'] === 0)) {
        return $faire();
    }
    apresLaReponse("copie:$cle:" . donnees(), $faire);
    return $copie;
}

/** Range le PDF envoyé par un formulaire parmi les documents du site (onglet Documents) et rend son nom, ou null si ce n'en est pas un. */
function documentDepose(string $champ, string $titre): ?string
{
    $t = envoye($champ);
    $nom = $t ? rangerPdf($t) : null;
    if ($nom) {
        faire('INSERT INTO documents (nom, titre, cree) VALUES (?,?,?)', [$nom, $titre, date('c')]);
    }
    return $nom;
}

/** Retire un document dont un module n'a plus besoin. S'il est encore cité dans un texte, il reste parmi les documents. */
function documentRetire(string $nom): void
{
    if (!($f = cheminPdf($nom))) {
        return;
    }
    $m = "%document/$nom%";
    if (
        valeur('SELECT 1 FROM articles WHERE texte LIKE ? UNION ALL SELECT 1 FROM pages WHERE texte LIKE ? LIMIT 1', [
            $m,
            $m,
        ])
    ) {
        return;
    }
    faire('DELETE FROM documents WHERE nom=?', [$nom]);
    @unlink($f);
}

/** Le poids d'un PDF rangé, ou 0 s'il n'est plus là ou n'est pas un document du site. */
function poidsDocument(string $nom): int
{
    return ($f = cheminPdf($nom)) && is_file($f) && valeur('SELECT 1 FROM documents WHERE nom=?', [$nom])
        ? (int) filesize($f)
        : 0;
}

/** Le poids d'un fichier que cet hébergement accepte, en clair : « 20 Mo ». C'est le plus petit de ses deux plafonds. */
function limiteDepot(): string
{
    $octets = function (string $v): int {
        $n = (int) $v;
        return match (strtoupper(substr(trim($v), -1))) {
            'G' => $n << 30,
            'M' => $n << 20,
            'K' => $n << 10,
            default => $n,
        };
    };
    $l = array_filter([$octets((string) ini_get('upload_max_filesize')), $octets((string) ini_get('post_max_size'))]);
    return $l ? poids(min($l)) : 'quelques Mo';
}

/** Coche ou décoche le bloc d'accueil d'un module. $devant : le poser en tête de l'accueil plutôt qu'à la fin. */
function montrerBloc(string $cle, bool $montrer, bool $devant = true): void
{
    modifierReglage('sections', function ($voir) use ($cle, $montrer, $devant) {
        $voir = array_values(array_diff($voir ?? sectionsAccueil(), [$cle]));
        return !$montrer ? $voir : ($devant ? [$cle, ...$voir] : [...$voir, $cle]);
    });
}

/* ====================== Côté habitants ====================== */

/** Appelé avant l'aiguillage ordinaire du site : passe la main au module allumé qui tient cette adresse. S'il ne la traite pas, le cœur continue. */
function siteModules(array $voie, bool $post): void
{
    $cle = moduleDeLaPage($voie[0]);
    if ($cle !== null && moduleActif($cle)) {
        try {
            modules()[$cle]['pages'][$voie[0]][1](array_slice($voie, 1), $post);
        } catch (Throwable $e) {
            erreurDeModule($cle, $e);
            erreur(500, 'Page indisponible', 'Cette page ne répond pas pour le moment. Le reste du site fonctionne.');
        }
    }
}

/** Note l'erreur d'un module au journal du serveur, et défait ce qu'il était en train d'écrire dans la base. */
function erreurDeModule(string $cle, Throwable $e): void
{
    error_log("Module $cle : $e");
    try {
        if (bd()->inTransaction()) {
            bd()->exec('ROLLBACK');
        }
    } catch (Throwable) {
    }
}

/* ====================== Côté mairie ====================== */

/** La page Modules : tous les modules d'un coup d'œil, ceux qui sont allumés d'abord. On en allume un, on l'éteint, on y entre. */
function gModules(bool $post): never
{
    $tous = modules();
    if ($post && isset($tous[($o = champ('module'))])) {
        allumerModule($o, champ('faire') === 'activer');
        noter((champ('faire') === 'activer' ? 'Module activé : ' : 'Module éteint : ') . $tous[$o]['nom']);
        dire(
            champ('faire') === 'activer'
                ? $tous[$o]['nom'] . ' : le module est activé.'
                : $tous[$o]['nom'] . ' : le module est éteint. Ses données sont gardées.',
        );
        aller('gestion/modules');
    }
    $attente = comptesModules();
    $allumes = modulesAllumes();
    $s =
        '<p class="chapo">Allumez seulement ce qui vous sert : un module éteint disparaît du site, sans rien effacer. « Ouvrir » mène à ses réglages et à son usage.</p><ul class="modules">';
    foreach ([...array_intersect(array_keys($tous), $allumes), ...array_diff(array_keys($tous), $allumes)] as $o) {
        ['nom' => $nom, 'resume' => $quoi, 'gestion' => $ecran] = $tous[$o];
        $a = in_array($o, $allumes, true);
        $s .=
            '<li' .
            ($a ? ' class="actif"' : '') .
            '><div class="tete-module"><span class="pastille">' .
            icone($o) .
            '</span><span class="pastille-etat ' .
            ($a ? 'bon">Allumé' : 'eteint">Éteint') .
            '</span></div><h2>' .
            ($a && $ecran ? '<a href="' . chemin("gestion/$o") . '">' . h($nom) . '</a>' : h($nom)) .
            (isset($attente[$o]) ? ' <b>' . $attente[$o] . '<span class="cache"> à traiter</span></b>' : '') .
            '</h2><p>' .
            h($quoi) .
            '</p><form method="post" action="' .
            chemin('gestion/modules') .
            '" class="simple">' .
            champJeton() .
            '<input type="hidden" name="module" value="' .
            $o .
            '">' .
            ($a
                ? ($ecran ? '<a class="btn" href="' . chemin("gestion/$o") . '">Ouvrir</a> ' : '') .
                    '<button name="faire" value="eteindre" class="second">Éteindre</button>'
                : '<button name="faire" value="activer">Activer</button>') .
            '</form></li>';
    }
    $s .= '</ul>';
    if ($defauts = modulesEnDefaut()) {
        $s .=
            '<h2>Modules écartés</h2><p class="note">Ces dossiers sont présents, mais leur module est mal écrit : le site fait comme s\'ils n\'étaient pas là.</p><ul class="defauts-m">';
        foreach ($defauts as $o => $pourquoi) {
            $s .= '<li><strong>' . h($o) . '</strong> : ' . h($pourquoi) . '.</li>';
        }
        $s .= '</ul>';
    }
    g('Modules', $s, 'modules');
}

/** L'écran d'un module dans l'espace mairie. */
function gModule(string $o, ?int $id, string $suite, bool $post): never
{
    $ecran = modules()[$o]['gestion'] ?? null;
    if (!moduleActif($o) || !$ecran) {
        http_response_code(404);
        g(
            'Module éteint',
            '<p>Ce module n\'est pas activé. <a href="' . chemin('gestion/modules') . '">Voir les modules</a></p>',
            'modules',
        );
    }
    try {
        $ecran($id, $suite, $post);
    } catch (Throwable $e) {
        erreurDeModule($o, $e);
        http_response_code(500);
        g(
            'Ce module ne répond pas',
            '<p>L\'écran de ce module s\'est arrêté sur une erreur. Le reste du site n\'est pas touché.</p><p>Si cela se répète, éteignez-le depuis <a href="' .
                chemin('gestion/modules') .
                '">la page Modules</a> et signalez-le à qui l\'a écrit.</p>',
            'modules',
        );
    }
    gErreur(); // l'écran n'a rien affiché pour cette adresse
}
