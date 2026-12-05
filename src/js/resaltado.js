// Resalta los bloques de código (<pre class="language-xxx"><code>) con highlight.js.
// TinyMCE usa "markup" para HTML en algunos casos: se mapea a XML.
hljs.registerAliases(["markup"], { languageName: "xml" });
hljs.configure({ ignoreUnescapedHTML: true });
hljs.highlightAll();
