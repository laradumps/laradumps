"use strict";(()=>{var te="M95 310 143 272H527V646H239L95 534ZM192 378V498L274 562H435V356H214Z",ne="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z",P=`<g class="ld-l" transform="translate(512 512) scale(.92) translate(-512 -511.5)"><path fill="#383838" fill-rule="evenodd" d="${te}"/><path fill="#000" d="${ne}"/></g>`,se=h=>`<g class="ld-d"><rect width="1024" height="1024" rx="${h}" fill="#0D0D0C"/><circle cx="160" cy="110" r="34" fill="#5A5A54"/><circle cx="235" cy="110" r="34" fill="#5A5A54"/><circle cx="310" cy="110" r="34" fill="#F5B70A"/><g transform="translate(512 566) scale(.92) translate(-512 -511.5)"><path fill="#C48A00" fill-rule="evenodd" d="${te}"/><path fill="#F5B70A" d="${ne}"/><path fill="#E3342F" d="M163 667H845V751H230Z"/></g></g>`,oe=se(170),ae="<style>.ld-d{display:none}:host(:not([data-theme=light])) .ld-l{display:none}:host(:not([data-theme=light])) .ld-d{display:inline}</style>",fe="<style>.ld-d{display:none}@media (prefers-color-scheme: dark){.ld-l{display:none}.ld-d{display:inline}}</style>",B=`<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false">${ae}${P}${oe}</svg>`,re=`<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false">${ae}${P}${se(0)}</svg>`,Le=`${fe}${P}${oe}`;var ge=["click","dblclick","auxclick","mousedown","mouseup","pointerdown","pointerup","pointermove","touchstart","touchend","contextmenu","focusin","focusout","keydown","keyup","keypress","beforeinput","input","change","submit","wheel","copy","cut","paste"];function le(h){if(h.dataset.lensIsolated==="1")return;h.dataset.lensIsolated="1";let a=!1;for(let f of ge)h.addEventListener(f,M=>{f==="mousedown"&&(a=!0),M.stopPropagation()});typeof window<"u"&&window.addEventListener("click",f=>{a&&!f.composedPath().includes(h)&&f.stopImmediatePropagation(),a=!1},!0)}var be="laradumps-lens",V="laradumps-lens-tab",ie="laradumps:livewire",de=()=>typeof BroadcastChannel=="function"?new BroadcastChannel(be):null;(function(){if(typeof window>"u"||typeof document>"u")return;let a=document.currentScript||document.querySelector("script[data-page][data-token]");if(!a)return;let f=a.dataset.page||"",M=a.dataset.token||"",pe=a.dataset.request||"",_={dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0,off:[]};try{a.dataset.summary&&(_=JSON.parse(a.dataset.summary))}catch{}let g={page:f,token:M,request:pe,summary:_,base:a.src?a.src.substring(0,a.src.lastIndexOf("/")):"/_laradumps/lens",app:a.dataset.app||"dev",scriptUrl:a.src,nonce:a.nonce||void 0};if(window.__laradumpsLens){window.__laradumpsLens.update(g);return}try{if(sessionStorage.getItem("laradumps.lens.hidden")==="1")return}catch{}let u=document.querySelector("laradumps-lens"),b;if(u)b=u.shadowRoot||u.attachShadow({mode:"open"});else{let e=document.createElement("laradumps-lens");u=e,le(e),document.documentElement.appendChild(u),b=u.attachShadow({mode:"open"})}let k=u,K=window.matchMedia("(prefers-color-scheme: dark)"),U=()=>{let e=null;try{e=localStorage.getItem("laradumps.lens.theme")}catch{}k.setAttribute("data-theme",e==="light"?"light":e==="dark"||e==="terminal"||K.matches?"dark":"light"),k.setAttribute("data-skin",e==="terminal"?"terminal":"clean")};U(),K.addEventListener("change",U);let i=document.createElement("div");i.className="lens-host-container";let X=document.createElement("style");X.textContent=`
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
        .lens-pill-btn.lens-pill-icon { width: 36px; min-width: 36px; padding: 0; overflow: hidden; }
        .lens-pill-icon .lens-brand { width: 100%; height: 100%; }
        .lens-pill-icon:hover .lens-brand { filter: brightness(1.3); }
        :host([data-theme=light]) .lens-pill-icon .lens-brand { width: 28px; height: 28px; }
        :host([data-theme=light]) .lens-pill-icon:hover .lens-brand { filter: none; }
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
    `,b.appendChild(X),b.appendChild(i);let $="laradumps.lens.pill",w=u,j=e=>{let t=Math.max(0,Math.round(e));return t<=6?(w.removeAttribute("data-moved"),Object.assign(w.style,{left:"0px",top:"auto",bottom:"0px"}),0):(w.setAttribute("data-moved",""),Object.assign(w.style,{left:"0px",top:"auto",bottom:`${t}px`}),t)};try{let e=Number(localStorage.getItem($)??"0");Number.isFinite(e)&&e>0&&j(e)}catch{}let v=!1,S=0;i.addEventListener("mousedown",e=>{if(e.button!==0)return;let t=w.getBoundingClientRect(),n=e.clientY,o=Math.max(0,window.innerHeight-t.bottom);S=o;let p=s=>{let r=s.clientY-n;if(!v&&Math.abs(r)<3)return;v=!0,s.preventDefault();let l=Math.max(0,window.innerHeight-t.height),c=Math.min(Math.max(o-r,0),l);S=j(c<=6?0:c)},m=()=>{if(document.removeEventListener("mousemove",p,!0),document.removeEventListener("mouseup",m,!0),v)try{S>0?localStorage.setItem($,String(S)):localStorage.removeItem($)}catch{}setTimeout(()=>v=!1,0)};document.addEventListener("mousemove",p,!0),document.addEventListener("mouseup",m,!0)}),i.addEventListener("click",e=>{v&&(e.stopPropagation(),e.preventDefault())},!0);let F="laradumps_lens_off",ce=e=>{document.cookie=e?`${F}=1; path=/; SameSite=Lax; max-age=31536000`:`${F}=; path=/; SameSite=Lax; max-age=0`},ye=(e,t)=>{e.addEventListener("click",t),e.addEventListener("keydown",n=>{(n.key==="Enter"||n.key===" ")&&t(n)})},Y=["dumps","queries","duplicates","n_plus_one","failed","dropped"],z=()=>({dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0}),R=z(),x=0,T=new Set([g.request]),d=g,G=de(),H=e=>G?.postMessage(e),I=new Set,ue=e=>{let t={...e};for(let n of Y)t[n]=(Number(e[n])||0)+R[n];return t},W=(e,t)=>{if(!e||T.has(e)||(H({type:"ajax",page:d.page,id:e}),I.forEach(o=>o(e)),!t))return;let n;try{n=JSON.parse(t)}catch{return}T.add(e),x++;for(let o of Y)R[o]+=Number(n[o])||0;A(d)};if(!_.paused){window.addEventListener(ie,s=>H({type:"livewire",page:d.page,entry:s.detail}));let e="X-LaraDumps-Page",t=s=>{try{return new URL(s,location.href).origin===location.origin}catch{return!1}},n=window.fetch;window.fetch=function(s,r){let l=!1;if(t(s instanceof Request?s.url:s)){let L=new Headers(r?.headers??(s instanceof Request?s.headers:void 0));l=L.has("X-Livewire-Navigate"),L.set(e,d.page),r={...r,headers:L}}let c=n.call(this,s,r);return l||c.then(L=>W(L.headers.get("X-LaraDumps-Request"),L.headers.get("X-LaraDumps-Summary"))).catch(()=>{}),c};let o=new WeakMap,p=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(...s){return o.set(this,s[1]),p.apply(this,s)};let m=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.send=function(...s){let r=o.get(this);if(r!==void 0&&t(r))try{this.setRequestHeader(e,d.page)}catch{}return this.addEventListener("loadend",()=>{try{W(this.getResponseHeader("X-LaraDumps-Request"),this.getResponseHeader("X-LaraDumps-Summary"))}catch{}}),m.apply(this,s)}}function A(e){let t=ue(e.summary);if(t.paused){i.innerHTML=`
                <button type="button" class="lens-pill-btn" title="Lens is paused: this browser records nothing. Click to resume" aria-label="LaraDumps paused. Resume recording">
                    <span class="lens-brand">${B}</span>
                    <span class="lens-muted">paused</span>
                    <span class="lens-stat-item">\u25B6</span>
                </button>
            `,i.querySelector(".lens-pill-btn").addEventListener("click",()=>{ce(!1),location.reload()});return}let n=`${t.dumps} ${t.dumps===1?"dump":"dumps"}`,p=`LaraDumps, this page${x===0?"":` plus ${x} later ${x===1?"request":"requests"}`}: ${n}, ${t.off?.includes("queries")?"queries off":`${t.queries} ${t.queries===1?"query":"queries"}`}`+((t.failed??0)>0?`, ${t.failed} failed`:"")+((t.n_plus_one??0)>0?`, ${t.n_plus_one} N+1`:"")+(t.duplicates>0?`, ${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"")+". Open panel",m=(t.failed??0)>0?'<span class="lens-dot lens-dot-err" aria-hidden="true"></span>':(t.n_plus_one??0)>0?'<span class="lens-dot" aria-hidden="true"></span>':"",s=[(t.failed??0)>0?`${t.failed} failed ${t.failed===1?"query":"queries"}`:"",(t.n_plus_one??0)>0?`${t.n_plus_one} N+1 call ${t.n_plus_one===1?"site":"sites"}`:"",t.duplicates>0?`${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"",t.dropped>0?`${t.dropped} payloads past the cap, counted but not kept`:""].filter(Boolean).join(", ");i.innerHTML=`
            <button type="button" class="lens-pill-btn lens-pill-icon" aria-label="${p}" title="${p}${s?` (${s})`:""} \xB7 Double-click to hide">
                <span class="lens-brand">${re}</span>
                ${m}
            </button>
        `;let r=i.querySelector(".lens-pill-btn"),l=null;r.addEventListener("click",()=>{l&&clearTimeout(l),l=setTimeout(()=>{l=null,y(e)},190)}),r.addEventListener("dblclick",c=>{c.stopPropagation(),c.preventDefault(),l&&(clearTimeout(l),l=null),r.classList.add("lens-breaking"),setTimeout(()=>{if(c.shiftKey){try{sessionStorage.setItem("laradumps.lens.hidden","1")}catch{}u?.remove();return}window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),i.style.display="none"},280)}),window.__laradumpsLens?.isOpen&&(r.style.display="none")}A(g);let E=!1;function y(e){if(window.__laradumpsLens?.isOpen){window.__laradumpsLens.close?.();return}let t=window.__laradumpsLens;if(t?.open&&t.open!==y){t.open(e);return}if(E)return;E=!0;try{let o=`${e.base}/pages/${e.page}?token=${encodeURIComponent(e.token)}&light=1&backend=`;window.__laradumpsLensPreload={page:e.page,promise:fetch(o,{headers:{Accept:"application/json"},cache:"no-store"})}}catch{}let n=document.createElement("script");n.src=`${e.base}/app.js?v=${encodeURIComponent(e.app)}`,n.setAttribute("fetchpriority","high"),e.nonce&&(n.nonce=e.nonce),n.onload=()=>{E=!1,q||window.__laradumpsLens?.open(d)},n.onerror=()=>{E=!1,J(),console.error("LaraDumps Lens: Failed to load app.js")},document.head.appendChild(n)}window.__laradumpsLens={open:y,update:e=>{e.page!==d.page&&(R=z(),x=0,T=new Set([e.request]),document.querySelectorAll("script[data-page][data-token]").forEach(t=>{t.dataset.page!==e.page&&t.remove()})),d=e,A(e),H({type:"page",boot:e})},onRequest:e=>(I.add(e),()=>I.delete(e)),isMounted:!0,isOpen:!1};let O=null;document.addEventListener("close",e=>{e.target===O&&(e.stopImmediatePropagation(),O=null)},!0);let Z=e=>{document.body?e(document.body):document.addEventListener("DOMContentLoaded",()=>document.body&&e(document.body),{once:!0})},me=new MutationObserver(()=>{let e=document.getElementById("livewire-error");!e?.open||!e.matches(":modal")||(O=e,e.close(),Object.assign(e.style,{position:"fixed",inset:"0",margin:"0",width:"100%",height:"100%",maxWidth:"none",maxHeight:"none",padding:"50px",border:"0",boxSizing:"border-box",background:"rgba(0, 0, 0, .5)",zIndex:"2147483645"}),e.show())});Z(e=>me.observe(e,{childList:!0})),document.addEventListener("keydown",e=>{let t=e.composedPath()[0];e.altKey&&e.shiftKey&&!e.metaKey&&!e.ctrlKey&&e.code==="KeyL"&&!t.isContentEditable&&!t.matches?.("input,textarea,select")&&(e.preventDefault(),y(d))}),document.addEventListener("keydown",e=>{let t=document.getElementById("livewire-error");e.key==="Escape"&&t?.open&&!t.matches(":modal")&&t.close()});function he(e){let n=e.pinned&&e.collapsed?"38px":`min(${e.height&&e.height>=38&&e.height<=window.innerHeight*.85?e.height:340}px, 85vh)`,o=document.createElement("div");o.className="lens-placeholder",o.style.height=n,o.innerHTML=`<div class="lens-placeholder-bar"><span class="lens-brand">${B}</span><span>Loading Lens\u2026</span></div>`,b.appendChild(o),e.pinned&&Z(m=>m.style.paddingBottom=n);let p=i.querySelector(".lens-pill-btn");p&&(p.style.display="none")}function J(){b.querySelector(".lens-placeholder")?.remove(),document.body&&(document.body.style.paddingBottom="");let e=i.querySelector(".lens-pill-btn");e&&(e.style.display="")}let D="laradumps.lens.reopen",q=!1,Q=e=>{if(!(q||!navigator.locks)){if(q=!0,window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),e)try{sessionStorage.setItem(D,"1")}catch{}J(),k.style.display="none",navigator.locks.request(V,()=>{q=!1,k.style.display="";try{if(sessionStorage.getItem(D)!=="1")return;sessionStorage.removeItem(D)}catch{return}y(d)})}};G?.addEventListener("message",({data:e})=>{e?.type==="tab-open"&&Q(!!window.__laradumpsLens?.isOpen||E)}),H({type:"page",boot:g});let C={};try{C=JSON.parse(localStorage.getItem("laradumps.lens")||"{}")}catch{}let ee=!_.paused&&C.open===!0,N=()=>{ee&&(he(C),y(g))};navigator.locks?navigator.locks.query().then(({held:e})=>e?.some(t=>t.name===V)?Q(ee):N()).catch(N):N()})();})();
