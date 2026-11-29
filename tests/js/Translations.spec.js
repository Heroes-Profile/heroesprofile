import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';
import { parse } from '@vue/compiler-sfc';

// Template text written straight into a component never reaches lang/*.json: php artisan translations:strings
// only finds text inside $t('…'). Folders listed here have had a translation pass and must stay clean; add a
// folder once its components are done.
const checkedDirs = ['resources/js/components/Analytics'];

// Text that is the same in every language: names, addresses, and skeleton placeholders hidden under grey blocks
const allowed = [
    /^(Patreon|zemill@heroesprofile\.com)$/,
];
const skippedFiles = ['AnalyticsSkeleton.vue'];

function untranslatedText(file) {
    const { descriptor } = parse(fs.readFileSync(file, 'utf8'), { filename: file });
    const found = [];
    const walk = node => {
        // A text node with words in it, outside any {{ }}
        if (node.type === 2) {
            const text = node.content.replace(/\s+/g, ' ').trim();
            if (/[A-Za-z]{2,}/.test(text) && !allowed.some(pattern => pattern.test(text))) {
                found.push(`${file}:${node.loc.start.line} "${text.slice(0, 80)}"`);
            }
        }
        (node.children || []).forEach(walk);
        (node.branches || []).forEach(walk);
    };
    if (descriptor.template) {
        walk(descriptor.template.ast);
        // Words joined onto a value in a text prop, e.g. :text="'Open ' + name": the words never reach $t
        const joined = /:(?:text|title|alt|label|subtitle|takeaway|heading|placeholder|aria-label|yLabel|y2Label|referenceLabel)="([^"]*)"/g;
        for (const match of descriptor.template.content.matchAll(joined)) {
            const outside = match[1].replace(/\$t\((?:[^()]|\([^()]*\))*\)/g, '');
            if (/'[^']*[A-Za-z]{2,}[^']*'\s*\+|\+\s*'[^']*[A-Za-z]{2,}[^']*'/.test(outside)) {
                found.push(`${file} "${match[0].slice(0, 80)}"`);
            }
        }
    }
    return found;
}

describe('Translations', () => {
    it('have no plain English in the templates of translated folders', () => {
        const files = checkedDirs.flatMap(dir => fs.readdirSync(dir)
            .filter(file => file.endsWith('.vue') && !skippedFiles.includes(file))
            .map(file => path.join(dir, file).split(path.sep).join('/')));

        const found = files.flatMap(untranslatedText);

        expect(found, 'Wrap these in $t(…) so translations:strings picks them up').toEqual([]);
    });
});
