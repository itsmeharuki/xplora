<?php

namespace Database\Seeders;

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Enums\Role;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the demo curriculum: 3 configurable terms, topics, lessons,
     * questions, evaluations, one mini-game and a term assessment.
     *
     * Curriculum content below is placeholder material for development
     * and must be reviewed by the project teacher/adviser before use.
     */
    public function run(): void
    {
        // Class sections have to exist before anyone can register or be
        // assigned to one, so they are created first.
        $sections = collect([
            ['grade_level' => 'Grade 10', 'name' => 'Amarillo'],
            ['grade_level' => 'Grade 10', 'name' => 'Mabini'],
            ['grade_level' => 'Grade 11', 'name' => 'Rizal'],
        ])->map(fn (array $section) => Section::firstOrCreate(['name' => $section['name']], $section));

        $admin = User::firstOrCreate(
            ['username' => 'admin'],
            [
                'email' => 'admin@xplora.test',
                'password' => Hash::make('password'),
                'role' => Role::SystemAdmin,
                'display_name' => 'System Admin',
            ],
        );

        User::firstOrCreate(
            ['username' => 'content'],
            [
                'email' => 'content@xplora.test',
                'password' => Hash::make('password'),
                'role' => Role::ContentAdmin,
                'display_name' => 'Content Admin',
            ],
        );

        $student = User::firstOrCreate(
            ['username' => 'student'],
            [
                'email' => 'student@xplora.test',
                'password' => Hash::make('password'),
                'role' => Role::Student,
                'display_name' => 'Demo Student',
                'grade_level' => 'Grade 10',
            ],
        );

        // Make sure existing installs pick up the recovery emails too.
        User::where('username', 'admin')->update(['email' => 'admin@xplora.test']);
        User::where('username', 'content')->update(['email' => 'content@xplora.test']);
        User::where('username', 'student')->update(['email' => 'student@xplora.test']);

        // Existing demo students pick up a class section so teacher scoping
        // has something to work with on an already-seeded install.
        User::where('username', 'student')
            ->whereNull('section')
            ->update(['section' => 'Amarillo', 'id_number' => '2026-0001']);

        // A demo teacher holding two of the three sections.
        $teacher = User::firstOrCreate(
            ['username' => 'teacher'],
            [
                'email' => 'teacher@xplora.test',
                'password' => Hash::make('password'),
                'role' => Role::Teacher,
                'display_name' => 'Demo Teacher',
            ],
        );

        $teacher->sections()->sync(
            $sections->filter(fn (Section $section) => $section->name !== 'Rizal')->pluck('id')->all()
        );

        if (! $student->wasRecentlyCreated) {
            // Existing demo student: content seeding below is idempotent.
        }

        $curriculum = $this->curriculum();

        foreach ($curriculum as $termIndex => $termData) {
            $term = Term::firstOrCreate(
                ['slug' => Str::slug($termData['name'])],
                [
                    'name' => $termData['name'],
                    'description' => $termData['description'],
                    'order' => $termIndex + 1,
                    'status' => ContentStatus::Published->value,
                ],
            );

            foreach ($termData['topics'] as $topicIndex => $topicData) {
                $topic = $term->topics()->firstOrCreate(
                    ['slug' => Str::slug($topicData['title'])],
                    [
                        'title' => $topicData['title'],
                        'short_description' => $topicData['summary'],
                        'learning_objective' => $topicData['objective'],
                        'estimated_minutes' => $topicData['minutes'],
                        'order' => $topicIndex + 1,
                        'status' => ContentStatus::Published->value,
                    ],
                );

                $lesson = $topic->lessons()->firstOrCreate(
                    ['title' => $topicData['title']],
                    [
                        'introduction' => $topicData['summary'],
                        'status' => ContentStatus::Published->value,
                        'order' => 0,
                    ],
                );

                if ($lesson->sections()->count() === 0) {
                    foreach ($topicData['sections'] as $sectionIndex => $section) {
                        $lesson->sections()->create([
                            'title' => $section['title'],
                            'body' => $section['body'],
                            'order' => $sectionIndex,
                        ]);
                    }
                }

                $evaluation = $topic->evaluations()->firstOrCreate(
                    ['title' => $topicData['title'].' evaluation'],
                    [
                        'instructions' => 'Answer all questions. You can retry anytime.',
                        'passing_score' => 60,
                        'status' => ContentStatus::Published->value,
                    ],
                );

                foreach ($topicData['questions'] as $questionIndex => $questionData) {
                    $question = $topic->questions()->firstOrCreate(
                        ['prompt' => $questionData['prompt']],
                        [
                            'type' => $questionData['type'],
                            'explanation' => $questionData['explanation'] ?? null,
                            'points' => 1,
                            'correct_answer' => $questionData['correct_answer'] ?? null,
                            'status' => ContentStatus::Published->value,
                        ],
                    );

                    if ($question->choices()->count() === 0 && isset($questionData['choices'])) {
                        foreach ($questionData['choices'] as $choiceIndex => $choice) {
                            $question->choices()->create([
                                'label' => $choice['label'],
                                'value' => $choice['value'],
                                'is_correct' => $choice['correct'] ?? false,
                                'order' => $choiceIndex,
                            ]);
                        }
                    }

                    $evaluation->evaluationQuestions()->firstOrCreate(
                        ['question_id' => $question->id],
                        [
                            'order' => $questionIndex,
                            'points' => $question->points,
                        ],
                    );
                }

                if (isset($topicData['activity'])) {
                    $topic->activities()->firstOrCreate(
                        ['title' => $topicData['activity']['title']],
                        [
                            'type' => 'number_match',
                            'instructions' => $topicData['activity']['instructions'],
                            'configuration' => $topicData['activity']['configuration'],
                            'points' => 5,
                            'order' => 0,
                            'status' => ContentStatus::Published->value,
                        ],
                    );
                }
            }

            $assessment = $term->assessments()->firstOrCreate(
                ['title' => $termData['name'].' assessment'],
                [
                    'instructions' => 'Cumulative check across every topic in this term.',
                    'passing_score' => 60,
                    'status' => ContentStatus::Published->value,
                ],
            );

            if ($assessment->questions()->count() === 0) {
                $order = 0;

                foreach ($term->topics()->with('questions')->get() as $topic) {
                    foreach ($topic->questions->take(3) as $question) {
                        if (! $question->status->isPublished()) {
                            continue;
                        }

                        $assessment->questions()->attach($question->id, [
                            'topic_id' => $topic->id,
                            'order' => $order++,
                            'points' => $question->points,
                        ]);
                    }
                }
            }
        }

        // Give the demo student a little history on first run.
        if (! $student->topicProgress()->exists()) {
            $firstTerm = Term::orderBy('order')->first();
            $firstTopic = $firstTerm?->topics()->orderBy('order')->first();

            if ($firstTopic !== null) {
                $firstTopic->progress()->create([
                    'user_id' => $student->id,
                    'started_at' => now()->subDays(2),
                    'lesson_viewed_at' => now()->subDays(2),
                    'last_activity_at' => now()->subDay(),
                ]);
            }
        }
    }

    /**
     * Placeholder Grade 10 content — replace with adviser-approved material.
     *
     * @return array<int, array<string, mixed>>
     */
    private function curriculum(): array
    {
        return [
            [
                'name' => 'Term 1',
                'description' => 'Algebra foundations: expressions, equations and functions.',
                'topics' => [
                    [
                        'title' => 'Linear Equations',
                        'summary' => 'Solve equations where the variable has power one.',
                        'objective' => 'Solve linear equations and verify solutions.',
                        'minutes' => 12,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => "A linear equation has a variable with power 1.\n\nExample: 2x + 4 = 10",
                            ],
                            [
                                'title' => 'Worked example',
                                'body' => "2x + 4 = 10\n2x = 6\nx = 3",
                            ],
                            [
                                'title' => 'Try it yourself',
                                'body' => 'Solve 5x - 3 = 12. Check by substituting your answer back.',
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'Solve 2x + 4 = 10.',
                                'type' => QuestionType::Numeric->value,
                                'correct_answer' => '3',
                                'explanation' => 'Subtract 4 from both sides, then divide by 2: 2x = 6, so x = 3.',
                            ],
                            [
                                'prompt' => 'Which value solves x - 5 = 9?',
                                'type' => QuestionType::MultipleChoice->value,
                                'choices' => [
                                    ['label' => 'x = 4', 'value' => '4', 'correct' => false],
                                    ['label' => 'x = 14', 'value' => '14', 'correct' => true],
                                    ['label' => 'x = -14', 'value' => '-14', 'correct' => false],
                                    ['label' => 'x = 6', 'value' => '6', 'correct' => false],
                                ],
                                'explanation' => 'Add 5 to both sides: x = 14.',
                            ],
                            [
                                'prompt' => '3x = 21, so x = 7.',
                                'type' => QuestionType::TrueFalse->value,
                                'correct_answer' => 'true',
                                'explanation' => '21 ÷ 3 = 7.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Quadratic Equations',
                        'summary' => 'Understand quadratic equations and solve common forms.',
                        'objective' => 'Solve quadratics by factoring and by the square root method.',
                        'minutes' => 15,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => "A quadratic equation has a variable with power 2.\n\nStandard form: ax² + bx + c = 0",
                            ],
                            [
                                'title' => 'Worked example',
                                'body' => "x² + 5x + 6 = 0\n(x + 2)(x + 3) = 0\nx = -2 or x = -3",
                            ],
                            [
                                'title' => 'Try it yourself',
                                'body' => 'Factor x² - 7x + 12 = 0.',
                            ],
                        ],
                        'activity' => [
                            'title' => 'Number Match',
                            'instructions' => 'Pick the value that solves each equation. Get 60% or more to finish this activity.',
                            'configuration' => [
                                'passing_percentage' => 60,
                                'rounds' => [
                                    ['prompt' => 'x + 5 = 9', 'answer' => 4, 'options' => [3, 4, 5, 6]],
                                    ['prompt' => '2x = 10', 'answer' => 5, 'options' => [4, 5, 6, 7]],
                                    ['prompt' => 'x² = 16', 'answer' => 4, 'options' => [2, 3, 4, 8]],
                                    ['prompt' => '3x - 2 = 10', 'answer' => 4, 'options' => [2, 3, 4, 6]],
                                    ['prompt' => 'x/3 = 7', 'answer' => 21, 'options' => [14, 18, 21, 24]],
                                ],
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'Solve x² + 5x + 6 = 0.',
                                'type' => QuestionType::MultipleChoice->value,
                                'choices' => [
                                    ['label' => 'x = -2 and x = -3', 'value' => '-2,-3', 'correct' => true],
                                    ['label' => 'x = 2 and x = 3', 'value' => '2,3', 'correct' => false],
                                    ['label' => 'x = -2 and x = 3', 'value' => '-2,3', 'correct' => false],
                                    ['label' => 'x = 1 and x = 6', 'value' => '1,6', 'correct' => false],
                                ],
                                'explanation' => 'Factor to (x + 2)(x + 3) = 0.',
                            ],
                            [
                                'prompt' => 'The graph of y = x² is a ___.',
                                'type' => QuestionType::MultipleChoice->value,
                                'choices' => [
                                    ['label' => 'Line', 'value' => 'line', 'correct' => false],
                                    ['label' => 'Parabola', 'value' => 'parabola', 'correct' => true],
                                    ['label' => 'Circle', 'value' => 'circle', 'correct' => false],
                                    ['label' => 'Hyperbola', 'value' => 'hyperbola', 'correct' => false],
                                ],
                                'explanation' => 'A squared variable produces a parabola.',
                            ],
                            [
                                'prompt' => 'x² = 49, so x = 7.',
                                'type' => QuestionType::TrueFalse->value,
                                'correct_answer' => 'false',
                                'explanation' => 'x can be 7 or -7.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Functions',
                        'summary' => 'Read, evaluate and interpret simple functions.',
                        'objective' => 'Evaluate functions and identify domain, range and graphs.',
                        'minutes' => 12,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => "A function maps each input to exactly one output.\n\nNotation: f(x) = 2x + 1",
                            ],
                            [
                                'title' => 'Worked example',
                                'body' => "f(x) = 2x + 1\nf(3) = 2(3) + 1 = 7",
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'If f(x) = 2x + 1, what is f(3)?',
                                'type' => QuestionType::Numeric->value,
                                'correct_answer' => '7',
                                'explanation' => 'f(3) = 2(3) + 1 = 7.',
                            ],
                            [
                                'prompt' => 'A function can give two different outputs for one input.',
                                'type' => QuestionType::TrueFalse->value,
                                'correct_answer' => 'false',
                                'explanation' => 'Each input maps to exactly one output.',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Term 2',
                'description' => 'Geometry: triangles, polygons and solid figures.',
                'topics' => [
                    [
                        'title' => 'Triangle Properties',
                        'summary' => 'Classify triangles and use angle sums.',
                        'objective' => 'Find missing angles and classify triangles correctly.',
                        'minutes' => 10,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => 'The interior angles of a triangle always add up to 180°.',
                            ],
                            [
                                'title' => 'Worked example',
                                'body' => "50° + 60° + ? = 180°\n? = 70°",
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'Two angles of a triangle are 50° and 60°. What is the third angle?',
                                'type' => QuestionType::Numeric->value,
                                'correct_answer' => '70',
                                'explanation' => '180° - 50° - 60° = 70°.',
                            ],
                            [
                                'prompt' => 'A triangle with all sides equal is called ___.',
                                'type' => QuestionType::MultipleChoice->value,
                                'choices' => [
                                    ['label' => 'Scalene', 'value' => 'scalene', 'correct' => false],
                                    ['label' => 'Isosceles', 'value' => 'isosceles', 'correct' => false],
                                    ['label' => 'Equilateral', 'value' => 'equilateral', 'correct' => true],
                                    ['label' => 'Right', 'value' => 'right', 'correct' => false],
                                ],
                                'explanation' => 'All three sides (and angles) are equal.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Area and Perimeter',
                        'summary' => 'Compute area and perimeter of common shapes.',
                        'objective' => 'Find area and perimeter of rectangles, triangles and circles.',
                        'minutes' => 12,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => "Rectangle area = length × width\nCircle area = πr²",
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'A rectangle is 8 cm by 5 cm. What is its area in cm²?',
                                'type' => QuestionType::Numeric->value,
                                'correct_answer' => '40',
                                'explanation' => 'Area = 8 × 5 = 40 cm².',
                            ],
                            [
                                'prompt' => 'The distance around a shape is its ___.',
                                'type' => QuestionType::MultipleChoice->value,
                                'choices' => [
                                    ['label' => 'Area', 'value' => 'area', 'correct' => false],
                                    ['label' => 'Perimeter', 'value' => 'perimeter', 'correct' => true],
                                    ['label' => 'Volume', 'value' => 'volume', 'correct' => false],
                                    ['label' => 'Radius', 'value' => 'radius', 'correct' => false],
                                ],
                                'explanation' => 'Perimeter is the total distance around the shape.',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Term 3',
                'description' => 'Statistics and probability basics.',
                'topics' => [
                    [
                        'title' => 'Central Tendency',
                        'summary' => 'Mean, median and mode explained simply.',
                        'objective' => 'Compute and interpret mean, median and mode.',
                        'minutes' => 10,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => "Mean = sum ÷ count\nMedian = middle value\nMode = most frequent value",
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'Find the mean of 2, 4, 6, 8.',
                                'type' => QuestionType::Numeric->value,
                                'correct_answer' => '5',
                                'explanation' => '(2 + 4 + 6 + 8) ÷ 4 = 5.',
                            ],
                            [
                                'prompt' => 'The middle value of ordered data is the ___.',
                                'type' => QuestionType::MultipleChoice->value,
                                'choices' => [
                                    ['label' => 'Mean', 'value' => 'mean', 'correct' => false],
                                    ['label' => 'Median', 'value' => 'median', 'correct' => true],
                                    ['label' => 'Mode', 'value' => 'mode', 'correct' => false],
                                    ['label' => 'Range', 'value' => 'range', 'correct' => false],
                                ],
                                'explanation' => 'The median is the middle value once sorted.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Basic Probability',
                        'summary' => 'Chance of simple events happening.',
                        'objective' => 'Compute simple probabilities as fractions and percentages.',
                        'minutes' => 10,
                        'sections' => [
                            [
                                'title' => 'Concept',
                                'body' => "Probability = favorable outcomes ÷ total outcomes\n\nIt ranges from 0 to 1.",
                            ],
                        ],
                        'questions' => [
                            [
                                'prompt' => 'A bag has 3 red marbles and 1 blue marble. What is the probability of drawing red? (decimal)',
                                'type' => QuestionType::Numeric->value,
                                'correct_answer' => '0.75',
                                'explanation' => '3 red out of 4 total = 0.75.',
                            ],
                            [
                                'prompt' => 'An impossible event has probability 0.',
                                'type' => QuestionType::TrueFalse->value,
                                'correct_answer' => 'true',
                                'explanation' => 'Probability 0 means it cannot happen.',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
