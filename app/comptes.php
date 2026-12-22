<?php
declare(strict_types=1);
// Comptes de la mairie : connexion, mot de passe oublié, invitations, accès de secours, journal.

/** Compte par lequel la communauté de communes entre dans le site d'une commune. Il n'a pas de mot de passe : on n'y entre que depuis sa console. */
const PONT = 'reseau@komunae.invalid';
require_once RACINE . '/app/double.php';

const ROLES = ['responsable' => 'Responsable', 'redacteur' => 'Rédacteur'];
/** Ce qu'un rédacteur peut ouvrir. Le reste (demandes, messages, conseil, réglages, comptes, archive) est réservé aux responsables. */
const POUR_TOUS = [
    '',
    'sortir',
    'moi',
    'mode',
    'double',
    'publier',
    'supprimer',
    'affiche',
    'publications',
    'pages',
    'photos',
    'rendu',
    'televerser',
];

function espace(bool $majuscule = true): string
{
    $n = (string) reglage('nom');
    if (reglage('type') === 'vitrine') {
        return ($majuscule ? 'E' : 'e') . "space de l'équipe $n";
    }
    $e =
        reglage('type') === 'reseau'
            ? 'espace de la ' . mb_strtolower(mb_substr($n, 0, 1)) . mb_substr($n, 1)
            : 'espace mairie ' . de($n);
    return $majuscule ? 'E' . substr($e, 1) : $e;
}
function motDePasseEnvoye(string $champ = 'mdp'): string
{
    return is_string($_POST[$champ] ?? null) ? $_POST[$champ] : '';
}

/** Dit pourquoi un mot de passe est refusé, ou null s'il convient. */
/** Longueur minimale d'un mot de passe : 12 caractères, ou davantage si la mairie l'a décidé dans « Sécurité ». */
function longueurMdp(): int
{
    return max(12, (int) reglage('mdp_longueur', 12));
}
/** Les mots qu'on retrouve le plus souvent dans les mots de passe : seuls ou entourés de chiffres, ils sont refusés. */
const MOTS_COURANTS = [
    'motdepasse',
    'password',
    'azerty',
    'azertyuiop',
    'qwerty',
    'qwertyuiop',
    'bonjour',
    'soleil',
    'doudou',
    'loulou',
    'chouchou',
    'jetaime',
    'iloveyou',
    'marseille',
    'admin',
    'administrateur',
    'mairie',
    'commune',
    'secret',
    'bienvenue',
    'welcome',
    'football',
    'princesse',
    'chocolat',
    'nicolas',
    'camille',
    'thomas',
    'julien',
    'azertyazerty',
];
/**
 * Dit pourquoi un mot de passe est refusé, ou rend null s'il convient. Un mot de passe doit être fort :
 * assez long, puis trois sortes de signes ou une phrase de 16 caractères, jamais un mot courant ni le nom de la commune.
 */
function motDePasseRefuse(string $mdp, array $proches = []): ?string
{
    if (mb_strlen($mdp) < longueurMdp()) {
        return 'Le mot de passe doit compter au moins ' .
            longueurMdp() .
            ' caractères. Une petite phrase convient très bien.';
    }
    if (strlen($mdp) > 200 || str_contains($mdp, "\0")) {
        return 'Ce mot de passe ne convient pas. Choisissez une phrase plus courte.';
    }
    $m = mb_strtolower($mdp);
    if (
        count(array_unique(mb_str_split($m))) < 5 ||
        preg_match('/^(0?1234567890?\d*|azertyuiop\w*|qwertyuiop\w*|motdepasse\w*|password\w*)$/D', $m)
    ) {
        return 'Ce mot de passe est trop facile à deviner.';
    }
    // fort : trois sortes de signes au moins, ou une vraie phrase. Douze lettres minuscules seules se devinent trop vite.
    $sortes =
        preg_match('/\p{Ll}/u', $mdp) +
        preg_match('/\p{Lu}/u', $mdp) +
        preg_match('/\d/', $mdp) +
        preg_match('/[^\p{L}\d]/u', $mdp);
    if ($sortes < 3 && mb_strlen($mdp) < 16) {
        return 'Ce mot de passe n\'est pas assez fort. Mélangez majuscules, minuscules, chiffres et signes, ou écrivez une phrase d\'au moins 16 caractères.';
    }
    // un mot courant habillé de chiffres (« Bonjour2026! ») reste un mot courant
    if (in_array(preg_replace('/[^\p{L}]/u', '', $m), MOTS_COURANTS, true)) {
        return 'Ce mot de passe est trop facile à deviner.';
    }
    // ce qui reste une fois retirés le nom, le courriel et la commune, sans regarder les accents ni la ponctuation :
    // « Dupont-Verny-1 » n'est qu'un chiffre habillé de deux mots que tout le monde connaît
    $nu = str_replace('-', '', slug($m));
    $reste = $nu;
    foreach ($proches as $p) {
        $p = trim((string) $p) === '' ? '' : str_replace('-', '', slug((string) $p));
        if (strlen($p) >= 4) {
            $reste = str_replace($p, '', $reste);
        }
    }
    if ($reste !== $nu && strlen($reste) < 6) {
        return 'Ce mot de passe ressemble trop à votre nom, à votre courriel ou au nom de la commune.';
    }
    return null;
}

