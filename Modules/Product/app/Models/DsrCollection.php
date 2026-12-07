<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Admin;
use Illuminate\Support\Facades\Auth;

class DsrCollection extends Model
{
    use HasFactory;

    protected $table = 'dsr_collections';

    protected $fillable = [
        'vendor_id',
        'payment_method_id',
        'amount',
        'collection_date',
        'note',
        'is_mappable',
        'deposite_by',
        'created_by',
    ];

    protected $casts = [
        'amount'          => 'decimal:2',
        'collection_date' => 'date',
        'is_mappable'     => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (Auth::guard('admin')->check() && !$model->created_by) {
                $model->created_by = Auth::guard('admin')->id();
            }

            // Every new DSR collection can be mapped to invoices; legacy rows stay 0
            if ($model->is_mappable === null) {
                $model->is_mappable = true;
            }
        });
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function depositeBy()
    {
        return $this->belongsTo(Admin::class, 'deposite_by');
    }

    /**
     * Payment-collection credit rows created from this DSR
     */
    public function payments()
    {
        return $this->hasMany(VendorAccount::class)->where('type', 2);
    }

    /**
     * Amount already mapped to invoices (computed from linked payments)
     */
    public function getMappedAmountAttribute(): float
    {
        $sum = $this->relationLoaded('payments')
            ? $this->payments->sum('amount')
            : $this->payments()->sum('amount');

        return round((float) $sum, 2);
    }

    public function getUnmappedAmountAttribute(): float
    {
        return max(0, round((float) $this->amount - $this->mapped_amount, 2));
    }

    /**
     * legacy | not_mapped | partial | mapped
     */
    public function getMapStatusAttribute(): string
    {
        if (!$this->is_mappable) {
            return 'legacy';
        }

        $mapped = $this->mapped_amount;

        if ($mapped <= 0) {
            return 'not_mapped';
        }

        return $this->unmapped_amount > 0 ? 'partial' : 'mapped';
    }

    /**
     * A DSR linked to payments cannot be deleted
     */
    public function isLocked(): bool
    {
        return $this->relationLoaded('payments')
            ? $this->payments->isNotEmpty()
            : $this->payments()->exists();
    }
}
