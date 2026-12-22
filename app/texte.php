<?php
declare(strict_types=1);
// Écrire : échapper ce qui s'affiche, fabriquer les adresses du site, accorder « de » et « à » avec le nom de la commune,
// et transformer le texte simple que tape la mairie (titres, listes, liens, photos) en page.

function h(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function chemin(string $c = ''): string
{
    static $base = null;
    if ($base === null) {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if (PHP_SAPI === 'cli-server') {
            $base = '';
        }
    }
    return h($base . prefixe() . '/' . ltrim($c, '/'));
}

/** Adresse d'un fichier commun à tous les sites de l'installation (styles, polices, logos) : elle ne dépend pas de la commune. */
function fixe(string $c): string
{
    return substr(chemin(), 0, -strlen(prefixe()) - 1) . '/' . ltrim($c, '/');
}

/** « de Metz », « d'Aube », « du Mans », « des Étangs » */
function de(string $nom): string
{
    if (preg_match('/^Le /u', $nom)) {
        return 'du ' . mb_substr($nom, 3);
    }
    if (preg_match('/^Les /u', $nom)) {
        return 'des ' . mb_substr($nom, 4);
    }
    return preg_match('/^[AEIOUYÀÂÉÈÊËÎÏÔÛÜŒH]/u', $nom) && !preg_match('/^(H[aoœ]|Y[ae])/u', $nom)
        ? "d'" . $nom
        : 'de ' . $nom;
}

function a(string $nom): string
{
    if (preg_match('/^Le /u', $nom)) {
        return 'au ' . mb_substr($nom, 3);
    }
    if (preg_match('/^Les /u', $nom)) {
        return 'aux ' . mb_substr($nom, 4);
    }
    return 'à ' . $nom;
}

/** Une adresse qu'un texte de la mairie a le droit de donner en lien : complète, en https, sans rien qui puisse refermer une balise. */
const LIEN_SUR = '~^https://[^\s"<>]+\.[^\s"<>]+$~D';

/** Adresse d'une fiche officielle de service-public.gouv.fr, d'après son numéro (F1986, N358, R52221). */
function ficheOfficielle(string $numero): string
{
    return 'https://www.service-public.gouv.fr/particuliers/vosdroits/' . $numero;
}

/** La première lettre en capitale, même accentuée : « à partir du… » devient « À partir du… ». */
function capitale(string $s): string
{
    return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

function slug(string $s): string
{
    $s = strtr(mb_strtolower($s), [
        'œ' => 'oe',
        'æ' => 'ae',
        'ç' => 'c',
        'à' => 'a',
        'â' => 'a',
        'ä' => 'a',
        'é' => 'e',
        'è' => 'e',
        'ê' => 'e',
        'ë' => 'e',
        'î' => 'i',
        'ï' => 'i',
        'ô' => 'o',
        'ö' => 'o',
        'ù' => 'u',
        'û' => 'u',
        'ü' => 'u',
        'ÿ' => 'y',
    ]);
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-') ?: 'page';
}

/** Mise en forme volontairement minuscule : ligne vide = paragraphe, tiret = liste, « ## » = intertitre, adresses cliquables. */
/**
 * Le texte saisi par la mairie, mis en page. Ce qu'elle peut écrire : une ligne vide entre deux paragraphes, « ## » devant un intertitre,
 * un tiret devant chaque ligne d'une liste, **gras**, *italique*, [un lien](https://…), et des photos seules sur leurs lignes : ![légende](fichier).
 * Rien d'autre ne passe : pas de balise, pas de script.
 */
function texte(string $t): string
{
    $html = '';
    foreach (preg_split('/\R\s*\R/u', trim($t)) as $bloc) {
        $l = preg_split('/\R/u', trim($bloc));
        if ($l === ['']) {
            continue;
        }
        if (str_starts_with($l[0], '## ')) {
            $html .= '<h2>' . h(mb_substr(array_shift($l), 3)) . '</h2>';
            if (!$l) {
                continue;
            }
        }
        if (
            count($l) === 1 &&
            preg_match('/^\[([a-z][a-z-]{1,30})\]$/D', $l[0], $m) &&
            ($pose = marqueurModule($m[1])) !== null
        ) {
            // un marqueur seul sur sa ligne, comme [se-soigner] : son module affiche ici ce qu'il a à montrer. Module éteint : rien.
            $html .= $pose;
            continue;
        }
        $im = array_map(
            fn($x) => preg_match('/^!\[([^\]\n]{0,200})\]\(([a-f0-9]{16}\.(?:jpg|png))\)$/D', trim($x), $m) ? $m : null,
            $l,
        );
        if (!in_array(null, $im, true) && function_exists('photo')) {
            // des photos seules sur leurs lignes : une image, ou une galerie
            $f = '';
            foreach ($im as $m) {
                if ($p = photo($m[2], $m[1])) {
                    $f .=
                        '<figure><span class="vue">' .
                        $p .
                        '</span>' .
                        ($m[1] !== '' ? '<figcaption>' . h($m[1]) . '</figcaption>' : '') .
                        '</figure>';
                }
            }
            if ($f !== '') {
                $html .= '<div class="galerie n' . min(4, substr_count($f, '<figure>')) . '">' . $f . '</div>';
            }
            continue;
        }
        if (!array_filter($l, fn($x) => !preg_match('/^\s*[-•]\s+/u', $x))) {
            $html .=
                '<ul>' .
                implode('', array_map(fn($x) => '<li>' . liens(preg_replace('/^\s*[-•]\s+/u', '', $x)) . '</li>', $l)) .
                '</ul>';
        } else {
            $html .= '<p>' . implode('<br>', array_map('liens', $l)) . '</p>';
        }
    }
    return $html;
}

/** Les débuts d'adresse vers lesquels un texte peut pointer : les rubriques du cœur, et les pages que les modules déclarent. Prêt pour une expression. */
function adressesCitables(): string
{
    static $s = null;
    $modules = function_exists('modules')
        ? array_merge(...array_values(array_map(fn($m) => array_keys($m['pages']), modules())))
        : [];
    return $s ??= implode(
        '|',
        array_map(fn($a) => preg_quote((string) $a, '~'), [
            'actualites',
            'mairie',
            'conseil',
            'salles',
            'vie-pratique',
            'village',
            'recherche',
            ...$modules,
        ]),
    );
}

/** Une ligne de texte : gras, italique, liens écrits [ainsi](adresse), adresses et courriels devenus liens. Une adresse qui n'est ni en http ni une page du site reste du texte. */
function liens(string $s): string
{
    $s = h(typo($s));
    $s =
        preg_replace(
            ['/\*\*([^*\n]+?)\*\*/u', '/(?<![*\w])\*([^*\s][^*\n]*?)\*(?![*\w])/u'],
            ['<strong>$1</strong>', '<em>$1</em>'],
            $s,
        ) ?? $s;
    return preg_replace_callback(
        '~\[([^\]\n]{1,200})\]\(([^)\s]{1,500})\)|(https?://[^\s<]+?(?=[.,;:!?)]*(?:\s|$)))|(?<![\w/@.])[\w.+-]+@[\w-]+(?:\.[\w-]+)+~uD',
        function (array $m): string {
            // en une seule passe : un courriel dans une adresse ne devient pas un second lien
            if (($m[1] ?? '') !== '') {
                if (preg_match('~^https?://~', $m[2])) {
                    return '<a href="' . $m[2] . '">' . $m[1] . '</a>';
                }
                if (
                    preg_match(
                        '~^/?(document/[a-f0-9]{20}\.pdf|(' .
                            adressesCitables() .
                            ')(?:/[a-z0-9-]+)?(?:#[a-z0-9-]+)?)$~D',
                        $m[2],
                        $x,
                    )
                ) {
                    if (isset($x[2]) && function_exists('pageEteinte') && pageEteinte($x[2])) {
                        return $m[1]; // la page d'un module éteint : le mot reste, le lien non
                    }
                    return '<a href="' . chemin($x[1]) . '">' . $m[1] . '</a>';
                }
                return $m[0];
            }
            return ($m[3] ?? '') !== ''
                ? '<a href="' . $m[0] . '">' . preg_replace('~^https?://(www\.)?|/$~D', '', $m[0]) . '</a>'
                : '<a href="mailto:' . $m[0] . '">' . $m[0] . '</a>';
        },
        $s,
    ) ?? $s; // un texte tordu au point de faire renoncer le moteur s'affiche sans liens, il ne casse pas la page
}

/** Espaces insécables à la française, pour qu'un guillemet ou un deux-points ne passe pas seul à la ligne. */
function typo(string $s): string
{
    return preg_replace(['/« /u', '/ (?=[»:;!?€)])/u'], ["«\u{a0}", "\u{a0}"], $s);
}

function extrait(string $t, int $n = 170): string
{
    $t =
        preg_replace(
            ['/!\[[^\]]*\]\([^)]*\)/u', '/\[([^\]]+)\]\([^)]*\)/u', '/\*{1,2}/'],
            ['', '$1', ''],
            str_replace(array_map(fn($m) => "[$m]", marqueursDesModules()), '', $t), // un marqueur de module n'est pas du texte
        ) ?? $t; // ni photo, ni adresse de lien, ni étoiles, ni module dans un résumé
    $t = preg_replace('/(?<=[^\s:.])\R[-•] /u', ', ', $t); // une liste devient une énumération
    $t = typo(
        trim(preg_replace('/\s+/u', ' ', preg_replace(['~https?://\S+~u', '/^## .*$/mu', '/^[-•] /mu'], '', $t))),
    );
    if (mb_strlen($t) <= $n) {
        return $t;
    }
    $c = mb_substr($t, 0, $n);
    if (preg_match('/^.+[.!?](?=\s)/us', $c, $m) && mb_strlen($m[0]) > $n * 0.4) {
        return $m[0];
    } // une phrase entière plutôt qu'une phrase coupée
    return preg_replace('/\s+\S*$/uD', '', $c) . '…';
}
