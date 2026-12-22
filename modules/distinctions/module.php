<?php
declare(strict_types=1);
// Module « Distinctions » : village fleuri, ville ambassadrice du don d'organes, village étoilé… Les distinctions que la commune
// affiche à son entrée, sur de petits panneaux. Le site les montre de la même façon : un panneau par distinction, dessiné ici.
// Aucun logo officiel n'est fourni ni repris : le nom de la distinction suffit, avec un dessin simple choisi par la mairie.
// Sans table : la liste tient dans le réglage « distinctions », relu avec méfiance.

const DISTINCTIONS_MAX = 8;

/** Les dessins proposés pour un panneau, dans une grille de 24 points : clé => [nom, tracé]. Faits pour ce logiciel. */
const DESSINS_DISTINCTIONS = [
    'fleur' => [
        'Une fleur',
        'M12 9.2a2.8 2.8 0 1 0 0 5.6 2.8 2.8 0 0 0 0-5.6zM12 2a3.2 3.2 0 1 0 0 6.4A3.2 3.2 0 0 0 12 2zM12 15.6a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4zM5.2 8.8a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4zM18.8 8.8a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4z',
    ],
    'coeur' => ['Un cœur', 'M12 21 3.6 12.4a5.2 5.2 0 0 1 7.4-7.3l1 1 1-1a5.2 5.2 0 0 1 7.4 7.3z'],
    'etoile' => ['Une étoile', 'M12 2l2.9 6.6 7.1.7-5.4 4.8 1.6 7L12 17.5 5.8 21.1l1.6-7L2 9.3l7.1-.7z'],
    'feuille' => [
        'Une feuille',
        'M20.5 3.5C11 3.5 4.5 8.5 4.5 16.2V19L3 20.5 4.5 22 6 20.5h2.6C16 20.5 20.5 14 20.5 3.5z',
    ],
    'goutte' => ['Une goutte', 'M12 2.5c4 5 6.5 8.4 6.5 11.7a6.5 6.5 0 0 1-13 0C5.5 10.9 8 7.5 12 2.5z'],
    'livre' => ['Un livre', 'M2.5 5h8.3v14H2.5zM13.2 5h8.3v14h-8.3z'],
    'ruban' => [
        'Une médaille',
        'M12 2.5a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM8 14.6 6.2 21.5 12 18.6l5.8 2.9L16 14.6a7.6 7.6 0 0 1-8 0z',
    ],
    'maison' => ['Une maison', 'M12 3 2.5 11h2.7v9.5h5.3v-6h3v6h5.3V11h2.7z'],
];

/** Des noms souvent portés par les communes, proposés à la saisie. La mairie écrit ce qu'elle veut. */
const DISTINCTIONS_COURANTES = [
    'Villes et villages fleuris',
    'Ville ambassadrice du don d\'organes',
    'Villes et villages étoilés',
    'Terre saine, commune sans pesticides',
    'Commune partenaire du don de sang',
    'Ville amie des enfants',
    'Petite cité de caractère',
    'Les plus beaux villages de France',
    'Station verte',
    'Village étape',
    'Ma commune a du cœur',
    'Ville prudente',
    'Territoire engagé pour la nature',
    'Ville active et sportive',
];

/** Les distinctions de la commune, relues avec méfiance : ce qui n'a pas la forme attendue est écarté. */
function distinctions(): array
{
    $l = [];
    foreach ((array) reglage('distinctions', []) as $d) {
        if (!is_array($d) || !is_string($d['nom'] ?? null) || trim($d['nom']) === '' || count($l) >= DISTINCTIONS_MAX) {
            continue;
        }
        $lien = is_string($d['lien'] ?? null) && preg_match(LIEN_SUR, $d['lien']) ? $d['lien'] : '';
        $annee = is_string($d['annee'] ?? null) && preg_match('/^(19|20)\d\d$/D', $d['annee']) ? $d['annee'] : '';
        $l[] = [
            'nom' => mb_substr($d['nom'], 0, 60),
            'detail' => is_string($d['detail'] ?? null) ? mb_substr($d['detail'], 0, 60) : '',
            'annee' => $annee,
            'lien' => $lien,
            'dessin' => isset(DESSINS_DISTINCTIONS[$d['dessin'] ?? '']) ? $d['dessin'] : 'ruban',
        ];
    }
    return $l;
}

