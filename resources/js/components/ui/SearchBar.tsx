import { MagnifyingGlass } from '@phosphor-icons/react';
import { useId } from 'react';
import { cn } from '@/lib/utils';
import Button from './Button';

interface SearchBarProps {
    value: string;
    onChange: (value: string) => void;
    onSearch: (value: string) => void;
    placeholder?: string;
    label?: string;
    className?: string;
}

/**
 * Shared search box for list pages. Submits on Enter or the Search button
 * so filtering always goes through the server with the rest of the filters.
 */
export default function SearchBar({
    value,
    onChange,
    onSearch,
    placeholder = 'Search…',
    label,
    className,
}: SearchBarProps) {
    const inputId = useId();

    return (
        <form
            role="search"
            className={cn('flex flex-wrap items-center gap-2', className)}
            onSubmit={(event) => {
                event.preventDefault();
                onSearch(value.trim());
            }}
        >
            {label && <label htmlFor={inputId} className="w-full text-sm font-semibold text-ink">{label}</label>}
            <div className="relative min-w-0 flex-1">
                <MagnifyingGlass
                    aria-hidden="true"
                    size={16}
                    className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"
                />
                <input
                    id={inputId}
                    type="search"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    placeholder={placeholder}
                    aria-label={label ?? placeholder}
                    className="w-full rounded-2xl border border-primary-dark/20 bg-white/80 py-2.5 pl-9 pr-3 text-base text-ink placeholder:text-muted/70 transition hover:border-primary-dark/40 focus:border-primary-dark/60 focus:bg-white focus:outline-none focus:ring-4 focus:ring-primary/10 sm:text-sm"
                />
            </div>
            <Button type="submit" variant="secondary" className="min-h-10 px-5 py-2">
                Search
            </Button>
            {value !== '' && (
                <button
                    type="button"
                    onClick={() => {
                        onChange('');
                        onSearch('');
                    }}
                    className="min-h-11 px-2 text-sm font-semibold text-muted hover:text-primary-dark"
                >
                    Clear
                </button>
            )}
        </form>
    );
}