/** Jeton à usage unique : seul son condensé est gardé en base, un vol de la base ne donne aucun lien valable. */
function creerJeton(int $compte, string $quoi, int $duree): string
{
    faire('DELETE FROM jetons WHERE (compte_id=? AND quoi=?) OR expire<?', [$compte, $quoi, time()]);
    $j = bin2hex(random_bytes(32));
    faire('INSERT INTO jetons (compte_id, quoi, empreinte, expire) VALUES (?,?,?,?)', [
        $compte,
        $quoi,
        hash('sha256', $j),
        time() + $duree,
    ]);
    return $j;
}
/** Combien de temps un mot de passe qui vient d'être donné vaut pour les gestes lourds, en secondes. */
const CONFIRMATION = 900;

/**
 * Avant un geste lourd (toucher aux comptes, à la boîte d'envoi, aux règles de sécurité, tout télécharger), le mot de passe
 * doit avoir été donné depuis moins d'un quart d'heure : une session restée ouverte sur un poste, ou volée, ne suffit pas.
 * Sinon le geste n'est pas fait : l'écran qui redemande le mot de passe s'affiche, puis ramène à $retour.
 */
function confirmationExigee(string $retour): void
{
    if (($_SESSION['confirme'] ?? 0) > time() - CONFIRMATION) {
        return;
    }
    $_SESSION['confirmer_retour'] = $retour;
    aller('gestion/confirmer');
}

/** L'écran qui redemande le mot de passe. */
function gConfirmer(bool $post): never
{
    $moi = compte();
    $retour = (string) ($_SESSION['confirmer_retour'] ?? 'gestion');
    $mdp = (string) valeur('SELECT mdp FROM comptes WHERE id=?', [$moi['id']]);
    if ($mdp === '') {
        g(
            'Votre mot de passe',
            '<p>Vous êtes entré depuis la console de la communauté de communes, sans mot de passe. Pour ce geste, repassez par la console : « Entrer » vaut pour un quart d\'heure.</p>',
        );
    }
    $e = [];
    if ($post) {
        $qui = 'compte:' . $moi['id'];
        if (tropDEssais('confirmer', 6, 900, $qui)) {
            $e[] = 'Trop d\'essais. Attendez un quart d\'heure.';
        } elseif (!password_verify(motDePasseEnvoye(), $mdp)) {
            noterEssai('confirmer', $qui);
            noter('Mot de passe refusé avant un geste protégé');
            $e[] = 'Le mot de passe n\'est pas le bon.';
        } else {
            $_SESSION['confirme'] = time();
            unset($_SESSION['confirmer_retour']);
            dire('Merci. Refaites maintenant votre geste : il n\'avait pas été enregistré.');
            aller($retour);
        }
        http_response_code(422);
    }
    g(
        'Votre mot de passe',
        fautes($e) .
            '<p class="chapo">Ce geste touche à la sécurité du site. Pour être sûr que c\'est bien vous, redonnez votre mot de passe. Il vaudra pour un quart d\'heure.</p>' .
            '<h2>C\'est bien vous ?</h2><form method="post" action="' .
            chemin('gestion/confirmer') .
            '">' .
            champJeton() .
            '<p><label for="mdp">Votre mot de passe</label><input id="mdp" name="mdp" type="password" required autocomplete="current-password"></p><p><button>Continuer</button></p></form>' .
            '<h2>Ce que ce mot de passe protège</h2><ul><li>Inviter quelqu\'un, changer un rôle, fermer un accès : qui entre dans l\'espace mairie, et avec quels droits.</li><li>Changer la boîte par laquelle partent les courriels : c\'est par elle que passent les liens « mot de passe oublié ».</li><li>Changer les règles de sécurité : la double authentification, la longueur des mots de passe.</li><li>Télécharger l\'archive de tout le site : elle contient les messages et les demandes des habitants.</li></ul><p class="note">Un poste resté ouvert sur l\'espace mairie ne suffit donc pas pour faire ces gestes : il faut aussi connaître le mot de passe.</p>',
    );
}

