<div class="space-y-4 border-t border-(--color-border) pt-5">
    <h3 class="text-sm font-semibold">Organization logo</h3>
    <form
        method="POST"
        action="{{ route('dashboard.organization-profile.logo.update') }}"
        enctype="multipart/form-data"
        class="space-y-4"
        x-data="{
            previewUrl: null,
            fileName: '',
            fileSize: '',
            previewError: '',
            setPreview(event) {
                const file = event.target.files[0] || null;

                if (this.previewUrl) {
                    URL.revokeObjectURL(this.previewUrl);
                }

                this.previewUrl = null;
                this.fileName = '';
                this.fileSize = '';
                this.previewError = '';

                if (!file) {
                    return;
                }

                if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
                    this.previewError = 'Choose a PNG, JPG, or WebP image.';
                    return;
                }

                if (file.size > 2 * 1024 * 1024) {
                    this.previewError = 'This file is over the 2MB limit.';
                    return;
                }

                this.previewUrl = URL.createObjectURL(file);
                this.fileName = file.name;
                const kilobytes = Math.max(1, Math.round(file.size / 1024));
                this.fileSize = kilobytes >= 1024
                    ? (kilobytes / 1024).toFixed(2) + ' MB'
                    : kilobytes + ' KB';
            },
            clearPreview() {
                if (this.previewUrl) {
                    URL.revokeObjectURL(this.previewUrl);
                }

                this.previewUrl = null;
                this.fileName = '';
                this.fileSize = '';
                this.previewError = '';
                this.$refs.logoInput.value = '';
            }
        }"
        @beforeunload.window="if (previewUrl) URL.revokeObjectURL(previewUrl)"
    >
        @csrf
        @method('PUT')

        <x-error-summary :fields="['logo' => 'logo']" />

        <div>
            <label for="logo" class="form-label">Upload logo <span class="text-(--color-destructive)">*</span></label>
            <input
                id="logo"
                name="logo"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                class="form-input @error('logo') form-input-error @enderror"
                @error('logo') aria-invalid="true" @enderror
                required
                x-ref="logoInput"
                @change="setPreview($event)"
                aria-describedby="logo-help @error('logo') logo-error @enderror"
            >
            <p id="logo-help" class="mt-1 text-xs text-(--color-text-tertiary)">Use a square or transparent logo when possible. Files over 2MB are rejected.</p>
            @error('logo')
                <p id="logo-error" class="form-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div
            x-show="previewUrl || previewError"
            x-transition.opacity
            x-cloak
            class="rounded-2xl border border-(--color-accent)/25 bg-(--color-accent)/5 p-4"
            aria-live="polite"
        >
            <template x-if="previewUrl">
                <div class="flex flex-col sm:flex-row items-center gap-4">
                    <div class="w-28 h-28 rounded-2xl border border-(--color-border) bg-(--color-surface) flex items-center justify-center overflow-hidden shrink-0">
                        <img :src="previewUrl" :alt="'Selected logo preview for ' + fileName" class="w-full h-full object-contain p-3">
                    </div>
                    <div class="min-w-0 text-center sm:text-left flex-1">
                        <p class="text-xs font-semibold text-(--color-accent)">Selected logo preview</p>
                        <p class="mt-1 text-sm font-semibold text-(--color-text-primary) truncate" x-text="fileName"></p>
                        <p class="mt-1 text-xs text-(--color-text-tertiary)" x-text="fileSize"></p>
                        <p class="mt-3 text-xs text-(--color-text-secondary)">This preview is local only. The organization logo changes after you upload it.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm min-h-10 shrink-0" @click="clearPreview()">
                        Clear
                    </button>
                </div>
            </template>

            <template x-if="previewError">
                <div class="flex items-start gap-3 text-(--color-destructive)" role="alert">
                    <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 9v3.75m0 3.75h.008v.008H12V16.5zm8.25-4.5a8.25 8.25 0 11-16.5 0 8.25 8.25 0 0116.5 0z"/>
                    </svg>
                    <div>
                        <p class="text-sm font-semibold">Preview unavailable</p>
                        <p class="text-xs mt-0.5" x-text="previewError"></p>
                    </div>
                </div>
            </template>
        </div>

        <button type="submit" class="btn btn-primary min-h-11 gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 16.5V3.75m0 0L7.5 8.25M12 3.75l4.5 4.5M4.5 20.25h15"/>
            </svg>
            {{ $organization->logo_path ? 'Replace logo' : 'Upload logo' }}
        </button>
    </form>
    @if($organization->logo_path)
        <button type="button" class="btn btn-secondary min-h-11" data-modal-open="remove-organization-logo">Remove logo</button>
        <x-modal id="remove-organization-logo"
                 title="Remove organization logo?"
                 :subtitle="$organization->name"
                 :form="['action' => route('dashboard.organization-profile.logo.destroy'), 'method' => 'DELETE']">
            <p>The organization will use its acronym until a new logo is uploaded.</p>
            <x-slot:footer>
                <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-destructive">Remove logo</button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
