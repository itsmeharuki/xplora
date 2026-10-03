<?php

namespace App\Actions;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grades a mini-game submission against the activity configuration
 * stored in the database. The browser never decides the score.
 */
class SubmitActivity
{
    public function __construct(private readonly RecordTopicProgress $progress) {}

    /**
     * @param  array<string, mixed>  $answers  keyed by round index
     * @return array{score: int, total: int, percentage: int, completed: bool, correct: array<int, bool>}
     */
    public function handle(User $user, Activity $activity, array $answers): array
    {
        $rounds = $activity->rounds();

        if ($rounds === []) {
            throw ValidationException::withMessages([
                'answers' => 'This activity has no rounds configured yet.',
            ]);
        }

        return DB::transaction(function () use ($user, $activity, $rounds, $answers) {
            $correctFlags = [];
            $score = 0;

            foreach ($rounds as $index => $round) {
                $submitted = $answers[(string) $index] ?? $answers[$index] ?? null;
                $isCorrect = is_numeric($submitted)
                    && is_numeric($round['answer'] ?? null)
                    && abs((float) $submitted - (float) $round['answer']) < 0.000001;

                $correctFlags[$index] = $isCorrect;

                if ($isCorrect) {
                    $score++;
                }
            }

            $total = count($rounds);
            $percentage = $total > 0 ? (int) round(($score / $total) * 100) : 0;
            $completed = $percentage >= $activity->passingPercentage();

            $topic = $activity->topic;

            if ($topic !== null) {
                $this->progress->markActivityCompleted($user, $topic, $percentage, $completed);
            }

            return [
                'score' => $score,
                'total' => $total,
                'percentage' => $percentage,
                'completed' => $completed,
                'correct' => $correctFlags,
            ];
        });
    }
}
