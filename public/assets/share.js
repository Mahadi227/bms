/* Partage d'un reçu : bouton « Copier le lien » (affiché seulement avec JavaScript) ; sans script, le lien reste sélectionnable dans son champ. */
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
