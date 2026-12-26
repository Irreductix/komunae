# Journal des versions

Un site installé prend chaque nouvelle version tout seul, dans la journée, sauf si la mairie préfère le faire elle-même.

## 0.9.4

Le code de la 0.9.3 a été relu par [Ugur Celik (ucsurf)](https://uc.surf). Cette version traite les trois points qu'il a relevés. Périmètre et limites de cette relecture : [SECURITY](SECURITY.md#relecture-extérieure-du-code).

- **À lire si vous installez sur votre propre serveur.** nginx ne lit pas le fichier `.htaccess`, et Apache peut avoir reçu l'ordre de l'ignorer : sans autre règle, la base du site se télécharge depuis Internet. La documentation donne la configuration complète, et comment ranger les données hors du dossier publié. Un hébergement web ordinaire, qui lit ce fichier, n'est pas concerné.
- Le serveur vérifie lui-même que les données sont fermées à Internet, et refuse de créer le site si elles ne le sont pas. Jusqu'ici, seul le navigateur le vérifiait.
- L'installateur en un fichier pose une clé d'installation : une fois le logiciel déplié, personne d'autre ne peut créer le site à la place de la mairie. Avec l'archive, la clé est au choix.
- Sur son propre serveur, on peut nommer les relais dont le site croit les en-têtes (`KOMUNAE_RELAIS`).

## 0.9.3

- Les courriels du site sont mis en page et signés par la commune : son blason, ses coordonnées, ses horaires. La signature se règle dans l'onglet « Courriels », avec un aperçu. Une communauté de communes y met son logo.
- Sur un site qui présente le logiciel, la page « La page a expiré » garde l'habillage de ce site.
- Sur un site qui présente le logiciel, changer la boîte d'envoi ou les comptes plus d'un quart d'heure après la connexion menait à « Page introuvable ». Le mot de passe est maintenant redemandé, comme dans une mairie.
- Ce même espace a sa page « Sécurité », que le bouton de la page « Comptes » ne trouvait pas. Les sites des communes n'étaient pas touchés.

## 0.9.2

- Chaque site indique où signaler une faille du logiciel, en privé : `/.well-known/security.txt` mène à l'équipe, en plus de la mairie.

## 0.9.1

- Les corrections s'installent toutes seules. Chaque version est signée par l'équipe, et une version mal signée est refusée.
- Un site installé en 0.9.0 doit prendre celle-ci à la main, une seule fois.

## 0.9.0

- Première version complète : le site, l'espace mairie, dix-huit modules, vingt et un thèmes, les communautés de communes.
