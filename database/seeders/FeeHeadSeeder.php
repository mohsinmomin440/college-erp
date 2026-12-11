<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\FeeHead;
use Illuminate\Database\Seeder;

/** The standard fee heads (roadmap 6.6). Safe to run again; safe in production. */
class FeeHeadSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Tuition' => false, 'Exam' => false, 'Library' => true, 'Lab' => true, 'Transport' => true] as $name => $refundable) {
            FeeHead::query()->firstOrCreate(['name' => $name], ['is_refundable' => $refundable, 'is_active' => true]);
        }
    }
}
