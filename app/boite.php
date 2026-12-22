<?php
declare(strict_types=1);
// Envoi des courriels par la boîte aux lettres de la mairie (SMTP). Un courriel parti d'une vraie boîte arrive ;
// celui que l'hébergeur envoie de lui-même finit souvent dans les indésirables.

/**
 * Comment parler au serveur d'envoi : « direct » (chiffré dès le premier mot, port 465) ou « starttls » (chiffré après le bonjour, port 587).
 * Pour l'épreuve seulement, et seulement sur le serveur d'essai de PHP, KOMUNAE_BOITE_ESSAI donne d'autres ports, par exemple « 8091=clair,8092=direct ».
 */
function boiteMode(int $port): ?string
{
    if (PHP_SAPI === 'cli-server' && ($e = getenv('KOMUNAE_BOITE_ESSAI'))) {
        foreach (explode(',', $e) as $x) {
            if (str_starts_with($x, "$port=")) {
                return substr($x, strlen("$port="));
            }
        }
    }
    return [465 => 'direct', 587 => 'starttls'][$port] ?? null;
}
function boiteEssai(int $port): bool
{
    return !in_array($port, [465, 587], true) && boiteMode($port) !== null;
}

/** Lit la réponse du serveur : [code, texte]. Une réponse peut tenir sur plusieurs lignes. */
function boiteLire($f): array
{
    $t = '';
    for ($i = 0; $i < 60; $i++) {
        $l = fgets($f, 2048);
        if ($l === false || $l === '') {
            return [0, $t];
        }
        $t .= $l;
        if (strlen($l) < 4 || $l[3] !== '-') {
            return [(int) substr($l, 0, 3), trim($t)];
        }
    }
    return [0, $t];
}
function boiteDire($f, string $ligne): array
{
    fwrite($f, $ligne . "\r\n");
    return boiteLire($f);
}

