# KOMUNÆ, documentation technique

Un site de commune qui se remplit tout seul, et que la mairie tient à jour sans connaissance technique. Le nom s'écrit KOMUNÆ, et `komunae` dans les fichiers et les adresses.

## Installer chez un hébergeur

`php tests/paquet.php sortie/komunae.zip` fabrique l'archive à déposer et l'installateur en un seul fichier. Une mairie dépose `installer-komunae.php` dans le dossier de son site et ouvre son adresse.

- `index.php` vérifie le serveur (version de PHP, extensions, écriture) et dit quoi régler.
- L'installation s'arrête si le dossier `donnees` est lisible depuis Internet, ou si les adresses n'aboutissent pas. Le serveur se rend visite pour le vérifier (`app/garde.php`), et le navigateur aussi (`assets/installation.js`). Certains hébergeurs empêchent un site de se joindre lui-même : le navigateur fait alors foi. Si aucun des deux n'a pu vérifier, rien n'est créé.
- **Clé d'installation.** Tant que le site n'est pas créé, le premier venu pourrait le faire à la place de la mairie. L'installateur en un fichier tire donc une clé au hasard, l'écrit dans `donnees/cle-installation.txt` et la donne au navigateur : la mairie n'a rien à taper. Depuis un autre appareil, la page la demande. Avec l'archive, la protection est au choix : déposez ce fichier, avec 16 signes au moins, avant d'ouvrir le site. La clé est effacée une fois le site créé. Reste un court moment, entre le dépôt de l'installateur et son ouverture : ouvrez-le tout de suite.
- Un site neuf reste fermé au public jusqu'au bouton « Ouvrir le site au public » de l'espace mairie.
- Installé en https, le site renvoie ensuite toutes les visites en https.

## Sur votre propre serveur

Chez un hébergeur web ordinaire, rien à faire : le fichier `.htaccess` ferme les dossiers `app` et `donnees`. **Sur votre propre serveur, c'est à vous de les fermer.** nginx ne lit jamais ce fichier, et Apache l'ignore quand `AllowOverride` vaut `None`, ce qui est son réglage d'origine. Sans règle, n'importe qui télécharge `donnees/komunae.sqlite` : les comptes, les messages des habitants, le mot de passe de la boîte d'envoi.

**Les données hors du dossier publié.** C'est le plus sûr : aucune adresse n'y mène, même si une règle saute un jour. Créez un dossier que PHP peut écrire, par exemple `/var/lib/komunae`, et donnez-le par la variable `KOMUNAE_DONNEES` avant d'installer. Pour un site déjà installé, déplacez-y tout le contenu de `donnees/`, site arrêté.

**nginx**, avec PHP-FPM. Le site est ici dans `/var/www/komunae` ; adaptez le nom, le dossier et l'adresse de PHP.

```nginx
server {
    listen 80;
    server_name mairie-exemple.fr;
    root /var/www/komunae;
    client_max_body_size 32m;

    # Fermés à Internet : le code, les données, les fichiers cachés. N'en retirez aucun.
    location ^~ /.well-known/acme-challenge/ { try_files $uri =404; }
    location ~ ^/(app|donnees|demo|tests|modules|themes|exemples)(/|$) { return 403; }
    location ~ ^/\.(?!well-known) { return 403; }

    # Les fichiers fixes. Leur adresse change à chaque version : ils se gardent un an.
    location ^~ /assets/ { try_files $uri =404; expires 1y; }

    # Tout le reste est une page du site, et index.php est le seul programme qui s'exécute.
    location / { rewrite ^ /index.php last; }
    location = /index.php {
        internal;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param KOMUNAE_DONNEES /var/lib/komunae;
        fastcgi_read_timeout 120s;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    gzip on;
    gzip_types text/css application/javascript text/javascript application/json application/xml image/svg+xml;
}
```

**Apache.** Autorisez le `.htaccess` du site, avec le module `mod_rewrite` :

```apache
<Directory /var/www/komunae>
    AllowOverride All
    Require all granted
</Directory>
SetEnv KOMUNAE_DONNEES /var/lib/komunae
```

**Vérifiez, avant et après l'installation.** Ces deux adresses doivent répondre 403 ou 404, jamais 200 :

```bash
curl -I https://mairie-exemple.fr/donnees/temoin.txt
curl -I https://mairie-exemple.fr/app/noyau.php
```

Trois variables se posent au même endroit que `KOMUNAE_DONNEES` :

| Variable | À quoi elle sert |
|---|---|
| `KOMUNAE_DONNEES` | Le dossier des données, de préférence hors du dossier publié |
| `KOMUNAE_CLE` | Une clé d'installation de 16 signes au moins, demandée avant de créer le site |
| `KOMUNAE_RELAIS` | Les relais (répartiteur de charge, proxy) dont le site croit les en-têtes `X-Forwarded-For` et `X-Forwarded-Proto` : adresses ou plages, `127.0.0.1, 10.0.0.0/24`, ou `aucun`. Sans ce réglage, `X-Forwarded-For` n'est lu que si la visite vient d'une adresse de réseau interne, et `X-Forwarded-Proto` est toujours lu : chez un hébergeur du commerce, la mairie ne connaît pas l'adresse du relais, et un refus ferait tourner le site en rond entre http et https. À régler si des visiteurs arrivent directement d'un réseau interne : sans cela, ils peuvent se faire passer pour une autre adresse et contourner les limites d'essais par adresse. Les limites par compte et pour tous restent |

## Essayer une autre commune

Dans PowerShell, depuis ce dossier :

```powershell
$env:KOMUNAE_DONNEES = "$env:TEMP\komunae-essai"
php -S localhost:8091 index.php
```

Ouvrir http://localhost:8091, taper le nom de la commune, créer le compte. Les données vont dans le dossier indiqué.

## Organisation

Le cœur est dans `app/` et `assets/`. Chaque module tient dans son dossier, `modules/<clé>/`, chaque thème dans le sien, `themes/<clé>/` : ils se déclarent eux-mêmes, et le cœur n'en nomme aucun. `exemples/` donne un module et un thème à copier. Pour en écrire un, voir [CONTRIBUER.md](CONTRIBUER.md).

