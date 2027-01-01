/* Bon de production : durée du délai de livraison affichée à côté du libellé (24 h, 48 h, puis 3 jours, 4 jours…), recalculée à chaque changement de date. */
(function(){
  var input=document.getElementById('bp-due'), out=document.querySelector('[data-due-out]');
  if(!input||!out) return;
  function label(days){ if(days<0) return ''; if(days===0) return 'Le jour même'; if(days===1) return '24 h'; if(days===2) return '48 h'; return days+' jours'; }
  function update(){
    var m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(input.value), t='';
    if(m){ var now=new Date(), today=Date.UTC(now.getFullYear(),now.getMonth(),now.getDate()), due=Date.UTC(+m[1],+m[2]-1,+m[3]);
      t=label(Math.round((due-today)/86400000)); }
    out.textContent=t; out.hidden=t==='';
  }
  input.addEventListener('input',update); input.addEventListener('change',update); update();
})();
