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
