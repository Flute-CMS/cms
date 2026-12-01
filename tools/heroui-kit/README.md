# heroui-kit (dev-only)

One-shot compiler that turns `@heroui/styles@3.2.2` (Tailwind v4 **source**: `@apply`,
`@utility`, `@theme inline`) into the static, committed stylesheet
`app/Core/UI/Resources/assets/third-party/heroui.css`. Prod and CI never run Node — this
folder exists only so a developer can regenerate that CSS when the pin is bumped.

## Regenerate

```sh
cd tools/heroui-kit
npm ci        # installs the pinned devDeps (node_modules is gitignored, lockfile is committed)
npm run build # -> ../../app/Core/UI/Resources/assets/third-party/heroui.css
```

## What `input.css` does (and why)

- Compiles base + all 83 BEM component modules + custom `@utility`/`@custom-variant`.
- Keeps `themes/shared/theme.css` — the `@theme inline` bridge mapping Tailwind keys to
  our props (`--color-accent: var(--accent)`); without it `bg-accent` never resolves.
- **Drops** `themes/default/variables.css` (the default OKLCH token values): the Flute
  theme supplies those at runtime. `@theme inline` emits no `:root` vars, so dropping the
  values is safe — utilities still reference `var(--accent)`, the theme fills them in.
- `source(none)` — no repo scan for standalone utility classes; only component CSS lands.

## Notes

- Bump: edit the `@heroui/styles` pin in `package.json`, `npm i`, `npm run build`, commit
  the regenerated `heroui.css` + updated lockfile.
- `HEROUI-LICENSE` (next to the output) is copied verbatim from the package. Upstream ships
  Apache-2.0 license text while its `package.json` declares `MIT` — kept as shipped.
