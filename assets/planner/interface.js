/* Presentation layer only. The product sheet remains the source of product rules. */
(() => {
  'use strict';
  // Réorganise le simulateur déjà rendu (root, en-tête header) en studio : marque de la boutique, aide, dimensions de la
  // pièce, plan avec zoom (1 à 2), boutons d'ajout avec icônes, panneau de sélection, messages et actions déplacés.
  // Ne crée aucune règle produit ; renvoie { sync } que le contrôleur appelle à chaque rendu.
  function mount(root, header) {
    const get = id => root.querySelector('#' + id);
    const node = (tag, className, text) => {
      const element = document.createElement(tag);
      if (className) element.className = className;
      if (text) element.textContent = text;
      return element;
    };
    const move = (target, ...ids) => ids.forEach(id => target.append(get(id)));
    const button = (text, action, name) => {
      const element = node('button', '', text);
      element.type = 'button';
      if (name) element.setAttribute('aria-label', name);
      element.onclick = action;
      return element;
    };
    const disclosure = (title, className) => {
      const element = node('details', className);
      element.append(node('summary', '', title));
      return element;
    };
    root.classList.add('furnic-plan-studio');
    const title = header.querySelector('strong');
    title.textContent = 'Aménagement 2D';
    // 2.0.0-rc2 (séparation, lot 2, décision A3) : boutique réglée dans la 2D (nom, logo, mention facultative), plus de nom écrit ici.
    // 2.0.0-rc3 : adresse des scripts, toujours utilisée pour les icônes (déclaration retirée par erreur à la rc2 avec le logo : le
    // simulateur ne s'ouvrait plus, « source is not defined »).
    const source = window.furnicPlanner?.plannerAssets?.controller;
    const store = window.furnicPlanner?.plannerLanguage?.brand || {};
    const names = store.names || {};
    const language = window.FurnicPlannerLanguage?.language;
    const storeName = String(names[language] || names.fr || '').trim();
    const brand = node('span', 'mp-studio-brand', storeName);
    const credit = store.credit ? node('small', 'mp-studio-credit', 'Réalisé avec FurniConcierge') : null;
    if (credit) brand.append(credit);
    if (typeof store.logo === 'string' && /^(https?:)?\/\//i.test(store.logo)) {
      const image = node('img');
      image.src = store.logo;
      image.alt = storeName;
      image.onload = () => brand.replaceChildren(...(credit ? [image, credit] : [image]));
    }
    header.prepend(brand);
    // The original first button stays the close control for the controller.
    const close = header.querySelector('button');
    close.classList.add('mp-studio-close');
    const help = button('Aide', () => {
      get('mp-help').open = !get('mp-help').open;
      if (get('mp-help').open) get('mp-help').scrollIntoView({block:'nearest'});
    });
    help.classList.add('mp-studio-help');
    header.append(help);

    const intro = node('div', 'mp-studio-intro');
    intro.append(root.querySelector('.furnic-plan-selected'));
    move(intro, 'mp-language-bar');
    const alerts = node('div', 'mp-studio-alerts');
    move(alerts, 'mp-import-choice', 'mp-proposal-summary', 'mp-example');
    const oldControls = root.querySelector('.furnic-plan-controls');
    const room = node('section', 'mp-studio-room');
    room.setAttribute('aria-label', 'Dimensions de la pièce');
    room.append(get('mp-w').parentElement, get('mp-h').parentElement);
    const moduleForm = disclosure('Choisir un module à ajouter', 'mp-studio-module-form');
    moduleForm.id = 'mp-studio-module-form';
    const moduleFields = node('div', 'mp-studio-module-fields');
    moduleFields.append(get('mp-module').parentElement, get('mp-add'));
    moduleForm.append(moduleFields);
    oldControls.remove();

    const plan = node('section', 'mp-studio-plan');
    plan.setAttribute('aria-label', 'Plan 2D interactif');
    const toolbar = node('div', 'mp-studio-toolbar');
    const history = root.querySelector('.mp-history');
    const envelope = get('mp-envelope');
    const area = get('mp-area'); // 1.9.0 : surface de la pièce (lue avant que la barre d'outils sorte du simulateur)
    toolbar.append(history);
    const zoomControls = node('div', 'mp-studio-zoom');
    let zoom = 1;
    const applyZoom = () => {
      const svg = get('mp-svg');
      svg.style.width = (zoom * 100) + '%';
      svg.style.height = zoom === 1 ? '' : (zoom * 440) + 'px';
      out.disabled = zoom <= 1;
      inside.disabled = zoom >= 2;
    };
    const out = button('−', () => {
      zoom = Math.max(1, zoom - .25);
      applyZoom();
    }, 'Réduire le zoom');
    const inside = button('+', () => {
      zoom = Math.min(2, zoom + .25);
      applyZoom();
    }, 'Agrandir le plan');
    zoomControls.append(out, inside, button('Ajuster', () => {
      zoom = 1;
      applyZoom();
    }));
    toolbar.append(zoomControls);
    const viewport = node('div', 'mp-studio-viewport');
    move(viewport, 'mp-stage');
    const caption = node('div', 'mp-studio-caption');
    caption.append(node('span', '', 'Graduations de 10 cm'), envelope);
    if (area) caption.append(area);
    plan.append(toolbar, viewport, caption);
    if (get('mp-presets')) plan.prepend(get('mp-presets')); // 1.9.0 : modèles prêts à poser, en tête du plan
    if (get('mp-guide-tools')) plan.append(get('mp-guide-tools')); // rc95 : outils des repères sous le plan
    if (get('mp-finish')) plan.append(get('mp-finish')); // rc44 : coloris sous le plan

    const add = node('div', 'mp-studio-add');
    function showModule() {
      moduleForm.open = !moduleForm.open;
      if (moduleForm.open) {
        moduleForm.scrollIntoView({block:'nearest'});
        get('mp-module').focus();
      }
    }
    function showZones(type) {
      moduleForm.open = false;
      get('mp-zones-panel').open = true;
      get('mp-zone-type').value = type;
      get('mp-zone-type').dispatchEvent(new Event('change'));
      get('mp-zones-panel').scrollIntoView({block:'nearest'});
      get('mp-zone-type').focus();
    }
    add.append(button('+ Module', showModule), button('+ Obstacle', () => showZones('obstacle')), button(
      'Passage réservé', () => showZones('passage')));

    const context = node('section', 'mp-studio-context');
    context.setAttribute('aria-label', 'Élément sélectionné et modules');
    const empty = node('div', 'mp-studio-empty');
    empty.append(node('strong', '', 'Sélectionnez un élément'), node('p', '',
      'Touchez un module ou un obstacle pour afficher ses dimensions et ses actions.'));
    const list = disclosure('Modules et obstacles', 'mp-studio-list');
    list.id = 'mp-studio-list';
    move(list, 'mp-pieces', 'mp-removed');
    // This list selects existing zones; it does not create a second editor.
    const zoneList = node('div', 'mp-studio-zone-list');
    zoneList.id = 'mp-studio-zone-list';
    list.append(zoneList);
    const floating = get('mp-floating');
    const preview = node('div', 'mp-studio-mini');
    preview.setAttribute('aria-hidden', 'true');
    floating.prepend(preview);
    context.append(empty, floating, get('mp-zone-editor'), list);
    function addIcon(element, name) {
      const image = node('img', 'mp-icon');
      image.src = new URL('planner/icons/' + name + '.svg', source).href;
      image.alt = '';
      image.setAttribute('aria-hidden', 'true');
      element.prepend(image);
    }
    [ [add.children[0],'Armchair'], [add.children[1],'Door'], [add.children[2],'SquaresFour'],
    [floating.querySelector('#mp-float-left'),'ArrowCounterClockwise'], [floating.querySelector('#mp-float-right'),
      'ArrowClockwise'],
    [floating.querySelector('#mp-float-remove'),'Trash'], [floating.querySelector('#mp-float-duplicate'),'Copy'],
    [get('mp-save'),'FloppyDisk'], [get('mp-download'),'ImageSquare'], [get('mp-share'),'ShareNetwork'],
    [list.querySelector('summary'),'List']
    ].forEach(([element,name]) => {if(element && source)addIcon(element,name)});

    const notices = node('div', 'mp-studio-notices');
    move(notices, 'mp-placement-status', 'mp-placement-cancel', 'mp-usage', 'mp-warning', 'mp-status',
      'mp-save-status');
    const extras = disclosure('Autres options du plan', 'mp-studio-extras');
    move(extras, 'mp-reset', 'mp-copy', 'mp-gaps');
    const utilities = node('div', 'mp-studio-utilities');
    move(utilities, 'mp-save', 'mp-download', ...['mp-download-svg', 'mp-price'].filter(get), 'mp-share',
      'mp-visualisation'); // rc44 : visualisation mise en avant ; 2.0.0-rc3 : boutons de la 2D seule, s'ils existent
    const sourceNote = node('div', 'mp-studio-source');
    move(sourceNote, 'mp-source', 'mp-selection-help');
    const bottom = node('div', 'mp-studio-bottom');
    move(bottom, 'mp-validate');
    const note = root.querySelector('.furnic-visualisation-note');
    root.append(intro, alerts, room, plan, add, context, moduleForm, get('mp-zones-panel'), notices, utilities, extras,
      get('mp-help'), sourceNote, note, bottom);
    for (const field of root.querySelectorAll('input[type=number]')) field.addEventListener('keydown', event => {
      if(event.key === 'Enter'){
        event.preventDefault();
        field.blur();
      }
    });
    applyZoom();
    return {
      // Met l'habillage à jour après chaque rendu : aperçu et numéro de la pièce sélectionnée (copie de sa forme SVG), rotation,
      // liste des zones cliquables (selectZone), pièce active surlignée dans la liste ; « busy » ou plan absent désactive les
      // boutons. Ne modifie pas le plan.
      sync(plan, selected, selectZone, busy) {
        empty.hidden = !get('mp-floating').hidden || !get('mp-zone-editor').hidden;
        preview.replaceChildren();
        if (selected && selected.id && typeof selected.id === 'number') {
          const original = get('mp-svg');
          const shape = original.querySelector('[data-id="' + selected.id + '"]');
          if (shape) {
            const box = shape.getBBox(), pad = Math.max(box.width, box.height) * .12;
            const mini = document.createElementNS('http://www.w3.org/2000/svg','svg');
            mini.setAttribute('viewBox', [box.x-pad,box.y-pad,box.width+pad*2,box.height+pad*2].join(' '));
            const defs = original.querySelector('defs');
            if (defs) mini.append(defs.cloneNode(true));
            mini.append(shape.cloneNode(true));
            const decor = shape.nextElementSibling;
            if (decor && decor.hasAttribute('data-symbol')) mini.append(decor.cloneNode(true));
            preview.append(mini);
            preview.append(node('span','mp-studio-number','#' + selected.id));
          }
        }
        preview.hidden = !preview.childNodes.length;
        let rotation = floating.querySelector('.mp-studio-rotation');
        if (!rotation) {
          rotation=node('p','mp-studio-rotation');
          get('mp-floating-size').after(rotation);
        }
        /* 2.3.2 : traduit ici, car ce texte est réécrit après la traduction de la fenêtre */
        const tr = typeof window === 'object' && window.FurnicPlannerLanguage?.text || (s => s);
        rotation.textContent = selected && Number.isFinite(selected.rot) ? tr('Rotation ' + selected.rot + '°') : '';

        zoneList.replaceChildren();
        (plan?.zones || []).forEach((zone, index) => {
          /* 2.3.2 : mesures propres à chaque type (coin coupé a × b, cloison longueur × épaisseur et angle) */
          const size = zone.type === 'cut' ? zone.a + ' × ' + zone.b + ' cm' : zone.type === 'partition' ? zone.length +
            ' × ' + zone.thickness + ' cm · ' + (Number(zone.angle) || 0) + '°' : zone.w + ' × ' + (zone.type === 'door' ?
            zone.clearance : zone.d) + ' cm';
          const row = button('Z' + (index + 1) + ' ' + zone.label + ' — ' + size, () => selectZone(index));
          row.disabled = busy;
          row.dir = 'auto';
          zoneList.append(row);
        });
        for (const row of get('mp-pieces').children) {
          const active = selected && row.textContent.startsWith('#' + selected.id + ' ');
          row.classList.toggle('mp-studio-active', !!active);
          row.setAttribute('aria-pressed', String(!!active));
        }
        add.querySelectorAll('button').forEach(element => element.disabled = !plan || busy);
      }
    };
  }
  window.FurnicPlannerUI = {mount};
})();
