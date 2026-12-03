<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConfigDataType;
use Database\Factories\ElectoralConfigFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ElectoralConfig extends Model
{
    /** @use HasFactory<ElectoralConfigFactory> */
    use HasFactory;

    protected $table = 'electoral_configs';

    protected $fillable = [
        'key',
        'config_group',
        'data_type',
        'value',
        'description',
        'is_public',
        'is_active',
        'updated_by_id',
    ];

    protected $casts = [
        'data_type' => ConfigDataType::class,
        'value' => 'json',
        'is_public' => 'boolean',
        'is_active' => 'boolean',
        'updated_by_id' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /** Valor ya convertido al tipo declarado en data_type. */
    public function typedValue(): string|int|float|bool|array|null
    {
        $raw = $this->value;

        if ($raw === null) {
            return null;
        }

        return match ($this->data_type) {
            ConfigDataType::Integer => (int) $raw,
            ConfigDataType::Decimal => (float) $raw,
            ConfigDataType::Boolean => filter_var($raw, FILTER_VALIDATE_BOOL),
            ConfigDataType::Json => (array) $raw,
            ConfigDataType::String, ConfigDataType::Date => (string) $raw,
        };
    }

    public static function valueOf(string $key, mixed $default = null): mixed
    {
        return static::query()
            ->where('key', $key)
            ->where('is_active', true)
            ->first()
            ?->typedValue() ?? $default;
    }

    /** @param Builder<ElectoralConfig> $query */
    public function scopePublic(Builder $query): void
    {
        $query->where('is_public', true)->where('is_active', true);
    }
}
