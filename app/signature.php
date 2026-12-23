<?php
declare(strict_types=1);
// La signature au bas des courriels du site : le blason de la commune, son nom, ses coordonnées, ses horaires.
// Chaque courriel part en deux versions, en texte simple et mis en page : la boîte qui le reçoit montre celle qu'elle sait lire.
// Le blason voyage dans le courriel : rien n'est chargé depuis le site, donc rien n'est bloqué, et personne ne sait quand il est lu.

/** Le nom que porte une image dans le courriel qui la contient. */
const IMAGE_SIGNATURE = 'blason@komunae';

/**
 * Ce que la mairie a réglé, complété par ce qu'on met d'habitude. Chaque valeur est relue :
 * une sauvegarde trafiquée ne peut rien glisser d'autre que du texte, une couleur et le nom d'une image du site.
 */
function signatureReglee(): array
{
    $r = reglage('signature');
    $r = is_array($r) ? $r : [];
    $mot = fn(string $k, int $max) => is_string($r[$k] ?? null) ? mb_substr($r[$k], 0, $max) : '';
    $couleur = deuxCouleurs([$r['couleur'] ?? null, $r['couleur'] ?? null]);
    return [
        'nom' => $mot('nom', 80),
        'lignes' => $mot('lignes', 300),
        'image' => cheminImage($r['image'] ?? null) ? $r['image'] : null,
        'couleur' => $couleur ? $couleur[0] : null,
        'blason' => ($r['blason'] ?? true) === true,
        'coordonnees' => ($r['coordonnees'] ?? true) === true,
        'horaires' => ($r['horaires'] ?? true) === true,
    ];
}

/** Le nom de qui écrit : « Mairie de Béchy », ou celui de la communauté de communes. */
function nomDuSite(): string
{
    return reglage('type') ? (string) reglage('nom') : 'Mairie ' . de((string) reglage('nom'));
}

/** Les horaires en peu de lignes, les jours semblables ensemble : « Lundi et jeudi : 9 h à 12 h ». */
function horairesCourts(mixed $hor): array
{
    $jours = [];
    foreach (JOURS as $i => $j) {
        $plages = array_filter((array) ($hor[$i] ?? []), fn($p) => is_array($p) && isset($p[0], $p[1]));
        if ($plages) {
            $jours[implode(' et ', array_map(fn($p) => heureFr($p[0]) . ' à ' . heureFr($p[1]), $plages))][] = $j;
        }
    }
    $s = [];
    foreach ($jours as $heures => $l) {
        $fin = array_pop($l);
        $s[] = ucfirst($l ? implode(', ', $l) . ' et ' . $fin : $fin) . ' : ' . $heures;
    }
    return $s;
}

/** Tout ce que dit la signature, prêt à être écrit en texte ou mis en page. $s : des réglages à l'essai, pour l'aperçu. */
function signatureDuSite(?array $s = null): array
{
    $s ??= signatureReglee();
    $lignes = array_values(array_filter(array_map('trim', preg_split('/\R/u', $s['lignes']))));
    $commune = !reglage('type');
    $adresse = trim((string) reglage('adresse', ''));
    $ou = implode("\u{a0}", array_filter([reglage('cp', ''), reglage('nom', '')])); // le code postal ne se sépare pas de la commune
    return [
        'nom' => $s['nom'] !== '' ? $s['nom'] : nomDuSite(),
        'lignes' => $lignes,
        'adresse' => $commune && $s['coordonnees'] && $adresse !== '' ? "$adresse, $ou" : '',
        'telephone' => $commune && $s['coordonnees'] ? trim((string) reglage('telephone', '')) : '',
        'courriel' =>
            $commune && $s['coordonnees'] && courrielValide(reglage('courriel', '')) ? reglage('courriel') : '',
        'site' => adresseSite(),
        'horaires' => $commune && $s['horaires'] ? horairesCourts(reglage('horaires')) : [],
        'image' => $s['image'] ?? ($s['blason'] && cheminImage(reglage('blason')) ? reglage('blason') : null),
        'couleur' => lisible($s['couleur'] ?? couleursDuSite()[0]),
    ];
}

/** La signature en texte simple. Le tiret double en tête est l'usage : les messageries savent alors la replier. */
function signatureEnTexte(array $s): string
{
    $l = [$s['nom'], ...$s['lignes'], $s['adresse'], $s['telephone'], $s['courriel'], $s['site'], ...$s['horaires']];
    return "\n\n-- \n" . implode("\n", array_filter($l, fn($x) => $x !== ''));
}

