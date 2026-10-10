/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.jsx',
        './resources/**/*.js',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans:    ['Inter', 'system-ui', 'sans-serif'],
                display: ['DM Sans', 'system-ui', 'sans-serif'],
            },
        },
    },
    plugins: [],
}
