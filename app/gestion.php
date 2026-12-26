<?php
declare(strict_types=1);
// L'espace de la mairie. Règle : une actualité se publie en moins de deux minutes, sans formation.

require_once RACINE . '/app/public.php';
require_once RACINE . '/app/atelier.php';
require_once RACINE . '/app/comptes.php';
require_once RACINE . '/app/reprise.php';
// les écrans de l'espace mairie, un fichier par sujet
require_once RACINE . '/app/icones.php';
foreach (
    [
        'publications',
        'salles',
        'conseil',
        'pages',
        'versions',
        'documents',
        'blocs',
        'reglages',
        'securite',
        'visites',
        'etat',
    ]
    as $ecran
) {
    require_once RACINE . "/app/gestion-$ecran.php";
}

function gestion(array $v, bool $post): never
{
    header('Cache-Control: no-store');
    if ($post) {
        verifierJeton();
    }
    $p = $v[0] ?? '';
    $id = isset($v[1]) && ctype_digit($v[1]) ? (int) $v[1] : null;
    if ($p === 'acces') {
        acces((string) ($v[1] ?? ''), $post);
    } // même déjà connecté : la personne invitée ne doit pas entrer dans la session d'une autre
    $moi = compte();
    if (!$moi) {
        avantConnexion($p, $post);
    }
    if ($p === 'oubli' || $p === 'secours' || $p === 'code') {
        aller('gestion/moi');
    }
    if ($moi['role'] !== 'responsable' && !in_array($p, POUR_TOUS, true)) {
        http_response_code(403);
        g(
            'Réservé aux responsables',
            '<p>Votre compte ne permet pas d\'ouvrir cette page. Demandez à un responsable du site.</p>',
        );
    }
    if (doubleAttendue($moi) && !in_array($p, ['double', 'sortir', 'mode'], true)) {
        dire(
            'La mairie demande à chacun de protéger son compte par un code sur son téléphone. Deux minutes suffisent.',
        );
        aller('gestion/double');
    }
    if ($moi['role'] === 'responsable' && adresseSite() === '' && origine() !== '') {
        regler('url_site', origine());
    }
    match (true) {
        $p === '' => bureau(),
        $p === 'sortir' && $post => sortir(),
        $p === 'publier' => publier($id, $post),
        $p === 'supprimer' && $post && $id !== null => supprimer($id),
        $p === 'affiche' && $id !== null => affiche($id),
        $p === 'publications' => publications(),
        $p === 'salle' && $id === null => gSalle($post),
        $p === 'salle' && ($v[2] ?? '') === 'contrat' => contrat($id),
        $p === 'salle' => dossier($id, $post),
        $p === 'conseil' && $id === null => gConseil($post),
        $p === 'conseil' => seance($id, $post),
        $p === 'pages' => gPages($id, ($v[1] ?? '') === 'nouvelle', $post),
        $p === 'salles' && ($id !== null || ($v[1] ?? '') === 'nouvelle') => gFicheSalle($id, $post),
        $p === 'photos' => gPhotos($id, $post),
        $p === 'apparence' => gApparence($post),
        $p === 'messages' => gMessages($post),
        $p === 'reglages' => gReglages($post),
        $p === 'export' && $post => export(),
        $p === 'moi' => gMoi($post),
        $p === 'double' => gDouble($post),
        $p === 'comptes' => gComptes($post),
        $p === 'visites' => gVisites(),
        $p === 'rendu' && $post => rendu(),
        $p === 'televerser' => televerser($post),
        $p === 'sauvegarde' => gSauvegarde($post),
        $p === 'reprise' => gReprise($post),
        $p === 'mode' && $post => changerMode(),
        $p === 'modules' => gModules($post),
        $p === 'outils' => aller('gestion/modules'), // l'ancienne adresse de la page
        $p === 'confirmer' => gConfirmer($post),
        $p === 'ouvrir' && $post => ouvrir(),
        $p === 'courriels' => gCourriels($post),
        $p === 'signature' => gSignature(),
        $p === 'securite' => gSecurite($post),
        $p === 'documents' => gDocuments($post),
        $p === 'blocs' => gBlocs($post),
        $p === 'etat' => gEtat(),
        $p === 'pas' && $post => rangerPas(),
        isset(modules()[$p]) => gModule(
            $p,
            $id,
            $v[1] ?? '',
            $post,
        ), // en dernier : un module ne prend la place d'aucun écran du cœur
        default => gErreur(),
    };
}

