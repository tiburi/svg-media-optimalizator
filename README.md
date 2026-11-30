# SVG Media & Optimizer

WordPress plugin: safe SVG uploads for the Media Library, with one-click compression and `currentColor` conversion for icons you can recolor in page builders such as Elementor.

- **Safe uploads** – every SVG is sanitized with the bundled [enshrined/svg-sanitize](https://github.com/darylldoyle/svg-sanitizer) library (namespace-prefixed), and re-sanitized after every change.
- **Compress SVG** – removes comments, metadata, editor leftovers and whitespace, rounds numbers.
- **Colors → currentColor** – fill and/or stroke colors become `currentColor`.
- **Restore original** – the first version is kept, so every change can be undone.
- No ads, no upsells, no tracking, no external requests.

Requires WordPress 6.0+ and PHP 7.4+. Translations: English (source), Hungarian (`languages/`).

See [`readme.txt`](readme.txt) for the full description, FAQ and changelog.

## Credits

Developed by [SciArt Agency](https://sciart.agency/). The code was written by [Claude](https://www.anthropic.com/claude), Anthropic's AI model.

## License

GPL-2.0-or-later. The bundled enshrined/svg-sanitize library is GPL-2.0-or-later as well (see `vendor-prefixed/enshrined-svg-sanitize/LICENSE`).
