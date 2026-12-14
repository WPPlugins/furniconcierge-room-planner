/* Load the 2D workspace only after an explicit opening request. */
(() => {
  'use strict';
  const button = document.getElementById('furnic-planner-toggle');
  const root = document.getElementById('furnic-planner');
  const config = window.furnicPlanner?.plannerAssets;
  if (!button || !root || !config) return;
  let ready = false, loading = null, pending = null, selected = null;
  // rc79 : messages dans la langue de la page (traduction du chat, chargée avant l'ouverture du simulateur) ; français à défaut.
  // rc86 : message pris dans le catalogue du simulateur (arabe standard notamment) quand il le contient, sinon traduction du chat.
  const tr = text => {
    // 2.0.0-rc6 (J3) : traductions de l'extension hôte (le chat) par l'interface déclarée par la 2D (window.furnicPlannerHost).
    const chat = window.furnicPlannerHost, planner = window.furnicPlanner && window.furnicPlanner.plannerLanguage || {};
    // 2.3.2 : sans hôte, langue du gratuit (choix enregistré du visiteur, sinon langue par défaut).
    let lang = chat && typeof chat.language === 'function' ? chat.language() : '';
    if (!lang) {
      const enabled = Array.isArray(planner.enabled) ? planner.enabled : [];
      let saved = '';
      try { saved = window.localStorage ? window.localStorage.getItem('furnic-planner-language') || '' : ''; } catch (e) { saved = ''; }
      lang = enabled.includes(saved) ? saved : (planner.default || '');
    }
    const base = planner.base || (planner.catalogs && planner.catalogs.fr && planner.catalogs.fr.messages) || {};
    const key = Object.keys(base).find(k => base[k] === text);
    const own = key && planner.catalogs && planner.catalogs[lang] && planner.catalogs[lang].messages &&
      planner.catalogs[lang].messages[key];
    if (typeof own === 'string' && own) return own;
    return chat && typeof chat.tr === 'function' ? chat.tr(text) : text;
  };
  const loaded = new Map();
  const status = document.createElement('span');
  status.id = 'furnic-planner-load-status';
  status.setAttribute('role', 'status');
  status.setAttribute('aria-live', 'polite');
  status.hidden = true;
  button.after(status);

  function resource(url, style = false) {
    if (loaded.has(url)) return loaded.get(url);
    const promise = new Promise((resolve, reject) => {
      const tag = document.createElement(style ? 'link' : 'script');
      let timer;
      function finish(error) {
        clearTimeout(timer);
        tag.onload = tag.onerror = null;
        if (error) {
          tag.remove();
          loaded.delete(url);
          reject(error);
        }
        else resolve();
      }
      if (style) {
        tag.rel = 'stylesheet';
        tag.href = url;
      }
      else {
        tag.src = url;
        tag.async = false;
      }
      tag.onload = () => finish();
      tag.onerror = () => finish(new Error(tr(
        'Chargement du simulateur impossible. Cliquez à nouveau pour réessayer.')));
      timer = setTimeout(() => finish(new Error(tr(
        'Le chargement du simulateur prend trop de temps. Cliquez à nouveau pour réessayer.'))), 20000);
      document.head.append(tag);
    });
    loaded.set(url, promise);
    return promise;
  }

  // 2.1.2 : bouton d'origine non affiché (une extension ouvre le simulateur à sa place) : message affiché en haut de l'écran (la saisie
  // d'un chat est en bas), sinon il resterait caché avec le bouton. Un clic le ferme ; une erreur disparaît seule après 10 s.
  let statusTimer = null, textTimer = null;
  function showStatus(text, error = false) {
    // un texte différé plus ancien ne doit pas remplacer ce message (erreur arrivée en moins de 50 ms)
    clearTimeout(textTimer);
    const floating = button.getClientRects().length === 0;
    let moved = false;
    if (floating && status.parentNode !== document.body) {
      document.body.append(status);
      moved = true;
    }
    if (!floating && status.previousElementSibling !== button) {
      button.after(status);
      moved = true;
    }
    status.style.cssText = floating
      ? 'position:fixed;left:50%;top:16px;transform:translateX(-50%);z-index:100000;max-width:90vw;'
        + 'padding:10px 16px;border-radius:6px;background:#1f1f1f;color:#fff;font-size:14px;line-height:1.4;text-align:center;cursor:pointer'
      : '';
    status.hidden = false;
    clearTimeout(statusTimer);
    // Zone role="status" déplacée : texte posé ensuite, pour que les lecteurs d'écran l'annoncent.
    if (moved) {
      status.textContent = '';
      textTimer = setTimeout(() => {
        status.textContent = text;
      }, 50);
    } else status.textContent = text;
    if (floating && error) statusTimer = setTimeout(() => {
      status.hidden = true;
    }, 10000);
  }
  status.addEventListener('click', () => {
    if (status.parentNode === document.body) status.hidden = true;
  });

  async function initialize() {
    // 2.1.2 : dépendances demandées ensemble (async = false garde leur ordre d'exécution) au lieu d'une à une ; le contrôleur reste
    // chargé après elles, pour qu'un échec puisse être réessayé d'un nouveau clic.
    await Promise.all([resource(config.style, true), ...config.dependencies.map(url => resource(url))]);
    await resource(config.controller);
    if (!window.FurnicGeometry || !window.FurnicPlanExport || !window.FurnicPlannerLanguage ||
      typeof button.onclick !== 'function') {
      throw new Error(tr('Le simulateur n’a pas pu démarrer. Actualisez la page pour réessayer.'));
    }
    ready = true;
  }

  function request(intent) {
    pending = intent;
    if (loading) return;
    showStatus(tr('Chargement du simulateur 2D…'));
    button.setAttribute('aria-busy', 'true');
    loading = initialize().then(() => {
      const intent = pending;
      pending = null;
      clearTimeout(textTimer); // 2.1.3 : ouverture en moins de 50 ms — le texte différé n'est plus écrit dans le message masqué
      status.hidden = true;
      if (selected) document.dispatchEvent(new CustomEvent('furnic:product-selected', {detail: selected}));
      if (!intent) return;
      // 2.0.0-rc8 (D13) : plan fourni par une extension (furnic:planner-load) transmis tel quel ; sinon le clic reprend (ouverture annulable).
      if (intent.load) document.dispatchEvent(new CustomEvent('furnic:planner-load', {detail: intent.load}));
      else button.click();
    }).catch(error => {
      pending = null;
      showStatus(error.message, true);
    }).finally(() => {
      loading = null;
      button.removeAttribute('aria-busy');
    });
  }

  button.addEventListener('click', event => {
    if (ready) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    request({click: true});
  }, true);
  document.addEventListener('furnic:planner-load', event => {
    if (ready) return;
    event.stopImmediatePropagation();
    request({load: event.detail});
  }, true);
  document.addEventListener('furnic:product-selected', event => {
    selected = {...event.detail};
    if (!ready && pending?.load && Number(pending.load.product_id) !== Number(selected.id)) pending = null;
  }, true);
})();
