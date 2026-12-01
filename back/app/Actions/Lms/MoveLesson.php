<?php

declare(strict_types=1);

namespace App\Actions\Lms;

use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MoveLesson
{
    public function handle(Lesson $lesson, int $moduleId, int $position): void
    {
        DB::transaction(function () use ($lesson, $moduleId, $position): void {
            // Единый порядок блокировок для встречных переносов между модулями.
            $modules = CourseModule::query()
                ->where('course_id', $lesson->module->course_id)
                ->orderBy('id')->lockForUpdate()->get();
            $target = $modules->firstWhere('id', $moduleId);

            if ($target === null) {
                throw ValidationException::withMessages([
                    'module_id' => 'Перемещать уроки можно только между модулями одного курса.',
                ]);
            }

            $lesson->refresh();
            $sourceId = $lesson->module_id;
            $lessons = Lesson::query()->whereIn('module_id', $modules->modelKeys())
                ->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $destination = $lessons->where('module_id', $moduleId)
                ->where('id', '!=', $lesson->id)->values();

            // Адрес урока строится по id. Служебный slug уникален внутри модуля.
            $slug = $lesson->slug;
            $suffix = 2;
            while ($destination->contains('slug', $slug)) {
                $ending = '-'.$suffix++;
                $slug = mb_substr($lesson->slug, 0, 255 - strlen($ending)).$ending;
            }

            $lesson->update(['module_id' => $moduleId, 'slug' => $slug]);
            $destination->splice(min($position, $destination->count()), 0, [$lesson]);

            foreach ($destination as $index => $item) {
                $item->update(['position' => $index]);
            }

            if ($sourceId !== $moduleId) {
                foreach ($lessons->where('module_id', $sourceId)->where('id', '!=', $lesson->id)->values() as $index => $item) {
                    $item->update(['position' => $index]);
                }
            }
        });
    }
}
