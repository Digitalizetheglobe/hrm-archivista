@extends('layouts.admin')

@section('page-title')
    {{ __('Leave Details') }}
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('leave.index') }}">{{ __('Leave') }}</a></li>
    <li class="breadcrumb-item">{{ __('Leave Details') }}</li>
@endsection

@section('content')
@php
    $canEditLeaves = (\Auth::user()->type !== 'employee' && \Auth::user()->can('Manage Leave') && strtotime($selectedMonth . '-01') >= strtotime('2026-10-01'));
@endphp
<style>
    /* ── Filter Bar ── */
    .ld-filter-bar {
        background: #fff;
        border: 1px solid #edf0f5;
        border-radius: 14px;
        padding: 22px 28px;
        display: flex;
        align-items: flex-end;
        gap: 20px;
        flex-wrap: wrap;
        margin-bottom: 28px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.03);
    }
    .ld-filter-bar .filter-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
        flex: 0 0 220px;
    }
    .ld-filter-bar .filter-group label {
        font-size: 11px;
        font-weight: 700;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 0.7px;
        margin: 0;
    }
    .ld-filter-bar .filter-group .form-control {
        border-radius: 9px;
        border: 1.5px solid #e2e8f0;
        padding: 9px 14px;
        font-size: 14px;
        color: #3c4b64;
        background: #f8fafc;
        transition: border-color 0.2s, box-shadow 0.2s;
        height: auto;
    }
    .ld-filter-bar .filter-group .form-control:focus {
        border-color: #e8590c;
        box-shadow: 0 0 0 3px rgba(232,89,12,0.10);
        background: #fff;
        outline: none;
    }
    .search-input-wrap {
        position: relative;
    }
    .search-input-wrap .search-icon {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 13px;
        pointer-events: none;
    }
    .search-input-wrap .form-control {
        padding-left: 34px !important;
    }

    /* ── Stat Cards ── */
    .ld-stats-row {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 18px;
        margin-bottom: 32px;
    }
    @media (max-width: 992px) { .ld-stats-row { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 576px) { .ld-stats-row { grid-template-columns: 1fr; } }

    .stat-card {
        background: #fff;
        border-radius: 14px;
        padding: 22px 24px;
        display: flex;
        align-items: center;
        gap: 18px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        border: 1px solid #f0f3f8;
        position: relative;
        overflow: hidden;
        transition: box-shadow 0.22s ease, transform 0.22s ease;
    }
    .stat-card::after {
        content: '';
        position: absolute;
        top: -24px; right: -24px;
        width: 90px; height: 90px;
        border-radius: 50%;
        opacity: 0.07;
        pointer-events: none;
    }
    .stat-card.sc-primary::after { background: #e8590c; }
    .stat-card.sc-success::after { background: #22c55e; }
    .stat-card.sc-warning::after { background: #f59e0b; }
    .stat-card.sc-info::after    { background: #0ea5e9; }
    .stat-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,0.07); transform: translateY(-3px); }

    .stat-icon {
        width: 54px; height: 54px;
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-size: 21px;
        color: white;
        flex-shrink: 0;
    }
    .stat-icon.ic-primary { background: linear-gradient(135deg, #e8590c, #ff7a3d); box-shadow: 0 4px 14px rgba(232,89,12,0.30); }
    .stat-icon.ic-success { background: linear-gradient(135deg, #22c55e, #4ade80); box-shadow: 0 4px 14px rgba(34,197,94,0.30); }
    .stat-icon.ic-warning { background: linear-gradient(135deg, #f59e0b, #fbbf24); box-shadow: 0 4px 14px rgba(245,158,11,0.30); }
    .stat-icon.ic-info    { background: linear-gradient(135deg, #0ea5e9, #38bdf8); box-shadow: 0 4px 14px rgba(14,165,233,0.30); }

    .stat-text .stat-label { font-size: 11px; color: #94a3b8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px; margin-bottom: 5px; }
    .stat-text .stat-value { font-size: 28px; font-weight: 800; color: #1e293b; line-height: 1; }
    .stat-text .stat-unit  { font-size: 12px; color: #94a3b8; font-weight: 600; margin-left: 2px; }

    /* ── Employee Category Sections ── */
    .category-section { margin-bottom: 36px; }
    .category-header {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
        padding-bottom: 14px;
        border-bottom: 2px solid #f1f5f9;
    }
    .category-header .cat-icon {
        width: 40px; height: 40px;
        border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 16px;
        color: #fff;
        flex-shrink: 0;
    }
    .cat-icon.ci-orange { background: linear-gradient(135deg, #e8590c, #ff7a3d); }
    .cat-icon.ci-amber  { background: linear-gradient(135deg, #f59e0b, #fbbf24); }
    .cat-icon.ci-green  { background: linear-gradient(135deg, #22c55e, #4ade80); }

    .category-header h4 {
        font-size: 16px;
        font-weight: 700;
        color: #1e293b;
        margin: 0;
        line-height: 1.2;
    }
    .category-header .cat-subtitle {
        font-size: 12px;
        color: #94a3b8;
        font-weight: 500;
        margin-top: 2px;
    }
    .cat-badge {
        margin-left: auto;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
    }

    /* ── Table ── */
    .ld-table-card {
        background: #fff;
        border: 1px solid #edf0f5;
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.03);
    }
    .ld-table-card table { margin: 0; }
    .ld-table-card thead tr th {
        background: #f8fafc;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: #64748b;
        padding: 14px 20px;
        border-bottom: 1px solid #edf0f5;
        border-top: none;
        white-space: nowrap;
    }
    .ld-table-card tbody tr td {
        padding: 13px 20px;
        border-bottom: 1px solid #f1f5f9;
        font-size: 14px;
        color: #475569;
        vertical-align: middle;
    }
    .ld-table-card tbody tr:last-child td { border-bottom: none; }

    /* Employee row */
    .emp-row td {
        background: linear-gradient(90deg, rgba(232,89,12,0.04) 0%, rgba(232,89,12,0.01) 100%) !important;
        padding: 14px 20px !important;
        border-top: 1.5px solid rgba(232,89,12,0.15) !important;
        border-bottom: 1.5px solid rgba(232,89,12,0.08) !important;
    }
    .emp-avatar {
        width: 34px; height: 34px;
        border-radius: 50%;
        background: linear-gradient(135deg, #e8590c, #ff7a3d);
        display: inline-flex; align-items: center; justify-content: center;
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        flex-shrink: 0;
        margin-right: 10px;
    }
    .emp-name {
        font-weight: 700;
        font-size: 14px;
        color: #1e293b;
    }
    .emp-email {
        font-size: 12px;
        color: #94a3b8;
        font-weight: 500;
    }

    /* Leave type rows */
    .leave-type-name {
        font-weight: 600;
        color: #334155;
        font-size: 13.5px;
    }
    .days-value {
        font-weight: 700;
        font-size: 14px;
    }

    /* Empty state */
    .empty-state {
        background: #fff;
        border: 1px solid #edf0f5;
        border-radius: 14px;
        padding: 60px 30px;
        text-align: center;
    }
    .empty-state .empty-icon {
        width: 70px; height: 70px;
        background: #f1f5f9;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        margin: 0 auto 20px;
        font-size: 26px;
        color: #94a3b8;
    }

    /* ── Inline Click-to-Edit Leave Values ── */
    .editable-leave-val {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        padding: 3px 9px;
        margin-left: -9px;
        border-radius: 7px;
        border: 1px dashed transparent;
        transition: background 0.15s, border-color 0.15s;
    }
    .editable-leave-val .edit-hint-icon {
        font-size: 10px;
        color: #94a3b8;
        opacity: 0.35;
        transition: opacity 0.15s, color 0.15s;
    }
    .editable-leave-val:hover {
        background: #fff7ed;
        border-color: #fdba74;
    }
    .editable-leave-val:hover .edit-hint-icon {
        opacity: 1;
        color: #e8590c;
    }
    .inline-leave-editor {
        display: inline-flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 3px;
    }
    .inline-leave-controls {
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .inline-leave-err {
        font-size: 11px;
        font-weight: 600;
        color: #dc2626;
        line-height: 1.2;
        display: none;
    }
    .inline-leave-input.is-invalid-val {
        border-color: #dc2626 !important;
        box-shadow: 0 0 0 3px rgba(220,38,38,0.14) !important;
    }
    .inline-leave-input {
        width: 78px;
        padding: 4px 8px;
        font-size: 13.5px;
        font-weight: 700;
        color: #1e293b;
        border: 1.5px solid #e8590c;
        border-radius: 7px;
        outline: none;
        background: #fff;
        box-shadow: 0 0 0 3px rgba(232,89,12,0.12);
    }
    .inline-btn {
        width: 26px;
        height: 26px;
        border-radius: 6px;
        border: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        cursor: pointer;
        transition: opacity 0.15s, transform 0.1s;
    }
    .inline-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }
    .inline-btn-save {
        background: #22c55e;
        color: #fff;
    }
    .inline-btn-save:hover:not(:disabled) {
        background: #16a34a;
    }
    .inline-btn-cancel {
        background: #f1f5f9;
        color: #64748b;
    }
    .inline-btn-cancel:hover:not(:disabled) {
        background: #e2e8f0;
        color: #1e293b;
    }
    @keyframes rowSavedPulse {
        0%   { background-color: rgba(34, 197, 94, 0.18); }
        100% { background-color: transparent; }
    }
    tr.row-flash-saved td {
        animation: rowSavedPulse 1.2s ease-out;
    }
    .used-breakdown-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #64748b;
        font-size: 10px;
        cursor: pointer;
        margin-left: 4px;
        vertical-align: middle;
        transition: all 0.15s;
    }
    .used-breakdown-btn:hover {
        background: #fff7ed;
        border-color: #fdba74;
        color: #e8590c;
    }
    .used-adj-sub {
        font-size: 11px;
        font-weight: 600;
        color: #2563eb;
    }
    .swal2-container {
        z-index: 2060 !important;
    }
</style>

{{-- ── FILTER BAR ── --}}
<div class="ld-filter-bar">
    <div class="filter-group">
        <label for="month_filter">{{ __('Select Month') }}</label>
        <input type="month" id="month_filter" name="month" class="form-control"
               value="{{ $selectedMonth }}" onchange="updateFilters()">
    </div>
    <div class="filter-group">
        <label for="employee_search">{{ __('Search Employee') }}</label>
        <div class="search-input-wrap">
            <i class="fas fa-search search-icon"></i>
            <input type="text" id="employee_search" name="search" class="form-control"
                   value="{{ request()->get('search') }}"
                   placeholder="{{ __('Search by name or email…') }}"
                   onkeyup="handleSearch(event)">
        </div>
    </div>
    @if(request()->get('search'))
        <div class="filter-group" style="justify-content: flex-end; flex: 0 0 auto;">
            <label>&nbsp;</label>
            <a href="?month={{ $selectedMonth }}"
               class="btn btn-sm"
               style="border: 1.5px solid #e2e8f0; border-radius: 9px; color: #64748b; background: #f8fafc; padding: 9px 16px; font-size: 13px; font-weight: 600; text-decoration: none;">
                <i class="fas fa-times me-1"></i>{{ __('Clear') }}
            </a>
        </div>
    @endif
</div>

{{-- ── STAT CARDS ── --}}
<div class="ld-stats-row">
    <div class="stat-card sc-primary">
        <div class="stat-icon ic-primary"><i class="fas fa-calendar-alt"></i></div>
        <div class="stat-text">
            <div class="stat-label">{{ __('Total Leaves') }}</div>
            <div class="stat-value"><span id="stat-total-leaves">{{ $monthlySummary['total_leaves'] }}</span><span class="stat-unit">Days</span></div>
        </div>
    </div>
    <div class="stat-card sc-success">
        <div class="stat-icon ic-success"><i class="fas fa-plus-circle"></i></div>
        <div class="stat-text">
            <div class="stat-label">{{ __('Credited Leaves') }}</div>
            <div class="stat-value"><span id="stat-credited-leaves">{{ $monthlySummary['credited_leaves'] }}</span><span class="stat-unit">Days</span></div>
        </div>
    </div>
    <div class="stat-card sc-warning">
        <div class="stat-icon ic-warning"><i class="fas fa-minus-circle"></i></div>
        <div class="stat-text">
            <div class="stat-label">{{ __('Used Leaves') }}</div>
            <div class="stat-value"><span id="stat-used-leaves">{{ $monthlySummary['used_leaves'] }}</span><span class="stat-unit">Days</span></div>
        </div>
    </div>
    <div class="stat-card sc-info">
        <div class="stat-icon ic-info"><i class="fas fa-hourglass-half"></i></div>
        <div class="stat-text">
            <div class="stat-label">{{ __('Remaining Leaves') }}</div>
            <div class="stat-value"><span id="stat-remaining-leaves">{{ $monthlySummary['remaining_leaves'] }}</span><span class="stat-unit">Days</span></div>
        </div>
    </div>
</div>

{{-- ── CONTRACT (CONFIRM) EMPLOYEES ── --}}
@if($contractConfirmEmployees->count() > 0)
<div class="category-section">
    <div class="category-header">
        <div class="cat-icon ci-orange"><i class="fas fa-user-check"></i></div>
        <div>
            <h4>{{ __('Contract (Confirm) Employees') }}</h4>
            <div class="cat-subtitle">{{ __('Confirmed contract & consultant staff') }}</div>
        </div>
        <span class="cat-badge" style="background: rgba(232,89,12,0.1); color: #e8590c;">
            {{ $contractConfirmEmployees->count() }} {{ __('Employees') }}
        </span>
    </div>
    <div class="ld-table-card">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Leave Type') }}</th>
                    <th>{{ __('Allocated Days') }}</th>
                    <th>{{ __('Carried Forward') }}</th>
                    <th>{{ __('Used Days') }}</th>
                    <th>{{ __('Remaining Days') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($leaveDetails['contract_confirm'] as $employeeDetail)
                    <?php
                        $emp = $employeeDetail['employee'];
                        $leaveBalances = $employeeDetail['leave_balances'];
                        $initials = collect(explode(' ', $emp->name))->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                    ?>
                    <tr class="emp-row">
                        <td colspan="5">
                            <div class="d-flex align-items-center">
                                <div class="emp-avatar">{{ $initials }}</div>
                                <div>
                                    <div class="emp-name">{{ $emp->name }}</div>
                                    <div class="emp-email">{{ $emp->email }}</div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @foreach($leaveBalances as $leaveBalance)
                        <tr class="leave-balance-row" data-employee-id="{{ $emp->id }}" data-leave-type-id="{{ $leaveBalance['leave_type']->id }}">
                            <td style="padding-left: 28px !important;">
                                <span class="leave-type-name">{{ $leaveBalance['leave_type']->title }}</span>
                                @if($leaveBalance['is_unlimited'])
                                    <span class="badge" style="background: rgba(14,165,233,0.12); color: #0ea5e9; font-size: 10px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 6px;">{{ __('Unlimited') }}</span>
                                @endif
                            </td>
                            <td class="cell-allocated">
                                @if($leaveBalance['is_unlimited'])
                                    <span class="text-muted">{{ __('N/A') }}</span>
                                @elseif($canEditLeaves)
                                    <span class="editable-leave-val days-value" style="color: #475569;"
                                          data-field="allocated"
                                          data-value="{{ $leaveBalance['allocated_days'] }}"
                                          title="{{ __('Click to edit allocated leaves') }}">
                                        <span class="val-num">{{ $leaveBalance['allocated_days'] }}</span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                @else
                                    <span class="days-value" style="color: #475569;">{{ $leaveBalance['allocated_days'] }}</span>
                                @endif
                            </td>
                            <td>
                                @if($leaveBalance['carried_forward_days'] > 0)
                                    <span class="days-value text-success">+{{ $leaveBalance['carried_forward_days'] }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="cell-used">
                                <div class="d-inline-flex align-items-center">
                                    <span class="days-value" style="color: #f59e0b;">{{ $leaveBalance['used_days'] }}</span>
                                    <button type="button" class="used-breakdown-btn" title="{{ __('View & manage leave entries') }}">
                                        <i class="fas fa-info"></i>
                                    </button>
                                </div>
                                @php
                                    $showUsedMonthSub = isset($leaveBalance['used_this_month']) && $leaveBalance['used_this_month'] > 0 && $leaveBalance['used_this_month'] != $leaveBalance['used_days'];
                                    $rawUsedVal = (float) ($leaveBalance['raw_used_days'] ?? $leaveBalance['used_days']);
                                    $usedAdjVal = (float) ($leaveBalance['used_days_adjustment'] ?? 0);
                                    $hasUsedAdj = abs($usedAdjVal) > 0.001;
                                    $adjPrefix = $usedAdjVal > 0 ? '+' : '';
                                @endphp
                                <small class="text-muted used-month-sub {{ $showUsedMonthSub ? 'd-block' : 'd-none' }}" style="font-size: 11px;">({{ $leaveBalance['used_this_month'] ?? 0 }} {{ __('this month') }})</small>
                                <small class="used-adj-sub {{ $hasUsedAdj ? 'd-block' : 'd-none' }}">Actual: {{ $rawUsedVal }} | Adj: {{ $adjPrefix }}{{ $usedAdjVal }}</small>
                            </td>
                            <td class="cell-remaining">
                                @if($leaveBalance['is_unlimited'])
                                    <span class="days-value text-info">{{ __('Unlimited') }}</span>
                                @elseif($canEditLeaves)
                                    <span class="editable-leave-val days-value {{ $leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger' }}"
                                          data-field="remaining"
                                          data-value="{{ $leaveBalance['remaining_days'] }}"
                                          title="{{ __('Click to edit remaining leaves') }}">
                                        <span class="val-num">{{ $leaveBalance['remaining_days'] }}</span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                @else
                                    <span class="days-value {{ $leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger' }}">
                                        {{ $leaveBalance['remaining_days'] }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ── CONTRACT (NOT CONFIRM) EMPLOYEES ── --}}
@if($contractNotConfirmEmployees->count() > 0)
<div class="category-section">
    <div class="category-header">
        <div class="cat-icon ci-amber"><i class="fas fa-user-clock"></i></div>
        <div>
            <h4>{{ __('Contract (Not Confirm) Employees') }}</h4>
            <div class="cat-subtitle">{{ __('Unconfirmed contract & consultant staff') }}</div>
        </div>
        <span class="cat-badge" style="background: rgba(245,158,11,0.12); color: #d97706;">
            {{ $contractNotConfirmEmployees->count() }} {{ __('Employees') }}
        </span>
    </div>
    <div class="ld-table-card">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Leave Type') }}</th>
                    <th>{{ __('Allocated Days') }}</th>
                    <th>{{ __('Carried Forward') }}</th>
                    <th>{{ __('Used Days') }}</th>
                    <th>{{ __('Remaining Days') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($leaveDetails['contract_not_confirm'] as $employeeDetail)
                    <?php
                        $emp = $employeeDetail['employee'];
                        $leaveBalances = $employeeDetail['leave_balances'];
                        $initials = collect(explode(' ', $emp->name))->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                    ?>
                    <tr class="emp-row">
                        <td colspan="5">
                            <div class="d-flex align-items-center">
                                <div class="emp-avatar" style="background: linear-gradient(135deg, #f59e0b, #fbbf24);">{{ $initials }}</div>
                                <div>
                                    <div class="emp-name">{{ $emp->name }}</div>
                                    <div class="emp-email">{{ $emp->email }}</div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @foreach($leaveBalances as $leaveBalance)
                        <tr class="leave-balance-row" data-employee-id="{{ $emp->id }}" data-leave-type-id="{{ $leaveBalance['leave_type']->id }}">
                            <td style="padding-left: 28px !important;">
                                <span class="leave-type-name">{{ $leaveBalance['leave_type']->title }}</span>
                                @if($leaveBalance['is_unlimited'])
                                    <span class="badge" style="background: rgba(14,165,233,0.12); color: #0ea5e9; font-size: 10px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 6px;">{{ __('Unlimited') }}</span>
                                @endif
                            </td>
                            <td class="cell-allocated">
                                @if($leaveBalance['is_unlimited'])
                                    <span class="text-muted">{{ __('N/A') }}</span>
                                @elseif($canEditLeaves)
                                    <span class="editable-leave-val days-value" style="color: #475569;"
                                          data-field="allocated"
                                          data-value="{{ $leaveBalance['allocated_days'] }}"
                                          title="{{ __('Click to edit allocated leaves') }}">
                                        <span class="val-num">{{ $leaveBalance['allocated_days'] }}</span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                @else
                                    <span class="days-value" style="color: #475569;">{{ $leaveBalance['allocated_days'] }}</span>
                                @endif
                            </td>
                            <td>
                                @if($leaveBalance['carried_forward_days'] > 0)
                                    <span class="days-value text-success">+{{ $leaveBalance['carried_forward_days'] }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="cell-used">
                                <div class="d-inline-flex align-items-center">
                                    <span class="days-value" style="color: #f59e0b;">{{ $leaveBalance['used_days'] }}</span>
                                    <button type="button" class="used-breakdown-btn" title="{{ __('View & manage leave entries') }}">
                                        <i class="fas fa-info"></i>
                                    </button>
                                </div>
                                @php
                                    $showUsedMonthSub = isset($leaveBalance['used_this_month']) && $leaveBalance['used_this_month'] > 0 && $leaveBalance['used_this_month'] != $leaveBalance['used_days'];
                                    $rawUsedVal = (float) ($leaveBalance['raw_used_days'] ?? $leaveBalance['used_days']);
                                    $usedAdjVal = (float) ($leaveBalance['used_days_adjustment'] ?? 0);
                                    $hasUsedAdj = abs($usedAdjVal) > 0.001;
                                    $adjPrefix = $usedAdjVal > 0 ? '+' : '';
                                @endphp
                                <small class="text-muted used-month-sub {{ $showUsedMonthSub ? 'd-block' : 'd-none' }}" style="font-size: 11px;">({{ $leaveBalance['used_this_month'] ?? 0 }} {{ __('this month') }})</small>
                                <small class="used-adj-sub {{ $hasUsedAdj ? 'd-block' : 'd-none' }}">Actual: {{ $rawUsedVal }} | Adj: {{ $adjPrefix }}{{ $usedAdjVal }}</small>
                            </td>
                            <td class="cell-remaining">
                                @if($leaveBalance['is_unlimited'])
                                    <span class="days-value text-info">{{ __('Unlimited') }}</span>
                                @elseif($canEditLeaves)
                                    <span class="editable-leave-val days-value {{ $leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger' }}"
                                          data-field="remaining"
                                          data-value="{{ $leaveBalance['remaining_days'] }}"
                                          title="{{ __('Click to edit remaining leaves') }}">
                                        <span class="val-num">{{ $leaveBalance['remaining_days'] }}</span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                @else
                                    <span class="days-value {{ $leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger' }}">
                                        {{ $leaveBalance['remaining_days'] }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ── PAYROLL EMPLOYEES ── --}}
@if($payrollEmployees->count() > 0)
<div class="category-section">
    <div class="category-header">
        <div class="cat-icon ci-green"><i class="fas fa-users"></i></div>
        <div>
            <h4>{{ __('Payroll Employees') }}</h4>
            <div class="cat-subtitle">{{ __('Full-time payroll staff') }}</div>
        </div>
        <span class="cat-badge" style="background: rgba(34,197,94,0.12); color: #16a34a;">
            {{ $payrollEmployees->count() }} {{ __('Employees') }}
        </span>
    </div>
    <div class="ld-table-card">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('Leave Type') }}</th>
                    <th>{{ __('Allocated Days') }}</th>
                    <th>{{ __('Carried Forward') }}</th>
                    <th>{{ __('Used Days') }}</th>
                    <th>{{ __('Remaining Days') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($leaveDetails['payroll'] as $employeeDetail)
                    <?php
                        $emp = $employeeDetail['employee'];
                        $leaveBalances = $employeeDetail['leave_balances'];
                        $initials = collect(explode(' ', $emp->name))->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                    ?>
                    <tr class="emp-row">
                        <td colspan="5">
                            <div class="d-flex align-items-center">
                                <div class="emp-avatar" style="background: linear-gradient(135deg, #22c55e, #4ade80);">{{ $initials }}</div>
                                <div>
                                    <div class="emp-name">{{ $emp->name }}</div>
                                    <div class="emp-email">{{ $emp->email }}</div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @foreach($leaveBalances as $leaveBalance)
                        <tr class="leave-balance-row" data-employee-id="{{ $emp->id }}" data-leave-type-id="{{ $leaveBalance['leave_type']->id }}">
                            <td style="padding-left: 28px !important;">
                                <span class="leave-type-name">{{ $leaveBalance['leave_type']->title }}</span>
                                @if($leaveBalance['is_unlimited'])
                                    <span class="badge" style="background: rgba(14,165,233,0.12); color: #0ea5e9; font-size: 10px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 6px;">{{ __('Unlimited') }}</span>
                                @endif
                            </td>
                            <td class="cell-allocated">
                                @if($leaveBalance['is_unlimited'])
                                    <span class="text-muted">{{ __('N/A') }}</span>
                                @elseif($canEditLeaves)
                                    <span class="editable-leave-val days-value" style="color: #475569;"
                                          data-field="allocated"
                                          data-value="{{ $leaveBalance['allocated_days'] }}"
                                          title="{{ __('Click to edit allocated leaves') }}">
                                        <span class="val-num">{{ $leaveBalance['allocated_days'] }}</span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                @else
                                    <span class="days-value" style="color: #475569;">{{ $leaveBalance['allocated_days'] }}</span>
                                @endif
                            </td>
                            <td>
                                @if($leaveBalance['carried_forward_days'] > 0)
                                    <span class="days-value text-success">+{{ $leaveBalance['carried_forward_days'] }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="cell-used">
                                <div class="d-inline-flex align-items-center">
                                    <span class="days-value" style="color: #f59e0b;">{{ $leaveBalance['used_days'] }}</span>
                                    <button type="button" class="used-breakdown-btn" title="{{ __('View & manage leave entries') }}">
                                        <i class="fas fa-info"></i>
                                    </button>
                                </div>
                                @php
                                    $showUsedMonthSub = isset($leaveBalance['used_this_month']) && $leaveBalance['used_this_month'] > 0 && $leaveBalance['used_this_month'] != $leaveBalance['used_days'];
                                    $rawUsedVal = (float) ($leaveBalance['raw_used_days'] ?? $leaveBalance['used_days']);
                                    $usedAdjVal = (float) ($leaveBalance['used_days_adjustment'] ?? 0);
                                    $hasUsedAdj = abs($usedAdjVal) > 0.001;
                                    $adjPrefix = $usedAdjVal > 0 ? '+' : '';
                                @endphp
                                <small class="text-muted used-month-sub {{ $showUsedMonthSub ? 'd-block' : 'd-none' }}" style="font-size: 11px;">({{ $leaveBalance['used_this_month'] ?? 0 }} {{ __('this month') }})</small>
                                <small class="used-adj-sub {{ $hasUsedAdj ? 'd-block' : 'd-none' }}">Actual: {{ $rawUsedVal }} | Adj: {{ $adjPrefix }}{{ $usedAdjVal }}</small>
                            </td>
                            <td class="cell-remaining">
                                @if($leaveBalance['is_unlimited'])
                                    <span class="days-value text-info">{{ __('Unlimited') }}</span>
                                @elseif($canEditLeaves)
                                    <span class="editable-leave-val days-value {{ $leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger' }}"
                                          data-field="remaining"
                                          data-value="{{ $leaveBalance['remaining_days'] }}"
                                          title="{{ __('Click to edit remaining leaves') }}">
                                        <span class="val-num">{{ $leaveBalance['remaining_days'] }}</span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                @else
                                    <span class="days-value {{ $leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger' }}">
                                        {{ $leaveBalance['remaining_days'] }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- ── EMPTY STATE ── --}}
@if($contractConfirmEmployees->count() == 0 && $contractNotConfirmEmployees->count() == 0 && $payrollEmployees->count() == 0)
<div class="empty-state">
    <div class="empty-icon"><i class="fas fa-users"></i></div>
    @if(request()->get('search'))
        <h5 style="font-weight: 700; color: #1e293b;">{{ __('No results found') }}</h5>
        <p class="text-muted" style="max-width: 340px; margin: 8px auto 0;">{{ __('No employees matched your search. Try a different name or email.') }}</p>
        <a href="?month={{ $selectedMonth }}" class="btn btn-sm mt-3" style="border: 1.5px solid #e2e8f0; border-radius: 9px; color: #64748b; background: #f8fafc; padding: 8px 18px; font-size: 13px; font-weight: 600;">
            <i class="fas fa-times me-1"></i>{{ __('Clear Search') }}
        </a>
    @else
        <h5 style="font-weight: 700; color: #1e293b;">{{ __('No employees found') }}</h5>
        <p class="text-muted" style="max-width: 340px; margin: 8px auto 0;">{{ __('There are no employees in the system yet.') }}</p>
    @endif
</div>
@endif

{{-- ── USED LEAVES BREAKDOWN MODAL ── --}}
<div class="modal fade" id="usedLeavesBreakdownModal" tabindex="-1" aria-labelledby="usedLeavesBreakdownLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius: 14px; border: none; box-shadow: 0 12px 32px rgba(15,23,42,0.18);">
            <div class="modal-header" style="border-bottom: 1px solid #f1f5f9; padding: 18px 24px;">
                <div>
                    <h5 class="modal-title fw-bold" id="usedLeavesBreakdownLabel" style="color: #1e293b; font-size: 16px;">
                        {{ __('Used Leaves Breakdown') }}
                    </h5>
                    <div id="breakdownSubtitle" class="text-muted" style="font-size: 12px; margin-top: 2px;"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="padding: 20px 24px;">
                <div id="breakdownLoading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <div class="text-muted mt-2" style="font-size: 13px;">{{ __('Loading leave entries...') }}</div>
                </div>
                <div id="breakdownContent" style="display: none;">
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="p-2 px-3 rounded" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                                <div class="text-muted" style="font-size: 10px; font-weight: 700; text-transform: uppercase;">{{ __('Actual (Manage Leave)') }}</div>
                                <div id="bdRawUsed" class="fw-bold" style="font-size: 18px; color: #334155;">0</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-2 px-3 rounded" style="background: #eff6ff; border: 1px solid #bfdbfe;">
                                <div class="d-flex align-items-center justify-content-between">
                                    <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #1d4ed8;">{{ __('Manual Edit (Adj)') }}</span>
                                    @if($canEditLeaves)
                                        <button type="button" id="bdResetAdjBtn" class="btn btn-link p-0 text-decoration-none" style="font-size: 10px; font-weight: 700; color: #dc2626; display: none;" title="{{ __('Reset manual adjustment to 0') }}">{{ __('Reset') }}</button>
                                    @endif
                                </div>
                                <div id="bdAdj" class="fw-bold" style="font-size: 18px; color: #2563eb;">0</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-2 px-3 rounded" style="background: #fffbeb; border: 1px solid #fde68a;">
                                <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #b45309;">{{ __('Final Used Days') }}</div>
                                <div id="bdFinalUsed" class="fw-bold" style="font-size: 18px; color: #d97706;">0</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-2 px-3 rounded" style="background: #f0fdf4; border: 1px solid #bbf7d0;">
                                <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #15803d;">{{ __('Remaining Days') }}</div>
                                <div id="bdRemaining" class="fw-bold" style="font-size: 18px; color: #16a34a;">0</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="fw-bold mb-0" style="font-size: 13px; color: #475569;">{{ __('Approved Leave Entries (Manage Leave)') }}</h6>
                        @if($canEditLeaves)
                            <button type="button" id="bdAddLeaveTopBtn" class="btn btn-sm" style="background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; font-weight: 600; font-size: 12px; border-radius: 8px; padding: 4px 12px;">
                                <i class="fas fa-plus me-1"></i>{{ __('Add Leave') }}
                            </button>
                        @endif
                    </div>

                    @if($canEditLeaves)
                    <div id="bdLeaveFormCard" class="p-3 mb-3 rounded" style="display: none; background: #f8fafc; border: 1.5px solid #fed7aa;">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span id="bdFormTitle" class="fw-bold" style="font-size: 13px; color: #c2410c;">
                                <i class="fas fa-calendar-plus me-1"></i>{{ __('Add Leave Entry') }}
                            </span>
                            <button type="button" id="bdFormCancelX" class="btn-close" style="font-size: 10px;" aria-label="Close"></button>
                        </div>
                        <input type="hidden" id="bdEntryId" value="">
                        <div class="row g-2">
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1" style="font-size: 11px; font-weight: 600; color: #64748b;">{{ __('Start Date') }}</label>
                                <input type="date" id="bdStartDate" class="form-control form-control-sm" min="2026-10-01">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1" style="font-size: 11px; font-weight: 600; color: #64748b;">{{ __('End Date') }}</label>
                                <input type="date" id="bdEndDate" class="form-control form-control-sm" min="2026-10-01">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1" style="font-size: 11px; font-weight: 600; color: #64748b;">{{ __('Days (0.25 step)') }}</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" id="bdDaysInput" class="form-control form-control-sm" step="0.25" min="0.25" max="365" value="1">
                                    <button type="button" id="bdHalfDayBtn" class="btn btn-outline-secondary btn-sm" title="{{ __('Set 0.5 Half Day') }}" style="font-size: 11px;">0.5</button>
                                </div>
                            </div>
                            <div class="col-6 col-md-3" id="bdHalfDayTypeWrap" style="display: none;">
                                <label class="form-label mb-1" style="font-size: 11px; font-weight: 600; color: #64748b;">{{ __('Half Day Session') }}</label>
                                <select id="bdHalfDayType" class="form-select form-select-sm">
                                    <option value="first_half">{{ __('First Half') }}</option>
                                    <option value="second_half">{{ __('Second Half') }}</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label mb-1" style="font-size: 11px; font-weight: 600; color: #64748b;">{{ __('Reason') }}</label>
                                <input type="text" id="bdReasonInput" class="form-control form-control-sm" maxlength="255" placeholder="{{ __('e.g. Personal work / Medical / Adjusted entry') }}">
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-2 pt-1">
                            <button type="button" id="bdFormCancelBtn" class="btn btn-sm btn-light border" style="font-size: 12px;">{{ __('Cancel') }}</button>
                            <button type="button" id="bdFormSaveBtn" class="btn btn-sm" style="background: #ea580c; color: #fff; font-weight: 600; font-size: 12px;">
                                <i class="fas fa-check me-1"></i>{{ __('Save Entry') }}
                            </button>
                        </div>
                    </div>
                    @endif

                    <div class="table-responsive" style="border: 1px solid #e2e8f0; border-radius: 10px;">
                        <table class="table table-sm mb-0" style="font-size: 13px;">
                            <thead style="background: #f8fafc;">
                                <tr>
                                    <th style="padding: 10px 12px;">{{ __('Date(s)') }}</th>
                                    <th style="padding: 10px 12px;">{{ __('Duration') }}</th>
                                    <th style="padding: 10px 12px;">{{ __('Days') }}</th>
                                    <th style="padding: 10px 12px;">{{ __('Reason') }}</th>
                                    @if($canEditLeaves)
                                        <th style="padding: 10px 12px; text-align: right;">{{ __('Action') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="breakdownEntriesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between" style="border-top: 1px solid #f1f5f9; padding: 12px 24px;">
                <div>
                    <a href="{{ route('leave.index') }}" class="btn btn-sm btn-link text-muted text-decoration-none ps-0" style="font-size: 12px;">
                        <i class="fas fa-external-link-alt me-1"></i>{{ __('Full Manage Leave Page') }}
                    </a>
                </div>
                <div class="d-flex gap-2">
                    @if($canEditLeaves)
                        <button type="button" id="bdOpenManagePopupBtn" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-plus-circle me-1"></i>{{ __('Manage / Add Leave') }}
                        </button>
                    @endif
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    function updateFilters() {
        const month = document.getElementById('month_filter').value;
        const search = document.getElementById('employee_search').value;
        const url = new URL(window.location.href);
        url.searchParams.set('month', month);
        if (search.trim()) {
            url.searchParams.set('search', search.trim());
        } else {
            url.searchParams.delete('search');
        }
        window.location.href = url.toString();
    }

    function handleSearch(event) {
        if (event.key === 'Enter') {
            updateFilters();
        }
    }

    function formatLeaveNum(val) {
        const n = parseFloat(val);
        if (isNaN(n)) return '0';
        return Number.isInteger(n) ? String(n) : String(parseFloat(n.toFixed(2)));
    }

    function applyRowBalanceUpdate(row, data) {
        if (!row || !data) return;

        const allocSpan = row.querySelector('.cell-allocated .editable-leave-val');
        if (allocSpan && data.allocated_days !== undefined) {
            const fmtAlloc = formatLeaveNum(data.allocated_days);
            allocSpan.setAttribute('data-value', fmtAlloc);
            const numEl = allocSpan.querySelector('.val-num');
            if (numEl) numEl.textContent = fmtAlloc;
        }

        const usedSpan = row.querySelector('.cell-used .editable-leave-val');
        if (usedSpan && data.used_days !== undefined) {
            const fmtUsed = formatLeaveNum(data.used_days);
            usedSpan.setAttribute('data-value', fmtUsed);
            const numEl = usedSpan.querySelector('.val-num');
            if (numEl) numEl.textContent = fmtUsed;
        } else {
            const staticUsed = row.querySelector('.cell-used .days-value');
            if (staticUsed && data.used_days !== undefined) {
                staticUsed.textContent = formatLeaveNum(data.used_days);
            }
        }

        const usedSub = row.querySelector('.cell-used .used-month-sub');
        if (usedSub) {
            const mUsed = parseFloat(data.used_this_month || 0);
            const tUsed = parseFloat(data.used_days || 0);
            if (mUsed > 0 && mUsed !== tUsed) {
                usedSub.textContent = '(' + formatLeaveNum(mUsed) + ' this month)';
                usedSub.classList.remove('d-none');
                usedSub.classList.add('d-block');
            } else {
                usedSub.classList.remove('d-block');
                usedSub.classList.add('d-none');
            }
        }

        const adjSub = row.querySelector('.cell-used .used-adj-sub');
        if (adjSub) {
            const rawVal = parseFloat(data.raw_used_days || 0);
            const adjVal = parseFloat(data.used_days_adjustment || 0);
            if (Math.abs(adjVal) > 0.001) {
                const sign = adjVal > 0 ? '+' : '';
                adjSub.textContent = 'Actual: ' + formatLeaveNum(rawVal) + ' | Adj: ' + sign + formatLeaveNum(adjVal);
                adjSub.classList.remove('d-none');
                adjSub.classList.add('d-block');
            } else {
                adjSub.classList.remove('d-block');
                adjSub.classList.add('d-none');
            }
        }

        const remSpan = row.querySelector('.cell-remaining .editable-leave-val');
        if (remSpan && !data.is_unlimited && data.remaining_days !== undefined) {
            const fmtRem = formatLeaveNum(data.remaining_days);
            remSpan.setAttribute('data-value', fmtRem);
            const numEl = remSpan.querySelector('.val-num');
            if (numEl) numEl.textContent = fmtRem;
            remSpan.classList.remove('text-success', 'text-danger');
            remSpan.classList.add(parseFloat(data.remaining_days) > 0 ? 'text-success' : 'text-danger');
        }

        if (data.summary) {
            const elTotal = document.getElementById('stat-total-leaves');
            const elCredited = document.getElementById('stat-credited-leaves');
            const elUsed = document.getElementById('stat-used-leaves');
            const elRem = document.getElementById('stat-remaining-leaves');
            if (elTotal) elTotal.textContent = formatLeaveNum(data.summary.total_leaves);
            if (elCredited) elCredited.textContent = formatLeaveNum(data.summary.credited_leaves);
            if (elUsed) elUsed.textContent = formatLeaveNum(data.summary.used_leaves);
            if (elRem) elRem.textContent = formatLeaveNum(data.summary.remaining_leaves);
        }

        row.classList.remove('row-flash-saved');
        void row.offsetWidth;
        row.classList.add('row-flash-saved');
    }

    @if($canEditLeaves)
    (function () {
        const updateUrl = @json(route('leave.details.update_balance'));
        const csrfToken = @json(csrf_token());

        function notifyUser(title, message, type) {
            if (typeof show_toastr === 'function') {
                show_toastr(title, message, type);
            }
        }

        const formatNum = formatLeaveNum;

        function closeEditor(editorEl) {
            if (!editorEl) return;
            const span = editorEl._originalSpan;
            if (span && editorEl.parentNode) {
                editorEl.parentNode.replaceChild(span, editorEl);
            }
        }

        document.addEventListener('click', function (e) {
            const trigger = e.target.closest('.editable-leave-val');
            if (!trigger) return;

            // Close any other open inline editor first
            document.querySelectorAll('.inline-leave-editor').forEach(closeEditor);

            const row = trigger.closest('.leave-balance-row');
            if (!row) return;

            const field = trigger.getAttribute('data-field');
            const currentVal = trigger.getAttribute('data-value') || '0';

            const editor = document.createElement('div');
            editor.className = 'inline-leave-editor';
            editor._originalSpan = trigger;

            const controls = document.createElement('div');
            controls.className = 'inline-leave-controls';

            const input = document.createElement('input');
            input.type = 'number';
            input.className = 'inline-leave-input';
            input.step = '0.25';
            input.min = '0';
            input.max = '999';
            input.value = formatNum(currentVal);

            const errMsg = document.createElement('div');
            errMsg.className = 'inline-leave-err';
            errMsg.textContent = 'Only whole or .25, .5, .75 allowed';

            const saveBtn = document.createElement('button');
            saveBtn.type = 'button';
            saveBtn.className = 'inline-btn inline-btn-save';
            saveBtn.title = 'Save (Enter)';
            saveBtn.innerHTML = '<i class="fas fa-check"></i>';

            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'inline-btn inline-btn-cancel';
            cancelBtn.title = 'Cancel (Esc)';
            cancelBtn.innerHTML = '<i class="fas fa-times"></i>';

            controls.appendChild(input);
            controls.appendChild(saveBtn);
            controls.appendChild(cancelBtn);
            editor.appendChild(controls);
            editor.appendChild(errMsg);

            trigger.parentNode.replaceChild(editor, trigger);
            input.focus();
            input.select();

            function isValidQuarterStep(str) {
                if (!str) return false;
                if (!/^(\d+(\.(0|00|25|5|50|75))?|\.(25|5|50|75))$/.test(str)) return false;
                const n = parseFloat(str);
                return !isNaN(n) && n >= 0 && n <= 999 && Math.abs(n * 4 - Math.round(n * 4)) < 1e-6;
            }

            function showInlineError(msg) {
                input.classList.add('is-invalid-val');
                errMsg.textContent = msg;
                errMsg.style.display = 'block';
            }

            function clearInlineError() {
                input.classList.remove('is-invalid-val');
                errMsg.style.display = 'none';
            }

            let lastAllowedVal = isValidQuarterStep(input.value) ? input.value : '';

            input.addEventListener('input', function () {
                const v = input.value.trim();
                if (v === '') {
                    lastAllowedVal = '';
                    clearInlineError();
                    return;
                }
                // Allow typing towards .0, .25, .5, .75 while immediately blocking invalid decimals like 3.3, 3.1, 1.23
                if (!/^\d*(\.([05]0?|25?|75?)?)?$/.test(v)) {
                    input.value = lastAllowedVal;
                    showInlineError('Only whole or .25, .5, .75 allowed');
                    return;
                }
                lastAllowedVal = v;
                clearInlineError();
            });

            function saveValue() {
                const rawVal = input.value.trim();
                const parsed = parseFloat(rawVal);
                if (!isValidQuarterStep(rawVal)) {
                    input.focus();
                    const msg = 'Only whole numbers or .25, .5, .75 values are allowed (e.g. 0, 0.5, 1, 1.25, 1.5, 1.75).';
                    showInlineError('Only whole or .25, .5, .75 allowed');
                    notifyUser('Error', msg, 'error');
                    return;
                }

                saveBtn.disabled = true;
                cancelBtn.disabled = true;
                input.disabled = true;
                saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                const month = document.getElementById('month_filter') ? document.getElementById('month_filter').value : @json($selectedMonth);
                const search = document.getElementById('employee_search') ? document.getElementById('employee_search').value : '';

                fetch(updateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({
                        employee_id: row.getAttribute('data-employee-id'),
                        leave_type_id: row.getAttribute('data-leave-type-id'),
                        month: month,
                        field: field,
                        value: parsed,
                        search: search
                    })
                })
                .then(async function (res) {
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok || data.status !== 'success') {
                        throw new Error(data.message || 'Failed to update leave balance.');
                    }
                    return data;
                })
                .then(function (data) {
                    closeEditor(editor);
                    applyRowBalanceUpdate(row, data);
                    notifyUser('Success', data.message || 'Leave balance updated.', 'success');
                })
                .catch(function (err) {
                    saveBtn.disabled = false;
                    cancelBtn.disabled = false;
                    input.disabled = false;
                    saveBtn.innerHTML = '<i class="fas fa-check"></i>';
                    input.focus();
                    notifyUser('Error', err.message || 'Failed to update leave balance.', 'error');
                });
            }

            saveBtn.addEventListener('click', function (ev) {
                ev.stopPropagation();
                saveValue();
            });

            cancelBtn.addEventListener('click', function (ev) {
                ev.stopPropagation();
                closeEditor(editor);
            });

            input.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    saveValue();
                } else if (ev.key === 'Escape') {
                    ev.preventDefault();
                    closeEditor(editor);
                }
            });
        });
    })();
    @endif

    // Used Leaves Breakdown + In-Modal Add/Edit/Delete Handler
    (function () {
        const breakdownUrl = @json(route('leave.details.used_breakdown'));
        const saveEntryUrl = @json(route('leave.details.save_entry'));
        const deleteEntryUrl = @json(route('leave.details.delete_entry'));
        const csrfToken = @json(csrf_token());
        const canEdit = @json($canEditLeaves);

        const formatNumBd = formatLeaveNum;
        let currentState = { row: null, empId: null, ltId: null, month: null, entries: [] };

        function notifyBd(title, message, type) {
            if (typeof show_toastr === 'function') {
                show_toastr(title, message, type);
            } else if (typeof Swal !== 'undefined') {
                Swal.fire({
                    target: document.getElementById('usedLeavesBreakdownModal') || document.body,
                    title: title,
                    text: message,
                    icon: type === 'error' ? 'error' : 'success',
                    confirmButtonText: 'OK'
                });
            } else if (type === 'error') {
                alert(message);
            }
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        }

        function calcBusinessDaysClient(startStr, endStr) {
            if (!startStr || !endStr || startStr > endStr) return 1;
            const partsS = startStr.split('-').map(Number);
            const partsE = endStr.split('-').map(Number);
            let cur = new Date(partsS[0], partsS[1] - 1, partsS[2]);
            const end = new Date(partsE[0], partsE[1] - 1, partsE[2]);
            let days = 0;
            while (cur <= end) {
                const dow = cur.getDay(); // 0 Sun, 6 Sat
                const dom = cur.getDate();
                const isSecond = dom >= 8 && dom <= 14;
                const isFourth = dom >= 22 && dom <= 28;
                if (dow !== 0 && !(dow === 6 && (isSecond || isFourth))) {
                    days++;
                }
                cur.setDate(cur.getDate() + 1);
            }
            return Math.max(1, days);
        }

        function updateHalfDaySessionVisibility() {
            const daysInput = document.getElementById('bdDaysInput');
            const wrap = document.getElementById('bdHalfDayTypeWrap');
            if (!daysInput || !wrap) return;
            const val = parseFloat(daysInput.value);
            wrap.style.display = (!isNaN(val) && Math.abs(val - 0.5) < 0.001) ? 'block' : 'none';
        }

        function hideEntryForm() {
            const card = document.getElementById('bdLeaveFormCard');
            if (card) card.style.display = 'none';
        }

        function openEntryForm(entry) {
            if (!canEdit) return;
            const card = document.getElementById('bdLeaveFormCard');
            const titleEl = document.getElementById('bdFormTitle');
            const idEl = document.getElementById('bdEntryId');
            const startEl = document.getElementById('bdStartDate');
            const endEl = document.getElementById('bdEndDate');
            const daysEl = document.getElementById('bdDaysInput');
            const halfTypeEl = document.getElementById('bdHalfDayType');
            const reasonEl = document.getElementById('bdReasonInput');

            const defaultDate = (currentState.month || '2026-12') + '-01';
            if (entry) {
                titleEl.innerHTML = '<i class="fas fa-pen me-1"></i>' + @json(__('Edit Leave Entry'));
                idEl.value = entry.id;
                startEl.value = entry.start_date_raw || defaultDate;
                endEl.value = entry.end_date_raw || entry.start_date_raw || defaultDate;
                daysEl.value = formatNumBd(entry.days);
                halfTypeEl.value = entry.half_day_type || 'first_half';
                reasonEl.value = entry.reason && entry.reason !== '—' ? entry.reason : '';
            } else {
                titleEl.innerHTML = '<i class="fas fa-calendar-plus me-1"></i>' + @json(__('Add Leave Entry'));
                idEl.value = '';
                startEl.value = defaultDate;
                endEl.value = defaultDate;
                daysEl.value = calcBusinessDaysClient(defaultDate, defaultDate);
                halfTypeEl.value = 'first_half';
                reasonEl.value = '';
            }

            updateHalfDaySessionVisibility();
            card.style.display = 'block';
            startEl.focus();
        }

        function renderBreakdownData(data) {
            currentState.entries = data.entries || [];
            currentState.rawUsedDays = parseFloat(data.raw_used_days || 0);
            document.getElementById('breakdownSubtitle').textContent =
                data.employee_name + ' — ' + data.leave_type_title + ' (' + data.period_label + ')';
            document.getElementById('bdRawUsed').textContent = formatNumBd(data.raw_used_days);
            const adjNum = parseFloat(data.used_days_adjustment || 0);
            document.getElementById('bdAdj').textContent = (adjNum > 0 ? '+' : '') + formatNumBd(adjNum);
            const resetAdjBtn = document.getElementById('bdResetAdjBtn');
            if (resetAdjBtn) {
                resetAdjBtn.style.display = (canEdit && Math.abs(adjNum) > 0.001) ? 'inline-block' : 'none';
            }
            document.getElementById('bdFinalUsed').textContent = formatNumBd(data.used_days);
            document.getElementById('bdRemaining').textContent = data.is_unlimited ? 'Unlimited' : formatNumBd(data.remaining_days);

            const tbodyEl = document.getElementById('breakdownEntriesBody');
            const colSpan = canEdit ? 5 : 4;

            if (!currentState.entries.length) {
                tbodyEl.innerHTML = '<tr><td colspan="' + colSpan + '" class="text-center text-muted py-3">No approved leave entries found in Manage Leave for this period.</td></tr>';
                return;
            }

            tbodyEl.innerHTML = currentState.entries.map(function (item) {
                const dateTxt = item.start_date === item.end_date
                    ? escapeHtml(item.start_date)
                    : escapeHtml(item.start_date + ' to ' + item.end_date);
                const actionTd = canEdit
                    ? '<td style="padding: 9px 12px; text-align: right; white-space: nowrap;">' +
                        '<button type="button" class="btn btn-sm bd-edit-entry-btn me-1" data-entry-id="' + item.id + '" title="Edit / Reduce Leave" style="background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; padding: 2px 7px; border-radius: 6px; font-size: 11px;">' +
                            '<i class="fas fa-pen"></i>' +
                        '</button>' +
                        '<button type="button" class="btn btn-sm bd-delete-entry-btn" data-entry-id="' + item.id + '" title="Delete Entry" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 2px 7px; border-radius: 6px; font-size: 11px;">' +
                            '<i class="fas fa-trash"></i>' +
                        '</button>' +
                      '</td>'
                    : '';

                return '<tr>' +
                    '<td style="padding: 9px 12px; white-space: nowrap;">' + dateTxt + '</td>' +
                    '<td style="padding: 9px 12px; white-space: nowrap;">' + escapeHtml(item.duration) + '</td>' +
                    '<td style="padding: 9px 12px; font-weight: 700; color: #d97706;">' + formatNumBd(item.days) + '</td>' +
                    '<td style="padding: 9px 12px; color: #475569;">' + escapeHtml(item.reason) + '</td>' +
                    actionTd +
                    '</tr>';
            }).join('');
        }

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.used-breakdown-btn');
            if (!btn) return;

            const row = btn.closest('.leave-balance-row');
            if (!row) return;

            const empId = row.getAttribute('data-employee-id');
            const ltId = row.getAttribute('data-leave-type-id');
            const month = document.getElementById('month_filter') ? document.getElementById('month_filter').value : @json($selectedMonth);

            currentState = { row: row, empId: empId, ltId: ltId, month: month, entries: [] };
            hideEntryForm();

            const modalEl = document.getElementById('usedLeavesBreakdownModal');
            const loadingEl = document.getElementById('breakdownLoading');
            const contentEl = document.getElementById('breakdownContent');
            const subtitleEl = document.getElementById('breakdownSubtitle');
            const tbodyEl = document.getElementById('breakdownEntriesBody');

            loadingEl.style.display = 'block';
            contentEl.style.display = 'none';
            subtitleEl.textContent = '';
            tbodyEl.innerHTML = '';

            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else if (window.jQuery && jQuery(modalEl).modal) {
                jQuery(modalEl).modal('show');
            }

            const params = new URLSearchParams({
                employee_id: empId,
                leave_type_id: ltId,
                month: month
            });

            fetch(breakdownUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' }
            })
            .then(async function (res) {
                const data = await res.json().catch(function () { return {}; });
                if (!res.ok || data.status !== 'success') {
                    throw new Error(data.message || 'Failed to load breakdown.');
                }
                return data;
            })
            .then(function (data) {
                renderBreakdownData(data);
                loadingEl.style.display = 'none';
                contentEl.style.display = 'block';
            })
            .catch(function (err) {
                loadingEl.style.display = 'none';
                contentEl.style.display = 'block';
                const colSpan = canEdit ? 5 : 4;
                tbodyEl.innerHTML = '<tr><td colspan="' + colSpan + '" class="text-center text-danger py-3">' + escapeHtml(err.message || 'Error loading leave details.') + '</td></tr>';
            });
        });

        if (canEdit) {
            const addTopBtn = document.getElementById('bdAddLeaveTopBtn');
            const addFooterBtn = document.getElementById('bdOpenManagePopupBtn');
            const cancelBtn = document.getElementById('bdFormCancelBtn');
            const cancelX = document.getElementById('bdFormCancelX');
            const saveBtn = document.getElementById('bdFormSaveBtn');
            const startEl = document.getElementById('bdStartDate');
            const endEl = document.getElementById('bdEndDate');
            const daysEl = document.getElementById('bdDaysInput');
            const halfBtn = document.getElementById('bdHalfDayBtn');
            const resetAdjBtn = document.getElementById('bdResetAdjBtn');
            const updateBalanceUrl = @json(route('leave.details.update_balance'));

            if (resetAdjBtn) {
                resetAdjBtn.addEventListener('click', function () {
                    const search = document.getElementById('employee_search') ? document.getElementById('employee_search').value : '';
                    resetAdjBtn.disabled = true;
                    fetch(updateBalanceUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            employee_id: currentState.empId,
                            leave_type_id: currentState.ltId,
                            month: currentState.month,
                            field: 'used',
                            value: currentState.rawUsedDays || 0,
                            search: search
                        })
                    })
                    .then(async function (res) {
                        const data = await res.json().catch(function () { return {}; });
                        if (!res.ok || data.status !== 'success') {
                            throw new Error(data.message || 'Failed to reset manual adjustment.');
                        }
                        return data;
                    })
                    .then(function (data) {
                        applyRowBalanceUpdate(currentState.row, data);
                        return fetch(breakdownUrl + '?' + new URLSearchParams({
                            employee_id: currentState.empId,
                            leave_type_id: currentState.ltId,
                            month: currentState.month
                        }).toString(), { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); });
                    })
                    .then(function (bdData) {
                        if (bdData && bdData.status === 'success') {
                            renderBreakdownData(bdData);
                        }
                        notifyBd('Success', 'Manual adjustment reset to 0.', 'success');
                    })
                    .catch(function (err) {
                        notifyBd('Error', err.message || 'Failed to reset manual adjustment.', 'error');
                    })
                    .finally(function () {
                        resetAdjBtn.disabled = false;
                    });
                });
            }

            if (addTopBtn) addTopBtn.addEventListener('click', function () { openEntryForm(null); });
            if (addFooterBtn) addFooterBtn.addEventListener('click', function () { openEntryForm(null); });
            if (cancelBtn) cancelBtn.addEventListener('click', hideEntryForm);
            if (cancelX) cancelX.addEventListener('click', hideEntryForm);

            if (startEl && endEl && daysEl) {
                startEl.addEventListener('change', function () {
                    if (!endEl.value || endEl.value < startEl.value) {
                        endEl.value = startEl.value;
                    }
                    daysEl.value = calcBusinessDaysClient(startEl.value, endEl.value);
                    updateHalfDaySessionVisibility();
                });
                endEl.addEventListener('change', function () {
                    if (endEl.value && startEl.value && endEl.value < startEl.value) {
                        endEl.value = startEl.value;
                    }
                    daysEl.value = calcBusinessDaysClient(startEl.value, endEl.value);
                    updateHalfDaySessionVisibility();
                });
                daysEl.addEventListener('input', updateHalfDaySessionVisibility);
            }

            if (halfBtn && startEl && endEl && daysEl) {
                halfBtn.addEventListener('click', function () {
                    if (startEl.value) endEl.value = startEl.value;
                    daysEl.value = '0.5';
                    updateHalfDaySessionVisibility();
                });
            }

            if (saveBtn) {
                saveBtn.addEventListener('click', function () {
                    const entryId = document.getElementById('bdEntryId').value;
                    const startDate = startEl.value;
                    const endDate = endEl.value;
                    const days = parseFloat(daysEl.value);
                    const halfDayType = document.getElementById('bdHalfDayType').value;
                    const reason = document.getElementById('bdReasonInput').value.trim();
                    const search = document.getElementById('employee_search') ? document.getElementById('employee_search').value : '';

                    if (!startDate || !endDate) {
                        notifyBd('Error', 'Please select start and end dates.', 'error');
                        return;
                    }
                    if (endDate < startDate) {
                        notifyBd('Error', 'End date must be on or after start date.', 'error');
                        return;
                    }
                    if (isNaN(days) || days < 0.25 || Math.abs(days * 4 - Math.round(days * 4)) > 1e-6) {
                        notifyBd('Error', 'Days must be at least 0.25 and a multiple of 0.25 (e.g. 0.5, 1, 1.5).', 'error');
                        return;
                    }
                    if (!reason) {
                        notifyBd('Error', 'Please enter a leave reason.', 'error');
                        document.getElementById('bdReasonInput').focus();
                        return;
                    }

                    saveBtn.disabled = true;
                    const origHtml = saveBtn.innerHTML;
                    saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';

                    fetch(saveEntryUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            leave_id: entryId || null,
                            employee_id: currentState.empId,
                            leave_type_id: currentState.ltId,
                            month: currentState.month,
                            start_date: startDate,
                            end_date: endDate,
                            total_leave_days: days,
                            half_day_type: Math.abs(days - 0.5) < 0.001 ? halfDayType : null,
                            leave_reason: reason,
                            search: search
                        })
                    })
                    .then(async function (res) {
                        const data = await res.json().catch(function () { return {}; });
                        if (!res.ok || data.status !== 'success') {
                            throw new Error(data.message || 'Failed to save leave entry.');
                        }
                        return data;
                    })
                    .then(function (data) {
                        hideEntryForm();
                        renderBreakdownData(data);
                        applyRowBalanceUpdate(currentState.row, data);
                        notifyBd('Success', data.message || 'Leave entry saved.', 'success');
                    })
                    .catch(function (err) {
                        notifyBd('Error', err.message || 'Failed to save leave entry.', 'error');
                    })
                    .finally(function () {
                        saveBtn.disabled = false;
                        saveBtn.innerHTML = origHtml;
                    });
                });
            }

            document.getElementById('breakdownEntriesBody').addEventListener('click', function (e) {
                const editBtn = e.target.closest('.bd-edit-entry-btn');
                if (editBtn) {
                    const entryId = parseInt(editBtn.getAttribute('data-entry-id'), 10);
                    const found = currentState.entries.find(function (it) { return parseInt(it.id, 10) === entryId; });
                    if (found) openEntryForm(found);
                    return;
                }

                const delBtn = e.target.closest('.bd-delete-entry-btn');
                if (delBtn) {
                    const entryId = parseInt(delBtn.getAttribute('data-entry-id'), 10);
                    const found = currentState.entries.find(function (it) { return parseInt(it.id, 10) === entryId; });
                    const dateTxt = found
                        ? (found.start_date === found.end_date ? found.start_date : found.start_date + ' to ' + found.end_date)
                        : '';
                    const daysTxt = found ? (formatNumBd(found.days) + ' day' + (parseFloat(found.days) === 1 ? '' : 's')) : '';
                    const detailHtml = found
                        ? '<div style="font-size:13px;color:#475569;margin-top:4px;"><strong>' + escapeHtml(dateTxt) + '</strong> (' + escapeHtml(daysTxt) + ')<br><span style="font-size:12px;color:#64748b;">Actual Used Days will update immediately.</span></div>'
                        : 'Actual Used Days will update immediately.';

                    const executeDelete = function () {
                        delBtn.disabled = true;
                        const search = document.getElementById('employee_search') ? document.getElementById('employee_search').value : '';

                        fetch(deleteEntryUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify({
                                leave_id: entryId,
                                employee_id: currentState.empId,
                                leave_type_id: currentState.ltId,
                                month: currentState.month,
                                search: search
                            })
                        })
                        .then(async function (res) {
                            const data = await res.json().catch(function () { return {}; });
                            if (!res.ok || data.status !== 'success') {
                                throw new Error(data.message || 'Failed to delete leave entry.');
                            }
                            return data;
                        })
                        .then(function (data) {
                            hideEntryForm();
                            renderBreakdownData(data);
                            applyRowBalanceUpdate(currentState.row, data);
                            notifyBd('Success', data.message || 'Leave entry deleted.', 'success');
                        })
                        .catch(function (err) {
                            delBtn.disabled = false;
                            notifyBd('Error', err.message || 'Failed to delete leave entry.', 'error');
                        });
                    };

                    if (typeof Swal !== 'undefined') {
                        const modalEl = document.getElementById('usedLeavesBreakdownModal');
                        Swal.fire({
                            target: modalEl || document.body,
                            title: 'Remove Leave Entry?',
                            html: detailHtml,
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Yes, Remove',
                            cancelButtonText: 'Cancel',
                            reverseButtons: true,
                            buttonsStyling: false,
                            customClass: {
                                popup: 'rounded-4 shadow-lg',
                                confirmButton: 'btn btn-danger px-4 ms-2',
                                cancelButton: 'btn btn-light border px-4'
                            }
                        }).then(function (result) {
                            if (result.isConfirmed) {
                                executeDelete();
                            }
                        });
                    } else if (confirm('Remove this leave entry? Actual Used Days will update immediately.')) {
                        executeDelete();
                    }
                }
            });
        }
    })();
</script>
@endpush
