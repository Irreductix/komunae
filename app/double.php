<?php
declare(strict_types=1);
// Double authentification : en plus du mot de passe, un code à six chiffres donné par une application du téléphone (norme TOTP).
// Tout est fait ici, sans service extérieur : le calcul du code, et le QR code à scanner.

/* ---------- Codes à six chiffres ---------- */

const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function base32(string $octets): string
{
    $bits = '';
    foreach (str_split($octets) as $o) {
        $bits .= str_pad(decbin(ord($o)), 8, '0', STR_PAD_LEFT);
    }
    return implode('', array_map(fn($b) => BASE32[bindec(str_pad($b, 5, '0'))], str_split($bits, 5)));
}
function debase32(string $texte): string
{
    $bits = '';
    foreach (str_split(strtoupper($texte)) as $c) {
        if (($p = strpos(BASE32, $c)) !== false) {
            $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
        }
    }
    return implode(
        '',
        array_map(fn($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn($b) => strlen($b) === 8)),
    );
}
/** Le code valable pendant la tranche de trente secondes numéro $pas. */
function codeTotp(string $secret, int $pas): string
{
    $h = hash_hmac('sha1', pack('J', $pas), debase32($secret), true);
    $o = ord($h[19]) & 15;
    return str_pad((string) ((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Rend la tranche du code reconnu, ou zéro. On accepte la tranche d'avant et celle d'après : les horloges des téléphones dérivent. */
function pasTotp(string $secret, string $code, int $dernier = 0): int
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        return 0;
    }
    $t = intdiv(time(), 30);
    foreach ([$t, $t - 1, $t + 1] as $pas) {
        if ($pas > $dernier && hash_equals(codeTotp($secret, $pas), $code)) {
            return $pas;
        }
    } // un code déjà servi ne ressert pas
    return 0;
}
/** Vérifie le code de l'application, ou un code de secours à usage unique. */
function secondFacteur(array $c, string $saisi): bool
{
    if ($pas = pasTotp((string) $c['totp'], $saisi, (int) $c['totp_pas'])) {
        faire('UPDATE comptes SET totp_pas=? WHERE id=?', [$pas, $c['id']]);
        return true;
    }
    $e = hash('sha256', strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $saisi)));
    $l = (array) json_decode((string) $c['secours'], true);
    if (strlen($saisi) < 8 || !in_array($e, $l, true)) {
        return false;
    }
    faire('UPDATE comptes SET secours=? WHERE id=?', [json_encode(array_values(array_diff($l, [$e]))), $c['id']]);
    noter('Code de secours utilisé, il en reste ' . (count($l) - 1), $c['nom']);
    return true;
}

/* ---------- QR code (octets, correction d'erreur L, versions 1 à 10) ---------- */

