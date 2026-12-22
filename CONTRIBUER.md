# Écrire dans le code de KOMUNÆ

Ce document s'adresse à qui veut ajouter un module, dessiner un thème, corriger ou relire le logiciel. Pour l'installer ou l'essayer, voir [LISEZMOI.md](LISEZMOI.md).

Le plus souvent, vous n'aurez pas à toucher au cœur : un module ou un thème est un dossier que l'on dépose.

## L'esprit

- **Une mairie de 300 habitants doit pouvoir s'en servir seule.** Pas de serveur à administrer, pas de base à créer : PHP et un dossier où écrire.
- **Aucune dépendance.** Le site n'a besoin que de PHP 8.3 et de ses extensions courantes. Node ne sert qu'à ceux qui écrivent le code : mise en forme et épreuves.
- **Tout en français**, noms de fonctions compris. Un secrétaire de mairie qui ouvre un fichier doit pouvoir deviner ce qu'il fait.
- **Le visiteur ne va nulle part ailleurs.** Pas de traceur, pas de police ni de script chargés sur un autre site. Quand une page a besoin de données extérieures, c'est le serveur qui va les chercher et qui les garde : voir `copieDistante()`, plus bas. Une seule exception, que la mairie choisit et que sa page annonce : le module PanneauPocket, qui affiche le widget de ce service.
- **Le cœur ne connaît aucun module ni aucun thème par son nom.** Une épreuve le vérifie. Si votre module a besoin que le cœur change, c'est le contrat qu'il faut étendre, pas le cœur qu'il faut percer.

## L'organisation

| Dossier | Ce qu'il contient |
| --- | --- |
| `index.php` | Vérifie le serveur, puis passe la main à `app/entree.php` |
| `app/` | Le cœur : aiguillage, pages de la mairie, espace mairie, comptes, sauvegarde, mises à jour |
| `assets/` | Les feuilles de style, scripts et polices du cœur |
| `modules/<clé>/` | Un module par dossier. `module.php` le déclare ; `style.css` et `gestion.css` l'habillent |
| `themes/<clé>/` | Un thème par dossier. `theme.php` le déclare ; `style.css` porte ses règles ; `vignette.css` son aperçu |
| `exemples/` | Un module et un thème d'exemple, commentés ligne à ligne, à copier pour commencer |
| `tests/` | Les épreuves, et ce qui fabrique l'archive |
| `donnees/` | Ce que la mairie a saisi. Jamais dans le dépôt |

Pour lire le cœur dans l'ordre :

1. `app/entree.php` lit l'adresse demandée et choisit : une photo, une feuille de style, la vitrine, la communauté de communes, l'espace mairie (`gestion()`), ou le site public (`site()`).
2. `app/noyau.php` charge ce dont tout le monde a besoin : `base.php`, `texte.php`, `dates.php`, `securite.php`, `courriels.php`, `images.php`, `couleurs.php`, `themes.php`.
3. `app/modules.php` lit les déclarations des modules. `app/themes.php` celles des thèmes.
4. Une page publique se termine toujours par `page($titre, $corps)` (`app/vue.php`). Une page de l'espace mairie par `g($titre, $corps, $actif)` (`app/gestion.php`).

Le tableau complet des fichiers du cœur est dans LISEZMOI.md, à « Organisation ». Chaque fichier commence par quelques lignes qui disent ce qu'il contient.

## Écrire un module

Un module est un service que la mairie allume ou non : la collecte des déchets, les menus de la cantine, les objets trouvés.

1. Copiez `exemples/modules/objets-trouves/` dans `modules/`, et donnez au dossier le nom de votre module : minuscules, chiffres et tirets. Ce nom est sa clé. Il ne peut pas être celui d'un écran de l'espace mairie (`documents`, `comptes`, `pages`… la liste est dans `ECRANS_DU_COEUR`).
2. Dans `module.php`, renommez les fonctions et la table, pour qu'elles ne portent le nom d'aucune autre.
3. Changez ce qu'il fait. Le fichier d'exemple commente chaque geste.
4. Ouvrez l'espace mairie, onglet Modules : votre module y est, éteint. Allumez-le.

Si le module est mal écrit, le site l'écarte et continue de tourner. La page Modules dit pourquoi, et le journal du serveur aussi. Trois filets le garantissent :

