/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./index.html",
    "./src/**/*.{js,ts,jsx,tsx}",
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          50: '#eef6ff',
          100: '#d9ebff',
          200: '#bcdbff',
          300: '#8ec3ff',
          400: '#599fff',
          500: '#005af5',
          600: '#004fe6',
          700: '#003fc4',
          800: '#04349e',
          900: '#0a192f',
        },
      },
      fontFamily: {
        sans: ['Inter', 'system-ui', 'sans-serif'],
      },
      fontSize: {
        '4xs': ['0.5625rem', { lineHeight: '0.75rem' }],   // 9px
        '3xs': ['0.625rem', { lineHeight: '0.875rem' }],   // 10px
        '2xs': ['0.6875rem', { lineHeight: '0.95rem' }],   // 11px
      },
      boxShadow: {
        '2xs': '0 1px 2px 0 rgb(0 0 0 / 0.03)',
        xs: '0 1px 2px 0 rgb(0 0 0 / 0.05)',
      },
    },
  },
  plugins: [],
}
