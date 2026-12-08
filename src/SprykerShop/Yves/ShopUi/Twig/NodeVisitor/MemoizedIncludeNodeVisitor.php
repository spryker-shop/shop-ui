<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\NodeVisitor;

use SprykerShop\Yves\ShopUi\Twig\Node\DeferredWidgetNode;
use SprykerShop\Yves\ShopUi\Twig\Node\MemoizedIncludeIneligibleNoteNode;
use SprykerShop\Yves\ShopUi\Twig\Node\MemoizedIncludeNode;
use SprykerShop\Yves\ShopUi\Twig\Node\MemoizedWidgetNode;
use Twig\Environment;
use Twig\Node\EmbedNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\IncludeNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\NodeVisitor\NodeVisitorInterface;

class MemoizedIncludeNodeVisitor implements NodeVisitorInterface
{
    public const string REASON_EMBED = 'embed';

    public const string REASON_WITHOUT_ONLY = 'no-only';

    public const string REASON_WIDGET_MEMO = 'widget-memo';

    public const string REASON_DYNAMIC_TEMPLATE = 'dynamic-template';

    public const string REASON_DYNAMIC_WIDGET = 'dynamic-widget';

    public const string REASON_WIDGET_LAZY = 'widget-lazy';

    protected const string NODE_TEMPLATE_EXPRESSION = 'expr';

    protected const string NODE_VARIABLES = 'variables';

    protected const string ATTRIBUTE_ONLY = 'only';

    protected const string ATTRIBUTE_IGNORE_MISSING = 'ignore_missing';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::getTag()
     */
    protected const string WIDGET_TAG = 'widget';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::NODE_WITH
     */
    protected const string NODE_WIDGET_WITH = 'with';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::NODE_NOWIDGET
     */
    protected const string NODE_WIDGET_NOWIDGET = 'nowidget';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::ATTRIBUTE_ONLY
     */
    protected const string ATTRIBUTE_WIDGET_ONLY = 'only';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Twig\Widget\TokenParser\WidgetTagTwigTokenParser::ATTRIBUTE_ELSEWIDGET_CASE
     */
    protected const string ATTRIBUTE_WIDGET_ELSEWIDGET_CASE = 'elseWidgetCase';

    public function __construct(
        protected FragmentDeclarationReaderInterface $fragmentDeclarationReader,
        protected IncludeNodeReaderInterface $includeNodeReader
    ) {
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        if (!$this->isTwigSupported()) {
            return $node;
        }

        if ($node instanceof IncludeNode && !$node instanceof MemoizedIncludeNode) {
            return $this->rewriteInclude($node);
        }

        if ($this->isWidgetNode($node)) {
            return $this->rewriteWidget($node);
        }

        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }

    protected function isTwigSupported(): bool
    {
        return class_exists(Nodes::class);
    }

    protected function isWidgetNode(Node $node): bool
    {
        return $node->getNodeTag() === static::WIDGET_TAG
            && $node->hasNode(static::NODE_WIDGET_WITH)
            && $node->hasAttribute(static::ATTRIBUTE_WIDGET_ONLY)
            && !($node->hasAttribute(static::ATTRIBUTE_WIDGET_ELSEWIDGET_CASE) && $node->getAttribute(static::ATTRIBUTE_WIDGET_ELSEWIDGET_CASE));
    }

    protected function rewriteInclude(IncludeNode $includeNode): Node
    {
        $declaration = $includeNode->hasNode(static::NODE_VARIABLES)
            ? $this->fragmentDeclarationReader->findDeclaration($includeNode->getNode(static::NODE_VARIABLES))
            : null;

        if ($declaration === null) {
            return $includeNode;
        }

        $includeNode->setNode(static::NODE_VARIABLES, $declaration[FragmentDeclarationReader::DECLARATION_VARIABLES]);

        if ($declaration[FragmentDeclarationReader::DECLARATION_INELIGIBLE_REASON] !== null) {
            return $this->addIneligibleNote($includeNode, $declaration[FragmentDeclarationReader::DECLARATION_INELIGIBLE_REASON]);
        }

        if ($includeNode instanceof EmbedNode) {
            return $this->addIneligibleNote($includeNode, static::REASON_EMBED);
        }

        if (!$includeNode->getAttribute(static::ATTRIBUTE_ONLY)) {
            return $this->addIneligibleNote($includeNode, static::REASON_WITHOUT_ONLY);
        }

        $templateExpression = $includeNode->getNode(static::NODE_TEMPLATE_EXPRESSION);
        $includeId = $this->includeNodeReader->findIncludeId($templateExpression);

        if (!$templateExpression instanceof FunctionExpression || $includeId === null) {
            return $this->addIneligibleNote($includeNode, static::REASON_DYNAMIC_TEMPLATE);
        }

        $memoizedIncludeNode = new MemoizedIncludeNode(
            $templateExpression,
            $declaration[FragmentDeclarationReader::DECLARATION_VARIABLES],
            $includeNode->getAttribute(static::ATTRIBUTE_IGNORE_MISSING),
            $includeNode->getTemplateLine(),
            $includeId,
            $declaration[FragmentDeclarationReader::DECLARATION_MODE],
            $declaration[FragmentDeclarationReader::DECLARATION_MODE] === MemoizedIncludeNode::MODE_MEMO ? null : $declaration[FragmentDeclarationReader::DECLARATION_SUBJECT],
            $declaration[FragmentDeclarationReader::DECLARATION_DEFER_OPTIONS] ?? $declaration[FragmentDeclarationReader::DECLARATION_LAZY_OPTIONS],
            $includeNode->getNodeTag(),
        );

        return $this->includeNodeReader->copySourceContext($includeNode, $memoizedIncludeNode);
    }

