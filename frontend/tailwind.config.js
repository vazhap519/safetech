/** @type {import('tailwindcss').Config} */
module.exports = {
    darkMode: "class",

    content: [
        "./src/**/*.{js,ts,jsx,tsx,mdx}",
        "./app/**/*.{js,ts,jsx,tsx,mdx}",
        "./components/**/*.{js,ts,jsx,tsx,mdx}",
        "./pages/**/*.{js,ts,jsx,tsx,mdx}",
    ],

    theme: {
        extend: {
            colors: {
                background: "rgb(var(--st-background, 7 11 20) / <alpha-value>)",

                surface: "rgb(var(--st-surface, 17 19 27) / <alpha-value>)",
                "surface-dim": "rgb(var(--st-surface-dim, 17 19 27) / <alpha-value>)",
                "surface-bright": "rgb(var(--st-surface-bright, 55 57 66) / <alpha-value>)",

                "surface-container-lowest": "rgb(var(--st-surface-container-lowest, 12 14 22) / <alpha-value>)",
                "surface-container-low": "rgb(var(--st-surface-container-low, 25 27 35) / <alpha-value>)",
                "surface-container": "rgb(var(--st-surface-container, 29 31 39) / <alpha-value>)",
                "surface-container-high": "rgb(var(--st-surface-container-high, 40 42 50) / <alpha-value>)",
                "surface-container-highest": "rgb(var(--st-surface-container-highest, 50 52 61) / <alpha-value>)",

                "surface-variant": "rgb(var(--st-surface-variant, 50 52 61) / <alpha-value>)",
                "surface-tint": "rgb(var(--st-surface-tint, 180 197 255) / <alpha-value>)",

                primary: "rgb(var(--st-primary, 180 197 255) / <alpha-value>)",
                "primary-container": "rgb(var(--st-primary-container, 37 99 235) / <alpha-value>)",
                "primary-fixed": "#dbe1ff",
                "primary-fixed-dim": "rgb(var(--st-primary-fixed-dim, 180 197 255) / <alpha-value>)",

                secondary: "rgb(var(--st-secondary, 76 215 246) / <alpha-value>)",
                "secondary-container": "rgb(var(--st-secondary-container, 3 181 211) / <alpha-value>)",
                "secondary-fixed": "#acedff",
                "secondary-fixed-dim": "rgb(var(--st-secondary-fixed-dim, 76 215 246) / <alpha-value>)",

                tertiary: "rgb(var(--st-tertiary, 255 181 150) / <alpha-value>)",
                "tertiary-container": "#bc4800",
                "tertiary-fixed": "#ffdbcd",
                "tertiary-fixed-dim": "#ffb596",

                error: "rgb(var(--st-error, 255 180 171) / <alpha-value>)",
                "error-container": "#93000a",

                success: "#22c55e",
                warning: "#f59e0b",
                info: "#3b82f6",

                outline: "rgb(var(--st-outline, 141 144 160) / <alpha-value>)",
                "outline-variant": "rgb(var(--st-outline-variant, 67 70 85) / <alpha-value>)",

                "on-background": "rgb(var(--st-on-background, 225 226 237) / <alpha-value>)",
                "on-surface": "rgb(var(--st-on-surface, 225 226 237) / <alpha-value>)",
                "on-surface-variant": "rgb(var(--st-on-surface-variant, 195 198 215) / <alpha-value>)",

                "on-primary": "rgb(var(--st-on-primary, 0 42 120) / <alpha-value>)",
                "on-primary-container": "rgb(var(--st-on-primary-container, 238 239 255) / <alpha-value>)",
                "on-primary-fixed": "#00174b",
                "on-primary-fixed-variant": "#003ea8",

                "on-secondary": "rgb(var(--st-on-secondary, 0 54 64) / <alpha-value>)",
                "on-secondary-container": "#00424e",
                "on-secondary-fixed": "#001f26",
                "on-secondary-fixed-variant": "#004e5c",

                "on-tertiary": "#581e00",
                "on-tertiary-container": "#ffede6",
                "on-tertiary-fixed": "#360f00",
                "on-tertiary-fixed-variant": "#7d2d00",

                "on-error": "#690005",
                "on-error-container": "#ffdad6",

                "inverse-surface": "#e1e2ed",
                "inverse-on-surface": "#2e3039",
                "inverse-primary": "#0053db",
            },

            borderRadius: {
                DEFAULT: "0.25rem",
                lg: "0.5rem",
                xl: "0.75rem",
                "2xl": "1rem",
                full: "9999px",
            },

            spacing: {
                "unit-xs": "4px",
                "unit-sm": "8px",
                "unit-md": "16px",
                "unit-lg": "clamp(24px, 4vw, 32px)",
                "unit-xl": "clamp(48px, 7vw, 64px)",

                gutter: "clamp(16px, 2.5vw, 24px)",

                "margin-mobile": "20px",
                "margin-desktop": "clamp(20px, 4vw, 56px)",

                "container-max": "1440px",
            },

            maxWidth: {
                container: "1440px",
            },

            fontFamily: {
                display: ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                body: ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],

                "mono-sm": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                "headline-md": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                "headline-xl": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                "headline-lg": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                "display-lg": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],

                "label-md": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                "body-md": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
                "body-lg": ["var(--font-site)", "Segoe UI", "Arial", "sans-serif"],
            },

            fontSize: {
                "mono-sm": [
                    "12px",
                    {
                        lineHeight: "1.5",
                        fontWeight: "400",
                    },
                ],

                "label-md": [
                    "14px",
                    {
                        lineHeight: "1.4",
                        fontWeight: "600",
                    },
                ],

                "body-md": [
                    "16px",
                    {
                        lineHeight: "1.6",
                        fontWeight: "400",
                    },
                ],

                "body-lg": [
                    "18px",
                    {
                        lineHeight: "1.6",
                        fontWeight: "400",
                    },
                ],

                "headline-md": [
                    "22px",
                    {
                        lineHeight: "1.35",
                        fontWeight: "600",
                    },
                ],

                "headline-lg": [
                    "32px",
                    {
                        lineHeight: "1.3",
                        fontWeight: "600",
                    },
                ],

                "headline-xl": [
                    "42px",
                    {
                        lineHeight: "1.2",
                        fontWeight: "600",
                    },
                ],

                "display-lg-mobile": [
                    "34px",
                    {
                        lineHeight: "1.2",
                        fontWeight: "700",
                    },
                ],

                "display-lg": [
                    "60px",
                    {
                        lineHeight: "1.1",
                        fontWeight: "700",
                    },
                ],
            },

            boxShadow: {
                glow: "0 0 20px rgba(37,99,235,.25)",
                "glow-lg": "0 0 40px rgba(37,99,235,.25)",
                card: "0 20px 50px rgba(0,0,0,.45)",
            },

            backdropBlur: {
                xs: "2px",
            },

            keyframes: {
                rotate: {
                    from: {
                        transform: "rotate(0deg)",
                    },
                    to: {
                        transform: "rotate(360deg)",
                    },
                },

                pulse: {
                    "0%": {
                        opacity: ".4",
                        transform: "scale(1)",
                    },
                    "50%": {
                        opacity: "1",
                        transform: "scale(1.2)",
                    },
                    "100%": {
                        opacity: ".4",
                        transform: "scale(1)",
                    },
                },

                floatGlow: {
                    "0%": {
                        transform: "translate(0,0)",
                    },
                    "25%": {
                        transform: "translate(20px,-15px)",
                    },
                    "50%": {
                        transform: "translate(0,-30px)",
                    },
                    "75%": {
                        transform: "translate(-20px,-15px)",
                    },
                    "100%": {
                        transform: "translate(0,0)",
                    },
                },

                topologyFlow: {
                    from: {
                        strokeDashoffset: "100",
                    },
                    to: {
                        strokeDashoffset: "0",
                    },
                },
            },

            animation: {
                rotateSlow: "rotate 20s linear infinite",
                pulseGlow: "pulse 2s infinite",
                float: "floatGlow 8s ease-in-out infinite",
                topologyFlow: "topologyFlow 12s linear infinite",
            },
        },
    },

    plugins: [],
};
