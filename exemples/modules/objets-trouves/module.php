<?php
declare(strict_types=1);
// Module d'exemple « Objets trouvés » : ce que la mairie a recueilli, et comment le récupérer.
// Il sert de modèle. Pour écrire le vôtre : copiez ce dossier dans modules/, donnez-lui un nom en minuscules,
// changez le nom de ses fonctions et de sa table, puis ce qu'il fait. Aucun fichier du cœur n'est à toucher.
// Il montre l'essentiel du contrat : une table à lui, une page pour les habitants, un écran pour la mairie,
// un bloc pour l'accueil, la recherche du site et un ménage quotidien. Le contrat complet est dans CONTRIBUER.md.

/** Combien de temps la mairie garde un objet avant de s'en défaire : la page le dit aux habitants, et le ménage s'y tient. */
const OBJETS_GARDES = 365;

/** Les objets que la mairie garde encore, les plus récents d'abord. */
function objetsTrouves(): array
{
    return lignes('SELECT * FROM objets_trouves ORDER BY jour DESC, id DESC');
}

/** La page des habitants, à l'adresse /objets-trouves. */
function pageObjetsTrouves(): never
{
    $l = objetsTrouves();
    partager('Les objets trouvés ' . a((string) reglage('nom')) . ', gardés en mairie.');
    $s =
        '<div class="large objets-trouves"><p class="chapo">Ces objets ont été rapportés à la mairie, qui les garde un an. Pour en récupérer un, passez aux heures d\'ouverture avec une pièce d\'identité.</p>';
    if ($l) {
        $s .= '<ul class="fiches-d">'; // « fiches-d » est une brique du cœur : une grille de fiches, déjà mise en forme
        foreach ($l as $o) {
            // h() protège tout ce qui a été saisi : sans lui, un texte pourrait devenir du code dans la page
            $s .=
                '<li><h3>' .
                h($o['quoi']) .
                '</h3><p class="date">Trouvé le ' .
                h(dateFr($o['jour'], false)) .
                ($o['ou'] !== '' ? ', ' . h($o['ou']) : '') .
                '</p></li>';
        }
        $s .= '</ul>';
    } else {
        $s .= '<p>Aucun objet en attente pour le moment.</p>';
    }
    // page() affiche la page dans l'habillage du site et termine la demande
    page('Objets trouvés', $s . '</div>', '', 'Objets trouvés');
}

/** Le bloc de l'accueil : le dernier objet rapporté, en une ligne. Une chaîne vide quand il n'y a rien à montrer. */
function blocObjetsTrouves(): string
{
    $o = ligne('SELECT * FROM objets_trouves ORDER BY jour DESC, id DESC LIMIT 1');
    return $o
        ? '<aside class="large ligne-accueil" aria-label="Objets trouvés"><p><span class="date">Rapporté en mairie le ' .
                h(dateFr($o['jour'], false)) .
                '</span><strong>' .
                h($o['quoi']) .
                '</strong></p><a class="suite" href="' .
                chemin('objets-trouves') .
                '">Tous les objets trouvés</a></aside>'
        : '';
}

/** Ce que le module propose à la recherche du site : [adresse, titre, résumé, étiquette]. $va() dit si les mots cherchés s'y trouvent. */
function rechercheObjetsTrouves(callable $va, string $q): array
{
    $r = [];
    foreach (objetsTrouves() as $o) {
        if ($va($o['quoi'], $o['ou'], 'objet trouve perdu')) {
            $r[] = [
                'objets-trouves',
                $o['quoi'],
                'Gardé en mairie depuis le ' . dateFr($o['jour'], false) . '.',
                'Objets trouvés',
            ];
        }
    }
    return $r;
}

