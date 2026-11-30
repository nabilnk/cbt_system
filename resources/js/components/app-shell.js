export default function appShell() {
    return {
        dark: false,
        sidebarCollapsed: false,
        mobileSidebarOpen: false,

        init() {
            try {
                const theme = localStorage.getItem('cbt-theme');

                this.dark = theme === 'dark'
                    || (
                        !theme
                        && window.matchMedia(
                            '(prefers-color-scheme: dark)'
                        ).matches
                    );

                this.sidebarCollapsed =
                    localStorage.getItem(
                        'cbt-sidebar-collapsed'
                    ) === 'true';

            } catch {
                this.dark = false;
                this.sidebarCollapsed = false;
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
                // Theme switching remains functional.
            }
        },

        toggleSidebar() {
            if (
                window.matchMedia('(max-width: 1023px)').matches
            ) {
                this.mobileSidebarOpen =
                    !this.mobileSidebarOpen;

                return;
            }

            this.sidebarCollapsed = !this.sidebarCollapsed;

            try {
                localStorage.setItem(
                    'cbt-sidebar-collapsed',
                    String(this.sidebarCollapsed)
                );
            } catch {
                // Sidebar remains functional.
            }
        },

        closeMobileSidebar() {
            this.mobileSidebarOpen = false;
        },

        handleResize() {
            if (
                window.matchMedia('(min-width: 1024px)').matches
            ) {
                this.mobileSidebarOpen = false;
            }
        },
    };
}