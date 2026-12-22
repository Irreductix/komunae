<?php
declare(strict_types=1);
// L'adresse publique du site et les courriels qu'il envoie : par la boîte de la mairie quand elle est branchée (boite.php),
// sinon par l'hébergeur. Et trois petits gestes de formulaire : lire un champ, rediriger, laisser un message.

/** L'adresse de la visite en cours, par exemple « https://mairie-exemple.fr ». Vide si elle n'est pas sûre. */
function origine(): string
{
    $h = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,250}[a-z0-9])?(:\d{1,5})?$/D', $h)) {
        return '';
    }
    return (enHttps() ? 'https' : 'http') . '://' . $h . rtrim(html_entity_decode(chemin()), '/');
}

/**
 * L'adresse écrite dans les courriels. Elle est enregistrée par un responsable connecté, jamais lue dans la visite en cours :
 * sans cela, une visite truquée pourrait faire partir un lien de mot de passe vers un autre site.
 */
function adresseSite(): string
{
    return (string) reglage('url_site', '');
}

/** La boîte aux lettres par laquelle le site envoie : la sienne, ou celle de sa communauté de communes. null : l'hébergeur s'en charge. */
function boiteDuSite(): ?array
{
    $b = reglage('boite') ?: (prefixe() !== '' ? surRacine(fn() => reglage('boite')) : null);
    return is_array($b) && !empty($b['hote']) ? $b : null;
}

/** $plus : en-têtes en plus. $journal : faux pour ne pas garder l'adresse d'un habitant dans la liste des derniers courriels. */
function envoyer(string $a, string $sujet, string $texte, array $plus = [], bool $journal = true): bool
{
    $site = adresseSite();
    $sujet = trim(preg_replace('/\s+/u', ' ', $sujet));
    if ($site === '' || !courrielValide($a)) {
        return false;
    }
    $hote = preg_replace('/^www\./', '', (string) parse_url($site, PHP_URL_HOST));
    $de = courrielValide($x = reglage('expediteur', '')) ? $x : "ne-pas-repondre@$hote";
    $boite = boiteDuSite();
    $nom = reglage('type') ? (string) reglage('nom') : 'Mairie ' . de(reglage('nom'));
    $texte .=
        "\n\n-- \nSite " .
        de(reglage('nom')) .
        "\n$site\n" .
        ($boite
            ? 'Ce message est envoyé automatiquement par le site.'
            : "Ce message est envoyé automatiquement, n'y répondez pas.");
    $parti = false;
    if ($d = getenv('KOMUNAE_COURRIELS')) {
        $parti = (bool) file_put_contents(
            $d . '/' . sprintf('%.4f', microtime(true)) . '-' . bin2hex(random_bytes(3)) . '.txt',
            "De : $de\nÀ : $a\nSujet : $sujet\n\n$texte",
        );
    }
    // essais : on écrit au lieu d'envoyer
    else {
        if ($boite) {
            // par la boîte de la mairie : le courriel arrive, là où celui de l'hébergeur finit souvent dans les indésirables
            require_once RACINE . '/app/boite.php';
            $e = envoyerParBoite($boite, $a, $nom, $sujet, $texte, $plus);
            $parti = $e === '';
            $GLOBALS['komunae_boite_erreur'] = $e;
            if ($e !== (string) reglage('boite_erreur', '')) {
                regler('boite_erreur', $e);
            } // dit dans les Réglages : la mairie voit que sa boîte ne répond plus
        }
        if (!$parti) {
            $courrier = [
                $a,
                mb_encode_mimeheader($sujet, 'UTF-8', 'B', "\r\n"),
                chunk_split(base64_encode($texte)),
                [
                    'From' => mb_encode_mimeheader($nom, 'UTF-8', 'B') . " <$de>",
                    'MIME-Version' => '1.0',
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Content-Transfer-Encoding' => 'base64',
                    'Auto-Submitted' => 'auto-generated',
                ] + $plus,
            ];
            // l'adresse de retour est celle de l'expéditeur : sans elle, bien des boîtes jettent le courriel ; quelques hébergeurs la refusent
            $parti = @mail(...[...$courrier, '-f' . $de]) || @mail(...$courrier);
        } // la boîte ne répond pas : l'hébergeur prend le relais
    }
    if (!$journal) {
        return $parti;
    }
    faire('DELETE FROM courriels WHERE quand < ?', [date('c', time() - 90 * 86400)]);
    faire('INSERT INTO courriels (quand, a, sujet, parti) VALUES (?,?,?,?)', [
        date('c'),
        $a,
        mb_substr($sujet, 0, 150),
        (int) $parti,
    ]);
    return $parti;
}

