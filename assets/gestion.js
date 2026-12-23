// Le dossier « donnees » doit rester fermé à Internet. On le revérifie à chaque passage d'un responsable.
const temoin = document.currentScript?.dataset.temoin;
if (temoin) fetch(temoin, { cache: 'no-store' }).then(r => r.ok ? r.text() : '').then(t => {
  if (t.trim() !== 'komunae') return;
  const p = document.createElement('p');
  p.className = 'faute'; p.setAttribute('role', 'alert');
  p.textContent = 'Attention : le dossier « donnees » de ce site est lisible depuis Internet. Prévenez tout de suite votre hébergeur : le fichier .htaccess du site n’est plus pris en compte.';
  document.querySelector('main').prepend(p);
}).catch(() => {});

document.documentElement.classList.add('js');
document.querySelector('[data-imprimer]')?.addEventListener('click', () => print());
for (const b of document.querySelectorAll('button.danger')) b.addEventListener('click', e => { if (!confirm(b.textContent + ' ?')) e.preventDefault(); });

// Cadrage d'une photo : on clique sur ce qui doit rester visible.
const cadre = document.querySelector('[data-cadrage]');
if (cadre) {
  const x = document.getElementById('fx'), y = document.getElementById('fy');
  const tracer = () => { cadre.querySelector('.v').setAttribute('d', `M${+x.value} 0V100`); cadre.querySelector('.h').setAttribute('d', `M0 ${+y.value}H100`); };
  cadre.addEventListener('click', e => {
    const r = cadre.getBoundingClientRect();
    x.value = Math.round((e.clientX - r.left) / r.width * 100);
    y.value = Math.round((e.clientY - r.top) / r.height * 100);
    tracer();
  });
  x.addEventListener('input', tracer);
  y.addEventListener('input', tracer);
}

// Apparence : les couleurs changent sous les yeux, rien n'est enregistré avant le bouton.
const f = document.querySelector('[data-apparence]');
if (f) {
  const feuille = document.querySelector('link[href*="couleurs.css"]'), base = feuille.href.split('?')[0];
  let attente;
  const montrer = () => {
    clearTimeout(attente);
    attente = setTimeout(() => { feuille.href = `${base}?c=${f.c1.value.slice(1)}&d=${f.c2.value.slice(1)}&a=${f.ambiance.value}`; }, 120);
  };
  const poser = (c, d) => { f.c1.value = c; f.c2.value = d; montrer(); };
  f.querySelector('.palettes').hidden = false;
  for (const b of f.querySelectorAll('.palettes button')) b.addEventListener('click', () => { f.origine.value = 'choisies'; poser(b.dataset.c, b.dataset.d); });
  for (const c of [f.c1, f.c2]) c.addEventListener('input', () => { f.origine.value = 'choisies'; montrer(); });
  for (const r of f.querySelectorAll('[name=ambiance]')) r.addEventListener('change', montrer);
  f.querySelector('[name=origine][value=blason]').addEventListener('change', e => poser(e.target.dataset.c, e.target.dataset.d));

  // L'aperçu est le vrai site, dans un cadre réduit à la largeur de sa colonne. Il se recharge avec le thème, les couleurs et l'ambiance choisis.
  const cadre = f.querySelector('.apercu-cadre'), vue = cadre?.querySelector('iframe');
  if (vue) {
    const mesurer = () => { const k = cadre.clientWidth / 1280; cadre.style.setProperty('--k', k); vue.style.height = cadre.clientHeight / k + 'px'; };
    new ResizeObserver(mesurer).observe(cadre);
    let tard;
    const rafraichir = () => {
      clearTimeout(tard);
      tard = setTimeout(() => {
        cadre.classList.add('attend');
        vue.src = `${cadre.dataset.apercu}?cadre=1&theme=${f.theme.value}&c=${f.c1.value.slice(1)}&d=${f.c2.value.slice(1)}&a=${f.ambiance.value}`;
      }, 250);
    };
    vue.addEventListener('load', () => cadre.classList.remove('attend'));
    for (const r of f.querySelectorAll('[name=theme], [name=ambiance], [name=origine]')) r.addEventListener('change', rafraichir);
    for (const c of [f.c1, f.c2]) c.addEventListener('change', rafraichir);
    for (const b of f.querySelectorAll('.palettes button')) b.addEventListener('click', rafraichir);
  }
}
// Signature des courriels : l'aperçu suit la frappe. Rien n'est enregistré avant le bouton.
const sig = document.querySelector('[data-signature]');
if (sig) {
  let tard;
  sig.addEventListener('input', () => {
    clearTimeout(tard);
    tard = setTimeout(() => {
      const a = new URLSearchParams({ s_essai: '1' });
      for (const c of sig.querySelectorAll('[name^=s_]:not([type=file])')) if (c.type !== 'checkbox' || c.checked) a.set(c.name, c.value);
      sig.querySelector('iframe').contentWindow.location.replace(`${sig.dataset.signature}?${a}`);
    }, 300);
  });
}
// Apparence : les réglages sont rangés par volets, un seul ouvert à la fois. Le dernier ouvert se rouvre après l'enregistrement.
const volets = [...document.querySelectorAll('.volet')], onglets = [...document.querySelectorAll('.onglets a')];
if (volets.length && onglets.length) {
  for (const v of volets) v.querySelector('.titre-volet')?.classList.add('cache'); // l'onglet dit déjà le nom du volet
  const ouvrir = id => {
    for (const v of volets) v.hidden = v.id !== id;
    for (const a of onglets) a.getAttribute('href') === '#' + id ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current');
    try { sessionStorage.setItem('komunae-volet', id); } catch {}
  };
  for (const a of onglets) a.addEventListener('click', e => { e.preventDefault(); ouvrir(a.getAttribute('href').slice(1)); history.replaceState(null, '', a.getAttribute('href')); });
  let voulu = location.hash.slice(1);
  try { voulu ||= sessionStorage.getItem('komunae-volet'); } catch {}
  ouvrir(volets.some(v => v.id === voulu) ? voulu : volets[0].id);
  addEventListener('hashchange', () => { const id = location.hash.slice(1); if (volets.some(v => v.id === id)) ouvrir(id); }); // un lien de la page mène à un volet
}
// Une touche ou un encart qui mène vers « un autre site » montre le champ de son adresse.
for (const t of document.querySelectorAll('.touche-reglage')) {
  const s = t.querySelector('select');
  if (!s) continue;
  const voir = () => t.classList.toggle('dehors', s.value === 'site');
  s.addEventListener('change', voir);
  voir();
}

