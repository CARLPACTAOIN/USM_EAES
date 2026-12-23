import './bootstrap';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { enhanceSearchableSelects } from './searchable-select';
import { initErrorSummaries } from './error-summary';
import './modal';

/* ─── Toast Notification System ──────────────────────────── */
Alpine.data('toastManager', () => ({
    toasts: [],
    addToast(message, type = 'info', duration = 4000) {
        const id = Date.now();
        this.toasts.push({ id, message, type });
        setTimeout(() => this.removeToast(id), duration);
    },
    removeToast(id) {
        this.toasts = this.toasts.filter(t => t.id !== id);
    }
}));

/* ─── Sidebar Toggle ─────────────────────────────────────── */
// The sidebar is a fixed column at 1024px and wider and a modal drawer below it.
const drawerQuery = window.matchMedia('(max-width: 1023px)');

Alpine.data('sidebar', () => ({
    open: false,
    // True below 1024px; the closed drawer is then inert so Tab and screen readers skip its hidden links.
    drawer: drawerQuery.matches,
    init() {
        // Leaving the drawer layout (rotate, resize) must not leave the page locked.
        drawerQuery.addEventListener('change', (event) => {
            this.drawer = event.matches;
            if (! event.matches && this.open) this.close(false);
        });
    },
    toggle() { this.open ? this.close() : this.show(); },
    show() {
        if (! drawerQuery.matches) return;
        this.open = true;
        document.documentElement.classList.add('drawer-open');
        this.$nextTick(() => this.$refs.drawerClose?.focus({ preventScroll: true }));
    },
    close(returnFocus = true) {
        if (! this.open) return;
        this.open = false;
        document.documentElement.classList.remove('drawer-open');
        if (returnFocus) this.$refs.drawerToggle?.focus({ preventScroll: true });
    },
    // Keep Tab inside the open drawer.
    trap(event) {
        if (! this.open) return;
        const focusable = [...this.$refs.drawer.querySelectorAll('a[href], button:not([disabled]), select:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])')]
            .filter((element) => element.offsetParent !== null);
        if (! focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (! event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    },
}));

Alpine.data('proposalDraftAutosave', ({ saveUrl, initialSavedTime = null }) => ({
    saveUrl,
    status: initialSavedTime ? 'Last saved ' + initialSavedTime : 'Not saved yet',
    async save(input) {
        this.status = 'Saving…';

        try {
            const response = await fetch(this.saveUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ [input.name]: input.value }),
            });

            this.status = response.ok ? 'Saved just now' : 'Could not save';
        } catch (error) {
            this.status = 'Could not save';
        }
    },
}));

function formatScheduleDate(date) {
    return date.toISOString().slice(0, 10);
}

function parseScheduleDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return null;

    const date = new Date(value + 'T00:00:00Z');
    return !Number.isNaN(date.getTime()) && formatScheduleDate(date) === value ? date : null;
}

function scheduleDates(start, end) {
    const dates = [];
    const cursor = new Date(start.getTime());
    while (cursor <= end) {
        dates.push(formatScheduleDate(cursor));
        cursor.setUTCDate(cursor.getUTCDate() + 1);
    }
    return dates;
}

function scheduleSession(day, name = '') {
    return {
        name,
        start_time: day.start_time || '',
        end_time: day.end_time || '',
        required_for_attendance: true,
    };
}

function budgetCents(value) {
    const amount = Number(value);
    return Number.isFinite(amount) ? Math.sign(amount) * Math.round(Math.abs(amount) * 100 + 1e-9) : 0;
}

