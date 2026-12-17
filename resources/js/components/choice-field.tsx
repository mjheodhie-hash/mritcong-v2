import { useId } from 'react';

/** A small set of choices stays visible, with native radio keyboard and form behavior. */
export default function ChoiceField({label, value, options, onChange, required=false, disabled=false, compact=false}: {
    label:string; value:string; options:readonly (readonly [string,string])[];
    onChange:(value:string)=>void; required?:boolean; disabled?:boolean; compact?:boolean;
}) {
    const name=useId();
    const hasEmptyOption=options.some(([key])=>key==='');
    if(compact||options.length>6) return <label className="block min-w-0 text-sm font-medium">{label}{required&&<span aria-hidden="true" className="ml-1 text-destructive">*</span>}<select value={value} required={required} disabled={disabled} onChange={e=>onChange(e.target.value)} className="mrit-choice-select mt-1 block min-h-11 w-full min-w-0 rounded-lg border border-input bg-card px-3 py-2 text-sm">{!hasEmptyOption&&<option value="" disabled>Choose an option</option>}{options.map(([key,text])=><option key={key} value={key}>{text}</option>)}</select></label>;
    return <fieldset disabled={disabled} className="min-w-0 space-y-1.5"><legend className="text-sm font-medium">{label}{required&&<span aria-hidden="true" className="ml-1 text-destructive">*</span>}</legend><div className="flex flex-wrap gap-1.5">
        {options.map(([key,text])=><label key={key} className="relative cursor-pointer"><input className="peer sr-only" type="radio" name={name} value={key} checked={value===key} required={required} onChange={()=>onChange(key)}/><span className="inline-flex min-h-10 items-center rounded-lg border border-input bg-card px-3 py-1.5 text-sm peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-foreground peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary peer-disabled:opacity-50">{text}</span></label>)}
    </div></fieldset>;
}
