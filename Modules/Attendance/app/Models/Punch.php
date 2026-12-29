<?php

namespace Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Attendance\Database\Factories\PunchFactory;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Timecards\WorkDate;
use Modules\CoreHr\Models\Employment;

class Punch extends Model
{
    /** @use HasFactory<PunchFactory> */
    use HasFactory;

    public $timestamps = false;

    /** Set by the Punches screen immediately before a manual save or delete. */
    public bool $allowManualChange = false;

    protected $fillable = [
        'device_id',
        'device_user_id',
        'punched_at',
        'employment_id',
        'resolution',
        'verify_mode',
        'raw_state',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
            'received_at' => 'datetime',
            'resolution' => PunchResolution::class,
            'device_user_id' => 'integer',
            'verify_mode' => 'integer',
            'raw_state' => 'integer',
        ];
    }

    /** Raw punches assigned to a work date, including approved moves from the next morning. */
    public function scopeForWorkDay(Builder $query, string $workDate): Builder
    {
        [$from, $to] = WorkDate::window($workDate);

        $moves = function ($sub): void {
            $sub->selectRaw('1')
                ->from('attendance_adjustments as punch_moves')
                ->whereColumn('punch_moves.punch_id', 'punches.id')
                ->whereColumn('punch_moves.employment_id', 'punches.employment_id')
                ->where('punch_moves.type', AdjustmentType::MOVE_PUNCH->value)
                ->where('punch_moves.status', AdjustmentStatus::APPROVED->value);
        };

        return $query->where(function ($day) use ($from, $to, $workDate, $moves): void {
            $day->where(function ($normal) use ($from, $to, $moves): void {
                $normal->where('punches.punched_at', '>=', $from->format('Y-m-d H:i:s'))
                    ->where('punches.punched_at', '<', $to->format('Y-m-d H:i:s'))
                    ->whereNotExists(function ($sub) use ($moves): void {
                        $moves($sub);
                    });
            })->orWhere(function ($moved) use ($workDate, $moves): void {
                $moved->where('punches.resolution', PunchResolution::RESOLVED->value)
                    ->whereExists(function ($sub) use ($workDate, $moves): void {
                        $moves($sub);
                        $sub->where('punch_moves.work_date', $workDate);
                    });
            });
        });
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    public function save(array $options = []): bool
    {
        $manual = $this->allowManualChange;

        if ($this->exists && ! $manual) {
            $dirty = array_keys($this->getDirty());
            $allowed = ['employment_id', 'resolution'];
            if (array_diff($dirty, $allowed) !== []) {
                throw new \LogicException('Punches are append-only.');
            }
        }

        $saved = parent::save($options);
        $this->allowManualChange = false;

        return $saved;
    }

    public function delete(): ?bool
    {
        if (! $this->allowManualChange) {
            throw new \LogicException('Punches cannot be deleted.');
        }

        $this->allowManualChange = false;

        return parent::delete();
    }

    protected static function newFactory(): PunchFactory
    {
        return PunchFactory::new();
    }
}