- **Une déclaration fausse, ou une erreur à la lecture du fichier** : le module est écarté, rien d'autre ne bouge.
- **Une erreur que PHP ne laisse pas rattraper**, comme deux modules qui donnent le même nom à une fonction : la demande en cours échoue une fois, la page se recharge seule, et le module reste écarté tant que son dossier n'a pas changé. Corrigez le fichier : il est réessayé tout seul.
- **Une erreur pendant qu'il travaille** (son bloc d'accueil, un emplacement, sa page, son écran) : elle va au journal du serveur, et la page s'affiche sans lui.

Sur votre poste, les erreurs s'affichent dans la fenêtre où tourne `php -S`.

`module.php` définit des fonctions, puis se termine par sa déclaration : `return [ … ];`. Il ne fait rien d'autre. Voici tout ce qu'une déclaration peut dire. Seuls `nom` et `resume` sont obligatoires.

| Clé | Ce qu'elle donne |
| --- | --- |
| `nom` | Le nom du module, tel que la mairie le lit |
| `resume` | Une ou deux phrases pour la page Modules |
| `pictogramme` | Son dessin, dans une grille de 24 points, écrit comme ceux de `app/icones.php` |
| `pages` | Ses pages publiques : `'adresse' => ['Nom du lien', fonction]`. Un nom de lien `null` : la page existe, sans lien dans le pied de page |
| `gestion` | Son écran dans l'espace mairie, à l'adresse `gestion/<clé>` : `fonction(?int $id, string $suite, bool $post)` |
| `blocs` | Ses blocs pour l'accueil : `'clé' => ['Nom dans Apparence', fonction]`. La fonction rend du HTML, ou une chaîne vide |
| `recherche` | `fonction(callable $va, string $q)` : ce qu'il propose à la recherche du site, en lignes `[adresse, titre, résumé, étiquette]` |
| `attente` | `fonction()` : combien de choses attendent un geste de la mairie. Sert à la pastille du menu |
| `a_faire` | `fonction()` : des lignes `[adresse, texte, précision]` pour le bureau de l'espace mairie |
| `chaque_jour` | `fonction()` : son ménage quotidien. Rend le nombre de choses effacées |
| `base` | Ses tables : `[1 => 'CREATE TABLE …', 2 => 'ALTER TABLE …']`. Chaque étape est jouée une seule fois, quand la mairie allume le module |
| `emplacements` | Ce qu'il ajoute à une page du cœur : `'nom' => fonction`. Voir la liste plus bas |
| `marqueurs` | Un mot que la mairie écrit entre crochets dans un texte, seul sur sa ligne : `'se-soigner' => fonction` |
| `editeur` | Des boutons en plus dans l'éditeur de texte : `[['Nom', "texte inséré"]]` |
| `documents` | `fonction()` : les PDF dont il se sert, `nom du fichier => où`. L'onglet Documents ne propose pas de les supprimer |
| `d_office` | `true` : allumé sur un site neuf. Seulement pour un module qui ne demande rien à saisir |
| `contrat` | La version du contrat qu'il attend. Aujourd'hui : 1 |

**Une page publique** reçoit ce qui suit son adresse et dit si un formulaire est envoyé : `fonction(array $suite, bool $post)`. Elle affiche la page avec `page()`, ou ne fait rien si l'adresse n'est pas pour elle : le cœur répond alors « page introuvable ». Deux raccourcis couvrent presque tous les cas : `pageSeule('maFonction')` pour une page qui se lit, `pageFormulaire('maFonction')` pour une page avec un formulaire.

**Les emplacements** sont des endroits des pages du cœur où un module peut ajouter quelque chose :

| Nom | Où |
| --- | --- |
| `haut` | Au-dessus de l'en-tête de chaque page |
| `accueil` | Sur l'accueil, sous les touches |
| `souci` | Dans l'encart « Une question, un souci dans la rue ? » de l'accueil |
| `conseil` | Sur la page du conseil municipal |
| `mentions` | Dans les mentions légales : dire d'où viennent ses données |

