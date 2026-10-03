import { avatarIcon, avatarLabel, avatarTint } from '@/lib/avatars';
import { cn } from '@/lib/utils';

type Size = 'sm' | 'md' | 'lg' | 'xl';

const sizes: Record<Size, string> = {
    sm: 'h-8 w-8 text-sm',
    md: 'h-10 w-10 text-base',
    lg: 'h-12 w-12 text-xl',
    xl: 'h-20 w-20 text-4xl',
};

/**
 * Circular icon avatar. Falls back to the first letter of the name when no
 * avatar (or an unknown avatar key) is stored.
 */
export default function Avatar({
    avatar,
    name,
    size = 'md',
    className,
}: {
    avatar?: string | null;
    name?: string | null;
    size?: Size;
    className?: string;
}) {
    const Icon = avatarIcon(avatar);
    const label = avatarLabel(avatar);
    const initial = (name || '?').trim().charAt(0).toUpperCase() || '?';
    const ariaLabel = label ? `${label} avatar` : name ? `${name} avatar` : 'Avatar';

    return (
        <span
            role="img"
            aria-label={ariaLabel}
            className={cn(
                'inline-flex shrink-0 select-none items-center justify-center rounded-full',
                sizes[size],
                avatarTint(avatar, name),
                className,
            )}
        >
            {Icon ? <Icon aria-hidden="true" /> : <span aria-hidden="true">{initial}</span>}
        </span>
    );
}
