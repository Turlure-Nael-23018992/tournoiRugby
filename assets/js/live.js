/*
 * Rafraîchissement automatique des pages publiques.
 * Interroge api/live.php toutes les 20 s (réponse 304 la plupart du temps, en pause quand
 * l'onglet est caché). Si les données ont changé, recharge le contenu de la page
 * en arrière-plan et remplace la zone principale (scores, statuts, classements).
 * Sans JavaScript, le site fonctionne normalement (rechargement manuel).
 */
(function () {
  'use strict';
  if (!window.fetch || !window.DOMParser) { return; }

  var INTERVALLE = 20000;
  var api = document.body.getAttribute('data-api');
  var maj = document.body.getAttribute('data-maj');
  var minuteur = null;
  var enCours = false;

  function remplacer(html) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    ['contenu', 'bandeau'].forEach(function (id) {
      var neuf = doc.getElementById(id);
      var ancien = document.getElementById(id);
      if (neuf && ancien) { ancien.innerHTML = neuf.innerHTML; }
    });
    var corps = doc.body.getAttribute('data-maj');
    if (corps) { document.body.setAttribute('data-maj', corps); }
  }

  function verifier() {
    if (enCours || document.hidden) { return; }
    enCours = true;
    fetch(api, { credentials: 'omit' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !data.maj || data.maj === maj) { return null; }
        maj = data.maj;
        return fetch(location.href, { credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.text() : null; })
          .then(function (html) { if (html) { remplacer(html); } });
      })
      .catch(function () { /* hors réseau : on réessaiera */ })
      .then(function () { enCours = false; });
  }

  function demarrer() {
    arreter();
    minuteur = setInterval(verifier, INTERVALLE);
  }
  function arreter() {
    if (minuteur) { clearInterval(minuteur); minuteur = null; }
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { arreter(); } else { verifier(); demarrer(); }
  });
  demarrer();
})();
