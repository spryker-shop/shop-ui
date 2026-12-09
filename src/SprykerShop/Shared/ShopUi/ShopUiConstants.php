<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Shared\ShopUi;

/**
 * Declares global environment configuration keys. Do not use it for other class constants.
 */
interface ShopUiConstants
{
    /**
     * Specification:
     * - Returns the path pattern to be used to build the path for Yves assets.
     * - When the path pattern contains the placeholder %theme% it will be replaced with the current theme name e.g. default.
     *
     * @example '/assets/%theme%/'
     *
     * @api
     *
     * @var string
     */
    public const YVES_ASSETS_URL_PATTERN = 'SHOP_UI:YVES_ASSETS_URL_PATTERN';

    /**
     * Specification:
     * - Returns the list of store names for which a dedicated asset namespace was built.
     * - Used to resolve the %namespace% placeholder in YVES_ASSETS_URL_PATTERN: a store not in this list
     *   never gets %namespace% substituted, so the asset URL always falls back to the pattern without it.
     *
     * @api
     */
    public const string YVES_ASSETS_NAMESPACES = 'SHOP_UI:YVES_ASSETS_NAMESPACES';

    /**
     * Specification:
     *  - Returns true if the store routing is enabled.
     *
     * @api
     *
     * @var string
     */
    public const IS_STORE_ROUTING_ENABLED = 'STORAGE_ROUTER:IS_STORE_ROUTING_ENABLED';

    /**
     * Specification:
     * - When enabled, components render `data-qa` test-automation attributes.
     * - Disable in production to reduce rendered HTML; keep enabled where end-to-end tests run.
     *
     * @api
     *
     * @var string
     */
    public const string IS_QA_ATTRIBUTES_ENABLED = 'SHOP_UI:IS_QA_ATTRIBUTES_ENABLED';

    /**
     * Specification:
     * - When enabled, a response that evaluated memoized includes carries the `X-Memo-Debug` header: the held and
     *   wanted lists the request sent, per include the kept and rendered fragments, the includes rendered every time
     *   because their hash subject exposes no value, the calls whose `fragment` key cannot apply, and per deferred
     *   call how it was answered.
     * - Defaults to the development mode.
     *
     * @api
     */
    public const string IS_MEMOIZED_INCLUDE_DEBUG_HEADER_ENABLED = 'SHOP_UI:IS_MEMOIZED_INCLUDE_DEBUG_HEADER_ENABLED';

    /**
     * Specification:
     * - When enabled, the `lazy-image` component renders images with the browser-native `loading="lazy"` attribute
     *   instead of a placeholder that is swapped by JavaScript.
     * - Background images are rendered as absolutely positioned images with the same attribute.
     *
     * @api
     */
    public const string IS_NATIVE_LAZY_LOADING_ENABLED = 'SHOP_UI:IS_NATIVE_LAZY_LOADING_ENABLED';
}