/** Du texte simple dans un courriel mis en page : rien n'y passe sans être échappé, seules les adresses deviennent des liens. */
function texteEnLiens(string $t, string $couleur): string
{
    $s = '';
    $bouts = preg_split(
        '~(https?://[^\s<>"]+|[^\s<>"@:,;()]+@[a-z0-9.-]+\.[a-z]{2,})~iu',
        $t,
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    );
    foreach ($bouts ?: [$t] as $i => $b) {
        if ($i % 2 === 0) {
            $s .= nl2br(h($b), false);
            continue;
        }
        $lien = rtrim($b, '.,;:!?)»');
        $s .=
            '<a href="' .
            h(preg_match('~^https?://~i', $lien) ? $lien : "mailto:$lien") .
            '" style="color:' .
            $couleur .
            ';text-decoration:underline;word-break:break-word;overflow-wrap:anywhere">' .
            h($lien) .
            '</a>' .
            h(substr($b, strlen($lien)));
    }
    return $s;
}

/** La taille à laquelle l'image s'affiche. Un blason se pose à gauche du nom ; un logo tout en longueur se pose au-dessus. */
function tailleSignature(string $chemin): ?array
{
    $t = @getimagesize($chemin);
    if (!$t || $t[0] < 1 || $t[1] < 1) {
        return null;
    }
    $long = $t[0] / $t[1] > 1.8;
    $k = min(($long ? 190 : 84) / $t[0], ($long ? 64 : 84) / $t[1], 1);
    return ['l' => max(1, (int) round($t[0] * $k)), 'h' => max(1, (int) round($t[1] * $k)), 'long' => $long];
}

/** L'image de la signature, réduite à deux fois sa taille d'affichage pour rester nette. null : pas d'image lisible. */
function imageSignature(?string $nom): ?array
{
    $chemin = cheminImage($nom);
    if (!$chemin || !is_file($chemin) || !($t = tailleSignature($chemin))) {
        return null;
    }
    $format = substr($chemin, -3);
    $vue = vueImage($nom, $t['l'] * 2, $format) ?? $chemin;
    $octets = @file_get_contents($vue);
    return $octets ? $t + ['type' => $format === 'jpg' ? 'image/jpeg' : 'image/png', 'octets' => $octets] : null;
}

/**
 * Le courriel mis en page. Les messageries ne lisent ni feuille de style ni mise en page moderne :
 * des tableaux et des styles écrits sur place, c'est la seule écriture que toutes comprennent.
 * $source : l'adresse de l'image, « cid:… » dans un courriel, l'image elle-même dans l'aperçu.
 */
function courrielEnPage(string $texte, array $s, ?array $image, string $source, string $note): string
{
    $c = $s['couleur'];
    $police = "font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $corps = '';
    foreach (preg_split('/\n\s*\n/', trim(str_replace("\r", '', $texte))) as $p) {
        $corps .= '<p style="margin:0 0 16px">' . texteEnLiens(trim($p), $c) . '</p>';
    }
    $petit = fn(string $x) => '<div style="font-size:14px;line-height:21px;color:#4a4f57">' . $x . '</div>';
    $dit = '<div style="font-size:18px;line-height:24px;font-weight:700;color:' . $c . '">' . h($s['nom']) . '</div>';
    foreach ($s['lignes'] as $l) {
        $dit .= $petit(texteEnLiens($l, $c));
    }
    $dit .= $s['adresse'] !== '' ? $petit(h($s['adresse'])) : '';
    $joindre = [];
    if ($s['telephone'] !== '') {
        $joindre[] =
            '<a href="tel:' .
            h(preg_replace('/[^\d+]/', '', $s['telephone'])) .
            '" style="color:' .
            $c .
            ';text-decoration:none;white-space:nowrap">' .
            h($s['telephone']) .
            '</a>';
    }
    if ($s['courriel'] !== '') {
        $joindre[] = texteEnLiens($s['courriel'], $c);
    }
    $dit .= implode('', array_map($petit, $joindre));
    if ($s['site'] !== '') {
        $dit .= $petit(
            '<a href="' .
                h($s['site']) .
                '" style="color:' .
                $c .
                ';text-decoration:underline">' .
                h(preg_replace('~^https?://(www\.)?~', '', $s['site'])) .
                '</a>',
        );
    }
    if ($s['horaires']) {
        $dit .=
            '<div style="font-size:13px;line-height:20px;color:#4a4f57;padding-top:8px">' .
            implode('<br>', array_map('h', $s['horaires'])) .
            '</div>';
    }
    $img = $image
        ? '<img src="' .
            h($source) .
            '" alt="" width="' .
            $image['l'] .
            '" height="' .
            $image['h'] .
            '" style="display:block;border:0;width:' .
            $image['l'] .
            'px;height:' .
            $image['h'] .
            'px">'
        : '';
    $signature =
        '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' .
        ($img && !$image['long'] ? '<td valign="top" style="padding:2px 20px 0 0">' . $img . '</td>' : '') .
        '<td valign="top" style="' .
        $police .
        '">' .
        ($img && $image['long'] ? '<div style="padding-bottom:12px">' . $img . '</div>' : '') .
        $dit .
        '</td></tr></table>';
    return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">' .
        '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' .
        h($s['nom']) .
        '</title></head><body style="margin:0;padding:0;background:#eef0f2">' .
        '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef0f2"><tr><td align="center" style="padding:24px 12px">' .
        '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border-top:5px solid ' .
        $c .
        '"><tr><td style="padding:30px 28px 14px;' .
        $police .
        ';font-size:16px;line-height:25px;color:#1d2126;text-align:left">' .
        $corps .
        '</td></tr><tr><td style="padding:0 28px 28px;text-align:left"><div style="border-top:1px solid #d9dde1;font-size:0;line-height:0;height:22px">&nbsp;</div>' .
        $signature .
        '</td></tr></table><p style="margin:14px 0 0;' .
        $police .
        ';font-size:12px;line-height:18px;color:#5b616a">' .
        h($note) .
        '</p></td></tr></table></body></html>';
}