/** Le courriel de bienvenue, une fois le site créé : il garde l'adresse de l'espace, et montre tout de suite si l'envoi marche. */
function bienvenue(string $a, string $phrase): void
{
    apresLaReponse(
        'bienvenue',
        fn() => envoyer(
            $a,
            $phrase,
            "Bonjour,\n\n$phrase. Pour y revenir et le gérer :\n" .
                adresseSite() .
                "/gestion\n\nGardez ce courriel : si vous le lisez, l'envoi fonctionne, et « Mot de passe oublié » fonctionnera aussi.",
        ),
    );
}

/** Prévient les responsables qui l'ont demandé. Le courriel ne contient jamais ce que l'habitant a écrit, seulement un lien. */
function prevenir(string $sujet, string $texte, string $lien): void
{
    $cle = 'prevenu_' . md5($sujet); // dix minutes entre deux alertes du même genre : un robot ne vide pas le quota d'envoi de l'hébergement
    if ((int) reglage($cle, 0) > time() - 600) {
        return;
    }
    regler($cle, time());
    foreach (
        lignes("SELECT courriel FROM comptes WHERE actif=1 AND prevenir=1 AND role='responsable' AND mdp<>'' LIMIT 10")
        as $c
    ) {
        envoyer(
            $c['courriel'],
            $sujet,
            "Bonjour,\n\n$texte\n\nPour le voir, connectez-vous à " .
                (['reseau' => "l'espace de la communauté de communes", 'vitrine' => "l'espace de l'équipe"][
                    reglage('type')
                ] ??
                    "l'espace mairie") .
                " :\n" .
                adresseSite() .
                "/$lien",
        );
    }
}

function champ(string $n, int $max = 200): string
{
    $v = $_POST[$n] ?? '';
    return is_string($v) ? mb_substr(trim(str_replace("\0", '', mb_scrub($v))), 0, $max) : '';
}

function aller(string $c): never
{
    header('Location: ' . html_entity_decode(chemin($c)), true, 303);
    exit();
}

/**
 * Un mot à afficher en haut de la page suivante. Pour un compte de la mairie, il attend dans sa session.
 * Pour un visiteur, dans un biscuit signé par le site : le serveur ne garde rien, et personne d'autre ne peut y écrire.
 */
function dire(string $m): void
{
    if (sessionVivante()) {
        $_SESSION['message'] = $m;
        return;
    }
    $m = mb_substr($m, 0, 400);
    setcookie(nomSession() . '-message', hash_hmac('sha256', $m, secretDuSite()) . '.' . $m, reglagesBiscuit());
}

/** Rend le mot laissé par dire(), une seule fois. À appeler avant que la page ne parte : le biscuit s'efface à ce moment. */
function motEnAttente(): ?string
{
    if (isset($_SESSION['message'])) {
        $m = $_SESSION['message'];
        unset($_SESSION['message']);
        return is_string($m) ? $m : null;
    }
    $nom = nomSession() . '-message';
    $b = $_COOKIE[$nom] ?? null;
    if (!is_string($b) || $b === '') {
        return null;
    }
    setcookie($nom, '', ['expires' => 1] + reglagesBiscuit());
    [$signe, $m] = array_pad(explode('.', $b, 2), 2, '');
    return hash_equals(hash_hmac('sha256', $m, secretDuSite()), $signe) ? $m : null;
}

/**
 * Une adresse de courriel que le site accepte d'enregistrer ou d'utiliser : bien formée, sans guillemet, espace ni saut de ligne.
 * Ces signes sont permis par la norme, mais ils passeraient tels quels dans le dialogue avec le serveur d'envoi.
 */
function courrielValide(mixed $a): bool
{
    return is_string($a) &&
        strlen($a) <= 254 &&
        !preg_match('/[\s"<>\x5c\x00-\x1f\x7f]/', $a) &&
        filter_var($a, FILTER_VALIDATE_EMAIL) !== false;
}
