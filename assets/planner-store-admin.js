/* 2.0.0-rc2 (séparation, lot 2, décision A3) : choix du logo de la boutique de la 2D dans la médiathèque WordPress. */
(function () {
  'use strict';
  var input = document.getElementById('furnic-planner-logo');
  var preview = document.getElementById('furnic-planner-logo-preview');
  var pick = document.getElementById('furnic-planner-logo-pick');
  var clear = document.getElementById('furnic-planner-logo-clear');
  if (!input || !preview || !pick || !clear || !window.wp || !wp.media) return;
  var cfg = window.furnicPlannerStore || {};
  var frame = null;
  function show(id, url) {
    input.value = id ? String(id) : '';
    preview.src = url || '';
    preview.style.display = url ? 'block' : 'none';
    clear.hidden = !id;
  }
  pick.addEventListener('click', function (event) {
    event.preventDefault();
    if (!frame) {
      frame = wp.media({
        title: cfg.title || '', button: { text: cfg.button || '' }, library: { type: 'image' }, multiple: false
      });
      frame.on('select', function () {
        var a = frame.state().get('selection').first().toJSON();
        var url = (a.sizes && a.sizes.medium && a.sizes.medium.url) || a.url || '';
        show(a.id, url);
      });
    }
    frame.open();
  });
  clear.addEventListener('click', function (event) {
    event.preventDefault();
    show(0, '');
  });
})();
