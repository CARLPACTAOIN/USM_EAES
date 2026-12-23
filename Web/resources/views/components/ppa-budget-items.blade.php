@props(['id' => 'draft-budget-breakdown', 'totalLabel' => 'total budget cost', 'formFields' => false, 'invalid' => null])

<div id="{{ $id }}" tabindex="-1" role="group" aria-labelledby="{{ $id }}-label"
    @if($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
    class="space-y-3 pt-2">
    <div class="flex items-center justify-between">
        <p id="{{ $id }}-label" class="form-label mb-0">
            Itemized budget breakdown @unless($formFields)<span class="text-red-500">*</span>@endunless
        </p>
        <button type="button" @click="addBudgetRow()" class="btn btn-secondary text-xs py-1 px-2.5">+ Add expense item</button>
    </div>
    <div class="table-responsive border border-(--color-border) rounded-lg">
        <table class="data-table budget-items-table text-xs">
            <thead>
                <tr>
                    <th>Item description</th>
                    <th class="w-36">Amount (PHP)</th>
                    <th>Notes / remarks</th>
                    <th class="w-12 text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, index) in budgetBreakdown" :key="index">
                    <tr>
                        <td data-label="Item description">
                            <input type="text" x-model="row.item" aria-label="Item description"
                            @if($formFields) :name="'budget_breakdown[' + index + '][item]'"
                                :aria-invalid="budgetErrors['budget_breakdown.' + index + '.item'] ? 'true' : null"
                                :aria-describedby="budgetErrors['budget_breakdown.' + index + '.item'] ? '{{ $id }}-item-error-' + index : null"
                            @endif @input="saveBudgetBreakdown()" class="form-input py-1 text-xs" placeholder="e.g. Certificates & Medals">
                        @if($formFields)
                            <p :id="'{{ $id }}-item-error-' + index" class="mt-1 text-(--color-destructive)"
                                x-text="budgetErrors['budget_breakdown.' + index + '.item']?.[0]"></p>
                        @endif
                        </td>
                        <td data-label="Amount (PHP)">
                            <input type="number" step="0.01" min="0" x-model="row.amount" aria-label="Amount (PHP)"
                            @if($formFields) :name="'budget_breakdown[' + index + '][amount]'"
                                :aria-invalid="budgetErrors['budget_breakdown.' + index + '.amount'] ? 'true' : null"
                                :aria-describedby="budgetErrors['budget_breakdown.' + index + '.amount'] ? '{{ $id }}-amount-error-' + index : null"
                            @endif @input="saveBudgetBreakdown()" class="form-input py-1 text-xs" placeholder="0.00">
                        @if($formFields)
                            <p :id="'{{ $id }}-amount-error-' + index" class="mt-1 text-(--color-destructive)"
                                x-text="budgetErrors['budget_breakdown.' + index + '.amount']?.[0]"></p>
                        @endif
                        </td>
                        <td data-label="Notes / remarks">
                            <input type="text" x-model="row.notes" aria-label="Notes"
                            @if($formFields) :name="'budget_breakdown[' + index + '][notes]'"
                                :aria-invalid="budgetErrors['budget_breakdown.' + index + '.notes'] ? 'true' : null"
                                :aria-describedby="budgetErrors['budget_breakdown.' + index + '.notes'] ? '{{ $id }}-notes-error-' + index : null"
                            @endif @input="saveBudgetBreakdown()" class="form-input py-1 text-xs" placeholder="Optional notes">
                        @if($formFields)
                            <p :id="'{{ $id }}-notes-error-' + index" class="mt-1 text-(--color-destructive)"
                                x-text="budgetErrors['budget_breakdown.' + index + '.notes']?.[0]"></p>
                        @endif
                        </td>
                        <td class="text-center">
                            <button type="button" @click="removeBudgetRow(index)" :aria-label="`Remove expense item ${index + 1}`" class="budget-remove-btn"><span aria-hidden="true">×</span><span class="budget-remove-text">Remove</span></button>
                        </td>
                    </tr>
                </template>
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" class="text-right">Item total</th>
                    <td class="font-semibold" x-text="formatPeso(budgetItemCents)"></td>
                    <td colspan="2" class="text-(--color-text-secondary)">
                        {{ ucfirst($totalLabel) }} <span x-text="formatPeso(budgetTotalCents)"></span>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
    @if($invalid)
        <p id="{{ $id }}-error" class="text-sm text-(--color-destructive)">{{ $invalid }}</p>
    @endif
    <div role="status" aria-live="polite">
        <div x-cloak x-show="budgetMismatch"
            class="flex items-start gap-3 rounded-lg border border-(--color-warning) bg-(--color-warning-light) p-3 text-sm text-(--color-text-primary)">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-(--color-warning)" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <p>
                <strong>Items don’t match the {{ $totalLabel }}.</strong>
                <span x-text="budgetDifferenceCents > 0
                    ? formatPeso(budgetDifferenceCents) + ' of the total is not itemized yet.'
                    : 'Items exceed the total by ' + formatPeso(-budgetDifferenceCents) + '.'"></span>
                Adjust the items or the total before submitting.
            </p>
        </div>
    </div>
</div>
