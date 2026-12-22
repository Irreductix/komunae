<?php
declare(strict_types=1);
// Les photos du site : comment elles sont rangées à l'arrivée (relues, réécrites, débarrassées de leurs données cachées),
// puis servies en plusieurs tailles et dans le format le plus léger. La photothèque et le rangement des PDF sont ici aussi.
// Une photo est gardée une seule fois, en grand, dans donnees/images. Les vues plus petites sont fabriquées
// à la première demande et rangées dans donnees/images/vues : on peut vider ce dossier, il se refait tout seul.

/** Largeurs servies en plus de l'image entière. Le navigateur prend la plus petite qui suffit à l'écran. */
const LARGEURS = [96, 480, 960];

/** Place qu'une photo occupe dans la page, dite au navigateur pour qu'il choisisse la bonne taille. */
const PLACES = [
    'pleine' => '100vw',
    'moitie' => '(min-width: 62rem) 50vw, 100vw',
    'tiers' => '(min-width: 62rem) 33vw, (min-width: 40rem) 50vw, 100vw',
];

/** Ce serveur sait-il écrire du WebP ? Ce format pèse environ un quart de moins qu'un JPEG, à qualité égale. */
function webpPossible(): bool
{
    return function_exists('imagewebp');
}

/** Adresse d'une photo, entière ou dans une largeur de LARGEURS, dans son format ou en WebP. */
function adresseImage(string $nom, int $largeur = 0, ?string $format = null): string
{
    return chemin('image/' . substr($nom, 0, 16) . ($largeur ? "-$largeur" : '') . '.' . ($format ?? substr($nom, -3)));
}

/** Les largeurs utiles pour une photo large de $l points : jamais plus grand que l'original. */
function largeursUtiles(int $l, int $mini = 480): array
{
    return array_values(array_filter(LARGEURS, fn($x) => $x >= $mini && $x < $l));
}

/** Ce que le navigateur peut choisir : « adresse largeur, adresse largeur ». */
function choixImages(string $nom, int $l, ?string $format = null): string
{
    $s = [];
    foreach (largeursUtiles($l) as $x) {
        $s[] = adresseImage($nom, $x, $format) . " {$x}w";
    }
    $s[] = adresseImage($nom, 0, $format) . " {$l}w";
    return implode(', ', $s);
}

/**
 * Répond à une adresse /image/… : l'originale (abcd.jpg), une vue plus petite (abcd-480.jpg) ou plus légère (abcd-480.webp).
 * Si l'adresse ne désigne rien de servi, la fonction rend la main et la page « introuvable » suit.
 * Tant que le site n'est pas ouvert, ses images ne se montrent qu'à la mairie.
 */
function servirImage(string $demande): void
{
    if (!preg_match('/^([a-f0-9]{16})(?:-(\d{2,3}))?\.(jpg|png|webp)$/D', $demande, $m)) {
        return;
    }
    [$cle, $largeur, $format] = [$m[1], (int) ($m[2] ?? 0), $m[3]];
    $dossier = donnees() . '/images';
    $source = is_file("$dossier/$cle.jpg") ? "$cle.jpg" : (is_file("$dossier/$cle.png") ? "$cle.png" : null);
    if (!$source || ($largeur && !in_array($largeur, LARGEURS, true))) {
        return;
    }
    if ($format !== 'webp' && $format !== substr($source, -3)) {
        return; // une photo ne change pas de format, sauf vers le WebP
    }
    if (!(($ouvert = enLigne()) || compte())) {
        return;
    }
    $f = $largeur || $format === 'webp' ? vueImage($source, $largeur, $format) : "$dossier/$source";
    if (!$f) {
        return;
    }
    header('Content-Type: image/' . ($format === 'jpg' ? 'jpeg' : $format));
    header('Content-Length: ' . filesize($f));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . ($ouvert ? 'public, max-age=31536000, immutable' : 'private, no-store'));
    readfile($f);
    exit();
}

/**
 * Le fichier d'une vue : il est fabriqué s'il n'existe pas encore. Une vue n'est jamais plus grande que l'original.
 * Rend null si ce serveur ne sait pas la fabriquer.
 */
