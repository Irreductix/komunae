<?php
declare(strict_types=1);
// Tout ce qui protège le site : la session, les jetons de formulaire, le compte connecté, le journal,
// la limite du nombre d'essais et le refus d'aller lire une adresse du réseau interne.

/** Vrai si le visiteur est en adresse sécurisée, même quand un relais de l'hébergeur est entre lui et le site. */
function enHttps(): bool
{
    return !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true) ||
        (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' &&
            (!relaisDeclares() || relais($_SERVER['REMOTE_ADDR'] ?? '')));
}

/**
 * Les relais dont le site croit les en-têtes X-Forwarded-For et X-Forwarded-Proto, quand l'administrateur du serveur les a nommés
 * dans la variable KOMUNAE_RELAIS : des adresses ou des plages, « 127.0.0.1, 10.0.0.0/24 », ou « aucun ». Vide : rien n'est réglé.
 * Chez un hébergeur du commerce, la mairie ne connaît pas ces adresses, et un refus d'office y ferait tourner le site en rond
 * entre http et https : le réglage se fait donc à la main, sur son propre serveur.
 */
function relaisDeclares(): array
{
    return preg_split('/[\s,]+/', (string) getenv('KOMUNAE_RELAIS'), -1, PREG_SPLIT_NO_EMPTY);
}

/** Vrai si cette adresse est celle d'un relais à croire : un de ceux qui sont déclarés, ou, sans réglage, une adresse de réseau interne. */
function relais(string $ip): bool
{
    if ($l = relaisDeclares()) {
        return (bool) array_filter($l, fn($plage) => dansPlage($ip, $plage));
    }
    return filter_var($ip, FILTER_VALIDATE_IP) &&
        !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/** Vrai si l'adresse est dans la plage : « 10.0.0.0/24 », « 2001:db8::/32 », ou une adresse seule. */
function dansPlage(string $ip, string $plage): bool
{
    [$reseau, $bits] = explode('/', $plage, 2) + [1 => null];
    $a = @inet_pton($ip);
    $b = @inet_pton($reseau);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    $bits ??= (string) (strlen($a) * 8);
    if (!ctype_digit($bits) || (int) $bits > strlen($a) * 8) {
        return false;
    }
    $n = intdiv((int) $bits, 8);
    $reste = (int) $bits % 8;
    return substr($a, 0, $n) === substr($b, 0, $n) &&
        ($reste === 0 || (ord($a[$n]) ^ ord($b[$n])) >> (8 - $reste) === 0);
}

/** Tant que la mairie n'a pas ouvert le site, elle est seule à le voir. Un site d'avant ce réglage est ouvert. */
function enLigne(): bool
{
    return (bool) reglage('en_ligne', true);
}

/**
 * Le nom du biscuit de session. Chaque commune a le sien, limité à ses adresses : être connecté à Verny ne dit rien à Béchy.
 * Avec son préfixe, un site voisin du même domaine ne peut pas poser le biscuit à notre place.
 */
function nomSession(): string
{
    $p = prefixe();
    return $p !== ''
        ? (enHttps() ? '__Secure-' : '') . 'komunae-' . substr($p, 1)
        : (enHttps()
            ? '__Host-komunae'
            : 'komunae');
}

/** Ce que tous les biscuits du site ont en commun : illisibles par un script, jamais envoyés depuis un autre site, limités aux adresses du site. */
function reglagesBiscuit(): array
{
    return [
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => enHttps(),
        'path' => prefixe() === '' ? '/' : html_entity_decode(chemin()),
    ];
}

/** Vrai si le visiteur présente un biscuit de session. Sans lui, personne n'est connecté : inutile d'ouvrir une session pour le vérifier. */
function sessionAnnoncee(): bool
{
    return is_string($_COOKIE[nomSession()] ?? null) && $_COOKIE[nomSession()] !== '';
}

/** Vrai si une session est ouverte et porte quelque chose : un compte, une connexion en cours. */
function sessionVivante(): bool
{
    return session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION);
}

/**
 * Ouvre la session. Elle ne sert qu'aux comptes de la mairie : un visiteur n'en a pas, son jeton de formulaire tient dans un biscuit.
 * Ainsi un robot peut demander cent mille pages sans laisser cent mille fichiers chez l'hébergeur.
 */
