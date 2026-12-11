<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Leave as LocalLeave;
use App\Models\LeaveType;
use App\Models\CarryForwardBalance;
use App\Mail\LeaveActionSend;
use App\Models\Utility;
use App\Services\LeaveAllocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use App\Imports\EmployeesImport;
use App\Exports\LeaveExport;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\GoogleCalendar\Event as GoogleEvent;

class LeaveController extends Controller
{
    /**
     * The leave allocation service instance.
     *
     * @var LeaveAllocationService
     */
    protected $leaveAllocationService;

    /**
     * Create a new controller instance.
     *
     * @param LeaveAllocationService $leaveAllocationService
     */
    public function __construct(LeaveAllocationService $leaveAllocationService)
    {
        $this->leaveAllocationService = $leaveAllocationService;
    }

    public static function getCompOffBaseEarned($employeeId)
    {
        $employee = Employee::find($employeeId);
        if (!$employee) {
            return 0;
        }
        $compOffs = \DB::table('comp_offs')->where('created_by', $employee->created_by)->get();
        $earnedDays = 0;
        foreach ($compOffs as $compOff) {
            $employeeIds = json_decode($compOff->employee_ids, true) ?? [];
            if (in_array($employeeId, $employeeIds)) {
                $dates = json_decode($compOff->dates, true) ?? [];
                $earnedDays += count($dates);
            }
        }
        return $earnedDays;
    }

    public static function getCompOffEarned($employeeId)
    {
        $employee = Employee::find($employeeId);
        if (!$employee) {
            return 0;
        }
        $earnedDays = self::getCompOffBaseEarned($employeeId);

        $compOffLeaveType = LeaveType::where('title', 'Comp-Off')
            ->where('created_by', $employee->created_by)
            ->first();

        $extraDays = 0;
        if ($compOffLeaveType) {
            $currentYear = date('Y');
            $cfb = CarryForwardBalance::where('employee_id', $employeeId)
                ->where('leave_type_id', $compOffLeaveType->id)
                ->where('month', $currentYear)
                ->where('period_type', 'yearly')
                ->first();
            if (!$cfb) {
                $cfb = CarryForwardBalance::where('employee_id', $employeeId)
                    ->where('leave_type_id', $compOffLeaveType->id)
                    ->where('month', 'like', $currentYear . '%')
                    ->where('extra_days', '!=', 0)
                    ->first();
            }
            if ($cfb) {
                $extraDays = (float) $cfb->extra_days;
            }
        }

        return max(0, $earnedDays + $extraDays);
    }

    public static function getCompOffBalance($employeeId)
    {
        $employee = Employee::find($employeeId);
        if (!$employee) {
            return 0;
        }

        $earnedDays = self::getCompOffEarned($employeeId);

        $compOffLeaveType = LeaveType::where('title', 'Comp-Off')
            ->where('created_by', $employee->created_by)
            ->first();
            
        if (!$compOffLeaveType) {
            return $earnedDays;
        }

        $usedDays = LocalLeave::where('employee_id', $employeeId)
            ->where('leave_type_id', $compOffLeaveType->id)
            ->whereIn('status', ['Approved', 'Pending'])
            ->sum('total_leave_days');

        $usedAdjustment = 0;
        if (CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
            $cfb = CarryForwardBalance::where('employee_id', $employeeId)
                ->where('leave_type_id', $compOffLeaveType->id)
                ->where('month', date('Y'))
                ->where('period_type', 'yearly')
                ->first();
            if ($cfb) {
                $usedAdjustment = (float) ($cfb->used_days_adjustment ?? 0);
            }
        }

        $effectiveUsed = max(0, $usedDays + $usedAdjustment);

        return max(0, $earnedDays - $effectiveUsed);
    }

    public static function getOrCreateCompOffLeaveType($creatorId)
    {
        return LeaveType::firstOrCreate(
            [
                'title' => 'Comp-Off',
                'created_by' => $creatorId,
            ],
            [
                'days' => 0,
                'type' => 'yearly',
                'is_unlimited' => false,
                'carry_forward_enabled' => false,
            ]
        );
    }

    /**
     * Get employee type identifier for leave type eligibility checking
     */
    private function getEmployeeTypeIdentifier($employee)
    {
        if ($employee->employee_type === 'Payroll') {
            return $employee->confirm_of_employment ? 'payroll_confirm' : 'payroll_not_confirm';
        } elseif ($employee->employee_type === 'Contract' || $employee->employee_type === 'Consultant') {
            return $employee->confirm_of_employment ? 'contract_confirm' : 'contract_not_confirm';
        }
        
        return null; // Unknown type
    }

    private function employeeCanApplyLeaveType($employee, $leaveType)
    {
        if (!$employee || !$leaveType) {
            return false;
        }

        if (empty($leaveType->eligible_employee_types)) {
            return true;
        }

        $identifier = $this->getEmployeeTypeIdentifier($employee);
        if ($identifier === null) {
            return true;
        }

        return in_array($identifier, $leaveType->eligible_employee_types, true);
    }

    /**
     * Get allocated days for employee based on leave type
     */
    public function getAllocatedDaysForEmployee($employee, $leaveType)
    {
        // Use the centralized logic from LeaveAllocationService
        return $this->leaveAllocationService->getAllocatedDaysForEmployee($employee, $leaveType);
    }

