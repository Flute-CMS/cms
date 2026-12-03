# Third-party code in the admin UI (Flute AI chat, Studio code editor)

Flute CMS is GPL-3.0-or-later. The files below vendor or port code under
Apache-2.0, MIT and BSD-3-Clause, which GPLv3 can include. Each upstream
notice is kept here; every ported file names its source in its header.

## Vendored as-is (minified)

| File | Upstream | License |
|---|---|---|
| `vendor/marked.min.js` | marked v12.0.2, © 2011-2024 Christopher Jeffrey | MIT (header in the file) |
| `vendor/purify.min.js` | DOMPurify 3.1.6, © Cure53 and contributors | Apache-2.0 / MPL-2.0 (header in the file) |
| `vendor/highlight.min.js` | highlight.js 11.11.1 (`@highlightjs/cdn-assets`), © 2006 Ivan Sagalaev | BSD-3-Clause, below |
| `vendor/codemirror.min.js` | CodeMirror 6 (`@codemirror/{state,view,commands,language,autocomplete,lint,search,lang-html,lang-css,lang-javascript}` + their `@lezer/*` parsers), © 2018-2021 Marijn Haverbeke and others. Used by the Studio code editor. | MIT, below. **Built** as one classic IIFE (`window.FluteCodeMirror`) from `tools/codemirror/entry.js`: `cd tools/codemirror && npm ci && npm run build` (esbuild, minified). |
| `public/assets/js/libs/bot-avatars.js` (repository root) | bot-avatars 0.2.2 (libraries.dev), © Jakub Antalik. The plush bot of `<x-bot-avatar>` and Flute AI. | MIT, below. **Modified:** the React wrapper was dropped and the engine internals it used are named exports; `app/Core/UI/Resources/assets/fx/avatar.js` drives it with Flute's own outlines. |
| `public/assets/js/libs/distortion-waves.js` (repository root) | distortion-waves 0.1.0 (libraries.dev), © Jakub Antalik. The lens wave laid over a Studio block while the assistant changes it. | MIT, the bot-avatars notice below (same author, same text). **Modified:** only `model.ts` and `renderer.ts` are kept, bundled as one classic script (`window.DistortionWaves`); the controller, its DOM capture and the React wrapper are dropped; the canvas script of the assistant module drives the renderer. |
| `public/assets/js/libs/paper-shaders.js` (repository root) | Paper Shaders 0.0.82 (`@paper-design/shaders`), © 2026 Paper. Every shader, `ShaderMount` and the colour/noise helpers, driven by `FluteShader` (`app/Core/UI/Resources/assets/fx/shader.js`). | Apache-2.0, below. **Built** unmodified as one minified ESM: `export * from '@paper-design/shaders'` bundled with esbuild. |
| `vendor/remend.js` | remend 1.3.1 (vercel/streamdown `packages/remend`), © 2023 Vercel, Inc. | Apache-2.0, below. **Modified:** the ESM `export{}` was replaced by a `window.remend` global. |

## Ported (rewritten in vanilla JS / SCSS, modified)

| Flute file | Ported from | License |
|---|---|---|
| `shell-ai-md.js` | vercel/streamdown: `lib/parse-blocks.tsx`, `lib/animate.ts` (timeline, word split), `styles.css` | Apache-2.0 |
| `shell-ai-code.js` | vercel/ai-elements `code-block.tsx`; vercel/streamdown `lib/code-block/*` | Apache-2.0 |
| `shell-ai-reasoning.js` | vercel/ai-elements `reasoning.tsx`, `shimmer.tsx` | Apache-2.0 |
| `shell-ai-tool.js` | vercel/ai-elements `tool.tsx`, `confirmation.tsx`; assistant-ui `tool-fallback.aui.tsx` | Apache-2.0; MIT |
| `shell-ai-steps.js` | vercel/ai-elements `chain-of-thought.tsx`; assistant-ui `tool-group.aui.tsx` | Apache-2.0; MIT |
| `shell-ai-task.js` | vercel/ai-elements `plan.tsx`, `task.tsx`, `chain-of-thought.tsx` | Apache-2.0 |
| `shell-ai-message.js`, `shell-ai-thread.js` | vercel/ai-elements `message.tsx`, `conversation.tsx`, `suggestion.tsx`; assistant-ui `thread.aui.tsx` | Apache-2.0; MIT |
| `shell-ai-smooth.js` | assistant-ui `packages/react/src/utils/smooth/useSmooth.ts` (TextStreamAnimator) | MIT |
| `shell-ai-scroll.js` | stackblitz-labs/use-stick-to-bottom `src/useStickToBottom.ts`; assistant-ui `useScrollLock.ts` | MIT |
| `Resources/assets/sass/shell/_ai-chat.scss` | class values of the components above; streamdown `styles.css` keyframes | Apache-2.0; MIT |

---

## Apache License 2.0 — vercel/ai-elements, vercel/streamdown, remend, Paper Shaders

```
Copyright 2023 Vercel, Inc.

Licensed under the Apache License, Version 2.0 (the "License");
you may not use this file except in compliance with the License.
You may obtain a copy of the License at

    http://www.apache.org/licenses/LICENSE-2.0

Unless required by applicable law or agreed to in writing, software
distributed under the License is distributed on an "AS IS" BASIS,
WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
See the License for the specific language governing permissions and
limitations under the License.
```

Changes made (Apache-2.0 §4b): the React/Tailwind components were rewritten
as framework-free DOM builders and SCSS on Flute admin tokens; streaming
repair runs on the last markdown block only; word timing keeps each word's
start across re-renders; remend was re-wrapped as a classic script.

Paper Shaders NOTICE:

```
Paper Shaders
Copyright 2026 Paper

Powered by Paper Shaders:
https://shaders.paper.design
```

## MIT — assistant-ui

```
MIT License

Copyright (c) 2025 AgentbaseAI Inc.

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## MIT — use-stick-to-bottom

```
MIT License

Copyright (c) 2024 - present StackBlitz

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## BSD-3-Clause — highlight.js

```
BSD 3-Clause License

Copyright (c) 2006, Ivan Sagalaev.
All rights reserved.

Redistribution and use in source and binary forms, with or without
modification, are permitted provided that the following conditions are met:

* Redistributions of source code must retain the above copyright notice, this
  list of conditions and the following disclaimer.

* Redistributions in binary form must reproduce the above copyright notice,
  this list of conditions and the following disclaimer in the documentation
  and/or other materials provided with the distribution.

* Neither the name of the copyright holder nor the names of its
  contributors may be used to endorse or promote products derived from
  this software without specific prior written permission.

THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
```

## MIT — CodeMirror 6 and Lezer

```
MIT License

Copyright (C) 2018-2021 by Marijn Haverbeke <marijn@haverbeke.berlin> and others

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
```

## MIT — bot-avatars

```
MIT License

Copyright (c) 2026 Jakub Antalik

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```