Alpine.data('ppaPacketWorkspace', ({
    eventId,
    saveUrl,
    initialSavedTime = null,
    initialLocationType = 'on-campus',
    initialScore = 0,
    initialMissingCount = 0,
    initialIssues = [],
    initialRouteProblems = [],
    initialDateWarnings = [],
    initialGroupedIssues = {},
    initialBudgetBreakdown = [],
    initialBudgetCost = '',
    initialStartDate = '',
    initialEndDate = '',
    initialEventDays = [],
    initialProgramActivities = [],
    initialProposalCategory = '',
    initialVenueOverlaps = null,
    isRevision = false,
    initialTitle = '',
    submissionFailed = false,
    explicitSave = false,
    budgetErrors = {},
}) => ({
    eventId,
    saveUrl,
    explicitSave,
    budgetErrors,
    submitting: false,
    activeSection: 1,
    status: initialSavedTime ? 'Last saved ' + initialSavedTime : 'Not saved yet',
    saveFailed: false,
    failedPayload: null,
    saveInFlight: false,
    saveSequence: 0,
    lastDispatchedSeq: 0,
    hasUnsavedChanges: false,
    dirtyPayload: {},
    locationType: initialLocationType,
    // Other events at the chosen venue and time; null until a venue and dates are saved.
    venueOverlaps: initialVenueOverlaps,
    score: initialScore,
    missingCount: initialMissingCount,
    issues: initialIssues,
    routeProblems: initialRouteProblems,
    dateWarnings: initialDateWarnings,
    groupedIssues: initialGroupedIssues,
    focusedIssue: '',
    budgetBreakdown: Array.isArray(initialBudgetBreakdown) && initialBudgetBreakdown.length ? initialBudgetBreakdown : [{ item: '', amount: '', notes: '' }],
    budgetCost: initialBudgetCost ?? '',
    proposalTitle: initialTitle,
    startDate: initialStartDate,
    endDate: initialEndDate,
    eventDays: initialEventDays,
    proposalCategory: initialProposalCategory,
    programEntries: {},
    debounceTimer: null,

    sectionMap: {
        'basics': 1,
        'schedule_and_venue': 2,
        'program_and_beneficiaries': 3,
        'budget': 4,
        'evaluation_and_supporting_files': 5,
        'review_and_submit': 6,
    },

    init() {
        if (this.explicitSave) return;

        this.syncEventDays();
        for (const day of this.eventDays) {
            this.programEntries[day.date] = (day.sessions ?? []).map(() => []);
        }
        for (const row of Array.isArray(initialProgramActivities) ? initialProgramActivities : []) {
            if (!row || !Object.hasOwn(row, 'start_time') || !Object.hasOwn(row, 'end_time')) continue;

            const day = this.eventDays.find(day => day.date === row.date);
            const sessions = day?.sessions ?? [];

            const start = Object.hasOwn(row, 'session_start') ? row.session_start : row.start_time;
            const end = Object.hasOwn(row, 'session_end') ? row.session_end : row.end_time;
            const matchesWindow = session => (session.start_time || '') === (start || '')
                && (session.end_time || '') === (end || '');
            let index = sessions.findIndex(session => matchesWindow(session) && session.name === row.session_name);
            if (index === -1) index = sessions.findIndex(matchesWindow);
            if (index === -1) continue;

            this.programEntries[day.date][index].push({
                start_time: row.start_time ?? (start ? '' : undefined),
                end_time: row.end_time ?? (end ? '' : undefined),
                activity: row.activity ?? '',
                person_in_charge: row.person_in_charge ?? '',
            });
        }
        this.syncProgramEntries();

        const savedSection = sessionStorage.getItem('eaes_ppa_draft_section_' + this.eventId);
        const urlParams = new URLSearchParams(window.location.search);
        const paramSection = urlParams.get('section');
        const hashSection = window.location.hash ? window.location.hash.replace('#section-', '') : null;

        const candidate = submissionFailed ? '6' : (paramSection || hashSection || savedSection);
        if (candidate) {
            const num = parseInt(candidate, 10);
            if (num >= 1 && num <= 6) {
                this.activeSection = num;
            } else if (this.sectionMap[candidate]) {
                this.activeSection = this.sectionMap[candidate];
            }
        }

        // Arriving from the submission page: land on the exact field that needs attention.
        const fixIssue = this.issues.find((issue) => issue.field === urlParams.get('fix'));
        if (fixIssue) {
            const url = new URL(window.location.href);
            url.searchParams.delete('fix');
            window.history.replaceState({}, '', url);
            this.$nextTick(() => this.jumpTo(fixIssue));
        } else if (!submissionFailed && paramSection && hashSection?.endsWith('-heading')) {
            this.jumpTo({ target_id: hashSection, message: '' });
        }
    },

    get hasScheduleRange() {
        const start = parseScheduleDate(this.startDate);
        const end = parseScheduleDate(this.endDate);
        return Boolean(start && end && start <= end);
    },

    syncEventDays() {
        if (!this.hasScheduleRange) return;

        const daysByDate = new Map(this.eventDays.filter(day => day?.date).map(day => [day.date, day]));
        this.eventDays = scheduleDates(parseScheduleDate(this.startDate), parseScheduleDate(this.endDate)).map(date => {
            const day = daysByDate.get(date) || { date, start_time: '', end_time: '' };
            if (!day.sessions?.length) day.sessions = [scheduleSession(day)];
            return day;
        });
    },

    updateScheduleDate(field, value) {
        this[field === 'start_date' ? 'startDate' : 'endDate'] = value;
        this.syncEventDays();
        this.queueSave(field, value);
        if (this.hasScheduleRange) this.saveEventDays();
    },

    saveEventDays() {
        this.queueSave('event_days', this.eventDays);
        this.syncProgramEntries();
        this.saveProgramActivities();
    },

    addEventSession(day) {
        // A new session fills the first free stretch of the day, so it starts out valid.
        let gap = null;
        if (day.start_time && day.end_time && day.start_time < day.end_time) {
            let cursor = day.start_time;
            const taken = day.sessions.filter(s => s.start_time && s.end_time && s.start_time < s.end_time)
                .sort((a, b) => a.start_time.localeCompare(b.start_time));
            for (const session of taken) {
                if (session.start_time > cursor) { gap = [cursor, session.start_time]; break; }
                if (session.end_time > cursor) cursor = session.end_time;
            }
            if (!gap && cursor < day.end_time) gap = [cursor, day.end_time];
        }
        day.sessions.push({ ...scheduleSession({}), start_time: gap?.[0] ?? '', end_time: gap?.[1] ?? '' });
        this.saveEventDays();
        const index = day.sessions.length - 1;
        this.$nextTick(() => document.getElementById(`schedule-session-${day.date}-${index}-name`)?.focus());
    },

    // The server clears fields that do not apply to the new venue type; clear them here too
    // so a hidden input never shows a value that is no longer saved.
    updateLocationType(value) {
        this.locationType = value;
        this.queueSave('location_type', value);
        if (value !== 'on-campus' && this.$refs.venueSelect) {
            this.$refs.venueSelect.value = '';
            this.$refs.venueSelect.dispatchEvent(new Event('searchable-select:sync'));
        }
        if (value !== 'off-campus') {
            ['draft-confirmation-office', 'draft-confirmation-date', 'draft-confirmation-reference']
                .forEach(id => { const input = document.getElementById(id); if (input) input.value = ''; });
        }
    },

    // Time fields hide Chrome's clock icon to fit the agenda columns; a click opens the picker instead.
    openTimePicker(event) {
        try { event.target.showPicker?.(); } catch { /* the picker is optional */ }
    },

    scheduleOpenDays: {},

    get scheduleDays() {
        if (!this.hasScheduleRange) return [];
        return this.eventDays.map((day, index) => ({ day, number: index + 1, problems: this.scheduleDayProblems(day) }));
    },

    scheduleDayProblems(day) {
        const dayHours = !day.start_time || !day.end_time || this.dayTimeError(day) ? 1 : 0;
        return dayHours + day.sessions.filter(session => !session.start_time || !session.end_time
            || this.sessionTimeError(day, session)).length;
    },

    isScheduleDayOpen(entry) {
        if (Object.hasOwn(this.scheduleOpenDays, entry.day.date)) return this.scheduleOpenDays[entry.day.date];
        const days = this.scheduleDays;
        if (days.length <= 2) return true;
        return (days.find(d => d.problems > 0) || days[0]).day.date === entry.day.date;
    },

    toggleScheduleDay(entry) {
        this.scheduleOpenDays[entry.day.date] = !this.isScheduleDayOpen(entry);
    },

    setAllScheduleDays(open) {
        this.scheduleOpenDays = Object.fromEntries(this.eventDays.map(day => [day.date, open]));
    },

    scheduleDaySummary(entry) {
        const count = entry.day.sessions.length;
        return this.formatClockRange(entry.day.start_time, entry.day.end_time) + ', ' + count + (count === 1 ? ' session' : ' sessions');
    },

    get scheduleRangeLabel() {
        if (!this.hasScheduleRange) return '';
        const count = this.eventDays.length;
        return count === 1 ? '1 day' : `${count} days`;
    },

    // Mirrors the readiness checks for the date range so problems show beside the dates.
    get scheduleDateError() {
        const start = parseScheduleDate(this.startDate);
        const end = parseScheduleDate(this.endDate);
        if (start && end && end < start) return 'The end date must be on or after the start date.';
        const today = formatScheduleDate(new Date(Date.UTC(new Date().getFullYear(), new Date().getMonth(), new Date().getDate())));
        if (start && this.startDate <= today) return 'The start date must be after today.';
        return '';
    },

    sessionsOutOfOrder(day) {
        const starts = day.sessions.map(session => session.start_time).filter(Boolean);
        return starts.some((start, index) => index > 0 && start < starts[index - 1]);
    },

    sortDaySessions(day) {
        // Program items are stored by session position, so they move with their session.
        const entries = this.programEntries[day.date] || [];
        const pairs = day.sessions.map((session, index) => [session, entries[index]]);
        pairs.sort(([a], [b]) => (a.start_time || '99:99').localeCompare(b.start_time || '99:99'));
        day.sessions = pairs.map(([session]) => session);
        this.programEntries[day.date] = pairs.map(([, items]) => items ?? [{}]);
        this.saveEventDays();
    },

    copyFirstDayLabel() {
        const others = this.eventDays.length - 1;
        return others === 1 ? 'Use these hours and sessions for the other day' : `Use these hours and sessions for the other ${others} days`;
    },

    removeEventSession(day, index) {
        if (day.sessions.length <= 1) return;
        this.programEntries[day.date]?.splice(index, 1);
        day.sessions.splice(index, 1);
        this.saveEventDays();
    },

    copyFirstDaySchedule() {
        const [first, ...otherDays] = this.eventDays;
        otherDays.forEach(day => {
            day.start_time = first.start_time;
            day.end_time = first.end_time;
            day.sessions = first.sessions.map(session => ({ ...session }));
        });
        this.saveEventDays();
    },

    // Live field checks mirroring EventSessionScheduleService; blanks are left to readiness.
    dayTimeError(day) {
        if (!day.start_time || !day.end_time) return '';
        return day.start_time >= day.end_time ? 'The day must end after it starts.' : '';
    },

    sessionTimeError(day, session) {
        if (!session.start_time || !session.end_time) return '';
        if (session.start_time >= session.end_time) return 'End time must be after the start time.';
        if (day.start_time && day.end_time && day.start_time < day.end_time
            && (session.start_time < day.start_time || session.end_time > day.end_time)) {
            return `Keep this session within the day's hours, ${this.formatClockRange(day.start_time, day.end_time)}.`;
        }
        const overlap = day.sessions.find(other => other !== session
            && other.start_time && other.end_time && other.start_time < other.end_time
            && session.start_time < other.end_time && other.start_time < session.end_time);
        if (!overlap) return '';
        const name = overlap.name?.trim() || 'Session ' + (day.sessions.indexOf(overlap) + 1);
        return `Overlaps ${name} (${this.formatClockRange(overlap.start_time, overlap.end_time)}). Sessions can touch but not overlap.`;
    },

    formatPeso(cents) {
        return (cents / 100).toLocaleString('en-PH', { style: 'currency', currency: 'PHP' });
    },

    get budgetItemCents() {
        return this.budgetBreakdown.reduce((total, row) => total + budgetCents(row.amount), 0);
    },

    get budgetMismatch() {
        return this.budgetCost !== '' && this.budgetCost !== null && budgetCents(this.budgetCost) !== this.budgetItemCents;
    },

    get budgetTotalCents() {
        return budgetCents(this.budgetCost);
    },

    get budgetDifferenceCents() {
        return this.budgetTotalCents - this.budgetItemCents;
    },

    setSection(num) {
        if (num < 1 || num > 6) return;
        this.activeSection = num;
        sessionStorage.setItem('eaes_ppa_draft_section_' + this.eventId, num);
        const url = new URL(window.location.href);
        url.searchParams.set('section', num);
        window.history.replaceState({}, '', url);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },

    // An error summary link points at a field in a hidden section: show that section first (P2-04).
    revealField(field) {
        const section = field.closest('[x-show^="activeSection === "]');
        const index = Number(section?.getAttribute('x-show').match(/activeSection === (\d)/)?.[1]);
        if (index && index !== this.activeSection) this.setSection(index);
    },

    jumpTo(issue) {
        if (this.explicitSave) {
            const el = document.getElementById(issue.target_id);
            this.focusedIssue = issue.message;
            el?.scrollIntoView({ block: 'center' });
            el?.focus({ preventScroll: true });
            return;
        }

        if (issue.section_index) {
            this.setSection(issue.section_index);
        }
        this.focusedIssue = issue.message;
        if (issue.target_id === 'draft-activities') this.openProgramDaysNeedingWork();
        if (issue.target_id === 'draft-event-schedule') this.scheduleOpenDays = Object.fromEntries(this.scheduleDays.map(d => [d.day.date, d.problems > 0 || this.isScheduleDayOpen(d)]));
        this.$nextTick(() => {
            const el = document.getElementById(issue.target_id);
            if (el) {
                if (el.matches('h2, h3')) el.tabIndex = -1;
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => {
                    el.focus();
                    el.classList.add('ring-2', 'ring-(--color-accent)');
                    setTimeout(() => el.classList.remove('ring-2', 'ring-(--color-accent)'), 2000);
                }, 250);
            }
        });
    },

    // Packet fields are saved as patches, so edits to different fields must accumulate.
    mergePayload(base, changes) {
        const merged = { ...base, ...changes };
        if (base.canonical_packet && changes.canonical_packet) {
            merged.canonical_packet = { ...base.canonical_packet, ...changes.canonical_packet };
        }
        return merged;
    },

    queueSave(key, value) {
        if (key === 'title') this.proposalTitle = value.trim();
        this.status = 'Unsaved changes';
        this.hasUnsavedChanges = true;
        this.dirtyPayload = this.mergePayload(this.dirtyPayload, { [key]: value });
        this.saveFailed = false;

        clearTimeout(this.debounceTimer);
        this.debounceTimer = setTimeout(() => {
            this.performSave();
        }, 600);
    },

    async performSave() {
        if (!this.hasUnsavedChanges && !this.saveFailed) return;
        if (this.saveInFlight) return;

        const payloadToSend = { ...this.dirtyPayload };
        this.dirtyPayload = {};
        this.hasUnsavedChanges = false;
        this.saveInFlight = true;
        this.status = 'Saving…';

        const thisSeq = ++this.saveSequence;
        this.lastDispatchedSeq = thisSeq;

        try {
            const response = await fetch(this.saveUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify(payloadToSend),
            });

            if (!response.ok) {
                throw new Error('Save response failed with status ' + response.status);
            }

            const data = await response.json();

            if (thisSeq === this.lastDispatchedSeq) {
                if (this.hasUnsavedChanges) {
                    this.status = 'Unsaved changes';
                    // Release the lock first, or the follow-up save returns early.
                    this.saveInFlight = false;
                    await this.performSave();
                    return;
                } else {
                    this.status = 'Saved just now';
                    this.saveFailed = false;
                    this.failedPayload = null;
                }

                this.venueOverlaps = data.venue_overlaps ?? null;
                if (data.readiness) {
                    this.score = data.readiness.score;
                    this.missingCount = data.readiness.missing_count;
                    this.issues = data.readiness.issues || [];
                    this.groupedIssues = data.readiness.grouped_issues || {};
                    this.routeProblems = data.readiness.route_problems || [];
                    this.dateWarnings = data.readiness.date_warnings || [];
                }
            }
        } catch (error) {
            this.saveFailed = true;
            this.failedPayload = payloadToSend;
            this.dirtyPayload = this.mergePayload(payloadToSend, this.dirtyPayload);
            this.status = 'Could not save';
        } finally {
            this.saveInFlight = false;
        }
    },

    retrySave() {
        this.saveFailed = false;
        this.status = 'Saving…';
        this.hasUnsavedChanges = true;
        this.performSave();
    },

    async flushPendingChanges() {
        clearTimeout(this.debounceTimer);

        if (this.hasUnsavedChanges) {
            await this.performSave();
        }

        while (this.saveInFlight) {
            await new Promise(resolve => setTimeout(resolve, 25));
        }

        if (this.hasUnsavedChanges) {
            return this.flushPendingChanges();
        }

        return !this.saveFailed;
    },

    async flushPendingBefore(targetUrl) {
        const saved = await this.flushPendingChanges();
        if (saved && targetUrl) {
            window.open(targetUrl, '_blank');
        } else if (!saved) {
            this.status = 'Resolve the save error before continuing';
        }
    },

    async submitAfterFlushing(event) {
        const form = event.target;
        const saved = await this.flushPendingChanges();
        if (!saved) {
            this.status = 'Resolve the save error before submitting';
            return;
        }

        const confirmed = await window.eventiaConfirm({
            title: isRevision ? 'Resubmit this proposal?' : 'Submit this proposal?',
            message: isRevision
                ? 'Send your updated proposal and responses back for review.'
                : 'The proposal goes to its first reviewer. You cannot edit it during review unless a reviewer returns it to you.',
            action: isRevision ? 'Resubmit' : 'Submit proposal',
        });
        if (confirmed) form.submit();
    },

    async uploadFile(fileInput, fieldName) {
        if (!fileInput.files || !fileInput.files[0]) return;
        const file = fileInput.files[0];
        const formData = new FormData();
        formData.append(fieldName, file);
        formData.append('_method', 'PATCH');

        this.status = 'Saving…';
        this.saveInFlight = true;

        try {
            const response = await fetch(this.saveUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: formData,
            });

            if (!response.ok) throw new Error('Upload failed');
            const data = await response.json();
            this.status = 'Saved just now';
            this.saveFailed = false;
            if (data.readiness) {
                this.score = data.readiness.score;
                this.missingCount = data.readiness.missing_count;
                this.issues = data.readiness.issues || [];
                this.groupedIssues = data.readiness.grouped_issues || {};
            }
            window.location.reload();
        } catch (err) {
            this.status = 'Could not save';
            this.saveFailed = true;
        } finally {
            this.saveInFlight = false;
        }
    },

    async removeFile(clearFlagName) {
        this.status = 'Saving…';
        try {
            const response = await fetch(this.saveUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ [clearFlagName]: true }),
            });
            if (!response.ok) throw new Error('Removal failed');
            window.location.reload();
        } catch (err) {
            this.status = 'Could not save';
        }
    },

    addBudgetRow() {
        this.budgetBreakdown.push({ item: '', amount: '', notes: '' });
        this.saveBudgetBreakdown();
    },

    removeBudgetRow(index) {
        this.budgetBreakdown.splice(index, 1);
        if (this.budgetBreakdown.length === 0) {
            this.budgetBreakdown.push({ item: '', amount: '', notes: '' });
        }
        this.saveBudgetBreakdown();
    },

    saveBudgetBreakdown() {
        if (this.explicitSave) return;

        this.queueSave('canonical_packet', {
            budget_breakdown: this.budgetBreakdown
                .filter(row => (row.item && row.item.trim() !== '') || row.amount !== '')
                .map(row => ({
                    item: row.item,
                    amount: isNaN(parseFloat(row.amount)) ? 0 : parseFloat(row.amount),
                    notes: row.notes || '',
                }))
        });
    },

    submitParticipantForm(event) {
        if (this.submitting) {
            event.preventDefault();
            return;
        }

        // Keep the submitter available until the browser builds the native form request.
        setTimeout(() => { this.submitting = true; }, 0);
    },

    updateProposalCategory(value) {
        this.proposalCategory = value;
        this.queueSave('proposal_category', value);
        this.saveProgramActivities();
    },

    syncProgramEntries() {
        // Keep item lists by date and session position in the editor, independent of time sorting.
        this.programEntries = Object.fromEntries(this.eventDays.map(day => [
            day.date,
            (day.sessions ?? []).map((session, index) => {
                const existing = this.programEntries[day.date]?.[index];
                const items = existing?.length ? existing : [{}];
                items.forEach(item => { item.uid ??= ++this.programItemUid; });
                // Once set, item times survive a change to their session window.
                items[0].start_time ??= session.start_time || undefined;
                items[0].end_time ??= session.end_time || undefined;
                return items;
            }),
        ]));
    },

    get programSessions() {
        if (!this.hasScheduleRange) return [];

        return [...this.eventDays].sort((a, b) => a.date.localeCompare(b.date)).flatMap(day =>
            day.sessions.map((session, index) => ({
                key: day.date + ':' + index,
                position: index,
                items: this.programEntries[day.date][index],
                date: day.date,
                session_start: session.start_time || '',
                session_end: session.end_time || '',
                session_name: session.name || '',
            })).sort((a, b) => a.session_start.localeCompare(b.session_start) || a.session_end.localeCompare(b.session_end))
        );
    },

    // The agenda view: sessions grouped under their event day, in time order.
    get programDays() {
        const days = [];
        for (const session of this.programSessions) {
            let day = days.at(-1);
            if (day?.date !== session.date) {
                const source = this.eventDays.find(d => d.date === session.date) || {};
                day = { date: session.date, start_time: source.start_time || '', end_time: source.end_time || '', sessions: [] };
                days.push(day);
            }
            day.sessions.push(session);
        }
        return days.map((day, index) => {
            const items = day.sessions.flatMap(session => session.items);
            const open = day.sessions.filter(session => !this.programSessionHoursValid(session)).length
                + day.sessions.reduce((total, session) => total + session.items
                    .filter(item => this.programItemNeedsWork(session, item)).length, 0);
            return { ...day, number: index + 1, itemCount: items.length, openCount: open };
        });
    },

    programItemUid: 0,
    programOpenDays: {},

    isProgramDayOpen(day) {
        if (Object.hasOwn(this.programOpenDays, day.date)) return this.programOpenDays[day.date];
        const days = this.programDays;
        if (days.length <= 2) return true;
        const first = days.find(d => d.openCount > 0) || days[0];
        return first.date === day.date;
    },

    toggleProgramDay(day) {
        this.programOpenDays[day.date] = !this.isProgramDayOpen(day);
    },

    setAllProgramDays(open) {
        this.programOpenDays = Object.fromEntries(this.programDays.map(day => [day.date, open]));
    },

    openProgramDaysNeedingWork() {
        this.programOpenDays = Object.fromEntries(this.programDays.map(day => [day.date, day.openCount > 0 || this.isProgramDayOpen(day)]));
    },

    formatClock(time) {
        const match = /^(\d{2}):(\d{2})$/.exec(time || '');
        if (!match) return '';
        const hours = Number(match[1]);
        return `${hours % 12 || 12}:${match[2]} ${hours < 12 ? 'AM' : 'PM'}`;
    },

    formatClockRange(start, end) {
        return start && end ? `${this.formatClock(start)} – ${this.formatClock(end)}` : 'Hours not set';
    },

    formatAgendaDate(date, options = { weekday: 'long', month: 'long', day: 'numeric' }) {
        const parsed = parseScheduleDate(date);
        return parsed ? parsed.toLocaleDateString('en-PH', { ...options, timeZone: 'UTC' }) : date;
    },

    programSessionLabel(session) {
        return session.session_name || 'Session ' + (session.position + 1);
    },

    programSessionHoursValid(session) {
        return Boolean(session.session_start && session.session_end && session.session_start < session.session_end);
    },

    programItemNeedsWork(session, item) {
        return !item.start_time || !item.end_time || !(item.activity ?? session.session_name)?.trim()
            || !item.person_in_charge?.trim() || Boolean(this.programItemTimeError(session, item));
    },

    addProgramItem(session) {
        // Continue where the agenda left off so items stay chronological by default.
        const last = [...session.items].filter(item => item.end_time).sort((a, b) => a.end_time.localeCompare(b.end_time)).at(-1);
        const start = last?.end_time && (!session.session_end || last.end_time < session.session_end) ? last.end_time : '';
        session.items.push({ uid: ++this.programItemUid, start_time: start, end_time: '', activity: '', person_in_charge: '' });
        this.saveProgramActivities();
        this.$nextTick(() => document.getElementById(`program-item-${session.key}-${session.items.length - 1}-activity`)?.focus());
    },

    removeProgramItem(session, index) {
        if (session.items.length <= 1) return;
        session.items.splice(index, 1);
        this.saveProgramActivities();
    },

    programItemsOutOfOrder(session) {
        const starts = session.items.map(item => item.start_time).filter(Boolean);
        return starts.some((start, index) => index > 0 && start < starts[index - 1]);
    },

    sortProgramItems(session) {
        session.items.sort((a, b) => (a.start_time || '99:99').localeCompare(b.start_time || '99:99')
            || (a.end_time || '99:99').localeCompare(b.end_time || '99:99'));
        this.saveProgramActivities();
    },

    programItemTimeError(session, item) {
        const { start_time: start, end_time: end } = item;
        if (start && end && start >= end) return 'End time must be after the start time.';
        if (session.session_start && session.session_end && [start, end].some(time =>
            time && (time < session.session_start || time > session.session_end))) {
            return `Keep this item within the session hours, ${this.formatClockRange(session.session_start, session.session_end)}.`;
        }
        return '';
    },

    // Overlaps are allowed (parallel activities) but worth a second look, so this only warns.
    programItemOverlap(session, item) {
        if (!item.start_time || !item.end_time || item.start_time >= item.end_time) return '';
        const other = session.items.find(candidate => candidate !== item
            && candidate.start_time && candidate.end_time && candidate.start_time < candidate.end_time
            && item.start_time < candidate.end_time && candidate.start_time < item.end_time);
        if (!other) return '';
        const name = (other.activity ?? session.session_name)?.trim();
        return `Runs at the same time as ${name ? `“${name}”` : 'another item'} (${this.formatClockRange(other.start_time, other.end_time)}).`;
    },

    saveProgramActivities() {
        if (this.proposalCategory !== 'activity' || !this.hasScheduleRange) return;

        this.queueSave('canonical_packet', {
            program_activities: this.programSessions.flatMap(({ key, position, items, ...session }) =>
                items.map(item => {
                    const start = item.start_time || '';
                    const end = item.end_time || '';
                    return {
                        ...session,
                        start_time: start,
                        end_time: end,
                        activity: item.activity ?? session.session_name,
                        person_in_charge: item.person_in_charge ?? '',
                        time: start && end ? start + '–' + end : '',
                    };
                })
            ),
        });
    },
}));

