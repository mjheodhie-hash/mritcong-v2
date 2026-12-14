import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

export default function WorkspaceBack({ href, children = href === '/admin/congress-editions' ? 'Back to Congress Editions' : 'Back to Congress Settings' }: {href:string;children?:string}) {
    return <Link href={href} className="inline-flex min-h-10 w-fit items-center gap-2 rounded-lg border border-input bg-card px-3 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"><ArrowLeft aria-hidden="true" className="size-4"/>{children}</Link>;
}
