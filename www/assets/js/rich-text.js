(function () {
  function cleanPastedHtml(html) {
    var doc = new DOMParser().parseFromString('<div>' + html + '</div>', 'text/html');
    var allowed = {
      'P': [], 'BR': [], 'STRONG': [], 'B': [], 'EM': [], 'I': [], 'U': [], 'S': [],
      'H1': [], 'H2': [], 'H3': [], 'H4': [], 'UL': [], 'OL': [], 'LI': [],
      'BLOCKQUOTE': [], 'PRE': [], 'CODE': [], 'HR': [], 'A': ['href', 'target', 'rel'],
      'TABLE': [], 'THEAD': [], 'TBODY': [], 'TR': [], 'TH': [], 'TD': [],
      'DIV': [], 'SPAN': []
    };
    function styleToTags(el) {
      var style = (el.getAttribute("style") || "").toLowerCase();
      if (!style) return [];
      var tags = [];
      if (/font-weight\s*:\s*(bold|[6-9]00)/.test(style)) tags.push("STRONG");
      if (/font-style\s*:\s*italic/.test(style)) tags.push("EM");
      if (/text-decoration[^:]*:\s*[^;]*underline/.test(style) || /text-decoration-line\s*:\s*[^;]*underline/.test(style)) tags.push("U");
      return tags.filter(function(v, i){ return tags.indexOf(v) === i; });
    }
    function wrapChildrenWithTags(el, tags) {
      if (!tags.length || !el.firstChild) return;
      var wrapper = null, inner = null;
      tags.forEach(function(t) {
        var n = doc.createElement(t.toLowerCase());
        if (!wrapper) { wrapper = n; inner = n; } else { inner.appendChild(n); inner = n; }
      });
      while (el.firstChild) inner.appendChild(el.firstChild);
      el.appendChild(wrapper);
    }
    function walk(node) {
      var children = Array.prototype.slice.call(node.childNodes);
      for (var i = 0; i < children.length; i++) {
        var child = children[i];
        if (child.nodeType === 1) {
          var tag = child.tagName.toUpperCase();
          if (tag === 'B') { child = replaceTag(child, 'strong'); tag = 'STRONG'; }
          else if (tag === 'I') { child = replaceTag(child, 'em'); tag = 'EM'; }
          var semantic = styleToTags(child);
          if (!allowed[tag]) {
            // Remove dangerous tags entirely; unwrap others to keep children.
            if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'META', 'LINK'].indexOf(tag) !== -1) {
              node.removeChild(child);
            } else {
              wrapChildrenWithTags(child, semantic);
              var moved = [];
              while (child.firstChild) { moved.push(child.firstChild); node.insertBefore(child.firstChild, child); }
              node.removeChild(child);
              for (var m = 0; m < moved.length; m++) walk(moved[m]);
            }
            continue;
          }
          // strip attributes except allowed
          var attrs = Array.prototype.slice.call(child.attributes || []);
          for (var a = 0; a < attrs.length; a++) {
            var name = attrs[a].name.toLowerCase();
            if (allowed[tag].indexOf(name) === -1) child.removeAttribute(attrs[a].name);
          }
          if (tag === 'A') {
            var href = (child.getAttribute('href') || '').trim();
            if (!/^https?:|^mailto:|^\/|^#/.test(href)) child.removeAttribute('href');
            child.setAttribute('target', '_blank');
            child.setAttribute('rel', 'noopener noreferrer');
          }
          if ((tag === 'DIV')) {
            // convert divs to paragraphs for simpler output
            var p = doc.createElement('p');
            while (child.firstChild) p.appendChild(child.firstChild);
            node.insertBefore(p, child);
            node.removeChild(child);
            walk(p);
            continue;
          }
          if ((tag === 'SPAN')) {
            wrapChildrenWithTags(child, semantic);
            while (child.firstChild) node.insertBefore(child.firstChild, child);
            node.removeChild(child);
            continue;
          }
          if (semantic.length) {
            wrapChildrenWithTags(child, semantic);
          }
          walk(child);
        } else if (child.nodeType === 3) {
          // keep text
        } else {
          node.removeChild(child);
        }
      }
    }
    function replaceTag(el, newTag) {
      var n = doc.createElement(newTag);
      while (el.firstChild) n.appendChild(el.firstChild);
      el.parentNode.insertBefore(n, el);
      el.parentNode.removeChild(el);
      return n;
    }
    var root = doc.body.firstChild;
    walk(root);
    return root.innerHTML.replace(/\u00a0/g, ' ').trim();
  }

  function initEditor(wrap) {
    var editor = wrap.querySelector('[data-rich-editor]');
    var input = wrap.querySelector('[data-rich-input]');
    var form = wrap.closest('form');
    if (!editor || !input) return;

    wrap.querySelectorAll('[data-rich-cmd]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        editor.focus();
        var cmd = btn.getAttribute('data-rich-cmd');
        var val = btn.getAttribute('data-rich-value') || null;
        if (cmd === 'createLink') {
          var url = prompt('Enter URL (https://...)');
          if (!url) return;
          document.execCommand('createLink', false, url);
        } else if (cmd === 'removeFormat') {
          document.execCommand('removeFormat', false, null);
          document.execCommand('unlink', false, null);
        } else {
          document.execCommand(cmd, false, val);
        }
      });
    });

    editor.addEventListener('paste', function (e) {
      var cd = e.clipboardData || window.clipboardData;
      if (!cd) return;
      var html = cd.getData('text/html');
      var text = cd.getData('text/plain');
      if (html) {
        e.preventDefault();
        var cleaned = cleanPastedHtml(html);
        document.execCommand('insertHTML', false, cleaned);
      } else if (text) {
        e.preventDefault();
        document.execCommand('insertText', false, text);
      }
    });

    function sync() {
      var val = editor.innerHTML.trim();
      // normalize empty editor
      if (val === '<p><br></p>' || val === '<br>' || val === '<div><br></div>') val = '';
      input.value = val;
    }
    if (form) form.addEventListener('submit', sync);
    editor.addEventListener('input', sync);
    sync();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-rich-text-wrap]').forEach(initEditor);
  });
})();
r);
  });
})();