/* ─── Evaluation Question Builder ────────────────────────── */
Alpine.data('evaluationQuestionBuilder', ({ questions = [], max = 10 }) => ({
    questions: questions.map((question, index) => ({ ...question, uid: index + 1 })),
    max,
    nextUid: questions.length + 1,
    adding: false,
    announcement: '',

    get hasLikert() {
        return this.questions.some(question => question.type !== 'open_ended');
    },

    typeLabel(type) {
        return type === 'open_ended' ? 'Open-ended' : 'Likert scale';
    },

    changed() {
        this.$dispatch('evaluation-questions-changed', this.questions
            .map(({ id, label, description, type, required }) => ({ id, label, description, type, required })));
    },

    focusIn(uid, selector) {
        const root = this.$root;
        this.$nextTick(() => root.querySelector(`[data-question="${uid}"] ${selector}`)?.focus());
    },

    closeAdd() {
        this.adding = false;
        this.$refs.add.focus();
    },

    add(type) {
        if (this.questions.length >= this.max) return;
        const uid = this.nextUid++;
        this.questions.push({ uid, id: '', label: '', description: '', type, required: type === 'likert' });
        this.adding = false;
        this.announcement = `${this.typeLabel(type)} question added.`;
        this.changed();
        this.focusIn(uid, '[data-question-label]');
    },

    remove(index) {
        if (this.questions.length <= 1) return;
        this.questions.splice(index, 1);
        this.announcement = `Question ${index + 1} removed.`;
        this.changed();
        this.focusIn(this.questions[Math.min(index, this.questions.length - 1)].uid, '[data-question-label]');
    },

    move(index, step) {
        const target = index + step;
        if (target < 0 || target >= this.questions.length) return;
        const [question] = this.questions.splice(index, 1);
        this.questions.splice(target, 0, question);
        this.announcement = `Moved to position ${target + 1} of ${this.questions.length}.`;
        this.changed();
        // Stay on the pressed control; at either end it is disabled, so use the other one.
        const atEnd = target === 0 || target === this.questions.length - 1;
        this.focusIn(question.uid, `[data-move="${(step < 0) === atEnd ? 'down' : 'up'}"]`);
    },
}));

