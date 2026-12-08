<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

interface DeferredIncludeResponseExpanderInterface
{
    public function expandResponse(Request $request, Response $response): void;

    /**
     * @return array<string>
     */
    public function describeRecord(Request $request): array;
}
