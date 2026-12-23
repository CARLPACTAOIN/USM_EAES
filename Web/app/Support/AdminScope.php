<?php

namespace App\Support;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Services\AdminAssignmentService;

class AdminScope
{
    public function __construct(
        public readonly ?AdminAssignment $assignment,
        public readonly string $roleName,
        public readonly ?string $organizationId,
        public readonly ?string $collegeId,
        public readonly ?string $departmentId,
        public readonly ?string $schoolYearId,
        public readonly ?Organization $organization,
        public readonly ?College $college,
    ) {}

    public function isSuperAdmin(): bool
    {
        return $this->roleName === 'Super Admin (OSA)';
    }

    public function isUsgAdmin(): bool
    {
        return $this->roleName === 'USG Admin';
    }

    public function isLsgAdmin(): bool
    {
        return $this->roleName === 'LSG Admin';
    }

    public function isAcademicUnitAdmin(): bool
    {
        return $this->roleName === 'Academic Unit Admin';
    }

    public function isOfficeEventAdmin(): bool
    {
        return $this->roleName === 'Office Event Admin';
    }

    public function isHrAdmin(): bool
    {
        return $this->roleName === 'HR Admin';
    }

    public function isOrganizationScoped(): bool
    {
        return filled($this->organizationId);
    }

    public function isCollegeScoped(): bool
    {
        return filled($this->collegeId);
    }

    public function canAccessOrganization(?Organization $organization): bool
    {
        if (! $organization) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if (filled($this->schoolYearId) && filled($this->organizationId)) {
            return $organization->id === $this->organizationId;
        }

        if ($this->isUsgAdmin()) {
            return $organization->type === 'usg' || $organization->id === $this->organizationId;
        }

        if ($this->isLsgAdmin()) {
            return filled($this->collegeId) && $organization->college_id === $this->collegeId;
        }

        if ($this->isAcademicUnitAdmin()) {
            return filled($this->departmentId) && $organization->department_id === $this->departmentId;
        }

        return filled($this->organizationId) && $organization->id === $this->organizationId;
    }

    public function canAccessDepartment(?Department $department): bool
    {
        if (! $department) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->isAcademicUnitAdmin()) {
            return filled($this->departmentId) && $department->id === $this->departmentId;
        }

        if ($this->isLsgAdmin()) {
            return filled($this->collegeId) && $department->college_id === $this->collegeId;
        }

        return false;
    }

    public function internalYearId(): ?string
    {
        if (! $this->organizationId || ! in_array($this->roleName, AdminAssignmentService::OSA_ASSIGNABLE_ROLES, true)) {
            return null;
        }

        // Yearless appointments carry authority for the active year only.
        return $this->schoolYearId ?? SchoolYear::active()?->id;
    }

    public function canAccessEvent(Event $event): bool
    {
        if ($event->isInternal()) {
            return $event->organization_id === $this->organizationId
                && $event->school_year_id && $event->school_year_id === $this->internalYearId();
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->matchesEventSchoolYear($event)) {
            return false;
        }

        if (filled($this->departmentId) && filled($event->department_id) && $this->departmentId !== $event->department_id) {
            return false;
        }

        $event->loadMissing('organization');

        return $this->canAccessOrganization($event->organization);
    }

    public function matchesEventSchoolYear(Event $event): bool
    {
        return $this->isSuperAdmin() || ! $event->school_year_id || (
            (! $this->schoolYearId || $this->schoolYearId === $event->school_year_id)
            && ! $event->isFromClosedSchoolYear()
        );
    }
}
