import { createElement, Fragment, type ReactNode } from 'react';
import { cn } from '@/lib/utils';

const ATOM = '(?:sqrt\\([^()]+\\)|\\([^()]+\\)|[−-]?\\d+(?:\\.\\d+)?[a-zA-Z]?|[a-zA-Zπθ][²³]?|[?□])';
const FORMULA = new RegExp('(?<![\\w])' + ATOM + '(?:\\s*[=+−×÷*/^_<>≤≥-]\\s*' + ATOM + ')+(?![\\w])|\\bsqrt\\([^()]+\\)|\\b(?:\\d+(?:\\.\\d+)?°|[a-zA-Z0-9]+[²³])', 'g');
const mathNode = (name: string, ...children: ReactNode[]): ReactNode => createElement(name, null, ...children);

/** Native MathML keeps fractions, powers and roots readable without remote scripts. */
function formula(text: string): ReactNode {
    const normalized = text.replace(/²/g, '^2').replace(/³/g, '^3').replace(/−/g, '-');
    const tokens = normalized.match(/sqrt|\d+(?:\.\d+)?|[a-zA-Zπθ]|[=+\-×÷*/^_()<>≤≥?□°]/g) ?? [];
    if (tokens.join('') !== normalized.replace(/\s/g, '') || tokens.length > 200) return text;
    let position = 0;
    let depth = 0;
    const atom = (): ReactNode => {
        if (++depth > 24) throw new Error('Expression too deep');
        const token = tokens[position++];
        let result: ReactNode;
        if (token === '(') {
            const inside = row(true);
            if (tokens[position++] !== ')') throw new Error('Unclosed group');
            result = mathNode('mrow', mathNode('mo', '('), inside, mathNode('mo', ')'));
        } else if (token === 'sqrt') {
            if (tokens[position++] !== '(') throw new Error('Missing root');
            result = mathNode('msqrt', row(true));
            if (tokens[position++] !== ')') throw new Error('Unclosed root');
        } else if (token === '-' || token === '+') {
            result = mathNode('mrow', mathNode('mo', token === '-' ? '−' : '+'), atom());
        } else if (token && /^\d/.test(token)) {
            result = mathNode('mn', token);
        } else if (token && /^[a-zA-Zπθ]$/.test(token)) {
            result = mathNode('mi', token);
        } else if (token === '?' || token === '□') {
            result = mathNode('mo', token);
        } else {
            throw new Error('Unsupported notation');
        }
        depth--;
        return result;
    };
    const term = (): ReactNode => {
        let result = atom();
        while (tokens[position] === '^' || tokens[position] === '_') {
            const operator = tokens[position++];
            result = mathNode(operator === '^' ? 'msup' : 'msub', result, atom());
        }
        return result;
    };
    const row = (group = false): ReactNode => {
        const items: ReactNode[] = [];
        while (position < tokens.length && !(group && tokens[position] === ')')) {
            const token = tokens[position];
            if (/^[=+×÷*<>≤≥°-]$/.test(token) && items.length > 0) {
                position++;
                items.push(mathNode('mo', token === '*' ? '×' : token === '-' ? '−' : token));
            } else {
                let item = term();
                while (tokens[position] === '/') {
                    position++;
                    item = mathNode('mfrac', item, term());
                }
                items.push(item);
            }
        }
        return mathNode('mrow', ...items);
    };
    try {
        const content = row();
        return createElement('math', { 'aria-label': text, className: 'math-formula' }, content);
    } catch {
        return text;
    }
}

export default function MathText({ text, display = 'auto', className }: {
    text: string | null | undefined;
    display?: 'auto' | 'inline' | 'block' | 'problem';
    className?: string;
}) {
    if (!text) return null;
    const pieces: { text: string; math: boolean }[] = [];
    let last = 0;
    for (const match of text.matchAll(FORMULA)) {
        if (match.index > last) pieces.push({ text: text.slice(last, match.index), math: false });
        pieces.push({ text: match[0], math: true });
        last = match.index + match[0].length;
    }
    if (last < text.length) pieces.push({ text: text.slice(last), math: false });
    const whole = pieces.filter((piece) => !piece.math).every((piece) => /^(?:(?:solve|calculate|evaluate|simplify|find)\s*)?[\s.:?!]*$/i.test(piece.text));
    return <span className={cn('whitespace-pre-wrap leading-relaxed [overflow-wrap:anywhere]', className)}>
        {pieces.map((piece, index) => piece.math ? <span key={index} className={cn(
            'font-math text-primary-dark',
            display === 'block' || display === 'problem' || (display === 'auto' && whole)
                ? 'math-display my-4 block max-w-full overflow-x-auto rounded-2xl border border-primary/20 bg-primary-light/40 px-5 py-6 text-center text-2xl sm:text-3xl'
                : 'mx-1 inline-block max-w-full overflow-x-auto align-middle text-[1.12em]',
        )}>{formula(piece.text)}</span> : <Fragment key={index}>{piece.text}</Fragment>)}
    </span>;
}
