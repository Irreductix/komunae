<?php
declare(strict_types=1);
// Espace mairie, suite : l'apparence du site, la photothèque et les salles.

/* ---------- Photos ---------- */

const FICHIERS_PHOTO = 'accept="image/jpeg,image/png,image/webp"';

/** Champ photo des formulaires : envoyer un fichier, reprendre une photo déjà en ligne, ou n'en mettre aucune. */
function choixPhoto(string $champ, string $titre, ?string $actuelle, bool $facultatif = true): string
{
    $s =
        '<fieldset class="choix-photo"><legend>' .
        h($titre) .
        ($facultatif ? ' (facultatif)' : '') .
        '</legend>' .
        photo($actuelle, 'Photo actuelle', 'vignette', 'vignette') .
        "<p><label for=\"$champ\">Envoyer " .
        ($actuelle ? 'une autre' : 'une') .
        " photo</label><input id=\"$champ\" name=\"$champ\" type=\"file\" " .
        FICHIERS_PHOTO .
        '></p>';
    $l = lignes('SELECT * FROM photos ORDER BY id DESC LIMIT 60');
    if ($l) {
        $s .= '<details><summary>Ou prendre une photo déjà en ligne</summary><div class="planche">';
        if ($facultatif) {
            $s .= "<label class=\"rien\"><input type=\"radio\" name=\"{$champ}_choix\" value=\"aucune\"><span>Aucune photo</span></label>";
        }
        foreach ($l as $p) {
            $s .=
                "<label><input type=\"radio\" name=\"{$champ}_choix\" value=\"$p[id]\"" .
                ($p['fichier'] === $actuelle ? ' checked' : '') .
                '>' .
                photo($p['fichier'], $p['legende'] ?: "Photo $p[id]", '', 'vignette') .
                '</label>';
        }
        $s .= '</div></details>';
    }
    return $s . '</fieldset>';
}
/** Où sert une photo : [libellé, page de gestion]. */
function usages(string $f): array
{
    $u = [];
    if (reglage('photo') === $f) {
        $u[] = ['Photo d\'accueil', 'gestion/apparence'];
    }
    foreach (lignes('SELECT id, titre FROM articles WHERE image=?', [$f]) as $x) {
        $u[] = [$x['titre'], "gestion/publier/$x[id]"];
    }
    foreach (lignes('SELECT id, titre FROM pages WHERE image=?', [$f]) as $x) {
        $u[] = ['Page ' . $x['titre'], "gestion/pages/$x[id]"];
    }
    foreach (lignes('SELECT id, nom FROM salles WHERE image=?', [$f]) as $x) {
        $u[] = [$x['nom'], "gestion/salles/$x[id]"];
    }
    return $u;
}
function gPhotos(?int $id, bool $post): never
{
    if ($id !== null) {
        gPhoto($id, $post);
    }
    $e = [];
    if ($post) {
        $n = 0;
        $f = $_FILES['photos'] ?? null;
        foreach (is_array($f['tmp_name'] ?? null) ? $f['tmp_name'] : [] as $i => $t) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $im = $f['error'][$i] === UPLOAD_ERR_OK && is_uploaded_file($t) ? rangerImage($t) : null;
            if ($im) {
                garderPhoto($im);
                $n++;
            } else {
                $e[] =
                    '« ' .
                    mb_substr((string) $f['name'][$i], 0, 80) .
                    ' » n\'est pas une photo lisible, ou elle est trop lourde.';
            }
        }
        if (!$n && !$e) {
            $e[] = 'Choisissez au moins une photo.';
        }
        if (!$e) {
            dire($n > 1 ? "$n photos ajoutées." : 'Photo ajoutée.');
            aller('gestion/photos');
        }
        http_response_code(422);
    }
    $s =
        fautes($e) .
        '<form method="post" enctype="multipart/form-data" action="' .
        chemin('gestion/photos') .
        '" class="cote">' .
        champJeton() .
        '<p><label for="photos">Ajouter des photos</label><input id="photos" name="photos[]" type="file" multiple required ' .
        FICHIERS_PHOTO .
        '></p><p><button>Envoyer</button></p></form><p class="note">Choisissez-en plusieurs à la fois si vous voulez. Elles sont allégées, et leur position GPS est effacée.</p>';
    $l = lignes('SELECT * FROM photos ORDER BY id DESC');
    if ($l) {
        $s .= '<ul class="phototheque">';
        foreach ($l as $p) {
            $s .=
                '<li><a href="' .
                chemin("gestion/photos/$p[id]") .
                '">' .
                photo($p['fichier'], '', '', 'vignette') .
                '<span>' .
                h($p['legende'] ?: 'Sans légende') .
                '</span></a>' .
                (usages($p['fichier']) ? '' : '<small>Pas utilisée</small>') .
                '</li>';
        }
        $s .= '</ul>';
    }
    g('Photos', $s, 'photos');
}
function gPhoto(int $id, bool $post): never
{
    $p = ligne('SELECT * FROM photos WHERE id=?', [$id]);
    if (!$p) {
        gErreur();
    }
    $u = usages($p['fichier']);
    if ($post) {
        if (champ('faire') === 'supprimer') {
            if ($u) {
                dire('Cette photo sert encore sur le site. Remplacez-la d\'abord.');
                aller("gestion/photos/$id");
            }
            faire('DELETE FROM photos WHERE id=?', [$id]);
            if ($chemin = cheminImage($p['fichier'])) {
                @unlink($chemin);
            }
            oublierVues($p['fichier']);
            dire('Photo supprimée.');
            aller('gestion/photos');
        }
        if (champ('faire') === 'accueil' && responsable()) {
            regler('photo', $p['fichier']);
            dire('C\'est la nouvelle photo d\'accueil.');
            aller('gestion/apparence');
        }
        $borne = fn(string $k) => max(0, min(100, (int) champ($k, 3)));
        faire('UPDATE photos SET legende=?, auteur=?, fx=?, fy=? WHERE id=?', [
            champ('legende', 160),
            champ('auteur', 120),
            $borne('fx'),
            $borne('fy'),
            $id,
        ]);
        dire('Photo enregistrée.');
        aller("gestion/photos/$id");
    }
    $t = (($chemin = cheminImage($p['fichier'])) ? @getimagesize($chemin) : null) ?: [1, 1];
    [$p['fx'], $p['fy']] = [(int) $p['fx'], (int) $p['fy']];
    $s =
        '<form method="post" class="deux-colonnes" action="' .
        chemin("gestion/photos/$id") .
        '">' .
        champJeton() .
        '<div><div class="cadrage" data-cadrage><img src="' .
        chemin("image/$p[fichier]") .
        '" alt="' .
        h($p['legende'] ?: 'Photo à cadrer') .
        '" width="' .
        $t[0] .
        '" height="' .
        $t[1] .
        '"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path class="v" d="M' .
        $p['fx'] .
        ' 0V100"/><path class="h" d="M0 ' .
        $p['fy'] .
        'H100"/></svg></div><p class="note">Cliquez sur ce qui doit toujours rester visible. Le site recadre les photos selon la place disponible.</p></div>' .
        '<div><div class="cote"><p><label for="fx">Largeur, de 0 à 100</label><input id="fx" name="fx" type="number" min="0" max="100" value="' .
        $p['fx'] .
        '"></p><p><label for="fy">Hauteur, de 0 à 100</label><input id="fy" name="fy" type="number" min="0" max="100" value="' .
        $p['fy'] .
        '"></p></div>' .
        '<p><label for="legende">Ce qu\'on voit sur la photo</label><input id="legende" name="legende" maxlength="160" value="' .
        h($p['legende']) .
        '" aria-describedby="al"><small id="al">Lu à voix haute aux personnes qui ne voient pas l\'image.</small></p><p><label for="auteur">Auteur (facultatif)</label><input id="auteur" name="auteur" maxlength="120" value="' .
        h($p['auteur']) .
        '"><small>Son nom sera cité dans les mentions légales.</small></p><p><button>Enregistrer</button></p></div></form>';
    $s .=
        '<h2>Où elle sert</h2>' .
        ($u
            ? '<ul>' .
                implode('', array_map(fn($x) => '<li><a href="' . chemin($x[1]) . '">' . h($x[0]) . '</a></li>', $u)) .
                '</ul>'
            : '<p>Nulle part pour le moment.</p>') .
        '<div class="actions">' .
        (reglage('photo') === $p['fichier'] || !responsable()
            ? ''
            : bouton("gestion/photos/$id", 'accueil', 'En faire la photo d\'accueil', 'second')) .
        ($u ? '' : bouton("gestion/photos/$id", 'supprimer', 'Supprimer la photo', 'danger')) .
        '</div>';
    g($p['legende'] ?: 'Photo sans légende', $s, 'photos');
}

