// La force d'un mot de passe, dite pendant qu'on le tape. Le serveur applique les mêmes règles (motDePasseRefuse) :
// ce script ne décide de rien, il évite seulement de découvrir le refus après avoir cliqué.
for (const champ of document.querySelectorAll('input[autocomplete="new-password"][minlength]:not([name=mdp2])')) {
  const mini = +champ.minLength || 12;
  const jauge = document.createElement('meter'), mot = document.createElement('small');
  jauge.className = 'force'; jauge.min = 0; jauge.max = 4; jauge.low = 2.5; jauge.high = 3.5; jauge.optimum = 4; jauge.value = 0;
  jauge.setAttribute('aria-hidden', 'true');
  mot.className = 'force-mot'; mot.setAttribute('aria-live', 'polite');
  champ.after(jauge, mot);
  const juger = () => {
    const v = champ.value, long = [...v].length;
    const sortes = [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter(r => r.test(v)).length;
    let note = 0, dit = '';
    if (!long) dit = '';
    else if (long < mini) { note = 1; dit = `Trop court : encore ${mini - long} caractère${mini - long > 1 ? 's' : ''}.`; }
    else if (sortes < 3 && long < 16) { note = 2; dit = 'Pas assez fort : ajoutez une majuscule, un chiffre ou un signe, ou allongez-le en une phrase de 16 caractères.'; }
    else if (long >= 20 || (sortes >= 3 && long >= 16)) { note = 4; dit = 'Très bon mot de passe.'; }
    else { note = 3; dit = 'Bon mot de passe.'; }
    jauge.value = note; mot.textContent = dit;
  };
  champ.addEventListener('input', juger);
  juger();
}