**Ses feuilles de style.** `style.css` s'ajoute à la feuille du site quand le module est allumé, `gestion.css` à celle de l'espace mairie. Servez-vous des variables de la palette (`--commune`, `--voile`, `--gris`, `--trait`…) : le module suit ainsi les couleurs de la commune et son thème. Le cœur fournit des briques toutes faites : `.ligne-accueil` pour une ligne d'information sur l'accueil, `.fiches-d` pour une grille de fiches, `.btn`, `.note`, `.date`, `.chapo`, `table.horaires`. Dans l'espace mairie : `table.liste`, `.choix`, `.pastille-etat`, `.deux-colonnes`, et une carte par `<h2>`.

**Ses autres fichiers.** Un script, une image ou une police posés dans son dossier se donnent avec `fichierModule('<clé>', 'fichier.js')`. Le code PHP d'un module ne se lit jamais depuis un navigateur.

**Ce que le cœur lui offre :**

| Fonction | Ce qu'elle fait |
| --- | --- |
| `reglage()`, `regler()` | Lire et écrire un réglage, sans table |
| `modifierReglage($cle, $f)` | Modifier un réglage d'un seul geste, base verrouillée : deux enregistrements simultanés ne s'écrasent pas |
| `lignes()`, `ligne()`, `valeur()`, `faire()` | Les requêtes SQL, valeurs à part |
| `champ()`, `champJeton()`, `fautes()`, `dire()`, `aller()` | Les formulaires : lire un champ, protéger, montrer les fautes, dire que c'est fait, rediriger |
| `h()`, `texte()`, `extrait()`, `chemin()` | Écrire dans une page sans danger, mettre en forme un texte de la mairie, écrire une adresse du site |
| `dateFr()`, `aujourdhui()`, `plus()`, `ferie()` | Les dates, en français |
| `copieDistante($cle, $duree, $relever)` | Garder une copie de données publiques. Une copie périmée sert encore, et la nouvelle se relève après la réponse au visiteur. Nommez la clé `<module>_copie` : une copie ne revient pas d'une sauvegarde, elle se relève de nouveau |
| `releveDistant($url)` | Demander une adresse et lire sa réponse en JSON. En https seulement, vers un serveur d'Internet, un mégaoctet au plus |
| `cheminImage($nom)`, `cheminPdf($nom)` | Le chemin d'une image ou d'un PDF du site, ou `null` si ce nom n'en est pas un |
| `courrielValide($adresse)` | Dire si une adresse de courriel peut être enregistrée ou servir à un envoi |
| `documentDepose()`, `documentRetire()`, `poidsDocument()` | Ranger un PDF parmi les documents du site |
| `montrerBloc($cle, $montrer)` | Cocher ou décocher son bloc d'accueil |
| `effacerVieux($sql, $jours)` | Effacer ce qui a fait son temps |

**Trois règles propres aux modules :**

- Un réglage se relit toujours avec méfiance : il peut venir d'une sauvegarde restaurée. Couleur, nature ou adresse inconnue reviennent à une valeur sûre. Voyez `avisTravaux()` dans `modules/travaux/module.php`.
- Un module ne modifie ni un fichier du cœur, ni le dossier d'un autre module. Il peut demander si un autre est allumé : `moduleActif('rendezvous')`.
- Une donnée personnelle a une durée : dites-la à l'habitant, et tenez-la dans `chaque_jour`.

Pour un module qui relève des données ailleurs, lisez `modules/air/module.php`. Pour un module que la mairie remplit elle-même, `modules/travaux/module.php`.

## Écrire un thème

Un thème change le caractère du site, ou sa disposition. Les textes, les photos et les couleurs de la commune ne changent pas.

1. Copiez `exemples/themes/kraft/` dans `themes/`, et donnez au dossier le nom de votre thème.
2. Dans `style.css`, remplacez `.t-kraft` par `.t-<votre clé>` : c'est la classe que le site pose sur la page.
3. Ouvrez l'espace mairie, onglet Apparence : votre thème y est. « Voir le site ainsi » l'essaie sans rien enregistrer, comme `?theme=<clé>` à la fin d'une adresse.

Un thème tient en trois fichiers :

| Fichier | Ce qu'il contient |
| --- | --- |
| `theme.php` | Sa déclaration, et ses fonctions s'il en a |
| `style.css` | Ses règles. Elles s'ajoutent à celles du cœur : n'écrivez que ce qui change |
| `vignette.css` | Son aperçu dans la page Apparence : trois formes dans un cadre, sous la classe `.v-<clé>` |

