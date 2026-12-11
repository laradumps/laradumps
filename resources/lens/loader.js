"use strict";(()=>{var X="M95 310 143 272H527V646H239L95 534ZM192 378V498L274 562H435V356H214Z",ee="M550 372 592 329H887L929 372V455H845V413H634V497H887L929 540V710L887 751H230L163 667H845V583H592L550 552Z",te=`<g class="ld-l" transform="translate(512 512) scale(.92) translate(-512 -511.5)"><path fill="#383838" fill-rule="evenodd" d="${X}"/><path fill="#000" d="${ee}"/></g>`,ne=`<g class="ld-d" transform="translate(512 512) scale(.92) translate(-512 -511.5)"><path fill="#F5B70A" fill-rule="evenodd" d="${X}"/><path fill="#F5B70A" d="${ee}"/></g>`,ue="<style>.ld-d{display:none}:host(:not([data-theme=light])) .ld-l{display:none}:host(:not([data-theme=light])) .ld-d{display:inline}</style>",me="<style>.ld-d{display:none}@media (prefers-color-scheme: dark){.ld-l{display:none}.ld-d{display:inline}}</style>",$=`<svg viewBox="0 0 1024 1024" width="100%" height="100%" aria-hidden="true" focusable="false">${ue}${te}${ne}</svg>`,be=`${me}${te}${ne}`;var fe=["click","dblclick","auxclick","mousedown","mouseup","pointerdown","pointerup","pointermove","touchstart","touchend","contextmenu","focusin","focusout","keydown","keyup","keypress","beforeinput","input","change","submit","wheel","copy","cut","paste"];function se(b){if(b.dataset.lensIsolated==="1")return;b.dataset.lensIsolated="1";let s=!1;for(let c of fe)b.addEventListener(c,T=>{c==="mousedown"&&(s=!0),T.stopPropagation()});typeof window<"u"&&window.addEventListener("click",c=>{s&&!c.composedPath().includes(b)&&c.stopImmediatePropagation(),s=!1},!0)}var he="laradumps-lens",P="laradumps-lens-tab",oe="laradumps:livewire",ae="laradumps:inertia",re=()=>typeof BroadcastChannel=="function"?new BroadcastChannel(he):null;(function(){if(typeof window>"u"||typeof document>"u")return;let s=document.currentScript||document.querySelector("script[data-page][data-token]");if(!s)return;let c=s.dataset.page||"",T=s.dataset.token||"",le=s.dataset.request||"",_={dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0,off:[]};try{s.dataset.summary&&(_=JSON.parse(s.dataset.summary))}catch{}let d={page:c,token:T,request:le,summary:_,base:s.src?s.src.substring(0,s.src.lastIndexOf("/")):"/_laradumps/lens",app:s.dataset.app||"dev",scriptUrl:s.src,nonce:s.nonce||void 0};if(window.__laradumpsLens){window.__laradumpsLens.update(d);return}try{if(sessionStorage.getItem("laradumps.lens.hidden")==="1")return}catch{}let r=document.querySelector("laradumps-lens"),m;if(r)m=r.shadowRoot||r.attachShadow({mode:"open"});else{let e=document.createElement("laradumps-lens");r=e,se(e),document.documentElement.appendChild(r),m=r.attachShadow({mode:"open"})}let S=r,B=window.matchMedia("(prefers-color-scheme: dark)"),V=()=>{let e=null;try{e=localStorage.getItem("laradumps.lens.theme")}catch{}let t=e==="light"||e==="dark"||e==="slate"||e==="warm"||e==="sixteen"?e:e==="terminal"||B.matches?"dark":"light";S.setAttribute("data-theme",t==="light"||t==="warm"?"light":"dark"),S.setAttribute("data-palette",t)};V(),B.addEventListener("change",V);let a=document.createElement("div");a.className="lens-host-container";let K=document.createElement("style");K.textContent=`
        :host {
            all: initial;
            display: block;
            position: fixed;
            bottom: 0;
            left: 0;
            z-index: 2147483646;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 12px;
            line-height: 1.4;
            box-sizing: border-box;
            --bg: #18181b; --fg: #f4f4f5; --muted: #a1a1aa; --line: #27272a; --hover: #27272a;
            --accent: #f59e0b; --warn: #fbbf24; --err: #f87171; --shadow: rgb(0 0 0 / .28);
            color: var(--fg);
        }
        :host([data-palette=slate]) {
            --bg: #1e293b; --fg: #f1f5f9; --muted: #94a3b8; --line: #293548; --hover: #334155;
            --accent: #818cf8;
        }
        :host([data-palette=sixteen]) {
            --bg: #0c0c30; --fg: #dcd8fc; --muted: #8c8cac; --line: #30589c; --hover: #181c48;
            --accent: #bc3480; --warn: #f5a032; --err: #ec4850; --shadow: rgb(0 0 0 / .6);
            font-family: 'Osaka-Mono', 'MS Gothic', 'Cascadia Mono', Consolas, 'SF Mono', Menlo, ui-monospace, monospace;
        }
        :host([data-theme=light]) {
            --bg: #ffffff; --fg: #09090b; --muted: #52525b; --line: #e4e4e7; --hover: #f4f4f5;
            --accent: #d97706; --warn: #b45309; --err: #dc2626; --shadow: rgb(0 0 0 / .08);
        }
        :host([data-palette=warm]) {
            --bg: #ffffff; --fg: #1c1917; --muted: #57534e; --line: #e6e2d8; --hover: #f1efe9;
            --accent: #c2410c;
        }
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
            padding: 0 10px;
            background: var(--bg);
            color: var(--fg);
            font: inherit;
            font-size: 12px;
            font-weight: 500;
            border: solid var(--line);
            border-width: 1px 1px 0 0;
            border-top-right-radius: 6px;
            box-shadow: 0 -4px 16px -4px var(--shadow);
            cursor: pointer;
            user-select: none;
            outline: none;
            transition: background-color 120ms ease, border-color 120ms ease, opacity 120ms ease;
        }
        :host([data-moved]) .lens-pill-btn {
            border-bottom-width: 1px;
            border-radius: 0 6px 6px 0;
            box-shadow: 0 4px 16px -4px var(--shadow);
        }
        :host([data-palette=sixteen][data-moved]) .lens-pill-btn { border-radius: 0; box-shadow: 3px 3px 0 #000; }
        .lens-pill-btn:hover { background: var(--hover); }
        .lens-pill-btn:focus-visible { outline: 1px solid var(--accent); outline-offset: -1px; }
        .lens-brand { display: flex; width: 26px; height: 26px; flex-shrink: 0; }
        .lens-pill-btn.lens-pill-icon { width: 38px; min-width: 38px; padding: 0; overflow: hidden; }
        .lens-pill-icon .lens-brand { width: 28px; height: 28px; }
        .lens-stat-item { display: inline-flex; align-items: center; gap: 3px; }
        .lens-muted { color: var(--muted); }
        .lens-dot { position: absolute; top: 5px; right: 5px; width: 6px; height: 6px; border-radius: 999px; background: var(--warn); box-shadow: 0 0 0 1.5px var(--bg); pointer-events: none; }
        .lens-dot-err { background: var(--err); }
        .lens-pill-btn.lens-breaking {
            pointer-events: none;
            opacity: 0;
        }
        .lens-placeholder { position: fixed; left: 0; right: 0; bottom: 0; width: 100%; display: flex; flex-direction: column; background: var(--bg); border: 1px solid var(--line); border-width: 1px 0 0 0; border-radius: 0; overflow: hidden; box-shadow: 0 -10px 28px -12px var(--shadow); }
        .lens-placeholder-bar { display: flex; align-items: center; gap: 8px; height: 36px; padding: 0 12px; border-bottom: 1px solid var(--line); color: var(--muted); font-size: 12px; }
        .lens-placeholder-bar .lens-brand { width: 24px; height: 24px; }
    `,m.appendChild(K),m.appendChild(a);let q="laradumps.lens.pill",y=r,j=e=>{let t=Math.max(0,Math.round(e));return t<=6?(y.removeAttribute("data-moved"),Object.assign(y.style,{left:"0px",top:"auto",bottom:"0px"}),0):(y.setAttribute("data-moved",""),Object.assign(y.style,{left:"0px",top:"auto",bottom:`${t}px`}),t)};try{let e=Number(localStorage.getItem(q)??"0");Number.isFinite(e)&&e>0&&j(e)}catch{}let w=!1,k=0;a.addEventListener("mousedown",e=>{if(e.button!==0)return;let t=y.getBoundingClientRect(),n=e.clientY,o=Math.max(0,window.innerHeight-t.bottom);k=o;let p=E=>{let u=E.clientY-n;if(!w&&Math.abs(u)<3)return;w=!0,E.preventDefault();let i=Math.max(0,window.innerHeight-t.height),g=Math.min(Math.max(o-u,0),i);k=j(g<=6?0:g)},h=()=>{if(document.removeEventListener("mousemove",p,!0),document.removeEventListener("mouseup",h,!0),w)try{k>0?localStorage.setItem(q,String(k)):localStorage.removeItem(q)}catch{}setTimeout(()=>w=!1,0)};document.addEventListener("mousemove",p,!0),document.addEventListener("mouseup",h,!0)}),a.addEventListener("click",e=>{w&&(e.stopPropagation(),e.preventDefault())},!0);let U="laradumps_lens_off",ie=e=>{document.cookie=e?`${U}=1; path=/; SameSite=Lax; max-age=31536000`:`${U}=; path=/; SameSite=Lax; max-age=0`},ge=(e,t)=>{e.addEventListener("click",t),e.addEventListener("keydown",n=>{(n.key==="Enter"||n.key===" ")&&t(n)})},Y=["dumps","queries","duplicates","n_plus_one","failed","dropped"],z=()=>({dumps:0,queries:0,duplicates:0,n_plus_one:0,failed:0,dropped:0}),H=z(),x=0,I=new Set([d.request]),l=d,F=re(),v=e=>F?.postMessage(e),O=new Set,de=e=>{let t={...e};for(let n of Y)t[n]=(Number(e[n])||0)+H[n];return t},W=(e,t)=>{if(!e||I.has(e)||(v({type:"ajax",page:l.page,id:e}),O.forEach(o=>o(e)),!t))return;let n;try{n=JSON.parse(t)}catch{return}I.add(e),x++;for(let o of Y)H[o]+=Number(n[o])||0;C(l)};if(!_.paused){window.addEventListener(ae,t=>v({type:"inertia",page:l.page,entry:t.detail})),window.addEventListener(oe,t=>v({type:"livewire",page:l.page,entry:t.detail}));let e=window.__laradumpsLensNet;if(e){e.page=d.page,e.onResponse=W;for(let[t,n]of e.pending.splice(0))W(t,n)}}function C(e){let t=de(e.summary);if(t.paused){a.innerHTML=`
                <button type="button" class="lens-pill-btn" title="Paused in this browser. Click to resume" aria-label="LaraDumps paused. Resume recording">
                    <span class="lens-brand">${$}</span>
                    <span class="lens-muted">Paused</span>
                </button>
            `,a.querySelector(".lens-pill-btn").addEventListener("click",()=>{ie(!1),location.reload()});return}let n=`${t.dumps} ${t.dumps===1?"dump":"dumps"}`,p=`LaraDumps, this page${x===0?"":` plus ${x} later ${x===1?"request":"requests"}`}: ${n}, ${t.off?.includes("queries")?"queries off":`${t.queries} ${t.queries===1?"query":"queries"}`}`+((t.failed??0)>0?`, ${t.failed} failed`:"")+((t.n_plus_one??0)>0?`, ${t.n_plus_one} N+1`:"")+(t.duplicates>0?`, ${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"")+". Open panel",h=(t.failed??0)>0?'<span class="lens-dot lens-dot-err" aria-hidden="true"></span>':(t.n_plus_one??0)>0?'<span class="lens-dot" aria-hidden="true"></span>':"",E=[(t.failed??0)>0?`${t.failed} failed ${t.failed===1?"query":"queries"}`:"",(t.n_plus_one??0)>0?`${t.n_plus_one} N+1 call ${t.n_plus_one===1?"site":"sites"}`:"",t.duplicates>0?`${t.duplicates} duplicate ${t.duplicates===1?"query":"queries"}`:"",t.dropped>0?`${t.dropped} payloads past the cap, counted but not kept`:""].filter(Boolean).join(", ");a.innerHTML=`
            <button type="button" class="lens-pill-btn lens-pill-icon" aria-label="${p}" title="${p}${E?` (${E})`:""} \xB7 Double-click to hide">
                <span class="lens-brand">${$}</span>
                ${h}
            </button>
        `;let u=a.querySelector(".lens-pill-btn"),i=null;u.addEventListener("click",()=>{i&&clearTimeout(i),i=setTimeout(()=>{i=null,f(e)},190)}),u.addEventListener("dblclick",g=>{g.stopPropagation(),g.preventDefault(),i&&(clearTimeout(i),i=null),u.classList.add("lens-breaking"),setTimeout(()=>{if(g.shiftKey){try{sessionStorage.setItem("laradumps.lens.hidden","1")}catch{}r?.remove();return}window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),a.style.display="none"},280)}),window.__laradumpsLens?.isOpen&&(u.style.display="none")}C(d);let L=!1;function f(e){if(window.__laradumpsLens?.isOpen){window.__laradumpsLens.close?.();return}let t=window.__laradumpsLens;if(t?.open&&t.open!==f){t.open(e);return}if(L)return;L=!0;try{let o=`${e.base}/pages/${e.page}?token=${encodeURIComponent(e.token)}&light=1&backend=&left=${encodeURIComponent(window.__laradumpsLensNet?.left??"")}`;window.__laradumpsLensPreload={page:e.page,promise:fetch(o,{headers:{Accept:"application/json"},cache:"no-store"})}}catch{}let n=document.createElement("script");n.src=`${e.base}/app.js?v=${encodeURIComponent(e.app)}`,n.setAttribute("fetchpriority","high"),e.nonce&&(n.nonce=e.nonce),n.onload=()=>{L=!1,M||window.__laradumpsLens?.open(l)},n.onerror=()=>{L=!1,J(),console.error("LaraDumps Lens: Failed to load app.js")},document.head.appendChild(n)}window.__laradumpsLens={open:f,documentRequest:d.request,update:e=>{e.page!==l.page&&(H=z(),x=0,I=new Set([e.request]),document.querySelectorAll("script[data-page][data-token]").forEach(t=>{t.dataset.page!==e.page&&t.remove()})),l=e,window.__laradumpsLensNet&&(window.__laradumpsLensNet.page=e.page),C(e),v({type:"page",boot:e})},onRequest:e=>(O.add(e),()=>O.delete(e)),isMounted:!0,isOpen:!1};let N=null;document.addEventListener("close",e=>{e.target===N&&(e.stopImmediatePropagation(),N=null)},!0);let G=e=>{document.body?e(document.body):document.addEventListener("DOMContentLoaded",()=>document.body&&e(document.body),{once:!0})},pe=new MutationObserver(()=>{let e=document.getElementById("livewire-error");!e?.open||!e.matches(":modal")||(N=e,e.close(),Object.assign(e.style,{position:"fixed",inset:"0",margin:"0",width:"100%",height:"100%",maxWidth:"none",maxHeight:"none",padding:"50px",border:"0",boxSizing:"border-box",background:"rgba(0, 0, 0, .5)",zIndex:"2147483645"}),e.show())});G(e=>pe.observe(e,{childList:!0})),document.addEventListener("keydown",e=>{let t=e.composedPath()[0];e.altKey&&e.shiftKey&&!e.metaKey&&!e.ctrlKey&&e.code==="KeyL"&&!t.isContentEditable&&!t.matches?.("input,textarea,select")&&(e.preventDefault(),f(l))}),document.addEventListener("keydown",e=>{let t=document.getElementById("livewire-error");e.key==="Escape"&&t?.open&&!t.matches(":modal")&&t.close()});function ce(e){let n=e.pinned&&e.collapsed?"36px":`min(${e.height&&e.height>=36&&e.height<=window.innerHeight*.85?e.height:340}px, 85vh)`,o=document.createElement("div");o.className="lens-placeholder",o.style.height=n,o.innerHTML=`<div class="lens-placeholder-bar"><span class="lens-brand">${$}</span><span>Loading Lens\u2026</span></div>`,m.appendChild(o),e.pinned&&G(h=>h.style.paddingBottom=n);let p=a.querySelector(".lens-pill-btn");p&&(p.style.display="none")}function J(){m.querySelector(".lens-placeholder")?.remove(),document.body&&(document.body.style.paddingBottom="");let e=a.querySelector(".lens-pill-btn");e&&(e.style.display="")}let A="laradumps.lens.reopen",M=!1,Z=e=>{if(!(M||!navigator.locks)){if(M=!0,window.__laradumpsLens?.isOpen&&window.__laradumpsLens.close?.(),e)try{sessionStorage.setItem(A,"1")}catch{}J(),S.style.display="none",navigator.locks.request(P,()=>{M=!1,S.style.display="";try{if(sessionStorage.getItem(A)!=="1")return;sessionStorage.removeItem(A)}catch{return}f(l)})}};F?.addEventListener("message",({data:e})=>{e?.type==="tab-open"&&Z(!!window.__laradumpsLens?.isOpen||L)}),v({type:"page",boot:d});let R={};try{R=JSON.parse(localStorage.getItem("laradumps.lens")||"{}")}catch{}let Q=!_.paused&&R.open===!0,D=()=>{Q&&(ce(R),f(d))};navigator.locks?navigator.locks.query().then(({held:e})=>e?.some(t=>t.name===P)?Z(Q):D()).catch(D):D()})();})();
