/* Fiche d'une sortie de caisse : « Aperçu » ouvre la feuille au format du carnet dans une fenêtre (sans impression ni journalisation) ;
   sans JavaScript ou sans <dialog>, le bouton reste masqué (pas de bouton inopérant). Fermeture : bouton, touche Échap, clic hors de la feuille. */
(function(){
  document.querySelectorAll('[data-preview]').forEach(function(a){
    var dd=document.getElementById(a.getAttribute('data-preview')); if(dd && typeof dd.showModal==='function') a.hidden=false;   // bouton affiché seulement s'il peut ouvrir l'aperçu
    a.addEventListener('click',function(ev){ var d=document.getElementById(a.getAttribute('data-preview')); if(!d||typeof d.showModal!=='function') return; ev.preventDefault(); d.showModal(); });
  });
  document.querySelectorAll('dialog.cx-dialog').forEach(function(d){
    d.addEventListener('click',function(ev){ if(ev.target===d) d.close(); });
    d.querySelectorAll('[data-dialog-close]').forEach(function(b){ b.addEventListener('click',function(){ d.close(); }); });
  });
})();
