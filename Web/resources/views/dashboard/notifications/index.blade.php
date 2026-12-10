<x-layouts.app :title="'Notifications — Eventia'">
    @php
        $usesAdminSidebar = auth()->user()->hasAnyRole(\App\Support\Navigation\SidebarNavigation::ADMIN_ROLES);
        $usesStudentSidebar = auth()->user()->hasRole('Student');
    @endphp
    @if($usesAdminSidebar || $usesStudentSidebar)
        <x-breadcrumb :items="[
            $usesAdminSidebar
                ? ['label' => 'Home', 'url' => route('dashboard')]
                : ['label' => 'Portal home', 'url' => route('portal')],
            ['label' => 'Notifications'],
        ]" />
    @endif
    @livewire('dashboard.notification-center')
</x-layouts.app>
