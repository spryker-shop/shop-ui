Renders HTML received from the related ajax-provider component into a specific DOM-element.

## Memoized fragments

A page keeps the parts of an answer it already shows, and the server does not render them again. A template declares it with the `fragment` key of an `include … only` or a `{% widget … only %}`. It needs twig/twig 3.15 or later: there the key is stripped from the variables the component receives, unless the key cannot be read. The key applies only when `MemoizedIncludeEventDispatcherPlugin` is in the Yves `EventDispatcherDependencyProvider`: the plugin turns the key on for the request and sets the `Vary` and `Cache-Control` headers the answers need. Without the plugin every `fragment` key renders like a plain include.

```twig
{# hashed by everything the include receives #}
{% include molecule('cart-summary', 'CartPage') with { data: {...}, fragment: 'memo' } only %}

{# hashed by a subject, evaluated where the include stands, with the caller's variable names #}
{% include molecule('product-cart-item', 'CartPage') with {
    data: {...},
    fragment: { memo: [cartItem, data.cart.priceMode | default(null), data.isQuoteEditable] },
} only %}
```

1. The server prints the include's markup between `<!--memo:HASH-->` and `<!--/memo:HASH-->`. The hash stands for the subject (or everything the include receives), the component, and the store and locale of the page.
2. Before each request the renderer sends the hashes its target shows in the `X-Memo-Held` header.
3. For a held hash the server prints `<!--memo-keep:HASH-->` and does not render the include.
4. The renderer keeps the page's nodes for a keep marker and morphs a rendered fragment into the one it replaces, so focus, scroll position and component state survive.

The subject must name everything the markup shows: what it leaves out keeps a stale fragment on the page. A widget inside the fragment that reads its own data (storage, session) is refreshed only when the hash changes. Values that change only through a full page load, such as the logged-in customer, need not be listed. Currency and price mode change through a page load in core, a project that changes them by ajax lists them. Use `| default(null)` on a chain that may be null, as templates run with `strict_variables` in debug.

The cart row subject in the CartPage `product-cart-items-list` lists the item fields the row and the widgets inside it print, not the whole item: a whole item hashes the tax, discount and price-to-pay amounts the cart calculation spreads over all items on every change, and costs about five times more to build. A project whose row or row widget prints another item field overrides the list and adds that field to the subject.

A widget call that depends on nothing but its name and the page, such as a static form, takes `fragment: { memo: true }`. Any other widget call is memoized only with a subject: its markup depends on what its PHP class reads, which the call does not show, so `fragment: 'memo'`, hashed by what the call passes, would miss it. The subject names it, as for an include. The widget with its `elsewidget` and `nowidget` is one fragment, hashed by the subject, its name and the store and locale of the page. Its name, also in the debug header, is the widget name, or `<template>:<line>` for a computed one.

```twig
{% widget 'CartDiscountPromotionProductListWidget' args [data.cart, data.request] with {
    data: {...},
    fragment: { memo: [data.cart.promotionItems | default([]), data.cart.idQuote | default(null)] },
} only %}
{% endwidget %}
```

Only an include of a component named by constant arguments, such as `molecule('name', 'Module')`, with `only` is memoized, and a widget call with `only` and a subject. A `fragment` key on an `embed`, an include or a widget call without `only`, an include of a computed template, a `'memo'` on a widget, which needs a subject, or a `defer` on a widget of a computed name without `nowidget` renders as before and is named in the debug header. The key reaches the component as an unused variable in three cases: on a ShopUi that does not read it, such as 1.x; on twig/twig below 3.15, where each request logs a warning; and in a form the key is not recognised in, such as `with <variable>`, a spread, a computed key or another value of the key. A literal `fragment` key with a value that is not recognised, or next to a spread or a computed key, is also named in the debug header.

An answer without markers is applied as before.

The fragment a form was submitted from is not held (`ajax-form-submitter` announces its trigger with the `ajax-form-submit` event): the server renders it again, so input the action did not apply, such as a quantity above the availability, is replaced by the server's value.

A morph writes field values without firing events; every field whose value it changed then receives `value-morphed` (`EVENT_VALUE_MORPHED` of `ShopUi/models/fragments`). A script that keeps its own copy of a field's value listens to it, as `formatted-number-input` does for AutoNumeric.

A morph keeps the component instances inside a fragment, and `mount()` does not run their `init()` again. A component inside a fragment reads its attributes and children when it uses them, not only in `init()`, as `simple-carousel` counts its slides on each click and resize.

