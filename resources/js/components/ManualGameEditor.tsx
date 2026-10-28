import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import Button from '@/components/ui/Button';
import { Input, Textarea } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';

export interface ManualGames {
    flashcards: { term: string; definition: string; hint?: string }[];
    matching_game: { item: string; match: string }[];
}
export default function ManualGameEditor({ topicId, title, games }: { topicId: number; title: string; games?: ManualGames }) {
    const form = useForm({ title: title.slice(0, 120),
        flashcards: games?.flashcards.length ? games.flashcards.map(({ term, definition, hint }) => ({ term, definition, hint: hint ?? '' })) : [{ term: '', definition: '', hint: '' }],
        matching_game: games?.matching_game.length ? games.matching_game.map(({ item, match }) => ({ item, match })) : [{ item: '', match: '' }],
    });
    const [active, setActive] = useState<'flashcards' | 'matching_game'>('flashcards');
    const [page, setPage] = useState(1);
    const items = form.data[active];
    const current = Math.min(page, items.length);
    const index = current - 1;
    const errors = form.errors as Record<string, string>;
    const add = () => {
        if (active === 'flashcards') form.setData('flashcards', [...form.data.flashcards, { term: '', definition: '', hint: '' }]);
        else form.setData('matching_game', [...form.data.matching_game, { item: '', match: '' }]);
        setPage(items.length + 1);
    };
    const remove = () => {
        if (!window.confirm('Remove this game item? Save the game to apply the change.')) return;
        if (active === 'flashcards') form.setData('flashcards', form.data.flashcards.filter((_, itemIndex) => itemIndex !== index));
        else form.setData('matching_game', form.data.matching_game.filter((_, itemIndex) => itemIndex !== index));
        setPage(Math.max(1, current - 1));
    };
    return <form className="mt-5 space-y-4 border-t border-line pt-5" noValidate aria-label="Manual minigame editor" onSubmit={(event) => {
        event.preventDefault();
        form.transform((data) => ({ ...data,
            flashcards: data.flashcards.filter((card) => card.term.trim() || card.definition.trim() || card.hint.trim()),
            matching_game: data.matching_game.filter((pair) => pair.item.trim() || pair.match.trim()),
        }));
        form.put(`/admin/topics/${topicId}/activity/manual`, { preserveScroll: true,
            onSuccess: () => form.setDefaults(),
            onError: (messages) => {
                const key = Object.keys(messages).find((field) => /^(flashcards|matching_game)\.\d+/.test(field));
                if (key) { const [game, itemIndex] = key.split('.'); setActive(game as typeof active); setPage(Number(itemIndex) + 1); }
            } });
    }}>
        <h3 className="font-semibold text-ink">Write your minigames</h3>
        <p className="text-sm text-muted">Save drafts while building either game set. Empty rows are skipped. Each set needs 10–20 complete items to publish. Matching answers must be unique.</p>
        <Input label="Game title" value={form.data.title} error={errors.title} maxLength={120} disabled={form.processing} onChange={(event) => form.setData('title', event.target.value)} />
        <div className="flex flex-wrap gap-2" role="group" aria-label="Choose game to edit">
            <Button variant={active === 'flashcards' ? 'primary' : 'secondary'} aria-pressed={active === 'flashcards'} onClick={() => { setActive('flashcards'); setPage(1); }}>Flashcards ({form.data.flashcards.length}/20)</Button>
            <Button variant={active === 'matching_game' ? 'primary' : 'secondary'} aria-pressed={active === 'matching_game'} onClick={() => { setActive('matching_game'); setPage(1); }}>Matching ({form.data.matching_game.length}/20)</Button>
        </div>
        {errors[active] && <p role="alert" className="text-sm text-red-600">{errors[active]}</p>}
        <fieldset disabled={form.processing} className="space-y-4 rounded-xl bg-canvas p-4"><legend className="px-1 text-sm font-semibold text-ink">{active === 'flashcards' ? 'Flashcard' : 'Matching pair'} {current} of {items.length}</legend>
            {active === 'flashcards' ? <>
                <Input label="Math prompt or term" placeholder="e.g. Area of a rectangle" value={form.data.flashcards[index].term} error={errors[`flashcards.${index}.term`]} maxLength={200} onChange={(event) => form.setData('flashcards', form.data.flashcards.map((card, itemIndex) => itemIndex === index ? { ...card, term: event.target.value } : card))} />
                <Textarea label="Answer or definition" placeholder="e.g. A = length × width" value={form.data.flashcards[index].definition} error={errors[`flashcards.${index}.definition`]} maxLength={1000} onChange={(event) => form.setData('flashcards', form.data.flashcards.map((card, itemIndex) => itemIndex === index ? { ...card, definition: event.target.value } : card))} />
                <Input label="Hint (optional)" value={form.data.flashcards[index].hint} error={errors[`flashcards.${index}.hint`]} maxLength={500} onChange={(event) => form.setData('flashcards', form.data.flashcards.map((card, itemIndex) => itemIndex === index ? { ...card, hint: event.target.value } : card))} />
            </> : <>
                <Textarea label="Math prompt" placeholder="e.g. 3x = 12" value={form.data.matching_game[index].item} error={errors[`matching_game.${index}.item`]} maxLength={300} onChange={(event) => form.setData('matching_game', form.data.matching_game.map((pair, itemIndex) => itemIndex === index ? { ...pair, item: event.target.value } : pair))} />
                <Input label="Matching answer" placeholder="e.g. x = 4" value={form.data.matching_game[index].match} error={errors[`matching_game.${index}.match`]} maxLength={1000} onChange={(event) => form.setData('matching_game', form.data.matching_game.map((pair, itemIndex) => itemIndex === index ? { ...pair, match: event.target.value } : pair))} />
            </>}
        </fieldset>
        <Pagination current={current} last={items.length} total={items.length} noun={active === 'flashcards' ? 'cards' : 'pairs'} onPage={setPage} />
        <div className="flex flex-wrap gap-2"><Button variant="secondary" disabled={form.processing || items.length >= 20} onClick={add}>Add {active === 'flashcards' ? 'flashcard' : 'pair'}</Button><Button variant="ghost" disabled={form.processing || items.length <= 1} onClick={remove}>Remove current item</Button></div>
        <Button type="submit" loading={form.processing}>Save both minigames</Button>
        {form.recentlySuccessful && <p role="status" className="text-sm font-semibold text-primary-dark">Minigames saved.</p>}
    </form>;
}
