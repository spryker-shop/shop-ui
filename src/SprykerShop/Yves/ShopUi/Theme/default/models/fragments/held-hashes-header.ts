import { log } from '../../app/logger';
import { collectNestedRanges, HELD_HASHES_HEADER, isInsideRange, NestedRange } from './memoized-fragments';

const HASH_LIST_HEADER_MAXIMUM_LENGTH = 8000;
const HELD_HASHES_SEPARATOR = ',';
const FRAGMENT_MARKER_OPENING = '<!--memo';
const holdersWithoutFragments = new WeakSet<Node>();
let isTruncatedHeaderReported = false;

export function noteHolderMarkup(holder: Node, markup: string): void {
    if (markup.includes(FRAGMENT_MARKER_OPENING)) {
        holdersWithoutFragments.delete(holder);
    }
}

export function buildHeldHashesHeader(root: Node, origin: Node | null = null): string | null {
    if (holdersWithoutFragments.has(root)) {
        return null;
    }

    const nestedRanges = collectNestedRanges(root);

    if (nestedRanges.length === 0) {
        holdersWithoutFragments.add(root);

        return null;
    }

    const excludedHashes = new Set(
        origin === null
            ? []
            : nestedRanges
                  .filter((nestedRange: NestedRange) => isInsideRange(origin, nestedRange))
                  .map((nestedRange: NestedRange) => nestedRange.hash),
    );
    const outerRangesFirst = [...nestedRanges].sort(
        (first: NestedRange, second: NestedRange) => first.depth - second.depth,
    );
    const listedHashes = new Set<string>();
    let headerLength = 0;

    for (const { hash } of outerRangesFirst) {
        if (excludedHashes.has(hash) || listedHashes.has(hash)) {
            continue;
        }

        const nextHeaderLength =
            headerLength + (listedHashes.size > 0 ? HELD_HASHES_SEPARATOR.length : 0) + hash.length;

        if (nextHeaderLength > HASH_LIST_HEADER_MAXIMUM_LENGTH) {
            reportTruncatedHeader(
                listedHashes.size,
                new Set(nestedRanges.map((nestedRange: NestedRange) => nestedRange.hash)).size,
            );

            break;
        }

        listedHashes.add(hash);
        headerLength = nextHeaderLength;
    }

    return listedHashes.size > 0 ? Array.from(listedHashes).join(HELD_HASHES_SEPARATOR) : null;
}

function reportTruncatedHeader(listedHashesCount: number, heldHashesCount: number): void {
    if (isTruncatedHeaderReported) {
        return;
    }

    isTruncatedHeaderReported = true;
    log(
        `Memoized fragments: the ${HELD_HASHES_HEADER} header lists ${listedHashesCount} of ${heldHashesCount} ` +
            `fragments, as many as ${HASH_LIST_HEADER_MAXIMUM_LENGTH} bytes hold. The outer fragments go first, ` +
            `so the server renders again only the nested ones that did not fit.`,
    );
}
