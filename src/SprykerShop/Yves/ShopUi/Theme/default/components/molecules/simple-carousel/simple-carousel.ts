import Component from '../../../models/component';

export default class SimpleCarousel extends Component {
    triggerPrev: HTMLElement;

    triggerNext: HTMLElement;

    slider: HTMLElement;

    slidesCount: number;

    slideWidth: number;

    dots: HTMLElement[];

    viewsCount: number;

    viewCurrentIndex = 0;

    readonly dotSelector: string;

    readonly dotCurrentModifier: string;
    protected fullSliderWidth = 100;
    protected resizeObserver: ResizeObserver;
    protected boundDots = new WeakSet<HTMLElement>();

    constructor() {
        super();

        this.dotSelector = `${this.jsName}__dot`;
        this.dotCurrentModifier = `${this.name}__dot--current`;
    }

    protected init(): void {
        this.slidesCount = this.getElementsByClassName(`${this.jsName}__slide`).length;

        if (this.slidesCount <= 1) {
            return;
        }

        this.triggerPrev = <HTMLElement>this.getElementsByClassName(`${this.jsName}__prev`)[0];
        this.triggerNext = <HTMLElement>this.getElementsByClassName(`${this.jsName}__next`)[0];
        this.slider = <HTMLElement>this.getElementsByClassName(`${this.jsName}__slider`)[0];
        this.measureViews();

        this.mapEvents();
    }

    getViewsCount(): number {
        return Math.ceil((this.slidesCount - this.getShownSlidesCount()) / this.slidesToScroll) + 1;
    }

    protected mapEvents(): void {
        this.triggerPrev.addEventListener('click', (event: Event) => this.onPrevClick(event));
        this.triggerNext.addEventListener('click', (event: Event) => this.onNextClick(event));

        if (this.isNewCarouselRenderingEnabled) {
            this.resizeObserver = new ResizeObserver(() => this.onResize());
            this.resizeObserver.observe(this);
        }
    }

    protected onPrevClick(event: Event): void {
        event.preventDefault();
        this.measureViews();
        this.loadPrevViewIndex();
        this.slide();
        this.updateCurrentDot();
    }

    protected onNextClick(event: Event): void {
        event.preventDefault();
        this.measureViews();
        this.loadNextViewIndex();
        this.slide();
        this.updateCurrentDot();
    }

    protected onDotClick(event: Event): void {
        event.preventDefault();
        this.measureViews();
        this.loadViewIndexFromDot(<HTMLElement>event.target);
        this.slide();
        this.updateCurrentDot();
    }

    protected onResize(): void {
        this.measureViews();
        this.slide();
        this.updateCurrentDot();
    }

    disconnectedCallback(): void {
        this.resizeObserver?.disconnect();
    }

    connectedCallback(): void {
        this.resizeObserver?.observe(this);
    }

    protected measureViews(): void {
        this.slidesCount = this.getElementsByClassName(`${this.jsName}__slide`).length;
        this.bindDots();
        this.slideWidth = this.fullSliderWidth / this.getShownSlidesCount();
        this.viewsCount = this.getViewsCount();
        this.viewCurrentIndex = Math.max(0, Math.min(this.viewCurrentIndex, this.viewsCount - 1));
    }

    protected bindDots(): void {
        this.dots = <HTMLElement[]>Array.from(this.getElementsByClassName(this.dotSelector));
        this.dots
            .filter((dot: HTMLElement) => !this.boundDots.has(dot))
            .forEach((dot: HTMLElement) => {
                dot.addEventListener('click', (event: Event) => this.onDotClick(event));
                this.boundDots.add(dot);
            });
    }

    protected getShownSlidesCount(): number {
        const measuredSlidesCount = this.isNewCarouselRenderingEnabled ? this.measureShownSlidesCount() : 0;

        return measuredSlidesCount > 0 ? measuredSlidesCount : this.slidesToShow;
    }

    loadPrevViewIndex(): void {
        this.viewCurrentIndex = this.viewCurrentIndex - 1;

        if (this.viewCurrentIndex < 0) {
            this.viewCurrentIndex = this.viewsCount - 1;
        }
    }

    loadNextViewIndex(): void {
        this.viewCurrentIndex = this.viewCurrentIndex + 1;

        if (this.viewCurrentIndex >= this.viewsCount) {
            this.viewCurrentIndex = 0;
        }
    }

    loadViewIndexFromDot(dot: HTMLElement): void {
        this.viewCurrentIndex = this.dots.indexOf(dot);

        if (this.viewCurrentIndex === -1) {
            this.viewCurrentIndex = 0;
        }
    }

    slide(): void {
        let slidesToSlide = this.slidesToScroll * this.viewCurrentIndex;

        if (this.slidesToScroll + slidesToSlide > this.slidesCount) {
            slidesToSlide = slidesToSlide - (this.slidesCount - slidesToSlide);
        }

        const offset = -(slidesToSlide * this.slideWidth);
        this.slider.style.transform = `translateX(${offset}%)`;
    }

    updateCurrentDot(): void {
        if (this.dots.length === 0) {
            return;
        }

        const currentDot = this.dots[Math.min(this.viewCurrentIndex, this.dots.length - 1)];

        this.dots.forEach((dot: HTMLElement) => dot.classList.toggle(this.dotCurrentModifier, dot === currentDot));
    }

    get slidesToShow(): number {
        if (!this.isNewCarouselRenderingEnabled) {
            return parseInt(this.getAttribute('slides-to-show'));
        }

        if (window.innerWidth > this.desktopWidth) {
            return parseInt(this.getAttribute('slides-to-show'));
        }

        return parseInt(this.getAttribute('mobile-slides-to-show'));
    }

    protected measureShownSlidesCount(): number {
        const slide = <HTMLElement>this.getElementsByClassName(`${this.jsName}__slide`)[0];

        if (!this.slider || !slide || slide.offsetWidth === 0) {
            return 0;
        }

        return Math.max(1, Math.round(this.slider.offsetWidth / slide.offsetWidth));
    }

    get slidesToScroll(): number {
        return parseInt(this.getAttribute('slides-to-scroll') || '0');
    }

    get desktopWidth(): number {
        return parseInt(this.getAttribute('desktop-width'));
    }

    get isNewCarouselRenderingEnabled(): boolean {
        return this.hasAttribute('is-new-carousel-rendering-enabled');
    }
}
