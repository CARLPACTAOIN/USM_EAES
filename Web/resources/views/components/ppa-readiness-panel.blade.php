@props(['readiness', 'showAttention' => false])

<div class="p-5 rounded-lg border border-(--color-border) bg-(--color-surface-raised) space-y-4">
    <div class="flex items-center justify-between">
        <h3 class="text-base font-semibold text-(--color-text-primary)" x-text="explicitSave && missingCount ? 'Needs attention' : 'Completion'">{{ $showAttention && $readiness['missing_count'] ? 'Needs attention' : 'Completion' }}</h3>
        <span class="text-2xl font-black text-(--color-accent)" x-text="score + '%'">{{ $readiness['score'] }}%</span>
    </div>

    <div x-show="missingCount > 0" class="space-y-3">
        <p class="text-xs font-semibold text-amber-400 ">
            <span x-text="missingCount"></span> <span x-text="missingCount === 1 ? 'item' : 'items'">items</span> to resolve before submission
        </p>
        <div class="space-y-2">
            <template x-for="(issue, idx) in issues" :key="idx">
                <div class="flex items-center justify-between p-2.5 rounded bg-(--color-surface-raised) border border-(--color-border) text-xs">
                    <div class="space-y-0.5">
                        <span class="font-semibold text-(--color-text-primary)" x-text="issue.label"></span>
                        <p class="text-(--color-text-tertiary)" x-text="issue.message"></p>
                    </div>
                    <a :href="'#' + issue.target_id" @click.prevent="jumpTo(issue)" :aria-label="'Fix ' + issue.label + ': ' + issue.message" class="text-xs text-(--color-accent) font-semibold hover:underline shrink-0 ml-3">
                        Fix in <span x-text="issue.section_title"></span>
                    </a>
                </div>
            </template>
        </div>
    </div>

    <div x-show="dateWarnings.length" x-cloak role="status" class="proposal-notice proposal-notice--warning text-sm">
        <strong>Check the event dates</strong>
        <ul>
            <template x-for="warning in dateWarnings" :key="warning"><li x-text="warning"></li></template>
        </ul>
    </div>

    <div x-show="missingCount === 0 && routeProblems.length" x-cloak role="status" class="p-4 rounded bg-(--color-surface-raised) border border-(--color-border) text-sm space-y-2">
        <p class="font-semibold text-(--color-text-primary)">Your form is complete, but OSA still needs to assign reviewers</p>
        <ul class="list-disc pl-5 space-y-1 text-(--color-text-secondary)">
            <template x-for="problem in routeProblems" :key="problem"><li x-text="problem"></li></template>
        </ul>
        <p class="text-(--color-text-secondary)">Nothing in your draft needs to change. OSA is alerted when you try to submit.</p>
    </div>

    <div x-show="missingCount === 0 && !routeProblems.length" class="p-4 rounded bg-(--color-surface-raised) border border-(--color-border) text-xs text-(--color-success) flex items-center gap-2">
        <span class="text-base">✓</span>
        <span>Everything required is filled in. Ready to submit.</span>
    </div>
</div>
