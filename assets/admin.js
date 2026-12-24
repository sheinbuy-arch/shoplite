/* ShopLite v1.3 后台交互（无依赖，防御式） */
(function () {
  'use strict';

  /* ---------- 1. 图标：16px 描边 SVG ---------- */
  var ICONS = {
    grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    box: '<path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-5 6-5s6 1.7 6 5"/><path d="M16 5a3.5 3.5 0 0 1 0 6.5M21 20c0-2.6-1.7-4.2-4-4.8"/>',
    percent: '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
    chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    book: '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V4H6.5A2.5 2.5 0 0 0 4 6.5v13Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
    brush: '<path d="m14.5 12.5 5-5a2.1 2.1 0 0 0-3-3l-5 5"/><path d="M11 9 4 16c-1 1-1.2 3.5-1 5 1.5.2 4 0 5-1l7-7"/>',
    settings: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.2 2.2M16.9 16.9l2.2 2.2M19.1 4.9l-2.2 2.2M7.1 16.9l-2.2 2.2"/>',
    folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>',
    apps: '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M3 9h18M9 21V9"/>',
    cart: '<circle cx="9" cy="20" r="1.6"/><circle cx="17" cy="20" r="1.6"/><path d="M2 3h3l2.6 12.5a1 1 0 0 0 1 .5h8.9a1 1 0 0 0 1-.8L20 7H6"/>',
    tag: '<path d="M12 2H2v10l9.3 9.3a1 1 0 0 0 1.4 0l8.6-8.6a1 1 0 0 0 0-1.4L12 2Z"/><circle cx="7" cy="7" r="1.5"/>',
    truck: '<path d="M1 5h13v11H1zM14 9h4l3 3v4h-7"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
    message: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10Z"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
    bell: '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    home: '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1V10Z"/>',
    store: '<path d="M3 9l1.5-5h15L21 9M3 9v11a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1V9M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M9 21v-6h6v6"/>',
    wallet: '<path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h3v-4Z"/>',
    layers: '<path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    shield: '<path d="M12 22s8-3.5 8-10V5l-8-3-8 3v7c0 6.5 8 10 8 10Z"/><path d="m9 11.5 2 2 4-4"/>',
    star: '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1L12 2Z"/>',
    image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>',
    help: '<circle cx="12" cy="12" r="9"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2.5-3 4"/><circle cx="12" cy="17.5" r=".6" fill="currentColor"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
    filter: '<path d="M22 3H2l8 9.5V19l4 2v-8.5L22 3Z"/>',
    megaphone: '<path d="m3 11 18-5v12L3 14v-3Z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>'
  };
  function svgIcon(name) {
    var body = ICONS[name] || ICONS.grid;
    return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + body + '</svg>';
  }
  // 菜单文字 -> 图标（顺序敏感，长词优先）
  var MENU_MAP = [
    [/仪表盘|概览|首页|工作台|dashboard/i, 'grid'],
    [/商品|产品|库存/, 'box'],
    [/分类|类目/, 'layers'],
    [/订单|交易/, 'cart'],
    [/客户|会员|用户/, 'users'],
    [/营销|优惠|折扣|促销|优惠券/, 'percent'],
    [/数据|报表|分析|统计/, 'chart'],
    [/内容|博客|文章|页面/, 'book'],
    [/主题|装修|外观|设计|店铺装修/, 'brush'],
    [/设置|系统/, 'settings'],
    [/素材|文件|媒体|图片/, 'folder'],
    [/应用|插件|模块|扩展/, 'apps'],
    [/物流|配送|运费|发货/, 'truck'],
    [/支付|财务|钱包|结算/, 'wallet'],
    [/消息|通知|评论|客服/, 'message'],
    [/域名|站点|网站/, 'globe'],
    [/权限|安全|角色/, 'shield'],
    [/标签/, 'tag'],
    [/商店|店铺|开店/, 'store'],
    [/推广|广告|公告/, 'megaphone'],
    [/帮助|指南|向导/, 'help'],
    [/评价|收藏/, 'star']
  ];
  // Unicode 符号 -> 图标（顶栏/侧栏兜底）
  var SYMBOL_MAP = {
    '▦': 'grid', '⊞': 'grid', '⌂': 'home', '🏠': 'home', '📦': 'box', '🛒': 'cart',
    '👥': 'users', '👤': 'users', '%': 'percent', '🏷': 'tag', '📊': 'chart', '📈': 'chart',
    '📖': 'book', '📝': 'book', '🎨': 'brush', '⚙': 'settings', '⚙️': 'settings',
    '📁': 'folder', '🗂': 'folder', '🧩': 'apps', '🔔': 'bell', '✉': 'mail', '✉️': 'mail',
    '🔍': 'search', '☰': 'menu', '🚚': 'truck', '💬': 'message', '⭐': 'star', '★': 'star',
    '🖼': 'image', '📄': 'file', '🌐': 'globe', '🛡': 'shield', '❓': 'help', '👁': 'eye'
  };
  function iconForText(text) {
    for (var i = 0; i < MENU_MAP.length; i++) if (MENU_MAP[i][0].test(text)) return MENU_MAP[i][1];
    return null;
  }
  function replaceIcons() {
    try {
      document.querySelectorAll('.adm-nav .ico').forEach(function (el) {
        if (el.querySelector('svg')) return;
        var link = el.closest('a,button,.adm-group-head');
        var text = link ? (link.textContent || '') : '';
        var name = iconForText(text) || SYMBOL_MAP[(el.textContent || '').trim()] || 'grid';
        el.innerHTML = svgIcon(name);
      });
      // 顶栏：.adm-top-ico / 搜索 / 折叠钮 / 顶栏链接里的符号
      document.querySelectorAll('.adm-top-ico, .adm-collapse').forEach(function (el) {
        if (el.querySelector('svg')) return;
        var hint = ((el.getAttribute('title') || '') + ' ' + (el.getAttribute('aria-label') || '') + ' ' + (el.textContent || ''));
        var name = iconForText(hint) || SYMBOL_MAP[(el.textContent || '').trim()];
        if (!name) {
          if (/搜索/.test(hint)) name = 'search';
          else if (/通知|消息|铃/.test(hint)) name = 'bell';
          else if (/邮件|邮箱/.test(hint)) name = 'mail';
          else if (el.classList.contains('adm-collapse')) name = 'menu';
          else name = 'bell';
        }
        // 保留角标
        var badge = el.querySelector('.notice-dot,.badge');
        var badgeHtml = badge ? badge.outerHTML : '';
        el.innerHTML = svgIcon(name) + badgeHtml;
      });
      document.querySelectorAll('.adm-search').forEach(function (el) {
        if (el.querySelector('svg')) return;
        var span = document.createElement('span');
        span.innerHTML = svgIcon('search');
        span.style.display = 'inline-flex';
        el.insertBefore(span, el.firstChild);
        // 去掉原有纯符号文本节点
        Array.prototype.slice.call(el.childNodes).forEach(function (n) {
          if (n.nodeType === 3 && /[🔍⌕]/.test(n.textContent)) n.textContent = '';
        });
      });
      document.querySelectorAll('.adm-top-right a .ico, .adm-top-right .ico').forEach(function (el) {
        if (el.querySelector('svg')) return;
        var name = SYMBOL_MAP[(el.textContent || '').trim()] || iconForText(el.closest('a') ? el.closest('a').textContent : '') || 'bell';
        el.innerHTML = svgIcon(name);
      });
    } catch (e) { /* 防御 */ }
  }

  /* ---------- 2. 批量条 ---------- */
  function bulkCheckboxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.bulk-id, input[type=checkbox][data-bulk], .adm-table tbody input[type=checkbox].row-check'));
  }
  function updateBulk() {
    try {
      var boxes = bulkCheckboxes();
      var checked = boxes.filter(function (b) { return b.checked; });
      document.body.classList.toggle('has-checked', checked.length > 0);
      document.querySelectorAll('[data-checked-count]').forEach(function (el) {
        el.textContent = String(checked.length);
      });
      boxes.forEach(function (b) {
        var tr = b.closest('tr');
        if (tr) tr.classList.toggle('is-checked', !!b.checked);
      });
      // 全选框状态
      document.querySelectorAll('.bulk-all, [data-bulk-all]').forEach(function (all) {
        if (!boxes.length) return;
        all.checked = checked.length === boxes.length;
        all.indeterminate = checked.length > 0 && checked.length < boxes.length;
      });
    } catch (e) {}
  }
  function initBulk() {
    document.addEventListener('change', function (ev) {
      var t = ev.target;
      if (!t || t.type !== 'checkbox') return;
      if (t.classList.contains('bulk-all') || t.hasAttribute('data-bulk-all')) {
        bulkCheckboxes().forEach(function (b) {
          // 分页隐藏行也一并勾选/取消，保持状态一致
          b.checked = t.checked;
        });
      }
      if (t.classList.contains('bulk-id') || t.hasAttribute('data-bulk') || t.classList.contains('bulk-all') || t.hasAttribute('data-bulk-all')) updateBulk();
    });
    updateBulk();
  }

  /* ---------- 3. 确认弹窗 ---------- */
  var modalState = null;
  function closeModal() {
    var mask = document.querySelector('.adm-modal-mask[data-adm-confirm]');
    if (mask) mask.remove();
    document.removeEventListener('keydown', onModalKey, true);
    modalState = null;
  }
  function onModalKey(ev) {
    if (ev.key === 'Escape') { ev.preventDefault(); closeModal(); }
    if (ev.key === 'Enter' && modalState) { ev.preventDefault(); var fn = modalState.onConfirm; closeModal(); if (fn) fn(); }
  }
  function showConfirm(message, onConfirm) {
    closeModal();
    var mask = document.createElement('div');
    mask.className = 'adm-modal-mask';
    mask.setAttribute('data-adm-confirm', '1');
    mask.innerHTML =
      '<div class="adm-modal" role="alertdialog" aria-modal="true" aria-label="提示">' +
      '<div class="adm-modal-head"><span>提示</span><button type="button" class="adm-modal-close" data-close aria-label="关闭">&times;</button></div>' +
      '<div class="adm-modal-body"></div>' +
      '<div class="adm-modal-foot"><button type="button" class="btn" data-cancel>取消</button>' +
      '<button type="button" class="btn danger-solid" data-ok>确定</button></div></div>';
    mask.querySelector('.adm-modal-body').textContent = message || '确定要执行此操作吗？';
    document.body.appendChild(mask);
    modalState = { onConfirm: onConfirm };
    document.addEventListener('keydown', onModalKey, true);
    mask.addEventListener('click', function (ev) { if (ev.target === mask) closeModal(); });
    mask.querySelector('[data-close]').addEventListener('click', closeModal);
    mask.querySelector('[data-cancel]').addEventListener('click', closeModal);
    mask.querySelector('[data-ok]').addEventListener('click', function () {
      var fn = modalState && modalState.onConfirm;
      closeModal();
      if (fn) fn();
    });
    var ok = mask.querySelector('[data-ok]');
    if (ok) ok.focus();
  }
  function extractConfirmMsg(code) {
    if (!code) return '';
    var m = String(code).match(/confirm\(\s*(['"])((?:\\.|(?!\1).)*)\1\s*\)/);
    if (m) return m[2].replace(/\\n/g, '\n').replace(/\\(['"])/g, '$1');
    return '';
  }
  function initConfirm() {
    // form[onsubmit*=confirm]
    document.querySelectorAll('form[onsubmit]').forEach(function (form) {
      var code = form.getAttribute('onsubmit') || '';
      if (code.indexOf('confirm') === -1) return;
      var msg = extractConfirmMsg(code) || '确定要执行此操作吗？';
      form.removeAttribute('onsubmit');
      form.addEventListener('submit', function (ev) {
        if (form.dataset.admConfirmed === '1') { delete form.dataset.admConfirmed; return; }
        ev.preventDefault();
        // 必须保留触发提交的按钮：删除等动作靠按钮的 name/value（如 action=delete）
        // 区分，无参 requestSubmit()/submit() 会丢掉它，后端收到空 action 直接重定向，
        // 表现为「点了删除东西还在」。
        var submitter = ev.submitter || form.querySelector('button[type=submit],button:not([type]),input[type=submit]');
        showConfirm(msg, function () {
          form.dataset.admConfirmed = '1';
          if (form.requestSubmit) {
            try { form.requestSubmit(submitter || undefined); return; } catch (e) { /* 落到兜底 */ }
          }
          if (submitter && submitter.name) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = submitter.name; hidden.value = submitter.value || '';
            form.appendChild(hidden);
          }
          form.submit();
        });
      });
    });
    // button/a[data-confirm]（含 form 内提交按钮）
    document.addEventListener('click', function (ev) {
      var el = ev.target.closest ? ev.target.closest('[data-confirm]') : null;
      if (!el || el.dataset.admConfirmed === '1') return;
      var msg = el.getAttribute('data-confirm') || '确定要执行此操作吗？';
      ev.preventDefault();
      ev.stopPropagation();
      showConfirm(msg, function () {
        el.dataset.admConfirmed = '1';
        try {
          var form = el.form || el.closest('form');
          if (el.tagName === 'A' && el.href && el.getAttribute('href') !== '#') { window.location.href = el.href; return; }
          if (form && (el.type === 'submit' || !el.type)) {
            form.dataset.admConfirmed = '1';
            if (form.requestSubmit) form.requestSubmit(el); else form.submit();
          } else {
            el.click();
          }
        } finally {
          setTimeout(function () { delete el.dataset.admConfirmed; }, 0);
        }
      });
    }, true);
    // button[onclick*=confirm] 兜底
    document.querySelectorAll('button[onclick], a[onclick], input[onclick]').forEach(function (el) {
      var code = el.getAttribute('onclick') || '';
      if (code.indexOf('confirm') === -1 || el.hasAttribute('data-confirm')) return;
      var msg = extractConfirmMsg(code) || '确定要执行此操作吗？';
      el.removeAttribute('onclick');
      el.addEventListener('click', function (ev) {
        if (el.dataset.admConfirmed === '1') return;
        ev.preventDefault();
        showConfirm(msg, function () {
          el.dataset.admConfirmed = '1';
          var form = el.form || el.closest('form');
          if (form && (el.type === 'submit')) { form.dataset.admConfirmed = '1'; if (form.requestSubmit) form.requestSubmit(el); else form.submit(); }
          else if (el.tagName === 'A' && el.href) window.location.href = el.href;
          setTimeout(function () { delete el.dataset.admConfirmed; }, 0);
        });
      });
    });
  }

  /* ---------- 4. 表格分页 ---------- */
  function initPagination() {
    document.querySelectorAll('table.adm-table').forEach(function (table) {
      try {
        if (table.dataset.admPaginated === '1') return;
        var tbody = table.tBodies && table.tBodies[0];
        if (!tbody) return;
        var rows = Array.prototype.slice.call(tbody.rows).filter(function (r) {
          return !r.querySelector('td.adm-empty') && !/暂无/.test(r.textContent || '') || tbody.rows.length > 1;
        });
        // 空状态单行不分页
        if (tbody.rows.length === 1 && /暂无|没有|无数据/.test(tbody.rows[0].textContent || '')) return;
        var forced = table.hasAttribute('data-paginate');
        if (!forced && rows.length <= 20) return;
        if (!rows.length) return;
        table.dataset.admPaginated = '1';
        var perPage = parseInt(table.getAttribute('data-paginate') || '20', 10);
        if ([10, 20, 50].indexOf(perPage) === -1) perPage = 20;
        var page = 1;
        var pager = document.createElement('div');
        pager.className = 'adm-pager';
        var anchor = table.closest('.table-scroll') || table;
        anchor.parentNode.insertBefore(pager, anchor.nextSibling);
        function totalPages() { return Math.max(1, Math.ceil(rows.length / perPage)); }
        function render() {
          var tp = totalPages();
          if (page > tp) page = tp;
          if (page < 1) page = 1;
          var start = (page - 1) * perPage;
          rows.forEach(function (r, i) {
            r.style.display = (i >= start && i < start + perPage) ? '' : 'none';
          });
          var html = '<span class="pager-total">共 ' + rows.length + ' 条</span>';
          html += '<select data-pager-size aria-label="每页条数">' +
            [10, 20, 50].map(function (n) {
              return '<option value="' + n + '"' + (n === perPage ? ' selected' : '') + '>' + n + ' 条/页</option>';
            }).join('') + '</select>';
          html += '<button type="button" data-pager="prev"' + (page <= 1 ? ' disabled' : '') + ' aria-label="上一页">&lsaquo;</button>';
          var nums = [];
          for (var p = 1; p <= tp; p++) {
            if (p === 1 || p === tp || Math.abs(p - page) <= 2) nums.push(p);
            else if (nums[nums.length - 1] !== '…') nums.push('…');
          }
          nums.forEach(function (p) {
            if (p === '…') html += '<span class="pager-ellipsis">…</span>';
            else html += '<button type="button" data-pager="' + p + '"' + (p === page ? ' class="on" aria-current="page"' : '') + '>' + p + '</button>';
          });
          html += '<button type="button" data-pager="next"' + (page >= tp ? ' disabled' : '') + ' aria-label="下一页">&rsaquo;</button>';
          pager.innerHTML = html;
          pager.querySelectorAll('[data-pager]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var v = btn.getAttribute('data-pager');
              if (v === 'prev') page--;
              else if (v === 'next') page++;
              else page = parseInt(v, 10) || 1;
              render();
            });
          });
          var sel = pager.querySelector('[data-pager-size]');
          if (sel) sel.addEventListener('change', function () {
            perPage = parseInt(sel.value, 10) || 20;
            page = 1;
            render();
          });
        }
        render();
      } catch (e) {}
    });
  }

  /* ---------- 5. 筛选抽屉 ---------- */
  function ensureDrawerMask() {
    var mask = document.querySelector('.adm-drawer-mask');
    if (!mask) {
      mask = document.createElement('div');
      mask.className = 'adm-drawer-mask';
      document.body.appendChild(mask);
      mask.addEventListener('click', closeDrawers);
    }
    return mask;
  }
  function closeDrawers() {
    document.querySelectorAll('.adm-drawer.open').forEach(function (d) { d.classList.remove('open'); });
    var mask = document.querySelector('.adm-drawer-mask');
    if (mask) mask.classList.remove('open');
    document.body.style.overflow = '';
  }
  function openDrawer(drawer) {
    if (!drawer) return;
    ensureDrawerMask().classList.add('open');
    drawer.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
  function initDrawers() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest ? ev.target.closest('[data-drawer]') : null;
      if (btn) {
        var sel = btn.getAttribute('data-drawer');
        var drawer = null;
        if (sel) {
          drawer = document.querySelector(sel.charAt(0) === '#' || sel.charAt(0) === '.' ? sel : '#' + sel);
        }
        if (!drawer) drawer = document.querySelector('.adm-drawer');
        if (drawer) { ev.preventDefault(); openDrawer(drawer); }
        return;
      }
      var closer = ev.target.closest ? ev.target.closest('[data-drawer-close], .adm-drawer [data-close]') : null;
      if (closer) { ev.preventDefault(); closeDrawers(); return; }
      var reset = ev.target.closest ? ev.target.closest('[data-drawer-reset]') : null;
      if (reset) {
        var d = reset.closest('.adm-drawer');
        if (d) {
          d.querySelectorAll('input,select,textarea').forEach(function (f) {
            if (f.type === 'checkbox' || f.type === 'radio') f.checked = f.defaultChecked;
            else f.value = f.defaultValue || '';
          });
          var form = d.querySelector('form');
          if (form) form.reset();
        }
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') closeDrawers();
    });
  }

  /* ---------- 6. 开关 + 文件输入 ---------- */
  function initSwitchAndFile() {
    document.querySelectorAll('input[type=checkbox][data-switch]').forEach(function (el) {
      el.classList.add('switch');
    });
    document.querySelectorAll('input[type=file]').forEach(function (input) {
      try {
        if (input.dataset.admFileDone === '1' || input.closest('.file-btn')) return;
        input.dataset.admFileDone = '1';
        var wrap = document.createElement('span');
        wrap.className = 'file-btn';
        input.parentNode.insertBefore(wrap, input);
        var label = document.createElement('span');
        label.className = 'file-btn-label';
        label.textContent = input.getAttribute('data-file-label') || '选择文件';
        var name = document.createElement('span');
        name.className = 'file-name';
        name.textContent = '未选择文件';
        wrap.appendChild(label);
        wrap.appendChild(input);
        wrap.appendChild(name);
        input.addEventListener('change', function () {
          if (input.files && input.files.length) {
            name.textContent = Array.prototype.map.call(input.files, function (f) { return f.name; }).join('、');
          } else name.textContent = '未选择文件';
        });
      } catch (e) {}
    });
  }

  /* ---------- 7. 空状态 ---------- */
  function initEmpty() {
    document.querySelectorAll('table.adm-table tbody, .adm-table tbody').forEach(function (tbody) {
      try {
        if (tbody.rows.length !== 1) return;
        var row = tbody.rows[0];
        var text = (row.textContent || '').trim();
        if (/暂无|没有数据|无数据|暂无数据|暂无记录/.test(text)) {
          row.querySelectorAll('td').forEach(function (td) { td.classList.add('adm-empty'); });
          row.classList.add('adm-empty-row');
        }
      } catch (e) {}
    });
    document.querySelectorAll('.empty-note').forEach(function (el) { el.classList.add('adm-empty'); });
  }

  /* ---------- 8. 字符计数 ---------- */
  function initCharCount() {
    document.querySelectorAll('[data-count]').forEach(function (el) {
      try {
        // 用法A: 输入本身带 data-count="60"；用法B: 计数元素 data-count="#inputId" 或 data-count-target
        var input = null, max = 0, counter = null;
        var val = el.getAttribute('data-count') || '';
        if (/^\d+$/.test(val) && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA')) {
          input = el; max = parseInt(val, 10);
          counter = el.parentNode.querySelector('.char-count');
          if (!counter) {
            counter = document.createElement('div');
            counter.className = 'char-count';
            el.parentNode.insertBefore(counter, el.nextSibling);
          }
        } else {
          var sel = el.getAttribute('data-count-target') || val;
          input = sel ? document.querySelector(sel.charAt(0) === '#' || sel.charAt(0) === '.' ? sel : '#' + sel) : null;
          if (!input) input = el.previousElementSibling;
          counter = el.classList.contains('char-count') ? el : (el.querySelector('.char-count') || el);
          max = parseInt(el.getAttribute('data-count-max') || (input && input.getAttribute('maxlength')) || '0', 10) || 0;
        }
        if (!input || !counter) return;
        if (!max) max = parseInt(input.getAttribute('maxlength') || '0', 10) || 0;
        function update() {
          var n = (input.value || '').length;
          counter.textContent = max ? (n + '/' + max) : String(n);
          counter.classList.toggle('over', !!max && n > max);
        }
        input.addEventListener('input', update);
        update();
      } catch (e) {}
    });
    // 已有 .char-count[data-for] 兜底
    document.querySelectorAll('.char-count[data-for]').forEach(function (counter) {
      try {
        var input = document.querySelector('#' + counter.getAttribute('data-for'));
        if (!input) return;
        var max = parseInt(counter.getAttribute('data-max') || input.getAttribute('maxlength') || '0', 10) || 0;
        function update() {
          var n = (input.value || '').length;
          counter.textContent = max ? (n + '/' + max) : String(n);
          counter.classList.toggle('over', !!max && n > max);
        }
        input.addEventListener('input', update);
        update();
      } catch (e) {}
    });
  }


  /* ---------- v1.3.2：下拉 / 编辑表头 / 金额列对齐 ---------- */
  function initDropdowns() {
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest ? ev.target.closest('[data-dropdown-btn]') : null;
      // 面板内点选（编辑表头勾选列等）不关闭面板，可连续勾选多项
      var inside = ev.target.closest ? ev.target.closest('.col-picker-panel,.adm-dropdown-menu') : null;
      document.querySelectorAll('.adm-dropdown.open,.col-picker.open').forEach(function (d) {
        if (inside && d.contains(inside)) return;
        if (!btn || d !== btn.closest('.adm-dropdown,.col-picker')) d.classList.remove('open');
      });
      if (btn) {
        var wrap = btn.closest('.adm-dropdown,.col-picker');
        if (wrap) wrap.classList.toggle('open');
      }
    });
  }
  function initColPicker() {
    document.querySelectorAll('[data-col-picker]').forEach(function (panel) {
      var table = document.querySelector(panel.getAttribute('data-col-picker'));
      if (!table) return;
      var key = 'sl-cols-' + (table.id || 'table');
      var saved = {};
      try { saved = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {}
      function apply(col, show) {
        table.querySelectorAll('[data-col="' + col + '"]').forEach(function (el) {
          el.style.display = show ? '' : 'none';
        });
        relayoutSticky();
      }
      // 固定列偏移按当前可见列重算：隐藏图片/操作列后标题列贴紧，不留空白带
      function relayoutSticky() {
        var head = table.querySelector('thead tr');
        if (!head) return;
        var left = 0;
        Array.prototype.forEach.call(head.children, function (th) {
          if (!th.classList.contains('sticky-l')) return;
          var col = th.getAttribute('data-col');
          table.querySelectorAll('.sticky-l' + (col ? '[data-col="' + col + '"]' : '.col-check')).forEach(function (el) {
            el.style.left = left + 'px';
          });
          if (th.style.display !== 'none') left += th.offsetWidth;
        });
      }
      window.addEventListener('resize', relayoutSticky);
      panel.querySelectorAll('input[type=checkbox][data-col-toggle]').forEach(function (cb) {
        var col = cb.getAttribute('data-col-toggle');
        if (col in saved) cb.checked = !!saved[col];
        apply(col, cb.checked);
        cb.addEventListener('change', function () {
          saved[col] = cb.checked;
          try { localStorage.setItem(key, JSON.stringify(saved)); } catch (e) {}
          apply(col, cb.checked);
        });
      });
    });
  }
  function initMoneyAlign() {
    // 纯金额单元格右对齐，表头同步
    document.querySelectorAll('.adm-table').forEach(function (table) {
      var moneyCols = {};
      table.querySelectorAll('tbody tr, tr').forEach(function (tr) {
        Array.prototype.forEach.call(tr.children, function (td, i) {
          if (td.tagName !== 'TD') return;
          var t = (td.textContent || '').trim();
          if (/^-?[$€£¥][\d,]+\.\d{2}$/.test(t)) { td.classList.add('num'); moneyCols[i] = true; }
        });
      });
      var head = table.querySelector('tr');
      if (head) Array.prototype.forEach.call(head.children, function (th, i) {
        if (moneyCols[i]) th.classList.add('num');
      });
    });
  }

  function init() {
    replaceIcons();
    initBulk();
    initConfirm();
    initEmpty();
    initPagination();
    initDrawers();
    initSwitchAndFile();
    initCharCount();
    initDropdowns();
    initColPicker();
    initMoneyAlign();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();

  // 供父页面按需调用
  window.ShopLiteAdmin = {
    icons: ICONS, svgIcon: svgIcon, replaceIcons: replaceIcons,
    showConfirm: showConfirm, closeModal: closeModal,
    openDrawer: openDrawer, closeDrawers: closeDrawers,
    updateBulk: updateBulk, initPagination: initPagination
  };
})();

/* v1.3.2 统一图片选择器：上传 / 素材库弹窗（搜索+分页+弹窗内上传）/ 删除 / URL 高级入口 */
(function () {
  var cfg = window.SL_ADMIN || { base: '', csrf: '' };
  function api(path) { return (cfg.base || '') + '/' + path; }
  function uploadFile(file, done) {
    var fd = new FormData(); fd.append('file', file); fd.append('_csrf', cfg.csrf);
    fetch(api('admin/media-upload'), { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j.ok) done(j); else alert(j.error || '上传失败'); })
      .catch(function () { alert('上传失败，请重试'); });
  }
  function openMaterials(onPick) {
    var mask = document.createElement('div'); mask.className = 'mat-modal-mask';
    mask.innerHTML = '<div class="mat-modal" role="dialog" aria-label="从素材库选择">'
      + '<div class="mat-modal-head"><strong>从素材库选择</strong>'
      + '<span class="mat-modal-tools"><input type="search" placeholder="搜索素材…" data-mat-q>'
      + '<button type="button" class="btn" data-mat-upload>上传图片</button>'
      + '<input type="file" accept="image/*" hidden data-mat-file data-adm-file-done="1">'
      + '<button type="button" class="btn ghost" data-mat-close>关闭</button></span></div>'
      + '<div class="mat-modal-body">加载中…</div>'
      + '<div class="mat-modal-foot"><button type="button" class="btn" data-mat-prev>上一页</button>'
      + '<span data-mat-page></span><button type="button" class="btn" data-mat-next>下一页</button></div></div>';
    document.body.appendChild(mask);
    var page = 1, pages = 1, q = '';
    function load() {
      fetch(api('admin/media-list') + '?q=' + encodeURIComponent(q) + '&page=' + page)
        .then(function (r) { return r.json(); }).then(function (j) {
          pages = j.pages || 1;
          mask.querySelector('[data-mat-page]').textContent = '第 ' + page + ' / ' + pages + ' 页 · 共 ' + (j.total || 0) + ' 张';
          var body = mask.querySelector('.mat-modal-body');
          if (!j.items || !j.items.length) { body.innerHTML = '<p class="muted">素材库暂无图片，点右上角「上传图片」传一张。</p>'; return; }
          body.innerHTML = '<div class="mat-modal-grid">' + j.items.map(function (m, i) {
            return '<button type="button" class="mat-item" data-i="' + i + '" title="' + m.path + '"><img src="' + m.url + '" alt=""><span>' + m.path.split('/').pop() + '</span></button>';
          }).join('') + '</div>';
          body.querySelectorAll('.mat-item').forEach(function (b) {
            b.addEventListener('click', function () { var m = j.items[+b.dataset.i]; mask.remove(); onPick(m.path, m.url); });
          });
        }).catch(function () { mask.querySelector('.mat-modal-body').textContent = '素材加载失败'; });
    }
    load();
    mask.querySelector('[data-mat-close]').addEventListener('click', function () { mask.remove(); });
    mask.addEventListener('click', function (e) { if (e.target === mask) mask.remove(); });
    var qt = null;
    mask.querySelector('[data-mat-q]').addEventListener('input', function (e) {
      clearTimeout(qt); qt = setTimeout(function () { q = e.target.value.trim(); page = 1; load(); }, 300);
    });
    mask.querySelector('[data-mat-prev]').addEventListener('click', function () { if (page > 1) { page--; load(); } });
    mask.querySelector('[data-mat-next]').addEventListener('click', function () { if (page < pages) { page++; load(); } });
    var file = mask.querySelector('[data-mat-file]');
    mask.querySelector('[data-mat-upload]').addEventListener('click', function () { file.click(); });
    file.addEventListener('change', function () {
      if (file.files[0]) uploadFile(file.files[0], function () { page = 1; q = ''; mask.querySelector('[data-mat-q]').value = ''; load(); });
    });
  }
  function setPicker(picker, path, url) {
    picker.querySelector('[data-img-value]').value = path;
    var urlInput = picker.querySelector('[data-img-url]'); if (urlInput) urlInput.value = path;
    var prev = picker.querySelector('[data-img-preview]');
    prev.innerHTML = path ? '<img src="' + (url || path) + '" alt="">' : '无';
    picker.querySelector('[data-img-value]').dispatchEvent(new Event('change', { bubbles: true }));
  }
  function initPickers() {
    document.querySelectorAll('[data-img-picker]').forEach(function (picker) {
      if (picker.dataset.imgReady) return; picker.dataset.imgReady = '1';
      var file = picker.querySelector('[data-img-file]');
      picker.querySelector('[data-img-upload]').addEventListener('click', function () { file.click(); });
      file.addEventListener('change', function () {
        if (file.files[0]) uploadFile(file.files[0], function (j) { setPicker(picker, j.path, j.url); });
        file.value = '';
      });
      picker.querySelector('[data-img-materials]').addEventListener('click', function () {
        openMaterials(function (path, url) { setPicker(picker, path, url); });
      });
      picker.querySelector('[data-img-clear]').addEventListener('click', function () { setPicker(picker, '', ''); });
      var urlInput = picker.querySelector('[data-img-url]');
      if (urlInput) urlInput.addEventListener('input', function () {
        picker.querySelector('[data-img-value]').value = urlInput.value.trim();
        var prev = picker.querySelector('[data-img-preview]');
        prev.innerHTML = urlInput.value.trim() ? '<img src="' + urlInput.value.trim() + '" alt="">' : '无';
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initPickers);
  else initPickers();
  window.SLImagePicker = { open: openMaterials, upload: uploadFile, init: initPickers };
})();

/* 统一商品选择器：弹窗搜索分页，带缩略图/标题/价格 */
(function () {
  function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
  function base(){return (window.SL_ADMIN&&window.SL_ADMIN.base)||''}
  function init(){
    document.querySelectorAll('[data-prod-picker]').forEach(function(root){
      if(root.dataset.ppInit)return; root.dataset.ppInit='1';
      var hidden=root.querySelector('[data-pp-value]'),openBtn=root.querySelector('[data-pp-open]'),
          clearBtn=root.querySelector('[data-pp-clear]'),field=root.dataset.valueField||'id';
      function setVal(it){
        hidden.value=it?(field==='slug'?it.slug:it.id):(field==='slug'?'':'0');
        openBtn.innerHTML=it
          ?'<img src="'+esc(it.img)+'" alt=""><span class="prod-picker-main"><strong>'+esc(it.title)+'</strong><small>'+esc(it.price)+(it.status!=='active'?' · 草稿':'')+'</small></span><span class="prod-picker-arrow">▾</span>'
          :'<span class="prod-picker-none">请选择商品</span><span class="prod-picker-arrow">▾</span>';
        if(clearBtn)clearBtn.hidden=!it;
        hidden.dispatchEvent(new Event('change',{bubbles:true}));
      }
      if(clearBtn)clearBtn.addEventListener('click',function(){setVal(null)});
      openBtn.addEventListener('click',function(){
        var mask=document.createElement('div');mask.className='adm-modal-mask';
        mask.innerHTML='<div class="adm-modal scope-modal"><div class="adm-modal-head"><strong>选择商品</strong>'
          +'<button type="button" class="adm-modal-close" aria-label="关闭">&times;</button></div>'
          +'<div style="padding:12px 16px 0"><input type="search" placeholder="搜索商品名称 / SKU…" style="width:100%;max-width:none"></div>'
          +'<div class="scope-list"></div>'
          +'<div class="adm-modal-foot"><span class="muted"></span><button type="button" class="btn" data-more hidden>显示更多</button></div></div>';
        document.body.appendChild(mask);
        var list=mask.querySelector('.scope-list'),search=mask.querySelector('input[type=search]'),
            more=mask.querySelector('[data-more]'),count=mask.querySelector('.adm-modal-foot .muted');
        var page=1,q='',loading=false;
        function load(reset){
          if(loading)return;loading=true;
          if(reset){page=1;list.innerHTML='<p class="muted" style="padding:16px">加载中…</p>'}
          fetch(base()+'/admin/product-search?q='+encodeURIComponent(q)+'&page='+page,{credentials:'same-origin'})
            .then(function(r){return r.json()}).then(function(j){
              loading=false;
              var html=(j.items||[]).map(function(it){
                return '<button type="button" class="scope-item prod-pick-item" data-id="'+it.id+'">'
                  +'<img src="'+esc(it.img)+'" alt=""><span class="scope-item-main"><strong>'+esc(it.title)+'</strong>'
                  +'<small>'+esc(it.price)+(it.status!=='active'?' · 草稿':'')+'</small></span></button>'}).join('');
              if(reset)list.innerHTML=html||'<p class="muted" style="padding:16px">没有匹配的商品</p>';
              else list.insertAdjacentHTML('beforeend',html);
              count.textContent='共 '+j.total+' 件，已显示 '+list.querySelectorAll('.prod-pick-item').length+' 件';
              more.hidden=!(j.page<j.pages);
              list.querySelectorAll('.prod-pick-item:not([data-bound])').forEach(function(b){
                b.dataset.bound='1';
                b.addEventListener('click',function(){
                  var it=(j.items||[]).filter(function(x){return String(x.id)===b.dataset.id})[0];
                  if(it){setVal(it);mask.remove()}
                });
              });
            }).catch(function(){loading=false;list.innerHTML='<p class="muted" style="padding:16px">加载失败，请重试</p>'});
        }
        var timer=null;
        search.addEventListener('input',function(){clearTimeout(timer);timer=setTimeout(function(){q=search.value.trim();load(true)},250)});
        more.addEventListener('click',function(){page++;load(false)});
        mask.querySelector('.adm-modal-close').addEventListener('click',function(){mask.remove()});
        mask.addEventListener('click',function(e){if(e.target===mask)mask.remove()});
        load(true);search.focus();
      });
    });
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
  window.SLProductPicker={init:init};
})();

/* 选品勾选网格 / 表格行搜索过滤（带图选品） */
(function(){
  function init(){
    document.querySelectorAll('[data-check-filter]').forEach(function(inp){
      if(inp.dataset.cfInit)return;inp.dataset.cfInit='1';
      var grid=inp.parentElement.querySelector('[data-check-grid]')||inp.nextElementSibling;
      inp.addEventListener('input',function(){
        var q=inp.value.trim().toLowerCase();
        if(!grid)return;
        grid.querySelectorAll('label.check').forEach(function(l){
          l.style.display=(!q||l.textContent.toLowerCase().indexOf(q)>=0)?'':'none';
        });
      });
    });
    document.querySelectorAll('[data-row-filter]').forEach(function(inp){
      if(inp.dataset.rfInit)return;inp.dataset.rfInit='1';
      var box=inp.closest('section'),table=box?box.querySelector('[data-filter-table]'):null;
      inp.addEventListener('input',function(){
        var q=inp.value.trim().toLowerCase();
        if(!table)return;
        table.querySelectorAll('tr').forEach(function(tr,i){
          if(i===0)return;
          tr.style.display=(!q||tr.textContent.toLowerCase().indexOf(q)>=0)?'':'none';
        });
      });
    });
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
