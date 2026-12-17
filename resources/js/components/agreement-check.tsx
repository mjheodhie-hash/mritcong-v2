import TaskDialog from '@/components/task-dialog';
import PolicyDocument from '@/components/policy-document';
import { useId } from 'react';

export type AgreementDocument = { title: string; content: string };

export default function AgreementCheck({checked,onChange,documents,label='I agree to the',error,description}:{
    checked:boolean;onChange:(checked:boolean)=>void;documents:AgreementDocument[];label?:string;error?:string;description?:string;
}) {
    const id=useId();
    const unique=documents.filter((doc,i)=>documents.findIndex(d=>d.content===doc.content)===i);
    return <div className="space-y-1.5">
        <div className="flex items-start gap-2 text-sm">
            <input id={id} type="checkbox" required aria-label={label+' Terms and Privacy Notice'} checked={checked} onChange={e=>onChange(e.target.checked)} className="mt-1 size-4 accent-primary" aria-describedby={[description?id+'-description':'',error?id+'-error':''].filter(Boolean).join(' ')||undefined}/>
            <div><label htmlFor={id}>{label} </label><TaskDialog title="Terms and Privacy Notice" description="Read the applicable agreements before continuing." trigger={<button type="button" className="font-semibold text-primary underline">Terms and Privacy Notice</button>}>{unique.map((doc,i)=><section key={i} className="space-y-2"><h3 className="font-semibold">{doc.title}</h3><PolicyDocument content={doc.content}/></section>)}</TaskDialog><span aria-hidden="true" className="ml-1 text-destructive">*</span>.{description&&<p id={id+'-description'} className="mt-1 text-xs text-muted-foreground">{description}</p>}</div>
        </div>
        {error&&<p id={id+'-error'} role="alert" className="text-sm text-destructive">{error}</p>}
    </div>;
}
