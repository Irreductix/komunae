<?php
declare(strict_types=1);
// Mises à jour : le site va lire l'annonce de la dernière version, vérifie qu'elle est signée par l'équipe,
// garde une copie de l'ancienne version, puis remplace ses propres fichiers. Les données ne sont jamais touchées.

/** Adresse de l'annonce de la dernière version (version.json). Chaque site installé la garde : elle ne doit jamais cesser de répondre. Vide : rien n'est cherché. */
const MAJ_ADRESSE = 'https://komunae.fr/vitrine/telecharger/version.json';
/** Clé publique de l'équipe, au format PEM. Seule une version signée avec la clé privée correspondante est acceptée. Voir tests/publier.php. */
const MAJ_CLE = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEAh+OOVmAypjPrKrfSnrFh
BY8xd6zyhCVwhQ3Zb8XlMQvPJ4aRC1bamI463TV/83hwhq/PMtGkw8Fetnz3vtYp
FecQCAlyyglMszOLtnu538qgCe27ByYwxfik+I1ZE5qPQ6vjtN+aNcETrl7f8c5G
ZMNNDSHc7ou4B5DjkmPGwCW6z53yKBklyifobz/RW2u3S0wbnKulRO/BtAVmC5g9
c657xNUsKahgCR1z0h0CcPvu6KgNb3t0H8Uz8vskWq87MbGL/wuZXR9cl03iN0/1
HOLUnZCoA9+uiVz7PHg1GmDOzjglgrLtTI4Q9iErkthCvxa6ZwJYhotd7pHN1hs/
h2DGA/DobelihH0fbivjpLq79LKSqOvOpkYlczVyBXQHQ+kt6xZ6w/COaPhcmFYY
mZBRu20uFIVSPsDMtcEzA8wJL5qn+k/TEU5jyfsnapQIPJAe1MGyLT7TnhAhos+P
YnyYZXOddCB/nsgyE8z398hpSXSzOlaOLzzaK8yr630xAgMBAAE=
-----END PUBLIC KEY-----
PEM;
/** Les seuls fichiers qu'une mise à jour a le droit d'écrire. Rien dans donnees/, rien hors du logiciel. */
const MAJ_PERMIS = '~^(index\.php|\.htaccess|(app|donnees|modules|themes)/\.htaccess|app/[a-z0-9-]+\.php|assets/(?![^/]*\.ph)[A-Za-z0-9][A-Za-z0-9.-]*\.(css|js|svg|png|jpg|webp|ico|woff2|txt|json)|(modules|themes)/[a-z][a-z0-9-]{1,30}/[A-Za-z0-9][A-Za-z0-9._-]*\.(php|css|js|svg|png|jpg|webp|woff2|txt|md|json))$~D';
/** Ce qu'une archive doit au moins contenir pour être une version entière. Sans cela, sa mise en place effacerait le cœur du site. */
const MAJ_SOCLE = [
    'index.php',
    'app/entree.php',
    'app/noyau.php',
    'app/base.php',
    'app/vue.php',
    'app/securite.php',
    'app/modules.php',
    'app/themes.php',
    'app/maj.php',
    'app/public.php',
    'app/gestion.php',
    'assets/style.css',
];

/** Les fichiers du logiciel qu'une mise à jour peut remplacer : le cœur, puis chaque module et chaque thème présents. */
function majFichiers(): array
{
    $l = [];
    foreach (['app/*.php', 'assets/*', 'modules/*/*', 'themes/*/*'] as $motif) {
        foreach (array_filter(glob(RACINE . "/$motif") ?: [], 'is_file') as $f) {
            $l[] = substr(str_replace('\\', '/', $f), strlen(str_replace('\\', '/', RACINE)) + 1);
        }
    }
    return $l;
}

