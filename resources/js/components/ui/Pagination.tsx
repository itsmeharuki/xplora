import Button from './Button';

interface PaginationProps {
    current: number;
    last: number;
    total: number;
    noun: string;
    onPage: (page: number) => void;
}

/**
 * Shared footer for server-paginated lists: shows where you are in the list
 * and lets you move page by page while keeping the current search/filters.
 */
export default function Pagination({ current, last, total, noun, onPage }: PaginationProps) {
    return (
        <nav aria-label="Pagination" className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
            <span className="text-muted">
                {total} {noun} · Page {current} of {last}
            </span>
            {last > 1 && (
                <div className="flex gap-2">
                    <Button
                        variant="secondary"
                        className="min-h-10 px-4 py-2"
                        disabled={current <= 1}
                        onClick={() => onPage(current - 1)}
                    >
                        Previous
                    </Button>
                    <Button
                        variant="secondary"
                        className="min-h-10 px-4 py-2"
                        disabled={current >= last}
                        onClick={() => onPage(current + 1)}
                    >
                        Next
                    </Button>
                </div>
            )}
        </nav>
    );
}