Le plus simple est de redéfinir les variables de la palette (`--sol`, `--sur-sol`, `--eclat`, `--voile`, `--cran`…), puis de retoucher quelques formes. Lisez `themes/ardoise/style.css` : quarante règles suffisent.

**Une police à vous.** Posez le fichier `.woff2` et sa licence (libre) dans le dossier du thème, et déclarez-la en tête de `style.css` : `@font-face { …; src: url(extension/theme-<clé>/mapolice.woff2) … }`. Seuls les sites qui choisissent ce thème la téléchargent. `themes/sylve/` en donne l'exemple.

Ce qu'une déclaration de thème peut dire. Seuls `nom` et `resume` sont obligatoires.

| Clé | Ce qu'elle donne |
| --- | --- |
| `nom`, `resume` | Ce que la mairie lit dans la page Apparence |
| `haut` | `fonction(array $touches, array $voir)` : le haut de l'accueil, à la place de celui d'origine |
| `inclut` | Ce que ce haut de page montre déjà, pour que l'accueil ne le répète pas : `'touches'`, `'journal'` |
| `entete` | `fonction()` : ce que le thème ajoute à l'en-tête de chaque page |
| `photo_en_fond` | `true` : la photo d'accueil en fond du haut de page d'origine |
| `ambiance` | `false` : le thème a son propre fond, l'ambiance choisie par la mairie ne s'y applique pas |
| `rang` | Sa place dans la page Apparence |

Pour écrire un haut d'accueil, `app/public-unes.php` fournit le nom à la bonne taille (`tailleDuNom()` ; un nom en très grand se borne à sa case avec `--mot`, la largeur de son plus long mot : voir `themes/metropole/style.css`), le guichet de la mairie (`guichetAccueil()`), les touches (`touchesEnLigne()`), le pictogramme d'une page (`pictoDeLaPage()`), et `app/public.php` les actualités et l'agenda (`journalAccueil()`). La classe `.entree` habille ce bloc. Trois aides écrivent le plus courant : les services en tuiles à pictogramme (`tuilesServices()`), des liens en pastilles (`pastillesLiens()`), la recherche du site (`rechercheTheme()`). Un nom écrit en grand passe mieux sur deux lignes, le début en maigre et la fin en gras : `enDeuxLignes()` le coupe au bon endroit, et `tuilesServices()` le fait pour vous avec son quatrième argument. Lisez `themes/portail/theme.php`, `themes/affiche/theme.php` et, pour un haut de page court qui s'en sert, `themes/arche/theme.php`. Ce que le thème ajoute à l'en-tête (`entete`) sert aussi hors du site public : n'y appelez que `chemin()` et `h()`.

La fonction `entete` est appelée sur toutes les pages, y compris hors du site d'une commune : n'y utilisez que les fonctions du noyau et de `app/vue.php`.

**L'en-tête qui reste visible.** Quand la mairie le demande, l'en-tête colle en haut de la page et reçoit la classe `reduite` dès qu'on a quitté le haut. Le cœur le réduit déjà (marges, blason, fond légèrement transparent). Réglez sous `html.js body.t-<clé>.e-suit .tete.reduite` ce que votre en-tête a de particulier : une ligne de plus à cacher, un nom en très grand à ramener. Si votre en-tête est transparent sur la photo de l'accueil, donnez-lui `--sol-colle`, le fond qu'il prendra une fois réduit, et servez-vous de `--h-tete`, sa hauteur au repos, mesurée par le site : `margin-top: calc(-1 * var(--h-tete, 4.1rem))`. Lisez `themes/rivage/style.css` et `themes/fronton/style.css`.

**Les réglages du visiteur.** Le bouton d'accessibilité pose des classes sur la page : `c-t1` à `c-t3` (texte agrandi jusqu'à une fois et demie), `c-contraste`, `c-aere`, `c-liens`, `c-calme`. Un thème écrit en `rem` et avec les variables de la palette n'a rien à faire. Regardez quand même le vôtre avec le texte au plus grand : c'est là qu'une grille trop serrée se voit.

Avant de rendre un thème : regardez-le à 320, 390, 1440 et 2500 points de large, dans les trois ambiances, sur l'accueil et sur une page intérieure, puis avec l'en-tête qui reste visible et avec le texte au plus grand. Puis passez l'audit d'accessibilité, plus bas.

