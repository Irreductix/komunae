# KOMUNÆ

<p align="center"><img src="docs/logo.png" alt="KOMUNÆ : le site internet de votre commune, déjà rempli" width="720"></p>

<p align="center">
<a href="https://komunae.fr/"><img src="https://img.shields.io/badge/Essayer-avec_le_nom_de_votre_commune-ff9779?style=for-the-badge&labelColor=0c0d0f" alt="Essayer avec le nom de votre commune"></a>
<a href="https://komunae.fr/installer"><img src="https://img.shields.io/badge/Installer-un_seul_fichier_%C3%A0_d%C3%A9poser-ff9779?style=for-the-badge&labelColor=0c0d0f" alt="Installer : un seul fichier à déposer"></a>
<a href="https://komunae.fr/galerie"><img src="https://img.shields.io/badge/Voir-les_21_th%C3%A8mes-f5f0e1?style=for-the-badge&labelColor=0c0d0f" alt="Voir les 21 thèmes"></a>
<a href="https://irreductix.fr/"><img src="https://img.shields.io/badge/Irr%C3%A9ductix-le_collectif-0c0d0f?style=for-the-badge&labelColor=ffae24" alt="Irréductix"></a>
</p>

**Le site internet des petites communes : il se remplit tout seul avec les données publiques, et la mairie le tient à jour sans connaissance technique.**

On écrit le nom de la commune. KOMUNÆ trouve la mairie, ses horaires, la carte, le blason et l'école, et fabrique le site. La mairie relit, corrige, puis l'ouvre au public. Tout tourne chez l'hébergeur qu'elle a choisi, sans abonnement, sans traceur et sans compte chez nous.

> **Version 0.9, avant la 1.0.** Le logiciel est complet et s'installe, mais aucune commune ne l'utilise encore pour de bon à notre connaissance. Essayez-le à côté de votre site actuel, et dites-nous ce qui coince.

<a href="https://komunae.fr/"><img src="docs/site.webp" alt="L'accueil du site d'une commune : la mairie est-elle ouverte, les démarches les plus demandées, les sept prochains jours et les actualités"></a>

## Pour l'habitant : la réponse dès l'accueil

La mairie est-elle ouverte, qui appeler, que se passe-t-il cette semaine : c'est en haut de la page, sur un téléphone comme sur un ordinateur. Il demande une salle, prend rendez-vous, signale un lampadaire en panne, et suit sa demande. Un bouton règle la taille du texte, les contrastes et les animations sur chaque page.

## Pour la mairie : publier comme on écrit un courriel

L'accueil montre ce qui attend une réponse, et rien de plus. Un titre, quelques lignes, une photo : l'actualité est en ligne, et se retire toute seule une fois passée. Un mode simple sert tous les jours, un mode avancé garde le reste.

<img src="docs/bureau.webp" alt="L'espace mairie : publier, annoncer, prévenir, préparer un conseil, puis les demandes à traiter et la fréquentation du site">

## Vingt et un thèmes, un seul contenu

Changer de thème ne change ni les textes ni les photos. Les couleurs viennent du blason, ou d'un accord choisi par la mairie. Rien ne change sur le site avant son accord.

<a href="https://komunae.fr/galerie"><img src="docs/themes.webp" alt="La même commune dans six thèmes : Rivage, Littoral, Cartel, Héritage, Altitude et Sillons"></a>

## Ce que fait KOMUNÆ

| | |
|---|---|
| **Se remplir** | adresse, téléphone et horaires de la mairie, carte de la commune et de ses voisines, blason et couleurs, école, population |
| **Reprendre** | les pages et les photos de l'ancien site, à cocher une par une |
| **Publier** | actualités, agenda, alerte en haut du site, brouillons, mise en ligne à une date choisie, affiche A4 à imprimer |
| **Réunir le conseil** | ordre du jour, délibérations, procès-verbal, rappel des délais de publication |
| **Louer les salles** | calendrier des jours libres, demande en ligne, contrat rempli tout seul |
| **Rendre service** | dix-huit modules à allumer : rendez-vous, démarches, signalements, collecte des déchets, travaux et coupures, cantine, urbanisme, arrêtés, bulletin municipal, annuaire, consultations, prêt de matériel, cimetière, lettre aux habitants, « Se soigner », distinctions, air, eau et météo, PanneauPocket |
| **Regrouper** | une seule installation pour une communauté de communes, chaque commune gardant son espace et ses comptes |
| **Protéger** | double authentification, copie quotidienne de la base, archive complète à télécharger et à restaurer, corrections signées qui s'installent toutes seules |