/* ─── Dynamic Event Day Rows + Evaluation Form ───────────── */
Alpine.data('eventDaysForm', (initialDays = [], initialQuestions = []) => ({
    days: Array.isArray(initialDays) && initialDays.length
        ? initialDays.map((day, index) => ({
            day_number: index + 1,
            date: day.date || '',
            start_time: day.start_time || '',
            end_time: day.end_time || ''
        }))
        : [{ day_number: 1, date: '', start_time: '', end_time: '' }],
    evaluationQuestions: Array.isArray(initialQuestions) && initialQuestions.length
        ? initialQuestions.map((question, index) => ({
            uid: `existing-${index}`,
            id: question.id || '',
            label: question.label || '',
            description: question.description || ''
        }))
        : [
            {
                uid: 'default-1',
                id: 'attainment_of_objectives',
                label: 'Attainment of objectives',
                description: 'Were the stated objectives of the activity met?'
            },
            {
                uid: 'default-2',
                id: 'speaker_mastery',
                label: 'Speaker or facilitator mastery',
                description: 'How well did the speaker or facilitator deliver the content?'
            },
            {
                uid: 'default-3',
                id: 'venue_comfort',
                label: 'Venue and comfort',
                description: 'Was the venue appropriate, comfortable, and well prepared?'
            }
        ],
    previousStartDate: '',
    init() {
        const startInput = document.getElementById('start_date');
        const endInput = document.getElementById('end_date');

        this.applyStartDate(startInput?.value || '', endInput);
        this.previousStartDate = startInput?.value || '';

        startInput?.addEventListener('change', () => {
            this.applyStartDate(startInput.value, endInput);
        });
    },
    applyStartDate(value, endInput = document.getElementById('end_date')) {
        if (!value) {
            this.previousStartDate = '';
            return;
        }

        if (endInput && (!endInput.value || endInput.value === this.previousStartDate)) {
            endInput.value = value;
        }

        if (this.days[0] && (!this.days[0].date || this.days[0].date === this.previousStartDate)) {
            this.days[0].date = value;
        }

        this.previousStartDate = value;
    },
    addDay() {
        this.days.push({
            day_number: this.days.length + 1,
            date: '',
            start_time: '',
            end_time: ''
        });
    },
    removeDay(index) {
        if (this.days.length > 1) {
            this.days.splice(index, 1);
            this.days.forEach((d, i) => d.day_number = i + 1);
        }
    },
    addQuestion() {
        if (this.evaluationQuestions.length >= 10) {
            return;
        }

        this.evaluationQuestions.push({
            uid: `new-${Date.now()}-${this.evaluationQuestions.length}`,
            id: '',
            label: '',
            description: ''
        });
    },
    removeQuestion(index) {
        if (this.evaluationQuestions.length > 1) {
            this.evaluationQuestions.splice(index, 1);
        }
    }
}));

