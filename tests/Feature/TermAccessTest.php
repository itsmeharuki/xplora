<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;

class TermAccessTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_terms_are_locked_and_cannot_be_opened_or_submitted_by_students(): void
    {
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makeEvaluation($topic);
        $this->makeActivity($topic);
        $assessment = $this->makeAssessment($term, []);
        $student = User::factory()->create(['section' => 'Unassigned']);

        $this->actingAs($student);
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('terms.0.locked', true)->where('continue', null)->has('assessments', 0));
        $this->get('/learn')->assertOk()->assertInertia(fn (Assert $page) => $page->where('terms.0.locked', true));
        $base = "/learn/{$term->slug}/{$topic->slug}";
        $this->get("/learn/{$term->slug}")->assertForbidden();
        $this->get($base)->assertForbidden();
        $this->post($base.'/start')->assertForbidden();
        $this->post($base.'/lesson-viewed')->assertForbidden();
        $this->put($base.'/note', ['drawing' => null])->assertForbidden();
        $this->get($base.'/evaluation')->assertForbidden();
        $this->post($base.'/evaluation', ['answers' => []])->assertForbidden();
        $this->postJson($base.'/activity', ['answers' => []])->assertForbidden();
        $this->get("/assessments/{$assessment->id}")->assertForbidden();
        $this->post("/assessments/{$assessment->id}", ['answers' => []])->assertForbidden();
        $this->assertDatabaseCount('topic_progress', 0);
        $this->assertDatabaseCount('evaluation_attempts', 0);
        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_teacher_unlocks_one_term_for_one_section_and_can_lock_it_again(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'A']);
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $student = User::factory()->create(['section' => $section->name]);
        $otherStudent = User::factory()->create(['section' => 'B']);
        $term = $this->makeTerm();
        $next = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $this->makePublishedLesson($topic);
        $url = "/teacher/sections/{$section->id}/terms/{$term->id}";

        $this->actingAs($teacher)->patch($url, ['unlocked' => true])->assertRedirect();
        $this->assertDatabaseHas('section_term', ['section_id' => $section->id, 'term_id' => $term->id]);
        $this->actingAs($student)->get("/learn/{$term->slug}/{$topic->slug}")->assertOk();
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('terms.0.locked', false)->where('terms.1.locked', true)
            ->where('continue.topic.slug', $topic->slug));
        $this->get("/learn/{$next->slug}")->assertForbidden();
        $this->actingAs($otherStudent)->get("/learn/{$term->slug}")->assertForbidden();
        $this->actingAs($teacher)->patch($url, ['unlocked' => false])->assertRedirect();
        $this->assertDatabaseMissing('section_term', ['section_id' => $section->id, 'term_id' => $term->id]);
        $this->actingAs($student)->get("/learn/{$term->slug}")->assertForbidden();
    }

    public function test_only_assigned_teachers_can_change_term_access_and_valid_input_is_required(): void
    {
        $section = Section::create(['grade_level' => 'Grade 10', 'name' => 'A']);
        $term = $this->makeTerm();
        $url = "/teacher/sections/{$section->id}/terms/{$term->id}";
        $this->patch($url, ['unlocked' => true])->assertRedirect('/login');
        foreach (Role::cases() as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->patch($url, ['unlocked' => true])->assertForbidden();
        }
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $teacher->sections()->attach($section);
        $this->actingAs($teacher)->patch($url, [])->assertSessionHasErrors('unlocked');
        $this->patch($url, ['unlocked' => 'invalid'])->assertSessionHasErrors('unlocked');
        $draft = $this->makeTerm(['status' => 'draft']);
        $this->patch("/teacher/sections/{$section->id}/terms/{$draft->id}", ['unlocked' => true])->assertNotFound();
        $this->assertDatabaseCount('section_term', 0);
    }

    public function test_teacher_sections_are_paginated_and_filter_students_and_submissions(): void
    {
        $teacher = User::factory()->create(['role' => Role::Teacher]);
        $sections = collect(range(1, 7))->map(fn (int $index) => Section::create(['grade_level' => 'Grade 10', 'name' => 'Section '.$index]));
        $teacher->sections()->attach($sections->pluck('id'));
        $student = User::factory()->create(['section' => $sections[0]->name]);
        User::factory()->count(11)->create(['section' => $sections[1]->name]);
        $term = $this->makeTerm();
        $topic = $this->makeTopic($term);
        $evaluation = $this->makeEvaluation($topic);
        $student->evaluationAttempts()->create(['evaluation_id' => $evaluation->id, 'topic_id' => $topic->id, 'score' => 0, 'total_points' => 1, 'percentage' => 0, 'passed' => false, 'submitted_at' => now()]);

        $this->actingAs($teacher)->get('/teacher?sections_page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('sections', 1)->where('sections_pagination.total', 7)->where('summary.sections', 7));
        $this->get('/teacher?section='.$sections[1]->id.'&page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('students', 1)->where('students.0.section', $sections[1]->name)->where('pagination.total', 11)
            ->has('pending', 0)->where('summary.students', 12)->where('summary.to_check', 1));
        $this->get('/teacher?section='.$sections[0]->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('students', 1)->has('pending', 1));
        $outside = Section::create(['grade_level' => 'Grade 10', 'name' => 'Outside']);
        $this->get('/teacher?section='.$outside->id)->assertForbidden();
    }

    public function test_term_locks_do_not_block_teacher_or_administrator_content_views(): void
    {
        $term = $this->makeTerm();
        foreach ([Role::Teacher, Role::ContentAdmin, Role::SystemAdmin] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get("/learn/{$term->slug}")->assertOk();
        }

    }
}
