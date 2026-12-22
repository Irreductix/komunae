<picture>
  <source media="(prefers-color-scheme: dark)" srcset="assets/komunae-sombre.svg">
  <img src="assets/komunae-clair.svg" alt="KOMUNÆ" width="320">
</picture>

Le CMS libre des petites communes : un site de mairie qui se remplit tout seul avec les données publiques, et que la mairie tient à jour sans connaissance technique.

**[Essayer avec le nom de votre commune](https://komunae.fr/)** | [Les fonctions](https://komunae.fr/fonctions) | [Les thèmes](https://komunae.fr/galerie) | [Installer](https://komunae.fr/installer)

**Version 0.9, version d'essai.** Le logiciel est complet, mais peu de communes l'ont encore utilisé. Essayez-le à côté de votre site actuel avant de le remplacer.

## Ce qu'il fait

- **Prêt en quelques minutes** : on écrit le nom de la commune, le site trouve l'adresse, les horaires, le blason, la carte et l'école dans les données publiques.
- **Le quotidien de la mairie** : actualités, agenda, alertes, conseil municipal et délibérations, location de salles, messages des habitants.
- **Dix-huit modules à allumer** : rendez-vous, démarches, signalements, collecte des déchets, travaux, cantine, urbanisme, qualité de l'air, eau et météo, bulletin municipal, et d'autres.
- **Vingt et un thèmes**, aux couleurs du blason ou d'un accord choisi.
- **Communautés de communes** : une seule installation pour toutes les communes, chacune avec son espace.
- **Respect du visiteur** : aucun traceur, aucune police ni aucun script chargé ailleurs (seule exception, si la mairie l'allume : le widget PanneauPocket).

## L'installer

Il faut un hébergement web avec PHP 8.3 ou plus récent. Aucune base de données à créer : tout tient dans un fichier SQLite.

1. [Téléchargez l'installateur](https://komunae.fr/installer), un seul fichier, et déposez-le dans le dossier du site.
2. Ouvrez l'adresse du site.
3. Écrivez le nom de la commune et créez votre compte.

Le site reste fermé au public jusqu'à ce que vous l'ouvriez. Ensuite, les corrections s'installent toutes seules : chaque version est signée, et la mairie peut préférer les installer elle-même.

## L'essayer sur son poste

```
php -S localhost:8080 index.php
```

## Contribuer

Un module ou un thème est un dossier autonome, sans toucher au cœur. [CONTRIBUER.md](CONTRIBUER.md) l'explique, avec deux exemples à copier. [LISEZMOI.md](LISEZMOI.md) décrit le fonctionnement et ce qui manque encore.

## État des vérifications

Neuf séries d'essais automatiques, un audit d'accessibilité automatique (axe-core) et des relectures de sécurité internes. Pas encore d'audit RGAA ni d'audit de sécurité par un tiers. Pour signaler une faille : [SECURITY.md](SECURITY.md).

## Licence

[EUPL 1.2](LICENSE), la licence libre de l'Union européenne ([texte officiel en français](https://interoperable-europe.ec.europa.eu/sites/default/files/custom-page/attachment/eupl_v1.2_fr.pdf)). Copyright 2026 Quentin Cazier et les contributeurs. Les polices gardent leur licence OFL, jointe à côté de chacune.

KOMUNÆ est un projet du collectif [Irréductix](https://irreductix.fr/).