/* ─── Person Picker (x-person-picker, docs/ux ROADMAP P2-01) ─
   Endpoint returns [{id, name, email, detail}]. Optional `params`
   is a function returning extra query parameters (read per search). Dispatches
   `person-selected` (detail: person) and `person-cleared` from its root. */
Alpine.data('personPicker', (config) => ({
    searchUrl: config.searchUrl,
    minLength: config.minLength ?? 2,
    query: config.query || '',
    selected: config.selected || null,
    results: [],
    open: false,
    loading: false,
    searched: false,
    activeIndex: -1,
    requestId: 0,
    get trimmed() {
        return this.query.trim();
    },
    statusText() {
        if (this.selected) return `Selected ${this.selected.name || this.selected.email}`;
        if (!this.trimmed) return '';
        if (this.trimmed.length < this.minLength) return `Type at least ${this.minLength} characters to search.`;
        if (this.loading) return 'Searching…';
        if (!this.searched) return '';
        if (this.results.length === 0) return 'No account matches that search.';
        return this.results.length === 1 ? '1 person found.' : `${this.results.length} people found.`;
    },
    async search() {
        const query = this.trimmed;
        const id = ++this.requestId;

        if (query.length < this.minLength) {
            this.results = [];
            this.open = false;
            this.loading = false;
            this.searched = false;
            this.activeIndex = -1;
            return;
        }

        this.loading = true;

        try {
            const params = new URLSearchParams({ ...(typeof config.params === 'function' ? config.params() : {}), q: query });
            const response = await fetch(`${this.searchUrl}?${params}`, {
                headers: { 'Accept': 'application/json' },
            });
            const people = response.ok ? await response.json() : [];

            if (id !== this.requestId) return;
            this.results = Array.isArray(people) ? people : [];
        } catch (error) {
            if (id !== this.requestId) return;
            this.results = [];
        }

        this.loading = false;
        this.searched = true;
        this.open = true;
        this.activeIndex = this.results.length > 0 ? 0 : -1;
    },
    move(step) {
        if (!this.open || this.results.length === 0) {
            if (this.results.length > 0) this.open = true;
            return;
        }

        this.activeIndex = (this.activeIndex + step + this.results.length) % this.results.length;
        this.$nextTick(() => document.getElementById(this.optionId(this.activeIndex))?.scrollIntoView({ block: 'nearest' }));
    },
    choose(index = this.activeIndex) {
        const person = this.results[index];
        if (!person) return;

        this.selected = person;
        this.open = false;
        this.activeIndex = -1;
        this.$dispatch('person-selected', person);
        this.$nextTick(() => this.$refs.change?.focus());
    },
    close() {
        this.open = false;
        this.activeIndex = -1;
    },
    clear(focus = true) {
        this.selected = null;
        this.query = '';
        this.results = [];
        this.searched = false;
        this.close();
        this.$dispatch('person-cleared');
        if (focus) this.$nextTick(() => this.$refs.input?.focus());
    },
    optionId(index) {
        return `${this.$root.id}-option-${index}`;
    },
    initial() {
        return ((this.selected?.name || this.selected?.email || '?').trim().charAt(0) || '?').toUpperCase();
    },
}));

