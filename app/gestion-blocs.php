<?php
declare(strict_types=1);
// Espace mairie : les blocs libres de l'accueil. Le mot du maire, trois encarts, les numéros utiles.
// Ce que la mairie écrit ici s'affiche sur l'accueil dès que la case « Afficher » est cochée. L'ordre se règle dans « Apparence ».

function gBlocs(bool $post): never
{
    $e = [];
    $b = blocs();
    $voir = sectionsAccueil();
    $dest = destinations();
    if ($post) {
        $b['mot'] = [
            'titre' => champ('mot_titre', 60),
            'texte' => champ('mot_texte', 3000),
            'signe' => champ('mot_signe', 80),
        ];
        $b['encarts'] = [];
        for ($i = 0; $i < 3; $i++) {
            $x = [
                'titre' => champ("e{$i}_titre", 60),
                'texte' => champ("e{$i}_texte", 400),
                'bouton' => champ("e{$i}_bouton", 40),
                'vers' => champ("e{$i}_vers", 200),
            ];
            if ($x['titre'] === '') {
                continue; // un encart sans titre ne s'affiche pas
            }
            if ($x['vers'] === 'site') {
                $x['vers'] = champ("e{$i}_site", 400);
                if (!preg_match('~^https://[^\s"<>]+\.[^\s"<>]+$~D', $x['vers'])) {
                    $e[] = "Encart « $x[titre] » : collez l'adresse complète du site, qui commence par https://.";
                }
            } elseif ($x['vers'] !== '' && !isset($dest[$x['vers']])) {
                $e[] = "Encart « $x[titre] » : choisissez vers quoi mène le bouton.";
            }
            $b['encarts'][] = $x;
        }
        $b['numeros'] = [];
        foreach (preg_split('/\R/u', champ('numeros', 1500)) as $ligne) {
            // une ligne : « Gendarmerie : 03 87 00 00 00 ». Le dernier deux-points sépare le nom du numéro.
            if (
                preg_match('/^(.{2,60}?)\s*:\s*([+\d][\d .]{1,18})$/uD', trim($ligne), $m) &&
                count($b['numeros']) < 12
            ) {
                $b['numeros'][] = [trim($m[1]), trim($m[2])];
            } elseif (trim($ligne) !== '') {
                $e[] =
                    'Numéros utiles, ligne « ' .
                    mb_substr(trim($ligne), 0, 40) .
                    ' » : écrivez le nom, deux-points, puis le numéro.';
            }
        }
        if (!$e) {
            regler('blocs', $b);
            // une case cochée ajoute le bloc à la fin de l'accueil, une case décochée le retire ; l'ordre se choisit dans Apparence
            foreach (array_keys(BLOCS) as $k) {
                $voir = array_values(array_diff($voir, [$k]));
                if (champ("voir_$k") === '1' && blocRempli($k)) {
                    $voir[] = $k;
                }
            }
            regler('sections', $voir);
            dire('Les blocs de l\'accueil sont enregistrés.');
            aller('gestion/blocs');
        }
        http_response_code(422);
    }
    // l'en-tête d'un bloc : son titre, la case qui le pose sur l'accueil, et une ligne qui dit à quoi il sert
    $tete = fn(string $k, string $titre, string $aide) => '<header class="tete-bloc"><h2>' .
        $titre .
        '</h2><label class="choix"><input type="checkbox" name="voir_' .
        $k .
        '" value="1"' .
        (in_array($k, $voir, true) || ($post && champ("voir_$k") === '1') ? ' checked' : '') .
        '> Afficher sur l\'accueil</label></header><p class="note">' .
        $aide .
        '</p>';
    $m = $b['mot'];
    $s =
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/blocs') .
        '" class="blocs-g">' .
        champJeton() .
        '<p class="chapo">Trois blocs à poser sur l\'accueil, si vous le voulez. Un bloc vide ne s\'affiche jamais. Leur place parmi les autres se règle dans <a href="' .
        chemin('gestion/apparence') .
        '#v-accueil">Apparence</a>.</p><div class="cartes"><div class="rangee"><section class="carte large">' .
        $tete('mot', 'Le mot du maire', 'Quelques lignes signées, pour accueillir les habitants.') .
        '<div class="cote"><p><label for="mot_titre">Titre</label><input id="mot_titre" name="mot_titre" maxlength="60" value="' .
        h($m['titre'] ?? '' ?: 'Le mot du maire') .
        '"></p><p><label for="mot_signe">Signature</label><input id="mot_signe" name="mot_signe" maxlength="80" value="' .
        h($m['signe'] ?? '') .
        '" placeholder="Claire Dupont, maire"></p></div><p><label for="mot_texte">Texte</label><textarea id="mot_texte" name="mot_texte" rows="8" maxlength="3000" aria-describedby="am">' .
        h($m['texte'] ?? '') .
        '</textarea><small id="am">Une ligne vide sépare deux paragraphes, **deux étoiles** mettent en gras.</small></p></section><section class="carte">' .
        $tete(
            'numeros',
            'Numéros utiles',
            'Ceux qu\'on cherche toujours : gendarmerie, déchetterie, école. Sur un téléphone, un appui appelle.',
        ) .
        '<p><label for="numeros">Un numéro par ligne</label><textarea id="numeros" name="numeros" rows="8" aria-describedby="an" placeholder="Gendarmerie : 03 87 00 00 00&#10;Déchetterie : 03 87 00 00 01&#10;École : 03 87 00 00 02">' .
        h($post ? champ('numeros', 1500) : implode("\n", array_map(fn($n) => "$n[0] : $n[1]", $b['numeros']))) .
        '</textarea><small id="an">Le nom, deux-points, le numéro. Douze au plus.</small></p></section></div><section class="carte">' .
        $tete(
            'encarts',
            'Encarts',
            'Trois au plus : une inscription à l\'école, une enquête publique, la collecte des encombrants. Un encart sans titre ne s\'affiche pas.',
        ) .
        '<div class="encarts-g">';
    for ($i = 0; $i < 3; $i++) {
        $x = $b['encarts'][$i] ?? ['titre' => '', 'texte' => '', 'bouton' => '', 'vers' => ''];
        if ($post) {
            $x = [
                'titre' => champ("e{$i}_titre", 60),
                'texte' => champ("e{$i}_texte", 400),
                'bouton' => champ("e{$i}_bouton", 40),
                'vers' => champ("e{$i}_vers", 200) === 'site' ? champ("e{$i}_site", 400) : champ("e{$i}_vers", 200),
            ];
        }
        $site = str_starts_with((string) $x['vers'], 'https://');
        $s .=
            '<fieldset class="encart-g touche-reglage"><legend>Encart ' .
            ($i + 1) .
            "</legend><p class=\"toute-ligne\"><label for=\"e{$i}_titre\">Titre</label><input id=\"e{$i}_titre\" name=\"e{$i}_titre\" maxlength=\"60\" value=\"" .
            h($x['titre']) .
            "\"></p><p class=\"toute-ligne\"><label for=\"e{$i}_texte\">Quelques mots</label><textarea id=\"e{$i}_texte\" name=\"e{$i}_texte\" rows=\"3\" maxlength=\"400\">" .
            h($x['texte']) .
            "</textarea></p><p><label for=\"e{$i}_bouton\">Texte du bouton</label><input id=\"e{$i}_bouton\" name=\"e{$i}_bouton\" maxlength=\"40\" value=\"" .
            h($x['bouton']) .
            "\" placeholder=\"En savoir plus\"></p><p><label for=\"e{$i}_vers\">Le bouton mène vers</label><select id=\"e{$i}_vers\" name=\"e{$i}_vers\"><option value=\"\">Pas de bouton</option>";
        foreach ($dest as $k => $n) {
            $s .= '<option value="' . h($k) . '"' . ($k === $x['vers'] ? ' selected' : '') . '>' . h($n) . '</option>';
        }
        $s .=
            '<option value="site"' .
            ($site ? ' selected' : '') .
            ">Un autre site</option></select></p><p class=\"autre-site toute-ligne\"><label for=\"e{$i}_site\">Adresse de l'autre site</label><input id=\"e{$i}_site\" name=\"e{$i}_site\" type=\"url\" placeholder=\"https://\" value=\"" .
            h($site ? $x['vers'] : '') .
            '"></p></fieldset>';
    }
    $s .=
        '</div></section></div><p class="barre-enreg"><button>Enregistrer</button><span class="note">Rien ne change sur le site avant ce bouton.</span></p></form>';
    g('Blocs de l\'accueil', $s, 'blocs', true);
}
