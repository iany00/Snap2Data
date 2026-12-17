/**
 * Field paths are "total" or "<collection>.<row>.<column>" ("lines.2.unit_price"),
 * the same as the PHP ValidationReport uses.
 */

/**
 * Where a path goes when row `removed` of `collection` is deleted: rows below
 * move up one; a path in the removed row is gone (null); any other path stays.
 */
export function shiftPath(path: string, collection: string, removed: number): string | null {
    const [group, index, ...rest] = path.split('.');
    if (group !== collection || index === undefined || rest.length === 0) {
        return path;
    }
    const i = Number(index);
    if (i === removed) {
        return null;
    }
    return i > removed ? [group, String(i - 1), ...rest].join('.') : path;
}

/** shiftPath over the keys of a path-keyed map. */
export function shiftKeys<T>(map: Record<string, T>, collection: string, removed: number): Record<string, T> {
    const shifted: Record<string, T> = {};
    for (const [path, value] of Object.entries(map)) {
        const moved = shiftPath(path, collection, removed);
        if (moved !== null) {
            shifted[moved] = value;
        }
    }
    return shifted;
}

/** shiftPath over a list of paths. */
export function shiftList(paths: string[], collection: string, removed: number): string[] {
    return paths.map((p) => shiftPath(p, collection, removed)).filter((p): p is string => p !== null);
}
