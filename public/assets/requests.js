/* Liste des demandes : sélection (tout cocher, compteur), actions groupées, tri appliqué dès le choix.
   Confort seulement : le serveur revérifie droits, périmètre, agent et motif pour chaque demande. */
(function(){
  var sort=document.querySelector('[data-autosubmit]');
  if(sort){ var b=document.querySelector('[data-autosubmit-btn]'); if(b) b.hidden=true;
    sort.addEventListener('change',function(){ sort.form.submit(); }); }

  var bulk=document.querySelector('[data-bulk]'); if(!bulk) return;
  var all=document.querySelector('[data-check-all]'), boxes=[].slice.call(document.querySelectorAll('[data-check]'));
  var n=bulk.querySelector('[data-bulk-n]'), live=bulk.querySelector('[data-bulk-live]'), btns=[].slice.call(bulk.querySelectorAll('[data-bulk-btn]'));
  var reason=bulk.querySelector('[data-bulk-reason]'), who=bulk.querySelector('select[name="assigned_to"]');
  function count(){ return boxes.filter(function(x){ return x.checked; }).length; }
  function sync(){
    var k=count(); n.textContent=k; bulk.classList.toggle('on',k>0);
    btns.forEach(function(x){ x.disabled=!k; });
    if(all){ all.checked=k>0&&k===boxes.length; all.indeterminate=k>0&&k<boxes.length; }
    live.textContent=k?k+' demande'+(k>1?'s':'')+' sélectionnée'+(k>1?'s':''):'';
    boxes.forEach(function(x){ var tr=x.closest('tr'); if(tr) tr.classList.toggle('rq-sel',x.checked); });
  }
  if(all){ if(!boxes.length) all.disabled=true;
    all.addEventListener('change',function(){ boxes.forEach(function(x){ x.checked=all.checked; }); sync(); }); }
  boxes.forEach(function(x){ x.addEventListener('change',sync); });
  bulk.addEventListener('submit',function(ev){
    var by=ev.submitter||document.activeElement, k=count();
    if(!k){ ev.preventDefault(); return; }
    if(by && by.hasAttribute('data-bulk-cancel')){
      if(!reason.value.trim()){ ev.preventDefault(); reason.focus(); reason.setCustomValidity('Indiquez le motif d’annulation.'); reason.reportValidity(); return; }
      if(!window.confirm('Annuler '+k+' demande'+(k>1?'s':'')+' ? Elles resteront dans l’historique.')) ev.preventDefault();
    } else if(who && who.value==='0'){ ev.preventDefault(); who.focus(); }
  });
  if(reason){ reason.addEventListener('input',function(){ reason.setCustomValidity(''); });
    /* Entrée dans le motif : c'est l'annulation qui est demandée, jamais l'affectation */
    reason.addEventListener('keydown',function(ev){ if(ev.key==='Enter'){ ev.preventDefault(); var c=bulk.querySelector('[data-bulk-cancel]'); if(c && !c.disabled) c.click(); } }); }
  sync();
})();
