// Copies fonts and icons from node_modules into public/vendor, so the app
// works fully offline with no CDN. Run with `npm run build:vendor`.
import { cpSync, mkdirSync, readdirSync } from 'node:fs';

const out = 'public/vendor';
mkdirSync(`${out}/fonts`, { recursive: true });
mkdirSync(`${out}/bootstrap-icons/fonts`, { recursive: true });

const fonts = 'node_modules/@fontsource/ibm-plex-sans-arabic/files';
for (const file of readdirSync(fonts)) {
    if (/-(400|500|600|700)-normal\.woff2$/.test(file) && /-(arabic|latin)-/.test(file) && !file.includes('latin-ext')) {
        cpSync(`${fonts}/${file}`, `${out}/fonts/${file}`);
    }
}

cpSync('node_modules/bootstrap-icons/font/bootstrap-icons.min.css', `${out}/bootstrap-icons/bootstrap-icons.min.css`);
for (const file of ['bootstrap-icons.woff2', 'bootstrap-icons.woff']) {
    cpSync(`node_modules/bootstrap-icons/font/fonts/${file}`, `${out}/bootstrap-icons/fonts/${file}`);
}

mkdirSync(`${out}/leaflet`, { recursive: true });
cpSync('node_modules/leaflet/dist/leaflet.css', `${out}/leaflet/leaflet.css`);
cpSync('node_modules/leaflet/dist/images', `${out}/leaflet/images`, { recursive: true });

console.log('Vendor assets copied to public/vendor');
