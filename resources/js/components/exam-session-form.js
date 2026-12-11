export default function examSessionForm({ refs, catalog, availableClassIds, classIds, mode, studentIds, hasClassError, independent = false, timingMode = 'scheduled' }) {
    return {
        refs, catalog, availableClassIds, classIds, mode, studentIds, timingMode,
        removedClasses: false,

        init() {
            this.reconcileClasses(!hasClassError);
            this.$watch('refs', () => this.reconcileClasses());
        },

        get minutes() {
            return this.refs.reduce((sum, ref) => sum + (this.catalog.find(entry => entry.ref === ref)?.minutes ?? 0), 0);
        },

        get eligibleClassIds() {
            const selected = this.refs.filter(Boolean);
            const packages = selected.map(ref => this.catalog.find(entry => entry.ref === ref));
            if (!packages.length || packages.some(entry => !entry)) {
                return null;
            }
            return this.availableClassIds.filter(id => packages.every(entry => entry.classIds.includes(id)));
        },

        get canSave() {
            if (!this.refs.every(ref => this.catalog.some(entry => entry.ref === ref))
                || (this.timingMode === 'flexible' && this.refs.length !== 1)) {
                return false;
            }
            if (independent) {
                return true;
            }
            const eligible = this.eligibleClassIds;
            return this.refs.every(Boolean) && !!eligible?.length
                && this.classIds.length > 0 && this.classIds.every(id => eligible.includes(id));
        },

        reconcileClasses(showNotice = true) {
            const eligible = this.eligibleClassIds;
            if (eligible === null) {
                return;
            }
            const valid = this.classIds.filter(id => eligible.includes(id));
            if (valid.length !== this.classIds.length) {
                this.classIds = valid;
                this.removedClasses = showNotice;
            }
        },

        selectAllClasses() {
            this.classIds = [...(this.eligibleClassIds ?? [])];
        },

        move(index, direction) {
            const nextIndex = index + direction;
            if (nextIndex < 0 || nextIndex >= this.refs.length) {
                return;
            }
            const next = [...this.refs];
            [next[index], next[nextIndex]] = [next[nextIndex], next[index]];
            this.refs = next;
        },
    };
}
