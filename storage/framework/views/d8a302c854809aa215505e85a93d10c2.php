

<?php $__env->startSection('page-title'); ?>
    <?php echo e(__('Leave Details')); ?>

<?php $__env->stopSection(); ?>

<?php $__env->startSection('breadcrumb'); ?>
    <li class="breadcrumb-item"><a href="<?php echo e(route('dashboard')); ?>"><?php echo e(__('Home')); ?></a></li>
    <li class="breadcrumb-item"><a href="<?php echo e(route('leave.index')); ?>"><?php echo e(__('Leave')); ?></a></li>
    <li class="breadcrumb-item"><?php echo e(__('Leave Details')); ?></li>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('content'); ?>
<?php
    $canEditLeaves = (\Auth::user()->type !== 'employee' && \Auth::user()->can('Manage Leave') && strtotime($selectedMonth . '-01') >= strtotime('2026-10-01'));
?>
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
</style>


<div class="ld-filter-bar">
    <div class="filter-group">
        <label for="month_filter"><?php echo e(__('Select Month')); ?></label>
        <input type="month" id="month_filter" name="month" class="form-control"
               value="<?php echo e($selectedMonth); ?>" onchange="updateFilters()">
    </div>
    <div class="filter-group">
        <label for="employee_search"><?php echo e(__('Search Employee')); ?></label>
        <div class="search-input-wrap">
            <i class="fas fa-search search-icon"></i>
            <input type="text" id="employee_search" name="search" class="form-control"
                   value="<?php echo e(request()->get('search')); ?>"
                   placeholder="<?php echo e(__('Search by name or email…')); ?>"
                   onkeyup="handleSearch(event)">
        </div>
    </div>
    <?php if(request()->get('search')): ?>
        <div class="filter-group" style="justify-content: flex-end; flex: 0 0 auto;">
            <label>&nbsp;</label>
            <a href="?month=<?php echo e($selectedMonth); ?>"
               class="btn btn-sm"
               style="border: 1.5px solid #e2e8f0; border-radius: 9px; color: #64748b; background: #f8fafc; padding: 9px 16px; font-size: 13px; font-weight: 600; text-decoration: none;">
                <i class="fas fa-times me-1"></i><?php echo e(__('Clear')); ?>

            </a>
        </div>
    <?php endif; ?>
</div>


<div class="ld-stats-row">
    <div class="stat-card sc-primary">
        <div class="stat-icon ic-primary"><i class="fas fa-calendar-alt"></i></div>
        <div class="stat-text">
            <div class="stat-label"><?php echo e(__('Total Leaves')); ?></div>
            <div class="stat-value"><span id="stat-total-leaves"><?php echo e($monthlySummary['total_leaves']); ?></span><span class="stat-unit">Days</span></div>
        </div>
    </div>
    <div class="stat-card sc-success">
        <div class="stat-icon ic-success"><i class="fas fa-plus-circle"></i></div>
        <div class="stat-text">
            <div class="stat-label"><?php echo e(__('Credited Leaves')); ?></div>
            <div class="stat-value"><span id="stat-credited-leaves"><?php echo e($monthlySummary['credited_leaves']); ?></span><span class="stat-unit">Days</span></div>
        </div>
    </div>
    <div class="stat-card sc-warning">
        <div class="stat-icon ic-warning"><i class="fas fa-minus-circle"></i></div>
        <div class="stat-text">
            <div class="stat-label"><?php echo e(__('Used Leaves')); ?></div>
            <div class="stat-value"><span id="stat-used-leaves"><?php echo e($monthlySummary['used_leaves']); ?></span><span class="stat-unit">Days</span></div>
        </div>
    </div>
    <div class="stat-card sc-info">
        <div class="stat-icon ic-info"><i class="fas fa-hourglass-half"></i></div>
        <div class="stat-text">
            <div class="stat-label"><?php echo e(__('Remaining Leaves')); ?></div>
            <div class="stat-value"><span id="stat-remaining-leaves"><?php echo e($monthlySummary['remaining_leaves']); ?></span><span class="stat-unit">Days</span></div>
        </div>
    </div>
</div>