/** [adresse de l'annonce, clé publique]. Pour les essais sur un poste, deux variables d'environnement remplacent les constantes. */
function majSource(): array
{
    $essai = (string) getenv('KOMUNAE_MAJ');
    return [
        $essai ?: MAJ_ADRESSE,
        $essai && getenv('KOMUNAE_MAJ_CLE') ? (string) @file_get_contents((string) getenv('KOMUNAE_MAJ_CLE')) : MAJ_CLE,
    ];
}
/** Sur le serveur d'essai de PHP, le dossier est celui d'un développeur : une mise à jour écraserait son travail. Elle n'y est permise que pour les épreuves. */
function majPoste(): bool
{
    return PHP_SAPI === 'cli-server' && !getenv('KOMUNAE_MAJ');
}
function majPrete(): bool
{
    if (majPoste()) {
        return false;
    }
    [$u, $c] = majSource();
    return $u !== '' && $c !== '' && extension_loaded('openssl') && class_exists('ZipArchive');
}
/** Ce que le site sait de ses mises à jour, gardé dans un petit fichier commun à toute l'installation. */
function majEtat(?array $nouveau = null): array
{
    $f = DEPOT . '/maj.json';
    if ($nouveau !== null) {
        @file_put_contents($f, json_encode($nouveau, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
    return (array) json_decode((string) @file_get_contents($f), true) + [
        'auto' => true,
        'vu' => 0,
        'dispo' => null,
        'erreur' => '',
        'installee' => null,
    ];
}
function majTelecharger(string $url, int $max): ?string
{
    $poste = getenv('KOMUNAE_MAJ') && preg_match('~^http://127\.0\.0\.1(:\d+)?/~', $url); // essais : un faux dépôt sur le poste
    if (!$poste && !str_starts_with($url, 'https://')) {
        return null;
    }
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 4,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_PROTOCOLS => $poste ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => $poste ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'Komunae/' . VERSION,
        CURLOPT_MAXFILESIZE => $max,
        CURLOPT_ENCODING => '',
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($c, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $r = curl_exec($c);
    return is_string($r) && curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 && strlen($r) <= $max ? $r : null;
}
/** Vrai si l'annonce est signée par l'équipe. La signature couvre la version, l'empreinte de l'archive et son adresse. */
function majSignee(array $m): bool
{
    foreach (['version', 'archive', 'sha256', 'signature'] as $k) {
        if (!is_string($m[$k] ?? null)) {
            return false;
        }
    }
    if (
        !preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/D', $m['version']) ||
        !preg_match('/^[a-f0-9]{64}$/D', $m['sha256'])
    ) {
        return false;
    }
    $s = base64_decode($m['signature'], true);
    return $s !== false &&
        @openssl_verify("komunae\n$m[version]\n$m[sha256]\n$m[archive]", $s, majSource()[1], OPENSSL_ALGO_SHA256) === 1;
}
/** Va lire l'annonce. Rend la version proposée si elle est plus récente et bien signée, sinon null. */
function majChercher(): ?array
{
    $e = ['vu' => time(), 'dispo' => null, 'erreur' => ''] + majEtat();
    $m = json_decode((string) majTelecharger(majSource()[0], 20000), true);
    if (!is_array($m)) {
        $e['erreur'] = 'L\'annonce des versions ne répond pas.';
    } elseif (!majSignee($m)) {
        $e['erreur'] = 'L\'annonce des versions n\'est pas signée par l\'équipe : elle est refusée.';
    } elseif (version_compare($m['version'], VERSION, '>')) {
        $e['dispo'] = [
            'version' => $m['version'],
            'archive' => $m['archive'],
            'sha256' => $m['sha256'],
            'signature' => $m['signature'],
            'notes' => mb_substr(is_string($m['notes'] ?? null) ? $m['notes'] : '', 0, 600),
        ];
    }
    majEtat($e);
    return $e['dispo'];
}
const MAJ_OCCUPE = 'Une mise à jour est déjà en cours.';
/** Installe la version annoncée. Rend une chaîne vide si tout s'est bien passé, sinon l'explication. Une seule installation à la fois. */
function majInstaller(): string
{
    $v = @fopen(DEPOT . '/maj.attente', 'c');
    if (!$v || !flock($v, LOCK_EX | LOCK_NB)) {
        return MAJ_OCCUPE;
    }
    try {
        return majPoser();
    } finally {
        flock($v, LOCK_UN);
        fclose($v);
    }
}
function majPoser(): string
{
    $e = majEtat();
    $d = $e['dispo'];
    if (!is_array($d) || !majSignee($d) || !version_compare($d['version'], VERSION, '>')) {
        return 'Aucune version à installer.';
    }
    foreach ([RACINE . '/index.php', RACINE . '/app', RACINE . '/assets', RACINE . '/app/noyau.php'] as $f) {
        if (!is_writable($f)) {
            return 'Le site n\'a pas le droit de modifier ses propres fichiers. Demandez à votre hébergeur, ou remplacez à la main les dossiers app, assets, modules et themes et le fichier index.php par ceux de la nouvelle version.';
        }
    }
    $archive = majTelecharger($d['archive'], 8000000);
    if ($archive === null) {
        return 'L\'archive de la nouvelle version ne se télécharge pas. Réessayez plus tard.';
    }
    if (!hash_equals($d['sha256'], hash('sha256', $archive))) {
        return 'L\'archive téléchargée n\'est pas celle que l\'équipe a signée : elle est refusée.';
    }
    $fz = DEPOT . '/maj-' . $d['version'] . '.zip';
    $z = new ZipArchive();
    if (file_put_contents($fz, $archive) === false || $z->open($fz) !== true) {
        @unlink($fz);
        return 'L\'archive de la nouvelle version est illisible.';
    }
    $noms = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = (string) $z->getNameIndex($i);
        if (preg_match('~^(app|assets|donnees|modules|themes)/([a-z][a-z0-9-]{1,30}/)?$~D', $n)) {
            continue;
        }
        if (!preg_match(MAJ_PERMIS, $n)) {
            $z->close();
            @unlink($fz);
            return 'L\'archive contient un fichier inattendu : elle est refusée.';
        }
        $noms[] = $n;
    }
    if (
        array_diff(MAJ_SOCLE, $noms) ||
        !str_contains((string) $z->getFromName('app/noyau.php'), "const VERSION = '$d[version]';")
    ) {
        $z->close();
        @unlink($fz);
        return 'L\'archive est incomplète : elle est refusée.';
    }
    // Copie de l'ancienne version, pour revenir en arrière
    $sauve = DEPOT . '/avant-maj-' . VERSION;
    $anciens = ['index.php', '.htaccess', 'app/.htaccess', 'modules/.htaccess', 'themes/.htaccess', ...majFichiers()];
    foreach ($anciens as $f) {
        if (is_file(RACINE . "/$f")) {
            if (!is_dir(dirname("$sauve/$f"))) {
                mkdir(dirname("$sauve/$f"), 0750, true);
            }
            copy(RACINE . "/$f", "$sauve/$f");
        }
    }
    file_put_contents(DEPOT . '/maj.verrou', (string) time()); // pendant le remplacement, index.php fait patienter les visiteurs
    try {
        foreach ($noms as $n) {
            $c = $z->getFromName($n);
            $cible = RACINE . "/$n";
            if ($c === false) {
                throw new RuntimeException($n);
            }
            if (is_file($cible) && sha1_file($cible) === sha1($c)) {
                continue;
            } // inchangé : on n'y touche pas
            if (
                (!is_dir(dirname($cible)) && !mkdir(dirname($cible), 0755, true)) ||
                file_put_contents("$cible.maj", $c) === false
            ) {
                throw new RuntimeException($n);
            }
            if (
                !@rename("$cible.maj", $cible) &&
                (@file_put_contents($cible, $c) === false || !@unlink("$cible.maj"))
            ) {
                throw new RuntimeException($n);
            } // sous Windows, un fichier en cours d'usage ne se remplace pas : on l'écrit en place
        }
        // Un fichier que la nouvelle version n'a plus ne doit pas rester. Dans modules/ et themes/, seuls les dossiers
        // que l'archive apporte sont nettoyés : un module ou un thème venu d'ailleurs n'est pas touché.
        $apportes = array_unique(
            array_filter(array_map(fn($n) => preg_match('~^((modules|themes)/[^/]+)/~', $n, $m) ? $m[1] : null, $noms)),
        );
        foreach (majFichiers() as $f) {
            $dossier = dirname($f);
            if (!in_array($f, $noms, true) && ($dossier === 'app' || in_array($dossier, $apportes, true))) {
                unlink(RACINE . "/$f");
            }
        }
    } catch (Throwable $x) {
        foreach ($anciens as $f) {
            if (is_file("$sauve/$f")) {
                @copy("$sauve/$f", RACINE . "/$f");
            }
        }
        foreach ($noms as $n) {
            @unlink(RACINE . "/$n.maj");
        }
        $z->close();
        @unlink($fz);
        @unlink(DEPOT . '/maj.verrou');
        error_log('Mise à jour interrompue : ' . $x->getMessage());
        return 'La mise à jour s\'est interrompue. L\'ancienne version est remise en place.';
    }
    $z->close();
    @unlink($fz);
    @unlink(DEPOT . '/maj.verrou');
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    majEtat(
        [
            'dispo' => null,
            'erreur' => '',
            'installee' => ['version' => $d['version'], 'depuis' => VERSION, 'quand' => date('c')],
        ] + $e,
    );
    return '';
}
/** Appelée à la fin de chaque visite, une fois la page envoyée. Une fois par jour, elle regarde s'il y a du nouveau, et l'installe si la mairie l'a permis. */
function majDeFond(): void
{
    if (!majPrete() || @filemtime(DEPOT . '/maj.json') > time() - 86400) {
        return;
    }
    try {
        majEtat(['vu' => time()] + majEtat()); // marque tout de suite le passage : une seule visite s'en charge
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        ignore_user_abort(true);
        set_time_limit(120);
        if (!($d = majChercher()) || !majEtat()['auto']) {
            return;
        }
        $avant = VERSION;
        if (($r = majInstaller()) !== '') {
            if ($r !== MAJ_OCCUPE) {
                majEtat(['erreur' => $r] + majEtat());
            }
            return;
        }
        [$GLOBALS['komunae_donnees'], $GLOBALS['komunae_prefixe']] = [null, null]; // le journal de l'installation, pas celui de la commune visitée
        noter("Mise à jour automatique de la version $avant à la version $d[version]", NOM);
    } catch (Throwable $x) {
        error_log((string) $x);
    }
}
/** La partie « Mises à jour » des Réglages. */
function majBloc(bool $post, string $retour): string
{
    if (prefixe() !== '') {
        return '';
    } // le site d'une commune suit la version de l'installation de sa communauté de communes
    if ($post && str_starts_with($f = champ('faire'), 'maj-') && majPrete()) {
        if ($f === 'maj-auto-oui' || $f === 'maj-auto-non') {
            majEtat(['auto' => $f === 'maj-auto-oui'] + majEtat());
            noter($f === 'maj-auto-oui' ? 'Mises à jour automatiques activées' : 'Mises à jour automatiques arrêtées');
            dire('C\'est noté.');
        }
        if ($f === 'maj-voir') {
            dire(
                ($d = majChercher())
                    ? "La version $d[version] est disponible."
                    : (majEtat()['erreur'] ?:
                    'Votre site est à jour.'),
            );
        }
        if ($f === 'maj-installer') {
            $avant = VERSION;
            $vers = majEtat()['dispo']['version'] ?? '';
            $r = majInstaller();
            if ($r === '') {
                noter("Mise à jour de la version $avant à la version $vers");
            }
            dire(
                $r === ''
                    ? "Le site est passé à la version $vers. L'ancienne est gardée dans le dossier donnees, au cas où."
                    : $r,
            );
        }
        aller("$retour#maj");
    }
    $s = '<h2 id="maj">Mises à jour</h2><p>Ce site utilise la version ' . VERSION . ' de ' . NOM . '.</p>';
    if (!majPrete()) {
        return $s .
            '<p class="note">' .
            (extension_loaded('openssl') && class_exists('ZipArchive')
                ? (majPoste()
                    ? 'Ce site tourne sur un poste d\'essai. Les mises à jour automatiques fonctionnent une fois le site chez un hébergeur.'
                    : 'Les mises à jour automatiques ne sont pas branchées dans cette copie du logiciel. Une nouvelle version s\'installe en remplaçant les dossiers app, assets, modules et themes et le fichier index.php.')
                : 'Ce serveur ne peut pas se mettre à jour seul : il lui manque l\'extension openssl ou zip de PHP.') .
            '</p>';
    }
    $e = majEtat();
    if ($e['erreur']) {
        $s .= '<div class="faute"><p>' . h($e['erreur']) . '</p></div>';
    }
    if ($d = $e['dispo']) {
        $s .=
            '<div class="avant"><h3>La version ' .
            h($d['version']) .
            ' est disponible</h3>' .
            ($d['notes'] !== '' ? '<p>' . nl2br(h($d['notes'])) . '</p>' : '') .
            '<p class="note">Vos textes, vos photos et vos comptes ne sont pas touchés. L\'ancienne version est gardée.</p>' .
            bouton($retour, 'maj-installer', 'Installer la version ' . $d['version']) .
            '</div>';
    } else {
        $s .=
            '<p>' .
            ($e['vu']
                ? 'Dernière vérification le ' .
                    h(dateFr(date('Y-m-d', (int) $e['vu']), false)) .
                    ' : le site est à jour.'
                : 'Aucune vérification pour le moment.') .
            '</p>';
    }
    return $s .
        '<p>' .
        ($e['auto']
            ? 'Les nouvelles versions s\'installent toutes seules, dans la journée qui suit leur sortie.'
            : 'Les nouvelles versions attendent que vous les installiez. Un site qui ne se met pas à jour finit par devenir vulnérable.') .
        '</p><div class="actions">' .
        bouton($retour, 'maj-voir', 'Vérifier maintenant', 'second') .
        bouton(
            $retour,
            $e['auto'] ? 'maj-auto-non' : 'maj-auto-oui',
            $e['auto'] ? 'Ne plus installer toute seule' : 'Installer toute seule',
            'second',
        ) .
        '</div>';
}
