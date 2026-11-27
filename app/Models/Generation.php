<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property array $reference_images
 * @property string $status
 * @property int $estimated_user_nano
 * @property int $max_user_nano
 * @property int|null $rate_input_text_nano_per_m
 * @property int|null $rate_input_image_nano_per_m
 * @property int|null $rate_output_nano_per_m
 * @property int|null $rate_reasoning_nano_per_m
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property int|null $provider_cost_nano
 * @property int|null $user_cost_nano
 * @property string|null $image_url
 * @property Carbon|null $image_url_expires_at
 * @property string|null $image_path
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $submit_attempts
 * @property Carbon|null $provider_created_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Generation extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'pixelforge_id',
        'prompt',
        'size',
        'quality',
        'reference_images',
        'status',
        'estimated_user_nano',
        'max_user_nano',
        'rate_input_text_nano_per_m',
        'rate_input_image_nano_per_m',
        'rate_output_nano_per_m',
        'rate_reasoning_nano_per_m',
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
        'provider_cost_nano',
        'user_cost_nano',
        'image_url',
        'image_url_expires_at',
        'image_path',
        'error_code',
        'error_message',
        'submit_attempts',
        'provider_created_at',
        'started_at',
        'completed_at',
    ];

    protected $appends = [
        'estimated_user_formatted',
        'max_user_formatted',
        'user_cost_formatted',
        'display_image_url',
    ];

    /** What Pixelforge charged us is for operators only, never sent to the browser. */
    protected $hidden = [
        'provider_cost_nano',
    ];

    protected function casts(): array
    {
        return [
            'reference_images' => 'array',
            'estimated_user_nano' => 'integer',
            'max_user_nano' => 'integer',
            'rate_input_text_nano_per_m' => 'integer',
            'rate_input_image_nano_per_m' => 'integer',
            'rate_output_nano_per_m' => 'integer',
            'rate_reasoning_nano_per_m' => 'integer',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'provider_cost_nano' => 'integer',
            'user_cost_nano' => 'integer',
            'submit_attempts' => 'integer',
            'image_url_expires_at' => 'datetime',
            'provider_created_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function ratesArray(): array
    {
        return [
            'input_text_tokens' => (int) $this->rate_input_text_nano_per_m,
            'input_image_tokens' => (int) $this->rate_input_image_nano_per_m,
            'output_tokens' => (int) $this->rate_output_nano_per_m,
            'reasoning_tokens' => (int) $this->rate_reasoning_nano_per_m,
        ];
    }

    public function getEstimatedUserFormattedAttribute(): ?string
    {
        return $this->estimated_user_nano !== null
            ? Money::format((int) $this->estimated_user_nano)
            : null;
    }

    public function getMaxUserFormattedAttribute(): ?string
    {
        return $this->max_user_nano !== null
            ? Money::format((int) $this->max_user_nano)
            : null;
    }

    /**
     * The image to show: our stored copy when we have one, otherwise Pixelforge's
     * signed URL while it is still valid, otherwise null (expired, nothing stored).
     */
    public function getDisplayImageUrlAttribute(): ?string
    {
        if ($this->image_path !== null) {
            return Storage::disk('public')->url($this->image_path);
        }

        if ($this->image_url !== null && ! $this->image_url_expires_at?->isPast()) {
            return $this->image_url;
        }

        return null;
    }

    public function getUserCostFormattedAttribute(): ?string
    {
        return $this->user_cost_nano !== null
            ? Money::format((int) $this->user_cost_nano)
            : null;
    }
}
