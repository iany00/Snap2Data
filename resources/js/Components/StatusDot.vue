<script setup lang="ts">
import { computed } from 'vue';
import { statusColour, statusLabel } from '../layout';
import type { FieldCheck } from '../types';

const props = defineProps<{ check?: FieldCheck }>();

const status = computed(() => props.check?.status ?? 'ok');
const title = computed(() => [statusLabel[status.value], ...(props.check?.reasons ?? [])].join(' — '));
const colour = computed(() => statusColour[status.value]);
</script>

<template>
    <span class="inline-block size-2.5 shrink-0 rounded-full" :class="colour" :title="title" role="img" :aria-label="title" />
</template>
