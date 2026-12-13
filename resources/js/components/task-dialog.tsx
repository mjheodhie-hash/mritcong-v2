import type { ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
export default function TaskDialog({title,description,trigger,children,open,onOpenChange}:{title:string;description:string;trigger?:ReactNode;children:ReactNode;open?:boolean;onOpenChange?:(value:boolean)=>void}) {
 return <Dialog open={open} onOpenChange={onOpenChange}>{trigger&&<DialogTrigger asChild>{trigger}</DialogTrigger>}<DialogContent className="mrit-task-dialog sm:max-w-3xl"><DialogHeader className="text-left"><DialogTitle>{title}</DialogTitle><DialogDescription>{description}</DialogDescription></DialogHeader><div className="min-w-0 space-y-4">{children}</div></DialogContent></Dialog>;
}
