<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\NodeVisitor;

use Twig\Node\Node;

interface FragmentDeclarationReaderInterface
{
    /**
     * @return array<string, mixed>|null
     */
    public function findDeclaration(Node $variables): ?array;
}
