// Applies the saved light/dark choice before the first paint. A file of its own
// (not inline) so the Content Security Policy can forbid inline scripts.
try {
  var t = localStorage.getItem('flimmer-theme');
  if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t;
} catch (e) {}
