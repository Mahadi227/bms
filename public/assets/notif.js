/* Cloche des notifications : compteur et panneau des plus récentes, actualisés sans rechargement (?r=notif_feed).
   - interrogation toutes les 30 s, seulement quand l'onglet est visible ; jamais deux requêtes simultanées ;
   - erreur réseau : nouvelle tentative espacée (jusqu'à 5 min) ; session expirée (401) : arrêt et message ;
   - lecture (une / toutes) : POST avec le jeton CSRF de la page, le serveur ne touche qu'aux notifications du compte connecté.
   Le contrôle d'accès est fait par le serveur : ce script n'affiche que ce que le serveur renvoie pour l'utilisateur. */
(function () {
  'use strict';
  var box = document.querySelector('[data-nb]');
  if (!box || !window.fetch) return;
  var btn = box.querySelector('#nb-btn'), panel = box.querySelector('#nb-panel'), list = box.querySelector('[data-nb-list]'),
      count = box.querySelector('[data-nb-count]'), sr = box.querySelector('[data-nb-sr]'), err = box.querySelector('[data-nb-err]'),
      form = box.querySelector('[data-nb-readall]');
  if (!btn || !panel || !list || !form) return;
  var token = (form.querySelector('input[name=csrf]') || {}).value || '';
  var MIN = 30000, MAX = 300000, delay = MIN, busy = false, again = false, refocus = false, dead = false, timer = null, last = '';

  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }
  function setCount(n) { n = n | 0; count.hidden = !n; count.textContent = n > 99 ? '99+' : (n ? String(n) : ''); if (sr) sr.textContent = n ? n + ' non lue(s)' : ''; }
  function showErr(m) { err.textContent = m; err.hidden = !m; }

  function render(items) {
    list.textContent = '';
    if (!items.length) { list.appendChild(el('p', 'nb-empty', 'Aucune notification.')); return; }
    items.forEach(function (it) {
      var row = el('div', 'nb-row' + (it.new ? ' nb-new' : ''));
      var a = el('a', 'nb-item'); a.href = it.href;
      var p = el('p');
      if (it.urgent) p.appendChild(el('b', 'nb-urgent', 'Urgent'));
      p.appendChild(document.createTextNode(it.text));
      a.appendChild(p);
      a.appendChild(el('small', null, it.module + ' · ' + it.time + (it.new ? ' · Nouveau' : '')));
      row.appendChild(a);
      if (it.new) { var b = el('button', 'nb-read', 'Lu'); b.type = 'button'; b.title = 'Marquer comme lu'; b.setAttribute('data-id', it.id); row.appendChild(b); }
      list.appendChild(row);
    });
  }

  function schedule() { clearTimeout(timer); if (!dead && !document.hidden) timer = setTimeout(load, delay); }

  function load() {
    if (busy || dead) return;
    busy = true; clearTimeout(timer);
    fetch('?r=notif_feed', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
      .then(function (r) {
        if (r.status === 401) { dead = true; throw new Error('session'); }
        if (!r.ok) throw new Error('http ' + r.status);
        return r.json();
      })
      .then(function (d) {
        delay = MIN; showErr('');
        setCount(d.unread);
        var key = JSON.stringify(d.items || []);
        if (key !== last) { last = key; render(d.items || []); }
        if (refocus) { refocus = false; if (!panel.hidden) list.focus(); }   // la ligne activée a été reconstruite : le focus reste dans le panneau
      })
      .catch(function (e) {
        if (dead) { showErr('Session expirée : rechargez la page pour vous reconnecter.'); return; }
        delay = Math.min(delay * 2, MAX);
        showErr('Notifications momentanément indisponibles, nouvelle tentative automatique.');
      })
      .then(function () { busy = false; if (again) { again = false; load(); } else schedule(); });
  }

  function send(fields) {
    var fd = new FormData(); fd.append('csrf', token); fd.append('ajax', '1');
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch('?r=notifications', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); })
      .then(function (d) { setCount(d.unread); last = ''; refocus = true; if (busy) again = true; else load(); })   // une lecture en cours : relancée juste après
      .catch(function () { showErr('Action impossible pour le moment : réessayez.'); });
  }

  function open(on) {
    panel.hidden = !on; btn.setAttribute('aria-expanded', on ? 'true' : 'false');
    if (on) load();
  }
  btn.addEventListener('click', function (e) {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button) return;   // nouvel onglet ou fenêtre : lien normal vers l'historique
    e.preventDefault(); open(panel.hidden);
  });
  document.addEventListener('click', function (e) { if (!panel.hidden && !box.contains(e.target)) open(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { open(false); btn.focus(); } });
  form.addEventListener('submit', function (e) { e.preventDefault(); send({ action: 'read_all' }); });
  list.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.nb-read') : null;
    if (b) { e.preventDefault(); b.disabled = true; send({ action: 'read', id: b.getAttribute('data-id') }); }
  });
  document.addEventListener('visibilitychange', function () { if (document.hidden) clearTimeout(timer); else load(); });
  schedule();
})();
