<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Plugin\EventDispatcher;

use Spryker\Service\Container\ContainerInterface;
use Spryker\Shared\EventDispatcher\EventDispatcherInterface;
use Spryker\Shared\EventDispatcherExtension\Dependency\Plugin\EventDispatcherPluginInterface;
use Spryker\Yves\Kernel\AbstractPlugin;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Turns on the `fragment` key of includes and widgets for the main request and sets the `Vary` and `Cache-Control`
 * headers its answers need. Without this plugin every `fragment` key renders like a plain include.
 *
 * @method \SprykerShop\Yves\ShopUi\ShopUiFactory getFactory()
 * @method \SprykerShop\Yves\ShopUi\ShopUiConfig getConfig()
 */
class MemoizedIncludeEventDispatcherPlugin extends AbstractPlugin implements EventDispatcherPluginInterface
{
    /**
     * {@inheritDoc}
     *
     * @api
     */
    public function extend(EventDispatcherInterface $eventDispatcher, ContainerInterface $container): EventDispatcherInterface
    {
        $memoizedIncludeResolver = $this->getFactory()->createMemoizedIncludeResolver($container);

        $eventDispatcher->addListener(KernelEvents::REQUEST, [$memoizedIncludeResolver, 'enableForRequest']);
        $eventDispatcher->addListener(KernelEvents::RESPONSE, [$memoizedIncludeResolver, 'expandResponse']);

        return $eventDispatcher;
    }
}
