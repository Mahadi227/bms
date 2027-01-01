/* Page du reçu : « Copier le lien » du partage (affiché seulement avec JavaScript ; sans script, le lien reste sélectionnable) et plafond du remboursement. */
(function(){
  [].forEach.call(document.querySelectorAll('[data-copy]'),function(b){
    var src=b.parentNode.querySelector('[data-copy-src]'); if(!src) return; b.hidden=false;
    src.addEventListener('focus',function(){ src.select(); });
    var label=b.textContent, timer=null;
    b.addEventListener('click',function(){
      var done=function(){ b.textContent='Lien copié'; clearTimeout(timer); timer=setTimeout(function(){ b.textContent=label; },2000); };
      if(navigator.clipboard&&navigator.clipboard.writeText){ navigator.clipboard.writeText(src.value).then(done,function(){ src.select(); }); }
      else { src.select(); try{ if(document.execCommand('copy')) done(); }catch(e){} }
    });
  });
})();
/* Demande de remboursement depuis le reçu : le montant maximal suit la ligne de paiement choisie (le serveur contrôle toujours). */
(function(){
  [].forEach.call(document.querySelectorAll('select[data-max-for]'),function(s){
    var inp=document.getElementById(s.getAttribute('data-max-for')); if(!inp) return;
    var sync=function(){ var o=s.options[s.selectedIndex]; if(o && o.getAttribute('data-max')) inp.max=o.getAttribute('data-max'); };
    s.addEventListener('change',sync); sync();
  });
})();
