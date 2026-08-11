/* =============================================================================
   Fathia Events — Tailwind Play CDN theme.
   Loaded immediately after the Tailwind CDN script on every screen: the app
   shell (includes/layout/header.php) and the standalone auth pages, which sit
   outside it (auth/login.php, auth/password.php). One file, so the brand
   palette cannot drift between them.

   Swap the CDN + this file for a compiled Tailwind build in production.
   ========================================================================== */
tailwind.config = {
    theme: {
        extend: {
            colors: {
                // Fathia Events brand palette (sourced from fathiaevents.com)
                brand: {
                    50:  '#F9F3FC',
                    100: '#F1E4F5',
                    200: '#E0C8EA',
                    300: '#C79ED8',
                    400: '#A9519C',  // orchid accent
                    500: '#7E2A86',
                    600: '#5A347D',
                    700: '#51105E',  // primary
                    800: '#392258',  // dark
                    900: '#262329',  // ink
                },
                cream: '#FBF6F5',
                muted: '#A6A7A7',
            },
            fontFamily: {
                sans: ['Poppins', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
            boxShadow: {
                card: '0 1px 2px rgba(38,35,41,.06), 0 8px 24px rgba(81,16,94,.06)',
            },
        },
    },
};
