import MathText from '@/components/MathText';

export default function LessonContent({ text }: { text: string }) {
    const paragraphs = text.replace(/\r\n?/g, '\n').replace(/[\u200B\u00A0\u202F]/g, ' ').split(/\n\s*\n/).filter((part) => part.trim());
    return <div className="lesson-content max-w-prose space-y-5 text-base leading-8 tracking-normal text-ink [overflow-wrap:anywhere]">
        {paragraphs.map((paragraph, index) => {
            const lines = paragraph.trim().split('\n');
            if (lines.every((line) => /^\s*[-*]\s+/.test(line))) return <ul key={index} className="list-disc space-y-2 pl-6">{lines.map((line, item) => <li key={item}><MathText text={line.replace(/^\s*[-*]\s+/, '')} display="inline" /></li>)}</ul>;
            if (/^#{1,6}\s+/.test(paragraph)) return <h4 key={index} className="text-lg font-semibold"><MathText text={paragraph.replace(/^#{1,6}\s+/, '').trim()} display="inline" /></h4>;
            return <p key={index} className="whitespace-pre-wrap"><MathText text={paragraph.trim().replace(/\*\*([^*]+)\*\*/g, '$1')} display="inline" /></p>;
        })}
    </div>;
}
