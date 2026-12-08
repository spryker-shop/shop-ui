<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\NodeVisitor;

use Twig\Node\Node;

interface IncludeNodeReaderInterface
{
    public function findIncludeId(Node $templateExpression): ?string;

    /**
     * @return array<string>|null
     */
    public function findWidgetNames(Node $widgetNode): ?array;

    public function findWidgetName(Node $widgetNode): ?string;

    public function buildWidgetPositionId(Node $widgetNode): string;

    /**
     * @template TNode of \Twig\Node\Node
     *
     * @param TNode $targetNode
     *
     * @return TNode
     */
    public function copySourceContext(Node $sourceNode, Node $targetNode): Node;
}