The page side lives in `ShopUi/models/fragments`; its index is the whole public surface: `buildHeldHashesHeader()`, `applyAnswer()` with its `AnswerReport`, `applyOutOfBandFragments()`, `hasFragments()`, `observeDeferredFragments()`, the two header names and `EVENT_VALUE_MORPHED` (also in `models/fragments/events`, which loads nothing else). Both apply functions mount the components they insert.

## Out-of-band fragments

An answer may carry `<template data-out-of-band="NAME">…</template>` for a page part outside the target. The renderer takes it out of the answer and morphs it into every element marked `data-out-of-band-target="NAME"`. The cart answers carry the header's cart widget this way (`mini-cart`, `mini-cart-counter`, see the CartPage `cart-fragments` view); a project whose header renders it differently overrides that view and marks its own elements. A JSON answer carries the same markup in `fragments`; `ajax-add-to-cart` loads `ShopUi/models/fragments` on the first such answer and applies it with `applyOutOfBandFragments()`.

## Deferred includes

A costly part of a memoized fragment can arrive after the fragment, when the buyer can see it. The final markup is the same as without deferral.

```twig
{% widget 'CartItemNoteFormWidget' args [data.product, data.cart] with { data: {...}, fragment: 'defer' } only %}{% endwidget %}
{% include view('name', 'Module') with { data: {...}, fragment: 'defer' } only %}

{# the same with this call's own eager limit and batch size #}
{% widget 'CartItemNoteFormWidget' args [data.product, data.cart] with { data: {...}, fragment: { defer: { eager: 5, batch: 10 } } } only %}{% endwidget %}
{% include view('name', 'Module') with { data: {...}, fragment: { defer: { eager: 0 } } } only %}
```

1. In a GET answer to a script (the request carries `X-Requested-With: XMLHttpRequest`, `X-Memo-Held` or `X-Memo-Wanted`) the server renders the first 10 calls (`DeferredIncludeResolver::DEFAULT_EAGER_LIMIT`) of each deferred include or widget and prints `<!--memo-deferred:HASH.ORDINAL|BATCH|URL-->` for the rest. `HASH` is the enclosing fragment's, `URL` the address of the answer: its path with the prefix of a trusted proxy, and its query string. An answer to a request with `X-Memo-Held` renders them all, so a changed row comes back complete.
2. The page watches the elements that hold markers and picks those really visible: within one screen of the viewport, not hidden by CSS and not inside a clipping box of zero size. A hidden marker is checked again after a click, a focus change, a finished transition or animation and a component mount, so a block in a popup loads when the popup opens.
3. It asks the address for those rows with `X-Memo-Wanted: HASH,…`, up to the smallest `BATCH` of the markers in those rows per request and one request per address at a time.
4. The server renders only the wanted fragments, each deferred call between `<!--memo-resolved:HASH.ORDINAL-->` and `<!--/memo-resolved:HASH.ORDINAL-->`, and answers a keep marker for every other fragment.
5. The page replaces each marker with its range's nodes and mounts them. The rest of the answer is dropped.

A deferred call is rendered at once when it is not directly inside a memoized fragment, when the answer is not a GET to a script, such as a full page or a form post, or when its address cannot stand in a marker. Defer only in GET answers that are safe to repeat: the page requests the same address again. `elsewidget` and `nowidget` are deferred with their widget. A widget call without `nowidget` is rendered at once when none of the widgets it names is registered, as it renders nothing then.

`fragment: { defer: { eager: N, batch: N } }` sets the limits of one call: `eager` replaces the default of 10 (0 defers every call), `batch` replaces `ShopUiConfig::getDeferredIncludeBatchSize()` in that call's markers. Both are optional, so `{ defer: {} }` and `{ defer: true }` mean `'defer'`. The values are Twig expressions evaluated where the call stands, cast to integers, at least 0 for `eager` and 1 for `batch`. A value that is not a number takes the default and is named in the debug header, `null` takes the default silently. A hash that names both `memo` and `defer`, or a `defer` that is neither `true` nor a hash of `eager` and `batch`, renders as before and is named in the debug header.

An element that clips its content must not have a deferred call as its only content: with no size of its own it never counts as visible.

## Lazy fragments

A long list can send its first rows and the rest by viewport. `lazy` next to `memo` on an `include … only`:

