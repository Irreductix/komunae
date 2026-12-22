// Glissé par KOMUNÆ dans les pages de L'atlas des soins que le site de la commune sert lui-même.
// Ces pages vivent dans un cadre isolé : elles ne voient rien du site. Ce script, lui, fait trois choses :
// il annonce la hauteur de la page pour que le cadre s'y ajuste, il imprime quand le site le demande,
// et il envoie vers le vrai site de l'Atlas les liens qui en sortent.
const vraiAtlas = document.currentScript.dataset.atlas;
History.prototype.replaceState = function () {};          // un cadre isolé n'a pas le droit de changer son adresse : l'Atlas essaierait
if (new URLSearchParams(location.search).has('lecture')) document.documentElement.classList.add('lecture');   // la feuille seule, sans ses réglages

addEventListener('message', e => { if (e.source === parent && e.data === 'imprimer') print(); });

document.addEventListener('click', e => {
  const lien = e.target.closest?.('a[href]');
  if (!lien) return;
  e.preventDefault();
  const u = new URL(lien.href);
  const dedans = u.origin === location.origin && u.pathname.includes('/atlas/');
  open(dedans ? vraiAtlas + u.pathname.split('/atlas/').pop() + u.search + u.hash : u.href, '_blank', 'noopener');
}, true);

addEventListener('DOMContentLoaded', () => {
  let derniere = 0;
  const dire = () => {
    const h = Math.ceil(document.body.getBoundingClientRect().height);
    if (h && h !== derniere) { derniere = h; parent.postMessage({ atlas: 'hauteur', hauteur: h }, '*'); }
  };
  new ResizeObserver(dire).observe(document.body);
  dire();
});