/** Un panneau : le dessin, le nom, puis le détail et l'année. Il mène au site de la distinction quand la mairie l'a indiqué. */
function panneauDistinction(array $d): string
{
    $sous = implode(', ', array_filter([$d['detail'], $d['annee'] !== '' ? 'depuis ' . $d['annee'] : '']));
    $dedans =
        '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="' .
        DESSINS_DISTINCTIONS[$d['dessin']][1] .
        '"/></svg><strong>' .
        h($d['nom']) .
        '</strong>' .
        ($sous !== '' ? '<small>' . h($sous) . '</small>' : '');
    return '<li>' .
        ($d['lien'] !== ''
            ? '<a class="panneau-d" href="' . h($d['lien']) . '" rel="noopener">' . $dedans . '</a>'
            : '<span class="panneau-d">' . $dedans . '</span>') .
        '</li>';
}

/** Tous les panneaux, en rangée. Sert au bloc de l'accueil et au marqueur [distinctions] posé dans une page. */
function panneauxDistinctions(): string
{
    $l = distinctions();
    return $l ? '<ul class="panneaux-d">' . implode('', array_map('panneauDistinction', $l)) . '</ul>' : '';
}

/** Le bloc de l'accueil. Rien ne s'affiche tant que la commune n'a pas saisi de distinction. */
function blocDistinctions(): string
{
    $p = panneauxDistinctions();
    return $p === ''
        ? ''
        : '<section class="large distinctions" aria-labelledby="dist"><h2 id="dist">' .
                'Les distinctions ' .
                h(de((string) reglage('nom'))) .
                '</h2>' .
                $p .
                '</section>';
}

