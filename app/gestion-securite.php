<?php
declare(strict_types=1);
// Espace mairie : la sécurité des comptes. Qui a protégé le sien par un code sur son téléphone, ce que la mairie exige
// de chacun (double authentification, longueur des mots de passe), et le journal des actions sensibles.

/** Ce que la mairie exige pour la double authentification : valeur du réglage « double_exigee » => [nom, explication]. */
const DOUBLE_EXIGEE = [
    'libre' => ['Chacun choisit', 'Conseillée à tous, imposée à personne.'],
    'responsables' => [
        'Obligatoire pour les responsables',
        'Ceux qui peuvent tout faire protègent leur compte. Les rédacteurs choisissent.',
    ],
    'tous' => ['Obligatoire pour tous', 'Personne n\'entre sans le code de son téléphone.'],
];

/** Ce compte doit-il activer la double authentification avant d'aller plus loin ? Le compte de passage de la communauté de communes n'en a pas. */
function doubleAttendue(array $c): bool
{
    $regle = reglage('double_exigee', 'libre');
    if ($regle === 'libre' || $c['courriel'] === PONT || ($regle === 'responsables' && $c['role'] !== 'responsable')) {
        return false;
    }
    return !valeur('SELECT totp FROM comptes WHERE id=?', [$c['id']]);
}

function gSecurite(bool $post): never
{
    $e = [];
    $moi = ligne('SELECT * FROM comptes WHERE id=?', [compte()['id']]);
    $regle = (string) reglage('double_exigee', 'libre');
    $longueur = longueurMdp();
    if ($post) {
        confirmationExigee('gestion/securite');
        $regle = isset(DOUBLE_EXIGEE[champ('double_exigee')]) ? champ('double_exigee') : 'libre';
        $longueur = in_array((int) champ('mdp_longueur'), [12, 14, 16], true) ? (int) champ('mdp_longueur') : 12;
        if ($regle !== 'libre' && !$moi['totp']) {
            // sans cela, celui qui impose la règle serait le premier arrêté par elle, sans l'avoir jamais essayée
            $e[] =
                'Activez d\'abord la double authentification sur votre propre compte : vous saurez ce que vous demandez aux autres.';
            http_response_code(422);
        } else {
            regler('double_exigee', $regle);
            regler('mdp_longueur', $longueur);
            noter(
                'Règles de sécurité : double authentification « ' .
                    DOUBLE_EXIGEE[$regle][0] .
                    " », mots de passe de $longueur caractères au moins",
            );
            dire('Les règles de sécurité sont enregistrées.');
            aller('gestion/securite');
        }
    }
    $s =
        fautes($e) .
        '<h2>Qui a protégé son compte</h2><table class="liste"><thead><tr><th scope="col">Personne</th><th scope="col">Rôle</th><th scope="col">Code sur le téléphone</th></tr></thead><tbody>';
    foreach (lignes('SELECT * FROM comptes WHERE actif=1 AND courriel<>? ORDER BY id', [PONT]) as $c) {
        $s .=
            '<tr><th scope="row">' .
            h($c['nom']) .
            ((int) $c['id'] === (int) $moi['id'] ? ' (vous)' : '') .
            '</th><td>' .
            ROLES[$c['role']] .
            '</td><td>' .
            ($c['totp']
                ? '<span class="pastille-etat bon">activé</span>'
                : '<span class="pastille-etat conseil">pas encore</span>') .
            '</td></tr>';
    }
    $s .=
        '</tbody></table><p class="note">Avec la double authentification, un mot de passe volé ne suffit plus : il faut aussi le code à six chiffres que donne le téléphone. Elle marche avec Google Authenticator, Microsoft Authenticator, FreeOTP, Aegis et toute application de codes.</p><p><a class="btn second" href="' .
        chemin('gestion/double') .
        '">' .
        ($moi['totp'] ? 'Gérer la mienne' : 'Protéger mon compte') .
        '</a></p><h2>Ce qui est exigé de chacun</h2><form method="post" action="' .
        chemin('gestion/securite') .
        '">' .
        champJeton() .
        '<fieldset><legend>Double authentification</legend>';
    foreach (DOUBLE_EXIGEE as $k => [$nom, $x]) {
        $s .=
            "<label class=\"choix\"><input type=\"radio\" name=\"double_exigee\" value=\"$k\"" .
            ($regle === $k ? ' checked' : '') .
            "> <span><strong>$nom</strong><small>$x</small></span></label>";
    }
    $s .=
        '</fieldset><p><label for="mdp_longueur">Longueur des mots de passe</label><select id="mdp_longueur" name="mdp_longueur">';
    foreach ([12, 14, 16] as $n) {
        $s .= "<option value=\"$n\"" . ($longueur === $n ? ' selected' : '') . ">$n caractères au moins</option>";
    }
    $s .=
        '</select></p><p class="note">Un mot de passe doit toujours être fort : au moins trois sortes de signes parmi minuscules, majuscules, chiffres et autres, ou bien une phrase de 16 caractères ou plus. Les plus courants sont refusés, comme ceux qui reprennent votre nom ou celui de la commune. Une règle plus stricte vaut pour les prochains mots de passe choisis.</p><p><button>Enregistrer</button></p></form>';
    $j = lignes('SELECT * FROM journal ORDER BY id DESC LIMIT 60');
    if ($j) {
        $s .=
            '<h2>Journal</h2><p class="note">Les 60 dernières actions sensibles : connexions, comptes, réglages, publications retirées. Il sert à comprendre ce qui s\'est passé en cas de doute.</p><table class="liste journal"><tbody>';
        foreach ($j as $x) {
            $s .=
                '<tr><td>' .
                h(dateFr(substr($x['quand'], 0, 10), false) . ' à ' . substr($x['quand'], 11, 5)) .
                '</td><td>' .
                h($x['qui']) .
                '</td><td>' .
                h($x['quoi']) .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    }
    g('Sécurité', $s, 'securite');
}
