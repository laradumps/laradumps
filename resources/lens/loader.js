"use strict";(()=>{var H='<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false"><rect x="8" y="8" width="1008" height="1008" rx="180" fill="#1d2024"/><path d="M384 341 256 512 384 683M640 341 768 512 640 683" fill="none" stroke="#f5b70a" stroke-width="85" stroke-linecap="round" stroke-linejoin="round"/></svg>';var le=["click","dblclick","auxclick","mousedown","mouseup","pointerdown","pointerup","pointermove","touchstart","touchend","contextmenu","focusin","focusout","keydown","keyup","keypress","beforeinput","input","change","submit","wheel","copy","cut","paste"];function ee(L){if(L.dataset.lensIsolated==="1")return;L.dataset.lensIsolated="1";let a=!1;for(let h of le)L.addEventListener(h,R=>{h==="mousedown"&&(a=!0),R.stopPropagation()});typeof window<"u"&&window.addEventListener("click",h=>{a&&!h.composedPath().includes(L)&&h.stopImmediatePropagation(),a=!1},!0)}var de="laradumps-lens",B="laradumps-lens-tab",te="laradumps:livewire",ne=()=>typeof BroadcastChannel=="function"?new BroadcastChannel(de):null;(function(){if(typeof window>"u"||typeof document>"u")return;let a=document.currentScript||document.querySelector("script[data-page][data-token]");if(!a)return;let h=a.dataset.page||"",R=a.dataset.token||"",se=a.dataset.request||"",k={dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0,off:[]};try{a.dataset.summary&&(k=JSON.parse(a.dataset.summary))}catch{}let f={page:h,token:R,request:se,summary:k,base:a.src?a.src.substring(0,a.src.lastIndexOf("/")):"/_laradumps/lens",app:a.dataset.app||"dev",scriptUrl:a.src,nonce:a.nonce||void 0};if(window.__laradumpsLens){window.__laradumpsLens.update(f);return}try{if(sessionStorage.getItem("laradumps.lens.hidden")==="1")return}catch{}let u=document.querySelector("laradumps-lens"),g;if(u)g=u.shadowRoot||u.attachShadow({mode:"open"});else{let e=document.createElement("laradumps-lens");u=e,ee(e),document.documentElement.appendChild(u),g=u.attachShadow({mode:"open"})}let _=u,K=window.matchMedia("(prefers-color-scheme: dark)"),V=()=>{let e=null;try{e=localStorage.getItem("laradumps.lens.theme")}catch{}_.setAttribute("data-theme",e==="light"?"light":e==="dark"||e==="terminal"||K.matches?"dark":"light"),_.setAttribute("data-skin",e==="terminal"?"terminal":"clean")};V(),K.addEventListener("change",V);let l=document.createElement("div");l.className="lens-host-container";let X=document.createElement("style");X.textContent=`
        :host {
            all: initial;
            display: block;
            position: fixed;
            bottom: 0;
            /* Left: sites put chat widgets and quick-action buttons bottom-right. */
            left: 0;
            z-index: 2147483646;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 12px;
            line-height: 1.4;
            box-sizing: border-box;
            --bg: #131312; --fg: #eeeeec; --muted: #a3a29b; --line: rgb(238 238 236 / .18); --hover: #1e1e1c;
            --accent: #f5b70a; --warn: #f5b70a; --err: #ff6369; --shadow: rgb(0 0 0 / .35);
            color: var(--fg);
        }
        :host([data-theme=light]) {
            --bg: #fff; --fg: #1d2024; --muted: #60646c; --line: #d9d9e0; --hover: #f6f6f8;
            --accent: #f5b70a; --warn: #8a5a00; --err: #b42318; --shadow: rgb(0 0 0 / .1);
        }
        :host([data-skin=terminal]) {
            --bg: #0c0c0c; --line: #2d2d2d; --hover: #191919; --accent: #4ec962;
        }
        /* Pill only: unlayered, a bare * would beat every Tailwind utility in the drawer. */
        .lens-host-container, .lens-host-container *, .lens-host-container *::before, .lens-host-container *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        .lens-pill-btn {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 36px;
            min-width: 38px;
            padding: 0 11px;
            background: var(--bg);
            color: var(--fg);
            font: inherit;
            font-size: 12px;
            font-weight: 500;
            border: solid var(--line);
            border-width: 1px 1px 0 0;
            border-radius: 0;
            box-shadow: 0 -8px 24px -8px var(--shadow);
            cursor: pointer;
            user-select: none;
            outline: none;
            transition: background-color 140ms ease, border-color 140ms ease;
        }
        .lens-pill-btn::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 2px;
            background: var(--accent);
        }
        :host([data-moved]) .lens-pill-btn {
            border-bottom-width: 1px;
            box-shadow: 0 8px 24px -6px var(--shadow);
        }
        .lens-pill-btn:hover { background: var(--hover); }
        .lens-pill-btn:focus-visible { outline: 1px solid var(--muted); outline-offset: -1px; }
        .lens-brand { display: flex; width: 16px; height: 16px; flex-shrink: 0; }
        .lens-stat-item { display: inline-flex; align-items: center; gap: 3px; }
        .lens-muted { color: var(--muted); }
        .lens-dot { position: absolute; top: 5px; right: 5px; width: 6px; height: 6px; border-radius: 999px; background: var(--warn); box-shadow: 0 0 0 1.5px var(--bg); pointer-events: none; }
        .lens-dot-err { background: var(--err); }
        .lens-pill-btn.lens-breaking {
            pointer-events: none;
            animation: lens-break 0.28s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        @keyframes lens-break {
            0% { transform: scale(1) rotate(0deg); opacity: 1; filter: blur(0px); }
            35% { transform: scale(1.1) rotate(-5deg); opacity: 0.9; }
            100% { transform: scale(0.4) rotate(14deg) translateY(12px); opacity: 0; filter: blur(4px); }
        }
        .lens-placeholder { position: fixed; left: 0; right: 0; bottom: 0; width: 100%; display: flex; flex-direction: column; background: var(--bg); border: 1px solid var(--line); border-width: 1px 0 0 0; border-radius: 0; overflow: hidden; box-shadow: 0 -16px 40px -20px rgb(0 0 0 / .35); }
        :host([data-theme=light]) .lens-placeholder { background: #fff; box-shadow: 0 -16px 40px -20px rgb(0 0 0 / .1); }
        :host([data-skin=terminal]) .lens-placeholder { background: #0c0c0c; border-top-color: #4ec962; }
        .lens-placeholder-bar { display: flex; align-items: center; gap: 8px; height: 36px; padding: 0 12px; border-bottom: 1px solid var(--line); color: var(--muted); font-size: 12px; }
        .lens-placeholder-bar .lens-brand { width: 16px; height: 16px; }
    `,g.appendChild(X),g.appendChild(l);let T="laradumps.lens.pill",w=u,U=e=>{let t=Math.max(0,Math.round(e));return t<=6?(w.removeAttribute("data-moved"),Object.assign(w.style,{left:"0px",top:"auto",bottom:"0px"}),0):(w.setAttribute("data-moved",""),Object.assign(w.style,{left:"0px",top:"auto",bottom:`${t}px`}),t)};try{let e=Number(localStorage.getItem(T)??"0");Number.isFinite(e)&&e>0&&U(e)}catch{}let v=!1,M=0;l.addEventListener("mousedown",e=>{if(e.button!==0)return;let t=w.getBoundingClientRect(),n=e.clientY,o=Math.max(0,window.innerHeight-t.bottom);M=o;let p=s=>{let r=s.clientY-n;if(!v&&Math.abs(r)<3)return;v=!0,s.preventDefault();let i=Math.max(0,window.innerHeight-t.height),c=Math.min(Math.max(o-r,0),i);M=U(c<=6?0:c)},m=()=>{if(document.removeEventListener("mousemove",p,!0),document.removeEventListener("mouseup",m,!0),v)try{M>0?localStorage.setItem(T,String(M)):localStorage.removeItem(T)}catch{}setTimeout(()=>v=!1,0)};document.addEventListener("mousemove",p,!0),document.addEventListener("mouseup",m,!0)}),l.addEventListener("click",e=>{v&&(e.stopPropagation(),e.preventDefault())},!0);let j="laradumps_lens_off",oe=e=>{document.cookie=e?`${j}=1; path=/; SameSite=Lax; max-age=31536000`:`${j}=; path=/; SameSite=Lax; max-age=0`},pe=(e,t)=>{e.addEventListener("click",t),e.addEventListener("keydown",n=>{(n.key==="Enter"||n.key===" ")&&t(n)})},z=["dumps","queries","duplicates","n_plus_one","failed","dropped"],Y=()=>({dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0}),$=Y(),x=0,I=new Set([f.request]),d=f,W=ne(),S=e=>W?.postMessage(e),O=new Set,ae=e=>{let t={...e};for(let n of z)t[n]=(Number(e[n])||0)+$[n];return t},G=(e,t)=>{if(!e||I.has(e)||(S({type:"ajax",page:d.page,id:e}),O.forEach(o=>o(e)),!t))return;let n;try{n=JSON.parse(t)}catch{return}I.add(e),x++;for(let o of z)$[o]+=Number(n[o])||0;D(d)};if(!k.paused){window.addEventListener(te,s=>S({type:"livewire",page:d.page,entry:s.detail}));let e="X-LaraDumps-Page",t=s=>{try{return new URL(s,location.href).origin===location.origin}catch{return!1}},n=window.fetch;window.fetch=function(s,r){let i=!1;if(t(s instanceof Request?s.url:s)){let y=new Headers(r?.headers??(s instanceof Request?s.headers:void 0));i=y.has("X-Livewire-Navigate"),y.set(e,d.page),r={...r,headers:y}}let c=n.call(this,s,r);return i||c.then(y=>G(y.headers.get("X-LaraDumps-Request"),y.headers.get("X-LaraDumps-Summary"))).catch(()=>{}),c};let o=new WeakMap,p=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(...s){return o.set(this,s[1]),p.apply(this,s)};let m=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.send=function(...s){let r=o.get(this);if(r!==void 0&&t(r))try{this.setRequestHeader(e,d.page)}catch{}return this.addEventListener("loadend",()=>{try{G(this.getResponseHeader("X-LaraDumps-Request"),this.getResponseHeader("X-LaraDumps-Summary"))}catch{}}),m.apply(this,s)}}function D(e){let t=ae(e.summary);if(t.paused){l.innerHTML=`
                <button type="button" class="lens-pill-btn" title="Lens is paused: this browser records nothing. Click to resume" aria-label="LaraDumps paused. Resume recording">
                    <span class="lens-brand">${H}</span>
                    <span class="lens-muted">paused</span>
                    <span class="lens-stat-item">\u25B6</span>
                </button>
            `,l.querySelector(".lens-pill-btn").addEventListener("click",()=>{oe(!1),location.reload()});return}let n=`${t.dumps} ${t.dumps===1?"dump":"dumps"}`,p=`LaraDumps, this page${x===0?"":` plus ${x} later ${x===1?"request":"requests"}`}: ${n}, ${t.off?.includes("queries")?"queries off":`${t.queries} ${t.queries===1?"query":"queries"}`}`+((t.failed??0)>0?`, ${t.failed} failed`:"")+((t.n_plus_one??0)>0?`, ${t.n_plus_one} N+1`:"")+(t.duplicates>0?`, ${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"")+". Open panel",m=(t.failed??0)>0?'<span class="lens-dot lens-dot-err" aria-hidden="true"></span>':(t.n_plus_one??0)>0?'<span class="lens-dot" aria-hidden="true"></span>':"",s=[(t.failed??0)>0?`${t.failed} failed ${t.failed===1?"query":"queries"}`:"",(t.n_plus_one??0)>0?`${t.n_plus_one} N+1 call ${t.n_plus_one===1?"site":"sites"}`:"",t.duplicates>0?`${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"",t.dropped>0?`${t.dropped} payloads past the cap, counted but not kept`:""].filter(Boolean).join(", ");l.innerHTML=`
            <button type="button" class="lens-pill-btn" aria-label="${p}" title="${p}${s?` (${s})`:""} \xB7 Double-click to hide">
                <span class="lens-brand">${H}</span>
                ${m}
            </button>
        `;let r=l.querySelector(".lens-pill-btn"),i=null;r.addEventListener("click",()=>{i&&clearTimeout(i),i=setTimeout(()=>{i=null,b(e)},190)}),r.addEventListener("dblclick",c=>{c.stopPropagation(),c.preventDefault(),i&&(clearTimeout(i),i=null),r.classList.add("lens-breaking"),setTimeout(()=>{if(c.shiftKey){try{sessionStorage.setItem("laradumps.lens.hidden","1")}catch{}u?.remove();return}window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),l.style.display="none"},280)}),window.__laradumpsLens?.isOpen&&(r.style.display="none")}D(f);let E=!1;function b(e){if(window.__laradumpsLens?.isOpen){window.__laradumpsLens.close?.();return}let t=window.__laradumpsLens;if(t?.open&&t.open!==b){t.open(e);return}if(E)return;E=!0;try{let o=`${e.base}/pages/${e.page}?token=${encodeURIComponent(e.token)}&light=1&backend=`;window.__laradumpsLensPreload={page:e.page,promise:fetch(o,{headers:{Accept:"application/json"},cache:"no-store"})}}catch{}let n=document.createElement("script");n.src=`${e.base}/app.js?v=${encodeURIComponent(e.app)}`,n.setAttribute("fetchpriority","high"),e.nonce&&(n.nonce=e.nonce),n.onload=()=>{E=!1,q||window.__laradumpsLens?.open(d)},n.onerror=()=>{E=!1,J(),console.error("LaraDumps Lens: Failed to load app.js")},document.head.appendChild(n)}window.__laradumpsLens={open:b,update:e=>{e.page!==d.page&&($=Y(),x=0,I=new Set([e.request]),document.querySelectorAll("script[data-page][data-token]").forEach(t=>{t.dataset.page!==e.page&&t.remove()})),d=e,D(e),S({type:"page",boot:e})},onRequest:e=>(O.add(e),()=>O.delete(e)),isMounted:!0,isOpen:!1};let A=null;document.addEventListener("close",e=>{e.target===A&&(e.stopImmediatePropagation(),A=null)},!0);let F=e=>{document.body?e(document.body):document.addEventListener("DOMContentLoaded",()=>document.body&&e(document.body),{once:!0})},re=new MutationObserver(()=>{let e=document.getElementById("livewire-error");!e?.open||!e.matches(":modal")||(A=e,e.close(),Object.assign(e.style,{position:"fixed",inset:"0",margin:"0",width:"100%",height:"100%",maxWidth:"none",maxHeight:"none",padding:"50px",border:"0",boxSizing:"border-box",background:"rgba(0, 0, 0, .5)",zIndex:"2147483645"}),e.show())});F(e=>re.observe(e,{childList:!0})),document.addEventListener("keydown",e=>{let t=e.composedPath()[0];e.altKey&&e.shiftKey&&!e.metaKey&&!e.ctrlKey&&e.code==="KeyL"&&!t.isContentEditable&&!t.matches?.("input,textarea,select")&&(e.preventDefault(),b(d))}),document.addEventListener("keydown",e=>{let t=document.getElementById("livewire-error");e.key==="Escape"&&t?.open&&!t.matches(":modal")&&t.close()});function ie(e){let n=e.pinned&&e.collapsed?"38px":`min(${e.height&&e.height>=38&&e.height<=window.innerHeight*.85?e.height:340}px, 85vh)`,o=document.createElement("div");o.className="lens-placeholder",o.style.height=n,o.innerHTML=`<div class="lens-placeholder-bar"><span class="lens-brand">${H}</span><span>Loading Lens\u2026</span></div>`,g.appendChild(o),e.pinned&&F(m=>m.style.paddingBottom=n);let p=l.querySelector(".lens-pill-btn");p&&(p.style.display="none")}function J(){g.querySelector(".lens-placeholder")?.remove(),document.body&&(document.body.style.paddingBottom="");let e=l.querySelector(".lens-pill-btn");e&&(e.style.display="")}let C="laradumps.lens.reopen",q=!1,Z=e=>{if(!(q||!navigator.locks)){if(q=!0,window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),e)try{sessionStorage.setItem(C,"1")}catch{}J(),_.style.display="none",navigator.locks.request(B,()=>{q=!1,_.style.display="";try{if(sessionStorage.getItem(C)!=="1")return;sessionStorage.removeItem(C)}catch{return}b(d)})}};W?.addEventListener("message",({data:e})=>{e?.type==="tab-open"&&Z(!!window.__laradumpsLens?.isOpen||E)}),S({type:"page",boot:f});let P={};try{P=JSON.parse(localStorage.getItem("laradumps.lens")||"{}")}catch{}let Q=!k.paused&&P.open===!0,N=()=>{Q&&(ie(P),b(f))};navigator.locks?navigator.locks.query().then(({held:e})=>e?.some(t=>t.name===B)?Z(Q):N()).catch(N):N()})();})();