    public function index(Request $request)
    {
        if (\Auth::user()->can('Manage Leave')) {
            $month = [
                '01' => 'JAN', '02' => 'FEB', '03' => 'MAR', '04' => 'APR',
                '05' => 'MAY', '06' => 'JUN', '07' => 'JUL', '08' => 'AUG',
                '09' => 'SEP', '10' => 'OCT', '11' => 'NOV', '12' => 'DEC',
            ];
            $currentyear = date("Y");
            $tempyear = intval($currentyear) - 2;
            $year = [];
            for ($i = 0; $i < 10; $i++) {
                $year[$tempyear + $i] = $tempyear + $i;
            }

            $employeeList = Employee::where('created_by', \Auth::user()->creatorId())->pluck('name', 'id');
            $employeeList->prepend('All', '');

            $filterMonth = isset($_GET['month']) ? $_GET['month'] : date('m');
            $filterYear = isset($_GET['year']) ? $_GET['year'] : date('Y');
            $filterEmployee = isset($_GET['employee_id']) ? $_GET['employee_id'] : '';

            if (\Auth::user()->type == 'employee') {
                $user     = \Auth::user();
                $employee = Employee::where('user_id', '=', $user->id)->first();
                $leavesQuery = LocalLeave::where('employee_id', '=', $employee->id);
                
                if ($filterMonth != '--') {
                    $leavesQuery->whereMonth('start_date', $filterMonth);
                }
                if ($filterYear != '--') {
                    $leavesQuery->whereYear('start_date', $filterYear);
                }
                $leaves = $leavesQuery->orderBy('id', 'desc')->get();
                
                // Calculate leave balance data for dashboard using the new service
                $leaveBalances = $this->leaveAllocationService->getCurrentLeaveBalances($employee->id);
                
                // Get filtered leave types for this employee (exclude test leave types)
                $leaveTypes = LeaveType::where('created_by', \Auth::user()->creatorId())
                    ->where(function($query) {
                        $query->where('title', 'not like', '%Test%')
                              ->where('title', 'not like', '%TEST%');
                    })
                    ->get();
                
                // Filter leave types based on employee type
                $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
                \Log::info('Employee Filter Debug:', [
                    'employee_id' => $employee->id,
                    'employee_type' => $employee->employee_type,
                    'confirm_of_employment' => $employee->confirm_of_employment,
                    'identifier' => $employeeTypeIdentifier
                ]);
                
                $leaveTypes = $leaveTypes->filter(function($leaveType) use ($employeeTypeIdentifier) {
                    // If no eligible_employee_types set, show to all (backward compatibility)
                    if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types)) {
                        \Log::info('Leave Type Shows (no restrictions):', ['title' => $leaveType->title]);
                        return true;
                    }
                    
                    // Check if employee's type identifier is in the eligible list
                    $wouldShow = in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types);
                    \Log::info('Leave Type Check:', [
                        'title' => $leaveType->title,
                        'eligible_types' => $leaveType->eligible_employee_types,
                        'employee_identifier' => $employeeTypeIdentifier,
                        'would_show' => $wouldShow
                    ]);
                    
                    return $wouldShow;
                })->map(function($leaveType) use ($employee) {
                    $leaveType->days = $this->getAllocatedDaysForEmployee($employee, $leaveType);
                    return $leaveType;
                });
                
            } else {
                $leavesQuery = LocalLeave::where('created_by', '=', \Auth::user()->creatorId())->with(['employees', 'leaveType']);
                
                if ($filterMonth != '--') {
                    $leavesQuery->whereMonth('start_date', $filterMonth);
                }
                if ($filterYear != '--') {
                    $leavesQuery->whereYear('start_date', $filterYear);
                }
                if (!empty($filterEmployee)) {
                    $leavesQuery->where('employee_id', $filterEmployee);
                }

                $leaves = $leavesQuery->orderBy('id', 'desc')->get();
                $leaveBalances = []; // For admin, we'll show per employee in the table
                $leaveTypes = collect(); // Empty for admin
                $employee = null; // Initialize employee for admin view
            }

            return view('leave.index', compact('leaves', 'leaveBalances', 'leaveTypes', 'employee', 'month', 'year', 'employeeList'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function create()
    {
        if (\Auth::user()->can('Create Leave')) {
            // Ensure Comp-Off leave type exists
            self::getOrCreateCompOffLeaveType(\Auth::user()->creatorId());

            if (Auth::user()->type == 'employee') {
                $employees = Employee::where('user_id', '=', \Auth::user()->id)->first();
            } else {
                $employees = Employee::where('created_by', '=', \Auth::user()->creatorId())->get()->pluck('name', 'id');
            }
            $leavetypes = LeaveType::where('created_by', '=', \Auth::user()->creatorId())->get();
            
            // Filter leave types based on employee type for employee users
            if (Auth::user()->type == 'employee') {
                $employee = Employee::where('user_id', '=', \Auth::user()->id)->first();
                if ($employee) {
                    // Get employee type identifier
                    $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
                    
                    // Filter leave types based on eligible_employee_types
                    $leavetypes = $leavetypes->filter(function($leaveType) use ($employeeTypeIdentifier) {
                        // If no eligible_employee_types set, show to all (backward compatibility)
                        if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types)) {
                            return true;
                        }
                        
                        // Check if employee's type identifier is in the eligible list
                        return in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types);
                    });

                    // Dynamic Comp-Off Balance checking
                    $compOffBalance = self::getCompOffBalance($employee->id);
                    $leaveBalances = $this->leaveAllocationService->getCurrentLeaveBalances($employee->id);

                    $isFirstMonth = false;
                    if (!empty($employee->company_doj)) {
                        $doj = \Carbon\Carbon::parse($employee->company_doj);
                        if (\Carbon\Carbon::now()->lt($doj->copy()->addMonth())) {
                            $isFirstMonth = true;
                        }
                    }

                    $leavetypes = $leavetypes->filter(function($leaveType) use ($compOffBalance, $isFirstMonth) {
                        $leaveTypeName = strtolower(trim($leaveType->title));
                        if ($isFirstMonth && $leaveTypeName !== 'lwp') {
                            return false;
                        }
                        if ($leaveTypeName === 'comp-off') {
                            return $compOffBalance > 0;
                        }
                        return true;
                    })->map(function($leaveType) use ($compOffBalance, $employee, $leaveBalances) {
                        $leaveTypeName = strtolower(trim($leaveType->title));
                        if ($leaveTypeName === 'comp-off') {
                            $leaveType->days = $compOffBalance;
                        } else {
                            if (isset($leaveBalances[$leaveTypeName])) {
                                $leaveType->days = $leaveBalances[$leaveTypeName]['total_allocated'];
                            } else {
                                $leaveType->days = $this->getAllocatedDaysForEmployee($employee, $leaveType);
                            }
                        }
                        return $leaveType;
                    });
                }
            }
            
            // Debug: Log leave types data
            \Log::info('Leave Types Data:', [
                'count' => $leavetypes->count(),
                'data' => $leavetypes->toArray()
            ]);
            
            // Debug: Check specific unlimited leave types
            $lwp = $leavetypes->where('title', 'LWP')->first();
            $wfh = $leavetypes->where('title', 'WFH')->first();
            \Log::info('LWP Data:', $lwp ? ['data' => $lwp->toArray()] : ['status' => 'Not found']);
            \Log::info('WFH Data:', $wfh ? ['data' => $wfh->toArray()] : ['status' => 'Not found']);
    
            return view('leave.create', compact('employees', 'leavetypes'));
        } else {
            return response()->json(['error' => __('Permission denied.')], 401);
        }
    }
    

    public function store(Request $request)
    {
        if (\Auth::user()->can('Create Leave')) {
            $validator = \Validator::make(
                $request->all(),
                [
                    'employee_id' => 'required',
                    'leave_type_id' => 'required',
                    'start_date' => 'required',
                    'end_date' => 'required',
                    'leave_reason' => 'required',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();

                return redirect()->back()->with('error', $messages->first());
            }

            // Get employee and leave type information
            $employee = Employee::find($request->employee_id);
            $leave_type = LeaveType::find($request->leave_type_id);

            // Check if employee is in their first month after joining
            if (\Auth::user()->type == 'employee' && $employee && !empty($employee->company_doj)) {
                $leaveTypeName = strtolower(trim($leave_type->title));
                if ($leaveTypeName !== 'lwp') {
                    $doj = \Carbon\Carbon::parse($employee->company_doj);
                    $oneMonthAfterJoining = $doj->copy()->addMonth();
                    $now = \Carbon\Carbon::now();
                    $leaveStartDate = \Carbon\Carbon::parse($request->start_date);

                    if ($now->lt($oneMonthAfterJoining)) {
                        return redirect()->back()->with('error', __('You cannot apply for leave during your first month of joining (allowed from ' . $oneMonthAfterJoining->format('Y-m-d') . '). Only LWP is allowed.'));
                    }

                    if ($leaveStartDate->lt($oneMonthAfterJoining)) {
                        return redirect()->back()->with('error', __('You cannot take leave during your first month of joining (allowed from ' . $oneMonthAfterJoining->format('Y-m-d') . '). Only LWP is allowed.'));
                    }
                }
            }

            if ($employee && $leave_type && !$this->employeeCanApplyLeaveType($employee, $leave_type)) {
                return redirect()->back()->with('error', __('You are not eligible to apply for this leave type.'));
            }

            // Calculate total leave days
            $total_leave_days = $this->calculateBusinessDays($request->start_date, $request->end_date);
            
            if ($request->has('has_half_day') && $request->has_half_day == '1') {
                $total_leave_days = max(0, $total_leave_days - 0.5);
                // The leave duration isn't strictly single "half_day" or "full_day" anymore if it's multiple days
                // But we'll save the half_day_type
                $request->merge(['leave_duration' => 'half_day']); // We can keep it 'half_day' so the model knows it has a half day
            } else {
                $request->merge(['leave_duration' => 'full_day']);
            }

            if ($leave_type->more_than_3_5_leaves && $total_leave_days <= 3.5) {
                return redirect()->back()->with('error', __('This leave type requires a duration of more than 3.5 days.'));
            }

            $date = Utility::AnnualLeaveCycle();

            if (\Auth::user()->type == 'employee') {
                // Leave day
                $leaves_used   = LocalLeave::where('employee_id', '=', $request->employee_id)->where('leave_type_id', $leave_type->id)->where('status', 'Approved')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');

                $leaves_pending  = LocalLeave::where('employee_id', '=', $request->employee_id)->where('leave_type_id', $leave_type->id)->where('status', 'Pending')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');
            } else {
                // Leave day
                $leaves_used   = LocalLeave::where('employee_id', '=', $request->employee_id)->where('leave_type_id', $leave_type->id)->where('status', 'Approved')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');

                $leaves_pending  = LocalLeave::where('employee_id', '=', $request->employee_id)->where('leave_type_id', $leave_type->id)->where('status', 'Pending')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');
            }

            // Skip leave balance check for unlimited leave types
            if (!$leave_type->is_unlimited) {
                if (strtolower(trim($leave_type->title)) === 'comp-off') {
                    $available = self::getCompOffBalance($request->employee_id);
                    if ($total_leave_days > $available) {
                        return redirect()->back()->with('error', __('You are not eligible for leave. Available Comp-Off balance: ' . $available . ' days.'));
                    }
                    if (!empty($leaves_pending) && $leaves_pending + $total_leave_days > $available) {
                        return redirect()->back()->with('error', __('Multiple leave entry is pending. Available Comp-Off balance: ' . ($available - $leaves_pending) . ' days.'));
                    }
                } else {
                    // Get allocated days based on employee type
                    $allocatedDays = $this->getAllocatedDaysForEmployee($employee, $leave_type);
                    
                    // Calculate available days based on leave type period
                    if ($leave_type->type == 'monthly') {
                        // For monthly leave types, calculate days for current month with carry-forward
                        $currentMonth = date('Y-m');
                        $currentYear = date('Y');
                        $currentMonthNum = date('m');
                        $monthStart = $currentYear . '-' . $currentMonthNum . '-01';
                        $monthEnd = $currentYear . '-' . $currentMonthNum . '-' . date('t', strtotime($currentYear . '-' . $currentMonthNum . '-01'));
                        
                        // Get or create current month carry forward balance
                        $carryForwardBalance = CarryForwardBalance::getOrCreateBalance($request->employee_id, $leave_type->id, $currentMonth);
                        
                        // Calculate carry forward from previous month (only if enabled)
                        $carriedForwardDays = 0;
                        if ($leave_type->carry_forward_enabled) {
                            $previousMonth = date('Y-m', strtotime($currentYear . '-' . $currentMonthNum . '-01 -1 month'));
                            $carriedForwardDays = CarryForwardBalance::calculateCarryForward($request->employee_id, $leave_type->id, $previousMonth);
                            
                            // Update current month balance with carried forward days
                            $carryForwardBalance->carried_forward_days = $carriedForwardDays;
                            $carryForwardBalance->save();
                        }
                        
                        // Calculate used days this month
                        $leaves_used_monthly = LocalLeave::where('employee_id', '=', $request->employee_id)
                            ->where('leave_type_id', $leave_type->id)
                            ->where('status', 'Approved')
                            ->whereBetween('created_at', [$monthStart, $monthEnd])
                            ->sum('total_leave_days');
                        
                        $leaves_pending_monthly = LocalLeave::where('employee_id', '=', $request->employee_id)
                            ->where('leave_type_id', $leave_type->id)
                            ->where('status', 'Pending')
                            ->whereBetween('created_at', [$monthStart, $monthEnd])
                            ->sum('total_leave_days');
                        
                        // Get extra days & used adjustment
                        $extraDays = $carryForwardBalance->extra_days ?? 0;
                        $usedAdjustment = CarryForwardBalance::hasUsedDaysAdjustmentColumn()
                            ? (float) ($carryForwardBalance->used_days_adjustment ?? 0)
                            : 0;
                        $effectiveMonthlyUsed = max(0, $leaves_used_monthly + $usedAdjustment);

                        // Update carry forward balance record
                        $carryForwardBalance->allocated_days = $allocatedDays;
                        $carryForwardBalance->used_days = $effectiveMonthlyUsed + $leaves_pending_monthly;
                        
                        $carryForwardBalance->remaining_days = max(0, ($allocatedDays + $carriedForwardDays + $extraDays) - $carryForwardBalance->used_days);
                        $carryForwardBalance->save();
                        
                        // Total available days = allocated + carried forward + extra - effective used
                        $totalAvailable = ($allocatedDays + $carriedForwardDays + $extraDays) - $effectiveMonthlyUsed;
                        
                        if ($total_leave_days > $totalAvailable) {
                            $carryInfo = $leave_type->carry_forward_enabled ? " (including {$carriedForwardDays} carried forward)" : "";
                            return redirect()->back()->with('error', __('You are not eligible for leave. Available: ' . $totalAvailable . ' days for this month' . $carryInfo . '.'));
                        }
                        
                        if (!empty($leaves_pending_monthly) && $leaves_pending_monthly + $total_leave_days > $totalAvailable) {
                            return redirect()->back()->with('error', __('Multiple leave entry is pending. Available: ' . ($totalAvailable - $leaves_pending_monthly) . ' days for this month.'));
                        }
                        
                        if ($totalAvailable >= $total_leave_days) {
                            // Proceed with leave creation
                        } else {
                            return redirect()->back()->with('error', __('Insufficient leave balance. Available: ' . $totalAvailable . ' days for this month.'));
                        }
                    } else {
                        // For yearly leave types
                        $currentYear = date('Y');
                        
                        $currentBalance = \App\Models\CarryForwardBalance::where('employee_id', $request->employee_id)
                            ->where('leave_type_id', $leave_type->id)
                            ->where('month', $currentYear)
                            ->where('period_type', 'yearly')
                            ->first();
                            
                        if (!$currentBalance) {
                            $currentBalance = \App\Models\CarryForwardBalance::where('employee_id', $request->employee_id)
                                ->where('leave_type_id', $leave_type->id)
                                ->where('month', 'like', $currentYear . '%')
                                ->where('extra_days', '!=', 0)
                                ->first();
                        }
                        
                        $extraDays = $currentBalance->extra_days ?? 0;
                        $carriedForwardDays = $currentBalance->carried_forward_days ?? 0;
                        $usedAdjustment = ($currentBalance && CarryForwardBalance::hasUsedDaysAdjustmentColumn())
                            ? (float) ($currentBalance->used_days_adjustment ?? 0)
                            : 0;

                        $effectiveYearStart = max(date('Y') . '-01-01', '2026-10-01');
                        $yearlyUsedApproved = LocalLeave::where('employee_id', '=', $request->employee_id)
                            ->where('leave_type_id', $leave_type->id)
                            ->where('status', 'Approved')
                            ->where('start_date', '>=', $effectiveYearStart)
                            ->sum('total_leave_days');
                        $effectiveYearlyUsed = max(0, $yearlyUsedApproved + $usedAdjustment);

                        $totalAvailable = ($allocatedDays + $carriedForwardDays + $extraDays) - $effectiveYearlyUsed;
                        
                        if ($total_leave_days > $totalAvailable) {
                            return redirect()->back()->with('error', __('You are not eligible for leave. Available: ' . $totalAvailable . ' days for this year.'));
                        }

                        if (!empty($leaves_pending) && $leaves_pending + $total_leave_days > $totalAvailable) {
                            return redirect()->back()->with('error', __('Multiple leave entry is pending. Available: ' . ($totalAvailable - $leaves_pending) . ' days for this year.'));
                        }

                        if ($totalAvailable >= $total_leave_days) {
                            // Proceed with leave creation
                        } else {
                            return redirect()->back()->with('error', __('Insufficient leave balance. Available: ' . $totalAvailable . ' days for this year.'));
                        }
                    }
                }
            }

            $leave    = new LocalLeave();
            $leave->employee_id      = $request->employee_id;
            $leave->leave_type_id    = $request->leave_type_id;
            $leave->applied_on       = date('Y-m-d');
            $leave->start_date       = $request->start_date;
            $leave->end_date         = ($request->leave_duration == 'half_day') ? $request->start_date : $request->end_date;
            $leave->total_leave_days = $total_leave_days;
            $leave->leave_duration   = $request->leave_duration;
            $leave->half_day_type    = ($request->leave_duration == 'half_day') ? $request->half_day_type : null;
            $leave->leave_reason     = $request->leave_reason;
            $leave->status           = 'Pending';
            $leave->created_by       = \Auth::user()->creatorId();
            $leave->save();

             // Send notification to company user
             $companyUser = \App\Models\User::find(\Auth::user()->creatorId());
             if ($companyUser) {
                 $leave->load(['employees', 'leaveType']);
                 $companyUser->notify(new \App\Notifications\LeaveNotification($leave, 'created'));
                 
                 // Send email template notification if enabled
                 $setings = Utility::settings();
                 if (isset($setings['new_leave_request']) && $setings['new_leave_request'] == 1) {
                     $duration = $request->start_date;
                     if ($request->leave_duration != 'half_day') {
                         $duration .= ' to ' . $request->end_date;
                     } else {
                         $duration .= ' (' . __('Half Day') . ')';
                     }
                     $uArr = [
                         'employee_name' => $employee->name,
                         'leave_type' => $leave_type->title,
                         'leave_start_end_time' => $duration,
                         'leave_reason' => $request->leave_reason,
                     ];
                     Utility::sendEmailTemplate('new_leave_request', [$companyUser->email], $uArr);
                 }
             }

                if ($request->leave_type_id == 'comp_off') {
                $employee = Employee::find($request->employee_id);
                if ($employee->comp_off_balance <= 0) {
                    return redirect()->back()->with('error', __('No comp-offs available.'));
                }
                $employee->comp_off_balance -= 1;
                $employee->save();
            }

                // Google celander
            if ($request->get('synchronize_type')  == 'google_calender') {

                $type = 'leave';
                $request1 = new GoogleEvent();
                $request1->title = !empty(\Auth::user()->getLeaveType($leave->leave_type_id)) ? \Auth::user()->getLeaveType($leave->leave_type_id)->title : '';
                $request1->start_date = $request->start_date;
                $request1->end_date = $request->end_date;
                Utility::addCalendarData($request1, $type);
            }

                return redirect()->route('leave.index')->with('success', __('Leave successfully created.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function show(LocalLeave $leave)
    {
        return redirect()->route('leave.index');
    }

    public function edit(LocalLeave $leave)
    {
        if (\Auth::user()->can('Edit Leave')) {
            if ($leave->created_by == \Auth::user()->creatorId()) {

                if (Auth::user()->type == 'employee') {
                    $employees = Employee::where('employee_id', '=', \Auth::user()->creatorId())->first();
                } else {
                    $employees = Employee::where('created_by', '=', \Auth::user()->creatorId())->get()->pluck('name', 'id');
                }

                // $employees = Employee::where('created_by', '=', \Auth::user()->creatorId())->get()->pluck('name', 'id');

                // $leavetypes = LeaveType::where('created_by', '=', \Auth::user()->creatorId())->get()->pluck('title', 'id');
                $leavetypes      = LeaveType::where('created_by', '=', \Auth::user()->creatorId())->get();
                
                // Filter leave types based on employee type for employee users
                if (Auth::user()->type == 'employee') {
                    $employee = Employee::where('user_id', '=', \Auth::user()->id)->first();
                    if ($employee) {
                        // Get employee type identifier
                        $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
                        
                        // Dynamic Comp-Off Balance checking
                        $compOffBalance = self::getCompOffBalance($employee->id);
                        $leaveBalances = $this->leaveAllocationService->getCurrentLeaveBalances($employee->id);

                        $leavetypes = $leavetypes->filter(function($leaveType) use ($employeeTypeIdentifier, $compOffBalance) {
                            if (strtolower(trim($leaveType->title)) === 'comp-off') {
                                return $compOffBalance > 0;
                            }
                            // If no eligible_employee_types set, show to all (backward compatibility)
                            if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types)) {
                                return true;
                            }
                            
                            // Check if employee's type identifier is in the eligible list
                            return in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types);
                        })->map(function($leaveType) use ($compOffBalance, $employee, $leaveBalances) {
                            $leaveTypeName = strtolower(trim($leaveType->title));
                            if ($leaveTypeName === 'comp-off') {
                                $leaveType->days = $compOffBalance;
                            } else {
                                if (isset($leaveBalances[$leaveTypeName])) {
                                    $leaveType->days = $leaveBalances[$leaveTypeName]['total_allocated'];
                                } else {
                                    $leaveType->days = $this->getAllocatedDaysForEmployee($employee, $leaveType);
                                }
                            }
                            return $leaveType;
                        });
                    }
                }

                return view('leave.edit', compact('leave', 'employees', 'leavetypes'));
            } else {
                return response()->json(['error' => __('Permission denied.')], 401);
            }
        } else {
            return response()->json(['error' => __('Permission denied.')], 401);
        }
    }

    public function update(Request $request, $leave)
    {
        $leave = LocalLeave::find($leave);
        if (\Auth::user()->can('Edit Leave')) {
            if ($leave->created_by == Auth::user()->creatorId()) {
                $validator = \Validator::make(
                    $request->all(),
                    [
                        'employee_id' => 'required',
                        'leave_type_id' => 'required',
                        'start_date' => 'required',
                        'end_date' => 'required',
                        'leave_reason' => 'required',
                    ]
                );
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }
                
                // Get employee and leave type information
                $employee = Employee::find($request->employee_id);
                $leave_type = LeaveType::find($request->leave_type_id);
                
                if ($employee && $leave_type && !$this->employeeCanApplyLeaveType($employee, $leave_type)) {
                    return redirect()->back()->with('error', __('You are not eligible to apply for this leave type.'));
                }
                
                // Calculate total leave days
                $total_leave_days = $this->calculateBusinessDays($request->start_date, $request->end_date);
                
                if ($request->has('has_half_day') && $request->has_half_day == '1') {
                    $total_leave_days = max(0, $total_leave_days - 0.5);
                    $request->merge(['leave_duration' => 'half_day']);
                } else {
                    $request->merge(['leave_duration' => 'full_day']);
                }

                if ($leave_type->more_than_3_5_leaves && $total_leave_days <= 3.5) {
                    return redirect()->back()->with('error', __('This leave type requires a duration of more than 3.5 days.'));
                }

                $date = Utility::AnnualLeaveCycle();

                if (\Auth::user()->type == 'employee') {
                    // Leave day
                    $leaves_used   = LocalLeave::whereNotIn('id', [$leave->id])->where('employee_id', '=', $employee->id)->where('leave_type_id', $leave_type->id)->where('status', 'Approved')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');

                    $leaves_pending  = LocalLeave::whereNotIn('id', [$leave->id])->where('employee_id', '=', $employee->id)->where('leave_type_id', $leave_type->id)->where('status', 'Pending')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');
                } else {
                    // Leave day
                    $leaves_used   = LocalLeave::whereNotIn('id', [$leave->id])->where('employee_id', '=', $request->employee_id)->where('leave_type_id', $leave_type->id)->where('status', 'Approved')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');

                    $leaves_pending  = LocalLeave::whereNotIn('id', [$leave->id])->where('employee_id', '=', $request->employee_id)->where('leave_type_id', $leave_type->id)->where('status', 'Pending')->whereBetween('created_at', [$date['start_date'],$date['end_date']])->sum('total_leave_days');
                }

                if (strtolower(trim($leave_type->title)) === 'comp-off') {
                    $earned = self::getCompOffEarned($request->employee_id);
                    $compOffLeaveType = LeaveType::where('title', 'Comp-Off')
                        ->where('created_by', $employee->created_by)
                        ->first();
                    $usedDaysExcludingCurrent = LocalLeave::where('employee_id', $request->employee_id)
                        ->where('leave_type_id', $compOffLeaveType->id)
                        ->whereIn('status', ['Approved'])
                        ->whereNotIn('id', [$leave->id])
                        ->sum('total_leave_days');
                    
                    $available = $earned - $usedDaysExcludingCurrent;
                    
                    if ($total_leave_days > $available) {
                        return redirect()->back()->with('error', __('You are not eligible for leave. Available Comp-Off balance: ' . $available . ' days.'));
                    }
                    if (!empty($leaves_pending) && $leaves_pending + $total_leave_days > $available) {
                        return redirect()->back()->with('error', __('Multiple leave entry is pending. Available Comp-Off balance: ' . ($available - $leaves_pending) . ' days.'));
                    }

                    $leave->employee_id      = $request->employee_id;
                    $leave->leave_type_id    = $request->leave_type_id;
                    $leave->start_date       = $request->start_date;
                    $leave->end_date         = ($request->leave_duration == 'half_day') ? $request->start_date : $request->end_date;
                    $leave->total_leave_days = $total_leave_days;
                    $leave->leave_duration   = $request->leave_duration;
                    $leave->half_day_type    = ($request->leave_duration == 'half_day') ? $request->half_day_type : null;
                    $leave->leave_reason     = $request->leave_reason;

                    $leave->save();

                    return redirect()->route('leave.index')->with('success', __('Leave successfully updated.'));
                } else {
                    if ($leave_type->is_unlimited) {
                        $leave->employee_id      = $request->employee_id;
                        $leave->leave_type_id    = $request->leave_type_id;
                        $leave->start_date       = $request->start_date;
                        $leave->end_date         = ($request->leave_duration == 'half_day') ? $request->start_date : $request->end_date;
                        $leave->total_leave_days = $total_leave_days;
                        $leave->leave_duration   = $request->leave_duration;
                        $leave->half_day_type    = ($request->leave_duration == 'half_day') ? $request->half_day_type : null;
                        $leave->leave_reason     = $request->leave_reason;
                        $leave->save();

                        return redirect()->route('leave.index')->with('success', __('Leave successfully updated.'));
                    }

                    // Get allocated days based on employee type + any custom adjustments/carry-forward
                    $allocatedDays = $this->getAllocatedDaysForEmployee($employee, $leave_type);
                    $periodToQuery = $leave_type->type === 'yearly' ? 'yearly' : 'monthly';
                    $monthToQuery = $leave_type->type === 'yearly' ? date('Y') : date('Y-m');
                    $cfb = CarryForwardBalance::where('employee_id', $employee->id)
                        ->where('leave_type_id', $leave_type->id)
                        ->where('month', $monthToQuery)
                        ->where('period_type', $periodToQuery)
                        ->first();
                    if (!$cfb && $leave_type->type === 'yearly') {
                        $cfb = CarryForwardBalance::where('employee_id', $employee->id)
                            ->where('leave_type_id', $leave_type->id)
                            ->where('month', 'like', date('Y') . '%')
                            ->where('extra_days', '!=', 0)
                            ->first();
                    }
                    $extraDays = $cfb ? (float) $cfb->extra_days : 0;
                    $usedAdjustment = ($cfb && CarryForwardBalance::hasUsedDaysAdjustmentColumn())
                        ? (float) ($cfb->used_days_adjustment ?? 0)
                        : 0;
                    $carriedDays = ($leave_type->type === 'monthly' && $leave_type->carry_forward_enabled)
                        ? CarryForwardBalance::calculateCarryForward($employee->id, $leave_type->id, date('Y-m', strtotime(date('Y-m-01') . ' -1 month')))
                        : 0;
                    $effectiveAllocated = max(0, $allocatedDays + $carriedDays + $extraDays);
                    $effectiveLeavesUsed = max(0, $leaves_used + $usedAdjustment);

                    $return = $effectiveAllocated - $effectiveLeavesUsed;
                    if ($total_leave_days > $return) {
                        return redirect()->back()->with('error', __('You are not eligible for leave.'));
                    }

                    if (!empty($leaves_pending) && $leaves_pending + $total_leave_days > $return) {
                        return redirect()->back()->with('error', __('Multiple leave entry is pending.'));
                    }

                    if ($effectiveAllocated >= $total_leave_days) {
                        $leave->employee_id      = $request->employee_id;
                        $leave->leave_type_id    = $request->leave_type_id;
                        $leave->start_date       = $request->start_date;
                        $leave->end_date         = ($request->leave_duration == 'half_day') ? $request->start_date : $request->end_date;
                        $leave->total_leave_days = $total_leave_days;
                        $leave->leave_duration   = $request->leave_duration;
                        $leave->half_day_type    = ($request->leave_duration == 'half_day') ? $request->half_day_type : null;
                        $leave->leave_reason     = $request->leave_reason;

                        $leave->save();

                        return redirect()->route('leave.index')->with('success', __('Leave successfully updated.'));
                    } else {
                        return redirect()->back()->with('error', __('Leave type ' . $leave_type->name . ' is provide maximum ' . $effectiveAllocated . "  days please make sure your selected days is under " . $effectiveAllocated . ' days.'));
                    }
                }
            } else {
                return redirect()->back()->with('error', __('Permission denied.'));
            }
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function destroy(LocalLeave $leave)
    {
        if (\Auth::user()->type == 'employee') {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
        
        if (\Auth::user()->can('Delete Leave')) {
            if ($leave->created_by == \Auth::user()->creatorId()) {
                $leave->delete();

                return redirect()->route('leave.index')->with('success', __('Leave successfully deleted.'));
            } else {
                return redirect()->back()->with('error', __('Permission denied.'));
            }
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }

    public function export()
    {
        $name = 'leave_' . date('Y-m-d i:h:s');
        $data = Excel::download(new LeaveExport(), $name . '.xlsx');

        return $data;
    }

    public function action($id)
    {
        $leave     = LocalLeave::find($id);
        $employee  = Employee::find($leave->employee_id);
        $leavetype = LeaveType::find($leave->leave_type_id);



        return view('leave.action', compact('employee', 'leavetype', 'leave'));
    }

    public function changeaction(Request $request)
    {
        $leave = LocalLeave::find($request->leave_id);

        $leave->status = $request->status;
        if ($leave->status == 'Approved') {
            $total_leave_days        = $this->calculateBusinessDays($leave->start_date, $leave->end_date);
            if ($leave->leave_duration == 'half_day') {
                $total_leave_days = max(0, $total_leave_days - 0.5);
            }
            $leave->total_leave_days = $total_leave_days;
            $leave->status           = 'Approved';
        }

        $leave->save();

        // Send notification to employee
        $employee = Employee::find($leave->employee_id);
        if ($employee) {
            $employeeUser = \App\Models\User::find($employee->user_id);
            if ($employeeUser) {
                $leave->load(['employees', 'leaveType']);
                $employeeUser->notify(new \App\Notifications\LeaveNotification($leave, $request->status));
            }
        }

        // twilio
        $setting = Utility::settings(\Auth::user()->creatorId());
        $emp = Employee::find($leave->employee_id);
        if (isset($setting['twilio_leave_approve_notification']) && $setting['twilio_leave_approve_notification'] == 1) {
            // $msg = __("Your leave has been") . ' ' . $leave->status . '.';

            $uArr = [
                'leave_status' => $leave->status,
            ];


            Utility::send_twilio_msg($emp->phone, 'leave_approve_reject', $uArr);
        }

        $setings = Utility::settings();

        if ($setings['leave_status'] == 1) {
            $employee     = Employee::where('id', $leave->employee_id)->where('created_by', '=', \Auth::user()->creatorId())->first();

            $uArr = [
                'leave_email' => $employee->email,
                'leave_status_name' => $employee->name,
                'leave_status' => $request->status,
                'leave_reason' => $leave->leave_reason,
                'leave_start_date' => $leave->start_date,
                'leave_end_date' => $leave->end_date,
                'total_leave_days' => $leave->total_leave_days,

            ];
            $resp = null;
            if ($request->status == 'Approved' && !empty($setings['custom_leave_approve_subject']) && !empty($setings['custom_leave_approve_body'])) {
                $subject = $setings['custom_leave_approve_subject'];
                $body = $setings['custom_leave_approve_body'];

                $leaveTypeName = !empty($leave->leaveType) ? $leave->leaveType->title : '';

                // Replace placeholders in Body
                $body = str_replace('{leave_status_name}', $employee->name, $body);
                $body = str_replace('{leave_status}', $request->status, $body);
                $body = str_replace('{leave_reason}', $leave->leave_reason, $body);
                $body = str_replace('{leave_type}', $leaveTypeName, $body);
                $body = str_replace('{leave_start_date}', $leave->start_date, $body);
                $body = str_replace('{leave_end_date}', $leave->end_date, $body);
                $body = str_replace('{total_days}', $leave->total_leave_days, $body);
                $body = str_replace('{app_name}', env('APP_NAME'), $body);

                // Replace placeholders in Subject
                $subject = str_replace('{leave_status_name}', $employee->name, $subject);
                $subject = str_replace('{leave_status}', $request->status, $subject);
                $subject = str_replace('{leave_reason}', $leave->leave_reason, $subject);
                $subject = str_replace('{leave_type}', $leaveTypeName, $subject);
                $subject = str_replace('{leave_start_date}', $leave->start_date, $subject);
                $subject = str_replace('{leave_end_date}', $leave->end_date, $subject);
                $subject = str_replace('{total_days}', $leave->total_leave_days, $subject);
                $subject = str_replace('{app_name}', env('APP_NAME'), $subject);

                // We can construct a dummy object to pass to CommonEmailTemplate
                $dummyTemplate = new \stdClass();
                $dummyTemplate->subject = $subject;
                $dummyTemplate->content = '<div style="font-size: 14px; font-family: \'Open Sans\', sans-serif; color: #333; line-height: 1.6;">' . nl2br($body) . '</div>';

                try {
                    $mailSettings = Utility::getSMTPDetails(\Auth::user()->creatorId());
                    if ($mailSettings) {
                        \Mail::to([$employee->email])->send(new \App\Mail\CommonEmailTemplate($dummyTemplate, $mailSettings, $employee->email));
                        $resp = ['is_success' => true];
                    } else {
                        $resp = ['is_success' => false, 'error' => 'SMTP details not found'];
                    }
                } catch (\Exception $e) {
                    $resp = ['is_success' => false, 'error' => $e->getMessage()];
                }
            } else {
                $resp = Utility::sendEmailTemplate('leave_status', [$employee->email], $uArr);
            }
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'is_success' => true,
                    'status' => $request->status,
                    'id' => $leave->id,
                    'message' => __('Leave status successfully updated.')
                ]);
            }
            return redirect()->route('leave.index')->with('success', __('Leave status successfully updated.') . ((!empty($resp) && $resp['is_success'] == false && !empty($resp['error'])) ? '<br> <span class="text-danger">' . $resp['error'] . '</span>' : ''));
        }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'is_success' => true,
                    'status' => $request->status,
                    'id' => $leave->id,
                    'message' => __('Leave status successfully updated.')
                ]);
            }
        return redirect()->route('leave.index')->with('success', __('Leave status successfully updated.'));
    }
    public function saveCustomEmail(Request $request)
    {
        $user = \Auth::user();
        if ($user->type == 'company') {
            $post = [
                'custom_leave_approve_subject' => $request->subject,
                'custom_leave_approve_body' => $request->body,
            ];
            foreach ($post as $key => $data) {
                \DB::insert(
                    'insert into settings (`value`, `name`,`created_by`) values (?, ?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`) ', [
                        $data,
                        $key,
                        $user->creatorId(),
                    ]
                );
            }
            return redirect()->back()->with('success', __('Custom email template saved successfully.'));
        }
        return redirect()->back()->with('error', __('Permission denied.'));
    }

    public function getLeaveBalanceForEmployee($employeeId, $leaveTypeId)
    {
        $employee = Employee::find($employeeId);
        $leaveType = LeaveType::find($leaveTypeId);
        
        if (!$employee || !$leaveType) {
            return response()->json(['error' => 'Employee or leave type not found'], 404);
        }

        if (strtolower(trim($leaveType->title)) === 'comp-off') {
            $availableDays = self::getCompOffBalance($employeeId);
            return response()->json([
                'allocated_days' => self::getCompOffEarned($employeeId),
                'available_days' => max(0, $availableDays),
                'is_unlimited' => false,
                'employee_type' => $employee->employee_type,
                'confirm_of_employment' => $employee->confirm_of_employment
            ]);
        }
        $leaveBalances = $this->leaveAllocationService->getCurrentLeaveBalances($employeeId);
        $leaveTypeName = strtolower(trim($leaveType->title));
        
        if (isset($leaveBalances[$leaveTypeName])) {
            $balance = $leaveBalances[$leaveTypeName];
            $allocatedDays = $balance['total_allocated'];
            $availableDays = $balance['available'];
        } else {
            // Fallback
            $allocatedDays = $this->getAllocatedDaysForEmployee($employee, $leaveType);
            
            // Calculate current balance (simplified fallback)
            $currentYear = date('Y');
            $currentMonthNum = date('m');
            $monthStart = $currentYear . '-' . $currentMonthNum . '-01';
            $monthEnd = $currentYear . '-' . $currentMonthNum . '-' . date('t', strtotime($monthStart));
            
            if ($leaveType->type == 'monthly') {
                $usedThisMonth = LocalLeave::where('employee_id', $employeeId)
                    ->where('leave_type_id', $leaveTypeId)
                    ->where('status', 'Approved')
                    ->where(function($query) use ($monthStart, $monthEnd) {
                        $query->where(function($subQuery) use ($monthStart, $monthEnd) {
                            $subQuery->where('start_date', '>=', $monthStart)
                                   ->where('end_date', '<=', $monthEnd);
                        })->orWhere(function($subQuery) use ($monthStart, $monthEnd) {
                            $subQuery->where('start_date', '>=', $monthStart)
                                   ->where('start_date', '<=', $monthEnd)
                                   ->where('end_date', '>', $monthEnd);
                        })->orWhere(function($subQuery) use ($monthStart, $monthEnd) {
                            $subQuery->where('start_date', '<', $monthStart)
                                   ->where('end_date', '>=', $monthStart)
                                   ->where('end_date', '<=', $monthEnd);
                        });
                    })
                    ->sum('total_leave_days');
                
                $availableDays = $allocatedDays - $usedThisMonth;
            } else {
                $date = Utility::AnnualLeaveCycle();
                $totalUsed = LocalLeave::where('employee_id', $employeeId)
                    ->where('leave_type_id', $leaveTypeId)
                    ->where('status', 'Approved')
                    ->whereBetween('created_at', [$date['start_date'], $date['end_date']])
                    ->sum('total_leave_days');
                
                $availableDays = $allocatedDays - $totalUsed;
            }
        }
        
        return response()->json([
            'allocated_days' => $allocatedDays,
            'available_days' => max(0, $availableDays),
            'is_unlimited' => $leaveType->is_unlimited,
            'employee_type' => $employee->employee_type,
            'confirm_of_employment' => $employee->confirm_of_employment
        ]);
    }

    public function getLeaveTypesForEmployee($employeeId)
    {
        $employee = Employee::find($employeeId);
        if (!$employee) {
            return response()->json(['error' => 'Employee not found'], 404);
        }
        
        // Ensure Comp-Off leave type exists
        self::getOrCreateCompOffLeaveType(\Auth::user()->creatorId());

        $leavetypes = LeaveType::where('created_by', '=', \Auth::user()->creatorId())->get();
        
        // Filter leave types based on employee type
        if ($employee) {
            // Get employee type identifier
            $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
            
            // Filter leave types based on eligible_employee_types
            $leavetypes = $leavetypes->filter(function($leaveType) use ($employeeTypeIdentifier) {
                // If no eligible_employee_types set, show to all (backward compatibility)
                if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types)) {
                    return true;
                }
                
                // Check if employee's type identifier is in the eligible list
                return in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types);
            });

            // Dynamic Comp-Off Balance checking
            $compOffBalance = self::getCompOffBalance($employeeId);
            $leaveBalances = $this->leaveAllocationService->getCurrentLeaveBalances($employeeId);

            $leavetypes = $leavetypes->filter(function($leaveType) use ($compOffBalance) {
                if (strtolower(trim($leaveType->title)) === 'comp-off') {
                    return $compOffBalance > 0;
                }
                return true;
            })->map(function($leaveType) use ($compOffBalance, $employee, $leaveBalances) {
                $leaveTypeName = strtolower(trim($leaveType->title));
                if ($leaveTypeName === 'comp-off') {
                    $leaveType->days = $compOffBalance;
                } else {
                    if (isset($leaveBalances[$leaveTypeName])) {
                        $leaveType->days = $leaveBalances[$leaveTypeName]['total_allocated'];
                    } else {
                        $leaveType->days = $this->getAllocatedDaysForEmployee($employee, $leaveType);
                    }
                }
                return $leaveType;
            });
        }
        
        return response()->json($leavetypes->values());
    }

    public function jsoncount(Request $request)
    {
        $date = Utility::AnnualLeaveCycle();
        
        // Start with base query
        $query = LeaveType::select(\DB::raw('COALESCE(SUM(leaves.total_leave_days),0) AS total_leave, leave_types.title, leave_types.days,leave_types.id'))
            ->leftjoin(
                'leaves',
                function ($join) use ($request, $date) {
                    $join->on('leaves.leave_type_id', '=', 'leave_types.id');
                    $join->where('leaves.employee_id', '=', $request->employee_id);
                    $join->where('leaves.status', '=', 'Approved');
                    $join->whereBetween('leaves.created_at', [$date['start_date'],$date['end_date']]);
                }
            )->where('leave_types.created_by', '=', \Auth::user()->creatorId())->groupBy('leave_types.id');
        
        // Get leave types and apply employee filtering if needed
        $leaveTypes = LeaveType::where('created_by', '=', \Auth::user()->creatorId())->get();
        
        // Filter leave types based on employee type for employee users
        if (Auth::user()->type == 'employee') {
            $employee = Employee::where('user_id', '=', \Auth::user()->id)->first();
            if ($employee && $employee->id == $request->employee_id) {
                // Get employee type identifier
                $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
                
                // Filter leave types based on eligible_employee_types
                $eligibleLeaveTypeIds = $leaveTypes->filter(function($leaveType) use ($employeeTypeIdentifier) {
                    // If no eligible_employee_types set, show to all (backward compatibility)
                    if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types)) {
                        return true;
                    }
                    
                    // Check if employee's type identifier is in the eligible list
                    return in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types);
                })->pluck('id')->toArray();
                
                // Apply filtering to the main query
                if (!empty($eligibleLeaveTypeIds)) {
                    $query->whereIn('leave_types.id', $eligibleLeaveTypeIds);
                }
            }
        }
        
        $leave_counts = $query->get();

        if (!empty($request->employee_id)) {
            $empForCount = Employee::find($request->employee_id);
            if ($empForCount) {
                $liveBalances = $this->leaveAllocationService->getCurrentLeaveBalances($empForCount->id);
                foreach ($leave_counts as $lc) {
                    $ltKey = strtolower(trim($lc->title));
                    if (isset($liveBalances[$ltKey])) {
                        $lc->days = round((float) $liveBalances[$ltKey]['total_allocated'], 2);
                        $lc->total_leave = round((float) $liveBalances[$ltKey]['total_used'], 2);
                    }
                }
            }
        }

        return $leave_counts;
    }

    public function calender(Request $request)
    {
        $created_by = \Auth::user()->creatorId();
        $Meetings = LocalLeave::where('created_by', $created_by)->get();

        $today_date = date('m');
        $current_month_event = LocalLeave::select('id', 'start_date', 'employee_id', 'created_at')->whereRaw('MONTH(start_date)=' . $today_date)->get();

        $arrMeeting = [];

        foreach ($Meetings as $meeting) {
            $arr['id']        = $meeting['id'];
            $arr['employee_id']     = $meeting['employee_id'];
            // $arr['leave_type_id']     = date('Y-m-d', strtotime($meeting['start_date']));
        }

        $leaves = LocalLeave::where('created_by', '=', \Auth::user()->creatorId())->get();
        if (\Auth::user()->type == 'employee') {
            $user     = \Auth::user();
            $employee = Employee::where('user_id', '=', $user->id)->first();
            $leaves   = LocalLeave::where('employee_id', '=', $employee->id)->get();
        } else {
            $leaves = LocalLeave::where('created_by', '=', \Auth::user()->creatorId())->get();
        }

        return view('leave.calender', compact('leaves'));
    }

    public function get_leave_data(Request $request)
    {
        $arrayJson = [];
        if ($request->get('calender_type') == 'google_calender') {
            $type = 'leave';
            $arrayJson =  Utility::getCalendarData($type);
        } else {
            $data = LocalLeave::where('created_by', \Auth::user()->creatorId())->get();

            foreach ($data as $val) {
                $end_date = date_create($val->end_date);
                date_add($end_date, date_interval_create_from_date_string("1 days"));
                $arrayJson[] = [
                    "id" => $val->id,
                    "title" => !empty(\Auth::user()->getLeaveType($val->leave_type_id)) ? \Auth::user()->getLeaveType($val->leave_type_id)->title : '',
                    "start" => $val->start_date,
                    "end" => date_format($end_date, "Y-m-d H:i:s"),
                    "className" => $val->color,
                    "textColor" => '#FFF',
                    "allDay" => true,
                    "url" => route('leave.action', $val['id']),
                ];
            }
        }

        return $arrayJson;
    }

    /**
     * Calculate leave days between two dates (inclusive of both start and end date).
     * Counts all calendar days including weekends, since employees can take leave on any day.
     *
     * @param string $startDate
     * @param string $endDate
     * @return int
     */
    private function calculateBusinessDays($startDate, $endDate)
    {
        $start = new \DateTime($startDate);
        $end   = new \DateTime($endDate);

        $end->add(new \DateInterval('P1D')); // Include end date
        $period = new \DatePeriod($start, new \DateInterval('P1D'), $end);

        $days = 0;
        foreach ($period as $date) {
            $dayOfWeek = (int)$date->format('N'); // 1 (Mon) to 7 (Sun)
            $dayOfMonth = (int)$date->format('j'); // 1 to 31

            // Check if it is the 2nd week of the month (dates 8 to 14)
            $isSecondWeek = ($dayOfMonth >= 8 && $dayOfMonth <= 14);
            
            // Check if it is the 4th week of the month (dates 22 to 28)
            $isFourthWeek = ($dayOfMonth >= 22 && $dayOfMonth <= 28);

            // All Sundays are week-offs
            if ($dayOfWeek === 7) {
                continue;
            }

            // 2nd and 4th Saturdays are week-offs
            if ($dayOfWeek === 6 && ($isSecondWeek || $isFourthWeek)) {
                continue;
            }

            $days++;
        }

        return max(1, $days);
    }

    public function carryforwardIndex(Request $request)
    {
        $user = \Auth::user();
        
        $canViewAll = $user->type == 'company' || $user->can('Manage Leave');
        $canViewOwn = true;
        
        if (!$canViewAll && !$canViewOwn) {
            return redirect()->back()->with('error', __('Permission denied.'));
        }

        if ($canViewAll) {
            $currentYear = date('Y');
            $employees = Employee::where('created_by', \Auth::user()->creatorId())
                ->whereNotIn('id', function($query) {
                    $query->select('employee_id')->from('terminations');
                })
                ->get();
            
            $selectedEmployeeId = $request->get('employee_id');
            $employeeData = null;
            
            if ($selectedEmployeeId) {
                $selectedEmployee = Employee::find($selectedEmployeeId);
                $now = now();
                
                $currentYearMonth = date('Y-m');
                // Fetch leave balances for the selected employee for the current year up to current month
                $balances = \App\Models\CarryForwardBalance::with('leaveType')
                    ->where('employee_id', $selectedEmployeeId)
                    ->where('period_type', 'monthly')
                    ->whereHas('leaveType', function($q) {
                        $q->where('carry_forward_enabled', 1);
                    })
                    ->where(function($query) use ($currentYear, $currentYearMonth) {
                        $query->where('month', 'like', $currentYear.'%')
                              ->where('month', '<=', $currentYearMonth);
                    })
                    ->orderBy('month', 'asc')
                    ->get();
                    
                $employeeData = [];
                foreach ($balances as $balance) {
                    $leaveTitle = $balance->leaveType ? $balance->leaveType->title : 'Unknown';
                    
                    if (!isset($employeeData[$leaveTitle])) {
                        $employeeData[$leaveTitle] = [];
                    }
                    
                    $monthNum = (int)date('m', strtotime($balance->month . '-01'));
                    $employeeData[$leaveTitle][] = [
                        'month' => date('F', mktime(0, 0, 0, $monthNum, 10)),
                        'opening_balance' => $balance->carried_forward_days + $balance->extra_days,
                        'allocated' => $balance->allocated_days,
                        'used' => $balance->used_days,
                        'available' => $balance->remaining_days,
                    ];
                }
            }
                
            return view('leave.carryforward', compact('employees', 'selectedEmployeeId', 'employeeData', 'currentYear', 'canViewAll'));
        } else {
            // Self-service logic for own view
            $currentYear = date('Y');
            $employee = Employee::where('user_id', $user->id)->first();
            
            if (!$employee) {
                return redirect()->back()->with('error', __('Employee profile not found.'));
            }
            
            $selectedEmployeeId = $employee->id;
            $now = now();

            $currentYearMonth = date('Y-m');
            $balances = \App\Models\CarryForwardBalance::with('leaveType')
                ->where('employee_id', $selectedEmployeeId)
                ->where('period_type', 'monthly')
                ->whereHas('leaveType', function($q) {
                    $q->where('carry_forward_enabled', 1);
                })
                ->where(function($query) use ($currentYear, $currentYearMonth) {
                    $query->where('month', 'like', $currentYear.'%')
                          ->where('month', '<=', $currentYearMonth);
                })
                ->orderBy('month', 'asc')
                ->get();
                
            $employeeData = [];
            foreach ($balances as $balance) {
                $leaveTitle = $balance->leaveType ? $balance->leaveType->title : 'Unknown';
                
                if (!isset($employeeData[$leaveTitle])) {
                    $employeeData[$leaveTitle] = [];
                }
                
                $monthNum = (int)date('m', strtotime($balance->month . '-01'));
                $employeeData[$leaveTitle][] = [
                    'month' => date('F', mktime(0, 0, 0, $monthNum, 10)),
                    'opening_balance' => $balance->carried_forward_days + $balance->extra_days,
                    'allocated' => $balance->allocated_days,
                    'used' => $balance->used_days,
                    'available' => $balance->remaining_days,
                ];
            }
            
            $employees = []; // Not needed for self view, but compact needs it or we can just pass empty array
            
            return view('leave.carryforward', compact('employees', 'selectedEmployeeId', 'employeeData', 'currentYear', 'canViewAll'));
        }
    }

    /**
     * Display comprehensive leave details for all employees categorized by type
     */
    public function leaveDetails(Request $request)
    {
        if (\Auth::user()->can('Manage Leave')) {
            $selectedMonth = $request->get('month', date('Y-m'));
            $monthStart = $selectedMonth . '-01';
            $monthEnd = $selectedMonth . '-' . date('t', strtotime($monthStart));
            
            // Get search keyword
            $search = $request->get('search');

            // Get all employees for the current company
            $query = Employee::where('created_by', \Auth::user()->creatorId());
            
            if (!empty($search)) {
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                      ->orWhere('email', 'like', '%' . $search . '%');
                });
            }
            
            $employees = $query->get();
            
            // Get all leave types
            $leaveTypes = LeaveType::where('created_by', \Auth::user()->creatorId())->get();
            
            // Categorize employees by type
            $contractConfirmEmployees = $employees->filter(function($employee) {
                return ($employee->employee_type === 'Contract' || $employee->employee_type === 'Consultant') && $employee->confirm_of_employment;
            });
            
            $contractNotConfirmEmployees = $employees->filter(function($employee) {
                return ($employee->employee_type === 'Contract' || $employee->employee_type === 'Consultant') && !$employee->confirm_of_employment;
            });
            
            $payrollEmployees = $employees->filter(function($employee) {
                return $employee->employee_type === 'Payroll';
            });
            
            // Calculate leave details for each category
            $leaveDetails = [
                'contract_confirm' => $this->calculateCategoryLeaveDetails($contractConfirmEmployees, $leaveTypes, $monthStart, $monthEnd),
                'contract_not_confirm' => $this->calculateCategoryLeaveDetails($contractNotConfirmEmployees, $leaveTypes, $monthStart, $monthEnd),
                'payroll' => $this->calculateCategoryLeaveDetails($payrollEmployees, $leaveTypes, $monthStart, $monthEnd)
            ];
            
            // Calculate monthly summary
            $monthlySummary = $this->calculateMonthlySummary($employees, $selectedMonth);
            
            return view('leave.leave_details', compact(
                'leaveDetails', 
                'contractConfirmEmployees', 
                'contractNotConfirmEmployees', 
                'payrollEmployees',
                'leaveTypes',
                'selectedMonth',
                'monthlySummary'
            ));
        } else {
            return redirect()->back()->with('error', __('Permission denied.'));
        }
    }
    
    /**
     * Calculate leave details for a specific employee category
     */
    private function calculateCategoryLeaveDetails($employees, $leaveTypes, $monthStart, $monthEnd)
    {
        $categoryDetails = [];
        
        foreach ($employees as $employee) {
            $employeeDetails = [
                'employee' => $employee,
                'leave_balances' => []
            ];
            
            foreach ($leaveTypes as $leaveType) {
                // Get employee type identifier for eligibility checking
                $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
                
                // Check if this leave type is eligible for this employee
                if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types) || 
                    in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types)) {
                    
                    // Calculate leave balance for this employee and leave type
                    $balance = $this->calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd);
                    $employeeDetails['leave_balances'][$leaveType->id] = $balance;
                }
            }
            
            $categoryDetails[] = $employeeDetails;
        }
        
        return $categoryDetails;
    }
    
    /**
     * Calculate leave balance for a specific employee and leave type
     */
    private function calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd)
    {
        $currentMonth = date('Y-m', strtotime($monthStart));
        $currentYear = date('Y', strtotime($monthStart));
        $yearStart = $currentYear . '-01-01';

        // All leaves reset prior to October 2026: if selected month is before 2026-10, everything is 0
        if (strtotime($monthStart) < strtotime('2026-10-01')) {
            return [
                'leave_type' => $leaveType,
                'allocated_days' => 0,
                'carried_forward_days' => 0,
                'used_days' => 0,
                'used_this_month' => 0,
                'remaining_days' => 0,
                'is_unlimited' => $leaveType->is_unlimited
            ];
        }

        // Get allocated days based on employee type
        if (strtolower(trim($leaveType->title)) === 'comp-off') {
            $allocatedDays = self::getCompOffBaseEarned($employee->id);
        } else {
            $allocatedDays = $this->getAllocatedDaysForEmployee($employee, $leaveType);
        }

        // Helper closure to calculate actual leave days respecting half-day duration
        $sumLeaveDays = function($query) {
            $leaves = $query->get(['total_leave_days', 'leave_duration']);
            $total = 0;
            foreach ($leaves as $l) {
                if ($l->leave_duration === 'half_day') {
                    $total += 0.5;
                } else {
                    $total += (float)$l->total_leave_days;
                }
            }
            return $total;
        };

        // Calculate used days in the selected month
        $monthQuery = LocalLeave::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('status', 'Approved')
            ->where(function($query) use ($monthStart, $monthEnd) {
                $query->where(function($subQuery) use ($monthStart, $monthEnd) {
                    $subQuery->where('start_date', '>=', $monthStart)
                           ->where('end_date', '<=', $monthEnd);
                })->orWhere(function($subQuery) use ($monthStart, $monthEnd) {
                    $subQuery->where('start_date', '>=', $monthStart)
                           ->where('start_date', '<=', $monthEnd)
                           ->where('end_date', '>', $monthEnd);
                })->orWhere(function($subQuery) use ($monthStart, $monthEnd) {
                    $subQuery->where('start_date', '<', $monthStart)
                           ->where('end_date', '>=', $monthStart)
                           ->where('end_date', '<=', $monthEnd);
                });
            });
        $usedDaysThisMonth = $sumLeaveDays($monthQuery);
        
        // Calculate carried forward days for monthly leave types
        $carriedForwardDays = 0;
        $extraDays = 0;

        if ($leaveType->type == 'monthly' && $leaveType->carry_forward_enabled) {
            $previousMonth = date('Y-m', strtotime($monthStart . ' -1 month'));
            $carriedForwardDays = CarryForwardBalance::calculateCarryForward($employee->id, $leaveType->id, $previousMonth);
        }

        // Get extra days & used_days_adjustment
        $periodToQuery = $leaveType->type === 'yearly' ? 'yearly' : 'monthly';
        $monthToQuery = $leaveType->type === 'yearly' ? $currentYear : $currentMonth;
        
        $currentBalance = \App\Models\CarryForwardBalance::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('month', $monthToQuery)
            ->where('period_type', $periodToQuery)
            ->first();
            
        // Fallback for custom allocations that might have been saved as 'monthly' for a 'yearly' leave type
        if (!$currentBalance && $leaveType->type === 'yearly') {
            $currentBalance = \App\Models\CarryForwardBalance::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('month', 'like', $currentYear . '%')
                ->where('extra_days', '!=', 0)
                ->first();
        }
            
        $usedAdjustment = 0;
        if ($currentBalance) {
            $extraDays = (float)$currentBalance->extra_days;
            if (CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
                $usedAdjustment = (float) ($currentBalance->used_days_adjustment ?? 0);
            }
        }
        
        // Starting point for yearly calculation is 2026-10-01
        $effectiveYearStart = max($yearStart, '2026-10-01');

        if ($leaveType->is_unlimited) {
            $remainingDays = -1; // Unlimited
            $rawUsedDays = $usedDaysThisMonth;
            $usedDays = max(0, $rawUsedDays + $usedAdjustment);
            $effectiveUsedThisMonth = $usedDays;
        } elseif ($leaveType->type === 'yearly') {
            // For yearly leave types, calculate cumulative used days up to selected month end from 2026-10-01
            $yearQuery = LocalLeave::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('status', 'Approved')
                ->where(function($query) use ($effectiveYearStart, $monthEnd) {
                    $query->where(function($subQuery) use ($effectiveYearStart, $monthEnd) {
                        $subQuery->where('start_date', '>=', $effectiveYearStart)
                               ->where('end_date', '<=', $monthEnd);
                    })->orWhere(function($subQuery) use ($effectiveYearStart, $monthEnd) {
                        $subQuery->where('start_date', '>=', $effectiveYearStart)
                               ->where('start_date', '<=', $monthEnd)
                               ->where('end_date', '>', $monthEnd);
                    })->orWhere(function($subQuery) use ($effectiveYearStart, $monthEnd) {
                        $subQuery->where('start_date', '<', $effectiveYearStart)
                               ->where('end_date', '>=', $effectiveYearStart)
                               ->where('end_date', '<=', $monthEnd);
                    });
                });
            $ytdUsedDays = $sumLeaveDays($yearQuery);

            $rawUsedDays = $ytdUsedDays;
            $usedDays = max(0, $rawUsedDays + $usedAdjustment);
            $effectiveUsedThisMonth = $usedAdjustment > 0
                ? ($usedDaysThisMonth + $usedAdjustment)
                : min($usedDays, $usedDaysThisMonth);
            $remainingDays = ($allocatedDays + $extraDays) - $usedDays;
        } else {
            // Monthly leave types
            $rawUsedDays = $usedDaysThisMonth;
            $usedDays = max(0, $rawUsedDays + $usedAdjustment);
            $effectiveUsedThisMonth = $usedDays;
            $remainingDays = ($allocatedDays + $carriedForwardDays + $extraDays) - $usedDays;
        }
        
        return [
            'leave_type' => $leaveType,
            'base_allocated_days' => round((float) $allocatedDays, 2),
            'extra_days' => round((float) $extraDays, 2),
            'allocated_days' => round((float) max(0, $allocatedDays + $extraDays), 2),
            'carried_forward_days' => round((float) $carriedForwardDays, 2),
            'raw_used_days' => round((float) $rawUsedDays, 2),
            'used_days_adjustment' => round((float) $usedAdjustment, 2),
            'used_days' => round((float) $usedDays, 2),
            'used_this_month' => round((float) $effectiveUsedThisMonth, 2),
            'remaining_days' => round((float) max(0, $remainingDays), 2),
            'is_unlimited' => $leaveType->is_unlimited
        ];
    }

    /**
     * Inline AJAX update for Allocated Days, Used Days, or Remaining Days from /leave-details
     */
    public function updateLeaveDetailBalance(Request $request)
    {
        if (\Auth::user()->type === 'employee' || !\Auth::user()->can('Manage Leave')) {
            return response()->json([
                'status' => 'error',
                'message' => __('Permission denied.')
            ], 403);
        }

        $validator = \Validator::make($request->all(), [
            'employee_id'   => 'required|integer|exists:employees,id',
            'leave_type_id' => 'required|integer|exists:leave_types,id',
            'month'         => 'required|date_format:Y-m',
            'field'         => 'required|in:allocated,used,remaining',
            'value'         => [
                'required',
                'numeric',
                'min:0',
                'max:999',
                function ($attribute, $value, $fail) {
                    $num = (float) $value;
                    if (abs(($num * 4) - round($num * 4)) > 0.0001) {
                        $fail(__('Only whole numbers or .25, .5, .75 leave values are allowed (e.g. 0, 0.5, 1, 1.25, 1.5, 1.75, 2).'));
                    }
                },
            ],
            'search'        => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first()
            ], 422);
        }

        $selectedMonth = $request->input('month');
        $monthStart = $selectedMonth . '-01';
        $monthEnd = $selectedMonth . '-' . date('t', strtotime($monthStart));
        $currentYear = date('Y', strtotime($monthStart));

        if (strtotime($monthStart) < strtotime('2026-10-01')) {
            return response()->json([
                'status' => 'error',
                'message' => __('Leaves prior to October 2026 are reset to 0 and cannot be edited.')
            ], 422);
        }

        $creatorId = \Auth::user()->creatorId();
        $employee = Employee::where('id', $request->input('employee_id'))
            ->where('created_by', $creatorId)
            ->first();
        $leaveType = LeaveType::where('id', $request->input('leave_type_id'))
            ->where('created_by', $creatorId)
            ->first();

        if (!$employee || !$leaveType) {
            return response()->json([
                'status' => 'error',
                'message' => __('Employee or Leave Type not found.')
            ], 404);
        }

        $field = $request->input('field');

        if ($leaveType->is_unlimited && $field !== 'used') {
            return response()->json([
                'status' => 'error',
                'message' => __('Unlimited leave types cannot be edited.')
            ], 422);
        }

        if ($field === 'used' && !CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
            return response()->json([
                'status' => 'error',
                'message' => __('Database migration pending: used_days_adjustment column is missing.')
            ], 422);
        }

        $currentCalc = $this->calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd);
        $baseAllocated = (float) ($currentCalc['base_allocated_days'] ?? 0);
        $currentExtraDays = (float) ($currentCalc['extra_days'] ?? 0);
        $carriedForwardDays = (float) ($currentCalc['carried_forward_days'] ?? 0);
        $rawUsedDays = (float) ($currentCalc['raw_used_days'] ?? 0);
        $usedDays = (float) ($currentCalc['used_days'] ?? 0);

        $targetValue = round((float) $request->input('value'), 2);

        $newExtraDays = $currentExtraDays;
        $newUsedAdjustment = (float) ($currentCalc['used_days_adjustment'] ?? 0);
        $effectiveUsedForSave = $usedDays;

        if ($field === 'allocated') {
            $newExtraDays = round($targetValue - $baseAllocated, 2);
        } elseif ($field === 'used') {
            $newUsedAdjustment = round($targetValue - $rawUsedDays, 2);
            $effectiveUsedForSave = $targetValue;
        } else {
            // field === 'remaining': Remaining = (baseAllocated + newExtraDays + carriedForwardDays) - usedDays
            $newExtraDays = round($targetValue + $usedDays - $baseAllocated - $carriedForwardDays, 2);
        }

        if ($leaveType->type === 'yearly') {
            $cfb = CarryForwardBalance::getOrCreateBalance($employee->id, $leaveType->id, $currentYear, 'yearly');
            $cfb->carried_forward_days = 0;
            $cfb->allocated_days = $baseAllocated;
            $cfb->extra_days = $newExtraDays;
            $cfb->used_days = $effectiveUsedForSave;
            if (CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
                $cfb->used_days_adjustment = $newUsedAdjustment;
            }
            $cfb->remaining_days = $leaveType->is_unlimited ? 0 : max(0, ($baseAllocated + $newExtraDays) - $effectiveUsedForSave);
            $cfb->save();

            // Clear any legacy monthly extra_days rows for this yearly leave type so fallbacks stay consistent
            CarryForwardBalance::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('period_type', 'monthly')
                ->where('month', 'like', $currentYear . '%')
                ->update(['extra_days' => 0]);
        } else {
            $cfb = CarryForwardBalance::getOrCreateBalance($employee->id, $leaveType->id, $selectedMonth, 'monthly');
            $cfb->carried_forward_days = $carriedForwardDays;
            $cfb->allocated_days = $baseAllocated;
            $cfb->extra_days = $newExtraDays;
            $cfb->used_days = $effectiveUsedForSave;
            if (CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
                $cfb->used_days_adjustment = $newUsedAdjustment;
            }
            $cfb->remaining_days = max(0, ($baseAllocated + $carriedForwardDays + $newExtraDays) - $effectiveUsedForSave);
            $cfb->save();

            // Cascade carry-forward update to any subsequent existing monthly records
            if ($leaveType->carry_forward_enabled) {
                $futureBalances = CarryForwardBalance::where('employee_id', $employee->id)
                    ->where('leave_type_id', $leaveType->id)
                    ->where('period_type', 'monthly')
                    ->where('month', '>', $selectedMonth)
                    ->orderBy('month', 'asc')
                    ->get();

                foreach ($futureBalances as $fb) {
                    $prevMonth = date('Y-m', strtotime($fb->month . '-01 -1 month'));
                    $fbCarried = CarryForwardBalance::calculateCarryForward($employee->id, $leaveType->id, $prevMonth);
                    $fb->carried_forward_days = $fbCarried;
                    $fb->remaining_days = max(0, ((float) $fb->allocated_days + $fbCarried + (float) $fb->extra_days) - (float) $fb->used_days);
                    $fb->save();
                }
            }
        }

        $updatedBalance = $this->calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd);

        // Recalculate summary cards for the page (respecting optional search query)
        $empQuery = Employee::where('created_by', $creatorId);
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $empQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%');
            });
        }
        $summary = $this->calculateMonthlySummary($empQuery->get(), $selectedMonth);

        return response()->json([
            'status'               => 'success',
            'message'              => __('Leave balance updated successfully.'),
            'allocated_days'       => round((float) $updatedBalance['allocated_days'], 2),
            'remaining_days'       => round((float) $updatedBalance['remaining_days'], 2),
            'carried_forward_days' => round((float) $updatedBalance['carried_forward_days'], 2),
            'raw_used_days'        => round((float) $updatedBalance['raw_used_days'], 2),
            'used_days_adjustment' => round((float) $updatedBalance['used_days_adjustment'], 2),
            'used_days'            => round((float) $updatedBalance['used_days'], 2),
            'used_this_month'      => round((float) $updatedBalance['used_this_month'], 2),
            'is_unlimited'         => (bool) $updatedBalance['is_unlimited'],
            'summary'              => $summary,
        ]);
    }

    /**
     * Build the Used Leaves breakdown payload (balances + approved entries) for /leave-details
     */
    private function buildBreakdownPayload(Employee $employee, LeaveType $leaveType, string $selectedMonth, string $search = '', bool $includeSummary = false): array
    {
        $monthStart = $selectedMonth . '-01';
        $monthEnd = $selectedMonth . '-' . date('t', strtotime($monthStart));
        $currentYear = date('Y', strtotime($monthStart));

        $bal = $this->calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd);

        $entries = [];
        if (strtotime($monthStart) >= strtotime('2026-10-01')) {
            $rangeStart = (!$leaveType->is_unlimited && $leaveType->type === 'yearly')
                ? max($currentYear . '-01-01', '2026-10-01')
                : $monthStart;

            $leaveRecords = LocalLeave::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('status', 'Approved')
                ->where(function ($query) use ($rangeStart, $monthEnd) {
                    $query->where(function ($subQuery) use ($rangeStart, $monthEnd) {
                        $subQuery->where('start_date', '>=', $rangeStart)
                                 ->where('end_date', '<=', $monthEnd);
                    })->orWhere(function ($subQuery) use ($rangeStart, $monthEnd) {
                        $subQuery->where('start_date', '>=', $rangeStart)
                                 ->where('start_date', '<=', $monthEnd)
                                 ->where('end_date', '>', $monthEnd);
                    })->orWhere(function ($subQuery) use ($rangeStart, $monthEnd) {
                        $subQuery->where('start_date', '<', $rangeStart)
                                 ->where('end_date', '>=', $rangeStart)
                                 ->where('end_date', '<=', $monthEnd);
                    });
                })
                ->orderBy('start_date', 'desc')
                ->orderBy('id', 'desc')
                ->get();

            foreach ($leaveRecords as $lr) {
                $days = ($lr->leave_duration === 'half_day') ? 0.5 : (float) $lr->total_leave_days;
                $durationLabel = ($lr->leave_duration === 'half_day')
                    ? ('Half Day' . ($lr->half_day_type ? ' (' . ucwords(str_replace('_', ' ', $lr->half_day_type)) . ')' : ''))
                    : 'Full Day';

                $entries[] = [
                    'id'             => $lr->id,
                    'applied_on'     => $lr->applied_on ? date('d M Y', strtotime($lr->applied_on)) : '—',
                    'start_date'     => date('d M Y', strtotime($lr->start_date)),
                    'end_date'       => date('d M Y', strtotime($lr->end_date)),
                    'start_date_raw' => date('Y-m-d', strtotime($lr->start_date)),
                    'end_date_raw'   => date('Y-m-d', strtotime($lr->end_date)),
                    'leave_duration' => $lr->leave_duration ?: 'full_day',
                    'half_day_type'  => $lr->half_day_type,
                    'days'           => round($days, 2),
                    'duration'       => $durationLabel,
                    'reason'         => $lr->leave_reason ?: '—',
                    'status'         => $lr->status,
                ];
            }
        }

        $periodLabel = (!$leaveType->is_unlimited && $leaveType->type === 'yearly')
            ? (date('M Y', strtotime(max($currentYear . '-01-01', '2026-10-01'))) . ' – ' . date('M Y', strtotime($monthStart)))
            : date('F Y', strtotime($monthStart));

        $payload = [
            'status'               => 'success',
            'employee_name'        => $employee->name,
            'leave_type_title'     => $leaveType->title,
            'leave_type_period'    => $leaveType->is_unlimited ? 'unlimited' : $leaveType->type,
            'period_label'         => $periodLabel,
            'allocated_days'       => round((float) $bal['allocated_days'], 2),
            'carried_forward_days' => round((float) $bal['carried_forward_days'], 2),
            'raw_used_days'        => round((float) ($bal['raw_used_days'] ?? $bal['used_days']), 2),
            'used_days_adjustment' => round((float) ($bal['used_days_adjustment'] ?? 0), 2),
            'used_days'            => round((float) $bal['used_days'], 2),
            'used_this_month'      => round((float) ($bal['used_this_month'] ?? 0), 2),
            'remaining_days'       => round((float) $bal['remaining_days'], 2),
            'is_unlimited'         => (bool) $bal['is_unlimited'],
            'entries'              => $entries,
        ];

        if ($includeSummary) {
            $empQuery = Employee::where('created_by', $employee->created_by);
            $trimmedSearch = trim($search);
            if ($trimmedSearch !== '') {
                $empQuery->where(function ($q) use ($trimmedSearch) {
                    $q->where('name', 'like', '%' . $trimmedSearch . '%')
                      ->orWhere('email', 'like', '%' . $trimmedSearch . '%');
                });
            }
            $payload['summary'] = $this->calculateMonthlySummary($empQuery->get(), $selectedMonth);
        }

        return $payload;
    }

    /**
     * Sync CarryForwardBalance record(s) after adding, updating, or deleting a leave entry
     */
    private function syncCarryForwardBalanceForMonth(Employee $employee, LeaveType $leaveType, string $targetMonth): void
    {
        $monthStart = $targetMonth . '-01';
        if (strtotime($monthStart) < strtotime('2026-10-01')) {
            return;
        }
        $monthEnd = $targetMonth . '-' . date('t', strtotime($monthStart));
        $currentYear = date('Y', strtotime($monthStart));

        $bal = $this->calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd);

        if ($leaveType->type === 'yearly') {
            $cfb = CarryForwardBalance::getOrCreateBalance($employee->id, $leaveType->id, $currentYear, 'yearly');
            $cfb->carried_forward_days = 0;
            $cfb->allocated_days = (float) ($bal['base_allocated_days'] ?? 0);
            $cfb->extra_days = (float) ($bal['extra_days'] ?? 0);
            $cfb->used_days = (float) ($bal['used_days'] ?? 0);
            if (CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
                $cfb->used_days_adjustment = (float) ($bal['used_days_adjustment'] ?? 0);
            }
            $cfb->remaining_days = $leaveType->is_unlimited ? 0 : (float) ($bal['remaining_days'] ?? 0);
            $cfb->save();
            return;
        }

        $cfb = CarryForwardBalance::getOrCreateBalance($employee->id, $leaveType->id, $targetMonth, 'monthly');
        $cfb->carried_forward_days = (float) ($bal['carried_forward_days'] ?? 0);
        $cfb->allocated_days = (float) ($bal['base_allocated_days'] ?? 0);
        $cfb->extra_days = (float) ($bal['extra_days'] ?? 0);
        $cfb->used_days = (float) ($bal['used_days'] ?? 0);
        if (CarryForwardBalance::hasUsedDaysAdjustmentColumn()) {
            $cfb->used_days_adjustment = (float) ($bal['used_days_adjustment'] ?? 0);
        }
        $cfb->remaining_days = $leaveType->is_unlimited ? 0 : (float) ($bal['remaining_days'] ?? 0);
        $cfb->save();

        if ($leaveType->carry_forward_enabled) {
            $futureBalances = CarryForwardBalance::where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('period_type', 'monthly')
                ->where('month', '>', $targetMonth)
                ->orderBy('month', 'asc')
                ->get();

            foreach ($futureBalances as $fb) {
                $prevMonth = date('Y-m', strtotime($fb->month . '-01 -1 month'));
                $fbCarried = CarryForwardBalance::calculateCarryForward($employee->id, $leaveType->id, $prevMonth);
                $fb->carried_forward_days = $fbCarried;
                $fb->remaining_days = max(0, ((float) $fb->allocated_days + $fbCarried + (float) $fb->extra_days) - (float) $fb->used_days);
                $fb->save();
            }
        }
    }

    /**
     * Fetch detailed breakdown of actual Manage Leave entries and manual adjustments for /leave-details
     */
    public function getUsedLeaveBreakdown(Request $request)
    {
        if (!\Auth::user()->can('Manage Leave')) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Permission denied.'),
            ], 403);
        }

        $validator = \Validator::make($request->all(), [
            'employee_id'   => 'required|integer|exists:employees,id',
            'leave_type_id' => 'required|integer|exists:leave_types,id',
            'month'         => 'required|date_format:Y-m',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $creatorId = \Auth::user()->creatorId();
        $employee = Employee::where('id', $request->input('employee_id'))
            ->where('created_by', $creatorId)
            ->first();
        $leaveType = LeaveType::where('id', $request->input('leave_type_id'))
            ->where('created_by', $creatorId)
            ->first();

        if (!$employee || !$leaveType) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Employee or Leave Type not found.'),
            ], 404);
        }

        return response()->json(
            $this->buildBreakdownPayload($employee, $leaveType, $request->input('month'))
        );
    }

    /**
     * Add or update an Approved Manage Leave entry directly from the /leave-details breakdown modal
     */
    public function saveLeaveDetailEntry(Request $request)
    {
        if (\Auth::user()->type === 'employee' || !\Auth::user()->can('Manage Leave')) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Permission denied.'),
            ], 403);
        }

        $validator = \Validator::make($request->all(), [
            'leave_id'         => 'nullable|integer',
            'employee_id'      => 'required|integer|exists:employees,id',
            'leave_type_id'    => 'required|integer|exists:leave_types,id',
            'month'            => 'required|date_format:Y-m',
            'start_date'       => 'required|date',
            'end_date'         => 'required|date|after_or_equal:start_date',
            'total_leave_days' => [
                'required',
                'numeric',
                'min:0.25',
                'max:365',
                function ($attribute, $value, $fail) {
                    $num = (float) $value;
                    if (abs(($num * 4) - round($num * 4)) > 0.0001) {
                        $fail(__('Only whole numbers or .25, .5, .75 leave values are allowed.'));
                    }
                },
            ],
            'half_day_type'    => 'nullable|in:first_half,second_half',
            'leave_reason'     => 'required|string|max:255',
            'search'           => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $selectedMonth = $request->input('month');
        if (strtotime($selectedMonth . '-01') < strtotime('2026-10-01') || strtotime($request->input('start_date')) < strtotime('2026-10-01')) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Leaves prior to October 2026 are reset and cannot be added or modified.'),
            ], 422);
        }

        $creatorId = \Auth::user()->creatorId();
        $employee = Employee::where('id', $request->input('employee_id'))
            ->where('created_by', $creatorId)
            ->first();
        $leaveType = LeaveType::where('id', $request->input('leave_type_id'))
            ->where('created_by', $creatorId)
            ->first();

        if (!$employee || !$leaveType) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Employee or Leave Type not found.'),
            ], 404);
        }

        $leaveId = $request->input('leave_id');
        $affectedMonths = [date('Y-m', strtotime($request->input('start_date')))];

        if ($leaveId) {
            $leave = LocalLeave::where('id', $leaveId)
                ->where('employee_id', $employee->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('created_by', $creatorId)
                ->first();
            if (!$leave) {
                return response()->json([
                    'status'  => 'error',
                    'message' => __('Leave entry not found.'),
                ], 404);
            }
            $affectedMonths[] = date('Y-m', strtotime($leave->start_date));
        } else {
            $leave = new LocalLeave();
            $leave->employee_id = $employee->id;
            $leave->leave_type_id = $leaveType->id;
            $leave->applied_on = date('Y-m-d');
            $leave->created_by = $creatorId;
        }

        $days = round((float) $request->input('total_leave_days'), 2);
        $isHalfDay = abs($days - 0.5) < 0.001;

        $leave->start_date = $request->input('start_date');
        $leave->end_date = $isHalfDay ? $request->input('start_date') : $request->input('end_date');
        $leave->total_leave_days = $days;
        $leave->leave_duration = $isHalfDay ? 'half_day' : 'full_day';
        $leave->half_day_type = $isHalfDay ? ($request->input('half_day_type') ?: 'first_half') : null;
        $leave->leave_reason = trim((string) $request->input('leave_reason'));
        $leave->status = 'Approved';
        $leave->save();

        foreach (array_unique($affectedMonths) as $m) {
            $this->syncCarryForwardBalanceForMonth($employee, $leaveType, $m);
        }

        $payload = $this->buildBreakdownPayload(
            $employee,
            $leaveType,
            $selectedMonth,
            (string) $request->input('search', ''),
            true
        );
        $payload['message'] = $leaveId
            ? __('Leave entry updated successfully.')
            : __('Leave entry added successfully.');

        return response()->json($payload);
    }

    /**
     * Delete an Approved Manage Leave entry directly from the /leave-details breakdown modal
     */
    public function deleteLeaveDetailEntry(Request $request)
    {
        if (\Auth::user()->type === 'employee' || !\Auth::user()->can('Manage Leave')) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Permission denied.'),
            ], 403);
        }

        $validator = \Validator::make($request->all(), [
            'leave_id'      => 'required|integer',
            'employee_id'   => 'required|integer|exists:employees,id',
            'leave_type_id' => 'required|integer|exists:leave_types,id',
            'month'         => 'required|date_format:Y-m',
            'search'        => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $creatorId = \Auth::user()->creatorId();
        $employee = Employee::where('id', $request->input('employee_id'))
            ->where('created_by', $creatorId)
            ->first();
        $leaveType = LeaveType::where('id', $request->input('leave_type_id'))
            ->where('created_by', $creatorId)
            ->first();

        if (!$employee || !$leaveType) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Employee or Leave Type not found.'),
            ], 404);
        }

        $leave = LocalLeave::where('id', $request->input('leave_id'))
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('created_by', $creatorId)
            ->first();

        if (!$leave) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Leave entry not found.'),
            ], 404);
        }

        $entryMonth = date('Y-m', strtotime($leave->start_date));
        $leave->delete();

        $this->syncCarryForwardBalanceForMonth($employee, $leaveType, $entryMonth);

        $payload = $this->buildBreakdownPayload(
            $employee,
            $leaveType,
            $request->input('month'),
            (string) $request->input('search', ''),
            true
        );
        $payload['message'] = __('Leave entry removed successfully.');

        return response()->json($payload);
    }
    
    /**
     * Calculate monthly summary for all employees
     */
    private function calculateMonthlySummary($employees, $selectedMonth)
    {
        $monthStart = $selectedMonth . '-01';
        $monthEnd = $selectedMonth . '-' . date('t', strtotime($monthStart));
        
        $totalCredited = 0;
        $totalUsed = 0;
        $totalRemaining = 0;

        // All leaves reset prior to October 2026: if selected month is before 2026-10, return 0
        if (strtotime($monthStart) < strtotime('2026-10-01')) {
            return [
                'total_leaves' => 0,
                'credited_leaves' => 0,
                'used_leaves' => 0,
                'remaining_leaves' => 0
            ];
        }

        $leaveTypes = LeaveType::where('created_by', \Auth::user()->creatorId())->get();
        
        foreach ($employees as $employee) {
            $employeeTypeIdentifier = $this->getEmployeeTypeIdentifier($employee);
            
            foreach ($leaveTypes as $leaveType) {
                // Check eligibility
                if (!$leaveType->eligible_employee_types || empty($leaveType->eligible_employee_types) || 
                    in_array($employeeTypeIdentifier, $leaveType->eligible_employee_types)) {
                    
                    $bal = $this->calculateEmployeeLeaveBalance($employee, $leaveType, $monthStart, $monthEnd);

                    if (!$leaveType->is_unlimited) {
                        $credited = max(0, (float) $bal['allocated_days'] + (float) $bal['carried_forward_days']);
                        $totalCredited += $credited;
                        $totalRemaining += (float) $bal['remaining_days'];
                    }

                    $totalUsed += (float) $bal['used_this_month'];
                }
            }
        }
        
        return [
            'total_leaves' => round($totalCredited, 2),
            'credited_leaves' => round($totalCredited, 2),
            'used_leaves' => round($totalUsed, 2),
            'remaining_leaves' => round(max(0, $totalRemaining), 2)
        ];
    }

    public function bulkDelete(Request $request)
    {
        if (\Auth::user()->type == 'employee') {
            return response()->json(['status' => 'error', 'message' => __('Permission denied.')], 403);
        }
        
        if (\Auth::user()->can('Delete Leave')) {
            $ids = $request->ids;
            if (!empty($ids)) {
                $deletedCount = 0;

                foreach ($ids as $id) {
                    $leave = LocalLeave::find($id);
                    if ($leave && $leave->created_by == \Auth::user()->creatorId()) {
                        $leave->delete();
                        $deletedCount++;
                    }
                }

                return response()->json([
                    'status' => 'success',
                    'message' => __($deletedCount . ' Leave(s) successfully deleted.')
                ]);
            }
            return response()->json(['status' => 'error', 'message' => __('Please select at least one item.')]);
        } else {
            return response()->json(['status' => 'error', 'message' => __('Permission denied.')], 403);
        }
    }

    public function calculateDays(Request $request)
    {
        $start_date = $request->start_date;
        $end_date = $request->end_date;
        $has_half_day = $request->has_half_day == 'true' || $request->has_half_day == 1;

        if (!$start_date || !$end_date) {
            return response()->json(['error' => 'Start date and end date are required.'], 400);
        }

        if (strtotime($start_date) > strtotime($end_date)) {
            return response()->json(['total_days' => 0]);
        }

        $total_leave_days = $this->calculateBusinessDays($start_date, $end_date);

        if ($has_half_day) {
            $total_leave_days = max(0, $total_leave_days - 0.5);
        }

        return response()->json(['total_days' => $total_leave_days]);
    }
}
