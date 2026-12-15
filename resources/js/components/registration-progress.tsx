import { registrationStep } from '@/lib/workflow-presentation';
export default function RegistrationProgress({step,internal=false}:{step:0|1|2;internal?:boolean}) {
    const active=registrationStep(step,internal);
    return <ol aria-label="Registration progress" className={`mrit-registration-progress mb-4 grid ${internal?'grid-cols-3':'grid-cols-4'} gap-1 rounded-xl border bg-card p-3 text-xs sm:gap-3 sm:text-sm`}>
        {(internal?['Read policies','Registration details','Submitted']:['Read policies','Verify email','Registration details','Submitted']).map((label,i)=><li key={label} aria-current={active===i?'step':undefined} className={`flex min-w-0 flex-col items-center gap-1 text-center sm:flex-row sm:text-left ${i===active?'font-semibold text-primary':'text-muted-foreground'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-full border ${i<=active?'bg-primary text-primary-foreground':'bg-muted'}`}>{i<active?'✓':i+1}</span><span className="break-words">{label}</span></li>)}
    </ol>;
}