function demarrerSession(): void
{
    static $garde = false;
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(nomSession());
    $d = donnees() . '/sessions'; // chez un hébergeur partagé, le dossier commun des sessions peut être lu par les voisins
    if (is_dir($d) || @mkdir($d, 0700, true)) {
        session_save_path($d);
    }
    foreach (
        [
            'use_strict_mode' => '1',
            'use_only_cookies' => '1',
            'use_trans_sid' => '0',
            'gc_maxlifetime' => '43200',
            'gc_probability' => '1',
            'gc_divisor' => '50',
        ]
        as $k => $v
    ) {
        ini_set("session.$k", $v);
    }
    session_set_cookie_params(reglagesBiscuit());
    session_start();
    if (!$garde) {
        $garde = true;
        register_shutdown_function('fermerSession');
    }
}

/** Ferme la session. Vide, elle est effacée : une session ouverte pour rien ne laisse pas de fichier. */
function fermerSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        empty($_SESSION) ? session_destroy() : session_write_close();
    }
}

/** Un secret propre à ce site, tiré au hasard une fois. Il signe ce que le site confie au navigateur d'un visiteur. */
function secretDuSite(): string
{
    $s = reglage('secret');
    if (!is_string($s) || strlen($s) < 32) {
        regler('secret', $s = bin2hex(random_bytes(24)));
    }
    return $s;
}

/** Le jeton qu'un visiteur sans session présente dans son biscuit, ou une chaîne vide. */
function jetonVisiteur(): string
{
    $j = $_COOKIE[nomSession() . '-jeton'] ?? '';
    return is_string($j) && preg_match('/^[a-f0-9]{48}$/D', $j) ? $j : '';
}

/**
 * Le jeton des formulaires : sans lui, aucun envoi n'est accepté. Pour un compte de la mairie, il vit dans sa session.
 * Pour un visiteur, il tient dans un biscuit que le formulaire doit répéter : le serveur ne garde rien.
 * À appeler avant que la page ne parte, comme le fait champJeton() quand on fabrique un formulaire.
 */
function jeton(): string
{
    if (sessionVivante()) {
        return $_SESSION['jeton'] ??= bin2hex(random_bytes(24));
    }
    if (($j = jetonVisiteur()) === '') {
        $j = bin2hex(random_bytes(24));
        setcookie(nomSession() . '-jeton', $j, reglagesBiscuit());
        $_COOKIE[nomSession() . '-jeton'] = $j; // le même pour tous les formulaires de la page
    }
    return $j;
}

/** Dans un aperçu de la vitrine, aucun formulaire ne part : pas de jeton, donc pas de session ni de biscuit pour qui ne fait que regarder. */
function champJeton(): string
{
    return prefixe() !== '' && reglage('apercu') ? '' : '<input type="hidden" name="jeton" value="' . jeton() . '">';
}

/** Lien pour écrire à une adresse donnée par un visiteur : elle ne doit pas pouvoir préremplir le sujet ou le texte du message. */
function ecrireA(string $courriel): string
{
    return 'mailto:' . h(strtr($courriel, ['%' => '%25', '?' => '%3F', '&' => '%26', '#' => '%23']));
}

function verifierJeton(): void
{
    // sans jeton connu de notre côté, rien ne doit passer, pas même un jeton vide
    $j = sessionVivante() ? (string) ($_SESSION['jeton'] ?? '') : jetonVisiteur();
    if ($j === '' || !is_string($_POST['jeton'] ?? null) || !hash_equals($j, $_POST['jeton'])) {
        erreur(403, 'La page a expiré', 'Revenez en arrière, rechargez la page et recommencez.');
    }
}

/** Le compte connecté. La session tombe si l'accès est fermé, si le mot de passe a changé ailleurs, ou après douze heures sans rien faire. */
function compte(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (!sessionAnnoncee()) {
            return null; // pas de biscuit : personne n'est connecté
        }
        demarrerSession();
    }
    if (!isset($_SESSION['compte'])) {
        return null;
    }
    $c = ligne('SELECT id, nom, courriel, role, serie, avance FROM comptes WHERE id=? AND actif=1', [
        $_SESSION['compte'],
    ]);
    if (!$c || (int) $c['serie'] !== (int) ($_SESSION['serie'] ?? 1) || ($_SESSION['vu'] ?? time()) < time() - 43200) {
        unset($_SESSION['compte'], $_SESSION['serie'], $_SESSION['vu']);
        return null;
    }
    $_SESSION['vu'] = time();
    return $c;
}

function responsable(): bool
{
    return (compte()['role'] ?? '') === 'responsable';
}

/** Garde une trace des actions sensibles : qui, quand, quoi. */
function noter(string $quoi, ?string $qui = null): void
{
    faire('DELETE FROM journal WHERE quand < ?', [date('c', time() - 400 * 86400)]);
    faire('INSERT INTO journal (quand, qui, quoi) VALUES (?,?,?)', [
        date('c'),
        $qui ?? (compte()['nom'] ?? ''),
        mb_substr($quoi, 0, 300),
    ]);
}

