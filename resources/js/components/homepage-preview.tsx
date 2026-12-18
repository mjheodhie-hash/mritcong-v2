import { Homepage, type HomepageProps } from '@/components/homepage';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Monitor, Smartphone } from 'lucide-react';

const tokenMap:Record<string,string>={
    'brand-deep':'primary_color','brand-primary':'secondary_color','brand-lime':'accent_color','brand-tint':'muted_accent_color','brand-ice':'background_color',
    background:'background_color',foreground:'text_color',card:'surface_color',popover:'surface_color',sidebar:'surface_color',
    primary:'action',ring:'action','chart-1':'action',accent:'muted_accent_color',
};

/** Render the real public component in its own responsive viewport, with local unsaved branding.
 * No iframe scripts/forms/navigation; the parent renders React and copies only stylesheets.
 */
export default function HomepagePreview({homepage,colors,action,logoUrl}:{homepage:HomepageProps;colors:Record<string,string>;action:string;logoUrl:string}) {
    const frame=useRef<HTMLIFrameElement>(null);
    const [mount,setMount]=useState<HTMLElement|null>(null);
    const [device,setDevice]=useState<'desktop'|'mobile'>('desktop');
    function loaded() {
        const doc=frame.current?.contentDocument;
        if(!doc)return;
        doc.documentElement.lang='en';
        doc.head.replaceChildren();
        const viewport=doc.createElement('meta');viewport.name='viewport';viewport.content='width=device-width, initial-scale=1';doc.head.appendChild(viewport);
        // The exact stylesheet bundle is already loaded in this application;
        // copying it avoids duplicating the public CSS or guessing its hashed asset URL.
        document.head.querySelectorAll('link[rel="stylesheet"], style').forEach(el=>doc.head.appendChild(el.cloneNode(true)));
        const title=doc.createElement('title');title.textContent='Homepage preview';doc.head.appendChild(title);
        setMount(doc.body);
    }
    useEffect(()=>{
        const root=mount?.ownerDocument.documentElement;
        if(!root)return;
        const values: Record<string,string>={...colors,action};
        for(const [token,key] of Object.entries(tokenMap)) root.style.setProperty('--'+token,values[key]??'');
    },[mount,colors,action]);
    return <section className="mrit-preview-panel space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-semibold">Live website preview</h2>
            <div className="mrit-view-tabs" role="group" aria-label="Preview width">
                <button type="button" aria-pressed={device==='desktop'} onClick={()=>setDevice('desktop')}><Monitor size={16} aria-hidden="true"/> Desktop</button>
                <button type="button" aria-pressed={device==='mobile'} onClick={()=>setDevice('mobile')}><Smartphone size={16} aria-hidden="true"/> Mobile</button>
            </div>
        </div>
        <p className="text-sm text-muted-foreground">Scroll to see the page. Colors and images update as you edit; registration and other external actions are disabled here.</p>
        <div className="mrit-preview-scroll" tabIndex={0} aria-label="Scrollable website preview">
            <iframe ref={frame} title="Live public website preview" sandbox="allow-same-origin" srcDoc="<!doctype html><html lang='en'><head></head><body></body></html>" onLoad={loaded} className="mrit-preview-frame" style={{width:device==='desktop'?1280:390}}/>
            {mount&&createPortal(<Homepage {...homepage} logoUrl={logoUrl} preview/>,mount)}
        </div>
    </section>;
}
