// Devis : prix et montants par ligne, ajout / retrait de lignes, récapitulatif et seuil d'approbation.
// Indicatif : le serveur recalcule tout à l'enregistrement, aux tarifs en vigueur.
(function(){
  var f=document.getElementById('quote-form'); if(!f) return;
  var body=f.querySelector('[data-lines]'), add=f.querySelector('[data-add]'), cnt=f.querySelector('[data-count]');
  var rate=parseFloat(f.dataset.tax)||0, thr=parseInt(f.dataset.threshold,10)||0, maxd=parseFloat(f.dataset.maxdisc)||0;
  var out=function(k){ return f.querySelector('[data-'+k+']'); }, appr=out('approval');
  var fmt=function(n){ return Math.round(n).toLocaleString('fr-FR').replace(/\u202f|\u00a0/g,' ')+' FCFA'; };
  var rows=function(){ return Array.prototype.slice.call(body.querySelectorAll('[data-line]')); };
  var empty=function(tr){ return !tr.querySelector('select').value && !(parseInt(tr.querySelector('input').value,10)>0); };
  var tpl=rows()[0].cloneNode(true); tpl.querySelectorAll('option[selected]').forEach(function(o){ o.removeAttribute('selected'); }); tpl.querySelector('select').value=''; tpl.querySelector('input').value='0';
  tpl.querySelectorAll('.qf-gone').forEach(function(g){ g.remove(); });
  var put=function(el,t){ if(el && el.textContent!==t) el.textContent=t; }, live=out('live');
  function label(){ rows().forEach(function(tr,i){ var n=i+1; tr.querySelector('select').setAttribute('aria-label','Prestation '+n); tr.querySelector('input').setAttribute('aria-label','Quantité '+n); tr.querySelector('[data-rm]').setAttribute('aria-label','Retirer la ligne '+n); }); }
  function calc(){
    var sub=0,tx=0,used=0;
    rows().forEach(function(tr){
      var s=tr.querySelector('select'), o=s.options[s.selectedIndex], q=parseInt(tr.querySelector('input').value,10)||0, p=o&&o.value?parseInt(o.dataset.price,10)||0:null;
      put(tr.querySelector('[data-pu]'),p===null?'':(q>0?q+' × ':'')+fmt(p)+(q>0?'':' / unité'));
      var t=p!==null&&q>0?q*p:0; put(tr.querySelector('[data-amt]'),p!==null&&q>0?fmt(t):'—');
      tr.classList.toggle('qf-on',t>0||(p!==null&&q>0)); if(p!==null&&q>0){ used++; sub+=t; if(o.dataset.taxable==='1') tx+=t; }
    });
    var d=f.querySelector('input[name="discount"]'), disc=Math.min(sub,Math.max(0,parseInt(d&&d.value,10)||0));
    var tax=sub?Math.round((tx-disc*tx/sub)*rate/100):0, tot=sub-disc+tax;
    put(out('sub'),sub?fmt(sub):'—'); put(out('disc'),disc?'− '+fmt(disc)+' ('+(disc*100/sub).toFixed(1).replace('.',',')+' %)':'—');
    put(out('tax'),sub?fmt(tax):'—'); put(out('total'),sub?fmt(tot):'—'); put(cnt,String(used));
    var need=!!(sub&&(tot>=thr||disc*100>sub*maxd)); if(appr) appr.hidden=!need;
    // Une seule annonce pour les lecteurs d'écran, et seulement quand le total ou l'approbation change
    put(live,sub?'Total TTC '+fmt(tot)+(need?', approbation requise':''):'');
  }
  function addRow(focus){ var tr=tpl.cloneNode(true); body.appendChild(tr); label(); calc(); if(focus) tr.querySelector('select').focus(); }
  // Avec le script : on ne garde qu'une ligne vide en fin de tableau, « Ajouter une ligne » en crée d'autres.
  var all=rows(), keep=all.length; while(keep>1 && empty(all[keep-1]) && empty(all[keep-2])) keep--;
  all.slice(keep).forEach(function(tr){ tr.remove(); });
  rows().forEach(function(tr){ tr.querySelector('[data-rm]').hidden=false; });
  tpl.querySelector('[data-rm]').hidden=false;
  if(add){ add.hidden=false; add.addEventListener('click',function(){ addRow(true); }); }
  body.addEventListener('click',function(e){ var b=e.target.closest('[data-rm]'); if(!b) return; var tr=b.closest('[data-line]');
    if(rows().length>1){ var nx=tr.nextElementSibling||tr.previousElementSibling; tr.remove(); label(); calc(); (nx.querySelector('select')||add).focus(); }
    else { tr.querySelector('select').value=''; tr.querySelector('input').value='0'; calc(); tr.querySelector('select').focus(); } });
  // Choisir une prestation sur une ligne à 0 propose 1 ; la dernière ligne remplie ouvre une nouvelle ligne vide.
  body.addEventListener('change',function(e){ if(e.target.tagName!=='SELECT') return; var tr=e.target.closest('[data-line]'), q=tr.querySelector('input');
    if(e.target.value && !(parseInt(q.value,10)>0)) q.value='1'; if(tr===rows()[rows().length-1] && e.target.value) addRow(false); calc(); });
  f.addEventListener('input',calc); f.addEventListener('change',calc); label(); calc();
})();
