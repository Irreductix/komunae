<?php
declare(strict_types=1);
// Espace mairie : l'état du site. Une page qui dit d'un coup d'œil ce qui va, ce qui mérite un geste, et ce qui presse.
// Elle sert aussi à qui demande de l'aide : tout ce qu'un dépanneur veut savoir tient dans le dernier encadré.

/** Poids d'un dossier de données, en octets (sans ses sous-dossiers). */
function poidsDossier(string $d): int
{
    $n = 0;
    foreach (@scandir($d) ?: [] as $f) {
        if (is_file("$d/$f")) {
            $n += (int) filesize("$d/$f");
        }
    }
    return $n;
}

/** « 1,4 Mo », « 320 Ko ». */
function poidsLisible(int $octets): string
{
    return $octets >= 1048576
        ? number_format($octets / 1048576, 1, ',', "\u{a0}") . "\u{a0}Mo"
        : number_format(max(1, $octets / 1024), 0, ',', "\u{a0}") . "\u{a0}Ko";
}

/**
 * Les points passés en revue : [état, titre, explication, adresse du geste, nom du geste].
 * L'état est « bon », « conseil » (rien ne casse, mais un geste ferait mieux) ou « alerte » (à régler sans attendre).
 */
function pointsEtat(): array
{
    $l = [];
    $l[] = enLigne()
        ? ['bon', 'Le site est ouvert au public', 'Tout le monde peut le lire.', '', '']
        : [
            'conseil',
            'Le site n\'est pas encore ouvert',
            'Il faut se connecter pour le voir.',
            'gestion#ouvrir',
            'Voir ce qui reste à faire',
        ];
    $l[] = enHttps()
        ? ['bon', 'Les échanges sont chiffrés', 'L\'adresse du site commence par https.', '', '']
        : [
            'alerte',
            'Le site n\'est pas en https',
            'Les mots de passe voyagent en clair. Demandez à votre hébergeur d\'activer le certificat, il est presque toujours gratuit.',
            '',
            '',
        ];
    $l[] = reglage('hebergeur')
        ? ['bon', 'L\'hébergeur est nommé', 'Les mentions légales sont complètes.', '', '']
        : [
            'alerte',
            'L\'hébergeur n\'est pas nommé',
            'La loi demande de l\'indiquer dans les mentions légales.',
            'gestion/reglages#hebergeur',
            'Le renseigner',
        ];
    $d = reglage('sauvegarde_sortie');
    $l[] =
        $d && $d >= plus(aujourdhui(), -35)
            ? [
                'bon',
                'Une copie du site est à l\'abri',
                'La dernière archive date du ' . dateFr($d, false) . '.',
                '',
                '',
            ]
            : [
                $d ? 'conseil' : 'alerte',
                $d ? 'La copie à l\'abri commence à dater' : 'Aucune copie du site n\'est à l\'abri',
                $d
                    ? 'Dernière archive le ' . dateFr($d, false) . '. Une par mois suffit.'
                    : 'Si l\'hébergeur perd le site, rien ne permet de le refaire.',
                'gestion/sauvegarde',
                'Télécharger l\'archive',
            ];
    $l[] = boiteDuSite()
        ? ['bon', 'Les courriels partent par la boîte de la mairie', 'Ils arrivent à coup sûr.', '', '']
        : [
            'conseil',
            'Les courriels partent par l\'hébergeur',
            'Ils finissent souvent dans les indésirables. Branchez la boîte aux lettres de la mairie.',
            'gestion/courriels',
            'La brancher',
        ];
    $sans = (int) valeur(
        "SELECT count(*) FROM comptes WHERE actif=1 AND role='responsable' AND totp IS NULL AND courriel<>?",
        [PONT],
    );
    $l[] = !$sans
        ? [
            'bon',
            'Les responsables ont protégé leur compte',
            'Un code sur le téléphone s\'ajoute au mot de passe.',
            '',
            '',
        ]
        : [
            'conseil',
            $sans > 1
                ? "$sans responsables n'ont pas la double authentification"
                : 'Un responsable n\'a pas la double authentification',
            'Sans elle, un mot de passe volé ouvre tout l\'espace mairie.',
            'gestion/securite',
            'Voir qui',
        ];
    if (prefixe() === '' && majPrete()) {
        $dispo = majEtat()['dispo'] ?? null;
        $l[] = $dispo
            ? [
                'conseil',
                'La version ' . $dispo['version'] . ' du logiciel est disponible',
                'Elle s\'installe d\'un clic.',
                'gestion/reglages#maj',
                'L\'installer',
            ]
            : ['bon', 'Le logiciel est à jour', 'Version ' . VERSION . '.', '', ''];
    }
    $l[] = webpPossible()
        ? [
            'bon',
            'Les photos sont servies dans le format le plus léger',
            'Le serveur sait écrire le format WebP.',
            '',
            '',
        ]
        : [
            'conseil',
            'Les photos restent en JPEG',
            'Ce serveur ne sait pas écrire le format WebP, plus léger. Le site marche, il est seulement un peu plus lourd.',
            '',
            '',
        ];
    return $l;
}

