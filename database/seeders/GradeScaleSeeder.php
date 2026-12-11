<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\GradeScale;
use App\Services\Academic\GradeScaleService;
use Illuminate\Database\Seeder;

/**
 * Default grade scale from config/erp.php (Appendix B). Runs in every
 * environment but only fills an empty table, so Admin edits are never undone.
 */
class GradeScaleSeeder extends Seeder
{
    public function run(GradeScaleService $grades): void
    {
        if (GradeScale::query()->exists()) {
            return;
        }

        foreach ($grades->defaultBands() as $band) {
            GradeScale::query()->create($band);
        }
    }
}
