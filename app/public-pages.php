<?php
declare(strict_types=1);
// Site public : les pages libres rangées par rubrique, les mentions légales, l'accessibilité, la page d'attente et robots.txt.

function rubrique(string $r, string $t): never
{
    $l = lignes('SELECT * FROM pages WHERE rubrique=? AND brouillon=0 ORDER BY ordre, titre', [$r]);
    if ($r === 'vie-pratique' && ($c = pagesCommunes())) {
        $l = [...$l, ...$c];
        usort($l, fn($a, $b) => [$a['ordre'], $a['titre']] <=> [$b['ordre'], $b['titre']]);
    }
    if (!$l) {
        introuvable();
    }
    $s =
        '<div class="large"><ul class="fiches' .
        (array_filter($l, fn($p) => $p['image']) && count(array_filter($l, fn($p) => $p['image'])) * 2 > count($l)
            ? ' imagees'
            : '') .
        '">';
    foreach ($l as $p) {
        $s .=
            '<li>' .
            ($r === 'village' ? vue($p['image']) : '') .
            '<div><h2><a href="' .
            chemin("$r/$p[slug]") .
            '">' .
            h($p['titre']) .
            '</a></h2><p>' .
            h(extrait(preg_replace('~ ?:? https?://\S+~', '', $p['texte']), 130)) .
            '</p></div></li>';
    }
    page($t, $s . '</ul></div>', $r);
}

function fiche(string $r, string $slug): never
{
    $communes = $r === 'vie-pratique' ? pagesCommunes() : [];
    $p = ligne('SELECT * FROM pages WHERE rubrique=? AND slug=?', [$r, $slug]);
    if ($p && $p['brouillon'] && (reglage('apercu') || !compte())) {
        $p = null;
    } // un brouillon ne se montre qu'à la mairie
    $p ??= array_values(array_filter($communes, fn($c) => $c['slug'] === $slug))[0] ?? null;
    if (!$p) {
        introuvable();
    }
    $nom = $r === 'village' ? 'Le village' : 'Vie pratique';
    $a = array_slice(
        array_values(
            array_filter(
                [
                    ...lignes('SELECT slug, titre FROM pages WHERE rubrique=? AND brouillon=0 ORDER BY ordre, titre', [
                        $r,
                    ]),
                    ...$communes,
                ],
                fn($y) => $y['slug'] !== $slug,
            ),
        ),
        0,
        12,
    );
    partager(extrait(preg_replace('~ ?:? https?://\S+~', '', $p['texte']), 200));
    page(
        $p['titre'],
        '<div class="large corps"><div class="propos">' .
            ($p['brouillon'] ?? 0
                ? '<p class="pas-en-ligne" role="status"><strong>Brouillon.</strong> Vous seul voyez cette page. <a href="' .
                    chemin("gestion/pages/$p[id]") .
                    '">Reprendre</a></p>'
                : '') .
            ($p['commun'] ?? 0
                ? '<p class="date">Page écrite par la ' .
                    h(
                        preg_replace(
                            '/^Communauté/u',
                            'communauté',
                            reglage('reseau')['nom'] ?? 'communauté de communes',
                        ),
                    ) .
                    ' pour toutes ses communes</p>'
                : '') .
            texte($p['texte']) .
            '</div>' .
            aussi($nom, array_map(fn($y) => ["$r/$y[slug]", $y['titre']], $a)) .
            '</div>',
        $r,
        '<a href="' . chemin($r) . '">' . $nom . '</a>',
        $p['image'],
    );
}

