=== SVG Media & Optimizer ===
Contributors: tjm6f6a20696fef
Tags: svg, svg upload, media library, currentcolor, elementor
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Safe SVG uploads for the Media Library, with one-click compression and currentColor conversion for recolorable icons.

== Description ==

SVG Media & Optimizer does three things and nothing else:

1. **Allows SVG uploads** to the Media Library – safely. Every SVG is sanitized on upload with the well-known [enshrined/svg-sanitize](https://github.com/darylldoyle/svg-sanitizer) library: scripts, event handlers, external references, `javascript:` links, `foreignObject` and XML entities are removed.
2. **Compresses SVGs** with one click: removes comments, metadata, editor leftovers (Illustrator, Inkscape, Sketch, Figma), unneeded whitespace, and rounds numbers to a precision you choose.
3. **Converts colors to `currentColor`**: fill and/or stroke colors are replaced with `currentColor`, so an icon takes the text color of its container. In page builders such as Elementor you can then recolor the icon from the widget's color setting.

No ads, no upsells, no tracking, no external requests.

= SVG tools panel =

Open an SVG in the Media Library (or look at the attachment details right after uploading) and you get:

* a preview on a light and a dark background,
* the file size and the colors used in the file,
* **Compress SVG** and **Colors → currentColor** buttons (choose fill, stroke or both),
* **Restore original** – the version before the first change is kept, so every change can be undone.

= Settings =

Under Settings → SVG Media you can:

* allow SVG uploads for administrators only,
* compress and/or convert to currentColor automatically on every upload,
* set the compression precision (decimal places) and whether `<title>`/`<desc>` are kept.

= Compatibility =

* Media Library grid and list views, the block editor and the media modal show real SVG previews and dimensions.
* After a change, Elementor's inline SVG cache for that file is cleared automatically.

== Installation ==

1. Install the plugin from Plugins → Add New, or upload the ZIP file.
2. Activate it.
3. If another SVG upload plugin is active, deactivate that one.
4. Upload SVG files to the Media Library as usual.

== Frequently Asked Questions ==

= Is uploading SVG files safe? =

SVG files can contain scripts, so WordPress blocks them by default. This plugin sanitizes every uploaded SVG with an allowlist-based sanitizer before it is saved, and sanitizes again after every compression or color conversion. By default anyone who can upload media can upload SVGs; you can restrict this to administrators in the settings.

= Why does my icon stay black after the currentColor conversion? =

`currentColor` only works when the SVG is placed inline in the page (for example Elementor's Icon widget with "Upload SVG"). When an SVG is shown with an `<img>` tag (for example an Image widget), browsers do not let the page recolor it.

= My multi-color logo became single-color. =

The currentColor conversion turns every fill/stroke color into one color, by design. Use **Restore original** to undo it. Gradients, masks and clip paths are left untouched.

= An SVG got slightly distorted after compression. =

SVGs with a very small viewBox can need more decimal places. Restore the original, raise the precision to 4–5 under Settings → SVG Media and compress again.

= Are compressed (.svgz) files supported? =

No. Upload plain .svg files.

== Changelog ==

= 1.2.1 =
* Author information updated: SciArt Agency. No code changes.

= 1.2.0 =
* Security: sanitizing now uses the bundled enshrined/svg-sanitize library (1.1.1), with the result re-sanitized after every compression or color conversion.
* File operations use the WordPress Filesystem API.
* The bundled Hungarian translation is only used when no language pack is installed.
* Inline JavaScript removed from the admin panel; admin assets only load where the media library is used.

= 1.1.0 =
* Plugin translated to English; Hungarian translation included.

= 1.0.0 =
* First version.

== Upgrade Notice ==

= 1.2.0 =
Sanitizing now uses the enshrined/svg-sanitize library. Recommended update.

== Credits ==

Developed by [SciArt Agency](https://sciart.agency/). The code was written by Claude, Anthropic's AI model.

== Third-party libraries ==

This plugin bundles [enshrined/svg-sanitize](https://github.com/darylldoyle/svg-sanitizer) 1.1.1 by Daryll Doyle (GPL-2.0-or-later), with its namespace prefixed to avoid conflicts with other plugins. The license is in `vendor-prefixed/enshrined-svg-sanitize/LICENSE`.