## Les règles qui protègent les habitants

Elles ne se discutent pas : une épreuve vérifie la plupart d'entre elles. Elles valent pour le cœur comme pour un module.

- **Tout ce qui s'affiche passe par `h()`**, sauf ce qui sort de `texte()`, qui échappe déjà. Aucune balise tapée par un habitant ou par la mairie n'arrive telle quelle dans une page.
- **Toute requête SQL reçoit ses valeurs à part** : `lignes('… WHERE id=?', [$id])`, jamais de valeur collée dans le texte de la requête.
- **Tout formulaire porte `champJeton()`**, et tout ce qui modifie quelque chose est en POST. L'espace mairie vérifie le jeton d'office, écrans des modules compris ; côté public, `controleFormulaire()` le fait, avec le piège à robots et la limite d'essais.
- **Un visiteur n'a pas de session.** Seuls les comptes de la mairie en ont une : un robot peut ainsi demander cent mille pages sans laisser un fichier chez l'hébergeur. Côté public, ne rangez rien dans `$_SESSION` : `champJeton()` et `dire()` savent déjà faire sans.
- **Un nom de fichier lu dans la base passe par `cheminImage()` ou `cheminPdf()`** avant de toucher un fichier : le lire, le peser, l'effacer, le mettre dans une archive. Une sauvegarde peut avoir été modifiée à la main : ce qui en revient n'est pas plus sûr que ce qu'un visiteur envoie.
- **Une expression qui valide se termine par `$/D`** (ou `\z`). Sans le `D`, un saut de ligne final passe.
- **Un courriel se juge avec `courrielValide()`**, qui refuse aussi les guillemets et les sauts de ligne que la norme permet.
- **Dans l'espace mairie, un geste lourd redemande le mot de passe** : `confirmationExigee('gestion/…')` en tête du traitement, comme pour les comptes, la boîte d'envoi et l'archive de tout le site.
- **Un champ se lit avec `champ('nom', longueur)`**, qui le nettoie et le borne.
- **Pas de style ni de script écrits dans la page.** Le serveur les interdit (en-tête `Content-Security-Policy`, dans `entetes()`). Une largeur variable se dessine en SVG, un comportement va dans un fichier de script.
- **Le site ne va lire une adresse choisie par quelqu'un qu'après `hotePublic()`**, qui refuse le réseau interne de l'hébergeur.
- **Ce qui peut être deviné ou répété est limité** : `essaiPermis()` avant, `noterEssai()` après.
- **Une page sans JavaScript reste complète.** Le script améliore, il ne conditionne rien.

## Le mode sombre de l'espace mairie

La feuille `gestion.css` d'un module n'écrit pas de couleur en dur pour ses fonds ni ses textes : `var(--g-carte)` pour un fond de carte, `var(--g-champ)` pour un champ, `var(--encre)` et `var(--gris)` pour les textes, `var(--g-lien, var(--commune))` pour un lien ou un trait à la couleur de la commune. Le mode sombre ne change que ces variables.

## Accessibilité

Un site de mairie doit pouvoir être lu par tous. Les règles que le code tient déjà, et que tout ajout doit tenir :

- Un seul `<h1>` par page, puis des `<h2>` et des `<h3>` dans l'ordre.
- Chaque champ a son `<label>`. Un champ facultatif le dit dans son intitulé ; un champ qui attend un nom, un courriel ou un téléphone porte `autocomplete`.
- Un texte se lit sur son fond : contraste d'au moins 4,5. Les variables de la palette le garantissent quand on les marie comme le cœur le fait (`--sur-sol` sur `--sol`, `--encre` sur `--voile`).
- Tout ce qui se clique s'atteint au clavier, et le focus se voit.
- Une information ne passe jamais par la couleur seule : un mot l'accompagne.
- Une image qui dit quelque chose a un texte de remplacement ; une image de décor a `alt=""`.
- Rien ne bouge sans fin, et tout mouvement s'arrête si le visiteur l'a demandé à son appareil ou avec le bouton d'accessibilité.
- Les tailles s'écrivent en `rem` : le texte suit le réglage du navigateur du visiteur, puis ce qu'il choisit avec le bouton d'accessibilité.
- Aucun style ni script en ligne (la page les refuse), et aucun émoji : un pictogramme se dessine en SVG.

