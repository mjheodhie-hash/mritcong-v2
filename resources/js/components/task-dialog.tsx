import { Info, ClipboardCheck, Pencil, FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
export default function TaskDialog({title,description,trigger,children,open,onOpenChange}:{title:string;description:string;trigger?:ReactNode;children:ReactNode;open?:boolean;onOpenChange?:(value:boolean)=>void}) {
 const Icon=/edit|change|update|correct/i.test(title)?Pencil:/review|approve|confirm/i.test(title)?ClipboardCheck:/details|view/i.test(title)?FileText:Info;
 return <Dialog open={open} onOpenChange={onOpenChange}>{trigger&&<DialogTrigger asChild>{trigger}</DialogTrigger>}<DialogContent className="mrit-task-dialog sm:max-w-3xl"><DialogHeader className="text-left"><DialogTitle className="flex items-center gap-2"><span className="grid size-9 shrink-0 place-items-center rounded-lg bg-accent"><Icon className="mrit-dialog-icon" aria-hidden="true"/></span><span className="min-w-0 break-words">{title}</span></DialogTitle><DialogDescription>{description}</DialogDescription></DialogHeader><div className="min-w-0 space-y-4">{children}</div></DialogContent></Dialog>;
}
