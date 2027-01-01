/* Tableaux empilables (.dp-stack) : chaque cellule reçoit le titre de sa colonne (data-l) et son contenu est regroupé,
   pour l'affichage en cartes étiquetées sur écran étroit. Sans script, le tableau reste lisible (défilement horizontal). */
(function(){
  [].forEach.call(document.querySelectorAll('table.dp-stack'),function(t){
    var heads=[].map.call(t.querySelectorAll('thead th'),function(th){ return th.querySelector('.sr-only')&&th.textContent.trim()===th.querySelector('.sr-only').textContent.trim()?'':th.textContent.trim(); });
    [].forEach.call(t.querySelectorAll('tbody tr'),function(tr){
      [].forEach.call(tr.children,function(td,i){
        if(td.tagName!=='TD'||td.hasAttribute('data-l')) return;
        td.setAttribute('data-l',heads[i]||'');
        var v=document.createElement('div'); v.className='dp-v';
        while(td.firstChild) v.appendChild(td.firstChild);
        td.appendChild(v);
      });
    });
  });
})();
