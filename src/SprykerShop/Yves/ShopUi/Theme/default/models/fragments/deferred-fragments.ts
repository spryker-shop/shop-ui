import { get as config } from '../../app/config';
import { error } from '../../app/logger';
import {
    abandonMarkers,
    compareDocumentOrder,
    DeferredMarker,
    isAbandoned,
    isDeferredMarker,
    loadResolvedRanges,
    readMarker,
} from './deferred-loading';
import {
    isHidden,
    isNearViewport,
    isReallyVisible,
    requestVisibilityCheck,
    startVisibilityWatch,
    watchElements,
} from './deferred-visibility';
import { collectComments } from './memoized-fragments';

const RETRY_DELAY_MILLISECONDS = 2000;
const BUSY_ATTRIBUTE = 'aria-busy';
const busyLists = new Set<Element>();
const registeredMarkers = new Set<Comment>();
const malformedMarkers = new WeakSet<Comment>();
const urlsInFlight = new Set<string>();
let isWatching = false;
let isPassScheduled = false;

function registerMarkers(root: Node): void {
    collectComments(root, isDeferredMarker)
        .filter((marker: Comment) => !malformedMarkers.has(marker))
        .forEach((marker: Comment) => registeredMarkers.add(marker));
}

function readLiveMarkers(): Map<string, DeferredMarker[]> {
    const markersByUrl = new Map<string, DeferredMarker[]>();

    Array.from(registeredMarkers)
        .sort(compareDocumentOrder)
        .forEach((marker: Comment) => {
            if (!marker.isConnected || marker.parentElement === null || !isDeferredMarker(marker)) {
                registeredMarkers.delete(marker);

                return;
            }

            const deferredMarker = readMarker(marker);

            if (deferredMarker === null) {
                registeredMarkers.delete(marker);
                malformedMarkers.add(marker);
                error(
                    `Deferred includes: the marker <!--${marker.data}--> does not read as ` +
                        `memo-deferred:HASH.ORDINAL|BATCH|URL, so its block is never loaded. The server and the page ` +
                        `script disagree on the format: deploy the frontend built from the same release as the server.`,
                );

                return;
            }

            markersByUrl.set(deferredMarker.url, [...(markersByUrl.get(deferredMarker.url) ?? []), deferredMarker]);
        });

    return markersByUrl;
}

function isMarkerVisible({ holder, isLazy }: DeferredMarker): boolean {
    return isLazy ? isNearViewport(holder) : isReallyVisible(holder);
}

function selectRequestedMarkers(markers: DeferredMarker[]): DeferredMarker[] {
    const candidates = markers.filter(({ key }) => !isAbandoned(key));
    const visibleMarkers = candidates.filter(isMarkerVisible);

    if (visibleMarkers.length === 0) {
        return [];
    }

    const lookAheadMarkers = candidates.slice(candidates.indexOf(visibleMarkers[visibleMarkers.length - 1]) + 1);
    const wantedHashes = new Set<string>();
    let batchSize = Number.POSITIVE_INFINITY;

    const isRequestable = (deferredMarker: DeferredMarker): boolean =>
        visibleMarkers.includes(deferredMarker) || (!deferredMarker.isLazy && !isHidden(deferredMarker.holder));
    const readRowBatchSize = (hash: string): number =>
        Math.min(...markers.filter((rowMarker) => rowMarker.hash === hash).map((rowMarker) => rowMarker.batchSize));

    for (const deferredMarker of [...visibleMarkers, ...lookAheadMarkers]) {
        if (wantedHashes.has(deferredMarker.hash) || !isRequestable(deferredMarker)) {
            continue;
        }

        const nextBatchSize = Math.min(batchSize, readRowBatchSize(deferredMarker.hash));

        if (wantedHashes.size >= nextBatchSize) {
            break;
        }

        wantedHashes.add(deferredMarker.hash);
        batchSize = nextBatchSize;
    }

    return candidates.filter(
        (deferredMarker) => wantedHashes.has(deferredMarker.hash) && isRequestable(deferredMarker),
    );
}

function isSameOrigin(url: string): boolean {
    try {
        return new URL(url, document.baseURI).origin === window.location.origin;
    } catch (reason) {
        error(`Deferred includes: the source URL "${url}" cannot be parsed (${reason}), so it counts as foreign.`);

        return false;
    }
}

function findList(markerParent: Element): Element {
    return markerParent.childElementCount === 0 && markerParent.parentElement !== null
        ? markerParent.parentElement
        : markerParent;
}

function markListsWithLazyMarkersBusy(markersByUrl: Map<string, DeferredMarker[]>): void {
    const lists = new Set(
        Array.from(markersByUrl.values())
            .flat()
            .filter(({ isLazy, marker }) => isLazy && marker.parentElement !== null)
            .map(({ marker }) => findList(marker.parentElement as Element)),
    );

    busyLists.forEach((list: Element) => {
        if (!lists.has(list)) {
            list.removeAttribute(BUSY_ATTRIBUTE);
            busyLists.delete(list);
        }
    });
    lists.forEach((list: Element) => {
        if (list.getAttribute(BUSY_ATTRIBUTE) !== 'true') {
            list.setAttribute(BUSY_ATTRIBUTE, 'true');
        }

        busyLists.add(list);
    });
}

function runPass(): void {
    isPassScheduled = false;

    const markersByUrl = readLiveMarkers();

    markListsWithLazyMarkersBusy(markersByUrl);

    watchElements(
        new Set(
            Array.from(markersByUrl.values())
                .flat()
                .map(({ holder }) => holder),
        ),
    );

    markersByUrl.forEach((markers: DeferredMarker[], url: string) => {
        if (urlsInFlight.has(url)) {
            return;
        }

        const requestedMarkers = selectRequestedMarkers(markers);

        if (requestedMarkers.length === 0) {
            return;
        }

        if (!isSameOrigin(url)) {
            abandonMarkers(requestedMarkers);
            error(
                `Deferred includes: ${requestedMarkers.length} marker(s) name ${url}, which is not on this page's ` +
                    `origin, so it is not requested and their blocks stay missing. The server prints the root-relative ` +
                    `address of the answer: a script on the page changed the marker.`,
            );

            return;
        }

        urlsInFlight.add(url);
        void loadResolvedRanges(url, requestedMarkers).then((isLoaded: boolean) => {
            if (isLoaded) {
                urlsInFlight.delete(url);
                requestVisibilityCheck();

                return;
            }

            if (!navigator.onLine) {
                urlsInFlight.delete(url);

                return;
            }

            setTimeout(() => {
                urlsInFlight.delete(url);
                requestVisibilityCheck();
            }, RETRY_DELAY_MILLISECONDS);
        });
    });
}

function schedulePass(): void {
    if (isPassScheduled || registeredMarkers.size === 0) {
        return;
    }

    isPassScheduled = true;
    requestAnimationFrame(runPass);
}

function startWatching(): void {
    isWatching = true;
    startVisibilityWatch(schedulePass);
    window.addEventListener('online', requestVisibilityCheck);
    document.addEventListener(config().events.mount, () => {
        registerMarkers(document);
        requestVisibilityCheck();
    });
}

export function observeDeferredFragments(root: ParentNode): void {
    registerMarkers(root);

    if (registeredMarkers.size === 0) {
        return;
    }

    if (!isWatching) {
        startWatching();
    }

    requestVisibilityCheck();
}
