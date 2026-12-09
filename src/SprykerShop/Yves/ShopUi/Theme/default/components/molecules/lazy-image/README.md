Lazy loads image or background.

When `ShopUiConstants::IS_NATIVE_LAZY_LOADING_ENABLED` is enabled, the component renders an `<img>` with the real `src` and the browser-native `loading="lazy"` and `decoding="async"` attributes. A background (`data.isBackground`) is rendered as an absolutely positioned `<img>` with `object-fit: cover` that fills the component. Both images get `data.imageTitle` as `alt`. A single instance can opt in or out with `data.isNative`. Native markup is rendered by the `nativeImage` and `nativeBackground` blocks.

Set `data.isPriority` to `true` for the main above-the-fold image, for example the first slide of a product image carousel. The image is then rendered with `loading="eager"`, `fetchpriority="high"` and `decoding="auto"` instead of the lazy loading attributes. `data.extraAttributes` can still override each of these attributes. `data.isPriority` has no effect while native lazy loading is disabled.

Deprecated: the JavaScript lazy loading (placeholder `src` with `data-src`, or `data-background-image` for backgrounds, swapped when the component enters the viewport) is used while the setting is disabled. It will be removed in the next major release.

## Enabling native lazy loading in a project

The setting is global, but it only affects markup rendered by this component's native blocks. Before setting `ShopUiConstants::IS_NATIVE_LAZY_LOADING_ENABLED` to `true`, check the project's overrides of this component:

- The `image`, `background`, `imageContainer`, `noScript`, `imageNoScript` and `backgroundNoScript` blocks are skipped in native mode without an error, so customized markup (extra classes, attributes, `srcset`) disappears. Port those overrides to `nativeImage`, `nativeBackground` and `nativeImageContainer`.
- A `content` or `body` override that does not call `parent()` and keeps its own placeholder `src` with `data-src` / `data-background-image` markup never loads its image. The host element drops the viewport observer class and `LazyImage` exits early, so the placeholder is never swapped. Call `parent()`, or port the override to the native blocks.
- An instance that cannot be ported yet can keep the deprecated behavior with `data.isNative: false`.

## Security

In the deprecated JavaScript mode, `data.imageSrc` and `data.imagePlaceholder` are placed inside a CSS `url('...')` value (the `style` and `data-background-image` attributes of a background). The component escapes them with `e('css')`, so a URL containing `'` or `)` cannot add CSS declarations. Keep this escaping in project overrides of those blocks. Native mode only uses `<img src>`, which is HTML-escaped.
