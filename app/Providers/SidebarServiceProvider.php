<?php

namespace App\Providers;

use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class SidebarServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     * 
     * Shares cached badge counts with sidebar and topbar views
     * to prevent 7+ DB queries on every page load.
     */
    public function boot(): void
    {
        View::composer(['layouts.sidebar', 'layouts.topbar'], function ($view) {
            if (!Auth::check()) {
                return;
            }

            $user = Auth::user();
            $cacheKey = "sidebar_badges_{$user->id}";
            $cacheTtl = 30; // seconds — short enough to be "near real-time"

            $badges = Cache::remember($cacheKey, $cacheTtl, function () use ($user) {
                $data = [
                    'pendingApprovalCount' => 0,
                    'pendingLeaveCount' => 0,
                    'presdirPendingCount' => 0,
                    'presdirLeaveCount' => 0,
                    'pendingPOCount' => 0,
                    'pendingInvoiceCount' => 0,
                    'pendingLoanCount' => 0,
                    'unreadNotifCount' => 0,
                    'revisionCount' => 0,
                ];

                // Unread notifications count (used in topbar)
                $data['unreadNotifCount'] = $user->unreadNotifications()->count();

                // Documents needing user's revision or amount confirmation
                $data['revisionCount'] = \App\Models\Document::where('user_id', $user->id)
                    ->whereIn('status', ['revision', 'pending_requester_confirmation'])
                    ->count();

                // Pending approvals for this user (documents assigned to them)
                $data['pendingApprovalCount'] = $user->pendingApprovals()->count();

                // Leave request counts — uses current_approver_id (synced with 4-step system)
                $data['pendingLeaveCount'] = $this->getPendingLeaveCount($user);

                // Executive / Presiden Direktur specific
                if ($user->can('menu-executive-dashboard') || $user->hasRole('presiden_direktur')) {
                    $data['presdirPendingCount'] = \App\Models\Document::where('status', 'presiden_review')
                        ->where('current_approver_id', $user->id)
                        ->count();

                    // Count leave requests assigned to presiden via current_approver_id
                    $data['presdirLeaveCount'] = \App\Models\LeaveRequest::where('current_approver_id', $user->id)
                        ->whereIn('status', [
                            'pending', 'pending_supervisor', 'pending_manager',
                            'pending_hrd', 'pending_hr', 'pending_hr_final',
                        ])
                        ->count();
                }

                // Finance badges based on permissions matching the sidebar (Zero Hardcoding)
                if (feature_active('module_finance')) {
                    if ($user->canAny(['create-po', 'manage-purchasing', 'view-finance-documents', 'print-po']) || $user->hasAnyRole(['finance', 'Manager Finance'])) {
                        $data['pendingPOCount'] = \App\Models\Document::where('status', 'approved')
                            ->whereIn('approval_type', ['po', 'po_internal'])
                            ->whereDoesntHave('purchaseOrder')
                            ->count();
                    }

                    if ($user->canAny(['create-invoice', 'view-finance-documents', 'print-invoice']) || $user->hasAnyRole(['finance', 'Manager Finance'])) {
                        $data['pendingInvoiceCount'] = \App\Models\Document::where('status', 'approved')
                            ->where('approval_type', 'invoice')
                            ->whereDoesntHave('invoice')
                            ->count();
                    }
                }

                if (feature_active('module_loan') && ($user->canAny(['manage-budget', 'create-invoice', 'manage-purchasing']) || $user->hasAnyRole(['finance', 'Manager Finance']))) {
                    $data['pendingLoanCount'] = \App\Models\EmployeeLoan::where('status', 'pending_disbursement')->count();
                }

                return $data;
            });

            $view->with('sidebarBadges', $badges);
        });
    }

    /**
     * Calculate pending leave count based on user role.
     * Uses current_approver_id as primary source (synced with 4-step approval system).
     * Falls back to role-based query for unassigned leave requests.
     */
    private function getPendingLeaveCount($user): int
    {
        // Primary: count leave requests directly assigned to this user via current_approver_id
        $assignedCount = \App\Models\LeaveRequest::where('current_approver_id', $user->id)
            ->whereIn('status', [
                'pending', 'pending_supervisor', 'pending_manager',
                'pending_hrd', 'pending_hr', 'pending_hr_final',
            ])
            ->where('user_id', '!=', $user->id) // Never count own requests
            ->count();

        // Secondary: count unassigned requests that match role-based fallback
        $unassignedCount = $this->getUnassignedLeaveCount($user);

        return $assignedCount + $unassignedCount;
    }

    /**
     * Count unassigned leave requests that this user could approve based on role.
     * Only counts leave requests where current_approver_id is NULL (not yet assigned).
     */
    private function getUnassignedLeaveCount($user): int
    {
        $baseQuery = \App\Models\LeaveRequest::whereNull('current_approver_id')
            ->where('user_id', '!=', $user->id)
            ->whereIn('status', [
                'pending', 'pending_supervisor', 'pending_manager',
                'pending_hrd', 'pending_hr', 'pending_hr_final',
            ]);

        // Supervisor: staff in same dept with pending_supervisor
        if ($user->hasRole('supervisor')) {
            return (clone $baseQuery)
                ->whereIn('status', ['pending', 'pending_supervisor'])
                ->whereHas('user', fn($u) => $u->where('department', $user->department)->role('staff'))
                ->count();
        }

        // Manager non-HR
        $isHR = is_hr_department($user->department) || $user->hasAnyRole(['manager_hrga', 'hrd', 'hrd_coordinator', 'direktur_hr']);
        if ($user->hasRole('manager') && !$isHR) {
            return (clone $baseQuery)
                ->whereIn('status', ['pending', 'pending_supervisor', 'pending_manager'])
                ->whereHas('user', fn($u) => $u->where('department', $user->department))
                ->count();
        }

        // HR Manager (manager in HR/HRGA or manager_hrga role)
        if ($user->hasRole('manager_hrga') || ($user->hasRole('manager') && $isHR)) {
            return (clone $baseQuery)
                ->where(function ($q) use ($user) {
                    $q->whereIn('status', ['pending_hr', 'pending_hr_final', 'pending_hrd'])
                        ->where('user_id', '!=', $user->id);
                })
                ->count();
        }

        // HRD Coordinator
        if ($user->hasRole('hrd_coordinator')) {
            return (clone $baseQuery)
                ->whereIn('status', ['pending_hrd'])
                ->count();
        }

        // HRD
        if ($user->hasRole('hrd')) {
            return (clone $baseQuery)
                ->whereIn('status', ['pending_hrd', 'pending_hr', 'pending_hr_final'])
                ->count();
        }

        // Directors (Division Directors, HR Director, etc.)
        $directorRoles = $user->getRoleNames()->filter(fn($r) => str_starts_with($r, 'direktur_') || $r === 'direktur')->toArray();
        if (!empty($directorRoles)) {
            // Find departments mapped dynamically to these director roles in the Department model
            $managedDepts = \App\Models\Department::allActive()
                ->whereIn('director_role', $directorRoles)
                ->pluck('name')
                ->toArray();

            // Include user's own department if assigned
            if ($user->department && !in_array($user->department, $managedDepts)) {
                $managedDepts[] = $user->department;
            }

            if (!empty($managedDepts)) {
                return (clone $baseQuery)
                    ->whereIn('status', ['pending', 'pending_manager'])
                    ->whereHas('user', fn($u) => $u->role('manager')->whereIn('department', $managedDepts))
                    ->count();
            }
        }

        // Admin
        if ($user->hasRole('admin')) {
            return (clone $baseQuery)
                ->whereIn('status', ['pending', 'pending_hr', 'pending_hr_final'])
                ->count();
        }

        return 0;
    }
}