function mentions(): never
{
    $m = valeur("SELECT nom FROM elus WHERE fonction='Maire'");
    $s =
        '<div class="large notice">' .
        (reglage('apercu')
            ? '<h2>Un aperçu, pas un site officiel</h2><p>Ces pages sont un aperçu fabriqué automatiquement par ' .
                NOM .
                ' à partir des données publiques. La commune ' .
                h(de(reglage('nom'))) .
                ' n\'en est ni l\'auteur ni l\'éditeur, et rien de ce qui est écrit ici ne l\'engage.</p><p>L\'aperçu s\'efface de lui-même quand personne ne le regarde pendant un mois. Pour le faire retirer tout de suite, <a href="' .
                fixe('tester') .
                '">écrivez-nous</a>.</p>'
            : '') .
        '<h2>Éditeur</h2><p>Commune ' .
        h(de(reglage('nom')) . ', ' . reglage('adresse') . ', ' . reglage('cp') . ' ' . reglage('nom')) .
        '.<br>Téléphone : ' .
        telephone() .
        '</p><p>Directeur de la publication : le maire' .
        ($m ? ', ' . h($m) : '') .
        '.</p>' .
        '<h2>Hébergeur</h2><p>' .
        h(reglage('hebergeur') ?: 'À compléter par la mairie dans les réglages.') .
        '</p>' .
        '<h2>Données personnelles</h2><p>Ce site ne dépose aucun traceur. Il compte ses visites sans vous reconnaître : rien ne permet de savoir qui vous êtes, ni de vous suivre d\'un jour à l\'autre. Il ne garde que des totaux : combien de visites, quelles pages, de quel site on arrive, sur quel genre d\'écran, et les mots tapés dans la recherche. Un cookie technique sert aux formulaires. Les demandes que vous envoyez sont lues par la mairie, responsable de leur traitement. Un message est effacé au bout d\'un an, une demande de salle ou de matériel et un signalement clos au bout de deux ans. Pour les consulter ou les faire effacer, écrivez à la mairie. En cas de désaccord, vous pouvez saisir la CNIL.</p>' .
        emplacement('mentions') .
        '<h2>Sources</h2><ul><li>Coordonnées et horaires : annuaire de l\'administration, DILA</li><li>Contours et population : geo.api.gouv.fr</li><li>Écoles : annuaire de l\'éducation, ministère de l\'Éducation nationale</li>';
    if ($au = array_column(lignes("SELECT DISTINCT auteur FROM photos WHERE auteur<>'' ORDER BY auteur"), 'auteur')) {
        $s .= '<li>Photos : ' . h(implode(', ', $au)) . '</li>';
    }
    foreach (reglage('credits', []) as $c) {
        if (!isset($c['image']) || (($chemin = cheminImage($c['image'])) && is_file($chemin))) {
            $s .=
                '<li>' .
                h($c['quoi'] . ' : ' . $c['auteur'] . ($c['licence'] ? ', ' . $c['licence'] : '')) .
                (str_starts_with($c['source'], 'https://')
                    ? ', <a href="' . h($c['source']) . '">voir la source</a>'
                    : '') .
                '</li>';
        }
    }
    page(
        'Mentions légales',
        $s .
            '</ul><h2>Logiciel</h2><p>' .
            NOM .
            ', logiciel libre du collectif <a href="https://irreductix.fr/">Irréductix</a>.</p></div>',
    );
}

function accessibilite(): never
{
    page(
        'Accessibilité',
        '<div class="large notice"><p>La commune ' .
            h(de(reglage('nom'))) .
            ' veut que ce site soit utilisable par tous.</p>' .
            (boutonConfort()
                ? '<p>Un bouton, en bas à droite de chaque page, règle l\'affichage à votre vue : taille du texte, contrastes, espacement des lignes, liens soulignés, animations arrêtées. Vos choix restent sur votre appareil.</p>'
                : '') .
            '<h2>État de conformité</h2><p>Aucun audit n\'a encore été mené selon le référentiel général d\'amélioration de l\'accessibilité (RGAA). Sans audit, le site est déclaré non conforme.</p><h2>Ce qui a été vérifié</h2><p>Le logiciel qui fait tourner ce site, ' .
            NOM .
            ', est contrôlé par ses auteurs à chaque version : contrastes des textes, navigation au clavier, titres et intitulés des formulaires, lecture avec des lettres et des lignes écartées, affichage sur petit écran. Ces contrôles, faits avec un outil automatique et à la main, ne remplacent pas un audit.</p><h2>Ce qui peut poser problème</h2><ul><li>Les documents PDF déposés par la mairie, dont l\'accessibilité dépend de la façon dont ils ont été fabriqués.</li><li>La carte de l\'accueil, qui est un dessin : ce qu\'elle montre est aussi écrit dans la page.</li><li>Les pages d\'autres sites vers lesquelles ce site renvoie.</li></ul><h2>Un problème pour utiliser ce site ?</h2><p>Dites-le à la mairie, qui vous donnera l\'information autrement : <a href="' .
            chemin('mairie#ecrire') .
            '">écrire à la mairie</a>. Sans réponse satisfaisante, vous pouvez saisir le Défenseur des droits.</p></div>',
    );
}

function bientot(): never
{
    require_once RACINE . '/app/installation.php';
    header('X-Robots-Tag: noindex');
    $t = reglage('telephone');
    ecran(
        'Le site ' . de(reglage('nom')) . ' arrive bientôt',
        '<h1>Le site ' .
            h(de(reglage('nom'))) .
            ' arrive bientôt</h1><p class="chapo">La mairie le prépare en ce moment.' .
            ($t ? ' En attendant, vous pouvez l\'appeler au ' . h($t) . '.' : '') .
            '</p><p><a href="' .
            chemin('gestion') .
            '">Vous êtes de la mairie ? Connectez-vous</a></p>',
    );
}

function robots(): never
{
    header('Content-Type: text/plain');
    exit(
        reglage('maquette') || reglage('apercu') || !enLigne()
            ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nDisallow: /gestion\nDisallow: /recherche\n" .
                (($b = adressePublique()) !== '' ? "Sitemap: $b/sitemap.xml\n" : '')
    );
}