| Fichier | Rôle |
|---|---|
| `index.php` | Vérification du serveur, puis passage à `app/entree.php` |
| `app/entree.php` | Aiguillage de toutes les adresses |
| `app/noyau.php` | Nom et version du logiciel, dossier des données, commune seule ou communauté de communes. Charge les huit fichiers suivants |
| `app/base.php` | Base SQLite : sa structure, ses mises à niveau, les réglages |
| `app/texte.php`, `app/dates.php` | Échapper, écrire les adresses, mettre en page le texte de la mairie ; dates, jours fériés, mairie ouverte ou fermée |
| `app/securite.php` | Session, jetons de formulaire, compte connecté, journal, limites d'essais |
| `app/courriels.php`, `app/signature.php`, `app/boite.php` | Courriels du site ; leur mise en page et la signature de la commune ; envoi par la boîte aux lettres de la mairie |
| `app/images.php` | Photos : rangement, tailles servies, format WebP, photothèque |
| `app/couleurs.php`, `app/themes.php` | Couleurs tirées du blason, palette ; registre des thèmes, feuilles de style des thèmes et des modules |
| `app/vue.php`, `app/carte.php` | Gabarit des pages publiques ; la commune en relief |
| `app/public.php`, `app/public-*.php` | Pages des habitants : accueil et actualités, puis mairie, conseil, salles, pages libres |
| `app/gestion.php`, `app/gestion-*.php` | Espace mairie : gabarit, menu et bureau, puis un fichier par onglet (publications, salles, conseil, pages, documents, blocs, réglages, sécurité, état du site) |
| `app/icones.php` | Les pictogrammes de l'espace mairie, dessinés pour le logiciel |
| `app/blocs.php` | Blocs libres de l'accueil : mot du maire, encarts, numéros utiles |
| `app/atelier.php` | Espace mairie : photos, apparence, fiches des salles |
| `app/comptes.php`, `app/double.php` | Connexion, comptes et rôles, mot de passe oublié, invitations, journal ; double authentification |
| `app/public-unes.php` | Le haut de l'accueil d'origine, et ce dont un thème a besoin pour écrire le sien |
| `app/modules.php` | Registre des modules : lit leurs déclarations, les vérifie, aiguille ; ce que les modules partagent |
| `app/gestion-versions.php` | Historique des pages et des publications |
| `modules/<clé>/module.php` | Un module : ses fonctions, puis sa déclaration (nom, pages, écran de mairie, blocs, recherche, tables) |
| `themes/<clé>/theme.php` | Un thème : sa déclaration, et son haut d'accueil s'il en écrit un |
| `app/sources.php`, `app/installation.php`, `app/garde.php` | Données publiques et création du site ; première ouverture ; ce qui est vérifié avant : clé d'installation, données fermées à Internet |
| `app/diffusion.php` | Plan du site, fil d'actualités, agenda pour le téléphone, recherche, compteur de visites, effacement automatique |
| `app/reprise.php` | Reprise des pages et des photos de l'ancien site de la commune |
| `app/sauvegarde.php` | Copie quotidienne, archive complète, restauration |
| `app/reseau.php` | Communauté de communes : portail, console, ouverture des sites, publication partout |
| `app/vitrine.php` | Vitrine du logiciel : aperçu du site de n'importe quelle commune, demandes « Tester pour ma commune » |
| `app/maj.php` | Mises à jour signées |

Pour écrire dans ce code : [CONTRIBUER.md](CONTRIBUER.md).

PHP 8.3 ou plus récent, avec les extensions pdo_sqlite, gd, mbstring, curl et zip. Aucune autre dépendance.

## Apparence

