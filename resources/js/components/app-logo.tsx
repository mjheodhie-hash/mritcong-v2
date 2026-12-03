export default function AppLogo() {
    return <>
        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-card"><img src="/brand/mritc-logo.webp" alt="" className="size-8 object-contain" width={32} height={32} /></span>
        <span className="grid min-w-0 flex-1 text-left group-data-[collapsible=icon]:hidden">
            <span className="truncate font-heading text-base leading-tight font-extrabold text-brand-deep">MRITCONG</span>
            <span className="truncate text-[10px] text-muted-foreground">MIMAROPA Regional IT Congress</span>
        </span>
    </>;
}
