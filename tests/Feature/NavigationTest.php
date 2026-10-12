<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    /** @return array<string, array{string, array<string, string>}> */
    public static function rolePages(): array
    {
        $admin = [
            '/admin' => 'Admin/Dashboard', '/admin/terms' => 'Admin/Terms',
            '/admin/topics' => 'Admin/Topics', '/admin/assessments' => 'Admin/Assessments',
            '/admin/students' => 'Admin/Students', '/profile' => 'Student/Profile',
        ];

        return [
            'system administrator' => ['system_admin', [...$admin, '/admin/users' => 'Admin/Users']],
            'content administrator' => ['content_admin', $admin],
            'teacher' => ['teacher', ['/teacher' => 'Teacher/Dashboard', '/profile' => 'Student/Profile']],
            'student' => ['student', [
                '/dashboard' => 'Student/Dashboard', '/learn' => 'Learning/Terms',
                '/progress' => 'Student/Progress', '/profile' => 'Student/Profile',
                '/about' => 'About', '/contact' => 'Contact',
            ]],
        ];
    }

    /** @param array<string, string> $pages */
    #[DataProvider('rolePages')]
    public function test_role_navigation_destinations_render_the_correct_pages(string $role, array $pages): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::from($role)]));
        $this->assertPagesRender($role, $pages);
        foreach (['/', '/login', '/register', '/forgot-password'] as $path) {
            $this->get($path)->assertRedirect('/dashboard');
        }
        if ($role !== 'student') {
            $this->get('/dashboard')->assertRedirect($role === 'teacher' ? '/teacher' : '/admin');
        }
    }

    public function test_public_navigation_and_authentication_pages_render(): void
    {
        $this->assertPagesRender('guest', [
            '/' => 'Welcome', '/about' => 'About', '/contact' => 'Contact',
            '/login' => 'Auth/Login', '/register' => 'Auth/Register',
            '/forgot-password' => 'Auth/ForgotPassword',
        ]);
    }

    public function test_curriculum_and_admin_detail_links_render_existing_records(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $evaluation = $this->makeEvaluation($topic);
        $question = $this->makeNumericQuestion($topic, '3');
        $this->attachQuestion($evaluation, $question);
        $assessment = $this->makeAssessment($term, [$question]);
        $student = $this->unlockTermsFor(User::factory()->create());
        $this->completeTermFor($student, $term);

        $this->actingAs($student);
        $this->assertPagesRender('student', [
            "/learn/{$term->slug}" => 'Learning/Topics',
            "/learn/{$term->slug}/{$topic->slug}" => 'Learning/Topic',
            "/learn/{$term->slug}/{$topic->slug}/evaluation" => 'Learning/Evaluation',
            "/assessments/{$assessment->id}" => 'Assessment/Take',
        ]);
        $this->post("/learn/{$term->slug}/{$topic->slug}/evaluation", [
            'answers' => [(string) $question->id => '3'],
        ])->assertRedirect();
        $attempt = $student->evaluationAttempts()->firstOrFail();
        $this->assertPagesRender('student', ["/results/evaluations/{$attempt->id}" => 'Assessment/Result']);

        $this->actingAs(User::factory()->systemAdmin()->create());
        $this->assertPagesRender('system_admin', [
            "/admin/topics/{$topic->id}/edit" => 'Admin/TopicEditor',
            "/admin/students/{$student->id}" => 'Admin/StudentProgress',
            "/results/evaluations/{$attempt->id}" => 'Assessment/Result',
            '/learn' => 'Learning/Terms',
            "/learn/{$term->slug}" => 'Learning/Topics',
            "/learn/{$term->slug}/{$topic->slug}" => 'Learning/Topic',
        ]);

        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach(Section::where('name', $student->section)->firstOrFail());
        $this->actingAs($teacher);
        $this->assertPagesRender('teacher', [
            '/teacher' => 'Teacher/Dashboard',
            "/admin/students/{$student->id}" => 'Admin/StudentProgress',
            "/results/evaluations/{$attempt->id}" => 'Assessment/Result',
            '/learn' => 'Learning/Terms',
            "/learn/{$term->slug}" => 'Learning/Topics',
            "/learn/{$term->slug}/{$topic->slug}" => 'Learning/Topic',
        ]);
    }

    /** @param array<string, string> $pages */
    private function assertPagesRender(string $role, array $pages): void
    {
        $fixtures = [];
        foreach ($pages as $path => $component) {
            $response = $this->get($path);
            $this->assertSame(200, $response->status(), "{$role} navigation failed: {$path}");
            $response->assertInertia(fn (Assert $page) => $page->component($component));
            $fixtures[$path] = $response->viewData('page');
        }

        $directory = getenv('NAVIGATION_FIXTURES_DIR');
        if (is_string($directory) && $directory !== '') {
            $path = $directory.'/'.$role.'.json';
            $existing = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
            file_put_contents($path, json_encode([...$existing, ...$fixtures], JSON_THROW_ON_ERROR));
        }
    }
}