function gEtat(): never
{
    $points = pointsEtat();
    $ordre = ['alerte' => 0, 'conseil' => 1, 'bon' => 2];
    usort($points, fn($a, $b) => $ordre[$a[0]] <=> $ordre[$b[0]]); // ce qui presse d'abord
    $n = array_count_values(array_column($points, 0));
    $mots = ['alerte' => 'À régler', 'conseil' => 'Conseil', 'bon' => 'Bien'];
    $s =
        '<h2 class="large">' .
        (isset($n['alerte'])
            ? 'Un point presse'
            : (isset($n['conseil'])
                ? 'Tout marche, quelques gestes feraient mieux'
                : 'Tout va bien')) .
        '</h2><ul class="points-etat">';
    foreach ($points as [$etat, $titre, $x, $lien, $geste]) {
        $s .=
            '<li class="' .
            $etat .
            '"><span class="pastille-etat ' .
            $etat .
            '">' .
            $mots[$etat] .
            '</span><div><strong>' .
            h($titre) .
            '</strong><br><span class="note">' .
            h($x) .
            '</span>' .
            ($lien ? ' <a href="' . chemin($lien) . '">' . h($geste) . '</a>' : '') .
            '</div></li>';
    }
    $s .= '</ul>';

    $base = (int) @filesize(donnees() . '/komunae.sqlite');
    $photos = poidsDossier(donnees() . '/images') + poidsDossier(donnees() . '/images/vues');
    $docs = poidsDossier(donnees() . '/fichiers');
    $copies = poidsDossier(donnees() . '/sauvegardes');
    $s .= '<h2>Ce que le site occupe</h2><table class="liste"><tbody>';
    foreach (
        [
            'Textes, réglages et comptes' => $base,
            'Photos' => $photos,
            'Documents PDF' => $docs,
            'Copies quotidiennes' => $copies,
            'En tout' => $base + $photos + $docs + $copies,
        ]
        as $t => $o
    ) {
        $s .= '<tr><th scope="row">' . $t . '</th><td>' . poidsLisible($o) . '</td></tr>';
    }
    $s .=
        '</tbody></table><p class="note">' .
        valeur('SELECT count(*) FROM articles') .
        ' publications, ' .
        valeur('SELECT count(*) FROM pages') .
        ' pages, ' .
        valeur('SELECT count(*) FROM photos') .
        ' photos.</p>';

    $ext = array_filter(
        ['pdo_sqlite', 'gd', 'mbstring', 'curl', 'zip', 'fileinfo', 'openssl', 'dom', 'exif'],
        'extension_loaded',
    );
    $s .=
        '<h2>Pour demander de l\'aide</h2><p class="note">Copiez ces lignes dans votre message : elles évitent dix questions.</p><pre class="fiche-aide">' .
        h(
            NOM .
                ' ' .
                VERSION .
                ', base en version ' .
                bd()->query('PRAGMA user_version')->fetchColumn() .
                "\nPHP " .
                PHP_VERSION .
                ' (' .
                PHP_SAPI .
                ")\nExtensions : " .
                implode(', ', $ext) .
                "\nServeur : " .
                (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'inconnu') .
                "\nHébergeur : " .
                (reglage('hebergeur') ?: 'non renseigné') .
                "\nAdresse du site : " .
                (adresseSite() ?: 'non réglée') .
                "\nModules allumés : " .
                (implode(', ', modulesAllumes()) ?: 'aucun'),
        ) .
        '</pre>';
    g('État du site', $s, 'etat');
}
