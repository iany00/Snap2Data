import type { DocumentTypeValue, FieldCheck, FieldStatus } from './types';

export interface Column {
    key: string;
    label: string;
    kind?: 'text' | 'number' | 'select';
    options?: string[];
    width?: string;
}

export interface Layout {
    fields: Column[];
    collections: { key: string; label: string; columns: Column[] }[];
    booleans: Column[];
}

export const layouts: Record<DocumentTypeValue, Layout> = {
    receipt: {
        fields: [
            { key: 'merchant', label: 'Merchant' },
            { key: 'date', label: 'Date (YYYY-MM-DD)' },
            { key: 'currency', label: 'Currency' },
            { key: 'vat_total', label: 'VAT total', kind: 'number' },
            { key: 'total', label: 'Total', kind: 'number' },
        ],
        booleans: [{ key: 'prices_include_vat', label: 'Prices include VAT' }],
        collections: [
            {
                key: 'lines',
                label: 'Lines',
                columns: [
                    { key: 'description', label: 'Description', width: 'min-w-40' },
                    { key: 'quantity', label: 'Qty', kind: 'number', width: 'w-24' },
                    { key: 'unit_price', label: 'Unit price', kind: 'number', width: 'w-24' },
                    { key: 'line_total', label: 'Total', kind: 'number', width: 'w-24' },
                    { key: 'kind', label: 'Kind', kind: 'select', options: ['product', 'discount'], width: 'w-28' },
                ],
            },
            {
                key: 'vat_rates',
                label: 'VAT by rate',
                columns: [
                    { key: 'rate', label: 'Rate %', kind: 'number', width: 'w-20' },
                    { key: 'base', label: 'Base', kind: 'number', width: 'w-24' },
                    { key: 'amount', label: 'VAT', kind: 'number', width: 'w-24' },
                ],
            },
        ],
    },
    timesheet: {
        fields: [
            { key: 'person', label: 'Person' },
            { key: 'week_start', label: 'Week starting (YYYY-MM-DD)' },
            { key: 'total_hours', label: 'Total hours', kind: 'number' },
        ],
        booleans: [],
        collections: [
            {
                key: 'lines',
                label: 'Days',
                columns: [
                    { key: 'date', label: 'Date', width: 'w-32' },
                    { key: 'start', label: 'Start', width: 'w-20' },
                    { key: 'end', label: 'End', width: 'w-20' },
                    { key: 'break_minutes', label: 'Break (min)', kind: 'number', width: 'w-20' },
                    { key: 'hours', label: 'Hours', kind: 'number', width: 'w-20' },
                    { key: 'activity', label: 'Activity', width: 'min-w-40' },
                ],
            },
        ],
    },
};

const severity: Record<FieldStatus, number> = { ok: 0, suspect: 1, unreadable: 2, invalid: 3 };

export function worst(a: FieldCheck, b: FieldCheck): FieldCheck {
    return {
        status: severity[b.status] > severity[a.status] ? b.status : a.status,
        reasons: [...a.reasons, ...b.reasons.filter((r) => !a.reasons.includes(r))],
    };
}

/** The dot colour for each status: StatusDot and the legend use it. */
export const statusColour: Record<FieldStatus, string> = {
    ok: 'bg-emerald-500',
    suspect: 'bg-amber-400',
    invalid: 'bg-red-500',
    unreadable: 'bg-stone-400',
};

export const statusLabel: Record<FieldStatus, string> = {
    ok: 'Checks out',
    suspect: 'Double-check',
    invalid: 'Invalid',
    unreadable: 'Unreadable',
};
