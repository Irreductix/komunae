<?php
declare(strict_types=1);
// Fabrique l'archive à donner aux mairies : php tests/paquet.php [chemin/komunae.zip]
// Seulement le logiciel : ni la maquette, ni les essais, ni les données de qui que ce soit.
if (PHP_SAPI !== 'cli') {
    exit();
}
$r = dirname(__DIR__);
$sortie = $argv[1] ?? dirname($r) . '/komunae.zip';
$l = ['index.php', '.htaccess', 'app/.htaccess', 'donnees/.htaccess', 'modules/.htaccess', 'themes/.htaccess'];
foreach (['app/*.php', 'assets/*', 'modules/*/*', 'themes/*/*'] as $m) {
    foreach (array_filter(glob("$r/$m"), 'is_file') as $f) {
        $l[] = substr(str_replace('\\', '/', $f), strlen(str_replace('\\', '/', $r)) + 1);
    }
}
$z = new ZipArchive();
if ($z->open($sortie, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    exit("Impossible d'écrire $sortie\n");
}
foreach ($l as $f) {
    $z->addFile("$r/$f", $f);
    $z->setExternalAttributesName($f, ZipArchive::OPSYS_UNIX, 0100644 << 16);
}
$z->close();
echo count($l) . ' fichiers, ' . round(filesize($sortie) / 1024) . " Ko : $sortie\n";

// L'installateur en un seul fichier : la mairie le dépose chez son hébergeur et l'ouvre dans son navigateur. Il déplie le logiciel à côté de lui, puis s'efface.
$inst = dirname($sortie) . '/installer-komunae.php';
$code = <<<'PHP'
<?php
// Installateur de KOMUNÆ. Déposez ce seul fichier dans le dossier de votre site, puis ouvrez son adresse dans votre navigateur.
$dire = function ($titre, $texte) { header('Content-Type: text/html; charset=utf-8'); echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . $titre . '</title><style>body{font:18px/1.6 system-ui,sans-serif;color:#0b0d12;max-width:42rem;margin:3rem auto;padding:0 1.25rem}h1{font-size:1.9rem;line-height:1.15}</style></head><body><h1>' . $titre . '</h1><p>' . $texte . '</p></body></html>'; exit; };
$d = dirname(__FILE__);
if (PHP_VERSION_ID < 80300) $dire('La version de PHP est trop ancienne', 'Ce serveur utilise PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '. Il faut PHP 8.3 ou plus récent. Dans votre compte chez l\'hébergeur, cherchez « Version de PHP », choisissez 8.4 ou 8.3, puis rechargez cette page.');
if (!class_exists('ZipArchive')) $dire('Il manque une extension de PHP', 'À activer chez votre hébergeur : <strong>zip</strong>. Cherchez « Extensions PHP » dans votre compte, cochez-la, puis rechargez cette page.');
if (is_file($d . '/index.php') || is_dir($d . '/app')) $dire('Un site est déjà installé ici', 'Ce dossier contient déjà un site. Rien n\'a été modifié. Supprimez ce fichier « ' . basename(__FILE__) . ' », ou choisissez un dossier vide.');
if (!is_writable($d)) $dire('Le serveur ne peut rien écrire ici', 'Dans le gestionnaire de fichiers de votre hébergeur, faites un clic droit sur ce dossier, choisissez « Permissions », et mettez 755. Puis rechargez cette page.');
$z = $d . '/komunae-' . bin2hex(random_bytes(6)) . '.zip';
$f = fopen(__FILE__, 'rb');
fseek($f, __COMPILER_HALT_OFFSET__);
file_put_contents($z, base64_decode(stream_get_contents($f)));
fclose($f);
if (hash_file('sha256', $z) !== '@EMPREINTE@') { unlink($z); $dire('Le fichier est arrivé abîmé', 'Le transfert a coupé le fichier en route. Supprimez-le chez l\'hébergeur et déposez-le de nouveau.'); }
// La clé d'installation, écrite avant le logiciel : tant que le site n'est pas créé, lui seul et ce navigateur la connaissent. Le premier venu ne peut pas l'installer à la place de la mairie.
$o = getenv('KOMUNAE_DONNEES') ? getenv('KOMUNAE_DONNEES') : $d . '/donnees';
$c = bin2hex(random_bytes(16));
if ((is_dir($o) || @mkdir($o, 0750, true)) && @file_put_contents($o . '/cle-installation.txt', $c . "\n")) {
    @chmod($o . '/cle-installation.txt', 0600);
    setcookie('komunae-cle', $c, array('path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off'));
}
$a = new ZipArchive();
if ($a->open($z) !== true || !$a->extractTo($d)) { @unlink($z); $dire('Le logiciel n\'a pas pu être déplié', 'La place manque peut-être chez l\'hébergeur. Écrivez à son support : « Mon site ne parvient pas à extraire une archive zip dans son dossier. »'); }
$a->close();
unlink($z);
unlink(__FILE__);
header('Location: ./');
exit;
__halt_compiler();
PHP;
file_put_contents(
    $inst,
    str_replace('@EMPREINTE@', hash_file('sha256', $sortie), $code) . base64_encode(file_get_contents($sortie)),
);
echo 'installateur en un fichier, ' . round(filesize($inst) / 1024) . " Ko : $inst\n";
