/** @type {import('tailwindcss').Config} */
module.exports = {
  content: ['./public/**/*.php', './frontend/**/*.{jsx,mjs}'],
  corePlugins: { preflight: false },
  theme: {
    extend: {
      colors: {
        wedding: {
          green: '#e1edda', sage: '#a8c992', soft: '#f4f8f1',
          forest: '#294330', ink: '#171b17', line: '#c9d8c2'
        }
      },
      screens: { tablet: '700px', desktop: '900px' },
      fontFamily: { wedding: ['Georgia', 'serif'] },
      boxShadow: { wedding: '0 10px 30px #20332412', portrait: '0 16px 42px #243f2920' }
    }
  },
  plugins: []
};