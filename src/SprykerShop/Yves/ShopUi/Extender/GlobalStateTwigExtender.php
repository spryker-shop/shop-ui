<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Extender;

use SprykerShop\Yves\ShopUi\GlobalState\GlobalStateStorageInterface;
use Twig\Environment;
use Twig\TwigFunction;

class GlobalStateTwigExtender implements GlobalStateTwigExtenderInterface
{
    protected const string FUNCTION_NAME_SET_GLOBAL_STATE = 'setGlobalState';

    protected const string FUNCTION_NAME_GET_GLOBAL_STATE = 'getGlobalState';

    protected const string FUNCTION_NAME_GET_GLOBAL_STATE_BY_NAME = 'getGlobalStateByName';

    protected const string GLOBAL_NAME_GLOBAL_STATE = 'globalState';

    public function __construct(protected GlobalStateStorageInterface $globalStateStorage)
    {
    }

    public function extend(Environment $twig): Environment
    {
        $twig->addFunction(new TwigFunction(static::FUNCTION_NAME_SET_GLOBAL_STATE, function (array $state): void {
            $this->globalStateStorage->set($state);
        }));
        $twig->addFunction(new TwigFunction(static::FUNCTION_NAME_GET_GLOBAL_STATE, function (): array {
            return $this->globalStateStorage->get();
        }));
        $twig->addFunction(new TwigFunction(static::FUNCTION_NAME_GET_GLOBAL_STATE_BY_NAME, function (string $name): mixed {
            return $this->globalStateStorage->getByName($name);
        }));
        $twig->addGlobal(static::GLOBAL_NAME_GLOBAL_STATE, $this->globalStateStorage);

        return $twig;
    }
}
