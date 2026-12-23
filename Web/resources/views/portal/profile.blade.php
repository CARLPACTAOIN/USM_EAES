<x-layouts.app :title="'My profile — Eventia'">
    @php
        $collegeId = old('college_id', $user->college_id ?? $user->organization?->college_id);
        $departmentId = old('department_id', $user->department_id ?? $user->program?->department_id);
        $programId = old('program_id', $user->program_id);
        $organizationId = old('organization_id', $user->organization_id);
        $yearLevel = old('year_level', $user->year_level);
        $studentId = old('student_id_number', $user->student_id_number);
        $qrValue = old('qr_code_value', $user->qr_code_value);
        $idLocked = filled($user->student_id_number);
        $qrLocked = filled($user->qr_code_value);

        $checklist = [
            [
                'label' => 'College selected',
                'note' => 'Your academic unit at USM',
                'done' => filled($collegeId),
            ],
            [
                'label' => 'Department selected',
                'note' => 'Your program-owning department',
                'done' => filled($departmentId),
            ],
            [
                'label' => 'Program selected',
                'note' => 'Must match your enrolled course',
                'done' => filled($programId),
            ],
            [
                'label' => 'Year level set',
                'note' => 'Current academic year standing',
                'done' => filled($yearLevel),
            ],
            [
                'label' => 'Organization linked',
                'note' => 'Society or university-wide org',
                'done' => filled($organizationId),
            ],
            ...($yearToConfirm ? [[
                'label' => 'Organization confirmed for '.$yearToConfirm->label,
                'note' => 'Check your year level and organization, then save',
                'done' => false,
            ]] : []),
            [
                'label' => 'Student ID saved',
                'note' => 'Official USM ID number',
                'done' => filled($studentId),
            ],
            [
                'label' => 'Physical QR registered',
                'note' => 'Scan or enter your ID QR value',
                'done' => filled($qrValue),
            ],
        ];

        $completedSteps = collect($checklist)->where('done', true)->count();
        $totalSteps = count($checklist);
        $progressPercent = $totalSteps > 0 ? round(($completedSteps / $totalSteps) * 100) : 0;
        $progressOffset = 100 - $progressPercent;
        $profileComplete = $completedSteps === $totalSteps;
        $initials = collect(explode(' ', trim($user->name)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
            ->implode('');
    @endphp

    <div x-data="{
        isEditing: @js($errors->any() || !$profileComplete),
        showQrInputs: @js($errors->any() || !filled($qrValue))
    }">
        <!-- Header Section (Outside and above the main content grid) -->
        <div class="portal-page-header mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display text-(--color-text-primary)">My profile</h1>
                <p class="text-sm text-(--color-text-secondary) mt-1 max-w-2xl"
                   x-text="isEditing ? 'Register your academic details and physical ID QR code so attendance scans can be matched to your account.' : 'View your academic profile and attendance identity information.'">
                </p>
                <p class="profile-identity"><span class="block font-medium text-(--color-text-primary)">{{ $user->name }}</span><span class="block">{{ $user->email }}</span></p>
            </div>
            <button type="button"
                    x-show="!isEditing"
                    @click="isEditing = true"
                    class="btn btn-primary cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit Profile
            </button>
        </div>

        <div class="portal-layout">
            <!-- Left Side: Read-Only OR Edit Form -->
            <div class="min-w-0">
                <!-- Read-Only Profile View Mode -->
                <section x-show="!isEditing" x-cloak aria-labelledby="profile-summary">
                    <div class="section-head"><h2 id="profile-summary">Profile summary</h2></div>
                    <dl class="facts">
                        <div><dt>College</dt><dd>{{ $user->college?->name ?? 'Not set' }}@if($user->college?->code) ({{ $user->college->code }})@endif</dd></div>
                        <div><dt>Department</dt><dd>{{ $user->department?->name ?? $user->program?->department?->name ?? 'Not set' }}</dd></div>
                        <div><dt>Academic program</dt><dd>{{ $user->program?->name ?? 'Not set' }}@if($user->program?->code) ({{ $user->program->code }})@endif</dd></div>
                        <div><dt>Year level</dt><dd>{{ \App\Support\YearLevels::label($user->year_level) }}</dd></div>
                        <div><dt>Organization / society</dt><dd>{{ $user->organization?->name ?? 'Not set' }}</dd></div>
                        <div><dt>Student ID number</dt><dd>{{ $user->student_id_number ?? 'Not set' }}</dd></div>
                        <div><dt>Physical QR registration</dt><dd>{{ filled($qrValue) ? 'QR code registered' : 'Not registered' }}</dd></div>
                    </dl>
                </section>

                <!-- Onboarding/Edit Mode -->
                <form method="POST" action="{{ route('portal.profile.update') }}" class="card portal-form-stack" x-show="isEditing" x-transition x-cloak>
                    @csrf

                    @if($errors->any())
                        <div class="proposal-error-summary mx-6 mt-6" role="alert" aria-live="assertive">
                            <p>Please fix the highlighted fields before saving.</p>
                            <ul>
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="card-body space-y-4">
                        <div class="portal-info-callout">
                            <svg class="w-5 h-5 shrink-0" style="color: var(--color-accent);" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <div>
                                <strong>Use your official USM records</strong>
                                <p class="text-sm">College, program, and organization must match your enrollment. Your physical ID QR code is scanned at events for attendance.</p>
                            </div>
                        </div>

                        <section class="proposal-modal-section">
                            <h2 class="proposal-section-title">
                                <span class="proposal-section-step">1</span>
                                Academic affiliation
                            </h2>

                            <div x-data="dependentSelect(
                                @js(json_encode($departmentsByCollege)),
                                @js(json_encode($programsByDepartment)),
                                @js(json_encode($orgsByProgram)),
                                @js($collegeId),
                                @js($departmentId),
                                @js($programId),
                                @js($organizationId)
                            )" class="proposal-grid">
                                <div>
                                    <label for="college_id" class="form-label">College <span class="text-(--color-destructive)">*</span></label>
                                    <select name="college_id" id="college_id"
                                            x-model="selectedCollege"
                                            class="form-input form-select @error('college_id') form-input-error @enderror">
                                        <option value="">Select your college</option>
                                        @foreach($colleges as $college)
                                            <option value="{{ $college->id }}">
                                                {{ $college->code }} — {{ $college->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('college_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="department_id" class="form-label">Department <span class="text-(--color-destructive)">*</span></label>
                                    <select name="department_id" id="department_id"
                                            x-model="selectedDepartment"
                                            class="form-input form-select @error('department_id') form-input-error @enderror">
                                        <option value="">Select your department</option>
                                        <template x-for="department in filteredDepartments" :key="department.id">
                                            <option :value="department.id" :selected="String(department.id) === String(selectedDepartment)" x-text="`${department.code} — ${department.name}`"></option>
                                        </template>
                                    </select>
                                    @error('department_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="program_id" class="form-label">Academic program <span class="text-(--color-destructive)">*</span></label>
                                    <select name="program_id" id="program_id" data-searchable
                                            x-model="selectedProgram"
                                            class="form-input form-select @error('program_id') form-input-error @enderror">
                                        <option value="">Select your program</option>
                                        <template x-for="program in filteredPrograms" :key="program.id">
                                            <option :value="program.id" :selected="String(program.id) === String(selectedProgram)" x-text="`${program.code} — ${program.name}`"></option>
                                        </template>
                                    </select>
                                    @error('program_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="organization_id" class="form-label">Organization / society <span class="text-(--color-destructive)">*</span></label>
                                    <select name="organization_id" id="organization_id" data-searchable
                                            x-model="selectedOrg"
                                            class="form-input form-select @error('organization_id') form-input-error @enderror">
                                        <option value="">Select your organization</option>
                                        <template x-for="organization in filteredOrgs" :key="organization.id">
                                            <option :value="organization.id" :selected="String(organization.id) === String(selectedOrg)" x-text="`${organization.acronym} — ${organization.name}`"></option>
                                        </template>
                                    </select>
                                    @error('organization_id') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="year_level" class="form-label">Year level <span class="text-(--color-destructive)">*</span></label>
                                    <select name="year_level" id="year_level"
                                            class="form-input form-select @error('year_level') form-input-error @enderror"
                                            required>
                                        <option value="">Select your year level</option>
                                        @foreach($yearLevelOptions as $value => $label)
                                            <option value="{{ $value }}" @selected($yearLevel === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <p class="form-helper">Choose your current year standing for cohort analytics and reports.</p>
                                    @error('year_level') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </section>

                        <section class="proposal-modal-section">
                            <h2 class="proposal-section-title">
                                <span class="proposal-section-step">2</span>
                                Student identity
                            </h2>

                            <div>
                                <label for="student_id_number" class="form-label">Student ID number @unless($idLocked)<span class="text-(--color-destructive)">*</span>@endunless</label>
                                <input type="text" name="student_id_number" id="student_id_number"
                                       value="{{ $idLocked ? $user->student_id_number : $studentId }}"
                                       @readonly($idLocked)
                                       placeholder="e.g. 23-72634"
                                       class="form-input font-data @error('student_id_number') form-input-error @enderror"
                                       maxlength="20" required autocomplete="off">
                                <p class="form-helper">{{ $idLocked ? 'Locked. If it is wrong, ask OSA to correct it.' : 'Enter the ID number printed on your USM student ID card. Check it carefully: you cannot change it after saving.' }}</p>
                                @error('student_id_number') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                            </div>
                        </section>

                        <section class="proposal-modal-section" x-data="profileQrScanner(@js($qrValue))">
                            <h2 class="proposal-section-title">
                                <span class="proposal-section-step">3</span>
                                Physical ID QR code
                            </h2>

                            @if($qrLocked)
                                <p><strong>QR code registered</strong></p>
                                <p class="form-helper">Locked. If you have a new ID card, ask OSA to change it.</p>
                                <input type="hidden" name="qr_code_value" value="{{ $user->qr_code_value }}">
                            @else
                            @if(filled($qrValue))
                                <div x-show="!showQrInputs">
                                    <p><strong>QR code captured</strong></p>
                                    <p class="form-helper">Save your profile to register it. You cannot change it after saving.</p>
                                    <button type="button" @click="showQrInputs = true; startScanner();" class="btn btn-secondary mt-3">Update / rescan QR code</button>
                                </div>
                            @endif

                            <div x-show="showQrInputs" x-cloak>
                                <p class="text-sm text-(--color-text-secondary) mb-4">
                                    Scan the QR code on your physical ID or enter the value manually if camera access is unavailable. You cannot change it after saving.
                                </p>

                                <div class="portal-segmented mb-4" role="tablist" aria-label="QR capture method">
                                    <button type="button"
                                            @click="mode = 'scanner'; startScanner();"
                                            :class="mode === 'scanner' ? 'is-active' : ''"
                                            class="portal-segment"
                                            role="tab"
                                            :aria-selected="mode === 'scanner'">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                        Webcam scan
                                    </button>
                                    <button type="button"
                                            @click="mode = 'manual'; stopScanner();"
                                            :class="mode === 'manual' ? 'is-active' : ''"
                                            class="portal-segment"
                                            role="tab"
                                            :aria-selected="mode === 'manual'">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        Manual entry
                                    </button>
                                </div>

                                <div x-show="mode === 'scanner'" x-cloak>
                                    <div x-ref="reader" class="qr-scanner-container mb-3" aria-label="QR scanner preview"></div>
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" @click="startScanner()" x-show="!scanning"
                                                class="btn btn-secondary btn-sm">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Start camera
                                        </button>
                                        <button type="button" @click="stopScanner()" x-show="scanning"
                                                class="btn btn-destructive btn-sm">
                                            Stop camera
                                        </button>
                                    </div>
                                    <p x-show="cameraError" x-text="cameraError" class="form-error mt-2" role="alert"></p>
                                </div>

                                <div x-show="mode === 'manual'" x-cloak>
                                    <label for="qr_manual_value" class="form-label">QR code value</label>
                                    <input type="text" id="qr_manual_value" x-model="scannedValue"
                                           placeholder="Enter QR code value manually"
                                           class="form-input font-data">
                                    <p class="form-helper">Type or paste the value encoded in your physical ID QR code.</p>
                                </div>
                            </div>

                            <input type="hidden" name="qr_code_value" :value="scannedValue">

                            <div x-show="scannedValue" x-cloak class="mt-4 p-3 rounded-lg flex items-center gap-3" style="background-color: var(--color-success-light);">
                                <svg class="w-5 h-5 shrink-0" style="color: var(--color-success);" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div>
                                    <p class="text-xs font-medium" style="color: var(--color-success);">QR value captured</p>
                                    <p class="font-data text-sm text-(--color-text-primary) mt-0.5 break-all" x-text="scannedValue"></p>
                                </div>
                            </div>

                            @endif

                            @error('qr_code_value') <p class="form-error" role="alert">{{ $message }}</p> @enderror
                        </section>
                    </div>

                    @unless(\App\Support\PrivacyNotice::acceptedBy($user))
                        <div class="card-body pt-0">
                            <label class="flex items-start gap-3 text-sm">
                                <input type="checkbox" name="privacy_consent" value="1" class="mt-1" required @checked(old('privacy_consent')) @error('privacy_consent') aria-invalid="true" aria-describedby="privacy-consent-error" @enderror>
                                <span>I have read the <a class="text-link" href="{{ route('privacy') }}" target="_blank" rel="noopener">privacy notice</a> and agree that Eventia records my details, attendance, and evaluations.</span>
                            </label>
                            @error('privacy_consent') <p id="privacy-consent-error" class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endunless

                    <div class="card-footer portal-form-actions">
                        <button type="button"
                                @click="if (@js($profileComplete)) { isEditing = false; } else { window.location.href = @js(route('portal')); }"
                                class="btn btn-secondary cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" class="btn btn-primary cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Save profile
                        </button>
                    </div>
                </form>
                @include('portal.partials.other-organizations')
            </div>

            <!-- Right Column: Sidebar (Progress and Info) -->
            <aside class="profile-route" aria-labelledby="profile-progress">
            <h2 id="profile-progress">{{ $profileComplete ? 'Profile complete' : 'Profile in progress' }}</h2>
            <p>{{ $completedSteps }} of {{ $totalSteps }} required items saved</p>
            <ol class="route" role="list">
                @foreach($checklist as $item)
                    <li @class(['is-done' => $item['done']])>
                        <strong>{{ $item['label'] }}</strong>
                        <span>{{ $item['done'] ? 'Saved' : $item['note'] }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="profile-privacy"><strong>Your data stays private</strong> Profile details are used only for attendance matching and event evaluation within Eventia. <a class="text-link" href="{{ route('privacy') }}">Read the privacy notice</a></p>
        </aside>
        </div>
    </div>
</x-layouts.app>