/**
 * L'adresse du visiteur. Quand la visite arrive par un relais de l'hébergeur (adresse privée), on lit la dernière
 * adresse que ce relais a notée : c'est la seule que le visiteur ne peut pas inventer. Sinon tous les visiteurs
 * auraient la même adresse, et huit essais d'un seul fermeraient la porte à tous.
 */
function adresseVisiteur(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
    if (relais($ip)) {
        foreach (array_reverse(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))) as $x) {
            if (!filter_var($x = trim($x), FILTER_VALIDATE_IP)) {
                break;
            }
            $ip = $x;
            if (!relaisDeclares() || !relais($x)) {
                break;
            } // plusieurs relais déclarés à la suite : on remonte jusqu'au premier qui n'en est pas un
        }
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return inet_ntop(substr(inet_pton($ip), 0, 8) . str_repeat("\0", 8)) . '/64';
    } // en IPv6, une seule box dispose de milliards d'adresses : on compte par réseau
    return $ip;
}

/**
 * L'adresse chiffrée d'un serveur, seulement s'il est sur Internet. Quand le site appelle un serveur que quelqu'un lui désigne
 * (l'ancien site à reprendre, la boîte aux lettres de la mairie), un serveur du réseau interne de l'hébergeur est refusé.
 */
function hotePublic(string $hote, bool $essai = false): ?string
{
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/iD', $hote)) {
        return null;
    } // un nom ordinaire : ni point final, ni tiret en tête, ni lettre accentuée, que deux logiciels pourraient lire de deux façons
    $ips = filter_var($hote, FILTER_VALIDATE_IP) ? [$hote] : (gethostbynamel($hote) ?: []);
    if (!$ips) {
        return null;
    }
    if ($essai) {
        return $ips[0];
    }
    foreach ($ips as $ip) {
        if (
            !filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE,
            )
        ) {
            return null;
        }
        if ((ip2long($ip) & 0xffc00000) === ip2long('100.64.0.0')) {
            return null;
        } // adresses partagées des opérateurs
    }
    return $ips[0];
}

/**
 * L'adresse, vue d'Internet, du fichier témoin du dossier des données : il ne contient aucun secret, et personne ne doit pouvoir le lire.
 * null : le dossier est hors de ce que le serveur publie (variable KOMUNAE_DONNEES), aucune adresse n'y mène.
 */
function adresseTemoin(): ?string
{
    $d = realpath(DEPOT);
    foreach (
        [[RACINE, html_entity_decode(fixe(''))], [(string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/']]
        as [$dossier, $adresse]
    ) {
        $r = $dossier === '' ? false : realpath($dossier);
        if ($d && $r && str_starts_with($d . DIRECTORY_SEPARATOR, rtrim($r, '/\\') . DIRECTORY_SEPARATOR)) {
            $reste = strtr(substr($d, strlen(rtrim($r, '/\\'))), '\\', '/');
            return rtrim($adresse, '/') . implode('/', array_map('rawurlencode', explode('/', $reste))) . '/temoin.txt';
        }
    }
    return null;
}

/** Limite les essais répétés (connexion, formulaires publics). */
function tropDEssais(string $quoi, int $max, int $secondes, ?string $qui = null): bool
{
    $ip = $qui ?? adresseVisiteur();
    faire('DELETE FROM tentatives WHERE quand < ?', [time() - 86400]);
    return valeur('SELECT count(*) FROM tentatives WHERE ip=? AND quoi=? AND quand>?', [
        $ip,
        $quoi,
        time() - $secondes,
    ]) >= $max;
}

/**
 * Compte puis note d'un seul geste : deux demandes arrivées au même instant ne passent pas toutes les deux sous la limite.
 * Chaque règle : [quoi, combien, en combien de secondes, qui]. Rien n'est noté si une seule règle refuse.
 */
function essaiPermis(array ...$regles): bool
{
    bd()->exec('BEGIN IMMEDIATE');
    try {
        foreach ($regles as [$quoi, $max, $secondes, $qui]) {
            if (tropDEssais($quoi, $max, $secondes, $qui)) {
                bd()->exec('ROLLBACK');
                return false;
            }
        }
        foreach ($regles as [$quoi, , , $qui]) {
            noterEssai($quoi, $qui);
        }
        bd()->exec('COMMIT');
        return true;
    } catch (Throwable $e) {
        try {
            bd()->exec('ROLLBACK');
        } catch (Throwable) {
        }
        throw $e;
    }
}

function noterEssai(string $quoi, ?string $qui = null): void
{
    faire('INSERT INTO tentatives VALUES (?,?,?)', [$qui ?? adresseVisiteur(), $quoi, time()]);
}
