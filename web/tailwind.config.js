import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

const token = (name) => `rgb(var(--c-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            // Theme-aware tokens: the values live in resources/css/app.css (light and dark).
            colors: {
                canvas: token('canvas'),
                side: token('side'),
                surface: token('surface'),
                raised: token('raised'),
                line: token('line'),
                ink: token('ink'),
                mute: token('mute'),
                faint: token('faint'),
                prompt: token('prompt'),
                'prompt-ink': token('prompt-ink'),
                clock: token('clock'),
                'clock-ink': token('clock-ink'),
                danger: token('danger'),
            },
            fontFamily: {
                sans: ['"IBM Plex Sans"', ...defaultTheme.fontFamily.sans],
                mono: ['"IBM Plex Mono"', ...defaultTheme.fontFamily.mono],
            },
            fontSize: {
                xs: ['11.5px', '16px'],
                sm: ['12.5px', '18px'],
                base: ['13px', '20px'],
                lg: ['15px', '22px'],
            },
            borderRadius: { DEFAULT: '6px', md: '6px', lg: '8px' },
        },
    },

    plugins: [forms],
};