/** Ouvre la boîte : la liaison prête à envoyer, ou une phrase qui dit ce qui coince. Le mot de passe n'apparaît jamais dans une erreur. */
function boiteOuvrir(array $b): mixed
{
    $port = (int) ($b['port'] ?? 0);
    $mode = boiteMode($port);
    if ($mode === null) {
        return 'Le port doit être 465 ou 587.';
    }
    $hote = (string) ($b['hote'] ?? '');
    $ip = hotePublic($hote, boiteEssai($port));
    if (!$ip) {
        return "Le serveur « $hote » est introuvable. Vérifiez son nom : il ressemble à smtp.exemple.fr.";
    }
    $sur = !boiteEssai($port);
    $ctx = stream_context_create([
        'ssl' => [
            'peer_name' => $hote,
            'SNI_enabled' => true,
            'verify_peer' => $sur,
            'verify_peer_name' => $sur,
            'allow_self_signed' => !$sur,
        ],
    ]);
    $f = @stream_socket_client(
        ($mode === 'direct' ? 'ssl://' : 'tcp://') . "$ip:$port",
        $n,
        $e,
        10,
        STREAM_CLIENT_CONNECT,
        $ctx,
    );
    if (!$f) {
        return "Le serveur « $hote » ne répond pas sur le port $port. Essayez l'autre port, ou vérifiez le nom du serveur.";
    }
    stream_set_timeout($f, 15);
    $ici = preg_match('/^[a-z0-9.-]+$/iD', (string) parse_url(adresseSite(), PHP_URL_HOST))
        ? parse_url(adresseSite(), PHP_URL_HOST)
        : 'localhost';
    if (boiteLire($f)[0] !== 220) {
        fclose($f);
        return "Le serveur « $hote » n'est pas un serveur d'envoi de courriels.";
    }
    [$c, $dit] = boiteDire($f, "EHLO $ici");
    if ($mode === 'starttls') {
        if (
            $c !== 250 ||
            boiteDire($f, 'STARTTLS')[0] !== 220 ||
            !@stream_socket_enable_crypto($f, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
        ) {
            fclose($f);
            return 'La liaison chiffrée avec le serveur a échoué. Essayez le port 465.';
        }
        [$c, $dit] = boiteDire($f, "EHLO $ici");
    }
    if ($c !== 250) {
        fclose($f);
        return 'Le serveur a répondu : ' . mb_substr($dit, 0, 160);
    }
    $qui = (string) ($b['identifiant'] ?? '');
    $mdp = (string) ($b['mdp'] ?? '');
    if (preg_match('/^250[ -]AUTH\b.*\bPLAIN\b/mi', $dit) || !preg_match('/^250[ -]AUTH\b/mi', $dit)) {
        $c = boiteDire($f, 'AUTH PLAIN ' . base64_encode("\0$qui\0$mdp"))[0];
    } else {
        boiteDire($f, 'AUTH LOGIN');
        boiteDire($f, base64_encode($qui));
        $c = boiteDire($f, base64_encode($mdp))[0];
    }
    if ($c !== 235) {
        fclose($f);
        return 'L\'identifiant ou le mot de passe est refusé par le serveur. Certains fournisseurs demandent un « mot de passe d\'application », à créer dans les réglages de la boîte.';
    }
    return $f;
}

/**
 * Envoie un courriel par la boîte. Rend une chaîne vide si le serveur l'a accepté, sinon la phrase à montrer.
 * La liaison est gardée pendant la visite : quarante lettres aux habitants ne font pas quarante connexions.
 */
function envoyerParBoite(array $b, string $a, string $nom, string $sujet, string $texte, array $plus = []): string
{
    static $f = null,
        $cle = null;
    $de = (string) ($b['adresse'] ?? '');
    if (!courrielValide($de) || !courrielValide($a)) {
        return 'L\'adresse de la boîte ou celle du destinataire n\'est pas valide.';
    }
    if ($f && ($cle !== md5(json_encode($b)) || boiteDire($f, 'RSET')[0] !== 250)) {
        @fclose($f);
        $f = null;
    }
    if (!$f) {
        $f = boiteOuvrir($b);
        if (is_string($f)) {
            $e = $f;
            $f = null;
            return $e;
        }
        $cle = md5(json_encode($b));
    }
    $fin = function (string $e) use (&$f): string {
        @fclose($f);
        $f = null;
        return $e;
    };
    [$c, $dit] = boiteDire($f, "MAIL FROM:<$de>");
    if ($c !== 250) {
        return $fin("Le serveur refuse l'adresse d'expédition $de : " . mb_substr($dit, 0, 120));
    }
    [$c, $dit] = boiteDire($f, "RCPT TO:<$a>");
    if ($c !== 250 && $c !== 251) {
        return $fin('Le serveur refuse ce destinataire : ' . mb_substr($dit, 0, 120));
    }
    if (boiteDire($f, 'DATA')[0] !== 354) {
        return $fin('Le serveur n\'a pas voulu du message.');
    }
    $tetes = [
        'Date' => date('r'),
        'From' => mb_encode_mimeheader($nom, 'UTF-8', 'B', "\r\n") . " <$de>",
        'To' => "<$a>",
        'Subject' => mb_encode_mimeheader($sujet, 'UTF-8', 'B', "\r\n"),
        'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($de, '@'), 1) . '>',
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
        'Auto-Submitted' => 'auto-generated',
    ];
    foreach ($plus as $k => $v) {
        if (preg_match('/^[A-Za-z-]+$/D', (string) $k)) {
            $tetes[$k] = preg_replace('/[\r\n]+/', ' ', (string) $v);
        }
    } // un en-tête en plus ne peut pas en glisser un autre
    $m = '';
    foreach ($tetes as $k => $v) {
        $m .= "$k: $v\r\n";
    }
    $m .= "\r\n" . chunk_split(base64_encode($texte));
    fwrite($f, preg_replace('/^\./m', '..', $m) . ".\r\n"); // un point seul sur une ligne finirait le message
    [$c, $dit] = boiteLire($f);
    return $c === 250 ? '' : $fin('Le serveur a refusé le message : ' . mb_substr($dit, 0, 120));
}
