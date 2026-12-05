@props([
    'text' => null,
    'label' => 'More information',
    'placement' => 'top',
    'id' => null,
])

@php($tipKey = 'help-tip-'.\Illuminate\Support\Str::uuid())

<span {{ $attributes->class('inline-flex shrink-0 align-middle') }}
      x-id="[@js($tipKey)]"
      x-data="{
          open: false,
          hovered: false,
          focused: false,
          touch: false,
          timer: null,
          placement: @js($placement),
          show() {
              clearTimeout(this.timer);
              this.open = true;
              this.$nextTick(() => this.position());
          },
          closeSoon() {
              clearTimeout(this.timer);
              this.timer = setTimeout(() => {
                  if (!this.hovered && !this.focused) this.close();
              }, 120);
          },
          close() {
              clearTimeout(this.timer);
              this.open = false;
          },
          position() {
              if (!this.open) return;

              const anchor = this.$refs.trigger.getBoundingClientRect();
              const tooltip = this.$refs.tooltip;
              const { width, height } = tooltip.getBoundingClientRect();
              const viewportWidth = document.documentElement.clientWidth;
              const viewportHeight = document.documentElement.clientHeight;
              const margin = 8;
              const above = anchor.top - height;
              const below = anchor.bottom;
              const top = this.placement === 'bottom'
                  ? (below + height <= viewportHeight - margin ? below : above)
                  : (above >= margin ? above : below);
              const left = anchor.left + (anchor.width - width) / 2;

              tooltip.style.top = Math.max(margin, Math.min(top, viewportHeight - height - margin)) + 'px';
              tooltip.style.left = Math.max(margin, Math.min(left, viewportWidth - width - margin)) + 'px';
          },
          destroy() {
              clearTimeout(this.timer);
          }
      }"
      @pointerenter="if ($event.pointerType === 'mouse') { hovered = true; show(); }"
      @pointerleave="if ($event.pointerType === 'mouse') { hovered = false; closeSoon(); }"
      @click.outside="close()"
      @scroll.window.capture="position()"
      @resize.window="position()"
      @keydown.escape.window.capture="if (open) { $event.preventDefault(); $event.stopPropagation(); close(); }">
    <button type="button"
            x-ref="trigger"
            aria-label="{{ $label }}"
            :aria-describedby="@js($id) || $id(@js($tipKey))"
            @pointerdown="touch = $event.pointerType !== 'mouse'"
            @focus="if (!touch || $el.matches(':focus-visible')) { focused = true; show(); }"
            @blur="focused = false; touch = false; closeSoon()"
            @click="if (touch) { open ? close() : show(); } else if ($event.detail === 0) { show(); }"
            class="inline-flex min-h-6 min-w-6 cursor-pointer items-center justify-center rounded-full text-(--color-text-tertiary) hover:text-(--color-text-secondary) focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-(--color-ring)">
        <svg class="size-4" aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round">
            <circle cx="8" cy="8" r="6.5" />
            <path d="M8 7.5v3.4M8 5.15h.01" />
        </svg>
    </button>
    <span x-ref="tooltip"
          :id="@js($id) || $id(@js($tipKey))"
          role="tooltip"
          x-show="open"
          x-cloak
          class="fixed z-50 w-max max-w-[min(18rem,calc(100vw-1rem))] rounded-md bg-(--color-text-primary) px-2.5 py-2 text-left text-[0.8125rem] leading-[1.45] font-normal normal-case whitespace-normal text-(--color-text-inverse) shadow-md">{{ $text ?? $slot }}</span>
</span>
