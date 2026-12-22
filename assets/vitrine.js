// Pendant qu'un aperçu se fabrique, le visiteur voit ce qui se passe. Sans JavaScript, la page attend simplement.
const attente = document.querySelector('.v-attente');
if (attente) {
  document.addEventListener('submit', e => {
    const b = e.target.querySelector('button[data-nom]');
    if (!b) return;
    attente.querySelector('.v-nom').textContent = b.dataset.nom;
    attente.hidden = false;
  });
  addEventListener('pageshow', () => { attente.hidden = true; });      // retour en arrière : l'écran d'attente ne doit pas rester
}
