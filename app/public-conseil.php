<?php
declare(strict_types=1);
// Site public : le conseil municipal, ses séances, et l'envoi des documents PDF.

function conseil(): never
{
    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
    $pli = fn($t) => str_replace('-', ' ', slug($t));
    $l = lignes(
        'SELECT * FROM seances WHERE liste_publiee IS NOT NULL OR reprise=1 OR pv_publie IS NOT NULL ORDER BY jour DESC',
    );
    [$n, $an, $c, $ans] = [0, '', '', []];
    foreach ($l as $x) {
        $d =
            $x['liste_publiee'] || $x['reprise']
                ? lignes('SELECT * FROM deliberations WHERE seance_id=? ORDER BY id', [$x['id']])
                : [];
        if ($q !== '') {
            $d = array_filter($d, fn($y) => str_contains($pli($y['objet']), $pli($q)));
        }
        if ($q !== '' && !$d) {
            continue;
        }
        $n += count($d);
        if ($an !== substr($x['jour'], 0, 4)) {
            $an = substr($x['jour'], 0, 4);
            $ans[] = $an;
            $c .= "<h2 id=\"a$an\">$an</h2>";
        }
        $c .=
            '<section class="seance"><h3>' .
            h(ucfirst(dateFr($x['jour']))) .
            '</h3><div>' .
            ($x['note'] ? '<p>' . h($x['note']) . '</p>' : '');
        if ($d) {
            $c .= '<ol>';
            foreach ($d as $y) {
                $c .=
                    '<li><span class="num">' .
                    h($y['numero']) .
                    '</span> <span>' .
                    h(typo($y['objet'])) .
                    ($y['decision'] ? ' <em>' . h($y['decision']) . '</em>' : '') .
                    '</span></li>';
            }
            $c .= '</ol>';
        }
        foreach (
            lignes('SELECT * FROM actes WHERE seance_id=?' . ($x['reprise'] ? '' : ' AND publie IS NOT NULL'), [
                $x['id'],
            ])
            as $a
        ) {
            $quand = $a['publie']
                ? 'Mis en ligne le ' . dateFr($a['publie'], false) . ($a['auteur'] ? '. Auteur : ' . $a['auteur'] : '')
                : 'Repris de l\'ancien site, date de mise en ligne non connue';
            $c .=
                '<p class="fichier"><a href="' .
                chemin("acte/$a[id]") .
                '">' .
                h($a['titre']) .
                '</a> (PDF, ' .
                poids($a['taille']) .
                ')<br><span class="note">' .
                h($quand) .
                '</span></p>';
        }
        if ($x['pv_publie']) {
            $c .=
                '<p class="fichier"><a href="' .
                chemin("pv/$x[id]") .
                '">Procès-verbal</a> (PDF)<br><span class="note">Arrêté le ' .
                h(dateFr($x['pv_arrete'], false)) .
                ', mis en ligne le ' .
                h(dateFr($x['pv_publie'], false)) .
                '</span></p>';
        }
        $c .= '</div></section>';
    }
    if ($q !== '') {
        $c =
            '<p role="status">' .
            ($n ? "$n délibération" . ($n > 1 ? 's' : '') : 'Aucune délibération') .
            ' pour « ' .
            h($q) .
            ' ». <a href="' .
            chemin('conseil') .
            '">Tout afficher</a></p>' .
            $c;
    } elseif (!$l) {
        $c = '<p>Les délibérations seront publiées ici.</p>';
    }
    $annees =
        count($ans) > 1
            ? '<nav aria-label="Années"><ul class="annees">' .
                implode('', array_map(fn($y) => "<li><a href=\"#a$y\">$y</a></li>", $ans)) .
                '</ul></nav>'
            : '';
    page(
        'Conseil municipal',
        '<div class="large registre"><div class="cote"><form class="recherche" method="get" action="' .
            chemin('conseil') .
            '" role="search"><label for="q">Chercher dans les délibérations</label><div><input id="q" name="q" type="search" value="' .
            h($q) .
            '"><button>Chercher</button></div></form>' .
            $annees .
            emplacement('conseil') .
            '</div><div class="seances">' .
            $c .
            '</div></div>',
        'conseil',
    );
}

function poids(int $o): string
{
    return $o > 900_000 ? number_format($o / 1_048_576, 1, ',', ' ') . ' Mo' : ceil($o / 1024) . ' Ko';
}

function envoyerPdf(string $f, string $nom): never
{
    if (!($chemin = cheminPdf($f)) || !is_file($chemin)) {
        introuvable();
    }
    header('Content-Type: application/pdf');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($chemin));
    header('Content-Disposition: inline; filename="' . slug($nom) . '.pdf"');
    readfile($chemin);
    exit();
}

function acte(int $id): never
{
    $a = ligne('SELECT a.*, s.jour, s.reprise FROM actes a JOIN seances s ON s.id=a.seance_id WHERE a.id=?', [$id]);
    if (!$a || (!$a['publie'] && !$a['reprise'])) {
        introuvable();
    }
    envoyerPdf($a['fichier'], $a['jour'] . ' ' . $a['titre']);
}

function pv(int $id): never
{
    $s = ligne('SELECT * FROM seances WHERE id=? AND pv_publie IS NOT NULL', [$id]);
    if (!$s) {
        introuvable();
    }
    envoyerPdf($s['pv_fichier'], $s['jour'] . ' proces-verbal');
}
