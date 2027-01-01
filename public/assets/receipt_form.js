/* Nouvel encaissement (027) : total saisi, reste après paiement et monnaie à rendre, calculés pendant la saisie (indicatif : le serveur
   recalcule tout) ; verrouillage du bouton à l'envoi contre le double clic (le jeton à usage unique refuse de toute façon un second envoi). */
(function(){
  var f=document.querySelector('form[data-rc]'); if(!f) return;
  var due=parseInt(f.getAttribute('data-due'),10)||0, CASH=f.getAttribute('data-cash');
  var amounts=f.querySelectorAll('[data-rc-amount]'), methods=f.querySelectorAll('[data-rc-method]'), tend=f.querySelector('[data-rc-tendered]');
  var out={total:f.querySelector('[data-rc-total]'),left:f.querySelector('[data-rc-left]'),change:f.querySelector('[data-rc-change]'),over:f.querySelector('[data-rc-over]')};
  var num=function(el){ return parseInt(String(el.value).replace(/\D/g,''),10)||0; };
  var fmt=function(n){ return String(n).replace(/\B(?=(\d{3})+(?!\d))/g,'\u202f')+' FCFA'; };
  function refresh(){
    var sum=0, cash=0;
    amounts.forEach(function(a,i){ var v=num(a); sum+=v; if(methods[i] && methods[i].value===CASH) cash+=v; });
    var t=tend?num(tend):0;
    out.total.textContent=fmt(sum); out.left.textContent=fmt(Math.max(0,due-sum)); out.change.textContent=fmt(t>cash&&cash>0?t-cash:0);
    out.over.hidden=sum<=due;
  }
  f.addEventListener('input',refresh); f.addEventListener('change',refresh); refresh();
  var sent=false, btn=f.querySelector('[data-rc-submit]');
  f.addEventListener('submit',function(e){
    if(sent){ e.preventDefault(); return; }
    sent=true; if(btn){ btn.disabled=true; btn.textContent='Enregistrement…'; }
  });
})();