function vueImage(string $source, int $largeur, string $format): ?string
{
    $dossier = donnees() . '/images';
    $vue = "$dossier/vues/" . substr($source, 0, 16) . ($largeur ? "-$largeur" : '') . ".$format";
    if (is_file($vue)) {
        return $vue;
    }
    if ($format === 'webp' && !webpPossible()) {
        return null;
    }
    $t = @getimagesize("$dossier/$source");
    $im = $t ? @imagecreatefromstring((string) file_get_contents("$dossier/$source")) : false;
    if (!$im) {
        return null;
    }
    $l = $largeur && $largeur < $t[0] ? $largeur : $t[0];
    $h = max(1, (int) round(($t[1] * $l) / $t[0]));
    $n = imagecreatetruecolor($l, $h);
    if (str_ends_with($source, '.png')) {
        imagealphablending($n, false); // un blason garde son fond transparent
        imagesavealpha($n, true);
        imagefill($n, 0, 0, imagecolorallocatealpha($n, 0, 0, 0, 127));
    }
    imagecopyresampled($n, $im, 0, 0, 0, 0, $l, $h, $t[0], $t[1]);
    if (!is_dir("$dossier/vues")) {
        @mkdir("$dossier/vues", 0755);
    }
    $attente = $vue . '.' . bin2hex(random_bytes(4)); // écrite à côté puis renommée : personne ne reçoit une image à moitié faite
    $ok = match ($format) {
        'webp' => @imagewebp($n, $attente, 80),
        'png' => @imagepng($n, $attente, 9),
        default => @imagejpeg($n, $attente, 82),
    };
    // un dessin aux bords nets peut peser plus lourd une fois réduit : dans ce cas l'original fait mieux l'affaire
    if ($ok && $format === substr($source, -3) && filesize($attente) >= filesize("$dossier/$source")) {
        $ok = @copy("$dossier/$source", $attente);
    }
    if (!$ok || !@rename($attente, $vue)) {
        @unlink($attente);
        return null;
    }
    return $vue;
}

/**
 * Le chemin d'une image rangée, ou null si ce nom n'est pas celui d'une image du site.
 * Tout nom lu dans la base passe par ici, ou par cheminPdf(), avant de toucher un fichier :
 * une sauvegarde trafiquée ne peut ainsi désigner aucun fichier d'ailleurs.
 */
function cheminImage(mixed $nom): ?string
{
    return is_string($nom) && preg_match('/^[a-f0-9]{16}\.(jpg|png)$/D', $nom) ? donnees() . "/images/$nom" : null;
}

/** Le chemin d'un PDF rangé, ou null si ce nom n'est pas celui d'un document du site. */
function cheminPdf(mixed $nom): ?string
{
    return is_string($nom) && preg_match('/^[a-f0-9]{20}\.pdf$/D', $nom) ? donnees() . "/fichiers/$nom" : null;
}

/** Une photo supprimée emporte ses vues. */
function oublierVues(string $nom): void
{
    if (!cheminImage($nom)) {
        return;
    }
    foreach (glob(donnees() . '/images/vues/' . substr($nom, 0, 16) . '*') ?: [] as $v) {
        @unlink($v);
    }
}

/**
 * Une photo dans une page. Le navigateur choisit la taille qui convient à l'écran et le format le plus léger qu'il sait lire.
 * $place : « pleine », « moitie » ou « tiers » de la largeur de la page (voir PLACES), ou « vignette » pour une petite image de l'espace mairie.
 * $tot : la photo est en haut de la page, elle se charge tout de suite. Les autres attendent que le lecteur arrive à leur hauteur.
 */
function photo(?string $nom, string $alt = '', string $classe = '', string $place = 'moitie', bool $tot = false): string
{
    if (!($chemin = cheminImage($nom)) || !($t = @getimagesize($chemin))) {
        return '';
    }
    if ($p = infoPhoto($nom)) {
        $classe .= ' fx-' . 10 * round($p['fx'] / 10) . ' fy-' . 10 * round($p['fy'] / 10);
    }
    $fin =
        ' alt="' .
        h($alt) .
        '" width="' .
        $t[0] .
        '" height="' .
        $t[1] .
        '"' .
        ($tot ? ' fetchpriority="high"' : ' loading="lazy"') .
        ' decoding="async">';
    $debut = '<img' . (trim($classe) !== '' ? ' class="' . trim($classe) . '"' : '');
    if ($place === 'vignette') {
        return $debut . ' src="' . adresseImage($nom, $t[0] > 480 ? 480 : 0) . '"' . $fin;
    }
    if (!largeursUtiles($t[0]) && !webpPossible()) {
        return $debut . ' src="' . adresseImage($nom) . '"' . $fin;
    }
    $tailles = ' sizes="' . (PLACES[$place] ?? PLACES['moitie']) . '"';
    return '<picture>' .
        (webpPossible()
            ? '<source type="image/webp" srcset="' . choixImages($nom, $t[0], 'webp') . '"' . $tailles . '>'
            : '') .
        $debut .
        ' src="' .
        adresseImage($nom) .
        '" srcset="' .
        choixImages($nom, $t[0]) .
        '"' .
        $tailles .
        $fin .
        '</picture>';
}