/**
 * Tout ce qui part : [en-têtes du contenu, contenu, version en texte]. Le texte d'abord, la version mise en page ensuite,
 * et l'image rangée avec elle : c'est l'ordre que la norme demande pour que chaque messagerie choisisse la bonne.
 */
function composerCourriel(string $texte, bool $boite): array
{
    $s = signatureDuSite();
    $note = 'Ce message est envoyé automatiquement par le site' . ($boite ? '.' : ', n\'y répondez pas.');
    $simple = $texte . signatureEnTexte($s) . "\n\n$note";
    $image = imageSignature($s['image']);
    $page = courrielEnPage($texte, $s, $image, 'cid:' . IMAGE_SIGNATURE, $note);
    $coupe = fn() => 'komunae-' . bin2hex(random_bytes(12));
    $part = fn(string $type, string $octets, string $plus = '') => "Content-Type: $type\r\n" .
        "Content-Transfer-Encoding: base64\r\n$plus\r\n" .
        chunk_split(base64_encode($octets));
    $mise = $part('text/html; charset=UTF-8', $page);
    if ($image) {
        $r = $coupe();
        $mise =
            "Content-Type: multipart/related; type=\"text/html\"; boundary=\"$r\"\r\n\r\n--$r\r\n$mise--$r\r\n" .
            $part(
                $image['type'],
                $image['octets'],
                'Content-ID: <' . IMAGE_SIGNATURE . ">\r\nContent-Disposition: inline\r\n",
            ) .
            "--$r--\r\n";
    }
    $a = $coupe();
    return [
        ['MIME-Version' => '1.0', 'Content-Type' => "multipart/alternative; boundary=\"$a\""],
        "--$a\r\n" . $part('text/plain; charset=UTF-8', $simple) . "--$a\r\n$mise--$a--\r\n",
        $simple,
    ];
}

/* ---------- Le réglage, dans l'espace mairie ---------- */

/** Les réglages du formulaire, ou de l'aperçu qui le suit pendant la frappe. $lire : comment lire un champ. */
function signatureSaisie(callable $lire, array $avant): array
{
    return [
        'nom' => $lire('s_nom', 80),
        'lignes' => $lire('s_lignes', 300),
        'blason' => $lire('s_blason', 1) === '1',
        'coordonnees' => $lire('s_coordonnees', 1) === '1',
        'horaires' => $lire('s_horaires', 1) === '1',
    ] + $avant;
}

