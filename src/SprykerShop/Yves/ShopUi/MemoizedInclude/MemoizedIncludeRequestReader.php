<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Generated\Shared\Transfer\MemoizedIncludeHashListTransfer;
use Spryker\Service\Container\ContainerInterface;
use Spryker\Shared\Log\LoggerTrait;
use Symfony\Component\HttpFoundation\Request;

class MemoizedIncludeRequestReader implements MemoizedIncludeRequestReaderInterface
{
    use LoggerTrait;

    public const int HASH_LIST_HEADER_MAXIMUM_LENGTH = 8000;

    /**
     * @uses \Spryker\Yves\Http\Plugin\Application\HttpApplicationPlugin::SERVICE_REQUEST_STACK
     */
    protected const string SERVICE_REQUEST_STACK = 'request_stack';

    protected const string REQUEST_ATTRIBUTE_IS_RESPONSE_EXPANDED = '_shop_ui_memoized_include_is_response_expanded';

    protected const string HASH_LIST_SEPARATOR_PATTERN = '/,/';

    protected const string HASH_LIST_DESCRIPTION_NONE = 'none';

    protected const string HASH_LIST_DESCRIPTION_TOO_LONG = 'too-long(%d>%d)';

    protected const int DESCRIBED_ITEMS_LIMIT = 8;

    public function __construct(protected ContainerInterface $container)
    {
    }

    public function findMainRequest(): ?Request
    {
        return $this->container->get(static::SERVICE_REQUEST_STACK)->getMainRequest();
    }

    public function markResponseExpanded(Request $request): void
    {
        $request->attributes->set(static::REQUEST_ATTRIBUTE_IS_RESPONSE_EXPANDED, true);
    }

    public function isEnabled(): bool
    {
        return $this->findMainRequest()?->attributes->getBoolean(static::REQUEST_ATTRIBUTE_IS_RESPONSE_EXPANDED) ?? false;
    }

    public function readHashList(Request $request, string $headerName, string $overLimitConsequence): MemoizedIncludeHashListTransfer
    {
        $header = (string)$request->headers->get($headerName, '');
        $hashListTransfer = (new MemoizedIncludeHashListTransfer())->setDescription(static::HASH_LIST_DESCRIPTION_NONE);

        if ($header === '') {
            return $hashListTransfer;
        }

        if (strlen($header) > static::HASH_LIST_HEADER_MAXIMUM_LENGTH) {
            $this->getLogger()->warning(sprintf(
                'The request to "%s" sent a %s header of %d bytes, over the limit of %d, so %s',
                $request->getPathInfo(),
                $headerName,
                strlen($header),
                static::HASH_LIST_HEADER_MAXIMUM_LENGTH,
                $overLimitConsequence,
            ));

            return $hashListTransfer->setDescription(sprintf(static::HASH_LIST_DESCRIPTION_TOO_LONG, strlen($header), static::HASH_LIST_HEADER_MAXIMUM_LENGTH));
        }

        $hashes = preg_split(static::HASH_LIST_SEPARATOR_PATTERN, $header, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $hashListTransfer->setHashes($hashes)->setDescription((string)count($hashes));
    }

    /**
     * @param array<int|string> $items
     */
    public function describeList(array $items): string
    {
        $description = implode(', ', array_slice($items, 0, static::DESCRIBED_ITEMS_LIMIT));

        if (count($items) <= static::DESCRIBED_ITEMS_LIMIT) {
            return $description;
        }

        return sprintf('%s, +%d', $description, count($items) - static::DESCRIBED_ITEMS_LIMIT);
    }
}
