<?php

declare(strict_types=1);

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\Task;
use App\Models\TaskAttempt;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function seedAttemptFixture(bool $passed = true): array
{
    $student = User::factory()->student()->create();
    $otherStudent = User::factory()->student()->create();

    $course = Course::create([
        'title' => 'Python Mastery',
        'description' => 'Complete Python course',
        'status' => 'published',
        'is_public' => true,
    ]);

    $section = Section::create([
        'course_id' => $course->id,
        'title' => 'Basics',
        'order' => 1,
    ]);

    $lesson = Lesson::create([
        'section_id' => $section->id,
        'title' => 'Variables and Types',
        'order' => 3,
        'is_free' => false,
    ]);

    Enrollment::create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'status' => 'approved',
    ]);

    $task = Task::create([
        'lesson_id' => $lesson->id,
        'pass_percentage' => 70,
        'max_attempts' => 3,
        'cooldown_minutes' => 0,
        'questions' => [
            [
                'id' => 1,
                'type' => 'mcq',
                'question' => 'What is type(3.14)?',
                'options' => ['int', 'float', 'str', 'bool'],
                'correct_answer' => 1,
            ],
            [
                'id' => 2,
                'type' => 'mcq',
                'question' => 'What is the capital of France?',
                'options' => ['London', 'Paris', 'Berlin'],
                'correct_answer' => 'Paris',
            ],
        ],
    ]);

    $attempt = TaskAttempt::create([
        'user_id' => $student->id,
        'task_id' => $task->id,
        'answers' => $passed ? ['1' => 'float', '2' => 1] : ['1' => 'int', '2' => 1],
        'score' => $passed ? 100 : 50,
        'passed' => $passed,
        'attempted_at' => now(),
    ]);

    return compact('student', 'otherStudent', 'course', 'lesson', 'task', 'attempt');
}

it('includes attempt_id, lesson_id, course_id, and lesson_number on student dashboard exam_results', function () {
    $fx = seedAttemptFixture(true);
    Sanctum::actingAs($fx['student']);

    $res = $this->getJson('/api/dashboard/stats');

    $res->assertOk()
        ->assertJsonPath('exam_results.0.attempt_id', $fx['attempt']->id)
        ->assertJsonPath('exam_results.0.lesson_id', $fx['lesson']->id)
        ->assertJsonPath('exam_results.0.course_id', $fx['course']->id)
        ->assertJsonPath('exam_results.0.lesson_number', 3)
        ->assertJsonPath('exam_results.0.lesson', 'Variables and Types');
});

it('allows the owner to view a passed attempt with correct_answer revealed', function () {
    $fx = seedAttemptFixture(true);
    Sanctum::actingAs($fx['student']);

    $res = $this->getJson("/api/task-attempts/{$fx['attempt']->id}");

    $res->assertOk()
        ->assertJsonPath('id', $fx['attempt']->id)
        ->assertJsonPath('lesson_id', $fx['lesson']->id)
        ->assertJsonPath('course_id', $fx['course']->id)
        ->assertJsonPath('lesson_number', 3)
        ->assertJsonPath('score', 100)
        ->assertJsonPath('passed', true)
        ->assertJsonPath('questions.0.is_correct', true)
        ->assertJsonPath('questions.0.correct_answer', 1)
        ->assertJsonPath('questions.1.is_correct', true)
        ->assertJsonPath('questions.1.correct_answer', 'Paris');
});

it('omits correct_answer on a failed attempt while still reporting is_correct per question', function () {
    $fx = seedAttemptFixture(false);
    Sanctum::actingAs($fx['student']);

    $res = $this->getJson("/api/task-attempts/{$fx['attempt']->id}");

    $res->assertOk()
        ->assertJsonPath('passed', false)
        ->assertJsonPath('score', 50)
        ->assertJsonPath('questions.0.is_correct', false)
        ->assertJsonPath('questions.1.is_correct', true);

    expect($res->json('questions.0'))->not->toHaveKey('correct_answer');
    expect($res->json('questions.1'))->not->toHaveKey('correct_answer');
});

it('forbids another student from viewing someone else attempt (403 IDOR)', function () {
    $fx = seedAttemptFixture(true);
    Sanctum::actingAs($fx['otherStudent']);

    $this->getJson("/api/task-attempts/{$fx['attempt']->id}")->assertForbidden();
});

it('rejects unauthenticated requests (401)', function () {
    $fx = seedAttemptFixture(true);

    $this->getJson("/api/task-attempts/{$fx['attempt']->id}")->assertUnauthorized();
});

it('returns 404 for a nonexistent attempt id', function () {
    $fx = seedAttemptFixture(true);
    Sanctum::actingAs($fx['student']);

    $this->getJson('/api/task-attempts/999999')->assertNotFound();
});
