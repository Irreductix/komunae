// Éditeur de texte de l'espace mairie. Le texte reste du texte simple, que le site met en page : les boutons écrivent les signes
// à la place de la personne, et l'aperçu montre le résultat tel qu'il sera en ligne. Sans JavaScript, la zone de texte marche seule.
for (const zone of document.querySelectorAll('textarea[data-editeur]')) {
  const jeton = zone.form.querySelector('[name=jeton]').value;
  const base = document.querySelector('.site-g').getAttribute('href');
  const avecPhotos = zone.hasAttribute('data-photos');
  const cree = (balise, classe, texte) => { const e = document.createElement(balise); if (classe) e.className = classe; if (texte) e.textContent = texte; return e; };

  const bloc = zone.closest('p') || zone.parentElement;
  bloc.classList.add('bloc-editeur');
  const editeur = cree('div', 'editeur'), saisie = cree('div', 'saisie-e'), barre = cree('div', 'outils-e'), volet = cree('div', 'volet-e'), etat = cree('p', 'etat-e');
  const vue = cree('div', 'vue-e'), apercu = cree('div', 'apercu-e');
  barre.setAttribute('role', 'toolbar'); barre.setAttribute('aria-label', 'Mise en forme du texte');
  etat.setAttribute('role', 'status'); volet.hidden = true;
  zone.before(editeur);
  saisie.append(barre, volet, zone, etat);
  vue.append(cree('p', 'titre-e', 'Aperçu'), apercu);
  editeur.append(saisie, vue);

  // Écrire dans la zone
  const change = () => zone.dispatchEvent(new Event('input', { bubbles: true }));
  const entourer = (avant, apres, defaut) => {
    const [d, f] = [zone.selectionStart, zone.selectionEnd], choix = zone.value.slice(d, f) || defaut;
    zone.setRangeText(avant + choix + apres, d, f, 'end');
    zone.setSelectionRange(d + avant.length, d + avant.length + choix.length);
    zone.focus(); change();
  };
  const prefixer = signe => {                                  // sur chaque ligne choisie : met le signe, ou l'enlève s'il y est déjà
    const d = zone.value.lastIndexOf('\n', zone.selectionStart - 1) + 1;
    let f = zone.value.indexOf('\n', zone.selectionEnd); if (f < 0) f = zone.value.length;
    const lignes = zone.value.slice(d, f).split('\n'), deja = lignes.every(l => l.startsWith(signe));
    zone.setRangeText(lignes.map(l => deja ? l.slice(signe.length) : signe + l.replace(/^(## |- )/, '')).join('\n'), d, f, 'select');
    zone.focus(); change();
  };
  const poser = texte => {                                     // un bloc à part : une ligne vide avant, une après
    const [d, f] = [zone.selectionStart, zone.selectionEnd], av = zone.value.slice(0, d), ap = zone.value.slice(f);
    const debut = av === '' || av.endsWith('\n\n') ? '' : (av.endsWith('\n') ? '\n' : '\n\n'), fin = ap === '' || ap.startsWith('\n\n') ? '' : (ap.startsWith('\n') ? '\n' : '\n\n');
    zone.setRangeText(debut + texte + fin, d, f, 'end');
    zone.focus(); change();
  };
  const ajouterPhoto = p => {                                  // deux photos qui se suivent forment une galerie
    const av = zone.value.slice(0, zone.selectionStart), ligne = `![${p.legende || ''}](${p.nom})`;
    if (/!\[[^\]\n]*\]\([a-f0-9]{16}\.(jpg|png)\)\n?$/.test(av)) { zone.setRangeText((av.endsWith('\n') ? '' : '\n') + ligne, zone.selectionStart, zone.selectionEnd, 'end'); zone.focus(); change(); }
    else poser(ligne);
  };

  // Déposer un fichier
  const envoyer = async fichier => {
    const f = new FormData(); f.set('jeton', jeton); f.set('fichier', fichier);
    etat.textContent = `Envoi de ${fichier.name}…`;
    try {
      const r = await fetch(base + '/televerser', { method: 'POST', body: f }), j = await r.json();
      if (!r.ok) { etat.textContent = j.erreur || 'Le fichier a été refusé.'; return; }
      if (j.type === 'document') entourer(`[${j.titre}](document/${j.nom})`, '', ''); else ajouterPhoto(j);
      etat.textContent = j.type === 'document' ? 'Document joint.' : 'Photo ajoutée. Écrivez sa légende entre les crochets.';
    } catch { etat.textContent = 'Le fichier n’est pas arrivé. Il est peut-être trop lourd.'; }
  };
  const choisir = (genres, plusieurs) => { const i = cree('input'); i.type = 'file'; i.accept = genres; i.multiple = plusieurs; i.addEventListener('change', async () => { for (const f of i.files) await envoyer(f); }); i.click(); };

  // Les volets : lien, photos
  const fermer = () => { volet.hidden = true; volet.replaceChildren(); };
  const voletLien = () => {
    const choix = zone.value.slice(zone.selectionStart, zone.selectionEnd);
    const adresse = cree('input'), texte = cree('input'), ok = cree('button', 'petit', 'Insérer le lien'), non = cree('button', 'petit second', 'Annuler');
    adresse.type = 'url'; adresse.placeholder = 'https://'; adresse.setAttribute('aria-label', 'Adresse du lien');
    texte.value = choix; texte.placeholder = 'Texte du lien'; texte.setAttribute('aria-label', 'Texte du lien');
    ok.type = non.type = 'button';
    ok.addEventListener('click', () => {
      let a = adresse.value.trim(); if (!a) { adresse.focus(); return; }
      if (!/^https?:\/\//i.test(a) && !/^(document|actualites|mairie|conseil|salles|vie-pratique|village)\b/.test(a)) a = 'https://' + a;
      const t = texte.value.trim() || a.replace(/^https?:\/\/(www\.)?/, '');
      fermer(); zone.setRangeText(`[${t}](${a})`, zone.selectionStart, zone.selectionEnd, 'end'); zone.focus(); change();
    });
    non.addEventListener('click', () => { fermer(); zone.focus(); });
    volet.replaceChildren(adresse, texte, ok, non); volet.hidden = false; adresse.focus();
  };
  const voletPhotos = async () => {
    const envoi = cree('button', 'petit', 'Envoyer des photos'), non = cree('button', 'petit second', 'Fermer'), grille = cree('div', 'grille-e');
    envoi.type = non.type = 'button';
    envoi.addEventListener('click', () => choisir('image/jpeg,image/png,image/webp', true));
    non.addEventListener('click', () => { fermer(); zone.focus(); });
    volet.replaceChildren(envoi, non, cree('span', 'note', 'ou choisissez une photo déjà en ligne :'), grille); volet.hidden = false;
    try {
      const j = await (await fetch(base + '/televerser')).json();
      for (const p of j.photos) { const b = cree('button'), im = cree('img'); b.type = 'button'; im.src = p.url; im.alt = p.legende || 'Photo sans légende'; im.loading = 'lazy'; b.append(im); b.addEventListener('click', () => ajouterPhoto(p)); grille.append(b); }
      if (!j.photos.length) grille.append(cree('span', 'note', 'Aucune photo pour le moment.'));
    } catch { grille.append(cree('span', 'note', 'La photothèque ne répond pas.')); }
  };

  const boutons = [['Intertitre', () => prefixer('## ')], ['Gras', () => entourer('**', '**', 'texte en gras')], ['Italique', () => entourer('*', '*', 'texte en italique')], ['Liste', () => prefixer('- ')], ['Lien', voletLien]];
  if (avecPhotos) boutons.push(['Photo', voletPhotos], ['Document PDF', () => choisir('application/pdf', false)]);
  for (const [nom, texte] of JSON.parse(zone.dataset.boutons || '[]')) boutons.push([nom, () => entourer(texte, '', '')]);   // les boutons des modules allumés : poser un marqueur à cet endroit
  for (const [nom, geste] of boutons) { const b = cree('button', 'petit second', nom); b.type = 'button'; b.addEventListener('click', geste); barre.append(b); }
  zone.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
    if (e.key === 'b') { e.preventDefault(); entourer('**', '**', 'texte en gras'); }
    if (e.key === 'i') { e.preventDefault(); entourer('*', '*', 'texte en italique'); }
  });
  if (avecPhotos) {
    zone.addEventListener('dragover', e => { if ([...e.dataTransfer.types].includes('Files')) { e.preventDefault(); zone.classList.add('depot'); } });
    zone.addEventListener('dragleave', () => zone.classList.remove('depot'));
    zone.addEventListener('drop', async e => { if (!e.dataTransfer.files.length) return; e.preventDefault(); zone.classList.remove('depot'); for (const f of e.dataTransfer.files) await envoyer(f); });
  }

  // L'aperçu : le serveur met en page, comme il le fera en ligne
  let attente, tour = 0;
  const montrer = async () => {
    const moi = ++tour, f = new FormData(); f.set('jeton', jeton); f.set('texte', zone.value);
    try { const r = await fetch(base + '/rendu', { method: 'POST', body: f }); if (r.ok && moi === tour) apercu.innerHTML = (await r.text()) || '<p class="note">Le texte apparaîtra ici, tel qu’il sera en ligne.</p>'; } catch { /* l'aperçu reviendra à la prochaine frappe */ }
  };
  zone.addEventListener('input', () => { clearTimeout(attente); attente = setTimeout(montrer, 350); });
  montrer();
}
