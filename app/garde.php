<?php
declare(strict_types=1);
// Avant d'installer, deux portes : la clé d'installation, s'il y en a une, et la preuve que les données sont fermées à Internet.
// nginx ne lit pas le fichier .htaccess, et Apache peut avoir reçu l'ordre de l'ignorer : la base se téléchargerait alors en un clic.

/* ---------- La clé d'installation ---------- */

/**
 * La clé que doit connaître la personne qui installe, ou null si personne n'en a posé. Elle vient de la variable KOMUNAE_CLE,
 * ou du fichier cle-installation.txt du dossier des données, que l'installateur en un fichier écrit lui-même.
 */
function cleInstallation(): ?string
{
    $f = DEPOT . '/cle-installation.txt';
    $c = getenv('KOMUNAE_CLE') ?: (is_file($f) ? (string) file_get_contents($f, false, null, 0, 200) : null);
    return $c === null ? null : trim($c);
}

/** Sans la clé, l'installation ne montre rien et ne crée rien : le premier venu ne peut pas se faire un compte à la place de la mairie. */
function exigerCle(bool $post): void
{
    $cle = cleInstallation();
    if ($cle === null) {
        return;
    }
    if (strlen($cle) < 16) {
        http_response_code(403);
        ecran(
            'La clé est trop courte',
            '<h1>La clé d\'installation est trop courte</h1><p>Il faut 16 signes au moins, tirés au hasard. Corrigez le fichier « donnees/cle-installation.txt », puis rechargez cette page.</p>',
            false,
        );
    }
    if (is_string($_COOKIE['komunae-cle'] ?? null) && hash_equals($cle, $_COOKIE['komunae-cle'])) {
        return;
    }
    $e = [];
    if ($post && champ('etape') === 'cle') {
        if (hash_equals($cle, champ('cle'))) {
            setcookie('komunae-cle', $cle, reglagesBiscuit());
            aller('');
        }
        $e[] = 'Ce n\'est pas la bonne clé. Copiez tout le contenu du fichier, sans espace.';
    }
    http_response_code($e ? 422 : 403);
    ecran(
        'Clé d\'installation',
        '<h1>La clé d\'installation</h1><p class="chapo">Ce site n\'est pas encore créé. Sa clé prouve que vous avez la main sur l\'hébergement.</p>' .
            fautes($e) .
            '<p>Dans le gestionnaire de fichiers de votre hébergeur, ouvrez le dossier « donnees », puis le fichier « cle-installation.txt ». Copiez ce qu\'il contient et collez-le ici.</p><form method="post" action="' .
            chemin() .
            '">' .
            champJeton() .
            '<input type="hidden" name="etape" value="cle"><p><label for="cle">Clé d\'installation</label><input id="cle" name="cle" required autocomplete="off" spellcheck="false" maxlength="200"></p><p><button>Continuer</button></p></form>',
        false,
    ); // sans la vérification du navigateur : sans clé, les adresses du site ne répondent pas encore
}

/** Le site existe : la clé ne sert plus. */
function oublierCle(): void
{
    @unlink(DEPOT . '/cle-installation.txt');
    if (isset($_COOKIE['komunae-cle'])) {
        setcookie('komunae-cle', '', ['expires' => 1] + reglagesBiscuit());
    }
}

/* ---------- Les données fermées à Internet ---------- */

/** Une petite lecture sur ce serveur : [code, texte], sans suivre de renvoi. $vers : l'adresse où se connecter vraiment, au lieu de celle du nom. */
function lireSurPlace(string $url, string $vers): array
{
    $r = '';
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_CONNECT_TO => ["::$vers"],
        CURLOPT_PROXY => '',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_USERAGENT => 'Komunae/' . VERSION,
        // Rien de secret ne part ni ne revient, et le certificat d'un site neuf n'est pas toujours prêt.
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_WRITEFUNCTION => function ($c, string $x) use (&$r): int {
            $r .= $x;
            return strlen($r) > 4096 ? 0 : strlen($x); // au-delà, ce n'est aucun de nos deux petits fichiers
        },
    ]);
    curl_exec($c);
    return [(int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), $r];
}

/**
 * Le site se rend visite et demande le fichier témoin du dossier des données. true : il est lisible par tous. false : il est fermé.
 * null : on ne sait pas, parce que l'hébergeur empêche un site de se joindre lui-même. Pour être sûr de parler au bon serveur,
 * on lui demande d'abord un fichier que tout le monde peut lire : s'il ne vient pas, la réponse sur le témoin ne prouverait rien.
 */
