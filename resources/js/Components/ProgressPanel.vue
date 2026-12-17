<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ stage: string | null; models: { first: string; second: string } }>();

const text = computed(() => {
    if (props.stage === 'verifying:sonnet') {
        return `Some fields did not check out. Reading it again with ${props.models.second}…`;
    }
    if (props.stage?.startsWith('reading:')) {
        return `Reading with ${props.models.first}…`;
    }
    return 'Waiting for a free worker…';
});
</script>

<template>
    <div class="flex items-center gap-3 rounded-lg border border-stone-200 bg-white p-6 shadow-sm" role="status" aria-live="polite">
        <span class="size-5 animate-spin rounded-full border-2 border-teal-700 border-t-transparent" aria-hidden="true" />
        <span class="text-sm">{{ text }}</span>
    </div>
</template>
