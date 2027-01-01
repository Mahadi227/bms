/* Recherche client de l'accueil (form[data-suggest]) : suggestions pendant la frappe (numéro, nom, société), clic ou Entrée = dossier du client.
   Combobox ARIA : ↑ ↓ parcourent, Entrée ouvre, Échap ferme. Sans suggestion choisie, Entrée envoie la recherche complète (liste Clients).
   CSP : aucun code en ligne, contenu inséré par textContent uniquement. */
(function(){
 var form=document.querySelector('form[data-suggest]');if(!form)return;
 var inp=form.querySelector('input[name="s"]'),list=document.getElementById(inp.getAttribute('aria-controls')),
     canCreate=form.hasAttribute('data-can-create'),status=document.getElementById('home-q-status'),say=function(t){if(status)status.textContent=t;},timer=0,ctrl=null,seq=0,active=-1,opts=[],cache={},shown='';
 var el=function(tag,cls,txt){var n=document.createElement(tag);if(cls)n.className=cls;if(txt!=null)n.textContent=txt;if(/^(p|div)$/i.test(tag))n.setAttribute('role','presentation');return n;};
 var digits=function(v){return v.replace(/\D/g,'');};
 var isPhone=function(v){return /^[\d\s+().-]+$/.test(v)&&digits(v).length>=3;};
 /* Met en gras la partie saisie : pour un numéro, la comparaison ignore espaces et tirets */
 var mark=function(text,q,phone){var box=document.createDocumentFragment();text=text||'';
  if(!q){box.appendChild(document.createTextNode(text));return box;}
  var s=-1,e=-1;
  if(phone){var d=digits(q);if(d.length>8)d=d.replace(/^(00)?227/,'');var map=[],flat='';
   for(var i=0;i<text.length;i++)if(/\d/.test(text[i])){map.push(i);flat+=text[i];}
   var k=flat.indexOf(d);if(k>=0&&d){s=map[k];e=map[k+d.length-1]+1;}}
  else{var t=text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,''),n=q.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
   if(t.length===text.length){s=t.indexOf(n);if(s>=0)e=s+n.length;}}
  if(s<0){box.appendChild(document.createTextNode(text));return box;}
  box.appendChild(document.createTextNode(text.slice(0,s)));box.appendChild(el('mark',null,text.slice(s,e)));box.appendChild(document.createTextNode(text.slice(e)));return box;};
 var initials=function(n){var w=(n||'?').trim().split(/\s+/);return ((w[0]||'?')[0]+(w.length>1?w[w.length-1][0]:'')).toUpperCase();};
 var open=function(on){list.hidden=!on;inp.setAttribute('aria-expanded',on?'true':'false');form.classList.toggle('suggest-open',on);if(!on){setActive(-1);}};
 var setActive=function(i){if(opts[active]){opts[active].classList.remove('on');opts[active].setAttribute('aria-selected','false');}active=i;
  if(opts[i]){opts[i].classList.add('on');opts[i].setAttribute('aria-selected','true');inp.setAttribute('aria-activedescendant',opts[i].id);opts[i].scrollIntoView({block:'nearest'});}else inp.removeAttribute('aria-activedescendant');};
 var footer=function(q,label){var a=el('a','sg-all');a.href='?r=customers&s='+encodeURIComponent(q);a.setAttribute('role','option');a.id='home-q-all';
  a.appendChild(el('span',null,label));a.appendChild(el('kbd',null,'Entrée'));return a;};
 var render=function(q,d){list.textContent='';opts=[];active=-1;shown=q;
  if(!d.success){var m=d.message||'Recherche indisponible : utilisez le bouton Rechercher.';list.appendChild(el('p','sg-state',m));say(m);open(true);return;}
  var phone=isPhone(q);
  if(!d.items.length){var p=el('div','sg-empty');p.appendChild(el('b',null,'Aucun client pour « '+q+' »'));
   p.appendChild(el('span',null,phone?'Ce numéro n’est pas encore enregistré : créez la fiche, le numéro sera déjà rempli.':'Vérifiez l’orthographe ou cherchez par numéro. Sinon créez la fiche, le nom sera déjà rempli.'));
   /* Lien construit sur la saisie : la page Clients préremplit Téléphone ou Nom et place le curseur sur le champ restant */
   if(canCreate){var c=el('a','btn small navy sg-create');c.href='?r=customer_new&s='+encodeURIComponent(q);c.id='home-q-new';c.setAttribute('role','option');
    c.appendChild(document.createTextNode('+ Créer la fiche'));c.appendChild(el('b',null,phone?q:'« '+q+' »'));p.appendChild(c);opts.push(c);}
   list.appendChild(p);say('Aucun client pour '+q+(canCreate?'. Flèche bas pour créer la fiche.':'.'));open(true);return;}
  list.appendChild(el('p','sg-head',d.items.length+(d.more?'+':'')+' client'+(d.items.length>1?'s':'')+' trouvé'+(d.items.length>1?'s':'')));
  d.items.forEach(function(c,i){var a=el('a','sg-item');a.href='?r=customer&id='+c.id;a.id='home-q-o'+i;a.setAttribute('role','option');
   a.appendChild(el('span','sg-av',initials(c.name)));
   var t=el('span','sg-txt'),n=el('span','sg-name');n.appendChild(mark(c.name,phone?'':q,false));t.appendChild(n);
   var m=el('span','sg-meta');
   if(c.phone){var ph=el('span','sg-ph');ph.appendChild(mark(c.phone,phone?q:'',phone));m.appendChild(ph);}
   if(c.company){var co=el('span','sg-co');co.appendChild(mark(c.company,phone?'':q,false));m.appendChild(co);}
   if(!c.phone&&!c.company)m.appendChild(el('span','sg-ph','Aucun numéro'));
   t.appendChild(m);a.appendChild(t);
   a.appendChild(el('span','sg-kind '+(c.kind==='client'?'is-client':'is-prospect'),c.kind==='client'?'Client':'Prospect'));
   a.addEventListener('mousemove',function(){if(active!==i)setActive(i);});
   list.appendChild(a);opts.push(a);});
  say(d.items.length+(d.more?' clients ou plus':(d.items.length>1?' clients trouvés':' client trouvé'))+'. Flèches haut et bas pour parcourir, Entrée pour ouvrir.');
  var f=footer(q,d.more?'Voir tous les résultats':'Ouvrir la liste des résultats');list.appendChild(f);opts.push(f);
  open(true);};
 var loading=function(q){if(list.hidden||shown!==q){list.textContent='';opts=[];active=-1;var p=el('p','sg-state sg-load');p.appendChild(el('span','sg-spin'));p.appendChild(document.createTextNode('Recherche…'));list.appendChild(p);say('Recherche…');open(true);}};
 var run=function(){var q=inp.value.trim();
  if(q.length<5){if(ctrl)ctrl.abort();++seq;list.textContent='';shown='';open(false);return;}
  if(cache[q]){if(ctrl)ctrl.abort();++seq;render(q,cache[q]);return;}   // une réponse plus ancienne encore en route ne doit pas écraser ce résultat
  loading(q);if(ctrl)ctrl.abort();ctrl=window.AbortController?new AbortController():null;var my=++seq;
  fetch('?r=customer_suggest&q='+encodeURIComponent(q),{credentials:'same-origin',headers:{'Accept':'application/json'},signal:ctrl?ctrl.signal:undefined})
   .then(function(r){return r.json().catch(function(){return {success:false};});})
   .then(function(d){if(d.success)cache[q]=d;if(my===seq)render(q,d);})
   .catch(function(e){if(e&&e.name==='AbortError')return;if(my===seq)render(q,{success:false,message:'Connexion impossible : vérifiez le réseau.'});});};
 inp.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(run,180);});
 inp.addEventListener('focus',function(){if(inp.value.trim().length>=5&&shown===inp.value.trim()&&list.childNodes.length)open(true);});
 inp.addEventListener('keydown',function(e){
  if(e.key==='ArrowDown'||e.key==='ArrowUp'){if(list.hidden){if(inp.value.trim().length>=5){clearTimeout(timer);run();}return;}
   e.preventDefault();if(!opts.length)return;var n=e.key==='ArrowDown'?active+1:active-1;if(n<0)n=opts.length-1;if(n>=opts.length)n=0;setActive(n);}
  else if(e.key==='Enter'){if(!list.hidden&&opts[active]){e.preventDefault();window.location.href=opts[active].href;}}
  else if(e.key==='Escape'){if(!list.hidden){e.preventDefault();open(false);}else if(inp.value){inp.value='';run();}}});
 list.addEventListener('mousedown',function(e){e.preventDefault();});   // garde le focus dans le champ : le clic sur une suggestion n'est jamais perdu
 document.addEventListener('mousedown',function(e){if(!form.contains(e.target))open(false);});
 form.addEventListener('focusout',function(e){if(!e.relatedTarget||!form.contains(e.relatedTarget))setTimeout(function(){if(!form.contains(document.activeElement))open(false);},120);});
})();
