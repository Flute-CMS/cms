<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns;

trait DevLiveReload
{
    /**
     * DEV-ONLY live-reload client (no node toolchain). Long-polls /_dev/reload-stamp, registered only in dev, and falls back to interval polling.
     * By the stamp that grew: script = full reload keeping scroll, fields and focus; markup = body morph; style = <link> swap.
     * Pushed to the global footer section so every surface gets it; htmx is read lazily, after the deferred head scripts run.
     */
    private function injectDevLiveReload(): void
    {
        if (!isset($this->template)) {
            return;
        }

        // No injection on the hot-reload re-fetch: the morph swaps <body>, and an injected poller would race the running one.
        try {
            $req = request();
            if ($req->headers->get('X-Flute-Hot-Reload') !== null) {
                return;
            }

            // Studio surfaces: the shell and its canvas iframe would each hold a long-polling worker and starve a small FastCGI pool.
            if ($req->query->has('studio')) {
                return;
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — no request in CLI or boot: inject anyway, it is dev.
        }

        // (string) cast is REQUIRED: url() returns a Stringable UrlSupport object;
        // json_encode on the object yields "{}", which would point the poller at nothing.
        $endpoint = json_encode((string) url('_dev/reload-stamp'), JSON_THROW_ON_ERROR);

        $js = <<<JS
            (function(){
            if(window.__fluteHrStarted)return;window.__fluteHrStarted=true;
            var e=__FLUTE_HR_ENDPOINT__,last=null,t=null,K='__flute_hr__'+location.pathname,KP='__flute_hr_paused',IDLE_MS=30000,FAST_MS=400,SLOW_MS=1500,HIDDEN_MS=2500,lastChangeAt=Date.now(),paused=false,lp=false,fails=0,UI_ST=['active','is-active','is-open','open','show','selected','is-selected','current','is-current','expanded','is-expanded','is-expansion-open','is-collapsed','is-hidden'];
            try{paused=localStorage.getItem(KP)==='1';}catch(x){}
            function persistPaused(){try{localStorage.setItem(KP,paused?'1':'0');}catch(x){}}
            function flds(){return document.querySelectorAll('input[name],input[id],textarea[name],textarea[id],select[name],select[id]');}
            function skip(el){var ty=(el.type||'').toLowerCase();return ty==='password'||ty==='file'||ty==='hidden'||el.hasAttribute('data-no-hr');}
            function snap(){try{var s={x:scrollX,y:scrollY,f:{},focus:null};flds().forEach(function(el,i){if(skip(el))return;var k=(el.name||el.id||i)+'';if(el.type==='checkbox'||el.type==='radio'){s.f[k+'::'+(el.value||i)]=el.checked?1:0;}else{s.f[k]=el.value;}});var a=document.activeElement;if(a&&(a.name||a.id))s.focus=(a.name||a.id)+'';sessionStorage.setItem(K,JSON.stringify(s));}catch(x){}}
            function restore(){try{var raw=sessionStorage.getItem(K);if(!raw)return;sessionStorage.removeItem(K);var s=JSON.parse(raw);flds().forEach(function(el,i){if(skip(el))return;var k=(el.name||el.id||i)+'';if(el.type==='checkbox'||el.type==='radio'){var ck=k+'::'+(el.value||i);if(ck in s.f)el.checked=!!s.f[ck];}else if(k in s.f&&el.value!==s.f[k]){el.value=s.f[k];el.dispatchEvent(new Event('input',{bubbles:true}));el.dispatchEvent(new Event('change',{bubbles:true}));}});scrollTo(s.x||0,s.y||0);if(s.focus){var fe=document.querySelector('[name="'+s.focus+'"]')||document.getElementById(s.focus);if(fe&&fe.focus){fe.focus();try{var v=fe.value;fe.value='';fe.value=v;}catch(z){}}}}catch(x){}}
            // No UI of its own: state goes out as a `flute:hr` event (the dev indicator shows it) and
            // pause/resume comes back through window.__fluteHr.
            function signal(kind,msg,sticky){try{document.dispatchEvent(new CustomEvent('flute:hr',{detail:{kind:kind,msg:msg,sticky:!!sticky,paused:paused}}));}catch(x){}}
            function setPaused(v){paused=!!v;persistPaused();signal(null,paused?'Paused':'Live');if(!paused)next(0);}
            window.__fluteHr={isPaused:function(){return paused;},setPaused:setPaused};
            function reload(){snap();signal('script','reloading…',true);location.reload();}
            function showServerError(html){if(window.FluteUI&&typeof window.FluteUI.showDebugException==='function'){window.FluteUI.showDebugException(html);return true;}if(typeof window.__fluteShowDebugException==='function'){window.__fluteShowDebugException(html);return true;}return false;}
            // The swap itself already deletes the overlay node (it is a body child the server
            // never renders), so the scroll lock on <html> MUST be dropped unconditionally —
            // gating it on the node still existing leaves the page unscrollable.
            function clearServerError(){var el=document.getElementById('flute-exception-overlay');if(el)el.remove();document.documentElement.classList.remove('fx-overlay-open');}
            function syncBodyAttrs(src){var i,a,cur=Array.prototype.slice.call(document.body.attributes);for(i=0;i<cur.length;i++){if(!src.hasAttribute(cur[i].name))document.body.removeAttribute(cur[i].name);}var next=Array.prototype.slice.call(src.attributes);for(i=0;i<next.length;i++){a=next[i];if(document.body.getAttribute(a.name)!==a.value)document.body.setAttribute(a.name,a.value);}}
            // Which tab is open, which disclosure is expanded … lives only in the DOM: the server
            // always re-renders its default (first tab, everything collapsed). Snapshot the state
            // classes/aria before the swap and re-apply them BEFORE the htmx lifecycle runs, so the
            // kits initialise onto the state the user was in — tabs.js, for one, derives its whole
            // pane sync (including the lazy hx-get load) from `.tab-item.active`.
            // Keys are built in ONE walk (per-element path building would be O(n^2)) from each
            // node's SIGNATURE — tag + id + static classes — counted per parent, NOT from its
            // sibling index: the old DOM is full of client-only nodes (the hot-reload chip, modal
            // backdrops, the .flute-sel each native select grows) that the server never renders, and
            // a positional key would shift for every sibling that follows one of them. State
            // classes are stripped from the signature, or an element would key differently before
            // and after the very change we want to carry over.
            function sig(el){var c=el.className,i,parts=[];if(typeof c!=='string')c='';c=c.split(/\s+/);for(i=0;i<c.length;i++){if(c[i]&&UI_ST.indexOf(c[i])<0)parts.push(c[i]);}return el.tagName+(el.id?'#'+el.id:'')+(parts.length?'.'+parts.sort().join('.'):'');}
            function walkKeyed(fn){var stack=[[document.body,'']],it,el,p,ch,i,s,cnt,k;while(stack.length){it=stack.pop();el=it[0];p=it[1];ch=el.children;cnt={};for(i=0;i<ch.length;i++){s=sig(ch[i]);cnt[s]=(cnt[s]||0)+1;k=p+'>'+s+':'+cnt[s];fn(ch[i],k);stack.push([ch[i],k]);}}}
            function isOverlayRoot(el){return el.matches&&el.matches('.modal,.right_sidebar,dialog,[data-flute-surface]');}
            function snapUi(){var m={},open=[];
            document.querySelectorAll('.modal.is-open,.right_sidebar.is-open,dialog[open]').forEach(function(el){if(el.id)open.push({d:el.id});});
            document.querySelectorAll('[data-flute-surface].is-open').forEach(function(el){open.push({s:el.getAttribute('data-flute-surface')});});
            walkKeyed(function(el,k){if(isOverlayRoot(el))return;var st=null,i,v;for(i=0;i<UI_ST.length;i++){if(el.classList.contains(UI_ST[i])){st=st||{c:[]};st.c.push(UI_ST[i]);}}
            v=el.getAttribute('aria-selected');if(v!==null){st=st||{c:[]};st.s=v;}
            v=el.getAttribute('aria-expanded');if(v!==null){st=st||{c:[]};st.e=v;}
            if(el.tagName==='DETAILS'){st=st||{c:[]};st.d=el.open?1:0;}
            m[k]=st;});
            return {m:m,open:open};}
            // An element the old page did not have keeps the state the server gave it.
            function restoreUi(u){if(!u)return;walkKeyed(function(el,k){if(isOverlayRoot(el)||!(k in u.m))return;var st=u.m[k],i,want;
            for(i=0;i<UI_ST.length;i++){want=!!(st&&st.c.indexOf(UI_ST[i])>-1);if(want!==el.classList.contains(UI_ST[i]))el.classList.toggle(UI_ST[i],want);}
            if(st&&st.s!==undefined)el.setAttribute('aria-selected',st.s);
            if(st&&st.e!==undefined)el.setAttribute('aria-expanded',st.e);
            if(st&&st.d!==undefined&&el.tagName==='DETAILS')el.open=!!st.d;});}
            // Overlays are reopened through their own API, never by pasting `is-open` back:
            // a11y-dialog keeps its own shown flag plus the body scroll lock, and a surface owns a
            // generated backdrop + focus trap — a faked class leaves something that cannot be
            // closed. Deferred so the MutationObserver in modals.js has bound the new nodes.
            function reopenOverlays(u){if(!u||!u.open.length)return;setTimeout(function(){u.open.forEach(function(o){
            if(o.s){var t=window.FluteAdminTables;if(t&&t.openAdminSurface)t.openAdminSurface({id:o.s});return;}
            var el=document.getElementById(o.d);if(!el||el.classList.contains('is-open'))return;
            if(typeof window.openModal==='function'){window.openModal(o.d);}else if(el.showModal){try{el.showModal();}catch(x){}}});},0);}
            function replaceBody(html){var doc=new DOMParser().parseFromString(html,'text/html');if(!doc.body)return false;snap();var ui=snapUi();
            // The <body> NODE is kept and only its children are replaced. Every kit script binds
            // its delegated listeners to document/document.body, so those must survive; imported
            // <script> elements stay inert (importNode never sets them running), which is what
            // keeps the already-loaded bundles from double-binding.
            var imported=document.importNode(doc.body,true);syncBodyAttrs(imported);
            // A node marked data-hr-keep (with an id) is client-built and long-lived: the live one takes the place of its fresh, empty copy.
            document.querySelectorAll('[data-hr-keep][id]').forEach(function(old){var fresh=imported.querySelector('#'+CSS.escape(old.id));if(fresh&&fresh.hasAttribute('data-hr-keep'))fresh.replaceWith(old);});document.body.replaceChildren.apply(document.body,Array.prototype.slice.call(imported.childNodes));
            restoreUi(ui);
            // Widgets re-initialise from htmx's swap lifecycle (Select, shell shaders, datepicker,
            // tabs, sortable, richtext, admin-ui …). Morphing in place used to leave them dead:
            // the host node survived with a live instance while its generated DOM was dropped.
            if(typeof htmx!=='undefined'){htmx.process(document.body);var det={elt:document.body,target:document.body};htmx.trigger(document.body,'htmx:load',det);htmx.trigger(document.body,'htmx:afterSwap',det);htmx.trigger(document.body,'htmx:afterSettle',det);}
            if(window.FluteStore)window.FluteStore.start(document.body);
            restore();reopenOverlays(ui);return true;}
            // The page may move on (an htmx swap, a pushed address) while the refetch is out; drawing the old
            // address's answer then would put a page back over the one the visitor has opened since.
            function morph(){var asked=location.href;signal('markup','rebuilding…',true);fetch(asked,{cache:'no-store',headers:{'X-Flute-Hot-Reload':'morph','X-Requested-With':'flute-hot-reload'}}).then(function(r){if(r.ok)return r.text();
            // A broken edit answers the refetch with the debug document. Show it instead of
            // reporting a successful swap — this is the only feedback channel while typing.
            return r.text().then(function(body){var shown=r.headers.get('X-Flute-Debug-Exception')==='1'&&showServerError(body);signal('err',shown?'server error':'error '+r.status,true);return null;});}).then(function(html){if(!html)return;if(location.href!==asked){morph();return;}try{if(!replaceBody(html)){reload();return;}clearServerError();signal('markup','replaced');}catch(x){reload();}}).catch(function(){signal('err','swap failed',true);});}
            function at(p){return e+(e.indexOf('?')>-1?'&':'?')+p;}
            function swapCss(){var n=0;document.querySelectorAll('link[rel="stylesheet"]').forEach(function(l){var raw=l.getAttribute('href')||'';if(!raw)return;var u;try{u=new URL(raw,location.href);}catch(x){return;}if(u.origin!==location.origin)return;var c=l.cloneNode(true);c.setAttribute('href',u.origin+u.pathname+'?v='+Date.now());c.addEventListener('load',function(){if(l.parentNode)l.parentNode.removeChild(l);});l.parentNode.insertBefore(c,l.nextSibling);n++;});if(n)signal('style','styles updated');}
            function overlay(msg){var id='__flute_scss_err',el=document.getElementById(id);if(!msg){if(el)el.remove();return;}if(!el){el=document.createElement('div');el.id=id;el.style.cssText='position:fixed;inset:0;z-index:2147483647;background:rgba(24,4,4,.94);color:#ffb4b4;font:13px/1.55 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;padding:28px 32px;overflow:auto;white-space:pre-wrap;-webkit-backdrop-filter:blur(2px);backdrop-filter:blur(2px)';el.addEventListener('click',function(){el.remove();});document.body.appendChild(el);}el.textContent='⚠ SCSS compile error\\n\\n'+msg+'\\n\\n(исправь файл — оверлей исчезнет сам; клик — скрыть)';}
            function recompileThenSwap(){signal('busy','compiling styles…',true);fetch(at('recompile=1'),{cache:'no-store',headers:{Accept:'text/html'}}).then(function(r){return r.ok?r.json():null;}).then(function(rd){if(rd&&rd.scssError){overlay(rd.scssError);signal('err','scss error',true);}else{overlay(null);swapCss();}},function(){swapCss();});}
            function next(ms){clearTimeout(t);t=setTimeout(tick,ms);}
            function pickInterval(){if(document.hidden)return HIDDEN_MS;return (Date.now()-lastChangeAt)>IDLE_MS?SLOW_MS:FAST_MS;}
            function apply(d){lp=!!d.lp;if(!last){last=d;return;}if(d.script>last.script){lastChangeAt=Date.now();last=d;reload();return;}var ch=false;if(d.style>last.style){ch=true;if(d.cssReady){if(d.scssError){overlay(d.scssError);signal('err','scss error',true);}else{overlay(null);swapCss();}}else{recompileThenSwap();}}if(d.markup>last.markup){ch=true;morph();}if(ch)lastChangeAt=Date.now();last=d;}
            // A failed poll backs off exponentially. Long-polling parks a FastCGI worker per open
            // tab, so when the pool runs dry every poll 502s — retrying those at the 400 ms happy
            // path rate keeps the pool pinned and the site never recovers on its own.
            function backoff(){fails++;return Math.min(SLOW_MS*Math.pow(2,fails-1),20000);}
            function tick(){if(paused){next(SLOW_MS);return;}if(document.hidden){next(HIDDEN_MS);return;}var w=lp&&last!==null,u=w?at('wait=1&style='+last.style+'&markup='+last.markup+'&script='+last.script):e;fetch(u,{cache:'no-store',headers:{Accept:'application/json'}}).then(function(r){return r.ok?r.json():null;}).then(function(d){if(!d){signal('err','dev server '+(fails?'still ':'')+'unreachable',true);next(backoff());return;}if(fails){fails=0;signal(null,paused?'Paused':'Live');}if(paused){next(SLOW_MS);return;}apply(d);next(d.lp?50:pickInterval());}).catch(function(){next(backoff());});}
            document.addEventListener('visibilitychange',function(){if(!document.hidden){lastChangeAt=Date.now();next(0);}});
            if(document.readyState==='complete'){restore();signal(null,paused?'Paused':'Live');}else{addEventListener('load',function(){restore();signal(null,paused?'Paused':'Live');});}
            next(FAST_MS);
            })();
            JS;

        // Plain substitution, not sprintf: no format-string escaping inside the script.
        $this->template->addInlineScript(str_replace('__FLUTE_HR_ENDPOINT__', $endpoint, $js));
    }
}