/** L'écran de la mairie : les panneaux tels que le site les montre, puis le formulaire pour en ajouter un. */
function gDistinctions(?int $id, bool $post): never
{
    $e = [];
    $l = distinctions();
    if ($post && champ('faire') === 'accueil') {
        montrerBloc('distinctions', champ('voir_distinctions') === '1', false);
        dire('C\'est enregistré.');
        aller('gestion/distinctions');
    }
    if ($post && champ('faire') === 'retirer' && $id !== null && isset($l[$id])) {
        $nom = $l[$id]['nom'];
        modifierReglage('distinctions', function ($v) use ($nom) {
            // on retire celle qui porte ce nom : deux personnes peuvent modifier la liste en même temps
            return array_values(array_filter((array) $v, fn($d) => !is_array($d) || ($d['nom'] ?? '') !== $nom));
        });
        dire("« $nom » n'est plus affichée.");
        aller('gestion/distinctions');
    }
    if ($post && champ('faire') === 'ajouter') {
        $d = [
            'nom' => champ('nom', 60),
            'detail' => champ('detail', 60),
            'annee' => champ('annee', 4),
            'lien' => champ('lien', 300),
            'dessin' => champ('dessin'),
        ];
        if (mb_strlen($d['nom']) < 3) {
            $e[] = 'Indiquez le nom de la distinction.';
        }
        if ($d['annee'] !== '' && !preg_match('/^(19|20)\d\d$/D', $d['annee'])) {
            $e[] = 'L\'année s\'écrit en quatre chiffres, comme 2019. Laissez vide si vous ne la connaissez pas.';
        }
        if ($d['lien'] !== '' && !preg_match(LIEN_SUR, $d['lien'])) {
            $e[] = 'L\'adresse du site commence par https://. Laissez vide si vous n\'en voulez pas.';
        }
        if (!isset(DESSINS_DISTINCTIONS[$d['dessin']])) {
            $e[] = 'Choisissez le dessin du panneau.';
        }
        if (count($l) >= DISTINCTIONS_MAX) {
            $e[] = 'Le site affiche ' . DISTINCTIONS_MAX . ' distinctions au plus. Retirez-en une d\'abord.';
        }
        if (!$e) {
            modifierReglage('distinctions', fn($v) => [...array_values((array) $v), $d]);
            noter('Distinction ajoutée : ' . $d['nom']);
            dire('Le panneau est ajouté.');
            aller('gestion/distinctions');
        }
        http_response_code(422);
    }
    $s = '<h2 class="large">Vos panneaux</h2>';
    if ($l) {
        $s .= '<ul class="panneaux-g">';
        foreach ($l as $i => $d) {
            $s .=
                '<li>' .
                '<ul class="panneaux-d">' .
                panneauDistinction(['lien' => ''] + $d) .
                '</ul>' .
                bouton("gestion/distinctions/$i", 'retirer', 'Retirer', 'petit second') .
                '</li>';
        }
        $s .=
            '</ul><p class="note">Ils s\'affichent ainsi sur le site. Pour en changer un, retirez-le puis ajoutez-le de nouveau.</p>';
    } else {
        $s .=
            '<p>Aucune distinction pour le moment. Ajoutez celles que la commune affiche à son entrée : village fleuri, ville ambassadrice du don d\'organes, village étoilé…</p>';
    }
    $s .=
        fautes($e) .
        '<h2>Ajouter un panneau</h2><form method="post" action="' .
        chemin('gestion/distinctions') .
        '">' .
        champJeton() .
        '<p><label for="nom">Le nom de la distinction</label><input id="nom" name="nom" maxlength="60" required list="courantes" value="' .
        h($post ? champ('nom', 60) : '') .
        '" placeholder="Villes et villages fleuris"><datalist id="courantes">';
    foreach (DISTINCTIONS_COURANTES as $n) {
        $s .= '<option value="' . h($n) . '">';
    }
    $s .=
        '</datalist></p><div class="cote"><p><label for="detail">Une précision <span class="facultatif">(facultatif)</span></label><input id="detail" name="detail" maxlength="60" value="' .
        h($post ? champ('detail', 60) : '') .
        '" placeholder="3 fleurs"></p><p><label for="annee">Depuis quelle année <span class="facultatif">(facultatif)</span></label><input id="annee" name="annee" inputmode="numeric" maxlength="4" value="' .
        h($post ? champ('annee', 4) : '') .
        '" placeholder="2019"></p></div><p><label for="lien">L\'adresse du site de la distinction <span class="facultatif">(facultatif)</span></label><input id="lien" name="lien" type="url" maxlength="300" value="' .
        h($post ? champ('lien', 300) : '') .
        '" placeholder="https://"></p><fieldset class="dessins-d"><legend>Le dessin du panneau</legend>';
    foreach (DESSINS_DISTINCTIONS as $k => [$nom, $trace]) {
        $s .=
            '<label><input type="radio" name="dessin" value="' .
            $k .
            '"' .
            (($post ? champ('dessin') : 'fleur') === $k ? ' checked' : '') .
            '><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="' .
            $trace .
            '"/></svg><span>' .
            $nom .
            '</span></label>';
    }
    $s .=
        '</fieldset><p><button name="faire" value="ajouter">Ajouter ce panneau</button></p></form>' .
        '<p class="note">Le site dessine lui-même chaque panneau : il ne reprend le logo officiel d\'aucune distinction.</p>' .
        '<h2>Où ils s\'affichent</h2><form method="post" action="' .
        chemin('gestion/distinctions') .
        '">' .
        champJeton() .
        '<label class="choix"><input type="checkbox" name="voir_distinctions" value="1"' .
        (in_array('distinctions', sectionsAccueil(), true) ? ' checked' : '') .
        '> <span><strong>Montrer les panneaux sur l\'accueil</strong><small>En rangée, comme à l\'entrée de la commune. Leur place parmi les autres blocs se règle dans Apparence.</small></span></label><p><button name="faire" value="accueil">Enregistrer</button></p></form>' .
        '<p class="note">Pour les montrer aussi dans une page, écrivez <code>[distinctions]</code> seul sur une ligne de son texte.</p>';
    g('Distinctions', $s, 'modules');
}

/* ====================== Ce que le module déclare au cœur ====================== */

return [
    'nom' => 'Distinctions',
    'resume' =>
        'Village fleuri, ville ambassadrice du don d\'organes, village étoilé : les distinctions de la commune, sur de petits panneaux comme à son entrée.',
    'pictogramme' => '*M3 3h18v11H3zM5.2 5.2h13.6v6.6H5.2z|M6.5 14h2.2v7H6.5z|M15.3 14h2.2v7h-2.2z|M9 7.4h6v2.2H9z',
    'gestion' => fn(?int $id, string $suite, bool $post) => gDistinctions($id, $post),
    'blocs' => ['distinctions' => ['Distinctions de la commune', 'blocDistinctions']],
    'marqueurs' => ['distinctions' => 'panneauxDistinctions'],
    'editeur' => [['Distinctions', "\n[distinctions]\n"]],
];
