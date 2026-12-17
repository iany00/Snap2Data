<script setup lang="ts">
import { ref } from 'vue';
import type { DocumentTypeValue, Sample, TypeOption } from '../types';

defineProps<{
    samples: Sample[];
    types: TypeOption[];
    uploadsAvailable: boolean;
    maxUploadMb: number;
    busy: boolean;
}>();

const emit = defineEmits<{
    sample: [sample: Sample];
    upload: [file: File, type: DocumentTypeValue];
}>();

const file = ref<File | null>(null);
const preview = ref<string | null>(null);
const type = ref<DocumentTypeValue>('receipt');

function choose(event: Event): void {
    const chosen = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }
    file.value = chosen;
    preview.value = chosen ? URL.createObjectURL(chosen) : null;
}

function submit(): void {
    if (file.value) {
        emit('upload', file.value, type.value);
    }
}
</script>

<template>
    <div class="grid gap-8 lg:grid-cols-2">
        <section aria-labelledby="samples-heading">
            <h2 id="samples-heading" class="text-lg font-semibold">Try it with a sample photo</h2>
            <p class="mt-1 text-sm text-stone-600">Precomputed results: instant, and free to run.</p>
            <ul v-if="samples.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <li v-for="s in samples" :key="s.slug">
                    <button
                        type="button"
                        class="group w-full overflow-hidden rounded-lg border border-stone-200 bg-white text-left shadow-sm transition hover:border-teal-600 focus-visible:outline-2 focus-visible:outline-teal-600"
                        :disabled="busy"
                        @click="emit('sample', s)"
                    >
                        <img :src="s.image" :alt="s.title" class="aspect-[3/4] w-full object-cover" loading="lazy" />
                        <span class="block px-2 py-1.5 text-xs font-medium group-hover:text-teal-700">{{ s.title }}</span>
                    </button>
                </li>
            </ul>
            <p v-else class="mt-4 rounded-lg border border-dashed border-stone-300 p-6 text-sm text-stone-500">
                No sample results yet. Run <code class="font-mono">php artisan snap2data:samples</code> to generate them.
            </p>
        </section>

        <section aria-labelledby="upload-heading">
            <h2 id="upload-heading" class="text-lg font-semibold">Or use your own photo</h2>
            <div v-if="!uploadsAvailable" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm">
                The demo has reached its spending limit for today. The sample photos still work.
            </div>
            <form v-else class="mt-4 space-y-4 rounded-lg border border-stone-200 bg-white p-4 shadow-sm" @submit.prevent="submit">
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">What is it?</legend>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="t in types"
                            :key="t.value"
                            class="flex cursor-pointer items-center gap-2 rounded border px-3 py-1.5 text-sm"
                            :class="type === t.value ? 'border-teal-600 bg-teal-50' : 'border-stone-300'"
                        >
                            <input v-model="type" type="radio" name="type" :value="t.value" class="accent-teal-700" />
                            {{ t.label }}
                        </label>
                    </div>
                </fieldset>
                <label class="block">
                    <span class="mb-2 block text-sm font-medium">Photo (JPEG, PNG or WebP, up to {{ maxUploadMb }} MB)</span>
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="block w-full text-sm file:mr-3 file:rounded file:border-0 file:bg-stone-800 file:px-3 file:py-1.5 file:text-white"
                        @change="choose"
                    />
                </label>
                <img v-if="preview" :src="preview" alt="Preview of the chosen photo" class="max-h-64 rounded border border-stone-200" />
                <button
                    type="submit"
                    class="rounded bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-50"
                    :disabled="!file || busy"
                >
                    Read it
                </button>
                <p class="text-xs leading-relaxed text-stone-600">
                    The image is sent to Anthropic (Claude API) for extraction. Its metadata (EXIF, GPS) is removed, and the
                    image and the result are deleted from this server within an hour. Do not upload documents with personal data.
                </p>
            </form>
        </section>
    </div>
</template>
