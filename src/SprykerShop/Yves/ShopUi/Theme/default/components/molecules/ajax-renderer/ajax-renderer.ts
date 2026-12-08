import { EVENT_UPDATE_DYNAMIC_MESSAGES } from 'ShopUi/components/organisms/dynamic-notification-area/dynamic-notification-area';
import { mount } from '../../../app';
import { error, log } from '../../../app/logger';
import Component from '../../../models/component';
import {
    AnswerReport,
    applyAnswer,
    buildHeldHashesHeader,
    DEBUG_HEADER,
    hasFragments,
    HELD_HASHES_HEADER,
    isLatestAnswer,
    noteHolderMarkup,
    observeDeferredFragments,
    startAnswer,
} from '../../../models/fragments';
import { EVENT_AJAX_FORM_SUBMIT } from '../ajax-form-submitter/ajax-form-submitter';
import AjaxProvider, { EVENT_FETCHED, EVENT_FETCHING } from '../ajax-provider/ajax-provider';

export default class AjaxRenderer extends Component {
    protected parent: HTMLElement;
    protected provider: AjaxProvider;
    protected target: HTMLElement;
    protected submitOrigin: Element | null = null;
    protected answerNumber = 0;

    protected init(): void {
        this.parent = <HTMLElement>(this.parentClassName ? this.closest(`.${this.parentClassName}`) : document);
        this.provider = <AjaxProvider>this.parent.getElementsByClassName(this.providerClassName)[0];
        this.target = <HTMLElement>this.parent.getElementsByClassName(this.targetClassName)[0];

        this.mapEvents();
    }

    protected mapEvents(): void {
        this.provider.addEventListener(EVENT_FETCHING, () => this.onFetching());
        this.provider.addEventListener(EVENT_FETCHED, () => this.onFetched());
        (this.target ?? this).addEventListener(EVENT_AJAX_FORM_SUBMIT, (event: Event) => this.onFormSubmit(event));
    }

    protected onFormSubmit(event: Event): void {
        this.submitOrigin = event.target as Element;
        queueMicrotask(() => (this.submitOrigin = null));
    }

    protected onFetching(): void {
        this.answerNumber = startAnswer(this.target ?? this);

        const heldHashesHeader = buildHeldHashesHeader(this.target ?? this, this.submitOrigin);

        if (heldHashesHeader === null) {
            this.provider.headers.delete(HELD_HASHES_HEADER);

            return;
        }

        this.provider.headers.set(HELD_HASHES_HEADER, heldHashesHeader);
    }

    protected onFetched(): void {
        if (!isLatestAnswer(this.target ?? this, this.answerNumber)) {
            log(
                `Ajax renderer ${this.providerClassName}: the answer of ${this.provider.url} is skipped, a later ` +
                    `request into the same element is pending and its answer shows the newer state.`,
            );

            return;
        }

        this.render();
    }

    render(): void {
        let response = this.provider.xhr.response;

        if (!response && !this.renderIfResponseIsEmpty) {
            return;
        }

        const holder = this.target ?? this;

        if (this.provider.xhr.getResponseHeader('Content-Type') === 'application/json') {
            const parsedResponse = JSON.parse(response);

            if (parsedResponse.messages) {
                const dynamicNotificationCustomEvent = new CustomEvent(EVENT_UPDATE_DYNAMIC_MESSAGES, {
                    detail: parsedResponse.messages,
                });
                document.dispatchEvent(dynamicNotificationCustomEvent);
            }

            if (!parsedResponse.content) {
                return;
            }

            response = parsedResponse.content;
        }

        if (typeof response === 'string') {
            noteHolderMarkup(holder, response);
        }

        if (typeof response === 'string' && hasFragments(response)) {
            this.renderFragments(holder, response);

            return;
        }

        holder.innerHTML = response;
        this.logMemoDebugHeader();
        observeDeferredFragments(holder);

        if (this.mountAfterRender) {
            mount();
        }
    }

    protected renderFragments(holder: HTMLElement, response: string): void {
        let report: AnswerReport;

        try {
            report = applyAnswer(holder, response);
        } catch (reason) {
            error(
                `Ajax renderer ${this.providerClassName}: applying the answer of ${this.provider.url} failed ` +
                    `(${reason}), so the page is reloaded to show a consistent state.`,
            );
            window.location.reload();

            return;
        }

        if (!report.isApplied) {
            error(
                `Ajax renderer ${this.providerClassName}: the answer of ${this.provider.url} keeps ` +
                    `${report.missingHashes.length} fragment(s) the page no longer shows ` +
                    `(${report.missingHashes.join(', ')}), so the page is reloaded.`,
            );
            window.location.reload();

            return;
        }

        this.logMemoDebugHeader(report);
    }

    protected logMemoDebugHeader(report?: AnswerReport): void {
        const debugHeader = this.provider.xhr.getResponseHeader(DEBUG_HEADER);

        if (!debugHeader) {
            return;
        }

        const pageSummary = report ? `; page: kept ${report.keptFragments}, morphed ${report.morphedFragments}` : '';
        const outOfBandSummary = report?.outOfBandTargets.size
            ? `; out-of-band: ${Array.from(report.outOfBandTargets, ([name, count]) => `${name}=${count}`).join(', ')}`
            : '';
        log(
            `Ajax renderer ${this.providerClassName}: ${this.provider.url} memo ${debugHeader}${pageSummary}${outOfBandSummary}`,
        );
    }

    protected get providerClassName(): string {
        return this.getAttribute('provider-class-name');
    }

    protected get targetClassName(): string {
        return this.getAttribute('target-class-name');
    }

    protected get parentClassName(): string {
        return this.getAttribute('parent-class-name');
    }

    get renderIfResponseIsEmpty(): boolean {
        return this.hasAttribute('render-if-response-is-empty');
    }

    get mountAfterRender(): boolean {
        return this.hasAttribute('mount-after-render');
    }
}
