import { error } from '../../app/logger';
import {
    collectComments,
    collectFragmentRanges,
    getKeepMarkerHash,
    isKeepMarker,
    takeRangeNodes,
} from './memoized-fragments';
import { morph } from './morph';

const OUT_OF_BAND_ATTRIBUTE = 'data-out-of-band';
const OUT_OF_BAND_TARGET_ATTRIBUTE = 'data-out-of-band-target';

const OUT_OF_BAND_TEMPLATE_PATTERN = new RegExp(`<template\\b[^>]*\\s${OUT_OF_BAND_ATTRIBUTE}=`);

export function hasOutOfBandFragments(markup: string): boolean {
    return OUT_OF_BAND_TEMPLATE_PATTERN.test(markup);
}

function resolveKeepMarkers(fragment: DocumentFragment, heldRoot: Node | null): boolean {
    const keepMarkers = collectComments(fragment, isKeepMarker);

    if (keepMarkers.length === 0) {
        return true;
    }

    const heldRanges = heldRoot ? collectFragmentRanges(heldRoot) : new Map();

    return keepMarkers.every((keepMarker: Comment) => {
        const range = heldRanges.get(getKeepMarkerHash(keepMarker))?.[0];

        if (range) {
            keepMarker.replaceWith(...takeRangeNodes(range).map((node: Node) => node.cloneNode(true)));
        }

        return Boolean(range);
    });
}

function findTargets(name: string): Element[] {
    return Array.from(document.querySelectorAll(`[${OUT_OF_BAND_TARGET_ATTRIBUTE}]`)).filter(
        (target: Element) => target.getAttribute(OUT_OF_BAND_TARGET_ATTRIBUTE) === name,
    );
}

export function applyOutOfBandFragments(content: DocumentFragment, heldRoot: Node | null): Map<string, number> {
    const targetCounts = new Map<string, number>();

    content.querySelectorAll<HTMLTemplateElement>(`template[${OUT_OF_BAND_ATTRIBUTE}]`).forEach((template) => {
        const name = template.getAttribute(OUT_OF_BAND_ATTRIBUTE) ?? '';
        const targets = findTargets(name);

        template.remove();

        if (!resolveKeepMarkers(template.content, heldRoot)) {
            error(
                `Out-of-band fragment "${name}" keeps a fragment the page no longer shows, so its ${targets.length} ` +
                    `target(s) keep their markup. Reload the page; if it repeats, the fragment is rendered from data ` +
                    `the request's held list does not describe.`,
            );

            return;
        }

        if (targets.length === 0) {
            error(
                `Out-of-band fragment "${name}" has no element with ${OUT_OF_BAND_TARGET_ATTRIBUTE}="${name}" on this ` +
                    `page, so what it shows stays as it was until a reload. Add the attribute to the element that ` +
                    `holds it, for example in a project override of the header.`,
            );
        }

        targets.forEach((target: Element) => {
            morph(target, template.content.cloneNode(true), 'innerHTML');
        });
        targetCounts.set(name, (targetCounts.get(name) ?? 0) + targets.length);
    });

    return targetCounts;
}
