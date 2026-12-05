import { Fragment } from 'react';
import { readRich, renderRich } from './policy-rich-text';

// Deliberately limited, text-only formatting. React escapes all content.
// Supports headings (# through ###), numbered/bulleted paragraphs and **bold**.
// Existing plain text is preserved, with no raw HTML or script execution.
function inline(text: string) {
    return text.split(/(\*\*[^*\n]+\*\*)/g).map((part, i) =>
        part.startsWith('**') && part.endsWith('**')
            ? <strong key={i}>{part.slice(2, -2)}</strong>
            : <Fragment key={i}>{part}</Fragment>);
}
export default function PolicyDocument({ content }: { content: string }) {
    const rich=readRich(content);
    if(rich)return <div className="space-y-2 break-words text-sm leading-relaxed">{renderRich(rich)}</div>;
    return <div className="space-y-2 break-words text-sm leading-relaxed">
        {content.split(/\r?\n/).map((line, i) => {
            const heading = line.match(/^#{1,3}\s+(.+)$/);
            if (heading) return <h3 key={i} className="mt-4 font-heading text-base font-bold text-brand-deep">{inline(heading[1])}</h3>;
            if (/^\s*[-*]\s+/.test(line)) return <p key={i} className="pl-4">• {inline(line.replace(/^\s*[-*]\s+/, ''))}</p>;
            if (/^\s*\d+[.)]\s+/.test(line)) return <p key={i} className="font-medium">{inline(line)}</p>;
            return line.trim() ? <p key={i} className="whitespace-pre-wrap">{inline(line)}</p> : <div key={i} className="h-1" aria-hidden="true" />;
        })}
    </div>;
}
