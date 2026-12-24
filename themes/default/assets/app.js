// ShopLite v1.2 theme JS: cart drawer (window.SL_CART_DRAWER) + variant picker (pill/select + variant image)
// + quick add + plugin click tracking (data-plugin)
function slUrl(p){return ((window.SL&&window.SL.base)||'')+'/'+p;}
function slCsrf(){return (window.SL&&window.SL.csrf)||'';}
function toast(msg){var t=document.getElementById('toast');if(!t)return;t.textContent=msg;t.classList.add('show');setTimeout(function(){t.classList.remove('show')},2200);}
function cartDrawerMode(){
  var m=window.SL_CART_DRAWER||(window.SL&&window.SL.cartDrawer)||'drawer';
  return (m==='page'||m==='stay')?m:'drawer';
}
function openCart(){document.body.classList.add('cart-open');refreshCart();}
function closeCart(){document.body.classList.remove('cart-open');}
// 加购后行为：drawer=打开抽屉 / page=跳购物车页 / stay=停留当前页（仅 toast）
function afterAddToCart(data){
  if(data)renderCart(data);
  var mode=cartDrawerMode();
  if(mode==='page'){window.location=slUrl('cart');return;}
  if(mode==='drawer')openCart();
  toast('Added to cart ✓');
}

function escHtml(s){
  return String(s==null?'':s).replace(/[&<>"']/g,function(c){
    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
  });
}
function renderCart(data){
  if(!data)return;
  var count=document.getElementById('cartCount');if(count)count.textContent=data.count;
  var dc=document.getElementById('drawerCount');if(dc)dc.textContent=data.count;
  var sub=document.getElementById('drawerSubtotal');if(sub)sub.textContent=data.subtotal_fmt||'';
  var fs=document.getElementById('freeShip');
  if(fs){
    if(data.free_threshold>0){
      var pct=data.free_threshold>0?Math.min(100,data.subtotal/data.free_threshold*100):100;
      fs.innerHTML=(data.free_remaining>0
        ? '<p style="margin:0 0 8px">Add <strong>'+escHtml(data.free_remaining_fmt)+'</strong> more for free shipping</p>'
        : '<p style="margin:0 0 8px">🎉 Free standard shipping unlocked!</p>')
        +'<div class="progress"><span style="width:'+pct+'%"></span></div>';
    }else fs.innerHTML='';
  }
  var box=document.getElementById('drawerItems');if(!box)return;
  if(!data.items||!data.items.length){box.innerHTML='<p class="muted" style="text-align:center;padding:40px 0">Your cart is empty.</p>';return;}
  box.innerHTML=data.items.map(function(i){
    return '<div class="drawer-item"><img src="'+escHtml(i.image)+'" alt=""><div class="di-main">'
      +'<a class="di-title" href="'+escHtml(i.url)+'">'+escHtml(i.title)+'</a>'
      +(i.variant_label?'<small>'+escHtml(i.variant_label)+'</small>':'')
      +'<small>'+escHtml(i.price_fmt)+'</small>'
      +'<span class="di-qty"><button onclick="updateQty(\''+escHtml(i.key)+'\','+(i.qty-1)+')">−</button><span>'+i.qty+'</span>'
      +'<button onclick="updateQty(\''+escHtml(i.key)+'\','+(i.qty+1)+')">+</button></span></div>'
      +'<strong>'+escHtml(i.line_total_fmt)+'</strong></div>';
  }).join('')+(data.gift
    ? '<div class="drawer-item gift-item"><img src="'+escHtml(data.gift.image)+'" alt=""><div class="di-main">'
      +'<a class="di-title" href="'+escHtml(data.gift.url)+'">'+escHtml(data.gift.title)+'</a>'
      +'<span class="gift-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8"/><path d="M12 8v13"/><path d="M12 8s-4.5.2-4.5-2.3C7.5 3.9 9.6 3 10.8 4 12 5 12 8 12 8z"/><path d="M12 8s4.5.2 4.5-2.3C16.5 3.9 14.4 3 13.2 4 12 5 12 8 12 8z"/></svg>Free gift</span></div>'
      +'<strong>'+escHtml(data.gift.price_fmt)+'</strong></div>'
    : '');
}
function refreshCart(){
  fetch(slUrl('api/cart')).then(function(r){return r.json()}).then(renderCart).catch(function(){});
}
function updateQty(key,qty){
  var body=new URLSearchParams({_csrf:slCsrf(),key:key,qty:qty});
  fetch(slUrl('api/cart/update'),{method:'POST',body:body}).then(function(r){return r.json()}).then(renderCart).catch(function(){});
}
function postAddToCart(productId,variantId,qty,buyNow){
  if(window.fbq)fbq('track','AddToCart');
  if(window.gtag)gtag('event','add_to_cart');
  if(window.ttq)ttq.track('AddToCart');
  var body=new URLSearchParams({_csrf:slCsrf(),product_id:productId,variant_id:variantId||0,qty:qty||1});
  if(buyNow){
    body.append('buy_now','1');
    return fetch(slUrl('api/cart/add'),{method:'POST',body:body}).then(function(){window.location=slUrl('checkout');});
  }
  return fetch(slUrl('api/cart/add'),{method:'POST',body:body})
    .then(function(r){return r.json()})
    .then(function(data){
      if(data&&data.error){toast(data.error);return data;}
      afterAddToCart(data);
      return data;
    })
    .catch(function(){toast('Could not add to cart');});
}
// 卡片快速加购：无变体/单变体直接加默认变体并开抽屉；多变体按钮是跳详情的链接
function quickAdd(btn){
  var pid=parseInt(btn.dataset.quickAdd,10);
  if(!pid||btn.disabled)return;
  var vid=parseInt(btn.dataset.variantId||'0',10)||0;
  btn.disabled=true;btn.classList.add('is-adding');
  postAddToCart(pid,vid,1,false).then(function(){
    btn.disabled=false;btn.classList.remove('is-adding');
  });
}

