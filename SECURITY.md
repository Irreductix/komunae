# Signaler une faille

N'ouvrez pas de ticket public. Dans l'onglet « Security » de ce dépôt, choisissez « Report a vulnerability » : seule l'équipe lit le message.

Dites la version (en bas du menu de l'espace mairie), les étapes pour reproduire, et ce qu'une personne malveillante pourrait en faire. N'essayez rien sur le site d'une vraie commune : une installation sur votre poste suffit.

Seule la dernière version reçoit des correctifs.

## Relecture extérieure du code

Relecture de sécurité par [Ugur Celik (ucsurf)](https://uc.surf), décembre 2026.

- **Version relue** : 0.9.3, commit [`c85094f`](https://github.com/Irreductix/komunae/commit/c85094f37094243c125032b95dd9ff9983510c4d).
- **Ce qui a été relu** : tout le code PHP (`app/` et les modules). Appels vers d'autres serveurs, connexion, sessions, jetons de formulaire, requêtes SQLite, affichage, dépôt de fichiers, suivi des demandes des habitants, installateur, sauvegarde et restauration, configuration du serveur.
- **Comment** : une lecture du code sur une copie locale, faite avec l'aide d'agents d'IA.
- **Résultat** : aucun point critique, un point grave qui dépend de la configuration du serveur, aucun point moyen, deux points faibles. Les trois sont traités dans la 0.9.4 : voir le [journal des versions](CHANGELOG.md).
- **Ce que ce n'est pas** : une certification, ni un audit officiel. C'est l'état du code à un moment donné. Les versions suivantes, dont les corrections de la 0.9.4, n'ont pas été relues.
