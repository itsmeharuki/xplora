import MathText from '@/components/MathText';

export default function LessonContent({ text }: { text: string }) {
    const paragraphs = text.replace(/\r\n?/g, '\n').replace(/[\u200B\u00A0\u202F]/g, ' ').split(/\n\s*\n/).filter((part) => part.trim());
    return <div className="lesson-content max-w-prose space-y-5 text-base leading-8 tracking-normal text-ink [overflow-wrap:anywhere]">
        {paragraphs.map((paragraph, index) => <p key={index} className="whitespace-pre-wrap"><MathText text={paragraph.trim()} display="inline" /></p>)}
    </div>;
}