function ouvrirSession(array $c): void
{
    demarrerSession();
    session_regenerate_id(true);
    unset($_SESSION['jeton']);
    $_SESSION['confirme'] = time(); // le mot de passe vient d'être donné : il vaut pour les gestes lourds du quart d'heure qui suit
    $_SESSION['compte'] = (int) $c['id'];
    $_SESSION['serie'] = (int) $c['serie'];
    $_SESSION['vu'] = time();
    faire('UPDATE comptes SET vu=? WHERE id=?', [date('c'), $c['id']]);
}
/** Change le mot de passe et ferme toutes les sessions ouvertes ailleurs avec l'ancien. */
function changerMotDePasse(int $id, string $mdp): array
{
    faire('UPDATE comptes SET mdp=?, serie=serie+1 WHERE id=?', [password_hash($mdp, PASSWORD_DEFAULT), $id]);
    faire('DELETE FROM jetons WHERE compte_id=?', [$id]);
    return ligne('SELECT * FROM comptes WHERE id=?', [$id]);
}
function lienAcces(string $j): string
{
    return adresseSite() . "/gestion/acces/$j";
}

/* ---------- Avant d'être connecté ---------- */

function avantConnexion(string $p, bool $post): never
{
    require_once RACINE . '/app/installation.php';
    if ($p === 'oubli') {
        oubli($post);
    }
    if ($p === 'code') {
        saisirCode($post);
    }
    if ($p === 'secours') {
        secours($post);
    }
    connexion($post);
}
/** Faux condensé, au même coût que les vrais : un compte inconnu met le même temps à répondre qu'un compte connu. */
function leurre(): string
{
    $l = (string) reglage('leurre', '');
    if ($l === '' || password_needs_rehash($l, PASSWORD_DEFAULT)) {
        regler('leurre', $l = password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT));
    }
    return $l;
}
function connexion(bool $post): never
{
    $e = $post && !isset($_POST['mdp']) ? 'Votre session a expiré. Reconnectez-vous, puis recommencez.' : ''; // un formulaire envoyé trop tard n'est pas un essai de connexion
    if ($post && isset($_POST['mdp'])) {
        $courriel = mb_strtolower(champ('courriel'));
        $c = ligne('SELECT * FROM comptes WHERE courriel=? AND actif=1', [$courriel]);
        $couple = adresseVisiteur() . " $courriel"; // huit essais par personne et par compte ; les plafonds larges arrêtent les attaques venues de partout
        if (
            tropDEssais('connexion', 8, 900, $couple) ||
            tropDEssais('connexion', 40, 900) ||
            tropDEssais('connexion', 60, 900, "compte:$courriel")
        ) {
            $e = 'Trop d\'essais. Attendez un quart d\'heure, ou utilisez « Mot de passe oublié ».';
        } elseif (password_verify(motDePasseEnvoye(), $c['mdp'] ?? '' ?: leurre()) && $c) {
            if (password_needs_rehash($c['mdp'], PASSWORD_DEFAULT)) {
                faire('UPDATE comptes SET mdp=? WHERE id=?', [
                    password_hash(motDePasseEnvoye(), PASSWORD_DEFAULT),
                    $c['id'],
                ]);
            }
            if ($c['totp']) {
                attendreCode($c);
            } // le mot de passe est bon, il manque le code du téléphone
            ouvrirSession($c);
            noter('Connexion', $c['nom']);
            aller('gestion');
        } else {
            noterEssai('connexion');
            noterEssai('connexion', $couple);
            noterEssai('connexion', "compte:$courriel");
            $e = 'Courriel ou mot de passe incorrect.';
        }
        http_response_code(422);
    } elseif ($post) {
        http_response_code(403);
    }
    ecran(
        espace(),
        '<h1>' .
            h(espace()) .
            '</h1>' .
            fautes($e ? [$e] : []) .
            '<form method="post" action="' .
            chemin('gestion') .
            '">' .
            champJeton() .
            '<p><label for="courriel">Courriel</label><input id="courriel" name="courriel" type="email" value="' .
            h(champ('courriel')) .
            '" required autocomplete="username"></p><p><label for="mdp">Mot de passe</label><input id="mdp" name="mdp" type="password" required autocomplete="current-password"></p><p><button>Entrer</button></p></form>' .
            '<p><a href="' .
            chemin('gestion/oubli') .
            '">Mot de passe oublié ?</a></p><p><a href="' .
            chemin() .
            '">Revenir au site</a></p>',
    );
}
/** La réponse est la même qu'un compte existe ou non : on n'apprend rien à qui essaie des adresses. */
function oubli(bool $post): never
{
    if ($post) {
        if (!tropDEssais('oubli', 5, 3600)) {
            noterEssai('oubli');
            $c = ligne('SELECT * FROM comptes WHERE courriel=? AND actif=1', [mb_strtolower(champ('courriel'))]);
            if (
                $c &&
                $c['courriel'] !== PONT &&
                !valeur("SELECT 1 FROM jetons WHERE compte_id=? AND quoi='mdp' AND expire>?", [$c['id'], time() + 3300])
            ) {
                // un courriel par compte toutes les cinq minutes, pas plus
                $lien = lienAcces(creerJeton((int) $c['id'], 'mdp', 3600));
                // le courriel part une fois la réponse envoyée : elle met le même temps, qu'un compte existe ou non
                apresLaReponse(
                    'oubli',
                    fn() => envoyer(
                        $c['courriel'],
                        'Choisir un nouveau mot de passe',
                        "Bonjour,\n\nUn nouveau mot de passe a été demandé pour votre compte de l'espace mairie.\n\nPour le choisir, ouvrez ce lien dans l'heure qui vient :\n$lien\n\nSi la demande ne vient pas de vous, ne faites rien : votre mot de passe actuel reste valable.",
                    ),
                );
            }
        }
        ecran(
            'Regardez votre boîte de réception',
            '<h1>Regardez votre boîte de réception</h1><p class="chapo">Si un compte existe à cette adresse, un courriel vient de partir. Son lien est valable une heure.</p><p>Rien reçu après dix minutes ? Regardez dans les courriers indésirables. Sinon, l\'envoi n\'est sans doute pas réglé chez votre hébergeur : voyez <a href="' .
                chemin('gestion/secours') .
                '">comment entrer sans courriel</a>.</p><p><a href="' .
                chemin('gestion') .
                '">Revenir à la connexion</a></p>',
        );
    }
    ecran(
        'Mot de passe oublié',
        '<h1>Mot de passe oublié</h1><p class="chapo">Indiquez le courriel de votre compte. Vous recevrez un lien pour choisir un nouveau mot de passe.</p><form method="post" action="' .
            chemin('gestion/oubli') .
            '">' .
            champJeton() .
            '<p><label for="courriel">Courriel</label><input id="courriel" name="courriel" type="email" required autocomplete="username"></p><p><button>Recevoir le lien</button></p></form><p><a href="' .
            chemin('gestion') .
            '">Revenir à la connexion</a></p>',
    );
}
function formulaireNouveauMdp(string $action, string $avant = ''): string
{
    return '<form method="post" action="' .
        chemin($action) .
        '">' .
        champJeton() .
        $avant .
        '<p><label for="mdp">Nouveau mot de passe, ' .
        longueurMdp() .
        ' caractères au moins</label><input id="mdp" name="mdp" type="password" minlength="' .
        longueurMdp() .
        '" required autocomplete="new-password"></p>' .
        '<p><label for="mdp2">Le même, une seconde fois</label><input id="mdp2" name="mdp2" type="password" minlength="12" required autocomplete="new-password"></p><p><button>Enregistrer et entrer</button></p></form>';
}
/** Lien reçu par courriel : nouveau mot de passe, ou première entrée d'une personne invitée. */
function acces(string $j, bool $post): never
{
    require_once RACINE . '/app/installation.php';
    if (!preg_match('/^[a-f0-9]{64}$/D', $j)) {
        $j = '';
    }
    $c = ligne(
        'SELECT c.*, j.quoi FROM jetons j JOIN comptes c ON c.id=j.compte_id WHERE j.empreinte=? AND j.expire>? AND c.actif=1',
        [hash('sha256', $j), time()],
    );
    if (!$c) {
        http_response_code(410);
        ecran(
            'Lien expiré',
            '<h1>Ce lien ne fonctionne plus</h1><p class="chapo">Il a déjà servi, ou il a dépassé sa durée.</p><p><a href="' .
                chemin('gestion/oubli') .
                '">Demander un nouveau lien</a></p>',
        );
    }
    if ($c['quoi'] === 'pont') {
        faire('DELETE FROM jetons WHERE compte_id=?', [$c['id']]);
        ouvrirSession($c);
        aller('gestion');
    } // la communauté de communes entre depuis sa console
    $e = null;
    if ($post) {
        $mdp = motDePasseEnvoye();
        $e =
            $mdp !== motDePasseEnvoye('mdp2')
                ? 'Les deux mots de passe sont différents.'
                : motDePasseRefuse($mdp, [
                    $c['nom'],
                    $c['courriel'],
                    strstr($c['courriel'], '@', true),
                    reglage('nom'),
                ]);
        if (!$e) {
            $c2 = changerMotDePasse((int) $c['id'], $mdp);
            noter($c['quoi'] === 'invitation' ? 'Première connexion' : 'Mot de passe changé par courriel', $c['nom']);
            if ($c2['totp']) {
                attendreCode($c2);
            } // un lien reçu par courriel ne dispense pas du code du téléphone
            ouvrirSession($c2);
            dire('Votre mot de passe est enregistré.');
            aller('gestion');
        }
        http_response_code(422);
    }
    $t = $c['quoi'] === 'invitation' ? 'Bienvenue, ' . $c['nom'] : 'Nouveau mot de passe';
    ecran(
        $t,
        '<h1>' .
            h($t) .
            '</h1><p class="chapo">Choisissez votre mot de passe pour l\'espace mairie ' .
            h(de(reglage('nom'))) .
            '. Une petite phrase est facile à retenir et solide.</p>' .
            fautes($e ? [$e] : []) .
            formulaireNouveauMdp("gestion/acces/$j"),
    );
}
/**
 * Entrer sans courriel. Seule une personne qui a la main sur l'hébergement peut déposer le fichier,
 * et elle seule connaît le mot qu'elle y a écrit. Le fichier vaut une heure et ne sert qu'une fois.
 */