    protected function rewriteWidget(Node $widgetNode): Node
    {
        $declaration = $this->fragmentDeclarationReader->findDeclaration($widgetNode->getNode(static::NODE_WIDGET_WITH));

        if ($declaration === null) {
            return $widgetNode;
        }

        $widgetNode->setNode(static::NODE_WIDGET_WITH, $declaration[FragmentDeclarationReader::DECLARATION_VARIABLES]);

        if ($declaration[FragmentDeclarationReader::DECLARATION_INELIGIBLE_REASON] !== null) {
            return $this->addIneligibleNote($widgetNode, $declaration[FragmentDeclarationReader::DECLARATION_INELIGIBLE_REASON]);
        }

        if ($declaration[FragmentDeclarationReader::DECLARATION_LAZY_OPTIONS] !== null) {
            return $this->addIneligibleNote($widgetNode, static::REASON_WIDGET_LAZY);
        }

        if ($declaration[FragmentDeclarationReader::DECLARATION_MODE] === MemoizedIncludeNode::MODE_MEMO && $declaration[FragmentDeclarationReader::DECLARATION_SUBJECT] === null) {
            return $this->addIneligibleNote($widgetNode, static::REASON_WIDGET_MEMO);
        }

        if (!$widgetNode->getAttribute(static::ATTRIBUTE_WIDGET_ONLY)) {
            return $this->addIneligibleNote($widgetNode, static::REASON_WITHOUT_ONLY);
        }

        if ($declaration[FragmentDeclarationReader::DECLARATION_MODE] === MemoizedIncludeNode::MODE_MEMO) {
            return $this->rewriteMemoizedWidget(
                $widgetNode,
                $this->includeNodeReader->copySourceContext($declaration[FragmentDeclarationReader::DECLARATION_SUBJECT], new ArrayExpression([], $widgetNode->getTemplateLine())),
            );
        }

        if ($declaration[FragmentDeclarationReader::DECLARATION_MODE] === MemoizedIncludeNode::MODE_MEMO_SUBJECT) {
            return $this->rewriteMemoizedWidget($widgetNode, $declaration[FragmentDeclarationReader::DECLARATION_SUBJECT]);
        }

        return $this->rewriteDeferredWidget($widgetNode, $declaration[FragmentDeclarationReader::DECLARATION_DEFER_OPTIONS]);
    }

    protected function rewriteMemoizedWidget(Node $widgetNode, AbstractExpression $memoSubject): Node
    {
        $memoizedWidgetNode = new MemoizedWidgetNode(
            $widgetNode,
            $memoSubject,
            $this->includeNodeReader->findWidgetName($widgetNode) ?? $this->includeNodeReader->buildWidgetPositionId($widgetNode),
            $widgetNode->getTemplateLine(),
            $widgetNode->getNodeTag(),
        );

        return $this->includeNodeReader->copySourceContext($widgetNode, $memoizedWidgetNode);
    }

    protected function rewriteDeferredWidget(Node $widgetNode, ArrayExpression $deferOptions): Node
    {
        $widgetNames = null;

        if (!$widgetNode->hasNode(static::NODE_WIDGET_NOWIDGET)) {
            $widgetNames = $this->includeNodeReader->findWidgetNames($widgetNode);

            if ($widgetNames === null) {
                return $this->addIneligibleNote($widgetNode, static::REASON_DYNAMIC_WIDGET);
            }
        }

        $deferredWidgetNode = new DeferredWidgetNode(
            $widgetNode,
            $deferOptions,
            $this->includeNodeReader->buildWidgetPositionId($widgetNode),
            $widgetNames,
            $widgetNode->getTemplateLine(),
            $widgetNode->getNodeTag(),
        );

        return $this->includeNodeReader->copySourceContext($widgetNode, $deferredWidgetNode);
    }

    protected function addIneligibleNote(Node $node, string $reason): Node
    {
        $noteNode = $this->includeNodeReader->copySourceContext($node, new MemoizedIncludeIneligibleNoteNode($reason, $node->getTemplateLine()));

        return $this->includeNodeReader->copySourceContext($node, new Nodes([$noteNode, $node], $node->getTemplateLine()));
    }
}