<?php if($contractConfirmEmployees->count() > 0): ?>
<div class="category-section">
    <div class="category-header">
        <div class="cat-icon ci-orange"><i class="fas fa-user-check"></i></div>
        <div>
            <h4><?php echo e(__('Contract (Confirm) Employees')); ?></h4>
            <div class="cat-subtitle"><?php echo e(__('Confirmed contract & consultant staff')); ?></div>
        </div>
        <span class="cat-badge" style="background: rgba(232,89,12,0.1); color: #e8590c;">
            <?php echo e($contractConfirmEmployees->count()); ?> <?php echo e(__('Employees')); ?>

        </span>
    </div>
    <div class="ld-table-card">
        <table class="table">
            <thead>
                <tr>
                    <th><?php echo e(__('Leave Type')); ?></th>
                    <th><?php echo e(__('Allocated Days')); ?></th>
                    <th><?php echo e(__('Carried Forward')); ?></th>
                    <th><?php echo e(__('Used Days')); ?></th>
                    <th><?php echo e(__('Remaining Days')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $leaveDetails['contract_confirm']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $employeeDetail): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $emp = $employeeDetail['employee'];
                        $leaveBalances = $employeeDetail['leave_balances'];
                        $initials = collect(explode(' ', $emp->name))->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                    ?>
                    <tr class="emp-row">
                        <td colspan="5">
                            <div class="d-flex align-items-center">
                                <div class="emp-avatar"><?php echo e($initials); ?></div>
                                <div>
                                    <div class="emp-name"><?php echo e($emp->name); ?></div>
                                    <div class="emp-email"><?php echo e($emp->email); ?></div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php $__currentLoopData = $leaveBalances; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $leaveBalance): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr class="leave-balance-row" data-employee-id="<?php echo e($emp->id); ?>" data-leave-type-id="<?php echo e($leaveBalance['leave_type']->id); ?>">
                            <td style="padding-left: 28px !important;">
                                <span class="leave-type-name"><?php echo e($leaveBalance['leave_type']->title); ?></span>
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="badge" style="background: rgba(14,165,233,0.12); color: #0ea5e9; font-size: 10px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 6px;"><?php echo e(__('Unlimited')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-allocated">
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="text-muted"><?php echo e(__('N/A')); ?></span>
                                <?php elseif($canEditLeaves): ?>
                                    <span class="editable-leave-val days-value" style="color: #475569;"
                                          data-field="allocated"
                                          data-value="<?php echo e($leaveBalance['allocated_days']); ?>"
                                          title="<?php echo e(__('Click to edit allocated leaves')); ?>">
                                        <span class="val-num"><?php echo e($leaveBalance['allocated_days']); ?></span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="days-value" style="color: #475569;"><?php echo e($leaveBalance['allocated_days']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($leaveBalance['carried_forward_days'] > 0): ?>
                                    <span class="days-value text-success">+<?php echo e($leaveBalance['carried_forward_days']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="days-value" style="color: #f59e0b;"><?php echo e($leaveBalance['used_days']); ?></span>
                                <?php if(isset($leaveBalance['used_this_month']) && $leaveBalance['used_this_month'] > 0 && $leaveBalance['used_this_month'] != $leaveBalance['used_days']): ?>
                                    <small class="text-muted d-block" style="font-size: 11px;">(<?php echo e($leaveBalance['used_this_month']); ?> <?php echo e(__('this month')); ?>)</small>
                                <?php endif; ?>
                            </td>
                            <td class="cell-remaining">
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="days-value text-info"><?php echo e(__('Unlimited')); ?></span>
                                <?php elseif($canEditLeaves): ?>
                                    <span class="editable-leave-val days-value <?php echo e($leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger'); ?>"
                                          data-field="remaining"
                                          data-value="<?php echo e($leaveBalance['remaining_days']); ?>"
                                          title="<?php echo e(__('Click to edit remaining leaves')); ?>">
                                        <span class="val-num"><?php echo e($leaveBalance['remaining_days']); ?></span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="days-value <?php echo e($leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger'); ?>">
                                        <?php echo e($leaveBalance['remaining_days']); ?>

                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>


<?php if($contractNotConfirmEmployees->count() > 0): ?>
<div class="category-section">
    <div class="category-header">
        <div class="cat-icon ci-amber"><i class="fas fa-user-clock"></i></div>
        <div>
            <h4><?php echo e(__('Contract (Not Confirm) Employees')); ?></h4>
            <div class="cat-subtitle"><?php echo e(__('Unconfirmed contract & consultant staff')); ?></div>
        </div>
        <span class="cat-badge" style="background: rgba(245,158,11,0.12); color: #d97706;">
            <?php echo e($contractNotConfirmEmployees->count()); ?> <?php echo e(__('Employees')); ?>

        </span>
    </div>
    <div class="ld-table-card">
        <table class="table">
            <thead>
                <tr>
                    <th><?php echo e(__('Leave Type')); ?></th>
                    <th><?php echo e(__('Allocated Days')); ?></th>
                    <th><?php echo e(__('Carried Forward')); ?></th>
                    <th><?php echo e(__('Used Days')); ?></th>
                    <th><?php echo e(__('Remaining Days')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $leaveDetails['contract_not_confirm']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $employeeDetail): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $emp = $employeeDetail['employee'];
                        $leaveBalances = $employeeDetail['leave_balances'];
                        $initials = collect(explode(' ', $emp->name))->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                    ?>
                    <tr class="emp-row">
                        <td colspan="5">
                            <div class="d-flex align-items-center">
                                <div class="emp-avatar" style="background: linear-gradient(135deg, #f59e0b, #fbbf24);"><?php echo e($initials); ?></div>
                                <div>
                                    <div class="emp-name"><?php echo e($emp->name); ?></div>
                                    <div class="emp-email"><?php echo e($emp->email); ?></div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php $__currentLoopData = $leaveBalances; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $leaveBalance): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr class="leave-balance-row" data-employee-id="<?php echo e($emp->id); ?>" data-leave-type-id="<?php echo e($leaveBalance['leave_type']->id); ?>">
                            <td style="padding-left: 28px !important;">
                                <span class="leave-type-name"><?php echo e($leaveBalance['leave_type']->title); ?></span>
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="badge" style="background: rgba(14,165,233,0.12); color: #0ea5e9; font-size: 10px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 6px;"><?php echo e(__('Unlimited')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-allocated">
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="text-muted"><?php echo e(__('N/A')); ?></span>
                                <?php elseif($canEditLeaves): ?>
                                    <span class="editable-leave-val days-value" style="color: #475569;"
                                          data-field="allocated"
                                          data-value="<?php echo e($leaveBalance['allocated_days']); ?>"
                                          title="<?php echo e(__('Click to edit allocated leaves')); ?>">
                                        <span class="val-num"><?php echo e($leaveBalance['allocated_days']); ?></span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="days-value" style="color: #475569;"><?php echo e($leaveBalance['allocated_days']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($leaveBalance['carried_forward_days'] > 0): ?>
                                    <span class="days-value text-success">+<?php echo e($leaveBalance['carried_forward_days']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="days-value" style="color: #f59e0b;"><?php echo e($leaveBalance['used_days']); ?></span>
                                <?php if(isset($leaveBalance['used_this_month']) && $leaveBalance['used_this_month'] > 0 && $leaveBalance['used_this_month'] != $leaveBalance['used_days']): ?>
                                    <small class="text-muted d-block" style="font-size: 11px;">(<?php echo e($leaveBalance['used_this_month']); ?> <?php echo e(__('this month')); ?>)</small>
                                <?php endif; ?>
                            </td>
                            <td class="cell-remaining">
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="days-value text-info"><?php echo e(__('Unlimited')); ?></span>
                                <?php elseif($canEditLeaves): ?>
                                    <span class="editable-leave-val days-value <?php echo e($leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger'); ?>"
                                          data-field="remaining"
                                          data-value="<?php echo e($leaveBalance['remaining_days']); ?>"
                                          title="<?php echo e(__('Click to edit remaining leaves')); ?>">
                                        <span class="val-num"><?php echo e($leaveBalance['remaining_days']); ?></span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="days-value <?php echo e($leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger'); ?>">
                                        <?php echo e($leaveBalance['remaining_days']); ?>

                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>


<?php if($payrollEmployees->count() > 0): ?>
<div class="category-section">
    <div class="category-header">
        <div class="cat-icon ci-green"><i class="fas fa-users"></i></div>
        <div>
            <h4><?php echo e(__('Payroll Employees')); ?></h4>
            <div class="cat-subtitle"><?php echo e(__('Full-time payroll staff')); ?></div>
        </div>
        <span class="cat-badge" style="background: rgba(34,197,94,0.12); color: #16a34a;">
            <?php echo e($payrollEmployees->count()); ?> <?php echo e(__('Employees')); ?>

        </span>
    </div>
    <div class="ld-table-card">
        <table class="table">
            <thead>
                <tr>
                    <th><?php echo e(__('Leave Type')); ?></th>
                    <th><?php echo e(__('Allocated Days')); ?></th>
                    <th><?php echo e(__('Carried Forward')); ?></th>
                    <th><?php echo e(__('Used Days')); ?></th>
                    <th><?php echo e(__('Remaining Days')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $leaveDetails['payroll']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $employeeDetail): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $emp = $employeeDetail['employee'];
                        $leaveBalances = $employeeDetail['leave_balances'];
                        $initials = collect(explode(' ', $emp->name))->map(fn($w) => strtoupper(substr($w,0,1)))->take(2)->implode('');
                    ?>
                    <tr class="emp-row">
                        <td colspan="5">
                            <div class="d-flex align-items-center">
                                <div class="emp-avatar" style="background: linear-gradient(135deg, #22c55e, #4ade80);"><?php echo e($initials); ?></div>
                                <div>
                                    <div class="emp-name"><?php echo e($emp->name); ?></div>
                                    <div class="emp-email"><?php echo e($emp->email); ?></div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php $__currentLoopData = $leaveBalances; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $leaveBalance): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr class="leave-balance-row" data-employee-id="<?php echo e($emp->id); ?>" data-leave-type-id="<?php echo e($leaveBalance['leave_type']->id); ?>">
                            <td style="padding-left: 28px !important;">
                                <span class="leave-type-name"><?php echo e($leaveBalance['leave_type']->title); ?></span>
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="badge" style="background: rgba(14,165,233,0.12); color: #0ea5e9; font-size: 10px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 6px;"><?php echo e(__('Unlimited')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-allocated">
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="text-muted"><?php echo e(__('N/A')); ?></span>
                                <?php elseif($canEditLeaves): ?>
                                    <span class="editable-leave-val days-value" style="color: #475569;"
                                          data-field="allocated"
                                          data-value="<?php echo e($leaveBalance['allocated_days']); ?>"
                                          title="<?php echo e(__('Click to edit allocated leaves')); ?>">
                                        <span class="val-num"><?php echo e($leaveBalance['allocated_days']); ?></span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="days-value" style="color: #475569;"><?php echo e($leaveBalance['allocated_days']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($leaveBalance['carried_forward_days'] > 0): ?>
                                    <span class="days-value text-success">+<?php echo e($leaveBalance['carried_forward_days']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="days-value" style="color: #f59e0b;"><?php echo e($leaveBalance['used_days']); ?></span>
                                <?php if(isset($leaveBalance['used_this_month']) && $leaveBalance['used_this_month'] > 0 && $leaveBalance['used_this_month'] != $leaveBalance['used_days']): ?>
                                    <small class="text-muted d-block" style="font-size: 11px;">(<?php echo e($leaveBalance['used_this_month']); ?> <?php echo e(__('this month')); ?>)</small>
                                <?php endif; ?>
                            </td>
                            <td class="cell-remaining">
                                <?php if($leaveBalance['is_unlimited']): ?>
                                    <span class="days-value text-info"><?php echo e(__('Unlimited')); ?></span>
                                <?php elseif($canEditLeaves): ?>
                                    <span class="editable-leave-val days-value <?php echo e($leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger'); ?>"
                                          data-field="remaining"
                                          data-value="<?php echo e($leaveBalance['remaining_days']); ?>"
                                          title="<?php echo e(__('Click to edit remaining leaves')); ?>">
                                        <span class="val-num"><?php echo e($leaveBalance['remaining_days']); ?></span>
                                        <i class="fas fa-pen edit-hint-icon"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="days-value <?php echo e($leaveBalance['remaining_days'] > 0 ? 'text-success' : 'text-danger'); ?>">
                                        <?php echo e($leaveBalance['remaining_days']); ?>

                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>


<?php if($contractConfirmEmployees->count() == 0 && $contractNotConfirmEmployees->count() == 0 && $payrollEmployees->count() == 0): ?>
<div class="empty-state">
    <div class="empty-icon"><i class="fas fa-users"></i></div>
    <?php if(request()->get('search')): ?>
        <h5 style="font-weight: 700; color: #1e293b;"><?php echo e(__('No results found')); ?></h5>
        <p class="text-muted" style="max-width: 340px; margin: 8px auto 0;"><?php echo e(__('No employees matched your search. Try a different name or email.')); ?></p>
        <a href="?month=<?php echo e($selectedMonth); ?>" class="btn btn-sm mt-3" style="border: 1.5px solid #e2e8f0; border-radius: 9px; color: #64748b; background: #f8fafc; padding: 8px 18px; font-size: 13px; font-weight: 600;">
            <i class="fas fa-times me-1"></i><?php echo e(__('Clear Search')); ?>

        </a>
    <?php else: ?>
        <h5 style="font-weight: 700; color: #1e293b;"><?php echo e(__('No employees found')); ?></h5>
        <p class="text-muted" style="max-width: 340px; margin: 8px auto 0;"><?php echo e(__('There are no employees in the system yet.')); ?></p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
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

    <?php if($canEditLeaves): ?>
    (function () {
        const updateUrl = <?php echo json_encode(route('leave.details.update_balance'), 15, 512) ?>;
        const csrfToken = <?php echo json_encode(csrf_token(), 15, 512) ?>;

        function notifyUser(title, message, type) {
            if (typeof show_toastr === 'function') {
                show_toastr(title, message, type);
            }
        }

        function formatNum(val) {
            const n = parseFloat(val);
            if (isNaN(n)) return '0';
            return Number.isInteger(n) ? String(n) : String(parseFloat(n.toFixed(2)));
        }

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
            input.step = '0.5';
            input.min = '0';
            input.max = '999';
            input.value = formatNum(currentVal);

            const errMsg = document.createElement('div');
            errMsg.className = 'inline-leave-err';
            errMsg.textContent = 'Only whole or .5 allowed (e.g. 0.5, 1, 1.5, 2)';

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

            function isValidHalfStep(str) {
                if (!str) return false;
                if (!/^(\d+(\.(0|00|5|50))?|\.(5|50))$/.test(str)) return false;
                const n = parseFloat(str);
                return !isNaN(n) && n >= 0 && n <= 999 && Math.abs(n * 2 - Math.round(n * 2)) < 1e-6;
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

            let lastAllowedVal = isValidHalfStep(input.value) ? input.value : '';

            input.addEventListener('input', function () {
                const v = input.value.trim();
                if (v === '') {
                    lastAllowedVal = '';
                    clearInlineError();
                    return;
                }
                // Block any fractional part other than .0 or .5 immediately while typing (e.g. block 3.3)
                if (!/^\d*(\.(0|5)?)?$/.test(v)) {
                    input.value = lastAllowedVal;
                    showInlineError('Only whole or .5 allowed (e.g. 0.5, 1, 1.5, 2)');
                    return;
                }
                lastAllowedVal = v;
                clearInlineError();
            });

            function saveValue() {
                const rawVal = input.value.trim();
                const parsed = parseFloat(rawVal);
                if (!isValidHalfStep(rawVal)) {
                    input.focus();
                    const msg = 'Only whole numbers or .5 half-days are allowed (e.g. 0, 0.5, 1, 1.5, 2).';
                    showInlineError('Only whole or .5 allowed (e.g. 0.5, 1, 1.5, 2)');
                    notifyUser('Error', msg, 'error');
                    return;
                }

                saveBtn.disabled = true;
                cancelBtn.disabled = true;
                input.disabled = true;
                saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                const month = document.getElementById('month_filter') ? document.getElementById('month_filter').value : <?php echo json_encode($selectedMonth, 15, 512) ?>;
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

                    // Update Allocated cell on this row
                    const allocSpan = row.querySelector('.cell-allocated .editable-leave-val');
                    if (allocSpan) {
                        const fmtAlloc = formatNum(data.allocated_days);
                        allocSpan.setAttribute('data-value', fmtAlloc);
                        const numEl = allocSpan.querySelector('.val-num');
                        if (numEl) numEl.textContent = fmtAlloc;
                    }

                    // Update Remaining cell on this row
                    const remSpan = row.querySelector('.cell-remaining .editable-leave-val');
                    if (remSpan) {
                        const fmtRem = formatNum(data.remaining_days);
                        remSpan.setAttribute('data-value', fmtRem);
                        const numEl = remSpan.querySelector('.val-num');
                        if (numEl) numEl.textContent = fmtRem;
                        remSpan.classList.remove('text-success', 'text-danger');
                        remSpan.classList.add(parseFloat(data.remaining_days) > 0 ? 'text-success' : 'text-danger');
                    }

                    // Update top 4 Stat Cards
                    if (data.summary) {
                        const elTotal = document.getElementById('stat-total-leaves');
                        const elCredited = document.getElementById('stat-credited-leaves');
                        const elUsed = document.getElementById('stat-used-leaves');
                        const elRem = document.getElementById('stat-remaining-leaves');
                        if (elTotal) elTotal.textContent = formatNum(data.summary.total_leaves);
                        if (elCredited) elCredited.textContent = formatNum(data.summary.credited_leaves);
                        if (elUsed) elUsed.textContent = formatNum(data.summary.used_leaves);
                        if (elRem) elRem.textContent = formatNum(data.summary.remaining_leaves);
                    }

                    row.classList.remove('row-flash-saved');
                    void row.offsetWidth;
                    row.classList.add('row-flash-saved');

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
    <?php endif; ?>
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.admin', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?><?php /**PATH C:\xampp\htdocs\hrm-archivista\resources\views/leave/leave_details.blade.php ENDPATH**/ ?>