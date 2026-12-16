import Component from '../models/component';
import Candidate from './candidate';
import { Config, get as config, defaultConfig, set as setConfig } from './config';
import { LogLevel, debug, error, log, config as setLogConfig } from './logger';
import { get as getCandidates } from './registry';

let isBootstrap = true;

function onDOMContentLoaded(): void {
    debug('DOM loaded');
    mount();
}

function onComponentsMount(): void {
    log('components mounted');
}

function onApplicationBootstrap(): void {
    log('application bootstrap completed');
}

function onApplicationError(e: CustomEvent): void {
    error('application error ->', e.detail);
}

function dispatchCustomEvent(name: string, detail: any = {}): void {
    const event = new CustomEvent(name, { detail });
    document.dispatchEvent(event);
}

function reportError(err: unknown): void {
    dispatchCustomEvent(config().events.error, err);
}

function mountComponent(component: Component): void {
    try {
        component.mountCallback();
    } catch (err) {
        const message = err instanceof Error ? err.message : String(err);

        reportError(new Error(`${component.name} failed to mount\n${message}`, { cause: err }));
    } finally {
        component.markAsMounted();
    }
}

function isComponent(element: Element): boolean {
    // it needs to be changed into `instanceof` check once the following issue get solved:
    // {@link https://github.com/webcomponents/custom-elements/issues/64}
    const component: Component = <Component>element;

    return !!component.name && !!component.jsName;
}

async function mountComponents(): Promise<void> {
    const promises: Array<Promise<Element[]>> = getCandidates().map((candidate: Candidate) => candidate.define());
    const results: Array<PromiseSettledResult<Element[]>> = await Promise.allSettled(promises);

    results.forEach((result: PromiseSettledResult<Element[]>) => {
        if (result.status === 'rejected') {
            reportError(result.reason);

            return;
        }

        result.value
            .filter((element: Element) => isComponent(element))
            .filter((component: Component) => !component.isMounted)
            .forEach((component: Component) => mountComponent(component));
    });
}

export async function mount(): Promise<void> {
    try {
        await mountComponents();
        dispatchCustomEvent(config().events.mount);
        if (isBootstrap) {
            dispatchCustomEvent(config().events.bootstrap);
            isBootstrap = false;
        }
    } catch (err) {
        dispatchCustomEvent(config().events.error, err);
    }
}

/**
 * Setups the initial configuration for the application and the log system.
 *
 * @param [initialConfig=defaultConfig] The initial configuration. Default development configuration is used if none is
 * passed.
 */
export function setup(initialConfig: Config = defaultConfig): void {
    setConfig(initialConfig);
    setLogConfig(config().log.level, config().log.prefix);

    if (config().isProduction) {
        return;
    }

    log('setup: DEVELOPMENT mode,', LogLevel[config().log.level], 'log');
}

/**
 * Executes the application full bootstrap.
 * It invokes the setup() function first and, on DOMContentLoaded, the mount() function.
 * It adds listeners for all the events (mount, bootstrap and error) emitted  by mount().
 *
 * @remarks
 * This is the recommended function to invoke in order to initialise Spryker Shop frontend application.
 *
 * @param [initialConfig=defaultConfig] The initial configuration. Default development configuration is used if none is
 * passed.
 */
export function bootstrap(initialConfig: Config = defaultConfig): void {
    setup(initialConfig);

    document.addEventListener('DOMContentLoaded', () => onDOMContentLoaded(), { once: true });
    document.addEventListener(config().events.error, (e: CustomEvent) => onApplicationError(e));

    if (config().isProduction) {
        return;
    }

    document.addEventListener(config().events.mount, () => onComponentsMount());
    document.addEventListener(config().events.bootstrap, () => onApplicationBootstrap(), { once: true });
}
