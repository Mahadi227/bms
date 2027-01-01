/* Liste « Période » des filtres : un raccourci s'applique tout de suite ; « Personnalisée » affiche Du / Au.
   Sans JS : le choix s'applique avec « Filtrer » et les dates s'affichent pour « Personnalisée ». Le serveur recalcule toujours les dates. */
(function(){
  var per=document.querySelector('[data-period]'), dates=document.querySelector('[data-period-dates]');
  if(!per || !dates) return;
  per.addEventListener('change',function(){
    if(per.value==='custom'){ dates.hidden=false; var f=dates.querySelector('input'); if(f) f.focus(); }
    else { dates.hidden=true; per.form.submit(); } });
})();
