"use strict";(()=>{var ee="M95 310 143 272H527V646H239L95 534ZM192 378V498L274 562H435V356H214Z",te="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z",B=`<g class="ld-l" transform="translate(512 512) scale(.92) translate(-512 -511.5)"><path fill="#383838" fill-rule="evenodd" d="${ee}"/><path fill="#000" d="${te}"/></g>`,ne=p=>`<g class="ld-d"><rect width="1024" height="1024" rx="${p}" fill="#0D0D0C"/><circle cx="160" cy="110" r="34" fill="#5A5A54"/><circle cx="235" cy="110" r="34" fill="#5A5A54"/><circle cx="310" cy="110" r="34" fill="#F5B70A"/><g transform="translate(512 566) scale(.92) translate(-512 -511.5)"><path fill="#C48A00" fill-rule="evenodd" d="${ee}"/><path fill="#F5B70A" d="${te}"/><path fill="#E3342F" d="M163 667H845V751H230Z"/></g></g>`,se=ne(170),oe="<style>.ld-d{display:none}:host(:not([data-theme=light])) .ld-l{display:none}:host(:not([data-theme=light])) .ld-d{display:inline}</style>",he="<style>.ld-d{display:none}@media (prefers-color-scheme: dark){.ld-l{display:none}.ld-d{display:inline}}</style>",P=`<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false">${oe}${B}${se}</svg>`,ae=`<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false">${oe}${B}${ne(0)}</svg>`,ye=`${he}${B}${se}`;var fe=["click","dblclick","auxclick","mousedown","mouseup","pointerdown","pointerup","pointermove","touchstart","touchend","contextmenu","focusin","focusout","keydown","keyup","keypress","beforeinput","input","change","submit","wheel","copy","cut","paste"];function le(p){if(p.dataset.lensIsolated==="1")return;p.dataset.lensIsolated="1";let s=!1;for(let c of fe)p.addEventListener(c,M=>{c==="mousedown"&&(s=!0),M.stopPropagation()});typeof window<"u"&&window.addEventListener("click",c=>{s&&!c.composedPath().includes(p)&&c.stopImmediatePropagation(),s=!1},!0)}var ge="laradumps-lens",R="laradumps-lens-tab",re="laradumps:livewire",ie=()=>typeof BroadcastChannel=="function"?new BroadcastChannel(ge):null;(function(){if(typeof window>"u"||typeof document>"u")return;let s=document.currentScript||document.querySelector("script[data-page][data-token]");if(!s)return;let c=s.dataset.page||"",M=s.dataset.token||"",de=s.dataset.request||"",_={dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0,off:[]};try{s.dataset.summary&&(_=JSON.parse(s.dataset.summary))}catch{}let u={page:c,token:M,request:de,summary:_,base:s.src?s.src.substring(0,s.src.lastIndexOf("/")):"/_laradumps/lens",app:s.dataset.app||"dev",scriptUrl:s.src,nonce:s.nonce||void 0};if(window.__laradumpsLens){window.__laradumpsLens.update(u);return}try{if(sessionStorage.getItem("laradumps.lens.hidden")==="1")return}catch{}let l=document.querySelector("laradumps-lens"),h;if(l)h=l.shadowRoot||l.attachShadow({mode:"open"});else{let e=document.createElement("laradumps-lens");l=e,le(e),document.documentElement.appendChild(l),h=l.attachShadow({mode:"open"})}let E=l,V=window.matchMedia("(prefers-color-scheme: dark)"),K=()=>{let e=null;try{e=localStorage.getItem("laradumps.lens.theme")}catch{}E.setAttribute("data-theme",e==="light"?"light":e==="dark"||e==="terminal"||V.matches?"dark":"light"),E.setAttribute("data-skin",e==="terminal"?"terminal":"clean")};K(),V.addEventListener("change",K);let a=document.createElement("div");a.className="lens-host-container";let U=document.createElement("style");U.textContent=`
        :host {
            all: initial;
            display: block;
            position: fixed;
            bottom: 0;
            /* Left: sites put chat widgets and quick-action buttons bottom-right. */
            left: 0;
            z-index: 2147483646;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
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
    `,h.appendChild(U),h.appendChild(a);let H="laradumps.lens.pill",y=l,j=e=>{let t=Math.max(0,Math.round(e));return t<=6?(y.removeAttribute("data-moved"),Object.assign(y.style,{left:"0px",top:"auto",bottom:"0px"}),0):(y.setAttribute("data-moved",""),Object.assign(y.style,{left:"0px",top:"auto",bottom:`${t}px`}),t)};try{let e=Number(localStorage.getItem(H)??"0");Number.isFinite(e)&&e>0&&j(e)}catch{}let w=!1,k=0;a.addEventListener("mousedown",e=>{if(e.button!==0)return;let t=y.getBoundingClientRect(),n=e.clientY,o=Math.max(0,window.innerHeight-t.bottom);k=o;let d=v=>{let m=v.clientY-n;if(!w&&Math.abs(m)<3)return;w=!0,v.preventDefault();let r=Math.max(0,window.innerHeight-t.height),b=Math.min(Math.max(o-m,0),r);k=j(b<=6?0:b)},g=()=>{if(document.removeEventListener("mousemove",d,!0),document.removeEventListener("mouseup",g,!0),w)try{k>0?localStorage.setItem(H,String(k)):localStorage.removeItem(H)}catch{}setTimeout(()=>w=!1,0)};document.addEventListener("mousemove",d,!0),document.addEventListener("mouseup",g,!0)}),a.addEventListener("click",e=>{w&&(e.stopPropagation(),e.preventDefault())},!0);let Y="laradumps_lens_off",pe=e=>{document.cookie=e?`${Y}=1; path=/; SameSite=Lax; max-age=31536000`:`${Y}=; path=/; SameSite=Lax; max-age=0`},be=(e,t)=>{e.addEventListener("click",t),e.addEventListener("keydown",n=>{(n.key==="Enter"||n.key===" ")&&t(n)})},z=["dumps","queries","duplicates","n_plus_one","failed","dropped"],F=()=>({dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0}),T=F(),x=0,q=new Set([u.request]),i=u,G=ie(),S=e=>G?.postMessage(e),I=new Set,ce=e=>{let t={...e};for(let n of z)t[n]=(Number(e[n])||0)+T[n];return t},W=(e,t)=>{if(!e||q.has(e)||(S({type:"ajax",page:i.page,id:e}),I.forEach(o=>o(e)),!t))return;let n;try{n=JSON.parse(t)}catch{return}q.add(e),x++;for(let o of z)T[o]+=Number(n[o])||0;A(i)};if(!_.paused){window.addEventListener(re,t=>S({type:"livewire",page:i.page,entry:t.detail}));let e=window.__laradumpsLensNet;if(e){e.page=u.page,e.onResponse=W;for(let[t,n]of e.pending.splice(0))W(t,n)}}function A(e){let t=ce(e.summary);if(t.paused){a.innerHTML=`
                <button type="button" class="lens-pill-btn" title="Lens is paused: this browser records nothing. Click to resume" aria-label="LaraDumps paused. Resume recording">
                    <span class="lens-brand">${P}</span>
                    <span class="lens-muted">paused</span>
                    <span class="lens-stat-item">\u25B6</span>
                </button>
            `,a.querySelector(".lens-pill-btn").addEventListener("click",()=>{pe(!1),location.reload()});return}let n=`${t.dumps} ${t.dumps===1?"dump":"dumps"}`,d=`LaraDumps, this page${x===0?"":` plus ${x} later ${x===1?"request":"requests"}`}: ${n}, ${t.off?.includes("queries")?"queries off":`${t.queries} ${t.queries===1?"query":"queries"}`}`+((t.failed??0)>0?`, ${t.failed} failed`:"")+((t.n_plus_one??0)>0?`, ${t.n_plus_one} N+1`:"")+(t.duplicates>0?`, ${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"")+". Open panel",g=(t.failed??0)>0?'<span class="lens-dot lens-dot-err" aria-hidden="true"></span>':(t.n_plus_one??0)>0?'<span class="lens-dot" aria-hidden="true"></span>':"",v=[(t.failed??0)>0?`${t.failed} failed ${t.failed===1?"query":"queries"}`:"",(t.n_plus_one??0)>0?`${t.n_plus_one} N+1 call ${t.n_plus_one===1?"site":"sites"}`:"",t.duplicates>0?`${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"",t.dropped>0?`${t.dropped} payloads past the cap, counted but not kept`:""].filter(Boolean).join(", ");a.innerHTML=`
            <button type="button" class="lens-pill-btn lens-pill-icon" aria-label="${d}" title="${d}${v?` (${v})`:""} \xB7 Double-click to hide">
                <span class="lens-brand">${ae}</span>
                ${g}
            </button>
        `;let m=a.querySelector(".lens-pill-btn"),r=null;m.addEventListener("click",()=>{r&&clearTimeout(r),r=setTimeout(()=>{r=null,f(e)},190)}),m.addEventListener("dblclick",b=>{b.stopPropagation(),b.preventDefault(),r&&(clearTimeout(r),r=null),m.classList.add("lens-breaking"),setTimeout(()=>{if(b.shiftKey){try{sessionStorage.setItem("laradumps.lens.hidden","1")}catch{}l?.remove();return}window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),a.style.display="none"},280)}),window.__laradumpsLens?.isOpen&&(m.style.display="none")}A(u);let L=!1;function f(e){if(window.__laradumpsLens?.isOpen){window.__laradumpsLens.close?.();return}let t=window.__laradumpsLens;if(t?.open&&t.open!==f){t.open(e);return}if(L)return;L=!0;try{let o=`${e.base}/pages/${e.page}?token=${encodeURIComponent(e.token)}&light=1&backend=&left=${encodeURIComponent(window.__laradumpsLensNet?.left??"")}`;window.__laradumpsLensPreload={page:e.page,promise:fetch(o,{headers:{Accept:"application/json"},cache:"no-store"})}}catch{}let n=document.createElement("script");n.src=`${e.base}/app.js?v=${encodeURIComponent(e.app)}`,n.setAttribute("fetchpriority","high"),e.nonce&&(n.nonce=e.nonce),n.onload=()=>{L=!1,$||window.__laradumpsLens?.open(i)},n.onerror=()=>{L=!1,J(),console.error("LaraDumps Lens: Failed to load app.js")},document.head.appendChild(n)}window.__laradumpsLens={open:f,update:e=>{e.page!==i.page&&(T=F(),x=0,q=new Set([e.request]),document.querySelectorAll("script[data-page][data-token]").forEach(t=>{t.dataset.page!==e.page&&t.remove()})),i=e,window.__laradumpsLensNet&&(window.__laradumpsLensNet.page=e.page),A(e),S({type:"page",boot:e})},onRequest:e=>(I.add(e),()=>I.delete(e)),isMounted:!0,isOpen:!1};let O=null;document.addEventListener("close",e=>{e.target===O&&(e.stopImmediatePropagation(),O=null)},!0);let Z=e=>{document.body?e(document.body):document.addEventListener("DOMContentLoaded",()=>document.body&&e(document.body),{once:!0})},ue=new MutationObserver(()=>{let e=document.getElementById("livewire-error");!e?.open||!e.matches(":modal")||(O=e,e.close(),Object.assign(e.style,{position:"fixed",inset:"0",margin:"0",width:"100%",height:"100%",maxWidth:"none",maxHeight:"none",padding:"50px",border:"0",boxSizing:"border-box",background:"rgba(0, 0, 0, .5)",zIndex:"2147483645"}),e.show())});Z(e=>ue.observe(e,{childList:!0})),document.addEventListener("keydown",e=>{let t=e.composedPath()[0];e.altKey&&e.shiftKey&&!e.metaKey&&!e.ctrlKey&&e.code==="KeyL"&&!t.isContentEditable&&!t.matches?.("input,textarea,select")&&(e.preventDefault(),f(i))}),document.addEventListener("keydown",e=>{let t=document.getElementById("livewire-error");e.key==="Escape"&&t?.open&&!t.matches(":modal")&&t.close()});function me(e){let n=e.pinned&&e.collapsed?"38px":`min(${e.height&&e.height>=38&&e.height<=window.innerHeight*.85?e.height:340}px, 85vh)`,o=document.createElement("div");o.className="lens-placeholder",o.style.height=n,o.innerHTML=`<div class="lens-placeholder-bar"><span class="lens-brand">${P}</span><span>Loading Lens\u2026</span></div>`,h.appendChild(o),e.pinned&&Z(g=>g.style.paddingBottom=n);let d=a.querySelector(".lens-pill-btn");d&&(d.style.display="none")}function J(){h.querySelector(".lens-placeholder")?.remove(),document.body&&(document.body.style.paddingBottom="");let e=a.querySelector(".lens-pill-btn");e&&(e.style.display="")}let C="laradumps.lens.reopen",$=!1,Q=e=>{if(!($||!navigator.locks)){if($=!0,window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),e)try{sessionStorage.setItem(C,"1")}catch{}J(),E.style.display="none",navigator.locks.request(R,()=>{$=!1,E.style.display="";try{if(sessionStorage.getItem(C)!=="1")return;sessionStorage.removeItem(C)}catch{return}f(i)})}};G?.addEventListener("message",({data:e})=>{e?.type==="tab-open"&&Q(!!window.__laradumpsLens?.isOpen||L)}),S({type:"page",boot:u});let N={};try{N=JSON.parse(localStorage.getItem("laradumps.lens")||"{}")}catch{}let X=!_.paused&&N.open===!0,D=()=>{X&&(me(N),f(u))};navigator.locks?navigator.locks.query().then(({held:e})=>e?.some(t=>t.name===R)?Q(X):D()).catch(D):D()})();})();
