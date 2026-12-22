-- Base telle que la première version la créait, pour vérifier que la reprise ne perd rien.
CREATE TABLE reglages (cle TEXT PRIMARY KEY, valeur TEXT NOT NULL);
CREATE TABLE comptes (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, courriel TEXT NOT NULL UNIQUE, mdp TEXT NOT NULL);
CREATE TABLE tentatives (ip TEXT NOT NULL, quoi TEXT NOT NULL, quand INTEGER NOT NULL);
CREATE TABLE articles (id INTEGER PRIMARY KEY, type TEXT NOT NULL, titre TEXT NOT NULL, texte TEXT NOT NULL DEFAULT '',
    image TEXT, lieu TEXT, jour TEXT, heure TEXT, fin TEXT, publie INTEGER NOT NULL DEFAULT 1, cree TEXT NOT NULL);
CREATE TABLE pages (id INTEGER PRIMARY KEY, slug TEXT NOT NULL UNIQUE, rubrique TEXT NOT NULL, titre TEXT NOT NULL,
    texte TEXT NOT NULL DEFAULT '', image TEXT, ordre INTEGER NOT NULL DEFAULT 50);
CREATE TABLE elus (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, fonction TEXT NOT NULL DEFAULT 'Conseil municipal', ordre INTEGER NOT NULL DEFAULT 50);
CREATE TABLE seances (id INTEGER PRIMARY KEY, jour TEXT NOT NULL, heure TEXT, note TEXT, reprise INTEGER NOT NULL DEFAULT 0,
    liste_publiee TEXT, pv_arrete TEXT, pv_fichier TEXT, pv_publie TEXT);
CREATE TABLE deliberations (id INTEGER PRIMARY KEY, seance_id INTEGER NOT NULL REFERENCES seances(id) ON DELETE CASCADE,
    numero TEXT NOT NULL, objet TEXT NOT NULL, decision TEXT);
CREATE TABLE actes (id INTEGER PRIMARY KEY, seance_id INTEGER NOT NULL REFERENCES seances(id) ON DELETE CASCADE,
    titre TEXT NOT NULL, fichier TEXT NOT NULL, taille INTEGER NOT NULL, auteur TEXT, publie TEXT);
CREATE TABLE reservations (id INTEGER PRIMARY KEY, jour TEXT NOT NULL, etat TEXT NOT NULL, nom TEXT NOT NULL, courriel TEXT, telephone TEXT,
    tarif TEXT, montant INTEGER NOT NULL DEFAULT 0, vaisselle INTEGER NOT NULL DEFAULT 0, message TEXT, cree TEXT NOT NULL);
CREATE TABLE messages (id INTEGER PRIMARY KEY, nom TEXT NOT NULL, courriel TEXT NOT NULL, texte TEXT NOT NULL, lu INTEGER NOT NULL DEFAULT 0, cree TEXT NOT NULL);
CREATE INDEX i_resa ON reservations(jour, etat);
INSERT INTO reglages VALUES ('installe','true'),('nom','"Essai"'),('acces','[["Louer","salle"]]'),
 ('salle','{"active":true,"nom":"Salle des fêtes","image":null,"texte":"","tarifs":[{"nom":"Habitant","prix":90}],"cautions":[],"vaisselle":0}');
INSERT INTO reservations (jour, etat, nom, cree) VALUES ('2031-05-04','signee','Exemple','2030-01-01');
PRAGMA user_version = 1;
