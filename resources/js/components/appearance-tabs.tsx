import { Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export default function AppearanceToggleTab({
    className,
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    return (
        <div
            className={cn('flex items-start gap-3 rounded-lg border bg-card p-4 text-card-foreground', className)}
            {...props}
        >
            <Sun aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-primary" />
            <div>
                <p className="font-heading font-semibold">Light appearance</p>
                <p className="mt-1 text-sm text-muted-foreground">
                    MRITCONG uses a consistent light interface for all accounts.
                </p>
            </div>
        </div>
    );
}
