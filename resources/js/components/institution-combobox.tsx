import { useEffect, useId, useRef, useState } from 'react';
import { ChevronDown } from 'lucide-react';

type Institution = { id: number; name: string; abbreviation?: string | null; address?: string | null };
/** One field: type to narrow eligible directory entries, then choose the matching ID. */
export default function InstitutionCombobox({institutions,value,onChange,error}:{institutions:Institution[];value:string;onChange:(id:string)=>void;error?:string}) {
    const id=useId(), input=useRef<HTMLInputElement>(null), root=useRef<HTMLDivElement>(null);
    const selected=institutions.find(s=>String(s.id)===value);
    const selectedLabel=value==='0'?'Other institution':selected?.name??'';
    const [query,setQuery]=useState(selectedLabel);
    const [open,setOpen]=useState(false);
    const [active,setActive]=useState(0);
    const options=[...institutions.filter(s=>!query||query===selectedLabel||`${s.name} ${s.abbreviation??''}`.toLocaleLowerCase().includes(query.toLocaleLowerCase().trim())).slice(0,100).map(s=>({id:String(s.id),name:s.name})),{id:'0',name:'Other institution'}];
    useEffect(()=>{if(!open)setQuery(selectedLabel);},[selectedLabel,open]);
    useEffect(()=>{input.current?.setCustomValidity(value===''?'Choose an institution from the list.':'');},[value]);
    useEffect(()=>{
        const dismiss=(event:PointerEvent)=>{if(event.target instanceof Node&&!root.current?.contains(event.target))setOpen(false);};
        document.addEventListener('pointerdown',dismiss);
        return ()=>document.removeEventListener('pointerdown',dismiss);
    },[]);
    useEffect(()=>{if(open)document.getElementById(id+'-option-'+active)?.scrollIntoView({block:'nearest'});},[active,open,id]);
    function choose(option:{id:string;name:string}){onChange(option.id);setQuery(option.name);setOpen(false);setActive(0);}
    return <div className="mrit-institution-combobox" ref={root}>
        <label htmlFor={id} className="text-sm font-medium">School or institution <span aria-hidden="true" className="text-destructive">*</span></label>
        <div className="mrit-combobox-input">
            <input ref={input} id={id} type="text" role="combobox" aria-autocomplete="list" aria-required="true" autoComplete="off" required
                aria-expanded={open} aria-controls={open?id+'-options':undefined} aria-activedescendant={open&&options[active]?id+'-option-'+active:undefined}
                aria-invalid={!!error} aria-describedby={error?id+'-error':undefined} placeholder="Choose an institution" value={query}
                onFocus={()=>{setOpen(true);setActive(0);}}
                onChange={e=>{setQuery(e.target.value);onChange('');setOpen(true);setActive(0);}}
                onBlur={e=>{if(e.relatedTarget&&!root.current?.contains(e.relatedTarget))setOpen(false);}}
                onKeyDown={e=>{
                    if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();setOpen(true);setActive(old=>open?Math.max(0,Math.min(options.length-1,old+(e.key==='ArrowDown'?1:-1))):0);}
                    else if(e.key==='Enter'&&open&&options[active]){e.preventDefault();choose(options[active]);}
                    else if(e.key==='Escape'){e.preventDefault();setOpen(false);}
                    else if(e.key==='Tab')setOpen(false);
                }}/>
            <button type="button" aria-label={open?'Close institution options':'Open institution options'} aria-expanded={open} onClick={()=>{if(open)setOpen(false);else{input.current?.focus();setOpen(true);setActive(0);}}}><ChevronDown size={18} aria-hidden="true"/></button>
        </div>
        {open&&<ul id={id+'-options'} role="listbox" aria-label="Institutions" className="mrit-combobox-options">
            {options.length===1&&<li role="presentation" className="mrit-combobox-hint">No matching institution. Choose Other to enter its name.</li>}
            {options.map((option,i)=><li key={option.id} id={id+'-option-'+i} role="option" aria-selected={value===option.id}
                data-active={i===active} onMouseDown={e=>e.preventDefault()} onClick={()=>choose(option)}>{option.name}</li>)}
        </ul>}
        {error&&<p id={id+'-error'} role="alert" className="text-sm text-destructive">{error}</p>}
    </div>;
}
