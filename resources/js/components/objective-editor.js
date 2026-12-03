export default function objectiveEditor(seed) {
    let nextId = 0;

    const uid = () => ++nextId;

    const asText = (value) =>
        typeof value === 'string' ? value : '';

    const asCorrect = (value) =>
        value === true || value === 1 || value === '1';

    const asTarget = (value) => {
        if (typeof value !== 'string' &&
            typeof value !== 'number') {
            return '';
        }

        return /^\d+$/.test(String(value))
            ? String(value)
            : '';
    };

    return {
        type: seed.type,

        prompt: asText(seed.prompt),

        method: asText(seed.method) || 'all_or_nothing',

        previewOpen: false,

        items: (Array.isArray(seed.items) ? seed.items : [])
            .slice(0, 10)
            .map(item => ({
                uid: uid(),
                content: asText(item?.content),
                correct: asCorrect(item?.correct),
                target: asTarget(item?.target),
            })),

        targets: (Array.isArray(seed.targets) ? seed.targets : [])
            .slice(0, seed.type === 'categorical' ? 5 : 15)
            .map(target => ({
                uid: uid(),
                content: asText(target),
            })),

        get mapped() {
            return this.type === 'categorical'
                || this.type === 'matching';
        },

        get singleChoice() {
            return this.type === 'single_choice';
        },

        get maxTargets() {
            return this.type === 'categorical' ? 5 : 15;
        },

        init() {
            while (this.items.length < 2) {
                this.addItem();
            }

            if (this.mapped) {
                while (this.targets.length < 2) {
                    this.addTarget();
                }
            }
        },

        addItem() {
            if (this.items.length >= 10) return;

            this.items.push({
                uid: uid(),
                content: '',
                correct: false,
                target: '',
            });
        },

        removeItem(index) {
            if (this.items.length <= 2) return;

            this.items.splice(index, 1);
        },

        toggleCorrect(index, checked) {
            if (this.singleChoice) {
                this.items.forEach((item, i) => {
                    item.correct = i === index && checked;
                });

                return;
            }

            this.items[index].correct = checked;
        },

        addTarget() {
            if (this.targets.length >= this.maxTargets) return;

            this.targets.push({
                uid: uid(),
                content: '',
            });
        },

        removeTarget(index) {
            if (this.targets.length <= 2) return;

            this.targets.splice(index, 1);

            this.items.forEach(item => {
                if (item.target === '') return;

                const selected = Number(item.target);

                if (selected === index) {
                    item.target = '';
                } else if (selected > index) {
                    item.target = String(selected - 1);
                }
            });
        },

        optionLabel(index) {
            return String.fromCharCode(65 + index);
        },
    };
}