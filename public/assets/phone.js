/* Identification par téléphone (migration 014) : <input data-phone-lookup="contexte">.
   Champs du même formulaire : [data-person-id] (hidden), [data-person-customer] (hidden ou select), [data-person-name], [data-person-email].
   Le serveur refait toujours la vérification : ce script n'apporte que le confort de saisie (CSP : aucun code en ligne). */
(function(){
 var digits=function(v){return (v||'').replace(/\D/g,'');};
 document.querySelectorAll('input[data-phone-lookup]').forEach(function(inp){
  var ctx=inp.getAttribute('data-phone-lookup'),form=inp.form||document,self=inp.getAttribute('data-self-person')||'',
      pid=form.querySelector('[data-person-id]'),cust=form.querySelector('[data-person-customer]'),
      nameF=form.querySelector('[data-person-name]'),mailF=form.querySelector('[data-person-email]'),
      newCust=inp.hasAttribute('data-new-customer'),box=document.createElement('div'),timer=0,seq=0,ctrl=null,last='',
      /* data-autofill (accueil) : le numéro étant unique, la fiche trouvée est reprise d'office et le nom rempli sans clic. */
      auto=inp.hasAttribute('data-autofill'),autoFilled=false;
  box.className='phone-status';box.setAttribute('aria-live','polite');(inp.closest('label')||inp).insertAdjacentElement('afterend',box);
  var lock=function(on){[nameF,mailF].forEach(function(f){if(!f)return;f.readOnly=on;f.classList.toggle('locked',on);});};
  var reset=function(){if(pid)pid.value='';if(cust&&cust.tagName==='INPUT')cust.value='';if(cust&&cust.tagName==='SELECT')cust.value='0';lock(false);
   if(autoFilled&&nameF){nameF.value='';autoFilled=false;}};   // numéro changé : on ne garde jamais le nom d'un autre client
  var show=function(state,html){box.className='phone-status ps-'+state;box.innerHTML='<span class="ps-msg">'+html+'</span>';};
  var esc=function(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;};
  var btn=function(label,cls,fn){var b=document.createElement('button');b.type='button';b.className=cls||'ghost dark';b.textContent=label;b.addEventListener('click',fn);box.appendChild(b);return b;};
  /* Nom absent ou réduit à un numéro (fiche ancienne) : on ne recopie rien, le champ reste libre et doit être complété. */
  var named=function(p){return /\p{L}/u.test(p.full_name||'');};
  var fill=function(p,noEdit){if(mailF&&p.email){mailF.value=p.email;}
   if(nameF&&!named(p)){lock(false);nameF.value='';nameF.focus();box.insertAdjacentHTML('beforeend','<small class="ps-msg">Nom manquant sur la fiche existante : saisissez-le.</small>');return;}
   if(nameF){nameF.value=p.full_name;autoFilled=true;}lock(true);
   if((nameF||mailF)&&!noEdit)btn('Modifier le nom','link',function(){lock(false);if(nameF)nameF.focus();this.remove();});};
  var render=function(d){
   if(!d.success){show('error',esc(d.message||'Erreur'));return;}
   if(d.state==='invalid'){show('invalid','<b>Numéro invalide.</b> '+esc(d.message));return;}
   if(!d.exists){show('free','<b>Nouveau numéro</b> '+esc(d.phone)+' : aucune personne enregistrée, saisissez son nom.');lock(false);return;}
   var p=d.person;
   if(self&&String(p.id)===self){show('own','Numéro de cette fiche'+(p.secondary?' (secondaire)':'')+'.');return;}
   if(self){show('taken','<b>Numéro déjà attribué</b> à « '+esc(p.full_name||'(nom à compléter)')+' » : il ne peut pas être enregistré ici.');return;}
   if(d.state==='taken'){show('taken','<b>'+esc(d.message)+'</b> Saisissez un autre numéro.');return;}
   if(auto){var c=d.customer;
    if(c&&cust)cust.value=c.id;if(pid&&p.id)pid.value=p.id;
    show('picked','<b>'+(c?'Client reconnu':'Personne reconnue')+' :</b> '+esc(p.full_name||(c&&c.name)||'(nom à compléter)')+' · '+esc(d.phone)+(c?'':' <small>(pas encore cliente dans votre agence : sa fiche sera créée)</small>')+' ');
    fill(p,!!c);   // fiche client reprise telle quelle : son nom se corrige depuis la fiche, pas ici
    btn('Autre numéro','link',function(){inp.value='';last='';reset();if(nameF)nameF.value='';box.className='phone-status';box.innerHTML='';inp.focus();});
    return;}
   if(ctx==='crm'&&newCust&&d.customer){show('found','<b>Client déjà enregistré :</b> '+esc(d.customer.name)+' · '+esc(d.phone));var a=document.createElement('a');a.href='?r=customer&id='+d.customer.id;a.className='btn navy';a.textContent='Ouvrir la fiche';box.appendChild(a);return;}
   show('found','<b>Personne déjà enregistrée :</b> '+esc(p.full_name||'(nom à compléter)')+' · '+esc(d.phone)+(p.secondary?' <small>(numéro secondaire)</small>':'')+' ');
   if(d.customer&&cust){btn(ctx==='pos'?'Sélectionner ce client':'Utiliser la fiche client','navy',function(){
     if(cust.tagName==='SELECT'&&!cust.querySelector('option[value="'+d.customer.id+'"]')){var o=document.createElement('option');o.value=d.customer.id;o.textContent=d.customer.name+' '+d.phone;cust.appendChild(o);}
     cust.value=d.customer.id;if(pid)pid.value=p.id;
     if(cust.hasAttribute('data-autosubmit')){cust.form.submit();return;}
     show('picked','<b>Fiche sélectionnée :</b> '+esc(p.full_name||'(nom à compléter)')+'. Aucune nouvelle fiche ne sera créée.');fill(p);});}
   else if(ctx==='pos'){box.insertAdjacentHTML('beforeend','<small class="ps-msg">Pas encore de fiche client dans votre agence : créez-la dans Clients.</small>');}
   else if(pid){btn('Utiliser cette personne','navy',function(){pid.value=p.id;show('picked','<b>Personne rattachée :</b> '+esc(p.full_name||'(nom à compléter)')+'. Aucune nouvelle personne ne sera créée.');fill(p);});}
  };
  var run=function(force){if(inp.disabled)return;   // client choisi dans les suggestions (bp_client.js) : plus rien à vérifier
   var v=inp.value.trim(),k=digits(v);
   if(v===last&&!force)return;last=v;reset();
   if(k.length<8){box.className='phone-status';box.innerHTML='';return;}
   show('loading','Recherche…');if(ctrl)ctrl.abort();ctrl=window.AbortController?new AbortController():null;var my=++seq;
   fetch('?r=person_lookup&context='+encodeURIComponent(ctx)+'&phone='+encodeURIComponent(v),{credentials:'same-origin',headers:{'Accept':'application/json'},signal:ctrl?ctrl.signal:undefined})
    .then(function(r){return r.json().catch(function(){return {success:false,message:'Réponse inattendue du serveur.'};});})
    .then(function(d){if(my===seq)render(d);})
    .catch(function(e){if(e&&e.name==='AbortError')return;if(my===seq)show('error','Connexion impossible : vérifiez le réseau, la saisie reste possible.');});};
  inp.addEventListener('input',function(){clearTimeout(timer);
   /* Numéro modifié : la fiche reconnue est abandonnée tout de suite (un envoi par Entrée ne doit jamais partir sur l'ancien client) */
   if(inp.value.trim()!==last&&last!==''){last='';reset();seq++;if(ctrl)ctrl.abort();box.className='phone-status';box.innerHTML='';}
   timer=setTimeout(run,350);});
  inp.addEventListener('blur',function(){clearTimeout(timer);run();});
  if(inp.value.trim()!==''&&(self||newCust||auto))run(true);   // numéro prérempli (recherche, saisie refusée) : vérifié dès l'ouverture
 });
})();
