import { createElement, Fragment, useEffect, useRef } from 'react';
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
    useEffect(()=>{
        const el=editor.current;if(!el)return;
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
    const button=(label:string,cmd:string,value?:string)=><button key={label} type="button" className="rounded border px-3 py-1.5 text-sm" onMouseDown={e=>e.preventDefault()} onClick={()=>command(cmd,value)}>{label}</button>;
    return <div className="rounded-xl border"><div className="flex flex-wrap gap-1 border-b p-2" role="toolbar" aria-label="Policy formatting">
        {button('Bold','bold')}{button('Italic','italic')}{button('Underline','underline')}{button('Heading','formatBlock','h2')}{button('Subheading','formatBlock','h3')}{button('Paragraph','formatBlock','p')}{button('Bullets','insertUnorderedList')}{button('Numbered list','insertOrderedList')}{button('Left','justifyLeft')}{button('Center','justifyCenter')}{button('Right','justifyRight')}{button('Justify','justifyFull')}
        <button type="button" className="rounded border px-3 py-1.5 text-sm" onMouseDown={e=>e.preventDefault()} onClick={()=>{const href=window.prompt('Enter an HTTP or HTTPS link');if(safeLink(href))command('createLink',href);}}>Link</button>{button('Remove link','unlink')}{button('Undo','undo')}{button('Redo','redo')}
    </div><div ref={editor} contentEditable suppressContentEditableWarning role="textbox" aria-label="Policy content" aria-multiline="true" className="min-h-64 break-words p-4 text-sm leading-relaxed [&_p]:my-2 [&_h2]:text-xl [&_h2]:font-bold [&_h3]:text-lg [&_h3]:font-bold [&_ul]:list-disc [&_ol]:list-decimal [&_li]:ml-6 [&_a]:underline" onInput={sync} onPaste={e=>{e.preventDefault();command('insertText',e.clipboardData.getData('text/plain'));}} onDrop={e=>e.preventDefault()}/></div>;
}
