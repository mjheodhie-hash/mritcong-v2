// Verify every lazy Inertia page is directly addressable by the shared Blade @vite call.
import assert from 'node:assert/strict';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const build = join(root, 'public/build');
const manifest = JSON.parse(readFileSync(join(build, 'manifest.json'), 'utf8'));
const pages = join(root, 'resources/js/pages');
function walk(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
        const path = join(dir, entry.name);
        return entry.isDirectory() ? walk(path) : entry.isFile() && entry.name.endsWith('.tsx') ? [path] : [];
    });
}
const pageKeys = walk(pages).map(path => relative(root, path).split(sep).join('/'));
assert(pageKeys.includes('resources/js/pages/welcome.tsx'), 'Homepage source missing');
assert(pageKeys.includes('resources/js/pages/admin/system-customization.tsx'), 'Appearance source missing');
for (const key of ['resources/css/app.css', 'resources/js/app.tsx', ...pageKeys]) {
    const item = manifest[key];
    assert(item && typeof item.file === 'string' && item.file.length, 'Missing manifest entry: ' + key);
    const asset = resolve(build, item.file);
    assert(asset.startsWith(build + sep) && statSync(asset).isFile() && statSync(asset).size > 0, 'Missing or empty asset: ' + key);
}
console.log('PASS: compiled frontend assets for ' + pageKeys.length + ' Inertia pages, app entry and stylesheet.');
