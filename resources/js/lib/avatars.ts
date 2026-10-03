import {
    Alien,
    Butterfly,
    Cat,
    Compass,
    Crown,
    Dog,
    Fire,
    GameController,
    Ghost,
    Heart,
    Leaf,
    Lightning,
    MagicWand,
    Moon,
    MusicNotes,
    Palette,
    Planet,
    Robot,
    Rocket,
    Sparkle,
    Star,
    Sun,
    Sword,
    Trophy,
} from '@phosphor-icons/react';
import type { IconProps } from '@phosphor-icons/react';
import type { ComponentType } from 'react';

export interface AvatarChoice {
    key: string;
    label: string;
    Icon: ComponentType<IconProps>;
}

/**
 * Icon avatars. Keys must stay in sync with config('xplora.avatars') — the
 * server only accepts values from that list.
 */
export const avatarChoices: AvatarChoice[] = [
    { key: 'rocket', label: 'Rocket', Icon: Rocket },
    { key: 'star', label: 'Star', Icon: Star },
    { key: 'lightning', label: 'Lightning', Icon: Lightning },
    { key: 'fire', label: 'Fire', Icon: Fire },
    { key: 'palette', label: 'Palette', Icon: Palette },
    { key: 'music-notes', label: 'Music', Icon: MusicNotes },
    { key: 'game-controller', label: 'Game', Icon: GameController },
    { key: 'crown', label: 'Crown', Icon: Crown },
    { key: 'robot', label: 'Robot', Icon: Robot },
    { key: 'alien', label: 'Alien', Icon: Alien },
    { key: 'cat', label: 'Cat', Icon: Cat },
    { key: 'dog', label: 'Dog', Icon: Dog },
    { key: 'butterfly', label: 'Butterfly', Icon: Butterfly },
    { key: 'ghost', label: 'Ghost', Icon: Ghost },
    { key: 'planet', label: 'Planet', Icon: Planet },
    { key: 'trophy', label: 'Trophy', Icon: Trophy },
    { key: 'sparkle', label: 'Sparkle', Icon: Sparkle },
    { key: 'compass', label: 'Compass', Icon: Compass },
    { key: 'leaf', label: 'Leaf', Icon: Leaf },
    { key: 'sun', label: 'Sun', Icon: Sun },
    { key: 'moon', label: 'Moon', Icon: Moon },
    { key: 'heart', label: 'Heart', Icon: Heart },
    { key: 'sword', label: 'Sword', Icon: Sword },
    { key: 'magic-wand', label: 'Magic wand', Icon: MagicWand },
];

const byKey = new Map(avatarChoices.map((choice) => [choice.key, choice]));

/** Tints stay inside the Xplora palette (green / yellow / neutrals). */
const tints = [
    'bg-primary-light text-primary-dark',
    'bg-accent/25 text-[#8a6d00]',
    'bg-primary-dark text-white',
    'bg-white text-ink ring-1 ring-inset ring-line',
];

export function avatarIcon(key: string | null | undefined): ComponentType<IconProps> | undefined {
    return key ? byKey.get(key)?.Icon : undefined;
}

export function avatarLabel(key: string | null | undefined): string | undefined {
    return key ? byKey.get(key)?.label : undefined;
}

export function avatarTint(key: string | null | undefined, name?: string | null): string {
    const index = key ? avatarChoices.findIndex((choice) => choice.key === key) : -1;

    if (index >= 0) return tints[index % tints.length];

    const seed = (name || 'X').trim().charCodeAt(0) || 0;

    return tints[seed % tints.length];
}