/* ─── Admin Access Assignment Form ───────────────────────── */
Alpine.data('adminAssignmentForm', (config) => ({
    searchUrl: config.searchUrl,
    schoolYears: config.schoolYears || {},
    academicYear: config.academicYear || '',
    termStart: config.termStart || '',
    termEnd: config.termEnd || '',
    organizations: config.organizations || [],
    colleges: config.colleges || [],
    role: config.oldRole || '',
    collegeId: config.oldCollegeId || '',
    organizationId: config.oldOrganizationId || '',
    email: config.oldEmail || '',
    studentId: config.oldStudentId || '',
    name: config.oldName || '',
    userLocked: !!(config.oldEmail || config.oldStudentId),
    accountMode: config.oldAccountMode || 'search',
    roleTypes: {
        'USG Admin': 'usg',
        'LSG Admin': 'lsg',
        'Society Admin': ['society', 'non_academic_org'],
        'Academic Unit Admin': 'academic_unit',
        'Office Event Admin': 'administrative_office',
    },
    selectUser(user) {
        this.email = user.email || '';
        this.studentId = user.student_id_number || '';
        this.name = user.name || '';
        this.userLocked = true;
        this.accountMode = 'search';
    },
    clearUser() {
        this.email = '';
        this.studentId = '';
        this.name = '';
        this.userLocked = false;
    },
    setAccountMode(mode) {
        this.accountMode = mode;
        this.clearUser();

        const picker = this.$root.querySelector('#assign-admin-person');
        if (picker) Alpine.$data(picker).clear(mode === 'search');
    },
    prepareSubmit() {
        if (this.accountMode !== 'search' || this.userLocked) {
            return;
        }

        const picker = this.$root.querySelector('#assign-admin-person');
        const query = picker ? Alpine.$data(picker).query.trim() : '';

        if (!query || this.email || this.studentId) {
            return;
        }

        if (query.includes('@')) {
            this.email = query;
        } else {
            this.studentId = query;
        }
    },
    scopeSummary() {
        if (this.role === 'USG Admin') return 'USG organization scope';
        if (this.role === 'LSG Admin') return 'College LSG scope';
        if (this.role === 'Society Admin') return 'Society or non-academic organization scope';
        if (this.role === 'Academic Unit Admin') return 'Academic unit organization scope';
        if (this.role === 'Office Event Admin') return 'Administrative office event scope';

        return 'Assignment scope';
    },
    roleUsesCollege() {
        return ['LSG Admin', 'Academic Unit Admin'].includes(this.role);
    },
    roleUsesOrganization() {
        return Object.keys(this.roleTypes).includes(this.role);
    },
    filteredOrganizations() {
        if (!this.roleUsesOrganization()) return [];

        const targetTypes = Array.isArray(this.roleTypes[this.role])
            ? this.roleTypes[this.role]
            : [this.roleTypes[this.role]];

        return this.organizations.filter((org) => {
            if (!targetTypes.includes(org.type)) return false;
            if (this.roleUsesCollege() && this.collegeId) return org.college_id === this.collegeId;
            if (this.roleUsesCollege() && !this.collegeId) return false;
            return true;
        });
    },
    organizationPlaceholder() {
        if (!this.role) return 'Select role first';
        if (!this.roleUsesOrganization()) return 'No organization scope';
        if (this.roleUsesCollege() && !this.collegeId) return 'Select college first';
        return 'Select organization';
    },
    setAssignmentMode(isCustodian) {
        if (isCustodian === (this.role === 'Venue Custodian')) return;

        this.role = isCustodian ? 'Venue Custodian' : '';
        if (!isCustodian || !Object.hasOwn(this.schoolYears, this.academicYear)) {
            this.academicYear = config.defaultYear || '';
        }
        this.setCustodianTerm();
        this.syncRole();
    },
    custodianYear() {
        return this.role === 'Venue Custodian' ? this.schoolYears[this.academicYear] : null;
    },
    setCustodianTerm() {
        this.termStart = this.custodianYear()?.start || '';
        this.termEnd = this.custodianYear()?.end || '';
    },
    syncRole() {
        if (this.custodianYear()) {
            this.termStart ||= this.custodianYear().start;
            this.termEnd ||= this.custodianYear().end;
        }
        if (!this.roleUsesCollege()) this.collegeId = '';

        if (!this.roleUsesOrganization()) {
            this.organizationId = '';
            return;
        }

        this.syncOrganization();
    },
    syncCollege() {
        this.syncOrganization();
    },
    syncOrganization() {
        if (!this.filteredOrganizations().some((org) => org.id === this.organizationId)) {
            this.organizationId = '';
        }
    },
    chooseOrganization() {
        const org = this.organizations.find((item) => item.id === this.organizationId);

        if (org?.college_id && this.roleUsesCollege()) {
            this.collegeId = org.college_id;
        }
    },
    init() {
        this.syncRole();
    },
}));

