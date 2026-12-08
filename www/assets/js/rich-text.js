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
    function walk(node) {
      var children = Array.prototype.slice.call(node.childNodes);
      for (var i = 0; i < children.length; i++) {
        var child = children[i];
        if (child.nodeType === 1) {
          var tag = child.tagName.toUpperCase();
          if (tag === 'B') { replaceTag(child, 'strong'); tag = 'STRONG'; }
          else if (tag === 'I') { replaceTag(child, 'em'); tag = 'EM'; }
          if (!allowed[tag]) {
            // Remove dangerous tags entirely; unwrap others to keep children.
            if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'META', 'LINK'].indexOf(tag) !== -1) {
              node.removeChild(child);
            } else {
              while (child.firstChild) node.insertBefore(child.firstChild, child);
              node.removeChild(child);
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
          // remove empty spans/divs wrappers with no useful attrs
          if ((tag === 'SPAN') && !child.attributes.length) {
            while (child.firstChild) node.insertBefore(child.firstChild, child);
            node.removeChild(child);
            continue;
          }
          if (tag === 'DIV') {
            // convert divs to paragraphs for simpler output
            var p = doc.createElement('p');
            while (child.firstChild) p.appendChild(child.firstChild);
            node.insertBefore(p, child);
            node.removeChild(child);
            walk(p);
            continue;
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
