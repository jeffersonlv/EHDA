import { describe, expect, it } from 'vitest';
import { buildSkeletonRows } from '../../resources/js/forms.js';

// Documento mínimo: só o que buildSkeletonRows usa (createElement, className, setAttribute, appendChild).
function fakeDocument() {
    const make = (tag) => ({
        tag,
        className: '',
        attrs: {},
        children: [],
        setAttribute(k, v) { this.attrs[k] = v; },
        appendChild(child) { this.children.push(child); },
    });
    return { createElement: make };
}

describe('buildSkeletonRows', () => {
    it('builds hidden rows with one placeholder bar per column', () => {
        const rows = buildSkeletonRows(fakeDocument(), 3, 2);

        expect(rows).toHaveLength(2);
        rows.forEach((row) => {
            expect(row.tag).toBe('tr');
            expect(row.attrs['aria-hidden']).toBe('true');
            expect(row.children).toHaveLength(3);
            expect(row.children[0].children[0].className).toBe('skeleton-bar');
        });
    });
});
