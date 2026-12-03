<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Sale extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'user_id',
        'appointment_id',
        'customer_id',
        'total_amount',
        'payment_method',
        'payment_proof_path',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function serviceItems(): HasMany
    {
        return $this->hasMany(SaleServiceItem::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PointRedemption::class);
    }

    public function financialMovements(): MorphMany
    {
        return $this->morphMany(FinancialMovement::class, 'reference');
    }
}
