// Fait appliquer les styles tout de suite : sans cela, le fondu entre deux pages ne se déclenche qu'une fois sur deux.
document.documentElement.offsetWidth;
// Espace mairie : un menu replié le reste d'une page à l'autre, sans sursaut à l'affichage.
try { if (localStorage.getItem('komunae-menu') === 'replie') document.documentElement.classList.add('menu-replie'); } catch (e) {}
// Espace mairie : le mode sombre choisi sur cet appareil, posé avant le premier affichage.
try { if (localStorage.getItem('komunae-sombre') === '1') document.documentElement.classList.add('g-sombre'); } catch (e) {}
// Site public : les réglages d'accessibilité choisis par le visiteur (bouton en bas à droite) s'appliquent avant le premier affichage.
try {
  const c = JSON.parse(localStorage.getItem('komunae-confort') || 'null');
  if (c) document.documentElement.classList.add(...[c.t ? 'c-t' + c.t : '', ...(Array.isArray(c.o) ? c.o : []).map(x => 'c-' + x)].filter(x => /^c-(t[123]|contraste|aere|liens|calme)$/.test(x)));
} catch (e) {}
