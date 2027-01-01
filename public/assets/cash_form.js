/* Demande de décaissement : coordonnées de paiement affichées et exigées seulement hors espèces (confort ; le serveur les exige aussi). */
(function(){
  var m=document.querySelector('[data-cv-method]'), box=document.querySelector('[data-cv-acct]'); if(!m || !box) return;
  var inp=box.querySelector('input');
  function sync(){ var o=m.options[m.selectedIndex], other=m.value!=='' && !o.hasAttribute('data-cash'); box.hidden=!other; inp.required=other; }
  m.addEventListener('change',sync); sync();
})();
