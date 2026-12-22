<?php
declare(strict_types=1);
// Site public : la page de la mairie et son formulaire de contact, avec les contrôles communs à tous les formulaires des habitants.

function mairie(array $e = []): never
{
    $s =
        '<div class="large mairie"><section aria-labelledby="hor"><h2 id="hor">Horaires</h2>' .
        tableHoraires(reglage('horaires')) .
        '</section><section aria-labelledby="con"><h2 id="con">Contact</h2>' .
        adresse() .
        '<p>Téléphone : ' .
        telephone() .
        (reglage('courriel')
            ? '<br>Courriel : <a href="mailto:' . h(reglage('courriel')) . '">' . h(reglage('courriel')) . '</a>'
            : '') .
        '</p>' .
        texte((string) reglage('mairie_texte', '')) .
        '</section></div>';
    if ($el = lignes('SELECT * FROM elus ORDER BY ordre, id')) {
        $gr = [];
        foreach ($el as $x) {
            $gr[$x['fonction']][] = $x['nom'];
        }
        $s .= '<section class="bande" aria-labelledby="elu"><div class="large"><h2 id="elu">Les élus</h2>';
        foreach ($gr as $f => $n) {
            $s .=
                '<h3>' .
                h($f) .
                '</h3><ul class="elus">' .
                implode('', array_map(fn($x) => '<li>' . h($x) . '</li>', $n)) .
                '</ul>';
        }
        $s .= (reglage('elus_note') ? '<p class="note">' . h(reglage('elus_note')) . '</p>' : '') . '</div></section>';
    }
    $s .=
        '<section class="large ecrire" id="ecrire"><div><h2>Écrire à la mairie</h2><p>Votre message arrive directement au secrétariat, qui vous répond par courriel.</p></div><div>' .
        fautes($e) .
        '<form method="post" action="' .
        chemin('mairie') .
        '">' .
        champJeton() .
        piege() .
        saisie('nom', 'Votre nom', 'text', true, 'name') .
        saisie('courriel', 'Votre courriel', 'email', true, 'email') .
        '<p><label for="message">Votre message</label><textarea id="message" name="message" rows="6" required maxlength="4000">' .
        h(champ('message', 4000)) .
        '</textarea></p>' .
        '<p class="note">Votre message sert seulement à vous répondre.</p><p><button>Envoyer</button></p></form></div></section>';
    page('La mairie', $s, 'mairie');
}

function saisie(string $n, string $l, string $type = 'text', bool $requis = false, string $auto = ''): string
{
    return "<p><label for=\"$n\">" .
        h($l) .
        ($requis ? '' : ' <span class="facultatif">(facultatif)</span>') .
        "</label><input id=\"$n\" name=\"$n\" type=\"$type\" value=\"" .
        h(champ($n)) .
        '" maxlength="200"' .
        ($requis ? ' required' : '') .
        ($auto ? " autocomplete=\"$auto\"" : '') .
        '></p>';
}

/** Champ invisible : seuls les robots le remplissent. */
function piege(): string
{
    return '<p class="piege" aria-hidden="true"><label>Ne pas remplir <input name="site_web" tabindex="-1" autocomplete="off"></label></p>';
}

function controleFormulaire(string $quoi): array
{
    verifierJeton();
    if (champ('site_web') !== '') {
        dire('Merci, votre demande est envoyée.');
        aller('');
    }
    $e = [];
    if (tropDEssais($quoi, 6, 3600) || tropDEssais($quoi, 120, 3600, 'tous')) {
        $e[] = 'Trop de demandes envoyées depuis votre connexion. Réessayez dans une heure ou appelez la mairie.';
    }
    if (champ('nom') === '') {
        $e[] = 'Indiquez votre nom.';
    }
    if (!courrielValide(champ('courriel'))) {
        $e[] = 'Indiquez un courriel valide, pour que la mairie puisse vous répondre.';
    }
    return $e;
}

function ecrireMairie(): never
{
    $e = controleFormulaire('message');
    if (champ('message', 4000) === '') {
        $e[] = 'Écrivez votre message.';
    }
    if ($e) {
        http_response_code(422);
        mairie($e);
    }
    noterEssai('message');
    noterEssai('message', 'tous');
    faire('INSERT INTO messages (nom, courriel, texte, cree) VALUES (?,?,?,?)', [
        champ('nom'),
        champ('courriel'),
        champ('message', 4000),
        date('c'),
    ]);
    prevenir('Un habitant a écrit à la mairie', 'Un message vient d\'arriver par le site.', 'gestion/messages');
    dire('Votre message est transmis à la mairie.');
    aller('mairie');
}
