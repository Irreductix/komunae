<?php
declare(strict_types=1);
// Module « PanneauPocket » : beaucoup de petites communes publient déjà leurs alertes et leurs informations dans PanneauPocket.
// Ce module montre leur panneau sur le site, avec le widget que PanneauPocket fournit aux mairies pour cela.
// C'est la seule page du site où le navigateur du visiteur charge quelque chose d'un autre service : les mentions légales
// le disent, et l'accueil n'affiche qu'un lien, jamais le cadre.

/** Le service dont vient le widget : le seul que la page du module a le droit d'afficher en son sein. */
const PP_SERVICE = 'https://app.panneaupocket.com';

/**
 * Le panneau de la commune, relu avec méfiance : ['id' => son numéro public, 'page' => l'adresse de sa page complète, ou ''].
 * Rend null tant que la mairie ne l'a pas branché.
 */
function ppPanneau(): ?array
{
    $p = reglage('panneaupocket');
    if (!is_array($p) || !is_string($p['id'] ?? null) || !preg_match('/^\d{5,12}$/D', $p['id'])) {
        return null;
    }
    $page =
        is_string($p['page'] ?? null) && preg_match('~^' . PP_SERVICE . "/ville/$p[id]-[a-z0-9-]{1,80}$~D", $p['page']);
    return ['id' => $p['id'], 'page' => $page ? $p['page'] : ''];
}

/**
 * Lit ce que la mairie a collé : l'adresse de sa page, celle de son widget, ou le code entier du widget.
 * Seul le numéro du panneau en est gardé : les adresses affichées sont toujours refaites ici, à partir de lui.
 */
function ppLire(string $colle): ?array
{
    if (!preg_match('~app\.panneaupocket\.com/(ville|embeded)/(\d{5,12})(-[a-z0-9-]{1,80})?~', $colle, $m)) {
        return null;
    }
    return ['id' => $m[2], 'page' => $m[1] === 'ville' && isset($m[3]) ? PP_SERVICE . "/ville/$m[2]$m[3]" : ''];
}

/** Le widget de PanneauPocket, dans un cadre isolé : il ne peut ni changer de page à la place du visiteur, ni savoir d'où il est affiché. */
function ppCadre(array $p): string
{
    return '<div class="cadre-pp"><iframe title="Le panneau ' .
        h(de((string) reglage('nom'))) .
        ' sur PanneauPocket" src="' .
        PP_SERVICE .
        '/embeded/' .
        $p['id'] .
        '" width="300" height="518" loading="lazy" referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe></div>';
}

/** La page des habitants : le panneau, et comment le recevoir sur son téléphone. */
function pagePanneauPocket(): never
{
    $p = ppPanneau();
    if (!$p) {
        page(
            'Alertes et informations',
            '<div class="large notice"><p>Le panneau de la commune arrive bientôt.</p></div>',
            '',
            'PanneauPocket',
        );
    }
    $GLOBALS['komunae_cadre'] = PP_SERVICE; // cette page, et elle seule, a le droit d'afficher le widget
    page(
        'Alertes et informations',
        '<section class="large panneau-pp">' .
            ppCadre($p) .
            '<div class="propos"><h2>Le panneau de la mairie, en direct</h2><p>Coupure d\'eau, route barrée, fermeture de la mairie, fête du village : la mairie publie ses alertes et ses informations sur PanneauPocket. Elles s\'affichent ici dès leur parution.</p>' .
            '<h2>Les recevoir sur votre téléphone</h2><ol><li>Installez l\'application PanneauPocket : elle est gratuite et ne demande pas de compte.</li><li>Cherchez « ' .
            h((string) reglage('nom')) .
            ' ».</li><li>Touchez le cœur à côté de son nom : vous serez prévenu à chaque nouvelle alerte.</li></ol><p><a class="btn" href="' .
            h($p['page'] ?: PP_SERVICE . '/embeded/' . $p['id']) .
            '" rel="noopener">Voir le panneau sur PanneauPocket</a></p><p class="note">Ce panneau est fourni par PanneauPocket : en ouvrant cette page, votre navigateur se connecte à panneaupocket.com. Les autres pages du site ne s\'y connectent pas.</p></div></section>',
        '',
        'PanneauPocket',
    );
}

/** Le rappel de l'accueil : une ligne et un lien. Jamais le cadre : l'accueil ne charge rien d'un autre service. */
function blocPanneauPocket(): string
{
    if (!ppPanneau()) {
        return '';
    }
    return '<aside class="large ligne-accueil" aria-label="PanneauPocket"><p><span class="date">Alertes et informations</span><strong>Le panneau de la mairie, en direct de PanneauPocket</strong></p><a class="suite" href="' .
        chemin('panneaupocket') .
        '">Voir le panneau</a></aside>';
}

