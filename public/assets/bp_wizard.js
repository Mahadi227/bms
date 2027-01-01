/* Nouveau bon de production : saisie pas à pas (1 Client – Numéro, 2 Travaux, 3 Tâches à exécuter avec format ou mesure et nombre, 4 Délai de livraison).
   Amélioration progressive : sans ce script, le bon complet au format papier reste affiché et s'enregistre normalement.
   - chaque étape est vérifiée avant de passer à la suivante (champs obligatoires, au moins des tâches ou des travaux) ;
   - « Aperçu du bon » : le bon complet au format papier, imprimable ; « Modifier » revient aux étapes ;
   - la touche Entrée dans un champ passe à l'étape suivante au lieu d'enregistrer ;
   - les contrôles du serveur restent la référence (les mêmes règles y sont appliquées). */
(function () {
  'use strict';
  var f = document.querySelector('form[data-wizard]');
  if (!f) return;
  var N = 4, cur = 1, max = f.hasAttribute('data-wz-filled') ? N : 1, preview = false;
  var q = function (s) { return f.querySelector(s); };
  var nav = q('[data-wz-nav]'), count = q('[data-wz-count]'), err = q('[data-wz-err]');
  var b = { prev: q('[data-wz-prev]'), next: q('[data-wz-next]'), pre: q('[data-wz-preview]'), edit: q('[data-wz-edit]'), print: q('[data-wz-print]'), save: q('[data-wz-save]') };
  var parts = [].slice.call(f.querySelectorAll('[data-step]'));
  if (!nav || !b.next || !b.save || !parts.length) return;
  var tabs = [].slice.call(nav.querySelectorAll('[data-goto]'));

  function inStep(n) { return parts.filter(function (p) { return +p.getAttribute('data-step') === n; }); }
  function fields(n) {
    var out = [];
    inStep(n).forEach(function (p) { [].forEach.call(p.querySelectorAll('input,select,textarea'), function (x) { if (x.type !== 'hidden' && !x.disabled) out.push(x); }); });
    return out;
  }
  function say(m) { err.textContent = m || ''; err.hidden = !m; }
  function val(name) { var x = f.elements[name]; return x && typeof x.value === 'string' ? x.value.trim() : ''; }
  function checkedWorks() { return [].filter.call(f.querySelectorAll('input[name="work_types[]"]'), function (x) { return x.checked; }); }
  function pickedTasks() { return [].slice.call(f.querySelectorAll('[data-tk-on]:checked:not(:disabled)')); }   // tâches du catalogue (bp_tasks.js)

  /* Vérification d'une étape : contrôles natifs du navigateur, puis la règle du serveur « tâches ou travaux » (à l'étape 3). */
  function valid(n, show) {
    var bad = fields(n).filter(function (x) { return !x.checkValidity(); })[0];
    if (bad) { if (show) { go(n); bad.reportValidity(); } return false; }
    if (n === 4 && f.elements.due_date && !f.elements.due_date.checkValidity()) { if (show) { go(4); f.elements.due_date.reportValidity(); } return false; }
    if (n === 3 && !val('tasks') && !pickedTasks().length && !checkedWorks().length) {
      if (show) { go(3); say('Choisissez au moins un type de travaux à l’étape 2, ou décrivez les tâches à exécuter.'); var t = f.elements.tasks; if (t) t.focus(); }
      return false;
    }
    return true;
  }

  function summary(n) {
    if (n === 1) { var st = inStep(1)[0] && inStep(1)[0].querySelector('.fiche-static:not([hidden]) b'); return st ? st.textContent : val('customer'); }
    if (n === 2) { var k = checkedWorks().length; return k ? k + (k > 1 ? ' travaux' : ' travail') : ''; }
    if (n === 3) {
      var k = pickedTasks().length, qn = val('qty_to_produce'), t = val('tasks');
      var s = [k ? k + (k > 1 ? ' tâches' : ' tâche') : (t.length > 26 ? t.slice(0, 25) + '…' : t), qn && qn + ' pièce' + (+qn > 1 ? 's' : '')].filter(Boolean).join(' · ');
      return s;
    }
    var dl = q('[data-due-out]'), due = dl && !dl.hidden ? dl.textContent.trim() : '';
    return due ? 'délai ' + due : '';
  }

  function paint() {
    tabs.forEach(function (t) {
      var n = +t.getAttribute('data-goto'), li = t.parentNode;
      li.className = n === cur ? 'on' : (n < cur || n <= max ? 'done' : '');
      if (n === cur) t.setAttribute('aria-current', 'step'); else t.removeAttribute('aria-current');
      t.disabled = n > max;
      var s = t.querySelector('[data-sum="' + n + '"]'); if (s) s.textContent = n === cur ? '' : summary(n);
    });
    count.textContent = 'Étape ' + cur + ' sur ' + N + ' · ' + tabs[cur - 1].querySelector('b').textContent;
  }

  function go(n, focus) {
    preview = false; f.classList.remove('wz-preview'); nav.hidden = false; say('');
    cur = Math.max(1, Math.min(N, n)); max = Math.max(max, cur);
    parts.forEach(function (p) { p.hidden = +p.getAttribute('data-step') !== cur; });
    b.prev.hidden = cur === 1; b.next.hidden = cur === N; b.pre.hidden = cur !== N; b.save.hidden = cur !== N;
    b.edit.hidden = true; b.print.hidden = true;
    paint();
    if (focus) {
      var x = fields(cur)[0]; if (x) x.focus({ preventScroll: true });
      var top = nav.getBoundingClientRect().top; if (top < 72 || top > window.innerHeight * 0.4) nav.scrollIntoView({ block: 'start' });   // barre d'étapes visible, sous l'en-tête fixe
    }
  }

  /* Avancer jusqu'à l'étape n : chaque étape intermédiaire doit être valide. */
  function forward(n) { for (var i = cur; i < n; i++) if (!valid(i, true)) return; go(n, true); }

  function showPreview() {
    for (var i = 1; i <= N; i++) if (!valid(i, true)) return;
    preview = true; say(''); f.classList.add('wz-preview'); nav.hidden = true;
    parts.forEach(function (p) { p.hidden = false; });
    b.prev.hidden = b.next.hidden = b.pre.hidden = true; b.edit.hidden = b.print.hidden = b.save.hidden = false;
    f.scrollIntoView({ block: 'start' }); b.save.focus({ preventScroll: true });
  }

  f.classList.add('wz'); f.noValidate = true;   // validation étape par étape (un champ masqué ne bloque pas l'envoi sans explication)
  b.next.addEventListener('click', function () { forward(cur + 1); });
  b.prev.addEventListener('click', function () { go(cur - 1, true); });
  b.pre.addEventListener('click', showPreview);
  b.edit.addEventListener('click', function () { go(N, true); });
  b.print.addEventListener('click', function () { window.print(); });
  tabs.forEach(function (t) { t.addEventListener('click', function () { var n = +t.getAttribute('data-goto'); if (n < cur) go(n, true); else if (n > cur) forward(n); }); });
  f.addEventListener('keydown', function (e) {
    var t = e.target;
    if (e.key !== 'Enter' || preview || !t.matches || !t.matches('input') || t.type === 'submit' || t.type === 'button') return;
    e.preventDefault(); if (cur < N) forward(cur + 1); else showPreview();
  });
  f.addEventListener('submit', function (e) {
    for (var i = 1; i <= N; i++) if (!valid(i, true)) { e.preventDefault(); return; }
    var due = f.elements.due_date; if (due && !due.checkValidity()) { e.preventDefault(); due.reportValidity(); return; }
    b.save.disabled = true;   // pas de double envoi
  });
  f.addEventListener('input', function () { if (!err.hidden) say(''); });
  f.addEventListener('change', paint);
  go(1, false);
})();
