<?php
declare(strict_types=1);
// Aiguillage : toutes les adresses du site passent ici.

if (PHP_SAPI !== 'cli-server') {
    ini_set('display_errors', '0'); // chez l'hébergeur, une erreur va dans son journal, jamais sur la page : elle montrerait les chemins du serveur
}
require __DIR__ . '/noyau.php';
require RACINE . '/app/vue.php';
require RACINE . '/app/carte.php';
require RACINE . '/app/blocs.php';
require RACINE . '/app/modules.php';
require RACINE . '/app/maj.php';
require RACINE . '/app/diffusion.php';
require RACINE . '/app/sauvegarde.php';
register_shutdown_function('finirLaReponse'); // ce qui a été remis à plus tard : après l'envoi de la page
register_shutdown_function('majDeFond'); // une fois par jour, après l'envoi de la page

$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (
    PHP_SAPI === 'cli-server' &&
    preg_match('~^/(assets|vitrine(/[a-z]+)?)/[a-z0-9.-]+\.(css|js|svg|png|jpg|webp|ico|woff2|txt|json)$~D', $uri) &&
    is_file(RACINE . $uri)
) {
    return false;
}
if (PHP_SAPI !== 'cli-server') {
    $b = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    if ($b !== '' && str_starts_with($uri, $b)) {
        $uri = substr($uri, strlen($b));
    }
}
$voie = explode('/', trim($uri, '/'));
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if (ouvrirSite($voie[0])) {
    array_shift($voie);
    $voie = $voie ?: [''];
} // communauté de communes : le premier mot de l'adresse désigne la commune

set_exception_handler(function (Throwable $e) {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Incident</title><p>Le site a rencontré un problème. Réessayez dans un instant.</p></html>';
});

if ($voie[0] === 'image') {
    servirImage($voie[1] ?? '');
}
if ($voie[0] === 'extension' && count($voie) === 3) {
    servirFichierExtension($voie[1], $voie[2]); // un script, une image ou une police du dossier d'un module ou d'un thème
}
if ($voie[0] === 'extensions.css' || $voie[0] === 'extensions-gestion.css') {
    servirExtensions($voie[0] === 'extensions-gestion.css'); // les feuilles du thème en cours et des modules allumés, réunies
}
if ($voie[0] === 'perso.css') {
    // les règles CSS que la mairie ajoute en mode avancé (Apparence). Servies à part : elles ne peuvent contenir que du style.
    header('Content-Type: text/css; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400');
    exit((string) reglage('css_plus', ''));
}
if ($voie[0] === 'couleurs.css') {
    [$c, $d, $a] = couleursDuSite();
    $essai = array_map(fn($k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '', ['c', 'd', 'a']); // aperçu en direct de la page Apparence
    if (
        preg_match('/^[0-9a-f]{6}$/iD', $essai[0]) &&
        preg_match('/^[0-9a-f]{6}$/iD', $essai[1]) &&
        isset(AMBIANCES[$essai[2]])
    ) {
        [$c, $d, $a] = ["#$essai[0]", "#$essai[1]", $essai[2]];
    }
    header('Content-Type: text/css');
    header('Cache-Control: public, max-age=86400');
    $s = ':root{';
    foreach (palette($c, $d, $a) as $n => $v) {
        $s .= "--$n:$v;";
    }
    $s .= '}img{object-position:var(--fx,50%) var(--fy,50%)}';
    for ($i = 0; $i <= 100; $i += 10) {
        $s .= ".fx-$i{--fx:$i%}.fy-$i{--fy:$i%}";
    }
    exit($s);
}
if ($post && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !$_POST) {
    erreur(413, 'Fichier trop lourd', 'Le fichier envoyé dépasse la taille acceptée par le serveur.');
}
if (!installe()) {
    if (prefixe() !== '') {
        erreur(404, 'Page introuvable', 'Ce site n\'existe pas encore.');
    } // le site d'une commune se crée depuis la console, jamais par son adresse : sans cela, le premier venu s'y ferait un compte
    require RACINE . '/app/installation.php';
    installation($post);
}
$GLOBALS['komunae_voie'] = $voie;
if (!$post && prefixe() === '' && $voie === ['.well-known', 'security.txt']) {
    securiteTxt();
}
if (reglage('https') && !enHttps() && !$post && preg_match('/^[a-z0-9.-]+$/iD', $_SERVER['HTTP_HOST'] ?? '')) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
    exit();
}
if (prefixe() !== '' && reglage('apercu')) {
    require_once RACINE . '/app/vitrine.php';
    gardeApercu($voie, $post);
}
// un aperçu de la vitrine : il se regarde, rien n'y part
elseif (sessionAnnoncee()) {
    demarrerSession(); // seul un compte de la mairie a une session : un visiteur n'en ouvre pas
}
if (reglage('type') === 'vitrine') {
    require RACINE . '/app/vitrine.php';
    vitrine($voie, $post);
}
if (reglage('type') === 'reseau') {
    require RACINE . '/app/reseau.php';
    reseau($voie, $post);
}
if ($voie[0] === 'gestion') {
    require RACINE . '/app/gestion.php';
    gestion(array_slice($voie, 1), $post);
}
require_once RACINE . '/app/public.php';
site($voie, $post);
