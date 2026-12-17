<script setup lang="ts">
import type { ResultMeta } from '../types';

defineProps<{ meta: ResultMeta }>();

const usd = (value: string): string => `$${Number(value).toFixed(4)}`;
const seconds = (ms: number): string => `${(ms / 1000).toFixed(1)} s`;
</script>

<template>
    <section class="rounded-lg border border-stone-200 bg-white p-4 text-sm shadow-sm">
        <h3 class="mb-2 font-semibold">How it was read</h3>
        <p>
            Shown: <strong>{{ meta.model ?? 'nothing' }}</strong>.
            <template v-if="meta.escalated">Escalated because: {{ meta.escalation_reasons.join('; ') }}.</template>
            <template v-else-if="meta.readings.length === 1">The first reading passed every check, so it was not escalated.</template>
        </p>
        <table class="mt-3 w-full text-left text-xs">
            <thead class="text-stone-500">
                <tr>
                    <th class="font-medium">Model</th>
                    <th class="font-medium">Result</th>
                    <th class="text-right font-medium">Tokens in / out</th>
                    <th class="text-right font-medium">Cost</th>
                    <th class="text-right font-medium">Time</th>
                </tr>
            </thead>
            <tbody class="font-mono">
                <tr v-for="(r, i) in meta.readings" :key="i">
                    <td class="font-sans">{{ r.model }}</td>
                    <td class="font-sans">{{ r.ok ? 'read' : `failed (${r.failure})` }}</td>
                    <td class="text-right">{{ r.input_tokens }} / {{ r.output_tokens }}</td>
                    <td class="text-right">{{ usd(r.cost_usd) }}</td>
                    <td class="text-right">{{ seconds(r.latency_ms) }}</td>
                </tr>
            </tbody>
            <tfoot class="font-mono">
                <tr class="border-t border-stone-200">
                    <td class="font-sans font-medium" colspan="2">Total</td>
                    <td class="text-right">{{ meta.input_tokens }} / {{ meta.output_tokens }}</td>
                    <td class="text-right">{{ usd(meta.cost_usd) }}</td>
                    <td class="text-right">{{ seconds(meta.latency_ms) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>
</template>
