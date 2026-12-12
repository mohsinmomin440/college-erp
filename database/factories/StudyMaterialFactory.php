<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StudyMaterial>
 */
class StudyMaterialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject_id' => Subject::factory(),
            'academic_year_id' => AcademicYear::factory()->current(),
            'title' => fake()->sentence(4),
            'description' => fake()->sentence(),
            'upload_id' => fn () => Upload::query()->create([
                'disk' => 'local',
                'path' => 'materials/'.Str::random(20).'.pdf',
                'original_name' => 'notes.pdf',
                'mime' => 'application/pdf',
                'size' => 1024,
            ])->id,
            'uploaded_by' => User::factory(),
        ];
    }
}