/* ---------- Apparence ---------- */

const PALETTES = [
    'Forêt' => ['#1f5c4d', '#e3b23c'],
    'Vigne' => ['#7a1f3d', '#b9cf6a'],
    'Océan' => ['#0b5c8a', '#ffb38a'],
    'Brique' => ['#8a3a1d', '#8fd0c8'],
    'Lavande' => ['#50409a', '#f2c14e'],
    'Ardoise' => ['#3a4a5c', '#ff9d5c'],
    'Mousse' => ['#4c5a1e', '#f0b7c4'],
    'Minuit' => ['#1d2f6f', '#5fd6c4'],
    // dans l'air de 2026 et 2027 : bleu-vert d'eau, bleu intense et orange, aubergine et rose, terre cuite et maïs
    'Lagon' => ['#0f5b66', '#8fdcd6'],
    'Outremer' => ['#2334b8', '#ff9a52'],
    'Cassis' => ['#5b1a4c', '#ff9ec2'],
    'Argile' => ['#94432a', '#f0d58c'],
    // les six territoires, chacun du nom du thème qu'il accompagne
    'Littoral' => ['#0b5f7d', '#8fd8d2'],
    'Altitude' => ['#1f4a3c', '#e27a43'],
    'Sillons' => ['#59621d', '#ecc85e'],
    'Héritage' => ['#6d1e30', '#d8c6a0'],
    'Sylve' => ['#27492f', '#b3c98a'],
    'Métropole' => ['#1e3fd0', '#c6ccd6'],
];
/** Finitions du site : pour chacune, son titre dans Apparence, ses choix, et son volet s'il n'est pas « texte ». Le premier choix est celui d'origine. */
const FINITIONS = [
    'taille' => [
        'Taille du texte',
        [
            'normale' => ['Normale', 'Celle de la plupart des sites'],
            'grande' => ['Grande', 'Un dixième de plus, pour lire sans effort'],
        ],
    ],
    'titres' => [
        'Lettres des titres',
        [
            'theme' => ['Celles du thème', 'Chaque thème a les siennes'],
            'sans' => ['Droites', 'Nettes et modernes, sur tous les thèmes'],
            'serif' => ['À empattements', 'Comme dans un livre ou un journal'],
        ],
    ],
    'largeur' => [
        'Largeur des pages',
        [
            'normale' => ['Large', 'Le site occupe presque tout l\'écran'],
            'resserree' => ['Resserrée', 'Des lignes plus courtes sur les grands écrans'],
        ],
    ],
    'entete' => [
        'En-tête quand on descend dans la page',
        [
            'defile' => ['Il part avec le haut de la page', 'Toute la place est pour la lecture'],
            'suit' => ['Il reste visible', 'Plus petit et légèrement transparent : le menu est toujours sous la main'],
        ],
        'menu',
    ],
    'confort' => [
        'Bouton d\'accessibilité',
        [
            'oui' => [
                'Affiché',
                'En bas à droite de chaque page : le visiteur grossit le texte, renforce les contrastes, arrête les animations',
            ],
            'non' => ['Retiré', 'Le visiteur garde les réglages de son navigateur'],
        ],
    ],
];
/** Pages vers lesquelles une touche de l'accueil peut mener. */
function destinations(): array
{
    $d = [
        'actualites' => 'Actualités',
        'mairie' => 'Horaires et contact',
        'mairie#ecrire' => 'Écrire à la mairie',
        'conseil' => 'Conseil municipal',
        'vie-pratique' => 'Vie pratique',
    ];
    if (salles()) {
        $d['salles'] = 'Salles à louer';
    }
    $d += pagesModules();
    foreach (lignes('SELECT slug, rubrique, titre FROM pages ORDER BY rubrique, ordre') as $p) {
        $d["$p[rubrique]/$p[slug]"] = 'Page : ' . $p['titre'];
    }
    return $d;
}
function gApparence(bool $post): never
{
    $e = [];
    [$c, $d, $amb] = couleursDuSite();
    $bl = deuxCouleurs(reglage('couleurs')) ?? ['#1f5c4d', '#e3b23c'];
    $perso = (bool) reglage('couleurs_choisies');
    $acces = reglage('acces', []);
    $voir = sectionsAccueil();
    $photo = reglage('photo');
    $devise = (string) reglage('devise', '');
    $piedMot = (string) reglage('pied_mot', '');
    $suivre = (array) reglage('suivre', []);
    $css = (string) reglage('css_plus', '');
    $finitions = [
        'taille' => reglage('taille', 'normale'),
        'titres' => reglage('titres', 'theme'),
        'largeur' => reglage('largeur', 'normale'),
        'entete' => reglage('entete', 'defile'),
        'confort' => reglage('confort', 'oui'),
    ];
    $avance = (bool) compte()['avance'];
    if ($post) {
        $perso = champ('origine') === 'choisies';
        [$c, $d] = [strtolower(champ('c1', 7)), strtolower(champ('c2', 7))];
        if (!$perso) {
            [$c, $d] = $bl;
        } elseif (!preg_match('/^#[0-9a-f]{6}$/D', $c) || !preg_match('/^#[0-9a-f]{6}$/D', $d)) {
            $e[] = 'Les couleurs ne sont pas valides.';
            [$c, $d] = $bl;
        }
        $amb = isset(AMBIANCES[champ('ambiance')]) ? champ('ambiance') : 'nuit';
        $rangs = []; // les blocs de l'accueil : ceux qui sont cochés, dans l'ordre demandé
        foreach (array_keys(blocsProposes()) as $i => $k) {
            if (champ("voir_$k") === '1') {
                $rangs[$k] = [(int) champ("vp_$k") ?: 99, $i];
            }
        }
        uasort($rangs, fn($x, $y) => $x <=> $y);
        // le bloc d'un module éteint garde sa place : il reviendra avec le module
        $voir = [...array_keys($rangs), ...array_diff($voir, array_keys(blocsProposes()))];
        $devise = champ('devise', 80);
        $piedMot = champ('pied_mot', 200);
        foreach (FINITIONS as $k => $choix) {
            $finitions[$k] = isset($choix[1][champ($k)]) ? champ($k) : array_key_first($choix[1]);
        }
        $suivre = [];
        for ($i = 0; $i < 4; $i++) {
            [$t, $w] = [champ("s{$i}_nom", 40), champ("s{$i}_site", 400)];
            if ($t === '' && $w === '') {
                continue;
            }
            if ($t === '' || !preg_match('~^https://[^\s"<>]+\.[^\s"<>]+$~D', $w)) {
                $e[] =
                    'Pied de page, « ' .
                    ($t ?: $w) .
                    ' » : il faut un nom et une adresse complète, qui commence par https://.';
            } else {
                $suivre[] = [$t, $w];
            }
        }
        if ($avance) {
            $css = str_replace("\r", '', champ('css_plus', 20000));
        }
        $acces = [];
        $dest = destinations();
        for ($i = 0; $i < 6; $i++) {
            [$t, $v, $w] = [champ("a{$i}_titre", 60), champ("a{$i}_vers", 200), champ("a{$i}_site", 400)];
            if ($t === '') {
                continue;
            }
            if ($v === 'site') {
                if (!preg_match('~^https://[^\s"<>]+\.[^\s"<>]+$~D', $w)) {
                    $e[] = "« $t » : collez l'adresse complète du site, qui commence par https://.";
                } else {
                    $acces[] = [$t, $w];
                }
            } elseif (isset($dest[$v])) {
                $acces[] = [$t, $v];
            } else {
                $e[] = "« $t » : choisissez vers quoi mène cette touche.";
            }
        }
        $photo = photoRecue('photo', $photo, $e);
        $nouveau = null;
        if (
            ($_FILES['blason']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE &&
            !($nouveau = ($t = envoye('blason')) ? rangerImage($t, 500, true) : null)
        ) {
            $e[] = 'Le blason n\'est pas lisible.';
        }
        if (!$e) {
            if ($nouveau) {
                regler('blason', $nouveau);
                regler('couleurs', couleursDuBlason((string) cheminImage($nouveau)));
            }
            regler('couleurs_choisies', $perso ? [$c, $d] : null);
            regler('ambiance', $amb);
            if (isset(themes()[champ('theme')])) {
                regler('theme', champ('theme'));
            }
            if (champ('menu_envoye') === '1') {
                $rangs = [];
                foreach (array_keys(MENU) as $i => $k) {
                    $rangs[$k] = [(int) champ("mp_$k") ?: 99, $i];
                }
                uasort($rangs, fn($a, $b) => $a <=> $b);
                regler('menu', array_keys($rangs));
                regler('menu_cache', array_values(array_filter(array_keys(MENU), fn($k) => champ("mv_$k") !== '1')));
            }
            regler('acces', $acces);
            regler('sections', $voir);
            regler('devise', $devise);
            regler('pied_mot', $piedMot);
            regler('suivre', $suivre);
            foreach ($finitions as $k => $v) {
                regler($k, $v);
            }
            if ($avance) {
                regler('css_plus', $css);
            }
            regler('photo', $photo);
            dire('L\'apparence est enregistrée.');
            aller('gestion/apparence');
        }
        http_response_code(422);
    }
    $rond = fn(
        array $x,
    ) => '<svg viewBox="0 0 48 24" width="48" height="24" aria-hidden="true"><rect width="24" height="24" fill="' .
        $x[0] .
        '"/><rect x="24" width="24" height="24" fill="' .
        $x[1] .
        '"/></svg>';
    $s =
        fautes($e) .
        '<form method="post" enctype="multipart/form-data" class="apparence" action="' .
        chemin('gestion/apparence') .
        '" data-apparence>' .
        champJeton() .
        '<div class="colonne"><div class="apercu-cadre" data-apercu="' .
        chemin('') .
        '"><iframe title="Aperçu de l\'accueil du site" tabindex="-1" src="' .
        chemin('?cadre=1&theme=' . theme()) .
        '"></iframe></div><p class="note">L\'aperçu suit le thème, les couleurs et l\'ambiance que vous choisissez. Rien n\'est enregistré avant le bouton.</p><p class="valider"><button>Enregistrer</button></p></div><div class="reglages">';
    $s .=
        '<!--v:theme--><p class="note">Le même site, un autre caractère ou une autre disposition. Vos textes, vos photos et vos couleurs ne changent pas.</p><div class="themes">';
    foreach (themes() as $k => ['nom' => $n, 'resume' => $x]) {
        $s .=
            '<div class="theme-carte"><input type="radio" id="th-' .
            $k .
            '" name="theme" value="' .
            $k .
            '"' .
            ((reglage('theme', 'relief') === $k || ($post && champ('theme') === $k)) &&
            !($post && champ('theme') !== $k)
                ? ' checked'
                : '') .
            '><label for="th-' .
            $k .
            '"><span class="vignette-t v-' .
            $k .
            '" aria-hidden="true"><i></i><i></i><i></i></span><strong>' .
            $n .
            '</strong><small>' .
            $x .
            '</small></label><a href="' .
            chemin('?theme=' . $k) .
            '">Voir le site ainsi</a></div>';
    }
    $s .=
        '</div>' .
        (($sans = array_column(array_filter(themes(), fn($t) => !$t['ambiance']), 'nom'))
            ? '<p class="note">L\'ambiance, dans « Couleurs et images », vaut pour tous les thèmes, sauf ' .
                h(count($sans) > 1 ? implode(', ', array_slice($sans, 0, -1)) . ' et ' . end($sans) : $sans[0]) .
                ', qui ' .
                (count($sans) > 1 ? 'ont' : 'a') .
                ' leur propre fond.</p>'
            : '') .
        '<!--v:couleurs--><h2>Couleurs</h2><label class="choix"><input type="radio" name="origine" value="blason" data-c="' .
        $bl[0] .
        '" data-d="' .
        $bl[1] .
        '"' .
        ($perso ? '' : ' checked') .
        '> <span>Celles du blason ' .
        $rond($bl) .
        '</span></label><label class="choix"><input type="radio" name="origine" value="choisies"' .
        ($perso ? ' checked' : '') .
        '> <span>Choisies par la mairie</span></label>' .
        '<div class="cote"><p><label for="c1">Couleur principale</label><input type="color" id="c1" name="c1" value="' .
        h($c) .
        '"></p><p><label for="c2">Couleur vive</label><input type="color" id="c2" name="c2" value="' .
        h($d) .
        '"></p></div><div class="palettes" hidden>';
    foreach (PALETTES as $n => $x) {
        $s .= '<button type="button" data-c="' . $x[0] . '" data-d="' . $x[1] . '">' . $rond($x) . "$n</button>";
    }
    $s .=
        '</div><p class="note">Le site ajuste les nuances pour que les textes restent lisibles, quel que soit votre choix.</p><h2>Ambiance</h2><div class="ambiances">';
    foreach (
        [
            'nuit' => 'Fond profond, photo mise en lumière',
            'jour' => 'Fond clair, plus doux',
            'couleur' => 'La couleur principale partout en tête',
        ]
        as $k => $x
    ) {
        $s .=
            "<label class=\"choix\"><input type=\"radio\" name=\"ambiance\" value=\"$k\"" .
            ($amb === $k ? ' checked' : '') .
            '> <span><strong>' .
            AMBIANCES[$k] .
            "</strong><small>$x</small></span></label>";
    }
    $s .=
        '</div><h2>Images</h2>' .
        choixPhoto('photo', 'Photo d\'accueil', $photo) .
        (($i = infoPhoto($photo))
            ? '<p><a href="' . chemin("gestion/photos/$i[id]") . '">Régler le cadrage de cette photo</a></p>'
            : '') .
        '<p><label for="blason">Blason ou logo</label>' .
        photo(reglage('blason'), 'Blason actuel', 'vignette', 'vignette') .
        '<input id="blason" name="blason" type="file" ' .
        FICHIERS_PHOTO .
        '></p>';
    $s .=
        '<!--v:accueil--><h2>Touches de l\'accueil</h2><p class="note">Six au plus. Mettez ce que les habitants cherchent le plus. Une ligne vide ne s\'affiche pas.</p>';
    $dest = destinations();
    for ($i = 0; $i < 6; $i++) {
        [$t, $v] = $acces[$i] ?? ['', ''];
        $site = str_starts_with($v, 'https://');
        $s .=
            '<fieldset class="touche-reglage"><legend class="cache">Touche ' .
            ($i + 1) .
            "</legend><p><label for=\"a{$i}_titre\">Touche " .
            ($i + 1) .
            "</label><input id=\"a{$i}_titre\" name=\"a{$i}_titre\" maxlength=\"60\" value=\"" .
            h($t) .
            "\"></p><p><label for=\"a{$i}_vers\">Mène vers</label><select id=\"a{$i}_vers\" name=\"a{$i}_vers\"><option value=\"\">Choisir</option>";
        foreach ($dest as $k => $n) {
            $s .= '<option value="' . h($k) . '"' . ($k === $v ? ' selected' : '') . '>' . h($n) . '</option>';
        }
        $s .=
            '<option value="site"' .
            ($site ? ' selected' : '') .
            ">Un autre site</option></select></p><p class=\"autre-site\"><label for=\"a{$i}_site\">Adresse de l'autre site</label><input id=\"a{$i}_site\" name=\"a{$i}_site\" type=\"url\" placeholder=\"https://\" value=\"" .
            h($site ? $v : '') .
            '"></p></fieldset>';
    }
    $rang = array_flip((array) reglage('menu', []));
    $non = (array) reglage('menu_cache', []);
    $cles = array_keys(MENU);
    usort($cles, fn($a, $b) => ($rang[$a] ?? 99) <=> ($rang[$b] ?? 99));
    $s .=
        '<!--v:menu--><h2>Menu du site</h2><p class="note">Choisissez l\'ordre des rubriques en haut du site. Une rubrique décochée quitte le menu, mais sa page existe toujours.</p><input type="hidden" name="menu_envoye" value="1"><div class="menu-ordre">';
    foreach ($cles as $i => $k) {
        $s .=
            '<div><label class="choix"><input type="checkbox" name="mv_' .
            $k .
            '" value="1"' .
            (in_array($k, $non, true) ? '' : ' checked') .
            '> ' .
            MENU[$k] .
            '</label><select name="mp_' .
            $k .
            '" aria-label="Place de « ' .
            MENU[$k] .
            ' »">';
        for ($n = 1; $n <= count($cles); $n++) {
            $s .= "<option value=\"$n\"" . ($n === $i + 1 ? ' selected' : '') . ">$n</option>";
        }
        $s .= '</select></div>';
    }
    $s .=
        '</div><!--v:accueil--><h2>Ce que montre l\'accueil</h2><p class="note">Cochez ce qui s\'affiche sous la photo, et choisissez dans quel ordre. Actualités et « À venir » vont toujours côte à côte.</p><div class="menu-ordre">';
    $noms = blocsProposes();
    $proposes = array_keys($noms);
    $blocs = [...array_intersect($voir, $proposes), ...array_diff($proposes, $voir)]; // les blocs montrés dans leur ordre, puis les autres
    foreach ($blocs as $i => $k) {
        $s .=
            '<div><label class="choix"><input type="checkbox" name="voir_' .
            $k .
            '" value="1"' .
            (in_array($k, $voir, true) ? ' checked' : '') .
            '> ' .
            $noms[$k] .
            '</label><select name="vp_' .
            $k .
            '" aria-label="Place de « ' .
            $noms[$k] .
            ' »">';
        for ($n = 1; $n <= count($blocs); $n++) {
            $s .= "<option value=\"$n\"" . ($n === $i + 1 ? ' selected' : '') . ">$n</option>";
        }
        $s .= '</select></div>';
    }
    $s .=
        '</div><!--v:menu--><h2>Sous le nom de la commune</h2><p><label for="devise">Une devise, ou quelques mots</label><input id="devise" name="devise" maxlength="80" value="' .
        h($devise) .
        '" placeholder="Village du Saulnois" aria-describedby="ad"><small id="ad">Elle s\'affiche en haut de chaque page, sous le nom. Laissez vide pour ne rien mettre.</small></p>';
    foreach (FINITIONS as $k => $f) {
        [$titre, $choix] = $f;
        $s .= '<!--v:' . ($f[2] ?? 'texte') . "--><h2>$titre</h2>";
        foreach ($choix as $v => [$nom, $x]) {
            $s .=
                "<label class=\"choix\"><input type=\"radio\" name=\"$k\" value=\"$v\"" .
                ($finitions[$k] === $v ? ' checked' : '') .
                "> <span><strong>$nom</strong><small>$x</small></span></label>";
        }
    }
    $s .=
        '<!--v:menu--><h2>Pied de page</h2><p><label for="pied_mot">Un mot en bas de chaque page</label><input id="pied_mot" name="pied_mot" maxlength="200" value="' .
        h($piedMot) .
        '" placeholder="Permanence des élus le samedi matin, sur rendez-vous"></p><p class="note">La commune ailleurs : page Facebook, application d\'alertes, chaîne de vidéos. Quatre liens au plus.</p>';
    for ($i = 0; $i < 4; $i++) {
        [$t, $w] = $post ? [champ("s{$i}_nom", 40), champ("s{$i}_site", 400)] : $suivre[$i] ?? ['', ''];
        $s .=
            '<fieldset class="touche-reglage"><legend class="cache">Lien ' .
            ($i + 1) .
            "</legend><p><label for=\"s{$i}_nom\">Nom du lien " .
            ($i + 1) .
            "</label><input id=\"s{$i}_nom\" name=\"s{$i}_nom\" maxlength=\"40\" value=\"" .
            h($t) .
            "\"" .
            ($i ? '' : ' placeholder="Facebook"') .
            "></p><p><label for=\"s{$i}_site\">Adresse</label><input id=\"s{$i}_site\" name=\"s{$i}_site\" type=\"url\" placeholder=\"https://\" value=\"" .
            h($w) .
            '"></p></fieldset>';
    }
    if ($avance) {
        $s .=
            '<!--v:avance--><h2>Feuille de style en plus</h2><p><label for="css_plus">Règles CSS ajoutées au site</label><textarea id="css_plus" name="css_plus" rows="8" maxlength="20000" spellcheck="false" class="code" aria-describedby="ac">' .
            h($css) .
            '</textarea><small id="ac">Pour qui connaît le CSS : ces règles s\'ajoutent après celles du thème. Une erreur ici peut rendre le site illisible ; videz ce champ pour revenir en arrière. Les images et polices venues d\'autres sites ne se chargent pas.</small></p>';
    }
    g('Apparence', voletsApparence($s) . '</div></form>', 'apparence');
}

/** Les volets de la page Apparence, dans l'ordre de leurs onglets. */
const VOLETS_APPARENCE = [
    'theme' => 'Thème',
    'couleurs' => 'Couleurs et images',
    'accueil' => 'Accueil',
    'menu' => 'Menu et pied de page',
    'texte' => 'Texte et lecture',
    'avance' => 'Avancé',
];

/**
 * Range les réglages d'Apparence par volets : un onglet chacun, un seul ouvert à la fois. Chaque réglage est écrit
 * plus haut à la suite des autres, précédé de la marque de son volet (<!--v:couleurs-->) ; ici on les regroupe.
 * Tout reste dans le même formulaire : un volet fermé garde ses réglages. Sans JavaScript, les volets se suivent sur la page.
 */
function voletsApparence(string $h): string
{
    $morceaux = preg_split('/<!--v:([a-z]+)-->/', $h, -1, PREG_SPLIT_DELIM_CAPTURE);
    $debut = array_shift($morceaux); // le formulaire, l'aperçu et le bouton
    $volets = [];
    for ($i = 0; $i + 1 < count($morceaux); $i += 2) {
        $volets[$morceaux[$i]][] = $morceaux[$i + 1]; // chaque morceau fera un groupe de son volet
    }
    $onglets = '';
    $corps = '';
    foreach (VOLETS_APPARENCE as $k => $nom) {
        if (!isset($volets[$k])) {
            continue;
        }
        $onglets .= '<li><a href="#v-' . $k . '">' . $nom . '</a></li>';
        $corps .=
            '<section class="volet" id="v-' . $k . '"><h2 class="titre-volet">' . $nom . '</h2><div class="groupes">';
        foreach ($volets[$k] as $x) {
            // sous le titre du volet, les intertitres descendent d'un rang ; un « Images » au milieu d'un morceau ouvre son propre groupe
            $x = str_replace(['<h2>', '</h2>'], ['<h3>', '</h3>'], $x);
            foreach (preg_split('/(?=<h3>)/', $x, -1, PREG_SPLIT_NO_EMPTY) as $groupe) {
                $corps .= '<div class="groupe">' . $groupe . '</div>';
            }
        }
        $corps .= '</div></section>';
    }
    return $debut . '<ul class="onglets" aria-label="Les réglages de l\'apparence">' . $onglets . '</ul>' . $corps;
}

/* ---------- Salles ---------- */

function gFicheSalle(?int $id, bool $post): never
{
    $r = $id ? ligne('SELECT * FROM salles WHERE id=?', [$id]) : null;
    if ($id && !$r) {
        gErreur();
    }
    $modele = salles(true)[0] ?? null; // une nouvelle salle reprend les cautions et les conditions déjà écrites
    $r = $r
        ? salleLue($r)
        : [
            'nom' => '',
            'texte' => '',
            'image' => null,
            'places' => 0,
            'tarifs' => [],
            'cautions' => $modele['cautions'] ?? [],
            'vaisselle' => 0,
            'conditions' => $modele['conditions'] ?? '',
            'active' => 1,
        ];
    $e = [];
    if ($post) {
        if ($id && champ('faire') === 'supprimer') {
            if (valeur('SELECT 1 FROM reservations WHERE salle_id=?', [$id])) {
                dire('Cette salle a des réservations dans son historique. Masquez-la plutôt que de la supprimer.');
                aller("gestion/salles/$id");
            }
            faire('DELETE FROM salles WHERE id=?', [$id]);
            dire('Salle supprimée.');
            aller('gestion/salle');
        }
        $prix = function (string $champ) use (&$e): array {
            $l = [];
            foreach (preg_split('/\R/u', champ($champ, 3000)) as $x) {
                if (trim($x) === '') {
                    continue;
                }
                if (preg_match('/^(.+?)\s*:\s*(\d{1,5})\s*€?$/uD', trim($x), $m)) {
                    $l[] = ['nom' => $m[1], 'prix' => (int) $m[2]];
                } else {
                    $e[] = 'Tarifs : écrivez « ' . trim($x) . ' » sous la forme « Habitant : 130 ».';
                }
            }
            return $l;
        };
        $r =
            [
                'nom' => champ('nom', 60),
                'texte' => champ('texte', 4000),
                'places' => max(0, (int) champ('places', 5)),
                'tarifs' => $prix('tarifs'),
                'cautions' => $prix('cautions'),
                'vaisselle' => max(0, (int) champ('vaisselle', 5)),
                'conditions' => champ('conditions', 4000),
                'active' => champ('active') === '1' ? 1 : 0,
            ] + $r;
        if ($r['nom'] === '') {
            $e[] = 'Donnez un nom à la salle.';
        }
        if ($r['active'] && !$r['tarifs']) {
            $e[] = 'Indiquez au moins un tarif pour ouvrir la réservation. Écrivez 0 si c\'est gratuit.';
        }
        $r['image'] = photoRecue('photo', $r['image'], $e);
        if (!$e) {
            $j = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
            $v = [
                $r['nom'],
                $r['texte'],
                $r['image'],
                $r['places'],
                $j($r['tarifs']),
                $j($r['cautions']),
                $r['vaisselle'],
                $r['conditions'],
                $r['active'],
            ];
            if ($id) {
                faire(
                    'UPDATE salles SET nom=?, texte=?, image=?, places=?, tarifs=?, cautions=?, vaisselle=?, conditions=?, active=? WHERE id=?',
                    [...$v, $id],
                );
            } else {
                $sl = $b = slug($r['nom']) ?: 'salle';
                for ($i = 2; valeur('SELECT 1 FROM salles WHERE slug=?', [$sl]); $i++) {
                    $sl = "$b-$i";
                }
                $id = faire(
                    'INSERT INTO salles (nom, texte, image, places, tarifs, cautions, vaisselle, conditions, active, slug) VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [...$v, $sl],
                );
            }
            dire($r['active'] ? 'La salle est en ligne.' : 'La salle est enregistrée, elle reste masquée.');
            aller("gestion/salle?s=$id");
        }
        http_response_code(422);
    }
    $lp = fn(array $l) => h(implode("\n", array_map(fn($t) => "$t[nom] : $t[prix]", $l)));
    $s =
        fautes($e) .
        '<form method="post" enctype="multipart/form-data" class="fiche" action="' .
        chemin('gestion/salles/' . ($id ?: 'nouvelle')) .
        '">' .
        champJeton() .
        '<p><label for="nom">Nom</label><input id="nom" name="nom" required maxlength="60" value="' .
        h($r['nom']) .
        '" aria-describedby="an"><small id="an">Une salle, un préau, un chapiteau : tout ce que la mairie loue à la journée.</small></p><label class="choix"><input type="checkbox" name="active" value="1"' .
        ($r['active'] ? ' checked' : '') .
        '> Montrer sur le site et accepter les demandes en ligne</label>' .
        '<p><label for="places">Nombre de personnes au plus (0 pour ne rien afficher)</label><input id="places" name="places" inputmode="numeric" value="' .
        (int) $r['places'] .
        '"></p><p><label for="texte">Présentation</label><textarea id="texte" name="texte" rows="6">' .
        h($r['texte']) .
        '</textarea></p>' .
        '<p><label for="tarifs">Tarifs, un par ligne</label><textarea id="tarifs" name="tarifs" rows="5" aria-describedby="at">' .
        $lp($r['tarifs']) .
        '</textarea><small id="at">Exemple : Habitant : 130</small></p><p><label for="cautions">Cautions, une par ligne</label><textarea id="cautions" name="cautions" rows="2">' .
        $lp($r['cautions']) .
        '</textarea></p><p><label for="vaisselle">Supplément pour la vaisselle, en euros (0 si aucun)</label><input id="vaisselle" name="vaisselle" inputmode="numeric" value="' .
        (int) $r['vaisselle'] .
        '"></p>' .
        '<p><label for="conditions">Conditions écrites sur le contrat</label><textarea id="conditions" name="conditions" rows="5">' .
        h($r['conditions']) .
        '</textarea></p>' .
        choixPhoto('photo', 'Photo', $r['image']) .
        '<p><button>Enregistrer</button></p></form>' .
        ($id ? bouton("gestion/salles/$id", 'supprimer', 'Supprimer la salle', 'danger') : '');
    g($id ? $r['nom'] : 'Ajouter une salle', $s, 'salle');
}
