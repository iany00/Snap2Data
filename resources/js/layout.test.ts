import { describe, expect, it } from 'vitest';
import { worst } from './layout';

// Mirrors FieldStatus::worst() in PHP: the more severe status wins, reasons add up.
describe('worst', () => {
    it('keeps the more severe status and every distinct reason', () => {
        expect(worst({ status: 'suspect', reasons: ['a'] }, { status: 'invalid', reasons: ['a', 'b'] })).toEqual({
            status: 'invalid',
            reasons: ['a', 'b'],
        });
    });

    it('ranks unreadable above suspect and below invalid', () => {
        expect(worst({ status: 'unreadable', reasons: [] }, { status: 'suspect', reasons: [] }).status).toBe('unreadable');
        expect(worst({ status: 'unreadable', reasons: [] }, { status: 'invalid', reasons: [] }).status).toBe('invalid');
    });
});
