// Tailwind-config voor het klantenportaal. portaal.css is hiermee
// lokaal gegenereerd (geen Play CDN meer); opnieuw genereren na
// wijzigingen aan portaal.js/index.html, vanuit de repo-root:
//   docker run --rm -v "$PWD:/app" -w /app/frontend/portaal node:22-alpine \
//     npx -y tailwindcss@3.4.17 -c tailwind.config.js \
//       -i tailwind.input.css -o portaal.css --minify
/** @type {import('tailwindcss').Config} */
module.exports = {
    content: ['./index.html', './portaal.js'],
    darkMode: 'class',
    theme: {
        extend: {
            colors: {
                brand: { 50: '#eff6ff', 100: '#dbeafe', 200: '#bfdbfe', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8', 800: '#1e40af', 900: '#1e3a8a' }
            }
        }
    }
};
