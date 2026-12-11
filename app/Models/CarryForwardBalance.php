<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class CarryForwardBalance extends Model
{
    use HasFactory;

    protected static ?bool $hasUsedAdjCol = null;

    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'month',
        'period_type',
        'carried_forward_days',
        'extra_days',
        'allocated_days',
        'used_days',
        'used_days_adjustment',
        'remaining_days',
    ];

    protected $casts = [
        'carried_forward_days' => 'decimal:2',
        'extra_days' => 'decimal:2',
        'allocated_days' => 'decimal:2',
        'used_days' => 'decimal:2',
        'used_days_adjustment' => 'decimal:2',
        'remaining_days' => 'decimal:2',
    ];

    public static function hasUsedDaysAdjustmentColumn(): bool
    {
        if (self::$hasUsedAdjCol === null) {
            self::$hasUsedAdjCol = Schema::hasColumn('carry_forward_balances', 'used_days_adjustment');
        }
        return self::$hasUsedAdjCol;
    }

    /**
     * Get the employee that owns the carry forward balance.
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the leave type that owns the carry forward balance.
     */
    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * Get or create carry forward balance for a specific month and period type
     */
    public static function getOrCreateBalance($employeeId, $leaveTypeId, $month, $periodType = 'monthly')
    {
        return self::firstOrCreate(
            [
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'month' => $month,
                'period_type' => $periodType,
            ],
            [
                'carried_forward_days' => 0,
                'allocated_days' => 0,
                'used_days' => 0,
                'remaining_days' => 0,
            ]
        );
    }

    /**
     * Calculate carry forward for next month
     */
    public static function calculateCarryForward($employeeId, $leaveTypeId, $currentMonth)
    {
        $leaveType = LeaveType::find($leaveTypeId);
        
        // Only calculate for monthly leave types with carry forward enabled
        if (!$leaveType || $leaveType->type !== 'monthly' || !$leaveType->carry_forward_enabled) {
            return 0;
        }

        // All leaves reset prior to October 2026: do not carry forward from months before 2026-10
        if (strtotime($currentMonth . '-01') < strtotime('2026-10-01')) {
            return 0;
        }

        // Get current month balance
        $currentBalance = self::getOrCreateBalance($employeeId, $leaveTypeId, $currentMonth);
        
        // Calculate carry forward (remaining days). Since UI doesn't allow setting max_carry_forward_days,
        // we assume unlimited carry forward when enabled.
        if (isset($leaveType->max_carry_forward_days) && $leaveType->max_carry_forward_days > 0) {
            $carryForwardAmount = min($currentBalance->remaining_days, $leaveType->max_carry_forward_days);
        } else {
            $carryForwardAmount = $currentBalance->remaining_days;
        }
        
        return max(0, $carryForwardAmount);
    }
}
