import { createElement, Fragment, useEffect, useRef, useState } from 'react';
import { Bold, Italic, Underline, Heading2, Heading3, Pilcrow, List, ListOrdered, AlignLeft, AlignCenter, AlignRight, AlignJustify, Link2, Unlink, Undo2, Redo2 } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export const prefix = 'MRITCONG-RICH-V1\n';
const tags = ['p','h2','h3','strong','em','u','ul','ol','li','a','br','div'] as const;
type Tag = typeof tags[number];
type Alignment = 'left'|'center'|'right'|'justify';
const alignedTags = ['p','h2','h3','div','li'];
const validAlignment = (v:unknown):v is Alignment => typeof v==='string'&&['left','center','right','justify'].includes(v);
type NodeValue = string | {tag:Tag;children:NodeValue[];href?:string;align?:Alignment};
const safeLink = (value:unknown):value is string => {
    if (typeof value!=='string'||value.length>2048||!/^https?:\/\/[^\s\\]+$/i.test(value)) return false;
    try { const url=new URL(value); return !!url.hostname&&!url.username&&!url.password; } catch { return false; }
};
function validNodes(input:unknown,depth=0,budget={count:0}):NodeValue[] {
    if(!Array.isArray(input)||depth>12) throw new Error('Invalid policy formatting.');
    return input.map((node:unknown):NodeValue=>{
        if(++budget.count>2000)throw new Error('Too many formatting elements.');
        if(typeof node==='string')return node;
        if(!node||typeof node!=='object'||!('tag' in node)||typeof node.tag!=='string'||!tags.includes(node.tag as Tag)||!('children' in node))throw new Error('Invalid policy formatting.');
        const tag=node.tag as Tag;
        const children=validNodes(node.children,depth+1,budget);
        if(tag==='br'&&children.length)throw new Error('Invalid line break.');
        if(tag==='a'){
            if(!('href' in node)||!safeLink(node.href))throw new Error('Invalid link.');
            return {tag,children,href:node.href};
        }
        if('align' in node){if(!alignedTags.includes(tag)||!validAlignment(node.align))throw new Error('Invalid text alignment.');return {tag,children,align:node.align};}
        return {tag,children};
    });
}
export function readRich(content:string):NodeValue[]|null {
    if(!content.startsWith(prefix)||content.length>80000)return null;
    try{return validNodes(JSON.parse(content.slice(prefix.length)));}catch{return null;}
}
const styles:Partial<Record<Tag,string>>={p:'my-2',h2:'mt-4 text-xl font-bold',h3:'mt-3 text-lg font-bold',ul:'list-disc pl-6',ol:'list-decimal pl-6',a:'underline text-primary',u:'underline'};
export function renderRich(nodes:NodeValue[]):ReactNode {
    return nodes.map((node,i)=>typeof node==='string'?<Fragment key={i}>{node}</Fragment>:createElement(node.tag,{key:i,className:styles[node.tag],style:node.align?{textAlign:node.align}:undefined,...(node.tag==='a'?{href:node.href,rel:'noopener noreferrer'}:{})},node.tag==='br'?undefined:renderRich(node.children)));
}
function appendNodes(parent:HTMLElement,nodes:NodeValue[]) {
    for(const node of nodes){
        if(typeof node==='string'){parent.append(document.createTextNode(node));continue;}
        const el=document.createElement(node.tag);
        if(node.align)el.style.textAlign=node.align;
        if(node.tag==='a'&&node.href)el.setAttribute('href',node.href);
        appendNodes(el,node.children);parent.append(el);
    }
}
function fromDom(parent:Node):NodeValue[] {
    return Array.from(parent.childNodes).flatMap((node):NodeValue[]=>{
        if(node.nodeType===Node.TEXT_NODE)return [node.textContent??''];
        if(!(node instanceof HTMLElement))return [];
        const name=node.tagName.toLowerCase();
        const tag=(name==='b'?'strong':name==='i'?'em':name==='h1'?'h2':name) as Tag;
        const children=fromDom(node);
        if(!tags.includes(tag))return children;
        if(tag==='a'){const href=node.getAttribute('href');return safeLink(href)?[{tag,children,href}]:children;}
        const align=node.style.textAlign||node.getAttribute('align');
        return [{tag,children,...(alignedTags.includes(tag)&&validAlignment(align)?{align}:{})}];
    });
}
export default function PolicyRichEditor({initial,onChange}:{initial:string;onChange:(value:string)=>void}) {
    const editor=useRef<HTMLDivElement>(null);
    const [active,setActive]=useState<string[]>([]);
    const savedRange=useRef<Range|null>(null);
    const [linkOpen,setLinkOpen]=useState(false);
    const [linkValue,setLinkValue]=useState('');
    const [linkError,setLinkError]=useState('');
    useEffect(()=>{
        function refresh(){const el=editor.current;const selection=window.getSelection();if(!el||!selection?.anchorNode||!el.contains(selection.anchorNode)){setActive([]);return;}setActive(['bold','italic','underline','insertUnorderedList','insertOrderedList','justifyLeft','justifyCenter','justifyRight','justifyFull'].filter(cmd=>document.queryCommandState(cmd)));}
        document.addEventListener('selectionchange',refresh);return()=>document.removeEventListener('selectionchange',refresh);
    },[]);
    useEffect(()=>{
        const el=editor.current;if(!el)return;
        savedRange.current=null;setLinkOpen(false);setLinkValue('');setLinkError('');
        el.replaceChildren();
        const tree=readRich(initial);
        appendNodes(el,tree??initial.split(/\r?\n/).map(line=>({tag:'p',children:[line||'']})));
        // Initial value is intentionally fixed for the mounted version. Typing does not reset selection.
    },[initial]);
    function sync(){if(editor.current)onChange(prefix+JSON.stringify(fromDom(editor.current)));}
    function command(name:string,value?:string){
        const el=editor.current;if(!el)return;
        el.focus();const selection=window.getSelection();
        if(!selection?.anchorNode||!el.contains(selection.anchorNode)||!selection.focusNode||!el.contains(selection.focusNode))return;
        document.execCommand('styleWithCSS',false,'false');document.execCommand(name,false,value);sync();
    }
    function openLink(){
        const el=editor.current;const selection=window.getSelection();
        setLinkValue('');setLinkError('');savedRange.current=null;
        if(!el||!selection?.rangeCount||selection.isCollapsed||!el.contains(selection.getRangeAt(0).commonAncestorContainer)){
            setLinkOpen(true);setLinkError('Select the words you want to turn into a link, then choose Insert link.');return;
        }
        savedRange.current=selection.getRangeAt(0).cloneRange();setLinkOpen(true);
    }
    function addLink(){
        const range=savedRange.current;const el=editor.current;const href=linkValue.trim();
        if(!safeLink(href)){setLinkError('Enter a valid website address starting with https:// or http://.');return;}
        if(!el||!range||range.collapsed||!el.contains(range.commonAncestorContainer)){setLinkError('Select the words again before inserting a link.');return;}
        el.focus();const selection=window.getSelection();if(!selection)return;
        selection.removeAllRanges();selection.addRange(range);command('createLink',href);
        savedRange.current=null;setLinkOpen(false);setLinkError('');setLinkValue('');
    }
    const button=(label:string,Icon:LucideIcon,cmd:string,value?:string,action?:()=>void)=><button key={label} type="button" aria-label={label} title={label} aria-pressed={['bold','italic','underline','insertUnorderedList','insertOrderedList','justifyLeft','justifyCenter','justifyRight','justifyFull'].includes(cmd)?active.includes(cmd):undefined} className={`inline-flex h-9 w-9 items-center justify-center rounded-md transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-primary ${active.includes(cmd)?'bg-primary/15 text-primary':'text-foreground'}`} onMouseDown={e=>e.preventDefault()} onClick={action??(()=>command(cmd,value))}><Icon className="size-4" aria-hidden="true"/></button>;
    const group=(children:ReactNode)=><div className="flex items-center gap-0.5 border-r pr-2 last:border-0 last:pr-0">{children}</div>;
    return <div className="overflow-hidden rounded-xl border bg-card"><div className="flex flex-wrap items-center gap-2 border-b bg-muted/40 p-2" role="toolbar" aria-label="Text formatting">
        {group(<>{button('Undo',Undo2,'undo')}{button('Redo',Redo2,'redo')}</>)}
        {group(<>{button('Normal text',Pilcrow,'formatBlock','p')}{button('Heading',Heading2,'formatBlock','h2')}{button('Subheading',Heading3,'formatBlock','h3')}</>)}
        {group(<>{button('Bold',Bold,'bold')}{button('Italic',Italic,'italic')}{button('Underline',Underline,'underline')}</>)}
        {group(<>{button('Bulleted list',List,'insertUnorderedList')}{button('Numbered list',ListOrdered,'insertOrderedList')}</>)}
        {group(<>{button('Align left',AlignLeft,'justifyLeft')}{button('Align center',AlignCenter,'justifyCenter')}{button('Align right',AlignRight,'justifyRight')}{button('Justify',AlignJustify,'justifyFull')}</>)}
        {group(<>{button('Insert link',Link2,'createLink',undefined,openLink)}{button('Remove link',Unlink,'unlink')}</>)}
    </div>{linkOpen&&<div className="space-y-2 border-b bg-card p-3"><label className="block text-sm font-medium">Website address<input type="text" inputMode="url" className="mt-1 w-full rounded-md border border-input bg-background p-2 text-sm" value={linkValue} onChange={e=>{setLinkValue(e.target.value);if(savedRange.current)setLinkError('');}} placeholder="e.g. https://example.org" onKeyDown={e=>{if(e.key==='Enter'){e.preventDefault();addLink();}if(e.key==='Escape'){e.preventDefault();setLinkOpen(false);savedRange.current=null;}}}/></label>{linkError&&<p role="alert" className="text-sm text-destructive">{linkError}</p>}<div className="flex flex-wrap gap-2"><button type="button" onClick={addLink} className="rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50">Insert link</button><button type="button" className="rounded-md border px-3 py-2 text-sm" onClick={()=>{setLinkOpen(false);savedRange.current=null;}}>Cancel</button></div></div>}<div ref={editor} contentEditable suppressContentEditableWarning role="textbox" aria-label="Policy content" aria-multiline="true" className="min-h-64 break-words p-4 text-sm leading-relaxed [&_p]:my-2 [&_h2]:text-xl [&_h2]:font-bold [&_h3]:text-lg [&_h3]:font-bold [&_ul]:list-disc [&_ol]:list-decimal [&_li]:ml-6 [&_a]:underline" onInput={()=>{if(linkOpen){savedRange.current=null;setLinkError('The text changed. Select the words again before inserting a link.');}sync();}} onPaste={e=>{e.preventDefault();command('insertText',e.clipboardData.getData('text/plain'));}} onDrop={e=>e.preventDefault()}/></div>;
}
