<?php

declare(strict_types=1);

namespace Tests\Feature\Lms;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsSpaClient;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

final class MoveLessonTest extends TestCase
{
    use ActsAsSpaClient, MakesUsers, RefreshDatabase;

    public function test_reorders_in_both_directions_including_drafts_and_normalizes_positions(): void
    {
        $module = CourseModule::factory()->create();
        $first = Lesson::factory()->create(['module_id' => $module->id, 'position' => 3]);
        $draft = Lesson::factory()->draft()->create(['module_id' => $module->id, 'position' => 3]);
        $last = Lesson::factory()->create(['module_id' => $module->id, 'position' => 9]);
        $this->actingAs($this->author());

        $this->move($first, $module, 2);
        $this->assertOrder($module, [$draft->id, $last->id, $first->id]);
        $this->move($first, $module, 0);
        $this->assertOrder($module, [$first->id, $draft->id, $last->id]);
        $this->move($first, $module, 0);
        $this->assertOrder($module, [$first->id, $draft->id, $last->id]);
        $this->assertNull($draft->fresh()->published_at);
    }

    public function test_moves_between_modules_and_into_an_empty_module_without_changing_content(): void
    {
        $course = Course::factory()->create();
        $source = CourseModule::factory()->create(['course_id' => $course->id]);
        $target = CourseModule::factory()->create(['course_id' => $course->id]);
        $empty = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create(['module_id' => $source->id, 'position' => 0, 'slug' => 'intro', 'video_url' => 'https://example.com/video.mp4', 'duration_minutes' => 12]);
        $remaining = Lesson::factory()->create(['module_id' => $source->id, 'position' => 1]);
        $existing = Lesson::factory()->create(['module_id' => $target->id, 'slug' => 'intro']);
        $before = $lesson->only(['title', 'content', 'content_json', 'video_url', 'duration_minutes', 'published_at']);
        $this->actingAs($this->author());

        $this->move($lesson, $target, 0);
        $this->assertOrder($source, [$remaining->id]);
        $this->assertOrder($target, [$lesson->id, $existing->id]);
        $this->assertSame('intro-2', $lesson->fresh()->slug);
        $this->assertEquals($before, $lesson->fresh()->only(array_keys($before)));

        $this->move($lesson, $empty, 0);
        $this->assertOrder($empty, [$lesson->id]);
        $this->assertOrder($target, [$existing->id]);
    }

    public function test_rejects_other_courses_and_invalid_destinations_without_moving_anything(): void
    {
        $lesson = Lesson::factory()->create();
        $other = CourseModule::factory()->create();
        $this->actingAs($this->author());
        foreach ([['module_id' => $other->id, 'position' => 0], ['module_id' => 999999, 'position' => 0], ['module_id' => $lesson->module_id, 'position' => -1]] as $body) {
            $this->putJson(route('lms.lessons.move', $lesson), $body)->assertUnprocessable();
        }
        $this->assertSame($lesson->module_id, $lesson->fresh()->module_id);
        $this->assertSame(0, $other->allLessons()->count());
    }

    public function test_reader_cannot_move_lessons(): void
    {
        $lesson = Lesson::factory()->create();
        $this->actingAs($this->learner())->putJson(route('lms.lessons.move', $lesson), [
            'module_id' => $lesson->module_id, 'position' => 0,
        ])->assertForbidden();
    }

    private function move(Lesson $lesson, CourseModule $module, int $position): void
    {
        $this->putJson(route('lms.lessons.move', $lesson), ['module_id' => $module->id, 'position' => $position])->assertNoContent();
    }

    private function assertOrder(CourseModule $module, array $ids): void
    {
        $lessons = $module->allLessons()->get();
        $this->assertSame($ids, $lessons->modelKeys());
        $this->assertSame(range(0, count($ids) - 1), $lessons->pluck('position')->all());
    }
}
