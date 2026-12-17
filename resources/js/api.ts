import type { DocumentTypeValue, ExtractedDocument, FieldMap, JobState } from './types';

export class ApiError extends Error {
    constructor(
        public readonly code: string,
        message: string,
        public readonly status: number,
    ) {
        super(message);
    }
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match?.[1] ? decodeURIComponent(match[1]) : '';
}

async function request(url: string, init: RequestInit = {}): Promise<Response> {
    const response = await fetch(url, {
        ...init,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
            ...(init.headers ?? {}),
        },
    });

    if (!response.ok) {
        let code = 'error';
        let message = 'Something went wrong. Please try again.';
        try {
            const body = (await response.json()) as { error?: string; message?: string };
            code = body.error ?? code;
            message = body.message ?? message;
        } catch {
            // not JSON
        }
        throw new ApiError(code, message, response.status);
    }

    return response;
}

function json(body: unknown): RequestInit {
    return { method: 'POST', body: JSON.stringify(body), headers: { 'Content-Type': 'application/json' } };
}

export async function upload(file: File, type: DocumentTypeValue): Promise<string> {
    const form = new FormData();
    form.append('image', file);
    form.append('type', type);
    const response = await request('/documents', { method: 'POST', body: form });
    return ((await response.json()) as { id: string }).id;
}

export async function job(id: string): Promise<JobState> {
    return (await (await request(`/documents/${id}`)).json()) as JobState;
}

export async function sample(slug: string): Promise<JobState> {
    return (await (await request(`/sample-results/${slug}`)).json()) as JobState;
}

export async function validate(type: DocumentTypeValue, doc: ExtractedDocument): Promise<FieldMap> {
    const response = await request('/validate', json({ type, document: doc }));
    return ((await response.json()) as { fields: FieldMap }).fields;
}

export async function exportCsv(type: DocumentTypeValue, doc: ExtractedDocument, disagreements: Record<string, string>): Promise<Blob> {
    return (await request('/export/csv', json({ type, document: doc, disagreements }))).blob();
}

export function download(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}
