import { mount } from '../../app';
import { error } from '../../app/logger';
import {
    collectComments,
    collectFragmentRanges,
    FragmentRange,
    isLazyMarker,
    LAZY_MARKER_PATTERN,
    parseMarkup,
    takeRangeNodes,
} from './memoized-fragments';

const WANTED_HASHES_HEADER = 'X-Memo-Wanted';
const WANTED_HASHES_SEPARATOR = ',';
const WANTED_ROW_SUFFIX = ':row';
const DEFERRED_MARKER_PREFIX = 'memo-deferred:';
const DEFERRED_MARKER_PATTERN = /^memo-deferred:(?<key>(?<hash>[0-9a-f]+)\.\d+)\|(?<batchSize>\d+)\|(?<url>\S+)$/;
const RESOLVED_START_PREFIX = 'memo-resolved:';
const RESOLVED_END_PREFIX = '/memo-resolved:';
const MAXIMUM_ATTEMPTS = 3;

export interface DeferredMarker {
    marker: Comment;
    key: string;
    hash: string;
    batchSize: number;
    url: string;
    isLazy: boolean;
    holder: Element;
}

const failedAttempts = new Map<string, number>();
const abandonedKeys = new Set<string>();

export function isDeferredMarker(comment: Comment): boolean {
    return comment.data.startsWith(DEFERRED_MARKER_PREFIX) || isLazyMarker(comment);
}

function findLazyMarkerAnchor(marker: Comment): Element | null {
    for (let element = marker.previousElementSibling; element; element = element.previousElementSibling) {
        if (element.getClientRects().length > 0) {
            return element;
        }
    }

    return marker.parentElement;
}

export function readMarker(marker: Comment): DeferredMarker | null {
    const isLazy = isLazyMarker(marker);
    const groups = (isLazy ? LAZY_MARKER_PATTERN : DEFERRED_MARKER_PATTERN).exec(marker.data)?.groups;
    const holder = isLazy ? findLazyMarkerAnchor(marker) : marker.parentElement;

    if (!groups || !holder) {
        return null;
    }

    const { hash, batchSize, url } = groups;

    return { marker, key: groups.key ?? hash, hash, batchSize: Math.max(1, Number(batchSize)), url, isLazy, holder };
}

export function compareDocumentOrder(first: Node, second: Node): number {
    return first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
}

export function isAbandoned(key: string): boolean {
    return abandonedKeys.has(key);
}

export function abandonMarkers(deferredMarkers: DeferredMarker[]): void {
    deferredMarkers.forEach(({ marker, key, isLazy }) => {
        abandonedKeys.add(key);

        if (isLazy) {
            marker.remove();
        }
    });
}

function isResolvedMarker(node: Node): boolean {
    return (
        node.nodeType === Node.COMMENT_NODE &&
        ((node as Comment).data.startsWith(RESOLVED_START_PREFIX) ||
            (node as Comment).data.startsWith(RESOLVED_END_PREFIX))
    );
}

function takeRowNodes(rowRanges: Map<string, FragmentRange[]>, hash: string): Node[] | undefined {
    const range = rowRanges.get(hash)?.shift();

    if (!range) {
        return undefined;
    }

    const nodes = takeRangeNodes(range).filter((node: Node) => !isResolvedMarker(node));

    nodes.forEach((node: Node) =>
        collectComments(node, isResolvedMarker).forEach((comment: Comment) => comment.remove()),
    );

    return nodes;
}

function collectResolvedRanges(content: DocumentFragment): Map<string, Node[][]> {
    const ranges = new Map<string, Node[][]>();

    collectComments(content, (comment: Comment) => comment.data.startsWith(RESOLVED_START_PREFIX)).forEach((start) => {
        const key = start.data.slice(RESOLVED_START_PREFIX.length);
        const nodes: Node[] = [];

        for (let node = start.nextSibling; node; node = node.nextSibling) {
            if (node.nodeType === Node.COMMENT_NODE && (node as Comment).data === `${RESOLVED_END_PREFIX}${key}`) {
                ranges.set(key, [...(ranges.get(key) ?? []), nodes]);

                return;
            }

            nodes.push(node);
        }
    });

    return ranges;
}