/** Rend la matrice du QR code : une liste de lignes, chaque module à vrai (sombre) ou faux. */
function qrMatrice(string $texte): array
{
    $ecc = [1 => 7, 10, 15, 20, 26, 18, 20, 24, 30, 18];
    $blocs = [1 => 1, 1, 1, 1, 1, 2, 2, 2, 2, 4];
    $brut = [1 => 26, 44, 70, 100, 134, 172, 196, 242, 292, 346];
    $v = 0;
    foreach ($brut as $k => $n) {
        if (strlen($texte) <= $n - $ecc[$k] * $blocs[$k] - ($k < 10 ? 2 : 3)) {
            $v = $k;
            break;
        }
    }
    if (!$v) {
        throw new InvalidArgumentException('Texte trop long pour le QR code.');
    }
    $capacite = $brut[$v] - $ecc[$v] * $blocs[$v];
    // 1. Les données : mode octet, longueur, octets, fin, bourrage
    $bits = '0100' . str_pad(decbin(strlen($texte)), $v < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    foreach (str_split($texte) as $o) {
        $bits .= str_pad(decbin(ord($o)), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', min(4, $capacite * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - (strlen($bits) % 8)) % 8);
    $donnees = array_map('bindec', str_split($bits, 8));
    for ($b = 0xec; count($donnees) < $capacite; $b ^= 0xec ^ 0x11) {
        $donnees[] = $b;
    }
    // 2. Correction d'erreur de Reed-Solomon, bloc par bloc, puis entrelacement
    $fois = function (int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11d);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    };
    $diviseur = array_fill(0, $ecc[$v], 0);
    $diviseur[$ecc[$v] - 1] = 1;
    for ($i = 0, $racine = 1; $i < $ecc[$v]; $i++, $racine = $fois($racine, 2)) {
        for ($j = 0; $j < $ecc[$v]; $j++) {
            $diviseur[$j] = $fois($diviseur[$j], $racine);
            if ($j + 1 < $ecc[$v]) {
                $diviseur[$j] ^= $diviseur[$j + 1];
            }
        }
    }
    $courts = $blocs[$v] - ($brut[$v] % $blocs[$v]);
    $long = intdiv($brut[$v], $blocs[$v]) - $ecc[$v];
    $paquets = [];
    for ($i = 0, $k = 0; $i < $blocs[$v]; $i++) {
        $d = array_slice($donnees, $k, $n = $long + ($i < $courts ? 0 : 1));
        $k += $n;
        $reste = array_fill(0, $ecc[$v], 0);
        foreach ($d as $o) {
            $f = $o ^ array_shift($reste);
            $reste[] = 0;
            foreach ($diviseur as $j => $c) {
                $reste[$j] ^= $fois($c, $f);
            }
        }
        $paquets[] = [$d, $reste];
    }
    $mots = [];
    for ($i = 0; $i <= $long; $i++) {
        foreach ($paquets as [$d]) {
            if (isset($d[$i])) {
                $mots[] = $d[$i];
            }
        }
    }
    for ($i = 0; $i < $ecc[$v]; $i++) {
        foreach ($paquets as [, $r]) {
            $mots[] = $r[$i];
        }
    }
    // 3. La grille : motifs fixes d'abord
    $n = 17 + 4 * $v;
    $m = array_fill(0, $n, array_fill(0, $n, false));
    $fixe = $m;
    $poser = function (int $x, int $y, bool $sombre) use (&$m, &$fixe, $n) {
        if ($x >= 0 && $y >= 0 && $x < $n && $y < $n) {
            $m[$y][$x] = $sombre;
            $fixe[$y][$x] = true;
        }
    };
    for ($i = 0; $i < $n; $i++) {
        $poser(6, $i, $i % 2 === 0);
        $poser($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy));
                $poser($cx + $dx, $cy + $dy, $d !== 2 && $d !== 4);
            }
        }
    }
    $pos = $v === 1 ? [] : ($v < 7 ? [6, $n - 7] : [6, [7 => 22, 24, 26, 28][$v], $n - 7]);
    foreach ($pos as $i => $cy) {
        foreach ($pos as $j => $cx) {
            if (
                ($i === 0 && $j === 0) ||
                ($i === 0 && $j === count($pos) - 1) ||
                ($i === count($pos) - 1 && $j === 0)
            ) {
                continue;
            }
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $poser($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    $format = function (int $masque) use ($poser, $n) {
        $r = $d = (1 << 3) | $masque; // niveau L
        for ($i = 0; $i < 10; $i++) {
            $r = ($r << 1) ^ (($r >> 9) * 0x537);
        }
        $b = (($d << 10) | $r) ^ 0x5412;
        $bit = fn(int $i) => (($b >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $poser(8, $i, $bit($i));
        }
        $poser(8, 7, $bit(6));
        $poser(8, 8, $bit(7));
        $poser(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $poser(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $poser($n - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $poser(8, $n - 15 + $i, $bit($i));
        }
        $poser(8, $n - 8, true);
    };
    $format(0);
    if ($v >= 7) {
        $r = $v;
        for ($i = 0; $i < 12; $i++) {
            $r = ($r << 1) ^ (($r >> 11) * 0x1f25);
        }
        $b = ($v << 12) | $r;
        for ($i = 0; $i < 18; $i++) {
            $s = (($b >> $i) & 1) === 1;
            $poser($n - 11 + ($i % 3), intdiv($i, 3), $s);
            $poser(intdiv($i, 3), $n - 11 + ($i % 3), $s);
        }
    }
    // 4. Les données, en zigzag depuis le coin bas droit
    $i = 0;
    $total = count($mots) * 8;
    for ($droite = $n - 1; $droite >= 1; $droite -= 2) {
        if ($droite === 6) {
            $droite = 5;
        }
        for ($vert = 0; $vert < $n; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $droite - $j;
                $y = (($droite + 1) & 2) === 0 ? $n - 1 - $vert : $vert;
                if (!$fixe[$y][$x] && $i < $total) {
                    $m[$y][$x] = (($mots[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                    $i++;
                }
            }
        }
    }
    // 5. Le masque : on garde celui qui laisse le moins de longues bandes et le meilleur équilibre
    $regles = [
        fn($x, $y) => ($x + $y) % 2 === 0,
        fn($x, $y) => $y % 2 === 0,
        fn($x, $y) => $x % 3 === 0,
        fn($x, $y) => ($x + $y) % 3 === 0,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
        fn($x, $y) => (($x * $y) % 2) + (($x * $y) % 3) === 0,
        fn($x, $y) => ((($x * $y) % 2) + (($x * $y) % 3)) % 2 === 0,
        fn($x, $y) => ((($x + $y) % 2) + (($x * $y) % 3)) % 2 === 0,
    ];
    $meilleur = null;
    $moins = PHP_INT_MAX;
    $base = $m;
    foreach ($regles as $k => $regle) {
        $m = $base;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if (!$fixe[$y][$x] && $regle($x, $y)) {
                    $m[$y][$x] = !$m[$y][$x];
                }
            }
        }
        $format($k);
        $peine = 0;
        $sombres = 0;
        for ($a = 0; $a < $n; $a++) {
            $sombres += count(array_filter($m[$a]));
            foreach ([$m[$a], array_column($m, $a)] as $ligne) {
                for ($x = 1, $suite = 1; $x < $n; $x++) {
                    $suite = $ligne[$x] === $ligne[$x - 1] ? $suite + 1 : 1;
                    if ($suite === 5) {
                        $peine += 3;
                    } elseif ($suite > 5) {
                        $peine++;
                    }
                }
            }
        }
        $peine += 10 * intdiv((int) abs($sombres * 20 - $n * $n * 10), $n * $n);
        if ($peine < $moins) {
            $moins = $peine;
            $meilleur = $m;
        }
    }
    return $meilleur;
}
/** Le QR code en SVG, avec sa marge blanche. Aucune image n'est demandée à un autre site : le secret ne sort pas d'ici. */
function qrSvg(string $texte): string
{
    $m = qrMatrice($texte);
    $n = count($m);
    $d = '';
    foreach ($m as $y => $ligne) {
        foreach ($ligne as $x => $sombre) {
            if ($sombre) {
                $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
            }
        }
    }
    return '<svg class="qr" viewBox="0 0 ' .
        ($n + 8) .
        ' ' .
        ($n + 8) .
        '" role="img" aria-label="QR code à scanner avec votre application de codes" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' .
        $d .
        '"/></svg>';
}

/* ---------- Les écrans ---------- */

/** Après le bon mot de passe, quand le compte a la double authentification : on demande le code avant d'ouvrir la session. */
function attendreCode(array $c): never
{
    demarrerSession();
    $_SESSION['attente'] = ['id' => (int) $c['id'], 'serie' => (int) $c['serie'], 'quand' => time()];
    aller('gestion/code');
}
function saisirCode(bool $post): never
{
    $a = $_SESSION['attente'] ?? null;
    $c =
        $a && $a['quand'] > time() - 600
            ? ligne('SELECT * FROM comptes WHERE id=? AND serie=? AND actif=1 AND totp IS NOT NULL', [
                $a['id'],
                $a['serie'],
            ])
            : null;
    if (!$c) {
        unset($_SESSION['attente']);
        aller('gestion');
    }
    $e = '';
    if ($post) {
        if (tropDEssais('code', 6, 900, 'compte:' . $c['id'])) {
            $e = 'Trop d\'essais. Attendez un quart d\'heure.';
        } elseif (secondFacteur($c, champ('code', 20))) {
            unset($_SESSION['attente']);
            ouvrirSession($c);
            noter('Connexion', $c['nom']);
            aller('gestion');
        } else {
            noterEssai('code', 'compte:' . $c['id']);
            $e = 'Ce code n\'est pas le bon. Attendez le suivant, puis réessayez.';
        }
        http_response_code(422);
    }
    ecran(
        'Votre code',
        '<h1>Votre code à six chiffres</h1><p class="chapo">Ouvrez l\'application de codes de votre téléphone et recopiez le code du moment.</p>' .
            fautes($e ? [$e] : []) .
            '<form method="post" action="' .
            chemin('gestion/code') .
            '">' .
            champJeton() .
            '<p><label for="code">Code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="20" aria-describedby="ac"><small id="ac">Téléphone perdu ? Tapez ici un de vos codes de secours. Sinon, un autre responsable peut retirer la double authentification de votre compte.</small></p><p><button>Entrer</button></p></form><p><a href="' .
            chemin('gestion') .
            '">Revenir à la connexion</a></p>',
    );
}
function gDouble(bool $post): never
{
    $c = ligne('SELECT * FROM comptes WHERE id=?', [compte()['id']]);
    if ($c['courriel'] === PONT) {
        aller('gestion/moi');
    }
    $e = [];
    $bonMdp = function () use ($c, &$e): bool {
        if (tropDEssais('moi', 6, 900, 'compte:' . $c['id'])) {
            $e[] = 'Trop d\'essais. Attendez un quart d\'heure.';
            return false;
        }
        if (password_verify(motDePasseEnvoye('actuel'), $c['mdp'])) {
            return true;
        }
        noterEssai('moi', 'compte:' . $c['id']);
        $e[] = 'Le mot de passe n\'est pas le bon.';
        return false;
    };
    if ($c['totp']) {
        if ($post && $bonMdp()) {
            if (!secondFacteur($c, champ('code', 20))) {
                $e[] = 'Ce code n\'est pas le bon.';
            } else {
                faire("UPDATE comptes SET totp=NULL, totp_pas=0, secours='[]' WHERE id=?", [$c['id']]);
                noter('Double authentification retirée');
                dire('La double authentification est retirée de votre compte.');
                aller('gestion/moi');
            }
        }
        if ($post) {
            http_response_code(422);
        }
        $codes = $_SESSION['codes_secours'] ?? null;
        unset($_SESSION['codes_secours']);
        $s =
            ($codes
                ? '<div class="avant"><h2>Vos codes de secours</h2><p>Notez-les maintenant, sur papier : ils ne seront plus jamais affichés. Chacun remplace une fois le code du téléphone, s\'il est perdu ou en panne.</p><p class="codes">' .
                    implode(' ', array_map(fn($x) => '<code>' . $x . '</code>', $codes)) .
                    '</p></div>'
                : '') .
            '<p class="chapo">La double authentification est active sur votre compte. Il vous reste ' .
            count((array) json_decode($c['secours'], true)) .
            ' codes de secours.</p><h2>La retirer</h2>' .
            fautes($e) .
            '<form method="post" action="' .
            chemin('gestion/double') .
            '" class="etroit">' .
            champJeton() .
            '<p><label for="actuel">Votre mot de passe</label><input id="actuel" name="actuel" type="password" required autocomplete="current-password"></p><p><label for="code">Code du téléphone, ou code de secours</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="20"></p><p><button class="danger">Retirer la double authentification</button></p></form>';
        g('Double authentification', $s, 'moi');
    }
    $secret = $_SESSION['totp_essai'] ??= base32(random_bytes(20));
    if ($post && $bonMdp()) {
        if (!($pas = pasTotp($secret, champ('code', 20)))) {
            $e[] =
                'Ce code n\'est pas le bon. Vérifiez que votre téléphone est à l\'heure, attendez le code suivant, puis réessayez.';
        } else {
            $codes = array_map(fn() => implode('-', str_split(bin2hex(random_bytes(4)), 4)), range(1, 8));
            faire('UPDATE comptes SET totp=?, totp_pas=?, secours=? WHERE id=?', [
                $secret,
                $pas,
                json_encode(array_map(fn($x) => hash('sha256', str_replace('-', '', $x)), $codes)),
                $c['id'],
            ]);
            unset($_SESSION['totp_essai']);
            $_SESSION['codes_secours'] = $codes;
            noter('Double authentification activée');
            dire('La double authentification est active.');
            aller('gestion/double');
        }
    }
    if ($post) {
        http_response_code(422);
    }
    $lien =
        'otpauth://totp/' .
        rawurlencode(NOM . ' ' . reglage('nom') . ':' . $c['courriel']) .
        '?secret=' .
        $secret .
        '&issuer=' .
        rawurlencode(NOM . ' ' . reglage('nom'));
    $s =
        '<p class="chapo">Avec elle, votre mot de passe ne suffit plus : il faut aussi un code que seul votre téléphone connaît. Même volé, votre mot de passe ne sert à rien.</p><div class="deux-colonnes"><div><ol><li>Installez sur votre téléphone une application de codes : Google Authenticator, Microsoft Authenticator, FreeOTP, Aegis, ou celle que vous avez déjà.</li><li>Dans l\'application, ajoutez un compte en scannant ce QR code.</li><li>Recopiez ci-contre le code à six chiffres qu\'elle affiche.</li></ol>' .
        qrSvg($lien) .
        '<p class="note">Vous ne pouvez pas scanner ? Tapez cette clé dans l\'application : <code>' .
        implode(' ', str_split($secret, 4)) .
        '</code>. Sur le téléphone lui-même, <a href="' .
        h($lien) .
        '">ce lien</a> ouvre l\'application.</p></div>' .
        '<form method="post" action="' .
        chemin('gestion/double') .
        '">' .
        champJeton() .
        fautes($e) .
        '<p><label for="actuel">Votre mot de passe</label><input id="actuel" name="actuel" type="password" required autocomplete="current-password"></p><p><label for="code">Code à six chiffres de l\'application</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="8"></p><p><button>Activer</button></p></form></div>';
    g('Double authentification', $s, 'moi');
}