- La photo d'accueil est découpée au contour officiel de la commune, posée parmi ses voisines (`territoire()` dans `app/carte.php`).
- Les couleurs viennent du blason, ou de deux couleurs choisies par la mairie dans « Apparence », avec trois ambiances : nuit, jour, pleine couleur. Les nuances sont calculées (`palette()` dans `app/couleurs.php`) pour que les textes restent lisibles. Dix-huit accords tout faits se posent d'un clic, dont quatre dans les teintes de 2026 et 2027 et six qui portent le nom d'un thème de territoire.
- Une seule échelle de tailles, en tête de `assets/style.css` : le texte ne grossit pas avec l'écran et la page s'arrête à 1840 px.
- Les animations sont dans la partie « Mouvement » de `assets/style.css` et dans `assets/site.js`. Elles s'arrêtent d'elles-mêmes, disparaissent si le visiteur a réduit les animations de son appareil, et la page reste complète sans JavaScript.
- La mairie choisit aussi la photo d'accueil, son cadrage, les touches de l'accueil, ses blocs et leur ordre.
- **Blocs de l'accueil**, dans l'onglet du même nom : le mot du maire, trois encarts avec leur bouton, les numéros utiles, une carte chacun. Un bloc vide ne s'affiche jamais ; une case, dans l'en-tête de sa carte, le pose sur l'accueil, et « Apparence » règle sa place parmi les autres.
- **Apparence** range ses réglages en six volets, un onglet chacun : Thème, Couleurs et images, Accueil, Menu et pied de page, Texte et lecture, Avancé. C'est un seul formulaire : un volet fermé garde ses réglages, et sans JavaScript les volets se suivent sur la page (`voletsApparence()` dans `app/atelier.php`). Tout tient dans le réglage `blocs` (`app/blocs.php`).
- **Finitions**, toujours dans « Apparence » : une devise sous le nom de la commune, la taille du texte (normale ou grande), les lettres des titres (celles du thème, droites, à empattements), la largeur des pages, un mot et quatre liens en pied de page (page Facebook, application d'alertes). La liste des choix est `FINITIONS`, dans `app/atelier.php`.
- **L'en-tête peut rester visible** quand on descend dans la page (« Apparence », volet Menu et pied de page) : il colle en haut, puis se fait plus petit et légèrement transparent. Chaque thème a son en-tête réduit ; Latéral, dont le menu est déjà une colonne fixe, ne change pas sur grand écran. Sur un écran très bas, ou quand le visiteur a beaucoup agrandi le texte, l'en-tête repart avec la page : il prendrait la place de la lecture. Sans JavaScript il ne colle pas.
- **Bouton d'accessibilité**, en bas à droite de chaque page du site public : le visiteur choisit une taille de texte parmi quatre, renforce les contrastes, écarte les lignes et les lettres, souligne les liens, arrête les animations. Ses choix restent sur son appareil (rien ne part au serveur) et s'appliquent avant le premier affichage de chaque page. La mairie peut retirer le bouton dans « Apparence », volet Texte et lecture. La taille de base du texte suit aussi le réglage du navigateur du visiteur. Ce bouton est un confort de lecture ; il ne remplace ni un audit ni un lecteur d'écran.
- **Feuille de style en plus**, en mode avancé seulement : des règles CSS ajoutées après celles du thème, servies à part (`/perso.css`). Rien d'autre que du style n'y passe, et les images ou polices d'un autre site ne se chargent pas.
- Polices Mona Sans, Atkinson Hyperlegible Mono et Fraunces, licence libre OFL, servies par le site lui-même.
- Le logo est dans `assets/komunae-sombre.svg` (fond foncé), `assets/komunae-clair.svg` (fond clair) et `assets/favicon.svg`. Il est tracé à la main, sans police.

## Salles et photos

- La mairie ouvre autant de salles qu'elle veut. Chacune a son calendrier, ses tarifs, ses cautions, sa photo et son contrat.
- Une salle qui a déjà des réservations se masque, elle ne se supprime pas.
- Une photo utilisée quelque part ne peut pas être supprimée.
- Une base de la première version est reprise à la première ouverture. Une copie est gardée dans `donnees/avant-version-2.sqlite`.

## Une installation pour une communauté de communes

À la première ouverture, le lien « Vous installez pour une communauté de communes ? » crée une installation qui porte le site de chaque commune.

- La racine est le portail public (carte et liste des sites) et, sous `/gestion`, la console de la communauté de communes.
- Chaque commune a son site à `/nom-de-la-commune/`, avec ses données dans `donnees/sites/nom-de-la-commune/` : sa base, ses images, ses sessions, ses comptes. Être connecté dans une commune ne donne accès à aucune autre.
- « Pages communes » : ce qui vaut pour toutes les communes (déchets, petite enfance, transports) s'écrit une fois dans la console et s'affiche dans « Vie pratique » de chaque site. Une commune peut masquer une de ces pages, ou écrire la sienne sous le même titre.
- La console ouvre le site d'une commune en un geste, y invite la mairie, et peut y entrer par un passage à usage unique. La commune peut fermer cet accès dans ses Comptes.
- « Publier partout » envoie une information de service (en ligne tout de suite, la commune peut la masquer), une alerte (en bandeau, sauf si la commune demande son accord) ou une proposition (la commune choisit). Une correction ou un retrait se répercute partout. Ces publications sont signées du nom de la communauté de communes.
- Une mise à jour du logiciel sert à toutes les communes : chaque base se met à niveau à sa première ouverture.

Dans le code : `donnees()` rend le dossier du site en cours, `prefixe()` le début de ses adresses, `surSite()` fait une action dans le site d'une commune. `node tests/epreuve-reseau.mjs` joue toute cette partie.

## Être trouvé, lu et partagé

- **Plan du site** à `/sitemap.xml`, annoncé dans `robots.txt`. Dans une communauté de communes, le `robots.txt` de la racine parle pour chaque commune.
- **Partage** : chaque page donne son titre, son résumé et sa photo aux moteurs de recherche et aux réseaux sociaux. Une actualité partagée sur Facebook s'affiche avec son image.
- **Fil d'actualités** à `/actualites.xml` (format Atom) : un panneau lumineux, une application ou le site de l'intercommunalité peuvent le relire.
- **Fiche de la mairie** pour les moteurs de recherche, sur l'accueil et la page « Mairie » : nom, adresse, téléphone et horaires au format schema.org (`ficheMairie()` dans `app/vue.php`). Les horaires peuvent alors s'afficher dans les résultats sans ouvrir le site. Ni le courriel (les robots le ramasseraient) ni la position (c'est le centre de la commune, pas la mairie) n'y figurent.
- **Agenda** à `/agenda.ics`, et un bouton « Ajouter à mon agenda » sur chaque date.
- **Recherche** dans tout le site à `/recherche`, sans accents ni majuscules : actualités, dates, pages, salles, délibérations, arrêtés.
- **Fréquentation**, dans l'espace mairie (`app/gestion-visites.php`) : visites du jour, de la semaine et du mois avec leur pente, jour par jour et mois par mois, pages les plus lues, d'où viennent les visiteurs (moteur de recherche, réseau social, autre site, accès direct), sur quel écran, et les mots tapés dans la recherche du site. Sans biscuit ni traceur : la table `visites` ne garde que des totaux par jour, jamais une personne. Pour ne pas compter deux fois la même personne dans la journée, le site garde un condensé de son adresse, brouillé par un secret tiré au hasard chaque matin et effacé le lendemain. Du site d'où arrive un visiteur, seul le nom est gardé, jamais l'adresse de la page. Les robots et les personnes connectées ne sont pas comptés.
- **Signaler une faille** : `/.well-known/security.txt` donne la page où écrire en privé à l'équipe (constante `FAILLES` de `app/noyau.php`), et le courriel de la mairie.
- **Effacement automatique**, une fois par jour : un message d'habitant au bout d'un an, une demande de salle ou de matériel deux ans après sa date, un signalement deux ans après sa clôture. Les durées sont en tête de `app/diffusion.php` et dites aux habitants dans les mentions légales.

## Écrire : éditeur, brouillons, photos, documents

- **Éditeur.** Au-dessus du texte, des boutons (intertitre, gras, italique, liste, lien, photo, document PDF), et à côté, l'aperçu tel que la page sera en ligne. Le texte reste du texte simple, mis en page par `texte()` (`app/noyau.php`) : aucune balise ne passe. Sans JavaScript, la zone de texte marche seule.
- **Photos dans le texte.** On les glisse sur la zone, ou on les prend dans la photothèque. Deux photos qui se suivent font une galerie. Chacune s'écrit `![légende](fichier)`.
- **Documents.** Un PDF déposé par l'éditeur se lit à `/document/nom.pdf` : seuls les documents joints à un texte se lisent ainsi (table `documents`).
- **Brouillon, aperçu, date.** Une publication ou une page s'enregistre en brouillon, que seule la mairie voit, y compris à son adresse publique. « Voir avant de publier » y mène. Une publication peut attendre le jour choisi pour sa mise en ligne.
- **Historique.** Chaque enregistrement d'une page ou d'une publication garde la version d'avant, avec qui l'a remplacée et quand. Les vingt dernières se relisent sous le formulaire, et l'une d'elles se reprend d'un bouton : celle qu'elle remplace est gardée à son tour.
- **Ordre.** Les pages se rangent dans « Pages » (monter, descendre). Les rubriques du menu du site se rangent et se retirent dans « Apparence ».

## Vitesse

- **Photos.** Chacune est gardée une fois, en grand. Le navigateur demande la taille qui convient à l'écran (480, 960 points ou l'original) et le format le plus léger qu'il sait lire (WebP quand le serveur sait l'écrire). Les vues sont fabriquées à la première demande et rangées dans `donnees/images/vues` : ce dossier peut être vidé, il se refait. Les photos du bas de page ne se chargent qu'à l'arrivée du lecteur. Tout est dans `app/images.php`.
- **Blason** servi en 96 points au lieu de l'original.
- **Carte de l'accueil.** Les contours des communes voisines sont écrits en écarts d'un point au suivant (`tracer()` dans `app/carte.php`) : un tiers de moins.
- **Serveur.** Le `.htaccess` demande la compression des pages et la garde pendant un an des fichiers du dossier `assets`. Chacun est appelé avec sa version (`actif()`), donc personne ne garde un vieux fichier. Un serveur qui ignore ces deux règles sert le site plus lentement, sans autre dommage. **Ce n'est pas vrai des règles qui ferment `app` et `donnees`, dans le même fichier : là où elles sont ignorées, la base se télécharge depuis Internet.** Voir « Sur votre propre serveur ».
- **Police** des textes demandée dès l'en-tête. Quand un fichier de police change, augmenter `VERSION_POLICES` (`app/vue.php`) et le `?v=` des trois feuilles de style.

Mesuré sur une commune de 600 habitants, première visite de l'accueil : la page passe de 76 à 54 Ko (de 26 à 17 Ko une fois compressée), le blason de 106 à 11 Ko, la photo de la carte de 252 à 119 Ko.

