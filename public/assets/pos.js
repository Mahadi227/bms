/* Vente comptoir : horloge de l'en-tête (affichage seulement, l'heure des opérations est celle du serveur). */
(function(){
  var c=document.querySelector('[data-pos-clock]'); if(!c) return;
  var two=function(n){ return (n<10?'0':'')+n; };
  function tick(){ var d=new Date(); c.textContent=two(d.getHours())+':'+two(d.getMinutes())+':'+two(d.getSeconds()); }
  tick(); setInterval(tick,1000);
})();
