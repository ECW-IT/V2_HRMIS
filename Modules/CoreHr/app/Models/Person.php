<?php

namespace Modules\CoreHr\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CoreHr\Database\Factories\PersonFactory;
use Modules\CoreHr\Enums\ArriveWorkFrom;
use Modules\CoreHr\Enums\Gender;
use Modules\CoreHr\Enums\MaritalStatus;

class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use Auditable, HasFactory;

    protected $table = 'persons';

    protected $fillable = [
        'nic',
        'nic_as_entered',
        'passport_no',
        'title',
        'full_name',
        'first_name',
        'middle_name',
        'last_name',
        'name_with_initials',
        'calling_name',
        'date_of_birth',
        'gender',
        'marital_status',
        'nationality',
        'driving_licence_no',
        'landline_no',
        'office_no',
        'region',
        'arrive_work_from',
        'province',
        'electorate',
        'polling_division',
        'gn_division',
        'electorate_district',
        'distance_km',
        'photo_path',
        'nic_mismatch',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'arrive_work_from' => ArriveWorkFrom::class,
            'distance_km' => 'decimal:1',
            'nic_mismatch' => 'boolean',
        ];
    }

    /** Prefer calling name; fall back to name with initials when empty. */
    public function displayCallingName(): string
    {
        $calling = trim((string) ($this->calling_name ?? ''));

        return $calling !== '' ? $calling : trim((string) ($this->name_with_initials ?? ''));
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PersonContact::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(PersonAddress::class);
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(PersonEmergencyContact::class);
    }

    public function dependents(): HasMany
    {
        return $this->hasMany(PersonDependent::class);
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(PersonQualification::class);
    }

    public function experience(): HasMany
    {
        return $this->hasMany(PersonExperience::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    protected static function newFactory(): PersonFactory
    {
        return PersonFactory::new();
    }
}
