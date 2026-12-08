import {
    collectComments,
    findEndMarker,
    findSingleElement,
    FragmentPlan,
    FragmentRange,
    isFragmentMarker,
    isKeepMarker,
    isStartMarker,
    takeRangeNodes,
} from './memoized-fragments';
import { morph } from './morph';

interface UpdateContext {
    plan: FragmentPlan;
    nodesWithFragments: Set<Node>;
}

function collectNodesWithFragments(content: DocumentFragment): Set<Node> {
    const nodes = new Set<Node>();

    collectComments(content, isFragmentMarker).forEach((marker: Comment) => {
        for (let node = marker.parentNode; node && node !== content && !nodes.has(node); node = node.parentNode) {
            nodes.add(node);
        }
    });

    return nodes;
}

function isDefinedCustomElement(element: Element): boolean {
    return element.localName.includes('-') && customElements.get(element.localName) !== undefined;
}

function morphFragment(liveRange: FragmentRange, freshRange: FragmentRange): Element {
    const liveElement = findSingleElement(liveRange);
    const freshElement = findSingleElement(freshRange);

    if (!liveElement || !freshElement) {
        throw new Error(
            `the fragment <!--${liveRange.start.data}--> no longer holds exactly one element on the page or in the ` +
                `answer, so it cannot be updated in place`,
        );
    }

    morph(liveElement, freshElement, 'outerHTML');

    return liveElement;
}

function moveFragmentsInto(root: Node, plan: FragmentPlan): void {
    collectComments(root, isKeepMarker).forEach((keepMarker: Comment) => {
        keepMarker.replaceWith(...takeRangeNodes(plan.keptRanges.get(keepMarker) as FragmentRange));
    });
    collectComments(root, isStartMarker).forEach((start: Comment) => {
        const liveRange = plan.morphedRanges.get(start);
        const end = findEndMarker(start);

        if (liveRange && end) {
            findSingleElement({ start, end })?.replaceWith(morphFragment(liveRange, { start, end }));
        }
    });
}

function updateFragment(freshNodes: Node[], plan: FragmentPlan): Node[] {
    const freshRange = { start: freshNodes[0] as Comment, end: freshNodes[freshNodes.length - 1] as Comment };
    const liveRange = plan.morphedRanges.get(freshRange.start);

    if (!liveRange) {
        freshNodes.forEach((node: Node) => moveFragmentsInto(node, plan));

        return freshNodes;
    }

    morphFragment(liveRange, freshRange);
    liveRange.start.data = freshRange.start.data;
    liveRange.end.data = freshRange.end.data;

    return takeRangeNodes(liveRange);
}

function findCounterpart(live: Node, freshElement: Element, plan: FragmentPlan): Element | null {
    for (const marker of collectComments(freshElement, isFragmentMarker)) {
        let node: Node | null = (plan.keptRanges.get(marker) ?? plan.morphedRanges.get(marker))?.start ?? null;

        while (node && node.parentNode !== live) {
            node = node.parentNode;
        }

        if (node instanceof Element) {
            return node;
        }
    }

    return null;
}

function hasSameAttributes(liveElement: Element, freshElement: Element): boolean {
    return (
        liveElement.attributes.length === freshElement.attributes.length &&
        Array.from(freshElement.attributes).every(
            (attribute: Attr) => liveElement.getAttribute(attribute.name) === attribute.value,
        )
    );
}

function synchronizeAttributes(liveElement: Element, freshElement: Element): void {
    Array.from(liveElement.attributes).forEach((attribute: Attr) => {
        if (!freshElement.hasAttribute(attribute.name)) {
            liveElement.removeAttribute(attribute.name);
        }
    });
    Array.from(freshElement.attributes).forEach((attribute: Attr) => {
        if (liveElement.getAttribute(attribute.name) !== attribute.value) {
            liveElement.setAttribute(attribute.name, attribute.value);
        }
    });
}

function reuseOrTake(liveNode: Node | null, freshNode: Node): Node {
    if (!liveNode || isFragmentMarker(liveNode) || liveNode.nodeType !== freshNode.nodeType) {
        return freshNode;
    }

    if (liveNode instanceof CharacterData) {
        if (liveNode.data !== (freshNode as CharacterData).data) {
            liveNode.data = (freshNode as CharacterData).data;
        }

        return liveNode;
    }

    if ((liveNode as Element).tagName === (freshNode as Element).tagName) {
        (liveNode as Element).replaceWith(freshNode);
    }

    return freshNode;
}

function updateChildren(live: Node, fresh: Node, context: UpdateContext): void {
    const placedNodes = new Set<Node>();
    let lastPlacedNode: Node | null = null;
    const findNextLiveNode = (): Node | null => (lastPlacedNode ? lastPlacedNode.nextSibling : live.firstChild);

    const place = (nodes: Node[]): void => {
        const nextLiveNode = findNextLiveNode();
        const isAhead =
            nodes[0] === nextLiveNode ||
            (nodes[0].parentNode === live &&
                nextLiveNode !== null &&
                Boolean(nextLiveNode.compareDocumentPosition(nodes[0]) & Node.DOCUMENT_POSITION_FOLLOWING));

        if (!isAhead) {
            nodes.forEach((node: Node) => live.insertBefore(node, nextLiveNode));
        }

        nodes.forEach((node: Node) => placedNodes.add(node));
        lastPlacedNode = nodes[nodes.length - 1];
    };

    const freshNodes: Node[] = Array.from(fresh.childNodes);

    for (let index = 0; index < freshNodes.length; index++) {
        const freshNode = freshNodes[index];

        if (isKeepMarker(freshNode)) {
            place(takeRangeNodes(context.plan.keptRanges.get(freshNode) as FragmentRange));
            continue;
        }

        const endIndex = isStartMarker(freshNode) ? freshNodes.indexOf(findEndMarker(freshNode) as Node, index) : -1;

        if (endIndex > index) {
            place(updateFragment(freshNodes.slice(index, endIndex + 1), context.plan));
            index = endIndex;
            continue;
        }

        if (context.nodesWithFragments.has(freshNode)) {
            place([updateElementWithFragments(live, freshNode as Element, placedNodes, context)]);
            continue;
        }

        place([reuseOrTake(findNextLiveNode(), freshNode)]);
    }

    Array.from(live.childNodes)
        .filter((node: Node) => !placedNodes.has(node))
        .forEach((node: Node) => live.removeChild(node));
}

function updateElementWithFragments(
    live: Node,
    freshElement: Element,
    placedNodes: Set<Node>,
    context: UpdateContext,
): Element {
    const counterpart = findCounterpart(live, freshElement, context.plan);

    if (
        !counterpart ||
        placedNodes.has(counterpart) ||
        counterpart.tagName !== freshElement.tagName ||
        (isDefinedCustomElement(counterpart) && !hasSameAttributes(counterpart, freshElement))
    ) {
        moveFragmentsInto(freshElement, context.plan);

        return freshElement;
    }

    synchronizeAttributes(counterpart, freshElement);
    updateChildren(counterpart, freshElement, context);

    return counterpart;
}

export function updateChildrenInPlace(holder: Element, content: DocumentFragment, plan: FragmentPlan): void {
    updateChildren(holder, content, { plan, nodesWithFragments: collectNodesWithFragments(content) });
}
