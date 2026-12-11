<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Every gateway webhook received; (provider, event_id) is unique so each
 * event is processed once (roadmap 6.6).
 *
 * @property int $id
 * @property string $provider
 * @property string $event_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property Carbon|null $processed_at
 */
#[Fillable(['provider', 'event_id', 'event', 'payload', 'processed_at'])]
class WebhookEvent extends Model
{
    protected function casts(): array
    {
        return ['payload' => 'array', 'processed_at' => 'datetime'];
    }
}
