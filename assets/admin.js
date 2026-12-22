/* MyIASocial — administration */
(function () {
  'use strict';
  var C = window.MYIAS || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  function api(path, method, body) {
    var url = C.rest + path;
    // Permaliens simples : l'API est en ?rest_route=… ; les paramètres suivent avec &.
    if (C.rest.indexOf('?') > -1) { url = C.rest + path.replace('?', '&'); }
    return fetch(url, {
      method: method || 'GET',
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, message: 'Réponse inattendue du serveur (HTTP ' + r.status + ').' }; });
    }).catch(function () { return { ok: false, message: 'Connexion au site impossible.' }; });
  }
  function busy(btn, on, label) {
    if (!btn) { return; }
    if (on) { btn.dataset.label = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="myias-spin"></span> ' + (label || 'Patientez…'); }
    else { btn.disabled = false; if (btn.dataset.label) { btn.innerHTML = btn.dataset.label; } }
  }
  function msg(el, text, bad) { if (el) { el.textContent = text || ''; el.className = el.className.replace(/ is-(bad|ok)/g, '') + (text ? (bad ? ' is-bad' : ' is-ok') : ''); } }
  function netOf(id) { return C.networks[id] || { label: id, color: '#64748b', limit: 2000 }; }
  function badge(net, size) {
    var n = netOf(net), letters = { facebook: 'f', instagram: 'IG', threads: '@', linkedin: 'in', google: 'G', pinterest: 'P', x: 'X', tiktok: '♪', youtube: '▶', bluesky: '🦋', mastodon: 'M', telegram: '✈', discord: 'D' };
    size = size || 22;
    return '<span class="myias-badge" style="background:' + n.color + ';width:' + size + 'px;height:' + size + 'px;font-size:' + Math.max(9, Math.round(size * 0.45)) + 'px" title="' + esc(n.label) + '">' + (letters[net] || net.charAt(0).toUpperCase()) + '</span>';
  }

  /* ---------------------------------------------------------------- Choix des comptes */
  function accountsPicker(box, preset) {
    if (!box) { return function () { return []; }; }
    if (!C.accounts.length) { box.innerHTML = '<p class="myias-muted">Aucun compte connecté. <a href="' + C.urls.networks + '">Connecter mes réseaux</a></p>'; return function () { return []; }; }
    box.innerHTML = C.accounts.map(function (a) {
      var on = !preset || preset.indexOf(a.network) > -1 || preset.indexOf(String(a.id)) > -1;
      return '<label class="myias-accchip' + (a.status !== 'ok' ? ' is-off' : '') + '"><input type="checkbox" value="' + a.id + '" data-net="' + a.network + '"' + (on ? ' checked' : '') + '>' + badge(a.network, 20) + '<span>' + esc(a.name) + '</span></label>';
    }).join('');
    return function () { return $$('input:checked', box).map(function (i) { return { id: +i.value, network: i.dataset.net }; }); };
  }

  /* ---------------------------------------------------------------- Médiathèque */
  function pickMedia(multiple, type, cb) {
    if (!window.wp || !wp.media) { return; }
    var f = wp.media({ title: type === 'video' ? 'Choisir une vidéo' : 'Choisir des images', multiple: multiple, library: { type: type || 'image' }, button: { text: 'Utiliser' } });
    f.on('select', function () { cb(f.state().get('selection').toJSON()); });
    f.open();
  }

  /* ---------------------------------------------------------------- Publication express (tableau de bord) */
  function quick() {
    var box = $('#myias-quick');
    if (!box) { return; }
    var getAcc = accountsPicker($('.myias-accounts', box));
    var images = [];
    var ta = $('textarea', box);
    $('.myias-quick-img', box).addEventListener('click', function () {
      pickMedia(true, 'image', function (sel) {
        images = sel.map(function (m) { return m.id; });
        $('.myias-quick-media', box).innerHTML = sel.map(function (m) { return '<img src="' + esc((m.sizes && m.sizes.thumbnail ? m.sizes.thumbnail.url : m.url)) + '" alt="">'; }).join('');
      });
    });
    $('.myias-quick-ai', box).addEventListener('click', function () {
      var btn = this, acc = getAcc();
      if (!ta.value.trim()) { msg($('.myias-quick-msg', box), 'Écrivez d’abord le sujet en quelques mots.', true); return; }
      var nets = acc.length ? acc.map(function (a) { return a.network; }) : ['facebook'];
      busy(btn, true, 'L’IA rédige…');
      api('/generate', 'POST', { source_type: 'idea', idea: ta.value, networks: Array.from(new Set(nets)), goal: 'engagement' }).then(function (r) {
        busy(btn, false);
        if (!r.ok) { msg($('.myias-quick-msg', box), r.message, true); return; }
        box._variants = {};
        Object.keys(r.variants).forEach(function (n) { box._variants[n] = r.variants[n].text; });
        ta.value = r.variants[Object.keys(r.variants)[0]].text;
        msg($('.myias-quick-msg', box), 'Texte adapté à chaque réseau. Vérifiez puis publiez.');
      });
    });
    $('.myias-quick-go', box).addEventListener('click', function () {
      var btn = this, acc = getAcc();
      if (!acc.length) { msg($('.myias-quick-msg', box), 'Choisissez au moins un compte.', true); return; }
      if (!ta.value.trim()) { msg($('.myias-quick-msg', box), 'Le texte est vide.', true); return; }
      var texts = { all: ta.value };
      if (box._variants) { Object.keys(box._variants).forEach(function (n) { texts[n] = box._variants[n]; }); texts[acc[0].network] = ta.value; }
      busy(btn, true);
      api('/posts', 'POST', { accounts: acc.map(function (a) { return a.id; }), texts: texts, media: { images: images }, link: $('.myias-quick-link', box).value, when: $('.myias-quick-when', box).value, cost_minutes: 3 }).then(function (r) {
        busy(btn, false);
        if (!r.ok) { msg($('.myias-quick-msg', box), r.message, true); return; }
        msg($('.myias-quick-msg', box), r.errors && r.errors.length ? 'Problème : ' + r.errors.join(' ; ') : ({ now: 'Publié !', queue: 'Ajouté à la file : publication au meilleur moment.', draft: 'Brouillon enregistré.' })[$('.myias-quick-when', box).value], r.errors && r.errors.length);
        if (!(r.errors && r.errors.length)) { ta.value = ''; images = []; $('.myias-quick-media', box).innerHTML = ''; box._variants = null; }
      });
    });
  }

  /* ---------------------------------------------------------------- Studio */
  function studio() {
    var root = $('#myias-studio');
    if (!root) { return; }
    var state = { src: 'idea', sourceId: +$('#myias-picked').dataset.id || 0, images: [], video: 0, variants: {}, campaign: +root.dataset.campaign || 0 };
    var preNet = root.dataset.net ? [root.dataset.net] : null;
    var getAcc = accountsPicker($('#myias-accounts'), preNet);
    var edit = root.dataset.edit ? JSON.parse(root.dataset.edit) : null;
    if ($('#myias-picked').dataset.type) { state.src = $('#myias-picked').dataset.type; }

    function showSrc(k) {
      state.src = k;
      $$('.myias-seg button', root).forEach(function (b) { b.classList.toggle('is-on', b.dataset.src === k); });
      $('.myias-src-idea', root).hidden = k !== 'idea';
      $('.myias-src-pick', root).hidden = ['post', 'page', 'product'].indexOf(k) < 0;
      $('.myias-src-url', root).hidden = k !== 'url';
      if (['post', 'page', 'product'].indexOf(k) > -1) { search(''); }
    }
    $$('.myias-seg button', root).forEach(function (b) { b.addEventListener('click', function () { showSrc(b.dataset.src); }); });
    var timer;
    function search(q) {
      api('/search?q=' + encodeURIComponent(q)).then(function (r) {
        var items = (r.items || []).filter(function (i) { return i.type === state.src; });
        $('#myias-results').innerHTML = items.length ? items.map(function (i) {
          return '<button type="button"' + (i.id === state.sourceId ? ' class="is-on" aria-pressed="true"' : ' aria-pressed="false"') + ' data-id="' + i.id + '" data-image="' + i.image + '" data-link="' + esc(i.link) + '" data-title="' + esc(i.title) + '" data-thumb="' + esc(i.thumb) + '">' + (i.thumb ? '<img src="' + esc(i.thumb) + '" alt="">' : '<span class="myias-noimg"></span>') + '<span><b>' + esc(i.title) + '</b><small>' + esc(i.date) + '</small></span></button>';
        }).join('') : '<p class="myias-muted">Aucun résultat.</p>';
      });
    }
    var s = $('#myias-search');
    if (s) { s.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { search(s.value); }, 300); }); }
    $('#myias-results').addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b) { return; }
      state.sourceId = +b.dataset.id;
      $$('button', $('#myias-results')).forEach(function (x) { var on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      $('#myias-picked').innerHTML = (b.dataset.thumb ? '<img src="' + esc(b.dataset.thumb) + '" alt="">' : '') + '<b>' + esc(b.dataset.title) + '</b>';
      $('#myias-link').value = b.dataset.link;
      if (+b.dataset.image && !state.images.length) { state.images = [{ id: +b.dataset.image, url: b.dataset.thumb }]; renderMedia(); }
    });
    showSrc(state.src);
    if (state.sourceId) { /* source déjà choisie (lien du conseiller) */ }

    function renderMedia() {
      var aw = $('.myias-alt-wrap', root); if (aw) { aw.hidden = !state.images.length; }
      $('#myias-media-list').innerHTML = state.images.map(function (m, i) { return '<span class="myias-thumb"><img src="' + esc(m.url) + '" alt=""><button type="button" data-i="' + i + '" aria-label="Retirer">×</button></span>'; }).join('') + (state.video ? '<span class="myias-thumb is-video">▶ vidéo<button type="button" data-v="1" aria-label="Retirer">×</button></span>' : '');
    }
    $('#myias-media-list').addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b) { return; }
      if (b.dataset.v) { state.video = 0; state.videoSec = 0; state.videoUrl = ''; } else { state.images.splice(+b.dataset.i, 1); }
      renderMedia(); refreshWarnings(); ttRefresh();
    });
    $('#myias-media').addEventListener('click', function () {
      pickMedia(true, 'image', function (sel) {
        sel.forEach(function (m) { state.images.push({ id: m.id, url: m.sizes && m.sizes.thumbnail ? m.sizes.thumbnail.url : m.url }); });
        var alt = $('#myias-alt'); if (alt && !alt.value && sel[0] && sel[0].alt) { alt.value = sel[0].alt; }
        renderMedia(); refreshWarnings();
      });
    });
    $('#myias-video').addEventListener('click', function () { pickMedia(false, 'video', function (sel) { state.video = sel[0].id; state.videoUrl = sel[0].url || ''; state.videoSec = secs(sel[0].fileLength); renderMedia(); refreshWarnings(); ttRefresh(); }); });
    function secs(t) { if (!t) { return 0; } return String(t).split(':').reduce(function (a, x) { return a * 60 + (+x || 0); }, 0); }

    var when = $('#myias-when');
    when.addEventListener('change', function () { $('.myias-date-wrap', root).hidden = when.value !== 'date'; if (when.value === 'date' && !$('#myias-date').value) { $('#myias-date').value = C.now; } updateSaveLabel(); });
    function updateSaveLabel() { $('#myias-save').textContent = ({ queue: 'Ajouter à la file', now: 'Publier maintenant', date: 'Programmer', draft: 'Enregistrer le brouillon' })[when.value]; }
    updateSaveLabel();

    function goal() { var g = $('input[name=goal]:checked', root); return g ? g.value : 'engagement'; }

    function variantCard(net, v) {
      var n = netOf(net);
      return '<article class="myias-variant" data-net="' + net + '" style="--net:' + n.color + '"><header>' + badge(net, 24) + '<b>' + esc(n.label) + '</b><span class="myias-count"></span><div class="myias-rw"><button type="button" class="button-link myias-rw-toggle">Retoucher ▾</button><div class="myias-rw-menu" hidden>' +
        [['hook', 'Accroche plus forte'], ['shorter', 'Plus court'], ['longer', 'Plus développé'], ['sales', 'Plus vendeur'], ['fun', 'Plus léger'], ['pro', 'Plus professionnel'], ['emojis', 'Ajouter des émojis'], ['hashtag', 'Meilleurs #'], ['fix', 'Corriger les fautes'], ['en', 'En anglais'], ['es', 'En espagnol']].map(function (x) { return '<button type="button" data-how="' + x[0] + '">' + x[1] + '</button>'; }).join('') +
        '</div></div><button type="button" class="button-link myias-vremove" aria-label="Retirer">×</button></header><textarea rows="7">' + esc(v.text || '') + '</textarea>' +
        ((net === 'pinterest' || net === 'youtube' || net === 'linkedin') ? '<input type="text" class="myias-vtitle" placeholder="Titre" value="' + esc(v.title || '') + '">' : '') +
        (net === 'tiktok' ? '<div class="myias-tt"><p class="myias-muted">Chargement du compte TikTok…</p></div>' : '') +
        '<div class="myias-seo"><span class="myias-seo-score"></span><span class="myias-seo-tips"></span><button type="button" class="button-link myias-seo-go">🔎 Optimiser pour la recherche</button></div><div class="myias-seo-out" hidden></div>' +
        '<p class="myias-warn"></p></article>';
    }
    function renderVariants(vars) {
      var keys = Object.keys(vars);
      $('#myias-variants').innerHTML = keys.length ? keys.map(function (k) { return variantCard(k, vars[k]); }).join('') : '<p class="myias-empty">Aucun réseau choisi.</p>';
      $$('.myias-variant textarea', root).forEach(function (t) { t.addEventListener('input', function () { refreshWarnings(); ttPrev(); }); });
      refreshWarnings();
      ttLoad();
    }

    /* Panneau TikTok : choix exigés par TikTok avant chaque publication (aucune valeur imposée). */
    var tt = { creator: null, account: 0, opts: null };
    function ttAccount() {
      if (edit) { return edit.network === 'tiktok' ? edit.account : 0; }
      var a = getAcc().filter(function (x) { return x.network === 'tiktok'; })[0];
      return a ? a.id : 0;
    }
    function ttLoad() {
      var box = $('.myias-tt', root);
      if (!box) { return; }
      var id = ttAccount();
      if (!id) { box.innerHTML = '<p class="myias-muted">Cochez un compte TikTok (étape 3) pour régler la publication.</p>'; return; }
      if (tt.creator && tt.account === id) { ttRender(); return; }
      api('/tiktok/creator?account=' + id).then(function (r) {
        if (!r.ok) { box.innerHTML = '<p class="is-bad">' + esc(r.message) + '</p>'; tt.creator = null; return; }
        tt.creator = r.creator; tt.account = id; ttRender();
      });
    }
    function ttRender() {
      var box = $('.myias-tt', root), c = tt.creator;
      if (!box || !c) { return; }
      var o = tt.opts || {}, photo = !state.video;
      var inter = [['comment', 'Commentaires'], ['duet', 'Duo'], ['stitch', 'Stitch']].filter(function (x) { return !photo || x[0] === 'comment'; });
      box.innerHTML = '<p class="myias-tt-who">' + (c.avatar ? '<img src="' + esc(c.avatar) + '" alt="">' : '') + 'Publié sur <b>' + esc(c.nickname || c.username) + '</b>' + (c.username ? ' <small>@' + esc(c.username) + '</small>' : '') + '</p>' +
        '<div class="myias-tt-mode"><label class="myias-check"><input type="radio" name="myias-tt-mode" value="direct"' + (o.mode !== 'draft' ? ' checked' : '') + '> <span><b>Publier directement</b> sur TikTok</span></label>' +
        '<label class="myias-check"><input type="radio" name="myias-tt-mode" value="draft"' + (o.mode === 'draft' ? ' checked' : '') + '> <span><b>Envoyer dans mes brouillons TikTok</b> — vous terminez dans l’application (musique, confidentialité, publication)</span></label></div>' +
        '<div class="myias-tt-direct">' +
        '<label>Qui peut voir cette publication ?<select class="myias-tt-privacy"><option value="">— Choisir —</option>' + c.privacy.map(function (p) { return '<option value="' + p.value + '"' + (o.privacy === p.value ? ' selected' : '') + '>' + esc(p.label) + '</option>'; }).join('') + '</select></label>' +
        '<div class="myias-tt-inter"><span>Autoriser :</span>' + inter.map(function (x) { var off = !c[x[0]]; return '<label class="myias-check' + (off ? ' is-off' : '') + '"' + (off ? ' title="Désactivé dans les paramètres de votre compte TikTok"' : '') + '><input type="checkbox" class="myias-tt-' + x[0] + '"' + (off ? ' disabled' : (o[x[0]] ? ' checked' : '')) + '> ' + x[1] + '</label>'; }).join('') + '</div>' +
        '<label class="myias-check"><input type="checkbox" class="myias-tt-commercial"' + (o.own_brand || o.branded ? ' checked' : '') + '><span>Divulguer un contenu commercial <small>(promotion d’une marque, d’un produit ou d’un service)</small></span></label>' +
        '<div class="myias-tt-com"' + (o.own_brand || o.branded ? '' : ' hidden') + '><label class="myias-check"><input type="checkbox" class="myias-tt-own"' + (o.own_brand ? ' checked' : '') + '><span><b>Votre marque</b> — vous faites la promotion de vous-même ou de votre entreprise</span></label>' +
        '<label class="myias-check"><input type="checkbox" class="myias-tt-branded"' + (o.branded ? ' checked' : '') + '><span><b>Contenu de marque</b> — vous faites la promotion d’une autre marque ou d’un tiers</span></label><p class="myias-tt-label"></p></div>' +
        '<div class="myias-tt-prev"><b>Aperçu de la publication TikTok</b><div class="myias-tt-prev-in"></div></div>' +
        '<p class="myias-tt-consent"></p></div><p class="myias-tt-warn is-bad"></p>' +
        '<p class="myias-muted myias-tt-after"></p>';
      ttRefresh();
    }
    function ttRead() {
      var box = $('.myias-tt', root);
      if (!box || !tt.creator) { return null; }
      var v = function (k) { var i = $('.myias-tt-' + k, box); return !!(i && i.checked && !i.disabled); };
      var com = v('commercial'), m = $('input[name="myias-tt-mode"]:checked', box);
      return { mode: m && m.value === 'draft' ? 'draft' : 'direct', privacy: $('.myias-tt-privacy', box).value, comment: v('comment'), duet: v('duet'), stitch: v('stitch'), own_brand: com && v('own'), branded: com && v('branded') };
    }
    function ttRefresh() {
      var box = $('.myias-tt', root);
      if (!box || !tt.creator) { return; }
      // Duo et Stitch n'existent que pour les vidéos : on redessine si le type de média change.
      var photo = !state.video, hasDuet = !!$('.myias-tt-duet', box);
      if (photo === hasDuet) { tt.opts = ttRead(); ttRender(); return; }
      var o = ttRead(), sel = $('.myias-tt-privacy', box), com = $('.myias-tt-commercial', box).checked, draft = o.mode === 'draft';
      $('.myias-tt-direct', box).hidden = draft;
      $('.myias-tt-after', box).textContent = draft ? 'TikTok vous enverra une notification : ouvrez l’application TikTok pour retrouver le brouillon, choisir la musique et la confidentialité, puis publier.' : 'Après la publication, TikTok peut mettre quelques minutes à traiter le contenu avant qu’il apparaisse sur le profil.';
      $('.myias-tt-com', box).hidden = !com;
      var priv = $('option[value="SELF_ONLY"]', sel), brNo = 'La visibilité d’un contenu de marque ne peut pas être privée.';
      if (priv) {
        priv.disabled = o.branded;
        priv.title = o.branded ? brNo : '';
        priv.textContent = o.branded ? 'Moi uniquement (impossible pour un contenu de marque)' : 'Moi uniquement (privé)';
        if (o.branded && sel.value === 'SELF_ONLY') { sel.value = ''; }
      }
      // « Moi uniquement » choisi : « Contenu de marque » est désactivé, avec la raison (règles TikTok).
      var br = $('.myias-tt-branded', box), brWrap = br && br.closest('label');
      if (br) {
        var selfOnly = sel.value === 'SELF_ONLY';
        br.disabled = selfOnly;
        if (selfOnly) { br.checked = false; }
        brWrap.classList.toggle('is-off', selfOnly);
        brWrap.title = selfOnly ? brNo : '';
        o = ttRead();
      }
      $('.myias-tt-brnote', box) || $('.myias-tt-com', box).insertAdjacentHTML('beforeend', '<p class="myias-muted myias-tt-brnote"></p>');
      $('.myias-tt-brnote', box).textContent = br && br.disabled ? brNo + ' Choisissez une autre visibilité pour le déclarer.' : '';
      $('.myias-tt-label', box).textContent = o.branded ? 'Votre publication sera libellée « Partenariat rémunéré ».' : (o.own_brand ? 'Votre publication sera libellée « Contenu promotionnel ».' : '');
      $('.myias-tt-consent', box).innerHTML = 'En publiant, vous acceptez ' + (o.branded ? 'la <a href="https://www.tiktok.com/legal/page/global/bc-policy/fr" target="_blank" rel="noopener">Politique relative au contenu de marque</a> et ' : '') + 'la <a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/fr" target="_blank" rel="noopener">Confirmation d’utilisation de la musique</a> de TikTok.';
      $('.myias-tt-warn', box).textContent = ttProblem() || '';
      var bar = $('.myias-tt-consent-bar', root);
      if (bar) { bar.hidden = draft; bar.innerHTML = draft ? '' : 'TikTok : ' + $('.myias-tt-consent', box).innerHTML; }
      ttPrev();
      ttGate();
    }
    /* Aperçu : média et texte exactement tels qu'ils partiront sur TikTok. */
    function ttPrev() {
      var box = $('.myias-tt', root), out = box && $('.myias-tt-prev-in', box);
      if (!out) { return; }
      var ta = $('.myias-variant[data-net="tiktok"] textarea', root), txt = ta ? ta.value : '';
      var media = state.video ? (state.videoUrl ? '<video src="' + esc(state.videoUrl) + '" controls muted playsinline preload="metadata"></video>' : '<span class="myias-thumb is-video">▶ vidéo</span>')
        : state.images.slice(0, 4).map(function (m) { return '<img src="' + esc(m.url) + '" alt="">'; }).join('');
      out.innerHTML = (media ? '<div class="myias-tt-prev-media">' + media + '</div>' : '<p class="myias-muted">Aucune image ni vidéo choisie.</p>') + '<p class="myias-tt-prev-text">' + esc(txt) + '</p>';
    }
    /* Contenu commercial activé sans choix : le bouton reste désactivé (règles TikTok). */
    function ttGate() {
      var btn = $('#myias-save'), barEl = $('.myias-save-bar', root), box = $('.myias-tt', root), o = box && tt.creator ? ttRead() : null;
      var bad = !!(o && o.mode !== 'draft' && $('.myias-tt-commercial', box).checked && !o.own_brand && !o.branded);
      var why = 'Vous devez indiquer si votre contenu fait la promotion de vous-même, d’un tiers, ou des deux.';
      if (btn) { btn.disabled = bad; btn.title = bad ? why : ''; }
      if (barEl) { barEl.title = bad ? why : ''; }
      var bar = $('.myias-tt-consent-bar', root);
      if (bar && !box) { bar.hidden = true; bar.innerHTML = ''; }
    }
    function ttProblem() {
      var o = ttRead();
      if (!o) { return $('.myias-tt', root) ? 'Le compte TikTok n’est pas encore chargé.' : ''; }
      if (state.video && tt.creator.max_sec && state.videoSec > tt.creator.max_sec) { return 'Vidéo trop longue pour ce compte TikTok (' + tt.creator.max_sec + ' s au plus).'; }
      if (o.mode === 'draft') { return ''; }
      if ($('.myias-tt-commercial', root).checked && !o.own_brand && !o.branded) { return 'Indiquez si vous faites la promotion de votre marque, d’un tiers, ou des deux.'; }
      if (!o.privacy) { return 'Choisissez qui peut voir la publication TikTok.'; }
      return '';
    }
    root.addEventListener('change', function (e) { if (e.target.closest('.myias-tt')) { ttRefresh(); } });
    $('#myias-accounts').addEventListener('change', function () { if ($('.myias-tt', root)) { tt.creator = null; ttLoad(); } });
    function refreshWarnings() {
      $$('.myias-variant', root).forEach(function (card) {
        var n = netOf(card.dataset.net), t = $('textarea', card).value, len = t.length, w = [];
        $('.myias-count', card).textContent = len + ' / ' + n.limit;
        $('.myias-count', card).className = 'myias-count' + (len > n.limit ? ' is-bad' : '');
        if (n.needs === 'image' && !state.images.length && !state.video) { w.push('Une image est obligatoire sur ' + n.label + '.'); }
        if (n.needs === 'video' && !state.video) { w.push('Une vidéo est obligatoire sur ' + n.label + '.'); }
        if (len > n.limit) { w.push('Texte trop long : il sera coupé.'); }
        if (!n.links && $('#myias-link').value) { w.push('Lien non cliquable sur ' + n.label + ' : pensez au « lien en bio ».'); }
        $('.myias-warn', card).textContent = w.join(' ');
        seoScore(card);
      });
    }
    /* SEO social : note de trouvabilité (calculée ici, sans IA). */
    function fold(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function seoScore(card) {
      var box = $('.myias-seo', card); if (!box) { return; }
      var S = C.seo || { keywords: [], nets: {} }, net = card.dataset.net, n = S.nets[net] || {}, t = $('textarea', card).value, ft = fold(t);
      var kws = (S.keywords || []).map(fold).filter(Boolean), tips = [], pts = 0, max = 0;
      if (!t.trim()) { $('.myias-seo-score', box).textContent = ''; $('.myias-seo-tips', box).textContent = ''; return; }
      if (!kws.length) { $('.myias-seo-score', box).innerHTML = '<span class="myias-tag is-muted">Recherche</span>'; $('.myias-seo-tips', box).innerHTML = 'Ajoutez vos mots-clés de recherche dans <a href="' + esc((C.urls && C.urls.brand) || '#') + '">Marque et ton</a>.'; return; }
      var found = kws.filter(function (k) { return ft.indexOf(k) > -1; }), head = fold(t.split('\n')[0].slice(0, 125));
      max += 40; if (found.length) { pts += 40; } else { tips.push('aucun de vos mots-clés (ex. « ' + S.keywords[0] + ' »)'); }
      max += 20; if (kws.some(function (k) { return head.indexOf(k) > -1; })) { pts += 20; } else if (found.length) { tips.push('mot-clé à placer dans la première phrase'); }
      var tags = (t.match(/#[\w\u00C0-\u017F]+/g) || []).length, lim = n.tags || 0;
      max += 15; if (lim ? (tags >= 1 && tags <= lim) : !tags) { pts += 15; } else if (lim && !tags) { tips.push('1 à ' + lim + ' # précis'); } else { tips.push(lim ? 'trop de # (' + lim + ' au plus)' : 'pas de # sur ce réseau'); }
      if (n.alt && state.images.length) { max += 15; if (($('#myias-alt') || {}).value) { pts += 15; } else { tips.push('texte alternatif de l’image'); } }
      var tt = $('.myias-vtitle', card);
      if (tt) { max += 10; if (kws.some(function (k) { return fold(tt.value).indexOf(k) > -1; })) { pts += 10; } else { tips.push('mot-clé dans le titre'); } } else { max += 10; if (t.length >= 60) { pts += 10; } else { tips.push('texte un peu court pour être trouvé'); } }
      var stuffed = kws.some(function (k) { return ft.split(k).length - 1 > 3; }); if (stuffed) { pts = Math.max(0, pts - 20); tips.push('mot-clé trop répété'); }
      var sc = Math.round(pts * 100 / max), cls = sc >= 75 ? 'is-fort' : (sc >= 45 ? 'is-moyen' : 'is-bad');
      $('.myias-seo-score', box).innerHTML = '<span class="myias-tag ' + cls + '" title="' + esc(n.tip || '') + '">Recherche ' + sc + '/100</span>';
      $('.myias-seo-tips', box).textContent = tips.length ? 'À améliorer : ' + tips.slice(0, 3).join(' · ') + '.' : 'Bien optimisé pour la recherche.';
    }
    $('#myias-link').addEventListener('input', refreshWarnings);
    $('#myias-alt').addEventListener('input', refreshWarnings);
    $('#myias-variants').addEventListener('input', function (e) { if (e.target.classList.contains('myias-vtitle')) { refreshWarnings(); } });
    $('#myias-variants').addEventListener('click', function (e) {
      var card = e.target.closest('.myias-variant');
      if (!card) { return; }
      if (e.target.closest('.myias-vremove')) { card.remove(); ttGate(); return; }
      if (e.target.closest('.myias-rw-toggle')) { var m = $('.myias-rw-menu', card); m.hidden = !m.hidden; return; }
      if (e.target.closest('.myias-seo-go')) {
        var ta0 = $('textarea', card), out = $('.myias-seo-out', card), go = e.target.closest('.myias-seo-go');
        ta0.classList.add('is-busy'); go.disabled = true;
        api('/seo/optimize', 'POST', { text: ta0.value, network: card.dataset.net, video: !!state.video, images: state.images.length > 0 }).then(function (r) {
          ta0.classList.remove('is-busy'); go.disabled = false;
          if (!r.ok) { $('.myias-warn', card).textContent = r.message; return; }
          var s = r.seo, alt = $('#myias-alt');
          ta0.value = s.text;
          if (alt && s.alt && !alt.value) { alt.value = s.alt; }
          out.innerHTML = (s.keywords.length ? '<p><b>Mots-clés :</b> ' + esc(s.keywords.join(', ')) + '</p>' : '') + (s.spoken ? '<p><b>À dire dans les 3 premières secondes :</b> « ' + esc(s.spoken) + ' »</p>' : '') + (s.onscreen ? '<p><b>Texte à l’écran :</b> ' + esc(s.onscreen) + '</p>' : '') + (s.alt && alt && alt.value !== s.alt ? '<p><b>Texte alternatif proposé :</b> ' + esc(s.alt) + ' <button type="button" class="button-link myias-seo-alt" data-alt="' + esc(s.alt) + '">Utiliser</button></p>' : '') + (s.tip ? '<p class="myias-muted">' + esc(s.tip) + '</p>' : '');
          out.hidden = !out.innerHTML;
          refreshWarnings();
        });
        return;
      }
      if (e.target.closest('.myias-seo-alt')) { $('#myias-alt').value = e.target.closest('.myias-seo-alt').dataset.alt; refreshWarnings(); return; }
      var how = e.target.closest('[data-how]');
      if (how) {
        $('.myias-rw-menu', card).hidden = true;
        var ta = $('textarea', card);
        ta.classList.add('is-busy');
        api('/rewrite', 'POST', { text: ta.value, how: how.dataset.how, network: card.dataset.net }).then(function (r) {
          ta.classList.remove('is-busy');
          if (r.ok) { ta.value = r.text; refreshWarnings(); } else { $('.myias-warn', card).textContent = r.message; }
        });
      }
    });

    function selectedNets() { return Array.from(new Set(getAcc().map(function (a) { return a.network; }))); }

    $('#myias-gen').addEventListener('click', function () {
      var btn = this, nets = selectedNets();
      if (!nets.length) { nets = C.accounts.length ? [] : ['facebook', 'instagram', 'linkedin']; }
      if (!nets.length) { msg($('.myias-gen-msg', root), 'Cochez au moins un compte.', true); return; }
      var body = { source_type: state.src, source_id: state.sourceId, url: $('#myias-url').value, idea: $('#myias-idea').value, networks: nets, goal: goal(), tone: $('#myias-tone').value, extra: $('#myias-extra').value };
      if (state.src === 'idea' && !body.idea.trim()) { msg($('.myias-gen-msg', root), 'Décrivez le sujet en quelques mots.', true); return; }
      if (['post', 'page', 'product'].indexOf(state.src) > -1 && !state.sourceId) { msg($('.myias-gen-msg', root), 'Choisissez un contenu dans la liste.', true); return; }
      busy(btn, true, 'L’IA rédige pour ' + nets.length + ' réseau' + (nets.length > 1 ? 'x' : '') + '…');
      msg($('.myias-gen-msg', root), '');
      api('/generate', 'POST', body).then(function (r) {
        busy(btn, false);
        if (!r.ok) { msg($('.myias-gen-msg', root), r.message, true); return; }
        state.variants = r.variants;
        state.imagePrompt = r.image_prompt || ''; state.imageTip = r.image_tip || ''; imgPrefill(true);
        imgAuto();
        $('.myias-angle', root).textContent = (r.angle ? 'Angle : ' + r.angle : '') + (r.image_tip ? ' — Visuel conseillé : ' + r.image_tip : '');
        if (r.source && r.source.link && !$('#myias-link').value) { $('#myias-link').value = r.source.link; }
        if (r.source && r.source.image && !state.images.length) { state.images = [{ id: r.source.image, url: '' }]; renderMedia(); }
        renderVariants(r.variants);
        if (C.aiLeft > 0) { C.aiLeft--; aiLeft(); }
      });
    });
    $('#myias-manual').addEventListener('click', function () {
      var nets = selectedNets(), vars = {};
      if (!nets.length) { msg($('.myias-gen-msg', root), 'Cochez au moins un compte.', true); return; }
      var base = $('#myias-idea').value;
      nets.forEach(function (n) { vars[n] = { text: (state.variants[n] && state.variants[n].text) || base }; });
      renderVariants(vars);
    });
    function aiLeft() { var el = $('.myias-ai-left', root); if (el) { el.textContent = C.aiLeft >= 0 ? C.aiLeft + ' génération(s) d’IA restante(s) ce mois-ci (formule gratuite).' : ''; } }
    aiLeft();

    // Idées.
    var ideasBtn = $('#myias-ideas');
    if (ideasBtn) {
      ideasBtn.addEventListener('click', function () {
        busy(ideasBtn, true, 'Recherche d’idées…');
        api('/ideas', 'POST', {}).then(function (r) {
          busy(ideasBtn, false);
          if (!r.ok) { $('#myias-ideas-list').innerHTML = '<p class="is-bad">' + esc(r.message) + '</p>'; return; }
          $('#myias-ideas-list').innerHTML = '<ul class="myias-idea-list">' + r.ideas.map(function (i) { return '<li><b>' + esc(i.title) + '</b> <small>' + esc((i.format || '') + (i.when ? ' · ' + i.when : '')) + '</small><br><span>' + esc(i.why || '') + '</span> <a href="#" class="myias-use-idea" data-idea="' + esc(i.title) + '" data-goal="' + esc(i.goal || '') + '" data-source="' + (+i.source_id || 0) + '">Utiliser</a></li>'; }).join('') + '</ul>';
        });
      });
    }
    root.addEventListener('click', function (e) {
      var a = e.target.closest('.myias-use-idea');
      if (!a) { return; }
      e.preventDefault();
      showSrc('idea');
      $('#myias-idea').value = a.dataset.idea;
      var g = $('input[name=goal][value="' + a.dataset.goal + '"]', root);
      if (g) { g.checked = true; }
      if (+a.dataset.source) { state.sourceId = +a.dataset.source; $('#myias-extra').value = 'Appuie-toi sur le contenu n° ' + a.dataset.source + ' du site.'; }
      $('#myias-idea').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    // Enregistrer.
    $('#myias-save').addEventListener('click', function () {
      var btn = this, cards = $$('.myias-variant', root), acc = getAcc();
      if (!cards.length) { msg($('.myias-save-msg', root), 'Rédigez d’abord les publications (IA ou « Écrire moi-même »).', true); return; }
      var texts = {}, title = '';
      cards.forEach(function (c) { texts[c.dataset.net] = $('textarea', c).value; var t = $('.myias-vtitle', c); if (t && t.value && !title) { title = t.value; } });
      var accounts = acc.filter(function (a) { return texts[a.network] !== undefined; }).map(function (a) { return a.id; });
      if (edit) { accounts = [edit.account]; }
      if (!accounts.length) { msg($('.myias-save-msg', root), 'Cochez les comptes correspondant aux publications.', true); return; }
      if (!state.images.length && !state.video) {
        var needImg = cards.map(function (c) { return netOf(c.dataset.net); }).filter(function (n) { return n.needs === 'image'; }).map(function (n) { return n.label; });
        if (needImg.length) {
          msg($('.myias-save-msg', root), needImg.join(', ') + ' : une image est obligatoire. ' + (C.img && C.img.ready ? 'Créez-la avec l’IA ci-dessus (ou choisissez-en une), puis ajoutez à la file.' : 'Choisissez une image, puis ajoutez à la file.'), true);
          if (C.img && C.img.ready && imgBox) { imgOpen(); imgBox.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
          return;
        }
      }
      var w = when.value === 'date' ? $('#myias-date').value.replace('T', ' ') : when.value;
      if ($('.myias-tt', root) && (texts.tiktok !== undefined)) {
        var ttp = ttProblem();
        if (ttp) { msg($('.myias-save-msg', root), 'TikTok : ' + ttp, true); $('.myias-tt', root).scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
      }
      var ttOpts = ttRead();
      var body = {
        accounts: accounts, texts: texts, media: { images: state.images.map(function (m) { return m.id || m.url; }), video: state.video, tiktok: ttOpts || undefined, ai_media: $('#myias-aimedia').checked ? 1 : 0 }, link: $('#myias-link').value, title: title, alt: $('#myias-alt').value,
        when: w, source_type: state.src === 'idea' ? (state.sourceId ? 'post' : 'idea') : state.src, source_id: state.sourceId, goal: goal(), campaign_id: +$('#myias-campaign').value,
        cost_minutes: +$('#myias-cost').value || 0, ad_spend: +$('#myias-ad').value || 0, recycle: $('#myias-recycle').checked ? 1 : 0, ai: Object.keys(state.variants).length ? 1 : 0
      };
      busy(btn, true);
      var req = edit ? api('/posts/' + edit.id, 'POST', { content: texts[edit.network] !== undefined ? texts[edit.network] : texts[Object.keys(texts)[0]], link: body.link, media: { images: body.media.images, video: body.media.video, title: title, alt: body.alt, tiktok: ttOpts || undefined, ai_media: body.media.ai_media }, when: w, campaign_id: body.campaign_id, cost_minutes: body.cost_minutes, ad_spend: body.ad_spend, recycle: body.recycle }) : api('/posts', 'POST', body);
      req.then(function (r) {
        busy(btn, false);
        if (!r.ok) { msg($('.myias-save-msg', root), r.message, true); return; }
        if (r.errors && r.errors.length) { msg($('.myias-save-msg', root), 'Problème : ' + r.errors.join(' ; '), true); return; }
        var ttNote = texts.tiktok !== undefined && ttOpts && ttOpts.mode !== 'draft' ? ' — TikTok peut mettre quelques minutes à traiter la publication avant qu’elle apparaisse sur le profil (état suivi dans « Publications »).' : '';
        msg($('.myias-save-msg', root), (({ queue: 'Ajouté à la file ✓', now: 'Publié ✓', draft: 'Brouillon enregistré ✓' })[w] || 'Programmé ✓') + ttNote);
        setTimeout(function () { window.location.href = C.urls.calendar; }, 900);
      });
    });

    // Modification d'une publication existante.
    if (edit) {
      var vars = {}; vars[edit.network] = { text: edit.text, title: (edit.media && edit.media.title) || '' };
      tt.opts = (edit.media && edit.media.tiktok) || null;
      renderVariants(vars);
      $('#myias-link').value = edit.link || '';
      (edit.media.images || []).forEach(function (m) { state.images.push({ id: m, url: typeof m === 'number' ? '' : m }); });
      state.video = edit.media.video || 0;
      $('#myias-alt').value = edit.media.alt || '';
      $('#myias-aimedia').checked = !!edit.media.ai_media;
      renderMedia();
      if (edit.status === 'scheduled') { when.value = 'date'; $('.myias-date-wrap', root).hidden = false; $('#myias-date').value = edit.date + 'T' + edit.time; } else { when.value = 'draft'; }
      updateSaveLabel();
      $('#myias-accounts').innerHTML = '<p>' + badge(edit.network) + ' ' + esc(netOf(edit.network).label) + '</p>';
    }

    /* ---------------------------------------------------------------- Image créée par l'IA */
    var IMG = C.img || {};
    var imgBox = $('#myias-imgai');
    function imgFormatFor(nets) {
      if (nets.indexOf('pinterest') > -1) { return '2:3'; }
      if (nets.indexOf('instagram') > -1 || nets.indexOf('facebook') > -1 || nets.indexOf('threads') > -1) { return '4:5'; }
      if (nets.length && nets.every(function (n) { return ['tiktok', 'youtube'].indexOf(n) > -1; })) { return '9:16'; }
      if (nets.length && nets.every(function (n) { return ['linkedin', 'x', 'google', 'bluesky', 'mastodon'].indexOf(n) > -1; })) { return '16:9'; }
      return '1:1';
    }
    function imgLeft() {
      var el = imgBox && $('.myias-img-left', imgBox);
      if (!el) { return; }
      el.textContent = IMG.left < 0 ? '' : (IMG.left > 0 ? IMG.left + ' image' + (IMG.left > 1 ? 's' : '') + ' par l’IA restante' + (IMG.left > 1 ? 's' : '') + ' ce mois-ci (illimité avec Pro)' : 'Images par l’IA du mois épuisées : MyIASocial Pro les rend illimitées.');
    }
    function imgPrefill(fromAi) {
      if (!imgBox || !IMG.ready) { return; }
      var p = $('#myias-img-prompt');
      if (p && (!p.value.trim() || (fromAi && p.dataset.auto === '1')) && (state.imagePrompt || state.imageTip)) { p.value = state.imagePrompt || state.imageTip; p.dataset.auto = '1'; }
      var f = $('#myias-img-format');
      if (f && !f.dataset.touched) { f.value = imgFormatFor(selectedNets()); }
      var rw = $('.myias-img-refwrap', imgBox);
      if (rw) { var ok = state.images.length && typeof state.images[0].id === 'number' && state.images[0].id > 0; rw.hidden = !ok; if (!ok) { $('#myias-img-ref').checked = false; } }
    }
    function imgOpen() {
      if (!imgBox) { return; }
      imgBox.hidden = false;
      var who = $('.myias-imgai-who', imgBox); if (who) { who.textContent = IMG.provider ? 'avec ' + IMG.provider : ''; }
      imgPrefill(false); imgLeft();
    }
    /* Après « Rédiger avec l'IA » : l'image est créée tout de suite si la case est cochée (et qu'aucune image n'est choisie). */
    function imgAuto() {
      var auto = $('#myias-img-auto'), go = $('#myias-img-go');
      if (!auto || !auto.checked || !IMG.ready || !go || state.images.length || state.video) { return; }
      if (IMG.left === 0) { imgOpen(); imgLeft(); return; }
      imgOpen();
      if ($('#myias-img-prompt').value.trim()) { go.click(); }
    }
    function firstText() {
      var t = '';
      $$('.myias-variant textarea', root).some(function (x) { t = x.value.trim(); return !!t; });
      return t || ($('#myias-idea') ? $('#myias-idea').value : '');
    }
    if (imgBox) {
      $('#myias-img-open').addEventListener('click', function () {
        if (imgBox.hidden) { imgOpen(); var p = $('#myias-img-prompt'); if (p) { p.focus(); } } else { imgBox.hidden = true; }
      });
      var auto = $('#myias-img-auto');
      if (auto) {
        try { if (window.localStorage.getItem('myias_img_auto') === '0') { auto.checked = false; } } catch (e) { /* stockage indisponible */ }
        auto.addEventListener('change', function () { try { window.localStorage.setItem('myias_img_auto', auto.checked ? '1' : '0'); } catch (e) { /* idem */ } });
      }
      $('.myias-imgai-x', imgBox).addEventListener('click', function () { imgBox.hidden = true; });
      var fmt = $('#myias-img-format'); if (fmt) { fmt.addEventListener('change', function () { fmt.dataset.touched = '1'; }); }
      var pr = $('#myias-img-prompt'); if (pr) { pr.addEventListener('input', function () { pr.dataset.auto = ''; }); }
      var sug = $('#myias-img-suggest');
      if (sug) {
        sug.addEventListener('click', function () {
          var b = this, m = $('.myias-img-msg', imgBox);
          busy(b, true, 'L’IA imagine le visuel…'); msg(m, '');
          api('/image/prompt', 'POST', { text: firstText(), tip: state.imageTip || '' }).then(function (r) {
            busy(b, false);
            if (!r.ok) { msg(m, r.message, true); return; }
            pr.value = r.prompt; pr.dataset.auto = '';
          });
        });
      }
      var go = $('#myias-img-go');
      if (go) {
        go.addEventListener('click', function () {
          var b = this, m = $('.myias-img-msg', imgBox), res = $('.myias-img-result', imgBox);
          if (!pr.value.trim()) { msg(m, 'Décrivez l’image (ou cliquez sur « Proposer une description »).', true); return; }
          var ref = $('#myias-img-ref'), useRef = ref && ref.checked && state.images.length && typeof state.images[0].id === 'number';
          busy(b, true, 'Création de l’image… (jusqu’à une minute)'); msg(m, '');
          api('/image', 'POST', { prompt: pr.value, format: $('#myias-img-format').value, style: $('#myias-img-style').value, notext: $('#myias-img-notext').checked, ref: useRef ? state.images[0].id : 0, alt: $('#myias-alt') ? $('#myias-alt').value : '' }).then(function (r) {
            busy(b, false);
            if (!r.ok) { msg(m, r.message, true); return; }
            state.images.push({ id: r.id, url: r.thumb, ai: true });
            var am = $('#myias-aimedia'); if (am) { am.checked = true; }
            var alt = $('#myias-alt'); if (alt && !alt.value.trim()) { alt.value = pr.value.slice(0, 240); }
            renderMedia(); refreshWarnings(); imgPrefill(false);
            if (typeof r.left === 'number') { IMG.left = r.left; imgLeft(); }
            res.hidden = false;
            res.innerHTML = '<img src="' + esc(r.url) + '" alt=""><div><b>Image ajoutée à la publication.</b><p class="myias-muted">' + esc(r.provider + ' · ' + r.model) + (r.used_ref ? ' · à partir de votre image' : '') + '. Elle est dans la médiathèque. Pas convaincu ? Modifiez la description ou le style, puis recréez-la (retirez l’ancienne avec ×).</p></div>';
            b.textContent = 'Créer une autre version';
          });
        });
      }
    }

  }

  /* ---------------------------------------------------------------- Calendrier */
  function calendar() {
    var root = $('#myias-cal');
    if (!root) { return; }
    var cur = new Date(C.today + 'T12:00:00'), data = { posts: [], events: [] };
    var grid = $('.myias-cal-grid', root), filter = $('select[name=net]', root);
    function ym(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); }
    function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function load() {
      $('.myias-cal-title', root).textContent = C.months[cur.getMonth()] + ' ' + cur.getFullYear();
      grid.classList.add('is-loading');
      api('/calendar?month=' + ym(cur)).then(function (r) { grid.classList.remove('is-loading'); data = r; draw(); });
    }
    function draw() {
      var first = new Date(cur.getFullYear(), cur.getMonth(), 1), start = new Date(first);
      var shift = (first.getDay() + 6) % 7; start.setDate(1 - shift);
      var html = C.days.map(function (d) { return '<div class="myias-cal-dow">' + d + '</div>'; }).join('');
      var net = filter ? filter.value : '';
      for (var i = 0; i < 42; i++) {
        var d = new Date(start); d.setDate(start.getDate() + i);
        var key = iso(d), out = d.getMonth() !== cur.getMonth(), past = key < C.today;
        var ev = (data.events || []).filter(function (e) { return e.date === key; });
        var posts = (data.posts || []).filter(function (p) { return p.date === key && (!net || p.network === net); });
        html += '<div class="myias-cal-day' + (out ? ' is-out' : '') + (key === C.today ? ' is-today' : '') + (past ? ' is-past' : '') + '" data-date="' + key + '"><div class="myias-cal-num">' + d.getDate() + (past ? '' : '<a href="' + C.urls.studio + '&when=' + key + '" class="myias-cal-add" title="Nouvelle publication">+</a>') + '</div>' +
          ev.map(function (e) { return '<div class="myias-cal-ev" title="' + esc(e.label) + '">★ ' + esc(e.label) + '</div>'; }).join('') +
          posts.map(function (p) { return '<div class="myias-cal-post is-' + p.status + '" draggable="' + (p.status === 'published' ? 'false' : 'true') + '" data-id="' + p.id + '" style="--net:' + p.color + '">' + badge(p.network, 16) + '<time>' + p.time + '</time><span>' + esc(p.excerpt) + '</span></div>'; }).join('') + '</div>';
      }
      grid.innerHTML = html;
    }
    $$('[data-nav]', root).forEach(function (b) {
      b.addEventListener('click', function () {
        var n = +b.dataset.nav;
        if (n === 0) { cur = new Date(C.today + 'T12:00:00'); } else { cur.setMonth(cur.getMonth() + n); }
        load();
      });
    });
    if (filter) { filter.addEventListener('change', draw); }
    var dragId = 0;
    grid.addEventListener('dragstart', function (e) { var p = e.target.closest('.myias-cal-post'); if (p) { dragId = +p.dataset.id; e.dataTransfer.effectAllowed = 'move'; } });
    grid.addEventListener('dragover', function (e) { var d = e.target.closest('.myias-cal-day'); if (d && dragId && !d.classList.contains('is-past')) { e.preventDefault(); d.classList.add('is-drop'); } });
    grid.addEventListener('dragleave', function (e) { var d = e.target.closest('.myias-cal-day'); if (d) { d.classList.remove('is-drop'); } });
    grid.addEventListener('drop', function (e) {
      var d = e.target.closest('.myias-cal-day');
      if (!d || !dragId) { return; }
      e.preventDefault(); d.classList.remove('is-drop');
      api('/posts/' + dragId + '/move', 'POST', { date: d.dataset.date }).then(function (r) { if (!r.ok) { alertBox(r.message); } load(); });
      dragId = 0;
    });
    grid.addEventListener('click', function (e) { var p = e.target.closest('.myias-cal-post'); if (p) { openPanel(+p.dataset.id); } });

    var panel = $('#myias-panel');
    function alertBox(t) { var n = document.createElement('div'); n.className = 'myias-toast'; n.textContent = t; document.body.appendChild(n); setTimeout(function () { n.remove(); }, 4000); }
    function openPanel(id) {
      var p = (data.posts || []).filter(function (x) { return x.id === id; })[0];
      if (!p) { return; }
      var editable = p.status !== 'published' && p.status !== 'publishing';
      $('.myias-panel-body', panel).innerHTML = '<header>' + badge(p.network, 28) + '<b>' + esc(p.label) + '</b><span class="myias-st is-' + p.status + '">' + esc(p.statusL) + '</span></header>' +
        (p.image ? '<img class="myias-panel-img" src="' + esc(p.image) + '" alt="">' : '') +
        '<textarea rows="9"' + (editable ? '' : ' readonly') + '>' + esc(p.text) + '</textarea>' +
        (p.error ? '<p class="is-bad">' + esc(p.error) + '</p>' : '') +
        (editable ? '<label>Date et heure<input type="datetime-local" value="' + p.date + 'T' + p.time + '"></label>' : '<p>Publié le ' + p.date + ' à ' + p.time + (p.score >= 0 ? ' · score ' + p.score + '/100' : '') + '</p>') +
        '<footer>' + (editable ? '<button type="button" class="button button-primary" data-a="save">Enregistrer</button> <button type="button" class="button" data-a="publish">Publier maintenant</button> ' : '') +
        (p.url ? '<a class="button" href="' + esc(p.url) + '" target="_blank" rel="noopener">Voir sur ' + esc(p.label) + '</a> ' : '') +
        '<button type="button" class="button" data-a="duplicate">Dupliquer</button> <button type="button" class="button-link myias-del" data-a="delete">Supprimer</button></footer><p class="myias-panel-msg"></p>';
      panel.hidden = false;
      panel.dataset.id = id;
    }
    panel.addEventListener('click', function (e) {
      if (e.target === panel || e.target.closest('.myias-panel-x')) { panel.hidden = true; return; }
      var b = e.target.closest('[data-a]');
      if (!b) { return; }
      var id = +panel.dataset.id, a = b.dataset.a, m = $('.myias-panel-msg', panel), req;
      if (a === 'delete' && !window.confirm('Supprimer cette publication ?')) { return; }
      busy(b, true);
      if (a === 'save') { req = api('/posts/' + id, 'POST', { content: $('textarea', panel).value, when: $('input[type=datetime-local]', panel).value.replace('T', ' ') }); }
      else if (a === 'publish') { req = api('/posts/' + id + '/publish', 'POST', {}); }
      else if (a === 'duplicate') { req = api('/posts/' + id + '/duplicate', 'POST', {}); }
      else { req = api('/posts/' + id, 'DELETE'); }
      req.then(function (r) {
        busy(b, false);
        if (!r.ok) { msg(m, r.message, true); return; }
        panel.hidden = true; load();
        alertBox({ save: 'Enregistré.', publish: 'Publié !', duplicate: 'Copie créée en brouillon.', delete: 'Supprimé.' }[a]);
      });
    });
    load();
  }

  /* ---------------------------------------------------------------- Liste des publications */
  function postsTable() {
    var t = $('.myias-posts');
    if (!t) { return; }
    t.addEventListener('click', function (e) {
      var a = e.target.closest('[data-act]');
      if (!a) { return; }
      e.preventDefault();
      var tr = a.closest('tr'), id = tr.dataset.id, act = a.dataset.act;
      if (act === 'delete' && !window.confirm('Supprimer cette publication ?')) { return; }
      a.textContent = '…';
      var req = act === 'delete' ? api('/posts/' + id, 'DELETE') : api('/posts/' + id + '/' + act, 'POST', {});
      req.then(function (r) { if (!r.ok) { window.alert(r.message); } window.location.reload(); });
    });
  }

  /* ---------------------------------------------------------------- Conseiller */
  function advisor() {
    var b = $('#myias-advise');
    if (b) {
      b.addEventListener('click', function () {
        busy(b, true, 'Analyse de vos résultats… (jusqu’à 1 min)');
        api('/advisor', 'POST', { focus: $('#myias-focus').value }).then(function (r) {
          busy(b, false);
          if (!r.ok) { msg($('.myias-run-msg'), r.message, true); return; }
          window.location.reload();
        });
      });
    }
    $$('.myias-action').forEach(function (card) {
      card.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-do]');
        if (!btn) { return; }
        busy(btn, true);
        api('/actions/' + card.dataset.id + '/' + btn.dataset.do, 'POST', {}).then(function (r) {
          if (!r.ok) { busy(btn, false); window.alert(r.message); return; }
          if (r.redirect) { window.location.href = r.redirect; return; }
          card.classList.add('is-gone');
          setTimeout(function () { card.remove(); }, 400);
        });
      });
    });
  }

  /* ---------------------------------------------------------------- Réseaux */
  function networks() {
    $$('.myias-connect').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        var fields = {}, btn = $('button', f);
        $$('input', f).forEach(function (i) { fields[i.name] = i.value; });
        busy(btn, true, 'Vérification…');
        api('/accounts', 'POST', { network: f.dataset.network, fields: fields }).then(function (r) {
          busy(btn, false);
          if (!r.ok) { msg($('.myias-connect-msg', f), r.message, true); return; }
          window.location.href = C.urls.networks + '&myias_msg=' + encodeURIComponent(r.name + ' connecté.');
        });
      });
    });
    $$('.myias-disconnect').forEach(function (b) {
      b.addEventListener('click', function () {
        var acc = b.closest('.myias-acc');
        if (!window.confirm('Déconnecter ce compte ? Les publications programmées sur ce compte ne partiront plus.')) { return; }
        api('/accounts/' + acc.dataset.id, 'DELETE').then(function () { acc.remove(); });
      });
    });
  }

  /* ---------------------------------------------------------------- Marque */
  function brand() {
    var kb = $('#myias-seo-suggest');
    if (kb) {
      kb.addEventListener('click', function () {
        var ta = $('textarea[name="seo_keywords"]'), m = $('.myias-seo-kw-msg');
        kb.disabled = true; m.textContent = 'L’IA lit votre site…';
        api('/seo/keywords', 'POST', {}).then(function (r) {
          kb.disabled = false;
          if (!r.ok) { m.textContent = r.message; return; }
          var have = ta.value.split(/[,\n]+/).map(function (x) { return x.trim(); }).filter(Boolean), low = have.map(function (x) { return x.toLowerCase(); });
          r.keywords.forEach(function (k) { if (low.indexOf(k.toLowerCase()) < 0) { have.push(k); } });
          ta.value = have.join(', '); m.textContent = r.keywords.length + ' propositions ajoutées : gardez les plus justes, puis enregistrez.';
        });
      });
    }
    var b = $('#myias-analyze');
    if (!b) { return; }
    b.addEventListener('click', function () {
      busy(b, true, 'Lecture du site…');
      api('/brand/analyze', 'POST', {}).then(function (r) {
        busy(b, false);
        if (!r.ok) { msg($('.myias-analyze-msg'), r.message, true); return; }
        var f = $('#myias-brand-form');
        ['brand_name', 'brand_sector', 'brand_about', 'brand_audience', 'brand_hashtags', 'brand_cta', 'brand_avoid', 'brand_tone'].forEach(function (k) {
          var el = f.querySelector('[name=' + k + ']');
          if (el && r[k]) { el.value = r[k]; el.classList.add('is-filled'); }
        });
        if (r.networks && r.networks.length) { $('#myias-net-reco').innerHTML = '<p><b>Réseaux conseillés pour votre activité :</b></p><ol>' + r.networks.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ol>'; }
        msg($('.myias-analyze-msg'), 'Profil proposé : relisez puis enregistrez.');
      });
    });
  }

  /* ---------------------------------------------------------------- Divers */
  function misc() {
    var nl = $('#myias-newlink');
    if (nl) {
      $('button', nl).addEventListener('click', function () {
        var btn = this;
        busy(btn, true);
        api('/links', 'POST', { url: $('.l-url', nl).value, label: $('.l-label', nl).value, network: $('select', nl).value }).then(function (r) {
          busy(btn, false);
          $('.myias-newlink-out').innerHTML = r.ok ? 'Lien suivi : <code class="myias-copy">' + esc(r.url) + '</code> (cliquez pour copier)' : '<span class="is-bad">' + esc(r.message) + '</span>';
        });
      });
    }
    document.addEventListener('click', function (e) {
      var c = e.target.closest('.myias-copy');
      if (c && navigator.clipboard) { navigator.clipboard.writeText(c.textContent); c.classList.add('is-copied'); setTimeout(function () { c.classList.remove('is-copied'); }, 1200); }
    });
    var rep = $('#myias-test-report');
    if (rep) { rep.addEventListener('click', function () { busy(rep, true); api('/report', 'POST', {}).then(function (r) { busy(rep, false); window.alert(r.ok ? r.message : r.message); }); }); }
    var sync = $('.myias-sync');
    if (sync) { sync.addEventListener('click', function () { busy(sync, true, 'Relevé en cours…'); api('/sync', 'POST', {}).then(function (r) { busy(sync, false); if (!r.ok) { window.alert(r.message); } else { window.location.reload(); } }); }); }
    // Lien « + » du calendrier : date choisie.
    var wd = new URLSearchParams(window.location.search).get('when');
    if (wd && $('#myias-when')) { $('#myias-when').value = 'date'; $('.myias-date-wrap').hidden = false; $('#myias-date').value = wd + 'T10:00'; $('#myias-when').dispatchEvent(new Event('change')); }
  }

  document.addEventListener('DOMContentLoaded', function () { quick(); studio(); calendar(); postsTable(); advisor(); networks(); brand(); misc(); });
})();