// Lecture et reprise de l'ancien site : chaque étape lance la suivante. Sans JavaScript, le bouton fait la même chose.
const suite = document.querySelector('form[data-suite]');
if (suite) setTimeout(() => suite.requestSubmit(suite.querySelector('button')), 500);

// Sur un petit écran, le menu se range sur le côté et s'ouvre avec le bouton. Sans JavaScript, il reste simplement en haut de la page.
document.documentElement.classList.add('js');
const boutonMenu = document.querySelector('.bouton-menu-g'), menuG = document.getElementById('menu-g');
if (boutonMenu && menuG) {
  const etroit = matchMedia('(max-width: 62rem)');
  const regler = () => { boutonMenu.hidden = !etroit.matches; if (!etroit.matches) { menuG.classList.remove('ouvert'); boutonMenu.setAttribute('aria-expanded', 'false'); } };
  etroit.addEventListener('change', regler);
  regler();
  boutonMenu.addEventListener('click', () => boutonMenu.setAttribute('aria-expanded', menuG.classList.toggle('ouvert')));
  addEventListener('keydown', e => { if (e.key === 'Escape' && menuG.classList.contains('ouvert')) boutonMenu.click(); });
  document.addEventListener('click', e => { if (menuG.classList.contains('ouvert') && !menuG.contains(e.target) && e.target !== boutonMenu) boutonMenu.click(); });
}

// Le menu se replie sur le côté et ne garde que ses dessins : l'écran gagne en largeur. Le choix est gardé sur cet appareil.
const replier = document.querySelector('.replier-g');
if (replier) {
  const racine = document.documentElement, large = matchMedia('(min-width: 62.01rem)');
  const poser = () => {
    const plie = racine.classList.contains('menu-replie');
    replier.setAttribute('aria-expanded', String(!plie));
    replier.querySelector('span').textContent = plie ? 'Agrandir le menu' : 'Réduire le menu';
    replier.title = plie ? 'Agrandir le menu' : '';
    for (const a of document.querySelectorAll('.cote-g nav a')) a.title = plie && large.matches ? a.querySelector('span').textContent : ''; // replié, le nom s'affiche au survol
  };
  replier.hidden = false;
  replier.addEventListener('click', () => {
    const plie = racine.classList.toggle('menu-replie');
    try { localStorage.setItem('komunae-menu', plie ? 'replie' : 'ouvert'); } catch {}
    poser();
  });
  large.addEventListener('change', poser);
  poser();
}

// Le mode sombre de l'espace mairie : un choix par appareil, rien ne part au serveur.
const nuit = document.querySelector('.nuit-g');
if (nuit) {
  const racine = document.documentElement;
  const dire = () => nuit.setAttribute('aria-checked', String(racine.classList.contains('g-sombre')));
  nuit.hidden = false;
  dire();
  nuit.addEventListener('click', () => {
    const oui = racine.classList.toggle('g-sombre');
    try { if (oui) localStorage.setItem('komunae-sombre', '1'); else localStorage.removeItem('komunae-sombre'); } catch {}
    dire();
  });
}