// ---- product page ----
var chosen={o1:null,o2:null,o3:null};
function currentVariant(){
  if(!window.SL_PRODUCT||!SL_PRODUCT.variants||!SL_PRODUCT.variants.length)return null;
  return SL_PRODUCT.variants.find(function(v){
    return (chosen.o1===null||v.o1===chosen.o1)&&(chosen.o2===null||!v.o2||v.o2===chosen.o2)&&(chosen.o3===null||!v.o3||v.o3===chosen.o3);
  })||null;
}
function fmtPrice(n){
  var rate=(window.SL_PRODUCT&&SL_PRODUCT.currencyRate)||1;
  return ((window.SL_PRODUCT&&SL_PRODUCT.currencySymbol)||'$')+(n*rate).toFixed(2);
}
function setMainImage(src){
  if(!src)return;
  var img=document.getElementById('mainImg');
  if(img)img.src=src;
  document.querySelectorAll('.gallery-thumbs .thumb').forEach(function(t){
    var ti=t.querySelector('img');
    var on=!!(ti&&ti.src===src);t.classList.toggle('on',on);
    if(on)t.scrollIntoView({block:'nearest',inline:'nearest'});
  });
}
function syncVariant(){
  var v=currentVariant();if(!v)return;
  var price=document.getElementById('priceNow');
  if(price)price.textContent=fmtPrice(v.price);
  var compare=document.getElementById('compareNow');
  if(compare){
    var cmp=v.compare_price>0?v.compare_price:((window.SL_PRODUCT&&SL_PRODUCT.comparePrice)||0);
    if(cmp>v.price){compare.textContent=fmtPrice(cmp);compare.hidden=false;}
    else compare.hidden=true;
    var badge=document.getElementById('discountBadge');
    if(badge){
      if(cmp>v.price){badge.textContent='-'+Math.round((1-v.price/cmp)*100)+'%';badge.hidden=false;}
      else badge.hidden=true;
    }
  }
  var stock=document.getElementById('stockLine');
  if(stock){
    stock.textContent=v.stock>0?(v.stock<=5?'Only '+v.stock+' left in stock':'✓ In stock, ready to ship'):'✕ Sold out';
    stock.classList.toggle('out',v.stock<=0);
  }
  var add=document.getElementById('addBtn');if(add)add.disabled=v.stock<=0;
  var buy=document.getElementById('buyBtn');if(buy)buy.disabled=v.stock<=0;
  var sku=document.getElementById('skuNow');if(sku&&v.sku)sku.textContent=v.sku;
  if(v.image)setMainImage(v.image);
  // 标记无库存组合（pill 与 select 两种样式）
  [['opt2Row','opt2Select','o2'],['opt3Row','opt3Select','o3']].forEach(function(cfg){
    var others=['o1','o2','o3'].filter(function(k){return k!==cfg[2];});
    var exists=function(val){return SL_PRODUCT.variants.some(function(x){
      return x[cfg[2]]===val&&others.every(function(k){return chosen[k]===null||!x[k]||x[k]===chosen[k];});});};
    document.querySelectorAll('#'+cfg[0]+' .option-btn').forEach(function(btn){btn.disabled=!exists(btn.dataset.value);});
    var sel=document.getElementById(cfg[1]);
    if(sel)Array.prototype.forEach.call(sel.options,function(opt){opt.disabled=!exists(opt.value);});
  });
}
function bindOptions(rowId,key,labelId){
  var row=document.getElementById(rowId);if(!row)return;
  var first=row.querySelector('.option-btn');if(first)chosen[key]=first.dataset.value;
  row.querySelectorAll('.option-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
      row.querySelectorAll('.option-btn').forEach(function(b){b.classList.remove('on')});
      btn.classList.add('on');chosen[key]=btn.dataset.value;
      var label=document.getElementById(labelId);if(label)label.textContent=btn.dataset.value;
      if(btn.dataset.image)setMainImage(btn.dataset.image);
      syncVariant();
    });
  });
}
function bindVariantSelect(selectId,key,labelId){
  var sel=document.getElementById(selectId);if(!sel)return;
  chosen[key]=sel.value;
  sel.addEventListener('change',function(){
    chosen[key]=sel.value;
    var label=document.getElementById(labelId);if(label)label.textContent=sel.value;
    var opt=sel.options[sel.selectedIndex];
    if(opt&&opt.dataset&&opt.dataset.image)setMainImage(opt.dataset.image);
    syncVariant();
  });
}
document.addEventListener('DOMContentLoaded',function(){
  bindOptions('opt1Row','o1','opt1Chosen');
  bindOptions('opt2Row','o2','opt2Chosen');
  bindOptions('opt3Row','o3','opt3Chosen');
  bindVariantSelect('opt1Select','o1','opt1Chosen');
  bindVariantSelect('opt2Select','o2','opt2Chosen');
  bindVariantSelect('opt3Select','o3','opt3Chosen');
  syncVariant();
  markGuestFavorites();
  bindPluginTracking();
});
function switchImg(btn,src){
  setMainImage(src);
  document.querySelectorAll('.gallery-thumbs .thumb').forEach(function(t){t.classList.remove('on')});
  if(btn){btn.classList.add('on');btn.scrollIntoView({block:'nearest',inline:'nearest',behavior:'smooth'});}
}
function thumbsStep(d){
  var box=document.getElementById('galleryThumbs');if(!box)return;
  if(window.innerWidth<=900)box.scrollBy({left:d*240,behavior:'smooth'});
  else box.scrollBy({top:d*246,behavior:'smooth'});
}
function stepQty(d){
  var input=document.getElementById('qtyInput');if(!input)return;
  input.value=Math.max(1,(parseInt(input.value,10)||1)+d);
}
function addToCart(buyNow){
  if(!window.SL_PRODUCT)return;
  var v=currentVariant();
  var qtyEl=document.getElementById('qtyInput');
  var qty=parseInt(qtyEl&&qtyEl.value,10)||1;
  postAddToCart(SL_PRODUCT.id,v?v.id:0,qty,buyNow);
}
function copyShareLink(btn){
  var url=btn.dataset.url||location.href;
  if(navigator.clipboard&&navigator.clipboard.writeText){
    navigator.clipboard.writeText(url).then(function(){toast('Link copied ✓');}).catch(function(){toast(url);});
  }else toast(url);
}

