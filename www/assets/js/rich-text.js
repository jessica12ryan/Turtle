(function () {
  function cleanPastedHtml(html) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    var allowed = {
      'P': ['style'], 'BR': [], 'STRONG': [], 'B': [], 'EM': [], 'I': [], 'U': [], 'S': [],
      'H1': ['style'], 'H2': ['style'], 'H3': ['style'], 'H4': ['style'], 'UL': [], 'OL': [], 'LI': ['style'],
      'BLOCKQUOTE': ['style'], 'PRE': [], 'CODE': [], 'HR': [], 'A': ['href', 'target', 'rel'],
      'TABLE': [], 'THEAD': [], 'TBODY': [], 'TR': [], 'TH': ['style'], 'TD': ['style'],
      'DIV': [], 'SPAN': []
    };

    function safeTextAlign(el) {
      var style = (el.getAttribute('style') || '').toLowerCase();
      var m = style.match(/text-align\s*:\s*(left|center|right|justify)/);
      return m ? 'text-align:' + m[1] : '';
    }

    function safeLineHeight(el) {
      var style = (el.getAttribute('style') || '').toLowerCase();
      var m = style.match(/line-height\s*:\s*(normal|[0-9]+(?:\.[0-9]+)?(?:%|px|em|rem)?)/);
      if (!m) return '';
      var v = m[1];
      if (v === 'normal') return 'line-height:normal';
      var num = parseFloat(v);
      if (!isFinite(num) || num <= 0) return '';
      // Allow common unitless/percent/em values in a sane range; drop px/rem extremes.
      if (/%$/.test(v)) return (num >= 80 && num <= 300) ? ('line-height:' + Math.round(num) + '%') : '';
      if (/em$/.test(v)) return (num >= 0.8 && num <= 3) ? ('line-height:' + num + 'em') : '';
      if (/px$/.test(v)) return (num >= 10 && num <= 72) ? ('line-height:' + Math.round(num) + 'px') : '';
      if (/rem$/.test(v)) return (num >= 0.8 && num <= 3) ? ('line-height:' + num + 'rem') : '';
      // unitless
      return (num >= 0.8 && num <= 3) ? ('line-height:' + v) : '';
    }

    function safeBlockStyle(el) {
      var parts = [];
      var align = safeTextAlign(el);
      var lh = safeLineHeight(el);
      if (align) parts.push(align);
      if (lh) parts.push(lh);
      return parts.join(';');
    }

    function styleToTags(el) {
      var style = (el.getAttribute('style') || '').toLowerCase();
      if (!style) return [];
      var tags = [];
      if (/font-weight\s*:\s*(bold|[6-9]00)/.test(style) || /font-weight\s*:\s*bold/.test(style)) tags.push('STRONG');
      if (/font-style\s*:\s*italic/.test(style)) tags.push('EM');
      if (/text-decoration[^:]*:\s*[^;]*underline/.test(style) || /text-decoration-line\s*:\s*[^;]*underline/.test(style)) tags.push('U');
      if (/text-decoration[^:]*:\s*[^;]*line-through/.test(style) || /text-decoration-line\s*:\s*[^;]*line-through/.test(style)) tags.push('S');
      return tags.filter(function (v, i) { return tags.indexOf(v) === i; });
    }

    function wrapChildrenWithTags(el, tags) {
      if (!tags.length || !el.firstChild) return;
      var wrapper = null, inner = null;
      tags.forEach(function (t) {
        var n = doc.createElement(t.toLowerCase());
        if (!wrapper) { wrapper = n; inner = n; } else { inner.appendChild(n); inner = n; }
      });
      while (el.firstChild) inner.appendChild(el.firstChild);
      el.appendChild(wrapper);
    }

    function replaceTag(el, newTag) {
      var n = doc.createElement(newTag);
      while (el.firstChild) n.appendChild(el.firstChild);
      if (el.parentNode) {
        el.parentNode.insertBefore(n, el);
        el.parentNode.removeChild(el);
      }
      return n;
    }

    function isWordListParagraph(el) {
      if (!el || el.nodeType !== 1) return false;
      var cls = (el.getAttribute('class') || '');
      var style = (el.getAttribute('style') || '').toLowerCase();
      if (/msolistparagraph/i.test(cls) || /mso-list\s*:/i.test(style)) return true;
      // Some Word/Outlook exports put mso-list on a child span only.
      var spans = el.querySelectorAll('span[style]');
      for (var i = 0; i < spans.length; i++) {
        if (/mso-list\s*:/i.test(spans[i].getAttribute('style') || '')) return true;
      }
      return false;
    }

    function detectListType(el) {
      // Heuristic: numbered markers => ol, bullet markers => ul.
      var text = (el.textContent || '').replace(/\u00a0/g, ' ').trim();
      if (/^([\d]+|[a-zA-Z]|[ivxlcdmIVXLCDM]+)[\.\)]\s+/.test(text)) return 'ol';
      return 'ul';
    }

    function stripWordListMarker(el) {
      // Remove marker spans (mso-list:Ignore) and leading marker text.
      var spans = Array.prototype.slice.call(el.querySelectorAll('span'));
      for (var i = 0; i < spans.length; i++) {
        var st = (spans[i].getAttribute('style') || '').toLowerCase();
        if (/mso-list\s*:\s*ignore/.test(st)) {
          spans[i].parentNode.removeChild(spans[i]);
        }
      }
      // Remove leftover leading marker characters in first text node.
      var walker = doc.createTreeWalker(el, NodeFilter.SHOW_TEXT, null);
      var first = walker.nextNode();
      while (first && !first.nodeValue.trim()) first = walker.nextNode();
      if (first) {
        first.nodeValue = first.nodeValue
          .replace(/^[\s\u00a0]*([·•o§\-–]|(\d+|[a-zA-Z]|[ivxlcdmIVXLCDM]+)[\.\)])[\s\u00a0]*/, ' ');
      }
    }

    function convertWordLists(root) {
      var children = Array.prototype.slice.call(root.childNodes);
      var i = 0;
      while (i < children.length) {
        var node = children[i];
        if (node.nodeType === 1 && isWordListParagraph(node)) {
          var listType = detectListType(node);
          var list = doc.createElement(listType);
          while (i < children.length && children[i].nodeType === 1 && isWordListParagraph(children[i])) {
            var p = children[i];
            var t = detectListType(p);
            if (t !== listType) {
              // Start a new list if type changes.
              if (list.childNodes.length) root.insertBefore(list, p);
              listType = t;
              list = doc.createElement(listType);
            }
            stripWordListMarker(p);
            var li = doc.createElement('li');
            while (p.firstChild) li.appendChild(p.firstChild);
            // Drop empty leading whitespace-only paragraphs inside li.
            list.appendChild(li);
            root.removeChild(p);
            children.splice(i, 1);
          }
          root.insertBefore(list, children[i] || null);
          continue;
        }
        i++;
      }
    }

    function mapWordHeading(el) {
      var cls = (el.getAttribute('class') || '');
      if (/MsoTitle/i.test(cls) || /MsoHeading1/i.test(cls)) return 'h1';
      if (/MsoHeading2/i.test(cls)) return 'h2';
      if (/MsoHeading3/i.test(cls)) return 'h3';
      if (/MsoHeading4/i.test(cls)) return 'h4';
      return null;
    }

    function normalizeBlockTag(tag, el) {
      if (tag === 'DIV') return 'p';
      var heading = mapWordHeading(el);
      if (heading) return heading;
      return tag.toLowerCase();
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
          var align = safeTextAlign(child);
          var blockStyle = safeBlockStyle(child);
          var headingTag = mapWordHeading(child);

          if (!allowed[tag]) {
            // Remove dangerous tags entirely; unwrap others to keep children.
            if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'META', 'LINK', 'NOSCRIPT'].indexOf(tag) !== -1) {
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

          // Strip attributes except allowed, then re-apply sanitized style only.
          var attrs = Array.prototype.slice.call(child.attributes || []);
          for (var a = 0; a < attrs.length; a++) {
            var name = attrs[a].name.toLowerCase();
            if (allowed[tag].indexOf(name) === -1) child.removeAttribute(attrs[a].name);
          }
          if (blockStyle && allowed[tag].indexOf('style') !== -1) {
            child.setAttribute('style', blockStyle);
          } else {
            child.removeAttribute('style');
          }

          if (tag === 'A') {
            var href = (child.getAttribute('href') || '').trim();
            if (!/^https?:\/\/|^mailto:|^\/(?!\/)|^#/.test(href)) child.removeAttribute('href');
            child.setAttribute('target', '_blank');
            child.setAttribute('rel', 'noopener noreferrer');
          }

          if (tag === 'DIV' || /^H[1-4]$/.test(tag) || tag === 'P') {
            var newTag = headingTag || (tag === 'DIV' ? 'p' : tag.toLowerCase());
            if (newTag !== tag.toLowerCase()) {
              var repl = doc.createElement(newTag);
              if (blockStyle) repl.setAttribute('style', blockStyle);
              while (child.firstChild) repl.appendChild(child.firstChild);
              node.insertBefore(repl, child);
              node.removeChild(child);
              if (semantic.length) wrapChildrenWithTags(repl, semantic);
              walk(repl);
              continue;
            }
            if (tag === 'DIV') {
              var p = doc.createElement('p');
              if (blockStyle) p.setAttribute('style', blockStyle);
              while (child.firstChild) p.appendChild(child.firstChild);
              node.insertBefore(p, child);
              node.removeChild(child);
              if (semantic.length) wrapChildrenWithTags(p, semantic);
              walk(p);
              continue;
            }
          }

          if (tag === 'SPAN') {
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

    var root = doc.body;
    if (!root) return '';
    convertWordLists(root);
    walk(root);
    // Second pass: clean leftover Word marker artifacts from LI text if any.
    Array.prototype.slice.call(root.querySelectorAll('li')).forEach(function (li) {
      var t = doc.createTreeWalker(li, NodeFilter.SHOW_TEXT, null);
      var n = t.nextNode();
      while (n && !n.nodeValue.trim()) n = t.nextNode();
      if (n) n.nodeValue = n.nodeValue.replace(/^[\s\u00a0]*([·•§])[ \u00a0]+/, '');
    });
    return root.innerHTML.replace(/\u00a0/g, ' ').trim();
  }

  function insertHtmlAtSelection(editor, html) {
    editor.focus();
    var sel = window.getSelection();
    var range = null;
    if (sel && sel.rangeCount > 0) {
      range = sel.getRangeAt(0);
      if (!editor.contains(range.commonAncestorContainer)) range = null;
    }
    if (!range) {
      range = document.createRange();
      range.selectNodeContents(editor);
      range.collapse(false);
    }
    range.deleteContents();
    var tmp = document.createElement('div');
    tmp.innerHTML = html;
    var frag = document.createDocumentFragment();
    var last = null;
    while (tmp.firstChild) {
      last = frag.appendChild(tmp.firstChild);
    }
    range.insertNode(frag);
    if (last) {
      var after = document.createRange();
      after.setStartAfter(last);
      after.collapse(true);
      sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(after);
    }
    editor.dispatchEvent(new Event('input', { bubbles: true }));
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
        try {
          var cleaned = cleanPastedHtml(html);
          if (cleaned) {
            insertHtmlAtSelection(editor, cleaned);
          } else if (text) {
            document.execCommand('insertText', false, text);
          }
        } catch (err) {
          if (text) {
            document.execCommand('insertText', false, text);
          }
        }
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