/** Enregistre le formulaire de la signature. Rend le mot à afficher. */
function signatureEnregistree(): string
{
    $avant = signatureReglee();
    $s = signatureSaisie(fn($k, $max) => champ($k, $max), $avant);
    if (($_FILES['s_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $n = ($t = envoye('s_image')) ? rangerImage($t, 500, true) : null;
        if (!$n) {
            return 'Cette image n\'est pas lisible. Utilisez un fichier JPEG ou PNG. Rien n\'a été changé.';
        }
        $s['image'] = $n;
        // une mairie garde les couleurs de son site ; un autre site prend celle de son logo
        $s['couleur'] = reglage('type') ? couleursDuBlason((string) cheminImage($n))[0] : null;
    } elseif (champ('s_sans_image', 1) === '1') {
        [$s['image'], $s['couleur']] = [null, null];
    }
    regler('signature', $s);
    if ($avant['image'] && $avant['image'] !== $s['image']) {
        oublierVues($avant['image']);
        @unlink((string) cheminImage($avant['image'])); // elle ne servait qu'ici
    }
    noter('Signature des courriels modifiée');
    return 'La signature est enregistrée.';
}

/** L'aperçu montré à côté du formulaire : un courriel d'exemple, tel qu'il arrivera. Il n'enregistre rien. */
function signatureApercu(): never
{
    $lire = fn(string $k, int $max) => is_string($_GET[$k] ?? null)
        ? mb_substr(trim(mb_scrub(str_replace("\0", '', $_GET[$k]))), 0, $max)
        : '';
    $r = signatureReglee();
    $s = signatureDuSite(isset($_GET['s_essai']) ? signatureSaisie($lire, $r) : $r);
    $image = imageSignature($s['image']);
    entetes();
    // la page d'un courriel porte ses styles sur elle ; en échange, elle ne peut rien exécuter ni rien charger
    header(
        "Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox",
    );
    header('Cache-Control: private, no-store');
    echo courrielEnPage(
        "Bonjour,\n\nVotre demande est bien arrivée. Nous vous répondons dès que possible.\n\nPour suivre où elle en est :\n" .
            adresseSite() .
            '/exemple',
        $s,
        $image,
        $image ? "data:$image[type];base64," . base64_encode($image['octets']) : '',
        'Ce message est envoyé automatiquement par le site' . (boiteDuSite() ? '.' : ', n\'y répondez pas.'),
    );
    exit();
}

/** La carte « Signature » de la page des courriels. */
function signatureReglages(): string
{
    $s = signatureReglee();
    $commune = !reglage('type');
    $choix = fn(string $k, string $dit) => '<label class="choix"><input type="checkbox" name="s_' .
        $k .
        '" value="1"' .
        ($s[$k] ? ' checked' : '') .
        "> <span>$dit</span></label>";
    $cases = $commune
        ? ($s['image'] || !reglage('blason') ? '' : $choix('blason', 'Le blason de la commune')) .
            $choix('coordonnees', 'L\'adresse, le téléphone et le courriel de la mairie') .
            $choix('horaires', 'Les horaires d\'ouverture')
        : '';
    return '<h2 class="toute" id="signature">Signature des courriels</h2><p>Elle termine chaque courriel que le site envoie. ' .
        ($commune
            ? 'Le blason, les coordonnées et les horaires sont ceux de votre site : quand vous les changez dans les Réglages, la signature suit.'
            : 'Mettez-y votre logo et de quoi vous joindre.') .
        '</p><form method="post" enctype="multipart/form-data" action="' .
        chemin('gestion/reglages') .
        '" class="signature-g" data-signature="' .
        chemin('gestion/signature') .
        '">' .
        champJeton() .
        '<div><p><label for="s_nom">Nom <span class="facultatif">(facultatif)</span></label><input id="s_nom" name="s_nom" maxlength="80" value="' .
        h($s['nom']) .
        '" placeholder="' .
        h(nomDuSite()) .
        '" aria-describedby="sn"><small id="sn">Laissez vide pour garder « ' .
        h(nomDuSite()) .
        ' ».</small></p><p><label for="s_lignes">Sous le nom <span class="facultatif">(facultatif)</span></label><textarea id="s_lignes" name="s_lignes" rows="3" maxlength="300" aria-describedby="sl">' .
        h($s['lignes']) .
        '</textarea><small id="sl">' .
        ($commune
            ? 'Par exemple « Le secrétariat », ou la devise de la commune. Une adresse internet devient un lien.'
            : 'Votre adresse, votre courriel, votre devise. Une adresse internet devient un lien.') .
        '</small></p>' .
        ($cases !== '' ? '<fieldset><legend>La signature montre aussi</legend>' . $cases . '</fieldset>' : '') .
        '<p><label for="s_image">' .
        ($commune ? 'Un logo à la place du blason' : 'Votre logo') .
        ' <span class="facultatif">(facultatif)</span></label>' .
        ($s['image'] ? photo($s['image'], 'Image actuelle de la signature', 'vignette', 'vignette') : '') .
        '<input id="s_image" name="s_image" type="file" ' .
        'accept="image/jpeg,image/png,image/webp"' .
        ' aria-describedby="si"><small id="si">Il apparaît dans l\'aperçu après l\'enregistrement.</small></p>' .
        ($s['image']
            ? '<label class="choix"><input type="checkbox" name="s_sans_image" value="1"> <span>Retirer ce logo' .
                ($commune && reglage('blason') ? ' et remettre le blason' : '') .
                '</span></label>'
            : '') .
        '<p class="actions"><button name="faire" value="signature">Enregistrer la signature</button><button name="faire" value="signature-essai" class="second">Enregistrer et m\'envoyer un essai</button></p></div>' .
        '<iframe title="Aperçu d\'un courriel avec sa signature" src="' .
        chemin('gestion/signature') .
        '"></iframe></form>';
}
