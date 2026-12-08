import { debug, error } from '../../../app/logger';
import Component from '../../../models/component';

interface DynamicParams {
    [key: string]: {
        selector: string;
        attribute: string;
    };
}

export const EVENT_FETCHING = 'fetching';
export const EVENT_FETCHED = 'fetched';
const VIEWPORT_HEIGHT_HEADER = 'X-Viewport-Height';

type Resolve = (value: any) => void;

type Reject = (reason?: any) => void;

/**
 * @event fetching An event which is triggered when an ajax request is sent to the server.
 * @event fetched An event which is triggered when an ajax request is closed.
 */
export default class AjaxProvider extends Component {
    protected isFetchingRequest = false;

    /**
     * Defines the key/value pairs which are send with the request as query parameters.
     *
     * @remarks
     * Use it to add/remove query parameters from the request.
     */
    readonly queryParams: Map<string, string> = new Map<string, string>();

    /**
     * Defines the key/value pairs which are send with the request as headers.
     *
     * @remarks
     * Use it to add/remove headers from the request.
     */
    readonly headers: Map<string, string> = new Map<string, string>();

    readonly xhr: XMLHttpRequest;
    protected xhrStatusSuccessOk = 200;
    protected xhrStatusUnauthorized = 401;
    protected removeListeners: () => void;
    protected eventHostListener: (() => void) | null = null;

    constructor() {
        super();
        // eslint-disable-next-line @typescript-eslint/no-empty-function
        this.removeListeners = () => {};
        this.xhr = new XMLHttpRequest();
        this.headers.set('X-Requested-With', 'XMLHttpRequest');
    }

    protected init(): void {
        if (this.fetchOnLoad) {
            this.fetch();
        }

        if (this.eventHost) {
            this.eventHostListener = () => {
                this.fetch().catch((reason: unknown) =>
                    error(`Ajax provider: the request to ${this.url} on "${this.eventHost}" failed (${reason}).`),
                );
            };
            document.addEventListener(this.eventHost, this.eventHostListener);
        }
    }

    connectedCallback(): void {
        if (this.eventHost && this.eventHostListener) {
            document.addEventListener(this.eventHost, this.eventHostListener);
        }
    }

    disconnectedCallback() {
        if (this.eventHost && this.eventHostListener) {
            document.removeEventListener(this.eventHost, this.eventHostListener);
        }
    }

    /**
     * Sends an ajax request to the server.
     * @template T The argument type returned by a successful promise.
     * @param data Optional data sent to the server in the request body.
     * @returns A generic typed promise connected to the ajax request.
     */

    async fetch<T = string>(data?: any): Promise<T> {
        if (this.elementVisibilityChecker && !this.isVisibilityCheckerShown()) {
            return;
        }

        debug(this.method, this.url, 'fetching...');
        this.isFetchingRequest = true;

        if (this.hasAttribute('send-viewport-height')) {
            this.headers.set(VIEWPORT_HEIGHT_HEADER, String(Math.round(window.innerHeight)));
        }

        this.dispatchCustomEvent(EVENT_FETCHING);

        return new Promise<T>((resolve, reject) => {
            if (this.dynamicParams) {
                Object.entries(this.dynamicParams).forEach(([key, params]) => {
                    this.queryParams.delete(key);
                    const selector = document.querySelector(params.selector);
                    const value = selector?.getAttribute(params.attribute) ?? selector?.[params.attribute];

                    if (value) {
                        this.queryParams.set(key, value);
                    }
                });
            }

            this.xhr.open(this.method, this.url);
            this.headers.forEach((value: string, key: string) => this.xhr.setRequestHeader(key, value));
            this.xhr.responseType = this.responseType;

            this.fetchEventsHandler(resolve, reject);
            this.xhr.send(data);
        });
    }

    protected isVisibilityCheckerShown(): boolean {
        const visibilityChecker = document.querySelector<HTMLElement>(`.${this.elementVisibilityChecker}`);

        if (!visibilityChecker) {
            debug(this.url, `has no ".${this.elementVisibilityChecker}" element on the page, so it counts as hidden`);

            return false;
        }

        return visibilityChecker.offsetParent !== null;
    }

    protected fetchEventsHandler(resolve: Resolve, reject: Reject): void {
        this.removeListeners();
        const requestLoadHandler = () => this.onRequestLoad(resolve, reject);
        const requestErrorHandler = () => this.onRequestError(reject);
        const requestAbortHandler = () => this.onRequestAbort(reject);

        this.xhr.addEventListener('load', requestLoadHandler);
        this.xhr.addEventListener('error', requestErrorHandler);
        this.xhr.addEventListener('abort', requestAbortHandler);

        this.removeListeners = () => {
            this.xhr.removeEventListener('load', requestLoadHandler);
            this.xhr.removeEventListener('error', requestErrorHandler);
            this.xhr.removeEventListener('abort', requestAbortHandler);
        };
    }

    protected onRequestLoad(resolve: Resolve, reject: Reject): void {
        this.isFetchingRequest = false;
        this.dispatchCustomEvent(EVENT_FETCHED);
        if (this.xhr.status === this.xhrStatusUnauthorized) {
            try {
                const data = JSON.parse(this.xhr.responseText);
                if (data.redirect) {
                    window.location.href = data.redirect;
                }
            } catch {
                // non-JSON 401 — fall through to generic error handler
            }

            return;
        }

        if (this.xhr.status !== this.xhrStatusSuccessOk) {
            reject(new Error(`${this.method} ${this.xhr.status} ${this.url} server error`));

            return;
        }

        debug(this.method, this.xhr.status, this.url);
        resolve(this.xhr.response);

        if (this.eventRevealer) {
            this.dispatchCustomEvent(this.eventRevealer, null, { bubbles: true });
        }
    }

    protected onRequestError(reject: Reject): void {
        this.isFetchingRequest = false;
        this.dispatchCustomEvent(EVENT_FETCHED);
        reject(new Error(`${this.method} ${this.url} request error`));
    }

    protected onRequestAbort(reject: Reject): void {
        this.isFetchingRequest = false;
        this.dispatchCustomEvent(EVENT_FETCHED);
        reject(new Error(`${this.method} ${this.url} request aborted`));
    }

    get url(): string {
        const url = this.getAttribute('url');

        if (this.queryParams.size === 0) {
            return url;
        }

        const queryStringParams = [];

        this.queryParams.forEach((value: string, key: string) => {
            const encodeValue = encodeURIComponent(value);
            queryStringParams.push(`${key}=${encodeValue}`);
        });

        const querySign = url.includes('?') ? '&' : '?';

        return `${url}${querySign}${queryStringParams.join('&')}`;
    }

    get method(): string {
        return this.getAttribute('method').toUpperCase();
    }

    get responseType(): XMLHttpRequestResponseType {
        return <XMLHttpRequestResponseType>this.getAttribute('response-type');
    }

    get fetchOnLoad(): boolean {
        return this.hasAttribute('fetch-on-load');
    }

    get isFetching(): boolean {
        return this.isFetchingRequest;
    }

    get eventRevealer(): string | null {
        return this.getAttribute('event-revealer');
    }

    get eventHost(): string | null {
        return this.getAttribute('event-host');
    }

    get elementVisibilityChecker(): string | null {
        return this.getAttribute('element-visibility-checker-class-name');
    }

    get dynamicParams(): DynamicParams {
        return this.getAttribute('dynamic-params') ? JSON.parse(this.getAttribute('dynamic-params')) : null;
    }
}
