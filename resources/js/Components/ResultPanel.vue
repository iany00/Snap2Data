<script setup lang="ts">
import { computed } from 'vue';
import { download, exportCsv } from '../api';
import { useResultEditor } from '../editor/useResultEditor';
import { layouts, statusLabel } from '../layout';
import type { Result } from '../types';
import FieldInput from './FieldInput.vue';
import ReadingsTable from './ReadingsTable.vue';
import StatusDot from './StatusDot.vue';

// Home.vue re-keys this component for every new result, so props.result never
// changes under it.
const props = defineProps<{ result: Result; image: string | null }>();
const emit = defineEmits<{ restart: [] }>();

const layout = computed(() => layouts[props.result.type]);
const { doc, disagreements, validating, check, scalar, rows, setScalar, setCell, addRow, removeRow, counts, notes } = useResultEditor(
    props.result,
    layout,
);

function readablePath(path: string): string {
    const [collection, index, column] = path.split('.');
    const group = layout.value.collections.find((c) => c.key === collection);
    if (!group || index === undefined) {
        return group?.label ?? path;
    }
    const label = group.columns.find((c) => c.key === column)?.label ?? column ?? '';
    return `${group.label} row ${Number(index) + 1}, ${label}`;
}

function exportJson(): void {
    download(new Blob([JSON.stringify(doc, null, 2)], { type: 'application/json' }), `snap2data-${props.result.type}.json`);
}

async function downloadCsv(): Promise<void> {
    download(await exportCsv(props.result.type, doc, disagreements.value), `snap2data-${props.result.type}.csv`);
}
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <div class="lg:sticky lg:top-4 lg:self-start">
            <img v-if="image" :src="image" alt="The document that was read" class="w-full rounded-lg border border-stone-200 bg-white shadow-sm" />
            <button type="button" class="mt-3 text-sm text-teal-700 underline" @click="emit('restart')">← Read another document</button>
        </div>

        <div class="space-y-6">
            <div v-if="result.failed" class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm">
                Neither model returned a usable reading (refused, timed out or cut short). You can fill in the form by hand; the
                checks still run.
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm" aria-live="polite">
                <span v-for="(n, status) in counts" :key="status" class="flex items-center gap-1.5">
                    <StatusDot :check="{ status, reasons: [] }" /> {{ n }} {{ statusLabel[status].toLowerCase() }}
                </span>
                <span v-if="validating" class="text-stone-500">checking…</span>
            </div>

            <section class="grid gap-4 rounded-lg border border-stone-200 bg-white p-4 shadow-sm sm:grid-cols-2">
                <FieldInput
                    v-for="column in layout.fields"
                    :key="column.key"
                    :column="column"
                    :model-value="scalar(column.key)"
                    :check="check(column.key)"
                    @update:model-value="setScalar(column.key, $event)"
                />
                <div v-for="column in layout.booleans" :key="column.key" class="text-sm">
                    <label class="flex items-center gap-2">
                        <StatusDot :check="check(column.key)" />
                        <input
                            type="checkbox"
                            class="accent-teal-700"
                            :checked="doc[column.key] !== false"
                            @change="setScalar(column.key, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ column.label }}
                    </label>
                    <p v-if="check(column.key)?.status !== 'ok' && check(column.key)?.reasons.length" class="mt-1 text-xs text-stone-600">
                        {{ check(column.key)?.reasons.join(' · ') }}
                    </p>
                </div>
            </section>

            <section v-for="group in layout.collections" :key="group.key" class="rounded-lg border border-stone-200 bg-white p-4 shadow-sm">
                <h3 class="mb-3 flex items-center gap-2 font-semibold">
                    <StatusDot :check="check(group.key)" /> {{ group.label }}
                </h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-stone-500">
                                <th v-for="c in group.columns" :key="c.key" class="px-1 pb-1 font-medium" :class="c.width">{{ c.label }}</th>
                                <th class="w-8"><span class="sr-only">Remove</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, i) in rows(group.key)" :key="i">
                                <td v-for="c in group.columns" :key="c.key" class="px-1 py-0.5">
                                    <FieldInput
                                        compact
                                        :column="c"
                                        :model-value="row[c.key] ?? null"
                                        :check="check(`${group.key}.${i}.${c.key}`)"
                                        @update:model-value="setCell(group.key, i, c.key, $event)"
                                    />
                                </td>
                                <td class="text-center">
                                    <button type="button" class="text-stone-400 hover:text-red-600" :aria-label="`Remove row ${i + 1}`" @click="removeRow(group.key, i)">×</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="mt-2 text-xs text-teal-700 underline" @click="addRow(group.key, group.columns)">+ Add row</button>
            </section>

            <section v-if="notes.length" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm">
                <h3 class="mb-2 font-semibold">What to double-check</h3>
                <ul class="space-y-1">
                    <li v-for="note in notes" :key="note.path" class="flex gap-2">
                        <StatusDot :check="note.check" class="mt-1.5" />
                        <span><span class="font-medium">{{ readablePath(note.path) }}:</span> {{ note.check.reasons.join(' · ') }}</span>
                    </li>
                </ul>
            </section>

            <div class="flex flex-wrap gap-2">
                <button type="button" class="rounded bg-stone-800 px-3 py-1.5 text-sm text-white hover:bg-stone-900" @click="exportJson">Export JSON</button>
                <button type="button" class="rounded bg-stone-800 px-3 py-1.5 text-sm text-white hover:bg-stone-900" @click="downloadCsv">Export CSV</button>
            </div>

            <ReadingsTable :meta="result.meta" />

            <details v-if="result.debug" class="rounded-lg border border-stone-200 bg-white p-4 text-xs">
                <summary class="cursor-pointer font-semibold">Debug</summary>
                <pre class="mt-2 overflow-x-auto whitespace-pre-wrap">{{ JSON.stringify(result.debug, null, 2) }}</pre>
            </details>
        </div>
    </div>
</template>