// ---- 插件点击埋点：data-plugin 元素点击上报 plugin_click ----
function trackPluginClick(key){
  if(!key)return;
  var body=new URLSearchParams({_csrf:slCsrf(),event:'plugin_click',plugin_key:key,
    path:location.pathname,page_type:(window.SL&&window.SL.pageKey)||''});
  fetch(slUrl('api/track'),{method:'POST',body:body,keepalive:true}).catch(function(){});
}
function bindPluginTracking(){
  document.querySelectorAll('[data-plugin]').forEach(function(el){
    if(el.dataset.pluginBound)return;
    el.dataset.pluginBound='1';
    el.addEventListener('click',function(){trackPluginClick(el.dataset.plugin);});
  });
}

// 收藏：登录顾客入库，游客存 localStorage
function guestFavorites(){
  try{return JSON.parse(localStorage.getItem('sl_favorites')||'[]');}catch(e){return [];}
}
function markGuestFavorites(){
  var favs=guestFavorites();
  document.querySelectorAll('[data-fav]').forEach(function(btn){
    if(favs.indexOf(parseInt(btn.dataset.fav,10))>=0)btn.classList.add('on');
  });
}
function toggleFavorite(btn){
  var pid=parseInt(btn.dataset.fav,10);
  var body=new URLSearchParams({_csrf:slCsrf(),product_id:pid});
  fetch(slUrl('api/favorite'),{method:'POST',body:body})
    .then(function(r){return r.json();})
    .then(function(data){
      if(data.guest){
        var favs=guestFavorites();
        var idx=favs.indexOf(pid);
        if(idx>=0){favs.splice(idx,1);btn.classList.remove('on');toast('Removed from favorites');}
        else{favs.push(pid);btn.classList.add('on');toast('Saved to favorites ♥');}
        try{localStorage.setItem('sl_favorites',JSON.stringify(favs));}catch(e){}
      }else{
        btn.classList.toggle('on',!!data.favorite);
        toast(data.favorite?'Saved to favorites ♥':'Removed from favorites');
      }
    })
    .catch(function(){toast('Could not update favorites');});
}