/* ---------- Gabarit ---------- */

/**
 * Range le contenu d'une page dans des cartes : une par intertitre de premier niveau, pour que l'écran serve en entier.
 * Un intertitre à l'intérieur d'un formulaire ou d'un tableau ne coupe rien. Une page sans intertitres tient dans un seul panneau.
 * Les cartes se partagent chaque rangée : « toute » prend la rangée entière (long tableau, formulaire principal),
 * « large » en prend la plus grande part et laisse une voisine à côté d'elle (petit tableau, graphique, ou intertitre écrit
 * <h2 class="large">), les autres se répartissent le reste. Un écran peut aussi demander toute la rangée : <h2 class="toute">.
 */
function enCartes(string $h): string
{
    preg_match_all(
        '~<(/?)(form|div|section|table|ul|ol|dl|fieldset|details|article|svg)\b|<h2\b~',
        $h,
        $m,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER,
    );
    $fond = 0;
    $coupes = [];
    foreach ($m as $x) {
        if ($x[0][0] === '<h2') {
            if ($fond === 0) {
                $coupes[] = $x[0][1];
            }
        } else {
            $fond += $x[1][0] === '/' ? -1 : 1;
        }
    }
    // une phrase et un bouton : le contenu se couche en bandeau quand sa carte est large, la phrase à gauche, le bouton à droite
    $courte = fn(string $x) => strlen(strip_tags($x)) < 320 &&
        preg_match('~<(button|a class="btn)[^>]*>[^<]*</(button|a)>(\s*</(p|form|div)>)*$~', rtrim($x)) &&
        !preg_match('~<(table|select|textarea|input(?![^>]*type="hidden"))~', $x);
    if (!$coupes || $coupes === [0]) {
        return '<div class="panneau">' . ($courte($h) ? '<div class="bandeau">' . $h . '</div>' : $h) . '</div>';
    }
    $s = '<div class="cartes">';
    $rangee = []; // les cartes qui se suivent sans prendre toute la largeur : elles se partagent la place
    $poser = function () use (&$s, &$rangee): void {
        if (count($rangee) > 3) {
            $s .= '<div class="rangee pile">' . implode('', $rangee) . '</div>'; // beaucoup de cartes : trois colonnes, chacune remplie au plus juste
        } elseif (count($rangee) > 1) {
            $s .= '<div class="rangee">' . implode('', $rangee) . '</div>'; // deux ou trois : côte à côte, à la même hauteur
        } else {
            $s .= implode('', $rangee);
        }
        $rangee = [];
    };
    $debut = 0;
    foreach ([...$coupes, strlen($h)] as $c) {
        $x = substr($h, $debut, $c - $debut);
        $debut = $c;
        if (trim($x) === '') {
            continue;
        }
        $tete = !str_starts_with(ltrim($x), '<h2'); // ce qui précède le premier intertitre : une phrase d'introduction, ou le formulaire principal
        if ($tete && strlen($x) < 700 && !str_contains($x, '<form') && !str_contains($x, '<table')) {
            $s .= '<div class="entree-g">' . $x . '</div>';
            continue;
        }
        $grande = $tete || preg_match('~<table|class="fiche|class="liste|class="barres~', $x);
        $petitTableau =
            str_contains($x, '<table') &&
            substr_count($x, '<tr') <= 8 &&
            !preg_match('~class="(fiche|editeur|apparence)~', $x); // il laisse de la place à sa voisine
        $partage = $petitTableau || (str_contains($x, 'class="barres') && !str_contains($x, '<table')); // un graphique aussi
        $voulue = (bool) preg_match('~^\s*<h2 class="large"~', $x); // l'écran demande lui-même une carte large : <h2 class="large">
        if (preg_match('~^\s*<h2 class="toute"~', $x)) {
            [$grande, $partage] = [true, false]; // ou toute la rangée : <h2 class="toute">
        }
        $carte =
            '<section class="carte' .
            ($grande ? ($partage ? ' large' : ' toute') : ($voulue ? ' large' : '')) .
            '">' .
            (!$grande && $courte($x) ? '<div class="bandeau">' . $x . '</div>' : $x) .
            '</section>';
        if ($grande && !$partage) {
            $poser();
            $s .= $carte;
        } else {
            $rangee[] = $carte;
        }
    }
    $poser();
    return $s . '</div>';
}
/** Les onglets que le mode simple retire du menu. Leurs pages restent ouvertes à qui en connaît l'adresse. */
const MENU_AVANCE = [
    'pages',
    'photos',
    'documents',
    'blocs',
    'apparence',
    'reglages',
    'courriels',
    'comptes',
    'securite',
    'sauvegarde',
    'reprise',
    'etat',
];

