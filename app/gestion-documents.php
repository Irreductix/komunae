<?php
declare(strict_types=1);
// Espace mairie : les documents PDF joints aux pages et aux actualités. Les voir tous, en ajouter, changer leur titre,
// et retirer ceux qui ne servent plus. Un document encore cité dans un texte, ou tenu par un module, ne se supprime pas.

/** Où sert ce document : les titres des textes qui le citent, et le module qui le tient (bulletin, urbanisme). */
function usagesDocument(string $nom): array
{
    $m = "%document/$nom%";
    $module = documentsDesModules()[$nom] ?? null;
    return [
        ...array_column(
            lignes(
                'SELECT titre FROM articles WHERE texte LIKE ? UNION ALL SELECT titre FROM pages WHERE texte LIKE ?',
                [$m, $m],
            ),
            'titre',
        ),
        ...$module === null ? [] : [$module],
    ];
}

function gDocuments(bool $post): never
{
    $e = [];
    if ($post) {
        $faire = champ('faire');
        $nom = champ('nom', 30);
        $doc = preg_match('/^[a-f0-9]{20}\.pdf$/D', $nom) ? ligne('SELECT * FROM documents WHERE nom=?', [$nom]) : null;
        if ($faire === 'ajouter') {
            $t = envoye('fichier');
            $nouveau = $t ? rangerPdf($t) : null;
            if (!$nouveau) {
                $e[] = 'Ce fichier n\'est pas un document PDF, ou il est trop lourd pour cet hébergement.';
                http_response_code(422);
            } else {
                $titre =
                    champ('titre', 120) ?:
                    (mb_substr(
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
                    'Document');
                faire('INSERT INTO documents (nom, titre, cree) VALUES (?,?,?)', [$nouveau, $titre, date('c')]);
                dire(
                    'Document ajouté. Pour le citer dans une page, utilisez le bouton « Document PDF » de l\'éditeur.',
                );
                aller('gestion/documents');
            }
        } elseif ($doc && $faire === 'renommer' && champ('titre', 120) !== '') {
            faire('UPDATE documents SET titre=? WHERE nom=?', [champ('titre', 120), $nom]);
            dire('Titre enregistré.');
            aller('gestion/documents');
        } elseif ($doc && $faire === 'supprimer') {
            if (usagesDocument($nom)) {
                dire(
                    'Ce document sert encore : retirez d\'abord le lien qui le cite, ou retirez-le du module qui le tient.',
                );
            } else {
                if ($chemin = cheminPdf($nom)) {
                    @unlink($chemin);
                }
                faire('DELETE FROM documents WHERE nom=?', [$nom]);
                noter("Document supprimé : $doc[titre]");
                dire('Document supprimé.');
            }
            aller('gestion/documents');
        } elseif (!$e) {
            aller('gestion/documents');
        }
    }
    $l = lignes('SELECT * FROM documents ORDER BY cree DESC');
    $s = fautes($e);
    if ($l) {
        $s .=
            '<table class="liste"><thead><tr><th scope="col">Document</th><th scope="col">Ajouté le</th><th scope="col">Poids</th><th scope="col">Où il sert</th><th scope="col">Actions</th></tr></thead><tbody>';
        foreach ($l as $d) {
            $u = usagesDocument($d['nom']);
            if (!($f = cheminPdf($d['nom']))) {
                continue; // une ligne dont le nom n'est pas celui d'un document du site ne se montre pas
            }
            $s .=
                '<tr><th scope="row"><form method="post" action="' .
                chemin('gestion/documents') .
                '" class="simple">' .
                champJeton() .
                '<input type="hidden" name="nom" value="' .
                $d['nom'] .
                '"><input name="titre" value="' .
                h($d['titre']) .
                '" maxlength="120" aria-label="Titre du document"> <button name="faire" value="renommer" class="second">Renommer</button></form></th><td>' .
                h(dateFr(substr($d['cree'], 0, 10), false)) .
                '</td><td>' .
                (is_file($f) ? poidsLisible((int) filesize($f)) : 'fichier absent') .
                '</td><td>' .
                ($u
                    ? h(implode(', ', array_slice($u, 0, 3))) . (count($u) > 3 ? '…' : '')
                    : '<span class="note">nulle part</span>') .
                '</td><td class="actions"><a href="' .
                chemin("document/$d[nom]") .
                '">Ouvrir</a>' .
                ($u
                    ? ''
                    : ' <form method="post" action="' .
                        chemin('gestion/documents') .
                        '" class="simple">' .
                        champJeton() .
                        '<input type="hidden" name="nom" value="' .
                        $d['nom'] .
                        '"><button name="faire" value="supprimer" class="danger">Supprimer</button></form>') .
                '</td></tr>';
        }
        $s .= '</tbody></table>';
    } else {
        $s .=
            '<p>Aucun document pour le moment. Un règlement, un formulaire, un bulletin municipal : ajoutez-le ici, ou directement depuis l\'éditeur d\'une page.</p>';
    }
    $s .=
        '<h2>Ajouter un document</h2><form method="post" enctype="multipart/form-data" class="etroit en-ligne" action="' .
        chemin('gestion/documents') .
        '">' .
        champJeton() .
        '<p><label for="fichier">Le fichier, au format PDF</label><input id="fichier" name="fichier" type="file" accept="application/pdf" required></p><p><label for="titre">Son titre (facultatif)</label><input id="titre" name="titre" maxlength="120" placeholder="Règlement du cimetière"></p><p><button name="faire" value="ajouter">Ajouter</button></p></form>';
    g('Documents', $s, 'documents');
}
