export const HELD_HASHES_HEADER = 'X-Memo-Held';
export const DEBUG_HEADER = 'X-Memo-Debug';

const START_MARKER_PREFIX = 'memo:';
const END_MARKER_PREFIX = '/memo:';
const KEEP_MARKER_PREFIX = 'memo-keep:';
const LAZY_MARKER_PREFIX = 'memo-lazy:';
export const LAZY_MARKER_PATTERN = /^memo-lazy:(?<hash>[0-9a-f]+)\|(?<batchSize>\d+)\|(?<url>\S+)$/;

export interface FragmentRange {
    start: Comment;
    end: Comment;
}

export interface NestedRange extends FragmentRange {
    hash: string;
    parent: NestedRange | null;
    depth: number;
}

export interface FragmentPlan {
    keptRanges: Map<Comment, FragmentRange>;
    morphedRanges: Map<Comment, FragmentRange>;
    missingHashes: string[];
}

function isMarker(node: Node, prefix: string): node is Comment {
    return node.nodeType === Node.COMMENT_NODE && (node as Comment).data.startsWith(prefix);
}

export function isKeepMarker(node: Node): node is Comment {
    return isMarker(node, KEEP_MARKER_PREFIX);
}

export function getKeepMarkerHash(keepMarker: Comment): string {
    return keepMarker.data.slice(KEEP_MARKER_PREFIX.length);
}

export function isStartMarker(node: Node): node is Comment {
    return isMarker(node, START_MARKER_PREFIX);
}

export function isLazyMarker(node: Node): boolean {
    return isMarker(node, LAZY_MARKER_PREFIX);
}

export function isFragmentMarker(node: Node): node is Comment {
    return isStartMarker(node) || isKeepMarker(node) || isLazyMarker(node) || isMarker(node, END_MARKER_PREFIX);
}

export function collectComments(root: Node, isWanted: (comment: Comment) => boolean): Comment[] {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_COMMENT);
    const comments: Comment[] = [];

    while (walker.nextNode()) {
        const comment = walker.currentNode as Comment;

        if (isWanted(comment)) {
            comments.push(comment);
        }
    }

    return comments;
}

export function findEndMarker(start: Comment): Comment | null {
    const endData = `${END_MARKER_PREFIX}${start.data.slice(START_MARKER_PREFIX.length)}`;

    for (let node = start.nextSibling; node; node = node.nextSibling) {
        if (node.nodeType === Node.COMMENT_NODE && (node as Comment).data === endData) {
            return node as Comment;
        }
    }

    return null;
}

function readRangeHash(start: Comment): string | null {
    if (isLazyMarker(start)) {
        return LAZY_MARKER_PATTERN.exec(start.data)?.groups?.hash ?? null;
    }

    return start.data.slice(START_MARKER_PREFIX.length);
}

export function isInsideRange(node: Node, range: FragmentRange): boolean {
    return (
        Boolean(range.start.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING) &&
        Boolean(node.compareDocumentPosition(range.end) & Node.DOCUMENT_POSITION_FOLLOWING)
    );
}

export function collectNestedRanges(root: Node): NestedRange[] {
    const nestedRanges: NestedRange[] = [];
    const openRanges: NestedRange[] = [];

    collectComments(root, (comment: Comment) => isStartMarker(comment) || isLazyMarker(comment)).forEach(
        (start: Comment) => {
            const hash = readRangeHash(start);
            const end = isLazyMarker(start) ? start : findEndMarker(start);

            if (hash === null || end === null) {
                return;
            }

            while (openRanges.length > 0 && !isInsideRange(start, openRanges[openRanges.length - 1])) {
                openRanges.pop();
            }

            const parent = openRanges[openRanges.length - 1] ?? null;
            const nestedRange: NestedRange = { start, end, hash, parent, depth: parent ? parent.depth + 1 : 0 };

            nestedRanges.push(nestedRange);
            openRanges.push(nestedRange);
        },
    );

    return nestedRanges;
}

function groupByHash(nestedRanges: NestedRange[]): Map<string, FragmentRange[]> {
    const ranges = new Map<string, FragmentRange[]>();

    nestedRanges.forEach((nestedRange: NestedRange) => {
        ranges.set(nestedRange.hash, [...(ranges.get(nestedRange.hash) ?? []), nestedRange]);
    });

    return ranges;
}

export function collectFragmentRanges(root: Node): Map<string, FragmentRange[]> {
    return groupByHash(collectNestedRanges(root));
}

export function takeRangeNodes(range: FragmentRange): Node[] {
    const nodes: Node[] = [];

    for (let node: Node | null = range.start; node; node = node.nextSibling) {
        nodes.push(node);

        if (node === range.end) {
            break;
        }
    }

    return nodes;
}

export function findSingleElement(range: FragmentRange): Element | null {
    const elements = takeRangeNodes(range).filter((node: Node): node is Element => node instanceof Element);

    return elements.length === 1 ? elements[0] : null;
}

export function hasKeepMarkers(markup: string): boolean {
    return markup.includes(`<!--${KEEP_MARKER_PREFIX}`);
}

export function parseMarkup(markup: string): DocumentFragment {
    const parsedDocument = new DOMParser().parseFromString(`<template>${markup}</template>`, 'text/html');
    const template = parsedDocument.querySelector('template') as HTMLTemplateElement;

    return document.importNode(template.content, true);
}

function pairChangedFragments(staleRanges: FragmentRange[], freshRanges: FragmentRange[]): Map<Comment, FragmentRange> {
    const pairs = new Map<Comment, FragmentRange>();

    if (staleRanges.length !== freshRanges.length) {
        return pairs;
    }

    staleRanges.forEach((staleRange: FragmentRange, index: number) => {
        const liveElement = findSingleElement(staleRange);
        const freshElement = findSingleElement(freshRanges[index]);

        if (
            liveElement &&
            freshElement &&
            liveElement.tagName === freshElement.tagName &&
            collectComments(freshElement, isFragmentMarker).length === 0
        ) {
            pairs.set(freshRanges[index].start, staleRange);
        }
    });

    return pairs;
}

export function planKeepingFragments(root: Node, content: DocumentFragment): FragmentPlan {
    const heldRanges = collectNestedRanges(root);
    const heldRangesByHash = groupByHash(heldRanges);
    const keptRanges = new Map<Comment, FragmentRange>();
    const keptRangeSet = new Set<FragmentRange>();
    const missingHashes: string[] = [];

    collectComments(content, isKeepMarker).forEach((keepMarker: Comment) => {
        const hash = getKeepMarkerHash(keepMarker);
        const range = heldRangesByHash.get(hash)?.shift();

        if (!range) {
            missingHashes.push(hash);

            return;
        }

        keptRanges.set(keepMarker, range);
        keptRangeSet.add(range);
    });

    const morphedRanges = pairChangedFragments(
        heldRanges.filter((heldRange: NestedRange) => heldRange.parent === null && !keptRangeSet.has(heldRange)),
        collectNestedRanges(content).filter((freshRange: NestedRange) => freshRange.parent === null),
    );

    return { keptRanges, morphedRanges, missingHashes };
}
