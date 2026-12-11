/*
 * Espace organisateurs : saisie rapide sans rechargement, confirmations, page QR.
 * Tout fonctionne aussi sans JavaScript (formulaires POST classiques).
 */
(function () {
  'use strict';

  var csrf = document.body.getAttribute('data-csrf') || '';
  var toastTimer = null;

  function toast(message, erreur) {
    var t = document.getElementById('toast');
    if (!t) { return; }
    t.textContent = message;
    t.classList.toggle('erreur', !!erreur);
    t.classList.add('visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.classList.remove('visible'); }, erreur ? 5000 : 2000);
  }

  /* --- Saisie des scores ---------------------------------------------- */
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form.classList || !form.classList.contains('form-match') || !window.fetch) { return; }
    ev.preventDefault();
    var bouton = ev.submitter || form.querySelector('button[name=action]');
    var action = bouton ? bouton.value : 'set';
    if (action === 'effacer' && !window.confirm('Effacer ce match ? Il repassera « À venir » et son score sera supprimé.')) {
      return;
    }
    var data = new FormData(form);
    data.set('action', action);
    if (action === 'effacer') { data.set('confirme', '1'); }

    var carte = form.closest('.carte-admin');
    var boutons = form.querySelectorAll('button');
    boutons.forEach(function (b) { b.disabled = true; });
    carte.classList.add('occupe');

    fetch(form.action, {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf }
    }).then(function (r) {
      return r.json().then(function (j) { j.status = r.status; return j; });
    }).then(function (j) {
      if (j.status === 401) {
        toast(j.message, true);
        setTimeout(function () { location.href = 'login.php'; }, 1500);
        return;
      }
      if (j.html) {
        carte.outerHTML = j.html;
      } else {
        boutons.forEach(function (b) { b.disabled = false; });
        carte.classList.remove('occupe');
      }
      toast(j.message, !j.ok);
      if (j.recharger) {
        setTimeout(function () { location.reload(); }, 1200);
      }
    }).catch(function () {
      boutons.forEach(function (b) { b.disabled = false; });
      carte.classList.remove('occupe');
      toast('Pas de réseau : rien n\'a été enregistré, réessaie.', true);
    });
  });

  /* --- Confirmation générique : <form data-confirm="..."> ---------------- */
  document.addEventListener('submit', function (ev) {
    var msg = ev.target.getAttribute && ev.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); ev.stopImmediatePropagation(); }
  }, true);

  /* --- Page QR code ------------------------------------------------------- */
  var champUrl = document.getElementById('url-qr');
  if (champUrl && window.QRCode) {
    var dessiner = function () {
      var base = champUrl.value.trim();
      document.querySelectorAll('.affiche').forEach(function (aff) {
        var url = base;
        var t = aff.getAttribute('data-terrain');
        if (t) { url = base + (base.indexOf('?') === -1 ? '?' : '&') + 'terrain=' + t; }
        var zone = aff.querySelector('.qr');
        zone.innerHTML = '';
        aff.querySelector('.url').textContent = url;
        if (!base) { return; }
        new QRCode(zone, { text: url, width: 512, height: 512, correctLevel: QRCode.CorrectLevel.M });
      });
    };
    champUrl.addEventListener('input', dessiner);
    dessiner();

    document.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-qr]');
      if (!b) { return; }
      var aff = b.closest('.affiche');
      if (b.getAttribute('data-qr') === 'png') {
        var canvas = aff.querySelector('canvas');
        if (!canvas) { return; }
        var a = document.createElement('a');
        a.href = canvas.toDataURL('image/png');
        a.download = 'qr-' + (aff.getAttribute('data-terrain') ? 'terrain-' + aff.getAttribute('data-terrain') : 'tournoi') + '.png';
        document.body.appendChild(a);
        a.click();
        a.remove();
      } else if (b.getAttribute('data-qr') === 'imprimer') {
        document.querySelectorAll('.affiche').forEach(function (x) { x.classList.remove('a-imprimer'); });
        aff.classList.add('a-imprimer');
        document.body.classList.add('une-seule');
        window.print();
        document.body.classList.remove('une-seule');
      }
    });
  }

  /* --- Bouton « Imprimer » générique ---------------------------------------- */
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-imprimer]')) { window.print(); }
  });
})();
