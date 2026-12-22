<?php
declare(strict_types=1);
// Les dates en français, les jours fériés, et l'état de la mairie à l'instant : ouverte ou fermée.

const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

const MOIS = [
    1 => 'janvier',
    'février',
    'mars',
    'avril',
    'mai',
    'juin',
    'juillet',
    'août',
    'septembre',
    'octobre',
    'novembre',
    'décembre',
];

function jourValide(?string $j): bool
{
    return $j && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $j, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function dateFr(string $j, bool $semaine = true, bool $annee = true): string
{
    $t = strtotime(substr($j, 0, 10));
    $d = (int) date('j', $t);
    return ($semaine ? JOURS[date('N', $t) - 1] . ' ' : '') .
        ($d === 1 ? '1er' : $d) .
        ' ' .
        MOIS[(int) date('n', $t)] .
        ($annee ? ' ' . date('Y', $t) : '');
}

function heureFr(string $h): string
{
    [$a, $b] = explode(':', $h);
    return (int) $a . ' h' . ($b === '00' ? '' : ' ' . $b);
}

function plus(string $j, int $n): string
{
    return date('Y-m-d', strtotime("$j +$n day"));
}

function aujourdhui(): string
{
    return date('Y-m-d');
}

/** Vrai si ce jour est férié en France. En Alsace et en Moselle, le Vendredi saint et le 26 décembre le sont aussi. */
function ferie(string $jour): bool
{
    $a = (int) substr($jour, 0, 4);
    [$g, $b, $c] = [$a % 19, intdiv($a, 100), $a % 100]; // la date de Pâques, par le calcul de Butcher
    $h = (19 * $g + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - ($c % 4)) % 7;
    $m = intdiv($g + 11 * $h + 22 * $l, 451);
    $paques = sprintf('%04d-%02d-%02d', $a, intdiv($h + $l - 7 * $m + 114, 31), (($h + $l - 7 * $m + 114) % 31) + 1);
    $fixes = ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25'];
    $mobiles = [plus($paques, 1), plus($paques, 39), plus($paques, 50)]; // lundi de Pâques, Ascension, lundi de Pentecôte
    if (in_array(substr((string) reglage('code', ''), 0, 2), ['57', '67', '68'], true)) {
        $fixes[] = '12-26';
        $mobiles[] = plus($paques, -2);
    }
    return in_array(substr($jour, 5), $fixes, true) || in_array($jour, $mobiles, true);
}

/** Horaires : tableau [jour 0..6 => [[debut, fin], ...]]. Dit si la mairie est ouverte, et sinon quand elle rouvre. */
function ouverture(array $hor, ?int $quand = null): array
{
    $quand ??= time();
    $h = date('H:i', $quand);
    for ($i = 0; $i < 8; $i++) {
        $j = strtotime("+$i day", $quand);
        foreach ($hor[(int) date('N', $j) - 1] ?? [] as [$d, $f]) {
            if ($i === 0 && $h >= $d && $h < $f) {
                return ['ouverte' => true, 'phrase' => "jusqu'à " . heureFr($f)];
            }
            if ($i > 0 || $h < $d) {
                return [
                    'ouverte' => false,
                    'phrase' =>
                        'Ouvre ' .
                        ($i === 0 ? "aujourd'hui" : ($i === 1 ? 'demain' : JOURS[date('N', $j) - 1])) .
                        ' à ' .
                        heureFr($d),
                ];
            }
        }
    }
    return ['ouverte' => false, 'phrase' => ''];
}
