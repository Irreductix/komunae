<?php
// Point d'entrée. Ce fichier reste lisible par un PHP très ancien : il vérifie le serveur, puis passe la main à app/entree.php.

$manque = array();
if (PHP_VERSION_ID < 80300) $manque[] = array('La version de PHP est trop ancienne', 'Ce serveur utilise PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '. Il faut PHP 8.3 ou plus récent. Dans votre compte chez l\'hébergeur, cherchez « Version de PHP » ou « Configuration PHP », choisissez 8.4 ou 8.3, puis attendez quelques minutes.');
$absents = array();
foreach (array('pdo_sqlite', 'gd', 'mbstring', 'curl', 'zip', 'fileinfo') as $x) if (!extension_loaded($x)) $absents[] = $x;
if ($absents) $manque[] = array('Il manque ' . (count($absents) > 1 ? 'des extensions' : 'une extension') . ' de PHP', 'À activer : <strong>' . implode(', ', $absents) . '</strong>. Dans votre compte chez l\'hébergeur, cherchez « Extensions PHP » et cochez ' . (count($absents) > 1 ? 'ces noms' : 'ce nom') . '. Si vous ne trouvez pas, copiez cette phrase et envoyez-la au support de l\'hébergeur.');
if (!is_file(dirname(__FILE__) . '/app/entree.php') || !is_file(dirname(__FILE__) . '/assets/style.css') || !is_dir(dirname(__FILE__) . '/modules') || !is_dir(dirname(__FILE__) . '/themes')) $manque[] = array('Il manque des fichiers', 'Les dossiers « app », « assets », « modules » et « themes » doivent être à côté du fichier « index.php ». Envoyez de nouveau tout le contenu de komunae.zip.');
$d = getenv('KOMUNAE_DONNEES') ? getenv('KOMUNAE_DONNEES') : dirname(__FILE__) . '/donnees';
if (!is_dir($d) && !@mkdir($d, 0750, true) || !is_writable($d)) $manque[] = array('Le site ne peut rien enregistrer', 'Le dossier « donnees » est protégé en écriture. Dans le gestionnaire de fichiers, faites un clic droit sur ce dossier, choisissez « Permissions », et mettez 755.');
if (!$manque && is_file($d . '/maj.verrou') && filemtime($d . '/maj.verrou') > time() - 120) {      // une mise à jour remplace les fichiers : on fait patienter quelques secondes
    header('Content-Type: text/html; charset=utf-8', true, 503);
    header('Retry-After: 10');
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="refresh" content="6"><title>Un instant</title></head><body><p>Le site se met à jour. Cette page se recharge toute seule dans quelques secondes.</p></body></html>';
    exit;
}
if ($manque) {
    header('Content-Type: text/html; charset=utf-8', true, 503);
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Encore un réglage</title><style>body{font:18px/1.6 system-ui,sans-serif;color:#0b0d12;max-width:42rem;margin:3rem auto;padding:0 1.25rem}h1{font-size:1.9rem;line-height:1.15}h2{font-size:1.15rem;margin:1.8rem 0 .3rem}p{margin:0}</style></head><body><h1>Encore un réglage chez votre hébergeur</h1><p>Les fichiers sont bien arrivés. Le serveur n\'est pas tout à fait prêt.</p>';
    foreach ($manque as $m) echo '<h2>' . $m[0] . '</h2><p>' . $m[1] . '</p>';
    echo '<h2>Ensuite</h2><p>Rechargez cette page. Quand tout est bon, elle vous demande le nom de votre commune.</p></body></html>';
    exit;
}
return require dirname(__FILE__) . '/app/entree.php';
