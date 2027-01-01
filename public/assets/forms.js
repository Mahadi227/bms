/* Totaux en direct des formulaires à lignes (sortie de caisse) : <form data-sum> … <input data-sum-item> … <output data-sum-total>. */
(function(){document.querySelectorAll('form[data-sum]').forEach(function(f){var out=f.querySelector('[data-sum-total]');if(!out)return;
function upd(){var t=0;f.querySelectorAll('[data-sum-item]').forEach(function(i){var v=parseInt((i.value||'').replace(/\D/g,''),10);if(!isNaN(v))t+=v;});out.textContent=t.toLocaleString('fr-FR');}
f.addEventListener('input',upd);upd();});})();
/* Bouton « Copier » : <button data-copy="id-du-champ" data-done="Copié ✓"> */
(function(){document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){var i=document.getElementById(b.getAttribute('data-copy'));if(!i)return;
 var done=function(){var t=b.textContent;b.textContent=b.getAttribute('data-done')||'Copié';setTimeout(function(){b.textContent=t;},1800);};
 i.select();if(navigator.clipboard&&window.isSecureContext)navigator.clipboard.writeText(i.value).then(done,function(){document.execCommand('copy');done();});else{document.execCommand('copy');done();}});});})();
