<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\GlobalState;

use Spryker\Service\Container\ContainerInterface;
use Spryker\Shared\Log\LoggerTrait;
use SprykerShop\Yves\ShopUi\ShopUiConfig;
use Symfony\Component\HttpFoundation\Request;
use Twig\Error\RuntimeError;

class GlobalStateStorage implements GlobalStateStorageInterface
{
    use LoggerTrait;

    /**
     * @uses \Spryker\Yves\Http\Plugin\Application\HttpApplicationPlugin::SERVICE_REQUEST_STACK
     */
    protected const string SERVICE_REQUEST_STACK = 'request_stack';

    protected const string REQUEST_ATTRIBUTE_STATE = '_shop_ui_global_state';

    protected const string REQUEST_ATTRIBUTE_IS_PRINTED = '_shop_ui_global_state_printed';

    protected bool $isMissingRequestReported = false;

    public function __construct(
        protected ContainerInterface $container,
        protected GlobalStateMergerInterface $globalStateMerger,
        protected ShopUiConfig $shopUiConfig
    ) {
    }

    /**
     * @param array<string, mixed> $state
     *
     * @throws \Twig\Error\RuntimeError
     */
    public function set(array $state): void
    {
        $request = $this->findMainRequest();

        if ($request === null) {
            return;
        }

        if ($request->attributes->get(static::REQUEST_ATTRIBUTE_IS_PRINTED) === true) {
            $message = sprintf(
                'setGlobalState() was called for the keys "%s" after the layout printed the global state, so the page '
                . 'does not contain these values. Call setGlobalState() before the layout prints getGlobalState().',
                implode('", "', array_keys($state)),
            );

            if ($this->shopUiConfig->isDevelopmentMode()) {
                throw new RuntimeError($message);
            }

            $this->getLogger()->error($message);
        }

        $request->attributes->set(
            static::REQUEST_ATTRIBUTE_STATE,
            $this->globalStateMerger->merge($this->getRequestState($request), $state),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $request = $this->findMainRequest();

        if ($request === null) {
            return [];
        }

        $request->attributes->set(static::REQUEST_ATTRIBUTE_IS_PRINTED, true);

        return $this->getRequestState($request);
    }

    public function getByName(string $name): mixed
    {
        $request = $this->findMainRequest();

        if ($request === null) {
            return null;
        }

        return $this->getRequestState($request)[$name] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getRequestState(Request $request): array
    {
        return $request->attributes->get(static::REQUEST_ATTRIBUTE_STATE, []);
    }

    protected function findMainRequest(): ?Request
    {
        $request = $this->container->get(static::SERVICE_REQUEST_STACK)->getMainRequest();

        if ($request === null && !$this->isMissingRequestReported) {
            $this->isMissingRequestReported = true;
            $this->getLogger()->warning(
                'The global state Twig functions were called without a current HTTP request (for example from a console '
                . 'command), so they do nothing. Render templates that use the global state inside a request.',
            );
        }

        return $request;
    }
}