/** L'écran de la mairie : brancher son panneau, le voir, et poser le rappel sur l'accueil. */
function gPanneauPocket(bool $post): never
{
    $e = [];
    $colle = $post ? champ('colle', 800) : '';
    if ($post && champ('faire') === 'accueil') {
        montrerBloc('panneaupocket', champ('voir_panneaupocket') === '1', false);
        dire('C\'est enregistré.');
        aller('gestion/panneaupocket');
    }
    if ($post) {
        if ($colle === '') {
            regler('panneaupocket', null);
            noter('PanneauPocket : panneau débranché');
            dire('Le panneau n\'est plus affiché sur le site.');
            aller('gestion/panneaupocket');
        }
        if ($n = ppLire($colle)) {
            regler('panneaupocket', $n);
            noter('PanneauPocket : panneau ' . $n['id'] . ' branché');
            dire('Le panneau est branché. Regardez la page des habitants.');
            aller('gestion/panneaupocket');
        }
        $e[] =
            'Ce n\'est pas l\'adresse d\'un panneau. Collez l\'adresse de votre page, qui commence par https://app.panneaupocket.com/ville/, ou le code de votre widget.';
        http_response_code(422);
    }
    $p = ppPanneau();
    if ($p) {
        $GLOBALS['komunae_cadre'] = PP_SERVICE; // l'aperçu, pour la mairie
    }
    $s =
        '<p><a href="' .
        chemin('panneaupocket') .
        '">Voir la page des habitants</a></p>' .
        fautes($e) .
        '<h2 class="large">Votre panneau</h2><form method="post" action="' .
        chemin('gestion/panneaupocket') .
        '">' .
        champJeton() .
        '<p><label for="colle">L\'adresse de votre page PanneauPocket, ou le code de votre widget</label><textarea id="colle" name="colle" rows="3" maxlength="800" aria-describedby="ac" placeholder="https://app.panneaupocket.com/ville/…">' .
        h($post ? $colle : ($p ? ($p['page'] ?: PP_SERVICE . '/embeded/' . $p['id']) : '')) .
        '</textarea><small id="ac">Deux façons de la trouver. Sur app.panneaupocket.com, cherchez votre commune, ouvrez sa page et copiez son adresse. Ou, dans votre espace PanneauPocket, ouvrez « Widget et interfaçages » et copiez le code du widget. Videz ce champ pour ne plus rien afficher.</small></p><p><button>Enregistrer</button></p></form>' .
        '<p class="note">Ce module affiche votre panneau tel que PanneauPocket le fournit : vous continuez de publier dans PanneauPocket, rien n\'est à ressaisir ici. Sur la page du panneau, le navigateur du visiteur se connecte à PanneauPocket ; les mentions légales du site le disent. L\'accueil, lui, ne montre qu\'un lien.</p>';
    if ($p) {
        $s .=
            '<h2>Aperçu</h2>' .
            ppCadre($p) .
            '<h2>Sur l\'accueil</h2><form method="post" action="' .
            chemin('gestion/panneaupocket') .
            '">' .
            champJeton() .
            '<label class="choix"><input type="checkbox" name="voir_panneaupocket" value="1"' .
            (in_array('panneaupocket', sectionsAccueil(), true) ? ' checked' : '') .
            '> <span><strong>Rappeler le panneau sur l\'accueil</strong><small>Une ligne et un lien vers la page du panneau. Sa place parmi les autres blocs se règle dans Apparence.</small></span></label><p><button name="faire" value="accueil">Enregistrer</button></p></form>';
    }
    g('PanneauPocket', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'PanneauPocket',
    'resume' =>
        'Votre commune publie déjà ses alertes dans PanneauPocket ? Son panneau s\'affiche sur le site, sans rien ressaisir, avec la marche à suivre pour le recevoir sur son téléphone.',
    'pictogramme' =>
        '*M3 3h18v12H3zM5.2 5.2h13.6v7.6H5.2z|M7 7.1h10v1.8H7z|M7 10h6.4v1.6H7z|M10.9 15h2.2v5h-2.2z|M7.5 19.4h9V21h-9z',
    'pages' => ['panneaupocket' => ['PanneauPocket', pageSeule('pagePanneauPocket')]],
    'gestion' => fn(?int $id, string $suite, bool $post) => gPanneauPocket($post),
    'blocs' => ['panneaupocket' => ['Lien vers le panneau PanneauPocket', 'blocPanneauPocket']],
    'recherche' => fn(callable $va, string $q) => ppPanneau() &&
    $va('panneaupocket panneau pocket alerte alertes informations')
        ? [
            [
                'panneaupocket',
                'Alertes et informations de la mairie',
                'Le panneau de la commune, en direct de PanneauPocket.',
                'PanneauPocket',
            ],
        ]
        : [],
    'emplacements' => [
        'mentions' => fn() => ppPanneau()
            ? '<p>La page « PanneauPocket » affiche le panneau de la commune avec le widget que fournit PanneauPocket : en l\'ouvrant, votre navigateur se connecte à app.panneaupocket.com. Les autres pages du site ne s\'y connectent pas.</p>'
            : '',
    ],
];
