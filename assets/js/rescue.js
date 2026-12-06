window.__coRescue=function () {
  // Fallback used only when the CookieOfficer script (co.js) fails to load.
  // It enables scripts the site owner gated manually with
  // <script type="text/plain" data-co-cat="...">, but only in categories the
  // visitor already accepted on THIS site (consent cookie "co_consent").
  // The plugin replaces the site ID placeholder below with the project ID (JSON string).
  try {
    var match = document.cookie.match(/(?:^|; )co_consent=([^;]*)/);
    if (!match) {
      return;
    }
    var consent = JSON.parse(decodeURIComponent(match[1])) || {};
    // Consent saved by another site on the same domain does not count here.
    if (consent.s !== __CO_SITE_ID__) {
      return;
    }
    var categories = consent.c || {};
    var gated = document.querySelectorAll('script[type="text/plain"][data-co-cat]');
    for (var i = 0; i < gated.length; i++) {
      var original = gated[i];
      if (!categories[original.getAttribute('data-co-cat')]) {
        continue;
      }
      // A new script element is required: changing "type" on an existing one does not run it.
      var script = document.createElement('script');
      for (var j = 0; j < original.attributes.length; j++) {
        var attr = original.attributes[j];
        if (attr.name !== 'type' && attr.name !== 'data-co-cat') {
          script.setAttribute(attr.name, attr.value);
        }
      }
      script.text = original.text;
      original.parentNode.replaceChild(script, original);
    }
  } catch (e) {
    // A broken cookie must never break the page.
  }
};
