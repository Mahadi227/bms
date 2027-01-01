document.querySelectorAll('[data-print]').forEach(function(b){b.addEventListener('click',function(){window.print();});});
/* Fiches « une page » ([data-one-page]) : la hauteur de la feuille est mesurée à la largeur imprimable A4 (186 mm, marges 12 mm)
   et la réduction nécessaire est passée au CSS d'impression (--fit) ; entre 0,6 et 1, jamais d'agrandissement. */
(function(){
  var els=document.querySelectorAll('[data-one-page]'); if(!els.length) return;
  var avail=273*96/25.4*0.98;   // hauteur imprimable A4 (297 − 2 × 12 mm) en px CSS, petite marge de sécurité
  function fit(){
    document.documentElement.classList.add('fit-measure');
    els.forEach(function(el){ var h=el.getBoundingClientRect().height; el.style.setProperty('--fit',h>0?String(Math.max(0.6,Math.min(1,avail/h)).toFixed(3)):'1'); });
    document.documentElement.classList.remove('fit-measure');
  }
  fit(); if(document.fonts&&document.fonts.ready) document.fonts.ready.then(fit);
  window.addEventListener('beforeprint',fit); window.addEventListener('load',fit);
})();
/* Impression directe ([data-autoprint], lien « Imprimer » d'une fiche) : la boîte d'impression s'ouvre une fois la page chargée. */
(function(){ if(!document.querySelector('[data-autoprint]')) return; window.addEventListener('load',function(){ setTimeout(function(){ window.print(); },250); }); })();
