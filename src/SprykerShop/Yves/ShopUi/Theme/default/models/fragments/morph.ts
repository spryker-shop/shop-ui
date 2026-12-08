import { Idiomorph } from 'idiomorph';
import { EVENT_VALUE_MORPHED } from './events';

type ValueField = HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;

function isValueField(node: Node): node is ValueField {
    return node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement || node instanceof HTMLSelectElement;
}

function normalizeBackgroundImage(value: string): string {
    const probe = document.createElement('div');

    probe.style.backgroundImage = value;

    return probe.style.backgroundImage;
}

function isRevealedLazyImage(node: Node): node is HTMLImageElement {
    return (
        node instanceof HTMLImageElement &&
        node.dataset.src !== undefined &&
        node.getAttribute('src') === node.dataset.src
    );
}

function isRevealedLazyBackground(node: Node): node is HTMLElement {
    return (
        node instanceof HTMLElement &&
        node.dataset.backgroundImage !== undefined &&
        node.style.backgroundImage !== '' &&
        node.style.backgroundImage === normalizeBackgroundImage(node.dataset.backgroundImage)
    );
}

function revealAgain(element: HTMLElement): void {
    if (
        element instanceof HTMLImageElement &&
        element.dataset.src &&
        element.getAttribute('src') !== element.dataset.src
    ) {
        element.setAttribute('src', element.dataset.src);
    }

    if (!(element instanceof HTMLImageElement) && element.dataset.backgroundImage) {
        element.style.backgroundImage = element.dataset.backgroundImage;
    }
}

export function morph(target: Element, source: Node, morphStyle: 'outerHTML' | 'innerHTML'): void {
    const valuesBeforeMorph = new Map<ValueField, string>();
    const revealedLazyElements = new Set<HTMLElement>();

    Idiomorph.morph(target, source, {
        morphStyle,
        callbacks: {
            beforeNodeMorphed: (oldNode: Node): boolean => {
                if (isValueField(oldNode)) {
                    valuesBeforeMorph.set(oldNode, oldNode.value);
                }

                if (isRevealedLazyImage(oldNode) || isRevealedLazyBackground(oldNode)) {
                    revealedLazyElements.add(oldNode);
                }

                return true;
            },
        },
    });

    revealedLazyElements.forEach((element: HTMLElement) => {
        if (element.isConnected) {
            revealAgain(element);
        }
    });

    valuesBeforeMorph.forEach((valueBeforeMorph: string, field: ValueField) => {
        if (field.isConnected && field.value !== valueBeforeMorph) {
            field.dispatchEvent(new CustomEvent(EVENT_VALUE_MORPHED));
        }
    });
}
