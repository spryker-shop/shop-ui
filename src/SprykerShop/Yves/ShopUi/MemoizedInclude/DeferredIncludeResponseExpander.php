<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class DeferredIncludeResponseExpander implements DeferredIncludeResponseExpanderInterface
{
    protected const string HEADER_REQUESTED_WITH = 'X-Requested-With';

    protected const string HEADER_CONTENT_LENGTH = 'Content-Length';

    public function __construct(
        protected DeferredIncludeRequestContextInterface $deferredIncludeRequestContext,
        protected WantedMarkupReducerInterface $wantedMarkupReducer,
        protected MemoizedIncludeRequestReaderInterface $memoizedIncludeRequestReader
    ) {
    }

    public function expandResponse(Request $request, Response $response): void
    {
        $record = $this->deferredIncludeRequestContext->findRecord($request);

        if ($record === null || !$record[DeferredIncludeRequestContext::RECORD_IS_REQUEST_DECIDING]) {
            return;
        }

        $response->setVary(static::HEADER_REQUESTED_WITH, false);

        if ($record[DeferredIncludeRequestContext::RECORD_LAZY_INCLUDES] !== []) {
            $response->setVary(DeferredIncludeResolver::HEADER_VIEWPORT_HEIGHT, false);
        }

        $this->reduceToWantedMarkup($record, $response);
    }

    /**
     * @return array<string>
     */
    public function describeRecord(Request $request): array
    {
        $record = $this->deferredIncludeRequestContext->findRecord($request);

        if ($record === null) {
            return [];
        }

        $descriptions = [sprintf('wanted=%s', $record[DeferredIncludeRequestContext::RECORD_WANTED_DESCRIPTION])];

        foreach ($record[DeferredIncludeRequestContext::RECORD_INCLUDES] as $deferredIncludeId => $counts) {
            $descriptions[] = sprintf(
                '%s eager=%d deferred=%d resolved=%d',
                $deferredIncludeId,
                $counts[DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT],
                $counts[DeferredIncludeRequestContext::INCLUDE_DEFERRED_COUNT],
                $counts[DeferredIncludeRequestContext::INCLUDE_RESOLVED_COUNT],
            );
        }

        foreach ($record[DeferredIncludeRequestContext::RECORD_LAZY_INCLUDES] as $includeId => $counts) {
            $descriptions[] = sprintf(
                '%s eager=%d lazy=%d eager-limit=%d',
                $includeId,
                $counts[DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT],
                $counts[DeferredIncludeRequestContext::INCLUDE_LAZY_COUNT],
                $counts[DeferredIncludeRequestContext::INCLUDE_EAGER_LIMIT],
            );
        }

        return array_merge($descriptions, $this->describeNotes($record));
    }

    /**
     * @param array<string, mixed> $record
     *
     * @return array<string>
     */
    protected function describeNotes(array $record): array
    {
        $descriptions = [];

        if ($record[DeferredIncludeRequestContext::RECORD_LAZY_INCLUDES] !== []) {
            $descriptions[] = sprintf('viewport=%s', $record[DeferredIncludeRequestContext::RECORD_VIEWPORT_DESCRIPTION]);
        }

        if ($record[DeferredIncludeRequestContext::RECORD_UNDEFERRED] !== []) {
            $descriptions[] = sprintf(
                'undeferred=%s',
                $this->memoizedIncludeRequestReader->describeList(array_keys($record[DeferredIncludeRequestContext::RECORD_UNDEFERRED])),
            );
        }

        if ($record[DeferredIncludeRequestContext::RECORD_INVALID_DEFER_OPTIONS] !== []) {
            $descriptions[] = sprintf(
                'invalid-defer-option=%s',
                $this->memoizedIncludeRequestReader->describeList(array_keys($record[DeferredIncludeRequestContext::RECORD_INVALID_DEFER_OPTIONS])),
            );
        }

        return $descriptions;
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function reduceToWantedMarkup(array $record, Response $response): void
    {
        $content = $response->getContent();

        if (!$record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES] || !$response->isOk() || !is_string($content)) {
            return;
        }

        $rowHashes = array_keys($record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES], DeferredIncludeRequestContext::WANTED_MODE_ROW, true);
        $wantedMarkup = $this->wantedMarkupReducer->reduce(
            $content,
            array_map('strval', $rowHashes),
            array_map('strval', array_keys($record[DeferredIncludeRequestContext::RECORD_RESOLVED_KEYS])),
        );

        if ($wantedMarkup === null) {
            return;
        }

        $response->setContent($wantedMarkup);
        $response->headers->remove(static::HEADER_CONTENT_LENGTH);
    }
}
