/* Nouveau bon de production, étape 3 : tâches proposées selon les travaux cochés à l'étape 2.
   - seuls les groupes des travaux cochés sont affichés (les autres sont désactivés : rien n'est envoyé pour eux) ;
   - une tâche cochée montre son format (ou « sur mesure » : largeur × hauteur), sa mesure et son nombre ;
   - le nombre à produire (rubrique 4) devient le total des nombres saisis ; la rubrique 4 résume les mesures pour l'aperçu et l'impression.
   Sans ce script, tout le catalogue reste affiché et le serveur applique les mêmes règles (travaux cochés, catalogue). */
(function () {
  'use strict';
  var f = document.querySelector('form[data-wizard]'), list = f && f.querySelector('[data-tk-list]');
  if (!list) return;
  var groups = [].slice.call(list.querySelectorAll('[data-tk-type]'));
  var empty = list.querySelector('[data-tk-empty]');
  var total = f.querySelector('[data-tk-total]'), auto = f.querySelector('[data-tk-auto]'), dims = f.querySelector('[data-tk-dims]');
  var manual = total ? total.value : '';

  function works() { return [].filter.call(f.querySelectorAll('input[name="work_types[]"]'), function (x) { return x.checked; }).map(function (x) { return x.value; }); }
  function setOff(el, off) { [].forEach.call(el.querySelectorAll('input,select,textarea'), function (x) { x.disabled = off; }); }
  function txt(x) { return x ? x.value.trim() : ''; }

  function row(t) {
    var on = t.querySelector('[data-tk-on]').checked, fmt = t.querySelector('[data-tk-fmt]'), wh = t.querySelector('[data-tk-wh]');
    t.classList.toggle('on', on);
    var opts = t.querySelector('[data-tk-opts]'); if (opts) { opts.hidden = !on; setOff(opts, !on); }   // tâche non cochée : rien de masqué ne bloque la validation
    if (wh && on) { var show = !fmt || fmt.value === 'mesure'; wh.hidden = !show; setOff(wh, !show || !on || t.closest('[data-tk-type]').hidden); }
  }

  function refresh() {
    var sel = works(), shown = 0, sum = 0, any = false, lines = [];
    groups.forEach(function (g) {
      var vis = sel.indexOf(g.getAttribute('data-tk-type')) > -1;
      g.hidden = !vis; setOff(g, !vis); if (vis) shown++;
      [].forEach.call(g.querySelectorAll('[data-tk]'), function (t) {
        row(t);
        if (!vis || !t.classList.contains('on')) return;
        var n = parseInt(txt(t.querySelector('[data-tk-n]')), 10), fmt = t.querySelector('[data-tk-fmt]'), d = '';
        if (n > 0) { sum += n; any = true; }
        if (fmt && fmt.value && fmt.value !== 'mesure') d = /^A\d$/.test(fmt.value) ? fmt.value : fmt.options[fmt.selectedIndex].text.replace(/^[^·]*·\s*/, '');   // A4, A5… ou la taille du format
        else if (t.querySelector('[data-tk-wh]')) {
          var w = t.querySelector('input[name$="[w]"]'), h = t.querySelector('input[name$="[h]"]'), u = t.querySelector('select[name$="[u]"]');
          if (txt(w) || txt(h)) d = (txt(w) || '?') + ' × ' + (txt(h) || '?') + ' ' + (u ? u.value : 'cm');
        }
        if (d) lines.push(t.querySelector('.bp-tk-pick span').textContent + ' : ' + d);
      });
    });
    if (empty) empty.hidden = !sel.length || shown > 0;
    if (total) {
      if (any) { total.value = String(Math.min(sum, 1000000)); total.readOnly = true; }
      else if (total.readOnly) { total.value = manual; total.readOnly = false; }
      if (auto) auto.hidden = !any;
    }
    if (dims) { dims.textContent = lines.join(' · '); dims.hidden = !lines.length; }
  }

  if (total) total.addEventListener('input', function () { if (!total.readOnly) manual = total.value; });
  f.addEventListener('change', refresh);
  list.addEventListener('input', refresh);
  /* Choix d'une tâche : son premier réglage reçoit le focus (format, mesure ou nombre). */
  list.addEventListener('change', function (e) {
    var t = e.target; if (!t.matches || !t.matches('[data-tk-on]') || !t.checked) return;
    var first = t.closest('[data-tk]').querySelector('[data-tk-opts] select:not(:disabled),[data-tk-opts] input:not(:disabled)');
    if (first) first.focus();
  });
  refresh();
  if (total && total.readOnly) manual = '';   // total repris d'un envoi refusé : ce n'était pas une saisie
})();
