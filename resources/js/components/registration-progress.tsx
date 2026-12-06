export default function RegistrationProgress({step}:{step:0|1|2}) {
    return <ol aria-label="Registration progress" className="mb-4 grid grid-cols-3 gap-1 rounded-xl border bg-card p-3 text-xs sm:gap-3 sm:text-sm">
        {['Read policies','Registration details','Submitted'].map((label,i)=><li key={label} aria-current={step===i?'step':undefined} className={`flex min-w-0 flex-col items-center gap-1 text-center sm:flex-row sm:text-left ${i===step?'font-semibold text-primary':'text-muted-foreground'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-full border ${i<=step?'bg-primary text-primary-foreground':'bg-muted'}`}>{i<step?'✓':i+1}</span><span className="break-words">{label}</span></li>)}
    </ol>;
}
