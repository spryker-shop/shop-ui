<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

interface DeferredIncludeResolverInterface
{
    public function findKeepDecision(string $hash): ?bool;

    public function enterFragment(string $hash): void;

    public function leaveFragment(): void;

    /**
     * @param array<string, mixed> $deferOptions
     */
    public function findDeferredIncludeKey(string $deferredIncludeId, array $deferOptions = [], bool $isWidgetRegistered = true): ?string;

    public function isDeferred(string $includeKey): bool;

    public function hasWantedList(): bool;

    public function getSourceUrl(): string;

    public function getBatchSize(string $includeKey): int;
}