Rien n'oblige à tout ouvrir : un module éteint disparaît du site, sans rien effacer. Chaque fonction est décrite dans [LISEZMOI.md](LISEZMOI.md).

## Ce qu'il ne fait pas

- **Il n'encaisse rien.** Une location de salle se règle en mairie, comme avant.
- Il ne transmet pas les actes au contrôle de légalité : il les publie, et rappelle les délais.
- Il n'envoie pas d'alerte sur le téléphone des habitants. Une commune abonnée à PanneauPocket peut afficher son panneau sur le site.
- Il n'a pas encore reçu d'audit officiel. Pour la sécurité, le code de la 0.9.3 a été [relu par une personne extérieure](SECURITY.md#relecture-extérieure-du-code), Ugur Celik (ucsurf), avec l'aide d'agents d'IA : ce n'est pas une certification. Pour l'accessibilité, les contrôles sont internes, et la page « Accessibilité » de chaque site le dit.
- Il recueille des données d'habitants (messages, demandes de salle, rendez-vous), à inscrire au registre des traitements de la mairie. Les plus anciennes s'effacent toutes seules.

## Essayer

Sans rien installer : écrivez le nom de votre commune sur [komunae.fr](https://komunae.fr/). L'aperçu dit clairement qu'il n'est pas le site officiel.

Sur votre poste, il faut PHP 8.3 ou plus récent. Ni base de données à créer, ni dépendance à installer.

```bash
git clone https://github.com/Irreductix/komunae.git
cd komunae
php -S localhost:8080 index.php
```

## Installer pour de vrai

1. [Téléchargez l'installateur](https://komunae.fr/installer), un seul fichier, et déposez-le dans le dossier du site, chez votre hébergeur.
2. Ouvrez l'adresse du site.
3. Écrivez le nom de la commune et créez votre compte.

Une offre web ordinaire suffit, avec PHP 8.3 et ses extensions courantes : tout tient dans un fichier SQLite. Le site reste fermé au public jusqu'à ce que la mairie l'ouvre.

Sur votre propre serveur, surtout avec nginx, lisez d'abord [les règles à poser](LISEZMOI.md#sur-votre-propre-serveur) : ce sont elles qui ferment les données à Internet.

| Vous cherchez | Lisez |
|---|---|
| comment c'est fait, et ce qui manque encore | [LISEZMOI](LISEZMOI.md) |
| à écrire un module ou un thème | [CONTRIBUER](CONTRIBUER.md), avec deux exemples à copier |
| à signaler une faille | [SECURITY](SECURITY.md) |
| ce qui change d'une version à l'autre | [CHANGELOG](CHANGELOG.md) |

## Contribuer

Ce qui manque le plus : des mairies qui essaient, et qui disent ce qui ne colle pas à leur quotidien. Un écart, un bug, une idée : ouvrez un ticket, sans jamais y joindre de donnée réelle d'habitant. Un module ou un thème est un dossier que l'on dépose, sans toucher au cœur. Sans compte GitHub : <contact@irreductix.fr>.

## Licence

Code publié sous [licence publique de l'Union européenne EUPL-1.2](LICENSE). Copyright 2026 Quentin Cazier et les contributeurs. Les polices gardent leur licence OFL, jointe à côté de chacune. Valbrune, la commune des images, est inventée ; photo de Torsade de Pointes, Wikimedia Commons, CC0.

Un outil libre du collectif [Irréductix](https://irreductix.fr).
