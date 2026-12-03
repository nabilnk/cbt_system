import katex from 'katex';
import 'katex/dist/katex.min.css';

export function renderRichMath(root = document) {
    root.querySelectorAll('[data-cbt-math]').forEach(element => {
        if (element.dataset.rendered === '1') return;
        const tex = element.textContent;
        try {
            katex.render(tex, element, {
                displayMode: true,
                trust: false,
                strict: 'error',
                throwOnError: false,
                maxExpand: 100,
                maxSize: 10,
                macros: {},
            });
            element.dataset.rendered = '1';
        } catch {
            element.textContent = tex;
        }
    });
}