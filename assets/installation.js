// Deux vérifications avant de commencer : le dossier « donnees » ne se lit pas depuis Internet, et les adresses du site aboutissent.
const { temoin, adresse } = document.currentScript.dataset;
const arret = (titre, phrase) => {
  document.querySelector('main').innerHTML = `<h1>${titre}</h1><p>${phrase} L’installation est arrêtée.</p><p>Copiez cette phrase et envoyez-la au support de votre hébergeur : « Mon site a besoin du fichier .htaccess et du module mod_rewrite. Pouvez-vous les activer ? »</p><p>Vérifiez aussi que le fichier .htaccess de l’archive a bien été envoyé : certains logiciels cachent les fichiers dont le nom commence par un point.</p>`;
};
const lire = u => fetch(u, { cache: 'no-store' }).then(async r => r.ok ? await r.text() : null, () => undefined);
Promise.all([lire(temoin), lire(adresse)]).then(([t, a]) => {
  if (t?.trim() === 'komunae') arret('Ce serveur ne protège pas les données', 'Le dossier « donnees » est lisible par tout le monde sur Internet.');
  else if (a === null) arret('Les adresses du site n’aboutissent pas', 'Le serveur ne sait pas ouvrir les pages du site.');
});
