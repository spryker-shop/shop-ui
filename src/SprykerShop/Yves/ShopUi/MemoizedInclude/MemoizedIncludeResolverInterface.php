<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

interface MemoizedIncludeResolverInterface
{
    public function isEnabled(): bool;

    public function hash(string $includeId, mixed $subject, string $templateName, int $line): ?string;

    public function isKept(string $includeId, string $hash): bool;

    /**
     * @param array<string, mixed> $lazyOptions
     */
    public function isLazy(string $includeId, string $hash, array $lazyOptions): bool;

    public function noteIneligibleInclude(string $reason, string $templateName, int $line): void;

    public function enableForRequest(RequestEvent $requestEvent): void;

    public function expandResponse(ResponseEvent $responseEvent): void;
}
