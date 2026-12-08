const latestAnswerByHolder = new WeakMap<Element, number>();

export function startAnswer(holder: Element): number {
    const answerNumber = (latestAnswerByHolder.get(holder) ?? 0) + 1;

    latestAnswerByHolder.set(holder, answerNumber);

    return answerNumber;
}

export function isLatestAnswer(holder: Element, answerNumber: number): boolean {
    return answerNumber >= (latestAnswerByHolder.get(holder) ?? 0);
}
