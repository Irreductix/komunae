<?php
declare(strict_types=1);
// Première ouverture : une commune, un compte, et le site existe.

require_once RACINE . '/app/sources.php';
require_once RACINE . '/app/comptes.php';
require_once RACINE . '/app/garde.php';

/** $verifier : le navigateur vérifie de son côté que les données sont fermées et que les adresses aboutissent. */
function ecran(string $titre, string $corps, bool $verifier = true): never
{
    entetes();
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' .
        h($titre) .
        '</title><link rel="icon" href="' .
        actif('favicon.svg') .
        '"><link rel="stylesheet" href="' .
        actif('gestion.css') .
        '"><link rel="stylesheet" href="' .
        chemin('couleurs.css') .
        '"></head><body class="installation"><p class="marque">' .
        logo() .
        '</p><main>' .
        (installe() ? '' : nonSecurise()) .
        $corps .
        '</main>' .
        (installe() || !$verifier
            ? ''
            : '<script src="' .
                actif('installation.js') .
                '"' .
                (adresseTemoin() ? ' data-temoin="' . h(adresseTemoin()) . '"' : '') .
                ' data-adresse="' .
                chemin('mairie') .
                '" defer></script>') .
        '<script src="' .
        actif('force.js') .
        '" defer></script></body></html>';
    exit();
}
/** Un mot de passe ne doit pas voyager en clair : on propose l'adresse en https avant de commencer. */
function nonSecurise(): string
{
    $h = $_SERVER['HTTP_HOST'] ?? '';
    if (
        enHttps() ||
        preg_match('/^(localhost|127\.|\[::1\]|192\.168\.|10\.)/', $h) ||
        !preg_match('/^[a-z0-9.-]+$/iD', $h)
    ) {
        return '';
    }
    return '<div class="faute"><p><strong>Cette adresse n\'est pas encore sécurisée.</strong> Continuez plutôt sur <a href="https://' .
        h($h) .
        chemin() .
        '">https://' .
        h($h) .
        '</a>. Si cette adresse affiche une erreur, le certificat de votre hébergeur n\'est pas encore prêt : réessayez dans quelques heures.</p></div>';
}
function installation(bool $post): never
{
    if ($post) {
        verifierJeton();
    }
    exigerCle($post);
    if (in_array($_GET['arret'] ?? null, ['donnees', 'adresses'], true)) {
        ecranArret($_GET['arret']); // le navigateur a trouvé les données ouvertes, ou des adresses qui n'aboutissent pas
    }
    if ($post && in_array(champ('etape'), ['creer', 'creer-reseau', 'creer-vitrine'], true)) {
        exigerDonneesFermees();
    }
    $code = $post ? champ('code', 9) : (is_string($_GET['commune'] ?? null) ? $_GET['commune'] : '');

    if ($post && champ('etape') === 'creer-reseau') {
        $e = [];
        if (champ('nom') === '') {
            $e[] = 'Indiquez votre nom.';
        }
        if (!courrielValide(champ('courriel'))) {
            $e[] = 'Le courriel n\'est pas valide.';
        }
        if (
            $r = motDePasseRefuse(motDePasseEnvoye(), [
                champ('nom'),
                champ('courriel'),
                strstr(champ('courriel'), '@', true),
            ])
        ) {
            $e[] = $r;
        }
        if ($e) {
            http_response_code(422);
            apercuReseau($code, $e);
        }
        set_time_limit(120);
        $f = ficheReseau($code);
        if (!$f) {
            muet();
        }
        bd()->beginTransaction();
        if (installe()) {
            bd()->rollBack();
            aller('');
        } // quelqu'un vient de créer le site au même instant
        creerReseau($f);
        $id = faire('INSERT INTO comptes (nom, courriel, mdp, serie) VALUES (?,?,?,?)', [
            champ('nom'),
            mb_strtolower(champ('courriel')),
            password_hash(motDePasseEnvoye(), PASSWORD_DEFAULT),
            random_int(1000, 2000000000),
        ]);
        bd()->commit();
        oublierCle();
        if (origine() !== '') {
            regler('url_site', origine());
        }
        ouvrirSession(ligne('SELECT * FROM comptes WHERE id=?', [$id]));
        noter('Installation créée', champ('nom'));
        dire('L\'installation est prête. Ouvrez le site d\'une première commune.');
        aller('gestion');
    }
    if ($post && champ('etape') === 'creer-vitrine') {
        $e = [];
        if (champ('nom') === '') {
            $e[] = 'Indiquez votre nom.';
        }
        if (!courrielValide(champ('courriel'))) {
            $e[] = 'Le courriel n\'est pas valide.';
        }
        if (
            $r = motDePasseRefuse(motDePasseEnvoye(), [
                champ('nom'),
                champ('courriel'),
                strstr(champ('courriel'), '@', true),
            ])
        ) {
            $e[] = $r;
        }
        if ($e) {
            http_response_code(422);
            ecranVitrine($e);
        }
        bd()->beginTransaction();
        if (installe()) {
            bd()->rollBack();
            aller('');
        } // quelqu'un vient de créer le site au même instant
        foreach (
            [
                'type' => 'vitrine',
                'nom' => NOM,
                'couleurs' => ['#4a4638', '#ff5f3d'],
                'en_ligne' => true,
                'https' => enHttps(),
                'installe' => true,
                'cree' => date('c'),
            ]
            as $k => $v
        ) {
            regler($k, $v);
        }
        $id = faire('INSERT INTO comptes (nom, courriel, mdp, serie, avance) VALUES (?,?,?,?,1)', [
            champ('nom'),
            mb_strtolower(champ('courriel')),
            password_hash(motDePasseEnvoye(), PASSWORD_DEFAULT),
            random_int(1000, 2000000000),
        ]);
        bd()->commit();
        oublierCle();
        if (origine() !== '') {
            regler('url_site', origine());
        }
        ouvrirSession(ligne('SELECT * FROM comptes WHERE id=?', [$id]));
        noter('Vitrine créée', champ('nom'));
        bienvenue(champ('courriel'), 'Votre vitrine est prête');
        dire('La vitrine est prête. Les demandes des communes arriveront ici.');
        aller('gestion');
    }
    if (isset($_GET['vitrine'])) {
        ecranVitrine();
    }
    if (is_string($_GET['epci'] ?? null)) {
        apercuReseau($_GET['epci']);
    }
    if (isset($_GET['reseau'])) {
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
        $s =
            '<p><a href="' .
            chemin() .
            '">Installer plutôt pour une seule commune</a></p><h1>Quelle est votre communauté de communes ?</h1><p class="chapo">Une seule installation portera le site de chaque commune. Vous les ouvrirez une à une, et vous pourrez publier dans toutes à la fois.</p><form method="get" action="' .
            chemin() .
            '" class="recherche"><input type="hidden" name="reseau" value="1"><label for="q">Son nom, ou une partie</label><div><input id="q" name="q" value="' .
            h($q) .
            '" required autofocus maxlength="60"><button>Chercher</button></div></form>';
        if ($q !== '') {
            $l = chercherEpcis($q);
            $s .= $l
                ? '<ul class="communes">'
                : ($l === null
                    ? '<div class="faute" role="alert"><p>L\'annuaire ne répond pas pour le moment. Attendez une minute, puis cliquez de nouveau sur « Chercher ».</p></div>'
                    : '<p>Rien trouvé. Essayez un seul mot du nom.</p>');
            foreach ($l ?? [] as $c) {
                $s .=
                    '<li><a href="?epci=' .
                    h($c['code']) .
                    '"><strong>' .
                    h(nomEpci($c['nom'])) .
                    '</strong> <span>' .
                    number_format($c['population'] ?? 0, 0, ',', ' ') .
                    ' habitants</span></a></li>';
            }
            $s .= $l ? '</ul>' : '';
        }
        ecran('Installer pour une communauté de communes', $s);
    }

    if ($post && champ('etape') === 'creer') {
        $e = [];
        if (champ('nom') === '') {
            $e[] = 'Indiquez votre nom.';
        }
        if (!courrielValide(champ('courriel'))) {
            $e[] = 'Le courriel n\'est pas valide.';
        }
        $mdp = is_string($_POST['mdp'] ?? null) ? $_POST['mdp'] : '';
        if ($r = motDePasseRefuse($mdp, [champ('nom'), champ('courriel'), strstr(champ('courriel'), '@', true)])) {
            $e[] = $r;
        }
        if ($e) {
            http_response_code(422);
            apercu($code, $e);
        }
        set_time_limit(120);
        $f = ficheCommune($code);
        if (!$f) {
            muet();
        }
        bd()->beginTransaction();
        if (installe()) {
            bd()->rollBack();
            aller('');
        } // quelqu'un vient de créer le site au même instant
        creerSite($f);
        $id = faire('INSERT INTO comptes (nom, courriel, mdp, serie) VALUES (?,?,?,?)', [
            champ('nom'),
            mb_strtolower(champ('courriel')),
            password_hash($mdp, PASSWORD_DEFAULT),
            random_int(1000, 2000000000),
        ]);
        bd()->commit();
        oublierCle();
        if (origine() !== '') {
            regler('url_site', origine());
        }
        ouvrirSession(ligne('SELECT * FROM comptes WHERE id=?', [$id]));
        noter('Site créé', champ('nom'));
        bienvenue(champ('courriel'), 'Votre site est prêt');
        dire('Votre site existe. Relisez-le, puis ouvrez-le au public.');
        aller('gestion');
    }
    if ($code !== '') {
        apercu($code);
    }

    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
    $s =
        '<h1>Quelle est votre commune ?</h1><p class="chapo">Le site se remplit ensuite tout seul avec les données publiques. Vous n\'aurez plus qu\'à corriger.</p><form method="get" action="' .
        chemin() .
        '" class="recherche"><label for="q">Nom ou code postal</label><div><input id="q" name="q" value="' .
        h($q) .
        '" required autofocus maxlength="60"><button>Chercher</button></div></form>';
    if ($q !== '') {
        $l = chercherCommunes($q);
        $s .= $l
            ? '<ul class="communes">'
            : ($l === null
                ? '<div class="faute" role="alert"><p>L\'annuaire des communes ne répond pas pour le moment. Ce n\'est pas votre faute : attendez une minute, puis cliquez de nouveau sur « Chercher ».</p></div>'
                : '<p>Aucune commune trouvée. Vérifiez l\'orthographe, ou essayez le code postal.</p>');
        foreach ($l ?? [] as $c) {
            $s .=
                '<li><a href="?commune=' .
                h($c['code']) .
                '"><strong>' .
                h($c['nom']) .
                '</strong> <span>' .
                h(($c['departement']['nom'] ?? '') . ', ' . ($c['codesPostaux'][0] ?? '')) .
                ', ' .
                number_format($c['population'] ?? 0, 0, ',', ' ') .
                ' habitants</span></a></li>';
        }
        $s .= $l ? '</ul>' : '';
    }
    ecran(
        'Créer le site de la commune',
        $s . '<p><a href="?reseau=1">Vous installez pour une communauté de communes ?</a></p>',
    );
}
function apercuReseau(string $code, array $e = []): never
{
    $f = ficheReseau($code);
    if (!$f) {
        muet();
    }
    $s =
        '<p><a href="?reseau=1">Changer</a></p><h1>' .
        h($f['nom']) .
        '</h1><p class="chapo">' .
        count($f['communes']) .
        ' communes : ' .
        h(implode(', ', array_slice(array_column($f['communes'], 'nom'), 0, 6))) .
        (count($f['communes']) > 6 ? '…' : '') .
        '</p><h2>Votre compte</h2>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin() .
        '">' .
        champJeton() .
        '<input type="hidden" name="etape" value="creer-reseau"><input type="hidden" name="code" value="' .
        h($code) .
        '">' .
        '<p><label for="nom">Votre nom</label><input id="nom" name="nom" value="' .
        h(champ('nom')) .
        '" required autocomplete="name"></p>' .
        '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
        h(champ('courriel')) .
        '" required autocomplete="username"></p>' .
        '<p><label for="mdp">Mot de passe, ' .
        longueurMdp() .
        ' caractères au moins</label><input id="mdp" name="mdp" type="password" minlength="' .
        longueurMdp() .
        '" required autocomplete="new-password"></p>' .
        '<p><button>Créer l\'installation</button></p></form>';
    ecran('Installer pour ' . $f['nom'], $s);
}
/** La vitrine du logiciel : réservée à l'équipe qui le présente, aucun lien n'y mène. */
function ecranVitrine(array $e = []): never
{
    ecran(
        'Installer la vitrine',
        '<p><a href="' .
            chemin() .
            '">Installer plutôt le site d\'une commune</a></p><h1>La vitrine de ' .
            NOM .
            '</h1><p class="chapo">Ce mode présente le logiciel : le visiteur écrit le nom de sa commune et voit le site que ' .
            NOM .
            ' lui fabriquerait. Une mairie n\'en a pas besoin.</p><h2>Votre compte</h2>' .
            fautes($e) .
            '<form method="post" action="' .
            chemin() .
            '?vitrine=1">' .
            champJeton() .
            '<input type="hidden" name="etape" value="creer-vitrine">' .
            '<p><label for="nom">Votre nom</label><input id="nom" name="nom" value="' .
            h(champ('nom')) .
            '" required autocomplete="name"></p>' .
            '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
            h(champ('courriel')) .
            '" required autocomplete="username"></p>' .
            '<p><label for="mdp">Mot de passe, ' .
            longueurMdp() .
            ' caractères au moins</label><input id="mdp" name="mdp" type="password" minlength="' .
            longueurMdp() .
            '" required autocomplete="new-password"></p>' .
            '<p><button>Créer la vitrine</button></p></form>',
    );
}
function muet(): never
{
    ecran(
        'Commune introuvable',
        '<h1>Commune introuvable</h1><p>Les données publiques ne répondent pas, ou ce code n\'existe pas. Vérifiez la connexion, puis recommencez.</p><p><a href="' .
            chemin() .
            '">Recommencer</a></p>',
    );
}
function apercu(string $code, array $e = []): never
{
    $f = ficheCommune($code);
    if (!$f) {
        muet();
    }
    $nb = count(array_filter($f['horaires']));
    $l = [
        'Adresse, téléphone' => trim($f['adresse'] . ', ' . $f['telephone'], ', ') ?: null,
        'Horaires' => $nb ? "$nb jour" . ($nb > 1 ? 's' : '') . ' par semaine' : null,
        'Blason' => $f['blason'] ? 'trouvé, il donnera ses couleurs au site' : null,
        'Photo' => $f['photo'] ? 'une image libre, à remplacer par la vôtre' : null,
        'École' => $f['ecoles'] ? implode(', ', array_column($f['ecoles'], 'nom')) : null,
        'Associations' => $f['associations']
            ? count($f['associations']) . ' repérées, à trier par vous avant publication'
            : null,
        'Intercommunalité' => $f['epci']['nom'] ?? null,
        'Carte' => $f['carte']
            ? 'dessinée avec les ' . count($f['carte']['formes']) . ' communes de l\'intercommunalité'
            : null,
    ];
    $s =
        '<p><a href="' .
        chemin() .
        '">Changer de commune</a></p><h1>Ce que nous savons déjà ' .
        h(de($f['nom'])) .
        '</h1><dl class="trouve">';
    foreach ($l as $k => $v) {
        $s .= '<div' . ($v ? '' : ' class="manque"') . "><dt>$k</dt><dd>" . h($v ?? 'à compléter') . '</dd></div>';
    }
    $s .=
        '</dl><h2>Votre compte</h2>' .
        ($e ? '<div class="faute" role="alert"><p>' . implode('<br>', array_map('h', $e)) . '</p></div>' : '') .
        '<form method="post" action="' .
        chemin() .
        '">' .
        champJeton() .
        '<input type="hidden" name="etape" value="creer"><input type="hidden" name="code" value="' .
        h($code) .
        '">' .
        '<p><label for="nom">Votre nom</label><input id="nom" name="nom" value="' .
        h(champ('nom')) .
        '" required autocomplete="name"></p>' .
        '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
        h(champ('courriel') ?: $f['courriel']) .
        '" required autocomplete="username"></p>' .
        '<p><label for="mdp">Mot de passe, ' .
        longueurMdp() .
        ' caractères au moins</label><input id="mdp" name="mdp" type="password" minlength="' .
        longueurMdp() .
        '" required autocomplete="new-password"></p>' .
        '<p><button>Créer le site ' .
        h(de($f['nom'])) .
        '</button></p></form>';
    ecran('Créer le site ' . de($f['nom']), $s);
}