## Installer en un seul fichier

`tests\paquet.php` fabrique l'archive et, à côté, `installer-komunae.php` : la mairie dépose ce seul fichier chez son hébergeur et l'ouvre dans son navigateur. Il vérifie le serveur, pose la clé d'installation, déplie le logiciel à côté de lui, s'efface, et laisse la place à l'écran « Quelle est votre commune ? ». Il refuse d'écrire dans un dossier qui contient déjà un site.

## Thèmes et espace mairie

- **Vingt et un thèmes** pour le site public, au choix dans « Apparence ». Six sont pensés pour un cadre de vie : Littoral (bord de mer : une photo qui finit en vague, des lettres claires et espacées), Altitude (montagne : ardoise, photo coupée en biais, titres hauts et serrés, courbes de niveau), Sillons (plaine et cultures : un journal de pays, la photo posée sur des sillons), Héritage (cités de caractère : composition symétrique, photo sous une arcade), Sylve (forêts et parcs : lettres arrondies, photo en clairière, lisière) et Métropole (villes : grille à filets noirs, services en panneaux numérotés). Chacun tient aussi sans photo, et garde les couleurs de la commune : pour retrouver l'ambiance d'origine, choisir l'accord du même nom. Héritage et Sylve apportent chacun une police libre (Cormorant Garamond, Nunito, licence OFL), rangée dans leur dossier. Quatre gardent la disposition d'origine et changent son caractère : Relief (celui d'origine), Éditorial (titres à empattements, papier clair), Horizon (la photo de la commune en plein écran), Ardoise (noir, blanc et une seule couleur). Trois disposent le site autrement : Latéral (le menu en colonne à gauche, avec l'état de la mairie), Portail (une grande recherche et tous les services en tuiles) et Affiche (le nom en très grand, la dernière actualité en pleine photo). Cinq autres reprennent des dispositions vues sur des sites de communes, sans rien reprendre de leur habillage : Belvédère (la photo sur tout l'écran, le nom et la recherche à son pied, une découpe en pointe), Vitrail (la photo reste en place derrière le haut de page, les services en pastilles), Tribune (une barre de liens utiles, un panneau de couleur posé sur la photo, les services « en un clic »), Arche (la photo sous une grande courbe, tout en rondeur, les accès directs en tuiles) Onglets (un en-tête de couleur avec la recherche, le menu en grands onglets arrondis), Cartel (un en-tête clair avec la recherche, la photo en grand sous une carte blanche, les démarches en petites tuiles à pictogramme), Fronton (le nom au centre de l'en-tête en lettres à empattements, un menu aux couleurs de chaque rubrique, la photo sur toute la largeur taillée en facettes, le guichet de la mairie sur un aplat teinté) et Rivage (la photo en grand dans un cadre fin aux coins arrondis, des nuages fondus à son pied, la recherche au centre, trois grandes entrées au nom écrit sur deux lignes, les services dans des ronds en pointillé). Aucun thème ni aucun module n'emploie d'émoji : chaque pictogramme est dessiné pour le logiciel. Les textes, les photos et les couleurs ne changent pas. Dans « Apparence », l'aperçu est le vrai site, dans un cadre : il suit le thème, les couleurs et l'ambiance choisis avant qu'on enregistre (`vueDepuisApparence()` dans `app/vue.php` : seule la mairie, connectée, peut afficher son site dans un cadre). `?theme=horizon` à la fin d'une adresse montre la page avec un autre thème, sans rien enregistrer. Un thème est un dossier, `themes/<clé>/` : sa déclaration, sa feuille de style, sa vignette. Sa feuille est servie à part (`/extensions.css`), avec celles des modules allumés : le visiteur ne télécharge que le thème du site. Un thème mal écrit est écarté sans casser le site, et un thème retiré du serveur laisse la place à celui d'origine.
- **L'espace mairie** occupe tout l'écran : menu à gauche, barre en haut, pages rangées en cartes (une par intertitre, voir `enCartes()` dans `app/gestion.php`). Les cartes se partagent chaque rangée pour ne laisser aucun vide : côte à côte quand elles sont deux ou trois, en colonnes au-delà, et un formulaire étroit s'étale en colonnes dans une carte large. Sur un petit écran, le menu se range sur le côté ; sur un grand, le bouton « Réduire le menu » n'en garde que les dessins, et le choix est retenu sur l'appareil. Le bureau guide le débutant avec « Premiers pas » : huit étapes qui se cochent seules, des horaires à la première sauvegarde. La carte disparaît quand tout est fait, et la mairie peut la ranger avant, une fois le site ouvert.
- **Le menu** range ses onglets en trois groupes : Au quotidien (Accueil, Publications, Conseil, Salles, Messages, Modules), Le site (Pages, Photos, Documents, Blocs de l'accueil, Apparence) et Réglages (Réglages, Courriels, Comptes, Sécurité, Fréquentation, Sauvegarde, Ancien site, État du site). Le mode simple retire ceux de `MENU_AVANCE` (`app/gestion.php`) sans fermer aucune page.
- **Modules** : un seul onglet mène à la page qui les montre tous, ceux qui sont allumés d'abord, avec ce qui attend dans chacun. On y allume un module, on l'éteint, on y entre pour le régler ; un lien ramène à la page depuis chaque module.
- **Pictogrammes** dessinés pour le logiciel, pleins et taillés à 45 degrés comme son logo : `ICONES`, dans `app/icones.php`, avec la règle pour en ajouter un.
- **État du site** : une page qui trie ce qui presse, ce qui mérite un geste et ce qui va (https, hébergeur nommé, copie à l'abri, courriels, double authentification, mise à jour), dit ce que le site occupe, et donne les lignes à copier pour demander de l'aide.
- **Documents** : tous les PDF joints, où ils sont cités, et la suppression de ceux qui ne servent plus.

## Signature des courriels

Dans l'onglet « Courriels ». Chaque courriel du site finit par la signature de la commune : blason, nom, adresse, téléphone, courriel, site et horaires, repris de ses Réglages. La mairie peut changer le nom, ajouter quelques lignes, retirer ce qu'elle ne veut pas montrer, ou mettre un logo à la place du blason. L'aperçu, à côté, suit la frappe.

- Rien de propre à une commune ne s'écrit dans le code : tout est dans le réglage `signature` de sa base, et une mise à jour n'y touche pas.
- Un courriel part en deux versions, en texte simple et mis en page (`composerCourriel()` dans `app/signature.php`). Le blason voyage dans le courriel : aucune image n'est chargée depuis le site, donc rien ne dit à la mairie qui a lu.
- Le texte est toujours échappé. Seules les adresses internet et les courriels y deviennent des liens.

## Courriels par la boîte de la mairie

Dans les Réglages. La mairie indique l'adresse de sa boîte, le serveur d'envoi de son fournisseur, le port (465 ou 587) et son mot de passe. Le site envoie alors par cette boîte, en liaison chiffrée : ses courriels arrivent, là où ceux que l'hébergeur envoie de lui-même finissent souvent dans les indésirables.

- Si la boîte ne répond plus, l'hébergeur prend le relais, et les Réglages disent ce qui coince.
- Le site d'une commune se sert de la boîte de sa communauté de communes tant qu'il n'a pas la sienne.
- Le mot de passe est gardé dans la base, en clair : le site doit pouvoir s'en servir. Il n'est jamais affiché, mais il est dans les sauvegardes.
- Le serveur d'envoi doit être sur Internet : une adresse du réseau interne de l'hébergeur est refusée.

## Sauvegarde et restauration

Dans « Sauvegarde ». Deux protections qui ne font pas le même travail :

- **Une copie chaque jour**, gardée quatorze jours dans `donnees/sauvegardes/` : les textes, les réglages et les comptes, sans les images. Elle sert à revenir en arrière après une erreur.
- **L'archive complète**, à télécharger et à ranger hors de l'hébergeur : la base, les images et les documents. Elle sert à refaire le site ailleurs. Le bureau rappelle de la refaire au bout de cinq semaines.
- **Restaurer** demande le mot de passe. Tout se fait d'un coup ou pas du tout, et l'état d'avant est gardé : on peut revenir sur une restauration. L'adresse du site ne vient jamais de l'archive, et la personne qui restaure garde son compte.
- Une archive trop lourde pour la page se dépose dans `donnees/` sous le nom `restaurer.zip`.
- Une archive est refusée en entier si elle contient autre chose que ce qu'une sauvegarde contient, si elle vient d'une autre commune ou d'une version plus récente du logiciel.

`node tests/epreuve-sauvegarde.mjs` joue les courriels et la sauvegarde, avec de petites boîtes aux lettres d'essai.

## Reprendre l'ancien site de la commune

Dans « Pages », en mode avancé. La mairie donne l'adresse de l'ancien site. Le logiciel le parcourt (150 pages au plus), retire ce qui se répète de page en page (menu, bandeau, pied de page), et montre la liste : la mairie coche ce qu'elle garde et dit où le ranger. Les photos assez grandes sont reprises dans la photothèque.

- Tout se fait par petites étapes, pour tenir dans le temps que laisse un hébergement partagé. La page avance toute seule.
- Rien n'est mis en ligne sans la mairie. Les pages que le nouveau site fait déjà (accueil, contact, horaires), les actualités et les délibérations sont décochées d'avance.
- Les documents PDF de l'ancien site sont copiés, et leurs liens mènent à la copie. Une page de délibérations datée est proposée comme séance du conseil : sa date, ses délibérations (les lignes « N° … : … ») et son PDF arrivent dans « Conseil ».
- Le serveur ne lit que des adresses d'Internet, en http ou https : une adresse du réseau interne de l'hébergeur est refusée. La variable `KOMUNAE_REPRISE_LOCALE` lève cette garde, pour l'épreuve seulement.
- Relue par un second regard le 21 décembre 2026, avec le reste de ce chapitre : aucune faille grave, une quinzaine de points de solidité corrigés (page piégée qui bloquait la reprise, adresses secrètes rangées dans le compteur, prêt jamais rendu effacé à tort).
- Essayé le 21 décembre 2026 sur le site réel d'une commune (94 pages retrouvées). D'autres anciens sites donneront des résultats moins propres : c'est un point à suivre avec les premières mairies.

## La vitrine : « À quoi ressemblerait le site de votre commune ? »

Ce mode présente le logiciel. Les pages propres à komunae.fr vivent sur son serveur, dans un dossier `vitrine/` qui n'est ni dans ce dépôt ni dans l'archive : une mise à jour n'y touche jamais. Une mairie n'a pas besoin de ce mode, et aucun lien n'y mène : sur une installation neuve, on l'ouvre en ajoutant `?vitrine=1` à l'adresse.

- Le visiteur écrit le nom de sa commune. La vitrine fabrique en quelques secondes un vrai site, avec les mêmes données publiques que l'installation, et quelques contenus marqués « Exemple ». L'aperçu est à `/nom-code/`, par exemple `/verny-57708/`, et son adresse se partage.
- Un aperçu se regarde, et c'est tout. Un bandeau dit sur chaque page que ce n'est pas le site officiel. Il n'a ni espace mairie ni compte, aucun formulaire n'y part, et les moteurs de recherche ne le retiennent pas.
- Le bouton « Je veux ce site pour ma commune » mène au formulaire `/tester`. Les demandes arrivent dans l'espace de l'équipe, sous `/gestion`, qui est prévenue par courriel.
- Limites, en tête de `app/vitrine.php` : 300 aperçus gardés, effacés après 30 jours sans visite, 8 nouveaux aperçus par heure et par connexion, 90 par heure en tout, trois fabrications à la fois. Quand la limite de l'heure est atteinte, l'équipe reçoit un courriel. Un aperçu ne se fabrique jamais par un simple lien : un robot qui suit les liens n'en crée aucun.
- Avant de l'ouvrir au public, remplir les mentions légales dans les Réglages de l'équipe : qui tient le site, qui l'héberge.
- Une mairie peut demander que sa commune ne soit plus proposée : « Effacer et ne plus proposer », dans les Aperçus.

Pour l'essayer, dans PowerShell :

```powershell
$env:KOMUNAE_DONNEES = "$env:TEMP\komunae-vitrine"
php -S localhost:8092 index.php
```

Puis ouvrir http://localhost:8092/?vitrine=1. `node tests/epreuve-vitrine.mjs` joue toute cette partie.

## Modules de gestion

Chaque mairie active ceux qu'elle veut, dans « Modules ». Un module éteint n'existe ni dans le menu ni sur le site, et ses données sont gardées. Seize modules sont fournis ; un module de plus est un dossier déposé dans `modules/`, sans rien changer au cœur. Un module mal écrit est écarté, et la page Modules dit pourquoi.

- **Signalements.** Formulaire public `/signaler`. L'habitant reçoit une adresse de suivi que lui seul connaît, sans nom ni courriel affichés. La mairie change l'état, répond, garde une note interne. Deux ans après la clôture, le signalement est effacé.
- **Arrêtés et actes.** Registre avec le PDF signé. Page publique `/arretes`, avec la date de mise en ligne. Un acte se retire du site sans quitter le registre.
- **Prêt de matériel.** Page publique `/materiel`. Le stock restant est calculé sur les dates : six tables prêtées du 10 au 12 ne manquent pas le 13.
- **Lettre aux habitants.** Inscription en deux temps sur `/lettre` : rien ne part vers une adresse tant que son propriétaire n'a pas confirmé. Envoi par paquets de 40, lien de désinscription dans chaque lettre.
- **Cimetière.** Concessions, titulaires, défunts, échéances de l'année, renouvellement. Rien n'est public.
- **Rendez-vous.** Page publique `/rendez-vous`. La mairie crée ses motifs (carte d'identité, urbanisme) avec leur durée, et dit quand elle reçoit : à ses heures d'ouverture, ou à des plages choisies. L'habitant demande un créneau libre ; la mairie accepte ou refuse, et il reçoit la réponse par courriel, avec un lien pour annuler. Tant que la mairie n'a pas accepté, le créneau reste libre : personne ne peut remplir l'agenda à sa place. La mairie peut préférer la confirmation immédiate, sans relecture (réglage `rdv_accord`). Trois demandes par jour et par connexion, quarante en attente au plus. Un seul rendez-vous à la fois, jamais un jour férié (Vendredi saint et 26 décembre compris en Alsace et en Moselle), ni un jour que la mairie a fermé.
- **Consultations.** Page publique `/consultation`, annoncée sur l'accueil tant qu'une consultation est ouverte. Une question, de deux à huit réponses, une date de fin. Une réponse par foyer, sans compte ni courriel. À la clôture, seuls les totaux sont gardés. C'est une consultation, pas un vote : quelqu'un de décidé peut répondre depuis plusieurs appareils, et l'écran de la mairie le dit.
- **Annuaire.** Page publique `/annuaire`, par catégorie et avec une recherche. La mairie crée les fiches, ou les associations et les commerces proposent la leur : rien n'est en ligne avant relecture. Les associations repérées à l'installation dans les données publiques deviennent des fiches en un geste.

- **Se soigner.** Page publique `/sante` : la feuille de santé de la commune (médecins, pharmacies, infirmiers, urgences, avec téléphone et distance), telle que la dessine [L'atlas des soins](https://atlas-des-soins.irreductix.fr/), autre logiciel libre du collectif. Rien n'est saisi, elle se refait chaque mois. Le site recopie lui-même la feuille de l'Atlas (pages, scripts, données, dans `donnees/atlas`) et la sert à l'adresse `/atlas/…`, dans un cadre isolé : le navigateur du visiteur ne se connecte à aucun autre site, et le code de l'Atlas ne peut rien lire du site de la commune. Le cadre prend la hauteur exacte de la feuille, et un bouton l'imprime. Seuls les fichiers de la liste `ATLAS_PERMIS` sont recopiés. Si l'Atlas n'a jamais pu être joint, un simple lien y mène. Le module est allumé d'office sur un site neuf. La feuille se pose aussi dans n'importe quelle page : `[se-soigner]` seul sur une ligne, ou le bouton « Soignants » de l'éditeur. L'écran de la mairie donne le choix des rubriques et l'atelier de l'Atlas, pour imprimer la feuille avec le logo de la mairie.
- **Démarches.** Page publique `/demarches` : vingt-quatre démarches rangées par sujet (papiers, état civil, élections, urbanisme, vie quotidienne), chacune avec le mot de la mairie et le lien vers sa fiche de service-public.gouv.fr. La liste est déjà remplie : la mairie décoche ce qui ne la concerne pas, écrit son mot, ajoute jusqu'à quatre démarches à elle. Le site oriente, il n'explique pas le droit à la place de l'État.
- **Collecte des déchets.** Page publique `/dechets` : les passages des quatre semaines à venir, les jours de chaque bac, la déchetterie. La mairie décrit chaque collecte une fois (jours, chaque semaine, semaines paires ou impaires, énième jour du mois), dit ce que devient une collecte un jour férié, ajoute des dates à part. `/dechets.ics` donne huit semaines de passages au téléphone. Une ligne peut rappeler la prochaine collecte sur l'accueil.
- **Travaux et coupures.** Page publique `/travaux` : chantiers, routes barrées, coupures d'eau ou d'électricité. Un avis a un début et, s'il est connu, une fin : il s'affiche le jour venu et disparaît tout seul une fois terminé. L'accueil peut montrer ce qui gêne dans la semaine.
- **Menus de la cantine**, pour les communes qui en ont une. Page publique `/cantine` : la semaine en cours et la suivante, un plat par ligne, les jours de service au choix. L'accueil peut afficher le repas du jour.
- **Bulletin municipal.** Page publique `/bulletin` : le dernier numéro en avant, les précédents rangés par année. La mairie dépose le PDF qu'elle envoie à l'imprimeur, avec un titre, une date de parution et, si elle veut, le sommaire. Les fichiers sont des documents du site comme les autres (onglet Documents), qui refuse de les supprimer tant que le bulletin s'en sert. L'accueil peut annoncer le dernier numéro.
- **Urbanisme.** Page publique `/urbanisme` : le document d'urbanisme qui s'applique à la commune (PLU, PLUi, carte communale ou règlement national), relevé une fois par semaine sur le Géoportail de l'urbanisme par le service ouvert de l'IGN, avec les liens vers son règlement et sa carte ; les cinq autorisations, leur délai de base et leur fiche officielle ; où déposer sa demande. La mairie ajoute l'adresse de son guichet en ligne, son mot, et jusqu'à huit PDF. Rien à saisir pour commencer.
- **PanneauPocket.** Beaucoup de petites communes publient déjà leurs alertes dans PanneauPocket. La mairie colle l'adresse de sa page ou le code de son widget ; seul le numéro du panneau est gardé. La page `/panneaupocket` montre le panneau avec le widget que PanneauPocket fournit aux mairies, dans un cadre isolé, et dit comment le recevoir sur son téléphone. C'est la seule page du site où le navigateur du visiteur se connecte à un autre service : elle le dit, les mentions légales aussi, et l'accueil n'affiche qu'un lien. PanneauPocket n'a ni flux ni interface ouverte pour relire les panneaux, et ses mentions légales interdisent de reproduire son site sans accord : le module ne recopie donc rien.
- **Air, eau et météo.** Page publique `/air` : l'indice ATMO de la commune, aujourd'hui et demain, polluant par polluant, avec les couleurs officielles, puis le dernier contrôle sanitaire de l'eau du robinet (conformité, nitrates, dureté, distributeur). Le site relève l'air toutes les trois heures dans le flux ouvert d'Atmo France (toutes les régions, sans clé, licence ODbL) et l'eau une fois par jour auprès de Hub'Eau, service public d'information sur l'eau (sans clé, licence ouverte) : rien n'est demandé au navigateur du visiteur. Une ligne peut s'afficher sur l'accueil, et un indicateur fin en haut de chaque page, si la mairie le demande. Le site décrit, il ne conseille pas. La météo s'y ajoute : le temps qu'il fait, la température et quatre jours de prévision, relevés chaque heure par le serveur auprès d'Open-Meteo (service ouvert, sans clé, licence CC BY 4.0) pour la position de la mairie. Elle s'affiche aussi dans l'indicateur du haut de site (« Couvert, 6 °C »), avec un dessin du ciel fait pour le logiciel. `KOMUNAE_METEO` désigne un faux service pour les essais.
- **Distinctions.** Village fleuri, ville ambassadrice du don d'organes, village étoilé : la mairie saisit les distinctions de la commune (nom, précision, année, site, dessin), huit au plus. Le site les montre sur de petits panneaux à deux pieds, comme à l'entrée de la commune, sur l'accueil ou dans une page par `[distinctions]`. Il dessine lui-même chaque panneau et ne reprend le logo officiel d'aucune distinction.

`node tests/epreuve-modules.mjs` joue les rendez-vous, les consultations et l'annuaire, `node tests/epreuve-finitions.mjs` « Se soigner », l'air, l'eau, les démarches, les déchets, les travaux, la cantine, le bulletin et l'urbanisme, face à de faux services lancés sur le poste. Tous sont réservés aux responsables. Chaque module tient dans `modules/<clé>/` et se déclare lui-même : `app/modules.php` lit ces déclarations et ne nomme aucun module. Un module qui a besoin de tables les déclare, et elles sont créées quand la mairie l'allume. Les plus simples n'en ont pas : tout tient dans un réglage, remis d'aplomb à chaque lecture puisqu'il peut venir d'une sauvegarde restaurée. Les données publiques (air, eau, urbanisme, feuille de santé) sont gardées en copie : une copie périmée sert encore, et la nouvelle se relève une fois la page envoyée au visiteur, qui n'attend donc jamais un service lent. `node tests/epreuve-contrat.mjs` dépose un module et un thème d'exemple dans une copie du logiciel et vérifie qu'ils marchent sans toucher au cœur.

## Mode simple, mode avancé, mode sombre

En haut de l'espace mairie, un interrupteur passe du mode clair au **mode sombre**. Le choix est propre à chaque appareil et ne touche pas le site public. L'aperçu du site, dans « Apparence », reste tel que les habitants le voient.

Chaque personne choisit, en haut de l'espace mairie. Le mode simple allège le menu (accueil, publications, conseil, salles, messages, modules actifs). Le mode avancé montre aussi les pages, les photos, l'apparence, les réglages et les comptes. Le mode simple ne ferme aucune page : il ne fait que raccourcir le menu.

## Comptes et sécurité

- Deux rôles. Le responsable peut tout faire. Le rédacteur publie les actualités, les événements, les pages et les photos : la liste de ce qu'il peut ouvrir est `POUR_TOUS`, dans `app/comptes.php`.
- Une personne s'invite par un lien valable sept jours. Un mot de passe oublié se refait par un lien valable une heure. Les liens ne servent qu'une fois, et seul leur condensé est en base.
- Sans courriel : déposer `secours.txt` dans `donnees/` avec un mot de 8 caractères au moins, puis ouvrir `/gestion/secours` dans l'heure.
- Les liens des courriels partent toujours vers l'adresse enregistrée par un responsable (réglage `url_site`), jamais vers celle de la visite en cours.
- Changer de mot de passe ou fermer un accès coupe aussitôt les sessions ouvertes. Une session s'arrête après douze heures sans activité.
- Les sessions sont rangées dans `donnees/sessions`, pas dans le dossier commun du serveur. Seuls les comptes de la mairie en ont une : un visiteur n'en ouvre pas, son jeton de formulaire tient dans un biscuit. Un robot peut ainsi demander cent mille pages sans laisser un fichier chez l'hébergeur.
- Un geste lourd redemande le mot de passe s'il n'a pas été donné depuis un quart d'heure (`confirmationExigee()` dans `app/comptes.php`) : toucher aux comptes, à la boîte d'envoi, aux règles de sécurité, télécharger l'archive de tout le site. Une session restée ouverte sur un poste, ou volée, ne suffit pas. La sauvegarde et la restauration le demandent à chaque fois.
- Un nom de fichier lu dans la base ne touche un fichier qu'après `cheminImage()` ou `cheminPdf()`, et une restauration relit ce qu'elle ramène (`assainirRestauration()` dans `app/sauvegarde.php`) : une sauvegarde modifiée à la main ne fait ni lire ni effacer un fichier d'ailleurs, et ne remplace ni la boîte d'envoi ni les règles de sécurité du site en place.
- Un module ou un thème mal écrit ne fait pas tomber le site : voir « Écrire un module » dans `CONTRIBUER.md`.
- Les actions sensibles sont notées dans le journal, visible dans l'onglet « Sécurité ».
- L'installation est refusée tant que `donnees/` est lisible depuis Internet, et l'espace mairie le revérifie à chaque passage d'un responsable. Sur son propre serveur, le plus sûr est de sortir ce dossier de ce qui est publié : voir « Sur votre propre serveur ».
- **Mot de passe fort obligatoire** (`motDePasseRefuse()` dans `app/comptes.php`) : 12 caractères au moins, puis trois sortes de signes parmi minuscules, majuscules, chiffres et autres, ou une phrase de 16 caractères. Sont refusés les mots courants même entourés de chiffres, et ce qui se réduit au nom, au courriel ou à la commune. Une jauge le dit pendant la saisie (`assets/force.js`). Dans « Sécurité », la mairie peut porter la longueur à 14 ou 16.
- Double authentification, proposée à chacun dans « Mon compte » et dans les premiers pas : une application de codes sur le téléphone (Google Authenticator, Microsoft Authenticator, FreeOTP, Aegis : norme TOTP), huit codes de secours, et un autre responsable peut la retirer si le téléphone est perdu. Le QR code est fabriqué par le site lui-même : le secret ne passe par aucun service extérieur. Dans « Sécurité », la mairie voit qui a protégé son compte et peut rendre la double authentification obligatoire, pour les responsables ou pour tous : qui ne l'a pas est conduit à l'activer avant d'aller plus loin. Pour l'exiger, il faut l'avoir soi-même.
- Pour les essais, la variable `KOMUNAE_COURRIELS` désigne un dossier où les courriels sont écrits au lieu d'être envoyés.
- Une première relecture de sécurité, interne, a été faite le 21 décembre 2026. Ses deux failles sérieuses (jeton de formulaire vide accepté, session d'un compte supprimé reprise par le compte suivant) sont corrigées, et chacune a son contrôle dans l'épreuve.
- Deux autres relectures internes ont été faites le 22 décembre 2026, après la refonte en modules et thèmes autonomes : l'une sur le contrat des extensions, les mises à jour et les modules les plus récents, l'autre sur tout ce qui n'avait jamais été relu (courriels, sauvegarde, photos, comptes, rendez-vous, consultations, annuaire). Une faille sérieuse a été trouvée et corrigée : après la restauration d'une sauvegarde modifiée à la main, un responsable pouvait faire lire ou effacer des fichiers hors de son site, y compris ceux d'une autre commune de la même communauté de communes. Les autres points corrigés : une session créée pour chaque visite, des rendez-vous et des réponses aux consultations sans limite par connexion, le mot de passe de la boîte d'envoi dans l'archive « Tout récupérer », un module mal écrit qui pouvait arrêter tout le site. Chacun a son contrôle dans les épreuves.
- Le code de la 0.9.3 a été relu en décembre 2026 par une personne extérieure, Ugur Celik (ucsurf) : version, périmètre et limites sont dans [SECURITY.md](SECURITY.md#relecture-extérieure-du-code). Un point grave (les données lisibles sur un serveur qui ignore le `.htaccess`) et deux faibles (le premier venu pouvait installer le site, les relais étaient crus sans liste) sont traités dans la 0.9.4. Un seul garde un choix différent de celui proposé : sans `KOMUNAE_RELAIS`, le site se comporte comme avant, pour ne pas tourner en rond chez un hébergeur du commerce.
- Limites connues et acceptées : quelqu'un qui dispose de nombreuses adresses peut encore envoyer des demandes de rendez-vous en nombre (trois par jour et par connexion, quarante en attente au plus), que la mairie écarte d'un bouton, mais il ne retient plus aucun créneau ; soixante mauvais mots de passe en un quart d'heure sur un même compte le ferment à tous pendant ce quart d'heure, y compris à son titulaire, qui garde le lien « mot de passe oublié » ; le mot de passe de la boîte d'envoi est en clair dans la base, donc dans les sauvegardes complètes.

## Mises à jour

Le site lit une fois par jour l'annonce de la dernière version, vérifie sa signature, télécharge l'archive, vérifie son empreinte et la liste de ses fichiers, garde l'ancienne version dans `donnees/avant-maj-X.Y.Z/`, puis remplace ses propres fichiers. Les données ne sont jamais touchées. La mairie peut préférer installer elle-même, dans les Réglages.

L'annonce est lue à l'adresse `MAJ_ADRESSE` et vérifiée avec la clé publique `MAJ_CLE`, toutes deux dans `app/maj.php`. La demande ne porte que le numéro de version du site. Sur le serveur d'essai de PHP (`php -S`), rien n'est cherché : une mise à jour écraserait le travail en cours.

À chaque version :

1. Changer `VERSION` dans `app/noyau.php`. Un site ne prend que ce qui porte un numéro plus grand que le sien.
2. `php tests/publier.php version chemin/komunae-prive.pem sortie https://adresse/de/base "Ce qui change"`. L'archive, l'installateur et `version.json` se déposent à cette adresse, ensemble. L'équipe les joint à une version publiée de ce dépôt, et komunae.fr vient les y chercher.

Qui publie sa propre variante du logiciel crée sa clé avec `php tests/publier.php cle dossier/sûr`, puis change les deux constantes. La clé privée ne va jamais dans le dépôt. Perdue, plus aucun site installé ne reçoit de mise à jour ; volée, elle ouvre tous les sites installés : c'est le secret le plus important du projet.

## Contrôles

`node tests/epreuve.mjs` installe Béchy dans un dossier temporaire et joue la mairie et l'habitant. `node tests/epreuve-reseau.mjs` joue une communauté de communes, `node tests/epreuve-maj.mjs` les mises à jour signées, sur une copie du logiciel, `node tests/epreuve-vitrine.mjs` la vitrine et ses aperçus, `node tests/epreuve-diffusion.mjs` le plan du site, le partage, l'agenda, la recherche, le compteur et la reprise d'un ancien site, `node tests/epreuve-sauvegarde.mjs` les courriels et la sauvegarde, `node tests/epreuve-modules.mjs` les rendez-vous, les consultations et l'annuaire, `node tests/epreuve-finitions.mjs` les photos, la fiche de la mairie, l'apparence, les thèmes, l'espace mairie, l'historique et les modules les plus récents, `node tests/epreuve-contrat.mjs` le contrat des modules et des thèmes, `node tests/epreuve-installation.mjs` l'installateur, la clé d'installation, les données fermées à Internet et les relais. `npm run epreuves` les joue toutes, l'une après l'autre. Une seule épreuve à la fois : le serveur d'essai de PHP ne traite qu'une demande à la fois. Avec `BASE=http://adresse`, elle juge un serveur déjà lancé et pas encore installé.

## Ce qui manque avant un usage réel

- Essais chez d'autres hébergeurs. L'installation a été faite chez un hébergeur du commerce et sur un serveur nginx, avec la configuration donnée dans « Sur votre propre serveur » ; les épreuves complètes n'ont tourné que sur un poste et dans un conteneur Apache.
- Un audit d'accessibilité par un tiers, et un audit de sécurité complet, avec des essais d'intrusion : la relecture extérieure de décembre 2026 a porté sur le code seulement.
- Une seconde clé, de secours, que les sites accepteraient si la première était perdue.
- La vitrine a été relue par un second regard le 21 décembre 2026, sans faille grave. Deux limites sont connues et acceptées : quelqu'un de décidé peut atteindre la limite de l'heure et fermer la fabrication à tous jusqu'à l'heure suivante, et un aperçu montre sans relecture le blason et la photo que Wikidata donne pour la commune.
- Extensions signées par l'équipe.
- Communauté de communes : sites par sous-domaine, communes hébergées ailleurs, photos dans les pages communes.
- Une sauvegarde qui sort toute seule de l'hébergeur (aujourd'hui, c'est la mairie qui télécharge l'archive).
- Courriels, sauvegarde, thèmes, éditeur, brouillons, installateur en un fichier, rendez-vous, consultations, annuaire, tailles de photos, feuille de style en plus, page « Se soigner », documents, blocs de l'accueil, règles de sécurité, air et eau, démarches, déchets, travaux, cantine, bulletin, urbanisme et les trois thèmes à la disposition différente ont été relus par un second regard le 22 décembre 2026, après la refonte en modules et thèmes autonomes : voir « Comptes et sécurité ». Restent hors de ces relectures internes : l'installateur en un fichier, et ce qui avait été relu la veille sans l'être de nouveau (reprise d'un ancien site, vitrine, salles, conseil, console de la communauté de communes hors du passage vers une commune, modules arrêtés, cimetière, matériel, lettre et signalements).
- « Se soigner » dépend du site de L'atlas des soins : s'il ne répond pas, la page le dit mal. À terme, l'Atlas pourrait publier un petit fichier par commune, que le site afficherait lui-même, sans que le navigateur du visiteur aille ailleurs.
- Accessibilité : le site passe l'audit automatique (axe-core, règles WCAG 2.1 A et AA) sur une centaine de pages et d'écrans, dans les thèmes et les trois ambiances, panneau d'accessibilité ouvert et réglages du visiteur posés compris, et un parcours au clavier. Les pages sont aussi regardées de 320 à 2500 points de large avec le texte au plus grand et les lignes écartées, sans chevauchement. Il n'a pas été essayé avec un lecteur d'écran, ni audité selon le RGAA par un tiers : sa page « Accessibilité » le déclare donc non conforme, et dit ce qui a été vérifié. `npm run accessibilite -- http://adresse` rejoue l'audit.
- Deux personnes qui modifient la même liste au même moment ne s'écrasent plus (`modifierReglage()`), mais cela n'a pas été éprouvé sous charge : le serveur d'essai ne traite qu'une demande à la fois.
