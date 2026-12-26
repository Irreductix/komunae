<?php
declare(strict_types=1);
// Le noyau : ce dont tout le reste a besoin. Il nomme le logiciel, dit où sont les données, sait servir une commune seule
// ou plusieurs (communauté de communes), puis charge ses morceaux, un par sujet.

/** Nom du logiciel : le seul endroit où le changer. */
const NOM = 'KOMUNÆ';
/** Le site du logiciel, où mène son logo dans l'espace mairie. */
const SITE_DU_LOGICIEL = 'https://komunae.fr/';
const VERSION = '0.9.4';
/** Où signaler une faille du logiciel, en privé : un courriel ou l'adresse d'une page. */
const FAILLES = 'https://github.com/Irreductix/komunae/security/advisories/new';
/** La documentation technique, pour qui installe sur son propre serveur. */
const DOCUMENTATION = 'https://github.com/Irreductix/komunae/blob/main/LISEZMOI.md';
define('RACINE', dirname(__DIR__));
define('DEPOT', getenv('KOMUNAE_DONNEES') ?: RACINE . '/donnees');

require __DIR__ . '/base.php'; //      la base de données et les réglages
require __DIR__ . '/texte.php'; //     échapper, écrire les adresses, mettre en page le texte de la mairie
require __DIR__ . '/dates.php'; //     dates en français, jours fériés, mairie ouverte ou fermée
require __DIR__ . '/securite.php'; //  session, jetons, compte connecté, limites d'essais
require __DIR__ . '/courriels.php'; // adresse publique du site, envoi des courriels
require __DIR__ . '/images.php'; //    photos rangées, servies en plusieurs tailles
require __DIR__ . '/couleurs.php'; //  couleurs tirées du blason, palette
require __DIR__ . '/themes.php'; //    thèmes du site, feuilles de style des thèmes et des modules

/* ---------- Un site, ou plusieurs ---------- */

/**
 * Le dossier des données du site en cours. Une mairie seule : c'est le dépôt. Une communauté de communes :
 * le dépôt est son propre site, et chaque commune a le sien dans donnees/sites/, avec sa base, ses images et ses sessions.
 */
function donnees(): string
{
    return $GLOBALS['komunae_donnees'] ?? DEPOT;
}
/** Le début des adresses du site en cours : vide pour le dépôt, « /verny » pour la commune de Verny. */
function prefixe(): string
{
    return $GLOBALS['komunae_prefixe'] ?? '';
}
function ouvrirSite(string $slug): bool
{
    if (!preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $slug) || !is_file(DEPOT . "/sites/$slug/komunae.sqlite")) {
        return false;
    }
    [$GLOBALS['komunae_donnees'], $GLOBALS['komunae_prefixe']] = [DEPOT . "/sites/$slug", "/$slug"];
    return true;
}
/** Fait une action dans le site d'une commune, puis revient au site en cours. Ne jamais y appeler compte() : la session est celle du site d'où l'on vient. */
function surSite(string $slug, callable $f): mixed
{
    $avant = [$GLOBALS['komunae_donnees'] ?? null, $GLOBALS['komunae_prefixe'] ?? null];
    [$GLOBALS['komunae_donnees'], $GLOBALS['komunae_prefixe']] = [DEPOT . "/sites/$slug", "/$slug"];
    try {
        return $f();
    } finally {
        [$GLOBALS['komunae_donnees'], $GLOBALS['komunae_prefixe']] = $avant;
    }
}
/** Fait une action comme si les données du site étaient dans un autre dossier : sert à ouvrir une sauvegarde à part, pour la mettre au niveau du logiciel. */
function dansDossier(string $d, callable $f): mixed
{
    $avant = $GLOBALS['komunae_donnees'] ?? null;
    $GLOBALS['komunae_donnees'] = $d;
    try {
        return $f();
    } finally {
        $GLOBALS['komunae_donnees'] = $avant;
    }
}
/** Fait une action dans le site racine de l'installation, puis revient au site en cours. */
function surRacine(callable $f): mixed
{
    $avant = [$GLOBALS['komunae_donnees'] ?? null, $GLOBALS['komunae_prefixe'] ?? null];
    [$GLOBALS['komunae_donnees'], $GLOBALS['komunae_prefixe']] = [null, null];
    try {
        return $f();
    } finally {
        [$GLOBALS['komunae_donnees'], $GLOBALS['komunae_prefixe']] = $avant;
    }
}
date_default_timezone_set('Europe/Paris');
mb_internal_encoding('UTF-8');

/* ---------- Salles ---------- */

function salles(bool $toutes = false): array
{
    return array_map(
        'salleLue',
        lignes('SELECT * FROM salles' . ($toutes ? '' : ' WHERE active=1') . ' ORDER BY ordre, id'),
    );
}
function salleLue(array $s): array
{
    return ['tarifs' => json_decode($s['tarifs'], true) ?: [], 'cautions' => json_decode($s['cautions'], true) ?: []] +
        $s;
}
function joursPris(int $salle): array
{
    return array_column(
        lignes("SELECT DISTINCT jour FROM reservations WHERE salle_id=? AND etat IN ('option','signee') AND jour>=?", [
            $salle,
            date('Y-m-01'),
        ]),
        'jour',
    );
}
