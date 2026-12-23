<x-layouts.app title="My account — Eventia">
    <div class="max-w-3xl space-y-6">
        <x-page-header title="My account" description="Your sign-in details and current responsibilities in Eventia." />

        <section class="card" aria-labelledby="account-details">
            <div class="card-header"><h2 id="account-details" class="font-semibold">Account details</h2></div>
            <div class="card-body space-y-4">
                <dl class="facts">
                    <div><dt>Name</dt><dd>{{ $user->name }}</dd></div>
                    <div><dt>USM email</dt><dd>{{ $user->email }}</dd></div>
                    <div><dt>Account type</dt><dd>{{ $accountType }}</dd></div>
                </dl>
                @if($user->hasRole('Student'))
                    <a class="btn btn-secondary" href="{{ route('portal.profile') }}">Open student profile</a>
                @endif
            </div>
        </section>

        <section class="card" aria-labelledby="account-responsibilities">
            <div class="card-header"><h2 id="account-responsibilities" class="font-semibold">Current responsibilities</h2></div>
            <div class="card-body space-y-4">
                @if($responsibilities->isEmpty())
                    <p class="text-sm text-(--color-text-secondary)">You have no approval or administrative responsibilities right now, so there is nothing you need to do. If you expected one, contact the Office of Student Affairs.</p>
                @else
                    <dl class="facts">
                        @foreach($responsibilities as $responsibility)
                            <div>
                                <dt>{{ $responsibility['title'] }}</dt>
                                <dd>{{ $responsibility['scope'] }}@if($responsibility['year'])<span class="block text-sm font-normal text-(--color-text-secondary)">School year {{ $responsibility['year'] }}</span>@endif</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>
        </section>

        @if($user->user_type !== 'student')
            <section class="card" aria-labelledby="account-employee">
                <div class="card-header flex flex-wrap items-center justify-between gap-3">
                    <h2 id="account-employee" class="font-semibold">Employee details</h2>
                    <span class="badge {{ $isVerified ? 'badge-approved' : 'badge-neutral' }}">{{ $isVerified ? 'Verified' : 'Not verified' }}</span>
                </div>
                <div class="card-body space-y-4">
                    @if($employeeRecord)
                        <dl class="facts">
                            <div><dt>Employee ID</dt><dd>{{ $employeeRecord->employee_id ?: 'Not recorded' }}</dd></div>
                            <div><dt>Position</dt><dd>{{ $employeeRecord->position_title ?: 'Not recorded' }}</dd></div>
                            <div><dt>Office or department</dt><dd>{{ $employeeRecord->office_department ?: 'Not recorded' }}</dd></div>
                            <div><dt>College</dt><dd>{{ $employeeRecord->college?->name ?? 'Not recorded' }}</dd></div>
                        </dl>
                        <p class="text-sm text-(--color-text-secondary)">These details come from university employee records and can't be changed here.</p>
                    @else
                        <p class="text-sm text-(--color-text-secondary)">No employee record is linked to this account. You can still review proposals assigned to you.</p>
                    @endif
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
