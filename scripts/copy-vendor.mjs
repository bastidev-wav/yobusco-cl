// Copia las dependencias de front (autoalojadas: sin CDN ni llamadas a terceros) a public/assets.
import { cpSync, mkdirSync, existsSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const nm = 'node_modules';
const out = 'public/assets';

function copy(from, to) {
  if (!existsSync(from)) {
    console.warn(`  (omitido, no existe) ${from}`);
    return;
  }
  mkdirSync(join(to, '..'), { recursive: true });
  cpSync(from, to, { recursive: true });
  console.log(`  ${from} -> ${to}`);
}

console.log('Copiando vendors a public/assets ...');

// Alpine.js (build estándar)
copy(join(nm, 'alpinejs/dist/cdn.min.js'), join(out, 'vendor/alpine.min.js'));

// Leaflet (mapas) + imágenes de marcadores
copy(join(nm, 'leaflet/dist/leaflet.js'), join(out, 'vendor/leaflet/leaflet.js'));
copy(join(nm, 'leaflet/dist/leaflet.css'), join(out, 'vendor/leaflet/leaflet.css'));
copy(join(nm, 'leaflet/dist/images'), join(out, 'vendor/leaflet/images'));

// Font Awesome Free: solo CSS + fuentes solid/regular/brands
copy(join(nm, '@fortawesome/fontawesome-free/css/all.min.css'), join(out, 'vendor/fontawesome/css/all.min.css'));
for (const f of ['fa-solid-900.woff2', 'fa-regular-400.woff2', 'fa-brands-400.woff2']) {
  copy(join(nm, '@fortawesome/fontawesome-free/webfonts', f), join(out, 'vendor/fontawesome/webfonts', f));
}

// Inter Variable (latin + latin-ext)
const interDir = join(nm, '@fontsource-variable/inter/files');
if (existsSync(interDir)) {
  for (const f of readdirSync(interDir)) {
    if (/^inter-(latin|latin-ext)-wght-normal\.woff2$/.test(f)) {
      copy(join(interDir, f), join(out, 'fonts', f));
    }
  }
}

console.log('Listo.');
