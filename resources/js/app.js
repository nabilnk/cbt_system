import './bootstrap';

import Alpine from 'alpinejs';

import appShell from './components/app-shell';

import objectiveEditor from './components/objective-editor';

import writtenEditor from './components/written-editor';

import richEditor from './components/rich-editor';
import { renderRichMath } from './components/rich-math';

import examQuestions from './components/exam-questions';

import examAutosave from './components/exam-autosave';

import readOnlyDetail from './components/read-only-detail';
import examMonitor from './components/exam-monitor';
import studentExamPortal from './components/student-exam-portal';

import examHeartbeat from './components/exam-heartbeat';
import examSessionForm from './components/exam-session-form';

window.Alpine = Alpine;

Alpine.data('loginPortal', () => ({
    identityType: 'nisn',

    showPassword: false,

    dark: false,

    submitting: false,

    init() {
        try {
            const savedTheme = localStorage.getItem(
                'cbt-theme'
            );

            if (savedTheme === 'dark') {
                this.dark = true;
            } else if (savedTheme === 'light') {
                this.dark = false;
            } else {
                this.dark = window.matchMedia(
                    '(prefers-color-scheme: dark)'
                ).matches;
            }
        } catch {
            this.dark = false;
        }
    },

    toggleTheme() {
        this.dark = !this.dark;

        try {
            localStorage.setItem(
                'cbt-theme',
                this.dark ? 'dark' : 'light'
            );
        } catch {
            // Theme switching remains available
            // if localStorage is unavailable.
        }
    },

}));

Alpine.data('appShell', appShell);

Alpine.data('objectiveEditor', objectiveEditor);

Alpine.data('writtenEditor', writtenEditor);

Alpine.data('richEditor', richEditor);

Alpine.data('examQuestions', examQuestions);

Alpine.data('examAutosave', examAutosave);

Alpine.data('readOnlyDetail', readOnlyDetail);
Alpine.data('examMonitor', examMonitor);
Alpine.data('studentExamPortal', studentExamPortal);

Alpine.data('examHeartbeat', examHeartbeat);
Alpine.data('examSessionForm', examSessionForm);

Alpine.start();

document.addEventListener('exam-question-rendered', event => renderRichMath(event.target));

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => renderRichMath(), { once: true });
} else {
    renderRichMath();
}
