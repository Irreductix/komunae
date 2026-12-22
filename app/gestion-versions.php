<?php
declare(strict_types=1);
// Espace mairie : l'historique des pages et des publications. À chaque enregistrement qui change le titre ou le texte,
// la version d'avant est gardée. La mairie peut relire les dernières et en reprendre une : une erreur se rattrape.

/** Combien de versions sont gardées pour chaque texte. Les plus anciennes s'effacent. */
const VERSIONS_GARDEES = 20;

/** La table d'un genre de texte : 'page' ou 'article'. */
const TABLES_VERSIONS = ['page' => 'pages', 'article' => 'articles'];

/** Garde la version d'avant d'un texte, si son titre ou son texte change. */
function garderVersion(string $genre, int $id, array $avant, string $titre, string $texte): void
{
    if ((string) $avant['titre'] === $titre && (string) $avant['texte'] === $texte) {
        return;
    }
    faire('INSERT INTO versions (genre, cible, titre, texte, par, quand) VALUES (?,?,?,?,?,?)', [
        $genre,
        $id,
        (string) $avant['titre'],
        (string) $avant['texte'],
        (string) (compte()['nom'] ?? ''),
        date('c'),
    ]);
    faire(
        'DELETE FROM versions WHERE genre=? AND cible=? AND id NOT IN (SELECT id FROM versions WHERE genre=? AND cible=? ORDER BY id DESC LIMIT ' .
            VERSIONS_GARDEES .
            ')',
        [$genre, $id, $genre, $id],
    );
}

/** Oublie l'historique d'un texte supprimé. */
function oublierVersions(string $genre, int $id): void
{
    faire('DELETE FROM versions WHERE genre=? AND cible=?', [$genre, $id]);
}

/** Remet en place une version gardée. Celle qu'elle remplace est gardée à son tour : rien ne se perd. */
function reprendreVersion(string $genre, int $id, array $actuel): void
{
    $v = ligne('SELECT * FROM versions WHERE id=? AND genre=? AND cible=?', [(int) champ('version', 12), $genre, $id]);
    if (!$v) {
        dire('Cette version n\'existe plus.');
        return;
    }
    garderVersion($genre, $id, $actuel, $v['titre'], $v['texte']);
    faire('UPDATE ' . TABLES_VERSIONS[$genre] . ' SET titre=?, texte=? WHERE id=?', [$v['titre'], $v['texte'], $id]);
    noter('Version reprise : ' . $v['titre']);
    dire(
        'La version du ' .
            dateFr(substr($v['quand'], 0, 10), false) .
            ' est remise en place. Celle qu\'elle remplace est gardée dans l\'historique.',
    );
}

/** La liste des versions gardées d'un texte, sous son formulaire. $action : l'adresse de l'écran, où le bouton « Reprendre » envoie. */
function versionsGardees(string $genre, int $id, string $action): string
{
    $l = lignes('SELECT * FROM versions WHERE genre=? AND cible=? ORDER BY id DESC', [$genre, $id]);
    if (!$l) {
        return '';
    }
    $s =
        '<details class="versions-g"><summary>Versions précédentes <span class="note">(' .
        count($l) .
        ')</span></summary><p class="note">Chaque enregistrement garde la version d\'avant. Les ' .
        VERSIONS_GARDEES .
        ' dernières sont conservées.</p><ol>';
    foreach ($l as $v) {
        $s .=
            '<li><p><strong>Avant le ' .
            h(dateFr(substr($v['quand'], 0, 10), false)) .
            ' à ' .
            h(heureFr(substr($v['quand'], 11, 5))) .
            '</strong>' .
            ($v['par'] !== '' ? ' <span class="note">modifiée ensuite par ' . h($v['par']) . '</span>' : '') .
            '</p><details><summary>' .
            h($v['titre']) .
            '</summary><pre class="texte-version">' .
            h($v['texte']) .
            '</pre></details><form method="post" action="' .
            chemin($action) .
            '" class="simple">' .
            champJeton() .
            '<input type="hidden" name="version" value="' .
            (int) $v['id'] .
            '"><button name="faire" value="reprendre" class="second">Reprendre cette version</button></form></li>';
    }
    return $s . '</ol></details>';
}
