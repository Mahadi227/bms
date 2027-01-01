/* Demandes de sortie (stock et caisse) : lignes d'articles affichées à la demande, unité et stock disponible de l'article choisi, alerte si la quantité dépasse le stock.
   Confort seulement : sans JS toutes les lignes sont visibles ; le serveur revalide articles et quantités, la validation fixe les quantités autorisées. */
(function(){
  document.querySelectorAll('[data-sx-lines]').forEach(function(t){
    var rows=[].slice.call(t.querySelectorAll('[data-sx-line]')), add=t.closest('.sx-step').querySelector('[data-sx-add]');
    function num(v){ v=parseFloat(String(v||'').replace(',','.')); return isNaN(v)?0:v; }
    function sync(tr){
      var s=tr.querySelector('select'), q=tr.querySelector('input'), u=tr.querySelector('[data-sx-unit]'), a=tr.querySelector('[data-sx-avail]');
      if(!s || !u || !a) return;   // lignes sans article (sortie de caisse) : affichage à la demande seulement
      var o=s.options[s.selectedIndex];
      var has=!!(o && o.value), st=has?num(o.getAttribute('data-stock')):0, un=has?o.getAttribute('data-unit'):'';
      var over=has && num(q.value)>st; u.textContent=un; tr.classList.toggle('sx-over',over);
      a.textContent=has?(st.toLocaleString('fr-FR')+' '+un+(over?' · insuffisant':'')):'—';
    }
    function used(tr){ return [].some.call(tr.querySelectorAll('input,select'),function(x){ return x.value.trim()!==''; }); }
    /* Lignes vides cachées au-delà de la première, sauf si déjà remplies */
    var last=0; rows.forEach(function(tr,i){ if(used(tr)) last=i; });
    rows.forEach(function(tr,i){ if(i>last && !used(tr)) tr.hidden=true; sync(tr);
      tr.addEventListener('change',function(){ sync(tr); }); tr.addEventListener('input',function(){ sync(tr); }); });
    function toggleAdd(){ if(add) add.hidden=!rows.some(function(tr){ return tr.hidden; }); }
    if(add){ add.addEventListener('click',function(){ var n=rows.filter(function(tr){ return tr.hidden; })[0]; if(n){ n.hidden=false; var fx=n.querySelector('select,input'); if(fx) fx.focus(); } toggleAdd(); }); }
    toggleAdd();
  });
})();
