<script setup lang="ts">
import { computed } from 'vue';
import type { Column } from '../layout';
import type { FieldCheck } from '../types';
import StatusDot from './StatusDot.vue';

const props = defineProps<{
    column: Column;
    modelValue: string | null;
    check?: FieldCheck;
    compact?: boolean;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const border = computed(
    () =>
        ({
            ok: 'border-stone-300 focus:border-teal-600',
            suspect: 'border-amber-400 bg-amber-50 focus:border-amber-600',
            invalid: 'border-red-400 bg-red-50 focus:border-red-600',
            unreadable: 'border-stone-400 bg-stone-100 focus:border-stone-600',
        })[props.check?.status ?? 'ok'],
);

function update(event: Event): void {
    const value = (event.target as HTMLInputElement | HTMLSelectElement).value;
    emit('update:modelValue', value === '' ? null : value);
}
</script>

<template>
    <label :class="compact ? 'flex items-center gap-1.5' : 'block'">
        <span v-if="!compact" class="mb-1 flex items-center gap-2 text-xs font-medium text-stone-600">
            <StatusDot :check="check" />
            {{ column.label }}
        </span>
        <StatusDot v-else :check="check" />
        <select
            v-if="column.kind === 'select'"
            :value="modelValue ?? ''"
            class="w-full rounded border px-2 py-1.5 text-sm outline-none"
            :class="border"
            :aria-label="column.label"
            @change="update"
        >
            <option value="">—</option>
            <option v-for="option in column.options" :key="option" :value="option">{{ option }}</option>
        </select>
        <input
            v-else
            :value="modelValue ?? ''"
            :inputmode="column.kind === 'number' ? 'decimal' : 'text'"
            :placeholder="check?.status === 'unreadable' ? 'unreadable' : ''"
            class="w-full rounded border px-2 py-1.5 text-sm outline-none"
            :class="[border, column.kind === 'number' ? 'text-right font-mono' : '']"
            :aria-label="column.label"
            @input="update"
        />
        <span v-if="!compact && check && check.status !== 'ok' && check.reasons.length" class="mt-1 block text-xs text-stone-600">
            {{ check.reasons.join(' · ') }}
        </span>
    </label>
</template>