function donneesLisibles(): ?bool
{
    $temoin = adresseTemoin();
    if ($temoin === null) {
        return false; // le dossier est hors de ce que le serveur publie
    }
    if (PHP_SAPI === 'cli-server' || origine() === '') {
        return null; // le serveur d'essai de PHP ne traite qu'une demande à la fois : il ne peut pas se répondre
    }
    $u = parse_url(origine());
    $hote = $u['host'];
    $port = $u['port'] ?? ($u['scheme'] === 'https' ? 443 : 80);
    $essais = [];
    if ($ip = hotePublic($hote)) {
        $essais[] = ["{$u['scheme']}://$hote:$port", "$ip:$port"]; // comme un visiteur, par le nom du site
    }
    $ici = $_SERVER['SERVER_ADDR'] ?? '';
    if (filter_var($ici, FILTER_VALIDATE_IP)) {
        // et de l'intérieur, sans passer par Internet. Derrière un relais, le port annoncé n'est pas toujours celui où le serveur écoute : on essaie aussi le 80.
        $vers = str_contains($ici, ':') ? "[$ici]" : $ici;
        $s = in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true) ? 'http' : 'https';
        $p = (int) ($_SERVER['SERVER_PORT'] ?? 0);
        if ($p > 0) {
            $essais[] = ["$s://$hote:$p", "$vers:$p"];
        }
        $essais[] = ["http://$hote:80", "$vers:80"];
    }
    $public = trim((string) file_get_contents(RACINE . '/assets/favicon.svg'));
    $ferme = null;
    foreach (array_unique($essais, SORT_REGULAR) as [$base, $vers]) {
        [$code, $texte] = lireSurPlace($base . html_entity_decode(fixe('assets/favicon.svg')), $vers);
        if ($code !== 200 || trim($texte) !== $public) {
            continue;
        }
        [$code, $texte] = lireSurPlace($base . $temoin, $vers);
        if ($code === 200 && trim($texte) === 'komunae') {
            return true;
        }
        if ($code > 0 && $code < 500) {
            $ferme = false;
        }
    }
    return $ferme;
}

/**
 * Aucun site ne se crée tant que ses données sont lisibles depuis Internet. Quand le serveur n'a pas pu se vérifier lui-même,
 * il s'en remet au navigateur de la personne qui installe (assets/installation.js) ; sans l'un ni l'autre, rien n'est créé.
 */
function exigerDonneesFermees(): void
{
    $lisibles = donneesLisibles();
    if ($lisibles === true) {
        http_response_code(422);
        ecranArret('donnees');
    }
    if ($lisibles === null && champ('garde') !== 'vue') {
        http_response_code(422);
        ecran(
            'Une vérification manque',
            '<h1>Une vérification manque</h1><p>Avant de créer le site, il faut s\'assurer que le dossier « donnees » est fermé à Internet. Ni ce serveur ni votre navigateur n\'ont pu le vérifier. Rien n\'a été créé.</p><p>Autorisez JavaScript pour cette adresse, puis recommencez.</p><p><a class="btn" href="' .
                chemin() .
                '">Recommencer</a></p>',
        );
    }
}

/** L'installation s'arrête, et dit quoi demander à l'hébergeur, ou quoi écrire dans la configuration de son propre serveur. */
function ecranArret(string $quoi): never
{
    $base = preg_quote(rtrim(html_entity_decode(fixe('')), '/'));
    ecran(
        'Installation arrêtée',
        ($quoi === 'donnees'
            ? '<h1>Ce serveur ne protège pas les données</h1><p class="chapo">Le dossier « donnees » est lisible par tout le monde sur Internet. L\'installation est arrêtée, rien n\'a été créé.</p>'
            : '<h1>Les adresses du site n\'aboutissent pas</h1><p class="chapo">Le serveur ne sait pas ouvrir les pages du site. L\'installation est arrêtée, rien n\'a été créé.</p>') .
            '<h2>Chez un hébergeur</h2><p>Copiez cette phrase et envoyez-la à son support : « Mon site a besoin du fichier .htaccess et du module mod_rewrite. Pouvez-vous les activer ? »</p><p>Vérifiez aussi que le fichier .htaccess de l\'archive a bien été envoyé : certains logiciels cachent les fichiers dont le nom commence par un point.</p>' .
            '<h2>Sur votre propre serveur</h2><p>nginx ne lit pas le fichier .htaccess. Écrivez ceci dans la configuration du site, avant les autres règles « location », puis rechargez nginx :</p><pre>location ~ ^' .
            h($base) .
            '/(app|donnees|demo|tests|modules|themes|exemples)(/|$) { return 403; }' .
            ($quoi === 'donnees'
                ? ''
                : "\n" . 'location ' . h($base) . '/ { try_files $uri ' . h($base) . '/index.php$is_args$args; }') .
            '</pre><p>La configuration complète, pour nginx et pour Apache, est dans la <a href="' .
            DOCUMENTATION .
            '#sur-votre-propre-serveur">documentation</a>.</p><p><a class="btn" href="' .
            chemin() .
            '">Vérifier de nouveau</a></p>',
        false,
    );
}
