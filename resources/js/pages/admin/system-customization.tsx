import WorkspaceBack from '@/components/workspace-back';
import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PolicyRichEditor, { readRich, renderRich } from '@/components/policy-rich-text';

type Colors = Record<string, string>;
type Branding = { version: number; status: string; colors: Colors };
type Template = { id: number; version: number; status: string; subject_template: string; body_template: string; design?: {sender:string;color:string;header:string;footer:string;logo_url?:string|null} };
type OrganizerContact={organization:string;person:string;phone:string;email:string;website:string};
type Scope = { edition_id: number | null; colors: Colors; branding: Branding[]; templates: Record<string, Template[]>; media: {logo_url:string|null;banner_url:string|null;organizers:string[];organizer_contact:OrganizerContact} };
type Props = { configurationEditionId:number|null; scopes: Record<string, Scope>; defaults: Colors; subjects: Record<string, string>; senderDefault:string; variables:Record<string,string[]> };
const labels: Record<string, string> = { primary_color: 'Headings and footer', secondary_color: 'Buttons and links', accent_color: 'Highlight', muted_accent_color: 'Soft highlight', background_color: 'Page background', surface_color: 'Card background', text_color: 'Body text' };
const recommended:Record<string,string>={
 committee_invitation:'We look forward to working with you. Please use your private activation link to set up your account.',
 registration_approved:'Thank you for registering. Keep your confirmation and personal QR code ready for congress day.',
 registration_rejected:'Please contact the registration committee if you need help with your registration.',
 competition_approved:'Congratulations! Please review the published mechanics and prepare for your competition.',
 competition_rejected:'Please contact the competition committee if you have questions about your entry.',
 certificate_issued:'Thank you for participating. Keep your certificate for your records.',
 password_reset:'If you did not request this change, you can ignore this message.',
 registration_email_verification:'Enter the code on the registration page to continue. Do not share your code.',
 evaluation_email_verification:'Enter the code on the evaluation page to continue. Thank you for sharing your feedback.',
};
const control = 'mt-1 w-full rounded-lg border bg-card p-2 text-sm';