```twig
{% include molecule('product-cart-item', 'CartPage') with {
    data: {...},
    fragment: { memo: [...], lazy: { eager: 20, batch: 20 } },
} only %}
```

1. In a GET answer to a script without `X-Memo-Held` and `X-Memo-Wanted`, the server renders the first `eager` calls of the include (20 by default, `LazyFragmentResolver::DEFAULT_EAGER_LIMIT`) and prints `<!--memo-lazy:HASH|BATCH|URL-->` for the rest: no element, no height. A call inside a rendered fragment, a full page, a form post and any answer to a request with `X-Memo-Held` render every call.
2. A request with `X-Viewport-Height` raises the eager limit to the calls that cover two such heights, by 200 pixels per call (`LazyFragmentResolver::ESTIMATED_FRAGMENT_HEIGHT`), up to 60 calls (`LazyFragmentResolver::MAXIMUM_EAGER_LIMIT`). `ajax-provider` sends the header when it has `send-viewport-height`; `cart-items-list` sets it on the provider of its first load.
3. A marker counts as visible when the element before it that has a box, or its parent when there is none, lies within one screen of the viewport and is not hidden by CSS: rows not loaded yet sit at the end of the list. The page asks the marker's address for those rows with `X-Memo-Wanted`, together with deferred blocks and with their limits, and puts each answered fragment in place of its marker, markers included. It asks again until the end of the list is more than a screen below the viewport. A row is asked for as `HASH:row`: its deferred blocks follow the eager limit as on a first load, so `fragment: { defer: { eager: 0 } }` keeps them out of scrolled-in rows too. While a list still holds lazy markers, its element carries `aria-busy="true"`.
4. The page holds a marker like a fragment: the next action keeps it, renders a changed row in its place, and drops a removed one.

`lazy: true` and `lazy: {}` take the defaults; `batch` defaults to `ShopUiConfig::getDeferredIncludeBatchSize()`. `memo: true` next to `lazy` hashes by everything the include receives, as `'memo'` does. Content below the list moves down as rows arrive. Find-in-page and print see the loaded rows only.

## Debugging

With `ShopUiConstants::IS_MEMOIZED_INCLUDE_DEBUG_HEADER_ENABLED`, answers carry `X-Memo-Debug`, and the renderer logs it with what it did on the page:

```
held=223; molecule:product-cart-item:CartPage kept=196 rendered=1 [6dd842661e0c]; molecule:cart-upselling:CartPage kept=1 rendered=0; page: kept 197, morphed 1; out-of-band: mini-cart=1, mini-cart-counter=1
```

- A fragment `rendered` where you expected it kept: its subject changed. Compare the hashes.
- `unhashable=<template>:<line> (<type>)`: the subject holds an object without a value form, so the include is rendered on every request. A value form is a scalar, an array, a transfer, an `ArrayObject`, an iterator, or a `JsonSerializable` or `Stringable` object; a form or a form view has none.
- `ineligible=<template>:<line> (embed|no-only|widget-memo|dynamic-template|dynamic-widget|memo-defer|defer-options|lazy-without-memo|lazy-options|widget-lazy|non-constant-variables|non-constant-fragment|unknown-mode|unknown-fragment-key)`: that call declares a `fragment` key that cannot apply. With the last four reasons the key cannot be read, so the component receives it as a variable.
- `held=too-long(…)`: the request's `X-Memo-Held` was longer than 8000 bytes, so everything was rendered. The page never sends such a header: it lists the outer fragments first and leaves out the nested ones that do not fit, which then render again, and logs that once.
- `wanted=<n>` and `<include> eager=N deferred=M resolved=K`: how a deferred call was answered. A widget is named `<template>:<line>`.
- `<include> kept=K rendered=R lazy=L`, then `<include> eager=N lazy=L eager-limit=E; viewport=<height|none|invalid>`: how a lazy include was answered and the limit the viewport hint gave.
- `undeferred=<include> (no-fragment|nested|no-widget|request|bad-source)`: that deferred call or lazy include was rendered at once, and why.
- `invalid-defer-option=<include> (<option>: <type>)`: that option of a deferred call is not a number, so the default applies.

Without `MemoizedIncludeEventDispatcherPlugin` no answer carries markers, `Vary` or `X-Memo-*` headers.

A request for deferred blocks or lazy rows (`X-Memo-Wanted`) is answered with the wanted rows and blocks only, not with the page around them.
