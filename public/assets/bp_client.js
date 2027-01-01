/* Nouveau bon de production, étape 1 : suggestions de clients pendant la frappe dans « Téléphone » (numéro, nom ou société, au moins 5 caractères).
   Combobox ARIA : ↑ ↓ parcourent, Entrée choisit, Échap ferme. Le client choisi remplit la fiche (customer_id) ; « Changer » revient à la saisie.
   Même source que la recherche du tableau de bord (?r=customer_suggest, périmètre de l'agence). Sans ce script : saisie du numéro et du nom comme avant.
   CSP : aucun code en ligne, contenu inséré par textContent uniquement. */
(function () {
  'use strict';
  var box = document.querySelector('[data-cl-suggest]');
  if (!box || !window.fetch) return;
  var inp = box.querySelector('[data-cl-input]'), list = document.getElementById(inp.getAttribute('aria-controls'));
  var form = box.querySelector('[data-cl-form]'), picked = box.querySelector('[data-cl-picked]'), status = box.querySelector('[data-cl-status]');
  var cust = box.querySelector('[data-person-customer]'), pid = box.querySelector('[data-person-id]'), nameF = box.querySelector('[data-person-name]');
  var timer = 0, ctrl = null, seq = 0, active = -1, opts = [], items = [], cache = {}, chosen = false;
  if (!list || !form || !picked || !cust || !nameF) return;

  function el(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; }
  function say(t) { if (status) status.textContent = t; }
  function initials(n) { var w = (n || '?').trim().split(/\s+/); return ((w[0] || '?')[0] + (w.length > 1 ? w[w.length - 1][0] : '')).toUpperCase(); }
  function open(on) { list.hidden = !on; inp.setAttribute('aria-expanded', on ? 'true' : 'false'); if (!on) setActive(-1); }
  function setActive(i) {
    if (opts[active]) { opts[active].classList.remove('on'); opts[active].setAttribute('aria-selected', 'false'); }
    active = i;
    if (opts[i]) { opts[i].classList.add('on'); opts[i].setAttribute('aria-selected', 'true'); inp.setAttribute('aria-activedescendant', opts[i].id); opts[i].scrollIntoView({ block: 'nearest' }); }
    else inp.removeAttribute('aria-activedescendant');
  }
  function state(msg) { list.textContent = ''; opts = []; items = []; active = -1; list.appendChild(el('span', 'sg-state', msg)); say(msg); open(true); }

  function render(q, d) {
    if (!d.success) { state(d.message || 'Recherche indisponible : saisissez le numéro et le nom.'); return; }
    list.textContent = ''; opts = []; items = d.items; active = -1;
    if (!d.items.length) { state('Aucun client pour « ' + q + ' » : nouveau client, saisissez son nom.'); return; }
    list.appendChild(el('span', 'sg-head', d.items.length + (d.more ? '+' : '') + ' client' + (d.items.length > 1 ? 's' : '') + ' trouvé' + (d.items.length > 1 ? 's' : '')));
    d.items.forEach(function (c, i) {
      var o = el('span', 'sg-item'); o.id = 'bp-cl-o' + i; o.setAttribute('role', 'option'); o.setAttribute('aria-selected', 'false');
      o.appendChild(el('span', 'sg-av', initials(c.name)));
      var t = el('span', 'sg-txt'); t.appendChild(el('span', 'sg-name', c.name));
      var m = el('span', 'sg-meta'); m.appendChild(el('span', 'sg-ph', c.phone || 'Aucun numéro')); if (c.company) m.appendChild(el('span', 'sg-co', c.company));
      t.appendChild(m); o.appendChild(t);
      o.appendChild(el('span', 'sg-kind ' + (c.kind === 'client' ? 'is-client' : 'is-prospect'), c.kind === 'client' ? 'Client' : 'Prospect'));
      o.addEventListener('mousemove', function () { if (active !== i) setActive(i); });
      o.addEventListener('click', function (e) { e.preventDefault(); pick(i); });
      list.appendChild(o); opts.push(o);
    });
    say(d.items.length + (d.items.length > 1 ? ' clients trouvés' : ' client trouvé') + '. Flèches haut et bas pour parcourir, Entrée pour choisir.');
    open(true);
  }

  function run() {
    var q = inp.value.trim();
    if (chosen) return;
    if (q.length < 5) { if (ctrl) ctrl.abort(); ++seq; list.textContent = ''; open(false); return; }
    if (cache[q]) { if (ctrl) ctrl.abort(); ++seq; render(q, cache[q]); return; }
    if (list.hidden) state('Recherche…');
    if (ctrl) ctrl.abort(); ctrl = window.AbortController ? new AbortController() : null; var my = ++seq;
    fetch('?r=customer_suggest&q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
      .then(function (d) { if (d.success) cache[q] = d; if (my === seq) render(q, d); })
      .catch(function (e) { if (e && e.name === 'AbortError') return; if (my === seq) state('Connexion impossible : saisissez le numéro et le nom.'); });
  }

  /* Client choisi : la fiche existante est reprise, numéro et nom ne sont plus envoyés (aucun doublon possible). */
  function pick(i) {
    var c = items[i]; if (!c) return;
    chosen = true; clearTimeout(timer); if (ctrl) ctrl.abort(); ++seq; open(false);
    cust.value = String(c.id); if (pid) pid.value = '';
    inp.value = c.phone || ''; nameF.value = c.name; inp.disabled = true; nameF.disabled = true;
    picked.querySelector('[data-cl-name]').textContent = c.name;
    picked.querySelector('[data-cl-meta]').textContent = [c.phone, c.company].filter(Boolean).join(' · ');
    form.hidden = true; picked.hidden = false;
    say('Client choisi : ' + c.name + '.');
    var ch = picked.querySelector('[data-cl-change]'); if (ch) ch.focus();
    nameF.dispatchEvent(new Event('change', { bubbles: true }));   // résumé de l'étape 1
  }
  function unpick() {
    chosen = false; cust.value = ''; if (pid) pid.value = '';
    inp.disabled = false; nameF.disabled = false; inp.value = ''; nameF.value = ''; nameF.readOnly = false; nameF.classList.remove('locked');
    form.hidden = false; picked.hidden = true; say(''); inp.focus();
    nameF.dispatchEvent(new Event('change', { bubbles: true }));
  }

  inp.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 200); });
  inp.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (list.hidden) { if (inp.value.trim().length >= 5) { clearTimeout(timer); run(); } return; }
      e.preventDefault(); if (!opts.length) return;
      var n = e.key === 'ArrowDown' ? active + 1 : active - 1; if (n < 0) n = opts.length - 1; if (n >= opts.length) n = 0; setActive(n);
    } else if (e.key === 'Enter') {
      if (!list.hidden && opts[active]) { e.preventDefault(); e.stopPropagation(); pick(active); }   // Entrée choisit le client (pas d'étape suivante)
      else open(false);
    } else if (e.key === 'Escape') { if (!list.hidden) { e.preventDefault(); open(false); } }
  });
  /* Un nom tapé dans « Téléphone » sans choisir de suggestion : il passe dans « Nom du client » (le numéro reste vide). */
  inp.addEventListener('blur', function () {
    setTimeout(function () {
      if (document.activeElement !== inp) open(false);
      var v = inp.value.trim();
      if (!chosen && /\p{L}/u.test(v) && !/\d{3}/.test(v)) { if (!nameF.value.trim()) nameF.value = v; inp.value = ''; inp.dispatchEvent(new Event('input', { bubbles: true })); }
    }, 150);
  });
  list.addEventListener('mousedown', function (e) { e.preventDefault(); });   // le focus reste dans le champ : le clic sur une suggestion n'est jamais perdu
  document.addEventListener('mousedown', function (e) { if (!box.contains(e.target)) open(false); });
  var ch = picked.querySelector('[data-cl-change]'); if (ch) ch.addEventListener('click', unpick);
})();
