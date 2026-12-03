export default function writtenEditor(seed) {
    let nextId = 0;
    const uid = () => ++nextId;
    const asText = value => typeof value === 'string' ? value : '';
    const asNumber = (value, fallback) => {
        if (typeof value !== 'string' && typeof value !== 'number') return fallback;
        if (String(value).trim() === '') return '';
        const number = Number(value);
        return Number.isFinite(number) ? number : fallback;
    };
    const short = seed.type === 'short_answer';
    return {
        type: seed.type,
        prompt: asText(seed.prompt),
        caseSensitive: seed.case_sensitive === true || String(seed.case_sensitive) === '1' ? '1' : '0',
        guidance: asText(seed.guidance),
        previewOpen: false,
        alternatives: (Array.isArray(seed.alternatives) ? seed.alternatives : []).slice(0, 10)
            .map(a => ({uid: uid(), text: asText(a?.text), creditPercent: asNumber(a?.credit_percent, 100)})),
        criteria: (Array.isArray(seed.criteria) ? seed.criteria : []).slice(0, 10)
            .map(c => ({uid: uid(), description: asText(c?.description), maxPoints: asNumber(c?.max_points, 10)})),
        get shortAnswer() { return short; },
        get totalPoints() {
            return this.criteria.reduce((total, c) => {
                const points = Number(c.maxPoints);
                return total + (Number.isInteger(points) && points > 0 ? points : 0);
            }, 0);
        },
        init() {
            if (this.shortAnswer && this.alternatives.length === 0) this.addAlternative();
            if (!this.shortAnswer && this.criteria.length === 0) this.addCriterion();
        },
        addAlternative() {
            if (!this.shortAnswer || this.alternatives.length >= 10) return;
            this.alternatives.push({uid: uid(), text: '', creditPercent: 100});
        },
        removeAlternative(index) {
            if (this.alternatives.length <= 1 || index < 0 || index >= this.alternatives.length) return;
            this.alternatives.splice(index, 1);
        },
        addCriterion() {
            if (this.shortAnswer || this.criteria.length >= 10) return;
            this.criteria.push({uid: uid(), description: '', maxPoints: 10});
        },
        removeCriterion(index) {
            if (this.criteria.length <= 1 || index < 0 || index >= this.criteria.length) return;
            this.criteria.splice(index, 1);
        },
    };
}