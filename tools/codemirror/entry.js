// The pieces the Studio code editor (assets/editor/studio-code-editor*.js) builds its editor from.
// Styling (theme + syntax colours) lives in Studio CSS on design tokens, so no rebuild for a palette change.
import { EditorState } from '@codemirror/state';
import {
    EditorView, keymap, lineNumbers, highlightActiveLine, highlightActiveLineGutter, drawSelection,
    MatchDecorator, Decoration, ViewPlugin,
} from '@codemirror/view';
import { defaultKeymap, history, historyKeymap, indentWithTab } from '@codemirror/commands';
import { bracketMatching, indentOnInput, syntaxHighlighting, syntaxTree, ensureSyntaxTree } from '@codemirror/language';
import { autocompletion, closeBrackets, closeBracketsKeymap, completionKeymap } from '@codemirror/autocomplete';
import { lintGutter, setDiagnostics, lintKeymap } from '@codemirror/lint';
import { search, searchKeymap, highlightSelectionMatches } from '@codemirror/search';
import { html, htmlLanguage } from '@codemirror/lang-html';
import { css, cssLanguage } from '@codemirror/lang-css';
import { javascript, javascriptLanguage } from '@codemirror/lang-javascript';
import { classHighlighter } from '@lezer/highlight';

window.FluteCodeMirror = {
    EditorState,
    EditorView, keymap, lineNumbers, highlightActiveLine, highlightActiveLineGutter, drawSelection,
    MatchDecorator, Decoration, ViewPlugin,
    defaultKeymap, history, historyKeymap, indentWithTab,
    bracketMatching, indentOnInput, syntaxHighlighting, syntaxTree, ensureSyntaxTree,
    autocompletion, closeBrackets, closeBracketsKeymap, completionKeymap,
    lintGutter, setDiagnostics, lintKeymap,
    search, searchKeymap, highlightSelectionMatches,
    html, htmlLanguage, css, cssLanguage, javascript, javascriptLanguage, classHighlighter,
};
