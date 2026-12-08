<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\GlobalState;

interface GlobalStateStorageInterface
{
    /**
     * @param array<string, mixed> $state
     */
    public function set(array $state): void;

    /**
     * @return array<string, mixed>
     */
    public function get(): array;

    public function getByName(string $name): mixed;
}
