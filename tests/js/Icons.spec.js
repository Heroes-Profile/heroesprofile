import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';

// The site loads a trimmed Font Awesome (resources/css/fontawesome) with only the icons it uses. An icon added to a
// page without regenerating it shows as a blank square, so every fa-* icon used must be in the trimmed CSS.
const scanned = ['resources/js', 'resources/views', 'app', 'config'];
const faCss = 'node_modules/@fortawesome/fontawesome-free/css';

function files(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
        const full = path.join(dir, entry.name);
        return entry.isDirectory() ? files(full) : /\.(vue|js|php)$/.test(entry.name) ? [full] : [];
    });
}

// Every icon name in a Font Awesome stylesheet, aliases included (.fa-times,.fa-xmark{--fa:"\f00d"})
function iconNames(css) {
    const names = new Set();
    for (const [, selectors] of css.matchAll(/((?:\.fa-[a-z0-9-]+,)*\.fa-[a-z0-9-]+)\{--fa:/g)) {
        for (const [, name] of selectors.matchAll(/\.fa-([a-z0-9-]+)/g)) {
            names.add(name);
        }
    }
    return names;
}

describe('Font Awesome', () => {
    it('has every icon the site uses in the trimmed set', () => {
        const allIcons = new Set([
            ...iconNames(fs.readFileSync(`${faCss}/fontawesome.min.css`, 'utf8')),
            ...iconNames(fs.readFileSync(`${faCss}/brands.min.css`, 'utf8')),
        ]);
        const trimmed = iconNames(fs.readFileSync('resources/css/fontawesome/fontawesome.css', 'utf8'));

        const missing = new Set();
        for (const file of scanned.flatMap(files)) {
            for (const [, name] of fs.readFileSync(file, 'utf8').matchAll(/\bfa-([a-z0-9-]+)/g)) {
                if (allIcons.has(name) && !trimmed.has(name)) {
                    missing.add(`fa-${name} (${file})`);
                }
            }
        }

        // Fix: python resources/css/fontawesome/generate.py
        expect([...missing]).toEqual([]);
    });
});
