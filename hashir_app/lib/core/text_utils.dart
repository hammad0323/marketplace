/// Strips HTML markup from text that was entered through a rich-text editor
/// on the website's admin side (mosque "about", listing/category
/// descriptions, announcements) — those come back from the API as raw
/// `<p>...</p>` HTML, which must never be shown as literal tags in the app.
/// Block-level tags are turned into line breaks first so paragraphs/list
/// items stay readable instead of collapsing into one run-on line.
String stripHtml(String? html) {
  if (html == null) return '';
  var text = html
      .replaceAll(RegExp(r'<\s*br\s*/?\s*>', caseSensitive: false), '\n')
      .replaceAll(RegExp(r'</\s*(p|div|li|h[1-6])\s*>', caseSensitive: false), '\n\n')
      .replaceAll(RegExp(r'<[^>]*>'), '');

  const entities = {
    '&nbsp;': ' ',
    '&amp;': '&',
    '&lt;': '<',
    '&gt;': '>',
    '&quot;': '"',
    '&#39;': "'",
    '&apos;': "'",
    '&rsquo;': '’',
    '&lsquo;': '‘',
    '&rdquo;': '”',
    '&ldquo;': '“',
    '&ndash;': '–',
    '&mdash;': '—',
    '&hellip;': '…',
  };
  entities.forEach((entity, replacement) => text = text.replaceAll(entity, replacement));

  return text.replaceAll(RegExp(r'\n{3,}'), '\n\n').trim();
}