function secours(bool $post): never
{
    $f = donnees() . '/secours.txt';
    $mot =
        is_file($f) && filemtime($f) > time() - 3600 ? trim((string) file_get_contents($f, false, null, 0, 300)) : '';
    $pret =
        strlen($mot) >= 8 && !hash_equals((string) reglage('secours_servi', ''), hash('sha256', $mot . filemtime($f)));
    $e = null;
    if ($post) {
        if (tropDEssais('secours', 5, 900) || tropDEssais('secours', 30, 3600, 'tous')) {
            $e = 'Trop d\'essais. Attendez un quart d\'heure.';
        } elseif (!$pret || !hash_equals($mot, motDePasseEnvoye('mot'))) {
            noterEssai('secours');
            noterEssai('secours', 'tous');
            $e = 'Le mot ne correspond pas au fichier secours.txt, ou ce fichier a plus d\'une heure.';
        } else {
            $c = ligne('SELECT * FROM comptes WHERE courriel=? AND courriel<>? AND actif=1', [
                mb_strtolower(champ('courriel')),
                PONT,
            ]);
            $mdp = motDePasseEnvoye();
            if (!$c) {
                $e =
                    'Aucun compte actif à cette adresse. Comptes existants : ' .
                    implode(
                        ', ',
                        array_column(
                            lignes('SELECT courriel FROM comptes WHERE actif=1 AND courriel<>? ORDER BY id', [PONT]),
                            'courriel',
                        ),
                    ) .
                    '.';
            } elseif ($mdp !== motDePasseEnvoye('mdp2')) {
                $e = 'Les deux mots de passe sont différents.';
            } else {
                $e = motDePasseRefuse($mdp, [$c['nom'], $c['courriel'], reglage('nom'), $mot]);
            }
            if (!$e) {
                regler('secours_servi', hash('sha256', $mot . filemtime($f)));
                @unlink($f);
                faire("UPDATE comptes SET totp=NULL, totp_pas=0, secours='[]' WHERE id=?", [$c['id']]); // qui tient l'hébergement tient le site : cette porte retire aussi la double authentification
                ouvrirSession(changerMotDePasse((int) $c['id'], $mdp));
                noter('Entrée par le fichier de secours', $c['nom']);
                dire(
                    'Votre mot de passe est enregistré.' .
                        (is_file($f) ? ' Supprimez maintenant le fichier secours.txt.' : ''),
                );
                aller('gestion');
            }
        }
        http_response_code(422);
    }
    $s =
        '<h1>Entrer sans courriel</h1><p class="chapo">Cette porte est réservée à la personne qui gère l\'hébergement du site.</p><ol><li>Sur votre ordinateur, créez un fichier texte nommé <strong>secours.txt</strong>. Écrivez dedans un mot de votre choix, de 8 caractères au moins.</li><li>Avec le gestionnaire de fichiers de votre hébergeur, déposez-le dans le dossier <strong>donnees</strong> du site.</li><li>Dans l\'heure qui suit, revenez sur cette page et remplissez le formulaire.</li></ol>' .
        fautes($e ? [$e] : []) .
        formulaireNouveauMdp(
            'gestion/secours',
            '<p><label for="mot">Le mot écrit dans secours.txt</label><input id="mot" name="mot" type="password" required autocomplete="off"></p><p><label for="courriel">Courriel de votre compte</label><input id="courriel" name="courriel" type="email" value="' .
                h(champ('courriel')) .
                '" required autocomplete="username"></p>',
        ) .
        '<p><a href="' .
        chemin('gestion') .
        '">Revenir à la connexion</a></p>';
    ecran('Entrer sans courriel', $s);
}

