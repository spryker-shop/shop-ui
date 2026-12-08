<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

class WantedMarkupReducer implements WantedMarkupReducerInterface
{
    /**
     * @param array<string> $rowHashes
     * @param array<string> $resolvedIncludeKeys
     */
    public function reduce(string $content, array $rowHashes, array $resolvedIncludeKeys): ?string
    {
        $wantedMarkup = '';

        foreach ($rowHashes as $rowHash) {
            $wantedMarkup .= $this->collectRanges(
                $content,
                sprintf(MemoizedIncludeMarker::START, $rowHash),
                sprintf(MemoizedIncludeMarker::END, $rowHash),
            );
        }

        foreach ($resolvedIncludeKeys as $resolvedIncludeKey) {
            $wantedMarkup .= $this->collectRanges(
                $content,
                sprintf(MemoizedIncludeMarker::RESOLVED_START, $resolvedIncludeKey),
                sprintf(MemoizedIncludeMarker::RESOLVED_END, $resolvedIncludeKey),
            );
        }

        return $wantedMarkup === '' ? null : $wantedMarkup;
    }

    protected function collectRanges(string $content, string $startMarker, string $endMarker): string
    {
        $ranges = '';
        $offset = 0;

        while (($start = strpos($content, $startMarker, $offset)) !== false) {
            $end = strpos($content, $endMarker, $start + strlen($startMarker));

            if ($end === false) {
                return $ranges;
            }

            $offset = $end + strlen($endMarker);
            $ranges .= substr($content, $start, $offset - $start);
        }

        return $ranges;
    }
}
