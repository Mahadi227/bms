/* Pages de connexion, mot de passe oublié et réinitialisation (CSP : script externe, aucun code en ligne). */
(function(){
 // Afficher / masquer le mot de passe
 document.querySelectorAll('[data-pw-toggle]').forEach(function(b){var p=document.getElementById(b.getAttribute('data-pw-toggle'));if(!p)return;var l=b.querySelector('[data-pw-label]');
  b.addEventListener('click',function(){var s=p.type==='password';p.type=s?'text':'password';var t=s?'Masquer le mot de passe':'Afficher le mot de passe';
   b.setAttribute('aria-pressed',s?'true':'false');b.title=t;if(l)l.textContent=t;b.classList.toggle('on',s);p.focus();var n=p.value.length;try{p.setSelectionRange(n,n);}catch(e){}});});
 // Alerte « Majuscules activées »
 document.querySelectorAll('input[data-pw]').forEach(function(p){var c=document.querySelector('[data-caps="'+p.id+'"]');if(!c)return;
  var f=function(e){if(e.getModifierState)c.hidden=!e.getModifierState('CapsLock');};p.addEventListener('keydown',f);p.addEventListener('keyup',f);p.addEventListener('blur',function(){c.hidden=true;});});
 // Bouton occupé à l'envoi (évite les doubles envois)
 document.querySelectorAll('form[data-auth]').forEach(function(f){f.addEventListener('submit',function(e){var b=f.querySelector('[data-busy]');
  if(f.hasAttribute('data-rules-form')&&!f.__ok){e.preventDefault();check(true);return;}
  if(b){b.disabled=true;b.classList.add('busy');b.textContent=b.getAttribute('data-busy');}});});
 // Règles et robustesse du nouveau mot de passe
 var F=document.querySelector('form[data-rules-form]');var check=function(){};
 if(F){var p1=F.querySelector('#password'),p2=F.querySelector('#password2'),min=+F.getAttribute('data-min')||10,mail=(F.getAttribute('data-email')||'').toLowerCase(),
   bar=F.querySelector('[data-meter]'),lab=F.querySelector('[data-meter-label]'),set=function(r,v){var li=F.querySelector('[data-rule="'+r+'"]');if(li)li.classList.toggle('ok',v);return v;};
  check=function(show){var a=p1.value,b=p2.value,ok=set('len',a.length>=min)&set('mail',a!==''&&a.toLowerCase()!==mail)&set('match',a!==''&&a===b);
   var s=0;if(a.length>=min)s++;if(a.length>=min+4)s++;if(/[a-z]/i.test(a)&&/\d/.test(a))s++;if(/[^a-z0-9]/i.test(a)||(/[a-z]/.test(a)&&/[A-Z]/.test(a)))s++;
   var L=['','Faible','Moyen','Bon','Excellent'];bar.className=a?'m'+Math.max(s,1):'';lab.textContent=a?'Robustesse : '+(L[s]||'Faible')+(s<3?' – mélangez lettres, chiffres et symboles':''):'\u00a0';
   F.__ok=!!ok;if(show&&!ok)F.querySelector('.rules').classList.add('shake');else if(ok){var b2=F.querySelector('[data-busy]');F.querySelector('.rules').classList.remove('shake');if(show&&b2){b2.disabled=true;b2.textContent=b2.getAttribute('data-busy');F.submit();}}};
  p1.addEventListener('input',function(){check(false);});p2.addEventListener('input',function(){check(false);});check(false);}
})();