// Palette choices are local to the editor; the existing server remains the final authority.
const surfaces = ['surface_color','background_color','accent_color','muted_accent_color'];
const validHex = (value: string) => /^#[0-9a-f]{6}$/i.test(value);
function contrast(a: string, b: string) {
    const light = (hex: string) => {
        const rgb = [1,3,5].map(i => parseInt(hex.slice(i,i+2),16)/255).map(v => v <= .04045 ? v/12.92 : ((v+.055)/1.055)**2.4);
        return .2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2];
    };
    const x=light(a), y=light(b); return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
}
function checkPalette(c: Colors) {
    if(Object.keys(labels).some(k=>!validHex(c[k]))) return {ok:false,action:'#000000',ratio:0};
    const ratios=surfaces.flatMap(k=>[contrast(c[k],c.primary_color),contrast(c[k],c.text_color),...(k==='accent_color'?[]:[contrast(c[k],'#4B5D4D')])]);
    ratios.push(contrast(c.primary_color,'#D4E6CF'));
    const ratio=Math.min(...ratios);
    let action=c.secondary_color;
    let rgb=[1,3,5].map(i=>parseInt(action.slice(i,i+2),16));
    for(let i=0;i<30;i++) {
        if(contrast(action,'#FFFFFF')>=4.5&&surfaces.every(k=>contrast(action,c[k])>=4.5)) break;
        rgb=rgb.map(v=>Math.floor(v*.88));action='#'+rgb.map(v=>v.toString(16).padStart(2,'0')).join('').toUpperCase();
    }
    return {ok:ratio>=4.5&&contrast(c.primary_color,'#FFFFFF')>=7,action,ratio};
}
function hsl(h:number,s:number,l:number) {
    const a=s*Math.min(l,1-l);
    const f=(n:number)=>{const k=(n+((h%360+360)%360)/30)%12;return Math.round(255*(l-a*Math.max(-1,Math.min(k-3,9-k,1)))).toString(16).padStart(2,'0');};
    return ('#'+f(0)+f(8)+f(4)).toUpperCase();
}
function baseHue(hex:string) {
    const [r,g,b]=[1,3,5].map(i=>parseInt(hex.slice(i,i+2),16)/255), hi=Math.max(r,g,b),lo=Math.min(r,g,b),d=hi-lo;
    if(!d) return {h:0,s:0};
    const h=hi===r?(g-b)/d:hi===g?(b-r)/d+2:(r-g)/d+4;
    return {h:(h*60+360)%360,s:d/(1-Math.abs(hi+lo-1))};
}
function generatePalette(base:string, harmony:string):Colors {
    const {h,s}=baseHue(base), sat=s===0?0:Math.max(.28,Math.min(.82,s));
    const shift=harmony==='opposite'?180:harmony==='neighbor'?32:0;
    return {primary_color:hsl(h,sat*.72,.12),secondary_color:hsl(h,sat,.39),accent_color:hsl(h+shift,sat*.8,.84),muted_accent_color:hsl(h+shift,sat*.46,.90),background_color:hsl(h,sat*.40,.96),surface_color:'#FFFFFF',text_color:hsl(h,sat*.35,.14)};
}
const curated = [
    ['Forest Canopy','#168343','neighbor','Nature'],['Ocean Breeze','#087B96','neighbor','Cool'],['Royal Blue','#2856A6','single','Cool'],['Lavender Dream','#8653BF','neighbor','Cool'],['Midnight Slate','#34445F','single','Neutral'],['Rose Quartz','#B33F78','neighbor','Warm'],['Sunset Glow','#C45A28','neighbor','Warm'],['Golden Sand','#A87B21','single','Warm'],['Sage Garden','#70844C','single','Nature'],['Teal Current','#007C78','opposite','Cool'],['Berry Bliss','#8D3465','opposite','Warm'],['Graphite','#666666','single','Neutral'],
] as const;
function ColorField({label,value,onChange}:{label:string;value:string;onChange:(value:string)=>void}) {
    const [text,setText]=useState(value);
    useEffect(()=>setText(value),[value]);
    return <div className="space-y-1"><label className="block text-sm font-medium">{label}</label><div className="flex items-center gap-2"><input aria-label={`${label} color picker`} type="color" className="h-10 w-14 cursor-pointer rounded border" value={value} onChange={e=>onChange(e.target.value)}/><input aria-label={`${label} hex code`} className="min-w-0 flex-1 rounded-lg border bg-card px-2 py-2 font-mono text-sm" maxLength={7} placeholder="#1C8C02" value={text} onChange={e=>{setText(e.target.value);if(validHex(e.target.value))onChange(e.target.value.toUpperCase());}} onBlur={()=>setText(value)}/></div>{!validHex(text)&&<p className="text-xs text-destructive">Enter a color like #123456. Invalid entries are not applied.</p>}</div>;
}
function PaletteChooser({colors,defaults,saved,onChange}:{colors:Colors;defaults:Colors;saved:Colors;onChange:(c:Colors)=>void}) {
    const [category,setCategory]=useState('All');
    const [base,setBase]=useState('#2856A6');
    const [harmony,setHarmony]=useState('neighbor');
    const themes=[{name:'Original MRITCONG',group:'Nature',colors:defaults},...curated.map(([name,seed,rule,group])=>({name,group,colors:generatePalette(seed,rule)}))];
    const equal=(a:Colors,b:Colors)=>Object.keys(labels).every(k=>a[k]?.toUpperCase()===b[k]?.toUpperCase());
    const selected=themes.find(t=>equal(colors,t.colors));
    const check=checkPalette(colors);
    const suggested=generatePalette(base,harmony);
    return <section className="space-y-5 rounded-xl border p-3 sm:p-4">
        <div><h2 className="text-lg font-semibold">Choose a color theme</h2><p className="text-sm text-muted-foreground">Choose a theme or create your own.</p></div>
        <div className="flex flex-wrap gap-2" aria-label="Theme categories">{['All','Nature','Cool','Warm','Neutral'].map(group=><button key={group} type="button" aria-pressed={category===group} onClick={()=>setCategory(group)} className={`rounded-full border px-3 py-1.5 text-sm ${category===group?'bg-primary text-primary-foreground':''}`}>{group}</button>)}</div>
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">{themes.filter(t=>category==='All'||t.group===category).map(t=><button key={t.name} type="button" aria-pressed={equal(colors,t.colors)} onClick={()=>onChange({...t.colors})} className={`overflow-hidden rounded-lg border p-2 text-left ${equal(colors,t.colors)?'ring-2 ring-primary':''}`}><span className="flex h-9 overflow-hidden rounded border">{Object.keys(labels).map(k=><span key={k} title={`${labels[k]}: ${t.colors[k]}`} className="flex-1" style={{backgroundColor:t.colors[k]}}/>)}</span><span className="mt-2 block text-sm font-medium">{t.name}</span><span className="text-xs text-muted-foreground">{equal(colors,t.colors)?'Selected':t.group}</span></button>)}</div>
        <div className="space-y-3 rounded-lg border p-3"><h3 className="font-semibold">Create your own theme</h3><p className="text-sm text-muted-foreground">Choose a starting color and combination.</p><div className="grid gap-3 sm:grid-cols-2"><ColorField label="Starting color" value={base} onChange={setBase}/><label className="text-sm font-medium">Color combination<select className={control} value={harmony} onChange={e=>setHarmony(e.target.value)}><option value="single">Same color, different shades</option><option value="neighbor">Similar colors</option><option value="opposite">Contrasting colors</option></select></label></div><div className="flex h-10 overflow-hidden rounded border">{Object.keys(labels).map(k=><span key={k} title={`${labels[k]}: ${suggested[k]}`} className="flex-1" style={{backgroundColor:suggested[k]}}/>)}</div><button type="button" className="rounded-lg border px-3 py-2 text-sm font-semibold" onClick={()=>onChange(suggested)}>Use generated theme</button></div>
        <details className="rounded-lg border p-3"><summary className="cursor-pointer font-semibold">Fine-tune individual colors (optional)</summary><div className="mt-3 grid gap-3 sm:grid-cols-2">{Object.entries(labels).map(([key,label])=><ColorField key={key} label={label} value={colors[key]} onChange={value=>onChange({...colors,[key]:value})}/>)}</div></details>
        <div className="flex flex-wrap gap-2"><button type="button" className="rounded-lg border px-3 py-2 text-sm" onClick={()=>onChange({...saved})}>Restore saved colors</button><button type="button" className="rounded-lg border px-3 py-2 text-sm" onClick={()=>onChange({...defaults})}>Use original MRITCONG colors</button></div>
        <div className="rounded-lg border p-3" role="status"><p className="font-semibold">{selected?.name??'Custom theme'}</p><p className={`text-sm ${check.ok?'text-foreground':'text-destructive'}`}>{check.ok?'Readability check passed.':'Some colors are too similar to read clearly. Choose a different theme or adjust the colors before publishing.'}</p><p className="text-xs text-muted-foreground">Lowest checked text contrast: {check.ratio.toFixed(2)}:1 (target 4.5:1). Headings also require stronger contrast against white. Buttons use an automatically adjusted color for readability.</p></div>
    </section>;
}


function Editor({ scope, data, fallback, kind, sharedDesign, defaults, subjects, senderDefault, variables, endpoint }: { scope: string; data: Scope; fallback?:Scope; kind: string; sharedDesign:boolean; defaults: Colors; subjects: Props['subjects']; senderDefault:string; variables:Props['variables'];endpoint:string }) {
    const branding = kind === 'branding';
    const [appearanceTab,setAppearanceTab]=useState<'colors'|'branding'|'organizer'>('colors');
    const history = data.templates[kind] ?? [];
    const current = history.find(t => t.status === 'published')??fallback?.templates[kind]?.find(t=>t.status==='published');
    const form = useForm({ kind, shared_design:sharedDesign, template_versions:Object.fromEntries(Object.keys(subjects).map(k=>[k,data.templates[k]?.[0]?.version??0])), scope, edition_id: data.edition_id, base_version: branding ? data.branding[0]?.version ?? 0 : history[0]?.version ?? 0, colors: { ...data.colors }, subject: current?.subject_template ?? subjects[kind] ?? '', body: current?.body_template ?? '', sender: current?.design?.sender ?? senderDefault, email_color: current?.design?.color ?? '#032902', email_header: current?.design?.header ?? 'MRITCONG', email_footer: current?.design?.footer ?? '', email_logo:null as File|null, remove_logo:false, system_logo:null as File|null, remove_system_logo:false, system_banner:null as File|null, remove_system_banner:false, organizers:data.media.organizers, update_organizers:branding,organizer_contact:branding?data.media.organizer_contact:null });
    const [localLogo,setLocalLogo]=useState<string|null>(null);
    const [fileKey,setFileKey]=useState(0);
    const [messageInitial,setMessageInitial]=useState(current?.body_template??'');
    useEffect(()=>{if(!form.data.email_logo){setLocalLogo(null);return;}const url=URL.createObjectURL(form.data.email_logo);setLocalLogo(url);return()=>URL.revokeObjectURL(url);},[form.data.email_logo]);
    const logoPreview=form.data.remove_logo?null:(localLogo??current?.design?.logo_url);
    const [organizationText,setOrganizationText]=useState(data.media.organizers.join('\n'));
    const [systemLogo,setSystemLogo]=useState<string|null>(null);
    const [systemBanner,setSystemBanner]=useState<string|null>(null);
    useEffect(()=>{const file=form.data.system_logo;if(!file){setSystemLogo(null);return;}const url=URL.createObjectURL(file);setSystemLogo(url);return()=>URL.revokeObjectURL(url);},[form.data.system_logo]);
    useEffect(()=>{const file=form.data.system_banner;if(!file){setSystemBanner(null);return;}const url=URL.createObjectURL(file);setSystemBanner(url);return()=>URL.revokeObjectURL(url);},[form.data.system_banner]);
    const brandLogo=form.data.remove_system_logo?null:systemLogo??data.media.logo_url;
    const brandBanner=form.data.remove_system_banner?null:systemBanner??data.media.banner_url;
    const c = form.data.colors;
    const paletteCheck = checkPalette(c);
    const button = { backgroundColor: paletteCheck.action, color: '#FFFFFF' };
    return <form className="space-y-4" noValidate onSubmit={e => { e.preventDefault(); form.post(endpoint, { preserveScroll: true }); }}>
        {branding ? <>
            <div className="flex flex-wrap gap-2" role="group" aria-label="Appearance sections">{(['colors','branding','organizer'] as const).map(t=><button key={t} type="button" aria-pressed={appearanceTab===t} className={`rounded-lg border px-3 py-2 text-sm capitalize ${appearanceTab===t?'bg-primary text-primary-foreground':''}`} onClick={()=>setAppearanceTab(t)}>{t}</button>)}</div>
            <div hidden={appearanceTab!=='colors'}><PaletteChooser colors={c} defaults={defaults} saved={data.colors} onChange={colors=>form.setData('colors',colors)}/></div>
            <section hidden={appearanceTab!=='branding'} className="space-y-4 rounded-lg border p-3"><h2 className="font-semibold">Logo and banner</h2>
                <div><label className="block text-sm font-medium">System logo<input type="file" accept=".png,.apng,.jpg,.jpeg,.jpe,.jfif,.gif,.bmp,.webp,.avif,.tif,.tiff,.heic,.heif" className={control} key={`logo-${form.data.remove_system_logo}`} onChange={e=>form.setData({...form.data,system_logo:e.target.files?.[0]??null,remove_system_logo:false})}/></label><p className="text-sm text-muted-foreground">Choose a clear, square image for the system logo.</p><img src={brandLogo??'/brand/mritc-logo.webp'} alt="System logo preview" className="my-2 h-20 w-20 object-contain"/><button type="button" className="rounded border px-3 py-2 text-sm" onClick={()=>form.setData({...form.data,system_logo:null,remove_system_logo:true})}>Use original logo</button>{form.data.remove_system_logo&&<button type="button" className="ml-2 text-sm mrit-workspace-action" onClick={()=>form.setData('remove_system_logo',false)}>Undo</button>}</div>
                <div><label className="block text-sm font-medium">Homepage banner (optional)<input type="file" accept=".png,.apng,.jpg,.jpeg,.jpe,.jfif,.gif,.bmp,.webp,.avif,.tif,.tiff,.heic,.heif" className={control} key={`banner-${form.data.remove_system_banner}`} onChange={e=>form.setData({...form.data,system_banner:e.target.files?.[0]??null,remove_system_banner:false})}/></label><p className="text-sm text-muted-foreground">Choose a wide image for the homepage banner.</p>{brandBanner&&<img src={brandBanner} alt="Homepage banner preview" className="my-2 max-h-56 w-full rounded object-contain"/>}<button type="button" className="rounded border px-3 py-2 text-sm" onClick={()=>form.setData({...form.data,system_banner:null,remove_system_banner:true})}>Remove banner</button>{form.data.remove_system_banner&&<button type="button" className="ml-2 text-sm mrit-workspace-action" onClick={()=>form.setData('remove_system_banner',false)}>Undo</button>}</div>
                <label className="block text-sm font-medium">Organizing organizations (one per line)<textarea className={control} rows={4} placeholder="e.g. School of Information and Technology" value={organizationText} onChange={e=>{setOrganizationText(e.target.value);form.setData('organizers',e.target.value.split('\n').map(s=>s.trim()).filter(Boolean));}}/></label><p className="text-sm text-muted-foreground">Use confirmed organization names only. These are shown on the congress homepage.</p>
            </section>
            <section hidden={appearanceTab!=='organizer'} className="space-y-3 rounded-lg border p-4"><h2 className="font-semibold">Organizer contact</h2><p className="text-sm text-muted-foreground">Shown publicly. Use confirmed organizer details.</p><div className="grid gap-3 sm:grid-cols-2">{([['organization','Organization','e.g. DWCC School of Information and Technology'],['person','Contact person','e.g. Chenee A. Naluz'],['phone','Contact number','e.g. 0915-545-8832'],['email','Email','e.g. schoolofit@dwcc.edu.ph'],['website','Official website or Facebook page','https://www.facebook.com/sit.dwcc.edu.ph']] as const).map(([key,label,hint])=><label key={key} className="block text-sm font-medium">{label}<input required className={control} type={key==='email'?'email':key==='website'?'url':key==='phone'?'tel':'text'} placeholder={hint} value={form.data.organizer_contact?.[key]??''} onChange={e=>{if(form.data.organizer_contact)form.setData('organizer_contact',{...form.data.organizer_contact,[key]:e.target.value});}}/></label>)}</div></section>
            <section className="space-y-3 rounded-xl border p-4" style={{ backgroundColor: c.background_color, color: c.text_color }}><h2 className="text-lg font-heading font-bold" style={{ color: c.primary_color }}>Live appearance preview</h2>{brandBanner&&<img src={brandBanner} alt="Banner preview" className="max-h-28 w-full rounded object-cover"/>}<div className="rounded p-3 text-white" style={{backgroundColor:c.primary_color}}><span className="flex items-center gap-2"><img src={brandLogo??'/brand/mritc-logo.webp'} alt="Congress logo" className="size-10 object-contain"/>MIMAROPA Regional IT Congress</span></div><div className="grid gap-3 sm:grid-cols-2">{['Public registration', 'Personnel login', 'Dashboard', 'Attendance scanner'].map(title => <div key={title} className="rounded-lg border p-3" style={{ backgroundColor: c.surface_color }}><p className="font-semibold" style={{ color: c.primary_color }}>{title}</p><p className="my-2 text-sm">Sample heading, body text and action.</p><span className="inline-block rounded px-3 py-2 text-sm font-semibold" style={button}>Continue</span></div>)}</div><div className="rounded p-3" style={{ backgroundColor: c.muted_accent_color }}>Example highlighted notice</div><div className="rounded p-3" style={{backgroundColor:c.accent_color}}>Congress highlight</div></section>
        </> : <>
            <p className="text-sm text-muted-foreground">{sharedDesign?'One design for every email in this scope. Existing messages stay unchanged.':'Security text, verification codes and attachments are added automatically.'}</p>

            <div hidden={!sharedDesign} className="space-y-3">
            <label className="block font-medium text-sm">Sender display name<input required maxLength={150} className={control} placeholder="e.g. MRITCONG Secretariat" value={form.data.sender} onChange={e=>form.setData('sender',e.target.value)}/></label>

            <label className="block font-medium text-sm">Email heading<input maxLength={150} className={control} placeholder="e.g. MIMAROPA Regional IT Congress" value={form.data.email_header} onChange={e=>form.setData('email_header',e.target.value)}/></label>
            <ColorField label="Email color" value={form.data.email_color} onChange={value=>form.setData('email_color',value)}/><button type="button" className="rounded-lg border px-3 py-2 text-sm" onClick={()=>form.setData('email_color',data.colors.primary_color)}>Match published system theme</button>
            <div className="space-y-2 rounded-lg border p-3"><label className="block text-sm font-medium">Email logo (optional)<input key={fileKey} type="file" accept=".png,.apng,.jpg,.jpeg,.jpe,.jfif,.gif,.bmp,.webp,.avif,.tif,.tiff,.heic,.heif" className={control} onChange={e=>form.setData({...form.data,email_logo:e.target.files?.[0]??null,remove_logo:false})}/></label><p className="text-sm text-muted-foreground">Choose a clear, square image for the email logo.</p>{logoPreview&&<img src={logoPreview} alt="Email logo preview" className="max-h-24 max-w-24 object-contain"/>}<button type="button" className="rounded border px-3 py-2 text-sm" onClick={()=>{form.setData({...form.data,email_logo:null,remove_logo:true});setFileKey(k=>k+1);}}>Remove logo</button>{form.data.remove_logo&&<button type="button" className="ml-2 text-sm mrit-workspace-action" onClick={()=>form.setData('remove_logo',false)}>Undo removal</button>}</div>
            </div><div hidden={sharedDesign} className="space-y-3">            <label className="block font-medium text-sm">Subject<input required maxLength={150} className={control} placeholder="e.g. Your congress registration update" value={form.data.subject} onChange={e=>form.setData('subject',e.target.value)}/></label>
            <p className="text-sm">Copy a variable into the subject or message: <span className="flex flex-wrap gap-2">{(variables[kind]??[]).map(v=><code key={v} className="rounded border px-2 py-1">{'{{'+v+'}}'}</code>)}</span></p>
            <p className="text-sm font-medium">Additional email message</p>
            <button type="button" className="mrit-workspace-action" onClick={()=>{const text=recommended[kind]??'';setMessageInitial(text);form.setData('body',text);}}>Use recommended message</button><PolicyRichEditor initial={messageInitial} onChange={value=>form.setData('body',value)}/>
            <label className="block font-medium text-sm">Footer<input maxLength={150} className={control} placeholder="e.g. Contact the official congress secretariat" value={form.data.email_footer} onChange={e=>form.setData('email_footer',e.target.value)}/></label>
            </div><section className="overflow-hidden rounded-xl border bg-white text-sm text-neutral-900"><div className="border-b p-4"><h2 className="font-bold">Email preview (sample, no email sent)</h2><p>From: {form.data.sender}</p><p className="font-semibold">{form.data.subject}</p></div>{logoPreview&&<img src={logoPreview} alt="Congress logo" className="mx-auto my-3 max-h-24 max-w-24 object-contain"/>}<h3 className="p-4 text-lg font-bold text-white" style={{backgroundColor:form.data.email_color}}>{form.data.email_header}</h3><div className="space-y-3 p-4"><p>{kind==='committee_invitation'?'Hello [recipient], you have been invited to join [committee] for [Congress title]. Your single-use activation link and expiry are generated securely.':kind==='registration_approved'?'Your registration for [Congress title] has been approved. Reference: [reference]. Present the attached private QR code. Do not post it publicly.':kind==='registration_email_verification'?'Your one-time registration verification code and 10-minute expiry are included securely by the system.':kind==='evaluation_email_verification'?'Your one-time evaluation verification code and 10-minute expiry are included securely by the system.':kind==='password_reset'?'A password reset was requested. The private, single-use link and expiry are generated by the system.':kind==='registration_rejected'?'Your registration was not approved. Contact the registration committee for help.':kind==='competition_approved'?'Your competition registration has been approved.':kind==='competition_rejected'?'Your competition registration was not approved.':'Your certificate for [Congress title] is attached. Reference: [reference]. Verify its authenticity on the official system.'}</p>{(kind==='committee_invitation'||kind==='password_reset')&&<span className="inline-block rounded px-3 py-2 text-white" style={{backgroundColor:form.data.email_color}}>{kind==='password_reset'?'Reset password':'Activate personnel account'}</span>}<div className="whitespace-pre-wrap break-words">{readRich(form.data.body)?renderRich(readRich(form.data.body)!):form.data.body}</div><p className="border-t pt-3">{form.data.email_footer}</p></div></section>
        </>}
        {Object.entries(form.errors).length>0&&<p className="text-sm text-destructive" role="alert">Review the fields in the relevant section.</p>}{Object.entries(form.errors).map(([key,error])=><p key={key} role="alert" className="text-sm text-destructive">{error}</p>)}
        <button disabled={form.processing||(branding&&!paletteCheck.ok)} className="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-foreground disabled:opacity-50">{branding?'Publish appearance':sharedDesign?'Publish design for all emails':'Publish email message'}</button>
    </form>;
}
export default function SystemCustomization({ scopes, defaults, subjects, senderDefault, variables, configurationEditionId }: Props) {
    const [defaultScope,setScope]=useState('global'); const scope=configurationEditionId?'edition':defaultScope; const [kind,setKind]=useState('branding'); const data=scopes[scope]??scopes.global;
    return <><Head title="Appearance & Email"/><main className="mx-auto max-w-4xl space-y-5 p-4 sm:p-6"><h1 className="font-heading text-3xl font-bold">Appearance & Email</h1>{configurationEditionId&&<WorkspaceBack href={`/admin/congress-editions/${configurationEditionId}/settings`}/>}<p className="text-muted-foreground">{configurationEditionId?'Choose colors, images and email designs for this edition. Other editions keep their own settings.':'Choose the default system appearance and email designs.'}</p>{configurationEditionId&&<Link href="/admin/system-customization" className="mrit-workspace-action">System-wide defaults</Link>}{!configurationEditionId&&<label className="block text-sm font-medium">Apply settings to<select className={control} value={scope} onChange={e=>setScope(e.target.value)}><option value="global">Default system appearance</option>{scopes.edition&&<option value="edition">Current congress</option>}</select></label>}<label className="block text-sm font-medium">Customize<select className={control} value={kind} onChange={e=>setKind(e.target.value)}>{[['branding','Appearance'],['email_design','Shared email design'],['committee_invitation','Committee invitation email'],['registration_approved','Registration approval email'],['certificate_issued','Certificate email'],['registration_rejected','Registration rejection email'],['competition_approved','Competition approval email'],['competition_rejected','Competition rejection email'],['password_reset','Password recovery email'],['registration_email_verification','Registration email verification'],['evaluation_email_verification','Evaluation email verification']].map(([key,label])=><option key={key} value={key}>{label}</option>)}</select></label><section className="rounded-xl border bg-card p-4 sm:p-6"><Editor endpoint={configurationEditionId?`/admin/congress-editions/${configurationEditionId}/appearance`:'/admin/system-customization'} key={`${configurationEditionId??'global'}-${scope}-${kind}-${data.branding[0]?.version??0}-${data.templates[kind==='email_design'?'committee_invitation':kind]?.[0]?.version??0}`} scope={scope} kind={kind==='email_design'?'committee_invitation':kind} sharedDesign={kind==='email_design'} data={data} fallback={scope==='edition'?scopes.global:undefined} defaults={defaults} subjects={subjects} senderDefault={senderDefault} variables={variables}/></section></main></>;
}
