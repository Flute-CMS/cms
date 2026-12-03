# Vendored Symfony WebProfilerBundle assets

`profiler.css` in this directory started as a **verbatim** copy (minus
two Twig-only lines: a `_profiler_font` URL and a `{# comment #}`) from
[symfony/web-profiler-bundle](https://github.com/symfony/web-profiler-bundle)
(`Resources/views/Profiler/profiler.css.twig`, branch 7.2).

The embedded panel SVG icons (in the collector PHP classes) are copied from `Resources/views/Icon/*.svg` of the same bundle.

Symfony is copyright (c) Fabien Potencier and released under the **MIT License**:

> Permission is hereby granted, free of charge, to any person obtaining a copy of
> this software and associated documentation files (the "Software"), to deal in
> the Software without restriction... THE SOFTWARE IS PROVIDED "AS IS".

Full text: https://github.com/symfony/symfony/blob/7.2/LICENSE

These files are the ONLY vendored assets; they intentionally exceed the repo's
line cap because they are copied verbatim to preserve pixel-accurate parity.