/** Une photo dans son cadre : l'image bouge, le cadre et sa tranche restent. */
function vue(?string $nom, string $alt = '', string $place = 'tiers'): string
{
    $p = photo($nom, $alt, '', $place);
    return $p ? '<span class="vue">' . $p . '</span>' : '';
}

/** Toute image est relue puis réécrite : cela retire les données cachées (position GPS) et tout contenu piégé. */
function rangerImage(string $source, int $max = 1600, bool $transparent = false): ?string
{
    $i = @getimagesize($source);
    if (
        !$i ||
        $i[0] * $i[1] > 60_000_000 ||
        !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)
    ) {
        return null;
    }
    $im = @imagecreatefromstring(file_get_contents($source));
    if (!$im) {
        return null;
    }
    if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = @exif_read_data($source)['Orientation'] ?? 1;
        if ($rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0) {
            $im = imagerotate($im, $rot, 0);
        }
    }
    [$l, $h] = [imagesx($im), imagesy($im)];
    $r = min(1, $max / max($l, $h));
    $n = imagecreatetruecolor((int) max(1, $l * $r), (int) max(1, $h * $r));
    if ($transparent) {
        imagealphablending($n, false);
        imagesavealpha($n, true);
        imagefill($n, 0, 0, imagecolorallocatealpha($n, 0, 0, 0, 127));
    } else {
        imagefill($n, 0, 0, imagecolorallocate($n, 255, 255, 255));
    }
    imagecopyresampled($n, $im, 0, 0, 0, 0, imagesx($n), imagesy($n), $l, $h);
    $nom = bin2hex(random_bytes(8)) . ($transparent ? '.png' : '.jpg');
    $ok = $transparent ? imagepng($n, donnees() . "/images/$nom") : imagejpeg($n, donnees() . "/images/$nom", 84);
    return $ok ? $nom : null;
}

function rangerPdf(string $source): ?string
{
    if (@file_get_contents($source, false, null, 0, 5) !== '%PDF-') {
        return null;
    }
    $nom = bin2hex(random_bytes(10)) . '.pdf';
    return copy($source, donnees() . "/fichiers/$nom") ? $nom : null;
}

function envoye(string $champ): ?string
{
    $f = $_FILES[$champ] ?? null;
    return $f && is_string($f['tmp_name']) && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])
        ? $f['tmp_name']
        : null;
}

/** Légende, auteur et point à garder visible quand la photo est recadrée. */
function infoPhoto(?string $fichier): ?array
{
    static $t = [];
    $t[($d = donnees())] ??= array_column(lignes('SELECT * FROM photos'), null, 'fichier');
    return $t[$d][$fichier] ?? null;
}

function garderPhoto(string $fichier, string $legende = '', string $auteur = ''): void
{
    faire('INSERT OR IGNORE INTO photos (fichier, legende, auteur, cree) VALUES (?,?,?,?)', [
        $fichier,
        $legende,
        $auteur,
        date('c'),
    ]);
}

/** Photo reçue d'un formulaire : un nouveau fichier, une photo déjà en ligne, ou aucune. */
function photoRecue(string $champ, ?string $actuelle, array &$e): ?string
{
    if (($_FILES[$champ]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $im = ($t = envoye($champ)) ? rangerImage($t) : null;
        if ($im) {
            garderPhoto($im);
            return $im;
        }
        $e[] = 'Cette photo n\'est pas lisible. Utilisez un fichier JPEG ou PNG.';
        return $actuelle;
    }
    $c = champ($champ . '_choix', 12);
    if ($c === 'aucune') {
        return null;
    }
    return ctype_digit($c) ? valeur('SELECT fichier FROM photos WHERE id=?', [(int) $c]) ?? $actuelle : $actuelle;
}