/* ---------- Une fois connecté ---------- */

function gMoi(bool $post): never
{
    $c = ligne('SELECT * FROM comptes WHERE id=?', [compte()['id']]);
    if ($c['courriel'] === PONT) {
        g(
            'Mon compte',
            '<p>Vous êtes entré depuis la console de la communauté de communes. Ce compte n\'a ni courriel ni mot de passe à régler.</p>',
            'moi',
        );
    }
    $e = [];
    if ($post) {
        $nom = champ('nom', 80);
        $courriel = mb_strtolower(champ('courriel'));
        $mdp = motDePasseEnvoye('mdp');
        $sensible = $courriel !== $c['courriel'] || $mdp !== '';
        if ($nom === '') {
            $e[] = 'Indiquez votre nom.';
        }
        if (!courrielValide($courriel) || str_ends_with($courriel, '.invalid')) {
            $e[] = 'Le courriel n\'est pas valide.';
        } elseif ($courriel !== $c['courriel'] && valeur('SELECT 1 FROM comptes WHERE courriel=?', [$courriel])) {
            $e[] = 'Un autre compte utilise déjà ce courriel.';
        }
        if ($sensible && tropDEssais('moi', 6, 900, 'compte:' . $c['id'])) {
            $e[] = 'Trop d\'essais. Attendez un quart d\'heure.';
        } elseif ($sensible && !password_verify(motDePasseEnvoye('actuel'), $c['mdp'])) {
            noterEssai('moi', 'compte:' . $c['id']);
            $e[] = 'Pour changer le courriel ou le mot de passe, donnez votre mot de passe actuel.';
        }
        if ($mdp !== '' && $mdp !== motDePasseEnvoye('mdp2')) {
            $e[] = 'Les deux nouveaux mots de passe sont différents.';
        } elseif (
            $mdp !== '' &&
            ($r = motDePasseRefuse($mdp, [$nom, $courriel, strstr($courriel, '@', true), reglage('nom')]))
        ) {
            $e[] = $r;
        }
        if (!$e) {
            faire('UPDATE comptes SET nom=?, courriel=?, prevenir=? WHERE id=?', [
                $nom,
                $courriel,
                $c['role'] === 'responsable' ? (int) (champ('prevenir') === '1') : $c['prevenir'],
                $c['id'],
            ]);
            if ($courriel !== $c['courriel']) {
                faire('DELETE FROM jetons WHERE compte_id=?', [$c['id']]);
                noter("Courriel changé : $c[courriel] devient $courriel");
                envoyer(
                    $c['courriel'],
                    'Le courriel de votre compte a changé',
                    "Bonjour,\n\nLe courriel de votre compte de l'espace mairie est maintenant $courriel.\n\nSi ce changement ne vient pas de vous, prévenez tout de suite un responsable du site.",
                );
            }
            if ($mdp !== '') {
                ouvrirSession(changerMotDePasse((int) $c['id'], $mdp));
                noter('Mot de passe changé');
            }
            dire('Votre compte est à jour.');
            aller('gestion/moi');
        }
        http_response_code(422);
    }
    $v = fn(string $k) => h($post ? champ($k) : $c[$k]);
    $s =
        fautes($e) .
        '<form method="post" action="' .
        chemin('gestion/moi') .
        '" class="etroit">' .
        champJeton() .
        '<p><label for="nom">Votre nom</label><input id="nom" name="nom" value="' .
        $v('nom') .
        '" required maxlength="80" autocomplete="name"></p>' .
        '<p><label for="courriel">Votre courriel</label><input id="courriel" name="courriel" type="email" value="' .
        $v('courriel') .
        '" required autocomplete="username"></p>' .
        ($c['role'] === 'responsable'
            ? '<label class="choix"><input type="checkbox" name="prevenir" value="1"' .
                ($c['prevenir'] ? ' checked' : '') .
                '> Me prévenir par courriel quand un habitant écrit ou demande une salle</label>'
            : '') .
        '<h2>Changer de mot de passe</h2><p class="note">Laissez vide pour garder le même. Les autres appareils connectés à votre compte seront déconnectés.</p>' .
        '<p><label for="mdp">Nouveau mot de passe, ' .
        longueurMdp() .
        ' caractères au moins</label><input id="mdp" name="mdp" type="password" minlength="' .
        longueurMdp() .
        '" autocomplete="new-password"></p>' .
        '<p><label for="mdp2">Le même, une seconde fois</label><input id="mdp2" name="mdp2" type="password" minlength="12" autocomplete="new-password"></p>' .
        '<h2>Pour confirmer</h2><p><label for="actuel">Mot de passe actuel</label><input id="actuel" name="actuel" type="password" autocomplete="current-password" aria-describedby="aa"><small id="aa">Demandé seulement si vous changez le courriel ou le mot de passe.</small></p><p><button>Enregistrer</button></p></form>' .
        '<h2>Double authentification</h2><p>' .
        ($c['totp']
            ? 'Elle est active : à chaque connexion, votre téléphone donne un code.'
            : 'Pas encore activée. Avec elle, un mot de passe volé ne suffit plus pour entrer.') .
        '</p><p><a class="btn second" href="' .
        chemin('gestion/double') .
        '">' .
        ($c['totp'] ? 'La gérer' : 'L\'activer') .
        '</a></p>';
    g('Mon compte', $s, 'moi');
}
function gComptes(bool $post): never
{
    $moi = compte();
    $e = [];
    if ($post) {
        confirmationExigee('gestion/comptes');
        $faire = champ('faire');
        if ($faire === 'inviter') {
            $nom = champ('nom', 80);
            $courriel = mb_strtolower(champ('courriel'));
            $role = champ('role');
            if ($nom === '') {
                $e[] = 'Indiquez le nom de la personne.';
            }
            if (!courrielValide($courriel) || str_ends_with($courriel, '.invalid')) {
                $e[] = 'Le courriel n\'est pas valide.';
            } elseif (valeur('SELECT 1 FROM comptes WHERE courriel=?', [$courriel])) {
                $e[] = 'Un compte existe déjà avec ce courriel.';
            }
            if (!isset(ROLES[$role])) {
                $e[] = 'Choisissez un rôle.';
            }
            if (valeur('SELECT count(*) FROM comptes') >= 40) {
                $e[] = 'Le site est limité à 40 comptes.';
            }
            if (!$e) {
                $id = faire("INSERT INTO comptes (nom, courriel, mdp, role, serie) VALUES (?,?,'',?,?)", [
                    $nom,
                    $courriel,
                    $role,
                    random_int(1000, 2000000000),
                ]); // série tirée au hasard : le numéro d'un compte supprimé peut resservir, pas sa session
                noter("Compte créé pour $nom, " . mb_strtolower(ROLES[$role]));
                inviter($id);
            }
            http_response_code(422);
        } elseif (ctype_digit(champ('id')) && ($c = ligne('SELECT * FROM comptes WHERE id=?', [(int) champ('id')]))) {
            if ($c['courriel'] === PONT && !in_array($faire, ['fermer', 'rouvrir'], true)) {
                aller('gestion/comptes');
            } // l'accès de la communauté de communes s'ouvre ou se ferme, rien d'autre
            if ($faire === 'renvoyer' && $c['actif'] && $c['mdp'] === '') {
                inviter((int) $c['id']);
            } // jamais de lien d'entrée pour un compte qui a déjà son mot de passe
            if ((int) $c['id'] === (int) $moi['id']) {
                dire('Vous ne pouvez pas modifier votre propre accès ici : un autre responsable doit le faire.');
                aller('gestion/comptes');
            }
            if ($faire === 'role' && isset(ROLES[champ('role')])) {
                faire('UPDATE comptes SET role=?, serie=serie+1 WHERE id=?', [champ('role'), $c['id']]);
                noter("$c[nom] devient " . mb_strtolower(ROLES[champ('role')]));
                dire('Rôle modifié.');
            }
            if ($faire === 'sans2fa') {
                faire("UPDATE comptes SET totp=NULL, totp_pas=0, secours='[]', serie=serie+1 WHERE id=?", [$c['id']]);
                noter("Double authentification retirée pour $c[nom]");
                dire("La double authentification de $c[nom] est retirée. Son mot de passe suffit de nouveau.");
            }
            if ($faire === 'fermer') {
                faire('UPDATE comptes SET actif=0, serie=serie+1 WHERE id=?', [$c['id']]);
                faire('DELETE FROM jetons WHERE compte_id=?', [$c['id']]);
                noter("Accès fermé : $c[nom]");
                dire("L'accès de $c[nom] est fermé.");
            }
            if ($faire === 'rouvrir') {
                faire('UPDATE comptes SET actif=1 WHERE id=?', [$c['id']]);
                noter("Accès rouvert : $c[nom]");
                dire("L'accès de $c[nom] est rouvert.");
            }
            if ($faire === 'supprimer' && !$c['actif']) {
                faire('DELETE FROM comptes WHERE id=?', [$c['id']]);
                noter("Compte supprimé : $c[nom]");
                dire("Le compte de $c[nom] est supprimé.");
            }
            aller('gestion/comptes');
        } else {
            aller('gestion/comptes');
        }
    }
    $s =
        fautes($e) .
        '<table class="liste"><thead><tr><th scope="col">Personne</th><th scope="col">Rôle</th><th scope="col">Dernière connexion</th><th scope="col">Actions</th></tr></thead><tbody>';
    foreach (lignes('SELECT * FROM comptes ORDER BY actif DESC, id') as $c) {
        $soi = (int) $c['id'] === (int) $moi['id'];
        $pont = $c['courriel'] === PONT;
        $etat = !$c['actif']
            ? 'accès fermé'
            : ($pont
                ? 'entre depuis sa console'
                : ($c['mdp'] === ''
                    ? 'invitation en attente'
                    : ($c['vu']
                        ? dateFr(substr($c['vu'], 0, 10), false)
                        : 'jamais')));
        $f = fn(string $faire, string $t, string $cl = 'second', string $plus = '') => '<form method="post" action="' .
            chemin('gestion/comptes') .
            '" class="simple">' .
            champJeton() .
            '<input type="hidden" name="id" value="' .
            $c['id'] .
            '">' .
            $plus .
            '<button name="faire" value="' .
            $faire .
            '" class="petit ' .
            $cl .
            '">' .
            $t .
            '<span class="cache"> : ' .
            h($c['nom']) .
            '</span></button></form>';
        $a = $soi ? '<a href="' . chemin('gestion/moi') . '">Mon compte</a>' : '';
        if ($pont && !$soi) {
            $a = $c['actif'] ? $f('fermer', 'Fermer l\'accès', 'danger') : $f('rouvrir', 'Rouvrir l\'accès');
        } elseif (!$soi && $c['actif']) {
            $a .=
                ($c['mdp'] === '' ? $f('renvoyer', 'Renvoyer l\'invitation') : '') .
                $f(
                    'role',
                    $c['role'] === 'responsable' ? 'Passer rédacteur' : 'Passer responsable',
                    'second',
                    '<input type="hidden" name="role" value="' .
                        ($c['role'] === 'responsable' ? 'redacteur' : 'responsable') .
                        '">',
                ) .
                ($c['totp'] ? $f('sans2fa', 'Retirer la double authentification') : '') .
                $f('fermer', 'Fermer l\'accès', 'danger');
        }
        if (!$soi && !$pont && !$c['actif']) {
            $a .= $f('rouvrir', 'Rouvrir l\'accès') . $f('supprimer', 'Supprimer', 'danger');
        }
        $s .=
            '<tr' .
            ($c['actif'] ? '' : ' class="ferme"') .
            '><th scope="row">' .
            h($c['nom']) .
            ($soi ? ' (vous)' : '') .
            '<br><span class="note">' .
            h($pont ? 'accès de la communauté de communes' : $c['courriel']) .
            '</span></th><td>' .
            ROLES[$c['role']] .
            ($c['totp'] ? '<br><span class="note">double authentification</span>' : '') .
            '</td><td>' .
            h($etat) .
            '</td><td class="actions">' .
            $a .
            '</td></tr>';
    }
    $s .=
        '</tbody></table><p class="note">Un <strong>responsable</strong> peut tout faire. Un <strong>rédacteur</strong> publie les actualités, les événements, les pages et les photos, mais ne voit ni les messages des habitants, ni les demandes de salle, ni les réglages.</p>' .
        '<h2>Inviter une personne</h2><form method="post" action="' .
        chemin('gestion/comptes') .
        '" class="etroit en-ligne">' .
        champJeton() .
        '<p><label for="nom">Son nom</label><input id="nom" name="nom" value="' .
        h(champ('nom')) .
        '" required maxlength="80"></p><p><label for="courriel">Son courriel</label><input id="courriel" name="courriel" type="email" value="' .
        h(champ('courriel')) .
        '" required></p>' .
        '<fieldset><legend>Son rôle</legend><label class="choix"><input type="radio" name="role" value="redacteur" checked> Rédacteur</label><label class="choix"><input type="radio" name="role" value="responsable"> Responsable</label></fieldset>' .
        '<p><button name="faire" value="inviter">Envoyer l\'invitation</button></p></form>';
    $s .=
        '<h2>Sécurité des comptes</h2><p>Qui a protégé son compte par un code sur son téléphone, ce que la mairie exige de chacun, et le journal des actions sensibles.</p><p><a class="btn second" href="' .
        chemin('gestion/securite') .
        '">Ouvrir « Sécurité »</a></p>';
    g('Comptes', $s, 'comptes');
}
/** Envoie le lien de première entrée, valable sept jours, et le montre au responsable au cas où le courriel se perdrait. */
function inviter(int $id): never
{
    $c = ligne('SELECT * FROM comptes WHERE id=?', [$id]);
    $lien = lienAcces(creerJeton($id, 'invitation', 7 * 86400));
    $parti = envoyer(
        $c['courriel'],
        'Votre accès à l\'espace mairie',
        "Bonjour $c[nom],\n\n" .
            compte()['nom'] .
            " vous ouvre un accès à l'espace mairie du site " .
            de(reglage('nom')) .
            ".\n\nPour choisir votre mot de passe, ouvrez ce lien dans les sept jours :\n$lien",
    );
    dire(
        ($parti
            ? "Invitation envoyée à $c[courriel]. Si elle n'arrive pas, transmettez ce lien vous-même"
            : "Le courriel n'a pas pu partir. Transmettez ce lien vous-même à $c[nom]") .
            ", il est valable sept jours : $lien",
    );
    aller('gestion/comptes');
}
