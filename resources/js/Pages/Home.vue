<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { ApiError, job, sample as loadSample, upload } from '../api';
import ProgressPanel from '../Components/ProgressPanel.vue';
import ResultPanel from '../Components/ResultPanel.vue';
import StartPanel from '../Components/StartPanel.vue';
import { statusColour, statusLabel } from '../layout';
import type { DocumentTypeValue, Result, Sample, TypeOption } from '../types';

const props = defineProps<{
    samples: Sample[];
    types: TypeOption[];
    uploadsAvailable: boolean;
    maxUploadMb: number;
    models: { first: string; second: string };
}>();

type View = 'start' | 'processing' | 'result';

const view = ref<View>('start');
const stage = ref<string | null>(null);
const result = ref<Result | null>(null);
const image = ref<string | null>(null);
const error = ref<string | null>(null);
const uploadsAvailable = ref(props.uploadsAvailable);
const busy = ref(false);
let polling: ReturnType<typeof setTimeout> | undefined;
let objectUrl: string | null = null;

function restart(): void {
    clearTimeout(polling);
    view.value = 'start';
    result.value = null;
    stage.value = null;
    error.value = null;
}

function show(r: Result, img: string | null): void {
    result.value = r;
    image.value = img;
    view.value = 'result';
}

function fail(e: unknown): void {
    view.value = 'start';
    if (e instanceof ApiError) {
        error.value = e.message;
        if (e.code === 'budget_exhausted') {
            uploadsAvailable.value = false;
        }
    } else {
        error.value = 'Something went wrong. Please try again.';
    }
}

async function openSample(s: Sample): Promise<void> {
    error.value = null;
    busy.value = true;
    try {
        const state = await loadSample(s.slug);
        if (state.result) {
            show(state.result, s.image);
        }
    } catch (e) {
        fail(e);
    } finally {
        busy.value = false;
    }
}

async function submit(file: File, type: DocumentTypeValue): Promise<void> {
    error.value = null;
    busy.value = true;
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
    }
    objectUrl = URL.createObjectURL(file);
    try {
        const id = await upload(file, type);
        view.value = 'processing';
        stage.value = null;
        poll(id, Date.now());
    } catch (e) {
        fail(e);
    } finally {
        busy.value = false;
    }
}

function poll(id: string, startedAt: number): void {
    polling = setTimeout(async () => {
        try {
            const state = await job(id);
            stage.value = state.stage;
            if ((state.status === 'done' || state.status === 'failed') && state.result) {
                show(state.result, objectUrl);
            } else if (state.status === 'failed') {
                fail(new ApiError(state.error ?? 'failed', 'The document could not be processed. Please try again.', 500));
            } else if (Date.now() - startedAt > 240_000) {
                fail(new ApiError('timeout', 'This is taking too long. Please try again later.', 504));
            } else {
                poll(id, startedAt);
            }
        } catch (e) {
            fail(e);
        }
    }, 1000);
}

onBeforeUnmount(() => clearTimeout(polling));
</script>

<template>
    <Head title="Receipts and timesheets to checked data" />
    <main class="mx-auto max-w-6xl px-4 py-8 sm:py-12">
        <header class="mb-8">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                <button type="button" class="hover:text-teal-700" @click="restart">Snap2Data</button>
            </h1>
            <p class="mt-2 max-w-2xl text-stone-700">
                Photograph a receipt or a handwritten timesheet. Claude reads it, and every field is checked against arithmetic,
                formats and a second, independent reading, so you know which fields to look at instead of checking them all.
            </p>
            <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-stone-600">
                <span v-for="(label, status) in statusLabel" :key="status" class="flex items-center gap-1.5">
                    <span class="size-2.5 rounded-full" :class="statusColour[status]" />{{ label.toLowerCase() }}
                </span>
            </p>
        </header>

        <div v-if="error" class="mb-6 rounded-lg border border-red-300 bg-red-50 p-4 text-sm" role="alert">{{ error }}</div>

        <StartPanel
            v-if="view === 'start'"
            :samples="samples"
            :types="types"
            :uploads-available="uploadsAvailable"
            :max-upload-mb="maxUploadMb"
            :busy="busy"
            @sample="openSample"
            @upload="submit"
        />
        <ProgressPanel v-else-if="view === 'processing'" :stage="stage" :models="models" />
        <ResultPanel v-else-if="result" :key="JSON.stringify(result.meta) + (image ?? '')" :result="result" :image="image" @restart="restart" />

        <footer class="mt-16 border-t border-stone-200 pt-4 text-xs text-stone-500">
            Open source demo ·
            <a href="https://github.com/iany00/Snap2Data" class="underline">source and eval results on GitHub</a>
        </footer>
    </main>
</template>
