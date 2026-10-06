<?php

namespace App\Actions;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Topic;
use App\Services\Ai\AiClient;
use App\Services\Games\RuleBasedGameGenerator;

/**
 * Turns a topic's own content into a fresh set of mini-game rounds.
 *
 * The AI path asks an OpenAI-compatible model for structured rounds; if no
 * key is configured (or the model returns nothing usable) the deterministic
 * rule-based generator takes over. Either way the result is validated here
 * and stored on the topic's activity, so a topic always becomes playable.
 */
class GenerateTopicActivity
{
    public function __construct(
        private readonly AiClient $ai,
        private readonly RuleBasedGameGenerator $fallback,
    ) {}

    public function handle(Topic $topic, bool $force = false): ?Activity
    {
        $existing = $topic->activities()->orderBy('order')->first();

        // Never clobber a curated game unless the teacher asked to regenerate.
        if ($existing !== null && ! $force && $existing->rounds() !== []) {
            return $existing;
        }

        $limit = max(3, (int) config('xplora.ai.rounds'));
        $rounds = $this->generate($topic, $limit);

        if ($rounds === []) {
            return $existing;
        }

        $configuration = [
            'passing_percentage' => (int) config('xplora.activity.passing_percentage'),
            'rounds' => $rounds,
            'generator' => $this->generatorLabel,
            'generated_at' => now()->toIso8601String(),
        ];

        $payload = [
            'type' => ActivityType::Mixed->value,
            'title' => $topic->title.' challenge',
            'instructions' => 'Play through the questions generated from this topic. Reach the passing score to finish the activity.',
            'configuration' => $configuration,
            'points' => count($rounds),
            'order' => 0,
            'status' => 'published',
        ];

        if ($existing !== null) {
            $existing->update($payload);

            return $existing;
        }

        return $topic->activities()->create($payload);
    }

    private string $generatorLabel = 'rule_based';

    /**
     * @return array<int, array<string, mixed>>
     */
    private function generate(Topic $topic, int $limit): array
    {
        if ($this->ai->configured()) {
            $rounds = $this->fromAi($topic, $limit);

            if ($rounds !== []) {
                $this->generatorLabel = 'ai';

                return $rounds;
            }
        }

        $this->generatorLabel = 'rule_based';

        return $this->fallback->generate($topic, $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fromAi(Topic $topic, int $limit): array
    {
        $system = implode("\n", [
            'You are an experienced school math teacher building a quick practice game.',
            'Generate exactly '.$limit.' rounds that match the topic below.',
            'Return ONLY valid JSON in this shape:',
            '{"rounds":[{"type":"arithmetic","prompt":"7 + 8","options":[13,15,16,14],"answer":15,"explanation":"7 + 8 = 15"},',
            '{"type":"true_false","prompt":"A triangle has 4 sides.","options":["True","False"],"answer":"false","explanation":"Triangles have 3 sides."},',
            '{"type":"multiple_choice","prompt":"...","options":["A","B","C","D"],"answer":"B","explanation":"..."}]}',
            'Rules:',
            '- "type" is one of arithmetic, true_false, multiple_choice.',
            '- For arithmetic and multiple_choice provide 4 options; true_false always uses ["True","False"].',
            '- The correct answer MUST be included in options.',
            '- Keep everything solvable from the topic content and age-appropriate.',
        ]);

        $digest = $this->contentDigest($topic);

        $payload = $this->ai->json($system, $digest);

        return $this->normalize($payload['rounds'] ?? [], $limit);
    }

    private function contentDigest(Topic $topic): string
    {
        $topic->loadMissing(['lesson.sections', 'questions.choices']);

        $lines = [
            'Topic: '.$topic->title,
            'Objective: '.($topic->learning_objective ?? $topic->short_description ?? '—'),
        ];

        foreach ($topic->lesson?->sections ?? [] as $section) {
            $lines[] = 'Lesson — '.($section->title ?? 'Section').': '.mb_substr($section->body, 0, 600);
        }

        foreach ($topic->questions as $question) {
            $lines[] = 'Question: '.$question->prompt
                .($question->correct_answer ? ' (answer: '.$question->correct_answer.')' : '');
        }

        return implode("\n", $lines);
    }

    /**
     * Validate and coerce whatever the model produced.
     *
     * @return array<int, array<string, mixed>>
     */
    private function normalize(mixed $raw, int $limit): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $rounds = [];

        foreach ($raw as $round) {
            if (! is_array($round) || count($rounds) >= $limit) {
                continue;
            }

            $type = match ($round['type'] ?? null) {
                'arithmetic', 'numeric' => 'arithmetic',
                'true_false', 'truefalse' => 'true_false',
                'multiple_choice', 'choice' => 'multiple_choice',
                default => null,
            };

            $prompt = trim((string) ($round['prompt'] ?? ''));

            if ($type === null || $prompt === '') {
                continue;
            }

            $explanation = isset($round['explanation']) ? mb_substr((string) $round['explanation'], 0, 300) : null;

            if ($type === 'true_false') {
                $rounds[] = [
                    'type' => 'true_false',
                    'prompt' => $prompt,
                    'answer' => $this->truthy($round['answer'] ?? null),
                    'options' => ['True', 'False'],
                    'explanation' => $explanation,
                ];

                continue;
            }

            if ($type === 'arithmetic') {
                if (! is_numeric($round['answer'] ?? null)) {
                    continue;
                }

                $answer = $this->tidy((float) $round['answer']);
                $options = collect($round['options'] ?? [])
                    ->filter(fn ($value) => is_numeric($value))
                    ->map(fn ($value) => $this->tidy((float) $value))
                    ->unique()
                    ->values();

                if ($options->count() < 2) {
                    continue;
                }

                if (! $options->contains(fn ($value) => abs((float) $value - (float) $answer) < 0.000001)) {
                    $options->push($answer);
                }

                $rounds[] = [
                    'type' => 'arithmetic',
                    'prompt' => $prompt,
                    'answer' => $answer,
                    'options' => $options->shuffle()->values()->all(),
                    'explanation' => $explanation,
                ];

                continue;
            }

            $options = collect($round['options'] ?? [])
                ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->map(fn ($value) => trim($value))
                ->unique()
                ->take(6)
                ->values();

            if ($options->count() < 2) {
                continue;
            }

            $answer = trim((string) ($round['answer'] ?? ''));

            if (! $options->contains($answer)) {
                continue;
            }

            $rounds[] = [
                'type' => 'multiple_choice',
                'prompt' => $prompt,
                'answer' => $answer,
                'options' => $options->all(),
                'explanation' => $explanation,
            ];
        }

        return array_slice($rounds, 0, $limit);
    }

    private function truthy(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $normalized = mb_strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'yes', 't'], true) ? 'true' : 'false';
    }

    private function tidy(float $value): int|float
    {
        $rounded = round($value, 2);

        return fmod($rounded, 1.0) === 0.0 ? (int) $rounded : $rounded;
    }
}
