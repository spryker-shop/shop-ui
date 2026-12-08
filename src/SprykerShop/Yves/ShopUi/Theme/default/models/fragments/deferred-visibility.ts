import { error } from '../../app/logger';

const LOOK_AHEAD_SCREENS = 1;
const PERCENT = 100;
const LOOK_AHEAD_ROOT_MARGIN = `${LOOK_AHEAD_SCREENS * PERCENT}% 0px`;
const RECHECK_EVENTS = ['click', 'focusin', 'transitionend', 'animationend'];
const VISIBLE_OVERFLOW = 'visible';
const FAST_SCROLL_SCREENS_PER_SECOND = 4;
const SCROLL_SAMPLE_GAP_MILLISECONDS = 100;
const SCROLL_QUIET_MILLISECONDS = 100;
const MILLISECONDS_PER_SECOND = 1000;

let observer: IntersectionObserver | null = null;
const observedElements = new Set<Element>();
const intersectingElements = new WeakSet<Element>();
let isMissingCheckVisibilityReported = false;
let lastScrollTop = 0;
let lastScrollTime = 0;
let isHeldByScroll = false;
let isChangeHeld = false;
let scrollQuietTimer: ReturnType<typeof setTimeout> | undefined;

function holdOrNotify(onChange: () => void): void {
    if (isHeldByScroll) {
        isChangeHeld = true;

        return;
    }

    onChange();
}

function releaseHeldChange(onChange: () => void): void {
    isHeldByScroll = false;

    if (isChangeHeld) {
        isChangeHeld = false;
        onChange();
    }
}

function trackScrollSpeed(onChange: () => void): void {
    const now = performance.now();
    const elapsed = now - lastScrollTime;
    const distance = Math.abs(window.scrollY - lastScrollTop);

    lastScrollTop = window.scrollY;
    lastScrollTime = now;
    isHeldByScroll =
        elapsed > SCROLL_SAMPLE_GAP_MILLISECONDS ||
        (distance / elapsed) * MILLISECONDS_PER_SECOND > FAST_SCROLL_SCREENS_PER_SECOND * window.innerHeight;

    if (!isHeldByScroll) {
        releaseHeldChange(onChange);
    }

    clearTimeout(scrollQuietTimer);
    scrollQuietTimer = setTimeout(() => releaseHeldChange(onChange), SCROLL_QUIET_MILLISECONDS);
}

let notify: () => void = () => undefined;

export function requestVisibilityCheck(): void {
    notify();
}

export function startVisibilityWatch(onChange: () => void): void {
    notify = (): void => holdOrNotify(onChange);

    observer = new IntersectionObserver(
        (entries: IntersectionObserverEntry[]) => {
            entries.forEach((entry: IntersectionObserverEntry) => {
                if (entry.isIntersecting) {
                    intersectingElements.add(entry.target);

                    return;
                }

                intersectingElements.delete(entry.target);
            });
            notify();
        },
        { rootMargin: LOOK_AHEAD_ROOT_MARGIN },
    );

    RECHECK_EVENTS.forEach((eventName: string) =>
        document.addEventListener(eventName, notify, { capture: true, passive: true }),
    );
    window.addEventListener('scroll', () => trackScrollSpeed(onChange), { passive: true });
}

export function watchElements(holders: Set<Element>): void {
    if (!observer) {
        return;
    }

    observedElements.forEach((element: Element) => {
        if (!holders.has(element)) {
            observer.unobserve(element);
            observedElements.delete(element);
            intersectingElements.delete(element);
        }
    });
    holders.forEach((element: Element) => {
        if (!observedElements.has(element)) {
            observer.observe(element);
            observedElements.add(element);
        }
    });
}

function isVisibleByStyle(element: Element): boolean {
    if (typeof element.checkVisibility !== 'function') {
        if (!isMissingCheckVisibilityReported) {
            isMissingCheckVisibilityReported = true;
            error(
                'Deferred includes: this browser has no Element.checkVisibility(), so a deferred block hidden by CSS ' +
                    '(a closed popup, an inactive tab) is loaded as soon as it is near the viewport.',
            );
        }

        return true;
    }

    return element.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true });
}

function hasZeroSizeClippingBox(element: Element): boolean {
    for (let current: Element | null = element; current; current = current.parentElement) {
        const style = getComputedStyle(current);

        if (style.overflowX === VISIBLE_OVERFLOW && style.overflowY === VISIBLE_OVERFLOW) {
            continue;
        }

        const box = current.getBoundingClientRect();

        if (box.width === 0 || box.height === 0) {
            return true;
        }
    }

    return false;
}

export function isHidden(element: Element): boolean {
    return !isVisibleByStyle(element) || hasZeroSizeClippingBox(element);
}

export function isReallyVisible(element: Element): boolean {
    return intersectingElements.has(element) && !isHidden(element);
}

export function isNearViewport(element: Element): boolean {
    const box = element.getBoundingClientRect();
    const lookAhead = LOOK_AHEAD_SCREENS * window.innerHeight;

    return (
        box.bottom >= -lookAhead &&
        box.top <= window.innerHeight + lookAhead &&
        box.right >= 0 &&
        box.left <= window.innerWidth &&
        !isHidden(element)
    );
}
