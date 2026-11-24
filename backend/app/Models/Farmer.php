<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Farmer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'farmer_code',
        'name',
        'mobile',
        'father_or_husband_name',
        'state',
        'district_id',
        'area_id',
        'village',
        'address',
        'pincode',
        'total_land_acres',
        'major_crops',
        'irrigation_type',
        'soil_type',
        'latitude',
        'longitude',
        'is_active',
        'submitted_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'total_land_acres' => 'decimal:2',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    /**
     * District of the farmer.
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * Area / Beat of the farmer.
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * User who registered the farmer.
     */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * All employee assignment history records.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(FarmerEmployeeMap::class);
    }

    /**
     * Current active employee assignment.
     */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(FarmerEmployeeMap::class)->where('is_active', true)->latestOfMany();
    }

    /**
     * Current assigned employees.
     */
    public function assignedEmployees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'farmer_employee_maps', 'farmer_id', 'employee_id')
            ->wherePivot('is_active', true)
            ->withTimestamps();
    }

    /**
     * Visits made to this farmer.
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'farmer_id');
    }

    /**
     * Scope active farmers.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Audit logs for this farmer.
     */
    public function auditLogs(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }
}

