import { computed, reactive, ref, type Ref } from 'vue';
import { validate } from '../api';
import { type Column, type Layout, worst } from '../layout';
import type { ExtractedDocument, FieldCheck, FieldMap, FieldStatus, Result, Row } from '../types';
import { shiftKeys, shiftList } from './paths';

export interface Note {
    path: string;
    check: FieldCheck;
}

/**
 * The editable copy of a result and its indicators.
 *
 * - Every edit is re-checked by the server (POST /validate, the same PHP rules),
 *   debounced; a slower answer to an older edit never overwrites a newer one.
 * - Where the two models disagreed, the field stays marked until the user
 *   touches it. Removing a row moves the marks of the rows below with them.
 */
export function useResultEditor(result: Result, layout: Ref<Layout>, debounceMs = 300) {
    // A JSON round trip, not structuredClone: the result may be a reactive proxy.
    const doc = reactive<ExtractedDocument>(JSON.parse(JSON.stringify(result.document)) as ExtractedDocument);
    for (const group of layout.value.collections) {
        if (!Array.isArray(doc[group.key])) {
            doc[group.key] = [];
        }
    }
    const fields = ref<FieldMap>(result.fields);
    const disagreements = ref<Record<string, string>>({ ...result.disagreements });
    const validating = ref(false);

    function check(path: string): FieldCheck | undefined {
        const validated = fields.value[path];
        const disagreement = disagreements.value[path];
        if (disagreement === undefined) {
            return validated;
        }
        return worst(validated ?? { status: 'ok', reasons: [] }, { status: 'suspect', reasons: [disagreement] });
    }

    function scalar(key: string): string | null {
        const value = doc[key];
        return typeof value === 'string' ? value : null;
    }

    function rows(key: string): Row[] {
        const value = doc[key];
        return Array.isArray(value) ? (value as Row[]) : [];
    }

    let timer: ReturnType<typeof setTimeout> | undefined;
    let latest = 0;
    function recheck(): void {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const sequence = ++latest;
            validating.value = true;
            try {
                const checked = await validate(result.type, doc);
                if (sequence === latest) {
                    fields.value = checked;
                }
            } catch {
                // keep the last indicators; the next edit retries
            } finally {
                if (sequence === latest) {
                    validating.value = false;
                }
            }
        }, debounceMs);
    }

    function touched(path: string): void {
        const { [path]: _dropped, ...rest } = disagreements.value;
        disagreements.value = rest;
        doc.unreadable_fields = (doc.unreadable_fields ?? []).filter((p) => p !== path);
        recheck();
    }

    function setScalar(key: string, value: string | boolean | null): void {
        doc[key] = value;
        touched(key);
    }

    function setCell(collection: string, index: number, column: string, value: string | null): void {
        const row = rows(collection)[index];
        if (row) {
            row[column] = value;
            touched(`${collection}.${index}.${column}`);
        }
    }

    function addRow(collection: string, columns: Column[]): void {
        rows(collection).push(Object.fromEntries(columns.map((c) => [c.key, null])));
        touched(collection);
    }

    function removeRow(collection: string, index: number): void {
        rows(collection).splice(index, 1);
        disagreements.value = shiftKeys(disagreements.value, collection, index);
        doc.unreadable_fields = shiftList(doc.unreadable_fields ?? [], collection, index);
        // Until the re-check answers, the old indicators would point at the wrong rows.
        fields.value = shiftKeys(fields.value, collection, index);
        touched(collection);
    }

    const counts = computed(() => {
        const result: Record<FieldStatus, number> = { ok: 0, suspect: 0, invalid: 0, unreadable: 0 };
        new Set([...Object.keys(fields.value), ...Object.keys(disagreements.value)]).forEach((path) => {
            result[check(path)?.status ?? 'ok']++;
        });
        return result;
    });

    /**
     * Row cells and collections that are not ok, with why, in layout order.
     * (Top-level fields show their reasons under the input itself.)
     */
    const notes = computed<Note[]>(() => {
        const paths = Object.keys({ ...fields.value, ...disagreements.value });
        return layout.value.collections.map((c) => c.key).flatMap((key) =>
            paths
                .filter((p) => p === key || p.startsWith(`${key}.`))
                .map((p) => ({ path: p, check: check(p) }))
                .filter((n): n is Note => !!n.check && n.check.status !== 'ok' && n.check.reasons.length > 0),
        );
    });

    return { doc, fields, disagreements, validating, check, scalar, rows, setScalar, setCell, addRow, removeRow, counts, notes };
}
