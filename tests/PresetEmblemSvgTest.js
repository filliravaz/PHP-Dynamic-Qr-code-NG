// Preset emblems must be self-contained: ImageMagick cannot rasterize an SVG that points at a missing file.
const fs = require('fs');
const path = require('path');
const dir = path.join(__dirname, '..', 'src', 'dist', 'img', 'presets');
const bad = fs.readdirSync(dir).filter((f) => f.endsWith('.svg'))
    .filter((f) => /href\s*=\s*["'](?!#|data:)/.test(fs.readFileSync(path.join(dir, f), 'utf8')));
if (bad.length) { console.error('External reference in: ' + bad.join(', ')); process.exit(1); }
console.log('Preset emblems are self-contained');
