// Applies the text size chosen on this device (Einstellungen → Darstellung)
// before the first paint, as data-text-size on <html>: "large" or "xlarge";
// Normal sets nothing. A file of its own (not inline) so the Content Security
// Policy can forbid inline scripts. Same key and values as web/src/lib/text_size.ts.
try {
  var s = localStorage.getItem('flimmer-text-size');
  if (s === 'large' || s === 'xlarge') document.documentElement.dataset.textSize = s;
} catch (e) {}