function applyResolvedRanges(url: string, markup: string, requestedMarkers: DeferredMarker[]): void {
    const content = parseMarkup(markup);
    const ranges = collectResolvedRanges(content);
    const rowRanges = collectFragmentRanges(content);
    const missingMarkers: DeferredMarker[] = [];
    let replacedMarkers = 0;

    requestedMarkers
        .filter(({ marker, key }) => marker.isConnected && readMarker(marker)?.key === key)
        .sort((first: DeferredMarker, second: DeferredMarker) => compareDocumentOrder(first.marker, second.marker))
        .forEach((deferredMarker: DeferredMarker) => {
            const { marker, key, hash, isLazy } = deferredMarker;
            const nodes = isLazy ? takeRowNodes(rowRanges, hash) : ranges.get(key)?.shift();

            if (!nodes) {
                missingMarkers.push(deferredMarker);

                return;
            }

            marker.replaceWith(...nodes);
            replacedMarkers++;
        });

    if (missingMarkers.length > 0) {
        const missingKeys = Array.from(new Set(missingMarkers.map(({ key }) => key)));

        abandonMarkers(missingMarkers);
        error(
            ranges.size === 0 && rowRanges.size === 0
                ? `Deferred includes: the answer of ${url} holds no resolved block or row at all, so it is not a ` +
                      `render of the wanted rows (a proxy may drop ${WANTED_HASHES_HEADER}, or the cart was emptied). ` +
                      `${missingKeys.length} block(s) or row(s) stay missing until the next cart action renders them.`
                : `Deferred includes: the answer of ${url} has no resolved block or row ${missingKeys.join(', ')}, ` +
                      `most likely because the row changed after the marker was printed. It stays missing and is not ` +
                      `requested again; the next cart action that renders the row brings it complete.`,
        );
    }

    if (replacedMarkers > 0) {
        mount();
    }
}

function noteFailure(url: string, cause: string, requestedMarkers: DeferredMarker[], isCounted = true): void {
    const keys = Array.from(new Set(requestedMarkers.map(({ key }) => key)));
    const exhaustedKeys = keys.filter((key: string) => {
        const attempts = (failedAttempts.get(key) ?? 0) + (isCounted ? 1 : 0);
        failedAttempts.set(key, attempts);

        return attempts >= MAXIMUM_ATTEMPTS;
    });
    const exhaustedMarkers = requestedMarkers.filter(({ key }) => exhaustedKeys.includes(key));

    error(
        `Deferred includes: the request to ${url} failed (${cause}), so ${keys.length} block(s) or row(s) stay ` +
            `missing (${keys.join(', ')}). They are retried in a moment and on the next click, scroll or mount, ` +
            `${MAXIMUM_ATTEMPTS} attempts at most.`,
    );

    if (exhaustedKeys.length > 0) {
        abandonMarkers(exhaustedMarkers);
        error(
            `Deferred includes: gave up on ${exhaustedKeys.length} block(s) or row(s) (${exhaustedKeys.join(', ')}) ` +
                `after ${MAXIMUM_ATTEMPTS} failed requests to ${url}; a block stays missing until the page is ` +
                `reloaded, a row until the next cart action renders it.`,
        );
    }
}

async function fetchResolvedMarkup(url: string, requestedMarkers: DeferredMarker[]): Promise<string | null> {
    const wantedHashes = Array.from(
        new Set(requestedMarkers.map(({ hash, isLazy }) => (isLazy ? `${hash}${WANTED_ROW_SUFFIX}` : hash))),
    );

    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                [WANTED_HASHES_HEADER]: wantedHashes.join(WANTED_HASHES_SEPARATOR),
            },
        });

        if (!response.ok) {
            noteFailure(url, `status ${response.status}`, requestedMarkers);

            return null;
        }

        if (response.redirected) {
            noteFailure(url, `redirected to ${response.url}`, requestedMarkers);

            return null;
        }

        return await response.text();
    } catch (reason) {
        const cause = navigator.onLine ? String(reason) : `${reason}, offline, not counted as an attempt`;

        noteFailure(url, cause, requestedMarkers, navigator.onLine);

        return null;
    }
}

export async function loadResolvedRanges(url: string, requestedMarkers: DeferredMarker[]): Promise<boolean> {
    const markup = await fetchResolvedMarkup(url, requestedMarkers);

    if (markup === null) {
        return false;
    }

    requestedMarkers.forEach(({ key }) => failedAttempts.delete(key));

    try {
        applyResolvedRanges(url, markup, requestedMarkers);
    } catch (reason) {
        abandonMarkers(requestedMarkers.filter(({ marker }) => marker.isConnected));
        error(
            `Deferred includes: applying the answer of ${url} failed (${reason}); the blocks not placed yet stay ` +
                `missing and are not requested again.`,
        );
    }

    return true;
}
