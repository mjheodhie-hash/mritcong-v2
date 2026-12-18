<style>
body{margin:0;background:var(--background,#f5f7f2);color:var(--foreground,#032902);font:16px/1.55 system-ui,sans-serif;padding:clamp(12px,3vw,28px)}
main{box-sizing:border-box;max-width:760px;margin:clamp(8px,3vw,24px) auto;padding:clamp(16px,4vw,32px);background:var(--card,#fff);border:1px solid var(--border,#d4ded1);border-radius:18px;box-shadow:0 8px 28px rgba(3,41,2,.06);overflow-wrap:anywhere}
main>img:first-child{width:56px;height:56px;object-fit:contain}
main h1{font-size:clamp(1.65rem,4vw,2.2rem);line-height:1.2;margin:12px 0 8px;font-weight:750}
main h2{font-size:1.2rem;line-height:1.35;margin:20px 0 8px}
main label{font-size:.95rem}main fieldset{min-width:0;border-color:var(--border,#d4ded1);border-radius:12px}
main input:not([type=checkbox]):not([type=radio]):not([type=hidden]),main textarea,main select{max-width:100%;border-radius:9px;border:1px solid var(--input,#879d83);background:var(--card,#fff);color:inherit;font:inherit}
main button,main .mrit-action-link,main .link{min-height:44px;box-sizing:border-box;border-radius:9px;font-weight:600;line-height:1.35;max-width:100%}
main button:not(:disabled){background:var(--primary,#176d02);color:var(--primary-foreground,#fff)}
main :focus-visible{outline:2px solid var(--ring,#176d02);outline-offset:3px}
@media(prefers-reduced-motion:no-preference){main button,main a.mrit-action-link{transition:background-color .16s ease,box-shadow .16s ease,transform .16s ease}main button:not(:disabled):hover{box-shadow:0 3px 10px rgba(0,0,0,.14)}}
@media(max-width:560px){main{padding:16px}main .row{flex-wrap:wrap}main .row label{flex-basis:100%;min-width:0}}
main>h1{letter-spacing:-.025em;text-wrap:balance}
main>h1+ p{color:var(--muted-foreground,#526253);line-height:1.65}
main input::placeholder,main textarea::placeholder{color:var(--muted-foreground,#526253);opacity:.82}
main fieldset{padding:clamp(12px,2vw,18px);margin-block:12px}
main legend{font-weight:650;padding-inline:6px}
@media(prefers-reduced-motion:no-preference){main{animation:mrit-public-appear .2s ease-out both}}
@keyframes mrit-public-appear{from{opacity:.8;transform:translateY(3px)}to{opacity:1;transform:translateY(0)}}
@media print{body,main{background:white;box-shadow:none;animation:none}}
/* Shared Blade forms: predictable controls on narrow devices. */
main :is(input:not([type=checkbox]):not([type=radio]):not([type=hidden]),select,textarea) { box-sizing:border-box; min-width:0; }
main :is(button,a,input,textarea,select):focus-visible { scroll-margin-block:1rem; }
main [role=alert] { overflow-wrap:anywhere; }
main input[type=file] { width:100%; }
@media(max-width:560px){main :is(button,.mrit-action-link,.link){white-space:normal}main table{font-size:.875rem}}
@media(prefers-reduced-motion:reduce){main,main button,main a{animation:none!important;transition:none!important}}
</style>
<style>
/* Guest service pages use the same compact visual hierarchy and navigation. */
.mrit-guest-header{max-width:1160px;margin:0 auto 16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;border-bottom:1px solid var(--border,#d4ded1);padding:8px 0 14px}
.mrit-guest-brand{display:inline-flex;align-items:center;gap:8px;color:var(--foreground,#032902);text-decoration:none}
.mrit-guest-brand img{width:44px;height:44px;object-fit:contain;border-radius:8px;background:var(--card,#fff)}
.mrit-guest-brand span{display:grid;gap:1px}.mrit-guest-brand strong{font-size:1rem;line-height:1.2}.mrit-guest-brand small{font-size:.75rem;color:var(--muted-foreground,#526253)}
.mrit-guest-header nav{display:flex;flex-wrap:wrap;gap:4px}.mrit-guest-header nav a{font-size:.875rem;font-weight:650;padding:8px 10px;text-decoration:none;border-radius:8px;color:var(--primary,#176d02)}
.mrit-guest-header nav a:hover{background:var(--accent,#e7f2d5)}
body:has(.mrit-guest-header){display:block;padding:clamp(12px,3vw,28px)}
body:has(.mrit-guest-header) main{margin:clamp(10px,2vw,24px) auto}
main h1{font-size:clamp(1.5rem,3.2vw,2rem);line-height:1.25}
main h2{font-size:1.15rem;line-height:1.4}
main p,main label,main dt,main dd{font-size:.975rem;line-height:1.6}
main :is(button,.mrit-action-link,.link){transition:background-color .16s,color .16s,box-shadow .16s,transform .16s}
main button:disabled{opacity:.55;cursor:not-allowed}
main button.mrit-guest-secondary:not(:disabled){border:1px solid var(--input,#879d83);background:var(--card,#fff);color:var(--primary,#176d02)}
.mrit-service-progress{list-style:none;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.5rem;padding:.75rem;border:1px solid var(--border,#d4ded1);border-radius:10px;margin:1rem 0;font-size:.8125rem}
.mrit-service-progress li{display:flex;align-items:center;gap:.4rem;min-width:0;line-height:1.35}
.mrit-service-progress li span{display:grid;place-items:center;flex:none;width:1.65rem;height:1.65rem;border-radius:50%;background:var(--muted,#eff3ec)}
.mrit-service-progress li[aria-current=step]{color:var(--primary,#176d02);font-weight:700}
.mrit-service-progress li[aria-current=step] span{background:var(--primary,#176d02);color:var(--primary-foreground,#fff)}
.mrit-tracking-result dl{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.3fr);gap:0;margin:0}
.mrit-tracking-result :is(dt,dd){margin:0;border-bottom:1px solid var(--border,#d4ded1);padding:.65rem .2rem}
.mrit-tracking-result dt{color:var(--muted-foreground,#526253);opacity:1}
.mrit-tracking-result dd{font-weight:650}
.mrit-guest-agreement{border:1px solid var(--border,#d4ded1);border-radius:10px;padding:12px;margin:12px 0}
.mrit-guest-agreement label{display:flex;gap:.5rem;align-items:flex-start;margin:0 0 6px}
.mrit-guest-agreement input[type=checkbox]{width:1rem;height:1rem;flex:none;margin-top:.25rem}
.mrit-certificate-result{border:1px solid var(--border,#d4ded1);border-radius:10px;padding:12px;margin:12px 0;background:var(--muted,#eff3ec)}
@media(max-width:540px){.mrit-guest-header nav{width:100%;gap:2px}.mrit-guest-header nav a{padding:7px 8px}.mrit-service-progress li{flex-direction:column;text-align:center}}
@media(hover:hover) and (pointer:fine) and (prefers-reduced-motion:no-preference){main :is(button,.mrit-action-link,.link):not(:disabled):hover{transform:translateY(-1px);box-shadow:0 3px 9px rgba(0,0,0,.12)}}
@media(prefers-reduced-motion:reduce){main :is(button,a,summary),.mrit-guest-header a{transition:none!important;animation:none!important;transform:none!important}}
</style>
