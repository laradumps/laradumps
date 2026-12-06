"use strict";(()=>{var ee="M95 310 143 272H527V646H239L95 534ZM192 378V498L274 562H435V356H214Z",te="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z",ne=`<g class="ld-l" transform="translate(512 512) scale(.92) translate(-512 -511.5)"><path fill="#383838" fill-rule="evenodd" d="${ee}"/><path fill="#000" d="${te}"/></g>`,se=`<g class="ld-d"><rect width="1024" height="1024" rx="170" fill="#0D0D0C"/><circle cx="160" cy="110" r="34" fill="#5A5A54"/><circle cx="235" cy="110" r="34" fill="#5A5A54"/><circle cx="310" cy="110" r="34" fill="#F5B70A"/><g transform="translate(512 566) scale(.92) translate(-512 -511.5)"><path fill="#C48A00" fill-rule="evenodd" d="${ee}"/><path fill="#F5B70A" d="${te}"/><path fill="#E3342F" d="M163 667H845V751H230Z"/></g></g>`,ue="<style>.ld-d{display:none}:host(:not([data-theme=light])) .ld-l{display:none}:host(:not([data-theme=light])) .ld-d{display:inline}</style>",me="<style>.ld-d{display:none}@media (prefers-color-scheme: dark){.ld-l{display:none}.ld-d{display:inline}}</style>",M=`<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false">${ue}${ne}${se}</svg>`,be=`${me}${ne}${se}`;var he=["click","dblclick","auxclick","mousedown","mouseup","pointerdown","pointerup","pointermove","touchstart","touchend","contextmenu","focusin","focusout","keydown","keyup","keypress","beforeinput","input","change","submit","wheel","copy","cut","paste"];function oe(L){if(L.dataset.lensIsolated==="1")return;L.dataset.lensIsolated="1";let a=!1;for(let h of he)L.addEventListener(h,$=>{h==="mousedown"&&(a=!0),$.stopPropagation()});typeof window<"u"&&window.addEventListener("click",h=>{a&&!h.composedPath().includes(L)&&h.stopImmediatePropagation(),a=!1},!0)}var fe="laradumps-lens",B="laradumps-lens-tab",ae="laradumps:livewire",re=()=>typeof BroadcastChannel=="function"?new BroadcastChannel(fe):null;(function(){if(typeof window>"u"||typeof document>"u")return;let a=document.currentScript||document.querySelector("script[data-page][data-token]");if(!a)return;let h=a.dataset.page||"",$=a.dataset.token||"",le=a.dataset.request||"",_={dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0,off:[]};try{a.dataset.summary&&(_=JSON.parse(a.dataset.summary))}catch{}let f={page:h,token:$,request:le,summary:_,base:a.src?a.src.substring(0,a.src.lastIndexOf("/")):"/_laradumps/lens",app:a.dataset.app||"dev",scriptUrl:a.src,nonce:a.nonce||void 0};if(window.__laradumpsLens){window.__laradumpsLens.update(f);return}try{if(sessionStorage.getItem("laradumps.lens.hidden")==="1")return}catch{}let u=document.querySelector("laradumps-lens"),g;if(u)g=u.shadowRoot||u.attachShadow({mode:"open"});else{let e=document.createElement("laradumps-lens");u=e,oe(e),document.documentElement.appendChild(u),g=u.attachShadow({mode:"open"})}let k=u,V=window.matchMedia("(prefers-color-scheme: dark)"),K=()=>{let e=null;try{e=localStorage.getItem("laradumps.lens.theme")}catch{}k.setAttribute("data-theme",e==="light"?"light":e==="dark"||e==="terminal"||V.matches?"dark":"light"),k.setAttribute("data-skin",e==="terminal"?"terminal":"clean")};K(),V.addEventListener("change",K);let i=document.createElement("div");i.className="lens-host-container";let X=document.createElement("style");X.textContent=`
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
        .lens-brand { display: flex; width: 28px; height: 28px; flex-shrink: 0; }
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
        .lens-placeholder-bar .lens-brand { width: 28px; height: 28px; }
    `,g.appendChild(X),g.appendChild(i);let R="laradumps.lens.pill",w=u,U=e=>{let t=Math.max(0,Math.round(e));return t<=6?(w.removeAttribute("data-moved"),Object.assign(w.style,{left:"0px",top:"auto",bottom:"0px"}),0):(w.setAttribute("data-moved",""),Object.assign(w.style,{left:"0px",top:"auto",bottom:`${t}px`}),t)};try{let e=Number(localStorage.getItem(R)??"0");Number.isFinite(e)&&e>0&&U(e)}catch{}let v=!1,S=0;i.addEventListener("mousedown",e=>{if(e.button!==0)return;let t=w.getBoundingClientRect(),n=e.clientY,o=Math.max(0,window.innerHeight-t.bottom);S=o;let p=s=>{let r=s.clientY-n;if(!v&&Math.abs(r)<3)return;v=!0,s.preventDefault();let l=Math.max(0,window.innerHeight-t.height),c=Math.min(Math.max(o-r,0),l);S=U(c<=6?0:c)},m=()=>{if(document.removeEventListener("mousemove",p,!0),document.removeEventListener("mouseup",m,!0),v)try{S>0?localStorage.setItem(R,String(S)):localStorage.removeItem(R)}catch{}setTimeout(()=>v=!1,0)};document.addEventListener("mousemove",p,!0),document.addEventListener("mouseup",m,!0)}),i.addEventListener("click",e=>{v&&(e.stopPropagation(),e.preventDefault())},!0);let j="laradumps_lens_off",ie=e=>{document.cookie=e?`${j}=1; path=/; SameSite=Lax; max-age=31536000`:`${j}=; path=/; SameSite=Lax; max-age=0`},ge=(e,t)=>{e.addEventListener("click",t),e.addEventListener("keydown",n=>{(n.key==="Enter"||n.key===" ")&&t(n)})},Y=["dumps","queries","duplicates","n_plus_one","failed","dropped"],z=()=>({dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0}),T=z(),x=0,I=new Set([f.request]),d=f,F=re(),H=e=>F?.postMessage(e),A=new Set,de=e=>{let t={...e};for(let n of Y)t[n]=(Number(e[n])||0)+T[n];return t},W=(e,t)=>{if(!e||I.has(e)||(H({type:"ajax",page:d.page,id:e}),A.forEach(o=>o(e)),!t))return;let n;try{n=JSON.parse(t)}catch{return}I.add(e),x++;for(let o of Y)T[o]+=Number(n[o])||0;O(d)};if(!_.paused){window.addEventListener(ae,s=>H({type:"livewire",page:d.page,entry:s.detail}));let e="X-LaraDumps-Page",t=s=>{try{return new URL(s,location.href).origin===location.origin}catch{return!1}},n=window.fetch;window.fetch=function(s,r){let l=!1;if(t(s instanceof Request?s.url:s)){let y=new Headers(r?.headers??(s instanceof Request?s.headers:void 0));l=y.has("X-Livewire-Navigate"),y.set(e,d.page),r={...r,headers:y}}let c=n.call(this,s,r);return l||c.then(y=>W(y.headers.get("X-LaraDumps-Request"),y.headers.get("X-LaraDumps-Summary"))).catch(()=>{}),c};let o=new WeakMap,p=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(...s){return o.set(this,s[1]),p.apply(this,s)};let m=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.send=function(...s){let r=o.get(this);if(r!==void 0&&t(r))try{this.setRequestHeader(e,d.page)}catch{}return this.addEventListener("loadend",()=>{try{W(this.getResponseHeader("X-LaraDumps-Request"),this.getResponseHeader("X-LaraDumps-Summary"))}catch{}}),m.apply(this,s)}}function O(e){let t=de(e.summary);if(t.paused){i.innerHTML=`
                <button type="button" class="lens-pill-btn" title="Lens is paused: this browser records nothing. Click to resume" aria-label="LaraDumps paused. Resume recording">
                    <span class="lens-brand">${M}</span>
                    <span class="lens-muted">paused</span>
                    <span class="lens-stat-item">\u25B6</span>
                </button>
            `,i.querySelector(".lens-pill-btn").addEventListener("click",()=>{ie(!1),location.reload()});return}let n=`${t.dumps} ${t.dumps===1?"dump":"dumps"}`,p=`LaraDumps, this page${x===0?"":` plus ${x} later ${x===1?"request":"requests"}`}: ${n}, ${t.off?.includes("queries")?"queries off":`${t.queries} ${t.queries===1?"query":"queries"}`}`+((t.failed??0)>0?`, ${t.failed} failed`:"")+((t.n_plus_one??0)>0?`, ${t.n_plus_one} N+1`:"")+(t.duplicates>0?`, ${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"")+". Open panel",m=(t.failed??0)>0?'<span class="lens-dot lens-dot-err" aria-hidden="true"></span>':(t.n_plus_one??0)>0?'<span class="lens-dot" aria-hidden="true"></span>':"",s=[(t.failed??0)>0?`${t.failed} failed ${t.failed===1?"query":"queries"}`:"",(t.n_plus_one??0)>0?`${t.n_plus_one} N+1 call ${t.n_plus_one===1?"site":"sites"}`:"",t.duplicates>0?`${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"",t.dropped>0?`${t.dropped} payloads past the cap, counted but not kept`:""].filter(Boolean).join(", ");i.innerHTML=`
            <button type="button" class="lens-pill-btn" aria-label="${p}" title="${p}${s?` (${s})`:""} \xB7 Double-click to hide">
                <span class="lens-brand">${M}</span>
                ${m}
            </button>
        `;let r=i.querySelector(".lens-pill-btn"),l=null;r.addEventListener("click",()=>{l&&clearTimeout(l),l=setTimeout(()=>{l=null,b(e)},190)}),r.addEventListener("dblclick",c=>{c.stopPropagation(),c.preventDefault(),l&&(clearTimeout(l),l=null),r.classList.add("lens-breaking"),setTimeout(()=>{if(c.shiftKey){try{sessionStorage.setItem("laradumps.lens.hidden","1")}catch{}u?.remove();return}window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),i.style.display="none"},280)}),window.__laradumpsLens?.isOpen&&(r.style.display="none")}O(f);let E=!1;function b(e){if(window.__laradumpsLens?.isOpen){window.__laradumpsLens.close?.();return}let t=window.__laradumpsLens;if(t?.open&&t.open!==b){t.open(e);return}if(E)return;E=!0;try{let o=`${e.base}/pages/${e.page}?token=${encodeURIComponent(e.token)}&light=1&backend=`;window.__laradumpsLensPreload={page:e.page,promise:fetch(o,{headers:{Accept:"application/json"},cache:"no-store"})}}catch{}let n=document.createElement("script");n.src=`${e.base}/app.js?v=${encodeURIComponent(e.app)}`,n.setAttribute("fetchpriority","high"),e.nonce&&(n.nonce=e.nonce),n.onload=()=>{E=!1,q||window.__laradumpsLens?.open(d)},n.onerror=()=>{E=!1,Z(),console.error("LaraDumps Lens: Failed to load app.js")},document.head.appendChild(n)}window.__laradumpsLens={open:b,update:e=>{e.page!==d.page&&(T=z(),x=0,I=new Set([e.request]),document.querySelectorAll("script[data-page][data-token]").forEach(t=>{t.dataset.page!==e.page&&t.remove()})),d=e,O(e),H({type:"page",boot:e})},onRequest:e=>(A.add(e),()=>A.delete(e)),isMounted:!0,isOpen:!1};let D=null;document.addEventListener("close",e=>{e.target===D&&(e.stopImmediatePropagation(),D=null)},!0);let G=e=>{document.body?e(document.body):document.addEventListener("DOMContentLoaded",()=>document.body&&e(document.body),{once:!0})},pe=new MutationObserver(()=>{let e=document.getElementById("livewire-error");!e?.open||!e.matches(":modal")||(D=e,e.close(),Object.assign(e.style,{position:"fixed",inset:"0",margin:"0",width:"100%",height:"100%",maxWidth:"none",maxHeight:"none",padding:"50px",border:"0",boxSizing:"border-box",background:"rgba(0, 0, 0, .5)",zIndex:"2147483645"}),e.show())});G(e=>pe.observe(e,{childList:!0})),document.addEventListener("keydown",e=>{let t=e.composedPath()[0];e.altKey&&e.shiftKey&&!e.metaKey&&!e.ctrlKey&&e.code==="KeyL"&&!t.isContentEditable&&!t.matches?.("input,textarea,select")&&(e.preventDefault(),b(d))}),document.addEventListener("keydown",e=>{let t=document.getElementById("livewire-error");e.key==="Escape"&&t?.open&&!t.matches(":modal")&&t.close()});function ce(e){let n=e.pinned&&e.collapsed?"38px":`min(${e.height&&e.height>=38&&e.height<=window.innerHeight*.85?e.height:340}px, 85vh)`,o=document.createElement("div");o.className="lens-placeholder",o.style.height=n,o.innerHTML=`<div class="lens-placeholder-bar"><span class="lens-brand">${M}</span><span>Loading Lens\u2026</span></div>`,g.appendChild(o),e.pinned&&G(m=>m.style.paddingBottom=n);let p=i.querySelector(".lens-pill-btn");p&&(p.style.display="none")}function Z(){g.querySelector(".lens-placeholder")?.remove(),document.body&&(document.body.style.paddingBottom="");let e=i.querySelector(".lens-pill-btn");e&&(e.style.display="")}let C="laradumps.lens.reopen",q=!1,J=e=>{if(!(q||!navigator.locks)){if(q=!0,window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),e)try{sessionStorage.setItem(C,"1")}catch{}Z(),k.style.display="none",navigator.locks.request(B,()=>{q=!1,k.style.display="";try{if(sessionStorage.getItem(C)!=="1")return;sessionStorage.removeItem(C)}catch{return}b(d)})}};F?.addEventListener("message",({data:e})=>{e?.type==="tab-open"&&J(!!window.__laradumpsLens?.isOpen||E)}),H({type:"page",boot:f});let P={};try{P=JSON.parse(localStorage.getItem("laradumps.lens")||"{}")}catch{}let Q=!_.paused&&P.open===!0,N=()=>{Q&&(ce(P),b(f))};navigator.locks?navigator.locks.query().then(({held:e})=>e?.some(t=>t.name===B)?J(Q):N()).catch(N):N()})();})();
