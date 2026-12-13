{{-- Modboard styles. Plain CSS with a few variables so it follows the panel's light and dark theme without a build step. --}}
<style>
.mb{--mb-fg:#18181b;--mb-muted:#71717a;--mb-card:#fff;--mb-soft:rgba(0,0,0,.04);--mb-line:rgba(0,0,0,.1);
 --mb-ok:#05df72;--mb-ok-t:#00813a;--mb-info:#00bcff;--mb-info-t:#007aa8;--mb-bad:#ff6467;--mb-bad-t:#d4181f;
 --mb-warn:#ffb900;--mb-warn-t:#a06100;--mb-hand:#a684ff;--mb-hand-t:#6d32d6;--mb-primary:var(--primary-500,#3b82f6);
 font-family:Inter,ui-sans-serif,system-ui,sans-serif;color:var(--mb-fg);display:flex;flex-direction:column;gap:20px}
.dark .mb{--mb-fg:#f4f4f5;--mb-muted:#9f9fa9;--mb-card:#18181b;--mb-soft:rgba(255,255,255,.05);--mb-line:rgba(255,255,255,.1);
 --mb-ok-t:#05df72;--mb-info-t:#00bcff;--mb-bad-t:#ff6467;--mb-warn-t:#ffb900;--mb-hand-t:#a684ff}
.mb h1{font-size:24px;line-height:32px;font-weight:700;letter-spacing:-.01em;margin:0}
.mb h2{font-size:16px;line-height:24px;font-weight:600;margin:0}
.mb h3{font-size:14px;font-weight:600;margin:0}
.mb p{margin:0}
.mb-muted{color:var(--mb-muted)}
.mb-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
.mb-between{justify-content:space-between}
.mb-grow{flex:1 1 auto;min-width:0}
.mb-stack{display:flex;flex-direction:column;gap:12px}
.mb-card{background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line);border-radius:12px;padding:16px}
.mb-banner{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line);border-radius:10px;padding:10px 14px;font-size:14px}
.mb-warnbox{background:rgba(255,185,0,.1);box-shadow:inset 0 0 0 1px rgba(255,185,0,.3);color:var(--mb-warn-t);border-radius:10px;padding:10px 14px;font-size:14px}
.mb-errbox{background:rgba(255,100,103,.1);box-shadow:inset 0 0 0 1px rgba(255,100,103,.3);color:var(--mb-bad-t);border-radius:10px;padding:10px 14px;font-size:14px}
.mb-okbox{background:rgba(5,223,114,.1);box-shadow:inset 0 0 0 1px rgba(5,223,114,.3);color:var(--mb-ok-t);border-radius:10px;padding:10px 14px;font-size:14px}
.mb-badge{display:inline-flex;align-items:center;gap:4px;font-size:12px;line-height:18px;font-weight:500;padding:0 8px;border-radius:6px;white-space:nowrap;color:var(--c,var(--mb-muted));background:color-mix(in srgb,var(--c,#888) 12%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--c,#888) 28%,transparent)}
.mb-b-ok{--c:var(--mb-ok-t)}.mb-b-info{--c:var(--mb-info-t)}.mb-b-bad{--c:var(--mb-bad-t)}.mb-b-warn{--c:var(--mb-warn-t)}.mb-b-hand{--c:var(--mb-hand-t)}.mb-b-gray{--c:var(--mb-muted)}.mb-b-primary{--c:var(--mb-primary)}
.mb-tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid var(--mb-line)}
    .mb-row .fi-btn{white-space:nowrap;flex-shrink:0}
.mb-tab{appearance:none;background:none;border:0;border-bottom:2px solid transparent;margin-bottom:-1px;padding:10px 14px;font:inherit;font-weight:500;color:var(--mb-muted);cursor:pointer;display:inline-flex;gap:8px;align-items:center;min-height:44px}
.mb-tab[aria-selected=true]{color:var(--mb-primary);border-bottom-color:var(--mb-primary)}
.mb-board{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
@media (max-width:900px){.mb-board{grid-template-columns:1fr}}
.mb-col{background:var(--mb-soft);border-radius:12px;padding:12px;min-height:160px;display:flex;flex-direction:column;gap:8px;box-shadow:inset 0 0 0 1px transparent}
.mb-col.mb-over{box-shadow:inset 0 0 0 2px var(--mb-primary)}
.mb-col-head{display:flex;align-items:baseline;gap:8px}
.mb-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
.mb-mod{display:flex;gap:10px;align-items:center;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line);border-radius:10px;padding:8px 10px}
.mb-mod[draggable=true]{cursor:grab}
.mb-mod.mb-off{opacity:.55}
.mb-ico{width:36px;height:36px;border-radius:8px;background:#3f6f64;color:#fff;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;flex:none;overflow:hidden}
.mb-ico img{width:100%;height:100%;object-fit:cover}
.mb-ico.mb-lg{width:56px;height:56px;border-radius:12px;font-size:16px}
.mb-ico.mb-xl{width:72px;height:72px;border-radius:14px;font-size:20px}
.mb-title{font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.mb-sub{font-size:12px;color:var(--mb-muted)}
.mb-badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:2px}
.mb-more{appearance:none;border:0;background:none;color:var(--mb-muted);cursor:pointer;border-radius:8px;width:32px;height:32px;font-size:18px;line-height:1}
.mb-more:hover{background:var(--mb-soft)}
.mb-group{display:flex;flex-direction:column;gap:8px}
.mb-ghead{display:flex;align-items:center;gap:10px}
.mb-dot{width:10px;height:10px;border-radius:50%;background:var(--c)}
.mb-item{display:flex;flex-wrap:wrap;gap:10px;align-items:center;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line);border-left:3px solid var(--c);border-radius:8px;padding:8px 12px}
.mb-mono{font-family:'JetBrains Mono',ui-monospace,monospace;font-size:12px}
.mb-pre{font-family:'JetBrains Mono',ui-monospace,monospace;font-size:12px;line-height:18px;background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line);border-radius:8px;padding:10px 12px;white-space:pre-wrap;word-break:break-all;max-height:260px;overflow:auto;margin:0}
.mb-input{width:100%;box-sizing:border-box;font:inherit;color:inherit;background:var(--mb-card);border:0;border-radius:8px;box-shadow:inset 0 0 0 1px var(--mb-line);padding:8px 12px;min-height:40px}
.mb-input:focus{outline:2px solid var(--mb-primary);outline-offset:0}
textarea.mb-input{font-family:'JetBrains Mono',ui-monospace,monospace;font-size:12px;line-height:18px}
.mb-label{font-size:13px;font-weight:500;display:block;margin-bottom:4px}
.mb-check{display:flex;gap:10px;align-items:flex-start;font-size:14px}
.mb-check input{margin-top:3px}
.mb-chip{appearance:none;border:0;font:inherit;font-size:13px;font-weight:500;padding:6px 12px;border-radius:999px;cursor:pointer;color:var(--mb-fg);background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line);min-height:36px}
.mb-chip[aria-pressed=true]{background:var(--mb-primary);color:#fff;box-shadow:none}
.mb-seg{display:inline-flex;align-self:flex-start;width:max-content;max-width:100%;gap:2px;padding:3px;border-radius:10px;background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line)}
.mb-seg button{appearance:none;border:0;font:inherit;font-weight:500;padding:6px 18px;border-radius:7px;background:none;color:var(--mb-muted,var(--mb-fg));cursor:pointer;min-height:36px;min-width:96px}
.mb-side .mb-seg{display:flex;width:100%;align-self:stretch;box-sizing:border-box}
.mb-side .mb-seg button{flex:1 1 0;min-width:0;padding:6px 8px}
.mb-seg button:hover:not([aria-pressed=true]){color:var(--mb-fg);background:rgba(255,255,255,.06)}
.mb-seg button[aria-pressed=true]{background:var(--mb-primary);color:#fff;font-weight:600;box-shadow:0 1px 2px rgba(0,0,0,.4)}
.mb-seg button:disabled{opacity:.45;cursor:not-allowed}
.mb-browse{display:grid;grid-template-columns:240px minmax(0,1fr);gap:20px;align-items:start}
@media (max-width:900px){.mb-browse{grid-template-columns:1fr}}
.mb-side{display:flex;flex-direction:column;gap:16px}
.mb-result{display:flex;gap:14px;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line);border-radius:12px;padding:14px}
.mb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px}
.mb-tile{display:flex;flex-direction:column;gap:10px;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line);border-radius:12px;padding:16px}
.mb-clamp{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:14px;color:var(--mb-muted)}
.mb-pages{display:flex;gap:6px;align-items:center;justify-content:center;flex-wrap:wrap}
.mb-pagebar{display:flex;justify-content:flex-end;align-items:center}
.mb-pagebar-foot{display:grid;grid-template-columns:1fr auto 1fr;gap:10px}
.mb-pagebar-foot .mb-pages{grid-column:2}
.mb-pagebar-foot .mb-perpage{grid-column:3;justify-self:end}
@media (max-width:600px){.mb-pagebar-foot{display:flex;flex-wrap:wrap;justify-content:center}}
.mb-dep{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-top:1px solid var(--mb-line)}
.mb-pulse{animation:mbp 1.2s ease-in-out infinite}
@keyframes mbp{50%{opacity:.4}}
.mb-results:not(.mb-loading)>.mb-skel,.mb-results.mb-loading>.mb-real{display:none!important}
.mb-sk{border-radius:6px;background:linear-gradient(90deg,var(--mb-soft) 25%,var(--mb-line) 50%,var(--mb-soft) 75%);background-size:200% 100%;animation:mbsk 1.4s ease-in-out infinite}
@keyframes mbsk{from{background-position:200% 0}to{background-position:-200% 0}}
@media (prefers-reduced-motion:reduce){.mb-sk{animation:none;background:var(--mb-line)}}
.mb-steps{display:flex;align-items:center;list-style:none;margin:0;padding:0}
.mb-steps>li{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--mb-muted);flex:none}
.mb-steps>li.mb-steps-ln{flex:1 1 auto;height:2px;background:var(--mb-line);margin:0 8px;min-width:12px}
.mb-steps>li.mb-steps-ln.mb-on{background:var(--mb-ok)}
.mb-step-dot{width:22px;height:22px;border-radius:50%;display:grid;place-items:center;font-size:11px;font-weight:700;box-shadow:inset 0 0 0 2px var(--mb-line)}
.mb-step-done .mb-step-dot{background:var(--mb-ok);box-shadow:none;color:#fff}
.mb-step-current{color:var(--mb-fg)!important;font-weight:600}
.mb-step-current .mb-step-dot{color:var(--mb-primary);box-shadow:inset 0 0 0 2px var(--mb-primary),0 0 0 4px color-mix(in srgb,var(--mb-primary) 25%,transparent)}
.mb-step-failed{color:var(--mb-bad-t)!important;font-weight:600}
.mb-step-failed .mb-step-dot{background:var(--mb-bad);box-shadow:none;color:#fff}
@media (max-width:480px){.mb-step-lbl{display:none}.mb-step-current .mb-step-lbl,.mb-step-failed .mb-step-lbl{display:inline}}
.mb-track{flex:1;height:10px;border-radius:999px;background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line);overflow:hidden}
.mb-track-fill{height:100%;border-radius:inherit;background:var(--mb-primary);transition:width .6s ease}
.mb-track-fill.mb-ok{background:var(--mb-ok)}.mb-track-fill.mb-bad{background:var(--mb-bad)}
.mb-track-fill.mb-live{background-image:linear-gradient(110deg,transparent 30%,rgba(255,255,255,.28) 50%,transparent 70%);background-size:200% 100%;animation:mbsk 1.6s linear infinite}
.mb-pct{font-variant-numeric:tabular-nums;font-weight:600;font-size:13px;min-width:40px;text-align:right;white-space:nowrap}
.mb-ok-t{color:var(--mb-ok-t)}.mb-bad-t{color:var(--mb-bad-t)}
.mb-item.mb-queued{opacity:.55}
.mb-wait{flex-direction:column;gap:12px}.mb-wait .mb-track{flex:none}
.mb-spin{width:18px;height:18px;flex:none;border-radius:50%;border:2px solid var(--mb-line);border-top-color:var(--mb-primary);animation:mbspin .8s linear infinite}
@keyframes mbspin{to{transform:rotate(360deg)}}
.mb-track-fill.mb-indet{width:35%;animation:mbind 1.3s ease-in-out infinite}
@keyframes mbind{from{transform:translateX(-100%)}to{transform:translateX(290%)}}
@media (prefers-reduced-motion:reduce){.mb-spin,.mb-track-fill.mb-indet{animation:none}.mb-track-fill.mb-indet{width:100%;opacity:.5}}
@media (prefers-reduced-motion:reduce){.mb-track-fill{transition:none}.mb-track-fill.mb-live{animation:none}}
.mb [x-cloak],.mb .mb-hide{display:none!important}
.mb-hit-link{color:inherit;text-decoration:none}
.mb-title.mb-hit-link:hover{text-decoration:underline;color:var(--mb-primary)}
a.mb-ico.mb-hit-link:hover{opacity:.85}
.mb-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
.mb-bhead{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end;justify-content:space-between}
.mb-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.mb-searchbox{flex:1 1 320px;display:flex;align-items:center;gap:10px;padding:0 14px;height:44px;border-radius:10px;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line);color:var(--mb-muted)}
.mb-searchbox input{flex:1;min-width:0;background:transparent;border:0;outline:0;box-shadow:none;color:var(--mb-fg);font:inherit}
.mb-pill{display:inline-flex;align-items:center;gap:8px;padding:0 12px;height:44px;border-radius:10px;background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line);color:var(--mb-muted);font-size:13px}
.mb-pill select{font:inherit;font-size:14px;font-weight:600;color:var(--mb-fg);background:transparent;border:0;outline:0;cursor:pointer}
.mb-pill select option{color:#18181b;background:#fff}
.mb-bgrid{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}
.mb-bcard{display:flex;flex-direction:column;gap:12px;min-height:236px;box-sizing:border-box;padding:18px;border-radius:14px;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line)}
.mb-bcard .mb-title{font-size:17px;line-height:24px}
.mb-bcard .mb-clamp{color:var(--mb-fg);opacity:.85}
.mb-bfoot{display:flex;align-items:center;gap:12px;padding-top:12px;box-shadow:inset 0 1px 0 var(--mb-line)}
.mb-mono{font-family:'JetBrains Mono',ui-monospace,monospace}
.mb-ico.mb-xxl{width:64px;height:64px;border-radius:14px;font-size:20px}
.mb-ico.mb-sm{width:28px;height:28px;border-radius:7px;font-size:10px}
.mb-stats{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;font-size:13px;color:var(--mb-muted)}
.mb-stats a{color:var(--mb-primary);text-decoration:none}
.mb-tag{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:8px;font-size:13px;font-weight:500;color:var(--mb-fg);background:var(--mb-soft);box-shadow:inset 0 0 0 1px var(--mb-line)}
.mb-tag.mb-t-primary{color:var(--mb-primary);background:color-mix(in srgb,var(--mb-primary) 10%,transparent);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--mb-primary) 25%,transparent)}
.mb-dd{position:relative}
.mb-dd-btn{appearance:none;width:100%;display:flex;align-items:center;gap:10px;text-align:left;font:inherit;color:inherit;cursor:pointer;background:var(--mb-card);border:0;border-radius:10px;box-shadow:inset 0 0 0 1px var(--mb-line);padding:8px 12px;min-height:52px}
.mb-dd-btn:focus-visible,.mb-opt:focus-visible{outline:2px solid var(--mb-primary);outline-offset:0}
.mb-dd-btn[aria-expanded=true]{box-shadow:inset 0 0 0 2px var(--mb-primary)}
.mb-dd-chev{flex:none;color:var(--mb-muted);transition:transform .15s}
.mb-dd-btn[aria-expanded=true] .mb-dd-chev{transform:rotate(180deg)}
.mb-dd-list{position:absolute;z-index:20;top:calc(100% + 6px);left:0;right:0;list-style:none;margin:0;padding:6px;border-radius:10px;background:var(--mb-card);box-shadow:inset 0 0 0 1px var(--mb-line),0 16px 32px rgba(0,0,0,.35);max-height:340px;overflow-y:auto;display:flex;flex-direction:column;gap:2px}
.mb-dd-head{padding:4px 10px 6px;font-size:12px;color:var(--mb-muted)}
.mb-dd-sep{margin-top:4px;padding:8px 10px 4px;font-size:12px;color:var(--mb-muted);box-shadow:inset 0 1px 0 var(--mb-line)}
.mb-opt{appearance:none;width:100%;display:flex;align-items:center;gap:10px;text-align:left;font:inherit;color:inherit;cursor:pointer;background:none;border:0;border-radius:8px;padding:8px 10px;min-height:48px}
.mb-opt:hover,.mb-opt[aria-selected=true]{background:var(--mb-soft)}
.mb-opt-check{width:18px;flex:none;display:flex;color:var(--mb-primary)}
.mb-opt-main{flex:1;min-width:0;display:flex;flex-direction:column}
.mb-opt-line{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.mb-newest{font-size:12px;font-weight:500;color:var(--mb-ok-t)}
.mb-more-row{appearance:none;width:100%;text-align:left;font:inherit;font-size:13px;font-weight:500;color:var(--mb-primary);background:none;border:0;border-radius:8px;padding:8px 10px;cursor:pointer;margin-top:4px;box-shadow:inset 0 1px 0 var(--mb-line)}
.mb-more-row:hover{background:var(--mb-soft)}
.mb-deps{list-style:none;margin:0;padding:0;border-radius:10px;box-shadow:inset 0 0 0 1px var(--mb-line);overflow:hidden}
.mb-deps>li{display:flex;gap:10px;align-items:center;padding:8px 12px;border-top:1px solid var(--mb-line)}
.mb-deps>li:first-child{border-top:0}
.mb-deps input[type=checkbox]{flex:none}
.mb-deps label.mb-grow{display:flex;flex-direction:column;cursor:pointer}
</style>