/* ─── Admin Access Organization Form ─────────────────────── */
Alpine.data('organizationForm', (config) => ({
    colleges: config.colleges || [],
    type: config.type || 'society',
    collegeId: config.collegeId || '',
    departmentId: config.departmentId || '',
    existingDepartmentId: config.existingDepartmentId || '',
    existingProgramIds: config.existingProgramIds || [],
    programIds: Array.isArray(config.programIds) ? config.programIds.map((id) => String(id)) : [],
    programSearch: '',
    availableDepartments() {
        const college = this.colleges.find((item) => item.id === this.collegeId);
        return (college?.departments || []).filter((department) =>
            department.status === 'active' || department.id === this.existingDepartmentId);
    },
    availablePrograms() {
        const colleges = this.collegeId ? this.colleges.filter((college) => college.id === this.collegeId) : this.colleges;
        return colleges.flatMap((college) => college.programs).filter((program) =>
            (program.status === 'active' || this.existingProgramIds.includes(program.id)) &&
            (!this.typeRequiresDepartment() || program.department_id === this.departmentId));
    },
    filteredPrograms() {
        const term = this.programSearch.trim().toLowerCase();

        if (!term) {
            return this.availablePrograms();
        }

        return this.availablePrograms().filter((program) => {
            return [program.code, program.name]
                .some((value) => String(value || '').toLowerCase().includes(term));
        });
    },
    selectedProgramCount() {
        return this.programIds.length;
    },
    selectAllPrograms() {
        this.programIds = this.availablePrograms().map((program) => String(program.id));
    },
    clearPrograms() {
        this.programIds = [];
    },
    syncProgramSelection() {
        if (!this.typeUsesPrograms()) {
            this.programIds = [];
            return;
        }

        const allowedProgramIds = new Set(this.availablePrograms().map((program) => String(program.id)));
        this.programIds = this.programIds
            .map((id) => String(id))
            .filter((id) => allowedProgramIds.has(id));
    },
    typeShowsCollege() {
        return ['society', 'non_academic_org', 'lsg', 'academic_unit'].includes(this.type);
    },
    typeRequiresCollege() {
        return ['society', 'lsg', 'academic_unit'].includes(this.type);
    },
    typeUsesCollege() {
        return this.typeShowsCollege();
    },
    typeRequiresDepartment() {
        return ['society', 'academic_unit'].includes(this.type);
    },
    typeUsesPrograms() {
        return this.typeRequiresDepartment() || this.type === 'non_academic_org';
    },
    init() {
        this.syncProgramSelection();

        this.$watch('collegeId', () => {
            if (!this.availableDepartments().some((department) => department.id === this.departmentId)) {
                this.departmentId = '';
            }
            this.programSearch = '';
            this.syncProgramSelection();
        });

        this.$watch('departmentId', () => {
            this.programSearch = '';
            this.syncProgramSelection();
        });

        this.$watch('type', () => {
            if (!this.typeShowsCollege()) {
                this.collegeId = '';
            }

            this.programSearch = '';
            this.syncProgramSelection();
        });
    },
}));

/* ─── Participant Scope Audience Builder ─────────────────── */
Alpine.data('participantAudienceBuilder', (config) => ({
    audienceMode: config.audienceMode,
    selectedCollegeIds: config.selectedCollegeIds,
    selectedDepartmentIds: config.selectedDepartmentIds,
    selectedOrganizationIds: config.selectedOrganizationIds,
    collegeQuery: config.collegeQuery,
    departmentQuery: config.departmentQuery,
    organizationQuery: config.organizationQuery,
    captureMode: config.captureMode,
    ppaRequired: config.ppaRequired,
    analyticsRollupEnabled: config.analyticsRollupEnabled,
    colleges: config.colleges || [],
    departments: config.departments || [],
    organizations: config.organizations || [],
    setAudienceMode(mode) {
        if (!['all', 'college', 'department', 'organization'].includes(mode)) {
            return;
        }

        this.audienceMode = mode;

        if (mode !== 'college') {
            this.selectedCollegeIds = [];
            this.collegeQuery = '';
        }

        if (mode !== 'department') {
            this.selectedDepartmentIds = [];
            this.departmentQuery = '';
        }

        if (mode !== 'organization') {
            this.selectedOrganizationIds = [];
            this.organizationQuery = '';
        }
    },
    optionMatches(option, query, fields) {
        const term = String(query || '').trim().toLowerCase();

        if (!term) {
            return true;
        }

        return fields.some((field) => String(option?.[field] || '').toLowerCase().includes(term));
    },
    filteredColleges() {
        return this.colleges.filter((college) => this.optionMatches(college, this.collegeQuery, ['code', 'name']));
    },
    filteredDepartments() {
        return this.departments.filter((department) => this.optionMatches(department, this.departmentQuery, ['code', 'name', 'college_code', 'college_name']));
    },
    filteredOrganizations() {
        return this.organizations.filter((organization) => this.optionMatches(organization, this.organizationQuery, ['acronym', 'name', 'college_code', 'college_name']));
    },
    selectionCount() {
        if (this.audienceMode === 'all') {
            return this.colleges.length;
        }

        if (this.audienceMode === 'college') {
            return this.selectedCollegeIds.length;
        }

        if (this.audienceMode === 'department') {
            return this.selectedDepartmentIds.length;
        }

        return this.selectedOrganizationIds.length;
    },
    selectionLabel() {
        const count = this.selectionCount();

        if (this.audienceMode === 'all') {
            return `${count} College ${count === 1 ? 'scope' : 'scopes'}`;
        }

        return count === 0 ? 'No audience selected' : `${count} selected`;
    },
    submitLabel() {
        const count = this.selectionCount();

        return count > 1 ? `Add ${count} scopes` : 'Add Scope';
    },
}));

