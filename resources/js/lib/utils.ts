/**
 * Tiny class name joiner — avoids adding a dependency for one helper.
 */
export function cn(...classes: Array<string | false | null | undefined>): string {
    return classes.filter(Boolean).join(' ');
}

export function formatDuration(seconds: number): string {
    const minutes = Math.floor(seconds / 60);
    const remaining = seconds % 60;

    return `${minutes}:${remaining.toString().padStart(2, '0')}`;
}

export function greetingForNow(): string {
    const hour = new Date().getHours();

    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';

    return 'Good evening';
}

export function formatDate(value?: string | null): string {
    if (!value) return '';

    return new Date(value).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

/**
 * Human-friendly "3 days ago" label. Falls back to the absolute date once
 * something is older than a month, so long histories stay scannable.
 */
export function relativeTime(value?: string | null): string {
    if (!value) return '';

    const then = new Date(value).getTime();

    if (Number.isNaN(then)) return '';

    const minutes = Math.round((Date.now() - then) / 60_000);

    if (minutes < 1) return 'Just now';
    if (minutes < 60) return `${minutes} min ago`;

    const hours = Math.round(minutes / 60);

    if (hours < 24) return `${hours} ${hours === 1 ? 'hour' : 'hours'} ago`;

    const days = Math.round(hours / 24);

    if (days === 1) return 'Yesterday';
    if (days < 7) return `${days} days ago`;

    const weeks = Math.round(days / 7);

    if (weeks < 5) return `${weeks} ${weeks === 1 ? 'week' : 'weeks'} ago`;

    return formatDate(value);
}

/**
 * "1 topic" / "3 topics" — avoids the awkward "1 topics" in labels.
 */
export function pluralize(count: number, singular: string, plural?: string): string {
    return `${count} ${count === 1 ? singular : (plural ?? `${singular}s`)}`;
}
