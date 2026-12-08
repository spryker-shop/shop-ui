import { mount } from '../../app';
import { isLatestAnswer, startAnswer } from './answer-order';
import { observeDeferredFragments } from './deferred-fragments';
import {
    collectComments,
    DEBUG_HEADER,
    hasKeepMarkers,
    HELD_HASHES_HEADER,
    isKeepMarker,
    parseMarkup,
    planKeepingFragments,
} from './memoized-fragments';
import { buildHeldHashesHeader, noteHolderMarkup } from './held-hashes-header';
import { applyOutOfBandFragments as applyOutOfBandFragmentsOf, hasOutOfBandFragments } from './out-of-band-fragments';
import { EVENT_VALUE_MORPHED } from './events';
import { updateChildrenInPlace } from './update-in-place';

export {
    buildHeldHashesHeader,
    DEBUG_HEADER,
    EVENT_VALUE_MORPHED,
    HELD_HASHES_HEADER,
    isLatestAnswer,
    noteHolderMarkup,
    observeDeferredFragments,
    startAnswer,
};

export interface AnswerReport {
    isApplied: boolean;
    missingHashes: string[];
    keptFragments: number;
    morphedFragments: number;
    outOfBandTargets: Map<string, number>;
}

export function hasFragments(markup: string): boolean {
    return hasKeepMarkers(markup) || hasOutOfBandFragments(markup);
}

export function applyAnswer(holder: Element, markup: string): AnswerReport {
    const content = parseMarkup(markup);
    const outOfBandTargets = applyOutOfBandFragmentsOf(content, holder);
    const report: AnswerReport = {
        isApplied: true,
        missingHashes: [],
        keptFragments: 0,
        morphedFragments: 0,
        outOfBandTargets,
    };

    if (collectComments(content, isKeepMarker).length === 0) {
        holder.replaceChildren(content);
        mount();
        observeDeferredFragments(holder);

        return report;
    }

    const focusedElement = document.activeElement;
    const plan = planKeepingFragments(holder, content);

    if (plan.missingHashes.length > 0) {
        return { ...report, isApplied: false, missingHashes: plan.missingHashes };
    }

    updateChildrenInPlace(holder, content, plan);

    if (
        focusedElement instanceof HTMLElement &&
        focusedElement !== document.activeElement &&
        holder.contains(focusedElement)
    ) {
        focusedElement.focus({ preventScroll: true });
    }

    mount();
    observeDeferredFragments(holder);

    return { ...report, keptFragments: plan.keptRanges.size, morphedFragments: plan.morphedRanges.size };
}

export function applyOutOfBandFragments(markup: string): number {
    const targetCounts = applyOutOfBandFragmentsOf(parseMarkup(markup), null);
    const targets = Array.from(targetCounts.values()).reduce((sum: number, count: number) => sum + count, 0);

    if (targets > 0) {
        mount();
    }

    return targets;
}
