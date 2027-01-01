/* Sortie de caisse : choix du format d'impression (A5 paysage = feuille du carnet, ou A4), mémorisé sur ce poste.
   La feuille est mesurée à la largeur imprimable du format (classe bsc-measure) et réduite si nécessaire pour tenir sur une page
   (--bsc-fit entre 0,6 et 1, jamais d'agrandissement). */
(function(){
  var sheet=document.querySelector('[data-bsc]'); if(!sheet) return;
  var radios=document.querySelectorAll('[data-bsc-format]'), root=document.documentElement, KEY='bms.bsc_format';
  var AVAIL={a5:134,a4:273};   // hauteur imprimable en mm : page moins marges de @page bsc-a5 / bsc-a4 (app.css)
  function current(){ return root.classList.contains('bsc-a4')?'a4':'a5'; }
  function fit(){
    root.classList.add('bsc-measure'); var h=sheet.getBoundingClientRect().height; root.classList.remove('bsc-measure');
    var avail=AVAIL[current()]*96/25.4*0.97;
    sheet.style.setProperty('--bsc-fit',h>0?String(Math.max(0.6,Math.min(1,avail/h)).toFixed(3)):'1');
  }
  function apply(v){ root.classList.toggle('bsc-a4',v==='a4'); radios.forEach(function(r){ r.checked=r.value===v; }); fit(); }
  var saved=null; try{ saved=localStorage.getItem(KEY); }catch(e){}
  apply(saved==='a4'?'a4':'a5');
  radios.forEach(function(r){ r.addEventListener('change',function(){ if(!r.checked) return; apply(r.value); try{ localStorage.setItem(KEY,r.value); }catch(e){} }); });
  window.addEventListener('beforeprint',fit); window.addEventListener('load',fit);
  if(document.fonts&&document.fonts.ready) document.fonts.ready.then(fit);
})();
