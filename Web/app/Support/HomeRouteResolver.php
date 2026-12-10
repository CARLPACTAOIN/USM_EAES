<?php

namespace App\Support;

use App\Models\AdminAssignment;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;

class HomeRouteResolver
{
    public function resolve(User $user): string
    {
        if ($this->hasDashboardRole($user)) {
            return 'dashboard';
        }

        if ($this->hasWorkflowRoleOrAppointment($user)) {
            return 'dashboard.workflow-tasks.index';
        }

        return $user->hasRole('Student') ? 'portal' : 'account.no-workspace';
    }

    public function canAccessWorkflowTasks(User $user): bool
    {
        if ($user->hasRole(AdminAssignmentService::OSA_ROLE)) {
            return $user->hasEffectiveOsaAuthority();
        }

        return $this->hasDashboardRole($user) || $this->hasWorkflowRoleOrAppointment($user);
    }

    private function hasDashboardRole(User $user): bool
    {
        return $user->hasAnyRole(array_diff(AdminAssignmentService::ADMIN_ROLES, ['Venue Custodian']));
    }

    private function hasWorkflowRoleOrAppointment(User $user): bool
    {
        return $user->hasAnyRole(['Venue Custodian', 'Chief Security', 'Faculty'])
            || $user->adminAssignments()
                ->currentlyEffective()
                ->where('source_type', AdminAssignment::SOURCE_OSA_DESIGNATION)
                ->whereIn('role_name', array_keys(AdminAssignmentService::INSTITUTIONAL_APPOINTMENTS))
                ->whereHas('schoolYear', fn ($year) => $year->where('status', '!=', SchoolYear::STATUS_CLOSED))
                ->where(fn ($term) => $term->whereNull('term_start')->orWhereDate('term_start', '<=', today()))
                ->where(fn ($term) => $term->whereNull('term_end')->orWhereDate('term_end', '>=', today()))
                ->exists();
    }
}
