<?php

namespace Modules\Product\Models;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Settlement of a vendor's surplus (paid_amount > total_amount) left by a return on a paid invoice.
 */
class VendorRefund extends Model
{
    public const TYPE_CASH = 1;
    public const TYPE_INVOICE = 2;
    public const TYPE_OLD_DUE = 3;

    public const TYPES = [
        self::TYPE_CASH => 'Cash Refund',
        self::TYPE_INVOICE => 'Adjusted to Invoice',
        self::TYPE_OLD_DUE => 'Adjusted to Old Due',
    ];

    protected $fillable = [
        'vendor_id',
        'order_id',
        'type',
        'payment_method_id',
        'amount',
        'refund_date',
        'target_order_ids',
        'note',
        'deposite_by',
        'created_by',
    ];

    protected $casts = [
        'type' => 'integer',
        'amount' => 'decimal:2',
        'refund_date' => 'date',
        'target_order_ids' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (Auth::guard('admin')->check() && !$model->created_by) {
                $model->created_by = Auth::guard('admin')->id();
            }
        });
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    /** The returned invoice the surplus came from */
    public function order()
    {
        return $this->belongsTo(Order::class);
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

    /** Ledger rows this settlement created */
    public function vendorAccounts()
    {
        return $this->hasMany(VendorAccount::class);
    }

    public function getTypeTextAttribute(): string
    {
        return self::TYPES[$this->type] ?? 'Unknown';
    }

    public function getTypeBadgeClassAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_CASH => 'bg-danger',
            self::TYPE_INVOICE => 'bg-primary',
            self::TYPE_OLD_DUE => 'bg-info',
            default => 'bg-secondary',
        };
    }
}
