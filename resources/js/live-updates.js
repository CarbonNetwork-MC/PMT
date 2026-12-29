// Refreshes the page when someone else changed something in the project.
// The page component needs a refreshLive() method.
const INTERVAL = 3000;

// Refreshing now would disturb the user. Fields inside data-live-safe keep their text by themselves.
function isBusy() {
    if (window.Sortable?.active) return true;

    const field = document.activeElement?.closest('input, textarea, select');
    if (field && !field.closest('[data-live-safe]')) return true;

    // Open menus and forms
    return [...document.querySelectorAll('[data-live-busy]')].some((element) => element.getClientRects().length > 0);
}

export default (url, version) => ({
    timer: null,
    stopped: false,
    checking: false,
    refreshFailed: null,

    init() {
        this.onVisible = () => this.check();
        document.addEventListener('visibilitychange', this.onVisible);

        this.removeHook = window.Livewire.hook('request', ({ payload, fail }) => {
            if (!/refreshLive|openCardChanged/.test(payload)) return;

            fail(({ status, preventDefault }) => {
                preventDefault();
                this.refreshFailed?.();
                // The open card, bucket or sprint is gone, or access was removed
                if ([403, 404, 419].includes(status)) window.location.reload();
            });
        });

        this.schedule();
    },

    destroy() {
        this.stopped = true;
        clearTimeout(this.timer);
        document.removeEventListener('visibilitychange', this.onVisible);
        this.removeHook();
    },

    schedule() {
        clearTimeout(this.timer);
        if (!this.stopped) this.timer = setTimeout(() => this.check(), INTERVAL);
    },

    async check() {
        if (this.checking) return;
        this.checking = true;

        try {
            if (!document.hidden && !isBusy()) await this.refreshIfChanged();
        } catch {
            // No connection or a server error, the next check tries again
        } finally {
            this.checking = false;
            this.schedule();
        }
    },

    async refreshIfChanged() {
        const response = await fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        // Signed out, or no longer allowed to see the project
        if ([401, 403, 404].includes(response.status)) return window.location.reload();
        if (!response.ok) return;

        const latest = (await response.json()).version;
        if (this.stopped || latest === version || isBusy()) return;

        await this.refresh();
        version = latest;
    },

    async refresh() {
        const columns = () => [...this.$root.querySelectorAll('.sortable-column')];
        const scrolled = columns().map((column) => column.scrollTop);

        await new Promise((resolve, reject) => {
            this.refreshFailed = reject;
            this.$wire.refreshLive().then(resolve);
        });

        // Columns are drawn again, so put them back where they were scrolled to
        requestAnimationFrame(() => columns().forEach((column, index) => column.scrollTop = scrolled[index] ?? 0));
    },
});
