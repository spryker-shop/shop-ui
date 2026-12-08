<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Symfony\Component\HttpFoundation\Request;

class LazyFragmentResolver implements LazyFragmentResolverInterface
{
    protected const int LAZY_COVERED_SCREENS = 2;

    protected const int DEFAULT_EAGER_LIMIT = 20;

    protected const int ESTIMATED_FRAGMENT_HEIGHT = 200;

    protected const int MAXIMUM_EAGER_LIMIT = 60;

    public function __construct(
        protected DeferredIncludeRequestContextInterface $deferredIncludeRequestContext,
        protected MemoizedIncludeRequestReaderInterface $memoizedIncludeRequestReader
    ) {
    }

    /**
     * @param array<string, mixed> $lazyOptions
     */
    public function isLazyFragment(string $includeId, string $hash, array $lazyOptions = []): bool
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        if ($request === null || !$this->memoizedIncludeRequestReader->isEnabled()) {
            return false;
        }

        $record = $this->deferredIncludeRequestContext->getRecord($request);

        if ($record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES] !== null || $request->headers->has(MemoizedIncludeResolver::HEADER_HELD_HASHES)) {
            return false;
        }

        if ($record[DeferredIncludeRequestContext::RECORD_FRAGMENTS] !== []) {
            return $this->renderRowAtOnce($request, $record, $includeId, DeferredIncludeResolver::REASON_NESTED);
        }

        $record[DeferredIncludeRequestContext::RECORD_IS_REQUEST_DECIDING] = true;

        if (!$this->deferredIncludeRequestContext->isDeferringRequest($request)) {
            return $this->renderRowAtOnce($request, $record, $includeId, DeferredIncludeResolver::REASON_REQUEST);
        }

        if (!$this->deferredIncludeRequestContext->hasSafeSourceUrl($request)) {
            return $this->renderRowAtOnce($request, $record, $includeId, DeferredIncludeResolver::REASON_BAD_SOURCE);
        }

        $record = $this->deferredIncludeRequestContext->noteInvalidDeferOptions($record, $includeId, $lazyOptions);

        return $this->decideLazyFragment($request, $record, $includeId, $hash, $lazyOptions);
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $lazyOptions
     */
    protected function decideLazyFragment(Request $request, array $record, string $includeId, string $hash, array $lazyOptions): bool
    {
        $record[DeferredIncludeRequestContext::RECORD_LAZY_INCLUDES][$includeId] ??= [
            DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT => 0,
            DeferredIncludeRequestContext::INCLUDE_LAZY_COUNT => 0,
            DeferredIncludeRequestContext::INCLUDE_EAGER_LIMIT => $this->getLazyEagerLimit($request, $lazyOptions),
        ];
        $counts = $record[DeferredIncludeRequestContext::RECORD_LAZY_INCLUDES][$includeId];
        $isLazy = $counts[DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT] >= $counts[DeferredIncludeRequestContext::INCLUDE_EAGER_LIMIT];
        $countType = $isLazy ? DeferredIncludeRequestContext::INCLUDE_LAZY_COUNT : DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT;
        $record[DeferredIncludeRequestContext::RECORD_LAZY_INCLUDES][$includeId][$countType]++;

        if ($isLazy) {
            $record[DeferredIncludeRequestContext::RECORD_DEFERRED_KEYS][$hash] = $this->deferredIncludeRequestContext->readDeferOption(
                $lazyOptions,
                DeferredIncludeResolver::DEFER_OPTION_BATCH,
                $this->deferredIncludeRequestContext->getDefaultBatchSize(),
                1,
            );
        }

        $this->deferredIncludeRequestContext->saveRecord($request, $record);

        return $isLazy;
    }

    /**
     * @param array<string, mixed> $lazyOptions
     */
    protected function getLazyEagerLimit(Request $request, array $lazyOptions): int
    {
        $eagerLimit = $this->deferredIncludeRequestContext->readDeferOption(
            $lazyOptions,
            DeferredIncludeResolver::DEFER_OPTION_EAGER,
            static::DEFAULT_EAGER_LIMIT,
            0,
        );
        $viewportHeight = $this->deferredIncludeRequestContext->findViewportHeight($request);

        if ($viewportHeight === null) {
            return $eagerLimit;
        }

        $coveringCount = (int)ceil(static::LAZY_COVERED_SCREENS * $viewportHeight / static::ESTIMATED_FRAGMENT_HEIGHT);

        return max($eagerLimit, min($coveringCount, static::MAXIMUM_EAGER_LIMIT));
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function renderRowAtOnce(Request $request, array $record, string $includeId, string $reason): bool
    {
        $this->deferredIncludeRequestContext->noteUndeferred($request, $record, $includeId, $reason);

        return false;
    }
}
