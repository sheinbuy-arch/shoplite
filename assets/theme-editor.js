// ShopLite 积木装修编辑器 v1.3.2：结构化属性面板（无竖线原始文本、无 1/0 框）
(function () {
  var blocks = JSON.parse(JSON.stringify(window.SL_BLOCKS || []));
  var types = window.SL_BLOCK_TYPES || {};
  var linkOptions = window.SL_LINK_OPTIONS || [{ value: 'products', label: '全部商品' }];
  var editorData = window.SL_EDITOR_DATA || { collections: [], categories: [], products: [] };
  var selected = -1, slideOpen = -1, history = [];
  var tree = document.getElementById('blockTree');
  var palette = document.getElementById('blockPalette');
  var panel = document.getElementById('propPanel');
  var form = document.getElementById('editorForm');
  var GROUPS = [
    ['横幅', ['carousel', 'hero', 'announcement', 'header_note']],
    ['商品', ['featured_products', 'product_grid', 'collection_grid']],
    ['图文内容', ['image_text', 'video', 'blog_list', 'brand_wall', 'faq', 'size_chart', 'custom_html']],
    ['营销', ['countdown', 'coupon', 'popup', 'newsletter', 'perks', 'trust_badges', 'reviews']],
    ['页脚与浮层', ['footer_note', 'float_button', 'support']]
  ];
  var EFFECTS = { slide: '滑动', fade: '淡入淡出', zoom: '缩放', parallax: '视差', kenburns: '缓慢推近' };
  var SOURCES = { featured: '精选商品', newest: '最新商品', categories: '全部分类', collections: '全部专辑' };
  var F = {
    title: ['title', '标题', 'text'], subtitle: ['subtitle', '副标题', 'text'],
    body: ['body', '正文', 'textarea'], button_text: ['button_text', '按钮文案', 'text'],
    button_url: ['button_url', '按钮链接', 'link'], image: ['image', '图片', 'image'],
    bg: ['bg', '背景色', 'color'], limit: ['limit', '显示数量', 'number', '个'],
    source: ['source', '商品来源', 'source'], code: ['code', '优惠码', 'text'],
    hours: ['hours', '倒计时时长', 'number', '小时'], video_url: ['video_url', '视频链接（YouTube 或 mp4）', 'text'],
    html: ['html', '自定义 HTML', 'textarea'], brands: ['brands', '品牌（逐条添加）', 'list'],
    items: ['items', '条目（逐条添加）', 'list']
  };
  var TYPE_FIELDS = {
    announcement: ['title', 'bg'], hero: ['title', 'subtitle', 'button_text', 'button_url', 'image', 'bg'],
    featured_products: ['title', 'limit', 'source'], product_grid: ['title', 'limit', 'source'],
    collection_grid: ['title', 'source'], image_text: ['title', 'body', 'image', 'button_text', 'button_url', 'bg'],
    video: ['title', 'video_url'], countdown: ['title', 'hours', 'bg'], reviews: ['title', 'limit'],
    brand_wall: ['title', 'brands'], faq: ['title', 'items'], blog_list: ['title', 'limit'],
    trust_badges: [], coupon: ['title', 'body', 'code', 'bg'], popup: ['title', 'body'],
    float_button: ['button_text', 'button_url'], support: ['button_text', 'button_url'],
    size_chart: ['title', 'items'], custom_html: ['html', 'bg'], header_note: ['title', 'bg'],
    footer_note: ['title', 'bg'], newsletter: ['title', 'body', 'bg'], perks: []
  };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function snapshot() { history.push(JSON.stringify(blocks)); if (history.length > 30) history.shift(); }
  function sync() { document.getElementById('blocksJson').value = JSON.stringify(blocks); }
  function props() { if (!blocks[selected].props) blocks[selected].props = {}; return blocks[selected].props; }
  function imgUrl(p) {
    if (!p) return '';
    if (/^(https?:)?\/\//.test(p) || p.charAt(0) === '/') return p;
    return ((window.SL_ADMIN && window.SL_ADMIN.base) || '') + '/' + p;
  }
  function renderTree() {
    tree.innerHTML = '<div class="block-row fixed-row" data-fixed="header"><span class="block-name">头部</span><span class="muted">固定</span></div>';
    blocks.forEach(function (b, i) {
      var row = document.createElement('div');
      row.className = 'block-row' + (i === selected ? ' on' : '') + (b.hidden ? ' hidden-block' : '');
      row.draggable = true; row.dataset.index = i;
      row.innerHTML = '<span class="drag-handle" title="拖拽排序">⠿</span>'
        + '<span class="block-name">' + esc(types[b.type] || b.type) + (b.props && b.props.title ? ' · ' + esc(b.props.title) : '') + '</span>'
        + '<span class="block-ops"><button type="button" data-op="hide" title="' + (b.hidden ? '显示' : '隐藏') + '">' + (b.hidden ? '🙈' : '👁') + '</button>'
        + '<button type="button" data-op="copy" title="复制">⧉</button><button type="button" data-op="del" title="删除">🗑</button></span>';
      row.addEventListener('click', function (e) {
        var op = e.target.dataset ? e.target.dataset.op : null;
        if (!op) { select(i, true); return; }
        snapshot();
        if (op === 'hide') blocks[i].hidden = blocks[i].hidden ? 0 : 1;
        if (op === 'copy') { var c = JSON.parse(JSON.stringify(blocks[i])); c.id = 'b' + Date.now().toString(36); blocks.splice(i + 1, 0, c); selected = i + 1; }
        if (op === 'del') { blocks.splice(i, 1); selected = -1; slideOpen = -1; }
        renderTree(); renderPanel(); sync();
      });
      row.addEventListener('dragstart', function (e) { e.dataTransfer.setData('text/plain', String(i)); });
      row.addEventListener('dragover', function (e) { e.preventDefault(); row.classList.add('drag-over'); });
      row.addEventListener('dragleave', function () { row.classList.remove('drag-over'); });
      row.addEventListener('drop', function (e) {
        e.preventDefault(); row.classList.remove('drag-over');
        var from = parseInt(e.dataTransfer.getData('text/plain'), 10);
        if (isNaN(from) || from === i) return;
        snapshot(); var m = blocks.splice(from, 1)[0]; blocks.splice(i, 0, m); selected = i;
        renderTree(); renderPanel(); sync();
      });
      tree.appendChild(row);
    });
    tree.insertAdjacentHTML('beforeend', '<div class="block-row fixed-row" data-fixed="footer"><span class="block-name">底部</span><span class="muted">固定</span></div>');
    tree.querySelectorAll('[data-fixed]').forEach(function (row) {
      row.addEventListener('click', function () {
        panel.innerHTML = '<h3>' + (row.dataset.fixed === 'header' ? '头部' : '底部') + '</h3>'
          + '<p class="muted">头部与底部固定显示，在「全局配置」页签里设置页头风格、Logo、公告栏等。</p>'
          + '<p><a class="btn" href="' + ((window.SL_ADMIN && window.SL_ADMIN.base) || '') + '/admin/global-config">去全局配置</a></p>';
        tree.querySelectorAll('.block-row').forEach(function (r) { r.classList.toggle('on', r === row); });
      });
    });
    sync();
  }
  function select(i, scrollPreview) {
    selected = i; slideOpen = -1; renderTree(); renderPanel();
    var row = tree.children[i]; if (row) row.scrollIntoView({ block: 'nearest' });
    if (scrollPreview) highlightInPreview();
  }
  function highlightInPreview() {
    var frame = document.getElementById('previewFrame');
    try {
      var doc = frame.contentDocument; if (!doc) return;
      doc.querySelectorAll('[data-sl-block]').forEach(function (el) {
        var on = blocks[selected] && el.dataset.slBlock === blocks[selected].id;
        el.style.outline = on ? '2px solid #7a5af8' : '';
        if (on) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      });
    } catch (e) {}
  }
  function bindPreview() {
    var frame = document.getElementById('previewFrame');
    frame.addEventListener('load', function () {
      try {
        frame.contentDocument.addEventListener('click', function (e) {
          var wrap = e.target.closest ? e.target.closest('[data-sl-block]') : null;
          if (!wrap) return;
          e.preventDefault();
          var idx = blocks.findIndex(function (b) { return b.id === wrap.dataset.slBlock; });
          if (idx >= 0) select(idx, false);
        }, true);
      } catch (err) {}
    });
  }
  function renderPalette() {
    palette.innerHTML = '<button type="button" class="btn primary" id="addBlockBtn" style="width:100%">+ 添加积木块</button><div id="addBlockPanel" hidden></div>';
    var panelEl = palette.querySelector('#addBlockPanel');
    var html = '';
    GROUPS.forEach(function (g) {
      html += '<div class="palette-group"><h4>' + g[0] + '</h4><div class="palette-grid">';
      g[1].forEach(function (type) { if (types[type]) html += '<button type="button" class="palette-item" data-type="' + type + '">' + esc(types[type]) + '</button>'; });
      html += '</div></div>';
    });
    panelEl.innerHTML = html;
    palette.querySelector('#addBlockBtn').addEventListener('click', function () { panelEl.hidden = !panelEl.hidden; });
    panelEl.querySelectorAll('.palette-item').forEach(function (btn) {
      btn.addEventListener('click', function () {
        snapshot();
        var type = btn.dataset.type, p = {};
        if (type === 'carousel') p = { effect: 'slide', autoplay: '1', interval: '5', speed: '600', arrows: '1', dots: '1', loop: '1', pause_hover: '1', slides: '' };
        blocks.push({ id: 'b' + Date.now().toString(36), type: type, hidden: 0, props: p });
        panelEl.hidden = true;
        select(blocks.length - 1, true);
      });
    });
  }
  function switchHtml(key, label, val) {
    return '<div class="prop-row"><span class="prop-label">' + label + '</span>'
      + '<label class="adm-switch"><input type="checkbox" data-switch="' + key + '"' + (val ? ' checked' : '') + '><span></span></label></div>';
  }
  function imagePickerHtml(v, attrs) {
    return '<span class="icon-picker" data-img-picker>'
      + '<span class="icon-preview" data-img-preview>' + (v ? '<img src="' + esc(imgUrl(v)) + '" alt="">' : '无') + '</span>'
      + '<span class="icon-btns"><button type="button" class="btn" data-img-upload>上传图片</button>'
      + '<button type="button" class="btn" data-img-materials>从素材库选择</button>'
      + '<button type="button" class="btn ghost" data-img-clear>删除</button></span>'
      + '<input type="file" accept="image/*" hidden data-img-file data-adm-file-done="1">'
      + '<input type="hidden" ' + attrs + ' value="' + esc(v) + '" data-img-value>'
      + '<details class="icon-adv"><summary>高级：填图片 URL/路径</summary><input type="text" value="' + esc(v) + '" data-img-url></details></span>';
  }
  function linkFieldHtml(label, v, selectAttr, inputAttr) {
    var known = linkOptions.some(function (o) { return o.value === v; });
    return '<label class="prop-field"><span>' + label + '</span><select ' + selectAttr + '>'
      + linkOptions.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === v ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('')
      + '<option value="__custom"' + (!known && v ? ' selected' : '') + '>自定义 URL…</option></select>'
      + '<input ' + inputAttr + ' value="' + esc(v) + '" placeholder="站内路径或 https://…" ' + (known || !v ? 'hidden' : '') + '></label>';
  }
  function fieldHtml(def, v) {
    var key = def[0], label = def[1], kind = def[2];
    if (kind === 'textarea') return '<label class="prop-field"><span>' + label + '</span><textarea data-prop="' + key + '" rows="3">' + esc(v) + '</textarea></label>';
    if (kind === 'number') return '<label class="prop-field"><span>' + label + '</span><span class="num-unit"><input type="number" data-prop="' + key + '" value="' + esc(v) + '"><em>' + (def[3] || '') + '</em></span></label>';
    if (kind === 'color') return '<label class="prop-field"><span>' + label + '</span><span class="color-row"><input type="color" value="' + esc(/^#[0-9a-f]{6}$/i.test(v) ? v : '#ffffff') + '" data-prop-color="' + key + '"><input data-prop="' + key + '" value="' + esc(v) + '" placeholder="#f5f5f0"></span></label>';
    if (kind === 'image') return '<div class="prop-field"><span>' + label + '</span>' + imagePickerHtml(v, 'data-prop="' + key + '"') + '</div>';
    if (kind === 'link') return linkFieldHtml(label, v, 'data-link-select="' + key + '"', 'data-prop="' + key + '"');
    if (kind === 'source') {
      var cur = v || 'featured', isCol = /^collection:/.test(cur), isCat = /^category:/.test(cur);
      return '<label class="prop-field"><span>' + label + '</span><select data-source-select>'
        + Object.keys(SOURCES).map(function (k) { return '<option value="' + k + '"' + (k === cur ? ' selected' : '') + '>' + SOURCES[k] + '</option>'; }).join('')
        + '<option value="collection:"' + (isCol ? ' selected' : '') + '>指定专辑…</option>'
        + '<option value="category:"' + (isCat ? ' selected' : '') + '>指定分类…</option></select>'
        + '<input data-prop="' + key + '" value="' + esc(v) + '" placeholder="collection:专辑slug 或 category:分类slug" ' + (isCol || isCat ? '' : 'hidden') + '></label>';
    }
    if (kind === 'list') {
      var items = String(v || '').split(/[\n,，]/).map(function (s) { return s.trim(); }).filter(Boolean);
      return '<div class="prop-field"><span>' + label + '</span><div data-list="' + key + '">'
        + items.map(function (it, i) {
          return '<div class="list-row"><input data-list-item value="' + esc(it) + '"><button type="button" class="btn ghost" data-list-del="' + i + '">删除</button></div>';
        }).join('')
        + '<button type="button" class="btn" data-list-add>+ 添加一条</button></div></div>';
    }
    return '<label class="prop-field"><span>' + label + '</span><input data-prop="' + key + '" value="' + esc(v) + '"></label>';
  }
  function parseSlides(str) {
    return String(str || '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean).map(function (line) {
      var p = line.split('|').map(function (s) { return s.trim(); });
      return { image: p[0] || '', title: p[1] || '', subtitle: p[2] || '', button_text: p[3] || '', button_url: p[4] || 'products', align: p[5] || 'center', overlay: p[6] || '25' };
    });
  }
  function serializeSlides(slides) {
    return slides.map(function (s) {
      return [s.image, s.title, s.subtitle, s.button_text, s.button_url, s.align, s.overlay]
        .map(function (x) { return String(x || '').replace(/\|/g, ' '); }).join('|');
    }).join('\n');
  }
  function slideEditorHtml(s, i) {
    return '<div class="slide-editor" data-slide-editor="' + i + '">'
      + '<div class="prop-field"><span>图片</span>' + imagePickerHtml(s.image, 'data-slide-field="image"') + '</div>'
      + '<label class="prop-field"><span>标题</span><input data-slide-field="title" value="' + esc(s.title) + '"></label>'
      + '<label class="prop-field"><span>副标题</span><input data-slide-field="subtitle" value="' + esc(s.subtitle) + '"></label>'
      + '<label class="prop-field"><span>按钮文案</span><input data-slide-field="button_text" value="' + esc(s.button_text) + '"></label>'
      + linkFieldHtml('按钮链接', s.button_url, 'data-slide-link', 'data-slide-field="button_url"')
      + '<label class="prop-field"><span>文字对齐</span><select data-slide-field="align">'
      + [['left', '左对齐'], ['center', '居中'], ['right', '右对齐']].map(function (a) {
        return '<option value="' + a[0] + '"' + (s.align === a[0] ? ' selected' : '') + '>' + a[1] + '</option>';
      }).join('') + '</select></label>'
      + '<label class="prop-field"><span>遮罩浓度 <em data-overlay-val>' + esc(s.overlay) + '%</em></span>'
      + '<input type="range" min="0" max="80" step="5" data-slide-field="overlay" value="' + esc(s.overlay) + '"></label></div>';
  }
  function carouselHtml(p) {
    var slides = parseSlides(p.slides);
    var html = '<div class="prop-field"><span>幻灯片（拖拽排序，点开编辑）</span><div id="slideList">';
    slides.forEach(function (s, i) {
      html += '<div class="slide-card" draggable="true" data-slide="' + i + '"><span class="drag-handle">⠿</span>'
        + (s.image ? '<img src="' + esc(imgUrl(s.image)) + '" alt="">' : '<span class="slide-thumb-empty">无图</span>')
        + '<span class="slide-card-title">' + esc(s.title || '（无标题）') + '</span>'
        + '<span class="block-ops"><button type="button" data-slide-op="copy" title="复制">⧉</button>'
        + '<button type="button" data-slide-op="del" title="删除">🗑</button></span></div>';
      if (i === slideOpen) html += slideEditorHtml(s, i);
    });
    html += '</div><button type="button" class="btn primary" id="addSlideBtn" style="width:100%">+ 添加幻灯片</button></div>';
    html += '<label class="prop-field"><span>滚动效果</span><select data-prop="effect">'
      + Object.keys(EFFECTS).map(function (k) { return '<option value="' + k + '"' + ((p.effect || 'slide') === k ? ' selected' : '') + '>' + EFFECTS[k] + '</option>'; }).join('')
      + '</select></label>';
    html += switchHtml('autoplay', '自动播放', p.autoplay !== '0');
    html += fieldHtml(['interval', '自动播放间隔', 'number', '秒'], p.interval || '5');
    html += fieldHtml(['speed', '切换速度', 'number', '毫秒'], p.speed || '600');
    html += switchHtml('arrows', '显示左右箭头', p.arrows !== '0');
    html += switchHtml('dots', '显示圆点指示', p.dots !== '0');
    html += switchHtml('loop', '循环播放', p.loop !== '0');
    html += switchHtml('pause_hover', '悬停时暂停', p.pause_hover !== '0');
    return html;
  }
  function bindCarousel(p) {
    function saveSlides(mutator) { var slides = parseSlides(p.slides); mutator(slides); p.slides = serializeSlides(slides); sync(); }
    var addBtn = panel.querySelector('#addSlideBtn');
    if (addBtn) addBtn.addEventListener('click', function () {
      snapshot();
      saveSlides(function (slides) {
        slides.push({ image: '', title: '新幻灯片', subtitle: '', button_text: 'Shop now', button_url: 'products', align: 'center', overlay: '25' });
        slideOpen = slides.length - 1;
      });
      renderPanel();
    });
    panel.querySelectorAll('.slide-card').forEach(function (card) {
      var i = +card.dataset.slide;
      card.addEventListener('click', function (e) {
        var op = e.target.dataset ? e.target.dataset.slideOp : null;
        if (op) {
          snapshot();
          saveSlides(function (slides) {
            if (op === 'copy') slides.splice(i + 1, 0, JSON.parse(JSON.stringify(slides[i])));
            if (op === 'del') slides.splice(i, 1);
          });
          slideOpen = -1; renderPanel(); return;
        }
        slideOpen = slideOpen === i ? -1 : i; renderPanel();
      });
      card.addEventListener('dragstart', function (e) { e.dataTransfer.setData('text/slide', String(i)); });
      card.addEventListener('dragover', function (e) { e.preventDefault(); card.classList.add('drag-over'); });
      card.addEventListener('dragleave', function () { card.classList.remove('drag-over'); });
      card.addEventListener('drop', function (e) {
        e.preventDefault(); card.classList.remove('drag-over');
        var from = parseInt(e.dataTransfer.getData('text/slide'), 10);
        if (isNaN(from) || from === i) return;
        snapshot();
        saveSlides(function (slides) { var m = slides.splice(from, 1)[0]; slides.splice(i, 0, m); });
        slideOpen = -1; renderPanel();
      });
    });
    var editor = panel.querySelector('[data-slide-editor]');
    if (editor) {
      var idx = +editor.dataset.slideEditor;
      editor.querySelectorAll('[data-slide-field]').forEach(function (input) {
        input.addEventListener('input', function () {
          saveSlides(function (slides) { if (slides[idx]) slides[idx][input.dataset.slideField] = input.value; });
          var ov = editor.querySelector('[data-overlay-val]');
          if (ov && input.dataset.slideField === 'overlay') ov.textContent = input.value + '%';
        });
        input.addEventListener('change', function () { if (input.dataset.slideField !== 'overlay') renderPanel(); });
      });
      var linkSel = editor.querySelector('[data-slide-link]');
      if (linkSel) linkSel.addEventListener('change', function () {
        var input = editor.querySelector('[data-slide-field="button_url"]');
        if (linkSel.value === '__custom') { input.hidden = false; input.focus(); }
        else { input.hidden = true; input.value = linkSel.value; input.dispatchEvent(new Event('input', { bubbles: true })); }
      });
    }
  }

  function stepperHtml(key, label, v, min, max, hint) {
    return '<div class="prop-field"><span>' + label + '</span><span class="stepper">'
      + '<button type="button" data-step="-1" data-step-key="' + key + '">−</button>'
      + '<input type="number" data-prop="' + key + '" min="' + min + '" max="' + max + '" value="' + esc(v) + '">'
      + '<button type="button" data-step="1" data-step-key="' + key + '">+</button></span>'
      + (hint ? '<small class="muted">' + hint + '</small>' : '') + '</div>';
  }
  function productBlockHtml(p) {
    var src = p.source || 'featured';
    var mode = src === 'manual' ? 'manual' : src.indexOf('collection:') === 0 ? 'collection'
      : src.indexOf('category:') === 0 ? 'category' : src;
    var html = fieldHtml(F.title, p.title || '');
    html += '<label class="prop-field"><span>商品来源</span><select data-source-mode>'
      + [['featured', '精选商品'], ['newest', '最新商品'], ['collection', '指定专辑'], ['category', '指定分类'], ['manual', '手动选择商品']]
        .map(function (o) { return '<option value="' + o[0] + '"' + (mode === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('')
      + '</select></label>';
    if (mode === 'collection') {
      var cur = src.slice(11);
      html += '<label class="prop-field"><span>选择专辑</span><input type="search" data-filter-select placeholder="搜索专辑…">'
        + '<select data-source-pick>' + editorData.collections.map(function (c) {
          return '<option value="collection:' + esc(c.value) + '"' + (c.value === cur ? ' selected' : '') + '>' + esc(c.label) + '</option>';
        }).join('') + '</select></label>';
    }
    if (mode === 'category') {
      var cur2 = src.slice(9);
      html += '<label class="prop-field"><span>选择分类</span><input type="search" data-filter-select placeholder="搜索分类…">'
        + '<select data-source-pick>' + editorData.categories.map(function (c) {
          return '<option value="category:' + esc(c.value) + '"' + (c.value === cur2 ? ' selected' : '') + '>' + esc(c.label) + '</option>';
        }).join('') + '</select></label>';
    }
    if (mode === 'manual') {
      var ids = String(p.product_ids || '').split(',').filter(Boolean).map(Number);
      var byId = {}; editorData.products.forEach(function (pr) { byId[pr.id] = pr; });
      html += '<div class="prop-field"><span>已选商品（拖拽排序）</span><div id="manualList">'
        + ids.map(function (id) {
          var pr = byId[id]; if (!pr) return '';
          return '<div class="slide-card" draggable="true" data-manual="' + id + '"><span class="drag-handle">⠿</span>'
            + (pr.image ? '<img src="' + esc(imgUrl(pr.image)) + '" alt="">' : '<span class="slide-thumb-empty">无图</span>')
            + '<span class="slide-card-title">' + esc(pr.title) + '</span>'
            + '<span class="block-ops"><button type="button" data-manual-del="' + id + '" title="移除">🗑</button></span></div>';
        }).join('')
        + '</div><button type="button" class="btn add-content-btn" id="pickProductsBtn">+ 点击添加内容</button></div>';
    }
    html += stepperHtml('limit', '显示数量', p.limit || 8, 1, 24, '默认 8，最小 1，最大 24');
    html += '<label class="prop-field"><span>每行列数</span><select data-prop="columns">'
      + [2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + ((+p.columns || 4) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
      + '</select></label>';
    html += switchHtml('view_all', '显示「查看全部」按钮', p.view_all !== '0');
    if (p.view_all !== '0') html += linkFieldHtml('查看全部链接', p.view_all_url || 'products', 'data-link-select="view_all_url"', 'data-prop="view_all_url"');
    return html;
  }
  function richTextHtml(key, label, v) {
    return '<div class="prop-field"><span>' + label + '</span><div class="mini-rich" data-rich="' + key + '">'
      + '<div class="mini-rich-bar">'
      + '<button type="button" data-cmd="bold" title="加粗"><b>B</b></button>'
      + '<button type="button" data-cmd="italic" title="斜体"><i>I</i></button>'
      + '<button type="button" data-cmd="link" title="链接">🔗</button>'
      + '<button type="button" data-cmd="code" title="代码">&lt;/&gt;</button>'
      + '<label title="文字色"><input type="color" data-rich-color value="#7a5af8">A</label>'
      + '<button type="button" data-cmd="image" title="图片">🖼</button>'
      + '<button type="button" data-cmd="full" title="全屏">⛶</button></div>'
      + '<div class="mini-rich-body" contenteditable="true">' + (v || '') + '</div></div></div>';
  }
  function collectionBlockHtml(p) {
    var src = p.source || 'collections';
    var html = '';
    if (src === 'specified') {
      var slugs = String(p.collection_slugs || '').split(',').filter(Boolean);
      var bySlug = {}; editorData.collections.forEach(function (c) { bySlug[c.value] = c.label; });
      html += '<div class="prop-field"><span>已选专辑</span>'
        + slugs.map(function (slug, i) {
          return '<div class="list-row"><input value="' + esc(bySlug[slug] || slug) + '" readonly>'
            + '<button type="button" class="btn ghost" data-col-del="' + i + '">删除</button></div>';
        }).join('')
        + '<button type="button" class="btn add-content-btn" data-col-pick>+ 选择专辑</button></div>';
    }
    html += fieldHtml(F.title, p.title || '');
    html += richTextHtml('body', '简短描述', p.body || '');
    html += switchHtml('show_title', '显示专辑标题', p.show_title !== '0');
    html += '<label class="prop-field"><span>展示内容</span><select data-collection-mode>'
      + [['collections', '全部专辑'], ['categories', '全部分类'], ['specified', '指定专辑']]
        .map(function (o) { return '<option value="' + o[0] + '"' + (src === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('')
      + '</select></label>';
    html += switchHtml('full_width', '宽度铺满', p.full_width === '1');
    html += stepperHtml('limit', '产品总数量', p.limit || 12, 1, 80, '默认 12，最小 1，最大 80，重复专辑会被忽略');
    html += '<label class="prop-field"><span>PC 每排数量 <em data-cols-val>' + (+p.columns || 4) + '</em></span>'
      + '<input type="range" min="2" max="8" step="1" data-prop="columns" value="' + (+p.columns || 4) + '"></label>';
    return html;
  }
  function openProductPicker(p) {
    var chosen = String(p.product_ids || '').split(',').filter(Boolean).map(Number);
    var mask = document.createElement('div'); mask.className = 'mat-modal-mask';
    mask.innerHTML = '<div class="mat-modal" role="dialog" aria-label="选择商品">'
      + '<div class="mat-modal-head"><strong>选择商品</strong><span class="mat-modal-tools">'
      + '<input type="search" placeholder="搜索商品…" data-pp-q>'
      + '<button type="button" class="btn primary" data-pp-done>完成（已选 <span data-pp-count>' + chosen.length + '</span>）</button>'
      + '<button type="button" class="btn ghost" data-pp-close>关闭</button></span></div>'
      + '<div class="mat-modal-body"><div class="mat-modal-grid" data-pp-grid></div></div></div>';
    document.body.appendChild(mask);
    var shown = 60;
    function render(q) {
      var all = editorData.products.filter(function (pr) { return !q || pr.title.toLowerCase().indexOf(q.toLowerCase()) >= 0; });
      var list = all.slice(0, shown);
      mask.querySelector('[data-pp-grid]').innerHTML = (list.map(function (pr) {
        var on = chosen.indexOf(pr.id) >= 0;
        return '<button type="button" class="mat-item' + (on ? ' on' : '') + '" data-pp-id="' + pr.id + '">'
          + (pr.image ? '<img src="' + esc(imgUrl(pr.image)) + '" alt="" loading="lazy">' : '')
          + '<span>' + (on ? '✓ ' : '') + esc(pr.title) + '</span>'
          + (pr.price ? '<small>$' + esc(pr.price) + '</small>' : '') + '</button>';
      }).join('') || '<p class="muted">没有匹配的商品。</p>')
        + (all.length > shown ? '<p><button type="button" class="btn" data-pp-more>显示更多（已显示 ' + shown + ' / ' + all.length + '）</button></p>' : '');
      var mb = mask.querySelector('[data-pp-more]');
      if (mb) mb.addEventListener('click', function () { shown += 60; render(mask.querySelector('[data-pp-q]').value); });
      mask.querySelectorAll('[data-pp-id]').forEach(function (b) {
        b.addEventListener('click', function () {
          var id = +b.dataset.ppId, at = chosen.indexOf(id);
          if (at >= 0) chosen.splice(at, 1); else chosen.push(id);
          mask.querySelector('[data-pp-count]').textContent = chosen.length;
          render(mask.querySelector('[data-pp-q]').value);
        });
      });
    }
    render('');
    mask.querySelector('[data-pp-q]').addEventListener('input', function (e) { shown = 60; render(e.target.value); });
    mask.querySelector('[data-pp-close]').addEventListener('click', function () { mask.remove(); });
    mask.addEventListener('click', function (e) { if (e.target === mask) mask.remove(); });
    mask.querySelector('[data-pp-done]').addEventListener('click', function () {
      p.product_ids = chosen.join(','); sync(); mask.remove(); renderPanel();
    });
  }
  function bindProductBlock(p) {
    panel.querySelectorAll('[data-step]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = panel.querySelector('[data-prop="' + btn.dataset.stepKey + '"]');
        var v = Math.max(+input.min || 1, Math.min(+input.max || 99, (+input.value || 0) + (+btn.dataset.step)));
        input.value = v; input.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
    var modeSel = panel.querySelector('[data-source-mode]');
    if (modeSel) modeSel.addEventListener('change', function () {
      var m = modeSel.value;
      if (m === 'collection') p.source = 'collection:' + ((editorData.collections[0] || {}).value || '');
      else if (m === 'category') p.source = 'category:' + ((editorData.categories[0] || {}).value || '');
      else p.source = m;
      sync(); renderPanel();
    });
    var pick = panel.querySelector('[data-source-pick]');
    if (pick) pick.addEventListener('change', function () { p.source = pick.value; sync(); });
    var filter = panel.querySelector('[data-filter-select]');
    if (filter && pick) filter.addEventListener('input', function () {
      var q = filter.value.toLowerCase();
      Array.prototype.forEach.call(pick.options, function (o) { o.hidden = q && o.text.toLowerCase().indexOf(q) < 0; });
    });
    var pickBtn = panel.querySelector('#pickProductsBtn');
    if (pickBtn) pickBtn.addEventListener('click', function () { openProductPicker(p); });
    panel.querySelectorAll('[data-manual-del]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var ids = String(p.product_ids || '').split(',').filter(Boolean).map(Number)
          .filter(function (id) { return id !== +btn.dataset.manualDel; });
        p.product_ids = ids.join(','); sync(); renderPanel();
      });
    });
    panel.querySelectorAll('[data-manual]').forEach(function (card) {
      card.addEventListener('dragstart', function (e) { e.dataTransfer.setData('text/manual', card.dataset.manual); });
      card.addEventListener('dragover', function (e) { e.preventDefault(); card.classList.add('drag-over'); });
      card.addEventListener('dragleave', function () { card.classList.remove('drag-over'); });
      card.addEventListener('drop', function (e) {
        e.preventDefault(); card.classList.remove('drag-over');
        var fromId = +e.dataTransfer.getData('text/manual'), toId = +card.dataset.manual;
        var ids = String(p.product_ids || '').split(',').filter(Boolean).map(Number);
        var from = ids.indexOf(fromId), to = ids.indexOf(toId);
        if (from < 0 || to < 0 || from === to) return;
        ids.splice(to, 0, ids.splice(from, 1)[0]);
        p.product_ids = ids.join(','); sync(); renderPanel();
      });
    });
    var colMode = panel.querySelector('[data-collection-mode]');
    if (colMode) colMode.addEventListener('change', function () { p.source = colMode.value; sync(); renderPanel(); });
    panel.querySelectorAll('[data-rich]').forEach(function (wrap) {
      var key = wrap.dataset.rich, body = wrap.querySelector('.mini-rich-body');
      body.addEventListener('input', function () { p[key] = body.innerHTML; sync(); });
      wrap.querySelectorAll('[data-cmd]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          body.focus();
          var cmd = btn.dataset.cmd;
          if (cmd === 'bold') document.execCommand('bold');
          else if (cmd === 'italic') document.execCommand('italic');
          else if (cmd === 'link') { var u = prompt('链接地址', 'products'); if (u) document.execCommand('createLink', false, u); }
          else if (cmd === 'code') document.execCommand('insertHTML', false, '<code>' + (window.getSelection().toString() || 'code') + '</code>');
          else if (cmd === 'image' && window.SLImagePicker) window.SLImagePicker.open(function (path) {
            document.execCommand('insertHTML', false, '<img src="' + imgUrl(path) + '" style="max-width:100%">');
            p[key] = body.innerHTML; sync();
          });
          else if (cmd === 'full') { if (wrap.requestFullscreen) wrap.requestFullscreen(); }
          p[key] = body.innerHTML; sync();
        });
      });
      var color = wrap.querySelector('[data-rich-color]');
      if (color) color.addEventListener('input', function () { body.focus(); document.execCommand('foreColor', false, color.value); p[key] = body.innerHTML; sync(); });
    });
    var colsRange = panel.querySelector('input[type=range][data-prop="columns"]');
    if (colsRange) colsRange.addEventListener('input', function () {
      var em = panel.querySelector('[data-cols-val]'); if (em) em.textContent = colsRange.value;
    });
    var colPick = panel.querySelector('[data-col-pick]');
    if (colPick) colPick.addEventListener('click', function () {
      var chosen = String(p.collection_slugs || '').split(',').filter(Boolean);
      var mask = document.createElement('div'); mask.className = 'mat-modal-mask';
      mask.innerHTML = '<div class="mat-modal" role="dialog" aria-label="选择专辑">'
        + '<div class="mat-modal-head"><strong>选择专辑</strong><span class="mat-modal-tools">'
        + '<input type="search" placeholder="搜索专辑…" data-cp-q>'
        + '<button type="button" class="btn primary" data-cp-done>完成（已选 <span data-cp-count>' + chosen.length + '</span>）</button>'
        + '<button type="button" class="btn ghost" data-cp-close>关闭</button></span></div>'
        + '<div class="mat-modal-body"><div class="mat-modal-grid" data-cp-grid></div></div></div>';
      document.body.appendChild(mask);
      function render(q) {
        var list = editorData.collections.filter(function (c) { return !q || c.label.toLowerCase().indexOf(q.toLowerCase()) >= 0; });
        mask.querySelector('[data-cp-grid]').innerHTML = list.map(function (c) {
          var on = chosen.indexOf(c.value) >= 0;
          return '<button type="button" class="mat-item' + (on ? ' on' : '') + '" data-cp-slug="' + esc(c.value) + '"><span>' + (on ? '✓ ' : '') + esc(c.label) + '</span></button>';
        }).join('') || '<p class="muted">没有匹配的专辑，先去「商品专辑」新建。</p>';
        mask.querySelectorAll('[data-cp-slug]').forEach(function (b) {
          b.addEventListener('click', function () {
            var at = chosen.indexOf(b.dataset.cpSlug);
            if (at >= 0) chosen.splice(at, 1); else chosen.push(b.dataset.cpSlug);
            mask.querySelector('[data-cp-count]').textContent = chosen.length;
            render(mask.querySelector('[data-cp-q]').value);
          });
        });
      }
      render('');
      mask.querySelector('[data-cp-q]').addEventListener('input', function (e) { render(e.target.value); });
      mask.querySelector('[data-cp-close]').addEventListener('click', function () { mask.remove(); });
      mask.addEventListener('click', function (e) { if (e.target === mask) mask.remove(); });
      mask.querySelector('[data-cp-done]').addEventListener('click', function () {
        p.collection_slugs = chosen.join(','); sync(); mask.remove(); renderPanel();
      });
    });
    var colAddBtn = panel.querySelector('[data-col-add-btn]');
    if (colAddBtn) colAddBtn.addEventListener('click', function () {
      var sel = panel.querySelector('[data-col-add]');
      if (!sel.value) { alert('先选择一个专辑'); return; }
      var slugs = String(p.collection_slugs || '').split(',').filter(Boolean);
      if (slugs.indexOf(sel.value) < 0) slugs.push(sel.value);
      p.collection_slugs = slugs.join(','); sync(); renderPanel();
    });
    panel.querySelectorAll('[data-col-del]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var slugs = String(p.collection_slugs || '').split(',').filter(Boolean);
        slugs.splice(+btn.dataset.colDel, 1);
        p.collection_slugs = slugs.join(','); sync(); renderPanel();
      });
    });
  }
  function renderPanel() {
    if (selected < 0 || !blocks[selected]) {
      panel.innerHTML = '<p class="muted">点左侧区块，或点中间预览里的区块进行编辑。</p>';
      return;
    }
    var b = blocks[selected], p = props();
    var html = '<h3>' + esc(types[b.type] || b.type) + '</h3>';
    if (b.type === 'carousel') html += carouselHtml(p);
    else if (b.type === 'featured_products' || b.type === 'product_grid') html += productBlockHtml(p);
    else if (b.type === 'collection_grid') html += collectionBlockHtml(p);
    else {
      var fields = TYPE_FIELDS[b.type] || ['title', 'body'];
      if (!fields.length) html += '<p class="muted">该区块无可配置属性，内容自动生成。</p>';
      fields.forEach(function (f) { html += fieldHtml(F[f], p[f] == null ? '' : p[f]); });
    }
    html += '<p class="muted" style="margin-top:14px">改完点上方「保存草稿」看预览，「发布」后前台生效。</p>';
    panel.innerHTML = html;
    if (window.SLImagePicker) window.SLImagePicker.init();
    if (b.type === 'carousel') bindCarousel(p);
    bindProductBlock(p);
    panel.querySelectorAll('[data-prop]').forEach(function (input) {
      input.addEventListener('input', function () { props()[input.dataset.prop] = input.value; sync(); });
      input.addEventListener('change', function () { renderTree(); });
    });
    panel.querySelectorAll('[data-switch]').forEach(function (input) {
      input.addEventListener('change', function () { props()[input.dataset.switch] = input.checked ? '1' : '0'; sync(); });
    });
    panel.querySelectorAll('[data-prop-color]').forEach(function (input) {
      input.addEventListener('input', function () {
        var target = panel.querySelector('[data-prop="' + input.dataset.propColor + '"]');
        if (target) { target.value = input.value; target.dispatchEvent(new Event('input')); }
      });
    });
    panel.querySelectorAll('[data-link-select]').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var input = panel.querySelector('[data-prop="' + sel.dataset.linkSelect + '"]');
        if (sel.value === '__custom') { input.hidden = false; input.focus(); }
        else { input.hidden = true; input.value = sel.value; input.dispatchEvent(new Event('input', { bubbles: true })); }
      });
    });
    var srcSel = panel.querySelector('[data-source-select]');
    if (srcSel) srcSel.addEventListener('change', function () {
      var input = panel.querySelector('[data-prop="source"]');
      if (srcSel.value === 'collection:' || srcSel.value === 'category:') { input.hidden = false; input.value = srcSel.value; input.focus(); }
      else { input.hidden = true; input.value = srcSel.value; }
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    panel.querySelectorAll('[data-list]').forEach(function (wrap) {
      var key = wrap.dataset.list;
      function saveList() {
        var vals = Array.prototype.map.call(wrap.querySelectorAll('[data-list-item]'), function (i) { return i.value.trim(); }).filter(Boolean);
        props()[key] = key === 'brands' ? vals.join(', ') : vals.join('\n');
        sync();
      }
      wrap.querySelectorAll('[data-list-item]').forEach(function (input) { input.addEventListener('input', saveList); });
      wrap.querySelectorAll('[data-list-del]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var rows = wrap.querySelectorAll('.list-row');
          if (rows[+btn.dataset.listDel]) rows[+btn.dataset.listDel].remove();
          saveList(); renderPanel();
        });
      });
      var add = wrap.querySelector('[data-list-add]');
      if (add) add.addEventListener('click', function () {
        props()[key] = (props()[key] ? props()[key] + (key === 'brands' ? ', ' : '\n') : '') + '新条目';
        sync(); renderPanel();
      });
    });
  }
  document.getElementById('undoBtn').addEventListener('click', function () {
    if (!history.length) return;
    blocks = JSON.parse(history.pop()); selected = -1; slideOpen = -1;
    renderTree(); renderPanel();
  });
  document.querySelectorAll('.editor-device button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.editor-device button').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      var frame = document.getElementById('previewFrame');
      frame.style.width = btn.dataset.w;
      frame.style.margin = btn.dataset.w === '100%' ? '0' : '0 auto';
    });
  });
  form.addEventListener('submit', function () { sync(); });
  renderTree(); renderPalette(); renderPanel(); bindPreview();
})();
