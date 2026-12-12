<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AudienceType;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notice>
 */
class NoticeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(5),
            'body' => fake()->paragraph(3),
            'audience_type' => AudienceType::All,
            'audience_ids' => [],
            'attachment_upload_id' => null,
            'publish_at' => now()->subMinute(),
            'expires_at' => null,
            'is_pinned' => false,
            'created_by' => User::factory(),
            'notified_at' => null,
        ];
    }

    public function pinned(): static
    {
        return $this->state(fn (): array => ['is_pinned' => true]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => ['publish_at' => now()->addDay()]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'publish_at' => now()->subDays(5),
            'expires_at' => now()->subHour(),
        ]);
    }
}
