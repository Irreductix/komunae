// Deux vérifications avant de commencer : le dossier « donnees » ne se lit pas depuis Internet, et les adresses du site aboutissent.
// Le serveur vérifie aussi le premier point de son côté. Quand il n'y arrive pas, le champ « garde » lui dit que le navigateur l'a fait.
const { temoin, adresse } = document.currentScript.dataset;
const lire = u => fetch(u, { cache: 'no-store' }).then(async r => r.ok ? await r.text() : null, () => undefined);
Promise.all([temoin ? lire(temoin) : null, lire(adresse)]).then(([t, a]) => {
  if (t?.trim() === 'komunae') return location.replace('?arret=donnees');
  if (a === null) return location.replace('?arret=adresses');
  if (t !== undefined) for (const f of document.querySelectorAll('form[method="post"]')) f.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'garde', value: 'vue' }));
});
