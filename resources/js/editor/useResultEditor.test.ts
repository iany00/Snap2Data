import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { layouts } from '../layout';
import type { FieldMap, Result } from '../types';
import { useResultEditor } from './useResultEditor';

const validate = vi.fn<(type: string, doc: unknown) => Promise<FieldMap>>();
vi.mock('../api', () => ({ validate: (type: string, doc: unknown) => validate(type, doc) }));

function result(): Result {
    return {
        type: 'receipt',
        failed: false,
        document: {
            merchant: 'Corner Grocer',
            total: '24.46',
            lines: [
                { description: 'Apples', line_total: '1.46' },
                { description: 'Coffee', line_total: '25.00' },
                { description: 'Discount', line_total: '-2.00' },
            ],
            unreadable_fields: ['lines.2.description'],
        },
        fields: { 'lines.2.line_total': { status: 'invalid', reasons: ['from the validator'] } },
        disagreements: { 'lines.1.line_total': 'Haiku 5.5: 35.00, Sonnet 5.5: 25.00', 'lines.2.line_total': 'Haiku 5.5: 2.00, Sonnet 5.5: -2.00' },
        meta: { model: 'Sonnet 5.5', escalated: true, escalation_reasons: [], input_tokens: 0, output_tokens: 0, cost_usd: '0', latency_ms: 0, readings: [] },
    };
}

const editor = () => useResultEditor(result(), ref(layouts.receipt), 300);

beforeEach(() => {
    vi.useFakeTimers();
    validate.mockReset();
    validate.mockResolvedValue({});
});
afterEach(() => vi.useRealTimers());

describe('useResultEditor', () => {
    it('shows a disagreement on top of the validator until the field is edited', () => {
        const e = editor();
        expect(e.check('lines.1.line_total')?.status).toBe('suspect');

        e.setCell('lines', 1, 'line_total', '25.00');

        expect(e.check('lines.1.line_total')).toBeUndefined();
    });

    it('moves marks and unreadable flags up with their rows when a row is removed', () => {
        const e = editor();
        e.removeRow('lines', 0);

        expect(e.disagreements.value).toEqual({
            'lines.0.line_total': 'Haiku 5.5: 35.00, Sonnet 5.5: 25.00',
            'lines.1.line_total': 'Haiku 5.5: 2.00, Sonnet 5.5: -2.00',
        });
        expect(e.doc.unreadable_fields).toEqual(['lines.1.description']);
        expect(e.check('lines.1.line_total')?.status).toBe('invalid');
        expect(e.rows('lines').map((r) => r.description)).toEqual(['Coffee', 'Discount']);
    });

    it('re-checks once per pause in typing, and ignores a slower answer to an older edit', async () => {
        const e = editor();
        let answerFirst: (fields: FieldMap) => void = () => {};
        validate.mockImplementationOnce(() => new Promise((resolve) => (answerFirst = resolve)));
        validate.mockResolvedValueOnce({ total: { status: 'suspect', reasons: ['newer'] } });

        e.setScalar('total', '24.4');
        e.setScalar('total', '24.46');
        await vi.advanceTimersByTimeAsync(300);
        expect(validate).toHaveBeenCalledTimes(1);

        e.setScalar('merchant', 'Corner');
        await vi.advanceTimersByTimeAsync(300);
        answerFirst({ total: { status: 'invalid', reasons: ['older'] } });
        await vi.runAllTimersAsync();

        expect(validate).toHaveBeenCalledTimes(2);
        expect(e.check('total')?.reasons).toEqual(['newer']);
    });
});
