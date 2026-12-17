export type DocumentTypeValue = 'receipt' | 'timesheet';

export type FieldStatus = 'ok' | 'suspect' | 'unreadable' | 'invalid';

export interface FieldCheck {
    status: FieldStatus;
    reasons: string[];
}

export type FieldMap = Record<string, FieldCheck>;

export type Row = Record<string, string | null>;

export interface ExtractedDocument {
    [key: string]: string | boolean | null | Row[] | string[] | undefined;
    unreadable_fields?: string[];
}

export interface ReadingMeta {
    model: string;
    ok: boolean;
    failure: string | null;
    input_tokens: number;
    output_tokens: number;
    cost_usd: string;
    latency_ms: number;
}

export interface ResultMeta {
    model: string | null;
    escalated: boolean;
    escalation_reasons: string[];
    input_tokens: number;
    output_tokens: number;
    cost_usd: string;
    latency_ms: number;
    readings: ReadingMeta[];
}

export interface Result {
    type: DocumentTypeValue;
    failed: boolean;
    document: ExtractedDocument;
    fields: FieldMap;
    disagreements: Record<string, string>;
    meta: ResultMeta;
    debug?: unknown;
}

export interface JobState {
    status: 'queued' | 'running' | 'done' | 'failed';
    stage: string | null;
    result: Result | null;
    error: string | null;
}

export interface Sample {
    slug: string;
    type: DocumentTypeValue;
    title: string;
    image: string;
}

export interface TypeOption {
    value: DocumentTypeValue;
    label: string;
}
