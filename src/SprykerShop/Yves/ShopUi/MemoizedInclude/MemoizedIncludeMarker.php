<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

class MemoizedIncludeMarker
{
    public const string START = '<!--memo:%s-->';

    public const string END = '<!--/memo:%s-->';

    public const string KEEP = '<!--memo-keep:%s-->';

    public const string DEFERRED = '<!--memo-deferred:%s|%d|%s-->';

    public const string LAZY = '<!--memo-lazy:%s|%d|%s-->';

    public const string RESOLVED_START = '<!--memo-resolved:%s-->';

    public const string RESOLVED_END = '<!--/memo-resolved:%s-->';
}