/** $nu : la page pose elle-même ses cartes (le bureau). Sinon son contenu est rangé dans des cartes. */
function g(string $titre, string $corps, string $actif = '', bool $nu = false): never
{
    $mot = motEnAttente();
    entetes();
    $type = (string) reglage('type');
    $n = [];
    if ($type === 'reseau') {
        $menu = [
            'La communauté de communes' => [
                '' => 'Communes',
                'partage' => 'Publier partout',
                'contenus' => 'Pages communes',
            ],
            'Réglages' => [
                'reglages' => 'Réglages',
                'comptes' => 'Comptes',
                'securite' => 'Sécurité',
                'sauvegarde' => 'Sauvegarde',
            ],
        ];
        $pourTous = ['', 'partage'];
        $ico = ['' => 'communes'];
    } elseif ($type === 'vitrine') {
        $menu = [
            'La vitrine' => ['' => 'Demandes', 'apercus' => 'Aperçus'],
            'Réglages' => [
                'reglages' => 'Réglages',
                'comptes' => 'Comptes',
                'securite' => 'Sécurité',
                'sauvegarde' => 'Sauvegarde',
            ],
        ];
        $pourTous = [''];
        $ico = ['' => 'demandes'];
        $n = ['' => valeur('SELECT count(*) FROM demandes WHERE lu=0')];
    } else {
        $menu = [
            'Au quotidien' => [
                '' => 'Accueil',
                'publications' => 'Publications',
                'conseil' => 'Conseil',
                'salle' => 'Salles',
                'messages' => 'Messages',
                'modules' => 'Modules',
            ],
            'Le site' => [
                'pages' => 'Pages',
                'photos' => 'Photos',
                'documents' => 'Documents',
                'blocs' => 'Blocs de l\'accueil',
                'apparence' => 'Apparence',
            ],
            'Réglages' => [
                'reglages' => 'Réglages',
                'courriels' => 'Courriels',
                'comptes' => 'Comptes',
                'securite' => 'Sécurité',
                'visites' => 'Fréquentation',
                'sauvegarde' => 'Sauvegarde',
                'reprise' => 'Ancien site',
                'etat' => 'État du site',
            ],
        ];
        $pourTous = POUR_TOUS;
        $ico = ['' => 'accueil'];
        $n = [
            'salle' => valeur("SELECT count(*) FROM reservations WHERE etat='demande'"),
            'messages' => valeur('SELECT count(*) FROM messages WHERE lu=0'),
            'modules' => array_sum(comptesModules()), // tout ce qui attend dans les modules, en une pastille
        ];
    }
    $avance = (bool) compte()['avance']; // le mode simple allège le menu, il ne ferme aucune page
    // en mode simple, « Modules » ne reste au menu que si la mairie en a allumé au moins un
    $caches = $avance ? [] : [...MENU_AVANCE, ...!$type && modulesAllumes() ? [] : ['modules']];
    $nav = '';
    foreach ($menu as $groupe => $l) {
        $l = array_diff_key(responsable() ? $l : array_intersect_key($l, array_flip($pourTous)), array_flip($caches));
        if (!$l) {
            continue;
        }
        $nav .= '<p class="groupe">' . $groupe . '</p><ul>';
        foreach ($l as $k => $t) {
            $nav .=
                '<li><a href="' .
                chemin(rtrim("gestion/$k", '/')) .
                '"' .
                ($actif === $k ? ' aria-current="page"' : '') .
                '>' .
                icone($ico[$k] ?? $k) .
                '<span>' .
                $t .
                '</span>' .
                ($n[$k] ?? 0 ? '<b>' . $n[$k] . '<span class="cache"> à traiter</span></b>' : '') .
                '</a></li>';
        }
        $nav .= '</ul>';
    }
    $marque = !$type && reglage('blason') ? adresseImage(reglage('blason'), 96) : actif('favicon.svg');
    echo tete("$titre, " . espace(false), 'gestion') .
        '<body class="g"><a class="saut" href="#contenu">Aller au contenu</a>' .
        '<aside class="cote-g" id="menu-g"><a class="site-g" href="' .
        chemin('gestion') .
        '"><img src="' .
        $marque .
        '" alt="" width="40" height="40"><span><strong>' .
        h(reglage('nom')) .
        '</strong><small>' .
        h(
            ucfirst(explode(' ', espace(false))[0]) .
                ' ' .
                ($type === 'reseau' ? 'de la communauté' : ($type === 'vitrine' ? 'de l\'équipe' : 'mairie')),
        ) .
        '</small></span></a>' .
        '<nav aria-label="' .
        h(espace()) .
        '">' .
        $nav .
        '</nav><button type="button" class="replier-g" aria-controls="menu-g" aria-expanded="true" hidden>' .
        icone('replier') .
        '<span>Réduire le menu</span></button><a class="marque-g" href="' .
        SITE_DU_LOGICIEL .
        '" aria-label="' .
        NOM .
        ', le site du logiciel" title="' .
        NOM .
        ', le site du logiciel">' .
        logo() .
        '<img class="sigle" src="' .
        actif('favicon.svg') .
        '" alt="" width="40" height="40"></a><p class="pied-g">Logiciel libre du collectif <a href="https://irreductix.fr/">Irréductix</a>, version ' .
        VERSION .
        '</p></aside>' .
        '<div class="scene-g"><header class="barre-g"><button class="bouton-menu-g second" type="button" aria-expanded="false" aria-controls="menu-g" hidden>Menu</button><a class="voir" href="' .
        chemin() .
        '">' .
        icone('voir') .
        'Voir le site</a>' .
        '<form method="post" action="' .
        chemin('gestion/sortir') .
        '">' .
        champJeton() .
        '<a href="' .
        chemin('gestion/moi') .
        '"' .
        ($actif === 'moi' ? ' aria-current="page"' : '') .
        '><span class="initiale" aria-hidden="true">' .
        h(mb_strtoupper(mb_substr(compte()['nom'], 0, 1))) .
        '</span>' .
        h(compte()['nom']) .
        '</a><button type="button" class="nuit-g" role="switch" aria-checked="false" aria-label="Mode sombre" title="Mode clair ou sombre" hidden>' .
        icone('clair') .
        icone('sombre') .
        '</button><button class="second petit" formaction="' .
        chemin('gestion/mode') .
        '" name="faire" value="' .
        ($avance ? 'simple' : 'avance') .
        '">' .
        icone('mode') .
        ($avance ? 'Mode simple' : 'Mode avancé') .
        '</button><button class="second petit">' .
        icone('sortir') .
        'Se déconnecter</button></form></header><main id="contenu">';
    if ($mot !== null) {
        echo '<p class="succes" role="status">' . h($mot) . '</p>';
    }
    $aide =
        [
            'publications' => 'Actualités, événements et alertes : tout ce que la mairie annonce.',
            'conseil' => 'Les séances, leurs délibérations et leurs procès-verbaux, avec le rappel des délais.',
            'salle' => 'Les demandes de location, le calendrier et les contrats.',
            'messages' => 'Ce que les habitants écrivent par le site.',
            'modules' => 'Des services en plus, à allumer un par un.',
            'pages' => 'Les pages qui restent : vie pratique, patrimoine, associations.',
            'photos' => 'Toutes les photos du site, avec leur légende et leur cadrage.',
            'apparence' => 'Le thème, les couleurs, la photo d\'accueil et le menu.',
            'visites' => 'Combien de personnes lisent le site, et quoi.',
            'documents' => 'Les PDF joints aux pages et aux actualités.',
            'blocs' => 'Le mot du maire, des encarts et les numéros utiles, à poser sur l\'accueil.',
            'courriels' => 'D\'où partent les courriels du site, par quelle boîte aux lettres, et ce qui les signe.',
            'securite' => 'Mots de passe, code sur le téléphone, journal des actions.',
            'reprise' => 'Reprendre les pages, les photos et les documents de l\'ancien site de la commune.',
            'etat' => 'Ce qui va, ce qui mérite un geste, ce qui presse.',
            'reglages' => 'Horaires, coordonnées, élus, courriels.',
            'comptes' => 'Qui peut entrer dans cet espace, et pour y faire quoi.',
            'sauvegarde' => 'Une copie chaque jour, et une archive à mettre à l\'abri.',
        ][$type ? '-' : $actif] ?? '';
    $dans = !$type && $actif === 'modules' && isset(modules()[$GLOBALS['komunae_voie'][1] ?? '']); // on est entré dans un module
    if ($dans) {
        $aide = '';
    }
    echo '<div class="entete-g">' .
        ($dans
            ? '<p class="fil-g"><a class="btn second petit" href="' .
                chemin('gestion/modules') .
                '"><span aria-hidden="true">←</span> Tous les modules</a></p>'
            : '') .
        '<h1>' .
        h($titre) .
        '</h1>' .
        ($aide ? '<p class="sous-titre">' . $aide . '</p>' : '') .
        '</div>' .
        ($nu ? $corps : enCartes($corps)) .
        '</main></div><script src="' .
        actif('gestion.js') .
        '"' .
        (responsable() && adresseTemoin() ? ' data-temoin="' . h(adresseTemoin()) . '"' : '') .
        ' defer></script><script src="' .
        actif('editeur.js') .
        '" defer></script><script src="' .
        actif('force.js') .
        '" defer></script></body></html>';
    exit();
}
function gErreur(): never
{
    http_response_code(404);
    g('Page introuvable', '<p><a href="' . chemin('gestion') . '">Revenir à l\'accueil</a></p>');
}
function bouton(string $action, string $faire, string $texte, string $classe = ''): string
{
    return '<form method="post" action="' .
        chemin($action) .
        '" class="simple">' .
        champJeton() .
        '<button name="faire" value="' .
        $faire .
        '" class="' .
        $classe .
        '">' .
        h($texte) .
        '</button></form>';
}

