import { error } from 'ShopUi/app/logger';
import { EVENT_UPDATE_CART_QUANTITY } from 'ShopUi/components/molecules/cart-counter/cart-counter';
import { EVENT_UPDATE_DYNAMIC_MESSAGES } from 'ShopUi/components/organisms/dynamic-notification-area/dynamic-notification-area';
import Component from 'ShopUi/models/component';

export default class AjaxAddToCart extends Component {
    protected button: HTMLButtonElement;

    protected init(): void {
        this.button = <HTMLButtonElement>this.getElementsByClassName(`${this.jsName}__button`)[0];
        this.mapEvents();
    }

    protected mapEvents(): void {
        this.mapButtonClickEvent();
    }

    protected mapButtonClickEvent(): void {
        this.button.addEventListener('click', (event: Event) => this.onClick(event));
    }

    protected onClick(event: Event): void {
        event.preventDefault();

        this.sendRequest();
    }

    protected async sendRequest(): Promise<void> {
        const formData = new FormData();

        formData.append('_token', this.button.dataset.csrfToken);
        formData.append('quantity', this.button.dataset.quantity);
        formData.append('separate_product', this.button.dataset.separateProduct);

        try {
            const response = await fetch(this.button.dataset.url, { method: 'POST', body: formData });
            const parsedResponse = await response.json();

            if (!parsedResponse.messages) {
                return;
            }
            const dynamicNotificationCustomEvent = new CustomEvent(EVENT_UPDATE_DYNAMIC_MESSAGES, {
                detail: parsedResponse.messages,
            });
            document.dispatchEvent(dynamicNotificationCustomEvent);

            const cartCounterCustomEvent = new CustomEvent(EVENT_UPDATE_CART_QUANTITY, {
                detail: parsedResponse.quantityFormatted,
            });
            document.dispatchEvent(cartCounterCustomEvent);

            if (parsedResponse.fragments) {
                const { applyOutOfBandFragments } = await import(
                    /* webpackMode: "lazy" */
                    /* webpackChunkName: "ajax-renderer" */
                    'ShopUi/models/fragments'
                );

                applyOutOfBandFragments(parsedResponse.fragments);
            }

            if (this.eventRevealer) {
                document.dispatchEvent(new CustomEvent(this.eventRevealer));
            }
        } catch (event) {
            error(event);
        }
    }

    get eventRevealer(): string | null {
        return this.getAttribute('event-revealer');
    }
}