/* ─── Dependent Dropdowns (College → Department → Program → Organization) ───────── */
Alpine.data('dependentSelect', (
    departmentsJson = '{}',
    programsJson = '{}',
    orgsJson = '{}',
    initialCollege = '',
    initialDepartment = '',
    initialProgram = '',
    initialOrg = ''
) => ({
    allDepartments: typeof departmentsJson === 'string' ? JSON.parse(departmentsJson) : departmentsJson,
    allPrograms: typeof programsJson === 'string' ? JSON.parse(programsJson) : programsJson,
    allOrgs: typeof orgsJson === 'string' ? JSON.parse(orgsJson) : orgsJson,
    selectedCollege: initialCollege || '',
    selectedDepartment: initialDepartment || '',
    selectedProgram: initialProgram || '',
    selectedOrg: initialOrg || '',
    filteredDepartments: [],
    filteredPrograms: [],
    filteredOrgs: [],
    init() {
        this.filteredDepartments = this.allDepartments[this.selectedCollege] || [];
        this.filteredPrograms = this.allPrograms[this.selectedDepartment] || [];
        this.filteredOrgs = this.allOrgs[this.selectedProgram] || [];
        this.$watch('selectedCollege', (val) => {
            this.filteredDepartments = this.allDepartments[val] || [];
            this.filteredPrograms = [];
            this.filteredOrgs = [];
            this.selectedDepartment = '';
            this.selectedProgram = '';
            this.selectedOrg = '';
        });
        this.$watch('selectedDepartment', (val) => {
            this.filteredPrograms = this.allPrograms[val] || [];
            this.filteredOrgs = [];
            this.selectedProgram = '';
            this.selectedOrg = '';
        });
        this.$watch('selectedProgram', (val) => {
            this.filteredOrgs = this.allOrgs[val] || [];
            this.selectedOrg = '';
        });
    }
}));

/* ─── Confirm Dialog ─────────────────────────────────────── */
Alpine.data('confirmAction', () => ({
    showConfirm: false,
    confirmMessage: '',
    confirmForm: null,
    askConfirm(message, formEl) {
        this.confirmMessage = message;
        this.confirmForm = formEl;
        this.showConfirm = true;
    },
    doConfirm() {
        if (this.confirmForm) this.confirmForm.submit();
        this.showConfirm = false;
    },
    cancelConfirm() {
        this.showConfirm = false;
        this.confirmForm = null;
    }
}));

Livewire.start();
window.Alpine ??= Alpine;

// Long native selects marked data-searchable become filterable comboboxes (P2-03); Alpine must be running first.
// Error summaries run after it so their links point at the combobox, and after dialogs re-open (P2-04).
const enhanceSelects = () => { enhanceSearchableSelects(); setTimeout(initErrorSummaries, 0); };
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhanceSelects);
else queueMicrotask(enhanceSelects);
Livewire.hook('morphed', () => queueMicrotask(enhanceSelects));

// A table that does not fit its container reads as a list of records, so each cell carries its column name.
const stackTables = () => document.querySelectorAll('.analytics-table, .data-table').forEach((table) => {
    if (table.closest('.events-table-card')) return;
    const heads = [...table.querySelectorAll('thead th')].map((cell) => cell.textContent.trim());
    table.querySelectorAll('tbody tr').forEach((row) => [...row.children].forEach((cell, index) => {
        if (heads[index] && !cell.hasAttribute('colspan')) cell.dataset.label = heads[index];
    }));
    fitTable(table);
    if (!table.dataset.watched) {
        table.dataset.watched = '1';
        new ResizeObserver(() => fitTable(table)).observe(table.parentElement);
    }
});
function fitTable(table) {
    const container = table.parentElement;
    if (!container?.clientWidth || container.dataset.fitted === String(container.clientWidth)) return;
    table.classList.remove('is-record');
    table.classList.toggle('is-record', window.innerWidth < 768 || container.scrollWidth > container.clientWidth + 1);
    container.dataset.fitted = String(container.clientWidth);
}
window.addEventListener('resize', () => document.querySelectorAll('[data-fitted]').forEach((container) => delete container.dataset.fitted) || stackTables());
document.addEventListener('DOMContentLoaded', stackTables);

// Phone tab rows scroll sideways; keep the current tab visible instead of leaving it off-screen.
function revealCurrentTabs() {
    document.querySelectorAll('.view-tab.is-current, .view-tab[aria-current="page"]').forEach((tab) => {
        const row = tab.parentElement;
        if (row && row.scrollWidth > row.clientWidth + 1) {
            row.scrollLeft += tab.getBoundingClientRect().left - row.getBoundingClientRect().left - 16;
        }
    });
}
document.addEventListener('DOMContentLoaded', revealCurrentTabs);
document.addEventListener('livewire:navigated', revealCurrentTabs);
document.addEventListener('livewire:init', () => window.Livewire.hook('morphed', () => queueMicrotask(() => {
    document.querySelectorAll('[data-fitted]').forEach((container) => delete container.dataset.fitted);
    stackTables();
})));

// One confirmation for every consequential action; resolves true only when the person confirms.
window.eventiaConfirm = ({ title, message, action = 'Continue', destructive = false, cancel = 'Cancel' }) => new Promise((resolve) => {
    const dialog = document.createElement('dialog');
    dialog.className = 'confirm-modal';
    dialog.setAttribute('aria-labelledby', 'eventia-confirm-title');
    dialog.setAttribute('aria-describedby', 'eventia-confirm-message');
    dialog.innerHTML = `<form method="dialog" class="confirm-modal-panel">
        <div class="confirm-modal-header"><div><h2 id="eventia-confirm-title" class="confirm-modal-title"></h2><p id="eventia-confirm-message" class="confirm-modal-description"></p></div></div>
        <div class="confirm-modal-actions"><button value="cancel" class="btn btn-secondary"></button><button value="ok" class="btn"></button></div></form>`;
    const [cancelButton, actionButton] = dialog.querySelectorAll('button');
    dialog.querySelector('h2').textContent = title;
    dialog.querySelector('p').textContent = message;
    cancelButton.textContent = cancel;
    cancelButton.hidden = !cancel;
    actionButton.textContent = action;
    actionButton.classList.add(destructive ? 'btn-destructive' : 'btn-primary');
    dialog.addEventListener('click', (event) => event.target === dialog && dialog.close('cancel'));
    dialog.addEventListener('close', () => { dialog.remove(); resolve(dialog.returnValue === 'ok'); });
    document.body.append(dialog);
    dialog.showModal();
});
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.dataset.confirm) return;
    event.preventDefault();
    const confirmed = await window.eventiaConfirm({
        title: form.dataset.confirmTitle, message: form.dataset.confirm,
        action: form.dataset.confirmAction, destructive: 'confirmDestructive' in form.dataset,
    });
    if (confirmed) form.submit();
});