/** L'aperçu de l'éditeur : le texte tel que le site l'affichera. Une seule mise en page, celle de texte(). */
function rendu(): never
{
    header('Content-Type: text/html; charset=utf-8');
    $GLOBALS['komunae_esquisse'] = true; // dans l'aperçu, le module d'un autre site est remplacé par un encadré
    exit(texte(champ('texte', 40000)));
}
/** L'éditeur dépose une photo ou un PDF, ou demande les dernières photos de la photothèque. Répond en JSON. */
function televerser(bool $post): never
{
    header('Content-Type: application/json; charset=utf-8');
    $photo = fn(string $f, string $l = '') => [
        'type' => 'photo',
        'nom' => $f,
        'legende' => $l,
        'url' => html_entity_decode(adresseImage($f, 480)),
    ];
    if (!$post) {
        exit(
            json_encode([
                'photos' => array_map(
                    fn($p) => $photo($p['fichier'], $p['legende']),
                    lignes('SELECT fichier, legende FROM photos ORDER BY id DESC LIMIT 40'),
                ),
            ])
        );
    }
    $refus = function (string $m): never {
        http_response_code(422);
        exit(json_encode(['erreur' => $m]));
    };
    if (!($t = envoye('fichier'))) {
        $refus('Le fichier n\'est pas arrivé. Il est peut-être trop lourd pour cet hébergement.');
    }
    if (@file_get_contents($t, false, null, 0, 5) === '%PDF-') {
        if (!($nom = rangerPdf($t))) {
            $refus('Ce document n\'a pas pu être rangé.');
        }
        $titre =
            mb_substr(
                trim(
                    preg_replace(
                        '/[_-]+/u',
                        ' ',
                        pathinfo(mb_scrub((string) ($_FILES['fichier']['name'] ?? '')), PATHINFO_FILENAME),
                    ),
                ),
                0,
                120,
            ) ?:
            'Document';
        faire('INSERT INTO documents (nom, titre, cree) VALUES (?,?,?)', [$nom, $titre, date('c')]);
        exit(json_encode(['type' => 'document', 'nom' => $nom, 'titre' => $titre]));
    }
    if (!($nom = rangerImage($t))) {
        $refus('Ce fichier n\'est ni une photo ni un document PDF.');
    }
    garderPhoto($nom);
    exit(json_encode($photo($nom)));
}
function changerMode(): never
{
    $a = champ('faire') === 'avance' ? 1 : 0;
    faire('UPDATE comptes SET avance=? WHERE id=?', [$a, compte()['id']]);
    dire(
        $a
            ? 'Mode avancé : le menu montre maintenant tous les réglages.'
            : 'Mode simple : le menu ne garde que l\'essentiel. Rien n\'est perdu.',
    );
    aller('gestion');
}
function sortir(): never
{
    noter('Déconnexion');
    $_SESSION = [];
    session_destroy();
    aller('');
}