/* v1.3 详情图放大：桌面悬停跟随放大 + 灯箱（滚轮/双击/拖拽/双指/滑动切换） */
(function(){
  function init(){
    var wrap=document.getElementById('zoomWrap'), img=document.getElementById('mainImg');
    if(!wrap||!img)return;
    var fine=window.matchMedia&&window.matchMedia('(hover:hover) and (pointer:fine)').matches;
    if(fine){
      wrap.addEventListener('mousemove',function(e){
        var r=wrap.getBoundingClientRect();
        img.style.transformOrigin=((e.clientX-r.left)/r.width*100)+'% '+((e.clientY-r.top)/r.height*100)+'%';
        wrap.classList.add('zooming');
      });
      wrap.addEventListener('mouseleave',function(){wrap.classList.remove('zooming');});
    }
    // 灯箱
    var lb=document.createElement('div');lb.className='sl-lightbox';lb.id='slLightbox';
    lb.innerHTML='<button class="sl-lb-close" aria-label="Close">×</button><button class="sl-lb-btn sl-lb-prev" aria-label="Previous">‹</button><img class="sl-lb-img" alt=""><button class="sl-lb-btn sl-lb-next" aria-label="Next">›</button><div class="sl-lb-count"></div>';
    document.body.appendChild(lb);
    var lbImg=lb.querySelector('.sl-lb-img'),count=lb.querySelector('.sl-lb-count');
    var idx=0,scale=1,tx=0,ty=0;
    function gallery(){
      var srcs=[],seen={};
      document.querySelectorAll('.gallery-thumbs .thumb img').forEach(function(t){if(t.src&&!seen[t.src]){seen[t.src]=1;srcs.push(t.src);}});
      if(img.src&&!seen[img.src])srcs.unshift(img.src);
      if(!srcs.length&&img.src)srcs=[img.src];
      return srcs;
    }
    function apply(){lbImg.style.transform='translate('+tx+'px,'+ty+'px) scale('+scale+')';lb.dataset.scale=scale;}
    function show(i){
      var g=gallery();if(!g.length)return;
      idx=((i%g.length)+g.length)%g.length;
      lbImg.src=g[idx];scale=1;tx=0;ty=0;apply();
      count.textContent=(idx+1)+' / '+g.length;
    }
    function open(){
      var g=gallery();var cur=g.indexOf(img.src);
      lb.classList.add('open');document.body.style.overflow='hidden';show(cur>=0?cur:0);
    }
    function close(){lb.classList.remove('open');document.body.style.overflow='';}
    wrap.addEventListener('click',open);
    lb.querySelector('.sl-lb-close').addEventListener('click',close);
    lb.querySelector('.sl-lb-prev').addEventListener('click',function(e){e.stopPropagation();show(idx-1);});
    lb.querySelector('.sl-lb-next').addEventListener('click',function(e){e.stopPropagation();show(idx+1);});
    lb.addEventListener('click',function(e){if(e.target===lb)close();});
    document.addEventListener('keydown',function(e){
      if(!lb.classList.contains('open'))return;
      if(e.key==='Escape')close();
      if(e.key==='ArrowLeft')show(idx-1);
      if(e.key==='ArrowRight')show(idx+1);
    });
    lb.addEventListener('wheel',function(e){
      e.preventDefault();
      scale=Math.min(4,Math.max(1,scale*(e.deltaY<0?1.15:0.87)));
      if(scale===1){tx=0;ty=0;}apply();
    },{passive:false});
    lbImg.addEventListener('dblclick',function(){scale=scale>1?1:2;if(scale===1){tx=0;ty=0;}apply();});
    var drag=null,pinch=null,swipe=null;
    lbImg.addEventListener('pointerdown',function(e){
      lbImg.setPointerCapture(e.pointerId);
      if(!drag)drag={x:e.clientX,y:e.clientY,tx:tx,ty:ty,id:e.pointerId};
      swipe={x:e.clientX,t:Date.now()};
    });
    lbImg.addEventListener('pointermove',function(e){
      if(drag&&e.pointerId===drag.id&&scale>1){tx=drag.tx+(e.clientX-drag.x);ty=drag.ty+(e.clientY-drag.y);apply();}
    });
    lbImg.addEventListener('pointerup',function(e){
      if(swipe&&scale===1&&Math.abs(e.clientX-swipe.x)>50&&Date.now()-swipe.t<500)show(idx+(e.clientX<swipe.x?1:-1));
      drag=null;swipe=null;
    });
    lb.addEventListener('touchmove',function(e){
      if(e.touches.length===2){
        e.preventDefault();
        var d=Math.hypot(e.touches[0].clientX-e.touches[1].clientX,e.touches[0].clientY-e.touches[1].clientY);
        if(pinch)scale=Math.min(4,Math.max(1,pinch.s*d/pinch.d));
        else pinch={d:d,s:scale};
        apply();
      }
    },{passive:false});
    lb.addEventListener('touchend',function(){pinch=null;});
    window.SL_LIGHTBOX={open:open,close:close,show:show};
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
function galleryStep(d){
  var thumbs=[].slice.call(document.querySelectorAll('.gallery-thumbs .thumb'));
  if(!thumbs.length)return;
  var i=thumbs.findIndex(function(t){return t.classList.contains('on');});
  var n=((i+d)%thumbs.length+thumbs.length)%thumbs.length;
  thumbs[n].click();
}
function filterReviews(btn,tag){
  var on=btn.classList.toggle('on');
  document.querySelectorAll('.review-chip').forEach(function(c){if(c!==btn)c.classList.remove('on');});
  document.querySelectorAll('.review[data-tags]').forEach(function(r){
    r.style.display=(!on||(r.dataset.tags||'').indexOf(tag)>=0)?'':'none';
  });
}

/* v1.4.0 页头高度变量：详情页左图悬浮 top 跟随吸顶页头实际高度 */
(function(){
  function setHeaderH(){
    var h=document.querySelector('.site-header');
    var v=(!h||h.classList.contains('not-sticky'))?0:h.offsetHeight;
    document.documentElement.style.setProperty('--sl-header-h',v+'px');
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',setHeaderH);else setHeaderH();
  window.addEventListener('resize',setHeaderH);
  window.addEventListener('load',setHeaderH);
})();
