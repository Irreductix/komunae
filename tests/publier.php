<?php
declare(strict_types=1);
// Module de l'équipe pour publier une version que les sites accepteront.
//
//   php tests/publier.php cle <dossier>
//       Crée komunae-prive.pem et komunae-public.pem. La clé privée signe les versions : gardez-la hors ligne, jamais dans le dépôt.
//       Le contenu de komunae-public.pem se colle dans la constante MAJ_CLE de app/maj.php.
//
//   php tests/publier.php version <komunae-prive.pem> <dossier> <adresse de base> ["ce qui change"]
//       Fabrique komunae-X.Y.Z.zip, installer-komunae.php et version.json dans le dossier. Ils se déposent à l'adresse de base,
//       et l'adresse de version.json se met dans la constante MAJ_ADRESSE de app/maj.php.
if (PHP_SAPI !== 'cli') {
    exit();
}
$r = dirname(__DIR__);
[$quoi, $a, $b, $c, $notes] = array_slice($argv, 1) + [null, null, null, null, ''];
$conf = array_filter(['config' => is_file($f = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf') ? $f : null]);
if ($quoi === 'cle' && $a) {
    // une clé écrasée ne se retrouve pas : tous les sites installés cesseraient de recevoir les nouvelles versions
    if (file_exists("$a/komunae-prive.pem") || file_exists("$a/komunae-public.pem")) {
        exit("Une clé existe déjà dans $a : rien n'a été changé.\n");
    }
    $k =
        openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $conf) ?:
        exit("La clé n'a pas pu être créée : " . openssl_error_string() . "\n");
    openssl_pkey_export($k, $prive, null, $conf) ?:
    exit("La clé n'a pas pu être écrite : " . openssl_error_string() . "\n");
    if (!is_dir($a)) {
        mkdir($a, 0700, true);
    }
    if (
        file_put_contents("$a/komunae-prive.pem", $prive) !== strlen($prive) ||
        !file_put_contents("$a/komunae-public.pem", openssl_pkey_get_details($k)['key'])
    ) {
        exit("La clé n'a pas pu être écrite dans $a.\n");
    }
    exit("Clés écrites dans $a. Gardez komunae-prive.pem hors ligne.\n");
}
if ($quoi === 'version' && $a && $b && $c) {
    preg_match("/const VERSION = '(\\d+\\.\\d+\\.\\d+)';/", (string) file_get_contents("$r/app/noyau.php"), $m) ?:
    exit("Version introuvable dans app/noyau.php.\n");
    if (!is_dir($b)) {
        mkdir($b, 0755, true);
    }
    $zip = "$b/komunae-$m[1].zip";
    $url = rtrim($c, '/') . "/komunae-$m[1].zip";
    // sans passer par une commande : sous Windows, un accent dans le chemin du dossier la ferait échouer
    (function (string $zip) use ($r): void {
        $argv = ['paquet.php', $zip];
        require "$r/tests/paquet.php";
    })($zip);
    if (!is_file($zip)) {
        exit("L'archive n'a pas pu être fabriquée.\n");
    }
    $sha = hash_file('sha256', $zip);
    $cle = openssl_pkey_get_private((string) file_get_contents($a)) ?: exit("Clé privée illisible.\n");
    openssl_sign("komunae\n$m[1]\n$sha\n$url", $signature, $cle, OPENSSL_ALGO_SHA256) ?:
    exit("Signature impossible.\n");
    // l'installateur aussi est signé : qui le propose au téléchargement peut vérifier d'où il vient
    $installateur = hash_file('sha256', "$b/installer-komunae.php");
    openssl_sign("komunae-installateur\n$m[1]\n$installateur", $signatureInst, $cle, OPENSSL_ALGO_SHA256) ?:
    exit("Signature impossible.\n");
    file_put_contents(
        "$b/version.json",
        json_encode(
            [
                'version' => $m[1],
                'archive' => $url,
                'sha256' => $sha,
                'signature' => base64_encode($signature),
                'installateur' => base64_encode($signatureInst),
                'notes' => (string) $notes,
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ),
    );
    echo "Version $m[1] prête dans $b : komunae-$m[1].zip et version.json.\n";
    return;
}
exit(
    "Usage : php tests/publier.php cle <dossier>   ou   php tests/publier.php version <clé privée> <dossier> <adresse de base> [notes]\n"
);