/* ---------- Accueil : ce qu'on fait, ce qui attend ---------- */

/** Ouvrir le site au public, ou le refermer le temps de le revoir. */
function ouvrir(): never
{
    $o = champ('faire') === 'ouvrir';
    regler('en_ligne', $o);
    noter($o ? 'Site ouvert au public' : 'Site refermé');
    dire(
        $o
            ? 'Le site est ouvert. Tout le monde peut le voir.'
            : 'Le site est refermé. Il faut se connecter pour le voir.',
    );
    aller($o ? 'gestion' : 'gestion/reglages');
}
/** Les premiers pas se rangent quand la mairie n'en veut plus, et ressortent à la demande. */
function rangerPas(): never
{
    regler('pas_ranges', champ('faire') === 'ranger');
    aller('gestion');
}
function bureau(): never
{
    $s = '';
    $resp = responsable();
    if ($resp) {
        // les premiers pas : ce qui fait un site prêt, coché au fur et à mesure
        $libre = !array_filter(
            (array) reglage('credits', []),
            fn($c) => ($c['quoi'] ?? '') === 'Photo' && ($c['image'] ?? '') === reglage('photo'),
        );
        $pas = [
            [
                (bool) reglage('horaires_confirmes'),
                'gestion/reglages',
                'Vérifier les horaires et le contact',
                'Ils viennent des données publiques et peuvent dater.',
            ],
            [
                (bool) valeur('SELECT 1 FROM elus'),
                'gestion/reglages#elus',
                'Indiquer les élus',
                'Un nom par ligne, le maire en premier.',
            ],
            [
                (bool) reglage('hebergeur'),
                'gestion/reglages#hebergeur',
                'Nommer votre hébergeur',
                'La loi demande de l\'indiquer dans les mentions légales.',
            ],
            [
                reglage('photo') && $libre,
                'gestion/apparence',
                'Choisir la photo, le thème et les couleurs',
                'Mettez une photo de chez vous.',
            ],
            [
                (bool) valeur("SELECT 1 FROM articles WHERE reseau IS NULL AND type='actu'"),
                'gestion/publier?type=actu',
                'Publier une première actualité',
                'Un titre, quelques lignes, une photo si vous en avez une.',
            ],
            [
                enLigne(),
                'gestion#ouvrir',
                'Ouvrir le site au public',
                'Tant que ce n\'est pas fait, il faut se connecter pour le voir.',
            ],
            [
                (bool) boiteDuSite(),
                'gestion/courriels#boite',
                'Brancher la boîte aux lettres de la mairie',
                'Un courriel de bienvenue est parti vers ' .
                compte()['courriel'] .
                '. Pas reçu ? C\'est ici que ça se règle.',
            ],
            [
                (bool) reglage('sauvegarde_sortie'),
                'gestion/sauvegarde',
                'Mettre une copie du site à l\'abri',
                'Une archive à ranger hors de l\'hébergeur.',
            ],
            [
                (bool) ligne('SELECT totp FROM comptes WHERE id=?', [compte()['id']])['totp'],
                'gestion/double',
                'Protéger votre compte par un code sur votre téléphone',
                'Avec Google Authenticator ou une autre application : un mot de passe volé ne suffit plus.',
            ],
        ];
        $faits = count(array_filter($pas, fn($x) => $x[0]));
        $ranges = enLigne() && reglage('pas_ranges'); // avant l'ouverture ils restent : c'est là que se trouve le bouton pour ouvrir le site
        if ($faits < count($pas) && !$ranges) {
            $s .=
                '<section class="carte pas" id="ouvrir"><h2>' .
                (enLigne() ? 'Premiers pas' : 'Avant d\'ouvrir le site') .
                ' <span class="note">' .
                $faits .
                ' sur ' .
                count($pas) .
                '</span></h2><div class="jauge" role="img" aria-label="' .
                $faits .
                ' étapes faites sur ' .
                count($pas) .
                '"><i class="j' .
                $faits .
                '"></i></div><ol>';
            foreach ($pas as [$ok, $lien, $t, $x]) {
                $s .=
                    '<li class="' .
                    ($ok ? 'fait' : '') .
                    '"><span class="coche" aria-hidden="true"></span><div><a href="' .
                    chemin($lien) .
                    '">' .
                    $t .
                    '</a>' .
                    ($ok
                        ? '<span class="cache"> (fait)</span>'
                        : ($lien === 'gestion/reglages#hebergeur' || $lien === 'gestion/reglages#elus'
                            ? ' <strong>à remplir</strong>'
                            : '')) .
                    '<br><span class="note">' .
                    $x .
                    '</span></div></li>';
            }
            $s .=
                '</ol>' .
                (enLigne()
                    ? '<p class="actions">' .
                        bouton('gestion/pas', 'ranger', 'Ne plus afficher ces rappels', 'discret') .
                        '</p>'
                    : '<p class="actions"><a class="btn second" href="' .
                        chemin() .
                        '">Voir le site tel qu\'il sera</a>' .
                        bouton('gestion/ouvrir', 'ouvrir', 'Ouvrir le site au public') .
                        '</p>') .
                '</section>';
        }
    }
    $tuile = fn(string $lien, string $ico, string $t, string $x, string $cl = '') => '<li><a class="' .
        $cl .
        '" href="' .
        chemin($lien) .
        '"><span class="pastille">' .
        icone($ico) .
        '</span><strong>' .
        $t .
        '</strong><small>' .
        $x .
        '</small></a></li>';
    $s .=
        '<ul class="gros">' .
        $tuile(
            'gestion/publier?type=actu',
            'publications',
            'Publier une actualité',
            'Un texte, une photo, en ligne en deux minutes',
        ) .
        $tuile('gestion/publier?type=evenement', 'evenement', 'Annoncer un événement', 'Une date, une heure, un lieu') .
        $tuile(
            'gestion/publier?type=alerte',
            'partage',
            'Prévenir les habitants',
            'Un bandeau en haut du site : eau coupée, route barrée',
            'urgent',
        ) .
        ($resp
            ? $tuile('gestion/conseil', 'conseil', 'Préparer un conseil', 'Séance, délibérations, procès-verbal')
            : '') .
        '</ul>';
    if ($resp && !compte()['avance']) {
        $s .=
            '<p class="note">Pour changer les horaires, l\'apparence, les comptes ou activer des modules, passez en mode avancé, en haut de la page.</p>';
    }
    $f = [];
    if (
        $n = valeur('SELECT count(*) FROM articles WHERE reseau IS NOT NULL AND publie=0 AND (fin IS NULL OR fin>=?)', [
            aujourdhui(),
        ])
    ) {
        $f[] =
            '<li><a href="' .
            chemin('gestion/publications') .
            '">' .
            $n .
            ' proposition' .
            ($n > 1 ? 's' : '') .
            ' de la communauté de communes</a><span>à afficher ou non</span></li>';
    }
    if ($resp && prefixe() === '' && majPrete() && ($d = majEtat()['dispo'])) {
        $f[] =
            '<li><a href="' .
            chemin('gestion/reglages') .
            '#maj">La version ' .
            h($d['version']) .
            ' du logiciel est disponible</a><span>à installer</span></li>';
    }
    foreach ($resp ? attentesModules() : [] as $x) {
        $f[] = '<li><a href="' . chemin($x[0]) . '">' . h($x[1]) . '</a><span>' . h($x[2]) . '</span></li>';
    }
    foreach ($resp ? echeances() : [] as $x) {
        $f[] =
            '<li class="' .
            ($x['retard'] ? 'retard' : '') .
            '"><a href="' .
            chemin("gestion/conseil/$x[id]") .
            '">' .
            h($x['quoi']) .
            '</a><span>' .
            h($x['quand']) .
            '</span></li>';
    }
    if ($resp) {
        foreach (
            lignes(
                "SELECT r.*, s.nom salle FROM reservations r LEFT JOIN salles s ON s.id=r.salle_id WHERE etat='demande' ORDER BY jour",
            )
            as $r
        ) {
            $f[] =
                '<li><a href="' .
                chemin("gestion/salle/$r[id]") .
                '">Demande de salle : ' .
                h($r['nom']) .
                '</a><span>' .
                h($r['salle'] . ', ' . dateFr($r['jour'])) .
                '</span></li>';
        }
    }
    if ($resp) {
        foreach (
            lignes(
                "SELECT r.*, s.nom salle FROM reservations r LEFT JOIN salles s ON s.id=r.salle_id WHERE etat='option' ORDER BY jour",
            )
            as $r
        ) {
            $f[] =
                '<li><a href="' .
                chemin("gestion/salle/$r[id]") .
                '">Contrat à faire signer : ' .
                h($r['nom']) .
                '</a><span>' .
                h($r['salle'] . ', ' . dateFr($r['jour'])) .
                '</span></li>';
        }
    }
    if ($resp && ($n = valeur('SELECT count(*) FROM messages WHERE lu=0'))) {
        $f[] =
            '<li><a href="' .
            chemin('gestion/messages') .
            '">' .
            $n .
            ' message' .
            ($n > 1 ? 's' : '') .
            ' d\'habitants</a><span>à lire</span></li>';
    }
    if (
        $resp &&
        substr((string) reglage('cree', ''), 0, 10) < plus(aujourdhui(), -7) &&
        (!($d = reglage('sauvegarde_sortie')) || $d < plus(aujourdhui(), -35))
    ) {
        $f[] =
            '<li><a href="' .
            chemin('gestion/sauvegarde') .
            '">Mettre une copie du site à l\'abri</a><span>' .
            ($d ? 'la dernière date du ' . h(dateFr($d, false)) : 'jamais faite') .
            '</span></li>';
    }
    if ($a = reglage('associations_a_valider', [])) {
        $f[] =
            '<li><a href="' .
            chemin('gestion/pages') .
            '#associations">Associations à trier</a><span>' .
            count($a) .
            ' repérées dans les données publiques</span></li>';
    }
    $s .=
        '<div class="bord"><section class="carte"><h2>À faire' .
        ($f ? ' <b>' . count($f) . '</b>' : '') .
        '</h2>' .
        ($f ? '<ul class="afaire">' . implode('', $f) . '</ul>' : '<p>Rien n\'attend. Tout est à jour.</p>') .
        '</section>';
    $l = lignes(
        'SELECT * FROM articles WHERE publie=1 AND ' .
            paru() .
            ' AND (fin IS NULL OR fin>=?) AND (jour IS NULL OR jour>=?) ORDER BY id DESC LIMIT 6',
        [aujourdhui(), aujourdhui()],
    );
    if ($resp) {
        menageDuJour();
        [$v, $p] = frequentation();
        $parJour = array_column(
            lignes("SELECT jour, n FROM visites WHERE page='*' AND jour>=?", [plus(aujourdhui(), -29)]),
            'n',
            'jour',
        );
        $max = max(1, ...array_values($parJour ?: [1]));
        $barres = '<svg class="barres mini" viewBox="0 0 300 60" preserveAspectRatio="none" aria-hidden="true">';
        for ($i = 0; $i < 30; $i++) {
            $hh = max(1.5, round(((int) ($parJour[plus(aujourdhui(), $i - 29)] ?? 0) / $max) * 56, 1));
            $barres .=
                '<rect x="' . ($i * 10 + 1) . '" y="' . (60 - $hh) . '" width="8" height="' . $hh . '" rx="1.5"/>';
        }
        $s .=
            '<section class="carte chiffre"><h2>Fréquentation</h2><p class="grand">' .
            number_format($v, 0, ',', ' ') .
            '</p><p>visite' .
            ($v > 1 ? 's' : '') .
            ' ces trente derniers jours, ' .
            number_format($p, 0, ',', ' ') .
            ' page' .
            ($p > 1 ? 's' : '') .
            ' lue' .
            ($p > 1 ? 's' : '') .
            '</p>' .
            $barres .
            '</svg><p><a href="' .
            chemin('gestion/visites') .
            '">Voir le détail</a></p></section>';
    }
    $s .=
        '<section class="carte toute"><h2>En ligne en ce moment</h2>' .
        ($l ? tableau($l) : '<p>Rien n\'est publié pour le moment.</p>') .
        '</section></div>';
    if ($resp && ($ranges ?? false) && $faits < count($pas)) {
        $s .=
            '<div class="rappel-pas"><p class="note">Les premiers pas sont rangés : il en reste ' .
            (count($pas) - $faits) .
            '.</p>' .
            bouton('gestion/pas', 'ressortir', 'Les afficher', 'discret') .
            '</div>';
    }
    if ($resp && compte()['avance'] && !valeur('SELECT 1 FROM articles LIMIT 1')) {
        $s .=
            '<p class="note">La commune avait déjà un site ? <a href="' .
            chemin('gestion/reprise') .
            '">Reprendre ses pages et ses photos</a>.</p>';
    }
    g('Que voulez-vous faire ?', $s, '', true);
}
