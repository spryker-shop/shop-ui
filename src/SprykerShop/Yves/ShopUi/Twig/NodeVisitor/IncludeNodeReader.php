<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\NodeVisitor;

use ReflectionProperty;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Node;

class IncludeNodeReader implements IncludeNodeReaderInterface
{
    public const string ATTRIBUTE_VALUE = 'value';

    protected const string ID_SEPARATOR = ':';

    protected const string NODE_ARGUMENTS = 'arguments';

    protected const string ATTRIBUTE_NAME = 'name';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::NODE_WIDGET_EXPRESSION
     */
    protected const string NODE_WIDGET_EXPRESSION = 'widgetExpression';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::NODE_ELSEWIDGETS
     */
    protected const string NODE_WIDGET_ELSEWIDGETS = 'elsewidgets';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\Node\WidgetTagNode::$widgetName
     */
    protected const string PROPERTY_WIDGET_NAME = 'widgetName';

    public function findIncludeId(Node $templateExpression): ?string
    {
        if (!$templateExpression instanceof FunctionExpression || !$templateExpression->hasNode(static::NODE_ARGUMENTS)) {
            return null;
        }

        $idParts = [$templateExpression->getAttribute(static::ATTRIBUTE_NAME)];

        foreach ($templateExpression->getNode(static::NODE_ARGUMENTS) as $argumentNode) {
            if (!$argumentNode instanceof ConstantExpression || !is_string($argumentNode->getAttribute(static::ATTRIBUTE_VALUE))) {
                return null;
            }

            $idParts[] = $argumentNode->getAttribute(static::ATTRIBUTE_VALUE);
        }

        return implode(static::ID_SEPARATOR, $idParts);
    }

    /**
     * @return array<string>|null
     */
    public function findWidgetNames(Node $widgetNode): ?array
    {
        $widgetNodes = [$widgetNode];

        if ($widgetNode->hasNode(static::NODE_WIDGET_ELSEWIDGETS)) {
            foreach ($widgetNode->getNode(static::NODE_WIDGET_ELSEWIDGETS) as $elsewidgetNode) {
                if (!$elsewidgetNode instanceof ConstantExpression) {
                    $widgetNodes[] = $elsewidgetNode;
                }
            }
        }

        $widgetNames = [];

        foreach ($widgetNodes as $node) {
            $widgetName = $this->findWidgetName($node);

            if ($widgetName === null) {
                return null;
            }

            $widgetNames[] = $widgetName;
        }

        return $widgetNames;
    }

    public function findWidgetName(Node $widgetNode): ?string
    {
        if ($widgetNode->hasNode(static::NODE_WIDGET_EXPRESSION) || !property_exists($widgetNode, static::PROPERTY_WIDGET_NAME)) {
            return null;
        }

        $widgetName = (new ReflectionProperty($widgetNode, static::PROPERTY_WIDGET_NAME))->getValue($widgetNode);

        return is_string($widgetName) && $widgetName !== '' ? $widgetName : null;
    }

    public function buildWidgetPositionId(Node $widgetNode): string
    {
        return sprintf('%s%s%d', $widgetNode->getTemplateName(), static::ID_SEPARATOR, $widgetNode->getTemplateLine());
    }

    /**
     * @template TNode of \Twig\Node\Node
     *
     * @param TNode $targetNode
     *
     * @return TNode
     */
    public function copySourceContext(Node $sourceNode, Node $targetNode): Node
    {
        $sourceContext = $sourceNode->getSourceContext();

        if ($sourceContext !== null) {
            $targetNode->setSourceContext($sourceContext);
        }

        return $targetNode;
    }
}