L'audit automatique passe un site en marche au crible des règles WCAG 2.1, niveaux A et AA :

```
npm install
npm run accessibilite -- http://localhost:8090
```

Il lui faut Chrome ; `CHROME` donne son chemin s'il n'est pas à sa place habituelle, `PAGES` la liste des pages à auditer, `AVANT` un script à jouer dans chaque page avant l'audit (ouvrir un panneau, poser un réglage du visiteur). Il ne trouve qu'une partie des défauts : parcourez aussi vos pages au clavier, et agrandissez le texte à 200 %.

## Recettes dans le cœur

**Ajouter un réglage.** `reglage('cle', $defaut)` pour le lire, `regler('cle', $valeur)` pour l'écrire. Aucune table à créer. Pour une liste que plusieurs personnes peuvent modifier : `modifierReglage()`.

**Changer la structure de la base du cœur.** Écrire `versDouze(PDO $bd)` à la suite des autres dans `app/base.php`, l'appeler dans `bd()`, et ne jamais modifier une version déjà publiée : les sites en place la rejouent dans l'ordre. Un module, lui, déclare ses tables dans sa clé `base`.

**Ajouter un onglet à l'espace mairie.** Un fichier `app/gestion-nom.php` dont la fonction se termine par `g('Titre', $html, 'cle-du-menu')`, son nom dans la liste des fichiers chargés en tête de `app/gestion.php`, une ligne dans le `match` de `gestion()`, une entrée dans le menu de `g()`, et son pictogramme dans `ICONES` (`app/icones.php`). S'il ne sert pas tous les jours, l'ajouter à `MENU_AVANCE`. Le contenu est rangé en cartes tout seul : une carte par `<h2>` (`enCartes()`). Un rédacteur n'ouvre que ce qui figure dans `POUR_TOUS` (`app/comptes.php`).

**Ajouter un emplacement.** Son nom dans `EMPLACEMENTS` (`app/modules.php`), et `emplacement('nom')` à l'endroit de la page où les modules pourront écrire. Puis une ligne dans le tableau de ce document.

**Afficher une photo.** `photo($fichier, $legende)` : elle propose d'elle-même plusieurs tailles et le format le plus léger. Dire la place qu'elle occupe (`'pleine'`, `'moitie'`, `'tiers'`) aide le navigateur à choisir.

**Garder l'historique d'un texte.** `garderVersion()` avant de l'enregistrer, `versionsGardees()` sous son formulaire (`app/gestion-versions.php`).

## Mise en forme

Le code PHP est mis en forme par Prettier, pour que personne n'ait à en débattre :

```
npm install
npm run forme
```

`index.php` y échappe exprès : il reste lisible par de très vieilles versions de PHP, car c'est lui qui explique à la mairie que la sienne est trop ancienne.

Une fonction qui dépasse un écran gagne souvent à être coupée en deux. Un commentaire dit pourquoi, pas quoi : le code dit déjà quoi.

## Épreuves

Chaque épreuve installe une commune dans un dossier temporaire, lance le serveur d'essai de PHP, puis joue l'habitant et la mairie. Aucune ne touche au dossier `donnees/`.

```
npm run epreuves
```

Ou une seule : `node tests/epreuve-finitions.mjs`. Jamais deux en même temps, le serveur d'essai ne traite qu'une demande à la fois.

`node tests/epreuve-contrat.mjs` est celle des contributeurs : elle dépose le module et le thème d'exemple dans une copie du logiciel, vérifie qu'ils marchent sans qu'un fichier du cœur ait changé, que des dossiers mal écrits sont écartés sans casser le site, et que le cœur ne nomme aucun module ni aucun thème.

Avant de proposer un changement :

1. `npm run forme`
2. `npm run epreuves`, sans échec
3. un contrôle de plus dans l'épreuve concernée, qui échouait avant le changement et passe après
4. si une page change d'aspect : la regarder sur un téléphone (320 points de large) et sur un grand écran, puis passer l'audit d'accessibilité

## Signaler une faille

Pas dans un ticket public. Chaque site KOMUNÆ donne une adresse dans `/.well-known/security.txt`. Celle de l'équipe du logiciel est la constante `FAILLES` de `app/noyau.php` : elle reste à choisir avant la publication.
