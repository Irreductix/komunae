// Le menu se replie sur téléphone. Sans JavaScript, il reste simplement ouvert.
document.documentElement.classList.add('js');
const b = document.querySelector('.bouton-menu'), m = document.getElementById('menu'), petit = matchMedia('(max-width: 56rem)');
if (b) {
  const ajuster = () => { b.hidden = !petit.matches; };
  petit.addEventListener('change', ajuster);
  ajuster();
  b.addEventListener('click', () => b.setAttribute('aria-expanded', m.classList.toggle('ouvert')));
}

// Le visiteur a réduit les animations, sur son appareil ou avec le bouton d'accessibilité.
const calme = matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('c-calme');

// La hauteur de l'en-tête au repos (variable --h-tete), pour les thèmes qui le posent sur la photo de l'accueil.
const enTete = document.querySelector('.tete');
if (enTete && 'ResizeObserver' in window) {
  new ResizeObserver(() => { if (!enTete.classList.contains('reduite')) document.documentElement.style.setProperty('--h-tete', enTete.offsetHeight + 'px'); }).observe(enTete);
}

// L'en-tête qui reste visible (réglage de la mairie, dans Apparence) se fait plus petit dès qu'on a quitté le haut de la page.
const tete = document.querySelector('.e-suit:not(.est-apercu) .tete');
if (tete) {
  const repere = document.createElement('span');          // garde la place d'origine de l'en-tête, qui lui ne bouge plus
  repere.className = 'repere-tete';
  tete.before(repere);
  let attendu = false;
  const voir = () => {
    attendu = false;
    if (getComputedStyle(tete).position !== 'sticky') { tete.classList.remove('reduite'); return; } // un thème, ou un écran bas, le tient autrement
    const parcouru = -repere.getBoundingClientRect().top;
    if (parcouru > 150) tete.classList.add('reduite'); else if (parcouru < 24) tete.classList.remove('reduite');
  };
  const demander = () => { if (!attendu) { attendu = true; requestAnimationFrame(voir); } };
  addEventListener('scroll', demander, { passive: true });
  addEventListener('resize', demander);
  voir();
}

// Le bouton d'accessibilité : le visiteur règle l'affichage à sa vue. Ses choix restent sur son appareil, rien ne part au serveur.
const confort = document.querySelector('[data-confort]');
if (confort) {
  const racine = document.documentElement, bouton = confort.querySelector('.confort-bouton'), panneau = confort.querySelector('.confort-panneau'), dit = confort.querySelector('[data-confort-dit]');
  const OPTIONS = [...panneau.querySelectorAll('[data-option]')].map(x => x.dataset.option);
  let etat = { t: 0, o: [] };
  try {
    const garde = JSON.parse(localStorage.getItem('komunae-confort') || 'null');
    if (garde) etat = { t: [1, 2, 3].includes(garde.t) ? garde.t : 0, o: OPTIONS.filter(x => Array.isArray(garde.o) && garde.o.includes(x)) };
  } catch (e) {}
  const appliquer = () => {
    for (const n of [1, 2, 3]) racine.classList.toggle('c-t' + n, etat.t === n);
    for (const x of OPTIONS) racine.classList.toggle('c-' + x, etat.o.includes(x));
    for (const b of panneau.querySelectorAll('[data-taille]')) b.setAttribute('aria-pressed', +b.dataset.taille === etat.t);
    for (const b of panneau.querySelectorAll('[data-option]')) b.setAttribute('aria-pressed', etat.o.includes(b.dataset.option));
    try { if (etat.t || etat.o.length) localStorage.setItem('komunae-confort', JSON.stringify(etat)); else localStorage.removeItem('komunae-confort'); } catch (e) {}
  };
  const ouvrir = oui => {
    panneau.hidden = !oui;
    bouton.setAttribute('aria-expanded', oui);
    if (oui) panneau.querySelector('h2').focus();
  };
  const fermer = () => { ouvrir(false); bouton.focus(); };
  confort.hidden = false;
  document.querySelector('[data-confort-lien]')?.removeAttribute('hidden');
  appliquer();
  bouton.addEventListener('click', () => ouvrir(panneau.hidden));
  panneau.addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    if ('fermer' in b.dataset) { fermer(); return; }
    if ('taille' in b.dataset) { etat.t = +b.dataset.taille; dit.textContent = 'Taille du texte : ' + b.textContent.slice(1).toLowerCase(); }
    else if ('option' in b.dataset) {
      const oui = !etat.o.includes(b.dataset.option);
      etat.o = oui ? [...etat.o, b.dataset.option] : etat.o.filter(x => x !== b.dataset.option);
      dit.textContent = b.textContent + (oui ? ' : oui' : ' : non');
    } else if ('remise' in b.dataset) { etat = { t: 0, o: [] }; dit.textContent = 'Affichage remis comme avant'; }
    appliquer();
  });
  addEventListener('keydown', e => { if (e.key === 'Escape' && !panneau.hidden) fermer(); });
  addEventListener('click', e => { if (!panneau.hidden && !confort.contains(e.target)) ouvrir(false); });
}

