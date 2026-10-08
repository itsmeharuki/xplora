import { Fragment } from 'react';
import { cn } from '@/lib/utils';

/**
 * Question text is full of math (`Solve 2x + 4 = 10.`), but rendered as flat
 * prose it just reads like more words to skip. MathText finds equations and
 * expressions and gives them a formula treatment — a bordered chip inline, or
 * a big display box when the whole string *is* the formula (game rounds).
 *
 * Detection is intentionally conservative: a match must contain `=` or an
 * operator other than `-`, so hyphenated words ("well-known") never chip.
 */

const EXPRESSION = String.raw`(?<![\w-])[A-Za-z0-9²³°]+(?:\s*[=+\-×÷*/^]\s*[A-Za-z0-9²³°().]+)+(?![\w-])`;
const FUNCTION_CALL = String.raw`\b[A-Za-z]\([^()]*\d[^()]*\)`;
// Standalone degree/superscript tokens: "50°", "cm²".
const DEGREE = String.raw`(?:\d+(?:\.\d+)?°|[A-Za-z]+\d*[²³])`;
const PATTERN = new RegExp(`${EXPRESSION}|${FUNCTION_CALL}|${DEGREE}`, 'g');

/** A match only counts as math when it has `=` or a real operator (not just a hyphen). */
const QUALIFIES = /[=+×÷*/^°]|²|³/;

/** Leading verbs that carry no meaning of their own — "Solve", "What is" —
 *  so a prompt like "Solve 2x + 4 = 10." can still promote to a display box. */
const LEAD_IN = /^(?:solve|find|calculate|compute|evaluate|simplify|determine|what is|what's|is|are|if)\b[\s:]*$/i;

/** Prose that is only decoration ("Solve ", ".", "?") never blocks promotion. */
const isDecorative = (prose: string) =>
    prose === '' || LEAD_IN.test(prose) || /^[\s.,;:!?'"()…]+$/u.test(prose);

interface Piece {
    text: string;
    kind: 'prose' | 'equation' | 'expression';
}

function splitMath(text: string): Piece[] {
    const pieces: Piece[] = [];
    let last = 0;

    PATTERN.lastIndex = 0;
    let match = PATTERN.exec(text);

    while (match !== null) {
        // Drop trailing sentence punctuation: "10." should chip as "10".
        const stripped = match[0].replace(/\.+$/, '');
        const start = match.index;
        const end = start + stripped.length;

        if (stripped.length > 0 && QUALIFIES.test(stripped)) {
            if (start > last) pieces.push({ text: text.slice(last, start), kind: 'prose' });
            pieces.push({
                text: stripped,
                kind: stripped.includes('=') ? 'equation' : 'expression',
            });
            last = end;
            PATTERN.lastIndex = end;
        } else {
            // Hyphen-only match: skip past this position and keep scanning.
            PATTERN.lastIndex = start + 1;
        }

        match = PATTERN.exec(text);
    }

    if (last < text.length) pieces.push({ text: text.slice(last), kind: 'prose' });

    return pieces;
}

export default function MathText({
    text,
    display = 'auto',
    className,
}: {
    text: string | null | undefined;
    /**
     * `auto` promotes a string that is *entirely* one formula (e.g. a game
     * round prompt) to a display box; `inline`/`block` force the treatment.
     */
    display?: 'auto' | 'inline' | 'block';
    className?: string;
}) {
    if (!text) return null;

    const pieces = splitMath(text);

    const mathChars = pieces
        .filter((piece) => piece.kind !== 'prose')
        .reduce((total, piece) => total + piece.text.replace(/\s/g, '').length, 0);
    const totalChars = text.replace(/\s/g, '').length;

    // Whole-string formula, or a one-word instruction wrapped around one:
    // both deserve the display treatment in a game/question hero spot.
    const wholeIsFormula =
        (pieces.length === 1 && pieces[0].kind !== 'prose' && pieces[0].text === text.trim()) ||
        (pieces.filter((piece) => piece.kind === 'prose').every((piece) =>
            isDecorative(piece.text.trim()),
        ) &&
            pieces.some((piece) => piece.kind === 'equation') &&
            totalChars > 0 &&
            mathChars / totalChars >= 0.5);

    const asDisplay =
        display === 'block' || (display === 'auto' && wholeIsFormula);

    if (asDisplay) {
        return (
            <span
                className={cn(
                    'block rounded-2xl border border-primary/30 bg-primary-light/60 px-4 py-3.5 font-math font-bold tracking-tight text-primary-dark',
                    'text-[1.15em]',
                    className,
                )}
            >
                {pieces.map((piece, index) => (
                    <Fragment key={index}>{piece.text}</Fragment>
                ))}
            </span>
        );
    }

    return (
        <span className={className}>
            {pieces.map((piece, index) => {
                if (piece.kind === 'prose') {
                    return <Fragment key={index}>{piece.text}</Fragment>;
                }

                return (
                    <span
                        key={index}
                        className={cn(
                            'mx-0.5 inline-block rounded-lg border px-1.5 py-0.5 font-math font-semibold tracking-tight',
                            'align-baseline text-[1.08em]',
                            piece.kind === 'equation'
                                ? 'border-primary/30 bg-primary-light/70 text-primary-dark'
                                : 'border-line bg-canvas text-ink',
                        )}
                    >
                        {piece.text}
                    </span>
                );
            })}
        </span>
    );
}
