import { describe, expect, it } from 'vitest';
import { shiftKeys, shiftList, shiftPath } from './paths';

describe('shiftPath', () => {
    it('moves rows below the removed one up', () => {
        expect(shiftPath('lines.4.unit_price', 'lines', 2)).toBe('lines.3.unit_price');
    });

    it('drops paths in the removed row', () => {
        expect(shiftPath('lines.2.unit_price', 'lines', 2)).toBeNull();
    });

    it('leaves rows above, other collections, top-level fields and the collection itself alone', () => {
        expect(shiftPath('lines.1.unit_price', 'lines', 2)).toBe('lines.1.unit_price');
        expect(shiftPath('vat_rates.4.rate', 'lines', 2)).toBe('vat_rates.4.rate');
        expect(shiftPath('total', 'lines', 2)).toBe('total');
        expect(shiftPath('lines', 'lines', 2)).toBe('lines');
    });
});

describe('shiftKeys and shiftList', () => {
    it('re-index a map and a list the same way', () => {
        expect(shiftKeys({ 'lines.0.kind': 'a', 'lines.1.kind': 'b', 'lines.2.kind': 'c', total: 'd' }, 'lines', 1)).toEqual({
            'lines.0.kind': 'a',
            'lines.1.kind': 'c',
            total: 'd',
        });
        expect(shiftList(['lines.1.description', 'lines.3.description', 'merchant'], 'lines', 1)).toEqual([
            'lines.2.description',
            'merchant',
        ]);
    });
});