// Survoler une commune voisine tire un trait jusqu'à elle et donne sa distance.
const releve = document.querySelector('.releve');
if (releve) {
  const carte = document.querySelector('.territoire'), svg = carte.querySelector('svg'), voisines = carte.querySelector('.voisines'), trait = carte.querySelector('.liaison');
  const SIGNES = '0123456789°/+-';
  let minuteur;
  const ecrire = texte => {                                 // les signes se calent un à un, comme un relevé
    clearInterval(minuteur);
    if (calme) { releve.textContent = texte; return; }
    let n = 0;
    minuteur = setInterval(() => {
      n += 2;
      releve.textContent = texte.slice(0, n) + [...texte.slice(n)].map(c => c === ' ' ? c : SIGNES[Math.random() * SIGNES.length | 0]).join('');
      if (n >= texte.length) clearInterval(minuteur);
    }, 26);
  };
  voisines.addEventListener('pointerover', e => {
    if (!e.target.dataset.dit) return;
    ecrire(e.target.dataset.dit);
    trait.setAttribute('d', `M${svg.dataset.centre}L${e.target.dataset.centre}`);
    trait.classList.toggle('active', !calme);
  });
  voisines.addEventListener('pointerleave', () => { ecrire(releve.dataset.repos); trait.setAttribute('d', ''); trait.classList.remove('active'); });

  // Le bloc et la carte glissent en sens contraire sous la souris : le relief se voit.
  if (!calme && matchMedia('(pointer: fine)').matches) {
    const une = document.querySelector('.une');
    une.addEventListener('pointermove', e => {
      const r = une.getBoundingClientRect();
      carte.style.setProperty('--px', ((e.clientX - r.left) / r.width * 2 - 1).toFixed(3));
      carte.style.setProperty('--py', ((e.clientY - r.top) / r.height * 2 - 1).toFixed(3));
    });
    une.addEventListener('pointerleave', () => { carte.style.setProperty('--px', 0); carte.style.setProperty('--py', 0); });
  }
}

// Ce qui est plus bas que l'écran se met en place quand on y arrive.
if (!calme && 'IntersectionObserver' in window) {
  const compter = c => {
    const fin = c.textContent, n = +fin.replace(/\D/g, ''), t0 = performance.now();
    const pas = t => {
      const p = Math.min(1, (t - t0) / 900);
      c.textContent = p < 1 ? Math.round(n * (1 - (1 - p) ** 3)).toLocaleString('fr-FR') : fin;
      if (p < 1) requestAnimationFrame(pas);
    };
    requestAnimationFrame(pas);
  };
  const vigie = new IntersectionObserver(l => {
    for (const { isIntersecting, target } of l) if (isIntersecting) {
      vigie.unobserve(target);
      target.classList.remove('attente');
      target.querySelectorAll('.compte').forEach(compter);
    }
  }, { rootMargin: '0px 0px -8% 0px' });
  for (const x of document.querySelectorAll('.tetiere, .village, .fiches li, .vue, .semaine ol, .agenda')) if (x.getBoundingClientRect().top > innerHeight * .92) { x.classList.add('attente'); vigie.observe(x); }
}

// D'une vignette à sa page, la photo garde sa place à l'écran et grandit.
addEventListener('click', e => {
  const v = e.target.closest?.('a')?.closest('li, article')?.querySelector('.vue');
  if (!v || document.querySelector('.avec-image')) return;
  document.querySelectorAll('.part').forEach(x => x.classList.remove('part'));
  v.classList.add('part');
});

// « Se soigner » : la feuille de L'atlas des soins, servie par le site dans un cadre isolé, annonce sa hauteur.
// Le cadre s'y ajuste : ni vide en dessous, ni ascenseur dedans. Seul le cadre lui-même est écouté.
addEventListener('message', e => {
  if (!e.data || e.data.atlas !== 'hauteur') return;
  const h = Math.round(+e.data.hauteur);
  if (!(h >= 120 && h <= 20000)) return;
  for (const cadre of document.querySelectorAll('iframe.module-atlas')) {
    if (cadre.contentWindow === e.source) { cadre.style.height = h + 'px'; cadre.classList.add('ajuste'); }
  }
});
for (const bouton of document.querySelectorAll('[data-imprimer-atlas]')) {
  const cadre = bouton.closest('p').previousElementSibling;
  if (!cadre?.matches('iframe.module-atlas')) continue;
  bouton.hidden = false;
  bouton.addEventListener('click', () => cadre.contentWindow.postMessage('imprimer', '*'));
}