/** L'écran de la mairie, à l'adresse gestion/objets-trouves. $id : le numéro qui suit dans l'adresse, s'il y en a un. */
function gObjetsTrouves(?int $id, string $suite, bool $post): never
{
    $e = [];
    // Le jeton du formulaire a déjà été vérifié par le cœur : un envoi qui arrive ici vient bien de l'espace mairie.
    if ($post && champ('faire') === 'rendu' && $id !== null) {
        faire('DELETE FROM objets_trouves WHERE id=?', [$id]);
        dire('L\'objet est retiré de la liste.');
        aller('gestion/objets-trouves');
    }
    if ($post && champ('faire') === 'accueil') {
        montrerBloc('objets-trouves', champ('voir') === '1'); // coche ou décoche le bloc de l'accueil
        dire('C\'est enregistré.');
        aller('gestion/objets-trouves');
    }
    if ($post) {
        // champ() lit un champ du formulaire, le nettoie et le coupe à la longueur donnée
        [$quoi, $ou, $jour] = [champ('quoi', 120), champ('ou', 120), champ('jour', 10)];
        if ($quoi === '') {
            $e[] = 'Dites de quel objet il s\'agit.';
        }
        if (!jourValide($jour) || $jour > aujourdhui()) {
            $e[] = 'Indiquez le jour où il a été trouvé.';
        }
        if (!$e) {
            faire('INSERT INTO objets_trouves (quoi, ou, jour) VALUES (?,?,?)', [$quoi, $ou, $jour]);
            dire('L\'objet est ajouté.');
            aller('gestion/objets-trouves');
        }
        http_response_code(422);
    }
    // Chaque <h2> ouvre une carte de l'écran : le cœur les range tout seul.
    $s =
        fautes($e) .
        '<p><a href="' .
        chemin('objets-trouves') .
        '">Voir la page des habitants</a></p><h2 class="large">Les objets gardés</h2>';
    if ($l = objetsTrouves()) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Objet</th><th scope="col">Trouvé le</th><th scope="col"><span class="cache">Gestes</span></th></tr></thead><tbody>';
        foreach ($l as $o) {
            $s .=
                '<tr><th scope="row">' .
                h($o['quoi']) .
                ($o['ou'] !== '' ? '<p class="note">' . h($o['ou']) . '</p>' : '') .
                '</th><td>' .
                h(dateFr($o['jour'], false)) .
                '</td><td>' .
                bouton("gestion/objets-trouves/$o[id]", 'rendu', 'Rendu à son propriétaire', 'second') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .= '<p>Aucun objet pour le moment.</p>';
    }
    $s .=
        '<h2>Ajouter un objet</h2><form method="post" action="' .
        chemin('gestion/objets-trouves') .
        '">' .
        champJeton() . // le jeton : sans lui, le cœur refuse le formulaire
        '<p><label for="quoi">L\'objet</label><input id="quoi" name="quoi" maxlength="120" required placeholder="Trousseau de trois clés"></p><p><label for="ou">Où il a été trouvé <span class="facultatif">(facultatif)</span></label><input id="ou" name="ou" maxlength="120" placeholder="Devant la salle des fêtes"></p><p><label for="jour">Le jour</label><input id="jour" name="jour" type="date" required value="' .
        aujourdhui() .
        '"></p><p><button>Ajouter</button></p></form><h2>Sur l\'accueil</h2><form method="post" action="' .
        chemin('gestion/objets-trouves') .
        '">' .
        champJeton() .
        '<label class="choix"><input type="checkbox" name="voir" value="1"' .
        (in_array('objets-trouves', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Annoncer le dernier objet trouvé sur l\'accueil</strong><small>Une ligne. Rien ne s\'affiche quand la liste est vide.</small></span></label><p><button name="faire" value="accueil">Enregistrer</button></p></form>';
    // g() affiche l'écran dans l'espace mairie et termine la demande. « modules » : l'onglet du menu qui reste allumé.
    g('Objets trouvés', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Objets trouvés',
    'resume' =>
        'Ce qui a été rapporté en mairie : les habitants voient la liste, vous retirez un objet quand il est rendu.',
    // un dessin dans une grille de 24 points, écrit comme ceux de app/icones.php
    'pictogramme' => '*M6 2h7l4 4v7l-4 4H6l-4-4V6zM7.5 7.5h4v4h-4z|M15.6 13.4 22 19.8V22h-3v-2h-2v-2h-2.2l-2-2z',
    // adresse => [nom du lien dans le pied de page, fonction]. pageSeule() : la page se lit, sans rien après son adresse.
    'pages' => ['objets-trouves' => ['Objets trouvés', pageSeule('pageObjetsTrouves')]],
    'gestion' => 'gObjetsTrouves',
    // clé => [nom dans la page Apparence, fonction]. La mairie choisit sa place sur l'accueil.
    'blocs' => ['objets-trouves' => ['Dernier objet trouvé', 'blocObjetsTrouves']],
    'recherche' => 'rechercheObjetsTrouves',
    // chaque nuit : ce qui a plus d'un an est effacé. effacerVieux() rend le nombre de lignes parties.
    'chaque_jour' => fn() => effacerVieux('DELETE FROM objets_trouves WHERE jour < ?', OBJETS_GARDES),
    // ses tables. L'étape 1 est jouée quand la mairie allume le module ; pour changer la table plus tard, ajoutez une étape 2.
    'base' => [
        1 => 'CREATE TABLE objets_trouves (id INTEGER PRIMARY KEY, quoi TEXT NOT NULL, ou TEXT NOT NULL DEFAULT \'\', jour TEXT NOT NULL)',
    ],
];
